@include('modules.common.doc-ui')
{{-- Customer debit note details (drawer): the shared credit / debit note layout --}}
@include('modules.finance._adjustment-note-overview', [
    'note' => $debitNote, 'p' => 'cdn', 'lines' => $debitNote->customerDebitNoteSubs,
    'party' => $debitNote->customer, 'partyType' => 'customer', 'invoiceType' => 'invoice',
    'printUrl' => url('adjustment/customer-debit-note/' . $debitNote->id . '/print'), 'printJs' => 'CUSTOMER_DEBIT_NOTE',
    'kind' => __('Customer Debit Note'), 'statusEnum' => \App\Enums\CustomerDebitNoteEnum::class, 'entrySource' => 'customer_debit_note',
    // the same words as the form's Reason list
    'reasonLabels' => \App\Http\Controllers\Finance\Adjustment\CustomerDebitNoteController::reasons(),
])
