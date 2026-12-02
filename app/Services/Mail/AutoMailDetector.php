<?php

namespace App\Services\Mail;

use App\Enums\EnquiryEnum;
use App\Enums\SupplierInvoiceEnum;
use App\Models\Enquiry\Enquiry;
use App\Models\Finance\SupplierInvoice\SupplierInvoice;
use App\Models\Prospect\Prospect;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Reads a company's mailbox (Outlook, Gmail, Zoho or other IMAP) and turns new emails into draft records:
 *  - Read enquiries on: every new email becomes an enquiry in Pending (draft), marked "Auto generated enquiry".
 *  - Read supplier invoices on: an invoice email becomes a draft supplier invoice with its attachments.
 * Nothing is approved. Every message is remembered in mail_messages so it is handled only once.
 */
class AutoMailDetector
{
    public function __construct(private MailReaderFactory $readers)
    {
    }

    /** Run for every company that has Auto Mail Detect switched on (used by the scheduled command). */
    public function runAll(int $limit = 25): array
    {
        $summary = [];
        $companies = DB::table('companies')->whereNotNull('mail_settings')->pluck('id');

        foreach ($companies as $companyId) {
            $settings = MailSettings::all((int) $companyId);
            if (!MailSettings::isEnabled($settings)) {
                continue;
            }
            try {
                $summary[(int) $companyId] = $this->runForCompany((int) $companyId, $limit);
            } catch (\Throwable $e) {
                $summary[(int) $companyId] = ['error' => $e->getMessage()];
            }
        }

        return $summary;
    }

    /**
     * Read the unread mail of one company and create the drafts.
     *
     * @return array{messages:int,enquiries:int,supplier_invoices:int,ignored:int,errors:array,note:?string}
     */
    public function runForCompany(int $companyId, int $limit = 25, ?array $settings = null): array
    {
        $result = [
            'messages' => 0,
            'enquiries' => 0,
            'supplier_invoices' => 0,
            'ignored' => 0,
            'errors' => [],
            'note' => null,
        ];

        $settings ??= MailSettings::all($companyId);
        if (!MailSettings::isEnabled($settings)) {
            $result['note'] = __('Auto Mail Detect is switched off.');

            return $result;
        }
        if (!MailSettings::isConfigured($settings)) {
            $result['errors'][] = __('The mailbox is not configured yet. Fill the provider fields first.');
            MailSettings::rememberRun($companyId, $result);

            return $result;
        }

        $reader = $this->readers->for($settings);

        try {
            $messages = $reader->messages($settings, $limit);
        } catch (\Throwable $e) {
            $result['errors'][] = $e->getMessage();
            MailSettings::rememberRun($companyId, $result);

            return $result;
        }

        $userId = $this->runAsUserId($companyId);

        // One query for the whole batch instead of one per email.
        $keys = array_values(array_filter(array_map(fn ($message) => $this->messageKey($message), $messages)));
        $processed = $keys
            ? DB::table('mail_messages')->where('company_id', $companyId)->whereIn('message_id', $keys)->pluck('message_id')->flip()->all()
            : [];

        foreach ($messages as $message) {
            $key = $this->messageKey($message);
            if ($key === '' || isset($processed[$key])) {
                continue;
            }

            $result['messages']++;
            try {
                $handled = $this->handleMessage($companyId, $settings, $message, $userId);
            } catch (\Throwable $e) {
                $handled = ['type' => 'error', 'note' => $e->getMessage(), 'related_type' => null, 'related_id' => null];
            }

            $this->recordMessage($companyId, $settings, $message, $key, $handled);
            $processed[$key] = true;

            match ($handled['type']) {
                'enquiry' => $result['enquiries']++,
                'supplier_invoice' => $result['supplier_invoices']++,
                'error' => $result['errors'][] = trim(($message['subject'] ?: $message['id']) . ': ' . $handled['note']),
                default => $result['ignored']++,
            };

            // Keep an errored email unread in the mailbox; it is recorded so the same error is not repeated every run.
            if ($handled['type'] !== 'error' && ($settings['mark_as_read'] ?? 'on') === 'on') {
                try {
                    $reader->markAsRead($settings, (string) $message['id']);
                } catch (\Throwable $e) {
                    // reading the mail worked; a failed "mark as read" must not undo the created record
                }
            }
        }

        MailSettings::rememberRun($companyId, $result);

        return $result;
    }

