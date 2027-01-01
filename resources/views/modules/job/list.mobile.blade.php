{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list.blade.php.
     The drawer / email partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'job')
@section('extra-js', 'customer')
@section('title', __('Jobs'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/sales/enquiries', __('Enquiries'), false], ['/sales/quotations', __('Quotations'), false], ['/operation/jobs', __('Jobs'), true]])
    @include('mobile.list', ['rowTitle' => __('Job'), 'modalSize' => 'xl', 'title' => __('Jobs'), 'url' => url('/operation/job/data/mobile'), 'icon' => 'bi-briefcase', 'tone' => 'amber', 'add' => __('New Job'), 'search' => __('Search job, customer, B/L, container'), 'tabs' => $tabs])
    @include('modules.common.linked-drawer')
    @include('modules.email.send-email')
    @include('modules.job.job-view')
    @include('modules.workflows.job')
@endsection
