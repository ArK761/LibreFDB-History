@php $f = $filter; @endphp
<div class="panel panel-default">
    <div class="panel-body">
        <form method="get" action="{{ url('plugin/librefdb-history') }}">
            <input type="hidden" name="tab" value="search">
            <div class="row">
                <div class="col-sm-3 form-group">
                    <label>MAC</label>
                    <input name="mac" value="{{ $f['mac'] }}" class="form-control" placeholder="00:11:22 / 0011.22 / 001122">
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('col.vendor') }}</label>
                    <input name="vendor" value="{{ $f['vendor'] }}" class="form-control librefdb-suggest" data-suggest="vendor" list="librefdb-list-vendor" autocomplete="off" placeholder="Dell">
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('col.switch') }}</label>
                    <input name="switch" value="{{ $f['switch'] }}" class="form-control librefdb-suggest" data-suggest="switch" list="librefdb-list-switch" autocomplete="off" placeholder="sw-core* / 10.0.0.1">
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('col.port') }}</label>
                    <input name="port" value="{{ $f['port'] }}" class="form-control librefdb-suggest" data-suggest="port" list="librefdb-list-port" autocomplete="off" placeholder="Gi1/0/12 / Kancelaria">
                </div>
            </div>
            <div class="row">
                <div class="col-sm-3 form-group">
                    <label>{{ $t('search.vlan_in') }}</label>
                    <input name="vlan_in" value="{{ $f['vlan_in'] }}" class="form-control" placeholder="100, 200, 300-310">
                </div>
                <div class="col-sm-3 form-group">
                    <label>{{ $t('search.vlan_out') }}</label>
                    <input name="vlan_out" value="{{ $f['vlan_out'] }}" class="form-control" placeholder="1, 999">
                </div>
                <div class="col-sm-2 form-group">
                    <label>{{ $t('search.state') }}</label>
                    <select name="state" class="form-control">
                        <option value="">{{ $t('search.all') }}</option>
                        <option value="online" @selected($f['state'] === 'online')>🟢 Online</option>
                        <option value="offline" @selected($f['state'] === 'offline')>🔴 Offline</option>
                    </select>
                </div>
                <div class="col-sm-2 form-group">
                    <label>{{ $t('search.new_days') }}</label>
                    <select name="new_days" class="form-control">
                        <option value="">—</option>
                        @foreach(['0' => $t('search.today'), '1' => '1', '7' => '7', '30' => '30'] as $k => $label)
                            <option value="{{ $k }}" @selected($f['new_days'] === (string) $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-2 form-group">
                    <label>{{ $t('search.older_days') }}</label>
                    <input name="older_days" value="{{ $f['older_days'] }}" type="number" min="0" class="form-control" placeholder="5">
                </div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa fa-search"></i> {{ $t('search.search') }}</button>
            <a href="{{ url('plugin/librefdb-history') }}?tab=search" class="btn btn-default">{{ $t('search.reset') }}</a>
            <span class="text-muted small" style="margin-left: 10px">{{ $t('search.quick') }}:</span>
            @foreach([
                'today' => ['new_days' => '0'],
                'online' => ['state' => 'online'],
                'offline' => ['state' => 'offline'],
                'offline5' => ['state' => 'offline', 'older_days' => '5'],
            ] as $label => $q)
                @php
                    // keep all current criteria, only add/override the quick one; click again = turn it off
                    $current = array_filter($f, fn ($v) => $v !== '');
                    $active = array_intersect_assoc($q, $current) == $q;
                    $params = $active ? array_diff_key($current, $q) : array_merge($current, $q);
                @endphp
                <a class="btn btn-xs {{ $active ? 'btn-primary' : 'btn-default' }}"
                   href="{{ url('plugin/librefdb-history') }}?{{ http_build_query(['tab' => 'search'] + $params) }}">
                    @if($active)<i class="fa fa-check"></i>@endif {{ $t('search.q_'.$label) }}
                </a>
            @endforeach
        </form>
    </div>
</div>

@if($dbError)
    <div class="alert alert-danger"><strong>DB:</strong> {{ $dbError }}</div>
@elseif($entries === null)
    <p class="text-muted"><i class="fa fa-info-circle"></i> {{ $t('search.intro') }}</p>
@elseif($entries->total() === 0)
    <div class="alert alert-warning">{{ $t('search.nothing') }}</div>
@else
    <p><strong>{{ $t('search.found', ['count' => number_format($entries->total(), 0, ',', ' ')]) }}</strong></p>
    @include('librefdb-history::partials.entries')
    {{ $entries->links() }}
@endif

@foreach(['vendor', 'switch', 'port'] as $name)
    <datalist id="librefdb-list-{{ $name }}"></datalist>
@endforeach
<script>
    (function () {
        var base = @js(url('plugin/librefdb-history').'?tab=search');
        document.querySelectorAll('.librefdb-suggest').forEach(function (input) {
            var list = document.getElementById(input.getAttribute('list'));
            var timer = null, last = '';
            input.addEventListener('input', function () {
                clearTimeout(timer);
                var q = input.value.trim();
                if (q === '' || q === last) return;
                timer = setTimeout(function () {
                    last = q;
                    var url = base + '&suggest=' + input.dataset.suggest + '&q=' + encodeURIComponent(q);
                    var sw = document.querySelector('input[name=switch]');
                    if (input.dataset.suggest === 'port' && sw && sw.value) url += '&switch=' + encodeURIComponent(sw.value);
                    fetch(url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                        .then(function (r) { return r.json(); })
                        .then(function (items) {
                            list.innerHTML = '';
                            items.forEach(function (it) {
                                var o = document.createElement('option');
                                o.value = it.value;
                                if (it.label !== it.value) o.label = it.label;
                                list.appendChild(o);
                            });
                        }).catch(function () {});
                }, 250);
            });
        });
    })();
</script>
