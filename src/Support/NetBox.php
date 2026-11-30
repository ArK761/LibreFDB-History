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
    private static function get(string $path, array $query = []): array
    {
        $token = (string) PluginSettings::get('netbox_token');
        $qs = implode('&', array_map(fn ($p) => rawurlencode($p[0]).'='.rawurlencode((string) $p[1]), $query));
        $url = self::base().'/api/'.trim($path, '/').'/'.($qs !== '' ? '?'.$qs : '');

        $response = Http::timeout(10)
            ->withOptions(['verify' => (bool) PluginSettings::get('netbox_verify_ssl')])
            ->withHeaders([
                // NetBox v2 tokens (nbt_<key>.<token>) use "Bearer", legacy v1 tokens use "Token"
                'Authorization' => (str_starts_with($token, 'nbt_') || str_contains($token, '.') ? 'Bearer ' : 'Token ').$token,
                'Accept' => 'application/json',
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('NetBox HTTP '.$response->status().' ('.trim($path, '/').')');
        }

        return (array) $response->json();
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

        return $result;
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

        // 1) custom field(s) on the configured objects, case-insensitive exact ("__ie")
        foreach (self::list('netbox_endpoints') as $endpoint) {
            foreach (self::list('netbox_mac_fields') as $field) {
                $query = [['limit', 1000]];
                foreach ($macs as $mac) {
                    $query[] = ["cf_{$field}__ie", self::colon($mac)];
                }
                try {
                    $results = self::get($endpoint, $query)['results'] ?? [];
                } catch (RuntimeException $e) {
                    if (! str_contains($e->getMessage(), 'HTTP 400')) {
                        throw $e;
                    }
                    // NetBox without "__ie" on this field: ask for lower and UPPER case explicitly
                    $query = [['limit', 1000]];
                    foreach ($macs as $mac) {
                        $query[] = ["cf_$field", self::colon($mac)];
                        $query[] = ["cf_$field", strtoupper(self::colon($mac))];
                    }
                    $results = self::get($endpoint, $query)['results'] ?? [];
                }
                foreach ($results as $obj) {
                    $mac = self::normalize($obj['custom_fields'][$field] ?? null);
                    if ($mac && in_array($mac, $macs, true)) {
                        $add($mac, self::describe($obj, $endpoint, "cf: $field"));
                    }
                }
            }
        }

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

    private static function describe(array $obj, string $endpoint, string $via): array
    {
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
        ];
    }
}
