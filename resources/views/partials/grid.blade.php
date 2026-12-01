{{-- Every table with class "librefdb-grid" (data-grid = unique name, <th data-col="...">):
     - click a header = sort (server side when the link has data-server, otherwise in the browser),
     - drag a header left / right = move the column; the order is remembered in this browser. --}}
<style>
    table.librefdb-grid th { cursor: pointer; user-select: none; white-space: nowrap; }
    table.librefdb-grid th[data-nosort] { cursor: move; }
    table.librefdb-grid th.librefdb-drop { box-shadow: inset 3px 0 0 #337ab7; }
    table.librefdb-grid th a.librefdb-sort { color: inherit; text-decoration: none; }
</style>
<script>
    (function () {
        if (window.librefdbGrid) return;
        var KEY = 'librefdb-cols-';
        function store(name, order) { try { localStorage.setItem(KEY + name, JSON.stringify(order)); } catch (e) {} }
        function load(name) { try { return JSON.parse(localStorage.getItem(KEY + name) || 'null'); } catch (e) { return null; } }
        function headers(table) { return Array.prototype.slice.call(table.tHead.rows[0].cells); }
        function moveColumn(table, from, to) {
            var n = headers(table).length;
            Array.prototype.forEach.call(table.rows, function (row) {
                if (row.cells.length !== n) return; // detail rows (colspan) stay as they are
                var cell = row.cells[from], ref = row.cells[to];
                if (from < to) ref.after(cell); else ref.before(cell);
            });
        }
        function apply(table) {
            var order = load(table.dataset.grid);
            if (!order) return;
            order.forEach(function (col, pos) {
                var hs = headers(table), from = hs.findIndex(function (h) { return h.dataset.col === col; });
                if (from >= 0 && from !== pos && pos < hs.length) moveColumn(table, from, pos);
            });
        }
        function value(cell) {
            var t = (cell ? cell.innerText : '').replace(/[\s ]/g, '');
            var d = t.match(/^(\d{2})\.(\d{2})\.(\d{4})(\d{2}):?(\d{2})?/); // dd.mm.yyyy hh:mm
            if (d) return d[3] + d[2] + d[1] + (d[4] || '00') + (d[5] || '00');
            var n = parseFloat(t.replace(',', '.'));
            return isNaN(n) || !/^-?[\d.,]+$/.test(t) ? t.toLowerCase() : n;
        }
        function sortBy(table, th) {
            var idx = headers(table).indexOf(th), body = table.tBodies[0];
            var dir = th.dataset.dir === 'asc' ? 'desc' : 'asc';
            headers(table).forEach(function (h) { delete h.dataset.dir; var a = h.querySelector('.librefdb-arrow'); if (a) a.remove(); });
            th.dataset.dir = dir;
            th.insertAdjacentHTML('beforeend', '<span class="librefdb-arrow">' + (dir === 'asc' ? ' ▲' : ' ▼') + '</span>');
            // keep detail rows (class librefdb-sub or different cell count) with their parent row
            var groups = [], n = headers(table).length;
            Array.prototype.forEach.call(body.rows, function (r) {
                if (r.cells.length !== n || r.classList.contains('librefdb-sub')) { if (groups.length) groups[groups.length - 1].push(r); }
                else groups.push([r]);
            });
            groups.sort(function (a, b) {
                var x = value(a[0].cells[idx]), y = value(b[0].cells[idx]);
                var c = (typeof x === 'number' && typeof y === 'number') ? x - y : String(x).localeCompare(String(y), undefined, {numeric: true});
                return dir === 'asc' ? c : -c;
            });
            groups.forEach(function (g) { g.forEach(function (r) { body.appendChild(r); }); });
        }
        function init(root) {
            (root || document).querySelectorAll('table.librefdb-grid').forEach(function (table) {
                if (table.dataset.gridReady) return;
                table.dataset.gridReady = '1';
                apply(table);
                headers(table).forEach(function (th) {
                    th.draggable = true;
                    th.addEventListener('dragstart', function (ev) { ev.dataTransfer.setData('text/plain', th.dataset.col); });
                    th.addEventListener('dragover', function (ev) { ev.preventDefault(); th.classList.add('librefdb-drop'); });
                    th.addEventListener('dragleave', function () { th.classList.remove('librefdb-drop'); });
                    th.addEventListener('drop', function (ev) {
                        ev.preventDefault(); th.classList.remove('librefdb-drop');
                        var hs = headers(table), col = ev.dataTransfer.getData('text/plain');
                        var from = hs.findIndex(function (h) { return h.dataset.col === col; }), to = hs.indexOf(th);
                        if (from < 0 || from === to) return;
                        moveColumn(table, from, to);
                        store(table.dataset.grid, headers(table).map(function (h) { return h.dataset.col; }));
                    });
                    th.addEventListener('click', function (ev) {
                        if (th.dataset.nosort !== undefined || ev.target.closest('a[data-server]')) return; // server sort = normal link
                        if (ev.target.closest('a, input, button')) return;
                        sortBy(table, th);
                    });
                });
            });
        }
        window.librefdbGrid = init;
        init();
    })();
</script>
