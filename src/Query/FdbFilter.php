<?php

namespace ArK761\LibreFdbHistory\Query;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Search criteria for fdb_entries. All criteria can be combined.
 */
class FdbFilter
{
    public const FIELDS = ['mac', 'vendor', 'switch', 'port', 'vlan_in', 'vlan_out', 'state', 'new_days', 'older_days', 'has_vlan',
        'mac_not', 'vendor_not', 'switch_not', 'port_not', 'vlan_in_not', 'netbox', 'new_mode', 'new_from', 'new_to',
        'nbname', 'nbname_not'];

    /** Apply a criterion as-is, or negated ("everything except") when the ≠ checkbox is ticked. */
    private function maybeNot(Builder $q, string $field, \Closure $criterion): void
    {
        ($this->values[$field.'_not'] ?? '') === '1' ? $q->whereNot($criterion) : $q->where($criterion);
    }

    public array $values = [];

    public static function fromRequest(Request $request): self
    {
        $f = new self;
        foreach (self::FIELDS as $field) {
            $f->values[$field] = trim((string) $request->query($field, ''));
        }

        return $f;
    }

    public function active(): bool
    {
        return count(array_filter($this->values, fn ($v) => $v !== '')) > 0;
    }

    /** Parse "100, 200, 300-310" into [[100,100],[200,200],[300,310]]. */
    public static function vlanRanges(string $text): array
    {
        $ranges = [];
        foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (preg_match('/^(\d{1,4})-(\d{1,4})$/', $part, $m)) {
                $ranges[] = [min((int) $m[1], (int) $m[2]), max((int) $m[1], (int) $m[2])];
            } elseif (ctype_digit($part)) {
                $ranges[] = [(int) $part, (int) $part];
            }
        }

