<?php

namespace ArK761\LibreFdbHistory\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * Detection of ports with an unknown small (SOHO) switch behind them. LibreNMS is only READ (SELECT), everything
 * written goes to the plugin database.
 *  1) link UP (chosen speeds) but no online MAC            -> refresh() records since when, nomac() lists them
 *  2) several MACs online AT THE SAME TIME on one port     -> multiMac() from the stored online/offline segments (also backwards)
 *  3) ports whose description contains the keyword         -> refresh() records them, multiPorts() lists NEW MACs on them
 * Uplinks (LLDP / CDP neighbours in LibreNMS `links`) and ports ignored by description are never reported;
 */
class SohoDetect
{
    public const SPEEDS = [10, 100, 1000, 2500, 10000]; // Mb/s

    /** @return string[] keywords (min. 3 characters) from a text, one per line or comma separated */
    public static function keywords(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,]+/', $text) ?: [] as $k) {
            $k = trim($k);
            if (mb_strlen($k) >= 3 && preg_match('/[\p{L}\p{N}]/u', $k)) {
                $out[mb_strtolower($k)] = $k;
            }
        }

        return array_values($out);
    }

    /** @return int[] chosen speeds in Mb/s, only known ones */
    public static function speeds(string $csv): array
    {
        return array_values(array_intersect(self::SPEEDS, array_map('intval', array_filter(explode(',', $csv), 'strlen'))));
    }

    private static function hasKeyword(?string $alias, array $kw): bool
    {
        $a = mb_strtolower((string) $alias);
        foreach ($kw as $k) {
            if (mb_strpos($a, mb_strtolower($k)) !== false) {
                return true;
            }
        }

        return false;
    }

    /** Switch name + devices that have a FDB in the plugin (routers / servers without FDB are never reported). */
    private static function switchNames(ConnectionInterface $db): array
    {
        $out = [];
        foreach ($db->table('devices')->get(['librenms_device_id', 'display', 'sysname', 'hostname']) as $d) {
            $out[$d->librenms_device_id] = $d->display ?: ($d->sysname ?: $d->hostname);
        }

        return $out;
    }

    /** @return array<string,true> "device|port_key" of ports that are marked as installation ports now */
    private static function installKeys(ConnectionInterface $db): array
    {
        $out = [];
        foreach ($db->table('install_ports')->whereNull('marked_to')->get(['librenms_device_id', 'port_key']) as $r) {
            $out[$r->librenms_device_id.'|'.$r->port_key] = true;
        }

        return $out;
    }

    /** @return array<string,true> "device|port_id" of ports that have a neighbour (uplinks) according to LibreNMS */
    private static function linked(ConnectionInterface $libre): array
    {
        $out = [];
        try {
            foreach ($libre->table('links')->get(['local_device_id', 'local_port_id']) as $l) {
                $out[$l->local_device_id.'|'.$l->local_port_id] = true;
            }
        } catch (\Throwable) {
            // no `links` table: nothing is excluded this way
        }

        return $out;
    }

    /**
     * Called after every FDB synchronization: records "link up, no MAC" ports (+ since) and MultiPort ports.
     *
     * @param  string[]  $speedsMb  chosen speeds
     * @param  string[]  $skipKw  ports ignored by description (never reported)
     */
    public static function refresh(ConnectionInterface $libre, ConnectionInterface $db, string $multiKeyword, array $speedsMb, array $skipKw, ?Carbon $now = null, array $ignoreKw = [], int $onlineMinutes = 20, array $ignoreSw = [], bool $skipInstall = false): void
    {
        $now ??= Carbon::now();
        $at = $now->toDateTimeString();
        $names = self::switchNames($db);
        $install = $skipInstall ? self::installKeys($db) : [];
        // the FDB is read from LibreNMS itself: the plugin does not store every MAC (own MACs of switches / routers, ports
        // ignored by description, "no VLAN"), so its own tables cannot tell whether a port has a MAC
        // twice the "offline after" time: one late FDB poll of LibreNMS must not make an active MAC look gone
        $since = $now->copy()->subMinutes(max(1, $onlineMinutes) * 2)->toDateTimeString();
        $online = [];
        $fdbDevices = [];
        foreach ($libre->table('ports_fdb')->selectRaw('device_id, port_id, MAX(COALESCE(updated_at, created_at)) AS last, COUNT(*) AS n')->groupBy('device_id', 'port_id')->get() as $f) {
            $fdbDevices[$f->device_id] = true;
            // same rule as FdbSync: LibreNMS keeps vanished rows and refreshes updated_at as "last seen"
            if ($f->last !== null && $f->last >= $since) {
                $online[$f->device_id.'|p'.$f->port_id] = (int) $f->n;
            }
        }
        $multiKw = self::keywords($multiKeyword);
        $linked = self::linked($libre);

        $ports = $libre->table('ports')->where('deleted', 0)->where('disabled', 0)
            ->get(['port_id', 'device_id', 'ifName', 'ifDescr', 'ifAlias', 'ifSpeed', 'ifOperStatus', 'ifAdminStatus', 'ifType', 'ignore']);

        $nomacKeep = [];
        $multiKeep = [];
        $speedBps = array_map(fn ($m) => $m * 1000000, $speedsMb);
        foreach ($ports as $p) {
            if (! isset($fdbDevices[$p->device_id])) {
                continue; // not a device with a FDB
            }
            if ($ignoreSw && self::hasKeyword($names[$p->device_id] ?? '', $ignoreSw)) {
                continue; // chosen not to be watched: switch name (e.g. AGG)
            }
            $key = $p->device_id.'|p'.$p->port_id;
            if (isset($install[$key])) {
                continue; // an installation port: already watched in the Installation ports tab
            }
            if ($ignoreKw && self::hasKeyword($p->ifAlias, $ignoreKw)) {
                continue; // chosen not to be watched in this tab (e.g. Wi-Fi ports)
            }
            $row = ['librenms_device_id' => $p->device_id, 'port_key' => 'p'.$p->port_id, 'librenms_port_id' => $p->port_id, 'switch_name' => $names[$p->device_id] ?? null,
                'port_name' => $p->ifName ?: $p->ifDescr, 'alias' => $p->ifAlias, 'checked_at' => $at];
            if ($multiKw && self::hasKeyword($p->ifAlias, $multiKw)) {
                $multiKeep[$key] = true;
                if ($db->table('soho_multiport')->where('librenms_device_id', $p->device_id)->where('port_key', 'p'.$p->port_id)->exists()) {
                    $db->table('soho_multiport')->where('librenms_device_id', $p->device_id)->where('port_key', 'p'.$p->port_id)->update($row);
                } else {
                    $db->table('soho_multiport')->insert($row + ['since' => $at]);
                }
                continue; // a MultiPort port is never a "no MAC" port
            }
            if ($p->ignore || $p->ifType !== 'ethernetCsmacd' || $p->ifOperStatus !== 'up' || $p->ifAdminStatus !== 'up' || ! in_array((int) $p->ifSpeed, $speedBps, true)) {
                continue;
            }
            if (isset($linked[$p->device_id.'|'.$p->port_id]) || ($skipKw && self::hasKeyword($p->ifAlias, $skipKw)) || ($online[$key] ?? 0) > 0) {
                continue;
            }
            $nomacKeep[$key] = true;
            if ($db->table('soho_nomac')->where('librenms_device_id', $p->device_id)->where('port_key', 'p'.$p->port_id)->exists()) {
                $db->table('soho_nomac')->where('librenms_device_id', $p->device_id)->where('port_key', 'p'.$p->port_id)->update($row + ['speed' => (int) $p->ifSpeed]);
            } else {
                $db->table('soho_nomac')->insert($row + ['speed' => (int) $p->ifSpeed, 'since' => $at]);
            }
        }
        // what no longer matches (MAC appeared, link down, keyword removed, ...) is forgotten
        foreach (['soho_nomac' => $nomacKeep, 'soho_multiport' => $multiKeep] as $table => $keep) {
            foreach ($db->table($table)->get(['librenms_device_id', 'port_key']) as $r) {
                if (! isset($keep[$r->librenms_device_id.'|'.$r->port_key])) {
                    $db->table($table)->where('librenms_device_id', $r->librenms_device_id)->where('port_key', $r->port_key)->delete();
                }
            }
        }
    }

    /** Ports with link up and no MAC for at least $minutes. */
    public static function nomac(ConnectionInterface $db, int $minutes, ?Carbon $now = null, array $ignoreKw = [], array $ignoreSw = [], bool $skipInstall = false): array
    {
        $now ??= Carbon::now();
        $out = [];
        $install = $skipInstall ? self::installKeys($db) : [];
        foreach ($db->table('soho_nomac')->orderBy('since')->get() as $r) {
            if (isset($install[$r->librenms_device_id.'|'.$r->port_key]) || ($ignoreKw && self::hasKeyword($r->alias, $ignoreKw)) || ($ignoreSw && self::hasKeyword($r->switch_name, $ignoreSw))) {
                continue;
            }
            $r->minutes = (int) Carbon::parse($r->since)->diffInMinutes($now);
            $r->long = $r->minutes >= $minutes;
            $out[] = $r;
        }

        return $out;
    }

    /**
     * Ports where several different MACs were online at the same moment (from the stored online segments, also backwards).
     * Ports of the MultiPort keyword, uplinks and ports ignored by description are left out.
     *
     * @return array<int, object> device, port, alias, occasions, last, max, macs
     */
    public static function multiMac(ConnectionInterface $libre, ConnectionInterface $db, int $days, int $minMacs, string $multiKeyword, array $skipKw, ?Carbon $now = null, array $ignoreSw = [], bool $skipInstall = false): array
    {
        $now ??= Carbon::now();
        $install = $skipInstall ? self::installKeys($db) : [];
        $from = $now->copy()->subDays(max(1, $days))->toDateTimeString();
        $names = self::switchNames($db);
        $multiKw = self::keywords($multiKeyword);
        $linked = self::linked($libre);
        $out = [];

        // cheap pre-filter: ports with enough different MACs in the period
        $cand = $db->table('fdb_entries')->where('last_seen', '>=', $from)->groupBy('librenms_device_id', 'port_key')
            ->havingRaw('COUNT(DISTINCT mac_address) >= ?', [max(2, $minMacs)])->get(['librenms_device_id', 'port_key']);
        foreach ($cand as $c) {
            if (($ignoreSw && self::hasKeyword($names[$c->librenms_device_id] ?? '', $ignoreSw)) || isset($install[$c->librenms_device_id.'|'.$c->port_key])) {
                continue;
            }
            $key = $c->librenms_device_id.'|'.$c->port_key;
            $pid = str_starts_with($c->port_key, 'p') ? (int) substr($c->port_key, 1) : 0;
            if ($pid && isset($linked[$c->librenms_device_id.'|'.$pid])) {
                continue;
            }
            $info = $db->table('fdb_entries')->where('librenms_device_id', $c->librenms_device_id)->where('port_key', $c->port_key)->orderByDesc('last_seen')->first(['port_ifname', 'port_ifalias']);
            if (($multiKw && self::hasKeyword($info->port_ifalias ?? '', $multiKw)) || ($skipKw && self::hasKeyword($info->port_ifalias ?? '', $skipKw))) {
                continue;
            }
            // sweep over the online segments of this port
            $ev = [];
            foreach ($db->table('fdb_segments AS s')->join('fdb_entries AS e', 'e.id', '=', 's.fdb_entry_id')
                ->where('e.librenms_device_id', $c->librenms_device_id)->where('e.port_key', $c->port_key)->where('s.state', 'online')
                ->where(fn ($w) => $w->whereNull('s.ended_at')->orWhere('s.ended_at', '>=', $from))
                ->get(['e.mac_address', 's.started_at', 's.ended_at']) as $s) {
                $a = max(strtotime($s->started_at), strtotime($from));
                $b = $s->ended_at ? strtotime($s->ended_at) : $now->getTimestamp();
                if ($b > $a) {
                    $ev[] = [$a, 1, $s->mac_address];
                    $ev[] = [$b, -1, $s->mac_address];
                }
            }
            usort($ev, fn ($x, $y) => $x[0] <=> $y[0] ?: $x[1] <=> $y[1]); // -1 before +1 at the same second
            $cnt = [];
            $distinct = 0;
            $span = null;
            $spans = 0;
            $max = 0;
            $last = null;
            $macs = [];
            foreach ($ev as [$t, $d, $mac]) {
                $before = $cnt[$mac] ?? 0;
                $cnt[$mac] = $before + $d;
                if ($before === 0 && $d === 1) {
                    $distinct++;
                } elseif ($cnt[$mac] === 0) {
                    $distinct--;
                    unset($cnt[$mac]);
                }
                if ($distinct >= $minMacs) {
                    if ($span === null) {
                        $span = $t;
                        $spans++;
                    }
                    $max = max($max, $distinct);
                    $last = $t;
                    foreach (array_keys($cnt) as $m) {
                        $macs[$m] = true;
                    }
                } elseif ($span !== null) {
                    $span = null;
                    $last = $t;
                }
            }
            if ($spans) {
                $out[] = (object) ['librenms_device_id' => $c->librenms_device_id, 'port_key' => $c->port_key, 'switch_name' => $names[$c->librenms_device_id] ?? '?',
                    'port_name' => $info->port_ifname ?? $c->port_key, 'alias' => $info->port_ifalias ?? '', 'occasions' => $spans, 'max' => $max,
                    'last' => date('Y-m-d H:i:s', (int) $last), 'macs' => array_keys($macs), 'port_id' => $pid ?: null];
            }
        }
        usort($out, fn ($x, $y) => strcmp($y->last, $x->last));

        return $out;
    }

    /** MultiPort ports: MACs that first appeared on the port after the watching of it started. */
    public static function multiPorts(ConnectionInterface $db, array $ignoreKw = [], array $ignoreSw = [], bool $skipInstall = false): array
    {
        $out = [];
        $install = $skipInstall ? self::installKeys($db) : [];
        foreach ($db->table('soho_multiport')->orderBy('switch_name')->orderBy('port_name')->get() as $r) {
            if (isset($install[$r->librenms_device_id.'|'.$r->port_key]) || ($ignoreKw && self::hasKeyword($r->alias, $ignoreKw)) || ($ignoreSw && self::hasKeyword($r->switch_name, $ignoreSw))) {
                continue;
            }
            $q = fn () => $db->table('fdb_entries')->where('librenms_device_id', $r->librenms_device_id)->where('port_key', $r->port_key);
            $r->known = (int) $q()->where('first_seen', '<=', $r->since)->distinct()->count('mac_address');
            $r->online = (int) $q()->where('is_online', 1)->distinct()->count('mac_address');
            $new = [];
            foreach ($q()->where('first_seen', '>', $r->since)->orderBy('first_seen')->get(['mac_address', 'vendor', 'first_seen', 'is_online']) as $e) {
                if (! isset($new[$e->mac_address])) {
                    $new[$e->mac_address] = $e; // earliest entry of that MAC on this port
                }
            }
            $r->new = array_values($new);
            $out[] = $r;
        }

        return $out;
    }

    /** Number shown next to the tab: ports that need attention. */
    public static function attention(ConnectionInterface $libre, ConnectionInterface $db, array $cfg): int
    {
        try {
            $ig = (array) ($cfg['ignore'] ?? []);
            $sw = (array) ($cfg['ignore_sw'] ?? []);
            $si = ! empty($cfg['skip_install']);
            $n = count(array_filter(self::nomac($db, (int) $cfg['minutes'], null, $ig, $sw, $si), fn ($r) => $r->long));
            $n += count(self::multiMac($libre, $db, (int) $cfg['days'], (int) $cfg['min_macs'], (string) $cfg['keyword'], array_merge((array) $cfg['skip'], $ig), null, $sw, $si));
            $n += count(array_filter(self::multiPorts($db, $ig, $sw, $si), fn ($r) => $r->new));

            return $n;
        } catch (\Throwable) {
            return 0;
        }
    }
}
