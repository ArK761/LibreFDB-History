{{-- FDB entries table. Param: $entries (paginator) --}}
<div class="table-responsive">
    <table class="table table-condensed table-hover table-striped">
        <thead>
        <tr>
            <th></th>
            <th>MAC</th>
            <th>{{ $t('col.vendor') }}</th>
            <th>{{ $t('col.switch') }}</th>
            <th>{{ $t('col.port') }}</th>
            <th>VLAN</th>
            <th>{{ $t('col.first_seen') }}</th>
            <th>{{ $t('col.last_seen') }}</th>
        @if($netboxOn ?? false)<th>{{ $t('netbox.col') }}</th>@endif
        </tr>
        </thead>
        <tbody>
        @foreach($entries as $e)
            <tr>
                <td title="{{ $e->is_online ? $tipOn : $tipOff }}" style="cursor: help">
                    <i class="fa fa-circle {{ $e->is_online ? 'text-success' : 'text-danger' }}"></i>
                </td>
                <td style="white-space: nowrap">
                <a href="{{ url('plugin/librefdb-history') }}?tab=search&mac={{ $e->mac_address }}"><code>{{ implode(':', str_split($e->mac_address, 2)) }}</code></a>
                @if($netboxOn ?? false)
                    <a href="#" class="librefdb-nb-live" data-mac="{{ $e->mac_address }}" title="{{ $t('netbox.look') }}"><i class="fa fa-search-plus"></i></a>
                @endif
            </td>
                <td>{{ $e->vendor }}</td>
                <td>
                    {{ ($e->device_display ?? null) ?: ($e->device_sysname ?: $e->device_hostname) }}
                    @php($di = ($deviceInfo ?? [])[$e->librenms_device_id] ?? null)
                    @if($di && $di['deleted'])
                        <span class="label label-default" title="{{ \Illuminate\Support\Carbon::parse($di['deleted'])->format('d.m.Y H:i') }}"><i class="fa fa-trash"></i> {{ $t('device.deleted') }}</span>
                    @endif
                    @if($di && $di['former'])
                        <br><small class="text-muted"><i class="fa fa-pencil"></i> {{ $t('device.former') }}: {{ implode(', ', array_slice($di['former'], 0, 3)) }}</small>
                    @endif
                    @if($e->device_ip && $e->device_ip !== $e->device_hostname)<br><small class="text-muted">{{ $e->device_ip }}</small>@endif
                </td>
                <td>
                    {{ $e->port_ifname }}
                    @if($e->port_ifalias)<br><small class="text-muted">{{ $e->port_ifalias }}</small>@endif
                </td>
                <td>{{ $e->vlan ?: '' }} @if($e->vlan_name)<small class="text-muted">{{ $e->vlan_name }}</small>@endif</td>
                <td>{{ \Illuminate\Support\Carbon::parse($e->first_seen)->format('d.m.Y H:i') }}</td>
                <td>
                    {{ \Illuminate\Support\Carbon::parse($e->last_seen)->format('d.m.Y H:i') }}
                    @unless($e->is_online)<br><small class="text-danger">{{ \Illuminate\Support\Carbon::parse($e->offline_since ?? $e->last_seen)->diffForHumans() }}</small>@endunless
                </td>
            @if($netboxOn ?? false)<td class="librefdb-nb-cell" data-mac="{{ $e->mac_address }}"><i class="fa fa-spinner fa-spin text-muted"></i></td>@endif
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
