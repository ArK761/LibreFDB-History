@if($status === 'deleted_no_vlan')
    <div class="alert alert-success">{{ $t('settings.deleted_no_vlan', ['count' => number_format((int) $deletedCount, 0, ',', ' ')]) }}</div>
@elseif($status === 'saved')
    <div class="alert alert-success">{{ $t('settings.saved') }}</div>
@elseif($status === 'error')
    <div class="alert alert-danger">{{ $t('settings.error') }}</div>
@endif

<div class="panel panel-default">
    <div class="panel-body">
        <form method="post" action="{{ url('plugin/librefdb-history') }}?tab=settings" class="form-horizontal" style="max-width: 700px">
            @csrf
            <fieldset @disabled(! $isAdmin)>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('settings.language') }}</label>
                    <div class="col-sm-7">
                        <select name="language" class="form-control">
                            <option value="auto" @selected($settings['language'] == 'auto')>{{ $t('settings.language_auto') }}</option>
                            <option value="en" @selected($settings['language'] == 'en')>English</option>
                            <option value="sk" @selected($settings['language'] == 'sk')>Slovenčina</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('settings.sync_interval') }}</label>
                    <div class="col-sm-7">
                        <select name="sync_interval" class="form-control">
                            @foreach($options['sync_interval'] as $m)
                                <option value="{{ $m }}" @selected($settings['sync_interval'] == $m)>{{ $m }} {{ $t('settings.minutes') }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('settings.sync_offset') }}</label>
                    <div class="col-sm-7">
                        <select name="sync_offset" class="form-control">
                            @foreach($options['sync_offset'] as $m)
                                <option value="{{ $m }}" @selected($settings['sync_offset'] == $m)>{{ $m }}</option>
                            @endforeach
                        </select>
                        <span class="help-block">{{ $t('settings.sync_offset_help') }}
                            <br><strong>{{ $t('settings.runs_at') }}:</strong>
                            {{ implode(', ', array_map(fn ($m) => ':'.str_pad($m, 2, '0', STR_PAD_LEFT), \ArK761\LibreFdbHistory\Support\PluginSettings::syncMinutes())) }}
                        </span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('settings.offline_after') }}</label>
                    <div class="col-sm-7">
                        <div class="input-group" style="max-width: 220px">
                            <input type="number" name="offline_after" min="1" max="10080" step="1" class="form-control" value="{{ $settings['offline_after'] }}">
                            <span class="input-group-addon">{{ $t('settings.minutes') }}</span>
                        </div>
                        <span class="help-block">{{ $t('settings.offline_after_help') }}</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('settings.skip_no_vlan') }}</label>
                    <div class="col-sm-7">
                        <select name="skip_no_vlan" class="form-control">
                            <option value="0" @selected($settings['skip_no_vlan'] == 0)>{{ $t('settings.no') }}</option>
                            <option value="1" @selected($settings['skip_no_vlan'] == 1)>{{ $t('settings.yes') }}</option>
                        </select>
                        <span class="help-block">{{ $t('settings.skip_no_vlan_help') }}</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('settings.retention_days') }}</label>
                    <div class="col-sm-7">
                        <input type="number" min="0" max="36500" name="retention_days" class="form-control" value="{{ $settings['retention_days'] }}">
                        <span class="help-block">{{ $t('settings.retention_help') }}</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('settings.timeline_range') }}</label>
                    <div class="col-sm-7">
                        <select name="timeline_range" class="form-control">
                            @foreach($options['timeline_range'] as $r)
                                <option value="{{ $r }}" @selected($settings['timeline_range'] == $r)>{{ $t('range.'.$r) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('settings.update_check') }}</label>
                    <div class="col-sm-7">
                        <select name="update_check" class="form-control">
                            <option value="1" @selected($settings['update_check'] == 1)>{{ $t('settings.yes') }}</option>
                            <option value="0" @selected($settings['update_check'] == 0)>{{ $t('settings.no') }}</option>
                        </select>
                    </div>
                </div>

                @if($isAdmin)
                    <div class="form-group">
                        <div class="col-sm-offset-5 col-sm-7">
                            <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> {{ $t('settings.save') }}</button>
                        </div>
                    </div>
                @else
                    <p class="text-muted">{{ $t('settings.admin_only') }}</p>
                @endif
            </fieldset>
        </form>
        @if($isAdmin)
            <hr>
            <h4><i class="fa fa-eraser"></i> {{ $t('settings.cleanup') }}</h4>
            <form method="post" action="{{ url('plugin/librefdb-history') }}?tab=settings"
                  onsubmit="return confirm(@js($t('settings.delete_no_vlan_confirm', ['count' => number_format($noVlanCount, 0, ',', ' ')])))">
                @csrf
                <input type="hidden" name="action" value="delete_no_vlan">
                <button type="submit" class="btn btn-danger" @disabled($noVlanCount === 0)>
                    <i class="fa fa-trash"></i> {{ $t('settings.delete_no_vlan') }} ({{ number_format($noVlanCount, 0, ',', ' ') }})
                </button>
                <span class="help-block">{{ $t('settings.delete_no_vlan_help') }}</span>
            </form>
        @endif
        <p class="text-muted small"><i class="fa fa-database"></i> {{ $t('settings.stored_in') }}: <code>{{ config('librefdb-history.connection.database') }}.settings</code></p>
    </div>
</div>
