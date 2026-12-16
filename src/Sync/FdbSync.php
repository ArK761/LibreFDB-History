<?php

namespace ArK761\LibreFdbHistory\Sync;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads the FDB from LibreNMS (SELECT only) and writes the history into the plugin DB.
 *
 * LibreNMS keeps FDB rows that are no longer seen and only refreshes ports_fdb.updated_at
 * on every FDB poll. A MAC is ONLINE when LibreNMS saw it within the last "offline_after"
 * minutes (plugin setting). Rows that disappeared from LibreNMS (device deleted) become OFFLINE.
 */
class FdbSync
{
    private Connection $db;

    private array $stats = ['seen' => 0, 'added' => 0, 'went_offline' => 0, 'came_online' => 0];

    /** For the NetBox quick check: new places of this run, MACs with a renamed port / switch => reason. */
    private array $newIds = [];

    private array $changed = [];

    public function __construct()
    {
        $this->db = DB::connection(P::DB_CONNECTION);
    }

    /** @return array{seen: int, added: int, went_offline: int, came_online: int} */
    public function run(?callable $out = null): array
    {
        $out ??= fn (string $m) => null;
        $now = Carbon::now();
        $runId = $this->db->table('sync_runs')->insertGetId(['started_at' => $now, 'status' => 'running']);

        try {
            $inv = (new InventorySync)->run($now);
            $out(sprintf('Devices renamed %d, deleted %d; ports renamed %d', $inv['devices_renamed'], $inv['devices_deleted'], $inv['ports_renamed']));

            $vendors = $this->vendorLookup();
            $existing = $this->loadExisting();
            $out('Plugin DB entries: '.count($existing));

            $skipNoVlan = (bool) \ArK761\LibreFdbHistory\Support\PluginSettings::get('skip_no_vlan');
            // MACs of the network devices' own ports (e.g. MikroTik reports its local port MAC in the FDB)
            $ownMacs = \ArK761\LibreFdbHistory\Support\PluginSettings::get('skip_own_macs') ? self::ownMacs() : [];
            $out('Own port MACs ignored: '.count($ownMacs));
            // ports whose description (ifAlias) contains a keyword (e.g. uplinks "LINK IN") are not collected at all
            $aliasKw = array_map('mb_strtolower', \ArK761\LibreFdbHistory\Support\PluginSettings::portAliasKeywords());
            $aliasSkip = function (?string $alias) use ($aliasKw): bool {
                $alias = mb_strtolower((string) $alias);
                foreach ($aliasKw as $k) {
                    if ($alias !== '' && str_contains($alias, $k)) {
                        return true;
                    }
                }

                return false;
            };
            $seenIds = [];
            $lastSeenUpdates = []; // last_seen => [ids]

            foreach ($this->readLibreNms() as $row) {
                if ($skipNoVlan && $row['vlan'] === 0) {
                    continue; // setting: ignore MACs without VLAN
                }
                if (isset($ownMacs[$row['mac']])) {
                    continue; // setting: ignore the switches' own port MACs
                }
                if ($aliasKw && $aliasSkip($row['ifalias'])) {
                    continue; // setting: ignore ports by description (uplinks ...)
                }
                $this->stats['seen']++;
                $key = self::identity($row['mac'], $row['device_id'], $row['port_key'], $row['vlan']);
                $entry = $existing[$key] ?? null;

                if ($entry === null) {
                    $id = $this->insertEntry($row, $vendors);
                    $this->newIds[] = $id;
                    $existing[$key] = ['id' => $id, 'is_online' => $row['online'], 'vlan' => $row['vlan'], 'mac' => $row['mac'], 'last_seen' => $row['last_seen'], 'sig' => ''];
                    $seenIds[$id] = true;
                    $this->stats['added']++;
                    continue;
                }

                $seenIds[$entry['id']] = true;
                if ($entry['sig'] !== self::signature($row['hostname'], $row['ifname'], $row['ifdescr'], $row['sysname'], $row['display'], $row['ip'], $row['ifalias'], $row['vlan_name'], $row['device_id'], $row['port_id'])) {
                    $this->refreshEntry($entry['id'], $row);
                }

                if ($row['online'] && ! $entry['is_online']) {
                    $this->setState($entry['id'], 'online', $row['last_seen']);
                    $this->stats['came_online']++;
                } elseif (! $row['online'] && $entry['is_online']) {
                    $this->setState($entry['id'], 'offline', $row['last_seen']);
                    $this->stats['went_offline']++;
                } elseif ($row['last_seen'] !== $entry['last_seen']) {
                    $lastSeenUpdates[$row['last_seen']][] = $entry['id'];
                }
            }

            foreach ($lastSeenUpdates as $lastSeen => $ids) {
                foreach (array_chunk($ids, 1000) as $chunk) {
                    $this->db->table('fdb_entries')->whereIn('id', $chunk)->update(['last_seen' => $lastSeen, 'updated_at' => $now]);
                }
            }

            // Online in plugin DB but gone from LibreNMS (e.g. device deleted) -> offline.
            $gone = [];
            foreach ($existing as $entry) {
                if ($entry['is_online'] && ! isset($seenIds[$entry['id']]) && ! ($skipNoVlan && $entry['vlan'] === 0)
                    && ! isset($ownMacs[$entry['mac']])) {
                    $gone[] = $entry;
                }
            }
            if ($this->stats['seen'] === 0 && count($gone) > 0) {
                throw new \RuntimeException('LibreNMS returned no FDB rows - refusing to mark everything offline.');
            }
            foreach ($gone as $entry) {
                $this->setState($entry['id'], 'offline', $entry['last_seen']);
                $this->stats['went_offline']++;
            }

            // ... and what is already stored from such ports is deleted (plugin DB only)
            if ($aliasKw) {
                $deleted = self::deleteByPortAlias($this->db, $aliasKw);
                $out('Deleted on ignored ports (description): '.$deleted);
            }

            \ArK761\LibreFdbHistory\Support\InstallPorts::refresh(); // installation ports: new cases / evaluation
            try { // ports with an unknown small switch behind them (LibreNMS only read)
                \ArK761\LibreFdbHistory\Support\SohoDetect::refresh(DB::connection(), $this->db, (string) \ArK761\LibreFdbHistory\Support\PluginSettings::get('soho_keyword'),
                    \ArK761\LibreFdbHistory\Support\SohoDetect::speeds((string) \ArK761\LibreFdbHistory\Support\PluginSettings::get('soho_speeds')), $aliasKw ?: [], null,
                    \ArK761\LibreFdbHistory\Support\SohoDetect::keywords((string) \ArK761\LibreFdbHistory\Support\PluginSettings::get('soho_ignore')),
                    max(1, (int) \ArK761\LibreFdbHistory\Support\PluginSettings::get('offline_after')),
                    \ArK761\LibreFdbHistory\Support\SohoDetect::keywords((string) \ArK761\LibreFdbHistory\Support\PluginSettings::get('soho_ignore_sw')),
                    (int) \ArK761\LibreFdbHistory\Support\PluginSettings::get('soho_skip_install') === 1);
            } catch (\Throwable $e) {
                $out('SOHO detection failed: '.$e->getMessage());
            }
            $watched = $this->watchNetbox();
            if ($watched) {
                $out('NetBox quick check: watching '.$watched.' object(s)');
            }

            $this->db->table('sync_runs')->where('id', $runId)->update(['status' => 'ok', 'finished_at' => Carbon::now()] + $this->stats);
            $out(sprintf('Seen %d, added %d, came online %d, went offline %d',
                $this->stats['seen'], $this->stats['added'], $this->stats['came_online'], $this->stats['went_offline']));

            return $this->stats;
        } catch (Throwable $e) {
            $this->db->table('sync_runs')->where('id', $runId)->update(
                ['status' => 'error', 'finished_at' => Carbon::now(), 'message' => mb_substr($e->getMessage(), 0, 2000)] + $this->stats
            );
            throw $e;
        }
    }

