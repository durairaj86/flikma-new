<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $code }} - {{ config('app.name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
</head>
@php
    // A signed-in user can report the error straight from here (partials/support-ticket). Never let that break the error page itself.
    try { $ticketUser = auth()->check(); } catch (\Throwable $e) { $ticketUser = false; }
@endphp
<body class="bg-light">
<main class="container min-vh-100 d-flex align-items-center justify-content-center py-5">
    <div class="card border-0 shadow-sm rounded-4 text-center p-4 p-md-5" style="max-width:520px">
        <div class="mb-3 text-{{ $tone ?? 'secondary' }} display-4"><i class="bi bi-{{ $icon }}"></i></div>
        <div class="text-secondary fw-semibold mb-1">{{ $code }}</div>
        <h1 class="h3 fw-bold mb-2">{{ $title }}</h1>
        <p class="text-secondary mb-4">{{ $text }}</p>
        <div class="d-flex gap-2 justify-content-center">
            <a href="javascript:history.back()" class="btn btn-outline-secondary">{{ __('Go back') }}</a>
            <a href="{{ url('/dashboard') }}" class="btn btn-primary" autofocus>{{ __('Go to dashboard') }}</a>
        </div>
        @if($ticketUser)
            <button type="button" data-support-ticket class="btn btn-link btn-sm mt-3 text-decoration-none">
                <i class="bi bi-ticket-perforated"></i> {{ __('Raise a ticket') }}
            </button>
        @endif
    </div>
</main>
@if($ticketUser)
    @include('partials.support-ticket', ['ticketErrorPage' => $code . ' ' . $title])
    <script src="{{ asset('js/support-ticket.js') }}?v={{ appVersion() }}"></script>
@endif
</body>
</html>
