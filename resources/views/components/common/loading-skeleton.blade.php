{{--
    Facebook-style placeholder for Livewire report pages. Put it right after the filter card and wrap the report content in
    <div class="cs-content"> ... </div>. While a Livewire request runs the content is hidden and this placeholder is shown at once,
    for at least 100 ms (Excel export and mail keep the content on screen).
        <x-common.loading-skeleton />
        <div class="cs-content"> ...tiles, table... </div>
--}}
<div class="cs-skel d-print-none" role="status" aria-live="polite" aria-label="{{ __('Loading...') }}">
    <div class="cs-card mb-4">
        <div class="d-flex gap-4 mb-4">
            <div class="cs-sk cs-sk-sq"></div>
            <div class="flex-grow-1 pt-2"><div class="cs-sk cs-sk-bar mb-3"></div><div class="cs-sk cs-sk-bar" style="width:78%"></div></div>
        </div>
        <div class="cs-sk cs-sk-bar mb-3"></div><div class="cs-sk cs-sk-bar mb-3"></div><div class="cs-sk cs-sk-bar"></div>
    </div>
    <div class="cs-card">
        @for($i = 0; $i < 7; $i++)<div class="cs-sk cs-sk-bar {{ $i < 6 ? 'mb-3' : '' }}"></div>@endfor
    </div>
</div>
<style>
    .cs-skel { display: none; }
    body.cs-busy .cs-skel { display: block; }
    body.cs-busy .cs-content { display: none; }
    .cs-card { background: #fff; border-radius: .6rem; padding: 1rem; box-shadow: 0 1px 4px rgba(0,0,0,.18); }
    .cs-sk { background: linear-gradient(90deg, #ececec 25%, #dedede 50%, #ececec 75%); background-size: 300% 100%; animation: cs-shimmer 1.4s linear infinite; }
    .cs-sk-sq { width: 107px; height: 107px; flex: none; }
    .cs-sk-bar { height: 22px; }
    @keyframes cs-shimmer { 0% { background-position: 100% 50%; } 100% { background-position: 0 50%; } }
</style>
@script
<script>
    if (!window.__csLoaderHook) {
        window.__csLoaderHook = true;
        Livewire.hook('commit', function (ctx) {
            var calls = (ctx.commit.calls || []).map(function (c) { return c.method; });
            if (calls.indexOf('exportExcel') > -1 || calls.indexOf('sendStatementMail') > -1) return;
            var started = Date.now();
            document.body.classList.add('cs-busy');
            var done = function () {
                setTimeout(function () { document.body.classList.remove('cs-busy'); }, Math.max(0, 100 - (Date.now() - started)));
            };
            ctx.succeed(done);
            ctx.fail(done);
        });
    }
</script>
@endscript
