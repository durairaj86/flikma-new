{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list.blade.php.
     The drawer / email partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'customer')
@section('title', __('Customers'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/customers', __('Customers'), true], ['/suppliers', __('Suppliers'), false]])
    @include('mobile.list', ['rowTitle' => __('Customer'), 'modalSize' => 'md', 'title' => __('Customers'), 'url' => url('/customer/data/mobile'), 'kind' => 'party', 'open' => ['drawer' => 'customerDrawer', 'overview' => url('/customer') . '/', 'edit' => 'customer/', 'full' => url('/customers') . '/'], 'add' => __('Add Customer'), 'search' => __('Search customer'), 'tabs' => $tabs])
    @include('modules.customer.customer-view')
    @include('modules.email.send-email')
@endsection