    private function handleMessage(int $companyId, array $settings, array $message, int $userId): array
    {
        $subject = (string) ($message['subject'] ?? '');
        $body = strip_tags((string) ($message['preview'] ?: $message['body'] ?: ''));
        $isInvoice = $this->looksLikeInvoice($subject, $body, (array) ($message['attachments'] ?? []));
        $readEnquiry = ($settings['read_enquiry'] ?? 'off') === 'on';
        $readInvoice = ($settings['read_supplier_invoice'] ?? 'off') === 'on';
        $invoiceNote = null;

        if ($readInvoice && $isInvoice) {
            $invoice = $this->createSupplierInvoice($companyId, $settings, $message, $userId);
            if ($invoice) {
                return [
                    'type' => 'supplier_invoice',
                    'related_type' => SupplierInvoice::class,
                    'related_id' => $invoice->id,
                    'note' => __('Auto generated supplier invoice from email') . ': ' . $invoice->row_no,
                ];
            }

            $invoiceNote = $this->lastNote;

            // An invoice from a sender that is not a supplier: keep it as an enquiry when that is switched on.
            if (!$readEnquiry) {
                return ['type' => 'ignored', 'related_type' => null, 'related_id' => null, 'note' => $invoiceNote];
            }
        }

        if (!$readEnquiry) {
            return [
                'type' => 'ignored',
                'related_type' => null,
                'related_id' => null,
                'note' => $isInvoice ? __('Invoice email ignored: reading supplier invoices is off.') : __('Read enquiries is off.'),
            ];
        }

        $enquiry = $this->createEnquiry($companyId, $settings, $message, $userId);
        if (!$enquiry) {
            return ['type' => 'ignored', 'related_type' => null, 'related_id' => null, 'note' => $this->lastNote];
        }

        $note = __('Auto generated enquiry from email') . ': ' . $enquiry->row_no;
        if ($readInvoice && $isInvoice && filled($invoiceNote)) {
            $note .= ' (' . $invoiceNote . ')';
        }

        return [
            'type' => 'enquiry',
            'related_type' => Enquiry::class,
            'related_id' => $enquiry->id,
            'note' => $note,
        ];
    }

    private ?string $lastNote = null;

    private array $activityCache = [];

    private array $numberCache = [];

    private function createEnquiry(int $companyId, array $settings, array $message, int $userId): ?Enquiry
    {
        $this->lastNote = null;
        $email = $this->normalizeEmail($message['from_email'] ?? null);
        $name = trim((string) ($message['from_name'] ?? ''));

        $activity = $this->activity($companyId, (int) ($settings['default_activity_id'] ?? 0));
        if (!$activity) {
            $this->lastNote = __('No department found. Add a department in Masters or choose a default department in Auto Mail Detect.');

            return null;
        }

        $customerId = $email
            ? (int) DB::table('customers')->where('company_id', $companyId)->whereNull('deleted_at')
                ->whereRaw('LOWER(email) = ?', [$email])->orderBy('id')->value('id')
            : 0;
        $prospectId = 0;

        if (!$customerId && $email) {
            $prospectId = (int) DB::table('prospects')->where('company_id', $companyId)->whereNull('deleted_at')
                ->whereRaw('LOWER(email) = ?', [$email])->orderBy('id')->value('id');
        }
        if (!$customerId && !$prospectId) {
            $prospectId = $this->createProspect($companyId, $userId, $email, $name);
        }

        $next = $this->nextNumber('enquiries:' . $companyId, fn () => DB::table('enquiries')->where('company_id', $companyId)->max('unique_row_no'));
        $subject = trim((string) ($message['subject'] ?? '')) ?: __('No subject');
        $from = trim(($message['from_name'] ?? '') . ' <' . ($message['from_email'] ?? '') . '>');
        $preview = Str::limit(trim(strip_tags((string) ($message['preview'] ?: $message['body'] ?: ''))), 1000);

        $enquiry = new Enquiry();
        $enquiry->unique_row_no = $next;
        $enquiry->row_no = 'ENQ' . sprintf('%03d', $next);
        $enquiry->customer_id = $customerId ?: null;
        $enquiry->prospect_id = $customerId ? null : ($prospectId ?: null);
        $enquiry->shipment_mode = in_array($activity->mode, ['air', 'sea', 'road', 'rail'], true) ? $activity->mode : 'sea';
        $enquiry->shipment_category = 'package';
        $enquiry->activity_id = (int) $activity->id;
        $enquiry->status = EnquiryEnum::PENDING->value;
        $enquiry->remark = trim(
            __('Auto generated enquiry from email') . '. '
            . __('Subject') . ': ' . $subject . ' | ' . __('From') . ': ' . $from
            . ($preview !== '' ? "\n" . $preview : '')
        );
        $enquiry->services = null;
        $enquiry->salesperson_id = null;
        $enquiry->handled_by = null;
        $enquiry->user_id = $userId;
        $enquiry->company_id = $companyId;
        $enquiry->save();

        return $enquiry;
    }

