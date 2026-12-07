<?php

namespace ArK761\LibreFdbHistory\Support;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Installation ports: every COMPLETELY NEW MAC (never seen in the network before - serviced PCs do not count) on a
 * marked port becomes a case. It is done when the MAC - or a sibling MAC of the same NetBox object (LAN / Wi-Fi of a
 * notebook) - shows up at any other place AND the MAC is in NetBox. Everything is computed from the plugin DB only.
 */
class InstallPorts
{
    private static function db()
    {
        return DB::connection(P::DB_CONNECTION);
    }

    /** Mark a port (switch name + port name as shown in the plugin). Returns null or an error text key. */
    public static function mark(string $switch, string $port): ?string
    {
        $db = self::db();
        $e = $db->table('fdb_entries')->where('port_ifname', $port)
            ->where(fn ($w) => $w->where('device_display', $switch)->orWhere('device_sysname', $switch)->orWhere('device_hostname', $switch))
            ->orderByDesc('last_seen')->first(['librenms_device_id', 'port_key', 'librenms_port_id', 'device_display', 'device_sysname', 'device_hostname', 'port_ifname', 'port_ifalias']);
        if (! $e || ! $e->librenms_device_id) {
            return 'install.e_not_found';
        }
        if ($db->table('install_ports')->where('librenms_device_id', $e->librenms_device_id)->where('port_key', $e->port_key)->whereNull('marked_to')->exists()) {
            return 'install.e_already';
        }
        $db->table('install_ports')->insert([
            'librenms_device_id' => $e->librenms_device_id, 'port_key' => (string) $e->port_key, 'librenms_port_id' => $e->librenms_port_id,
            'switch_name' => $e->device_display ?: ($e->device_sysname ?: $e->device_hostname), 'port_name' => $e->port_ifname,
            'port_alias' => $e->port_ifalias, 'marked_from' => Carbon::now(),
        ]);

        return null;
    }

    /** All ports of a switch (by its name as shown in the plugin) for the port picker. */
    public static function portsOf(string $switch): array
    {
        $db = self::db();
        $sw = mb_strtolower(trim($switch));
        $dev = $db->table('devices')->whereNull('deleted_at')
            ->where(fn ($w) => $w->whereRaw('LOWER(display) = ?', [$sw])->orWhereRaw('LOWER(sysname) = ?', [$sw])->orWhereRaw('LOWER(hostname) = ?', [$sw]))
            ->first(['librenms_device_id', 'hostname', 'sysname', 'display']);
        if (! $dev) {
            return ['switch' => null, 'ports' => []];
        }
        $id = (int) $dev->librenms_device_id;
        $macs = $db->table('fdb_entries')->where('librenms_device_id', $id)->groupBy('port_key')
            ->selectRaw('port_key, COUNT(DISTINCT mac_address) AS n')->pluck('n', 'port_key');
        $watched = $db->table('install_ports')->where('librenms_device_id', $id)->whereNull('marked_to')->pluck('port_key')->flip();
        $ports = [];
        foreach ($db->table('ports')->where('librenms_device_id', $id)->whereNull('deleted_at')->orderBy('ifindex')->get() as $p) {
            $pk = 'p'.$p->librenms_port_id;
            $ports[] = ['pk' => $pk, 'port' => $p->ifname ?: $p->ifdescr, 'alias' => (string) $p->ifalias, 'macs' => (int) ($macs[$pk] ?? 0),
                'watched' => isset($watched[$pk])];
        }

        return ['switch' => $dev->display ?: ($dev->sysname ?: $dev->hostname), 'dev' => $id, 'ports' => $ports];
    }

    /** Mark ports picked from the list (device id + port keys). Returns how many were added. */
    public static function markMany(int $devId, array $portKeys): int
    {
        $db = self::db();
        $dev = $db->table('devices')->where('librenms_device_id', $devId)->first(['hostname', 'sysname', 'display']);
        $n = 0;
        foreach (array_unique($portKeys) as $pk) {
            if (! preg_match('/^p(\d+)$/', (string) $pk, $m)) {
                continue;
            }
            $port = $db->table('ports')->where('librenms_port_id', (int) $m[1])->where('librenms_device_id', $devId)->first();
            if (! $port || $db->table('install_ports')->where('librenms_device_id', $devId)->where('port_key', $pk)->whereNull('marked_to')->exists()) {
                continue;
            }
            $db->table('install_ports')->insert(['librenms_device_id' => $devId, 'port_key' => $pk, 'librenms_port_id' => (int) $m[1],
                'switch_name' => $dev ? ($dev->display ?: ($dev->sysname ?: $dev->hostname)) : (string) $devId,
                'port_name' => $port->ifname ?: $port->ifdescr, 'port_alias' => $port->ifalias, 'marked_from' => Carbon::now()]);
            $n++;
        }

        return $n;
    }

