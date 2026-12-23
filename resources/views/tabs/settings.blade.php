@if($status === 'netbox_refresh')
    <div class="alert alert-info" id="librefdb-nb-run"><i class="fa fa-spinner fa-spin"></i> {{ $t('netbox.index_running') }}</div>
    <script>
        (function () {
            var box = document.getElementById('librefdb-nb-run'), T = @js(['done' => $t('netbox.index_done'), 'failed' => $t('netbox.index_failed')]);
            var timer = setInterval(function () {
                fetch(@js(url('plugin/librefdb-history').'?tab=settings&poll=netbox'), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                    .then(function (r) { return r.json(); }).then(function (d) {
                        if (d.running) return;
                        clearInterval(timer);
                        var l = d.last || {}, ok = l.status === 'ok';
                        box.className = 'alert ' + (ok ? 'alert-success' : 'alert-danger');
                        box.textContent = ok
                            ? T.done.replace(':objects', l.objects).replace(':macs', l.macs).replace(':added', l.added).replace(':changed', l.changed).replace(':deleted', l.deleted)
                                + (l.started_at && l.finished_at ? ' ' + Math.round((new Date(l.finished_at.replace(' ', 'T')) - new Date(l.started_at.replace(' ', 'T'))) / 1000) + ' s' : '') + (l.message ? ' (' + l.message + ')' : '')
                            : T.failed + ' ' + (l.message || '');
                    }).catch(function () {});
            }, 3000);
        })();
    </script>
@elseif($status === 'deleted_no_vlan')
    <div class="alert alert-success">{{ $t('settings.deleted_no_vlan', ['count' => number_format((int) $deletedCount, 0, ',', ' ')]) }}</div>
@elseif($status === 'saved')
    <div class="alert alert-success">{{ $t('settings.saved') }}</div>
@elseif($status === 'error')
    @php $fieldNames = ['language' => $t('settings.language'), 'sync_interval' => $t('settings.sync_interval'), 'sync_offset' => $t('settings.sync_offset'), 'retention_days' => $t('settings.retention_days'), 'timeline_range' => $t('settings.timeline_range'), 'update_check' => $t('settings.update_check'), 'skip_no_vlan' => $t('settings.skip_no_vlan'), 'skip_own_macs' => $t('settings.skip_own_macs'), 'skip_port_alias' => $t('settings.skip_port_alias'), 'offline_after' => $t('settings.offline_after'), 'netbox_url' => 'NetBox URL', 'netbox_token' => $t('netbox.token'), 'netbox_token_masked' => $t('netbox.masked'), 'netbox_mac_fields' => $t('netbox.mac_fields'), 'netbox_endpoints' => $t('netbox.endpoints'), 'netbox_interfaces' => $t('netbox.interfaces'), 'netbox_verify_ssl' => $t('netbox.verify_ssl'), 'netbox_vlans' => $t('netbox.vlans'), 'netbox_watch' => $t('netbox.watch'), 'netbox_watch_on' => $t('netbox.watch_on'), 'netbox_watch_mac' => $t('netbox.watch_mac_on'), 'netbox_watch_until' => $t('netbox.watch_until'), 'netbox_watch_cycles' => $t('netbox.cycles'), 'netbox_watch_mac_skip' => $t('netbox.watch_mac_skip'), 'netbox_watch_mac_every' => $t('netbox.unknown'), 'netbox_watch_mac_until' => $t('netbox.unknown'), 'netbox_watch_mac_cycles' => $t('netbox.unknown')]; @endphp
    <div class="alert alert-danger">
        {{ $t('settings.error') }}
        @if($rejected)
            <br><strong>{{ $t('settings.invalid_fields') }}:</strong>
            {{ implode(', ', array_map(fn ($k) => $fieldNames[$k] ?? $k, $rejected)) }}
        @endif
    </div>
    <style>
        @foreach($rejected as $k)
            [name="{{ str_replace('_masked', '', $k) }}"], [name="{{ $k }}_list[]"] { border-color: #a94442 !important; box-shadow: 0 0 0 2px rgba(169, 68, 66, .25) !important; }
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
                    <label class="col-sm-5 control-label">{{ $t('settings.skip_own_macs') }}</label>
                    <div class="col-sm-7">
                        <select name="skip_own_macs" class="form-control">
                            <option value="1" @selected($settings['skip_own_macs'] == 1)>{{ $t('settings.yes') }}</option>
                            <option value="0" @selected($settings['skip_own_macs'] == 0)>{{ $t('settings.no') }}</option>
                        </select>
                        <span class="help-block">{{ $t('settings.skip_own_macs_help') }}</span>
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('settings.skip_port_alias') }}</label>
                    <div class="col-sm-7">
                        <textarea name="skip_port_alias" rows="5" class="form-control" style="font-family: monospace" placeholder="LINK IN&#10;LINK OUT">{{ session('librefdb_kw_text') ?? $settings['skip_port_alias'] }}</textarea>
                        @if(session('librefdb_kw_bad'))
                            <div class="alert alert-danger" style="margin: 6px 0; padding: 6px 10px">
                                <i class="fa fa-ban"></i> {{ $t('settings.kw_not_saved') }}
                                @foreach(session('librefdb_kw_bad') as $k)<code style="white-space: pre">{{ $k }}</code> @endforeach
                            </div>
                        @endif
                        <span class="help-block">{{ $t('settings.skip_port_alias_help') }}</span>
                        @php $kw = \ArK761\LibreFdbHistory\Support\PluginSettings::splitKeywords((string) $settings['skip_port_alias']); @endphp
                        @if($kw['ok'])
                            <div class="small"><span class="text-muted">{{ $t('settings.kw_used') }}:</span>
                                @foreach($kw['ok'] as $k)<code style="white-space: pre">{{ $k }}</code> @endforeach</div>
                        @endif
                        @if($kw['ignored'])
                            <div class="small text-warning"><i class="fa fa-exclamation-triangle"></i> {{ $t('settings.kw_ignored') }}:
                                @foreach($kw['ignored'] as $k)<code style="white-space: pre">{{ $k }}</code> @endforeach</div>
                        @endif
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
                        {{-- The token field is only sent when "Change token" is clicked, so the browser
                             can never overwrite the stored token with an auto-filled password. --}}
                        <div class="librefdb-token-view">
                            <code>{{ $tokenMask !== '' ? $tokenMask : $t('netbox.no_token') }}</code>
                            <button type="button" class="btn btn-default btn-xs librefdb-token-edit"><i class="fa fa-pencil"></i> {{ $t('netbox.change_token') }}</button>
                        </div>
                        <div class="librefdb-token-input" style="display: none">
                            <input name="netbox_token" type="text" class="form-control" value="" disabled
                                   autocomplete="off" data-lpignore="true" spellcheck="false"
                                   style="-webkit-text-security: disc; font-family: monospace" placeholder="nbt_xxxx.yyyy">
                        </div>
                        <span class="help-block">{{ $t('netbox.token_help2') }}</span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.only_fields') }}</label>
                    <div class="col-sm-7">
                        <div class="librefdb-list" data-name="netbox_mac_fields">
                            @foreach(array_filter(array_map('trim', explode(',', $settings['netbox_mac_fields']))) ?: [''] as $item)
                                <div class="input-group" style="margin-bottom: 4px">
                                    <input name="netbox_mac_fields_list[]" class="form-control" value="{{ $item }}" placeholder="mac">
                                    <span class="input-group-btn"><button type="button" class="btn btn-default librefdb-list-del" title="{{ $t('netbox.remove') }}"><i class="fa fa-times"></i></button></span>
                                </div>
                            @endforeach
                            <button type="button" class="btn btn-default btn-xs librefdb-list-add"><i class="fa fa-plus"></i> {{ $t('netbox.add') }}</button>
                        </div>
                        <span class="help-block">{{ $t('netbox.only_fields_help') }}</span>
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
                            <button type="button" class="btn btn-info btn-xs librefdb-nb-endpoints" @disabled(! $netboxOn)><i class="fa fa-list"></i> {{ $t('netbox.load') }}</button>
                            <div class="librefdb-nb-picker well well-sm" style="display: none; margin-top: 6px; max-height: 320px; overflow: auto"></div>
                        </div>
                        <span class="help-block">{{ $t('netbox.endpoints_help2') }}</span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.columns') }}</label>
                    <div class="col-sm-7">
                        <div class="librefdb-cols-chosen" style="margin-bottom: 4px">
                            @foreach(array_filter(array_map('trim', explode(',', $settings['netbox_columns']))) as $col)
                                <label class="label label-info" style="display: inline-block; margin: 0 3px 3px 0; font-weight: normal">
                                    @php [$cObj, $cField] = str_contains($col, '|') ? explode('|', $col, 2) : [null, $col]; @endphp
                                    <input type="hidden" name="netbox_columns_list[]" value="{{ $col }}">{{ $cObj ? basename($cObj).': ' : '' }}{{ $fieldLabels[$cField] ?? (str_starts_with($cField, 'cf: ') ? substr($cField, 4) : $cField) }}
                                </label>
                            @endforeach
                        </div>
                        <input type="hidden" name="netbox_columns_list[]" value="">
                        <span class="help-block">{{ $t('netbox.columns_help') }}</span>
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
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.vlans') }}</label>
                    <div class="col-sm-7">
                        <select name="netbox_vlans" class="form-control" style="max-width: 220px">
                            <option value="0" @selected($settings['netbox_vlans'] == 0)>{{ $t('settings.no') }}</option>
                            <option value="1" @selected($settings['netbox_vlans'] == 1)>{{ $t('settings.yes') }}</option>
                        </select>
                        <span class="help-block">{{ $t('netbox.vlans_help') }}</span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.refresh') }}</label>
                    <div class="col-sm-7">
                        <div class="input-group" style="max-width: 220px">
                            <input type="number" name="netbox_refresh" min="5" max="10080" class="form-control" value="{{ $settings['netbox_refresh'] }}">
                            <span class="input-group-addon">{{ $t('settings.minutes') }}</span>
                        </div>
                        <span class="help-block">
                            {{ $t('netbox.index') }}:
                            @if($netboxRunning)
                                <i class="fa fa-spinner fa-spin"></i> {{ $t('netbox.index_running') }}
                            @elseif($netboxSync)
                                {{ \Illuminate\Support\Carbon::parse($netboxSync->started_at)->format('d.m.Y H:i') }}
                                <span class="label label-{{ $netboxSync->status === 'ok' ? 'success' : ($netboxSync->status === 'error' ? 'danger' : 'info') }}">{{ $netboxSync->status }}</span>
                                @if($netboxSync->status === 'ok')
                                    · {{ number_format($netboxSync->objects, 0, ',', ' ') }} {{ $t('netbox.objects') }} · {{ number_format($netboxSync->macs, 0, ',', ' ') }} MAC
                                    · +{{ $netboxSync->added }} / ✎{{ $netboxSync->changed }} / 🗑{{ $netboxSync->deleted }}
                                    @if($netboxSync->finished_at)
                                        <br><i class="fa fa-clock-o"></i> {{ $t('netbox.took') }}:
                                        <strong>{{ \Illuminate\Support\Carbon::parse($netboxSync->started_at)->diffInSeconds(\Illuminate\Support\Carbon::parse($netboxSync->finished_at)) }} s</strong>
                                        @if($netboxSync->message)({{ $netboxSync->message }})@endif
                                    @endif
                                @elseif($netboxSync->message)<br><span class="text-danger">{{ $netboxSync->message }}</span>@endif
                            @else
                                {{ $t('overview.never') }}
                            @endif
                        </span>
                    </div>
                </div>
                <div class="form-group">
                    <label class="col-sm-5 control-label">{{ $t('netbox.watch') }}</label>
                    <div class="col-sm-7">
                        @php $wOn = explode(',', (string) $settings['netbox_watch_on']); $refresh = max(5, (int) $settings['netbox_refresh']); @endphp
                        <span class="text-muted small">{{ $t('netbox.watch_on') }}:</span>
                        <input type="hidden" name="netbox_watch_on[]" value="">
                        @foreach(['move_sw', 'move_port', 'vlan', 'port_name', 'switch_name'] as $w)
                            <div class="checkbox" style="margin: 2px 0"><label><input type="checkbox" name="netbox_watch_on[]" value="{{ $w }}" @checked(in_array($w, $wOn, true))> {{ $t('netbox.w_'.$w) }}</label></div>
                        @endforeach

                        {{-- KNOWN MACs: light settings --}}
                        <div class="librefdb-wbox">
                            <strong><i class="fa fa-check-circle text-success"></i> {{ $t('netbox.known') }}</strong> <span class="small text-muted">{{ $t('netbox.known_help') }}</span>
                            <div class="librefdb-wrow">
                                <select name="netbox_watch" class="form-control input-sm">
                                    @foreach([0, 1, 2, 5, 10, 15, 30, 60] as $m)
                                        <option value="{{ $m }}" @selected((int) $settings['netbox_watch'] === $m)>{{ $m ? $t('netbox.watch_every', ['min' => $m]) : $t('netbox.watch_off') }}</option>
                                    @endforeach
                                </select>
                                <select name="netbox_watch_until" class="form-control input-sm librefdb-wu" data-k="id">
                                    <option value="refresh" @selected($settings['netbox_watch_until'] !== 'cycles')>{{ $t('netbox.u_refresh') }}</option>
                                    <option value="cycles" @selected($settings['netbox_watch_until'] === 'cycles')>{{ $t('netbox.u_cycles') }}</option>
                                </select>
                                <span class="librefdb-wc" data-k="id"><input type="number" name="netbox_watch_cycles" min="1" max="24" value="{{ min(24, (int) $settings['netbox_watch_cycles']) }}" class="form-control input-sm" style="width: 70px"> × {{ $refresh }} min</span>
                            </div>
                            <div class="small librefdb-wi" data-k="id"></div>
                        </div>

                        {{-- UNKNOWN MACs --}}
                        <div class="librefdb-wbox">
                            <input type="hidden" name="netbox_watch_mac" value="0">
                            <label style="margin: 0"><input type="checkbox" name="netbox_watch_mac" value="1" id="librefdb-wmac-on" @checked((int) $settings['netbox_watch_mac'] === 1)>
                                <strong><i class="fa fa-question-circle text-warning"></i> {{ $t('netbox.unknown') }}</strong></label> <span class="small text-muted">{{ $t('netbox.unknown_help') }}</span>
                            <div id="librefdb-wmac-sub">
                                <div class="librefdb-step">
                                    <span class="librefdb-num librefdb-num1">1</span>
                                    <div class="librefdb-step-body">
                                        <div class="librefdb-step-title">{{ $t('netbox.s1') }}</div>
                                        <div class="librefdb-fields">
                                            <label>{{ $t('netbox.s1_for') }}
                                                <select name="netbox_watch_mac_until" class="form-control input-sm" id="librefdb-mac-for">
                                                    @foreach(['2', '4', '8', 'eod'] as $u)
                                                        <option value="{{ $u }}" @selected((string) $settings['netbox_watch_mac_until'] === $u)>{{ $u === 'eod' ? $t('netbox.u_eod') : $t('netbox.s1_hours', ['h' => $u]) }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <label>{{ $t('netbox.s1_every') }}
                                                <select name="netbox_watch_mac_every" class="form-control input-sm" id="librefdb-mac-every">
                                                    @foreach([1, 2, 5, 10, 15, 20, 25, 30, 60] as $m)
                                                        <option value="{{ $m }}" @selected((int) $settings['netbox_watch_mac_every'] === $m)>{{ $m }} min</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div class="librefdb-step">
                                    <span class="librefdb-num librefdb-num2">2</span>
                                    <div class="librefdb-step-body">
                                        <div class="librefdb-step-title">{{ $t('netbox.s2') }}</div>
                                        <div class="small text-muted">{{ $t('netbox.s2_text', ['min' => $refresh]) }}</div>
                                    </div>
                                </div>
                                <div class="librefdb-bar"><span class="librefdb-bar1"></span><span class="librefdb-bar2"></span></div>
                                <div class="librefdb-bar-legend small text-muted"><span id="librefdb-mac-from"></span><span id="librefdb-mac-end"></span></div>
                                <div class="small text-warning" id="librefdb-mac-midnight" style="display: none"><i class="fa fa-exclamation-triangle"></i> {{ $t('netbox.cy_midnight') }}</div>
                                <div class="checkbox" style="margin: 4px 0"><label><input type="checkbox" name="netbox_watch_on[]" value="new_mac" @checked(in_array('new_mac', $wOn, true))> {{ $t('netbox.w_new_mac') }}</label></div>
                                <div class="input-group" style="max-width: 320px">
                                    <span class="input-group-addon">{{ $t('netbox.watch_mac_skip') }}</span>
                                    <input name="netbox_watch_mac_skip" value="{{ $settings['netbox_watch_mac_skip'] }}" class="form-control librefdb-suggest" data-suggest="vlan" autocomplete="off" placeholder="422, 900-910">
                                    <span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span>
                                </div>
                            </div>
                        </div>
                        <style>
                            .librefdb-step { display: flex; gap: 10px; margin-top: 10px; }
                            .librefdb-num { flex: 0 0 22px; height: 22px; border-radius: 50%; color: #fff; text-align: center; line-height: 22px; font-weight: 700; font-size: 12px; }
                            .librefdb-num1 { background: #f0ad4e; } .librefdb-num2 { background: #999; }
                            .librefdb-step-body { flex: 1; min-width: 0; } .librefdb-step-title { font-weight: 700; line-height: 22px; }
                            .librefdb-fields { display: flex; flex-wrap: wrap; gap: 8px 16px; margin-top: 4px; }
                            .librefdb-fields label { display: flex; align-items: center; gap: 6px; font-weight: normal; margin: 0; white-space: nowrap; }
                            .librefdb-fields select { width: auto; }
                            .librefdb-bar { display: flex; gap: 2px; height: 6px; margin: 12px 0 2px; }
                            .librefdb-bar1 { flex: 3; background: #f0ad4e; border-radius: 3px 0 0 3px; }
                            .librefdb-bar2 { flex: 2; border-radius: 0 3px 3px 0; background: repeating-linear-gradient(90deg, #999 0 5px, transparent 5px 9px); }
                            .librefdb-bar-legend { display: flex; justify-content: space-between; margin-bottom: 6px; }
                        </style>
                        <style>.librefdb-wbox { border: 1px solid rgba(0,0,0,.1); border-radius: 6px; padding: 8px 10px; margin-top: 8px; } .librefdb-wrow { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; margin-top: 6px; } .librefdb-wrow select { width: auto; }</style>
                        <script>
                            (function () {
                                var refresh = {{ $refresh }}, T = @js(['info' => $t('netbox.cy_info2'), 'midnight' => $t('netbox.cy_midnight'), 'short' => $t('netbox.cy_short2'), 'refresh' => $t('netbox.cy_refresh', ['min' => $refresh]), 'from' => $t('netbox.s_from'), 'until' => $t('netbox.s_until')]);
                                function pad(n) { return (n < 10 ? '0' : '') + n; }
                                function dur(m) { var h = Math.floor(m / 60), x = m % 60; return (h ? h + ' h ' : '') + (x || !h ? x + ' min' : ''); }
                                function upd(k) {
                                    var sel = document.querySelector('.librefdb-wu[data-k=' + k + ']'), wc = document.querySelector('.librefdb-wc[data-k=' + k + ']'),
                                        info = document.querySelector('.librefdb-wi[data-k=' + k + ']'), n = parseInt(wc.querySelector('input').value, 10) || 1, mode = sel.value;
                                    wc.style.display = mode === 'cycles' ? '' : 'none';
                                    var now = new Date(), left = Math.floor((new Date(now.getFullYear(), now.getMonth(), now.getDate(), 23, 59) - now) / 60000), mins = null;
                                    if (mode === 'cycles') mins = n * refresh; else if (/^[0-9]+$/.test(mode)) mins = parseInt(mode, 10) * 60;
                                    if (mode === 'refresh') { info.innerHTML = '<span class="text-muted"><i class="fa fa-info-circle"></i> ' + T.refresh + '</span>'; return; }
                                    if (mins === null) { info.innerHTML = '<span class="text-muted"><i class="fa fa-info-circle"></i> ' + T.midnight + '</span>'; return; }
                                    var end = new Date(now.getTime() + Math.min(mins, left) * 60000), html = '<span class="text-muted"><i class="fa fa-info-circle"></i> '
                                        + (mode === 'cycles' ? n + ' × ' + refresh + ' min = ' : '') + dur(mins) + ' → ' + T.info.replace(':end', pad(end.getHours()) + ':' + pad(end.getMinutes())) + '</span>';
                                    if (mins > left) html += '<br><span class="text-warning"><i class="fa fa-exclamation-triangle"></i> ' + T.midnight + '</span>';
                                    if (mins < 60) html += '<br><span class="text-warning"><i class="fa fa-exclamation-triangle"></i> ' + T.short + '</span>';
                                    info.innerHTML = html;
                                }
                                // unknown MACs: show when a change "now" would stop being searched
                                function updMac() {
                                    var v = document.getElementById('librefdb-mac-for').value, now = new Date(),
                                        last = new Date(now.getFullYear(), now.getMonth(), now.getDate(), 23, 59),
                                        end = v === 'eod' ? last : new Date(now.getTime() + parseInt(v, 10) * 3600000), cut = v !== 'eod' && end > last;
                                    if (end > last) end = last;
                                    var hm = function (d) { return pad(d.getHours()) + ':' + pad(d.getMinutes()); };
                                    document.getElementById('librefdb-mac-from').textContent = T.from.replace(':time', hm(now));
                                    document.getElementById('librefdb-mac-end').textContent = T.until.replace(':time', hm(end));
                                    document.getElementById('librefdb-mac-midnight').style.display = cut ? '' : 'none';
                                }
                                document.getElementById('librefdb-mac-for').addEventListener('change', updMac);
                                updMac();
                                ['id'].forEach(function (k) {
                                    document.querySelectorAll('[data-k=' + k + '] select, [data-k=' + k + '] input, select.librefdb-wu[data-k=' + k + ']').forEach(function (x) {
                                        x.addEventListener('change', function () { upd(k); }); x.addEventListener('input', function () { upd(k); });
                                    });
                                    upd(k);
                                });
                                var on = document.getElementById('librefdb-wmac-on'), sub = document.getElementById('librefdb-wmac-sub');
                                var s = function () { sub.style.opacity = on.checked ? 1 : .45; sub.querySelectorAll('input, select, button').forEach(function (x) { x.style.pointerEvents = on.checked ? '' : 'none'; }); };
                                on.addEventListener('change', s); s();
                            })();
                        </script>
                        <span class="help-block">
                            @if((int) $settings['netbox_watch'] > 0 || (int) $settings['netbox_watch_mac'])
                                <i class="fa fa-eye"></i> {{ $t('netbox.watching', ['count' => $netboxWatching ?? 0]) }}
                                · {{ $t('netbox.watching_mac', ['count' => $netboxWatchingMac ?? 0]) }}
                                @if(! empty($netboxWatchLast))
                                    · {{ $t('netbox.watch_last') }}: {{ \Illuminate\Support\Carbon::parse($netboxWatchLast['at'])->format('d.m.Y H:i') }}
                                    @if(! empty($netboxWatchLast['error']))<span class="text-danger">{{ $netboxWatchLast['error'] }}</span>@endif
                                @endif
                                · <a href="{{ url('plugin/librefdb-history') }}?tab=watch">{{ $t('tab.watch') }}</a>
                            @endif
                        </span>
                    </div>
                </div>

                @if($isAdmin)
                    <div class="form-group">
                        <div class="col-sm-offset-5 col-sm-7">
                            <button type="submit" name="action" value="netbox_refresh" class="btn btn-default" @disabled($netboxRunning || ! $netboxOn)><i class="fa fa-refresh"></i> {{ $t('netbox.refresh_now') }}</button>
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
                  onsubmit="return confirm(@js($t('settings.delete_no_vlan_confirm', ['count' => '__N__'])).replace('__N__', this.querySelector('.librefdb-count').textContent))">
                @csrf
                <input type="hidden" name="action" value="delete_no_vlan">
                <button type="submit" class="btn btn-danger" disabled data-count="no_vlan">
                    <i class="fa fa-trash"></i> {{ $t('settings.delete_no_vlan') }} (<span class="librefdb-count"><i class="fa fa-spinner fa-spin"></i></span>)
                </button>
                <span class="help-block">{{ $t('settings.delete_no_vlan_help') }}</span>
            </form>
            <form method="post" action="{{ url('plugin/librefdb-history') }}?tab=settings" style="margin-top: 8px"
                  onsubmit="return confirm(@js($t('settings.delete_own_macs_confirm', ['count' => '__N__'])).replace('__N__', this.querySelector('.librefdb-count').textContent))">
                @csrf
                <input type="hidden" name="action" value="delete_own_macs">
                <button type="submit" class="btn btn-danger" disabled data-count="own_macs">
                    <i class="fa fa-trash"></i> {{ $t('settings.delete_own_macs') }} (<span class="librefdb-count"><i class="fa fa-spinner fa-spin"></i></span>)
                </button>
                <span class="help-block">{{ $t('settings.delete_own_macs_help') }}</span>
            </form>
            <hr>
            <h4><i class="fa fa-wifi"></i> {{ $t('settings.hs_title') }}</h4>
            <p class="text-muted small">{{ $t('settings.hs_help') }}</p>
            @if(! empty($hotspot))
                @if($hotspot['mode'] === 'error')
                    <div class="alert alert-danger">{{ $t('settings.hs_err_'.$hotspot['error']) }}</div>
                @elseif($hotspot['mode'] === 'done')
                    <div class="alert alert-success">{{ $t('settings.hs_done', ['macs' => $hotspot['macs'], 'entries' => $hotspot['entries'], 'segments' => $hotspot['segments'], 'netbox' => $hotspot['netbox']]) }}</div>
                @else
                    <div class="alert alert-info">
                        <b>{{ $t('settings.hs_preview') }}</b> (VLAN {{ $hotspot['vlans'] }}, {{ $t('settings.hs_older') }} {{ $hotspot['cutoff'] }}):<br>
                        {{ $t('settings.hs_counts', ['entries' => $hotspot['entries'], 'segments' => $hotspot['segments'], 'macs' => $hotspot['macs'], 'gone' => $hotspot['gone'], 'protected' => $hotspot['protected']]) }}
                        @if($hotspot['samples'])
                            <table class="table table-condensed small" style="margin: 6px 0 0; background: transparent"><tbody>
                                @foreach($hotspot['samples'] as $sm)<tr><td><code>{{ strtoupper(implode(':', str_split($sm['mac_address'], 2))) }}</code></td><td>{{ $sm['vendor'] }}</td><td>{{ $sm['device_hostname'] }} · {{ $sm['port_ifname'] }} · VLAN {{ $sm['vlan'] }}</td><td>{{ $sm['last_seen'] }}</td></tr>@endforeach
                            </tbody></table>
                        @endif
                    </div>
                @endif
            @endif
            <form method="post" action="{{ url('plugin/librefdb-history') }}?tab=settings" class="form-inline">
                @csrf
                <div class="form-group"><label>{{ $t('settings.hs_vlans') }}</label>
                    <input name="hotspot_vlans" value="{{ $settings['hotspot_vlans'] }}" class="form-control input-sm" placeholder="422, 900-910" style="width: 180px"></div>
                <div class="form-group" style="margin-left: 10px"><label>{{ $t('settings.hs_days') }}</label>
                    <input type="number" min="1" max="3650" name="hotspot_keep_days" value="{{ $settings['hotspot_keep_days'] }}" class="form-control input-sm" style="width: 90px"></div>
                <button type="submit" name="action" value="hotspot_preview" class="btn btn-default btn-sm" style="margin-left: 10px"><i class="fa fa-search"></i> {{ $t('settings.hs_preview_btn') }}</button>
                <div style="margin-top: 8px">
                    <button type="submit" name="action" value="hotspot_purge" class="btn btn-danger btn-sm" onclick="return confirm(@js($t('settings.hs_confirm')))"><i class="fa fa-trash"></i> {{ $t('settings.hs_purge_btn') }}</button>
                </div>
            </form>
        @endif
        <p class="text-muted small"><i class="fa fa-database"></i> {{ $t('settings.stored_in') }}: <code>{{ config('librefdb-history.connection.database') }}.settings</code></p>
    </div>
</div>

<script>
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('.librefdb-token-edit');
        if (!b) return;
        var box = b.closest('.col-sm-7'), input = box.querySelector('input[name=netbox_token]');
        box.querySelector('.librefdb-token-view').style.display = 'none';
        box.querySelector('.librefdb-token-input').style.display = '';
        input.disabled = false;
        input.focus();
    });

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

<script>
    // "Load from NetBox": read the list of API endpoints and pick them with checkboxes
    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('.librefdb-nb-endpoints');
        if (!btn) return;
        var list = btn.closest('.librefdb-list'), box = list.querySelector('.librefdb-nb-picker');
        var chosen = function () { return Array.prototype.map.call(list.querySelectorAll('input[name="netbox_endpoints_list[]"]'), function (i) { return i.value.trim().replace(/\/+$/, ''); }).filter(Boolean); };
        box.style.display = '';
        box.innerHTML = '<i class="fa fa-spinner fa-spin"></i> NetBox…';
        fetch(@js(url('plugin/librefdb-history').'?tab=settings&netbox=endpoints'), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.error) { box.innerHTML = '<span class="text-danger">' + d.error.replace(/</g, '&lt;') + '</span>'; return; }
                var have = chosen(), html = '<small class="text-muted">' + @js($t('netbox.pick')) + '</small>';
                Object.keys(d.endpoints).forEach(function (app) {
                    html += '<div style="margin-top: 6px"><strong>' + app + '</strong></div>';
                    d.endpoints[app].forEach(function (e) {
                        var v = app + '/' + e;
                        html += '<label style="display: inline-block; width: 49%; font-weight: normal; margin: 0"><input type="checkbox" value="' + v + '"' + (have.indexOf(v) >= 0 ? ' checked' : '') + '> ' + e + '</label>';
                    });
                });
                box.innerHTML = html;
            }).catch(function () { box.innerHTML = '<span class="text-danger">NetBox ?</span>'; });
    });
    // checkbox -> add / remove a row
    document.addEventListener('change', function (ev) {
        var cb = ev.target;
        if (!cb.closest || !cb.closest('.librefdb-nb-picker') || cb.type !== 'checkbox') return;
        var list = cb.closest('.librefdb-list'), add = list.querySelector('.librefdb-list-add');
        var rows = Array.prototype.slice.call(list.querySelectorAll('.input-group'));
        var match = rows.filter(function (r) { return r.querySelector('input').value.trim().replace(/\/+$/, '') === cb.value; });
        if (cb.checked && !match.length) {
            var empty = rows.filter(function (r) { return r.querySelector('input').value.trim() === ''; })[0];
            if (empty) { empty.querySelector('input').value = cb.value; return; }
            var copy = rows[rows.length - 1].cloneNode(true);
            copy.querySelector('input').value = cb.value;
            list.insertBefore(copy, add);
        } else if (!cb.checked) {
            match.forEach(function (r) { if (list.querySelectorAll('.input-group').length > 1) r.remove(); else r.querySelector('input').value = ''; });
        }
    });
