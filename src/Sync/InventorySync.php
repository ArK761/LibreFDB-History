<?php

namespace ArK761\LibreFdbHistory\Sync;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Keeps plugin copies of LibreNMS devices and ports (identified by LibreNMS ID) with the
 * history of their names. A rename updates the names on all FDB entries of that device/port
 * and stores the old name. Devices/ports deleted in LibreNMS get deleted_at and stay.
 * LibreNMS is only read.
 */
class InventorySync
{
    private Connection $db;

    public array $stats = ['devices_renamed' => 0, 'devices_deleted' => 0, 'ports_renamed' => 0];

    public function __construct()
    {
        $this->db = DB::connection(P::DB_CONNECTION);
    }

    public function run(Carbon $now): array
    {
        $this->devices($now);
        $this->ports($now);

        return $this->stats;
    }

    private function devices(Carbon $now): void
    {
        $libre = DB::connection()->table('devices')->select(['device_id', 'hostname', 'sysName', 'display', 'ip'])->get();
        $mine = $this->db->table('devices')->get()->keyBy('librenms_device_id');
        $seen = [];

        foreach ($libre as $d) {
            $id = (int) $d->device_id;
            $seen[$id] = true;
            $names = [
                'hostname' => (string) $d->hostname,
                'sysname' => $d->sysName ?: null,
                'display' => ($d->display ?? '') !== '' ? $d->display : null,
                'ip' => FdbSync::ip($d->ip, (string) $d->hostname),
            ];
            $old = $mine[$id] ?? null;

            if ($old === null) {
                $this->db->table('devices')->insert(['librenms_device_id' => $id, 'first_seen' => $now, 'last_seen' => $now] + $names);
                $this->db->table('device_names')->insert(['librenms_device_id' => $id, 'valid_from' => $now] + $names);
                continue;
            }

            $changed = $old->hostname !== $names['hostname'] || $old->sysname !== $names['sysname']
                || $old->display !== $names['display'] || $old->ip !== $names['ip'];

            $this->db->table('devices')->where('librenms_device_id', $id)
                ->update(['last_seen' => $now, 'deleted_at' => null] + $names);

            if ($changed) {
                $this->stats['devices_renamed']++;
                $this->db->table('device_names')->where('librenms_device_id', $id)->whereNull('valid_to')->update(['valid_to' => $now]);
                $this->db->table('device_names')->insert(['librenms_device_id' => $id, 'valid_from' => $now] + $names);
                // current names on all FDB entries of this device (history keeps the old ones)
                $this->db->table('fdb_entries')->where('librenms_device_id', $id)->update([
                    'device_hostname' => $names['hostname'],
                    'device_sysname' => $names['sysname'],
                    'device_display' => $names['display'],
                    'device_ip' => $names['ip'],
                ]);
            }
        }

        foreach ($mine as $id => $old) {
            if (! isset($seen[$id]) && $old->deleted_at === null) {
                $this->stats['devices_deleted']++;
                $this->db->table('devices')->where('librenms_device_id', $id)->update(['deleted_at' => $now]);
                $this->db->table('device_names')->where('librenms_device_id', $id)->whereNull('valid_to')->update(['valid_to' => $now]);
            }
        }

        // Devices known only from old FDB entries (deleted before this version): keep a record of them too.
        $this->db->statement("
            INSERT INTO devices (librenms_device_id, hostname, sysname, display, ip, first_seen, last_seen, deleted_at)
            SELECT e.librenms_device_id, MAX(e.device_hostname), MAX(e.device_sysname), MAX(e.device_display), MAX(e.device_ip),
                   MIN(e.first_seen), MAX(e.last_seen), MAX(e.last_seen)
            FROM fdb_entries e LEFT JOIN devices d ON d.librenms_device_id = e.librenms_device_id
            WHERE d.librenms_device_id IS NULL AND e.librenms_device_id IS NOT NULL
            GROUP BY e.librenms_device_id");
    }

    private function ports(Carbon $now): void
    {
        $mine = [];
        foreach ($this->db->table('ports')->select(['librenms_port_id', 'ifname', 'ifdescr', 'ifalias', 'deleted_at'])->lazyById(10000, 'librenms_port_id') as $p) {
            $mine[(int) $p->librenms_port_id] = [$p->ifname, $p->ifdescr, $p->ifalias, $p->deleted_at];
        }
        $seen = [];
        $touch = [];

        $query = DB::connection()->table('ports')->select(['port_id', 'device_id', 'ifIndex', 'ifName', 'ifDescr', 'ifAlias']);
        foreach ($query->lazyById(10000, 'port_id') as $p) {
            $id = (int) $p->port_id;
            $seen[$id] = true;
            $names = ['ifname' => $p->ifName, 'ifdescr' => $p->ifDescr, 'ifalias' => $p->ifAlias];
            $old = $mine[$id] ?? null;

            if ($old === null) {
                $this->db->table('ports')->insert([
                    'librenms_port_id' => $id, 'librenms_device_id' => (int) $p->device_id, 'ifindex' => $p->ifIndex,
                    'first_seen' => $now, 'last_seen' => $now,
                ] + $names);
                $this->db->table('port_names')->insert(['librenms_port_id' => $id, 'valid_from' => $now] + $names);
                continue;
            }

            if ([$old[0], $old[1], $old[2]] !== [$names['ifname'], $names['ifdescr'], $names['ifalias']]) {
                $this->stats['ports_renamed']++;
                $this->db->table('ports')->where('librenms_port_id', $id)->update(['last_seen' => $now, 'deleted_at' => null] + $names);
                $this->db->table('port_names')->where('librenms_port_id', $id)->whereNull('valid_to')->update(['valid_to' => $now]);
                $this->db->table('port_names')->insert(['librenms_port_id' => $id, 'valid_from' => $now] + $names);
                $this->db->table('fdb_entries')->where('librenms_port_id', $id)->update([
                    'port_ifname' => (string) ($names['ifname'] ?? $names['ifdescr'] ?? ''),
                    'port_ifdescr' => $names['ifdescr'],
                    'port_ifalias' => $names['ifalias'],
                ]);
            } else {
                $touch[] = $id;
            }
        }

        foreach (array_chunk($touch, 5000) as $chunk) {
            $this->db->table('ports')->whereIn('librenms_port_id', $chunk)->update(['last_seen' => $now, 'deleted_at' => null]);
        }

        $gone = array_keys(array_filter($mine, fn ($p, $id) => $p[3] === null && ! isset($seen[$id]), ARRAY_FILTER_USE_BOTH));
        foreach (array_chunk($gone, 5000) as $chunk) {
            $this->db->table('ports')->whereIn('librenms_port_id', $chunk)->update(['deleted_at' => $now]);
            $this->db->table('port_names')->whereIn('librenms_port_id', $chunk)->whereNull('valid_to')->update(['valid_to' => $now]);
        }
    }
}