    /** Unmark = close the current period. Nothing is deleted. */
    public static function unmark(int $devId, string $portKey): void
    {
        self::db()->table('install_ports')->where('librenms_device_id', $devId)->where('port_key', $portKey)->whereNull('marked_to')
            ->update(['marked_to' => Carbon::now()]);
        self::refresh();
    }

    /** Create new cases and evaluate the open ones. Called after every FDB sync and NetBox refresh. */
    public static function refresh(): void
    {
        try {
            $db = self::db();
            if (! $db->table('install_ports')->exists()) {
                return;
            }
        } catch (Throwable) {
            return; // not migrated yet
        }
        $days = max(1, (int) PluginSettings::get('install_deadline'));
        $now = Carbon::now();

        // 1) new cases on a marked port inside its marking period: a completely new MAC, or a MAC the network knew
        //    before (serviced PC) that is NOT in NetBox now. Serviced PCs that are in NetBox are no case.
        foreach ($db->table('install_ports')->get() as $p) {
            $to = $p->marked_to ?? $now;
            $rows = $db->table('fdb_entries AS e')->where('e.librenms_device_id', $p->librenms_device_id)->where('e.port_key', $p->port_key)
                ->whereBetween('e.first_seen', [$p->marked_from, $to])
                ->selectRaw('e.mac_address, e.vendor, e.first_seen, EXISTS (SELECT 1 FROM fdb_entries o WHERE o.mac_address = e.mac_address AND o.first_seen < e.first_seen
                        AND NOT EXISTS (SELECT 1 FROM install_ports m WHERE m.librenms_device_id = o.librenms_device_id AND m.port_key = o.port_key)) AS known,
                    EXISTS (SELECT 1 FROM fdb_entries o JOIN install_ports m ON m.librenms_device_id = o.librenms_device_id AND m.port_key = o.port_key
                        WHERE o.mac_address = e.mac_address AND NOT (o.librenms_device_id = e.librenms_device_id AND o.port_key = e.port_key)
                        AND (o.first_seen < e.first_seen OR (o.first_seen = e.first_seen AND m.id < ?))) AS from_marked,
                    EXISTS (SELECT 1 FROM netbox_macs n WHERE n.mac_address = e.mac_address AND n.valid_to IS NULL AND n.deleted_at IS NULL) AS in_nb', [$p->id])
                ->get();
            foreach ($rows as $r) {
                if (! $r->known && $r->from_marked) {
                    continue; // moved between marked (setup) ports: the case of the first port goes on
                }
                $reason = ! $r->known ? 'new' : ($r->in_nb ? 'service' : 'no_netbox');
                if ($reason !== 'new' && (string) PluginSettings::get('install_'.$reason) !== 'case') {
                    continue; // chosen as "information only" -> shown in the "PC in for repair / known MACs" list
                }
                $db->table('install_cases')->insertOrIgnore(['install_port_id' => $p->id, 'mac_address' => $r->mac_address, 'vendor' => $r->vendor,
                    'seen_at' => $r->first_seen, 'deadline' => Carbon::parse($r->first_seen)->addDays($days), 'reason' => $reason]);
            }
        }

        // 1b) clean up duplicates: the same MAC appearing on two marked ports at once keeps only the case of the first one
        foreach ($db->table('install_cases AS c')->whereNull('c.elsewhere_at')->whereNull('c.netbox_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('install_cases AS c2')->whereColumn('c2.mac_address', 'c.mac_address')->whereColumn('c2.install_port_id', '<>', 'c.install_port_id')
                ->whereColumn('c2.seen_at', '<=', 'c.seen_at')->where(fn ($w) => $w->whereColumn('c2.seen_at', '<', 'c.seen_at')->orWhereColumn('c2.install_port_id', '<', 'c.install_port_id')))
            ->pluck('c.id') as $dupId) {
            $db->table('install_cases')->where('id', $dupId)->delete();
        }

        // 2a) NetBox record of a case disappeared (tenant deleted / MAC removed) -> step 3 is not done any more
        foreach ($db->table('install_cases')->whereNotNull('netbox_at')->where('seen_at', '>=', $now->copy()->subDays(90))->get() as $c) {
            if (! $db->table('netbox_macs')->where('mac_address', $c->mac_address)->whereNull('valid_to')->whereNull('deleted_at')->exists()) {
                $prev = $db->table('netbox_macs')->where('mac_address', $c->mac_address)->orderByDesc('last_seen')->first(['name', 'deleted_at', 'mac_removed', 'last_seen']);
                $db->table('install_cases')->where('id', $c->id)->update(['netbox_at' => null, 'netbox_name' => null, 'netbox_url' => null,
                    'nb_before' => mb_substr(($prev->name ?? $c->netbox_name).' ('.(($prev->mac_removed ?? false) ? T::get('install.nb_removed') : T::get('install.nb_deleted')).' '
                        .Carbon::parse($prev->deleted_at ?? $prev->last_seen ?? $now)->format('d.m.Y').')', 0, 500)]);
            }
        }

        // 2) evaluate open cases (not finished yet, at most 1 year old)
        $ports = $db->table('install_ports')->get()->keyBy('id');
        $open = $db->table('install_cases')->where(fn ($w) => $w->whereNull('elsewhere_at')->orWhereNull('netbox_at'))
            ->where('seen_at', '>=', $now->copy()->subYear())->get();
        foreach ($open as $c) {
            $p = $ports[$c->install_port_id] ?? null;
            if (! $p) {
                continue;
            }
            $set = ['checked_at' => $now];
            // NetBox objects of the MAC -> all their MACs (siblings: LAN + Wi-Fi of one notebook)
            $objs = $db->table('netbox_macs')->where('mac_address', $c->mac_address)->whereNull('valid_to')->whereNull('deleted_at')
                ->get(['object', 'object_id', 'name', 'url', 'first_seen']);
            $macs = [$c->mac_address];
            foreach ($objs as $o) {
                array_push($macs, ...$db->table('netbox_macs')->where('object', $o->object)->where('object_id', $o->object_id)
                    ->whereNull('valid_to')->whereNull('deleted_at')->pluck('mac_address')->all());
            }
            if (! $c->netbox_at && $objs->isEmpty()) { // what NetBox knew before (deleted object / MAC removed)
                $prev = $db->table('netbox_macs')->where('mac_address', $c->mac_address)->orderByDesc('last_seen')->first(['name', 'deleted_at', 'mac_removed', 'last_seen']);
                $set['nb_before'] = $prev ? mb_substr($prev->name.' ('.($prev->mac_removed ? T::get('install.nb_removed') : T::get('install.nb_deleted')).' '
                    .Carbon::parse($prev->deleted_at ?? $prev->last_seen)->format('d.m.Y').')', 0, 500) : null;
            }
            if (! $c->netbox_at && $objs->isNotEmpty()) {
                $o = $objs->sortBy('first_seen')->first();
                $set += ['netbox_at' => max((string) $o->first_seen, (string) $c->seen_at), 'netbox_name' => $o->name, 'netbox_url' => $o->url];
            }
            {
                // "elsewhere" = a place that is NOT a marked (setup) port; a move between marked ports is no deployment
                $e = $db->table('fdb_entries')->whereIn('mac_address', array_unique($macs))->where('first_seen', '>=', $c->seen_at)
                    ->where(fn ($w) => $w->where('librenms_device_id', '<>', $p->librenms_device_id)->orWhere('port_key', '<>', $p->port_key))
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('install_ports AS m')->whereColumn('m.librenms_device_id', 'fdb_entries.librenms_device_id')->whereColumn('m.port_key', 'fdb_entries.port_key'))
                    ->orderBy('first_seen')->first();
                if (! $e && $c->elsewhere_at) { // earlier counted a marked port as "elsewhere" -> take it back
                    $set += ['elsewhere_at' => null, 'elsewhere_mac' => null, 'elsewhere_place' => null];
                }
                if ($e && ! $c->elsewhere_at) {
                    $set += ['elsewhere_at' => $e->first_seen, 'elsewhere_mac' => $e->mac_address,
                        'elsewhere_place' => mb_substr(($e->device_display ?: ($e->device_sysname ?: $e->device_hostname)).' · '.$e->port_ifname
                            .($e->port_ifalias ? ' · '.$e->port_ifalias : '').' · VLAN '.($e->vlan ?: '—'), 0, 500)];
                }
            }
            $db->table('install_cases')->where('id', $c->id)->update($set);
        }
    }

    /** Status of a case: red = elsewhere but not in NetBox, done, orange = deadline passed, blue = waiting. */
    public static function status(object $c, ?Carbon $now = null): string
    {
        $now ??= Carbon::now();

        return match (true) {
            $c->elsewhere_at && $c->netbox_at => 'done',
            $c->elsewhere_at && ! $c->netbox_at => 'red',
            $now->gt(Carbon::parse($c->deadline)) => 'late',
            default => 'wait',
        };
    }
}
