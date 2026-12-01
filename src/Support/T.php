<?php

namespace ArK761\LibreFdbHistory\Support;

/** Plugin translator: uses the plugin's own language setting, not the global app locale. */
class T
{
    public static function get(string $key, array $replace = []): string
    {
        return __('librefdb-history::messages.'.$key, $replace, PluginSettings::locale());
    }

    /** NetBox field labels exactly as NetBox shows them (not translated - same names as in NetBox). */
    public static function fields(): array
    {
        return [
            'tenant' => 'Tenant', 'region' => 'Region', 'site_group' => 'Site group', 'site' => 'Site', 'location' => 'Location',
            'rack' => 'Rack', 'position' => 'Position', 'face' => 'Face', 'role' => 'Role', 'device_type' => 'Device type',
            'type' => 'Device type', 'status' => 'Status', 'platform' => 'Platform', 'serial' => 'Serial number',
            'asset_tag' => 'Asset tag', 'primary_ip' => 'Primary IP', 'primary_ip4' => 'Primary IPv4', 'primary_ip6' => 'Primary IPv6',
            'oob_ip' => 'Out-of-band IP', 'cluster' => 'Cluster', 'virtual_chassis' => 'Virtual chassis', 'vc_position' => 'VC position',
            'vc_priority' => 'VC priority', 'parent_device' => 'Parent device', 'description' => 'Description', 'comments' => 'Comments',
            'tags' => 'Tags', 'airflow' => 'Airflow', 'latitude' => 'Latitude', 'longitude' => 'Longitude',
            'config_template' => 'Config template', 'owner' => 'Owner', 'created' => 'Created', 'last_updated' => 'Last updated',
            'cooling_method' => 'Cooling method', 'group' => 'Group', 'slug' => 'Slug', 'vcpus' => 'Virtual CPUs',
            'memory' => 'Memory (MB)', 'disk' => 'Disk (GB)', 'device' => 'Device', 'field' => '(MAC found in field)',
        ];
    }
}
