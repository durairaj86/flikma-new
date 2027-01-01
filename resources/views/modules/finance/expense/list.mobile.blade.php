{{-- Phones / tablets (App\Support\MobileAwareViewFinder): the app-style card list; the desktop page is list.blade.php.
     The drawer partials are the desktop list's own, so the module script opens records and forms the same way. --}}
@extends('layouts.app-mobile')
@section('js', 'expense')
@section('extra-js', 'customer')
@section('title', __('Expenses'))
@section('hide-appbar', '1')
@section('content')
    @php($tabs = [['/invoice/customer', __('Sales'), false], ['/invoice/supplier', __('Purchase'), false], ['/finance/expense', __('Expenses'), true]])
    @include('mobile.list', ['rowTitle' => __('Expense'), 'modalSize' => 'lg', 'title' => __('Expenses'), 'url' => url('/finance/expense/data/mobile'), 'icon' => 'bi-cash-coin', 'tone' => 'amber', 'add' => __('New Expense'), 'search' => __('Search expense, supplier, reference'), 'tabs' => $tabs, 'more' => ['/finance/expense?scan=1', __('Scan Receipt'), __('Read a receipt with the camera')]])
    @include('modules.finance.expense.expense-view')
    @include('modules.common.linked-drawer', ['mainWidth' => 60, 'subWidth' => 35])
@endsection
