{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list.blade.php.
     The drawer / email partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'payment')
@section('title', __('Payments'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/transaction/collections', __('Collections'), false], ['/transaction/payments', __('Payments'), true]])
    @include('mobile.list', ['rowTitle' => __('Payment'), 'modalSize' => 'md', 'title' => __('Payments'), 'url' => url('/transaction/payments/data/mobile'), 'icon' => 'bi-arrow-up-right', 'tone' => 'red', 'add' => __('New Payment'), 'search' => __('Search payment, supplier, reference'), 'tabs' => $tabs])
    @include('modules.common.linked-drawer')
    @include('modules.transaction.payment.payment-view')
@endsection
