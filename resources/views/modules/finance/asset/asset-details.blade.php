{{-- Shared by the overview drawer and the print page. --}}
<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <div class="fw-bold text-uppercase title">{{ __('Asset') }}</div>
        <div class="small text-muted">#{{ $asset->row_no ?? $asset->id }}</div>
    </div>
    <div class="text-end">
        <div><strong>{{ $asset->name_en }}</strong>@if($asset->name_ar) <span class="text-muted">· {{ $asset->name_ar }}</span>@endif</div>
        @if($asset->category)<small class="text-muted">{{ $asset->category->name_en }}</small>@endif
        <div><span class="badge bg-{{ $asset->isDisposed() ? 'danger' : 'secondary' }}">{{ \App\Enums\AssetStatusEnum::tryFrom((int) $asset->status)?->label() }}</span></div>
    </div>
</div>

<div class="row mb-3">
    <div class="col-6">
        <table class="table table-borderless small">
            <tr><td class="fw-semibold">{{ __('Acquisition Date') }}</td><td>{{ showDate($asset->acquisition_date) }}</td></tr>
            <tr><td class="fw-semibold">{{ __('Depreciation Start') }}</td><td>{{ showDate($asset->depreciation_start_date) }}</td></tr>
            <tr><td class="fw-semibold">{{ __('Useful Life (Months)') }}</td><td>{{ $asset->useful_life_months }}</td></tr>
            @if($asset->serial_no)<tr><td class="fw-semibold">{{ __('Serial No') }}</td><td>{{ $asset->serial_no }}</td></tr>@endif
            @if($asset->location)<tr><td class="fw-semibold">{{ __('Location') }}</td><td>{{ $asset->location }}</td></tr>@endif
            @if($asset->isDisposed())
                <tr><td class="fw-semibold">{{ __('Disposed on') }}</td><td>{{ showDate($asset->disposed_at) }}</td></tr>
                <tr><td class="fw-semibold">{{ __('Amount received') }}</td><td>{{ number_format($asset->disposal_amount, 2) }}</td></tr>
            @endif
        </table>
    </div>
    <div class="col-6">
        <table class="table table-borderless small">
            <tr><td class="fw-semibold">{{ __('Cost') }}</td><td class="text-end">{{ number_format($asset->cost, 2) }}</td></tr>
            <tr><td class="fw-semibold">{{ __('Residual') }}</td><td class="text-end">{{ number_format($asset->residual_value, 2) }}</td></tr>
            <tr><td class="fw-semibold">{{ __('Monthly depreciation') }}</td><td class="text-end">{{ number_format($asset->monthlyDepreciation(), 2) }}</td></tr>
            <tr><td class="fw-semibold">{{ __('Accumulated') }}</td><td class="text-end">{{ number_format($asset->accumulated(), 2) }}</td></tr>
            <tr><td class="fw-semibold">{{ __('Book Value') }}</td><td class="text-end">{{ number_format($asset->isDisposed() ? 0 : max(0, $asset->bookValue()), 2) }}</td></tr>
        </table>
    </div>
</div>

<div class="section mt-3">
    <h6 class="fw-semibold border-bottom pb-1 mb-3">{{ __('Depreciation posted') }}</h6>
    <table class="table table-bordered align-middle small">
        <thead class="bg-light">
        <tr><th>#</th><th>{{ __('Period') }}</th><th class="text-end">{{ __('Amount') }}</th><th class="text-end">{{ __('Accumulated') }}</th><th class="text-end">{{ __('Book Value') }}</th></tr>
        </thead>
        <tbody>
        @forelse($asset->depreciations as $i => $d)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ \Carbon\Carbon::parse($d->period . '-01')->translatedFormat('M Y') }}</td>
                <td class="text-end">{{ number_format($d->amount, 2) }}</td>
                <td class="text-end">{{ number_format($d->accumulated, 2) }}</td>
                <td class="text-end">{{ number_format($d->book_value, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted">{{ __('No depreciation posted yet. Use Run Depreciation.') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

@if(count($schedule))
    <div class="section mt-3">
        <h6 class="fw-semibold border-bottom pb-1 mb-3">{{ __('Still to come') }} <span class="text-muted fw-normal small">({{ count($schedule) }} {{ __('months') }})</span></h6>
        <table class="table table-bordered align-middle small">
            <thead class="bg-light"><tr><th>{{ __('Period') }}</th><th class="text-end">{{ __('Amount') }}</th><th class="text-end">{{ __('Book Value') }}</th></tr></thead>
            <tbody>
            @foreach(array_slice($schedule, 0, 12) as $row)
                <tr><td>{{ $row['period'] }}</td><td class="text-end">{{ number_format($row['amount'], 2) }}</td><td class="text-end">{{ number_format($row['book'], 2) }}</td></tr>
            @endforeach
            @if(count($schedule) > 12)
                <tr><td colspan="3" class="text-center text-muted">… {{ __('until') }} {{ end($schedule)['period'] }}</td></tr>
            @endif
            </tbody>
        </table>
    </div>
@endif

@if($entries->isNotEmpty())
    <div class="section mt-3">
        <h6 class="fw-semibold border-bottom pb-1 mb-3">{{ __('Ledger entries') }}</h6>
        <table class="table table-bordered align-middle small">
            <thead class="bg-light"><tr><th>{{ __('Voucher') }}</th><th>{{ __('Date') }}</th><th>{{ __('Narration') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
            <tbody>
            @foreach($entries as $e)
                <tr><td>{{ $e->voucher_no }}</td><td>{{ showDate($e->reference_date) }}</td><td>{{ $e->narration }}</td><td class="text-end">{{ number_format($e->total_debit, 2) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
