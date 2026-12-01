<?php

namespace ArK761\LibreFdbHistory\Support;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * VLAN names and VLAN groups from NetBox (GET only). Everything is downloaded into memory, resolved there and
 * only the result is written into the plugin DB:
 *  - netbox_vlans: historical copy of NetBox VLANs (renamed -> old state kept, deleted -> deleted_at)
 *  - vlan_names:   VLAN ID on a LibreNMS switch -> the NetBox VLAN valid for the switch's site
 *
 * A VLAN ID is not unique in NetBox, so the VLAN is chosen by scope, nearest first:
 * VLAN on the switch's site -> group scoped to the site -> location -> site group (and parents) -> region
 * (and parents) -> global (no site, group without scope). Two candidates on the same level = ambiguous = not used.
 */
class NetBoxVlans
{
    /** @return array{vlans: int, resolved: int, ambiguous: int, not_found: int} */
    public static function sync(): array
    {
        $db = DB::connection(P::DB_CONNECTION);
        $now = Carbon::now();

        // ---- 1) download into memory
        $vlans = self::all('ipam/vlans', [['brief', 'false']]);
        $groups = [];
        foreach (self::all('ipam/vlan-groups') as $g) {
            $groups[(int) $g['id']] = [
                'type' => strtolower((string) ($g['scope_type'] ?? '')),
                'id' => (int) ($g['scope_id'] ?? ($g['scope']['id'] ?? 0)),
            ];
        }
        $sites = [];
        foreach (self::all('dcim/sites') as $s) {
            $sites[(int) $s['id']] = ['region' => (int) ($s['region']['id'] ?? 0), 'group' => (int) ($s['group']['id'] ?? 0)];
        }
        $regionParent = [];
        foreach (self::all('dcim/regions') as $r) {
            $regionParent[(int) $r['id']] = (int) ($r['parent']['id'] ?? 0);
        }
        $groupParent = [];
        foreach (self::all('dcim/site-groups') as $r) {
            $groupParent[(int) $r['id']] = (int) ($r['parent']['id'] ?? 0);
        }
        $nbDevices = []; // lower-case name -> [site, location]
        foreach (self::all('dcim/devices', [['fields', 'id,name,site,location'], ['exclude', 'config_context']]) as $d) {
            if (! empty($d['name'])) {
                $nbDevices[mb_strtolower($d['name'])] = [(int) ($d['site']['id'] ?? 0), (int) ($d['location']['id'] ?? 0)];
            }
        }

        // ---- 2) historical copy of the VLANs
        $fresh = [];
        foreach ($vlans as $v) {
            $groupId = (int) ($v['group']['id'] ?? 0);
            $scope = ! empty($v['site']['id']) ? 'site:'.(int) $v['site']['id']
                : ($groupId && isset($groups[$groupId]) && $groups[$groupId]['id']
                    ? self::scopeName($groups[$groupId]['type']).':'.$groups[$groupId]['id'] : 'global');
            $fresh[(int) $v['id']] = [
                'netbox_id' => (int) $v['id'], 'vid' => (int) ($v['vid'] ?? 0), 'name' => mb_substr((string) ($v['name'] ?? ''), 0, 255),
                'group_name' => isset($v['group']) ? mb_substr((string) ($v['group']['display'] ?? $v['group']['name'] ?? ''), 0, 255) : null,
                'scope' => $scope,
                'status' => $v['status']['label'] ?? ($v['status']['value'] ?? null),
                'tenant' => $v['tenant']['display'] ?? ($v['tenant']['name'] ?? null),
                'url' => $v['display_url'] ?? (isset($v['url']) ? str_replace('/api/', '/', (string) $v['url']) : null),
            ];
        }
        $db->transaction(function () use ($db, $fresh, $now): void {
            $current = $db->table('netbox_vlans')->whereNull('valid_to')->get()->keyBy('netbox_id');
            $inserts = [];
            $touch = [];
            foreach ($fresh as $id => $st) {
                $old = $current[$id] ?? null;
                $same = $old && array_reduce(['vid', 'name', 'group_name', 'scope', 'status', 'tenant'],
                    fn ($c, $k) => $c && (string) $old->{$k} === (string) $st[$k], true);
                if ($same) {
                    $touch[] = $old->id;
                    continue;
                }
                if ($old) {
                    $db->table('netbox_vlans')->where('id', $old->id)->update(['valid_to' => $now]); // renamed etc. -> history
                }
                $inserts[] = $st + ['first_seen' => $now, 'last_seen' => $now];
            }
            foreach (array_chunk($inserts, 500) as $rows) {
                $db->table('netbox_vlans')->insert($rows);
            }
            foreach (array_chunk($touch, 1000) as $ids) {
                $db->table('netbox_vlans')->whereIn('id', $ids)->update(['last_seen' => $now, 'deleted_at' => null]);
            }
            $gone = $current->keys()->diff(array_keys($fresh))->all();
            foreach (array_chunk($gone, 1000) as $ids) {
                $db->table('netbox_vlans')->whereIn('netbox_id', $ids)->whereNull('valid_to')->whereNull('deleted_at')->update(['deleted_at' => $now]);
            }
        });

        // ---- 3) resolve VLAN ID per LibreNMS switch
        $byVid = [];
        foreach ($fresh as $v) {
            $byVid[$v['vid']][] = $v;
        }
        $names = [];
        foreach ($db->table('devices')->get(['librenms_device_id', 'hostname', 'sysname', 'display']) as $d) {
            foreach ([$d->display, $d->sysname, $d->hostname, explode('.', (string) $d->hostname)[0]] as $n) {
                if ($n && isset($nbDevices[mb_strtolower($n)])) {
                    $names[(int) $d->librenms_device_id] = $nbDevices[mb_strtolower($n)];
                    break;
                }
            }
        }
        $stats = ['vlans' => count($fresh), 'resolved' => 0, 'ambiguous' => 0, 'not_found' => 0];
        $rows = [];
        foreach ($db->table('fdb_entries')->whereNotNull('vlan')->where('vlan', '>', 0)->distinct()->get(['librenms_device_id', 'vlan']) as $p) {
            $dev = (int) $p->librenms_device_id;
            [$site, $location] = $names[$dev] ?? [0, 0];
            $levels = self::levels($site, $location, $sites, $regionParent, $groupParent);
            $pick = null;
            $note = 'not_found';
            foreach ($levels as $scope) {
                $cand = array_values(array_filter($byVid[(int) $p->vlan] ?? [], fn ($v) => $v['scope'] === $scope));
                if (count($cand) === 1) {
                    $pick = $cand[0];
                    $note = null;
                    break;
                }
                if (count($cand) > 1) {
                    $note = 'ambiguous';
                    break;
                }
            }
            $stats[$pick ? 'resolved' : $note]++;
            $rows[] = ['librenms_device_id' => $dev, 'vid' => (int) $p->vlan, 'netbox_id' => $pick['netbox_id'] ?? null,
                'name' => $pick['name'] ?? null, 'group_name' => $pick['group_name'] ?? null, 'url' => $pick['url'] ?? null,
                'note' => $pick ? null : ($site ? $note : ($note === 'ambiguous' ? 'ambiguous' : 'no_switch'))];
        }
        $db->transaction(function () use ($db, $rows): void {
            $db->table('vlan_names')->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                $db->table('vlan_names')->insert($chunk);
            }
        });

