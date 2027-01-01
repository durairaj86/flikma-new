{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list.blade.php.
     The drawer / email partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'enquiry')
@section('extra-js', 'customer,prospect')
@section('title', __('Enquiries'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/sales/enquiries', __('Enquiries'), true], ['/sales/quotations', __('Quotations'), false], ['/operation/jobs', __('Jobs'), false]])
    @include('mobile.list', ['rowTitle' => __('Enquiry'), 'modalSize' => 'xl', 'title' => __('Enquiries'), 'url' => url('/sales/enquiry/data/mobile'), 'icon' => 'bi-envelope-paper', 'tone' => 'blue', 'add' => __('New Enquiry'), 'search' => __('Search enquiry, customer, port'), 'tabs' => $tabs])
    @include('modules.common.linked-drawer')
    @include('modules.email.send-email')
    @include('modules.enquiry.enquiry-view')
    @include('modules.workflows.enquiry')
@endsection
