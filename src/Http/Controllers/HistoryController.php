<?php

namespace ArK761\LibreFdbHistory\Http\Controllers;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use ArK761\LibreFdbHistory\Query\FdbFilter;
use ArK761\LibreFdbHistory\Support\Background;
use ArK761\LibreFdbHistory\Support\NetBox;
use ArK761\LibreFdbHistory\Support\PluginSettings;
use ArK761\LibreFdbHistory\Support\T;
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
        'mac' => 'fa-history',        // time statistics of one MAC (always shown)
        'watch' => 'fa-eye',          // NetBox quick check: what is checked in the background (only with NetBox)
        'install' => 'fa-wrench',     // installation ports: new MACs must show up elsewhere and in NetBox
        'soho' => 'fa-sitemap',       // ports with an unknown small switch behind them / MultiPort watching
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
        if (in_array($request->query('suggest'), ['switch', 'port', 'vendor', 'mac', 'vlan', 'nbname'], true)) {
            return response()->json($this->suggest($request->query('suggest'), (string) $request->query('q', ''), (string) $request->query('switch', '')));
        }

        // counts for the cleanup buttons on the settings page (loaded in the background)
        if ($request->query('counts') === 'cleanup') {
            try {
                $db = DB::connection(P::DB_CONNECTION);
                $own = 0;
                foreach (array_chunk(array_keys(\ArK761\LibreFdbHistory\Sync\FdbSync::ownMacs()), 2000) as $chunk) {
                    $own += $db->table('fdb_entries')->whereIn('mac_address', $chunk)->count();
                }

                return response()->json(['no_vlan' => $db->table('fdb_entries')->where('vlan', 0)->count(), 'own_macs' => $own]);
            } catch (Throwable $e) {
                return response()->json(['error' => $e->getMessage()], 500);
            }
        }

        // attributes found in the NetBox index (to choose what the NetBox column shows)
        if ($request->query('netbox') === 'fields') {
            try {
                return response()->json(['fields' => NetBox::fields()]);
            } catch (Throwable $e) {
                return response()->json(['error' => $e->getMessage()], 500);
            }
        }

        // list of NetBox endpoints to choose from (admin, read only)
        if ($request->query('netbox') === 'endpoints') {
            if (! $request->user()?->can('admin')) {
                abort(403);
            }
            try {
                return response()->json(['endpoints' => NetBox::endpoints()]);
            } catch (Throwable $e) {
                return response()->json(['error' => $e->getMessage()], 502);
            }
        }

        // NetBox lookups (read only): column for the visible MACs, or one MAC fresh ("circle" button)
        if ($request->query('netbox') === 'lookup' || $request->query('netbox') === 'live') {
            if (! NetBox::enabled()) {
                return response()->json(['error' => 'NetBox is not configured'], 400);
            }
            try {
                $macs = array_slice(explode(',', (string) $request->query('macs', '')), 0, 200);

                return response()->json(['results' => NetBox::lookup($macs, $request->query('netbox') === 'live')]);
            } catch (Throwable $e) {
                return response()->json(['error' => $e->getMessage()], 502);
            }
        }

        // lightweight status for background polling (no page reload / flicker)
        if ($request->query('poll') === 'update') {
            return response()->json(['running' => Updater::status()['running']]);
        }
        if ($request->query('poll') === 'state') {
            return response()->json(['state' => $this->dataState()]);
        }
        if ($request->query('poll') === 'netbox') {
            $last = null;
            try {
                $last = DB::connection(P::DB_CONNECTION)->table('netbox_syncs')->orderByDesc('id')->first();
            } catch (Throwable) {
            }

            return response()->json(['running' => Background::status(self::netboxLog())['running'], 'last' => $last]);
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
            'sohoErr' => session('librefdb_soho_error'),
            'nextSync' => PluginSettings::nextSync(),
            'headerRun' => $this->lastRun(),
            'dataState' => $this->dataState(),
            'netboxOn' => NetBox::enabled(),
            'nbIdx' => self::nbIndex(),
        ];
        if (! $data['netboxOn']) {
            unset($data['tabs']['watch']);
        }
        if ($tab === 'watch') {
            $data += $this->watchData($request);
        }
        try { // ports that need attention (small switch suspected) -> number next to the tab, cached for 5 minutes
            $data['sohoAttn'] = \Illuminate\Support\Facades\Cache::remember('librefdb_soho_attn', 300, fn () => \ArK761\LibreFdbHistory\Support\SohoDetect::attention(
                DB::connection(), DB::connection(P::DB_CONNECTION), self::sohoCfg()));
        } catch (Throwable) {
            $data['sohoAttn'] = 0;
        }
        try { // red cases (deployed but not in NetBox) -> number next to the tab
            $data['installRed'] = DB::connection(P::DB_CONNECTION)->table('install_cases')->whereNotNull('elsewhere_at')->whereNull('netbox_at')->count();
        } catch (Throwable) {
            $data['installRed'] = 0;
        }
        if ($tab === 'install' && $request->query('ports') !== null) { // port picker: all ports of a switch
            try {
                return response()->json(\ArK761\LibreFdbHistory\Support\InstallPorts::portsOf((string) $request->query('ports')));
            } catch (Throwable $e) {
                return response()->json(['switch' => null, 'ports' => [], 'error' => $e->getMessage()]);
            }
        }
        if ($tab === 'install') {
            if ($request->query('pdf')) {
                return $this->installPdf($request);
            }
            $data += $this->installData($request);
        }

        if ($tab === 'soho') {
            $data += $this->sohoData();
        }

        if ($tab === 'overview') {
            $data += $this->overview($request);
        }

        if ($tab === 'settings') {
            $token = (string) PluginSettings::get('netbox_token');
            $data['tokenMask'] = $token === '' ? '' : str_repeat('•', 8).substr($token, -4);
            $data['fieldLabels'] = T::fields();
            $data['netboxTest'] = session('librefdb_netbox');
            $data['rejected'] = (array) session('librefdb_rejected', []);
            $data['netboxRunning'] = Background::status(self::netboxLog())['running'];
            try {
                $data['netboxSync'] = DB::connection(P::DB_CONNECTION)->table('netbox_syncs')->orderByDesc('id')->first();
                $data['netboxWatching'] = DB::connection(P::DB_CONNECTION)->table('netbox_watch')->count();
                $data['netboxWatchingMac'] = DB::connection(P::DB_CONNECTION)->table('netbox_watch_mac')->count();
                $data['netboxWatchLast'] = \Illuminate\Support\Facades\Cache::get(\ArK761\LibreFdbHistory\Console\NetboxWatchCommand::LAST);
            } catch (Throwable) {
                $data['netboxSync'] = null;
            }
            // the cleanup counts are slow on big installations -> loaded in the background (?counts=1)
            $data['noVlanCount'] = null;
            $data['ownMacCount'] = null;
            $data['deletedCount'] = session('librefdb_count');
            $data['hotspot'] = session('librefdb_hotspot');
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

        if ($tab === 'mac') {
            $data += $this->macStory($request);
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

        // list settings come as rows (name_list[]) -> stored as comma separated text
        foreach (['netbox_mac_fields', 'netbox_endpoints', 'netbox_columns'] as $listKey) {
            if (is_array($request->input($listKey.'_list'))) {
                $request->merge([$listKey => implode(', ', array_filter(array_map(
                    fn ($v) => trim((string) $v), $request->input($listKey.'_list')), fn ($v) => $v !== ''))]);
            }
        }

        // field ticks are saved immediately (only the NetBox field selection, nothing else)
        if ($tab === 'settings' && $request->input('action') === 'save_columns') {
            $rejected = PluginSettings::save(['netbox_columns' => (string) $request->input('netbox_columns', '')]);

            return response()->json(['ok' => ! $rejected]);
        }

        if ($tab === 'settings' && $request->input('action') === 'netbox_test') {
            // "save and test": store the form first, then test with the new values
            $rejected = PluginSettings::save($request->only(array_keys(PluginSettings::DEFAULTS)));
            if ($rejected) {
                return $back->with('librefdb_status', 'error')->with('librefdb_rejected', $rejected);
            }
            try {
                $msg = ['ok' => true, 'text' => 'NetBox '.NetBox::test()];
            } catch (Throwable $e) {
                $msg = ['ok' => false, 'text' => $e->getMessage()];
            }

            return $back->with('librefdb_netbox', $msg);
        }

        if ($tab === 'settings' && $request->input('action') === 'netbox_refresh') {
            if (! Background::status(self::netboxLog())['running']) {
                Background::run([Background::php().' lnms librefdb:netbox-sync --force'], self::netboxLog(), 'NetBox index refresh');
            }

            return $back->with('librefdb_status', 'netbox_refresh');
        }

        if ($tab === 'settings' && $request->input('action') === 'delete_own_macs') {
            // ONLY the plugin database; the list of own port MACs is only READ from LibreNMS
            $deleted = 0;
            foreach (array_chunk(array_keys(\ArK761\LibreFdbHistory\Sync\FdbSync::ownMacs()), 1000) as $chunk) {
                $deleted += DB::connection(P::DB_CONNECTION)->table('fdb_entries')->whereIn('mac_address', $chunk)->delete();
            }

            return $back->with('librefdb_status', 'deleted_own_macs')->with('librefdb_count', $deleted);
        }

        if ($tab === 'settings' && $request->input('action') === 'delete_no_vlan') {
            // ONLY the plugin database (librefdb connection). LibreNMS database is never written to.
            $deleted = DB::connection(P::DB_CONNECTION)->table('fdb_entries')->where('vlan', 0)->delete(); // segments: ON DELETE CASCADE

            return $back->with('librefdb_status', 'deleted_no_vlan')->with('librefdb_count', $deleted);
        }

        if ($tab === 'soho' && $request->input('action') === 'soho_save') {
            $input = $request->only(['soho_keyword', 'soho_ignore', 'soho_ignore_sw', 'soho_skip_install', 'soho_nomac_minutes', 'soho_min_macs', 'soho_days']);
            $input['soho_speeds'] = implode(',', \ArK761\LibreFdbHistory\Support\SohoDetect::speeds(implode(',', (array) $request->input('soho_speeds', []))));
            $rejected = PluginSettings::save($input);
            \Illuminate\Support\Facades\Cache::forget('librefdb_soho_attn');

            return $back->with('librefdb_status', $rejected ? 'error' : 'saved')->with('librefdb_rejected', $rejected);
        }
        if ($tab === 'soho' && $request->input('action') === 'soho_refresh') {
            // re-check only the ports of ONE list (read from LibreNMS again, written only to the plugin database)
            $section = (string) $request->input('section');
            try {
                if ($section === 'nomac') {
                    \ArK761\LibreFdbHistory\Support\SohoDetect::refreshNow('nomac');
                } elseif ($section === 'ports') {
                    \ArK761\LibreFdbHistory\Support\SohoDetect::refreshNow('multiport');
                } // 'multi' is read from LibreNMS on every page load: reloading the page is the re-check
                \Illuminate\Support\Facades\Cache::forget('librefdb_soho_attn');

                return $back->with('librefdb_status', 'soho_refreshed');
            } catch (Throwable $e) {
                return $back->with('librefdb_status', 'soho_refresh_error')->with('librefdb_soho_error', $e->getMessage());
            }
        }
        if ($tab === 'settings' && in_array($request->input('action'), ['hotspot_preview', 'hotspot_purge'], true)) {
            // hotspot cleanup: ONLY the plugin database. Preview reads only; the purge re-plans and needs the first VLAN typed.
            $rejected = PluginSettings::save($request->only(['hotspot_vlans', 'hotspot_keep_days']));
            $vlans = \ArK761\LibreFdbHistory\Support\HotspotCleanup::vlans((string) PluginSettings::get('hotspot_vlans'));
            $days = (int) PluginSettings::get('hotspot_keep_days');
            $db = DB::connection(P::DB_CONNECTION);
            if ($rejected) {
                return $back->with('librefdb_hotspot', ['mode' => 'error', 'error' => 'invalid']);
            }
            if ($request->input('action') === 'hotspot_preview') {
                $plan = \ArK761\LibreFdbHistory\Support\HotspotCleanup::plan($db, $vlans, $days);

                return $back->with('librefdb_hotspot', $plan['error'] ? ['mode' => 'error', 'error' => $plan['error']] : ['mode' => 'preview', 'vlans' => implode(', ', $vlans), 'days' => $days,
                    'cutoff' => $plan['cutoff'], 'macs' => count($plan['macs']), 'gone' => $plan['gone'], 'protected' => $plan['protected'], 'entries' => $plan['entries'], 'segments' => $plan['segments'],
                    'samples' => array_map(fn ($r) => (array) $r, $plan['samples'])]);
            }
            if (self::syncStatus()['running']) {
                return $back->with('librefdb_hotspot', ['mode' => 'error', 'error' => 'sync_running']);
            }
            $res = \ArK761\LibreFdbHistory\Support\HotspotCleanup::purge($db, $vlans, $days);
            \Illuminate\Support\Facades\Log::warning('LibreFDB-History hotspot cleanup', ['user' => $request->user()?->username, 'vlans' => $vlans, 'days' => $days,
                'cutoff' => $res['plan']['cutoff'], 'macs' => $res['macs'], 'entries' => $res['entries'], 'segments' => $res['segments'], 'netbox' => $res['netbox']]);

            return $back->with('librefdb_hotspot', $res['error'] ? ['mode' => 'error', 'error' => $res['error']]
                : ['mode' => 'done', 'macs' => $res['macs'], 'entries' => $res['entries'], 'segments' => $res['segments'], 'netbox' => $res['netbox'], 'cutoff' => $res['plan']['cutoff']]);
        }

        if ($tab === 'settings') {
            $rejected = PluginSettings::save($request->only(array_keys(PluginSettings::DEFAULTS)));

            $back = $back->with('librefdb_status', $rejected ? 'error' : 'saved')->with('librefdb_rejected', $rejected);
            if (in_array('skip_port_alias', $rejected, true)) { // keep what was typed + say which lines are wrong
                $text = (string) $request->input('skip_port_alias', '');
                $back = $back->with('librefdb_kw_text', $text)->with('librefdb_kw_bad', PluginSettings::splitKeywords($text)['ignored']);
            }

            return $back;
        }

        if ($tab === 'sync' && $request->input('action') === 'run') {
            if (! self::syncStatus()['running']) {
                Background::run([Background::php().' lnms librefdb:sync'], self::syncLog(), 'Manual synchronization');
            }

            return $back->with('librefdb_status', 'sync_started');
        }

        if ($tab === 'install' && in_array($request->input('action'), ['install_mark', 'install_unmark'], true)) {
            if ($request->input('action') === 'install_mark') {
                $n = \ArK761\LibreFdbHistory\Support\InstallPorts::markMany((int) $request->input('dev'), (array) $request->input('pk', []));

                return $back->with('librefdb_status', $n ? 'install_marked' : 'install_error')->with('librefdb_install_error', $n ? null : 'install.e_none');
            }
            \ArK761\LibreFdbHistory\Support\InstallPorts::unmark((int) $request->input('dev'), (string) $request->input('pk'));

            return $back->with('librefdb_status', 'install_unmarked');
        }
        if ($tab === 'install' && $request->input('action') === 'install_deadline') {
            PluginSettings::save($request->only(['install_deadline', 'install_service', 'install_no_netbox']));

            return $back;
        }

        if ($tab === 'watch' && $request->input('action') === 'watch_set') {
            // individual settings of one watched object / MAC (own interval, own end - at most 24 h from now)
            $db = DB::connection(P::DB_CONNECTION);
            $q = $request->input('kind') === 'mac'
                ? $db->table('netbox_watch_mac')->where('mac_address', strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string) $request->input('mac'))))
                : $db->table('netbox_watch')->where('object', (string) $request->input('object'))->where('object_id', (int) $request->input('object_id'));
            $mode = (string) $request->input('until_mode', 'keep');
            if ($mode === 'stop') {
                $q->delete();

                return $back;
            }
            $every = (int) $request->input('every', 0);
            $choices = $request->input('kind') === 'mac' ? PluginSettings::OPTIONS['netbox_watch_mac_every'] : [1, 2, 5, 10, 15, 30, 60];
            $every = in_array($every, $choices, true) ? $every : null; // null = global interval
            $n = max(1, min(1000, (int) $request->input('until_n', 1)));
            $now = Carbon::now();
            $max = $now->copy()->addDay(); // individual watching: never longer than 24 h
            $eff = $every ?? max(1, PluginSettings::watchEvery($request->input('kind') === 'mac' ? 'mac' : 'id'));
            $until = match ($mode) {
                'cycles' => $now->copy()->addMinutes($n * $eff),
                'hours' => $now->copy()->addHours($n),
                'eod' => $now->copy()->endOfDay(),
                '24h' => $max,
                default => false, // keep
            };
            $set = ['every' => $every, 'custom' => true];
            if ($until !== false) {
                $set['until'] = $until->min($max);
            }
            $q->update($set);

            return $back;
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

    public static function netboxLog(): string
    {
        return storage_path('logs/librefdb-history-netbox-manual.log');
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
            $entries = self::sorted($db->table('fdb_entries'), $request)
                ->paginate(50)
                ->appends(['tab' => 'overview'] + array_filter($request->only(['sort', 'dir'])));
            $lastRun = $db->table('sync_runs')->orderByDesc('id')->first();

            \ArK761\LibreFdbHistory\Support\NetBoxVlans::decorate($entries);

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
                $entries = self::sorted($filter->apply(DB::connection(P::DB_CONNECTION)->table('fdb_entries')), $request)
                    ->paginate(100)
                    ->appends(['tab' => 'search'] + $filter->query() + array_filter($request->only(['sort', 'dir'])));
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        if ($entries) {
            \ArK761\LibreFdbHistory\Support\NetBoxVlans::decorate($entries);
        }

        return ['filter' => $filter->values, 'entries' => $entries, 'dbError' => $error, 'deviceInfo' => $entries ? self::deviceInfo($entries) : []];
    }

    public const STATS_PERIODS = ['all', 'now', '1', '7', '30', '90', '365', 'this_week', 'last_week', 'this_month', 'last_month'];

    public const STORY_RANGES = ['1' => '24 h', '7' => '7', '30' => '30', '90' => '90', '365' => '365', 'all' => 'all'];

    /** Story of one MAC: every place (switch + port + VLAN) with its online / offline timeline. */
    private function macStory(Request $request): array
    {
        $mac = strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string) $request->query('mac', '')));
        $nbname = trim((string) $request->query('nbname', ''));
        $nbChoices = [];
        if ($nbname !== '' && strlen($mac) !== 12) { // NetBox name -> its MAC (several MACs = choose one)
            try {
                $nbChoices = DB::connection(P::DB_CONNECTION)->table('netbox_macs')->where('name', $nbname)
                    ->groupBy('mac_address')->orderByRaw('MIN(CASE WHEN valid_to IS NULL AND deleted_at IS NULL THEN 0 ELSE 1 END)')
                    ->limit(50)->pluck('mac_address')->all();
            } catch (Throwable) {
            }
            // always the full list of the object's MACs, each with "has data / no data" in the plugin DB
            try {
                $withData = DB::connection(P::DB_CONNECTION)->table('fdb_entries')->whereIn('mac_address', $nbChoices ?: ['-'])
                    ->distinct()->pluck('mac_address')->flip()->all();
            } catch (Throwable) {
                $withData = [];
            }
            $nbChoices = array_map(fn ($m) => ['mac' => $m, 'data' => isset($withData[$m])], $nbChoices);
            usort($nbChoices, fn ($a, $b) => $b['data'] <=> $a['data']); // the ones with data first
        }
        $range = (string) $request->query('range', '30');
        $range = array_key_exists($range, self::STORY_RANGES) ? $range : '30';
        $cFrom = self::date($request->query('date_from'));
        $cTo = self::date($request->query('date_to'));
        $data = ['nbname' => $nbname, 'nbChoices' => $nbChoices, 'mac' => $mac, 'range' => $range, 'places' => [], 'events' => [], 'ticks' => [], 'summary' => null,
            'periods' => ['online' => [], 'offline' => []], 'netboxNames' => [], 'dateFrom' => $cFrom?->toDateString(), 'dateTo' => $cTo?->toDateString(), 'from' => null, 'to' => Carbon::now(), 'dbError' => null, 'deviceInfo' => [], 'head' => null, 'clock' => null, 'nbState' => null];
        if (strlen($mac) !== 12) {
            return $data;
        }
        try {
            $db = DB::connection(P::DB_CONNECTION);
            $entries = $db->table('fdb_entries')->where('mac_address', $mac)->orderBy('first_seen')->get();
            \ArK761\LibreFdbHistory\Support\NetBoxVlans::decorate($entries);
            $now = Carbon::now();
            $from = $range === 'all'
                ? Carbon::parse($entries->min('first_seen') ?? $now)
                : $now->copy()->subDays((int) $range);
            if ($cFrom || $cTo) { // calendar from - to has priority
                $from = ($cFrom ?? Carbon::parse($entries->min('first_seen') ?? $now))->copy()->startOfDay();
                $now = $cTo && $cTo->copy()->endOfDay()->lt(Carbon::now()) ? $cTo->copy()->endOfDay() : $now;
                $data['to'] = $now;
                $range = 'custom';
            }
            $span = max(1, $now->getTimestamp() - $from->getTimestamp());
            $segments = $db->table('fdb_segments')->whereIn('fdb_entry_id', $entries->pluck('id')->all() ?: [0])
                ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))
                ->orderBy('started_at')->get()->groupBy('fdb_entry_id');

            // online intervals of every place (clipped to the period)
            $clip = function ($seg) use ($from, $now): ?array {
                $a = max(Carbon::parse($seg->started_at)->getTimestamp(), $from->getTimestamp());
                $b = min($seg->ended_at ? Carbon::parse($seg->ended_at)->getTimestamp() : Carbon::now()->getTimestamp(), $now->getTimestamp());

                return $b > $a ? [$a, $b] : null;
            };
            // history is collected since the first plugin sync; before that only LibreNMS first/last seen is known
            $since = ($s = $db->table('sync_runs')->min('started_at')) ? Carbon::parse($s)->getTimestamp() : 0;
            $onlineOf = [];
            $pointsOf = [];
            $lastEnd = []; // all online intervals (unclipped) to know where the MAC was seen last
            foreach ($entries as $e) {
                foreach ($segments[$e->id] ?? [] as $seg) {
                    if ($seg->state === 'online') {
                        $lastEnd[$e->id][] = [Carbon::parse($seg->started_at)->getTimestamp(), $seg->ended_at ? Carbon::parse($seg->ended_at)->getTimestamp() : PHP_INT_MAX];
                        if ($iv = $clip($seg)) {
                            $onlineOf[$e->id][] = $iv;
                        } elseif (($ts = Carbon::parse($seg->started_at)->getTimestamp()) >= $from->getTimestamp() && $ts <= $now->getTimestamp()) {
                            $pointsOf[$e->id][] = $ts; // seen only at one FDB read (0 s online) - still a place the MAC was at
                        }
                    }
                }
            }
            // offline everywhere: red only at the place where the MAC was seen last, otherwise it simply left
            $redAt = function (int $id, int $t) use ($lastEnd): bool {
                $best = [];
                foreach ($lastEnd as $eid => $ivs) {
                    foreach ($ivs as [$a, $b]) {
                        if ($b <= $t + 60) {
                            $best[$eid] = max($best[$eid] ?? 0, $b);
                        }
                    }
                }
                if (! $best) {
                    return true;
                }

                return ($best[$id] ?? 0) >= max($best) - 60;
            };
            $offBars = function (int $id, int $a, int $b, bool $open) use (&$bar, $since, $redAt): array {
                $out = [];
                if ($a < $since) { // before the first plugin sync: no data
                    $out[] = $bar('nodata', $a, min($b, $since), false);
                    $a = min($b, $since);
                }
                if ($b > $a && $redAt($id, $a)) {
                    $out[] = $bar('offline', $a, $b, $open);
                }

                return $out;
            };
            $bar = fn (string $state, int $a, int $b, bool $open) => [
                'state' => $state,
                'left' => round(($a - $from->getTimestamp()) / $span * 100, 3),
                'width' => max(0.15, round(($b - $a) / $span * 100, 3)),
                'from' => Carbon::createFromTimestamp($a, date_default_timezone_get())->format('d.m.Y H:i'),
                'to' => $open ? null : Carbon::createFromTimestamp($b, date_default_timezone_get())->format('d.m.Y H:i'),
                'duration' => self::words($b - $a),
            ];

            foreach ($entries as $e) {
                // online elsewhere at the same time (other places of this MAC)
                $elsewhere = [];
                foreach ($onlineOf as $id => $ivs) {
                    if ($id !== $e->id) {
                        array_push($elsewhere, ...$ivs);
                    }
                }
                usort($elsewhere, fn ($x, $y) => $x[0] <=> $y[0]);
                $bars = [];
                foreach ($segments[$e->id] ?? [] as $seg) {
                    if (! ($iv = $clip($seg))) {
                        continue;
                    }
                    $open = $seg->ended_at === null;
                    if ($seg->state === 'online') {
                        $bars[] = $bar('online', $iv[0], $iv[1], $open);
                        continue;
                    }
                    // offline here: red only while the MAC is online NOWHERE, otherwise "is elsewhere"
                    $cursor = $iv[0];
                    foreach ($elsewhere as [$ea, $eb]) {
                        if ($eb <= $cursor || $ea >= $iv[1]) {
                            continue;
                        }
                        if ($ea > $cursor) {
                            array_push($bars, ...$offBars($e->id, $cursor, $ea, false));
                        }
                        $bars[] = $bar('elsewhere', max($ea, $cursor), min($eb, $iv[1]), false);
                        $cursor = max($cursor, min($eb, $iv[1]));
                    }
                    if ($cursor < $iv[1]) {
                        array_push($bars, ...$offBars($e->id, $cursor, $iv[1], $open));
                    }
                }
                // a place without any online time in the period is folded away (shown on request)
                $data['places'][] = ['entry' => $e, 'bars' => $bars, 'active' => ! empty($onlineOf[$e->id])];
            }
            usort($data['places'], fn ($x, $y) => [$y['active'], $y['entry']->last_seen] <=> [$x['active'], $x['entry']->last_seen]);
            $data['from'] = $from;
            $data['events'] = self::storyEvents($db, $mac, $entries, $from, $now, $span);
            $data['ticks'] = self::storyTicks($from, $now);
            $data['summary'] = self::storySummary($entries, $segments, $data['events'], $from, $now);
            $data['range'] = $range;
            $data['periods'] = self::storyPeriods($entries, $segments, $from, $now, $since);
            $data['clock'] = self::storyClock($entries, $onlineOf, $from, $now, $since, $pointsOf);
            // NetBox changes (rename, deleted) for the circular view
            $data['clock']['nb'] = array_values(array_map(fn ($e) => [$e['ts'], $e['time'], $e['text']],
                array_filter($data['events'], fn ($e) => $e['type'] === 'netbox'))); // port renames are in the place tree
            $lastE = $entries->sortByDesc('last_seen')->first();
            $firstE = $entries->first();
            $data['head'] = [
                'first' => Carbon::parse($firstE->first_seen)->format('d.m.Y H:i'), 'first_e' => $firstE,
                'last' => Carbon::parse($lastE->last_seen)->format('d.m.Y H:i'), 'last_e' => $lastE,
                'online' => (bool) $entries->firstWhere('is_online', true),
                'since' => $since ? Carbon::createFromTimestamp($since, date_default_timezone_get())->format('d.m.Y H:i') : null,
                'nodata' => $since > $from->getTimestamp(),
            ];
            try { // name(s) of the device in NetBox (stored index)
                $data['netboxNames'] = $db->table('netbox_macs')->where('mac_address', $mac)->whereNull('valid_to')
                    ->orderByRaw('deleted_at IS NOT NULL')->get()->all();
                foreach ($data['netboxNames'] as $nb) { // previous different name of the same NetBox object
                    $prev = $db->table('netbox_macs')->where('object', $nb->object)->where('object_id', $nb->object_id)
                        ->whereNotNull('valid_to')->where('name', '<>', $nb->name)->orderByDesc('valid_to')->first(['name', 'valid_to']);
                    $nb->prev_name = $prev->name ?? null;
                    $nb->renamed_at = $prev ? Carbon::parse($prev->valid_to)->format('d.m.Y H:i') : null;
                }
            } catch (Throwable) {
            }
            $data['deviceInfo'] = self::deviceInfo(new \Illuminate\Pagination\Paginator($entries->all(), max(1, $entries->count())));
            $data['nbState'] = self::nbState($db, $mac);
        } catch (Throwable $e) {
            $data['dbError'] = $e->getMessage();
        }

        return $data;
    }

    /**
     * Circular view: share of time online for every hour of the day (0-23) in the period and the online time
     * per place (switch / port / VLAN). Only time the plugin knows (after first seen and after the first sync).
     */
    private static function storyClock($entries, array $onlineOf, Carbon $from, Carbon $now, int $since, array $pointsOf = []): array
    {
        $start = max($from->getTimestamp(), $since, Carbon::parse($entries->min('first_seen'))->getTimestamp());
        $end = $now->getTimestamp();
        // seconds of [a, b) into "Y-m-d|hour" buckets
        $spread = function (int $a, int $b, array &$bucket): void {
            while ($a < $b) {
                $t = Carbon::createFromTimestamp($a, date_default_timezone_get());
                $next = min($b, $t->copy()->startOfHour()->addHour()->getTimestamp());
                $k = $t->format('Y-m-d').'|'.$t->format('G');
                $bucket[$k] = ($bucket[$k] ?? 0) + $next - $a;
                $a = $next;
            }
        };
        $total = [];
        if ($end > $start && $end - $start <= 800 * 86400) {
            $spread($start, $end, $total);
        }
        // union of online intervals of all places (several VLANs at once count once)
        $all = [];
        foreach ($onlineOf as $ivs) {
            array_push($all, ...$ivs);
        }
        usort($all, fn ($x, $y) => $x[0] <=> $y[0]);
        $union = [];
        foreach ($all as [$a, $b]) {
            $a = max($a, $start);
            if ($b <= $a) {
                continue;
            }
            if ($union && $a <= $union[count($union) - 1][1]) {
                $union[count($union) - 1][1] = max($union[count($union) - 1][1], $b);
            } else {
                $union[] = [$a, $b];
            }
        }
        $online = [];
        foreach ($union as [$a, $b]) {
            $spread($a, $b, $online);
        }
        // per place and day
        $labels = [];
        $placeDay = []; // index => [day => sec]
        $placeFirst = []; // index => [day => first online timestamp that day]
        $placeLast = []; // index => [day => last online timestamp that day]
        $placeMeta = []; // index => switch / port / description / VLAN
        $placePort = []; // index => LibreNMS port id (renames of the port)
        foreach ($entries as $e) {
            $buck = [];
            $first = [];
            $last = [];
            foreach ($onlineOf[$e->id] ?? [] as [$a, $b]) {
                if ($b > max($a, $start)) {
                    $spread(max($a, $start), $b, $buck);
                    for ($t = max($a, $start); $t < $b; $t = $dayEnd) {
                        $c = Carbon::createFromTimestamp($t, date_default_timezone_get());
                        $day = $c->format('Y-m-d');
                        $dayEnd = $c->copy()->startOfDay()->addDay()->getTimestamp();
                        $first[$day] = min($first[$day] ?? PHP_INT_MAX, $t);
                        $last[$day] = max($last[$day] ?? 0, min($b, $dayEnd));
                    }
                }
            }
            foreach ($pointsOf[$e->id] ?? [] as $t) { // seen at a single FDB read
                if ($t >= $start) {
                    $day = Carbon::createFromTimestamp($t, date_default_timezone_get())->format('Y-m-d');
                    $first[$day] = min($first[$day] ?? PHP_INT_MAX, $t);
                    $last[$day] = max($last[$day] ?? 0, $t);
                    $buck[$day.'|'.Carbon::createFromTimestamp($t, date_default_timezone_get())->format('G')] ??= 0;
                }
            }
            if ($buck) {
                $i = count($labels);
                $labels[] = ($e->device_display ?: ($e->device_sysname ?: $e->device_hostname)).' · '.$e->port_ifname.' · VLAN '.($e->vlan ?: '—');
                foreach ($buck as $k => $sec) {
                    $day = explode('|', $k)[0];
                    $placeDay[$i][$day] = ($placeDay[$i][$day] ?? 0) + $sec;
                }
                $placeFirst[$i] = $first;
                $placeLast[$i] = $last;
                $placePort[$i] = $e->librenms_port_id;
                $placeMeta[$i] = ['sw' => $e->device_display ?: ($e->device_sysname ?: $e->device_hostname), 'dev' => (int) $e->librenms_device_id, 'pid' => (int) $e->librenms_port_id,
                    'port' => $e->port_ifname, 'pk' => (string) $e->port_key, 'alias' => (string) $e->port_ifalias, 'vlan' => $e->vlan ?: '—',
                    'vname' => (string) ($e->vlan_name ?? ''), 'vgroup' => (string) ($e->vlan_group ?? '')];
            }
        }
        $pct = fn ($on, $tot) => $tot > 0 ? round(min(1, $on / $tot) * 100, 1) : null;
        // whole period + every single day
        $days = [];
        foreach ($total as $k => $sec) {
            [$day, $h] = explode('|', $k);
            $days[$day]['t'][(int) $h] = ($days[$day]['t'][(int) $h] ?? 0) + $sec;
            $days[$day]['o'][(int) $h] = ($days[$day]['o'][(int) $h] ?? 0) + ($online[$k] ?? 0);
        }
        ksort($days);
        $view = function (array $t, array $o, array $placeSec, array $placeStart = [], array $placeEnd = []) use ($pct, $labels): array {
            $hours = [];
            for ($h = 0; $h < 24; $h++) {
                $hours[] = $pct($o[$h] ?? 0, $t[$h] ?? 0);
            }
            $places = [];
            $sum = array_sum($placeSec) ?: 1;
            foreach ($placeSec as $i => $sec) {
                if ($sec > 0 || ! empty($placeStart[$i])) { // also places seen only once (0 s online)
                    $places[] = ['i' => $i, 'label' => $labels[$i], 'pct' => round($sec / $sum * 100, 1), 'duration' => $sec > 0 ? self::words((int) $sec) : '< 1 min',
                        'start' => $placeStart[$i] ?? null, 'end' => $placeEnd[$i] ?? null];
                }
            }
            usort($places, fn ($x, $y) => ($x['start'] ?? PHP_INT_MAX) <=> ($y['start'] ?? PHP_INT_MAX)); // in the order they happened

            return ['hours' => $hours, 'online' => $pct(array_sum($o), array_sum($t)) ?? 0, 'places' => $places];
        };
        $out = ['labels' => $labels, 'days' => []];
        $allT = array_fill(0, 24, 0);
        $allO = array_fill(0, 24, 0);
        foreach ($days as $day => $d) {
            foreach ($d['t'] as $h => $v) {
                $allT[$h] += $v;
                $allO[$h] += $d['o'][$h] ?? 0;
            }
            $ps = [];
            $st = [];
            $en = [];
            foreach ($placeDay as $i => $byDay) {
                $ps[$i] = $byDay[$day] ?? 0;
                $st[$i] = $placeFirst[$i][$day] ?? null;
                $en[$i] = $placeLast[$i][$day] ?? null;
            }
            $out['days'][Carbon::parse($day)->format('d.m.Y')] = $view($d['t'], $d['o'], $ps, $st, $en)
                + ['ts' => Carbon::parse($day)->startOfDay()->getTimestamp()];
        }
        $out['all'] = $view($allT, $allO, array_map(fn ($byDay) => array_sum($byDay), $placeDay),
            array_map(fn ($f) => $f ? min($f) : null, $placeFirst), array_map(fn ($f) => $f ? max($f) : null, $placeLast));
        $out['meta'] = $placeMeta;
        $out['gap'] = max(1, (int) PluginSettings::get('offline_after')) * 60; // a move within this time = online all the time
        // renames of the places' ports in LibreNMS (shown under the place in the pie list)
        $out['portRen'] = [];
        try {
            $db = DB::connection(P::DB_CONNECTION);
            $byPort = $db->table('port_names')->whereIn('librenms_port_id', array_filter($placePort) ?: [0])->orderBy('valid_from')->get()->groupBy('librenms_port_id');
            foreach ($placePort as $i => $pid) {
                $list = ($byPort[$pid] ?? collect())->values();
                for ($k = 1; $k < count($list); $k++) {
                    $out['portRen'][$i][] = [Carbon::parse($list[$k]->valid_from)->getTimestamp(),
                        trim($list[$k - 1]->ifname.' '.$list[$k - 1]->ifalias).' → '.trim($list[$k]->ifname.' '.$list[$k]->ifalias),
                        (string) $list[$k - 1]->ifalias, (string) $list[$k]->ifalias, (string) $list[$k - 1]->ifname, (string) $list[$k]->ifname];
                }
            }
        } catch (Throwable) {
        }
        // online intervals per place (for the detail of a clicked hour), known window, server time zone offset
        $out['ivs'] = [];
        foreach ($entries as $e) {
            $i = array_search(($e->device_display ?: ($e->device_sysname ?: $e->device_hostname)).' · '.$e->port_ifname.' · VLAN '.($e->vlan ?: '—'), $labels, true);
            if ($i === false) {
                continue;
            }
            foreach ($onlineOf[$e->id] ?? [] as [$a, $b]) {
                if ($b > max($a, $start)) {
                    $out['ivs'][] = [$i, max($a, $start), $b];
                }
            }
        }
        $out['known'] = [$start, $end];
        $out['tz'] = Carbon::now()->getOffset();
        $out['range'] = $days ? Carbon::parse(array_key_first($days))->format('d.m.Y').' – '.Carbon::parse(array_key_last($days))->format('d.m.Y') : '';

        return $out;
    }

    /** Period of the installation audit: day / week / month / custom, anchored at a date. */
    private static function installRange(Request $request): array
    {
        $per = (string) $request->query('per', 'month');
        $per = in_array($per, ['day', 'week', 'month', 'custom'], true) ? $per : 'month';
        $d = self::date($request->query('d')) ?? Carbon::today();
        [$a, $b] = match ($per) {
            'day' => [$d->copy()->startOfDay(), $d->copy()->endOfDay()],
            'week' => [$d->copy()->startOfWeek(Carbon::MONDAY), $d->copy()->endOfWeek(Carbon::SUNDAY)],
            'custom' => [(self::date($request->query('from')) ?? $d)->copy()->startOfDay(), (self::date($request->query('to')) ?? $d)->copy()->endOfDay()],
            default => [$d->copy()->startOfMonth(), $d->copy()->endOfMonth()],
        };
        if ($b->lt($a)) {
            [$a, $b] = [$b->copy()->startOfDay(), $a->copy()->endOfDay()];
        }
        $step = fn (int $dir) => match ($per) {
            'day' => $d->copy()->addDays($dir),
            'week' => $d->copy()->addWeeks($dir),
            'month' => $d->copy()->addMonthsNoOverflow($dir),
            default => $d,
        };

        return ['per' => $per, 'd' => $d->toDateString(), 'a' => $a, 'b' => $b, 'prev' => $step(-1)->toDateString(), 'next' => $step(1)->toDateString(), 'hasNext' => $b->lt(Carbon::today()),
            'from' => $a->toDateString(), 'to' => $b->toDateString()];
    }

    /** Tab "Installation ports": watched + previously watched ports, detail of one (or all) with cases of the period. */
    private function installData(Request $request): array
    {
        $out = ['iPorts' => [], 'iNewDay' => Carbon::today()->toDateString(), 'iNewTotal' => 0, 'iMovedIn' => [], 'iSel' => null, 'iCases' => [], 'iService' => [], 'iSum' => null, 'iDays' => [], 'iRange' => self::installRange($request),
            'iError' => session('librefdb_install_error'), 'dbError' => null];
        try {
            $db = DB::connection(P::DB_CONNECTION);
            $now = Carbon::now();
            $periods = $db->table('install_ports')->orderBy('marked_from')->get();
            $cases = $db->table('install_cases')->get();
            $byPort = $cases->groupBy('install_port_id');
            foreach ($periods->groupBy(fn ($p) => $p->librenms_device_id.'|'.$p->port_key) as $key => $list) {
                $last = $list->last();
                $cnt = ['red' => 0, 'late' => 0, 'wait' => 0, 'done' => 0];
                $spark = array_fill(0, 30, 0);
                foreach ($list as $p) {
                    foreach ($byPort[$p->id] ?? [] as $c) {
                        $cnt[\ArK761\LibreFdbHistory\Support\InstallPorts::status($c, $now)]++;
                        $ago = (int) Carbon::parse($c->seen_at)->startOfDay()->diffInDays($now->copy()->startOfDay());
                        if ($ago >= 0 && $ago < 30) {
                            $spark[29 - $ago]++;
                        }
                    }
                }
                $out['iPorts'][$key] = ['key' => $key, 'dev' => $last->librenms_device_id, 'pk' => $last->port_key, 'switch' => $last->switch_name,
                    'port' => $last->port_name, 'alias' => $last->port_alias, 'port_id' => $last->librenms_port_id, 'active' => $last->marked_to === null,
                    'periods' => $list->map(fn ($p) => [Carbon::parse($p->marked_from)->format('d.m.Y'), $p->marked_to ? Carbon::parse($p->marked_to)->format('d.m.Y') : null])->all(),
                    'cnt' => $cnt, 'spark' => $spark, 'ids' => $list->pluck('id')->all(), 'svc' => 0, 'info' => 0, 'days' => array_map(fn ($i) => $now->copy()->subDays(29 - $i)->format('d.m.'), range(0, 29))];
                foreach (self::serviceList($db, $list, $now->copy()->subDays(29)->startOfDay()->toDateTimeString(), $now->toDateTimeString(), $now) as $sv) {
                    $out['iPorts'][$key][$sv->nb ? 'svc' : 'info']++;
                }
            }
            // moves between marked (setup) ports in the last 30 days -> chips on the cards (in = arrived from another setup port, out = went to one)
            foreach ($out['iPorts'] as $k => $_) {
                $out['iPorts'][$k] += ['mv_in' => 0, 'mv_out' => 0, 'mv_in_tip' => [], 'mv_out_tip' => []];
            }
            $since30 = $now->copy()->subDays(29)->startOfDay()->toDateTimeString();
            $portByKey = $periods->groupBy(fn ($p) => $p->librenms_device_id.'|'.$p->port_key);
            foreach ($cases->where('seen_at', '>=', $since30) as $oc) {
                $op = $periods->firstWhere('id', $oc->install_port_id);
                if (! $op) {
                    continue;
                }
                $fromKey = $op->librenms_device_id.'|'.$op->port_key;
                $seenTo = [];
                foreach ($db->table('fdb_entries')->where('mac_address', $oc->mac_address)->where('first_seen', '>=', $oc->seen_at)
                    ->where(fn ($w) => $w->where('librenms_device_id', '<>', $op->librenms_device_id)->orWhere('port_key', '<>', $op->port_key))
                    ->orderBy('first_seen')->get(['librenms_device_id', 'port_key', 'first_seen']) as $e) {
                    $toKey = $e->librenms_device_id.'|'.$e->port_key;
                    if (! isset($portByKey[$toKey]) || isset($seenTo[$toKey]) || ! isset($out['iPorts'][$toKey]) || ! isset($out['iPorts'][$fromKey])) {
                        continue;
                    }
                    $seenTo[$toKey] = true;
                    $mac = strtoupper(implode(':', str_split($oc->mac_address, 2)));
                    $out['iPorts'][$fromKey]['mv_out']++;
                    $out['iPorts'][$fromKey]['mv_out_tip'][] = $mac.' → '.$out['iPorts'][$toKey]['switch'].' · '.$out['iPorts'][$toKey]['port'];
                    $out['iPorts'][$toKey]['mv_in']++;
                    $out['iPorts'][$toKey]['mv_in_tip'][] = $mac.' ← '.$out['iPorts'][$fromKey]['switch'].' · '.$out['iPorts'][$fromKey]['port'];
                }
            }
            // red "NEW" signal: completely new MACs that showed up on a port on the chosen day (default today)
            $nd = self::date($request->query('nd')) ?? Carbon::today();
            $out['iNewDay'] = $nd->toDateString();
            $out['iNewTotal'] = 0;
            foreach ($out['iPorts'] as $k => $_) {
                $out['iPorts'][$k]['new_day'] = 0;
                $out['iPorts'][$k]['new_last'] = null;
            }
            foreach ($cases->where('reason', 'new')->whereBetween('seen_at', [$nd->copy()->startOfDay()->toDateTimeString(), $nd->copy()->endOfDay()->toDateTimeString()]) as $oc) {
                $np = $periods->firstWhere('id', $oc->install_port_id);
                $nk = $np ? $np->librenms_device_id.'|'.$np->port_key : null;
                if ($nk && isset($out['iPorts'][$nk])) {
                    $out['iPorts'][$nk]['new_day']++;
                    $out['iNewTotal']++;
                    if (! $out['iPorts'][$nk]['new_last'] || $oc->seen_at > $out['iPorts'][$nk]['new_last']) {
                        $out['iPorts'][$nk]['new_last'] = $oc->seen_at;
                    }
                }
            }
            // detail: one port or all ports, cases first seen in the chosen period
            $sel = (string) $request->query('p', '');
            if ($sel !== '' && ($sel === 'all' || isset($out['iPorts'][$sel]))) {
                $out['iSel'] = $sel;
                $ids = $sel === 'all' ? $periods->pluck('id')->all() : $out['iPorts'][$sel]['ids'];
                $r = $out['iRange'];
                $portOf = $periods->keyBy('id');
                $list = $cases->whereIn('install_port_id', $ids)->filter(fn ($c) => $c->seen_at >= $r['a']->toDateTimeString() && $c->seen_at <= $r['b']->toDateTimeString())
                    ->sortByDesc('seen_at')->values();
                // MACs that arrived on this port from another marked (setup) port: the case lives on the first port
                $out['iMovedIn'] = [];
                if ($sel !== 'all') {
                    $thisP = $out['iPorts'][$sel];
                    foreach ($cases->whereNotIn('install_port_id', $ids) as $oc) {
                        $op = $portOf[$oc->install_port_id] ?? null;
                        if (! $op || $oc->seen_at > $r['b']->toDateTimeString()) {
                            continue;
                        }
                        $e = $db->table('fdb_entries')->where('mac_address', $oc->mac_address)->where('librenms_device_id', $thisP['dev'])->where('port_key', $thisP['pk'])
                            ->where('first_seen', '>=', $oc->seen_at)->whereBetween('first_seen', [$r['a']->toDateTimeString(), $r['b']->toDateTimeString()])->orderBy('first_seen')->first(['first_seen', 'is_online', 'last_seen']);
                        if ($e) {
                            $out['iMovedIn'][] = (object) ['mac_address' => $oc->mac_address, 'vendor' => $oc->vendor, 'at' => $e->first_seen, 'online' => (bool) $e->is_online, 'last' => $e->last_seen,
                                'from_key' => $op->librenms_device_id.'|'.$op->port_key, 'from_label' => $op->switch_name.' · '.$op->port_name,
                                'status' => \ArK761\LibreFdbHistory\Support\InstallPorts::status($oc, $now)];
                        }
                    }
                    usort($out['iMovedIn'], fn ($x, $y) => strcmp($y->at, $x->at));
                }
                $sum = ['all' => 0, 'red' => 0, 'late' => 0, 'wait' => 0, 'done' => 0];
                $days = [];
                for ($t = $r['a']->copy(); $t->lte($r['b']) && count($days) < 400; $t->addDay()) {
                    $days[$t->toDateString()] = ['red' => 0, 'late' => 0, 'wait' => 0, 'done' => 0];
                }
                foreach ($list as $c) {
                    $c->status = \ArK761\LibreFdbHistory\Support\InstallPorts::status($c, $now);
                    $p = $portOf[$c->install_port_id];
                    $c->port_label = $p->switch_name.' · '.$p->port_name;
                    $c->moved = []; // moved to other marked (setup) ports, not deployed yet: [key, label, at, device, port id]
                    if (! $c->elsewhere_at) {
                        foreach ($db->table('fdb_entries AS e')->where('e.mac_address', $c->mac_address)->where('e.first_seen', '>=', $c->seen_at)
                            ->where(fn ($w) => $w->where('e.librenms_device_id', '<>', $p->librenms_device_id)->orWhere('e.port_key', '<>', $p->port_key))
                            ->whereExists(fn ($q) => $q->selectRaw('1')->from('install_ports AS m')->whereColumn('m.librenms_device_id', 'e.librenms_device_id')->whereColumn('m.port_key', 'e.port_key'))
                            ->orderBy('e.first_seen')->get(['e.librenms_device_id', 'e.port_key', 'e.librenms_port_id', 'e.device_display', 'e.device_sysname', 'e.device_hostname', 'e.port_ifname', 'e.first_seen']) as $mv) {
                            $c->moved[] = [$mv->librenms_device_id.'|'.$mv->port_key, ($mv->device_display ?: ($mv->device_sysname ?: $mv->device_hostname)).' · '.$mv->port_ifname,
                                $mv->first_seen, (int) $mv->librenms_device_id, (int) $mv->librenms_port_id];
                        }
                    }
                    $sum['all']++;
                    $sum[$c->status]++;
                    $day = Carbon::parse($c->seen_at)->toDateString();
                    if (isset($days[$day])) {
                        $days[$day][$c->status]++;
                    }
                }
                $order = ['red' => 0, 'late' => 1, 'wait' => 2, 'done' => 3];
                $out['iCases'] = $list->sortBy([fn ($x, $y) => $order[$x->status] <=> $order[$y->status], fn ($x, $y) => strcmp($y->seen_at, $x->seen_at)])->values()->all();
                $out['iSum'] = $sum;
                $out['iDays'] = $days;
                $out['iService'] = self::serviceList($db, $periods->whereIn('id', $ids), $r['a']->toDateTimeString(), $r['b']->toDateTimeString(), $now);
            }
        } catch (Throwable $e) {
            $out['dbError'] = $e->getMessage();
        }

        return $out;
    }

    /** PCs that appeared on a watched port but were known before (serviced / not in NetBox) - information, newest first. */
    private static function serviceList($db, $periods, string $a, string $b, Carbon $now): array
    {
        $service = [];
        foreach ($periods as $p) {
            $from = max($p->marked_from, $a);
            $to = min($p->marked_to ?? $now->toDateTimeString(), $b);
            if ($from > $to) {
                continue;
            }
            foreach ($db->table('fdb_entries AS e')->where('e.librenms_device_id', $p->librenms_device_id)->where('e.port_key', $p->port_key)
                ->whereBetween('e.first_seen', [$from, $to])
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('fdb_entries AS o')->whereColumn('o.mac_address', 'e.mac_address')->whereColumn('o.first_seen', '<', 'e.first_seen'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('install_cases AS c')->whereColumn('c.mac_address', 'e.mac_address')->where('c.install_port_id', $p->id))
                ->get(['e.mac_address', 'e.vendor', 'e.first_seen']) as $e) {
                $prev = $db->table('fdb_entries')->where('mac_address', $e->mac_address)->where('first_seen', '<', $e->first_seen)->orderByDesc('last_seen')->first();
                $cur = $db->table('fdb_entries')->where('mac_address', $e->mac_address)->orderByDesc('is_online')->orderByDesc('last_seen')->first();
                $curPlace = $cur ? ($cur->device_display ?: ($cur->device_sysname ?: $cur->device_hostname)).' · '.$cur->port_ifname.($cur->port_ifalias ? ' · '.$cur->port_ifalias : '') : null;
                $nb = $db->table('netbox_macs')->where('mac_address', $e->mac_address)->whereNull('valid_to')->whereNull('deleted_at')->first(['name', 'url']);
                $service[] = (object) ['mac_address' => $e->mac_address, 'vendor' => $e->vendor, 'seen_at' => $e->first_seen, 'port_label' => $p->switch_name.' · '.$p->port_name,
                    'before' => $prev ? ($prev->device_display ?: ($prev->device_sysname ?: $prev->device_hostname)).' · '.$prev->port_ifname.($prev->port_ifalias ? ' · '.$prev->port_ifalias : '') : '',
                    'before_at' => $prev->last_seen ?? null, 'nb' => $nb->name ?? null, 'nb_url' => $nb->url ?? null,
                    'cur_online' => (bool) ($cur->is_online ?? false), 'cur_place' => $curPlace, 'cur_at' => $cur ? ($cur->is_online ? $cur->first_seen : $cur->last_seen) : null];
            }
        }
        usort($service, fn ($x, $y) => strcmp($y->seen_at, $x->seen_at));

        return $service;
    }

    /** Installation audit as a PDF file (download). */
    private function installPdf(Request $request)
    {
        $data = $this->installData($request) + ['t' => fn ($k, $r = []) => T::get($k, $r), 'generated' => Carbon::now()->format('d.m.Y H:i'),
            'user' => $request->user()?->username ?? $request->user()?->name ?? '', 'version' => P::VERSION];
        if (! $data['iSel']) {
            abort(404);
        }
        $html = view(P::PLUGIN_NAME.'::pdf.install_audit', $data)->render();
        if (! class_exists(\Dompdf\Dompdf::class)) { // PDF library missing -> printable page (browser: Save as PDF)
            return response($html.'<script>window.print()</script>');
        }
        $pdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();
        $name = 'audit_'.preg_replace('/[^A-Za-z0-9_\-]+/', '_', $data['iSel'] === 'all' ? 'all' : ($data['iPorts'][$data['iSel']]['switch'].'_'.$data['iPorts'][$data['iSel']]['port']))
            .'_'.$data['iRange']['from'].'_'.$data['iRange']['to'].'.pdf';

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    /** Settings of the SOHO detection as the detector wants them. */
    private static function sohoCfg(): array
    {
        return ['keyword' => (string) PluginSettings::get('soho_keyword'), 'minutes' => (int) PluginSettings::get('soho_nomac_minutes'), 'min_macs' => max(2, (int) PluginSettings::get('soho_min_macs')),
            'days' => max(1, (int) PluginSettings::get('soho_days')), 'skip' => PluginSettings::portAliasKeywords(),
            'ignore' => \ArK761\LibreFdbHistory\Support\SohoDetect::keywords((string) PluginSettings::get('soho_ignore')),
            'skip_install' => (int) PluginSettings::get('soho_skip_install') === 1,
            'ignore_sw' => \ArK761\LibreFdbHistory\Support\SohoDetect::keywords((string) PluginSettings::get('soho_ignore_sw')),
            'speeds' => \ArK761\LibreFdbHistory\Support\SohoDetect::speeds((string) PluginSettings::get('soho_speeds'))];
    }

    /** Tab "SOHO detection": link up without MAC, several MACs at once, MultiPort ports. */
    private function sohoData(): array
    {
        $cfg = self::sohoCfg();
        $out = ['sCfg' => $cfg, 'sNomac' => [], 'sMulti' => [], 'sPorts' => [], 'sError' => null];
        try {
            $db = DB::connection(P::DB_CONNECTION);
            $libre = DB::connection();
            $out['sNomac'] = \ArK761\LibreFdbHistory\Support\SohoDetect::nomac($db, $cfg['minutes'], null, $cfg['ignore'], $cfg['ignore_sw'], $cfg['skip_install']);
            $out['sMulti'] = \ArK761\LibreFdbHistory\Support\SohoDetect::multiMac($libre, $db, $cfg['days'], $cfg['min_macs'], $cfg['keyword'], array_merge($cfg['skip'], $cfg['ignore']), null, $cfg['ignore_sw'], $cfg['skip_install']);
            $out['sPorts'] = \ArK761\LibreFdbHistory\Support\SohoDetect::multiPorts($db, $cfg['ignore'], $cfg['ignore_sw'], $cfg['skip_install']);
        } catch (Throwable $e) {
            $out['sError'] = $e->getMessage();
        }

        return $out;
    }

    /** Tab "NetBox watch": objects / MACs checked in the background, last checks. */
    private function watchData(Request $request): array
    {
        $day = self::date($request->query('day')) ?? Carbon::today();
        $out = ['wById' => [], 'wByMac' => [], 'wLog' => [], 'wEvents' => [], 'wDay' => $day->toDateString(), 'nbState' => null, 'dbError' => null];
        try {
            $db = DB::connection(P::DB_CONNECTION);
            $out['wById'] = $db->table('netbox_watch')
                ->leftJoin('netbox_macs', fn ($j) => $j->on('netbox_macs.object', '=', 'netbox_watch.object')->on('netbox_macs.object_id', '=', 'netbox_watch.object_id')
                    ->on('netbox_macs.mac_address', '=', 'netbox_watch.mac_address')->whereNull('netbox_macs.valid_to'))
                ->orderByDesc('netbox_watch.since')->limit(1000)
                ->get(['netbox_watch.*', 'netbox_macs.name', 'netbox_macs.url'])->all();
            $macs = $db->table('netbox_watch_mac')->orderByDesc('since')->limit(1000)->get();
            $last = $db->table('fdb_entries')->whereIn('mac_address', $macs->pluck('mac_address')->all() ?: ['-'])
                ->orderByDesc('last_seen')->get(['mac_address', 'vendor', 'vlan'])->unique('mac_address')->keyBy('mac_address');
            foreach ($macs as $m) {
                $m->vendor = $last[$m->mac_address]->vendor ?? null;
                $m->vlan = $last[$m->mac_address]->vlan ?? null;
            }
            $out['wByMac'] = $macs->all();
            $out['wLog'] = $db->table('netbox_watch_log')->whereBetween('at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
                ->orderByDesc('id')->limit(1000)->get()->all();
            $out['wEvents'] = $db->table('netbox_watch_events')->whereBetween('at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
                ->orderByDesc('id')->limit(5000)->get()->all();
            $out['nbState'] = self::nbState($db, '-');
        } catch (Throwable $e) {
            $out['dbError'] = $e->getMessage();
        }

        return $out;
    }

    /** When the NetBox MAC index was read last and when the scheduler reads it next (tooltip next to "—"). */
    private static function nbIndex(): ?array
    {
        if (! NetBox::enabled()) {
            return null;
        }
        try {
            $db = DB::connection(P::DB_CONNECTION);
            // MACs that are searched in NetBox BY MAC right now: when next, until when
            $every = PluginSettings::watchEvery('mac');
            $watch = [];
            if ($every > 0) {
                $now = Carbon::now();
                foreach ($db->table('netbox_watch_mac')->where(fn ($w) => $w->whereNull('until')->orWhere('until', '>=', $now))
                    ->orderByDesc('since')->limit(2000)->get(['mac_address', 'every', 'checked_at', 'until']) as $w) {
                    $min = max(1, (int) ($w->every ?? $every));
                    // netbox-watch runs every minute; a row is due "every" minutes (minus 20 s) after its last check
                    $due = max($w->checked_at ? Carbon::parse($w->checked_at)->getTimestamp() + $min * 60 - 20 : 0, $now->getTimestamp() + 1);
                    $next = Carbon::createFromTimestamp((int) (ceil($due / 60) * 60), $now->getTimezone());
                    if (! $w->until || $next->lte(Carbon::parse($w->until))) {
                        $watch[$w->mac_address] = ['every' => $min, 'next' => $next->format('H:i'), 'until' => $w->until ? Carbon::parse($w->until)->format('H:i') : null];
                    }
                }
            }
            $last = $db->table('netbox_syncs')->where('status', 'ok')->orderByDesc('id')->value('started_at');
            if (! $last) {
                return ['at' => null, 'next' => null, 'every' => $every, 'watch' => $watch];
            }
            // netbox-sync runs on every 5th minute and only when "netbox_refresh" minutes have passed
            $due = Carbon::parse($last)->addMinutes(max(5, (int) PluginSettings::get('netbox_refresh')))->getTimestamp();
            $due = max($due, Carbon::now()->getTimestamp() + 1);

            return ['at' => Carbon::parse($last)->format('d.m. H:i'), 'next' => Carbon::createFromTimestamp((int) (ceil($due / 300) * 300), Carbon::now()->getTimezone())->format('H:i'),
                'every' => $every, 'watch' => $watch];
        } catch (Throwable) {
            return null;
        }
    }

    /** NetBox state of one MAC for the MAC page: quick check running for it? full refresh running / last / next. */
    private static function nbState($db, string $mac): ?array
    {
        if (! NetBox::enabled()) {
            return null;
        }
        try {
            $last = $db->table('netbox_syncs')->where('status', 'ok')->orderByDesc('id')->value('started_at');
            $every = max(5, (int) PluginSettings::get('netbox_refresh'));
            $w = \Illuminate\Support\Facades\Cache::get(\ArK761\LibreFdbHistory\Console\NetboxWatchCommand::LAST);

            return [
                'running' => Background::status(self::netboxLog())['running'] || $db->table('netbox_syncs')->where('status', 'running')
                    ->where('started_at', '>=', Carbon::now()->subHour())->exists(),
                'by_id' => $db->table('netbox_watch')->where('mac_address', $mac)->exists(),
                'by_mac' => $db->table('netbox_watch_mac')->where('mac_address', $mac)->exists(),
                'every' => PluginSettings::watchEvery($db->table('netbox_watch_mac')->where('mac_address', $mac)->exists() ? 'mac' : 'id'),
                'checked' => $w['at'] ?? null ? Carbon::parse($w['at'])->format('H:i') : null,
                'index' => $last ? Carbon::parse($last)->format('d.m.Y H:i') : null,
                'next' => $last ? Carbon::parse($last)->addMinutes($every)->format('H:i') : null,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** Scale of the time axis: hours / days / weeks / months depending on the shown period. */
    private static function storyTicks(Carbon $from, Carbon $to): array
    {
        $span = max(1, $to->getTimestamp() - $from->getTimestamp());
        $days = $span / 86400;
        [$unit, $step, $fmt] = match (true) {
            $days <= 1.5 => ['hour', $days <= 0.6 ? 1 : 3, 'H:i'],
            $days <= 3 => ['hour', 6, 'd.m. H:i'],
            $days <= 16 => ['day', 1, 'd.m.'],
            $days <= 45 => ['day', 3, 'd.m.'],
            $days <= 200 => ['week', 1, 'd.m.'],
            $days <= 800 => ['month', 1, 'm/Y'],
            default => ['month', 3, 'm/Y'],
        };
        $t = $from->copy();
        $t = match ($unit) {
            'hour' => $t->startOfHour()->addHour(),
            'day' => $t->startOfDay()->addDay(),
            'week' => $t->startOfWeek(Carbon::MONDAY)->addWeek(),
            'month' => $t->startOfMonth()->addMonth(),
        };
        $ticks = [];
        while ($t->lt($to) && count($ticks) < 40) {
            $ticks[] = ['left' => round(($t->getTimestamp() - $from->getTimestamp()) / $span * 100, 3), 'label' => $t->format($fmt)];
            $t = match ($unit) {
                'hour' => $t->addHours($step),
                'day' => $t->addDays($step),
                'week' => $t->addWeeks($step),
                'month' => $t->addMonths($step),
            };
        }

        return $ticks;
    }

    /** Duration in words with up to 3 parts in the plugin language (e.g. "1 rok 6 mesiacov 5 dní"). */
    private static function words(int $sec): string
    {
        if ($sec < 60) {
            return $sec <= 0 ? '0' : '< 1 min';
        }

        $sec = (int) (round($sec / 60) * 60); // minutes are enough
        return \Carbon\CarbonInterval::seconds($sec)->cascade()->locale(PluginSettings::locale())->forHumans(['parts' => 3]);
    }

    /**
     * Online periods (union of all places, several VLANs at once count once) and the offline gaps between them,
     * newest first: [['from' => .., 'to' => .., 'duration' => ..], ...].
     */
    private static function storyPeriods($entries, $segments, Carbon $from, Carbon $now, int $since = 0): array
    {
        $iv = [];
        foreach ($segments as $list) {
            foreach ($list as $seg) {
                if ($seg->state !== 'online') {
                    continue;
                }
                $a = max(Carbon::parse($seg->started_at)->getTimestamp(), $from->getTimestamp());
                $b = min($seg->ended_at ? Carbon::parse($seg->ended_at)->getTimestamp() : Carbon::now()->getTimestamp(), $now->getTimestamp());
                if ($b > $a) {
                    $iv[] = [$a, $b, $seg->ended_at === null];
                }
            }
        }
        usort($iv, fn ($x, $y) => $x[0] <=> $y[0]);
        $on = [];
        foreach ($iv as $i) {
            if ($on && $i[0] <= $on[count($on) - 1][1] + 60) {
                $on[count($on) - 1][1] = max($on[count($on) - 1][1], $i[1]);
                $on[count($on) - 1][2] = $on[count($on) - 1][2] || $i[2];
            } else {
                $on[] = $i;
            }
        }
        $start = max(Carbon::parse($entries->min('first_seen'))->getTimestamp(), $from->getTimestamp());
        $off = [];
        $cut = function (array $p) use ($since): ?array { // offline before the first plugin sync is unknown
            $p[0] = max($p[0], $since);

            return $p[1] - $p[0] > 60 ? $p : null;
        };
        $cursor = $start;
        foreach ($on as $o) {
            if ($o[0] - $cursor > 60 && ($c = $cut([$cursor, $o[0], false]))) {
                $off[] = $c;
            }
            $cursor = max($cursor, $o[1]);
        }
        if ($now->getTimestamp() - $cursor > 60 && ! ($on && end($on)[2]) && ($c = $cut([$cursor, $now->getTimestamp(), true]))) {
            $off[] = $c;
        }
        $onSum = array_sum(array_map(fn ($p) => $p[1] - $p[0], $on));
        $offSum = array_sum(array_map(fn ($p) => $p[1] - $p[0], $off));
        $pct = fn (int $x) => $onSum + $offSum > 0 ? round($x / ($onSum + $offSum) * 100, 1) : 0;
        $fmt = function (array $p): array {
            $a = Carbon::createFromTimestamp($p[0], date_default_timezone_get());
            $b = Carbon::createFromTimestamp($p[1], date_default_timezone_get());

            return [
                'day' => $a->format('d.m.Y'),
                'from' => $a->format('H:i'),
                'to' => $p[2] ? null : ($a->isSameDay($b) ? $b->format('H:i') : $b->format('d.m.Y H:i')),
                'duration' => self::words($p[1] - $p[0]),
                'sec' => $p[1] - $p[0],
            ];
        };

        return [
            'online' => array_reverse(array_map($fmt, $on)),
            'offline' => array_reverse(array_map($fmt, $off)),
            'online_total' => self::words($onSum),
            'offline_total' => self::words($offSum),
            'online_pct' => $pct($onSum),
            'offline_pct' => $pct($offSum),
        ];
    }

    /** One-sentence summary: time online / offline in the period, places, moves, disconnections, first seen. */
    private static function storySummary($entries, $segments, array $events, Carbon $from, Carbon $now): array
    {
        $online = [];
        $drops = 0;
        foreach ($segments as $list) {
            foreach ($list as $seg) {
                $a = max(Carbon::parse($seg->started_at)->getTimestamp(), $from->getTimestamp());
                $b = $seg->ended_at ? Carbon::parse($seg->ended_at)->getTimestamp() : $now->getTimestamp();
                if ($b <= $a) {
                    continue;
                }
                if ($seg->state === 'online') {
                    $online[] = [$a, $b];
                } elseif (Carbon::parse($seg->started_at)->gte($from)) {
                    $drops++; // went offline inside the period
                }
            }
        }
        // online time = union of online intervals (several VLANs at the same time count once)
        usort($online, fn ($x, $y) => $x[0] <=> $y[0]);
        $total = 0;
        $cur = null;
        foreach ($online as $iv) {
            if ($cur && $iv[0] <= $cur[1]) {
                $cur[1] = max($cur[1], $iv[1]);
            } else {
                if ($cur) {
                    $total += $cur[1] - $cur[0];
                }
                $cur = $iv;
            }
        }
        if ($cur) {
            $total += $cur[1] - $cur[0];
        }
        $firstSeen = Carbon::parse($entries->min('first_seen'));
        $start = max($firstSeen->getTimestamp(), $from->getTimestamp());
        $known = max(0, $now->getTimestamp() - $start);
        $loc = PluginSettings::locale();
        $human = fn (int $sec) => $sec <= 0 ? '0' : Carbon::now()->locale($loc)->subSeconds($sec)->diffForHumans(null, true, false, 2);

        return [
            'online' => $human($total),
            'offline' => $human(max(0, $known - $total)),
            'always' => $total >= $known - 60 && $drops === 0,
            'places' => $entries->count(),
            'moves' => count(array_filter($events, fn ($e) => in_array($e['type'], ['move_port', 'move_sw'], true))),
            'drops' => $drops,
            'first' => $firstSeen->format('d.m.Y H:i'),
        ];
    }

    /**
     * Events of a MAC from the plugin DB: moves (new switch / port / VLAN), NetBox changes (name, tenant, ...
     * deleted in NetBox) and renamed switches / ports in LibreNMS. Exact times, newest first.
     */
    private static function storyEvents($db, string $mac, $entries, Carbon $from, Carbon $now, int $span): array
    {
        $events = [];
        $place = fn ($e) => 'VLAN '.($e->vlan ?: '—').' · '.($e->device_display ?: ($e->device_sysname ?: $e->device_hostname)).' '.$e->port_ifname;
        $add = function (string $type, string $time, string $text, ?array $move = null) use (&$events, $from, $now, $span): void {
            $ts = Carbon::parse($time);
            if ($ts->lt($from) || $ts->gt($now)) {
                return;
            }
            $events[] = ['type' => $type, 'time' => $ts->format('d.m.Y H:i'), 'ts' => $ts->getTimestamp(), 'text' => $text, 'move' => $move,
                'left' => round(($ts->getTimestamp() - $from->getTimestamp()) / $span * 100, 3)];
        };

        // 1) moves: the MAC appeared at a new place; "from" = the place where it was seen last before
        $sorted = $entries->sortBy('first_seen')->values();
        foreach ($sorted as $i => $e) {
            if ($i === 0) {
                $add('new', $e->first_seen, T::get('story.ev_first').': '.$place($e));
                continue;
            }
            // same switch + port, only another VLAN (e.g. an AP with several SSIDs) = "new VLAN on the port", not a move
            $samePort = $sorted->slice(0, $i)->first(fn ($p) => $p->librenms_device_id === $e->librenms_device_id
                && $p->port_key === $e->port_key && (int) $p->vlan !== (int) $e->vlan);
            $sw = fn ($x) => $x->device_display ?: ($x->device_sysname ?: $x->device_hostname);
            $card = fn ($x) => ['sw' => $sw($x), 'port' => $x->port_ifname, 'alias' => $x->port_ifalias, 'vlan' => $x->vlan ?: '—', 'vlan_name' => trim($x->vlan_name.(! empty($x->vlan_group) ? ' · '.$x->vlan_group : ''))];
            $pv = fn ($x) => T::get('story.port').' '.$x->port_ifname.' · VLAN '.($x->vlan ?: '—');
            if ($samePort) { // VLAN move on the same port: from the VLAN seen there last before
                $fromVlan = $sorted->slice(0, $i)->filter(fn ($p) => $p->librenms_device_id === $e->librenms_device_id && $p->port_key === $e->port_key)
                    ->sortByDesc('last_seen')->first();
                $add('vlan', $e->first_seen, T::get('story.txt_vlan', ['switch' => $sw($e), 'port' => $e->port_ifname,
                    'from' => $fromVlan->vlan ?: '—', 'to' => $e->vlan ?: '—']), ['from' => $card($fromVlan), 'to' => $card($e), 'changed' => ['vlan']]);
                continue;
            }
            $prev = $sorted->slice(0, $i)->sortByDesc('last_seen')->first(); // where it was seen last before
            if (! $prev) {
                continue;
            }
            if ($prev->librenms_device_id === $e->librenms_device_id) { // same switch, other port
                $add('move_port', $e->first_seen, T::get('story.txt_move_port', ['switch' => $sw($e),
                    'from_port' => $prev->port_ifname, 'from_vlan' => $prev->vlan ?: '—', 'to_port' => $e->port_ifname, 'to_vlan' => $e->vlan ?: '—']),
                    ['from' => $card($prev), 'to' => $card($e), 'changed' => array_merge(['port'], (int) $prev->vlan !== (int) $e->vlan ? ['vlan'] : [])]);
            } else { // other switch
                $add('move_sw', $e->first_seen, T::get('story.txt_move_sw', ['from_sw' => $sw($prev), 'from' => $pv($prev), 'to_sw' => $sw($e), 'to' => $pv($e)]),
                    ['from' => $card($prev), 'to' => $card($e), 'changed' => array_merge(['sw'], (int) $prev->vlan !== (int) $e->vlan ? ['vlan'] : [])]);
            }
        }

        // 2) NetBox: only what changes the meaning of the MAC - device RENAMED and DELETED in NetBox
        try {
            $states = $db->table('netbox_macs')->where('mac_address', $mac)->orderBy('first_seen')->orderBy('id')->get()
                ->groupBy(fn ($r) => $r->object.'|'.$r->object_id);
            foreach ($states as $list) {
                $list = $list->values();
                foreach ($list as $i => $st) {
                    if ($i > 0 && (string) $list[$i - 1]->name !== (string) $st->name) {
                        $add('netbox', $st->first_seen, 'NetBox: '.T::get('story.ev_nb_rename').': '.$list[$i - 1]->name.' → '.$st->name);
                    }
                    if ($st->deleted_at && $st->valid_to === null) {
                        $add('netbox', $st->deleted_at, 'NetBox: '.$st->name.' – '.T::get(($st->mac_removed ?? false) ? 'netbox.removed' : 'netbox.deleted'));
                    }
                }
            }
        } catch (Throwable) {
            // NetBox tables not there yet
        }

        // 3) LibreNMS: switch / port of the places renamed (history of names in the plugin DB)
        try {
            $devIds = $entries->pluck('librenms_device_id')->filter()->unique()->all();
            foreach ($db->table('device_names')->whereIn('librenms_device_id', $devIds ?: [0])->orderBy('valid_from')->get()
                ->groupBy('librenms_device_id') as $list) {
                $list = $list->values();
                for ($i = 1; $i < count($list); $i++) {
                    $a = $list[$i - 1];
                    $b = $list[$i];
                    $add('rename', $b->valid_from, T::get('story.ev_sw').': '.($a->display ?: ($a->sysname ?: $a->hostname)).' → '.($b->display ?: ($b->sysname ?: $b->hostname)));
                }
            }
            $portIds = $entries->pluck('librenms_port_id')->filter()->unique()->all();
            foreach ($db->table('port_names')->whereIn('librenms_port_id', $portIds ?: [0])->orderBy('valid_from')->get()
                ->groupBy('librenms_port_id') as $list) {
                $list = $list->values();
                for ($i = 1; $i < count($list); $i++) {
                    $a = $list[$i - 1];
                    $b = $list[$i];
                    $add('rename', $b->valid_from, T::get('story.ev_port').': '.trim($a->ifname.' '.$a->ifalias).' → '.trim($b->ifname.' '.$b->ifalias));
                }
            }
        } catch (Throwable) {
            // name history tables not there yet
        }

        usort($events, fn ($x, $y) => $y['ts'] <=> $x['ts']);
        foreach ($events as $i => &$ev) {
            $ev['id'] = 'ev'.$i; // link between the marker on the axis and the row below
        }
        unset($ev);

        return $events;
    }

    private function stats(Request $request): array
    {
        // only switch + VLAN criteria are used on the statistics page
        $filter = FdbFilter::fromRequest($request);
        foreach (['mac', 'vendor', 'port', 'state', 'new_days', 'older_days', 'has_vlan'] as $unused) {
            $filter->values[$unused] = '';
        }

        // one period for the whole page, default = whole history
        $period = (string) $request->query('period', 'all');
        $period = in_array($period, self::STATS_PERIODS, true) ? $period : 'all';
        $from = self::date($request->query('date_from'));
        $to = self::date($request->query('date_to'));
        $calendar = $from || $to;
        // calendar periods (week starts on Monday)
        if (! $calendar && in_array($period, ['this_week', 'last_week', 'this_month', 'last_month'], true)) {
            $now = Carbon::now();
            [$from, $to] = match ($period) {
                'this_week' => [$now->copy()->startOfWeek(Carbon::MONDAY), $now->copy()],
                'last_week' => [$now->copy()->startOfWeek(Carbon::MONDAY)->subWeek(), $now->copy()->startOfWeek(Carbon::MONDAY)->subWeek()->endOfWeek(Carbon::SUNDAY)],
                'this_month' => [$now->copy()->startOfMonth(), $now->copy()],
                'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            };
            $calendar = true;
            $periodRange = true; // keep the dropdown on this period (dates are not put into the form)
        }

        // entry was present at some time inside the period
        $scope = function ($q, bool $forMovers = false) use ($filter, $period, $from, $to, $calendar) {
            $filter->apply($q);
            if ($calendar) {
                $q->when($from, fn ($w) => $w->where('last_seen', '>=', $from->copy()->startOfDay()))
                    ->when($to, fn ($w) => $w->where('first_seen', '<=', $to->copy()->endOfDay()));
            } elseif ($period === 'now') {
                // movers need some time span -> last 24 h, everything else = online right now
                $forMovers ? $q->where('last_seen', '>=', Carbon::now()->subDay()) : $q->where('is_online', 1);
            } elseif ($period !== 'all') {
                $q->where('last_seen', '>=', Carbon::now()->subDays((int) $period));
            }

            return $q;
        };

        $named = isset($periodRange);
        $data = ['filter' => $filter->values, 'period' => $period,
            'dateFrom' => $named ? null : $from?->toDateString(), 'dateTo' => $named ? null : $to?->toDateString(),
            'rangeText' => $named ? $from->format('d.m.Y').' – '.$to->format('d.m.Y') : null,
            'vlans' => collect(), 'vlanSwitches' => [], 'movers' => collect(), 'totals' => null, 'dbError' => null,
            'showFrom' => null, 'showTo' => null, 'rank' => 'movers', 'top' => 10, 'gap' => 0, 'moves' => 'all', 'rankRows' => [],
            'rankFrom' => null, 'rankTo' => null];

        // dates shown in the calendar for the chosen period (so the user sees what "last month" means)
        $today = Carbon::today();
        [$showFrom, $showTo] = match (true) {
            $calendar => [$from, $to ?? $today],
            $period === 'now' => [$today, $today],
            ctype_digit($period) => [Carbon::now()->subDays((int) $period), $today],
            default => [null, $today], // whole history: from the oldest record (filled below)
        };

        try {
            $db = DB::connection(P::DB_CONNECTION);
            if ($showFrom === null) {
                $oldest = $db->table('fdb_entries')->min('first_seen');
                $showFrom = $oldest ? Carbon::parse($oldest) : $today;
            }
            $data['showFrom'] = $showFrom->toDateString();
            $data['showTo'] = $showTo->toDateString();
            $name = 'MAX(COALESCE(NULLIF(device_display, \'\'), NULLIF(device_sysname, \'\'), device_hostname))';

            $data['totals'] = $scope($db->table('fdb_entries'))->selectRaw(
                'COUNT(DISTINCT mac_address) AS macs, COUNT(DISTINCT CASE WHEN is_online = 1 THEN mac_address END) AS online,
                 COUNT(DISTINCT vlan) AS vlans, COUNT(DISTINCT librenms_device_id) AS switches')->first();

            $data['vlans'] = $scope($db->table('fdb_entries'))
                ->select('vlan', $db->raw('MAX(vlan_name) AS vlan_name'),
                    $db->raw('COUNT(DISTINCT mac_address) AS macs'),
                    $db->raw('COUNT(DISTINCT CASE WHEN is_online = 1 THEN mac_address END) AS online'),
                    $db->raw('COUNT(DISTINCT librenms_device_id) AS switches'))
                ->groupBy('vlan')->orderByDesc('macs')->limit(50)->get();
            $nbv = \ArK761\LibreFdbHistory\Support\NetBoxVlans::names($data['vlans']->pluck('vlan')->all());
            foreach ($data['vlans'] as $v) {
                if (isset($nbv[$v->vlan])) {
                    $v->vlan_name = $nbv[$v->vlan]->name;
                    $v->vlan_group = $nbv[$v->vlan]->group_name;
                    $v->vlan_url = $nbv[$v->vlan]->url;
                }
            }

            if ($data['vlans']->isNotEmpty()) {
                foreach ($scope($db->table('fdb_entries'))->whereIn('vlan', $data['vlans']->pluck('vlan')->all())
                    ->select('vlan', 'librenms_device_id', $db->raw("$name AS name"),
                        $db->raw('COUNT(DISTINCT mac_address) AS macs'),
                        $db->raw('COUNT(DISTINCT CASE WHEN is_online = 1 THEN mac_address END) AS online'))
                    ->groupBy('vlan', 'librenms_device_id')->orderByDesc('macs')->get() as $row) {
                    $data['vlanSwitches'][$row->vlan][] = $row;
                }
            }

            $data['movers'] = $scope($db->table('fdb_entries'), true)
                ->select('mac_address', $db->raw('MAX(vendor) AS vendor'),
                    $db->raw('COUNT(*) AS locations'),
                    $db->raw('COUNT(DISTINCT librenms_device_id) AS switches'),
                    $db->raw('COUNT(DISTINCT vlan) AS vlans'),
                    $db->raw('MAX(is_online) AS online'),
                    $db->raw('MAX(last_seen) AS last_seen'))
                ->groupBy('mac_address')->having('locations', '>', 1)
                ->orderByDesc('locations')->orderByDesc('last_seen')->limit(25)->get();
            // ---- rankings (top N) for the chosen period
            $A = match (true) {
                $calendar && $from !== null => $from->copy()->startOfDay(),
                $period === 'now' => Carbon::now()->subDay(),
                ctype_digit($period) => Carbon::now()->subDays((int) $period),
                default => $showFrom->copy()->startOfDay(),
            };
            $B = $calendar && $to !== null && $to->copy()->endOfDay()->lt(Carbon::now()) ? $to->copy()->endOfDay() : Carbon::now();
            $rank = (string) $request->query('rank', 'movers');
            $rank = in_array($rank, self::RANKS, true) ? $rank : 'movers';
            $top = (int) $request->query('top', 10);
            $top = in_array($top, [10, 20, 50, 100], true) ? $top : 10;
            $gap = max(0, min(1440, (int) $request->query('gap', 0)));
            $moves = $request->query('moves') === 'sw' ? 'sw' : 'all';
            $data = array_merge($data, ['rank' => $rank, 'top' => $top, 'gap' => $gap, 'moves' => $moves,
                'rankFrom' => $A->format('d.m.Y H:i'), 'rankTo' => $B->format('d.m.Y H:i')]);
            $data['rankRows'] = self::ranking($db, $filter, $rank, $top, $gap, $moves, $A, $B);
        } catch (Throwable $e) {
            $data['dbError'] = $e->getMessage();
        }

        return $data;
    }

    /** Rankings on the statistics page. */
    public const RANKS = ['movers', 'always_on', 'flappers', 'most_online', 'least_online', 'most_vlans', 'busy_ports', 'busy_switches', 'gone'];

    /**
     * Top N of one ranking for the period [A, B] (switch / VLAN filters applied to the place of the MAC).
     * Online / offline time comes from the timeline segments, only after the first plugin sync
     * (before that the plugin does not know). $gap = offline pieces shorter than this (minutes) are ignored.
     */
    private static function ranking($db, FdbFilter $filter, string $rank, int $top, int $gap, string $moves, Carbon $A, Carbon $B): array
    {
        $since = ($s = $db->table('sync_runs')->min('started_at')) ? Carbon::parse($s) : $A;
        $a = $A->copy()->max($since)->format('Y-m-d H:i:s');
        $b = $B->format('Y-m-d H:i:s');
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $entries = fn () => $filter->apply($db->table('fdb_entries'));
        $name = 'MAX(COALESCE(NULLIF(device_display, \'\'), NULLIF(device_sysname, \'\'), device_hostname))';
        $rows = [];

        // online seconds + drops per MAC in the period (segments of the places in the filter)
        $onlineStats = function () use ($db, $filter, $a, $b, $now, $gap) {
            $q = $filter->apply($db->table('fdb_entries')->join('fdb_segments', 'fdb_segments.fdb_entry_id', '=', 'fdb_entries.id'))
                ->where('fdb_segments.started_at', '<', $b)
                ->where(fn ($w) => $w->whereNull('fdb_segments.ended_at')->orWhere('fdb_segments.ended_at', '>', $a));
            $on = (clone $q)->where('fdb_segments.state', 'online')->groupBy('fdb_entries.mac_address')
                ->selectRaw('fdb_entries.mac_address AS mac, MAX(fdb_entries.vendor) AS vendor,
                    SUM(GREATEST(0, TIMESTAMPDIFF(SECOND, GREATEST(fdb_segments.started_at, ?), LEAST(COALESCE(fdb_segments.ended_at, ?), ?)))) AS on_sec,
                    MIN(fdb_entries.first_seen) AS first_seen, MAX(fdb_entries.is_online) AS online', [$a, $now, $b])
                ->get()->keyBy('mac');
            // a drop = offline piece of a place while the MAC is online NOWHERE else (a move is not a drop)
            $off = (clone $q)->where('fdb_segments.state', 'offline')->where('fdb_segments.started_at', '>=', $a)
                ->whereRaw('TIMESTAMPDIFF(SECOND, fdb_segments.started_at, COALESCE(fdb_segments.ended_at, ?)) >= ?', [$now, $gap * 60])
                ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('fdb_segments AS o')->join('fdb_entries AS oe', 'oe.id', '=', 'o.fdb_entry_id')
                    ->whereColumn('oe.mac_address', 'fdb_entries.mac_address')->whereColumn('oe.id', '<>', 'fdb_entries.id')
                    ->where('o.state', 'online')->whereColumn('o.started_at', '<=', 'fdb_segments.started_at')
                    ->where(fn ($x) => $x->whereNull('o.ended_at')->orWhereColumn('o.ended_at', '>', 'fdb_segments.started_at')))
                ->groupBy('fdb_entries.mac_address')
                ->selectRaw('fdb_entries.mac_address AS mac, COUNT(*) AS drops,
                    SUM(TIMESTAMPDIFF(SECOND, fdb_segments.started_at, LEAST(COALESCE(fdb_segments.ended_at, ?), ?))) AS off_sec', [$now, $b])
                ->get()->keyBy('mac');
            $out = [];
            foreach ($on as $mac => $r) {
                $known = max(1, Carbon::parse($b)->getTimestamp() - max(Carbon::parse($a)->getTimestamp(), Carbon::parse($r->first_seen)->getTimestamp()));
                $onSec = min((int) $r->on_sec, $known);
                $out[$mac] = ['mac' => $mac, 'vendor' => $r->vendor, 'online' => (int) $r->online, 'on_sec' => $onSec,
                    'pct' => round($onSec / $known * 100, 1), 'drops' => (int) ($off[$mac]->drops ?? 0),
                    'off_avg' => isset($off[$mac]) ? (int) ($off[$mac]->off_sec / max(1, $off[$mac]->drops)) : 0];
            }

            return $out;
        };

        switch ($rank) {
            case 'movers': // new places of already known MACs inside the period
                $rows = $entries()->where('first_seen', '>=', $A)->where('first_seen', '<=', $B)
                    ->whereExists(fn ($e) => $e->selectRaw('1')->from('fdb_entries AS older')
                        ->whereColumn('older.mac_address', 'fdb_entries.mac_address')->whereColumn('older.first_seen', '<', 'fdb_entries.first_seen')
                        ->when($moves === 'sw', fn ($w) => $w->whereColumn('older.librenms_device_id', '<>', 'fdb_entries.librenms_device_id')))
                    ->groupBy('mac_address')
                    ->selectRaw("mac_address AS mac, MAX(vendor) AS vendor, COUNT(*) AS moves, COUNT(DISTINCT librenms_device_id) AS switches,
                        MAX(is_online) AS online, MAX(first_seen) AS last_move")
                    ->orderByDesc('moves')->orderByDesc('last_move')->limit($top)->get()->map(fn ($r) => (array) $r)->all();
                break;
            case 'always_on':
            case 'flappers':
            case 'most_online':
            case 'least_online':
                $all = $onlineStats();
                $list = array_values($all);
                if ($rank === 'always_on') {
                    $list = array_filter($list, fn ($r) => $r['drops'] === 0 && $r['pct'] >= 99.9);
                    usort($list, fn ($x, $y) => $y['on_sec'] <=> $x['on_sec']);
                } elseif ($rank === 'flappers') {
                    $list = array_filter($list, fn ($r) => $r['drops'] > 0);
                    usort($list, fn ($x, $y) => [$y['drops'], $x['pct']] <=> [$x['drops'], $y['pct']]);
                } elseif ($rank === 'most_online') {
                    usort($list, fn ($x, $y) => [$y['pct'], $y['on_sec']] <=> [$x['pct'], $x['on_sec']]);
                } else {
                    usort($list, fn ($x, $y) => [$x['pct'], $y['drops']] <=> [$y['pct'], $x['drops']]);
                }
                $rows = array_slice(array_values($list), 0, $top);
                foreach ($rows as &$r) {
                    $r['on_text'] = self::words($r['on_sec']);
                    $r['off_avg_text'] = $r['off_avg'] ? self::words($r['off_avg']) : '';
                }
                unset($r);
                break;
            case 'most_vlans':
                $rows = $entries()->where('last_seen', '>=', $A)->where('first_seen', '<=', $B)->where('vlan', '>', 0)
                    ->groupBy('mac_address')->havingRaw('COUNT(DISTINCT vlan) > 1')
                    ->selectRaw("mac_address AS mac, MAX(vendor) AS vendor, COUNT(DISTINCT vlan) AS vlans,
                        GROUP_CONCAT(DISTINCT vlan ORDER BY vlan SEPARATOR ', ') AS vlan_list, MAX(is_online) AS online")
                    ->orderByDesc('vlans')->limit($top)->get()->map(fn ($r) => (array) $r)->all();
                break;
            case 'busy_ports':
                $rows = $entries()->where('last_seen', '>=', $A)->where('first_seen', '<=', $B)
                    ->groupBy('librenms_device_id', 'port_key')
                    ->selectRaw("$name AS switch, MAX(port_ifname) AS port, MAX(port_ifalias) AS alias, MAX(librenms_device_id) AS device_id,
                        MAX(librenms_port_id) AS port_id, COUNT(DISTINCT mac_address) AS macs, COUNT(DISTINCT vlan) AS vlans,
                        COUNT(DISTINCT CASE WHEN is_online = 1 THEN mac_address END) AS online")
                    ->orderByDesc('macs')->limit($top)->get()->map(fn ($r) => (array) $r)->all();
                break;
            case 'busy_switches':
                $rows = $entries()->where('last_seen', '>=', $A)->where('first_seen', '<=', $B)
                    ->groupBy('librenms_device_id')
                    ->selectRaw("$name AS switch, MAX(librenms_device_id) AS device_id, COUNT(DISTINCT mac_address) AS macs,
                        COUNT(DISTINCT CASE WHEN first_seen >= ? THEN mac_address END) AS new_macs,
                        COUNT(DISTINCT CASE WHEN is_online = 1 THEN mac_address END) AS online", [$A])
                    ->orderByDesc('new_macs')->orderByDesc('macs')->limit($top)->get()->map(fn ($r) => (array) $r)->all();
                $drops = $filter->apply($db->table('fdb_entries')->join('fdb_segments', 'fdb_segments.fdb_entry_id', '=', 'fdb_entries.id'))
                    ->whereIn('librenms_device_id', array_column($rows, 'device_id') ?: [-1])
                    ->where('fdb_segments.state', 'offline')->where('fdb_segments.started_at', '>=', $a)->where('fdb_segments.started_at', '<=', $b)
                    ->whereRaw('TIMESTAMPDIFF(SECOND, fdb_segments.started_at, COALESCE(fdb_segments.ended_at, ?)) >= ?', [$now, $gap * 60])
                    ->groupBy('librenms_device_id')->selectRaw('librenms_device_id AS d, COUNT(*) AS n')->pluck('n', 'd');
                foreach ($rows as &$r) {
                    $r['drops'] = (int) ($drops[$r['device_id']] ?? 0);
                }
                unset($r);
                break;
            case 'gone': // seen in the same length of time BEFORE the period, not at all inside it
                $len = max(86400, $B->getTimestamp() - $A->getTimestamp());
                $before = $A->copy()->subSeconds($len);
                $rows = $entries()->groupBy('mac_address')
                    ->havingRaw('MAX(last_seen) < ? AND MAX(last_seen) >= ?', [$A, $before])
                    ->selectRaw("mac_address AS mac, MAX(vendor) AS vendor, MAX(last_seen) AS last_seen, COUNT(*) AS places")
                    ->orderByDesc('last_seen')->limit($top)->get()->map(fn ($r) => (array) $r)->all();
                break;
        }

        // NetBox names of the MACs (stored index) for the MAC rankings
        $macs = array_filter(array_column($rows, 'mac'));
        if ($macs) {
            try {
                $names = $db->table('netbox_macs')->whereIn('mac_address', $macs)->whereNull('valid_to')->whereNull('deleted_at')
                    ->groupBy('mac_address')->selectRaw('mac_address, MIN(name) AS name')->pluck('name', 'mac_address');
                foreach ($rows as &$r) {
                    $r['nb'] = $names[$r['mac']] ?? null;
                }
                unset($r);
            } catch (Throwable) {
            }
        }

        return $rows;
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
            if ($field === 'nbname') { // names of NetBox objects from the stored index (current first, then older / deleted)
                foreach ($db->table('netbox_macs')->when($q !== '', fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like]))
                    ->groupBy('name')->orderByRaw('MIN(CASE WHEN valid_to IS NULL AND deleted_at IS NULL THEN 0 ELSE 1 END)')->orderBy('name')
                    ->limit($limit)->select('name', $db->raw('COUNT(DISTINCT mac_address) AS macs'),
                        $db->raw('MIN(CASE WHEN valid_to IS NULL AND deleted_at IS NULL THEN 0 ELSE 1 END) AS old'))->get() as $n) {
                    $add($n->name, '  ('.$n->macs.' MAC'.($n->old ? ', '.T::get('device.former') : '').')');
                }

                return array_values($out);
            }
            if ($field === 'mac') {
                $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $q));
                foreach ($db->table('fdb_entries')->when($hex !== '', fn ($w) => $w->where('mac_address', 'like', "%$hex%"))
                    ->groupBy('mac_address')->orderByRaw('MAX(last_seen) DESC')->limit($limit)
                    ->select('mac_address', $db->raw('MAX(vendor) AS vendor'))->get() as $m) {
                    $mac = strtoupper(implode(':', str_split($m->mac_address, 2)));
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
                // VLAN IDs whose NetBox name / group matches the typed text
                $nbVids = [];
                if ($last !== '' && ! ctype_digit($last) && (int) PluginSettings::get('netbox_vlans')) {
                    try {
                        $nbVids = $db->table('vlan_names')->where(fn ($x) => $x->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($last).'%'])
                            ->orWhereRaw('LOWER(group_name) LIKE ?', ['%'.mb_strtolower($last).'%']))->distinct()->pluck('vid')->all();
                    } catch (Throwable) {
                    }
                }
                $chosen = array_values(array_filter($parts, 'ctype_digit')); // already in the list -> not offered again
                $list = $db->table('fdb_entries')->when($chosen, fn ($w) => $w->whereNotIn('vlan', $chosen))->when($last !== '', fn ($w) => $w->where(fn ($x) => $x
                        ->whereRaw('CAST(vlan AS CHAR) LIKE ?', [$last.'%'])->orWhereRaw('LOWER(vlan_name) LIKE ?', ['%'.mb_strtolower($last).'%'])
                        ->orWhereIn('vlan', $nbVids ?: [-1])))
                    ->groupBy('vlan')->orderByRaw('COUNT(*) DESC')->limit(50)
                    ->select('vlan', $db->raw('MAX(vlan_name) AS vlan_name'), $db->raw('COUNT(DISTINCT mac_address) AS macs'))->get();
                $nbv = \ArK761\LibreFdbHistory\Support\NetBoxVlans::names($list->pluck('vlan')->all());
                foreach ($list as $v) {
                    $name = isset($nbv[$v->vlan]) ? $nbv[$v->vlan]->name.($nbv[$v->vlan]->group_name ? ' · '.$nbv[$v->vlan]->group_name : '') : $v->vlan_name;
                    $out[] = ['value' => $prefix.$v->vlan, 'label' => $v->vlan.($name ? ' – '.$name : '').' ('.number_format($v->macs, 0, ',', ' ').' MAC)'];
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

    /** Server-side sorting of FDB entry tables (?sort=column&dir=asc|desc), whitelisted columns only. */
    public const SORTS = [
        'state' => 'is_online', 'mac' => 'mac_address', 'vendor' => 'vendor', 'port' => 'port_ifname', 'vlan' => 'vlan',
        'first' => 'first_seen', 'last' => 'last_seen',
        'switch' => "COALESCE(NULLIF(device_display, ''), NULLIF(device_sysname, ''), device_hostname)",
    ];

    private static function sorted($query, Request $request)
    {
        $sort = (string) $request->query('sort', '');
        if (! isset(self::SORTS[$sort])) {
            return $query->orderByDesc('is_online')->orderByDesc('last_seen');
        }
        $dir = $request->query('dir') === 'desc' ? 'DESC' : 'ASC';

        return $query->orderByRaw(self::SORTS[$sort].' '.$dir)->orderByDesc('last_seen');
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('Y-m-d', $value)->startOfDay();

            return $d->gt(Carbon::today()) ? Carbon::today() : $d; // a day that has not come yet cannot be chosen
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

        try { // a new NetBox quick check also refreshes the page
            $watch = DB::connection(P::DB_CONNECTION)->table('netbox_watch_log')->max('id');
        } catch (Throwable) {
            $watch = 0;
        }

        return ($run ? $run->id.':'.$run->status : '').'|'.$count.'|'.$watch;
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
