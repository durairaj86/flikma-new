{{-- Bot guard fields for a public form (App\Support\BotGuard): @include('partials.bot-guard', ['form' => 'register']) inside the <form>. --}}
@error('bot_guard')
    <div class="alert alert-danger small py-2" role="alert">{{ $message }}</div>
@enderror
<div aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;">
    <label for="fk-{{ $form }}-{{ \App\Support\BotGuard::HONEYPOT }}">{{ __('Leave this field empty') }}</label>
    <input type="text" id="fk-{{ $form }}-{{ \App\Support\BotGuard::HONEYPOT }}" name="{{ \App\Support\BotGuard::HONEYPOT }}" value="" tabindex="-1" autocomplete="off">
</div>
<input type="hidden" name="{{ \App\Support\BotGuard::STAMP }}" value="{{ \App\Support\BotGuard::stamp($form) }}">
