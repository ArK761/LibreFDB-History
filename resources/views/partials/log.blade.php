{{-- Log box with a Copy button. Params: $log (string), $height (optional) --}}
<div style="position: relative">
    <button type="button" class="btn btn-default btn-xs librefdb-copy" style="position: absolute; top: 5px; right: 5px"
            title="{{ $t('log.copy') }}">
        <i class="fa fa-clipboard"></i> <span>{{ $t('log.copy') }}</span>
    </button>
    <pre style="max-height: {{ $height ?? 400 }}px; overflow: auto; font-size: 11px; padding-top: 28px; margin-bottom: 0">{{ $log }}</pre>
</div>
@once
<script>
    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('.librefdb-copy');
        if (!btn) return;
        var text = btn.parentNode.querySelector('pre').innerText;
        var label = btn.querySelector('span');
        var done = function () {
            label.textContent = @js($t('log.copied'));
            setTimeout(function () { label.textContent = @js($t('log.copy')); }, 2000);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else { // http:// fallback
            var ta = document.createElement('textarea');
            ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
            document.body.removeChild(ta);
        }
    });
</script>
@endonce
