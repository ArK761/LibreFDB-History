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
        'retention_days' => 0,       // 0 = keep forever
        'timeline_range' => '7d',    // 24h | 7d | 30d
        'update_check' => 1,         // 1 = check GitHub for new version
    ];

    public const OPTIONS = [
        'language' => ['auto', 'en', 'sk'],
        'sync_interval' => [5, 10, 15, 30, 60],
        'timeline_range' => ['24h', '7d', '30d'],
        'update_check' => [0, 1],
    ];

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
                : (is_numeric($value) && (int) $value >= 0 && (int) $value <= 36500);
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