    private function createProspect(int $companyId, int $userId, ?string $email, string $name): int
    {
        $next = $this->nextNumber('prospects:' . $companyId, fn () => DB::table('prospects')->where('company_id', $companyId)->max('unique_row_no'));

        $prospect = new Prospect();
        $prospect->unique_row_no = $next;
        $prospect->row_no = 'PS' . sprintf('%03d', $next);
        $prospect->name = $name !== '' ? $name : ($email ?: __('Email prospect'));
        $prospect->email = $email;
        $prospect->source = 'Auto mail detect';
        $prospect->notes = __('Created automatically from an email.');
        $prospect->status = 'new';
        $prospect->user_id = $userId;
        $prospect->company_id = $companyId;
        $prospect->save();

        return (int) $prospect->id;
    }

    private function createSupplierInvoice(int $companyId, array $settings, array $message, int $userId): ?SupplierInvoice
    {
        $this->lastNote = null;
        $email = $this->normalizeEmail($message['from_email'] ?? null);

        $supplier = $email
            ? DB::table('suppliers')->where('company_id', $companyId)->whereNull('deleted_at')
                ->whereRaw('LOWER(email) = ?', [$email])->orderBy('id')->first()
            : null;

        if (!$supplier && !empty($settings['default_supplier_id'])) {
            $supplier = DB::table('suppliers')->where('company_id', $companyId)
                ->where('id', (int) $settings['default_supplier_id'])->first();
        }

        if (!$supplier) {
            $this->lastNote = __('The sender is not a known supplier, and no default supplier is set.');

            return null;
        }

        $currency = strtoupper((string) ($supplier->currency ?? ''));
        if ($currency === '' || !DB::table('currencies')->where('code', $currency)->exists()) {
            $currency = strtoupper((string) DB::table('companies')->where('id', $companyId)->value('currency'));
        }
        if ($currency === '' || !DB::table('currencies')->where('code', $currency)->exists()) {
            $currency = 'SAR';
        }

        $prefix = 'SI' . date('y') . '-';
        $next = $this->nextNumber('supplier_invoices:' . $companyId . ':' . $prefix, fn () => DB::table('supplier_invoices')->where('company_id', $companyId)
            ->where('row_no', 'like', $prefix . '%')
            ->selectRaw('MAX(CAST(SUBSTRING(row_no, ?) AS UNSIGNED)) AS n', [strlen($prefix) + 1])
            ->value('n'));

        $subject = trim((string) ($message['subject'] ?? '')) ?: __('No subject');
        $from = trim(($message['from_name'] ?? '') . ' <' . ($message['from_email'] ?? '') . '>');

        $invoice = new SupplierInvoice();
        $invoice->unique_row_no = $next;
        $invoice->row_no = $prefix . sprintf('%04d', $next);
        $invoice->company_id = $companyId;
        $invoice->user_id = $userId;
        $invoice->supplier_id = (int) $supplier->id;
        $invoice->invoice_number = $this->invoiceNumber($companyId, (int) $supplier->id, $subject);
        $invoice->invoice_date = now()->toDateString();
        $invoice->due_at = now()->toDateString();
        $invoice->currency = $currency;
        $invoice->currency_rate = 1;
        $invoice->sub_total = 0;
        $invoice->tax_total = 0;
        $invoice->grand_total = 0;
        $invoice->base_sub_total = 0;
        $invoice->base_tax_total = 0;
        $invoice->base_grand_total = 0;
        $invoice->paid_amount = 0;
        $invoice->base_paid_amount = 0;
        $invoice->status = SupplierInvoiceEnum::DRAFT->value;
        $invoice->notes = trim(
            __('Auto generated supplier invoice from email') . '. '
            . __('Subject') . ': ' . $subject . ' | ' . __('From') . ': ' . $from
        );
        $invoice->save();

        $this->attachFiles($invoice, $companyId, $userId, (array) ($message['attachments'] ?? []));

        return $invoice;
    }

