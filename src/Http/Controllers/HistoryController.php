<?php

namespace ArK761\LibreFdbHistory\Http\Controllers;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider as P;
use ArK761\LibreFdbHistory\Support\PluginSettings;
use ArK761\LibreFdbHistory\Support\Updater;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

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
        ];

        if ($tab === 'updates') {
            $data['installed'] = Updater::installed();
            $data['latest'] = PluginSettings::get('update_check') ? Updater::latest() : ['error' => 'disabled'];
            $data['available'] = Updater::updateAvailable($data['latest']);
            $data['update'] = Updater::status();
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
}
