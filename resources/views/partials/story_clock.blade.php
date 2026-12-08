{{-- Circular view of a MAC story: 24-hour dial (share of time online per hour) + pie of online time per place.
     ◀ ▶ moves day by day, "whole period" shows the chosen period. Drawn in the browser from the data below. --}}
<div id="librefdb-view-clock" style="display: none; margin-top: 8px">
    <div class="form-inline" style="margin-bottom: 8px">
        <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-default" data-clock="prev" title="{{ $t('story.day_prev') }}"><i class="fa fa-chevron-left"></i></button>
            <button type="button" class="btn btn-default" data-clock="none" id="librefdb-clock-label" style="min-width: 150px; cursor: default"></button>
            <button type="button" class="btn btn-default" data-clock="next" title="{{ $t('story.day_next') }}"><i class="fa fa-chevron-right"></i></button>
        </div>
        <button type="button" class="btn btn-default btn-sm" id="librefdb-clock-refresh" style="margin-left: 8px" title="{{ $t('story.refresh') }}"><i class="fa fa-refresh"></i></button>
        <span class="small text-muted" style="margin-left: 8px">{{ $t('story.day_hint') }}</span>
    </div>
    <div style="display: flex; flex-wrap: wrap; gap: 30px; align-items: flex-start">
        <div style="text-align: center">
            <div class="small text-muted" style="margin-bottom: 4px">{{ $t('story.clock_title') }}</div>
            <svg id="librefdb-dial" viewBox="0 0 260 260" width="260" height="260" role="img" aria-label="{{ $t('story.clock_title') }}"></svg>
            <div class="small text-muted">{{ $t('story.click_hour') }}</div>
            <div class="small" id="librefdb-dial-nb" style="color: #8e44ad; text-align: left; margin-top: 4px; white-space: nowrap"></div>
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
    <style>.librefdb-pie-table tr.librefdb-hl td { background: #fff3c4 !important; } .librefdb-pie-table td { padding: 2px 8px !important; white-space: nowrap; vertical-align: middle !important; } #librefdb-dial path { cursor: pointer; } #librefdb-dial path.sel { stroke: #333; stroke-width: 2; }</style>
</div>
<script>
    (function () {
        var C = @js($clock), T = @js(['port_desc' => $t('story.port_desc'), 'port_name' => $t('story.port_name'), 'last_change' => $t('story.last_change'), 'no_change' => $t('story.no_change'), 'vlan_added' => $t('story.vlan_added'), 'vlan_back' => $t('story.vlan_back'), 'all' => $t('story.whole_period'), 'nodata' => $t('story.nodata_short'), 'none' => $t('story.pie_none'), 'legend' => $t('story.clock_legend'), 'day' => $t('story.day'), 'port_renamed' => $t('story.port_renamed'), 'moved_sw' => $t('story.moved_sw'), 'moved_port' => $t('story.moved_port'), 'vlan_change' => $t('story.vlan_change'), 'seen_once' => $t('story.seen_once'), 'online' => 'online', 'offline' => 'offline']);
        if (!C) return;
        // 0 % red ... 100 % green, one colour per 10 %
        var STEPS = ['#c0392b', '#d9534f', '#e8743b', '#f0973c', '#f5b843', '#f2d74e', '#c9d84f', '#9bcb55', '#6cbb5a', '#45a64f', '#2e8b3e'];
        var PAL = ['#337ab7', '#5cb85c', '#f0ad4e', '#8e44ad', '#31b0d5', '#d9534f', '#16a085', '#7f8c8d'];
        var days = Object.keys(C.days || {}), idx = days.length - 1, selHour = null; // the dial is always ONE day (default: the last one)
        var KEEP = window.__lfdbClockKeep; window.__lfdbClockKeep = null; // set by the refresh button: stay on the same day / hour
        if (KEEP) { var ki = KEEP.day === null ? -1 : days.indexOf(KEEP.day); if (ki >= 0 || KEEP.day === null) { idx = ki; selHour = KEEP.hour; } }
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
            // the hour that is not over yet (today) is split into 4 rings (inner = :00 ... outer = :45) of 15 min: past = coloured, running = dotted, future = grey
            var nowTs = C.known[1], curH = -1;
            if (idx >= 0) { var dd = C.days[days[idx]].ts; if (nowTs >= dd && nowTs < dd + 86400) curH = Math.floor((nowTs - dd) / 3600); }
            function quarterPct(from, to) { // share of [from, min(to, now)] online (union of all places)
                var end = Math.min(to, nowTs), len = end - from; if (len <= 0) return null;
                var iv = (C.ivs || []).map(function (x) { return [Math.max(x[1], from), Math.min(x[2], end)]; }).filter(function (x) { return x[1] > x[0]; }).sort(function (a, b) { return a[0] - b[0]; });
                var on = 0, cur = null;
                iv.forEach(function (x) { if (!cur || x[0] > cur[1]) { if (cur) on += cur[1] - cur[0]; cur = [x[0], x[1]]; } else if (x[1] > cur[1]) cur[1] = x[1]; });
                if (cur) on += cur[1] - cur[0];
                return Math.round(on / len * 100);
            }
            for (var h = 0; h < 24; h++) {
                if (h === curH) {
                    var h0 = C.days[days[idx]].ts + h * 3600;
                    for (var qi = 0; qi < 4; qi++) {
                        var qf = h0 + qi * 900, qp = quarterPct(qf, qf + 900), run = qp !== null && nowTs < qf + 900;
                        var qpath = el('path', {d: sector(62 + qi * 11.5, 62 + (qi + 1) * 11.5 - 1, h * 15 + 0.6, (h + 1) * 15 - 0.6), fill: qp === null ? 'rgba(0,0,0,.07)' : STEPS[Math.round(qp / 10)], 'data-h': h},
                            pad(h) + ':' + pad(qi * 15) + ' – ' + (qi === 3 ? pad((h + 1) % 24) + ':00' : pad(h) + ':' + pad(qi * 15 + 15)) + ': ' + (qp === null ? T.nodata : qp + ' % online' + (run ? ' …' : '')));
                        if (run) { qpath.setAttribute('stroke', '#555'); qpath.setAttribute('stroke-dasharray', '3 2'); qpath.setAttribute('stroke-width', '1.2'); }
                        qpath.addEventListener('click', function () { hourDetail(+this.dataset.h, this); });
                        dial.appendChild(qpath);
                    }
                    continue;
                }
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
                    var line = document.createElement('div'); line.textContent = '◆ ' + hm(n[0]) + '  ' + n[2].replace(/^NetBox: [^:]*: /, 'NetBox: '); line.title = n[2]; nbBox.appendChild(line);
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
            var PORTURL = {!! json_encode(url('device/device=_D_/tab=port/port=_P_').'/') !!};
            // ---- tree: switch -> port (+ description, renames) -> VLAN, in the order things happened
            var lo = idx < 0 ? C.known[0] : C.days[days[idx]].ts, hi = idx < 0 ? C.known[1] : lo + 86400;
            var M = C.meta || {}, groups = [], swColor = {};
            v.places.forEach(function (pl) {
                var m = M[pl.i] || {}, g = groups[groups.length - 1];
                if (!g || g.dev !== m.dev) { g = {dev: m.dev, sw: m.sw, start: pl.start, pct: 0, sec: 0, ports: []}; groups.push(g); }
                var pg = g.ports[g.ports.length - 1];
                if (!pg || pg.pk !== m.pk) { pg = {pk: m.pk, port: m.port, alias: m.alias, start: pl.start, vlans: [], pi: pl.i}; g.ports.push(pg); }
                pg.vlans.push(pl); g.pct += pl.pct;
            });
            // switch colours (in order of appearance), VLANs = shades of their switch
            var swi = 0;
            groups.forEach(function (g) { if (!(g.dev in swColor)) swColor[g.dev] = PAL[swi++ % PAL.length]; });
            function shade(hex, k, n) { // k-th of n shades from the switch colour to lighter
                var r = parseInt(hex.substr(1, 2), 16), g2 = parseInt(hex.substr(3, 2), 16), b2 = parseInt(hex.substr(5, 2), 16), f = n > 1 ? k / (n - 1) * 0.55 : 0;
                return 'rgb(' + Math.round(r + (255 - r) * f) + ',' + Math.round(g2 + (255 - g2) * f) + ',' + Math.round(b2 + (255 - b2) * f) + ')';
            }
            // ---- double pie: inner ring switches, outer ring VLANs
            var acc = 0, accO = 0;
            groups.forEach(function (g, gi) {
                var col = swColor[g.dev], a1 = acc * 3.6; acc += g.pct; var a2 = Math.min(359.99, acc * 3.6);
                var p1 = el('path', {d: sector(0.01, 66, a1, a2), fill: col, stroke: '#fff', 'stroke-width': 1.5, 'data-row': 'g' + gi, style: 'cursor: pointer'},
                    g.sw + ': ' + Math.round(g.pct * 10) / 10 + ' %');
                pie.appendChild(p1);
                var all = []; g.ports.forEach(function (pg) { pg.vlans.forEach(function (pl) { all.push(pl); }); });
                all.forEach(function (pl, k) {
                    var m = M[pl.i] || {}, b1 = accO * 3.6; accO += pl.pct; var b2 = Math.min(359.99, accO * 3.6);
                    pie.appendChild(el('path', {d: sector(70, 108, b1, b2), fill: shade(col, k, all.length), stroke: '#fff', 'stroke-width': 1.5, 'data-row': 'p' + pl.i, style: 'cursor: pointer'},
                        m.sw + ' · port ' + m.port + (m.alias ? ' · ' + m.alias : '') + ' · VLAN ' + m.vlan + ': ' + pl.pct + ' % (' + pl.duration + ')'));
                    pl._color = shade(col, k, all.length);
                });
            });
            pie.querySelectorAll('[data-row]').forEach(function (x) {
                x.addEventListener('click', function () {
                    tab.querySelectorAll('.librefdb-hl').forEach(function (r) { r.classList.remove('librefdb-hl'); });
                    tab.querySelectorAll('[data-row="' + x.dataset.row + '"]').forEach(function (r) { r.classList.add('librefdb-hl'); });
                });
            });
            // ---- the tree = ONE time axis from top to bottom: places, moves, VLAN changes, port renames, NetBox changes
            function row(html, cls, key) { var tr = document.createElement('tr'); if (cls) tr.className = cls; if (key) tr.dataset.row = key; tr.innerHTML = html; tab.appendChild(tr); return tr; }
            function when(ts) { return ts ? (idx < 0 ? dmy(ts) + ' ' : '') + hm(ts) : ''; }
            var IND = '<span style="display: inline-block; width: 18px"></span>';
            var gPct = {}, gIdx = {};
            groups.forEach(function (g, gi) { gPct[g.dev] = (gPct[g.dev] || 0) + g.pct; if (!(g.dev in gIdx)) gIdx[g.dev] = gi; });
            var ev = [];
            v.places.forEach(function (pl) { ev.push({ts: pl.start || 0, k: 0, pl: pl}); });
            var seenRen = {};
            v.places.forEach(function (pl) {
                var m = M[pl.i] || {};
                ((C.portRen || {})[pl.i] || []).forEach(function (r) {
                    var key = m.dev + '|' + m.pk + '|' + r[0];
                    if (r[0] >= lo && r[0] < hi && !seenRen[key]) { seenRen[key] = 1; ev.push({ts: r[0], k: 1, r: r}); }
                });
            });
            (C.nb || []).forEach(function (n) { if (n[0] >= lo && n[0] < hi) ev.push({ts: n[0], k: 2, n: n}); });
            ev.sort(function (x, y) { return x.ts - y.ts || x.k - y.k; });
            // the MAC moved on without going offline (next place started within "offline after"): the old place
            // counts until the new one started - e.g. seen once in VLAN 1171 at 14:14, in VLAN 1175 at 14:24 = ~10 min
            var byStart = v.places.slice().sort(function (x, y) { return (x.start || 0) - (y.start || 0); });
            byStart.forEach(function (pl, n) {
                var nx = byStart[n + 1];
                if (nx && pl.end && nx.start && nx.start > pl.end - 1 && nx.start - pl.end <= (C.gap || 1200)) { pl.end2 = nx.start; }
            });
            var curDev = null, curPk = null, curVlan = null, portSeen = {};
            // was this place already online before the shown time? (then it is not something that happened in this day)
            // "carried" = this place is no change at t0: it was online at t0, or it is the LAST place the MAC was on before t0
            // (coming back online on the same switch + port + VLAN after being offline is not a move)
            function carriedAt(pl, t0) {
                if (C.ivs.some(function (iv) { return iv[0] === pl.i && iv[1] < t0 && iv[2] > t0; })) return true;
                var end = 0;
                C.ivs.forEach(function (iv) { if (iv[1] < t0 && iv[2] > end) end = iv[2]; });
                return end > 0 && C.ivs.some(function (iv) { return iv[0] === pl.i && iv[1] < t0 && iv[2] >= end - 120; });
            }
            function carriedIn(pl) { return carriedAt(pl, lo); }
            // port rename record r = [ts, text, old description, new description, old name, new name] -> lines "description: a → b" / "name: a → b"
            function renTexts(r) {
                var o = [];
                if (r[2] !== r[3]) o.push(T.port_desc + ': ' + (r[2] || '—') + ' → ' + (r[3] || '—'));
                if (r[4] !== r[5]) o.push(T.port_name + ': ' + (r[4] || '—') + ' → ' + (r[5] || '—'));
                return o.length ? o : [T.port_renamed];
            }
            // port changes of one day (new place / VLAN / port description or name) - NetBox changes are shown elsewhere [[ts, text], ...]
            function dayChanges(di) {
                var vv = C.days[days[di]], t0 = vv.ts, t1 = t0 + 86400, out = [];
                vv.places.forEach(function (q) {
                    var mm = M[q.i] || {};
                    if (!carriedAt(q, t0) && q.start) out.push([q.start, mm.sw + ' · ' + mm.port + ' · VLAN ' + mm.vlan]);
                    ((C.portRen || {})[q.i] || []).forEach(function (r) { if (r[0] >= t0 && r[0] < t1) renTexts(r).forEach(function (txt) { out.push([r[0], txt]); }); });
                });
                return out.sort(function (x, y) { return y[0] - x[0]; });
            }
            // a single day without any port change (place, VLAN, description) shows no tree - only a link to the last change
            if (idx >= 0 && !ev.some(function (e) { return e.k === 1 || (e.k === 0 && !carriedIn(e.pl)); })) {
                var found = null;
                for (var di = idx - 1; di >= 0 && !found; di--) { var dc = dayChanges(di); if (dc.length) found = {di: di, c: dc[0]}; }
                if (found) {
                    var tr = row('<td class="text-muted">' + esc(T.last_change) + '</td><td colspan="3"><a href="#" id="librefdb-lastchg">' + dmy(found.c[0]) + ' ' + hm(found.c[0]) + '</a> <span class="text-muted">· ' + esc(found.c[1]) + '</span></td>');
                    tr.querySelector('#librefdb-lastchg').addEventListener('click', function (ev2) { ev2.preventDefault(); idx = found.di; draw(); });
                } else {
                    row('<td class="text-muted" colspan="4">' + esc(T.no_change) + '</td>');
                }
                return;
            }
            ev.forEach(function (e) {
                if (e.k === 0) {
                    var pl = e.pl, m = M[pl.i] || {}, pkey = m.dev + '|' + m.pk; portSeen[pkey] = portSeen[pkey] || [];
                    var name = (m.vname ? ' <span class="text-muted">· ' + esc(m.vname) + (m.vgroup ? ' · ' + esc(m.vgroup) : '') + '</span>' : '');
                    var endE = pl.end2 || pl.end, once = !pl.end2 && pl.end && pl.end - pl.start < 60; // seen at a single FDB read, nothing after it
                    var span = ' <span class="small text-muted">' + (once ? esc(T.seen_once) + ' ' + hm(pl.start) : hm(pl.start) + '–' + (endE && endE < hi - 60 ? hm(endE) : '…')) + '</span>';
                    var pctTxt = once || (pl.end2 && !pl.pct) ? '—' : pl.pct + ' %';
                    var durTxt = pl.end2 ? '~' + durM(pl.end2 - pl.start) : pl.duration;
                    if (m.dev !== curDev) {
                        if (curDev !== null) row('<td class="text-muted">' + when(pl.start) + '</td><td colspan="3" style="color: #337ab7">▲ ' + esc(T.moved_sw) + '</td>');
                        row('<td class="text-muted">' + (curDev === null ? when(pl.start) : '') + '</td><td><span class="librefdb-legend" style="background:' + swColor[m.dev] + '"></span> <strong>' + esc(m.sw) + '</strong></td>'
                            + '<td class="text-right"><strong>' + Math.round((gPct[m.dev] || 0) * 10) / 10 + ' %</strong></td><td></td>', null, 'g' + gIdx[m.dev]);
                        curPk = null;
                    } else if (m.pk !== curPk) {
                        row('<td class="text-muted">' + when(pl.start) + '</td><td colspan="3" style="color: #337ab7">' + IND + '▲ ' + esc(T.moved_port) + '</td>');
                    }
                    if (m.dev !== curDev || m.pk !== curPk) {
                        var ren = ((C.portRen || {})[pl.i] || []).filter(function (r) { return r[0] >= lo && r[0] < hi; });
                        var alias = ren.length ? ren[0][2] : m.alias; // description at the start of the shown time
                        row('<td></td><td>' + IND + '└ port ' + (m.pid ? '<a href="' + PORTURL.replace('_D_', m.dev).replace('_P_', m.pid) + '" target="_blank" title="LibreNMS"><strong>' + esc(m.port) + '</strong> <i class="fa fa-external-link small"></i></a>' : '<strong>' + esc(m.port) + '</strong>') + (alias ? ' <span class="text-muted">· ' + esc(alias) + '</span>' : '') + '</td><td></td><td></td>');
                        row('<td class="text-muted">' + hm(pl.start) + '</td><td>' + IND + IND + '├ <span class="librefdb-legend" style="background:' + pl._color + '"></span> VLAN <strong>' + esc(m.vlan) + '</strong>' + name + span + '</td>'
                            + '<td class="text-right">' + pctTxt + '</td><td class="text-muted">' + durTxt + '</td>', null, 'p' + pl.i);
                    } else { // same port, another VLAN: replaced the only one = change, came while another runs = added, seen on this port before = back
                        var lbl = T.vlan_added, col = '#31b0d5', sym = '+', carried = carriedIn(pl); // was already there before the shown time
                        if (carried) { lbl = ''; }
                        else if (portSeen[pkey].some(function (o) { return o.vlan === m.vlan; })) { lbl = T.vlan_back; col = '#888'; sym = '↺'; }
                        else if (!portSeen[pkey].some(function (o) { return !o.end || o.end > pl.start; })) { lbl = T.vlan_change; col = '#337ab7'; sym = '→'; }
                        row('<td class="text-muted">' + hm(pl.start) + '</td><td>' + IND + IND + '├ ' + (lbl ? '<span style="color: ' + col + '">' + sym + ' ' + esc(lbl) + ':</span> ' : '') + '<span class="librefdb-legend" style="background:' + pl._color + '"></span> VLAN <strong>' + esc(m.vlan) + '</strong>' + name + span + '</td>'
                            + '<td class="text-right">' + pctTxt + '</td><td class="text-muted">' + durTxt + '</td>', null, 'p' + pl.i);
                    }
                    (portSeen[pkey] = portSeen[pkey] || []).push({vlan: m.vlan, end: endE});
                    curDev = m.dev; curPk = m.pk; curVlan = m.vlan;
                } else if (e.k === 1) {
                     renTexts(e.r).forEach(function (txt) { row('<td class="text-muted">' + hm(e.ts) + '</td><td class="small text-muted">' + IND + IND + '├ ✎ ' + esc(txt) + '</td><td></td><td></td>'); });
                } else {
                    row('<td class="text-muted">' + hm(e.ts) + '</td><td class="small" style="color: #8e44ad">' + IND + IND + '├ ◆ ' + esc(e.n[2]) + '</td><td></td><td></td>');
                }
            });
        }
        // time (server time zone) of a unix timestamp as HH:MM
        function durM(sec) { var m = Math.round(sec / 60), h = Math.floor(m / 60); return h ? h + ' h ' + (m % 60) + ' min' : m + ' min'; }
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
                if (v[1] > cur) rows.push([cur, v[1], 'offline', []]);
                var last = rows[rows.length - 1];
                if (last && last[2] === 'online' && v[1] <= last[1]) last[1] = Math.max(last[1], v[2]);
                else rows.push([v[1], v[2], 'online', []]);
                var pls = rows[rows.length - 1][3], same = pls.filter(function (x) { return x[0] === v[0]; })[0]; // [place, from, to] detected in this piece
                if (same) { same[1] = Math.min(same[1], v[1]); same[2] = Math.max(same[2], v[2]); } else pls.push([v[0], v[1], v[2]]);
                cur = Math.max(cur, v[2]);
            });
            if (kb > cur) rows.push([cur, kb, 'offline', []]);
            return rows;
        }
        function dur(sec) { var m = Math.floor(sec / 60), x = sec % 60; return m + ' min' + (x ? ' ' + x + ' s' : ''); }
        function sums(rows) { var on = 0, off = 0; (rows || []).forEach(function (r) { if (r[2] === 'online') on += r[1] - r[0]; else off += r[1] - r[0]; }); return [on, off]; }
        function esc(v) { var x = document.createElement('div'); x.textContent = v; return x.innerHTML; }
        // pieces of one hour grouped by switch: a heading "switch · port" and in its frame the pieces that belong to it
        function pieceRows(rows) {
            var M2 = C.meta || {}, items = [];
            rows.forEach(function (r) {
                if (r[2] !== 'online' || !(r[3] || []).length) { items.push({off: r[2] !== 'online', from: r[0], to: r[1], key: ''}); return; }
                r[3].forEach(function (x) { var m = M2[x[0]] || {}; items.push({off: false, from: Math.max(x[1], r[0]), to: Math.min(x[2], r[1]), key: m.dev + '|' + m.pk, sw: m.sw || '', port: m.port || '', dev: m.dev, vlan: m.vlan}); });
            });
            items.sort(function (x, y) { return x.from - y.from || (x.off ? -1 : 0) - (y.off ? -1 : 0); });
            var TD = 'padding-left: 18px; vertical-align: top';
            var G = 'display: grid; grid-template-columns: 120px 1fr 90px; gap: 6px; padding: 3px 12px; align-items: baseline';
            function dot(it) { return '<i class="fa fa-circle ' + (it.off ? 'text-danger' : 'text-success') + '"></i> ' + (it.off ? 'offline' : 'online' + (it.vlan ? ' <span class="text-muted">· VLAN ' + esc(String(it.vlan)) + '</span>' : '')); }
            // piece outside of any frame (offline before / after the switch)
            function line(it) { return '<tr><td style="' + TD + '">' + hm(it.from) + ' – ' + hm(it.to) + '</td><td>' + dot(it) + '</td><td class="text-right" style="vertical-align: top">' + dur(it.to - it.from) + '</td></tr>'; }
            // piece inside the frame of its switch
            function inBox(it) { return '<div style="' + G + '"><span>' + hm(it.from) + ' – ' + hm(it.to) + '</span><span>' + dot(it) + '</span><span class="text-right">' + dur(it.to - it.from) + '</span></div>'; }
            var out = '', box = '', cur = null, pend = [], lastOn = null;
            function flush() {
                if (box) out += '<tr><td colspan="3" style="padding: 6px 0"><div style="border: 2px solid #337ab7; border-radius: 6px; background: rgba(51,122,183,.05); overflow: hidden">' + box + '</div></td></tr>';
                box = '';
            }
            function head(it) { return '<div style="padding: 4px 12px; background: rgba(51,122,183,.14); border-bottom: 1px solid rgba(51,122,183,.35)"><strong>' + esc(it.sw) + '</strong> <span class="text-muted">· ' + esc(it.port) + '</span></div>'; }
            items.forEach(function (it) {
                if (it.off) { pend.push(it); return; }
                if (cur && cur === it.key) { pend.forEach(function (o) { box += inBox(o); }); }
                else {
                    flush();
                    pend.forEach(function (o) { out += line(o); });
                    if (lastOn) out += '<tr><td colspan="3" class="small" style="color: #337ab7; padding-left: 18px">▲ ' + esc(lastOn.dev !== it.dev ? T.moved_sw : T.moved_port) + ' ' + hm(it.from) + '</td></tr>';
                    box = head(it);
                }
                pend = []; cur = it.key; lastOn = it;
                box += inBox(it);
            });
            flush();
            pend.forEach(function (o) { out += line(o); });
            return out;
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
        // ⟳ reload the data of this card only (no F5): fetch the page again, swap this block + its script, keep day and hour
        document.getElementById('librefdb-clock-refresh').addEventListener('click', function () {
            var btn = this, ic = btn.querySelector('i'), old = document.getElementById('librefdb-view-clock'), oldScript = document.currentScript || null;
            ic.classList.add('fa-spin'); btn.disabled = true;
            fetch(location.href, {credentials: 'same-origin'}).then(function (r) { return r.text(); }).then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html'), nw = doc.getElementById('librefdb-view-clock');
                if (!nw) throw 0;
                var sc = nw.nextElementSibling;
                window.__lfdbClockKeep = {day: idx < 0 ? null : days[idx], hour: selHour};
                nw.style.display = old.style.display;
                var holder = old.parentNode, next = old.nextElementSibling;
                if (next && next.tagName === 'SCRIPT') next.parentNode.removeChild(next);
                holder.replaceChild(nw, old);
                var ns = document.createElement('script'); ns.textContent = sc ? sc.textContent : ''; nw.parentNode.insertBefore(ns, nw.nextSibling);
            }).catch(function () { ic.classList.remove('fa-spin'); btn.disabled = false; btn.title = '⚠'; });
        });
    })();
</script>
