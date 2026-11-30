@if($status === 'deleted_no_vlan')
    <div class="alert alert-success">{{ $t('settings.deleted_no_vlan', ['count' => number_format((int) $deletedCount, 0, ',', ' ')]) }}</div>
@elseif($status === 'saved')
    <div class="alert alert-success">{{ $t('settings.saved') }}</div>
@elseif($status === 'error')
    @php $fieldNames = ['language' => $t('settings.language'), 'sync_interval' => $t('settings.sync_interval'), 'sync_offset' => $t('settings.sync_offset'), 'retention_days' => $t('settings.retention_days'), 'timeline_range' => $t('settings.timeline_range'), 'update_check' => $t('settings.update_check'), 'skip_no_vlan' => $t('settings.skip_no_vlan'), 'offline_after' => $t('settings.offline_after'), 'netbox_url' => 'NetBox URL', 'netbox_token' => $t('netbox.token'), 'netbox_mac_fields' => $t('netbox.mac_fields'), 'netbox_endpoints' => $t('netbox.endpoints'), 'netbox_interfaces' => $t('netbox.interfaces'), 'netbox_verify_ssl' => $t('netbox.verify_ssl')]; @endphp
    <div class="alert alert-danger">
        {{ $t('settings.error') }}
        @if($rejected)
            <br><strong>{{ $t('settings.invalid_fields') }}:</strong>
            {{ implode(', ', array_map(fn ($k) => $fieldNames[$k] ?? $k, $rejected)) }}
        @endif
    </div>
    <style>
        @foreach($rejected as $k)
            [name="{{ $k }}"], [name="{{ $k }}_list[]"] { border-color: #a94442 !important; box-shadow: 0 0 0 2px rgba(169, 68, 66, .25) !important; }
        @endforeach
    </style>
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

                <hr>
                <h4><img src="data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'><circle cx='8' cy='8' r='7' fill='%2300a3a3'/></svg>" style="height: 14px; vertical-align: -1px"> NetBox <small>{{ $t('netbox.readonly') }}</small></h4>
                @if($netboxTest)
                    <div class="alert alert-{{ $netboxTest['ok'] ? 'success' : 'danger' }}" style="max-width: 700px">{{ $netboxTest['text'] }}</div>
                @endif
                <div class="form-group">
                    <label class="col-sm-5 control-label">URL</label>
                    <div class="col-sm-7"><input name="netbox_url" class="form-control" value="{{ $settings['netbox_url'] }}" placeholder="https://netbox.example.com"></div>
                </div>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.token') }}</label>
                    <div class="col-sm-7">
                        <input name="netbox_token" type="password" class="form-control" value="" autocomplete="new-password"
                               placeholder="{{ $tokenMask !== '' ? $tokenMask : 'nbt_xxxx.yyyy' }}">
                        <span class="help-block">{{ $t('netbox.token_help') }}</span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.mac_fields') }}</label>
                    <div class="col-sm-7">
                        <div class="librefdb-list" data-name="netbox_mac_fields">
                            @foreach(array_filter(array_map('trim', explode(',', $settings['netbox_mac_fields']))) ?: [''] as $item)
                                <div class="input-group" style="margin-bottom: 4px">
                                    <input name="netbox_mac_fields_list[]" class="form-control" value="{{ $item }}" placeholder="mac_address">
                                    <span class="input-group-btn"><button type="button" class="btn btn-default librefdb-list-del" title="{{ $t('netbox.remove') }}"><i class="fa fa-times"></i></button></span>
                                </div>
                            @endforeach
                            <button type="button" class="btn btn-default btn-xs librefdb-list-add"><i class="fa fa-plus"></i> {{ $t('netbox.add') }}</button>
                        </div>
                        <span class="help-block">{{ $t('netbox.mac_fields_help2') }}</span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.endpoints') }}</label>
                    <div class="col-sm-7">
                        <div class="librefdb-list" data-name="netbox_endpoints">
                            @foreach(array_filter(array_map('trim', explode(',', $settings['netbox_endpoints']))) ?: [''] as $item)
                                <div class="input-group" style="margin-bottom: 4px">
                                    <input name="netbox_endpoints_list[]" class="form-control" value="{{ $item }}" placeholder="dcim/devices/">
                                    <span class="input-group-btn"><button type="button" class="btn btn-default librefdb-list-del" title="{{ $t('netbox.remove') }}"><i class="fa fa-times"></i></button></span>
                                </div>
                            @endforeach
                            <button type="button" class="btn btn-default btn-xs librefdb-list-add"><i class="fa fa-plus"></i> {{ $t('netbox.add') }}</button>
                        </div>
                        <span class="help-block">{{ $t('netbox.endpoints_help2') }}</span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.interfaces') }}</label>
                    <div class="col-sm-7">
                        <select name="netbox_interfaces" class="form-control">
                            <option value="1" @selected($settings['netbox_interfaces'] == 1)>{{ $t('settings.yes') }}</option>
                            <option value="0" @selected($settings['netbox_interfaces'] == 0)>{{ $t('settings.no') }}</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.verify_ssl') }}</label>
                    <div class="col-sm-7">
                        <select name="netbox_verify_ssl" class="form-control">
                            <option value="1" @selected($settings['netbox_verify_ssl'] == 1)>{{ $t('settings.yes') }}</option>
                            <option value="0" @selected($settings['netbox_verify_ssl'] == 0)>{{ $t('settings.no') }}</option>
                        </select>
                    </div>
                </div>
                @if($isAdmin)
                    <div class="form-group">
                        <div class="col-sm-offset-5 col-sm-7">
                            <button type="submit" name="action" value="netbox_test" class="btn btn-info"><i class="fa fa-plug"></i> {{ $t('netbox.save_test') }}</button>
                        </div>
                    </div>
                @endif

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

<script>
    // add / remove rows of a list setting (custom fields, endpoints)
    document.addEventListener('click', function (ev) {
        var add = ev.target.closest('.librefdb-list-add'), del = ev.target.closest('.librefdb-list-del');
        if (add) {
            var rows = add.parentNode.querySelectorAll('.input-group'), last = rows[rows.length - 1];
            var copy = last.cloneNode(true);
            copy.querySelector('input').value = '';
            add.parentNode.insertBefore(copy, add);
            copy.querySelector('input').focus();
        } else if (del) {
            var list = del.closest('.librefdb-list'), row = del.closest('.input-group');
            if (list.querySelectorAll('.input-group').length > 1) row.remove(); else row.querySelector('input').value = '';
        }
    });
</script>
