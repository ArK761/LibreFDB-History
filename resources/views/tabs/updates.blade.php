@if($update['running'])
    <meta http-equiv="refresh" content="3">
@endif

@if($status === 'update_started')
    <div class="alert alert-info">{{ $t('updates.running') }}</div>
@elseif($status === 'update_failed')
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
            <div class="alert alert-info"><i class="fa fa-spinner fa-spin"></i> {{ $t('updates.running') }}</div>
        @elseif($available)
            <div class="alert alert-success">
                <h4 style="margin-top: 0"><i class="fa fa-bell"></i> {{ $t('updates.available') }}</h4>
                <p><strong>{{ $t('updates.changes') }}:</strong></p>
                <pre style="white-space: pre-wrap; max-height: 200px; overflow: auto">{{ $latest['notes'] }}</pre>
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

@if($update['log'] !== '')
    <div class="panel {{ $update['exit'] === 0 ? 'panel-success' : ($update['running'] ? 'panel-info' : 'panel-danger') }}">
        <div class="panel-heading">
            {{ $t('updates.log') }}
            @if(! $update['running'])
                — {{ $update['exit'] === 0 ? $t('updates.done_ok') : $t('updates.done_error') }}
            @endif
        </div>
        <div class="panel-body">
            <pre style="max-height: 400px; overflow: auto; font-size: 11px">{{ $update['log'] }}</pre>
        </div>
    </div>
@endif
