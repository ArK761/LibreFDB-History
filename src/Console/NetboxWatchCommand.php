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
            $stats = ['added' => 0, 'changed' => 0, 'deleted' => 0, 'found' => 0];
            if ($macs) {
                $stats = NetBox::refreshObjects($macs) + ['found' => 0];
                $db->table('netbox_cache')->whereIn('mac_address', $macs)->delete();
            }
            // MACs not in NetBox yet: search BY MAC; found ones move to the watch-by-ID list
            $new = (int) PluginSettings::get('netbox_watch_mac') ? $db->table('netbox_watch_mac')->pluck('mac_address')->all() : [];
            if ($new) {
                $r = NetBox::searchByMac($new);
                $stats['found'] = $r['found'];
                $stats['added'] += $r['added'];
                $now = Carbon::now();
                foreach ($db->table('netbox_macs')->whereIn('mac_address', $new)->whereNull('valid_to')->whereNull('deleted_at')
                    ->get(['object', 'object_id', 'mac_address']) as $o) {
                    $db->table('netbox_watch')->insertOrIgnore(['object' => $o->object, 'object_id' => $o->object_id,
                        'mac_address' => $o->mac_address, 'reason' => 'new_mac', 'since' => $now]);
                    $db->table('netbox_watch_mac')->where('mac_address', $o->mac_address)->delete();
                    $db->table('netbox_cache')->where('mac_address', $o->mac_address)->delete();
                }
            }
            Cache::put(self::LAST, ['at' => Carbon::now()->toDateTimeString(), 'objects' => $db->table('netbox_watch')->count(),
                'macs' => $db->table('netbox_watch_mac')->count()] + $stats, 86400);
            $this->info('NetBox quick check: '.count($macs).' MAC(s) by ID, '.count($new).' by MAC (found '.$stats['found'].'), changed '.$stats['changed']);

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
