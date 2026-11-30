<?php

namespace ArK761\LibreFdbHistory\Support;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Checks GitHub for a newer plugin version and runs the update in the background
 * (as the user the web server runs as - normally "librenms").
 */
class Updater
{
    public const PACKAGE = 'ark761/librefdb-history';

    public const REPO = 'ArK761/LibreFDB-History';

    /** @return array{version: string, reference: string} */
    public static function installed(): array
    {
        try {
            return [
                'version' => (string) InstalledVersions::getPrettyVersion(self::PACKAGE),
                'reference' => (string) InstalledVersions::getReference(self::PACKAGE),
            ];
        } catch (Throwable) {
            return ['version' => '?', 'reference' => ''];
        }
    }

    /**
     * Latest available version on GitHub: newest release if any, otherwise newest commit on main.
     *
     * @return array{type: string, version: string, reference: string, date: ?string, notes: string, url: string}|array{error: string}
     */
    public static function latest(bool $refresh = false): array
    {
        if ($refresh) {
            Cache::forget('librefdb-history.latest');
        }

        return Cache::remember('librefdb-history.latest', 600, function () {
            try {
                $api = 'https://api.github.com/repos/'.self::REPO;
                $release = Http::timeout(8)->acceptJson()->get("$api/releases/latest");
                if ($release->successful()) {
                    $tag = $release->json('tag_name');
                    $commit = Http::timeout(8)->acceptJson()->get("$api/commits/$tag");

                    return [
                        'type' => 'release',
                        'version' => ltrim($tag, 'v'),
                        'reference' => (string) $commit->json('sha'),
                        'date' => $release->json('published_at'),
                        'notes' => (string) $release->json('body'),
                        'url' => (string) $release->json('html_url'),
                    ];
                }

                $commit = Http::timeout(8)->acceptJson()->get("$api/commits/main");
                if ($commit->successful()) {
                    return [
                        'type' => 'commit',
                        'version' => 'dev-main',
                        'reference' => (string) $commit->json('sha'),
                        'date' => $commit->json('commit.committer.date'),
                        'notes' => (string) $commit->json('commit.message'),
                        'url' => (string) $commit->json('html_url'),
                    ];
                }

                return ['error' => 'GitHub HTTP '.$commit->status()];
            } catch (Throwable $e) {
                return ['error' => $e->getMessage()];
            }
        });
    }

    public static function updateAvailable(array $latest): bool
    {
        return empty($latest['error'])
            && ! empty($latest['reference'])
            && $latest['reference'] !== self::installed()['reference'];
    }

    /** Directory with one log file per update run. */
    public static function logDir(): string
    {
        return storage_path('logs/librefdb-history-updates');
    }

    /** Newest update log (also the legacy single log of versions <= 0.0.5). */
    public static function logFile(): string
    {
        return self::history(1)[0]['file'] ?? storage_path('logs/librefdb-history-update.log');
    }

    /** @return array{running: bool, exit: ?int, log: string} */
    public static function status(): array
    {
        return Background::status(self::logFile());
    }

    /**
     * Past update runs, newest first.
     *
     * @return array<int, array{file: string, name: string, time: int, running: bool, exit: ?int, log: string, from: string, to: string}>
     */
    public static function history(int $limit = 20): array
    {
        $files = glob(self::logDir().'/*.log') ?: [];
        $legacy = storage_path('logs/librefdb-history-update.log');
        if (is_file($legacy)) {
            $files[] = $legacy;
        }
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        $out = [];
        foreach (array_slice($files, 0, $limit) as $file) {
            $st = Background::status($file);
            preg_match('/from (\S+) to (\S+)/', $st['log'], $m);
            if (! $m && preg_match('/=== 1\/3 Download (\S+)/', $st['log'], $d)) {
                $m = [null, '?', $d[1]];
            }
            $out[] = $st + [
                'file' => $file,
                'name' => basename($file),
                'time' => (int) filemtime($file),
                'from' => $m[1] ?? '?',
                'to' => $m[2] ?? '?',
            ];
        }

        return $out;
    }

    /** Start the update in the background. */
    public static function start(string $version): bool
    {
        if (self::status()['running'] || ! preg_match('/^(dev-main|\d+\.\d+\.\d+)$/', $version)) {
            return false;
        }

        if (! is_dir(self::logDir())) {
            mkdir(self::logDir(), 0775, true);
        }
        $installed = self::installed();
        $latest = self::latest();
        $from = $installed['version'].'@'.substr($installed['reference'], 0, 7);
        $to = $version.'@'.substr((string) ($latest['reference'] ?? ''), 0, 7);

        $php = Background::php();
        Background::run([
            'echo "=== 1/3 Download '.$version.' ==="',
            "$php lnms plugin:add ".self::PACKAGE." $version",
            'echo "=== 2/3 Database update ==="',
            "$php lnms librefdb:install",
            'echo "=== 3/3 Refresh LibreNMS caches ==="',
            "$php artisan route:cache",
        ], self::logDir().'/'.date('Ymd-His').'.log', "Update from $from to $to");
        Cache::forget('librefdb-history.latest');

        return true;
    }
}
