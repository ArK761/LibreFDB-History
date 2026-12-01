@if($update['running'])
<script>
    (function () {
        var url = @js(url('plugin/librefdb-history').'?tab=updates&poll=update');
        var timer = setInterval(function () {
            fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (d) { if (!d.running) { clearInterval(timer); window.location.reload(); } })
                .catch(function () {});
        }, 3000);
    })();
</script>
@endif

@if($status === 'update_failed')
    <div class="alert alert-danger">{{ $t('updates.done_error') }}</div>
@endif

<div class="panel panel-default">
    <div class="panel-body">
        <table class="table table-condensed" style="max-width: 700px">
            <tr>
                <th style="width: 40%">{{ $t('updates.installed') }}</th>
                <td><code>{{ $installed['version'] }}</code> <small class="text-muted">{{ substr($installed['reference'], 0, 7) }}</small></td>
            </tr>
            <tr>
                <th>{{ $t('updates.latest') }}</th>
                <td>
                    @if(! empty($latest['error']))
                        <span class="text-warning">
                            {{ $latest['error'] === 'disabled' ? $t('updates.disabled') : $t('updates.error').': '.$latest['error'] }}
                        </span>
                    @else
                        <a href="{{ $latest['url'] }}" target="_blank"><code>{{ $latest['version'] }}</code></a>
                        <small class="text-muted">{{ substr($latest['reference'], 0, 7) }}
                            @if($latest['date']) · {{ \Illuminate\Support\Carbon::parse($latest['date'])->format('d.m.Y H:i') }} @endif
                        </small>
                    @endif
                </td>
            </tr>
        </table>

        @if($update['running'])
            <div class="alert alert-info"><i class="fa fa-spinner fa-spin"></i> {{ $t('updates.running_quiet') }}</div>
        @elseif($available)
            <div class="alert alert-success">
                <h4 style="margin-top: 0"><i class="fa fa-bell"></i> {{ $t('updates.available') }}</h4>
                @if($latest['notes'] !== '')
                    <p><strong>{{ $t('updates.changes') }}:</strong></p>
                    <pre style="white-space: pre-wrap; max-height: 200px; overflow: auto">{{ $latest['notes'] }}</pre>
                @endif
                <p class="small">{{ $t('updates.steps') }}</p>
                @if($isAdmin)
                    <form method="post" action="{{ url('plugin/librefdb-history') }}?tab=updates"
                          onsubmit="return confirm(@js($t('updates.confirm')))" style="display: inline">
                        @csrf
                        <input type="hidden" name="action" value="update">
                        <button type="submit" class="btn btn-success"><i class="fa fa-cloud-download"></i> {{ $t('updates.update') }}</button>
                    </form>
                @else
                    <p class="text-muted">{{ $t('updates.admin_only') }}</p>
                @endif
            </div>
        @elseif(empty($latest['error']))
            <div class="alert alert-success" style="max-width: 700px"><i class="fa fa-check"></i> {{ $t('updates.up_to_date') }}</div>
        @endif

        @if($isAdmin && ! $update['running'])
            <form method="post" action="{{ url('plugin/librefdb-history') }}?tab=updates" style="display: inline">
                @csrf
                <input type="hidden" name="action" value="check">
                <button type="submit" class="btn btn-default"><i class="fa fa-refresh"></i> {{ $t('updates.check') }}</button>
            </form>
        @endif
    </div>
</div>



<style>
    .librefdb-summary { cursor: pointer; padding: 6px 4px; list-style: none; display: block; border-bottom: 1px solid #eee; }
    .librefdb-summary::-webkit-details-marker { display: none; }
    .librefdb-summary:hover { background: rgba(0, 0, 0, .04); }
    .librefdb-caret { transition: transform .15s; }
    details[open] > .librefdb-summary .librefdb-caret { transform: rotate(90deg); }
</style>

@if(count($history))
    <div class="panel panel-default">
        <div class="panel-heading"><i class="fa fa-history"></i> {{ $t('updates.history') }}</div>
        <div class="panel-body">
            @foreach($history as $i => $h)
                <details @if($i === 0 && ! $h['running'] && $status) open @endif style="margin-bottom: 6px">
                    <summary class="librefdb-summary">
                        <i class="fa fa-chevron-right fa-fw librefdb-caret"></i>
                        {{ date('d.m.Y H:i:s', $h['time']) }}
                        &nbsp;<code>{{ $h['from'] }}</code> <i class="fa fa-long-arrow-right"></i> <code>{{ $h['to'] }}</code>
                        &nbsp;@if($h['running'])
                            <span class="label label-info"><i class="fa fa-spinner fa-spin"></i> {{ $t('updates.state_running') }}</span>
                        @elseif($h['exit'] === 0)
                            <span class="label label-success"><i class="fa fa-check"></i> {{ $t('updates.state_ok') }}</span>
                        @else
                            <span class="label label-danger"><i class="fa fa-times"></i> {{ $t('updates.state_error') }}</span>
                        @endif
                    </summary>
                    @include('librefdb-history::partials.log', ['log' => $h['log'], 'height' => 350])
                </details>
            @endforeach
        </div>
    </div>
@endif
