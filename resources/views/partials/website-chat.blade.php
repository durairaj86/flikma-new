{{-- Live-chat widget for the public website and docs. Admin → Settings → Website chat picks the provider. --}}
@php
    $chat = \App\Models\Admin\Setting::websiteChat();
@endphp
@if($chat['provider'] === 'collectchat' && $chat['collectchat_id'])
    @include('partials.chat-popup-memory')
    <!-- Collect.chat live chat widget -->
    <script>(function(w, d) { w.CollectId = @json($chat['collectchat_id']); var h = d.head || d.getElementsByTagName("head")[0]; var s = d.createElement("script"); s.setAttribute("type", "text/javascript"); s.async=true; s.setAttribute("src", "https://collectcdn.com/launcher.js"); h.appendChild(s); })(window, document);</script>
@elseif($chat['provider'] === 'crisp' && $chat['crisp_website_id'])
    {{-- Guests have no account data, so ask name and email before Crisp opens. Until then Crisp's own
         bubble stays hidden behind ours; the details go to Crisp (shown on the conversation) and are kept as
         an enquiry. Returning visitors (localStorage) go straight to Crisp. --}}
    <div class="ffc" id="ffChat">
        <form class="ffc-card" id="ffChatForm" hidden novalidate>
            <div class="ffc-head">
                <div>
                    <div class="ffc-title">Chat with Flikma</div>
                    <div class="ffc-sub">To start a live chat we need your name and email — so our team can reply even if you leave.</div>
                </div>
                <button type="button" class="ffc-x" data-ffc-close aria-label="Close"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="ffc-body">
                <label class="ffc-lbl" for="ffcName">Name</label>
                <input class="ffc-in" id="ffcName" name="name" autocomplete="name" maxlength="255" required>
                <label class="ffc-lbl" for="ffcEmail">Email</label>
                <input class="ffc-in" id="ffcEmail" name="email" type="email" autocomplete="email" maxlength="255" required>
                <div class="ffc-err" data-ffc-err hidden></div>
                <button type="submit" class="ffc-go"><i class="bi bi-chat-dots-fill"></i> Start chat</button>
            </div>
        </form>
        <button type="button" class="ffc-btn" id="ffChatBtn" aria-label="Chat with us" hidden><i class="bi bi-chat-dots-fill"></i></button>
    </div>
    <style>
        .ffc { position: fixed; right: 20px; bottom: 20px; z-index: 99999; font-family: inherit; }
        .ffc-btn { width: 58px; height: 58px; border-radius: 50%; border: 0; background: #1972f5; color: #fff; font-size: 1.5rem; box-shadow: 0 8px 24px rgba(25,114,245,.35); cursor: pointer; display: flex; align-items: center; justify-content: center; transition: transform .15s; }
        .ffc-btn:hover { transform: scale(1.06); }
        .ffc-btn[hidden], .ffc-card[hidden] { display: none; }
        .ffc-card { position: absolute; right: 0; bottom: 72px; width: 330px; max-width: calc(100vw - 32px); background: #fff; border-radius: 16px; box-shadow: 0 18px 50px rgba(15,23,42,.22); overflow: hidden; }
        .ffc-head { background: #1972f5; color: #fff; padding: 16px 18px; display: flex; gap: 10px; align-items: flex-start; }
        .ffc-title { font-weight: 700; font-size: 1rem; }
        .ffc-sub { font-size: .8rem; opacity: .85; margin-top: 2px; line-height: 1.4; }
        .ffc-x { margin-left: auto; background: transparent; border: 0; color: #fff; opacity: .8; cursor: pointer; font-size: .9rem; padding: 2px; }
        .ffc-body { padding: 14px 18px 18px; }
        .ffc-lbl { display: block; font-size: .75rem; font-weight: 600; color: #4b5563; margin: 8px 0 4px; }
        .ffc-in { width: 100%; border: 1.5px solid #e5e7eb; border-radius: 10px; padding: 9px 12px; font-size: .9rem; outline: none; }
        .ffc-in:focus { border-color: #1972f5; box-shadow: 0 0 0 3px rgba(25,114,245,.12); }
        .ffc-err { color: #dc2626; font-size: .8rem; margin-top: 8px; }
        .ffc-go { width: 100%; margin-top: 14px; border: 0; border-radius: 10px; background: #1972f5; color: #fff; font-weight: 600; padding: 11px; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; }
        .ffc-go:disabled { opacity: .6; }
        @media (max-width: 480px) { .ffc { right: 14px; bottom: 14px; } }
    </style>
    <script>
        (function () {
            var KEY = 'ff_chat_visitor';
            var visitor = null;
            try { visitor = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { visitor = null; }

            window.$crisp = [];
            window.CRISP_WEBSITE_ID = @json($chat['crisp_website_id']);
            var identify = function (v) {
                window.$crisp.push(['set', 'user:nickname', [v.name]]);
                window.$crisp.push(['set', 'user:email', [v.email]]);
                if (v.phone) window.$crisp.push(['set', 'user:phone', [v.phone]]);   // older saved visitors may have one
            };
            if (visitor && visitor.email) {
                identify(visitor);                       // known visitor: Crisp's own bubble as usual
            } else {
                window.$crisp.push(['do', 'chat:hide']); // unknown: our button + form first
            }
            (function () { var d = document, s = d.createElement('script'); s.src = 'https://client.crisp.chat/l.js'; s.async = 1; d.getElementsByTagName('head')[0].appendChild(s); })();

            // used by "Chat with us" buttons (e.g. the homepage popup): known visitors get Crisp with a "Hi",
            // new visitors get the details form first (its first message already says hi)
            window.ffOpenChat = function () {
                if (visitor && visitor.email) {
                    window.$crisp.push(['do', 'chat:show']);
                    window.$crisp.push(['do', 'chat:open']);
                    window.$crisp.push(['do', 'message:send', ['text', 'Hi']]);
                    return;
                }
                var f = document.getElementById('ffChatForm');
                if (f) { f.hidden = false; document.getElementById('ffcName').focus(); }
            };
            if (visitor && visitor.email) return;

            var btn = document.getElementById('ffChatBtn'), form = document.getElementById('ffChatForm');
            var err = form.querySelector('[data-ffc-err]'), go = form.querySelector('.ffc-go');
            btn.hidden = false;
            var toggle = function (open) { form.hidden = ! open; if (open) document.getElementById('ffcName').focus(); };
            btn.addEventListener('click', function () { toggle(form.hidden); });
            form.querySelector('[data-ffc-close]').addEventListener('click', function () { toggle(false); });

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var v = { name: document.getElementById('ffcName').value.trim(), email: document.getElementById('ffcEmail').value.trim() };
                var problem = ! v.name ? 'Please enter your name.'
                    : ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email) ? 'Please enter a valid email.' : '';
                err.hidden = ! problem; err.textContent = problem;
                if (problem) return;

                go.disabled = true;
                fetch(@json(route('website.chat.lead')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                    body: JSON.stringify(Object.assign({ page: location.pathname }, v))
                }).catch(function () {}).finally(function () {
                    // open the chat even if saving the lead failed — the details still reach Crisp
                    try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (x) {}
                    visitor = v;
                    identify(v);
                    document.getElementById('ffChat').remove();
                    window.$crisp.push(['set', 'session:data', [[['page', location.pathname]]]]);
                    window.$crisp.push(['do', 'chat:show']);
                    window.$crisp.push(['do', 'chat:open']);
                    // first message carries the details, so support sees who it is and just continues the chat
                    window.$crisp.push(['do', 'message:send', ['text',
                        'Hi, I would like to chat with Flikma.\n\n'
                        + 'Name: ' + v.name + '\n'
                        + 'Email: ' + v.email + '\n'
                        + 'Page: ' + location.pathname]]);
                });
            });
        })();
    </script>
@elseif($chat['provider'] === 'crisp_direct' && $chat['crisp_website_id'])
    {{-- Crisp straight away: no details form. Crisp's own bubble shows, and when someone from the team writes to the visitor
         the chat window opens by itself so they notice the reply (even if they closed it, or come back to the page later). --}}
    <script>
        window.$crisp = [];
        window.CRISP_WEBSITE_ID = @json($chat['crisp_website_id']);
        (function () { var d = document, s = d.createElement('script'); s.src = 'https://client.crisp.chat/l.js'; s.async = 1; d.getElementsByTagName('head')[0].appendChild(s); })();

        window.ffCrispOpen = function () {
            window.$crisp.push(['do', 'chat:show']);
            window.$crisp.push(['do', 'chat:open']);
        };
        // a message arrived from the team (a message the visitor wrote is "message:sent", so it never triggers this)
        window.$crisp.push(['on', 'message:received', function (message) {
            if (message && message.from === 'user') { return; }
            if (window.$crisp.is && window.$crisp.is('chat:opened')) { return; }
            window.ffCrispOpen();
        }]);
        // the visitor left, we replied, and they came back to the site: open it if something is waiting for them
        window.$crisp.push(['on', 'session:loaded', function () {
            if ((window.$crisp.get('chat:unread:count') || 0) > 0) { window.ffCrispOpen(); }
        }]);
        // the home page popup's "Chat with our customer executive" button
        window.ffOpenChat = function () {
            window.ffCrispOpen();
            window.$crisp.push(['do', 'message:send', ['text', 'Hi']]);
        };
    </script>
@endif
