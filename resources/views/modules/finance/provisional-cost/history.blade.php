{{-- Who created / changed / cancelled / replaced / deleted a provisional cost, and when (modal body). Needs: $pc, $activity, $history, $extra. --}}
<div class="modal-header">
    <h5 class="modal-title">{{ __('History') }} <small class="text-muted">{{ $pc->row_no }}</small></h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
</div>
<div class="modal-body pt-0">
    <div class="small text-muted mt-3">{{ $pc->job?->row_no }} · {{ $pc->supplier?->name_en }} · {{ number_format((float) $pc->amount, 2) }} {{ $pc->currency }}</div>
    @include('modules.common._activity-history', ['activity' => $activity, 'history' => $history, 'extra' => $extra])
</div>
