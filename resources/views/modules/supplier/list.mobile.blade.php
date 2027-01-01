{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list.blade.php.
     The drawer / email partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'supplier')
@section('title', __('Suppliers'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/customers', __('Customers'), false], ['/suppliers', __('Suppliers'), true]])
    @include('mobile.list', ['rowTitle' => __('Supplier'), 'modalSize' => 'md', 'title' => __('Suppliers'), 'url' => url('/supplier/data/mobile'), 'kind' => 'party', 'open' => ['drawer' => 'supplierDrawer', 'overview' => url('/supplier') . '/', 'edit' => 'supplier/', 'full' => url('/suppliers') . '/'], 'add' => __('Add Supplier'), 'search' => __('Search supplier'), 'tabs' => $tabs])
    @include('modules.supplier.supplier-view')
@endsection
