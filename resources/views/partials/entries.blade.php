{{-- FDB entries table. Param: $entries (paginator) --}}
@php
    // header link: sort by this column (server side), second click = reverse
    $curSort = request()->query('sort'); $curDir = request()->query('dir') === 'desc' ? 'desc' : 'asc';
    $sortLink = fn ($col) => request()->fullUrlWithQuery(['sort' => $col, 'dir' => ($curSort === $col && $curDir === 'asc') ? 'desc' : 'asc', 'page' => 1]);
    $arrow = fn ($col) => $curSort === $col ? ($curDir === 'asc' ? ' ▲' : ' ▼') : '';
    $cols = ['state' => '', 'mac' => 'MAC', 'vendor' => $t('col.vendor'), 'switch' => $t('col.switch'), 'port' => $t('col.port'),
             'vlan' => 'VLAN', 'first' => $t('col.first_seen'), 'last' => $t('col.last_seen')];
@endphp
<div class="table-responsive">
    <table class="table table-condensed table-hover table-striped librefdb-grid" data-grid="entries">
        <thead>
        <tr>
            @foreach($cols as $key => $label)
                <th data-col="{{ $key }}"><a href="{{ $sortLink($key) }}" class="librefdb-sort" data-server="1">{!! $key === 'state' ? '<i class="fa fa-circle-o"></i>' : e($label) !!}{{ $arrow($key) }}</a></th>
            @endforeach
            @if($netboxOn ?? false)<th data-col="netbox" data-nosort="1">{{ $t('netbox.col') }}</th>@endif
        </tr>
        </thead>
        <tbody>
        @foreach($entries as $e)
            <tr>
                <td data-col="state" title="{{ $e->is_online ? $tipOn : $tipOff }}" style="cursor: help">
                    <i class="fa fa-circle {{ $e->is_online ? 'text-success' : 'text-danger' }}"></i>
                </td>
                <td data-col="mac" style="white-space: nowrap">
                <a href="{{ url('plugin/librefdb-history') }}?tab=search&mac={{ $e->mac_address }}"><code>{{ strtoupper(implode(':', str_split($e->mac_address, 2))) }}</code></a>
                <a href="#" class="librefdb-copy" data-copy="{{ strtoupper(implode(':', str_split($e->mac_address, 2))) }}" title="{{ $t('log.copy') }}"><i class="fa fa-clipboard"></i></a>
                <a href="{{ url('plugin/librefdb-history') }}?tab=mac&mac={{ $e->mac_address }}" title="{{ $t('story.title') }}"><i class="fa fa-history"></i></a>
                @if($netboxOn ?? false)
                    <a href="#" class="librefdb-nb-db" data-mac="{{ $e->mac_address }}" title="{{ $t('netbox.look_db') }}"><i class="fa fa-caret-right"></i></a>
                    <a href="#" class="librefdb-nb-live" data-mac="{{ $e->mac_address }}" title="{{ $t('netbox.look') }}{{ ($nbIdx ?? null) ? "\n".($nbIdx['at'] ? $t('netbox.idx_at', ['at' => $nbIdx['at']])."\n".$t('netbox.idx_next', ['time' => $nbIdx['next']]) : $t('netbox.idx_never')) : '' }}"><i class="fa fa-refresh"></i></a>
                @endif
            </td>
                <td data-col="vendor">{{ $e->vendor }}</td>
                <td data-col="switch">
                    @php($di = ($deviceInfo ?? [])[$e->librenms_device_id] ?? null)
                    @php($lnms = $e->librenms_device_id && ! ($di && $di['deleted']))
                    @if($lnms)<a href="{{ url('device/device='.$e->librenms_device_id) }}/" target="_blank" title="LibreNMS">{{ ($e->device_display ?? null) ?: ($e->device_sysname ?: $e->device_hostname) }}</a>
                    @else{{ ($e->device_display ?? null) ?: ($e->device_sysname ?: $e->device_hostname) }}@endif
                    @if($di && $di['deleted'])
                        <span class="label label-default" title="{{ \Illuminate\Support\Carbon::parse($di['deleted'])->format('d.m.Y H:i') }}"><i class="fa fa-trash"></i> {{ $t('device.deleted') }}</span>
                    @endif
                    @if($di && $di['former'])
                        <br><small class="text-muted"><i class="fa fa-pencil"></i> {{ $t('device.former') }}: {{ implode(', ', array_slice($di['former'], 0, 3)) }}</small>
                    @endif
                    @if($e->device_ip && $e->device_ip !== $e->device_hostname)<br><small class="text-muted">{{ $e->device_ip }}</small>@endif
                </td>
                <td data-col="port">
                    @if($lnms && $e->librenms_port_id)<a href="{{ url('device/device='.$e->librenms_device_id.'/tab=port/port='.$e->librenms_port_id) }}/" target="_blank" title="LibreNMS">{{ $e->port_ifname }}</a>
                    @else{{ $e->port_ifname }}@endif
                    @if($e->port_ifalias)<br><small class="text-muted">{{ $e->port_ifalias }}</small>@endif
                </td>
                <td data-col="vlan">@include('librefdb-history::partials.vlan', ['v' => $e])</td>
                <td data-col="first">{{ \Illuminate\Support\Carbon::parse($e->first_seen)->format('d.m.Y H:i') }}</td>
                <td data-col="last">
                    {{ \Illuminate\Support\Carbon::parse($e->last_seen)->format('d.m.Y H:i') }}
                    @unless($e->is_online)<br><small class="text-danger">{{ \Illuminate\Support\Carbon::parse($e->offline_since ?? $e->last_seen)->diffForHumans() }}</small>@endunless
                </td>
            @if($netboxOn ?? false)<td data-col="netbox" class="librefdb-nb-cell" data-mac="{{ $e->mac_address }}"><i class="fa fa-spinner fa-spin text-muted"></i></td>@endif
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
