<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Scheduled maintenance - {{ config('app.name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
</head>
<body class="bg-light">
<main class="container min-vh-100 d-flex align-items-center justify-content-center py-5">
    <div class="card border-0 shadow-sm rounded-4 text-center p-4 p-md-5 w-100 mw-100" id="mt-card" data-until="{{ $until ?? '' }}">
        <div class="mb-3 text-warning display-4"><i class="bi bi-tools"></i></div>
        <h1 class="h3 fw-bold mb-2">We'll be back soon</h1>
        <p class="text-secondary mb-4">{{ $message ?: 'We are performing scheduled maintenance to improve Flikma. Thank you for your patience.' }}</p>

        @if ($until)
            <div id="mt-timer" class="row g-2 justify-content-center mb-3" role="timer" aria-live="off">
                @foreach (['days' => 'Days', 'hours' => 'Hours', 'minutes' => 'Minutes', 'seconds' => 'Seconds'] as $k => $label)
                    <div class="col-3 col-md-2">
                        <div class="bg-body-tertiary rounded-3 py-3">
                            <div class="display-6 fw-bold" data-unit="{{ $k }}">--</div>
                            <div class="small text-secondary">{{ $label }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="small text-secondary mb-0">Expected back at <span id="mt-end">{{ \Illuminate\Support\Carbon::createFromTimestamp($until, \App\Models\Admin\Setting::MAINTENANCE_TZ)->format('d M Y, H:i') }} (Riyadh time)</span></p>
            <p id="mt-done" class="fw-semibold text-success mt-3 mb-0 d-none">We're back! Reloading…</p>
        @endif
    </div>
</main>
@if ($until)
<script>
(function () {
    var card = document.getElementById('mt-card');
    var until = parseInt(card.getAttribute('data-until'), 10) * 1000;
    var nodes = {};
    document.querySelectorAll('[data-unit]').forEach(function (n) { nodes[n.getAttribute('data-unit')] = n; });
    function pad(n) { return n < 10 ? '0' + n : String(n); }
    function tick() {
        var left = Math.max(0, Math.floor((until - Date.now()) / 1000));
        nodes.days.textContent = Math.floor(left / 86400);
        nodes.hours.textContent = pad(Math.floor(left % 86400 / 3600));
        nodes.minutes.textContent = pad(Math.floor(left % 3600 / 60));
        nodes.seconds.textContent = pad(left % 60);
        if (left <= 0) {
            document.getElementById('mt-done').classList.remove('d-none');
            // maintenance ends on its own once the time passes; reload to enter the site (retry briefly if the clocks differ)
            setTimeout(function () { window.location.reload(); }, 2000);
            return;
        }
        setTimeout(tick, 250);
    }
    tick();
})();
</script>
@endif
</body>
</html>
