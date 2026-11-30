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

        // lightweight status for background polling (no page reload / flicker)
        if ($request->query('poll') === 'update') {
            return response()->json(['running' => Updater::status()['running']]);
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
        ];

        if ($tab === 'overview') {
            $data += $this->overview($request);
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

            return ['counts' => $counts, 'entries' => $entries, 'lastRun' => $lastRun, 'dbError' => null];
        } catch (Throwable $e) {
            return ['counts' => [], 'entries' => null, 'lastRun' => null, 'dbError' => $e->getMessage()];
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

        return ['filter' => $filter->values, 'entries' => $entries, 'dbError' => $error];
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

            return ['filter' => $filter->values, 'days' => $days, 'vlans' => $vlans, 'movers' => $movers, 'dbError' => null,
                'dateFrom' => $from?->toDateString(), 'dateTo' => $to?->toDateString()];
        } catch (Throwable $e) {
            return ['filter' => $filter->values, 'days' => $days, 'vlans' => collect(), 'movers' => collect(), 'dbError' => $e->getMessage(),
                'dateFrom' => $from?->toDateString(), 'dateTo' => $to?->toDateString()];
        }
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
