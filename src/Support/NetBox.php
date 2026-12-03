<?php

namespace ArK761\LibreFdbHistory\Support;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * NetBox lookups by MAC - READ ONLY (GET requests only).
 * Searches the configured custom field(s) on the configured endpoints (case-insensitive exact match)
 * and optionally interface MAC addresses. Answers are cached in the plugin DB.
 */
class NetBox
{
    private const CACHE_MINUTES = 60;

    private const BATCH = 50; // MACs per request (NetBox ORs repeated filter values)

    public static function enabled(): bool
    {
        return PluginSettings::get('netbox_url') !== '' && PluginSettings::get('netbox_token') !== '';
    }

    /** "aabbccddeeff" -> "aa:bb:cc:dd:ee:ff" */
    public static function colon(string $hex): string
    {
        return implode(':', str_split(strtolower($hex), 2));
    }

    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $value));

        return strlen($hex) === 12 ? $hex : null;
    }

    /** @return string[] */
    private static function list(string $setting): array
    {
        return array_values(array_filter(array_map(fn ($v) => trim($v, " /"), explode(',', (string) PluginSettings::get($setting)))));
    }

    private static function base(): string
    {
        return rtrim((string) PluginSettings::get('netbox_url'), '/');
    }

    /** GET only. $query may contain repeated keys: [['k', 'v'], ['k', 'v2']]. */
    public static function get(string $path, array $query = []): array
    {
        $token = (string) PluginSettings::get('netbox_token');
        $qs = implode('&', array_map(fn ($p) => rawurlencode($p[0]).'='.rawurlencode((string) $p[1]), $query));
        $url = str_starts_with($path, 'http') ? $path // "next" page link returned by NetBox
            : self::base().'/api/'.(trim($path, '/') === '' ? '' : trim($path, '/').'/').($qs !== '' ? '?'.$qs : '');

        $scheme = str_starts_with($token, 'nbt_') || str_contains($token, '.') ? 'Bearer' : 'Token';
        $response = Http::timeout(10)
            ->withOptions(['verify' => (bool) PluginSettings::get('netbox_verify_ssl')])
            ->withHeaders([
                // NetBox v2 tokens (nbt_<key>.<token>) use "Bearer", legacy v1 tokens use "Token"
                'Authorization' => $scheme.' '.$token,
                'Accept' => 'application/json',
            ])
            ->get($url);

        if (! $response->successful()) {
            // NetBox explains the problem in "detail" (e.g. "Invalid v2 token") - show it, never the token itself
            $detail = $response->json('detail') ?? mb_substr(strip_tags((string) $response->body()), 0, 200);
            $msg = 'NetBox HTTP '.$response->status().(is_string($detail) && $detail !== '' ? ': '.trim($detail) : '').' ('.trim($path, '/').')';
            if (in_array($response->status(), [401, 403], true)) {
                $msg .= ' · '.$scheme.', token "'.mb_substr($token, 0, 8).'…", '.mb_strlen($token).' chars'
                    .(str_contains($token, '*') || str_contains($token, '•') ? ' - token contains * (masked copy?)' : '');
            }
            throw new RuntimeException($msg);
        }

        return (array) $response->json();
    }

    /**
     * List of NetBox API endpoints (read from the API root), e.g. ["dcim" => ["devices", "interfaces", ...], ...].
     *
     * @return array<string, string[]>
     */
    public static function endpoints(): array
    {
        $out = [];
        foreach (array_keys(self::get('')) as $app) {
            if (! preg_match('/^[a-z0-9\-_]+$/', (string) $app) || in_array($app, ['status', 'schema', 'authentication-check'], true)) {
                continue;
            }
            try {
                $list = array_keys(self::get($app));
            } catch (Throwable) {
                continue; // app not readable with this token
            }
            $list = array_values(array_filter($list, fn ($e) => is_string($e) && preg_match('/^[a-z0-9\-_]+$/', $e)));
            if ($list) {
                sort($list);
                $out[$app] = $list;
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Attributes that really occur in the indexed NetBox objects, grouped by object (endpoint):
     * ["dcim/devices" => ["tenant", "site", ..., "serial", "cf: inventar"], "tenancy/tenants" => [...]].
     *
     * @return array<string, string[]>
     */
    public static function fields(): array
    {
        $out = []; // object => ordered list of fields (insertion order = NetBox order)
        // add a field; a new one goes right after the field that precedes it in NetBox (keeps the NetBox order)
        $add = function (string $object, string $k, ?string $after = null) use (&$out): void {
            $out[$object] ??= [];
            if (in_array($k, $out[$object], true)) {
                return;
            }
            $pos = $after === null ? false : array_search($after, $out[$object], true);
            if ($pos === false) {
                $out[$object][] = $k;
            } else {
                array_splice($out[$object], $pos + 1, 0, [$k]);
            }
        };
        // sample objects straight from NetBox give the real field ORDER (as in the NetBox API / UI)
        foreach (self::list('netbox_endpoints') as $endpoint) {
            $object = trim($endpoint, '/');
            try {
                $cfs = [];
                foreach (self::get($endpoint, [['limit', 25]])['results'] ?? [] as $obj) {
                    $prev = null;
                    foreach (array_keys(self::withSiteInfo($obj)) as $k) {
                        if (! is_string($k) || in_array($k, ['id', 'url', 'display_url', 'display', 'name', 'config_context', 'local_context_data'], true)) {
                            continue;
                        }
                        if ($k === 'custom_fields') {
                            foreach (array_keys((array) ($obj['custom_fields'] ?? [])) as $cf) {
                                $cfs["cf: $cf"] = true;
                            }
                            continue;
                        }
                        $k = $k === 'device_role' ? 'role' : $k;
                        $add($object, $k, $prev);
                        $prev = $k;
                    }
                }
                foreach (array_keys($cfs) as $cf) { // custom fields after the standard ones
                    $add($object, $cf);
                }
            } catch (Throwable) {
                // NetBox not reachable -> use what the index has
            }
        }
        // plus fields known only from the index
        foreach (DB::connection(P::DB_CONNECTION)->table('netbox_macs')->whereNull('valid_to')
            ->select('object', 'details')->limit(20000)->get() as $row) {
            foreach (['tenant', 'site', 'role', 'status'] as $k) {
                $add($row->object, $k);
            }
            foreach (array_keys(json_decode((string) $row->details, true) ?: []) as $k) {
                $add($row->object, $k);
            }
        }
        foreach (array_keys($out) as $object) {
            $add($object, 'field'); // "found in field" last
        }
        ksort($out);

        return $out;
    }

    /**
     * Live: download the current state of the NetBox objects that hold these MACs and update the index
     * (changes -> history, object gone -> deleted). GET only.
     */
    public static function refreshObjects(array $macs): array
    {
        $db = DB::connection(P::DB_CONNECTION);
        $objects = $db->table('netbox_macs')->whereIn('mac_address', $macs)->whereNull('valid_to')
            ->select('object', 'object_id')->distinct()->get();

        return self::refreshObjectList($objects->all());
    }

    /**
     * Search NetBox BY MAC (GET only) for MACs not in the index yet: in the endpoints + fields where the index already
     * found MACs (custom fields "cf_<name>__ie", top-level fields) and on interfaces. Found objects go into the index.
     *
     * @return array{found: int, added: int, changed: int, deleted: int}
     */
    public static function searchByMac(array $macs): array
    {
        $db = DB::connection(P::DB_CONNECTION);
        $hits = []; // "object|id" => object
        $only = self::list('netbox_mac_fields');
        // fields to search: where the index found MACs + every field whose NAME matches the MAC field setting on each
        // configured endpoint (e.g. TenantMAC2 that nobody used yet) - one sample object per endpoint, cached for a day
        $pairs = $db->table('netbox_macs')->whereNull('valid_to')->select('object', 'field')->distinct()->get()
            ->map(fn ($p) => (object) ['object' => trim($p->object, '/'), 'field' => $p->field]);
        foreach (self::list('netbox_endpoints') as $endpoint) {
            foreach (self::macFieldsOf($endpoint, $only) as $f) {
                $pairs->push((object) ['object' => trim($endpoint, '/'), 'field' => $f]);
            }
        }
        $pairs = $pairs->unique(fn ($p) => $p->object.'|'.$p->field)->values();
        $errors = [];
        foreach (array_chunk($macs, 20) as $chunk) {
            foreach ($pairs as $p) {
                if (str_starts_with($p->field, 'cf: ') && preg_match('/^[A-Za-z0-9_]+$/', $name = substr($p->field, 4))) {
                    $param = 'cf_'.$name;
                } elseif (preg_match('/^[A-Za-z0-9_]+$/', $p->field)) {
                    $param = $p->field; // top-level field, e.g. mac_address
                } else {
                    continue; // nested field - no filter for it
                }
                // exact match (a case-insensitive "__ie" is not supported for custom fields by every NetBox),
                // so every usual way of writing a MAC is sent - NetBox ORs repeated parameters
                $query = [['limit', 100], ['exclude', 'config_context']];
                foreach ($chunk as $m) {
                    foreach (self::variants($m) as $v) {
                        $query[] = [$param, $v];
                    }
                }
                try {
                    foreach (self::get($p->object, $query)['results'] ?? [] as $o) {
                        // safety: a NetBox that ignores an unknown filter returns everything -> keep only objects that
                        // really contain one of the searched MACs (in the searched fields)
                        $found = [];
                        self::scan($o, '', $found, $only);
                        if (array_intersect(array_keys($found), $chunk)) {
                            $hits[$p->object.'|'.$o['id']] = (object) ['object' => $p->object, 'object_id' => (int) $o['id']];
                        }
                    }
                } catch (RuntimeException $e) {
                    $errors[$p->object.' '.$param] = mb_substr($e->getMessage(), 0, 150); // reported in the quick check log
                }
            }
            if (PluginSettings::get('netbox_interfaces')) {
                foreach (self::query($chunk) as $list) {
                    foreach ($list as $m) {
                        $hits[$m['object'].'|'.$m['id']] = (object) ['object' => $m['object'], 'object_id' => (int) $m['id']];
                    }
                }
            }
        }

        return ['found' => count($hits), 'errors' => $errors] + self::refreshObjectList(array_values($hits));
    }

    /** Field names of an endpoint that match the MAC field setting ("cf: TenantMAC2", "mac_address" ...), cached 1 day. */
    private static function macFieldsOf(string $endpoint, array $only): array
    {
        $key = 'librefdb-history.nb-macfields.'.md5($endpoint.'|'.implode(',', $only));
        try {
            if (($c = \Illuminate\Support\Facades\Cache::get($key)) !== null) {
                return $c;
            }
        } catch (Throwable) {
        }
        $out = [];
        try {
            $o = self::get($endpoint, [['limit', 1], ['exclude', 'config_context']])['results'][0] ?? [];
            $match = fn (string $k) => ! $only || array_filter($only, fn ($p) => stripos($k, $p) !== false);
            foreach ($o as $k => $v) {
                if (is_string($k) && $k !== 'custom_fields' && ! is_array($v) && $match($k)) {
                    $out[] = $k;
                }
            }
            foreach (($o['custom_fields'] ?? []) as $k => $v) {
                if ($match((string) $k)) {
                    $out[] = 'cf: '.$k;
                }
            }
        } catch (Throwable) {
            return [];
        }
        try {
            \Illuminate\Support\Facades\Cache::put($key, $out, 86400);
        } catch (Throwable) {
        }

        return $out;
    }

    /** Usual ways of writing a MAC: AA:BB:.., aa:bb:.., AA-BB-.., aa-bb-.., aabb.ccdd.eeff, AABBCCDDEEFF, aabbccddeeff */
    public static function variants(string $hex): array
    {
        $hex = strtolower($hex);
        $c = implode(':', str_split($hex, 2));
        $d = implode('-', str_split($hex, 2));
        $dot = implode('.', str_split($hex, 4));

        return array_values(array_unique([strtoupper($c), $c, strtoupper($d), $d, $dot, strtoupper($dot), $hex, strtoupper($hex)]));
    }

    /** Re-read the given NetBox objects by ID (GET only) and write only the changes into the index. */
    private static function refreshObjectList(array $objects): array
    {
        $db = DB::connection(P::DB_CONNECTION);
        $only = self::list('netbox_mac_fields');
        self::purgeForeignFields($only);
        $now = Carbon::now();
        $stats = ['added' => 0, 'changed' => 0, 'deleted' => 0];
        foreach ($objects as $o) {
            $fresh = [];
            $alive = [];
            try {
                $obj = self::get($o->object.'/'.$o->object_id);
                $alive["$o->object|$o->object_id"] = true;
                $found = [];
                self::scan($obj, '', $found, $only);
                $d = self::describe($obj, $o->object, '');
                foreach ($found as $mac => $field) {
                    $fresh["$mac|$d[object]|$d[id]"] = ['mac_address' => $mac, 'object' => $d['object'], 'object_id' => (int) $d['id'],
                        'name' => mb_substr((string) $d['name'], 0, 255), 'tenant' => $d['tenant'], 'site' => $d['site'],
                        'role' => $d['role'], 'type' => $d['type'], 'status' => $d['status'],
                        'field' => mb_substr($field, 0, 255), 'url' => $d['url'],
                        'details' => json_encode($d['details'], JSON_UNESCAPED_UNICODE)];
                }
            } catch (RuntimeException $e) {
                if (! str_contains($e->getMessage(), 'HTTP 404')) {
                    throw $e;
                }
                // object deleted in NetBox -> $fresh stays empty -> its rows get "deleted"
            }
            $current = [];
            foreach ($db->table('netbox_macs')->where('object', $o->object)->where('object_id', $o->object_id)->whereNull('valid_to')->get() as $row) {
                $current["$row->mac_address|$row->object|$row->object_id"] = $row;
            }
            self::applyStates($fresh, $current, $now, $stats, $alive);
        }

        return $stats;
    }

    /** Test connection: returns NetBox version. */
    public static function test(): string
    {
        $status = self::get('status');

        return (string) ($status['netbox-version'] ?? 'OK');
    }

    /**
     * MAC => list of matches. Uses the cache unless $fresh.
     *
     * @param  string[]  $macs  12 hex chars
     * @return array<string, array<int, array>>
     */
    public static function lookup(array $macs, bool $fresh = false): array
    {
        $macs = array_values(array_unique(array_filter(array_map(fn ($m) => self::normalize($m), $macs))));
        $db = DB::connection(P::DB_CONNECTION);
        $result = [];
        if ($fresh) {
            self::refreshObjects($macs); // "refresh" button = current state straight from NetBox
            // MACs not in the index yet: search NetBox BY MAC (custom fields etc., GET only) - found ones go into the index
            $known = $db->table('netbox_macs')->whereIn('mac_address', $macs)->whereNull('valid_to')->whereNull('deleted_at')
                ->distinct()->pluck('mac_address')->all();
            if ($missing = array_values(array_diff($macs, $known))) {
                self::searchByMac($missing);
            }
            $db->table('netbox_cache')->whereIn('mac_address', $macs)->delete();
        }

        if (! $fresh) {
            foreach ($db->table('netbox_cache')->whereIn('mac_address', $macs)
                ->where('fetched_at', '>=', Carbon::now()->subMinutes(self::CACHE_MINUTES))->get() as $row) {
                $result[$row->mac_address] = json_decode($row->matches, true) ?: [];
            }
        }

        $missing = array_values(array_diff($macs, array_keys($result)));
        foreach (array_chunk($missing, self::BATCH) as $chunk) {
            $found = self::query($chunk);
            $now = Carbon::now();
            foreach ($chunk as $mac) {
                $result[$mac] = $found[$mac] ?? [];
                $db->table('netbox_cache')->updateOrInsert(['mac_address' => $mac],
                    ['matches' => json_encode($result[$mac]), 'fetched_at' => $now]);
            }
        }

        // MACs found anywhere in NetBox objects (index filled by librefdb:netbox-sync)
        // history: every older state with the list of what changed against the following (newer) state
        $history = [];
        $states = [];
        foreach ($db->table('netbox_macs')->whereIn('mac_address', $macs)->orderBy('first_seen')->orderBy('id')->get() as $st) {
            $states["$st->mac_address|$st->object|$st->object_id"][] = $st;
        }
        foreach ($states as $key => $list) {
            for ($i = count($list) - 2; $i >= 0; $i--) {
                $old = $list[$i];
                $new = $list[$i + 1];
                $changes = []; // only real changes: name, MAC field, fields chosen in the settings
                foreach (self::realChanges($old, $new) as [$k, $f, $t]) {
                    $changes[] = ['what' => $k, 'from' => $f, 'to' => $t];
                }
                if (! $changes) {
                    continue; // only an artefact of a plugin upgrade -> not a change
                }
                $history[$key][] = ['name' => $old->name, 'tenant' => $old->tenant, 'from' => $old->first_seen,
                    'to' => $old->valid_to, 'changes' => $changes];
            }
        }
        $rows = $db->table('netbox_macs')->whereIn('mac_address', $macs)->whereNull('valid_to')
            ->orderByRaw('deleted_at IS NOT NULL')->orderBy('name')->get();
        $nowMacs = []; // object|id => MACs the object has now (for "MAC removed, now has ...")
        $removedObjs = $rows->filter(fn ($r) => $r->deleted_at && ($r->mac_removed ?? false));
        if ($removedObjs->isNotEmpty()) {
            foreach ($db->table('netbox_macs')->whereNull('valid_to')->whereNull('deleted_at')
                ->whereIn('object_id', $removedObjs->pluck('object_id')->unique()->all())->get(['object', 'object_id', 'mac_address']) as $r) {
                $nowMacs["$r->object|$r->object_id"][] = implode(':', str_split(strtoupper($r->mac_address), 2));
            }
        }
        foreach ($rows as $row) {
            $match = ['object' => $row->object, 'id' => (int) $row->object_id, 'name' => $row->name, 'tenant' => $row->tenant,
                'site' => $row->site, 'role' => $row->role, 'type' => $row->type, 'status' => $row->status,
                'via' => $row->field, 'url' => $row->url, 'deleted' => $row->deleted_at, 'since' => $row->first_seen,
                'removed' => $row->deleted_at && ($row->mac_removed ?? false), 'now_macs' => $nowMacs["$row->object|$row->object_id"] ?? [],
                'checked' => $row->last_seen, // when this state was last confirmed by NetBox
                'details' => json_decode((string) $row->details, true) ?: [],
                'history' => $history["$row->mac_address|$row->object|$row->object_id"] ?? []];
            $dup = false;
            foreach ($result[$row->mac_address] ?? [] as $m) {
                $dup = $dup || ($m['object'] === $match['object'] && $m['id'] === $match['id']);
            }
            if (! $dup) {
                $result[$row->mac_address][] = $match;
            }
        }

        return $result;
    }

    /** MAC-looking text: 00:11:22:33:44:55, 00-11-22-33-44-55, 0011.2233.4455 (any case). */
    private const MAC_RE = '/(?<![0-9A-Fa-f])(?:(?:[0-9A-Fa-f]{2}[:\-]){5}[0-9A-Fa-f]{2}|[0-9A-Fa-f]{4}\.[0-9A-Fa-f]{4}\.[0-9A-Fa-f]{4})(?![0-9A-Fa-f])/';

    /** Attributes that make a "state" - a change of any of them is kept as history. */
    private const STATE = ['name', 'tenant', 'site', 'role', 'type', 'status', 'field', 'url', 'details'];



    /**
     * Download the configured NetBox objects (all pages, GET only) into memory, find every MAC in ANY field
     * (or only in the configured custom fields) and write ONLY the changes into the plugin DB:
     * new -> insert, changed name/tenant/... -> close old state + insert new (history), gone -> deleted_at.
     *
     * @return array{objects: int, macs: int, added: int, changed: int, deleted: int}
     */
    public static function syncIndex(): array
    {
        $db = DB::connection(P::DB_CONNECTION);
        $now = Carbon::now();
        $only = self::list('netbox_mac_fields');
        $stats = ['objects' => 0, 'macs' => 0, 'added' => 0, 'changed' => 0, 'deleted' => 0];
        $t0 = microtime(true);
        self::purgeForeignFields($only);
        $fresh = []; // "mac|object|id" => state
        $alive = []; // "object|id" of every object NetBox returned (with or without a MAC)

        foreach (self::list('netbox_endpoints') as $endpoint) {
            // 1000 per page (NetBox default max) and without config_context (NetBox renders it per device = very slow)
            $page = self::get($endpoint, [['limit', 1000], ['exclude', 'config_context']]);
            $seenPages = [];
            while (true) {
                foreach ($page['results'] ?? [] as $obj) {
                    $stats['objects']++;
                    $found = [];
                    // $only = name parts, e.g. ["mac"]: only fields whose name contains one of them (any case)
                    self::scan($obj, '', $found, $only);
                    $d = self::describe($obj, $endpoint, '');
                    $alive["$d[object]|$d[id]"] = true;
                    foreach ($found as $mac => $field) {
                        $fresh["$mac|$d[object]|$d[id]"] = ['mac_address' => $mac, 'object' => $d['object'], 'object_id' => (int) $d['id'],
                            'name' => mb_substr((string) $d['name'], 0, 255), 'tenant' => $d['tenant'], 'site' => $d['site'],
                            'role' => $d['role'], 'type' => $d['type'], 'status' => $d['status'],
                            'field' => mb_substr($field, 0, 255), 'url' => $d['url'],
                            'details' => json_encode($d['details'], JSON_UNESCAPED_UNICODE)];
                    }
                }
                $next = (string) ($page['next'] ?? '');
                // guard: stop on a repeated "next" link or an absurd number of pages
                if ($next === '' || isset($seenPages[$next]) || count($seenPages) > 10000) {
                    break;
                }
                $seenPages[$next] = true;
                // keep "exclude=config_context" on every page (NetBox normally carries it in "next")
                $page = self::get(str_contains($next, 'exclude=') ? $next : $next.(str_contains($next, '?') ? '&' : '?').'exclude=config_context');
            }
        }
        $stats['macs'] = count($fresh);
        $stats['download_s'] = round(microtime(true) - $t0, 1);
        $t1 = microtime(true);

        // current states in the plugin DB
        $current = [];
        foreach ($db->table('netbox_macs')->whereNull('valid_to')->get() as $row) {
            $current["$row->mac_address|$row->object|$row->object_id"] = $row;
        }
        self::applyStates($fresh, $current, $now, $stats, $alive);
        $db->table('netbox_cache')->delete();
        $stats['db_s'] = round(microtime(true) - $t1, 1); // live answers are rebuilt with the new index

        return $stats;
    }


    /**
     * MACs found in a field that the current setting does not search (e.g. "comments" from a time when all fields
     * were searched) were never a real assignment -> remove them from the index completely (no history, no "deleted").
     */
    private static function purgeForeignFields(array $only): void
    {
        if (! $only) {
            return;
        }
        $db = DB::connection(P::DB_CONNECTION);
        $ids = [];
        foreach ($db->table('netbox_macs')->select('id', 'field')->lazyById(5000) as $r) {
            if (! array_filter($only, fn ($p) => stripos((string) $r->field, $p) !== false)) {
                $ids[] = $r->id;
            }
        }
        foreach (array_chunk($ids, 1000) as $chunk) {
            $db->table('netbox_macs')->whereIn('id', $chunk)->delete();
        }
        if ($ids) {
            $db->table('netbox_cache')->delete();
        }
    }

    /** Write only the changes between the fresh states (from NetBox) and the current ones (plugin DB). */
    private static function applyStates(array $fresh, array $current, Carbon $now, array &$stats, array $alive = []): void
    {
        $db = DB::connection(P::DB_CONNECTION);
        $db->transaction(function () use ($db, $now, $fresh, $current, &$stats, $alive): void {
            $touch = [];
            $inserts = []; // written in bulk at the end
            foreach ($fresh as $key => $state) {
                $old = $current[$key] ?? null;
                if ($old === null) {
                    $inserts[] = $state + ['first_seen' => $now, 'last_seen' => $now];
                    $stats['added']++;
                    continue;
                }
                // history only for a REAL change: name, the MAC field, or a field chosen in the settings;
                // everything else (e.g. a date a script writes every day, counters) is refreshed in place
                $changed = (bool) self::realChanges($old, $state);
                if (! $changed) {
                    $diff = [];
                    foreach (self::STATE as $attr) {
                        if ((string) $old->{$attr} !== (string) $state[$attr]) {
                            $diff[$attr] = $state[$attr];
                        }
                    }
                    if ($diff) {
                        $db->table('netbox_macs')->where('id', $old->id)->update($diff);
                    }
                }
                if ($changed) {
                    // keep the old name/tenant/... as history
                    $db->table('netbox_macs')->where('id', $old->id)->update(['valid_to' => $now]);
                    $inserts[] = $state + ['first_seen' => $now, 'last_seen' => $now];
                    $stats['changed']++;
                } else {
                    $touch[] = $old->id; // same state; also clears deleted_at if it came back
                }
            }
            foreach (array_chunk($inserts, 500) as $rows) {
                $db->table('netbox_macs')->insert($rows);
            }
            foreach (array_chunk($touch, 1000) as $ids) {
                $db->table('netbox_macs')->whereIn('id', $ids)->update(['last_seen' => $now, 'deleted_at' => null, 'mac_removed' => false]);
            }
            // gone from NetBox -> keep, mark deleted
            // object still in NetBox but without this MAC -> "MAC removed from the object", not "deleted"
            $gone = [];
            $removed = [];
            foreach ($current as $key => $row) {
                $objAlive = isset($alive["$row->object|$row->object_id"]);
                if (! isset($fresh[$key]) && $row->deleted_at === null) {
                    $gone[] = $row->id;
                    if ($objAlive) {
                        $removed[] = $row->id;
                    }
                } elseif (! isset($fresh[$key]) && $objAlive && ! ($row->mac_removed ?? false)) {
                    $removed[] = $row->id; // fix older rows marked as deleted
                }
            }
            foreach (array_chunk($gone, 1000) as $ids) {
                $db->table('netbox_macs')->whereIn('id', $ids)->update(['deleted_at' => $now]);
            }
            foreach (array_chunk($removed, 1000) as $ids) {
                $db->table('netbox_macs')->whereIn('id', $ids)->update(['mac_removed' => true]);
            }
            $stats['deleted'] += count($gone);
        });
    }

    /** Walk any value and collect MACs with the name of the field they were found in. */
    private static function scan(mixed $value, string $path, array &$found, array $nameParts = [], bool $nameOk = false): void
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                // field name filter: once a field name matches, everything below it is searched
                $ok = $nameOk || ! $nameParts || (is_string($k) && array_filter($nameParts, fn ($p) => stripos($k, $p) !== false));
                // skip NetBox links/nested ids, keep everything else (custom fields, description, comments...)
                if (in_array($k, ['url', 'display_url', 'config_context'], true)) {
                    continue;
                }
                $name = $path === '' ? (string) $k : (is_int($k) ? $path : "$path.$k");
                if ($path === 'custom_fields') {
                    $name = "cf: $k";
                }
                self::scan($v, $name, $found, $nameParts, (bool) $ok);
            }

            return;
        }
        if (! $nameOk && $nameParts) {
            return;
        }
        if (is_string($value) && preg_match_all(self::MAC_RE, $value, $m)) {
            foreach ($m[0] as $text) {
                $mac = self::normalize($text);
                if ($mac !== null && ! isset($found[$mac])) {
                    $found[$mac] = $path;
                }
            }
        }
    }

    /** @return array<string, array<int, array>> */
    private static function query(array $macs): array
    {
        $found = [];
        $add = function (string $mac, array $match) use (&$found): void {
            foreach ($found[$mac] ?? [] as $m) {
                if ($m['object'] === $match['object'] && $m['id'] === $match['id']) {
                    return;
                }
            }
            $found[$mac][] = $match;
        };

        // 2) MAC address of interfaces -> their device
        if (PluginSettings::get('netbox_interfaces')) {
            $query = [['limit', 1000]];
            foreach ($macs as $mac) {
                $query[] = ['mac_address', self::colon($mac)];
            }
            $ifaces = self::get('dcim/interfaces', $query)['results'] ?? [];
            $deviceIds = array_values(array_unique(array_filter(array_map(fn ($i) => $i['device']['id'] ?? null, $ifaces))));
            $devices = [];
            if ($deviceIds) {
                foreach (self::get('dcim/devices', array_merge([['limit', 1000]], array_map(fn ($id) => ['id', $id], $deviceIds)))['results'] ?? [] as $d) {
                    $devices[$d['id']] = $d;
                }
            }
            foreach ($ifaces as $i) {
                $mac = self::normalize($i['mac_address'] ?? ($i['primary_mac_address']['mac_address'] ?? null));
                $dev = $devices[$i['device']['id'] ?? 0] ?? null;
                if ($mac && $dev && in_array($mac, $macs, true)) {
                    $add($mac, self::describe($dev, 'dcim/devices', 'interface: '.($i['name'] ?? '?')));
                }
            }
        }

        return $found;
    }

    private static function name(mixed $v): ?string
    {
        return is_array($v) ? ($v['display'] ?? $v['name'] ?? null) : null;
    }

    /** @var array<int, array{region: ?string, site_group: ?string}>|null  site id -> region / site group */
    private static ?array $sites = null;

    /** Region and site group of a site (NetBox shows them with the device, the device API does not return them). */
    private static function siteInfo(int $siteId): array
    {
        if (self::$sites === null) {
            self::$sites = [];
            try {
                $page = self::get('dcim/sites', [['limit', 1000]]);
                $seen = [];
                while (true) {
                    foreach ($page['results'] ?? [] as $site) {
                        self::$sites[(int) $site['id']] = ['region' => self::name($site['region'] ?? null), 'site_group' => self::name($site['group'] ?? null)];
                    }
                    $next = (string) ($page['next'] ?? '');
                    if ($next === '' || isset($seen[$next]) || count($seen) > 1000) {
                        break;
                    }
                    $seen[$next] = true;
                    $page = self::get($next);
                }
            } catch (Throwable) {
                // token without access to sites -> no region / site group
            }
        }

        return self::$sites[$siteId] ?? ['region' => null, 'site_group' => null];
    }

    /** Insert region / site group right after "site" (same order as NetBox shows them). */
    private static function withSiteInfo(array $obj): array
    {
        $siteId = (int) ($obj['site']['id'] ?? 0);
        if ($siteId === 0 || array_key_exists('region', $obj)) {
            return $obj;
        }
        $info = self::siteInfo($siteId);
        $out = [];
        foreach ($obj as $k => $v) {
            if ($k === 'site') {
                $out['region'] = $info['region'];
                $out['site_group'] = $info['site_group'];
            }
            $out[$k] = $v;
        }

        return $out;
    }

    private static function describe(array $obj, string $endpoint, string $via): array
    {
        $obj = self::withSiteInfo($obj);
        $apiUrl = (string) ($obj['url'] ?? '');

        return [
            'object' => trim($endpoint, '/'),
            'id' => $obj['id'] ?? null,
            'name' => $obj['display'] ?? $obj['name'] ?? ('#'.($obj['id'] ?? '?')),
            'tenant' => self::name($obj['tenant'] ?? null),
            'site' => self::name($obj['site'] ?? null),
            'role' => self::name($obj['role'] ?? ($obj['device_role'] ?? null)),
            'type' => self::name($obj['device_type'] ?? null),
            'status' => self::name($obj['status'] ?? null) ?? ($obj['status']['label'] ?? null),
            'via' => $via,
            // link to the NetBox web UI
            'url' => $obj['display_url'] ?? ($apiUrl !== '' ? str_replace('/api/', '/', $apiUrl) : null),
            'details' => self::details($obj),
        ];
    }

    /** Object keys that are not stored as details (technical, huge, or already separate attributes). */
    private const SKIP = ['id', 'url', 'display_url', 'display', 'name', 'config_context', 'local_context_data',
        'tenant', 'site', 'role', 'device_role', 'status', 'custom_fields'];

    /** Stored, but a change of them is not history (they change with every edit in NetBox). */
    private const VOLATILE = ['created', 'last_updated'];

    /** ALL attributes of the object as readable text (nested objects -> their name, lists -> joined). */
    private static function details(array $obj): array
    {
        $out = [];
        foreach ($obj as $key => $v) {
            if (! is_string($key) || in_array($key, self::SKIP, true)) {
                continue;
            }
            $text = self::text($v);
            if ($text !== null && $text !== '') {
                $out[$key] = mb_substr($text, 0, 255);
            }
        }
        // every custom field, also the empty ones (so they can be chosen for the NetBox column)
        foreach ((array) ($obj['custom_fields'] ?? []) as $cf => $cv) {
            $out["cf: $cf"] = mb_substr((string) (self::text($cv) ?? ''), 0, 255);
        }

        return $out;
    }

    /**
     * Value as it is compared: older plugin versions stored choice fields as raw JSON {"value":..,"label":..}
     * -> compare the label, so an upgrade is never seen as a change.
     */
    public static function norm(mixed $v): string
    {
        $v = (string) $v;
        if ($v !== '' && $v[0] === '{') {
            $j = json_decode($v, true);
            if (is_array($j)) {
                return (string) ($j['label'] ?? $j['value'] ?? $j['display'] ?? $j['name'] ?? $v);
            }
        }

        return $v;
    }

    /**
     * Real changes between two stored detail sets: a key that was not stored before (plugin now stores more fields)
     * is NOT a change, created / last_updated are ignored. Returns [key => [old, new]].
     */
    public static function detailChanges(array $old, array $new): array
    {
        $out = [];
        foreach ($new as $k => $v) {
            if (in_array($k, self::VOLATILE, true) || ! array_key_exists($k, $old)) {
                continue;
            }
            if (self::norm($old[$k]) !== self::norm($v)) {
                $out[$k] = [self::norm($old[$k]), self::norm($v)];
            }
        }
        foreach ($old as $k => $v) { // removed values
            if (! array_key_exists($k, $new) && ! in_array($k, self::VOLATILE, true) && self::norm($v) !== '') {
                $out[$k] = [self::norm($v), ''];
            }
        }

        return $out;
    }

    /** Fields chosen in the settings for an object ("dcim/devices|site" = that object only, plain "tenant" = every object). */
    public static function tracked(string $object): array
    {
        $out = [];
        foreach (self::list('netbox_columns') as $k) {
            $p = explode('|', $k, 2);
            if (count($p) === 2) {
                if (trim($p[0], '/') === trim($object, '/')) {
                    $out[] = $p[1];
                }
            } else {
                $out[] = $k;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * REAL changes between two states of a NetBox object (history / "changed"): the name, the field with the MAC
     * and the fields chosen in the settings - nothing else. [[key, from, to], ...]
     */
    public static function realChanges(object|array $old, object|array $new): array
    {
        $o = (object) $old;
        $n = (object) $new;
        $cols = ['tenant', 'site', 'role', 'type', 'status'];
        $od = json_decode((string) ($o->details ?? ''), true) ?: [];
        $nd = json_decode((string) ($n->details ?? ''), true) ?: [];
        $out = [];
        foreach (array_merge(['name', 'field'], self::tracked((string) ($n->object ?? $o->object ?? ''))) as $k) {
            [$a, $b] = in_array($k, ['name', 'field'], true) || in_array($k, $cols, true)
                ? [(string) ($o->{$k} ?? ''), (string) ($n->{$k} ?? '')]
                : [self::norm($od[$k] ?? ''), self::norm($nd[$k] ?? '')];
            if ($a !== $b && ! in_array($k, self::VOLATILE, true)) {
                $out[] = [$k, $a, $b];
            }
        }

        return $out;
    }

    /** Readable text of any NetBox value. */
    private static function text(mixed $v): ?string
    {
        if ($v === null || $v === []) {
            return null;
        }
        if (is_bool($v)) {
            return $v ? 'yes' : 'no';
        }
        if (is_scalar($v)) {
            return (string) $v;
        }
        if (is_array($v)) {
            if (array_is_list($v)) { // e.g. tags
                return implode(', ', array_filter(array_map(fn ($x) => self::text($x), $v), fn ($x) => $x !== null && $x !== ''));
            }
            // nested object: its display name, a choice ({value, label}) or an IP address
            return self::name($v) ?? ($v['label'] ?? ($v['address'] ?? ($v['value'] ?? null)));
        }

        return null;
    }
}
