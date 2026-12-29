<?php

namespace App\Http\Controllers\Common;

use App\Http\Controllers\Controller;
use App\Services\Mail\EmailQueueService;
use App\Services\Mail\EmailSender;
use App\Services\Mail\EmailSignature;
use Illuminate\Http\Request;

/**
 * "Send Email" from a list row (customer, customer invoice, credit note, supplier invoice, proforma, job): the drawer is filled from
 * compose() (the customer's / supplier's email in To, a subject and message naming the document) and send() queues one email per
 * address, linked to the record. Every record is loaded through its company-scoped model, and the user needs view on its module.
 */
class DocumentEmailController extends Controller
{
    /** type => [model, module right, party relation ('' = the record is the party), label] */
    private const TYPES = [
        'customer' => [\App\Models\Customer\Customer::class, 'customers.list', '', 'Customer'],
        'customer_invoice' => [\App\Models\Finance\CustomerInvoice\CustomerInvoice::class, 'finances.customer-invoices', 'customer', 'Invoice'],
        'credit_note' => [\App\Models\Finance\Adjustment\CreditNote::class, 'finances.credit-notes', 'customer', 'Credit note'],
        'supplier_invoice' => [\App\Models\Finance\SupplierInvoice\SupplierInvoice::class, 'finances.supplier-invoices', 'supplier', 'Supplier invoice'],
        'proforma' => [\App\Models\Finance\ProformaInvoice\ProformaInvoice::class, 'finances.proforma', 'customer', 'Proforma invoice'],
        'job' => [\App\Models\Job\Job::class, 'operations.jobs', 'customer', 'Job'],
    ];

    private function record(string $type, $id): array
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        [$model, $right, $partyRel, $label] = self::TYPES[$type];
        abort_unless(userCan($right, 'view'), 403);
        $record = $model::findOrFail($id);
        $party = $partyRel === '' ? $record : $record->{$partyRel};

        return [$record, $party, $label];
    }

    public function compose(string $type, $id)
    {
        [$record, $party, $label] = $this->record($type, $id);
        $company = optional(authUserCompany())->name ?: config('app.name');
        $name = $party->name_en ?? $party->name ?? '';
        $no = $record->row_no ?? '';
        $money = isset($record->grand_total) ? trim(($record->currency ?? '') . ' ' . number_format((float) $record->grand_total, 2)) : '';

        $subject = $type === 'customer' ? __('Message from :company', ['company' => $company])
            : __(':doc :no from :company', ['doc' => __($label), 'no' => $no, 'company' => $company]);
        $lines = [__('Dear :name,', ['name' => $name ?: __('Sir / Madam')]), ''];
        $lines[] = match ($type) {
            'customer' => null,
            'customer_invoice' => __('Please find our invoice :no for :amount.', ['no' => $no, 'amount' => $money])
                . ($record->due_date ? ' ' . __('It is due on :date.', ['date' => \Carbon\Carbon::parse($record->getRawOriginal('due_date'))->format('d-m-Y')]) : ''),
            'credit_note' => __('Please find our credit note :no for :amount.', ['no' => $no, 'amount' => $money]),
            'supplier_invoice' => __('This is about your invoice :no (our reference :ref).', ['no' => $record->invoice_number ?: $no, 'ref' => $no]),
            'proforma' => __('Please find our proforma invoice :no for :amount.', ['no' => $no, 'amount' => $money]),
            'job' => __('This is about job :no.', ['no' => $no]),
        };
        $lines = array_filter($lines, fn ($l) => $l !== null);
        $lines[] = '';
        $lines[] = __('Best regards,');

        return response()->json([
            'to' => (string) ($party->email ?? ''),
            'subject' => $subject,
            'body' => implode("\n", $lines),
            'party' => $name,
        ]);
    }

    public function send(Request $request, string $type, $id)
    {
        [$record] = $this->record($type, $id);
        $request->validate([
            'to' => ['required', 'string', 'max:1000'],
            'cc' => ['nullable', 'string', 'max:1000'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'attachment.*' => ['nullable', 'file', 'max:10240'],
        ], [], ['to' => __('To'), 'subject' => __('Subject'), 'body' => __('Message')]);

        $split = fn ($v) => collect(preg_split('/[,;\s]+/', (string) $v, -1, PREG_SPLIT_NO_EMPTY))->map(fn ($a) => strtolower(trim($a)))->unique()->values();
        $to = $split($request->input('to'));
        $cc = $split($request->input('cc'));
        foreach ($to->concat($cc) as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                return response()->json(['message' => __(':a is not a valid email address.', ['a' => $address]), 'errors' => ['to' => [__('Enter valid email addresses.')]]], 422);
            }
        }
        if ($to->count() > 30) {
            return response()->json(['message' => __('Send to at most 30 addresses at a time.')], 422);
        }

        $attachments = [];
        foreach ((array) $request->file('attachment') as $file) {
            $path = $file->store('email-attachments', 'public');
            $attachments[] = ['path' => storage_path('app/public/' . $path), 'name' => $file->getClientOriginalName(), 'mime' => $file->getClientMimeType()];
        }
        $data = ['body' => $request->input('body'), 'signature' => EmailSignature::forRequest($request)];
        $queue = app(EmailQueueService::class);
        foreach ($to as $address) {
            $queue->enqueue($address, $request->input('subject'), 'emails.generic', $data, [
                'type' => 'document-email', 'related_type' => $type, 'related_id' => $record->id,
                'cc' => $cc->isNotEmpty() ? $cc->implode(',') : null, 'attachments' => $attachments,
            ] + EmailSender::forRequest($request));
        }

        return response()->json(['status' => 'success', 'message' => trans_choice('{1} Email has been queued for sending.|[2,*] :n emails have been queued for sending.', $to->count(), ['n' => $to->count()])]);
    }
}
