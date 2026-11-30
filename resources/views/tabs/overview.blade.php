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
                <div class="panel panel-{{ $color }}" style="margin-bottom: 10px"
                     @if($key === 'online') title="{{ $tipOn }}" @elseif($key === 'offline') title="{{ $tipOff }}" @endif>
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
        @include('librefdb-history::partials.entries')
        {{ $entries->links() }}
    @endif
@endif
