{{-- Circular view of a MAC story: 24-hour dial (share of time online per hour) + pie of online time per place.
     ◀ ▶ moves day by day, "whole period" shows the chosen period. Drawn in the browser from the data below. --}}
<div id="librefdb-view-clock" style="display: none; margin-top: 8px">
    <div class="form-inline" style="margin-bottom: 8px">
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-default" data-clock="prev" title="{{ $t('story.day_prev') }}"><i class="fa fa-chevron-left"></i></button>
            <button type="button" class="btn btn-default" data-clock="none" id="librefdb-clock-label" style="min-width: 150px; cursor: default"></button>
            <button type="button" class="btn btn-default" data-clock="next" title="{{ $t('story.day_next') }}"><i class="fa fa-chevron-right"></i></button>
        </div>
        <span class="small text-muted" style="margin-left: 8px">{{ $t('story.day_hint') }}</span>
    </div>
    <div style="display: flex; flex-wrap: wrap; gap: 30px; align-items: flex-start">
        <div style="text-align: center">
            <div class="small text-muted" style="margin-bottom: 4px">{{ $t('story.clock_title') }}</div>
            <svg id="librefdb-dial" viewBox="0 0 260 260" width="260" height="260" role="img" aria-label="{{ $t('story.clock_title') }}"></svg>
            <div class="small text-muted">{{ $t('story.click_hour') }}</div>
            <div class="small" id="librefdb-dial-nb" style="color: #8e44ad; max-width: 260px; text-align: left; margin-top: 4px"></div>
        </div>
        <div style="text-align: center">
            <div class="small text-muted" style="margin-bottom: 4px">{{ $t('story.pie_title') }}</div>
            <svg id="librefdb-pie" viewBox="0 0 260 260" width="260" height="260" role="img" aria-label="{{ $t('story.pie_title') }}"></svg>
        </div>
        <div style="align-self: center">
            <table class="table table-condensed small librefdb-pie-table" id="librefdb-pie-table" style="width: auto; margin: 0"></table>
        </div>
    </div>
    <div class="small text-muted" id="librefdb-dial-legend" style="margin-top: 6px"></div>
    <div id="librefdb-hour" class="panel panel-default" style="display: none; margin-top: 10px; max-width: 820px">
        <div class="panel-heading" style="padding: 6px 10px"><strong id="librefdb-hour-title"></strong>
            <a href="#" class="pull-right text-muted" id="librefdb-hour-close">&times;</a></div>
        <div class="panel-body" style="padding: 6px 10px" id="librefdb-hour-body"></div>
    </div>
    <style>.librefdb-pie-table td { padding: 3px 8px !important; vertical-align: middle !important; } #librefdb-dial path { cursor: pointer; } #librefdb-dial path.sel { stroke: #333; stroke-width: 2; }</style>
