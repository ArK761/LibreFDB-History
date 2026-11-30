<?php

namespace ArK761\LibreFdbHistory\Http\Controllers;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use ArK761\LibreFdbHistory\Query\FdbFilter;
use ArK761\LibreFdbHistory\Support\Background;
use ArK761\LibreFdbHistory\Support\PluginSettings;
use ArK761\LibreFdbHistory\Support\Updater;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Single entry point of the plugin UI. Tabs are selected by ?tab=...
 * (one URL only, so LibreNMS route cache never breaks on plugin updates).
 */
class HistoryController extends Controller
{
    public const TABS = [
        'overview' => 'fa-dashboard',
        'search' => 'fa-search',
        'stats' => 'fa-bar-chart',
        'sync' => 'fa-refresh',
        'updates' => 'fa-cloud-download',
        'settings' => 'fa-cog',
    ];

    public function index(Request $request)
    {
        $tab = $request->query('tab', 'overview');
        if (! array_key_exists($tab, self::TABS)) {
            $tab = 'overview';
        }

        if ($request->isMethod('post')) {
            return $this->post($request, $tab);
        }

        // predictive search suggestions (switch / port / vendor) from the plugin DB
        if (in_array($request->query('suggest'), ['switch', 'port', 'vendor', 'mac', 'vlan'], true)) {
            return response()->json($this->suggest($request->query('suggest'), (string) $request->query('q', ''), (string) $request->query('switch', '')));
        }

        // lightweight status for background polling (no page reload / flicker)
        if ($request->query('poll') === 'update') {
            return response()->json(['running' => Updater::status()['running']]);
        }
        if ($request->query('poll') === 'state') {
            return response()->json(['state' => $this->dataState()]);
        }
        if ($request->query('poll') === 'sync') {
            return response()->json(['running' => self::syncStatus()['running']]);
        }

        $data = [
            'tab' => $tab,
            'tabs' => self::TABS,
            'version' => P::VERSION,
            'settings' => PluginSettings::all(),
            'options' => PluginSettings::OPTIONS,
            'isAdmin' => (bool) $request->user()?->can('admin'),
            'status' => session('librefdb_status'),
            'nextSync' => PluginSettings::nextSync(),
            'headerRun' => $this->lastRun(),
            'dataState' => $this->dataState(),
        ];

        if ($tab === 'overview') {
            $data += $this->overview($request);
        }

        if ($tab === 'settings') {
            try {
                $data['noVlanCount'] = DB::connection(P::DB_CONNECTION)->table('fdb_entries')->where('vlan', 0)->count();
            } catch (Throwable) {
                $data['noVlanCount'] = 0;
            }
            $data['deletedCount'] = session('librefdb_count');
        }

        if ($tab === 'sync') {
            $data += $this->syncData();
        }

        if ($tab === 'search') {
            $data += $this->search($request);
        }

        if ($tab === 'stats') {
            $data += $this->stats($request);
        }

        if ($tab === 'updates') {
            $data['installed'] = Updater::installed();
            $data['latest'] = PluginSettings::get('update_check') ? Updater::latest() : ['error' => 'disabled'];
            $data['available'] = Updater::updateAvailable($data['latest']);
            $data['update'] = Updater::status();
            $data['history'] = Updater::history();
        }

        return view(P::PLUGIN_NAME.'::layout', $data);
    }

    private function post(Request $request, string $tab)
    {
        if (! $request->user()?->can('admin')) {
            abort(403);
        }
        $back = redirect(url('plugin/librefdb-history').'?tab='.$tab);

        if ($tab === 'settings' && $request->input('action') === 'delete_no_vlan') {
            // ONLY the plugin database (librefdb connection). LibreNMS database is never written to.
            $deleted = DB::connection(P::DB_CONNECTION)->table('fdb_entries')->where('vlan', 0)->delete(); // segments: ON DELETE CASCADE

            return $back->with('librefdb_status', 'deleted_no_vlan')->with('librefdb_count', $deleted);
        }

        if ($tab === 'settings') {
            $rejected = PluginSettings::save($request->only(array_keys(PluginSettings::DEFAULTS)));

            return $back->with('librefdb_status', $rejected ? 'error' : 'saved');
        }

        if ($tab === 'sync' && $request->input('action') === 'run') {
            if (! self::syncStatus()['running']) {
                Background::run([Background::php().' lnms librefdb:sync'], self::syncLog(), 'Manual synchronization');
            }

            return $back->with('librefdb_status', 'sync_started');
        }

        if ($tab === 'updates') {
            if ($request->input('action') === 'check') {
                Updater::latest(true);

                return $back;
            }
            if ($request->input('action') === 'update') {
                $latest = Updater::latest();
                $ok = empty($latest['error']) && Updater::start($latest['version']);

                return $back->with('librefdb_status', $ok ? 'update_started' : 'update_failed');
            }
        }

        return $back;
    }

