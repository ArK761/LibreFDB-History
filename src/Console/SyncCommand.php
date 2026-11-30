<?php

namespace ArK761\LibreFdbHistory\Console;

use ArK761\LibreFdbHistory\Support\Schema;
use ArK761\LibreFdbHistory\Sync\FdbSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SyncCommand extends Command
{
    protected $signature = 'librefdb:sync';

    protected $description = 'LibreFDB-History: read FDB from LibreNMS and write history into the plugin database';

    public function handle(): int
    {
        Schema::ensureUpToDate();

        $lock = Cache::lock('librefdb-history.sync', 1800);
        if (! $lock->get()) {
            $this->warn('Another synchronization is running.');

            return self::SUCCESS;
        }

        try {
            (new FdbSync)->run(fn (string $m) => $this->info($m));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
