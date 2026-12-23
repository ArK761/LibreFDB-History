<?php

namespace ArK761\LibreFdbHistory\Support;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Plugin's own settings, stored in librefdb_history.settings.
 */
class PluginSettings
{
    /** Default values and allowed options of every setting. */
    public const DEFAULTS = [
        'language' => 'auto',        // auto (= LibreNMS user language) | en | sk
        'sync_interval' => 5,        // minutes
        'sync_offset' => 0,          // start minute: interval 5 + offset 4 => :04 :09 :14 ...
        'retention_days' => 0,       // 0 = keep forever
        'timeline_range' => '7d',    // 24h | 7d | 30d
        'update_check' => 1,         // 1 = check GitHub for new version
        'skip_no_vlan' => 0,
        'skip_own_macs' => 1,                // 1 = ignore MACs of the switches' own ports (LibreNMS ports.ifPhysAddress)
        'offline_after' => 20,
        'skip_port_alias' => '',             // keywords, one per line: MAC on a port whose description contains one = ignored + deleted
        'install_deadline' => 3,
        'install_service' => 'info',         // known MAC that IS in NetBox (PC in for repair): case (counted in the audit) | info
        'install_no_netbox' => 'case',       // known MAC that is NOT in NetBox: case (alert) | info             // installation ports: days for a new MAC to show up elsewhere and in NetBox
        // NetBox (read only)
        'netbox_url' => '',                  // e.g. https://netbox.example.com
        'netbox_token' => '',                // read-only API token (never shown in full)
        'netbox_mac_fields' => 'mac',        // search only fields whose NAME contains this text (case-insensitive); empty = anywhere
        'netbox_endpoints' => 'dcim/devices/', // objects to search, comma separated
        'netbox_interfaces' => 1,            // also search MAC on interfaces (dcim/interfaces/?mac_address=)
        'netbox_verify_ssl' => 1,
        'netbox_vlans' => 0,                 // 1 = VLAN names + VLAN groups from NetBox (by the switch's site / group scope)
        'netbox_refresh' => 60,
        // NetBox quick check after an FDB change - KNOWN MACs (already in NetBox, checked by object ID, light settings)
        'netbox_watch' => 0,                 // minutes between checks (0 = off)
        'netbox_watch_on' => 'move_sw,move_port,vlan,port_name,switch_name,new_mac', // FDB changes that start the quick check
        'netbox_watch_until' => 'refresh',   // refresh = until the next full NetBox refresh | cycles = N full NetBox refresh cycles
        'netbox_watch_cycles' => 1,          // number of full NetBox refresh cycles (always at most until the end of the day)
        // UNKNOWN MACs (not in NetBox yet, searched BY MAC)
        'netbox_watch_mac' => 0,             // 1 = search NetBox by MAC for MACs not in NetBox yet
        'netbox_watch_mac_every' => 5,       // minutes between searches
        'netbox_watch_mac_until' => '4',    // how long an unknown MAC is searched: 2 | 4 | 8 (hours) | eod
        'netbox_watch_mac_cycles' => 1,
        'netbox_watch_mac_skip' => '',       // VLANs never searched by MAC (e.g. hotspot): "422, 900-910"
        'hotspot_vlans' => '',               // hotspot VLANs for the cleanup (e.g. "422, 900-910")
        'hotspot_keep_days' => 183,          // cleanup keeps this many days back from today (rolling)
        'soho_keyword' => '',                // MultiPort ports: description contains this text (a small switch is known to be behind)
        'soho_ignore' => '',                 // ports with these words in the description are not watched in the SOHO tab (one per line, e.g. Wi-Fi)
        'soho_ignore_sw' => '',              // switches whose name contains one of these words are not watched in the SOHO tab (one per line, e.g. AGG)
        'soho_skip_install' => 0,            // 1 = ports marked as installation ports (already watched in that tab) are not checked in the SOHO tab
        'soho_speeds' => '100,1000',         // link speeds (Mb/s) checked for "link up, no MAC"
        'soho_nomac_minutes' => 60,          // no MAC at least this long = reported
        'soho_min_macs' => 2,                // MACs online at once = several MACs on a port
        'soho_days' => 30,                   // how far back the several-MACs search looks
        'netbox_columns' => 'tenant',        // NetBox attributes shown in the NetBox column (comma separated)              // minutes between NetBox index refreshes       // minutes without being seen -> offline (FDB collected every ~10 min => 2 missed)         // 1 = do not import FDB rows without VLAN (VLAN 0 / empty)
    ];