    public static function syncLog(): string
    {
        return storage_path('logs/librefdb-history-sync-manual.log');
    }

    public static function syncStatus(): array
    {
        return Background::status(self::syncLog(), 1800);
    }

    private function overview(Request $request): array
    {
        try {
            $db = DB::connection(P::DB_CONNECTION);
            $today = Carbon::today();
            $counts = [
                'total' => $db->table('fdb_entries')->count(),
                'online' => $db->table('fdb_entries')->where('is_online', 1)->count(),
                'offline' => $db->table('fdb_entries')->where('is_online', 0)->count(),
                'new_today' => $db->table('fdb_entries')->where('first_seen', '>=', $today)->count(),
            ];
            $entries = $db->table('fdb_entries')
                ->orderByDesc('is_online')->orderByDesc('last_seen')
                ->paginate(50)
                ->appends(['tab' => 'overview']);
            $lastRun = $db->table('sync_runs')->orderByDesc('id')->first();

            return ['counts' => $counts, 'entries' => $entries, 'lastRun' => $lastRun, 'dbError' => null, 'deviceInfo' => self::deviceInfo($entries)];
        } catch (Throwable $e) {
            return ['counts' => [], 'entries' => null, 'lastRun' => null, 'dbError' => $e->getMessage(), 'deviceInfo' => []];
        }
    }

