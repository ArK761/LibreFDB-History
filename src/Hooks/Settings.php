<?php

namespace ArK761\LibreFdbHistory\Hooks;

use ArK761\LibreFdbHistory\LibreFdbHistoryProvider;
use Illuminate\Foundation\Auth\User;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;

class Settings implements SettingsHook
{
    public function authorize(User $user): bool
    {
        return true;
    }

    public function handle(string $pluginName, array $settings): array
    {
        return [
            'content_view' => "$pluginName::settings",
            'settings' => $settings,
            'version' => LibreFdbHistoryProvider::VERSION,
            'database' => config('librefdb-history.database'),
        ];
    }
}
