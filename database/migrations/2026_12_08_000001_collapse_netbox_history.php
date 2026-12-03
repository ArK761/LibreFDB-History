<?php

use ArK761\LibreFdbHistory\Support\NetBox;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * One-time cleanup (0.0.120): NetBox history keeps only REAL changes (name, MAC field, fields chosen in the settings).
 * Neighbouring states of the same object + MAC that differ only in other fields (a date a script writes every day,
 * counters ...) are merged into one: the first time is kept, the values of the newer state are kept.
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        // first the quick check log: "changed" only where a real change happened (recomputed by the new rule)
        foreach ($db->table('netbox_watch_events')->where('result', 'changed')->where('kind', 'id')->get() as $e) {
            $at = \Illuminate\Support\Carbon::parse($e->at);
            $q = fn () => $db->table('netbox_macs')->where('object', $e->object)->where('object_id', $e->object_id)->where('mac_address', $e->mac_address);
            $old = $q()->whereBetween('valid_to', [$at->copy()->subMinutes(2), $at->copy()->addMinutes(2)])->orderByDesc('valid_to')->first();
            $new = $old ? $q()->where('first_seen', '>=', $old->valid_to)->orderBy('first_seen')->first() : null;
            $d = $old && $new ? \ArK761\LibreFdbHistory\Console\NetboxWatchCommand::changes($old, $new) : null;
            $db->table('netbox_watch_events')->where('id', $e->id)->update($d ? ['detail' => $d] : ['result' => 'same', 'detail' => null]);
        }
        $groups = $db->table('netbox_macs')->groupBy('object', 'object_id', 'mac_address')->havingRaw('COUNT(*) > 1')
            ->select('object', 'object_id', 'mac_address')->get();
        foreach ($groups as $g) {
            $rows = $db->table('netbox_macs')->where('object', $g->object)->where('object_id', $g->object_id)->where('mac_address', $g->mac_address)
                ->orderBy('first_seen')->orderBy('id')->get()->values();
            $keep = $rows[0];
            for ($i = 1; $i < count($rows); $i++) {
                $next = $rows[$i];
                if (! NetBox::realChanges($keep, $next)) {
                    // same real state: the newer row takes over, starting at the older row's time
                    $db->table('netbox_macs')->where('id', $next->id)->update(['first_seen' => $keep->first_seen]);
                    $db->table('netbox_macs')->where('id', $keep->id)->delete();
                    $next->first_seen = $keep->first_seen;
                }
                $keep = $next;
            }
        }
    }

    public function down(): void
    {
    }
};
