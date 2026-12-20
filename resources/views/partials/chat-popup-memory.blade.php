{{-- Collect.chat shows its "Welcome…" bubble on every page load. Once a visitor closes it, keep it closed on every other
     page until the browser session ends (the chat launcher itself stays, so they can still open the chat). --}}
<script>
(function () {
    var KEY = 'ff_chat_popup_closed';
    try {
        if (sessionStorage.getItem(KEY)) {
            document.head.insertAdjacentHTML('beforeend', '<style>#chat-bot-message-container{display:none!important}</style>');
        }
    } catch (e) { /* storage blocked: the bubble just behaves as before */ }
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('#chat-bot-message-close, #chat-bot-launcher-close')) {
            try { sessionStorage.setItem(KEY, '1'); } catch (x) { /* ignore */ }
        }
    }, true);
})();
</script>
