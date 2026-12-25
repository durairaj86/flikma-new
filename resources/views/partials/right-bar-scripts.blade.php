{{-- Right bar tools, included in <head> of both app layouts (layouts/app and components/layouts/app) right after includes.js:
     support-ticket.js notes page errors from here on (wraps jQuery / toastr / Swal loaded above; drawer is partials/support-ticket),
     screen-lock.js is the lock icon / Alt+L (App\Http\Middleware\ScreenLock). --}}
@auth
    <meta name="screen-lock-url" content="{{ route('screen-lock.lock') }}">
    <meta name="screen-lock-status" content="{{ route('screen-lock.status') }}">
    <meta name="screen-lock-failed" content="{{ __('Could not lock the screen.') }}">
    @if(session('screen_unlocked'))<meta name="screen-unlocked" content="1">@endif
    <script src="{{ asset('js/support-ticket.js') }}?v={{ appVersion() }}"></script>
    <script src="{{ asset('js/screen-lock.js') }}?v={{ appVersion() }}"></script>
@endauth
