<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Stricter cleanup (0.0.119): a move counts only if the MAC was really ONLINE at the new place - an online piece of
 * its timeline started around the start of the watching. Watches (not set by hand) and their "no change" /
 * "not found" log rows without such a real online move are removed. Real changes / finds stay.
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    private function onlineStart($db, string $mac, Carbon $from, Carbon $to): bool
    {
        return $db->table('fdb_segments')->join('fdb_entries', 'fdb_entries.id', '=', 'fdb_segments.fdb_entry_id')
            ->where('fdb_entries.mac_address', $mac)->where('fdb_segments.state', 'online')
            ->whereBetween('fdb_segments.started_at', [$from, $to])->exists();
    }

    private function onlineAt($db, string $mac, Carbon $at): bool
    {
        return $db->table('fdb_segments')->join('fdb_entries', 'fdb_entries.id', '=', 'fdb_segments.fdb_entry_id')
            ->where('fdb_entries.mac_address', $mac)->where('fdb_segments.state', 'online')->where('fdb_segments.started_at', '<=', $at)
            ->where(fn ($w) => $w->whereNull('fdb_segments.ended_at')->orWhere('fdb_segments.ended_at', '>=', $at))->exists();
    }

    public function up(): void
    {
        $db = DB::connection($this->connection);
        foreach (['netbox_watch', 'netbox_watch_mac'] as $table) {
            foreach ($db->table($table)->where('custom', false)->get() as $w) {
                $since = Carbon::parse($w->since);
                $real = in_array($w->reason, ['port_name', 'switch_name'], true)
                    ? $this->onlineAt($db, $w->mac_address, $since)
                    : $this->onlineStart($db, $w->mac_address, $since->copy()->subMinutes(70), $since->copy()->addMinutes(5));
                if (! $real) {
                    $q = $db->table($table)->where('mac_address', $w->mac_address);
                    if ($table === 'netbox_watch') {
                        $q->where('object', $w->object)->where('object_id', $w->object_id);
                    }
                    $q->delete();
                }
            }
        }
        $watched = $db->table('netbox_watch')->pluck('mac_address')->merge($db->table('netbox_watch_mac')->pluck('mac_address'))->flip()->all();
        foreach ($db->table('netbox_watch_events')->whereIn('result', ['same', 'not_found'])->select('mac_address')->distinct()->pluck('mac_address') as $mac) {
            if (isset($watched[$mac])) {
                continue;
            }
            foreach ($db->table('netbox_watch_events')->where('mac_address', $mac)->whereIn('result', ['same', 'not_found'])->get(['id', 'at']) as $e) {
                $at = Carbon::parse($e->at);
                if (! $this->onlineStart($db, $mac, $at->copy()->subDay(), $at)) {
                    $db->table('netbox_watch_events')->where('id', $e->id)->delete();
                }
            }
        }
    }

    public function down(): void
    {
    }
};
