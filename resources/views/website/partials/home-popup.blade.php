{{-- Homepage popup (Admin → Settings → Homepage popup). Once per browser session; closed = stays closed. --}}
@php
    $popup = \App\Models\Admin\Setting::homePopup();
    $chatOn = $popup['show_chat'] && in_array(\App\Models\Admin\Setting::websiteChat()['provider'], \App\Models\Admin\Setting::CRISP_PROVIDERS, true);
@endphp
@if($popup['enabled'])
    <div class="hp-overlay" id="homePopup" hidden role="dialog" aria-modal="true" aria-labelledby="hpTitle">
        <div class="hp-card">
            <button type="button" class="hp-x" data-hp-close aria-label="Close"><i class="bi bi-x-lg"></i></button>
            <div class="hp-icon"><i class="bi bi-stars"></i></div>
            @if($popup['badge'])<span class="hp-badge">{{ $popup['badge'] }}</span>@endif
            <h3 class="hp-title" id="hpTitle">{{ $popup['title'] }}</h3>
            <p class="hp-msg">{{ $popup['message'] }}</p>
            @if($chatOn && $popup['chat_label'])
                <button type="button" class="hp-btn hp-btn-chat" data-hp-chat><i class="bi bi-chat-dots-fill"></i> {{ $popup['chat_label'] }}</button>
            @endif
            @if($popup['cta_label'] && $popup['cta_url'])
                <a href="{{ $popup['cta_url'] }}" class="hp-btn hp-btn-main" data-hp-close>{{ $popup['cta_label'] }} <i class="bi bi-arrow-right"></i></a>
            @endif
        </div>
    </div>
    <style>
        .hp-overlay { position: fixed; inset: 0; z-index: 99990; background: rgba(10,15,30,.55); display: flex; align-items: center; justify-content: center; padding: 16px; animation: hpFade .2s ease; }
        .hp-overlay[hidden] { display: none; }
        .hp-card { position: relative; width: 420px; max-width: 100%; background: linear-gradient(160deg, #ecfdf5 0%, #fff 55%); border-radius: 20px; padding: 32px 28px 26px; text-align: center; box-shadow: 0 30px 80px rgba(10,15,30,.35); animation: hpUp .25s ease; }
        .hp-x { position: absolute; top: 12px; right: 12px; width: 34px; height: 34px; border-radius: 50%; border: 0; background: rgba(10,15,30,.06); color: #4a5578; cursor: pointer; }
        .hp-x:hover { background: rgba(10,15,30,.12); }
        .hp-icon { width: 56px; height: 56px; margin: 0 auto 12px; border-radius: 16px; background: #00c97b; color: #fff; font-size: 1.6rem; display: flex; align-items: center; justify-content: center; box-shadow: 0 10px 24px rgba(0,201,123,.35); }
        .hp-badge { display: inline-block; font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #047857; background: #d1fae5; border-radius: 999px; padding: 4px 12px; }
        .hp-title { font-weight: 800; font-size: 1.4rem; color: #0a0f1e; margin: 12px 0 8px; line-height: 1.3; }
        .hp-msg { font-size: .95rem; color: #4a5578; line-height: 1.6; margin-bottom: 18px; }
        .hp-btn { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; border-radius: 12px; padding: 12px; font-weight: 700; font-size: .95rem; text-decoration: none; cursor: pointer; margin-top: 10px; transition: transform .12s; }
        .hp-btn:hover { transform: translateY(-1px); }
        .hp-btn-main { background: #fff; color: #00a863; border: 1.5px solid #00c97b; }
        .hp-btn-main:hover { color: #00a863; background: #f0fdf7; }
        /* the chat button is the highlight: solid blue, bigger, soft pulsing glow */
        .hp-btn-chat { background: linear-gradient(135deg, #1972f5 0%, #4f46e5 100%); color: #fff; border: 0; padding: 14px; font-size: 1rem; box-shadow: 0 10px 26px rgba(25,114,245,.4); animation: hpPulse 2.2s ease-in-out infinite; }
        .hp-btn-chat i { font-size: 1.15rem; }
        .hp-btn-chat:hover { box-shadow: 0 12px 30px rgba(25,114,245,.55); }
        @keyframes hpPulse { 0%, 100% { box-shadow: 0 10px 26px rgba(25,114,245,.4), 0 0 0 0 rgba(25,114,245,.45); } 50% { box-shadow: 0 10px 26px rgba(25,114,245,.4), 0 0 0 9px rgba(25,114,245,0); } }
        @media (prefers-reduced-motion: reduce) { .hp-btn-chat { animation: none; } }
        @keyframes hpFade { from { opacity: 0; } to { opacity: 1; } }
        @keyframes hpUp { from { transform: translateY(16px); opacity: 0; } to { transform: none; opacity: 1; } }
    </style>
    <script>
        (function () {
            var KEY = 'ff_home_popup_seen', box = document.getElementById('homePopup');
            try { if (sessionStorage.getItem(KEY)) return; } catch (e) {}
            var close = function () { box.hidden = true; try { sessionStorage.setItem(KEY, '1'); } catch (e) {} };
            setTimeout(function () { box.hidden = false; }, {{ max(0, $popup['delay']) }} * 1000);
            box.querySelectorAll('[data-hp-close]').forEach(function (el) { el.addEventListener('click', close); });
            box.addEventListener('click', function (e) { if (e.target === box) close(); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && ! box.hidden) close(); });
            var chat = box.querySelector('[data-hp-chat]');
            if (chat) chat.addEventListener('click', function () {
                close();
                if (window.ffOpenChat) window.ffOpenChat();
            });
        })();
    </script>
@endif
