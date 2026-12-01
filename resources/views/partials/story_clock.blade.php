{{-- Circular view of a MAC story: 24-hour dial (share of time online per hour) + pie of online time per place.
     ◀ ▶ moves day by day, "whole period" shows the chosen period. Drawn in the browser from the data below. --}}
<div id="librefdb-view-clock" style="display: none; margin-top: 8px">
    <div class="form-inline" style="margin-bottom: 8px">
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-default" data-clock="prev" title="{{ $t('story.day_prev') }}"><i class="fa fa-chevron-left"></i></button>
            <button type="button" class="btn btn-default" data-clock="all" id="librefdb-clock-label" style="min-width: 150px"></button>
            <button type="button" class="btn btn-default" data-clock="next" title="{{ $t('story.day_next') }}"><i class="fa fa-chevron-right"></i></button>
        </div>
        <span class="small text-muted" style="margin-left: 8px">{{ $t('story.day_hint') }}</span>
    </div>
    <div style="display: flex; flex-wrap: wrap; gap: 30px; align-items: flex-start">
        <div style="text-align: center">
            <div class="small text-muted" style="margin-bottom: 4px">{{ $t('story.clock_title') }}</div>
            <svg id="librefdb-dial" viewBox="0 0 260 260" width="260" height="260" role="img" aria-label="{{ $t('story.clock_title') }}"></svg>
        </div>
        <div style="text-align: center">
            <div class="small text-muted" style="margin-bottom: 4px">{{ $t('story.pie_title') }}</div>
            <svg id="librefdb-pie" viewBox="0 0 260 260" width="260" height="260" role="img" aria-label="{{ $t('story.pie_title') }}"></svg>
        </div>
        <div style="padding-top: 24px">
            <table class="table table-condensed small" id="librefdb-pie-table" style="width: auto; margin: 0"></table>
        </div>
    </div>
    <div class="small text-muted" id="librefdb-dial-legend" style="margin-top: 6px"></div>
