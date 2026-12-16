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
 * ports marked "in order" (soho_ok) are not reported either.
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

    private static function ok(ConnectionInterface $db, string $kind): array
    {
        $out = [];
        foreach ($db->table('soho_ok')->where('kind', $kind)->get(['librenms_device_id', 'port_key']) as $o) {
            $out[$o->librenms_device_id.'|'.$o->port_key] = true;
        }

        return $out;
    }

    /**
     * Called after every FDB synchronization: records "link up, no MAC" ports (+ since) and MultiPort ports.
     *
     * @param  string[]  $speedsMb  chosen speeds
     * @param  string[]  $skipKw  ports ignored by description (never reported)
     */
    public static function refresh(ConnectionInterface $libre, ConnectionInterface $db, string $multiKeyword, array $speedsMb, array $skipKw, ?Carbon $now = null, array $ignoreKw = []): void
    {
        $now ??= Carbon::now();
        $at = $now->toDateTimeString();
        $names = self::switchNames($db);
        $fdbDevices = array_flip($db->table('fdb_entries')->distinct()->pluck('librenms_device_id')->all());
        $multiKw = self::keywords($multiKeyword);
        $linked = self::linked($libre);
        $okNo = self::ok($db, 'nomac');

        $ports = $libre->table('ports')->where('deleted', 0)->where('disabled', 0)
            ->get(['port_id', 'device_id', 'ifName', 'ifDescr', 'ifAlias', 'ifSpeed', 'ifOperStatus', 'ifAdminStatus', 'ifType', 'ignore']);

        // MACs online per port now
        $online = [];
        foreach ($db->table('fdb_entries')->where('is_online', 1)->selectRaw('librenms_device_id, port_key, COUNT(DISTINCT mac_address) AS n')->groupBy('librenms_device_id', 'port_key')->get() as $o) {
            $online[$o->librenms_device_id.'|'.$o->port_key] = (int) $o->n;
        }

        $nomacKeep = [];
        $multiKeep = [];
        $speedBps = array_map(fn ($m) => $m * 1000000, $speedsMb);
        foreach ($ports as $p) {
            if (! isset($fdbDevices[$p->device_id])) {
                continue; // not a device with a FDB
            }
            $key = $p->device_id.'|p'.$p->port_id;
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
            if (isset($linked[$p->device_id.'|'.$p->port_id]) || ($skipKw && self::hasKeyword($p->ifAlias, $skipKw)) || isset($okNo[$key]) || ($online[$key] ?? 0) > 0) {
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
    public static function nomac(ConnectionInterface $db, int $minutes, ?Carbon $now = null, array $ignoreKw = []): array
    {
        $now ??= Carbon::now();
        $ok = self::ok($db, 'nomac');
        $out = [];
        foreach ($db->table('soho_nomac')->orderBy('since')->get() as $r) {
            if (isset($ok[$r->librenms_device_id.'|'.$r->port_key]) || ($ignoreKw && self::hasKeyword($r->alias, $ignoreKw))) {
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
     * Ports of the MultiPort keyword, uplinks, ports ignored by description and ports "in order" are left out.
     *
     * @return array<int, object> device, port, alias, occasions, last, max, macs
     */
    public static function multiMac(ConnectionInterface $libre, ConnectionInterface $db, int $days, int $minMacs, string $multiKeyword, array $skipKw, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $from = $now->copy()->subDays(max(1, $days))->toDateTimeString();
        $names = self::switchNames($db);
        $multiKw = self::keywords($multiKeyword);
        $linked = self::linked($libre);
        $ok = self::ok($db, 'multi');
        $out = [];

        // cheap pre-filter: ports with enough different MACs in the period
        $cand = $db->table('fdb_entries')->where('last_seen', '>=', $from)->groupBy('librenms_device_id', 'port_key')
            ->havingRaw('COUNT(DISTINCT mac_address) >= ?', [max(2, $minMacs)])->get(['librenms_device_id', 'port_key']);
        foreach ($cand as $c) {
            $key = $c->librenms_device_id.'|'.$c->port_key;
            if (isset($ok[$key])) {
                continue;
            }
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
    public static function multiPorts(ConnectionInterface $db, array $ignoreKw = []): array
    {
        $ok = self::ok($db, 'multi');
        $out = [];
        foreach ($db->table('soho_multiport')->orderBy('switch_name')->orderBy('port_name')->get() as $r) {
            if (isset($ok[$r->librenms_device_id.'|'.$r->port_key]) || ($ignoreKw && self::hasKeyword($r->alias, $ignoreKw))) {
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
            $n = count(array_filter(self::nomac($db, (int) $cfg['minutes'], null, $ig), fn ($r) => $r->long));
            $n += count(self::multiMac($libre, $db, (int) $cfg['days'], (int) $cfg['min_macs'], (string) $cfg['keyword'], array_merge((array) $cfg['skip'], $ig)));
            $n += count(array_filter(self::multiPorts($db, $ig), fn ($r) => $r->new));

            return $n;
        } catch (\Throwable) {
            return 0;
        }
    }
}
