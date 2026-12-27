@php
    $isAr = app()->getLocale() === 'ar';
    $initials = collect(preg_split('/\s+/', trim((string) $user->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isAr ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('Locked') }} | Flikma</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('img/logos/Flikma_logo.svg') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <style>
        :root { --accent: #6d5dfc; --accent-2: #22d3ee; --ink: #0b1020; }
        * { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }
        body {
            font-family: 'Figtree', system-ui, -apple-system, "Segoe UI", sans-serif;
            color: #fff;
            background: radial-gradient(1200px 800px at 15% 10%, #1b1f4b 0%, transparent 60%),
                        radial-gradient(1000px 700px at 85% 90%, #0b3b4f 0%, transparent 60%),
                        linear-gradient(160deg, #070b1a 0%, #0e1430 55%, #071a26 100%);
            overflow: hidden;
        }

        /* ---- moving light ---- */
        .aurora { position: fixed; inset: -20%; pointer-events: none; filter: blur(70px); opacity: .55; }
        .aurora span { position: absolute; width: 45vmax; height: 45vmax; border-radius: 50%; mix-blend-mode: screen; }
        .aurora span:nth-child(1) { background: #6d5dfc; top: 5%; left: 10%; animation: drift1 22s ease-in-out infinite alternate; }
        .aurora span:nth-child(2) { background: #22d3ee; bottom: 0; right: 5%; animation: drift2 26s ease-in-out infinite alternate; }
        .aurora span:nth-child(3) { background: #e879f9; top: 40%; left: 45%; width: 30vmax; height: 30vmax; opacity: .6; animation: drift3 30s ease-in-out infinite alternate; }
        @keyframes drift1 { to { transform: translate(18vw, 12vh) scale(1.15); } }
        @keyframes drift2 { to { transform: translate(-20vw, -14vh) scale(.9); } }
        @keyframes drift3 { to { transform: translate(-14vw, 10vh) scale(1.2); } }

        /* faint grid, like a map */
        .grid { position: fixed; inset: 0; pointer-events: none; opacity: .07;
            background-image: linear-gradient(#fff 1px, transparent 1px), linear-gradient(90deg, #fff 1px, transparent 1px);
            background-size: 56px 56px; mask-image: radial-gradient(circle at 50% 45%, #000 0%, transparent 70%); }

        /* logistics icons drifting across */
        .cargo { position: fixed; inset: 0; pointer-events: none; overflow: hidden; }
        .cargo i { position: absolute; left: -10vw; color: rgba(255,255,255,.10); animation: sail linear infinite; }
        .cargo i:nth-child(1) { top: 12%; font-size: 2.6rem; animation-duration: 48s; }
        .cargo i:nth-child(2) { top: 28%; font-size: 1.8rem; animation-duration: 34s; animation-delay: -12s; }
        .cargo i:nth-child(3) { top: 70%; font-size: 3rem; animation-duration: 60s; animation-delay: -30s; }
        .cargo i:nth-child(4) { top: 84%; font-size: 1.6rem; animation-duration: 40s; animation-delay: -5s; }
        .cargo i:nth-child(5) { top: 52%; font-size: 2rem; animation-duration: 54s; animation-delay: -40s; }
        .cargo i:nth-child(6) { top: 6%; font-size: 1.4rem; animation-duration: 30s; animation-delay: -20s; }
        @keyframes sail { from { transform: translateX(0); } to { transform: translateX(120vw); } }
        [dir="rtl"] .cargo i { left: auto; right: -10vw; animation-name: sail-rtl; }
        @keyframes sail-rtl { from { transform: translateX(0) scaleX(-1); } to { transform: translateX(-120vw) scaleX(-1); } }

        /* ---- layout ---- */
        .wrap { position: relative; z-index: 1; min-height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px 16px; }
        .top { position: fixed; top: 0; inset-inline: 0; display: flex; align-items: center; justify-content: space-between; padding: 18px 24px; z-index: 2; }
        .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; }
        .brand img { height: 34px; background: #fff; border-radius: 8px; padding: 3px 8px; }
        .lang a { color: rgba(255,255,255,.75); text-decoration: none; font-size: .85rem; padding: 6px 12px; border: 1px solid rgba(255,255,255,.18); border-radius: 999px; }
        .lang a:hover, .lang a:focus-visible { color: #fff; border-color: rgba(255,255,255,.5); outline: none; }

        .clock { text-align: center; margin-bottom: 78px; animation: rise .8s cubic-bezier(.2,.8,.2,1) both; }
        .clock .time { font-size: clamp(3.6rem, 10vw, 6.5rem); font-weight: 700; letter-spacing: -.02em; line-height: 1; font-variant-numeric: tabular-nums;
            background: linear-gradient(180deg, #fff 30%, rgba(255,255,255,.55)); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .clock .time .sep { animation: blink 1s steps(1) infinite; }
        .clock .date { margin-top: 8px; font-size: 1.05rem; color: rgba(255,255,255,.7); }
        @keyframes blink { 50% { opacity: .25; } }
        /* unread team chat, count only (like a phone's lock screen) */
        .chat-note { display: inline-flex; align-items: center; gap: 8px; margin-top: 14px; padding: 6px 14px 6px 10px; border-radius: 999px;
            background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.18); color: #fff; font-size: .9rem; font-weight: 600;
            backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); animation: rise .5s ease-out both; }
        .chat-note[hidden] { display: none; }
        .chat-note .ico { position: relative; width: 26px; height: 26px; border-radius: 50%; background: #25d366; display: grid; place-items: center; font-size: .85rem; }
        .chat-note .num { box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center; min-width: 22px; height: 22px; padding: 0 6px;
            border-radius: 6px; background: #ef4444; color: #fff; font-size: .75rem; font-weight: 700; line-height: 1; font-variant-numeric: tabular-nums; }

        .card {
            width: 100%; max-width: 400px; padding: 30px 28px 24px; border-radius: 22px; text-align: center;
            background: linear-gradient(160deg, rgba(255,255,255,.12), rgba(255,255,255,.04));
            border: 1px solid rgba(255,255,255,.16);
            box-shadow: 0 30px 80px rgba(0,0,0,.45), inset 0 1px 0 rgba(255,255,255,.15);
            backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
            animation: rise .9s .1s cubic-bezier(.2,.8,.2,1) both;
        }
        @keyframes rise { from { opacity: 0; transform: translateY(24px) scale(.98); } }

        .avatar { position: relative; width: 92px; height: 92px; margin: -76px auto 14px; }
        .avatar .ring { position: absolute; inset: -6px; border-radius: 50%; background: conic-gradient(from 0deg, var(--accent), var(--accent-2), #e879f9, var(--accent));
            animation: spin 6s linear infinite; }
        .avatar .ring::after { content: ''; position: absolute; inset: 3px; border-radius: 50%; background: #10152e; }
        .avatar .face { position: absolute; inset: 0; border-radius: 50%; overflow: hidden; display: flex; align-items: center; justify-content: center;
            font-size: 2rem; font-weight: 700; background: linear-gradient(135deg, #6d5dfc, #22d3ee); z-index: 1; }
        .avatar .face img { width: 100%; height: 100%; object-fit: cover; }
        .avatar .lock { position: absolute; bottom: -2px; inset-inline-end: -2px; z-index: 2; width: 30px; height: 30px; border-radius: 50%;
            background: #fff; color: var(--ink); display: flex; align-items: center; justify-content: center; font-size: .9rem; box-shadow: 0 4px 12px rgba(0,0,0,.35); }
        .avatar .lock i { animation: wiggle 3.5s ease-in-out infinite; display: inline-block; }
        @keyframes spin { to { transform: rotate(360deg); } }
        @keyframes wiggle { 0%, 88%, 100% { transform: rotate(0); } 92% { transform: rotate(-14deg); } 96% { transform: rotate(14deg); } }

        .name { font-size: 1.35rem; font-weight: 700; margin: 0; }
        .company { color: rgba(255,255,255,.65); font-size: .9rem; margin-top: 2px; }
        .hint { margin: 16px 0 18px; font-size: .88rem; color: rgba(255,255,255,.75); }

        .field { position: relative; display: flex; align-items: center; background: rgba(5,8,22,.55); border: 1px solid rgba(255,255,255,.18);
            border-radius: 14px; transition: border-color .2s, box-shadow .2s; }
        .field:focus-within { border-color: rgba(109,93,252,.9); box-shadow: 0 0 0 4px rgba(109,93,252,.25); }
        .field > i { padding-inline-start: 14px; color: rgba(255,255,255,.55); }
        .field input { flex: 1; min-width: 0; background: transparent; border: 0; outline: none; color: #fff; font: inherit; font-size: 1rem; padding: 14px 10px; letter-spacing: .04em; }
        .field input::placeholder { color: rgba(255,255,255,.4); letter-spacing: 0; }
        .field .eye { background: transparent; border: 0; color: rgba(255,255,255,.6); padding: 0 8px; cursor: pointer; font-size: 1.05rem; }
        .field .eye:hover, .field .eye:focus-visible { color: #fff; outline: none; }
        .field .go { margin: 5px; margin-inline-start: 0; width: 44px; height: 44px; border-radius: 11px; border: 0; cursor: pointer; color: #fff; font-size: 1.2rem;
            background: linear-gradient(135deg, #6d5dfc, #22d3ee); transition: transform .15s, filter .15s; flex-shrink: 0; }
        .field .go:hover, .field .go:focus-visible { transform: translateX(2px); filter: brightness(1.1); outline: none; }
        [dir="rtl"] .field .go i { display: inline-block; transform: scaleX(-1); }
        .field.is-error { border-color: #f87171; animation: shake .45s; }
        @keyframes shake { 20%, 60% { transform: translateX(-8px); } 40%, 80% { transform: translateX(8px); } }

        .msg { min-height: 1.3em; margin-top: 10px; font-size: .85rem; color: #fca5a5; }
        .caps { display: none; color: #fde68a; }
        .caps.on { display: block; }
        .alt { margin-top: 18px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,.1); font-size: .85rem; color: rgba(255,255,255,.6); }
        .alt button { background: none; border: 0; color: #a5b4fc; font: inherit; cursor: pointer; padding: 0; text-decoration: underline; text-underline-offset: 3px; }
        .alt button:hover, .alt button:focus-visible { color: #fff; outline: none; }
        .primary-btn { width: 100%; padding: 13px; border: 0; border-radius: 14px; color: #fff; font: inherit; font-weight: 600; cursor: pointer;
            background: linear-gradient(135deg, #6d5dfc, #22d3ee); }

        .since { position: fixed; bottom: 16px; inset-inline: 0; text-align: center; font-size: .78rem; color: rgba(255,255,255,.45); z-index: 2; }

        body.unlocking .card { animation: away .5s ease forwards; }
        @keyframes away { to { opacity: 0; transform: scale(.96) translateY(-10px); } }

        @media (max-height: 640px) { .clock .time { font-size: 3.2rem; } .clock { margin-bottom: 70px; } }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; transition: none !important; } }
    </style>
</head>
<body>
<div class="aurora" aria-hidden="true"><span></span><span></span><span></span></div>
<div class="grid" aria-hidden="true"></div>
<div class="cargo" aria-hidden="true">
    <i class="bi bi-airplane"></i><i class="bi bi-truck"></i><i class="bi bi-water"></i>
    <i class="bi bi-box-seam"></i><i class="bi bi-boxes"></i><i class="bi bi-airplane"></i>
</div>

<header class="top">
    <span class="brand"><img src="{{ asset('img/logos/Flikma_logo.svg') }}" alt="Flikma"></span>
    <span class="lang">
        <a href="{{ route('locale.switch', $isAr ? 'en' : 'ar') }}">{{ $isAr ? 'English' : 'العربية' }}</a>
    </span>
</header>

<main class="wrap">
    <div class="clock" aria-live="off">
        <div class="time" id="lockTime">--<span class="sep">:</span>--</div>
        <div class="date" id="lockDate">{{ now()->timezone(authUserCompany()?->timezone ?: config('app.timezone'))->translatedFormat('l, d F Y') }}</div>
        @if($chatUnread !== null)
            <div class="chat-note" id="lockChat" role="status" @if(!$chatUnread) hidden @endif>
                <span class="ico" aria-hidden="true"><i class="bi bi-chat-dots-fill"></i></span>
                <span class="num" id="lockChatNum">{{ $chatUnread > 99 ? '99+' : $chatUnread }}</span>
                <span id="lockChatText">{{ trans_choice('new message|new messages', $chatUnread) }}</span>
            </div>
        @endif
    </div>

    <section class="card" aria-labelledby="lockName">
        <div class="avatar">
            <span class="ring"></span>
            <span class="face">
                @if(!empty($user->photo_path))
                    <img src="{{ asset('storage/' . $user->photo_path) }}" alt="">
                @else
                    {{ $initials ?: '?' }}
                @endif
            </span>
            <span class="lock"><i class="bi bi-lock-fill"></i></span>
        </div>
        <h1 class="name" id="lockName">{{ $user->name }}</h1>
        @if($companyName)<div class="company">{{ $companyName }}</div>@endif

        @if($canUnlock)
            <p class="hint">{{ __('Flikma is locked. Enter your password to continue.') }}</p>
            <form method="POST" action="{{ route('screen-lock.unlock') }}" id="unlockForm" autocomplete="off">
                @csrf
                <input type="hidden" name="r" value="{{ $return }}">
                {{-- a username field lets password managers fill the right account --}}
                <input type="text" name="username" value="{{ $user->email }}" autocomplete="username" hidden>
                <div class="field @error('password') is-error @enderror" id="unlockField">
                    <i class="bi bi-key"></i>
                    <input type="password" name="password" id="unlockPassword" placeholder="{{ __('Password') }}" autocomplete="current-password"
                           aria-label="{{ __('Password') }}" required autofocus @error('password') aria-invalid="true" @enderror>
                    <button type="button" class="eye" id="unlockEye" aria-label="{{ __('Show password') }}" title="{{ __('Show password') }}"><i class="bi bi-eye"></i></button>
                    <button type="submit" class="go" aria-label="{{ __('Unlock') }}" title="{{ __('Unlock') }} (Enter)"><i class="bi bi-arrow-right"></i></button>
                </div>
                <div class="msg" role="alert">
                    @error('password'){{ $message }}@enderror
                    <span class="caps" id="capsWarn"><i class="bi bi-capslock"></i> {{ __('Caps Lock is on') }}</span>
                </div>
            </form>
        @else
            <p class="hint">{{ __('Flikma is locked. Please sign in again to continue.') }}</p>
        @endif

        <div class="alt">
            {{ __('Not you, or forgot the password?') }}
            <form method="POST" action="{{ route('logout') }}" style="display:inline">@csrf
                <button type="submit">{{ __('Sign in again') }}</button>
            </form>
        </div>
    </section>
</main>

@if($lockedAt)
    <div class="since" id="lockSince" data-since="{{ $lockedAt }}"></div>
@endif

<script>
(function () {
    'use strict';
    var isAr = {{ $isAr ? 'true' : 'false' }};
    var tz = @json(authUserCompany()?->timezone ?: config('app.timezone'));
    @php($lockStrings = ['lockedFor' => __('Locked :time ago'), 'justNow' => __('Locked just now')])
    var t = {!! json_encode($lockStrings, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!};

    // live clock in the company's time zone
    var timeEl = document.getElementById('lockTime'), dateEl = document.getElementById('lockDate');
    function tick() {
        var now = new Date(), parts;
        try {
            parts = new Intl.DateTimeFormat(isAr ? 'ar' : 'en-GB', {hour: '2-digit', minute: '2-digit', hour12: false, timeZone: tz, numberingSystem: 'latn'}).formatToParts(now);
        } catch (e) { parts = null; }
        var h = parts ? parts.find(function (p) { return p.type === 'hour'; }).value : String(now.getHours()).padStart(2, '0');
        var m = parts ? parts.find(function (p) { return p.type === 'minute'; }).value : String(now.getMinutes()).padStart(2, '0');
        timeEl.innerHTML = h + '<span class="sep">:</span>' + m;
        try {
            dateEl.textContent = new Intl.DateTimeFormat(isAr ? 'ar' : 'en-GB', {weekday: 'long', day: '2-digit', month: 'long', year: 'numeric', timeZone: tz}).format(now);
        } catch (e) { /* keep the server's date */ }
        var since = document.getElementById('lockSince');
        if (since) {
            var mins = Math.floor((Date.now() / 1000 - (+since.dataset.since)) / 60);
            since.textContent = mins < 1 ? t.justNow : t.lockedFor.replace(':time', mins < 60 ? mins + (isAr ? ' د' : ' min') : Math.floor(mins / 60) + (isAr ? ' س ' : ' h ') + (mins % 60) + (isAr ? ' د' : ' min'));
        }
    }
    tick();
    setInterval(tick, 1000);

    var pw = document.getElementById('unlockPassword');
    if (pw) {
        pw.focus();
        document.getElementById('unlockEye').addEventListener('click', function () {
            var show = pw.type === 'password';
            pw.type = show ? 'text' : 'password';
            this.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            pw.focus();
        });
        var caps = document.getElementById('capsWarn');
        pw.addEventListener('keyup', function (e) { if (e.getModifierState) caps.classList.toggle('on', e.getModifierState('CapsLock')); });
        document.getElementById('unlockField').addEventListener('animationend', function () { this.classList.remove('is-error'); });
        document.getElementById('unlockForm').addEventListener('submit', function () { document.body.classList.add('unlocking'); });
        // typing anywhere goes to the password box
        document.addEventListener('keydown', function (e) {
            if (document.activeElement !== pw && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) pw.focus();
        });
    }

    // unlocked in another tab: leave the lock screen here too; the same check refreshes the unread chat count
    var chatNote = document.getElementById('lockChat');
    function backIfUnlocked() {
        fetch(@json(route('screen-lock.status')), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d) return;
                if (!d.locked) return location.replace(@json($return));
                if (chatNote && typeof d.chat_unread === 'number') {
                    var n = d.chat_unread;
                    chatNote.hidden = n === 0;
                    document.getElementById('lockChatNum').textContent = n > 99 ? '99+' : n;
                    document.getElementById('lockChatText').textContent = d.chat_label || '';
                }
            })
            .catch(function () {});
    }
    setInterval(function () { if (!document.hidden) backIfUnlocked(); }, 30000);
    try {
        var ch = new BroadcastChannel('flikma-screen-lock');
        ch.onmessage = function (e) { if (e.data === 'unlock') location.replace(@json($return)); };
    } catch (e) { /* older browsers: the visibility check below covers it */ }
    window.addEventListener('storage', function (e) { if (e.key === 'flikma-screen-lock' && /^unlock/.test(e.newValue || '')) location.replace(@json($return)); });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) backIfUnlocked(); });
    // stop the browser's back button from showing the locked page from cache
    window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
})();
</script>
</body>
</html>