</div>
<script>
    (function () {
        var C = @js($clock), T = @js(['all' => $t('story.whole_period'), 'nodata' => $t('story.nodata_short'), 'none' => $t('story.pie_none'), 'legend' => $t('story.clock_legend')]);
        if (!C) return;
        // 0 % red ... 100 % green, one colour per 10 %
        var STEPS = ['#c0392b', '#d9534f', '#e8743b', '#f0973c', '#f5b843', '#f2d74e', '#c9d84f', '#9bcb55', '#6cbb5a', '#45a64f', '#2e8b3e'];
        var PAL = ['#337ab7', '#5cb85c', '#f0ad4e', '#8e44ad', '#31b0d5', '#d9534f', '#16a085', '#7f8c8d'];
        var days = Object.keys(C.days || {}), idx = -1; // -1 = whole period
        var NS = 'http://www.w3.org/2000/svg';
        function pt(r, deg) { var a = (deg - 90) * Math.PI / 180; return [130 + r * Math.cos(a), 130 + r * Math.sin(a)]; }
        function sector(r1, r2, a1, a2) {
            var l = a2 - a1 > 180 ? 1 : 0, p1 = pt(r2, a1), p2 = pt(r2, a2), p3 = pt(r1, a2), p4 = pt(r1, a1);
            return 'M' + p1 + ' A' + r2 + ' ' + r2 + ' 0 ' + l + ' 1 ' + p2 + ' L' + p3 + ' A' + r1 + ' ' + r1 + ' 0 ' + l + ' 0 ' + p4 + ' Z';
        }
        function el(tag, attrs, title) {
            var e = document.createElementNS(NS, tag);
            for (var k in attrs) e.setAttribute(k, attrs[k]);
            if (title) { var t = document.createElementNS(NS, 'title'); t.textContent = title; e.appendChild(t); }
            return e;
        }
        function pad(n) { return (n < 10 ? '0' : '') + n; }
        function draw() {
            var v = idx < 0 ? C.all : C.days[days[idx]];
            document.getElementById('librefdb-clock-label').textContent = idx < 0 ? T.all : days[idx];
            var dial = document.getElementById('librefdb-dial'); dial.innerHTML = '';
            for (var h = 0; h < 24; h++) {
                var p = v.hours[h];
                dial.appendChild(el('path', {d: sector(62, 108, h * 15 + 0.6, (h + 1) * 15 - 0.6), fill: p === null ? 'rgba(0,0,0,.07)' : STEPS[Math.round(p / 10)], style: 'cursor: help'},
                    pad(h) + ':00 – ' + pad((h + 1) % 24) + ':00: ' + (p === null ? T.nodata : p + ' % online')));
            }
            [0, 3, 6, 9, 12, 15, 18, 21].forEach(function (h) {
                var q = pt(121, h * 15), t = el('text', {x: q[0], y: q[1], 'text-anchor': 'middle', 'dominant-baseline': 'central', 'font-size': 11, fill: '#888'});
                t.textContent = pad(h); dial.appendChild(t);
            });
            var c = el('text', {x: 130, y: 128, 'text-anchor': 'middle', 'font-size': 22, 'font-weight': 'bold', fill: STEPS[Math.round(v.online / 10)]}); c.textContent = v.online + ' %'; dial.appendChild(c);
            var c2 = el('text', {x: 130, y: 148, 'text-anchor': 'middle', 'font-size': 11, fill: '#888'}); c2.textContent = 'online'; dial.appendChild(c2);

            var pie = document.getElementById('librefdb-pie'), tab = document.getElementById('librefdb-pie-table');
            pie.innerHTML = ''; tab.innerHTML = '';
            if (!v.places.length) {
                pie.appendChild(el('circle', {cx: 130, cy: 130, r: 108, fill: 'rgba(0,0,0,.07)'}, T.none));
                tab.innerHTML = '<tr><td class="text-muted">' + T.none + '</td></tr>';
                return;
            }
            var acc = 0;
            v.places.forEach(function (pl) {
                var color = PAL[pl.i % PAL.length], title = pl.label + ': ' + pl.pct + ' % (' + pl.duration + ')';
                if (v.places.length === 1) pie.appendChild(el('circle', {cx: 130, cy: 130, r: 108, fill: color}, title));
                else {
                    var a1 = acc * 3.6; acc += pl.pct; var a2 = Math.min(360, acc * 3.6);
                    if (a2 - a1 > 0.2) pie.appendChild(el('path', {d: sector(0.01, 108, a1, a2), fill: color, stroke: '#fff', 'stroke-width': 1.5}, title));
                }
                var tr = document.createElement('tr');
                tr.innerHTML = '<td><span class="librefdb-legend" style="background:' + color + '"></span></td><td></td><td class="text-right"><strong>' + pl.pct + ' %</strong></td><td class="text-muted">' + pl.duration + '</td>';
                tr.children[1].textContent = pl.label; tab.appendChild(tr);
            });
        }
        // legend 0 % ... 100 %
        document.getElementById('librefdb-dial-legend').innerHTML = STEPS.map(function (c, i) {
            return '<span class="librefdb-legend" style="background:' + c + '"></span> ' + (i * 10) + '%';
        }).join(' &nbsp;') + ' &nbsp;' + T.legend + ' &nbsp; <span class="librefdb-legend" style="background: rgba(0,0,0,.07)"></span> ' + T.nodata;
        document.querySelectorAll('[data-clock]').forEach(function (b) {
            b.addEventListener('click', function () {
                var a = b.dataset.clock;
                if (!days.length) return;
                if (a === 'all') idx = -1;
                else if (a === 'prev') idx = idx < 0 ? days.length - 1 : Math.max(0, idx - 1);
                else idx = idx < 0 ? days.length - 1 : Math.min(days.length - 1, idx + 1);
                draw();
            });
        });
        draw();
    })();
</script>