    private function attachFiles(SupplierInvoice $invoice, int $companyId, int $userId, array $attachments): void
    {
        foreach ($attachments as $attachment) {
            $bytes = (string) ($attachment['content_bytes'] ?? '');
            if ($bytes === '') {
                continue;
            }
            $decoded = base64_decode($bytes, true);
            if ($decoded === false) {
                continue;
            }

            $original = (string) ($attachment['name'] ?? 'attachment');
            $extension = pathinfo($original, PATHINFO_EXTENSION);
            $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'attachment';
            $fileName = $base . '_' . uniqid() . ($extension !== '' ? '.' . $extension : '');
            $path = 'documents/' . $companyId . '/supplier_invoice/' . $invoice->id . '/' . $fileName;

            Storage::disk('public')->put($path, $decoded);

            DB::table('documents')->insert([
                'title' => 'supplier_invoice',
                'file_path' => $path,
                'file_name' => $original,
                'posted_date' => now()->toDateString(),
                'user_id' => $userId,
                'company_id' => $companyId,
                'documentable_type' => SupplierInvoice::class,
                'documentable_id' => $invoice->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function nextNumber(string $cacheKey, callable $resolver): int
    {
        if (!isset($this->numberCache[$cacheKey])) {
            $this->numberCache[$cacheKey] = (int) $resolver();
        }

        return ++$this->numberCache[$cacheKey];
    }

    private function activity(int $companyId, int $preferredId): ?object
    {
        if (array_key_exists('default:' . $companyId, $this->activityCache)) {
            return $this->activityCache['default:' . $companyId];
        }

        $shared = fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id');

        if ($preferredId) {
            $activity = DB::table('logistic_activities')->where('id', $preferredId)->where($shared)->whereNull('deleted_at')->first();
            if ($activity) {
                return $this->activityCache['default:' . $companyId] = $activity;
            }
        }

        return $this->activityCache['default:' . $companyId] = DB::table('logistic_activities')->where($shared)->whereNull('deleted_at')->orderBy('id')->first();
    }

    private function invoiceNumber(int $companyId, int $supplierId, string $subject): string
    {
        $base = null;
        if (preg_match('/(?:invoice|bill|فاتورة)[\s#:no.\-]*([A-Za-z0-9][A-Za-z0-9\/\-_.]{2,40})/iu', $subject, $matches)) {
            $candidate = trim($matches[1], " \t\n\r\0\x0B.-_/");
            if (preg_match('/\d/', $candidate) && !in_array(strtolower($candidate), ['from', 'for', 'no', 'number', 'date', 'dated', 'attached', 'due'], true)) {
                $base = $candidate;
            }
        }

        $base = Str::limit($base ?: 'AUTO-' . now()->format('Ymd-His'), 200, '');
        $number = $base;
        $suffix = 2;
        while (DB::table('supplier_invoices')->where('company_id', $companyId)->where('supplier_id', $supplierId)
            ->where('invoice_number', $number)->exists()) {
            $number = Str::limit($base, 180, '') . '-' . $suffix++;
        }

        return $number;
    }

    private function looksLikeInvoice(string $subject, string $body, array $attachments): bool
    {
        $haystack = Str::lower($subject . ' ' . $body);
        foreach (['invoice', 'tax invoice', 'bill', 'فاتورة', 'فاتورة ضريبية', 'مطالبة'] as $keyword) {
            if (Str::contains($haystack, $keyword)) {
                return true;
            }
        }

        foreach ($attachments as $attachment) {
            $name = Str::lower((string) ($attachment['name'] ?? ''));
            if ($name !== '' && (Str::contains($name, 'invoice') || Str::contains($name, 'bill') || Str::contains($name, 'فاتورة'))) {
                return true;
            }
        }

        return false;
    }

    private function runAsUserId(int $companyId): int
    {
        return (int) DB::table('users')->where('company_id', $companyId)->orderBy('id')->value('id');
    }

    private function messageKey(array $message): string
    {
        $key = (string) (($message['internet_message_id'] ?? null) ?: ($message['id'] ?? ''));

        return Str::limit($key, 500, '');
    }

    private function recordMessage(int $companyId, array $settings, array $message, string $key, array $handled): void
    {
        DB::table('mail_messages')->insertOrIgnore([
            'company_id' => $companyId,
            'message_id' => $key,
            'folder' => Str::limit((string) ($settings['folder'] ?? 'inbox'), 100, ''),
            'from_email' => Str::limit((string) ($message['from_email'] ?? ''), 255, ''),
            'from_name' => Str::limit((string) ($message['from_name'] ?? ''), 255, ''),
            'subject' => Str::limit((string) ($message['subject'] ?? ''), 500, ''),
            'received_at' => $this->dbDate($message['received_at'] ?? null),
            'detected_type' => Str::limit((string) ($handled['type'] ?? 'ignored'), 30, ''),
            'related_type' => $handled['related_type'] ?? null,
            'related_id' => $handled['related_id'] ?? null,
            'note' => Str::limit((string) ($handled['note'] ?? ''), 5000, ''),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function normalizeEmail(?string $email): ?string
    {
        $email = strtolower(trim((string) $email));

        return $email !== '' ? $email : null;
    }

    private function dbDate(mixed $value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return null;
        }
    }
}