</script>

<script>
    // cleanup counts are loaded in the background so the settings page opens immediately
    (function () {
        var buttons = document.querySelectorAll('button[data-count]');
        if (!buttons.length) return;
        fetch(@js(url('plugin/librefdb-history').'?tab=settings&counts=cleanup'), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                buttons.forEach(function (b) {
                    var n = d[b.dataset.count];
                    b.querySelector('.librefdb-count').textContent = n == null ? '?' : n.toLocaleString('sk-SK');
                    b.disabled = !n;
                });
            }).catch(function () { buttons.forEach(function (b) { b.querySelector('.librefdb-count').textContent = '?'; }); });
    })();
</script>

<script>
    /* Fields of every NetBox object are shown directly UNDER that object in "Objects to search"
       (collapsible); ticked fields are shown in the NetBox column for that object. */
    (function () {
        var list = document.querySelector('.librefdb-list[data-name="netbox_endpoints"]');
        var chosenBox = document.querySelector('.librefdb-cols-chosen');
        if (!list || !chosenBox || @js(! $netboxOn)) return;
        var labels = @js($fieldLabels), fields = null, failed = null;
        var norm = function (v) { return (v || '').trim().replace(/^\/+|\/+$/g, ''); };
        var chosen = function () { return Array.prototype.map.call(chosenBox.querySelectorAll('input'), function (i) { return i.value; }); };

        var openObjs = {}; // which objects have their field list expanded (kept across redraws)
        function render() {
            list.querySelectorAll('.librefdb-obj-fields').forEach(function (e) {
                if (e.dataset.obj) openObjs[e.dataset.obj] = e.open;
                e.remove();
            });
            list.querySelectorAll('.input-group').forEach(function (row) {
                var obj = norm(row.querySelector('input').value);
                if (!obj) return;
                var box = document.createElement('details');
                box.className = 'librefdb-obj-fields';
                box.dataset.obj = obj;
                box.open = !!openObjs[obj];
                box.style.cssText = 'margin: -2px 0 6px 14px';
                var have = chosen(), f = fields && fields[obj];
                var inner = failed ? '<span class="text-danger">' + failed + '</span>'
                    : !fields ? '<i class="fa fa-spinner fa-spin"></i>'
                    : !f ? '<span class="text-muted">' + @js($t('netbox.no_fields_obj')) + '</span>'
                    : '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2px 12px; padding: 4px 0 0 4px">' + f.map(function (k) {
                        var cf = k.indexOf('cf: ') === 0, v = obj + '|' + k;
                        var name = cf ? k.substr(4) : (labels[k] || k.replace(/_count$/, 's').replace(/_/g, ' ').replace(/\bip(\d?)\b/g, function (x, n) { return n ? 'IPv' + n : 'IP'; }).replace(/^./, function (c) { return c.toUpperCase(); }));
                        var on = have.indexOf(v) >= 0 || have.indexOf(k) >= 0;
                        return '<label style="font-weight: normal; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis" title="' + k + '">'
                            + '<input type="checkbox" class="librefdb-col-cb" value="' + v + '" data-label="' + obj.split('/').pop() + ': ' + name + '"' + (on ? ' checked' : '') + '> '
                            + name + (cf ? ' <span class="label label-default" style="font-size: 9px">cf</span>' : '') + '</label>';
                    }).join('') + '</div>';
                box.innerHTML = '<summary style="cursor: pointer; font-size: 12px" class="text-muted"></summary>' + inner;
                summary(box);
                row.after(box);
            });
        }

        // summary line of an object's field list: the CHOSEN fields stay visible even when collapsed
        function summary(box) {
            var names = Array.prototype.map.call(box.querySelectorAll('input:checked'), function (i) { return i.dataset.label.split(': ').slice(1).join(': '); });
            box.querySelector('summary').innerHTML = '<i class="fa fa-columns"></i> ' + @js($t('netbox.obj_fields'))
                + (names.length ? ' (' + names.length + '): <span style="color: #31708f">' + names.map(function (n) { return n.replace(/</g, '&lt;'); }).join(' · ') + '</span>' : '');
        }

        fetch(@js(url('plugin/librefdb-history').'?tab=settings&netbox=fields'), {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) { if (d.error) failed = d.error.replace(/</g, '&lt;'); else fields = d.fields || {}; render(); })
            .catch(function () { failed = 'NetBox ?'; render(); });
        render();

        // rows added / removed / renamed -> redraw the field lists
        var t = null;
        // redraw only when an object NAME is typed (not when a field checkbox is ticked)
        list.addEventListener('input', function (ev) {
            if (ev.target.type !== 'text' && ev.target.tagName !== 'INPUT' || ev.target.type === 'checkbox') return;
            clearTimeout(t); t = setTimeout(render, 400);
        });
        list.addEventListener('click', function (ev) { if (ev.target.closest('.librefdb-list-add, .librefdb-list-del')) setTimeout(render, 0); });
        list.addEventListener('change', function (ev) {
            var cb = ev.target;
            if (cb.closest('.librefdb-nb-picker')) { setTimeout(render, 0); return; } // object ticked in "Load from NetBox"
            if (!cb.classList.contains('librefdb-col-cb')) return;
            var plain = cb.value.split('|')[1];
            var existing = Array.prototype.filter.call(chosenBox.querySelectorAll('input'), function (i) { return i.value === cb.value || i.value === plain; });
            existing.forEach(function (i) { i.parentNode.remove(); });
            if (cb.checked) {
                var l = document.createElement('label');
                l.className = 'label label-info'; l.style.cssText = 'display: inline-block; margin: 0 3px 3px 0; font-weight: normal';
                l.innerHTML = '<input type="hidden" name="netbox_columns_list[]">';
                l.firstChild.value = cb.value;
                l.appendChild(document.createTextNode(cb.dataset.label));
                chosenBox.appendChild(l);
            }
            summary(cb.closest('details'));
            var sum = cb.closest('details').querySelector('summary');
            // save the selection right away (only the ticked fields, nothing else from the form)
            var fd = new FormData();
            fd.append('_token', (document.querySelector('input[name=_token]') || {}).value || '');
            fd.append('action', 'save_columns');
            fd.append('netbox_columns', chosen().filter(Boolean).join(', '));
            var note = document.createElement('span');
            note.className = 'small text-muted'; note.style.marginLeft = '6px';
            note.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
            sum.appendChild(note);
            fetch(@js(url('plugin/librefdb-history').'?tab=settings'), {method: 'POST', body: fd, credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                .then(function (r) { return r.json(); })
                .then(function (d) { note.innerHTML = d.ok ? '<span class="text-success"><i class="fa fa-check"></i> ' + @js($t('settings.saved_short')) + '</span>' : '<span class="text-danger">!</span>'; setTimeout(function () { note.remove(); }, 2000); })
                .catch(function () { note.innerHTML = '<span class="text-danger">!</span>'; });
        });
    })();
</script>

<script>
    // any change in the settings form -> "unsaved changes" until it is saved
    (function () {
        var form = document.querySelector('form.form-horizontal');
        if (!form) return;
        var warn = document.createElement('div');
        warn.className = 'alert alert-warning';
        warn.style.cssText = 'display: none; position: sticky; top: 0; z-index: 10; margin-bottom: 10px';
        warn.innerHTML = '<i class="fa fa-exclamation-triangle"></i> ' + @js($t('settings.unsaved'));
        form.parentNode.insertBefore(warn, form);
        var show = function () { warn.style.display = ''; };
        form.addEventListener('change', function (ev) { if (!ev.target.classList.contains('librefdb-col-cb')) show(); });
        form.addEventListener('click', function (ev) { if (ev.target.closest('.librefdb-list-add, .librefdb-list-del')) show(); });
        form.addEventListener('submit', function () { warn.style.display = 'none'; });
    })();
</script>
@include('librefdb-history::partials.suggest')