        return $ranges;
    }

    /** Apply only the VLAN include/exclude criteria. */
    public function applyVlans(Builder $q, string $column = 'vlan'): Builder
    {
        if ($in = self::vlanRanges($this->values['vlan_in'] ?? '')) {
            $this->maybeNot($q, 'vlan_in', function ($w) use ($in, $column): void {
                foreach ($in as [$a, $b]) {
                    $w->orWhereBetween($column, [$a, $b]);
                }
            });
        }
        foreach (self::vlanRanges($this->values['vlan_out'] ?? '') as [$a, $b]) {
            $q->whereNotBetween($column, [$a, $b]);
        }

        return $q;
    }

    public function apply(Builder $q): Builder
    {
        $v = $this->values;

        if ($v['mac'] !== '') {
            $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $v['mac']));
            if ($hex !== '') {
                $this->maybeNot($q, 'mac', fn ($w) => $w->where('mac_address', 'like', "%$hex%"));
            }
        }
        if ($v['vendor'] !== '') {
            $this->maybeNot($q, 'vendor', fn ($w) => self::likeAny($w, ['vendor'], $v['vendor']));
        }
        if ($v['switch'] !== '') {
            // current names + every former name of the switch (renamed / deleted switches too)
            $this->maybeNot($q, 'switch', fn ($w) => self::likeAny($w, ['device_display', 'device_sysname', 'device_hostname', 'device_ip'], $v['switch'],
                ['librenms_device_id', 'device_names', ['hostname', 'sysname', 'display', 'ip']]));
        }
        if ($v['port'] !== '') {
            $this->maybeNot($q, 'port', fn ($w) => self::likeAny($w, ['port_ifalias', 'port_ifname', 'port_ifdescr'], $v['port'],
                ['librenms_port_id', 'port_names', ['ifname', 'ifdescr', 'ifalias']]));
        }
        $this->applyVlans($q);
        if ($v['netbox'] === 'yes' || $v['netbox'] === 'no') {
            // MAC is (not) in the NetBox index: current state, not deleted in NetBox
            $exists = fn ($e) => $e->selectRaw('1')->from('netbox_macs')
                ->whereColumn('netbox_macs.mac_address', 'fdb_entries.mac_address')
                ->whereNull('netbox_macs.valid_to')->whereNull('netbox_macs.deleted_at');
            $v['netbox'] === 'yes' ? $q->whereExists($exists) : $q->whereNotExists($exists);
        }
        if ($v['nbname'] !== '') {
            // name of the NetBox object of the MAC (current and older names, also deleted ones), * = any characters
            $like = '%'.str_replace(['\\', '%', '_', '*'], ['\\\\', '\\%', '\\_', '%'], mb_strtolower($v['nbname'])).'%';
            $this->maybeNot($q, 'nbname', fn ($w) => $w->whereExists(fn ($e) => $e->selectRaw('1')->from('netbox_macs')
                ->whereColumn('netbox_macs.mac_address', 'fdb_entries.mac_address')
                ->whereRaw('LOWER(netbox_macs.name) LIKE ?', [$like])));
        }
        if ($v['has_vlan'] === '1') {
            $q->where('vlan', '>', 0); // hide MACs without VLAN
        }
        if ($v['state'] === 'online') {
            $q->where('is_online', 1);
        } elseif ($v['state'] === 'offline') {
            $q->where('is_online', 0);
        }
        // "new" = first seen in a period: calendar from - to (one day: from = to); legacy "new_days" still works
        $since = null;
        $until = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['new_from'])) {
            $since = Carbon::parse($v['new_from'])->startOfDay();
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['new_to'])) {
            $until = Carbon::parse($v['new_to'])->endOfDay();
        }
        if (! $since && ! $until && $v['new_days'] !== '' && ctype_digit($v['new_days'])) {
            $since = (int) $v['new_days'] === 0 ? Carbon::today() : Carbon::now()->subDays((int) $v['new_days']);
        }
        if (($since || $until) && $v['new_mode'] === 'all') {
            // ALL = everything that was online at some moment of the period (old, new and moved)
            $q->whereExists(fn ($e) => $e->selectRaw('1')->from('fdb_segments AS seg')
                ->whereColumn('seg.fdb_entry_id', 'fdb_entries.id')->where('seg.state', 'online')
                ->when($until, fn ($w) => $w->where('seg.started_at', '<=', $until))
                ->when($since, fn ($w) => $w->where(fn ($x) => $x->whereNull('seg.ended_at')->orWhere('seg.ended_at', '>=', $since))));
        } elseif ($since || $until) {
            $q->when($since, fn ($w) => $w->where('first_seen', '>=', $since))
                ->when($until, fn ($w) => $w->where('first_seen', '<=', $until)); // new at this place
            if ($v['new_mode'] === 'mac') {
                // completely new MAC: never seen anywhere before the period
                $before = $since ?? Carbon::create(1970);
                $q->whereNotExists(fn ($e) => $e->selectRaw('1')->from('fdb_entries AS older')
                    ->whereColumn('older.mac_address', 'fdb_entries.mac_address')
                    ->where('older.first_seen', '<', $before));
                // ONE row per MAC: only its very first place (not its later places in the same period)
                $q->whereNotExists(fn ($e) => $e->selectRaw('1')->from('fdb_entries AS earlier')
                    ->whereColumn('earlier.mac_address', 'fdb_entries.mac_address')
                    ->where(fn ($w) => $w->whereColumn('earlier.first_seen', '<', 'fdb_entries.first_seen')
                        ->orWhere(fn ($x) => $x->whereColumn('earlier.first_seen', 'fdb_entries.first_seen')->whereColumn('earlier.id', '<', 'fdb_entries.id'))));
            }
        }
        if ($v['older_days'] !== '' && ctype_digit($v['older_days'])) {
            $q->where('last_seen', '<', Carbon::now()->subDays((int) $v['older_days']));
        }

        return $q;
    }

    /** Case-insensitive "contains" search in any of the columns; * = any characters. */
    private static function likeAny(Builder $q, array $columns, string $text, ?array $history = null): void
    {
        $like = '%'.str_replace(['\\', '%', '_', '*'], ['\\\\', '\\%', '\\_', '%'], mb_strtolower($text)).'%';
        $q->where(function ($w) use ($columns, $like, $history): void {
            foreach ($columns as $col) {
                $w->orWhereRaw("LOWER(COALESCE($col, '')) LIKE ?", [$like]);
            }
            if ($history) {
                [$key, $table, $histColumns] = $history;
                $w->orWhereIn(new \Illuminate\Database\Query\Expression("COALESCE($key, 0)"), function ($sub) use ($key, $table, $histColumns, $like): void {
                    $sub->select($key)->from($table)->where(function ($h) use ($histColumns, $like): void {
                        foreach ($histColumns as $col) {
                            $h->orWhereRaw("LOWER($col) LIKE ?", [$like]);
                        }
                    });
                });
            }
        });
    }

    /** Query string of the active criteria (for links / pagination). */
    public function query(): array
    {
        return array_filter($this->values, fn ($v) => $v !== '');
    }
}