    public const OPTIONS = [
        'language' => ['auto', 'en', 'sk'],
        'sync_interval' => [5, 10, 15, 30, 60],
        'timeline_range' => ['24h', '7d', '30d'],
        'update_check' => [0, 1],
        'skip_no_vlan' => [0, 1],
        'skip_own_macs' => [0, 1],
        'soho_skip_install' => [0, 1],
        'netbox_interfaces' => [0, 1],
        'netbox_verify_ssl' => [0, 1],
        'netbox_vlans' => [0, 1],
        'netbox_watch' => [0, 1, 2, 5, 10, 15, 30, 60],
        'netbox_watch_mac' => [0, 1],
        'install_service' => ['case', 'info'],
        'install_no_netbox' => ['case', 'info'],
        'netbox_watch_until' => ['refresh', 'cycles'],
        'netbox_watch_mac_every' => [1, 2, 5, 10, 15, 20, 25, 30, 60],
        'netbox_watch_mac_until' => ['2', '4', '8', 'eod'],
        'sync_offset' => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29,
            30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 42, 43, 44, 45, 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59],
    ];

    /** Free text settings: validation pattern. */
    public const TEXT = [
        'netbox_url' => '#^(https?://[^\s"\'<>]{1,250})?$#i',
        'netbox_token' => '#^[\x21-\x7E]{0,300}$#', // any visible ASCII character
        'netbox_mac_fields' => '#^[A-Za-z0-9_, ]{0,300}$#',
        'netbox_endpoints' => '#^[A-Za-z0-9_/,\- ]{0,500}$#',
        'netbox_columns' => '#^[A-Za-z0-9_:,.|/\- ]{0,2000}$#',
        'netbox_watch_on' => '#^((move_sw|move_port|vlan|port_name|switch_name|new_mac)(,|$))*$#',
        'netbox_watch_mac_skip' => '#^[0-9 ,\-]{0,500}$#',
        'hotspot_vlans' => '#^[0-9 ,\-]{0,500}$#',
        'soho_keyword' => '#^[^\x00-\x1F<>]{0,100}$#u',
        'soho_ignore_sw' => '#^[^\x00-\x09\x0B\x0C\x0E-\x1F<>]{0,2000}$#u',
        'soho_speeds' => '#^[0-9,]{0,40}$#',
        'soho_ignore' => '#^[^\x00-\x09\x0B\x0C\x0E-\x1F<>]{0,2000}$#u',
        'skip_port_alias' => '#^[^\x00-\x09\x0B\x0C\x0E-\x1F]{0,2000}$#u', // any text, < > allowed (LINK <<)
    ];

    /**
     * End of watching for a change now ($kind id = known MAC, mac = unknown MAC): null = until the next full NetBox
     * refresh. "cycles" = N full NetBox refresh cycles (netbox_refresh minutes each) - computed NOW, so a later change
     * of the NetBox refresh interval does not touch MACs already watched. Never past midnight.
     */
    public static function watchUntil(string $kind = 'id'): ?\Illuminate\Support\Carbon
    {
        $pre = $kind === 'mac' ? 'netbox_watch_mac_' : 'netbox_watch_';
        $u = (string) self::get($pre.'until');
        $now = \Illuminate\Support\Carbon::now();
        $end = match (true) {
            $u === 'eod' => $now->copy()->endOfDay(),
            $u === 'cycles' => $now->copy()->addMinutes(max(1, (int) self::get($pre.'cycles')) * max(5, (int) self::get('netbox_refresh'))),
            ctype_digit($u) => $now->copy()->addHours((int) $u),
            default => null,
        };

        return $end?->min($now->copy()->endOfDay());
    }

    /** Interval (minutes) of the quick check for known (id) / unknown (mac) MACs, 0 = off. */
    public static function watchEvery(string $kind = 'id'): int
    {
        return $kind === 'mac' ? ((int) self::get('netbox_watch_mac') ? max(1, (int) self::get('netbox_watch_mac_every')) : 0) : (int) self::get('netbox_watch');
    }

    /** Keywords of "skip_port_alias" (one per line, empty lines ignored). */
    public static function portAliasKeywords(): array
    {
        return self::splitKeywords((string) self::get('skip_port_alias'))['ok'];
    }

    /**
     * Fool-proof keywords: invisible characters (non-breaking / zero-width spaces, tabs) and spaces at both ends
     * are removed; a line that is then empty, shorter than 3 characters or without any letter / digit
     * (e.g. " ", "-", "<<") is NOT used - it would match far too many ports.
     *
     * @return array{ok: string[], ignored: string[]}
     */
    public static function splitKeywords(string $text): array
    {
        $out = ['ok' => [], 'ignored' => []];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $k = preg_replace('/[\x{00A0}\x{2000}-\x{200F}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}\t]/u', ' ', $line) ?? $line;
            $k = trim($k);
            if ($k === '') {
                continue;
            }
            if (mb_strlen($k) < 3 || ! preg_match('/[\p{L}\p{N}]/u', $k)) {
                $out['ignored'][] = $k;
                continue;
            }
            if (! in_array($k, $out['ok'], true)) {
                $out['ok'][] = $k;
            }
        }

        return $out;
    }

    /** Limits of free numeric settings. */
    public const MIN = ['offline_after' => 1, 'netbox_refresh' => 5, 'netbox_watch_cycles' => 1, 'netbox_watch_mac_cycles' => 1, 'install_deadline' => 1, 'hotspot_keep_days' => 1, 'soho_nomac_minutes' => 1, 'soho_min_macs' => 2, 'soho_days' => 1];

    public const MAX = ['offline_after' => 10080, 'netbox_refresh' => 10080, 'netbox_watch_cycles' => 24, 'netbox_watch_mac_cycles' => 24, 'install_deadline' => 365, 'hotspot_keep_days' => 3650, 'soho_nomac_minutes' => 10080, 'soho_min_macs' => 50, 'soho_days' => 365]; // 1 week in minutes

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            $stored = [];
            try {
                $stored = DB::connection(P::DB_CONNECTION)->table('settings')->pluck('value', 'key')->all();
            } catch (Throwable) {
                // plugin DB not installed yet -> defaults
            }
            self::$cache = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
            // older choices ("until the refresh", "N cycles", 1 h) no longer exist for unknown MACs
            $mu = (string) self::$cache['netbox_watch_mac_until'];
            if (! in_array($mu, self::OPTIONS['netbox_watch_mac_until'], true)) {
                self::$cache['netbox_watch_mac_until'] = $mu === '1' ? '2' : '4';
            }
            $token = (string) self::$cache['netbox_token'];
            if (str_starts_with($token, 'enc:')) {
                try {
                    self::$cache['netbox_token'] = Crypt::decryptString(substr($token, 4));
                } catch (Throwable) {
                    self::$cache['netbox_token'] = ''; // APP_KEY changed -> token must be entered again
                }
            }
        }

        return self::$cache;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /** Validate and save. Returns list of keys that were rejected. */
    public static function save(array $input): array
    {
        $rejected = [];
        $now = now();
        foreach (self::DEFAULTS as $key => $default) {
            if (! array_key_exists($key, $input)) {
                continue;
            }
            $value = is_array($input[$key]) ? implode(',', array_filter($input[$key], 'strlen')) : $input[$key]; // checkbox list
            $value = is_string($value) ? trim($value) : $value;
            if ($key === 'skip_port_alias' && is_string($value) && self::splitKeywords($value)['ignored']) {
                $rejected[] = $key; // fool-proof: a bad line (only spaces, < 3 characters, no letter / digit) = not saved
                continue;
            }
            if ($key === 'netbox_token' && $value === '') {
                continue; // empty = keep the stored token (it is never sent back to the browser)
            }
            if ($key === 'netbox_token' && is_string($value)) {
                // pasted together with the scheme ("Bearer nbt_..." / "Token ...") -> keep the token only
                // invisible characters from copy & paste: (non-breaking) spaces, zero-width, BOM, line breaks
                $value = preg_replace('/[\s\x{00A0}\x{2000}-\x{200F}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+/u', ' ', $value) ?? $value;
                $value = preg_replace('/^\s*(Bearer|Token)\s+/i', '', trim($value));
                $value = trim(str_replace(' ', '', $value), '"\'`'); // spaces, quotes from copy & paste
            }
            if ($key === 'netbox_token' && is_string($value) && preg_match('/[*•●]{3,}/u', $value)) {
                $rejected[] = 'netbox_token_masked'; // a masked copy ("****") is not the token
                continue;
            }
            if ($key === 'netbox_token' && $value === '-') {
                $value = ''; // "-" = delete token
            }
            if (isset(self::TEXT[$key])) {
                if (! is_string($value) || ! preg_match(self::TEXT[$key], $value)) {
                    $rejected[] = $key;
                    continue;
                }
                // the NetBox token is stored ENCRYPTED with the LibreNMS APP_KEY
                $stored = $key === 'netbox_token'
                    ? ($value === '' ? '' : 'enc:'.Crypt::encryptString($value))
                    : rtrim($value, '/');
                DB::connection(P::DB_CONNECTION)->table('settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $stored, 'updated_at' => $now, 'created_at' => $now]
                );
                continue;
            }
            $valid = isset(self::OPTIONS[$key])
                ? in_array((string) $value, array_map('strval', self::OPTIONS[$key]), true)
                : (ctype_digit((string) $value) && (int) $value >= (self::MIN[$key] ?? 0) && (int) $value <= (self::MAX[$key] ?? 36500));
            if (! $valid) {
                $rejected[] = $key;
                continue;
            }
            DB::connection(P::DB_CONNECTION)->table('settings')->updateOrInsert(
                ['key' => $key],
                ['value' => (string) $value, 'updated_at' => $now, 'created_at' => $now]
            );
        }
        self::$cache = null;

        return $rejected;
    }

    /** Cron expression of the automatic synchronization, e.g. "4-59/5 * * * *". */
    public static function syncCron(): string
    {
        $interval = max(1, (int) self::get('sync_interval'));
        $offset = ((int) self::get('sync_offset')) % min($interval, 60);

        return $interval >= 60 ? "$offset * * * *" : "$offset-59/$interval * * * *";
    }

    /** Minutes of the hour when the synchronization runs, e.g. [4, 9, 14, ...]. */
    public static function syncMinutes(): array
    {
        $interval = max(1, (int) self::get('sync_interval'));
        $offset = ((int) self::get('sync_offset')) % min($interval, 60);

        return $interval >= 60 ? [$offset] : range($offset, 59, $interval);
    }

    /** Next automatic synchronization time. */
    public static function nextSync(): ?\Illuminate\Support\Carbon
    {
        try {
            $next = (new \Cron\CronExpression(self::syncCron()))->getNextRunDate(now(), 0, false);

            return \Illuminate\Support\Carbon::instance($next);
        } catch (Throwable) {
            return null;
        }
    }

    /** Language used by the plugin UI. */
    public static function locale(): string
    {
        $lang = self::get('language');
        if (in_array($lang, ['en', 'sk'], true)) {
            return $lang;
        }

        return str_starts_with(app()->getLocale(), 'sk') ? 'sk' : 'en';
    }
}
