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
        </tr>
        </thead>
        <tbody>
        @foreach($entries as $e)
            <tr>
                <td title="{{ $e->is_online ? $t('overview.online') : $t('overview.offline') }}">
                    <i class="fa fa-circle {{ $e->is_online ? 'text-success' : 'text-danger' }}"></i>
                </td>
                <td><a href="{{ url('plugin/librefdb-history') }}?tab=search&mac={{ $e->mac_address }}"><code>{{ implode(':', str_split($e->mac_address, 2)) }}</code></a></td>
                <td>{{ $e->vendor }}</td>
                <td>
                    {{ ($e->device_display ?? null) ?: ($e->device_sysname ?: $e->device_hostname) }}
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
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
