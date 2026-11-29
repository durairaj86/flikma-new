{{-- Debit note details (drawer): the shared credit / debit note layout --}}
@include('modules.finance._adjustment-note-overview', [
    'note' => $debitNote, 'p' => 'dn', 'lines' => $debitNote->debitNoteSubs,
    'party' => $debitNote->supplier, 'partyType' => 'supplier', 'invoiceType' => 'supplier_invoice',
    'printUrl' => url('adjustment/debit-note/' . $debitNote->id . '/print'), 'printJs' => 'DEBIT_NOTE',
    'kind' => __('Debit Note'), 'statusEnum' => \App\Enums\DebitNoteEnum::class, 'entrySource' => 'debit_note',
    // the same words as the form's Reason list
    'reasonLabels' => ['overcharge' => __('Overcharge / Rate Difference'), 'goods_returned' => __('Goods / Service Returned'),
        'service_not_provided' => __('Service Not Provided'), 'duplicate_billing' => __('Duplicate Billing'), 'manual_adjustment' => __('Manual Adjustment')],
])
