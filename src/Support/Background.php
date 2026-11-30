<?php

namespace ArK761\LibreFdbHistory\Support;

/** Runs a shell script in the background (as the current user, e.g. librenms) and logs its output. */
class Background
{
    public const DONE_MARKER = '__LIBREFDB_EXIT__';

    public static function php(): string
    {
        return PHP_BINARY && ! str_contains(PHP_BINARY, 'fpm') ? PHP_BINARY : 'php';
    }

    /** @param  string[]  $steps  shell commands, run in base_path(), stop on first failure */
    public static function run(array $steps, string $logFile, string $title): void
    {
        $base = base_path();
        $home = function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? $base) : $base;
        $script = 'cd '.escapeshellarg($base).' && { '.implode(' && ', $steps).'; }; echo "'.self::DONE_MARKER.' $?"';
        $env = 'HOME='.escapeshellarg($home).' PATH=/usr/local/bin:/usr/bin:/bin COMPOSER_NO_INTERACTION=1';

        file_put_contents($logFile, '['.date('Y-m-d H:i:s')."] $title\n");
        exec("$env nohup sh -c ".escapeshellarg($script).' >> '.escapeshellarg($logFile).' 2>&1 &');
    }

    /** @return array{running: bool, exit: ?int, log: string} */
    public static function status(string $logFile, int $maxSeconds = 1800): array
    {
        if (! is_file($logFile)) {
            return ['running' => false, 'exit' => null, 'log' => ''];
        }
        $log = (string) file_get_contents($logFile);
        // also accept the marker written by versions <= 0.0.3
        if (preg_match('/__LIBREFDB_(?:UPDATE_)?EXIT__ (\d+)/', $log, $m)) {
            return ['running' => false, 'exit' => (int) $m[1], 'log' => $log];
        }
        $running = time() - filemtime($logFile) < $maxSeconds;

        return ['running' => $running, 'exit' => $running ? null : 1, 'log' => $log];
    }
}
