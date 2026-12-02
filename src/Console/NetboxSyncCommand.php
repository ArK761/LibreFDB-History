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

/** Refresh the NetBox MAC index (NetBox is only read). Runs from the scheduler; skips until "netbox_refresh" minutes passed. */
class NetboxSyncCommand extends Command
{
    protected $signature = 'librefdb:netbox-sync {--force : run now, ignore the refresh interval}';

    protected $description = 'LibreFDB-History: download NetBox objects (read only) and index the MAC addresses found in them';

    public function handle(): int
    {
        Schema::ensureUpToDate();
        if (! NetBox::enabled()) {
            $this->line('NetBox is not configured.');

            return self::SUCCESS;
        }

        $db = DB::connection(P::DB_CONNECTION);
        $last = $db->table('netbox_syncs')->where('status', 'ok')->orderByDesc('id')->value('started_at');
        $every = max(5, (int) PluginSettings::get('netbox_refresh'));
        if (! $this->option('force') && $last && Carbon::parse($last)->greaterThan(Carbon::now()->subMinutes($every))) {
            return self::SUCCESS; // not yet
        }

        $lock = Cache::lock('librefdb-history.netbox-sync', 3600);
        if (! $lock->get()) {
            $this->warn('Another NetBox synchronization is running.');

            return self::SUCCESS;
        }

        $id = $db->table('netbox_syncs')->insertGetId(['started_at' => Carbon::now(), 'status' => 'running']);
        try {
            $st = NetBox::syncIndex();
            // full refresh done -> quick checks "until the next full refresh" end (timed ones keep going)
\ArK761\LibreFdbHistory\Support\InstallPorts::refresh(); // installation ports: in NetBox now?
                        $db->table('netbox_watch')->whereNull('until')->delete();
            $db->table('netbox_watch_mac')->whereNull('until')->delete();
            $timing = "NetBox API {$st['download_s']} s, DB {$st['db_s']} s";
            if ((int) PluginSettings::get('netbox_vlans')) {
                $t = microtime(true);
                $v = \ArK761\LibreFdbHistory\Support\NetBoxVlans::sync();
                $timing .= "; VLAN: $v[vlans] (".round(microtime(true) - $t, 1)." s), switch+VLAN: $v[resolved] OK, $v[ambiguous] ambiguous, $v[not_found] not found";
            }
            unset($st['download_s'], $st['db_s']);
            $db->table('netbox_syncs')->where('id', $id)->update(['status' => 'ok', 'finished_at' => Carbon::now(), 'message' => $timing] + $st);
            $this->info($timing);
            $this->info("NetBox: $st[objects] objects, $st[macs] MACs; added $st[added], changed $st[changed], deleted $st[deleted]");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $db->table('netbox_syncs')->where('id', $id)->update(['status' => 'error', 'finished_at' => Carbon::now(), 'message' => mb_substr($e->getMessage(), 0, 2000)]);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