    /** Entry identity: MAC + LibreNMS device ID + port + VLAN (names may change, IDs do not). */
    public static function identity(string $mac, ?int $deviceId, string $portKey, int $vlan): string
    {
        return "$mac|$deviceId|$portKey|$vlan";
    }

    public static function portKey(?int $portId, string $ifname): string
    {
        return $portId ? "p$portId" : "n:$ifname";
    }

    /**
     * MAC addresses of the network devices' own ports, read from LibreNMS (ports.ifPhysAddress, read only).
     *
     * @return array<string, true>
     */
    /**
     * NetBox quick check: NetBox objects of MACs that moved (switch / port / VLAN) or whose port / switch was renamed
     * in this run are put on the watch list (only objects already in the NetBox index, by ID - never a search by MAC).
     */
    private function watchNetbox(): int
    {
        $s = \ArK761\LibreFdbHistory\Support\PluginSettings::class;
        if ((! $s::watchEvery('id') && ! $s::watchEvery('mac')) || ! \ArK761\LibreFdbHistory\Support\NetBox::enabled()) {
            return 0;
        }
        $on = array_filter(explode(',', (string) $s::get('netbox_watch_on')));
        // only REAL changes now: the MAC is online and the new place is fresh (not an old, stale LibreNMS FDB row)
        $fresh = ($prevRun = $this->db->table('sync_runs')->where('status', 'ok')->orderByDesc('id')->value('started_at'))
            ? Carbon::parse($prevRun)->subMinutes(5) : Carbon::now()->subHour();
        $onlineMacs = array_keys($this->changed) ? $this->db->table('fdb_entries')->whereIn('mac_address', array_keys($this->changed))
            ->where('is_online', 1)->distinct()->pluck('mac_address')->flip()->all() : [];
        $reasons = array_filter($this->changed, fn ($r, $mac) => in_array($r, $on, true) && isset($onlineMacs[$mac]), ARRAY_FILTER_USE_BOTH);
        // new places of MACs that were known before: what kind of move?
        foreach (array_chunk($this->newIds, 1000) as $chunk) {
            // a real move: the new place is online and its online time started now (not just an old LibreNMS row)
            foreach ($this->db->table('fdb_entries')->whereIn('id', $chunk)->where('is_online', 1)->where('first_seen', '>=', $fresh)
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('fdb_segments')->whereColumn('fdb_segments.fdb_entry_id', 'fdb_entries.id')
                    ->where('fdb_segments.state', 'online')->whereNull('fdb_segments.ended_at')->where('fdb_segments.started_at', '>=', $fresh))
                ->get(['id', 'mac_address', 'librenms_device_id', 'port_key', 'vlan']) as $n) {
                $prev = $this->db->table('fdb_entries')->where('mac_address', $n->mac_address)->where('id', '<>', $n->id)
                    ->whereNotIn('id', $chunk)->orderByDesc('last_seen')->first(['librenms_device_id', 'port_key', 'vlan']);
                if (! $prev) {
                    if (in_array('new_mac', $on, true)) {
                        $reasons[$n->mac_address] ??= 'new_mac'; // completely new MAC: only the search BY MAC can find it
                    }
                    continue;
                }
                $why = $prev->librenms_device_id !== $n->librenms_device_id ? 'move_sw' : ($prev->port_key !== $n->port_key ? 'move_port' : 'vlan');
                if (in_array($why, $on, true)) {
                    $reasons[$n->mac_address] ??= $why;
                }
            }
        }
        if (! $reasons) {
            return 0;
        }
        $now = Carbon::now();
        $count = 0;
        $byId = $s::watchEvery('id') > 0;
        $byMac = $s::watchEvery('mac') > 0;
        $until = $s::watchUntil('id');
        $untilMac = $s::watchUntil('mac');
        $skip = self::vlanSet((string) $s::get('netbox_watch_mac_skip'));
        foreach (array_chunk(array_keys($reasons), 1000, false) as $macs) {
            $known = [];
            foreach ($this->db->table('netbox_macs')->whereIn('mac_address', $macs)->whereNull('valid_to')->whereNull('deleted_at')
                ->get(['object', 'object_id', 'mac_address']) as $o) {
                $known[$o->mac_address] = true;
                if (! $byId) {
                    continue;
                }
                // a new change of an already watched object extends the watching (new reason / since / until)
                $count += $this->db->table('netbox_watch')->insertOrIgnore(['object' => $o->object, 'object_id' => $o->object_id,
                    'mac_address' => $o->mac_address, 'reason' => $reasons[$o->mac_address], 'since' => $now, 'until' => $until]);
                // already watched: a new change extends it - unless it has individual settings
                $this->db->table('netbox_watch')->where('object', $o->object)->where('object_id', $o->object_id)->where('custom', false)
                    ->update(['reason' => $reasons[$o->mac_address], 'since' => $now, 'until' => $until]);
            }
            if (! $byMac) {
                continue;
            }
            // not in NetBox yet: search BY MAC - but never in the excluded VLANs (hotspot ...)
            $vlans = $this->db->table('fdb_entries')->whereIn('mac_address', array_diff($macs, array_keys($known)) ?: ['-'])
                ->orderByDesc('last_seen')->get(['mac_address', 'vlan'])->unique('mac_address');
            foreach ($vlans as $v) {
                if (! isset($skip[(int) $v->vlan])) {
                    $count += $this->db->table('netbox_watch_mac')->insertOrIgnore(['mac_address' => $v->mac_address,
                        'reason' => $reasons[$v->mac_address], 'since' => $now, 'until' => $untilMac]);
                    $this->db->table('netbox_watch_mac')->where('mac_address', $v->mac_address)->where('custom', false)
                        ->update(['reason' => $reasons[$v->mac_address], 'since' => $now, 'until' => $untilMac]);
                }
            }
        }

