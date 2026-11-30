<?php

namespace ArK761\LibreFdbHistory\Support;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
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
        'offline_after' => 20,       // minutes without being seen -> offline (FDB collected every ~10 min => 2 missed)         // 1 = do not import FDB rows without VLAN (VLAN 0 / empty)
    ];

    public const OPTIONS = [
        'language' => ['auto', 'en', 'sk'],
        'sync_interval' => [5, 10, 15, 30, 60],
        'timeline_range' => ['24h', '7d', '30d'],
        'update_check' => [0, 1],
        'skip_no_vlan' => [0, 1],
        'sync_offset' => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29,
            30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 42, 43, 44, 45, 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59],
    ];

    /** Limits of free numeric settings. */
    public const MIN = ['offline_after' => 1];

    public const MAX = ['offline_after' => 10080]; // 1 week in minutes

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
            $value = $input[$key];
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
