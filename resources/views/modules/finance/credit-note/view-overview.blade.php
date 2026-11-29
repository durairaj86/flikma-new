{{-- Credit note details (drawer): the shared credit / debit note layout --}}
@include('modules.finance._adjustment-note-overview', [
    'note' => $creditNote, 'p' => 'cn', 'lines' => $creditNote->creditNoteSubs,
    'party' => $creditNote->customer, 'partyType' => 'customer', 'invoiceType' => 'invoice',
    'printUrl' => url('adjustment/credit-note/' . $creditNote->id . '/print'), 'printJs' => 'CREDIT_NOTE',
    'kind' => __('Credit Note'), 'statusEnum' => \App\Enums\CreditNoteEnum::class, 'entrySource' => 'credit_note',
    'typeLabel' => $creditNote->credit_note_type ? __(\Illuminate\Support\Str::headline($creditNote->credit_note_type)) : null,
    // the same words as the form's Reason list
    'reasonLabels' => ['rate_correction' => __('Rate Correction'), 'service_cancellation' => __('Service Cancellation'), 'double_entry' => __('Duplicate Billing'),
        'job_change' => __('Job Change Adjustment'), 'manual_adjustment' => __('Manual Adjustment')],
])
