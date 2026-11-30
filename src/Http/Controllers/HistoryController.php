<?php

namespace ArK761\LibreFdbHistory\Http\Controllers;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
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
