<?php

namespace ArK761\LibreFdbHistory;

use ArK761\LibreFdbHistory\Console\InstallCommand;
use ArK761\LibreFdbHistory\Hooks\MenuEntry;
use ArK761\LibreFdbHistory\Hooks\Settings;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

class LibreFdbHistoryProvider extends ServiceProvider
{
    public const PLUGIN_NAME = 'librefdb-history';

    public const VERSION = '0.0.3';

    /** Name of the Laravel DB connection pointing to the plugin's own database. */
    public const DB_CONNECTION = 'librefdb';

    public const MIGRATIONS_PATH = __DIR__.'/../database/migrations';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/librefdb-history.php', 'librefdb-history');

        // Own connection to the plugin database. The LibreNMS database is never written to.
        config(['database.connections.'.self::DB_CONNECTION => array_merge([
            'driver' => 'mysql',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
        ], config('librefdb-history.connection'))]);
    }

    public function boot(PluginManagerInterface $pluginManager): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class]);
        }

        // Hooks must always be published, otherwise LibreNMS removes the plugin from the UI.
        $pluginManager->publishHook(self::PLUGIN_NAME, MenuEntryHook::class, MenuEntry::class);
        $pluginManager->publishHook(self::PLUGIN_NAME, SettingsHook::class, Settings::class);

        if (! $pluginManager->pluginEnabled(self::PLUGIN_NAME)) {
            return;
        }

        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', self::PLUGIN_NAME);
        $this->loadTranslationsFrom(__DIR__.'/../lang', self::PLUGIN_NAME);
    }
}
