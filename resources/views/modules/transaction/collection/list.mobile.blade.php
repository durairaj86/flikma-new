{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list.blade.php.
     The drawer / email partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'collection')
@section('title', __('Collections'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/transaction/collections', __('Collections'), true], ['/transaction/payments', __('Payments'), false]])
    @include('mobile.list', ['rowTitle' => __('Collection'), 'modalSize' => 'xl', 'title' => __('Collections'), 'url' => url('/transaction/collections/data/mobile'), 'icon' => 'bi-arrow-down-left', 'tone' => 'green', 'add' => __('New Collection'), 'search' => __('Search receipt, customer, reference'), 'tabs' => $tabs])
    @include('modules.common.linked-drawer')
    @include('modules.transaction.collection.collection-view')
@endsection
