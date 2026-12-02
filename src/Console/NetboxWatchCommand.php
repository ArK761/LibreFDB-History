<?php

namespace ArK761\LibreFdbHistory\Console;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use ArK761\LibreFdbHistory\Support\NetBox;
use ArK761\LibreFdbHistory\Support\PluginSettings;
use ArK761\LibreFdbHistory\Support\Schema;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * NetBox quick check: re-read (GET by ID) only the NetBox objects on the watch list - objects of MACs that changed
 * in the FDB - every "netbox_watch" minutes, until the next full NetBox refresh clears the list.
 */
class NetboxWatchCommand extends Command
{
    protected $signature = 'librefdb:netbox-watch';

    protected $description = 'LibreFDB-History: quick NetBox check of objects whose MAC changed in the FDB (read only)';

    public const LAST = 'librefdb-history.netbox-watch-last';

    public function handle(): int
    {
        Schema::ensureUpToDate();
        $every = (int) PluginSettings::get('netbox_watch');
        if ($every <= 0 || ! NetBox::enabled()) {
            return self::SUCCESS;
        }
        $last = Cache::get(self::LAST);
        if ($last && Carbon::parse($last['at'])->greaterThan(Carbon::now()->subMinutes($every)->addSeconds(20))) {
            return self::SUCCESS; // not yet
        }
        $lock = Cache::lock('librefdb-history.netbox-watch', 600);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $db = DB::connection(P::DB_CONNECTION);
            $macs = $db->table('netbox_watch')->distinct()->pluck('mac_address')->all();
            $stats = ['added' => 0, 'changed' => 0, 'deleted' => 0];
            if ($macs) {
                $stats = NetBox::refreshObjects($macs);
                $db->table('netbox_cache')->whereIn('mac_address', $macs)->delete();
            }
            Cache::put(self::LAST, ['at' => Carbon::now()->toDateTimeString(), 'objects' => $db->table('netbox_watch')->count()] + $stats, 86400);
            $this->info('NetBox quick check: '.count($macs).' MAC(s), changed '.$stats['changed']);

            return self::SUCCESS;
        } catch (Throwable $e) {
            Cache::put(self::LAST, ['at' => Carbon::now()->toDateTimeString(), 'error' => mb_substr($e->getMessage(), 0, 300)], 86400);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