</div>
<script>
    (function () {
        var C = @js($clock), T = @js(['all' => $t('story.whole_period'), 'nodata' => $t('story.nodata_short'), 'none' => $t('story.pie_none'), 'legend' => $t('story.clock_legend'), 'day' => $t('story.day'), 'port_renamed' => $t('story.port_renamed'), 'online' => 'online', 'offline' => 'offline']);
        if (!C) return;
        // 0 % red ... 100 % green, one colour per 10 %
        var STEPS = ['#c0392b', '#d9534f', '#e8743b', '#f0973c', '#f5b843', '#f2d74e', '#c9d84f', '#9bcb55', '#6cbb5a', '#45a64f', '#2e8b3e'];
        var PAL = ['#337ab7', '#5cb85c', '#f0ad4e', '#8e44ad', '#31b0d5', '#d9534f', '#16a085', '#7f8c8d'];
        var days = Object.keys(C.days || {}), idx = days.length - 1, selHour = null; // the dial is always ONE day (default: the last one)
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
            document.getElementById('librefdb-clock-label').textContent = idx < 0 ? T.all + (C.range ? ' (' + C.range + ')' : '') : days[idx];
            document.getElementById('librefdb-hour').style.display = 'none';
            var keep = selHour; // moving to another day keeps the chosen hour open
            if (keep !== null) setTimeout(function () { var x = document.querySelector('#librefdb-dial path[data-h="' + keep + '"]'); if (x) hourDetail(keep, x); }, 0);
            var dial = document.getElementById('librefdb-dial'); dial.innerHTML = '';
            for (var h = 0; h < 24; h++) {
                var p = v.hours[h];
                var path = el('path', {d: sector(62, 108, h * 15 + 0.6, (h + 1) * 15 - 0.6), fill: p === null ? 'rgba(0,0,0,.07)' : STEPS[Math.round(p / 10)], 'data-h': h},
                    pad(h) + ':00 – ' + pad((h + 1) % 24) + ':00: ' + (p === null ? T.nodata : p + ' % online'));
                path.addEventListener('click', function () { hourDetail(+this.dataset.h, this); });
                dial.appendChild(path);
            }
            [0, 3, 6, 9, 12, 15, 18, 21].forEach(function (h) {
                var q = pt(121, h * 15), t = el('text', {x: q[0], y: q[1], 'text-anchor': 'middle', 'dominant-baseline': 'central', 'font-size': 11, fill: '#888'});
                t.textContent = pad(h); dial.appendChild(t);
            });
            // NetBox changes of this day: ◆ at the hour + list under the dial
            var nbBox = document.getElementById('librefdb-dial-nb'); nbBox.innerHTML = '';
            if (idx >= 0) {
                var d0 = C.days[days[idx]].ts;
                (C.nb || []).filter(function (n) { return n[0] >= d0 && n[0] < d0 + 86400; }).forEach(function (n) {
                    var hh = Math.floor((n[0] - d0) / 3600), q = pt(115, hh * 15 + 7.5);
                    dial.appendChild(el('circle', {cx: q[0], cy: q[1], r: 4, fill: n[2].indexOf('NetBox') === 0 ? '#8e44ad' : '#777'}, n[1] + '  ' + n[2]));
                    var line = document.createElement('div'); line.textContent = '◆ ' + hm(n[0]) + '  ' + n[2]; nbBox.appendChild(line);
                });
            }
            var c = el('text', {x: 130, y: 128, 'text-anchor': 'middle', 'font-size': 22, 'font-weight': 'bold', fill: STEPS[Math.round(v.online / 10)], id: 'librefdb-dial-pct'}); c.textContent = v.online + ' %'; dial.appendChild(c);
            var c2 = el('text', {x: 130, y: 148, 'text-anchor': 'middle', 'font-size': 11, fill: '#888', id: 'librefdb-dial-sub'}); c2.textContent = 'online'; dial.appendChild(c2);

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
                tr.innerHTML = '<td><span class="librefdb-legend" style="background:' + color + '"></span></td><td class="text-muted"></td><td></td><td class="text-right"><strong>' + pl.pct + ' %</strong></td><td class="text-muted">' + pl.duration + '</td>';
                tr.children[1].textContent = pl.start ? (idx < 0 ? dmy(pl.start) + ' ' : '') + hm(pl.start) : '';
                tr.children[2].textContent = pl.label;
                // port of this place renamed in the shown day / period
                var lo = idx < 0 ? C.known[0] : C.days[days[idx]].ts, hi = idx < 0 ? C.known[1] : lo + 86400;
                ((C.portRen || {})[pl.i] || []).filter(function (r) { return r[0] >= lo && r[0] < hi; }).forEach(function (r) {
                    var sm = document.createElement('div'); sm.className = 'small text-muted';
                    sm.textContent = '✎ ' + hm(r[0]) + ' ' + T.port_renamed + ': ' + r[1]; tr.children[2].appendChild(sm);
                });
                tab.appendChild(tr);
            });
        }
        // time (server time zone) of a unix timestamp as HH:MM
        function dmy(ts) { var d = new Date((ts + C.tz) * 1000); return pad(d.getUTCDate()) + '.' + pad(d.getUTCMonth() + 1) + '.'; }
        function hm(ts) { var d = new Date((ts + C.tz) * 1000); return pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()); }
        function bar(p) { return '<span class="librefdb-legend" style="width: 60px; background: linear-gradient(90deg,' + STEPS[Math.round(p / 10)] + ' ' + p + '%, rgba(0,0,0,.07) ' + p + '%)"></span>'; }
        // detail of a clicked hour: one day = online / offline pieces with places, whole period = the hour on every day
        // online / offline pieces inside one hour of one day: [[from, to, 'online'|'offline', place], ...] or null = no data
        function pieces(d, h) {
            var a = C.days[d].ts + h * 3600, b = a + 3600;
            var ka = Math.max(a, C.known[0]), kb = Math.min(b, C.known[1]);
            if (kb <= ka) return null;
            var on = C.ivs.filter(function (v) { return v[2] > ka && v[1] < kb; })
                .map(function (v) { return [v[0], Math.max(v[1], ka), Math.min(v[2], kb)]; }).sort(function (x, y) { return x[1] - y[1]; });
            var rows = [], cur = ka;
            on.forEach(function (v) {
                if (v[1] > cur) rows.push([cur, v[1], 'offline', '']);
                var last = rows[rows.length - 1];
                if (last && last[2] === 'online' && v[1] <= last[1]) last[1] = Math.max(last[1], v[2]);
                else rows.push([v[1], v[2], 'online', '']);
                cur = Math.max(cur, v[2]);
            });
            if (kb > cur) rows.push([cur, kb, 'offline', '']);
            return rows;
        }
        function dur(sec) { var m = Math.floor(sec / 60), x = sec % 60; return m + ' min' + (x ? ' ' + x + ' s' : ''); }
        function sums(rows) { var on = 0, off = 0; (rows || []).forEach(function (r) { if (r[2] === 'online') on += r[1] - r[0]; else off += r[1] - r[0]; }); return [on, off]; }
        function esc(v) { var x = document.createElement('div'); x.textContent = v; return x.innerHTML; }
        function pieceRows(rows) {
            return rows.map(function (r) {
                return '<tr><td style="padding-left: 18px">' + hm(r[0]) + ' – ' + hm(r[1]) + '</td><td><i class="fa fa-circle ' + (r[2] === 'online' ? 'text-success' : 'text-danger') + '"></i> ' + r[2]
                    + '</td><td class="text-right">' + dur(r[1] - r[0]) + '</td></tr>';
            }).join('');
        }
        // detail of a clicked hour: exact online / offline pieces inside the hour (one day, or every day of the period)
        function hourDetail(h, path) {
            document.querySelectorAll('#librefdb-dial path.sel').forEach(function (x) { x.classList.remove('sel'); });
            path.classList.add('sel');
            selHour = h;
            var box = document.getElementById('librefdb-hour'), body = document.getElementById('librefdb-hour-body');
            var title = pad(h) + ':00 – ' + pad((h + 1) % 24) + ':00', html = '<table class="table table-condensed small" style="width: auto; margin: 0">';
            var list = idx < 0 ? days.slice().reverse() : [days[idx]];
            title += ' · ' + (idx < 0 ? T.all + (C.range ? ' (' + C.range + ')' : '') : days[idx]);
            var tot = [0, 0], body2 = '';
            list.forEach(function (d) {
                var rows = pieces(d, h), p = C.days[d].hours[h], sm = sums(rows);
                tot[0] += sm[0]; tot[1] += sm[1];
                if (idx < 0) return; // whole period: only the total of this hour, no list of days
                body2 += '<tr class="active"><td colspan="3"><strong>' + d + '</strong> '
                    + (rows === null ? '<span class="text-muted">' + T.nodata + '</span>'
                        : bar(p) + ' ' + p + ' % · <span class="text-success">online ' + dur(sm[0]) + '</span> · <span class="text-danger">offline ' + dur(sm[1]) + '</span>') + '</td></tr>';
                if (rows) body2 += pieceRows(rows);
                var hs = C.days[d].ts + h * 3600;
                (C.nb || []).filter(function (n) { return n[0] >= hs && n[0] < hs + 3600; }).forEach(function (n) {
                    body2 += '<tr><td style="padding-left: 18px; color: #8e44ad">' + hm(n[0]) + '</td><td colspan="2" style="color: #8e44ad">◆ ' + esc(n[2]) + '</td></tr>';
                });
            });
            if (idx < 0) {
                var pa = tot[0] + tot[1] ? Math.round(tot[0] / (tot[0] + tot[1]) * 1000) / 10 : null;
                html += '<tr><td colspan="3"><strong>' + (pa === null ? T.nodata : pa + ' % · online ' + dur(tot[0]) + ' · offline ' + dur(tot[1])) + '</strong></td></tr>';
            }
            html += body2;
            // the middle of the dial shows the clicked hour only
            var pct = tot[0] + tot[1] ? Math.round(tot[0] / (tot[0] + tot[1]) * 1000) / 10 : null, cp = document.getElementById('librefdb-dial-pct');
            cp.textContent = pct === null ? '—' : pct + ' %'; cp.setAttribute('fill', pct === null ? '#999' : STEPS[Math.round(pct / 10)]);
            document.getElementById('librefdb-dial-sub').textContent = pad(h) + ':00 – ' + pad((h + 1) % 24) + ':00';
            document.getElementById('librefdb-hour-title').textContent = title;
            body.innerHTML = html + '</table>';
            box.style.display = '';
        }
        // legend 0 % ... 100 %
        document.getElementById('librefdb-dial-legend').innerHTML = STEPS.map(function (c, i) {
            return '<span class="librefdb-legend" style="background:' + c + '"></span> ' + (i * 10) + '%';
        }).join(' &nbsp;') + ' &nbsp;' + T.legend + ' &nbsp; <span class="librefdb-legend" style="background: rgba(0,0,0,.07)"></span> ' + T.nodata;
        document.querySelectorAll('[data-clock]').forEach(function (b) {
            b.addEventListener('click', function () {
                var a = b.dataset.clock;
                if (!days.length) return;
                if (a === 'none') return;
                if (a === 'prev') idx = idx < 0 ? days.length - 1 : Math.max(0, idx - 1);
                else idx = idx < 0 ? days.length - 1 : Math.min(days.length - 1, idx + 1);
                draw();
            });
        });
        document.getElementById('librefdb-hour-close').addEventListener('click', function (e) { e.preventDefault(); selHour = null; draw(); });
        draw();
    })();
</script>
