<?php

namespace ArK761\LibreFdbHistory\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * Cleanup of hotspot VLANs (plugin database ONLY - the LibreNMS database is never touched).
 *
 * Rule (as agreed):
 *  - a MAC is a candidate only if EVERY entry it ever had is on a hotspot VLAN (a MAC that was also anywhere else is kept
 *    untouched, entries on "no VLAN" count as "elsewhere");
 *  - MACs that are in an installation-ports case (any state) or are watched in NetBox right now are never touched;
 *  - from a candidate MAC the entries that are OFFLINE and last seen before the cutoff (today - N days, rolling) are
 *    deleted together with their timeline (segments);
 *  - a MAC that has no entry left afterwards also loses its NetBox records (netbox_macs, netbox_cache, netbox_watch_events).
 * plan() only reads; purge() re-plans and deletes in small transactions.
 */
class HotspotCleanup
{
    /** @return int[] valid VLAN numbers of a text like "422, 900-910" (0 = "no VLAN" is never a hotspot) */
    public static function vlans(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', $text) ?: [] as $part) {
            if (preg_match('/^(\d{1,4})-(\d{1,4})$/', $part, $m)) {
                for ($i = (int) $m[1]; $i <= min((int) $m[2], 4094); $i++) {
                    $out[$i] = true;
                }
            } elseif (ctype_digit($part) && (int) $part <= 4094) {
                $out[(int) $part] = true;
            }
        }
        unset($out[0]);
        ksort($out);

        return array_keys($out);
    }

    /**
     * What would be deleted. Read only.
     *
     * @return array{error:?string, vlans:int[], days:int, cutoff:string, macs:string[], gone:int, protected:int, entries:int, segments:int, samples:array}
     */
    public static function plan(ConnectionInterface $db, array $vlans, int $days, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $out = ['error' => null, 'vlans' => $vlans, 'days' => $days, 'cutoff' => $now->copy()->subDays(max(1, $days))->toDateTimeString(),
            'macs' => [], 'gone' => 0, 'protected' => 0, 'entries' => 0, 'segments' => 0, 'samples' => []];
        if (! $vlans) {
            $out['error'] = 'no_vlans';

            return $out;
        }
        if ($days < 1) {
            $out['error'] = 'bad_days';

            return $out;
        }
        $list = implode(',', array_map('intval', $vlans)); // integers only

        $macs = $db->table('fdb_entries')->groupBy('mac_address')
            ->havingRaw("SUM(vlan IN ($list)) > 0")
            ->havingRaw("SUM(vlan IS NULL OR vlan NOT IN ($list)) = 0")
            ->pluck('mac_address')->all();

        // never touched: any installation case, anything watched in NetBox right now
        $protect = array_flip(array_merge(
            $db->table('install_cases')->pluck('mac_address')->all(),
            $db->table('netbox_watch')->pluck('mac_address')->all(),
            $db->table('netbox_watch_mac')->pluck('mac_address')->all(),
        ));
        $keep = [];
        foreach ($macs as $m) {
            if (isset($protect[$m])) {
                $out['protected']++;
            } else {
                $keep[] = $m;
            }
        }
        $out['macs'] = $keep;

        foreach (array_chunk($keep, 500) as $chunk) {
            $ids = $db->table('fdb_entries')->whereIn('mac_address', $chunk)->where('is_online', 0)->where('last_seen', '<', $out['cutoff'])->pluck('id')->all();
            $out['entries'] += count($ids);
            // MACs that keep at least one entry (online, or newer than the cutoff) do not disappear
            $stay = $db->table('fdb_entries')->whereIn('mac_address', $chunk)->where(fn ($w) => $w->where('is_online', 1)->orWhere('last_seen', '>=', $out['cutoff']))
                ->distinct()->pluck('mac_address')->all();
            $out['gone'] += count($chunk) - count($stay);
            foreach (array_chunk($ids, 500) as $idc) {
                $out['segments'] += $db->table('fdb_segments')->whereIn('fdb_entry_id', $idc)->count();
            }
        }
        $out['samples'] = $db->table('fdb_entries')->whereIn('mac_address', array_slice($keep, 0, 2000))->where('is_online', 0)->where('last_seen', '<', $out['cutoff'])
            ->orderBy('last_seen')->limit(10)->get(['mac_address', 'vendor', 'vlan', 'device_hostname', 'port_ifname', 'last_seen'])->all();

        return $out;
    }

    /**
     * Delete what plan() found (re-planned now, nothing from an earlier preview is trusted).
     *
     * @return array{error:?string, macs:int, entries:int, segments:int, netbox:int, plan:array}
     */
    public static function purge(ConnectionInterface $db, array $vlans, int $days, ?Carbon $now = null): array
    {
        $plan = self::plan($db, $vlans, $days, $now);
        $res = ['error' => $plan['error'], 'macs' => 0, 'entries' => 0, 'segments' => 0, 'netbox' => 0, 'plan' => $plan];
        if ($plan['error']) {
            return $res;
        }
        $list = implode(',', array_map('intval', $vlans));
        foreach (array_chunk($plan['macs'], 200) as $chunk) {
            $db->transaction(function () use ($db, $chunk, $plan, $list, &$res): void {
                // a synchronization may have run since the plan: the MAC must still be on hotspot VLANs only
                $elsewhere = $db->table('fdb_entries')->whereIn('mac_address', $chunk)
                    ->whereRaw("(vlan IS NULL OR vlan NOT IN ($list))")->distinct()->pluck('mac_address')->all();
                $chunk = array_values(array_diff($chunk, $elsewhere));
                if (! $chunk) {
                    return;
                }
                $ids = $db->table('fdb_entries')->whereIn('mac_address', $chunk)->where('is_online', 0)->where('last_seen', '<', $plan['cutoff'])->pluck('id')->all();
                foreach (array_chunk($ids, 500) as $idc) {
                    $res['segments'] += $db->table('fdb_segments')->whereIn('fdb_entry_id', $idc)->delete();
                    $res['entries'] += $db->table('fdb_entries')->whereIn('id', $idc)->delete();
                }
                $left = $db->table('fdb_entries')->whereIn('mac_address', $chunk)->distinct()->pluck('mac_address')->all();
                $gone = array_values(array_diff($chunk, $left));
                if ($gone) {
                    $res['macs'] += count($gone);
                    foreach (['netbox_macs', 'netbox_cache', 'netbox_watch_events'] as $table) {
                        $res['netbox'] += $db->table($table)->whereIn('mac_address', $gone)->delete();
                    }
                }
            });
        }

        return $res;
    }
}
