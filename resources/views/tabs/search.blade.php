@php $f = $filter; @endphp
<div class="panel panel-default">
    <div class="panel-body">
        <form method="get" action="{{ url('plugin/librefdb-history') }}">
            <input type="hidden" name="tab" value="search">
            <div class="row">
                <div class="col-sm-3 form-group">
                    <label>MAC</label>
                    <div class="input-group"><span class="input-group-addon" title="{{ $t('search.not_tip') }}" style="padding: 0 6px"><label style="margin: 0; font-weight: normal; cursor: pointer"><input type="checkbox" name="mac_not" value="1" @checked(($f['mac_not'] ?? '') === '1') style="vertical-align: middle"> &ne;</label></span><input name="mac" value="{{ $f['mac'] }}" class="form-control librefdb-suggest" placeholder="00:11:22 / 0011.22 / 001122" data-suggest="mac" autocomplete="off"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('col.vendor') }}</label>
                    <div class="input-group"><span class="input-group-addon" title="{{ $t('search.not_tip') }}" style="padding: 0 6px"><label style="margin: 0; font-weight: normal; cursor: pointer"><input type="checkbox" name="vendor_not" value="1" @checked(($f['vendor_not'] ?? '') === '1') style="vertical-align: middle"> &ne;</label></span><input name="vendor" value="{{ $f['vendor'] }}" class="form-control librefdb-suggest" data-suggest="vendor" autocomplete="off" placeholder="Dell"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('col.switch') }}</label>
                    <div class="input-group"><span class="input-group-addon" title="{{ $t('search.not_tip') }}" style="padding: 0 6px"><label style="margin: 0; font-weight: normal; cursor: pointer"><input type="checkbox" name="switch_not" value="1" @checked(($f['switch_not'] ?? '') === '1') style="vertical-align: middle"> &ne;</label></span><input name="switch" value="{{ $f['switch'] }}" class="form-control librefdb-suggest" data-suggest="switch" autocomplete="off" placeholder="sw-core* / 10.0.0.1"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('col.port') }}</label>
                    <div class="input-group"><span class="input-group-addon" title="{{ $t('search.not_tip') }}" style="padding: 0 6px"><label style="margin: 0; font-weight: normal; cursor: pointer"><input type="checkbox" name="port_not" value="1" @checked(($f['port_not'] ?? '') === '1') style="vertical-align: middle"> &ne;</label></span><input name="port" value="{{ $f['port'] }}" class="form-control librefdb-suggest" data-suggest="port" autocomplete="off" placeholder="Gi1/0/12 / Kancelaria"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                </div>
            </div>
            <div class="row">
                <div class="col-sm-3 form-group">
                    <label>{{ $t('search.vlan_in') }}</label>
                    <div class="input-group"><span class="input-group-addon" title="{{ $t('search.not_tip') }}" style="padding: 0 6px"><label style="margin: 0; font-weight: normal; cursor: pointer"><input type="checkbox" name="vlan_in_not" value="1" @checked(($f['vlan_in_not'] ?? '') === '1') style="vertical-align: middle"> &ne;</label></span><input name="vlan_in" value="{{ $f['vlan_in'] }}" class="form-control librefdb-suggest" placeholder="100, 200, 300-310" data-suggest="vlan" autocomplete="off"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('search.vlan_out') }}</label>
                    <div class="input-group"><input name="vlan_out" value="{{ $f['vlan_out'] }}" class="form-control librefdb-suggest" placeholder="1, 999" data-suggest="vlan" autocomplete="off"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                </div>
                <div class="col-sm-2 form-group">
                    <label>{{ $t('search.state') }}</label>
                    <select name="state" class="form-control">
                        <option value="">{{ $t('search.all') }}</option>
                        <option value="online" title="{{ $tipOn }}" @selected($f['state'] === 'online')>🟢 Online</option>
                        <option value="offline" title="{{ $tipOff }}" @selected($f['state'] === 'offline')>🔴 Offline</option>
                    </select>
                </div>
                @if($netboxOn ?? false)
                    <div class="col-sm-2 form-group">
                        <label>NetBox</label>
                        <select name="netbox" class="form-control">
                            <option value="">{{ $t('search.all') }}</option>
                            <option value="yes" @selected(($f['netbox'] ?? '') === 'yes')>✔ {{ $t('netbox.in') }}</option>
                            <option value="no" @selected(($f['netbox'] ?? '') === 'no')>✘ {{ $t('netbox.not_in') }}</option>
                        </select>
                    </div>
                    <div class="col-sm-2 form-group">
                        <label>{{ $t('netbox.name_field') }}</label>
                        <div class="input-group"><span class="input-group-addon" title="{{ $t('search.not_tip') }}" style="padding: 0 6px"><label style="margin: 0; font-weight: normal; cursor: pointer"><input type="checkbox" name="nbname_not" value="1" @checked(($f['nbname_not'] ?? '') === '1') style="vertical-align: middle"> &ne;</label></span><input name="nbname" value="{{ $f['nbname'] ?? '' }}" class="form-control librefdb-suggest" data-suggest="nbname" autocomplete="off" placeholder="PC300*" style="min-width: 0"><span class="input-group-btn"><button type="button" class="btn btn-default librefdb-open" tabindex="-1"><i class="fa fa-caret-down"></i></button></span></div>
                    </div>
                @endif
                <div class="col-sm-4 form-group">
                    <label><i class="fa fa-calendar"></i> {{ $t('search.new_period') }}</label>
                    <div style="display: flex; gap: 4px; align-items: center">
                        <button type="button" class="btn btn-default btn-sm librefdb-newshift" data-dir="-1" title="{{ $t('search.shift_prev') }}"><i class="fa fa-chevron-left"></i></button>
                        @php
                            // first opening of the search (nothing submitted yet): the period is today
                            $fresh = count(array_diff(array_keys(request()->query()), ['tab'])) === 0;
                            $today = \Illuminate\Support\Carbon::now()->toDateString();
                        @endphp
                        <input type="date" max="{{ date('Y-m-d') }}" name="new_from" value="{{ ($f['new_from'] ?? '') !== '' ? $f['new_from'] : ($fresh ? $today : '') }}" class="form-control" title="{{ $t('stats.from') }}">
                        <input type="date" max="{{ date('Y-m-d') }}" name="new_to" value="{{ ($f['new_to'] ?? '') !== '' ? $f['new_to'] : ($fresh ? $today : '') }}" class="form-control" title="{{ $t('stats.to') }}">
                        <button type="button" class="btn btn-default btn-sm librefdb-newshift" data-dir="1" title="{{ $t('search.shift_next') }}"><i class="fa fa-chevron-right"></i></button>
                    </div>
                    <div style="display: flex; gap: 4px; margin-top: 3px; align-items: center">
                        <select name="new_mode" class="form-control input-sm" title="{{ $t('search.new_mode_tip') }}">
                            <option value="">{{ $t('search.new_place') }}</option>
                            <option value="mac" @selected(($f['new_mode'] ?? '') === 'mac')>{{ $t('search.new_mac') }}</option>
                            <option value="all" @selected(($f['new_mode'] ?? '') === 'all')>{{ $t('search.new_all') }}</option>
                        </select>
                        <select class="form-control input-sm librefdb-newpreset" title="{{ $t('search.preset_tip') }}">
                            <option value="">{{ $t('search.p_choose') }}</option>
                            @foreach(['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'd7', 'd30', 'd90', 'none'] as $pk)
                                <option value="{{ $pk }}">{{ $t('search.p_'.$pk) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-sm-2 form-group">
                    <label>{{ $t('search.older_days') }}</label>
                    <input name="older_days" value="{{ $f['older_days'] }}" type="number" min="0" class="form-control" placeholder="5">
                </div>
            </div>
            <div class="checkbox" style="margin-top: 0">
                <label><input type="checkbox" name="has_vlan" value="1" @checked($f['has_vlan'] === '1')> {{ $t('search.has_vlan') }}</label>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> {{ $t('search.search') }}</button>
            <a href="{{ url('plugin/librefdb-history') }}?tab=search" class="btn btn-warning" title="{{ $t('search.reset_tip') }}"><i class="fa fa-undo"></i> {{ $t('search.reset') }}</a>
            <span class="text-muted small" style="margin-left: 10px">{{ $t('search.quick') }}:</span>
            @foreach([
                'online' => ['state' => 'online'],
                'offline' => ['state' => 'offline'],
                'offline5' => ['state' => 'offline', 'older_days' => '5'],
            ] as $label => $q)
                @php
                    // keep all current criteria, only add/override the quick one; click again = turn it off
                    $current = array_filter($f, fn ($v) => $v !== '');
                    $active = array_intersect_assoc($q, $current) == $q;
                    $params = $active ? array_diff_key($current, $q) : array_merge($current, $q);
                    if (! $active && $label !== 'offline5') {
                        unset($params['older_days']); // "online" / "offline" never together with "not seen for X days"
                    }
                @endphp
                <a class="btn btn-xs {{ $active ? 'btn-primary' : 'btn-default' }}"
                   href="{{ url('plugin/librefdb-history') }}?{{ http_build_query(['tab' => 'search'] + $params) }}">
                    @if($active)<i class="fa fa-check"></i>@endif {{ $t('search.q_'.$label) }}
                </a>
            @endforeach
        </form>
    </div>
</div>

<div id="librefdb-results">
@if($dbError)
    <div class="alert alert-danger"><strong>DB:</strong> {{ $dbError }}</div>
@elseif($entries === null)
    <p class="text-muted"><i class="fa fa-info-circle"></i> {{ $t('search.intro') }}</p>
@elseif($entries->total() === 0)
    <div class="alert alert-warning">
        {{ $t('search.nothing') }}
        @if(($f['state'] ?? '') === 'online' && ($f['older_days'] ?? '') !== '')
            <br><i class="fa fa-exclamation-triangle"></i> {{ $t('search.conflict_online_older', ['days' => $f['older_days']]) }}
        @endif
        <br><a href="{{ url('plugin/librefdb-history') }}?tab=search"><i class="fa fa-undo"></i> {{ $t('search.reset') }}</a>
    </div>
@else
    <p><strong>{{ $t('search.found', ['count' => number_format($entries->total(), 0, ',', ' ')]) }}</strong></p>
    @include('librefdb-history::partials.entries')
    {{ $entries->links() }}
@endif
</div>

@include('librefdb-history::partials.suggest')
<script>
    // "new" period: presets and ◀ ▶ apply IMMEDIATELY (the form is submitted)
    (function () {
        var f = document.querySelector('input[name=new_from]'), t = document.querySelector('input[name=new_to]');
        if (!f) return;
        var iso = function (d) { return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().substr(0, 10); };
        var day = function (y, m, d) { return new Date(y, m, d); };
        var parse = function (v) { var p = v.split('-'); return day(+p[0], +p[1] - 1, +p[2]); };
        var go = function (a, b) { f.value = a ? iso(a) : ''; t.value = b ? iso(b) : ''; f.form.submit(); };
        document.querySelector('.librefdb-newpreset').addEventListener('change', function () {
            var n = new Date(), y = n.getFullYear(), m = n.getMonth(), d = n.getDate(), wd = (n.getDay() + 6) % 7; // Monday = 0
            switch (this.value) {
                case 'today': return go(day(y, m, d), day(y, m, d));
                case 'yesterday': return go(day(y, m, d - 1), day(y, m, d - 1));
                case 'this_week': return go(day(y, m, d - wd), day(y, m, d));
                case 'last_week': return go(day(y, m, d - wd - 7), day(y, m, d - wd - 1));
                case 'this_month': return go(day(y, m, 1), day(y, m, d));
                case 'last_month': return go(day(y, m - 1, 1), day(y, m, 0));
                case 'd7': return go(day(y, m, d - 6), day(y, m, d));
                case 'd30': return go(day(y, m, d - 29), day(y, m, d));
                case 'd90': return go(day(y, m, d - 89), day(y, m, d));
                case 'none': return go(null, null);
            }
        });
        // ◀ ▶ move the period by its own length (one day when empty, starting today)
        document.querySelectorAll('.librefdb-newshift').forEach(function (b) {
            b.addEventListener('click', function () {
                var n = new Date(), today = day(n.getFullYear(), n.getMonth(), n.getDate());
                var a = f.value ? parse(f.value) : (t.value ? parse(t.value) : today), z = t.value ? parse(t.value) : a;
                if (!f.value && !t.value) return go(today, today);
                var len = Math.round((z - a) / 86400000) + 1, dir = +b.dataset.dir;
                if (dir > 0 && z >= today) return; // a day that has not come yet cannot be chosen
                go(day(a.getFullYear(), a.getMonth(), a.getDate() + dir * len), day(z.getFullYear(), z.getMonth(), z.getDate() + dir * len));
            });
        });
    })();
</script>
