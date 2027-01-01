{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list-basic.blade.php.
     The drawer / email partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'quotation')
@section('title', __('Quotations'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/sales/enquiries', __('Enquiries'), false], ['/sales/quotations', __('Quotations'), true], ['/operation/jobs', __('Jobs'), false]])
    @include('mobile.list', ['rowTitle' => __('Quotation'), 'modalSize' => 'xl', 'title' => __('Quotations'), 'url' => url('/sales/quotation/data/mobile'), 'icon' => 'bi-chat-left-quote', 'tone' => 'indigo', 'add' => __('New Quotation'), 'search' => __('Search quotation, customer, port'), 'tabs' => $tabs])
    @include('modules.common.linked-drawer')
    @include('modules.email.send-email')
    @include('modules.quotation.quotation-view')
    @include('modules.workflows.quotation')
@endsection