    private function search(Request $request): array
    {
        $filter = FdbFilter::fromRequest($request);
        $entries = null;
        $error = null;
        if ($filter->active()) {
            try {
                $entries = $filter->apply(DB::connection(P::DB_CONNECTION)->table('fdb_entries'))
                    ->orderByDesc('is_online')->orderByDesc('last_seen')
                    ->paginate(100)
                    ->appends(['tab' => 'search'] + $filter->query());
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return ['filter' => $filter->values, 'entries' => $entries, 'dbError' => $error, 'deviceInfo' => $entries ? self::deviceInfo($entries) : []];
    }

    private function stats(Request $request): array
    {
        $filter = FdbFilter::fromRequest($request);
        $days = (int) $request->query('days', 30);
        $days = in_array($days, [1, 7, 30, 90, 365, 0], true) ? $days : 30;
        // calendar range (from - to) has priority over the quick period
        $from = self::date($request->query('date_from'));
        $to = self::date($request->query('date_to'));
        if ($from || $to) {
            $periodFrom = $from?->startOfDay();
            $periodTo = $to?->endOfDay();
        } else {
            $periodFrom = $days > 0 ? Carbon::now()->subDays($days) : null;
            $periodTo = null;
        }

        try {
            $db = DB::connection(P::DB_CONNECTION);

            $vlans = $filter->applyVlans($db->table('fdb_entries')->where('is_online', 1))
                ->select('vlan', $db->raw('MAX(vlan_name) AS vlan_name'),
                    $db->raw('COUNT(DISTINCT mac_address) AS macs'),
                    $db->raw('COUNT(DISTINCT device_hostname) AS switches'))
                ->groupBy('vlan')->orderByDesc('macs')->limit(25)->get();

            // switches per VLAN (for the expandable rows)
            $vlanSwitches = [];
            if ($vlans->isNotEmpty()) {
                foreach ($db->table('fdb_entries')->where('is_online', 1)->whereIn('vlan', $vlans->pluck('vlan')->all())
                    ->select('vlan', 'librenms_device_id',
                        $db->raw('MAX(COALESCE(NULLIF(device_display, \'\'), NULLIF(device_sysname, \'\'), device_hostname)) AS name'),
                        $db->raw('COUNT(DISTINCT mac_address) AS macs'))
                    ->groupBy('vlan', 'librenms_device_id')->orderByDesc('macs')->get() as $row) {
                    $vlanSwitches[$row->vlan][] = $row;
                }
            }

            $movers = $filter->applyVlans($db->table('fdb_entries'))
                // entry was present at some time inside the period
                ->when($periodFrom, fn ($q) => $q->where('last_seen', '>=', $periodFrom))
                ->when($periodTo, fn ($q) => $q->where('first_seen', '<=', $periodTo))
                ->select('mac_address', $db->raw('MAX(vendor) AS vendor'),
                    $db->raw('COUNT(*) AS locations'),
                    $db->raw('COUNT(DISTINCT device_hostname) AS switches'),
                    $db->raw('COUNT(DISTINCT vlan) AS vlans'),
                    $db->raw('MAX(is_online) AS online'),
                    $db->raw('MAX(last_seen) AS last_seen'))
                ->groupBy('mac_address')->having('locations', '>', 1)
                ->orderByDesc('locations')->orderByDesc('last_seen')->limit(25)->get();

            return ['filter' => $filter->values, 'days' => $days, 'vlans' => $vlans, 'vlanSwitches' => $vlanSwitches, 'movers' => $movers, 'dbError' => null,
                'dateFrom' => $from?->toDateString(), 'dateTo' => $to?->toDateString()];
        } catch (Throwable $e) {
            return ['filter' => $filter->values, 'days' => $days, 'vlans' => collect(), 'vlanSwitches' => [], 'movers' => collect(), 'dbError' => $e->getMessage(),
                'dateFrom' => $from?->toDateString(), 'dateTo' => $to?->toDateString()];
        }
    }

    /**
     * For the switches on the current page: deleted in LibreNMS? former names?
     *
     * @return array<int, array{deleted: ?string, former: string[]}>
     */
    private static function deviceInfo($entries): array
    {
        $ids = collect($entries->items())->pluck('librenms_device_id')->filter()->unique()->values()->all();
        if (! $ids) {
            return [];
        }
        try {
            $db = DB::connection(P::DB_CONNECTION);
            $info = [];
            foreach ($db->table('devices')->whereIn('librenms_device_id', $ids)->get(['librenms_device_id', 'deleted_at']) as $d) {
                $info[$d->librenms_device_id] = ['deleted' => $d->deleted_at, 'former' => []];
            }
            foreach ($db->table('device_names')->whereIn('librenms_device_id', $ids)->whereNotNull('valid_to')
                ->orderByDesc('valid_to')->get() as $n) {
                $name = $n->display ?: ($n->sysname ?: $n->hostname);
                $info[$n->librenms_device_id] ??= ['deleted' => null, 'former' => []];
                if (! in_array($name, $info[$n->librenms_device_id]['former'], true)) {
                    $info[$n->librenms_device_id]['former'][] = $name;
                }
            }

            return $info;
        } catch (Throwable) {
            return []; // tables not migrated yet
        }
    }

    /** @return array<int, array{value: string, label: string}> */
    private function suggest(string $field, string $q, string $switch): array
    {
        $q = trim($q);
        if (mb_strlen($q) > 100) {
            return [];
        }
        $limit = $q === '' ? 50 : 15; // empty = full list (dropdown arrow)
        $like = '%'.str_replace(['\\', '%', '_', '*'], ['\\\\', '\\%', '\\_', '%'], mb_strtolower($q)).'%';
        $db = DB::connection(P::DB_CONNECTION);
        $out = [];
        $add = function (?string $value, string $suffix = '') use (&$out, &$limit): void {
            if ($value !== null && $value !== '' && ! isset($out[mb_strtolower($value)]) && count($out) < $limit) {
                $out[mb_strtolower($value)] = ['value' => $value, 'label' => $value.$suffix];
            }
        };

        try {
            if ($field === 'mac') {
                $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $q));
                foreach ($db->table('fdb_entries')->when($hex !== '', fn ($w) => $w->where('mac_address', 'like', "%$hex%"))
                    ->groupBy('mac_address')->orderByRaw('MAX(last_seen) DESC')->limit($limit)
                    ->select('mac_address', $db->raw('MAX(vendor) AS vendor'))->get() as $m) {
                    $mac = implode(':', str_split($m->mac_address, 2));
                    $add($mac, $m->vendor ? "  ($m->vendor)" : '');
                }

                return array_values($out);
            }

            if ($field === 'vlan') {
                // list field "100, 200, 3": suggest for the last item, keep the ones before
                $parts = preg_split('/\s*,\s*/', $q);
                $last = trim((string) array_pop($parts));
                $prefix = $parts ? implode(', ', $parts).', ' : '';
                $limit = 50;
                foreach ($db->table('fdb_entries')->when($last !== '', fn ($w) => $w->where(fn ($x) => $x
                        ->whereRaw('CAST(vlan AS CHAR) LIKE ?', [$last.'%'])->orWhereRaw('LOWER(vlan_name) LIKE ?', ['%'.mb_strtolower($last).'%'])))
                    ->groupBy('vlan')->orderByRaw('COUNT(*) DESC')->limit(50)
                    ->select('vlan', $db->raw('MAX(vlan_name) AS vlan_name'), $db->raw('COUNT(DISTINCT mac_address) AS macs'))->get() as $v) {
                    $out[] = ['value' => $prefix.$v->vlan, 'label' => $v->vlan.($v->vlan_name ? ' – '.$v->vlan_name : '').' ('.number_format($v->macs, 0, ',', ' ').' MAC)'];
                }

                return $out;
            }

            if ($field === 'vendor') {
                // only vendors that have FDB entries in the plugin DB
                foreach ($db->table('fdb_entries')->whereRaw('LOWER(vendor) LIKE ?', [$like])
                    ->groupBy('vendor')->orderByRaw('COUNT(*) DESC')->limit($limit)->pluck('vendor') as $v) {
                    $add($v);
                }
            } elseif ($field === 'switch') {
                foreach ($db->table('devices')->where(fn ($w) => $w->whereRaw('LOWER(display) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(sysname) LIKE ?', [$like])->orWhereRaw('LOWER(hostname) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(ip) LIKE ?', [$like]))
                    ->whereExists(fn ($e) => $e->selectRaw(1)->from('fdb_entries')->whereColumn('fdb_entries.librenms_device_id', 'devices.librenms_device_id'))
                    ->orderByRaw('deleted_at IS NOT NULL')->orderBy('display')->orderBy('sysname')->limit(300)->get() as $d) {
                    $name = $d->display ?: ($d->sysname ?: $d->hostname);
                    $add($name, $d->deleted_at ? ' ('.\ArK761\LibreFdbHistory\Support\T::get('device.deleted').')' : '');
                }
                // fallback: names stored directly on FDB entries (works even before the devices table is filled)
                foreach ($db->table('fdb_entries')
                    ->where(fn ($w) => $w->whereRaw('LOWER(device_display) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(device_sysname) LIKE ?', [$like])->orWhereRaw('LOWER(device_hostname) LIKE ?', [$like]))
                    ->select('device_display', 'device_sysname', 'device_hostname')->distinct()
                    ->orderBy('device_display')->orderBy('device_sysname')->limit(300)->get() as $d) {
                    $add($d->device_display ?: ($d->device_sysname ?: $d->device_hostname));
                }
                foreach ($db->table('device_names')->whereNotNull('valid_to')
                    ->whereExists(fn ($e) => $e->selectRaw(1)->from('fdb_entries')->whereColumn('fdb_entries.librenms_device_id', 'device_names.librenms_device_id'))
                    ->where(fn ($w) => $w->whereRaw('LOWER(display) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(sysname) LIKE ?', [$like])->orWhereRaw('LOWER(hostname) LIKE ?', [$like]))
                    ->limit(30)->get() as $n) {
                    $add($n->display ?: ($n->sysname ?: $n->hostname), ' ('.\ArK761\LibreFdbHistory\Support\T::get('device.former').')');
                }
            } else { // port: description first, then names; optionally only on the chosen switch
                $ports = $db->table('ports')
                    ->where(fn ($w) => $w->whereRaw('LOWER(ifalias) LIKE ?', [$like])->orWhereRaw('LOWER(ifname) LIKE ?', [$like]))
                    ->whereExists(fn ($e) => $e->selectRaw(1)->from('fdb_entries')->whereColumn('fdb_entries.librenms_port_id', 'ports.librenms_port_id'))
                    ->when($switch !== '', function ($w) use ($db, $switch): void {
                        $sl = '%'.mb_strtolower($switch).'%';
                        $w->whereIn('librenms_device_id', $db->table('devices')->select('librenms_device_id')
                            ->whereRaw('LOWER(display) LIKE ?', [$sl])->orWhereRaw('LOWER(sysname) LIKE ?', [$sl])
                            ->orWhereRaw('LOWER(hostname) LIKE ?', [$sl]));
                    })
                    ->limit(200)->get(['ifname', 'ifalias']);
                foreach ($ports as $p) {
                    if ($p->ifalias !== null && str_contains(mb_strtolower($p->ifalias), trim($like, '%'))) {
                        $add($p->ifalias);
                    }
                }
                foreach ($ports as $p) {
                    $add($p->ifname);
                }
            }
        } catch (Throwable) {
            return [];
        }

        return array_values($out);
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }
    }

    /** Changes whenever the plugin data change: new synchronization, deleted/added entries. */
    private function dataState(): string
    {
        $run = $this->lastRun();
        try {
            $count = DB::connection(P::DB_CONNECTION)->table('fdb_entries')->count();
        } catch (Throwable) {
            $count = 0;
        }

        return ($run ? $run->id.':'.$run->status : '').'|'.$count;
    }

    private function lastRun(): ?object
    {
        try {
            return DB::connection(P::DB_CONNECTION)->table('sync_runs')->orderByDesc('id')->first();
        } catch (Throwable) {
            return null;
        }
    }

    private function syncData(): array
    {
        try {
            $runs = DB::connection(P::DB_CONNECTION)->table('sync_runs')->orderByDesc('id')->limit(20)->get();
        } catch (Throwable) {
            $runs = collect();
        }

        return ['runs' => $runs, 'manual' => self::syncStatus()];
    }
}
