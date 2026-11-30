<?php

namespace ArK761\LibreFdbHistory\Support;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps the plugin database schema up to date automatically
 * (no matter how the plugin was updated). Cheap: one cache read per request.
 */
class Schema
{
    public static function latestMigration(): string
    {
        $files = glob(P::MIGRATIONS_PATH.'/*.php') ?: [];
        sort($files);

        return $files ? basename(end($files), '.php') : '';
    }

    public static function ensureUpToDate(): void
    {
        $latest = self::latestMigration();
        if ($latest === '' || Cache::get('librefdb-history.schema') === $latest || Cache::has('librefdb-history.schema-failed')) {
            return;
        }

        $lock = Cache::lock('librefdb-history.migrating', 120);
        if (! $lock->get()) {
            return; // another process is migrating right now
        }

        try {
            $code = Artisan::call('librefdb:install');
            if ($code === 0) {
                Cache::forever('librefdb-history.schema', $latest);
            } else {
                Cache::put('librefdb-history.schema-failed', true, 600); // retry in 10 minutes, avoid log spam
                Log::warning('LibreFDB-History: automatic DB update failed: '.trim(Artisan::output()));
            }
        } catch (Throwable $e) {
            Cache::put('librefdb-history.schema-failed', true, 600);
            Log::warning('LibreFDB-History: automatic DB update failed: '.$e->getMessage());
        } finally {
            $lock->release();
        }
    }
}
