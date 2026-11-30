<?php

namespace ArK761\LibreFdbHistory\Support;

/** Plugin translator: uses the plugin's own language setting, not the global app locale. */
class T
{
    public static function get(string $key, array $replace = []): string
    {
        return __('librefdb-history::messages.'.$key, $replace, PluginSettings::locale());
    }

    /** Labels of NetBox detail fields in the plugin language. */
    public static function fields(): array
    {
        $v = __('librefdb-history::messages.netbox_fields', [], PluginSettings::locale());

        return is_array($v) ? $v : [];
    }
}
