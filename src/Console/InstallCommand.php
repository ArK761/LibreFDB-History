<?php

namespace ArK761\LibreFdbHistory\Console;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

/**
 * Creates the plugin database (if allowed) and runs the plugin migrations.
 * The migration log table is kept in the plugin database, NOT in the LibreNMS database.
 */
class InstallCommand extends Command
{
    protected $signature = 'librefdb:install';

    protected $description = 'LibreFDB-History: create own database and run migrations';

    public function handle(): int
    {
        $cfg = config('librefdb-history.connection');
        $db = $cfg['database'];

        if (! preg_match('/^[A-Za-z0-9_]+$/', $db)) {
            $this->error("Invalid database name: $db");

            return self::FAILURE;
        }

        $this->info("1/2 Database `$db` ...");
        if (! $this->databaseExists($cfg) && ! $this->createDatabase($cfg)) {
            $user = $cfg['username'];
            $this->error("Database `$db` does not exist and user '$user' cannot create it.");
            $this->line('Ask the MariaDB admin to run (one time):');
            $this->line("  CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
            $this->line("  GRANT ALL PRIVILEGES ON $db.* TO '$user'@'localhost';");
            $this->line('Then run this command again.');

            return self::FAILURE;
        }
        $this->info('    OK');

        $this->info('2/2 Migrations ...');
        DB::purge(P::DB_CONNECTION);

        return $this->call('migrate', [
            '--database' => P::DB_CONNECTION,
            '--path' => realpath(P::MIGRATIONS_PATH),
            '--realpath' => true,
            '--force' => true,
        ]);
    }

    private function serverPdo(array $cfg): PDO
    {
        $dsn = $cfg['unix_socket']
            ? "mysql:unix_socket={$cfg['unix_socket']}"
            : "mysql:host={$cfg['host']};port={$cfg['port']}";

        return new PDO($dsn, $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    private function databaseExists(array $cfg): bool
    {
        $stmt = $this->serverPdo($cfg)->prepare('SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
        $stmt->execute([$cfg['database']]);

        return (bool) $stmt->fetchColumn();
    }

    private function createDatabase(array $cfg): bool
    {
        try {
            $this->serverPdo($cfg)->exec("CREATE DATABASE `{$cfg['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            return true;
        } catch (Throwable $e) {
            $this->warn('    '.$e->getMessage());

            return false;
        }
    }
}