        return $stats;
    }

    /** Scope levels for a switch, nearest first. */
    private static function levels(int $site, int $location, array $sites, array $regionParent, array $groupParent): array
    {
        $out = [];
        if ($site) {
            if ($location) {
                $out[] = 'location:'.$location;
            }
            $out[] = 'site:'.$site;
            for ($g = $sites[$site]['group'] ?? 0, $i = 0; $g && $i < 20; $g = $groupParent[$g] ?? 0, $i++) {
                $out[] = 'sitegroup:'.$g;
            }
            for ($r = $sites[$site]['region'] ?? 0, $i = 0; $r && $i < 20; $r = $regionParent[$r] ?? 0, $i++) {
                $out[] = 'region:'.$r;
            }
        }
        $out[] = 'global';

        return $out;
    }

    private static function scopeName(string $type): string
    {
        return match ($type) {
            'dcim.site' => 'site',
            'dcim.location' => 'location',
            'dcim.sitegroup' => 'sitegroup',
            'dcim.region' => 'region',
            default => 'other',
        };
    }

    /** All pages of a NetBox list (GET only). */
    private static function all(string $endpoint, array $query = []): array
    {
        $out = [];
        $page = NetBox::get($endpoint, array_merge([['limit', 1000]], $query));
        $seen = [];
        while (true) {
            array_push($out, ...($page['results'] ?? []));
            $next = (string) ($page['next'] ?? '');
            if ($next === '' || isset($seen[$next]) || count($seen) > 10000) {
                return $out;
            }
            $seen[$next] = true;
            $page = NetBox::get($next);
        }
    }

    /**
     * Replace vlan_name on FDB rows with the NetBox name (keeps the LibreNMS one in vlan_name_lnms)
     * and add vlan_group / vlan_url. Does nothing when the setting is off.
     */
    public static function decorate(iterable $rows): void
    {
        if (! (int) PluginSettings::get('netbox_vlans')) {
            return;
        }
        $rows = collect($rows instanceof \Illuminate\Contracts\Pagination\Paginator ? $rows->items() : $rows);
        if ($rows->isEmpty()) {
            return;
        }
        try {
            $map = DB::connection(P::DB_CONNECTION)->table('vlan_names')
                ->whereIn('librenms_device_id', $rows->pluck('librenms_device_id')->filter()->unique()->all())
                ->whereIn('vid', $rows->pluck('vlan')->filter()->unique()->all())->get()
                ->keyBy(fn ($r) => $r->librenms_device_id.'|'.$r->vid);
        } catch (Throwable) {
            return; // not migrated yet
        }
        foreach ($rows as $e) {
            $m = $map[$e->librenms_device_id.'|'.$e->vlan] ?? null;
            $e->vlan_name_lnms = $e->vlan_name ?? null;
            $e->vlan_group = $m->group_name ?? null;
            $e->vlan_url = $m->url ?? null;
            $e->vlan_note = $m ? $m->note : null;
            if ($m && $m->name) {
                $e->vlan_name = $m->name;
            }
        }
    }

    /** NetBox name for a VLAN ID regardless of the switch (only when all switches agree), for VLAN-wide lists. */
    public static function names(array $vids): array
    {
        if (! (int) PluginSettings::get('netbox_vlans') || ! $vids) {
            return [];
        }
        try {
            $out = [];
            foreach (DB::connection(P::DB_CONNECTION)->table('vlan_names')->whereIn('vid', $vids)->whereNotNull('name')
                ->select('vid', 'name', 'group_name', 'url')->distinct()->get()->groupBy('vid') as $vid => $list) {
                if ($list->count() === 1) {
                    $out[$vid] = $list->first();
                }
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }
}
