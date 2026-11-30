<?php

namespace ArK761\LibreFdbHistory\Support;

/** Plugin translator: uses the plugin's own language setting, not the global app locale. */
class T
{
    public static function get(string $key, array $replace = []): string
    {
        return __('librefdb-history::messages.'.$key, $replace, PluginSettings::locale());
    }
}
