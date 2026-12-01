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
     * Uses the public Atom feeds of github.com (NOT api.github.com, which allows only 60 requests/hour).
     *
     * @return array{type: string, version: string, reference: string, date: ?string, notes: string, url: string}|array{error: string}
     */
    public static function latest(bool $refresh = false): array
    {
        if ($refresh) {
            Cache::forget('librefdb-history.latest');
        }

        $cached = Cache::get('librefdb-history.latest');
        if ($cached !== null) {
            return $cached;
        }

        $result = self::fetchLatest();
        // errors are cached shortly only, so "Check now" can retry soon
        Cache::put('librefdb-history.latest', $result, isset($result['error']) ? 60 : 600);

        return $result;
    }

    private static function fetchLatest(): array
    {
        $web = 'https://github.com/'.self::REPO;

        try {
            try {
                $release = self::firstEntry("$web/releases.atom");
            } catch (Throwable) {
                $release = null; // releases feed not reachable -> fall back to commits
            }
            if ($release !== null) {
                $tag = basename($release['link']);

                return [
                    'type' => 'release',
                    'version' => ltrim($tag, 'v'),
                    'reference' => $tag,
                    'date' => $release['updated'],
                    'notes' => trim(strip_tags(html_entity_decode($release['content']))),
                    'url' => $release['link'],
                ];
            }

            $commit = self::firstEntry("$web/commits/main.atom");
            // the Atom feed is cached by GitHub for a while; the git refs are always current (no API limit)
            $head = self::headCommit();
            if ($commit !== null && $head !== null && ! str_starts_with($head, basename($commit['link']))) {
                $commit = ['link' => "$web/commit/$head", 'updated' => null, 'content' => '', 'title' => ''];
            }
            if ($commit === null && $head !== null) {
                $commit = ['link' => "$web/commit/$head", 'updated' => null, 'content' => '', 'title' => ''];
            }
            if ($commit !== null) {
                return [
                    'type' => 'commit',
                    'version' => 'dev-main',
                    'reference' => basename($commit['link']),
                    'date' => $commit['updated'],
                    'notes' => trim(html_entity_decode(strip_tags($commit['content'] ?: $commit['title']))),
                    'url' => $commit['link'],
                ];
            }

            return ['error' => 'GitHub feed is empty'];
        } catch (Throwable $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /** Current commit of "main" straight from git (smart HTTP refs, read only), null if not reachable. */
    private static function headCommit(): ?string
    {
        try {
            $r = Http::timeout(8)->get('https://github.com/'.self::REPO.'.git/info/refs', ['service' => 'git-upload-pack']);
            if ($r->successful() && preg_match('#([0-9a-f]{40}) refs/heads/main#', $r->body(), $m)) {
                return $m[1];
            }
        } catch (Throwable) {
        }

        return null;
    }

    /** @return array{title: string, link: string, updated: string, content: string}|null */
    private static function firstEntry(string $url): ?array
    {
        $response = Http::timeout(8)->withHeaders(['Accept' => 'application/atom+xml', 'Cache-Control' => 'no-cache'])
            ->get($url, ['t' => time()]); // bypass caches on the way
        if (! $response->successful()) {
            if ($response->status() === 404) {
                return null;
            }
            throw new \RuntimeException("GitHub HTTP {$response->status()} ($url)");
        }

        $xml = @simplexml_load_string($response->body());
        if ($xml === false || ! isset($xml->entry[0])) {
            return null;
        }
        $e = $xml->entry[0];

        return [
            'title' => trim((string) $e->title),
            'link' => (string) $e->link['href'],
            'updated' => (string) $e->updated,
            'content' => (string) $e->content,
        ];
    }

    public static function updateAvailable(array $latest): bool
    {
        if (! empty($latest['error']) || empty($latest['reference'])) {
            return false;
        }
        $installed = self::installed();

        // release: compare tags (v0.1.0), commit: compare commit hashes
        return $latest['type'] === 'release'
            ? ltrim($installed['version'], 'v') !== $latest['version']
            : $latest['reference'] !== $installed['reference'];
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
            // stale Composer metadata would report "Nothing to modify" -> clear it first (never fatal)
            "($php scripts/composer_wrapper.php clear-cache || composer clear-cache || true)",
            "$php lnms plugin:add ".self::PACKAGE." $version",
            'echo "=== 2/3 Database update ==="',
            "$php lnms librefdb:install",
            'echo "=== 3/3 Refresh LibreNMS caches ==="',
            "$php artisan route:cache",
            // composer keeps the file times from GitHub -> compiled Blade views would look "newer" and stay stale
            "$php artisan view:clear",
        ], self::logDir().'/'.date('Ymd-His').'.log', "Update from $from to $to");
        Cache::forget('librefdb-history.latest');

        return true;
    }
}
