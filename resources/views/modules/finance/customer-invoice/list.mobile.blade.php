{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list.blade.php.
     The drawer / email partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'customer_invoice')
@section('extra-js', 'credit_note,collection')
@section('title', __('Customer Invoice'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/invoice/customer', __('Sales'), true], ['/invoice/supplier', __('Purchase'), false], ['/finance/expense', __('Expenses'), false]])
    @include('mobile.list', ['rowTitle' => __('Customer Invoice'), 'modalSize' => '3xl', 'title' => __('Customer Invoice'), 'url' => url('/invoice/customer/data/mobile'), 'icon' => 'bi-receipt', 'tone' => 'green', 'add' => __('New Invoice'), 'search' => __('Search invoice, customer, job'), 'tabs' => $tabs, 'newAttrs' => ['data-loader-id' => 'list'], 'more' => ['/transaction/collections', __('Collections'), __('Money in')]])
    @include('modules.common.linked-drawer')
    @include('modules.email.send-email')
    @include('modules.finance.customer-invoice.customer-invoice-view')
    @include('modules.workflows.customer-invoice')
@endsection