        return $count;
    }

    /** "422, 900-910" -> [422 => true, 900 => true, ...] */
    public static function vlanSet(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', $text) ?: [] as $part) {
            if (preg_match('/^(\d{1,4})-(\d{1,4})$/', $part, $m)) {
                for ($i = (int) $m[1]; $i <= min((int) $m[2], 4095) && $i - (int) $m[1] < 4096; $i++) {
                    $out[$i] = true;
                }
            } elseif (ctype_digit($part)) {
                $out[(int) $part] = true;
            }
        }

        return $out;
    }

    /** Delete entries (+ their timeline) on ports whose description contains a keyword. Returns deleted entries. */
    public static function deleteByPortAlias($db, array $keywords): int
    {
        $count = 0;
        foreach ($keywords as $k) {
            $like = '%'.addcslashes(mb_strtolower($k), '%_\\').'%';
            while (true) {
                $ids = $db->table('fdb_entries')->whereRaw('LOWER(port_ifalias) LIKE ?', [$like])->limit(1000)->pluck('id')->all();
                if (! $ids) {
                    break;
                }
                $db->table('fdb_segments')->whereIn('fdb_entry_id', $ids)->delete();
                $count += $db->table('fdb_entries')->whereIn('id', $ids)->delete();
            }
        }

        return $count;
    }

    public static function ownMacs(): array
    {
        $macs = [];
        foreach (DB::connection()->table('ports')->whereNotNull('ifPhysAddress')->where('ifPhysAddress', '!=', '')
            ->distinct()->pluck('ifPhysAddress') as $raw) {
            $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string) $raw));
            if (strlen($hex) === 12 && $hex !== '000000000000') {
                $macs[$hex] = true;
            }
        }

        return $macs;
    }

    /** Fingerprint of descriptive fields - the row is rewritten only when it changes. */
    private static function signature(mixed ...$values): string
    {
        return md5(implode("\x1f", array_map(fn ($v) => (string) $v, $values)));
    }

    /** Read-only query against the LibreNMS database. */
    private function readLibreNms(): \Generator
    {
        $libre = DB::connection(); // default LibreNMS connection - SELECT only

        // MAC is offline when LibreNMS has not seen it for longer than the configured time
        $onlineSince = Carbon::now()->subMinutes(max(1, (int) \ArK761\LibreFdbHistory\Support\PluginSettings::get('offline_after')));

        $query = $libre->table('ports_fdb AS f')
            ->join('devices AS d', 'd.device_id', '=', 'f.device_id')
            ->leftJoin('ports AS p', 'p.port_id', '=', 'f.port_id')
            ->leftJoin('vlans AS v', function ($join): void {
                $join->on('v.device_id', '=', 'f.device_id')->on('v.vlan_vlan', '=', 'f.vlan');
            })
            ->select([
                'f.ports_fdb_id', 'f.mac_address', 'f.vlan', 'f.device_id', 'f.port_id', 'f.created_at', 'f.updated_at',
                'd.hostname', 'd.sysName', 'd.display', 'd.ip',
                'p.ifName', 'p.ifDescr', 'p.ifAlias',
                'v.vlan_name',
            ])
            ;

        foreach ($query->lazyById(5000, 'f.ports_fdb_id', 'ports_fdb_id') as $r) {
            $mac = strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string) $r->mac_address));
            if (strlen($mac) !== 12) {
                continue;
            }
            $lastSeen = (string) ($r->updated_at ?? $r->created_at ?? Carbon::now());
            $online = Carbon::parse($lastSeen)->greaterThanOrEqualTo($onlineSince);

            yield [
                'mac' => $mac,
                'vlan' => (int) ($r->vlan ?? 0),
                'vlan_name' => $r->vlan_name,
                'hostname' => (string) $r->hostname,
                'sysname' => $r->sysName,
                'display' => ($r->display ?? '') !== '' ? $r->display : null,
                'ip' => self::ip($r->ip, (string) $r->hostname),
                'ifname' => (string) ($r->ifName ?? $r->ifDescr ?? ''),
                'ifdescr' => $r->ifDescr,
                'ifalias' => $r->ifAlias,
                'device_id' => (int) $r->device_id,
                'port_id' => $r->port_id ? (int) $r->port_id : null,
                'port_key' => self::portKey($r->port_id ? (int) $r->port_id : null, (string) ($r->ifName ?? $r->ifDescr ?? '')),
                'first_seen' => (string) ($r->created_at ?? $lastSeen),
                'last_seen' => $lastSeen,
                'online' => $online,
            ];
        }
    }

    public static function ip(mixed $binary, string $hostname): ?string
    {
        if (is_string($binary) && $binary !== '') {
            $ip = @inet_ntop($binary);
            if ($ip !== false) {
                return $ip;
            }
            if (filter_var($binary, FILTER_VALIDATE_IP)) {
                return $binary;
            }
        }

        return filter_var($hostname, FILTER_VALIDATE_IP) ? $hostname : null;
    }

    /** @return array<string, array{id: int, is_online: bool, last_seen: string}> */
    private function loadExisting(): array
    {
        $map = [];
        $this->db->table('fdb_entries')
            ->select(['id', 'mac_address', 'device_hostname', 'port_ifname', 'port_key', 'vlan', 'is_online', 'last_seen', 'port_ifdescr',
                'device_sysname', 'device_display', 'device_ip', 'port_ifalias', 'vlan_name', 'librenms_device_id', 'librenms_port_id'])
            ->lazyById(10000)
            ->each(function ($e) use (&$map): void {
                $map[self::identity($e->mac_address, $e->librenms_device_id === null ? null : (int) $e->librenms_device_id, (string) $e->port_key, (int) $e->vlan)] = [
                    'id' => (int) $e->id,
                    'is_online' => (bool) $e->is_online,
                    'vlan' => (int) $e->vlan,
                    'mac' => (string) $e->mac_address,
                    'last_seen' => (string) $e->last_seen,
                    'sig' => self::signature($e->device_hostname, $e->port_ifname, $e->port_ifdescr, $e->device_sysname, $e->device_display, $e->device_ip, $e->port_ifalias, $e->vlan_name, $e->librenms_device_id, $e->librenms_port_id),
                ];
            });

        return $map;
    }

    /** Vendor by OUI, from LibreNMS vendor_ouis (read-only). */
    private function vendorLookup(): \Closure
    {
        $cache = [];

        return function (string $mac) use (&$cache): ?string {
            $oui = substr($mac, 0, 6);
            if (! array_key_exists($oui, $cache)) {
                try {
                    $rows = DB::connection()->table('vendor_ouis')->where('oui', 'like', "$oui%")
                        ->orderByRaw('LENGTH(oui) DESC')->pluck('vendor', 'oui')->all();
                } catch (Throwable) {
                    $rows = [];
                }
                $cache[$oui] = $rows;
            }
            foreach ($cache[$oui] as $prefix => $vendor) {
                if (str_starts_with($mac, strtolower((string) $prefix))) {
                    return $vendor;
                }
            }

            return null;
        };
    }

    private function insertEntry(array $row, \Closure $vendors): int
    {
        $now = Carbon::now();
        $id = $this->db->table('fdb_entries')->insertGetId([
            'mac_address' => $row['mac'],
            'vendor' => $vendors($row['mac']),
            'device_hostname' => $row['hostname'],
            'device_sysname' => $row['sysname'],
            'device_display' => $row['display'],
            'device_ip' => $row['ip'],
            'port_ifname' => $row['ifname'],
            'port_ifdescr' => $row['ifdescr'],
            'port_ifalias' => $row['ifalias'],
            'vlan' => $row['vlan'],
            'vlan_name' => $row['vlan_name'],
            'is_online' => $row['online'],
            'first_seen' => $row['first_seen'],
            'last_seen' => $row['last_seen'],
            'offline_since' => $row['online'] ? null : $row['last_seen'],
            'librenms_device_id' => $row['device_id'],
            'librenms_port_id' => $row['port_id'],
            'port_key' => $row['port_key'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Timeline from what LibreNMS knows: online from first seen to last seen, then offline.
        $this->db->table('fdb_segments')->insert([
            'fdb_entry_id' => $id, 'state' => 'online', 'started_at' => $row['first_seen'],
            'ended_at' => $row['online'] ? null : $row['last_seen'],
        ]);
        if (! $row['online']) {
            $this->db->table('fdb_segments')->insert([
                'fdb_entry_id' => $id, 'state' => 'offline', 'started_at' => $row['last_seen'], 'ended_at' => null,
            ]);
        }

        return $id;
    }

    /** Keep descriptive text fresh while the device still exists in LibreNMS. */
    private function refreshEntry(int $id, array $row): void
    {
        $old = $this->db->table('fdb_entries')->where('id', $id)
            ->first(['mac_address', 'port_ifname', 'port_ifalias', 'port_ifdescr', 'device_display', 'device_sysname', 'device_hostname']);
        if ($old) {
            if ((string) $old->port_ifname !== (string) $row['ifname'] || (string) $old->port_ifalias !== (string) $row['ifalias'] || (string) $old->port_ifdescr !== (string) $row['ifdescr']) {
                $this->changed[$old->mac_address] = 'port_name';
            }
            if ((string) $old->device_display !== (string) $row['display'] || (string) $old->device_sysname !== (string) $row['sysname'] || (string) $old->device_hostname !== (string) $row['hostname']) {
                $this->changed[$old->mac_address] = 'switch_name';
            }
        }
        $this->db->table('fdb_entries')->where('id', $id)->update([
            'device_hostname' => $row['hostname'],
            'port_ifname' => $row['ifname'],
            'port_ifdescr' => $row['ifdescr'],
            'port_ifalias' => $row['ifalias'],
            'device_sysname' => $row['sysname'],
            'device_display' => $row['display'],
            'device_ip' => $row['ip'],
            'vlan_name' => $row['vlan_name'],
            'librenms_device_id' => $row['device_id'],
            'librenms_port_id' => $row['port_id'],
        ]);
    }

    /** Close the open segment and open a new one with the given state. */
    private function setState(int $id, string $state, string $at): void
    {
        $this->db->transaction(function () use ($id, $state, $at): void {
            $this->db->table('fdb_segments')->where('fdb_entry_id', $id)->whereNull('ended_at')->update(['ended_at' => $at]);
            $this->db->table('fdb_segments')->insert(['fdb_entry_id' => $id, 'state' => $state, 'started_at' => $at, 'ended_at' => null]);
            $this->db->table('fdb_entries')->where('id', $id)->update([
                'is_online' => $state === 'online',
                'offline_since' => $state === 'online' ? null : $at,
                'last_seen' => $at,
                'updated_at' => Carbon::now(),
            ]);
        });
    }
}
