{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list.blade.php.
     The drawer / email partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'supplier_invoice')
@section('title', __('Supplier Invoice'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/invoice/customer', __('Sales'), false], ['/invoice/supplier', __('Purchase'), true], ['/finance/expense', __('Expenses'), false]])
    @include('mobile.list', ['rowTitle' => __('Supplier Invoice'), 'modalSize' => 'lg', 'title' => __('Supplier Invoice'), 'url' => url('/invoice/supplier/data/mobile'), 'icon' => 'bi-receipt-cutoff', 'tone' => 'red', 'add' => __('New Bill'), 'search' => __('Search bill, supplier, job'), 'tabs' => $tabs, 'newAttrs' => ['data-loader-id' => 'list'], 'more' => ['/invoice/supplier?scan=1', __('Scan Bill'), __('Read a bill with the camera')]])
    @include('modules.common.linked-drawer')
    @include('modules.email.send-email')
    @include('modules.finance.supplier-invoice.supplier-invoice-view')
    @include('modules.workflows.supplier-invoice')
@endsection
