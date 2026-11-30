<?php

namespace ArK761\LibreFdbHistory\Hooks;

use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;

class MenuEntry implements MenuEntryHook
{
    public function authorize(): bool
    {
        return true;
    }

    public function handle(string $pluginName): array
    {
        return ["$pluginName::menu", []];
    }
}
