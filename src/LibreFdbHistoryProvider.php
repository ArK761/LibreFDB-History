<?php

namespace ArK761\LibreFdbHistory;

use ArK761\LibreFdbHistory\Hooks\MenuEntry;
use ArK761\LibreFdbHistory\Hooks\Settings;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

class LibreFdbHistoryProvider extends ServiceProvider
{
    public const PLUGIN_NAME = 'librefdb-history';

    public const VERSION = '0.0.1';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/librefdb-history.php', 'librefdb-history');
    }

    public function boot(PluginManagerInterface $pluginManager): void
    {
        // Hooks must always be published, otherwise LibreNMS removes the plugin from the UI.
        $pluginManager->publishHook(self::PLUGIN_NAME, MenuEntryHook::class, MenuEntry::class);
        $pluginManager->publishHook(self::PLUGIN_NAME, SettingsHook::class, Settings::class);

        if (! $pluginManager->pluginEnabled(self::PLUGIN_NAME)) {
            return;
        }

        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', self::PLUGIN_NAME);
    }
}
