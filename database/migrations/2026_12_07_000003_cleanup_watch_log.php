<?php

use ArK761\LibreFdbHistory\Console\NetboxWatchCommand;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * One-time cleanup of the quick check log after 0.0.116/0.0.117:
 *  - "no change" / "not found" rows of watches started by stale FDB rows (no fresh place of the MAC in the 24 h before
 *    the check, MAC not watched any more) are removed - real changes / finds always stay;
 *  - "changed" rows get the list of what changed (all attributes, not only the name).
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        $watched = $db->table('netbox_watch')->pluck('mac_address')->merge($db->table('netbox_watch_mac')->pluck('mac_address'))->flip()->all();
        foreach ($db->table('netbox_watch_events')->whereIn('result', ['same', 'not_found'])->select('mac_address')->distinct()->pluck('mac_address') as $mac) {
            if (isset($watched[$mac])) {
                continue;
            }
            foreach ($db->table('netbox_watch_events')->where('mac_address', $mac)->whereIn('result', ['same', 'not_found'])->get(['id', 'at']) as $e) {
                $at = Carbon::parse($e->at);
                $fresh = $db->table('fdb_entries')->where('mac_address', $mac)->whereBetween('first_seen', [$at->copy()->subDay(), $at])->exists();
                if (! $fresh) {
                    $db->table('netbox_watch_events')->where('id', $e->id)->delete();
                }
            }
        }
        foreach ($db->table('netbox_watch_events')->where('result', 'changed')->where('kind', 'id')->get() as $e) {
            $at = Carbon::parse($e->at);
            $q = fn () => $db->table('netbox_macs')->where('object', $e->object)->where('object_id', $e->object_id)->where('mac_address', $e->mac_address);
            $old = $q()->whereBetween('valid_to', [$at->copy()->subMinutes(2), $at->copy()->addMinutes(2)])->orderByDesc('valid_to')->first();
            $new = $old ? $q()->where('first_seen', '>=', $old->valid_to)->orderBy('first_seen')->first() : null;
            if ($old && $new && ($d = NetboxWatchCommand::changes($old, $new))) {
                $db->table('netbox_watch_events')->where('id', $e->id)->update(['detail' => $d]);
            }
        }
    }

    public function down(): void
    {
    }
};
