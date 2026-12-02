<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * One-time cleanup after the fix in 0.0.116: watches that were started by old, stale LibreNMS FDB rows are removed
 * (not set by hand). A move / VLAN change is real only if the MAC got a FRESH place around the start of the watching;
 * a port / switch rename only if the MAC is online.
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        foreach (['netbox_watch', 'netbox_watch_mac'] as $table) {
            foreach ($db->table($table)->where('custom', false)->get() as $w) {
                $since = Carbon::parse($w->since);
                $real = in_array($w->reason, ['port_name', 'switch_name'], true)
                    ? $db->table('fdb_entries')->where('mac_address', $w->mac_address)->where('is_online', 1)->exists()
                    : $db->table('fdb_entries')->where('mac_address', $w->mac_address)
                        ->whereBetween('first_seen', [$since->copy()->subMinutes(70), $since->copy()->addMinutes(5)])->exists();
                if (! $real) {
                    $q = $db->table($table)->where('mac_address', $w->mac_address);
                    if ($table === 'netbox_watch') {
                        $q->where('object', $w->object)->where('object_id', $w->object_id);
                    }
                    $q->delete();
                }
            }
        }
    }

    public function down(): void
    {
    }
};
