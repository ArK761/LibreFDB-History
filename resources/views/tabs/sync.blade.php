@if($manual['running'])
<script>
    (function () {
        var url = @js(url('plugin/librefdb-history').'?tab=sync&poll=sync');
        var timer = setInterval(function () {
            fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (d) { if (!d.running) { clearInterval(timer); window.location.reload(); } })
                .catch(function () {});
        }, 3000);
    })();
</script>
@endif

<div class="panel panel-default">
    <div class="panel-body">
        <p>{{ $t('sync.intro') }}</p>
        <p>
            <i class="fa fa-clock-o"></i> {{ $t('sync.automatic', ['minutes' => $settings['sync_interval']]) }}
            <br><strong>{{ $t('settings.runs_at') }}:</strong>
            {{ implode(', ', array_map(fn ($m) => ':'.str_pad($m, 2, '0', STR_PAD_LEFT), \ArK761\LibreFdbHistory\Support\PluginSettings::syncMinutes())) }}
            <small class="text-muted">(cron: <code>{{ \ArK761\LibreFdbHistory\Support\PluginSettings::syncCron() }}</code>)</small>
            <br><small class="text-muted">{{ $t('sync.scheduler_hint') }}</small>
        </p>
        @if($isAdmin)
            @if($manual['running'])
                <span class="btn btn-default disabled"><i class="fa fa-spinner fa-spin"></i> {{ $t('sync.running') }}</span>
            @else
                <form method="post" action="{{ url('plugin/librefdb-history') }}?tab=sync" style="display: inline">
                    @csrf
                    <input type="hidden" name="action" value="run">
                    <button type="submit" class="btn btn-primary"><i class="fa fa-play"></i> {{ $t('sync.run_now') }}</button>
                </form>
            @endif
        @endif
    </div>
</div>

@if($manual['log'] !== '' && ! $manual['running'])
    <div class="panel {{ $manual['exit'] === 0 ? 'panel-success' : ($manual['running'] ? 'panel-info' : 'panel-danger') }}">
        <div class="panel-heading">{{ $t('sync.manual_log') }}</div>
        <div class="panel-body">@include('librefdb-history::partials.log', ['log' => $manual['log'], 'height' => 250])</div>
    </div>
@endif

<div class="panel panel-default">
    <div class="panel-heading">{{ $t('sync.history') }}</div>
    <div class="table-responsive">
        <table class="table table-condensed table-striped librefdb-grid" data-grid="sync-runs" style="margin-bottom: 0">
            <thead>
            <tr>
                <th data-col="started">{{ $t('sync.started') }}</th>
                <th data-col="duration">{{ $t('sync.duration') }}</th>
                <th data-col="status">{{ $t('sync.status') }}</th>
                <th data-col="seen" class="text-right">{{ $t('sync.seen') }}</th>
                <th data-col="added" class="text-right">{{ $t('sync.added') }}</th>
                <th data-col="online" class="text-right"><i class="fa fa-circle text-success"></i> {{ $t('sync.came_online') }}</th>
                <th data-col="offline" class="text-right"><i class="fa fa-circle text-danger"></i> {{ $t('sync.went_offline') }}</th>
                <th data-col="message">{{ $t('sync.message') }}</th>
            </tr>
            </thead>
            <tbody>
            @forelse($runs as $r)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($r->started_at)->format('d.m.Y H:i:s') }}</td>
                    <td>{{ $r->finished_at ? \Illuminate\Support\Carbon::parse($r->started_at)->diffInSeconds(\Illuminate\Support\Carbon::parse($r->finished_at), true).' s' : '…' }}</td>
                    <td><span class="label label-{{ $r->status === 'ok' ? 'success' : ($r->status === 'error' ? 'danger' : 'info') }}">{{ $r->status }}</span></td>
                    <td class="text-right">{{ $r->seen }}</td>
                    <td class="text-right">{{ $r->added }}</td>
                    <td class="text-right">{{ $r->came_online }}</td>
                    <td class="text-right">{{ $r->went_offline }}</td>
                    <td><small>{{ $r->message }}</small></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-muted">{{ $t('overview.never') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
