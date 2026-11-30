@if($dbError)
    <div class="alert alert-danger"><strong>DB:</strong> {{ $dbError }}</div>
@else
    <div class="row" style="margin-bottom: 10px">
        @foreach([
            ['total', 'fa-list', 'default'],
            ['online', 'fa-circle text-success', 'success'],
            ['offline', 'fa-circle text-danger', 'danger'],
            ['new_today', 'fa-star text-warning', 'warning'],
        ] as [$key, $icon, $color])
            <div class="col-sm-3 col-xs-6">
                <div class="panel panel-{{ $color }}" style="margin-bottom: 10px">
                    <div class="panel-body text-center">
                        <div style="font-size: 26px; font-weight: bold">{{ number_format($counts[$key], 0, ',', ' ') }}</div>
                        <div><i class="fa {{ $icon }}"></i> {{ $t('overview.'.$key) }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <p class="text-muted small">
        <i class="fa fa-refresh"></i> {{ $t('overview.last_sync') }}:
        @if($lastRun)
            {{ \Illuminate\Support\Carbon::parse($lastRun->started_at)->format('d.m.Y H:i:s') }}
            <span class="label label-{{ $lastRun->status === 'ok' ? 'success' : ($lastRun->status === 'error' ? 'danger' : 'info') }}">{{ $lastRun->status }}</span>
            @if($lastRun->finished_at)
                · {{ $t('sync.duration') }}: <strong>{{ \Illuminate\Support\Carbon::parse($lastRun->started_at)->diffInSeconds(\Illuminate\Support\Carbon::parse($lastRun->finished_at), true) }} s</strong>
                · {{ $t('sync.seen') }}: {{ number_format($lastRun->seen, 0, ',', ' ') }}
                · {{ $t('sync.added') }}: {{ $lastRun->added }}
                · <i class="fa fa-circle text-success"></i> {{ $lastRun->came_online }}
                · <i class="fa fa-circle text-danger"></i> {{ $lastRun->went_offline }}
            @else
                · <i class="fa fa-spinner fa-spin"></i> {{ $t('sync.running') }}
            @endif
        @else
            {{ $t('overview.never') }} — <a href="{{ url('plugin/librefdb-history') }}?tab=sync">{{ $t('tab.sync') }}</a>
        @endif
    </p>

    @if($entries->total() === 0)
        <div class="alert alert-info"><i class="fa fa-info-circle"></i> {{ $t('overview.empty') }}</div>
    @else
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
                        <td><code>{{ implode(':', str_split($e->mac_address, 2)) }}</code></td>
                        <td>{{ $e->vendor }}</td>
                        <td>
                            {{ $e->device_sysname ?: $e->device_hostname }}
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
        {{ $entries->links() }}
    @endif
@endif
