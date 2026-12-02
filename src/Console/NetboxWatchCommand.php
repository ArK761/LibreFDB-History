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
        $every = PluginSettings::watchEvery('id');
        $everyMac = PluginSettings::watchEvery('mac');
        if (($every <= 0 && $everyMac <= 0) || ! NetBox::enabled()) {
            return self::SUCCESS;
        }
        // runs every minute; a row is due when its own interval (or the global one) has passed since its last check
        $lock = Cache::lock('librefdb-history.netbox-watch', 600);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $db = DB::connection(P::DB_CONNECTION);
            $run = Carbon::now();
            $events = []; // per-MAC log of this check
            // watching with an end time: finished ones are dropped
            $db->table('netbox_watch')->whereNotNull('until')->where('until', '<', $run)->delete();
            $db->table('netbox_watch_mac')->whereNotNull('until')->where('until', '<', $run)->delete();
            $due = fn ($q, int $def) => $q->where(fn ($w) => $w->whereNull('checked_at')
                ->orWhereRaw('TIMESTAMPDIFF(SECOND, checked_at, ?) >= COALESCE(every, ?) * 60 - 20', [$run, max(1, $def)]));
            $macs = $every > 0 || $db->table('netbox_watch')->whereNotNull('every')->exists()
                ? $due($db->table('netbox_watch'), $every)->distinct()->pluck('mac_address')->all() : [];
            if (! $macs && ! ($everyMac > 0 && $due($db->table('netbox_watch_mac'), $everyMac)->exists())) {
                return self::SUCCESS; // nothing due this minute
            }
            $stats = ['added' => 0, 'changed' => 0, 'deleted' => 0, 'found' => 0];
            if ($macs) {
                $stats = NetBox::refreshObjects($macs) + ['found' => 0];
                $db->table('netbox_cache')->whereIn('mac_address', $macs)->delete();
                // result per watched object: a new state since this run = changed, no current state = gone
                foreach ($db->table('netbox_watch')->whereIn('mac_address', $macs)->get() as $w) {
                    $cur = $db->table('netbox_macs')->where('object', $w->object)->where('object_id', $w->object_id)
                        ->where('mac_address', $w->mac_address)->whereNull('valid_to')->first(['first_seen', 'deleted_at']);
                    $result = ! $cur || $cur->deleted_at ? 'gone' : (Carbon::parse($cur->first_seen)->gte($run) ? 'changed' : 'same');
                    $db->table('netbox_watch')->where('object', $w->object)->where('object_id', $w->object_id)
                        ->update(['checked_at' => $run, 'result' => $result]);
                    $name = $db->table('netbox_macs')->where('object', $w->object)->where('object_id', $w->object_id)
                        ->where('mac_address', $w->mac_address)->orderByDesc('id')->value('name');
                    $detail = null;
                    if ($result === 'changed') { // what changed: every attribute (name, tenant, site, status ... all details)
                        $q = fn () => $db->table('netbox_macs')->where('object', $w->object)->where('object_id', $w->object_id)->where('mac_address', $w->mac_address);
                        $old = $q()->whereNotNull('valid_to')->orderByDesc('valid_to')->first();
                        $new = $q()->whereNull('valid_to')->first();
                        $detail = $old && $new ? self::changes($old, $new) : null;
                    }
                    $events[] = ['at' => $run, 'mac_address' => $w->mac_address, 'kind' => 'id', 'object' => $w->object,
                        'object_id' => $w->object_id, 'name' => $name, 'result' => $result, 'detail' => $detail];
                }
            }
            // MACs not in NetBox yet: search BY MAC; found ones move to the watch-by-ID list
            $new = $everyMac > 0 ? $due($db->table('netbox_watch_mac'), $everyMac)->pluck('mac_address')->all() : [];
            if ($new) {
                $r = NetBox::searchByMac($new);
                $stats['found'] = $r['found'];
                $stats['added'] += $r['added'];
                foreach ($db->table('netbox_macs')->whereIn('mac_address', $new)->whereNull('valid_to')->whereNull('deleted_at')
                    ->get(['object', 'object_id', 'mac_address']) as $o) {
                    $db->table('netbox_watch')->insertOrIgnore(['object' => $o->object, 'object_id' => $o->object_id,
                        'mac_address' => $o->mac_address, 'reason' => 'new_mac', 'since' => $run, 'checked_at' => $run, 'result' => 'found',
                        'until' => PluginSettings::watchUntil('id'), 'every' => $every > 0 ? null : 5]); // continues as a KNOWN MAC
                    $db->table('netbox_watch_mac')->where('mac_address', $o->mac_address)->delete();
                    $db->table('netbox_cache')->where('mac_address', $o->mac_address)->delete();
                    $events[] = ['at' => $run, 'mac_address' => $o->mac_address, 'kind' => 'mac', 'object' => $o->object,
                        'object_id' => $o->object_id, 'name' => $db->table('netbox_macs')->where('object', $o->object)->where('object_id', $o->object_id)
                            ->whereNull('valid_to')->value('name'), 'result' => 'found', 'detail' => null];
                }
                $db->table('netbox_watch_mac')->whereIn('mac_address', $new)->update(['checked_at' => $run, 'result' => 'not_found']);
                foreach ($db->table('netbox_watch_mac')->whereIn('mac_address', $new)->pluck('mac_address') as $m) {
                    $events[] = ['at' => $run, 'mac_address' => $m, 'kind' => 'mac', 'object' => null, 'object_id' => null,
                        'name' => null, 'result' => 'not_found', 'detail' => null];
                }
            }
            $db->table('netbox_watch_log')->insert(['at' => $run, 'by_id' => count($macs), 'by_mac' => count($new),
                'found' => $stats['found'], 'changed' => $stats['changed']]);
            $db->table('netbox_watch_log')->where('at', '<', Carbon::now()->subDays(30))->delete();
            foreach (array_chunk($events, 500) as $chunk) {
                $db->table('netbox_watch_events')->insert($chunk);
            }
            $db->table('netbox_watch_events')->where('at', '<', Carbon::now()->subDays(30))->delete();
            Cache::put(self::LAST, ['at' => $run->toDateTimeString(), 'objects' => $db->table('netbox_watch')->count(),
                'macs' => $db->table('netbox_watch_mac')->count()] + $stats, 86400);
            $this->info('NetBox quick check: '.count($macs).' MAC(s) by ID, '.count($new).' by MAC (found '.$stats['found'].'), changed '.$stats['changed']);

            return self::SUCCESS;
        } catch (Throwable $e) {
            Cache::put(self::LAST, ['at' => Carbon::now()->toDateTimeString(), 'error' => mb_substr($e->getMessage(), 0, 300)], 86400);
            try {
                DB::connection(P::DB_CONNECTION)->table('netbox_watch_log')->insert(['at' => Carbon::now(), 'error' => mb_substr($e->getMessage(), 0, 300)]);
            } catch (Throwable) {
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    /** "Name: A → B; Site: X → Y; …" between two stored states of a NetBox object. */
    public static function changes(object $old, object $new): ?string
    {
        $out = [];
        foreach (['name' => 'Name', 'tenant' => 'Tenant', 'site' => 'Site', 'role' => 'Role', 'type' => 'Type', 'status' => 'Status', 'field' => 'Field'] as $k => $label) {
            if ((string) ($old->{$k} ?? '') !== (string) ($new->{$k} ?? '')) {
                $out[] = $label.': '.(($old->{$k} ?? '') === '' ? '—' : $old->{$k}).' → '.(($new->{$k} ?? '') === '' ? '—' : $new->{$k});
            }
        }
        $labels = \ArK761\LibreFdbHistory\Support\T::fields();
        foreach (NetBox::detailChanges(json_decode((string) $old->details, true) ?: [], json_decode((string) $new->details, true) ?: []) as $k => [$f, $t]) {
            $out[] = ($labels[$k] ?? $k).': '.($f === null || $f === '' ? '—' : $f).' → '.($t === null || $t === '' ? '—' : $t);
        }

        return $out ? mb_substr(implode('; ', $out), 0, 500) : null;
    }
}
