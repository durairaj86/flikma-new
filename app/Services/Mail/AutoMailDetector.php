<?php

namespace App\Services\Mail;

use App\Enums\EnquiryEnum;
use App\Enums\SupplierInvoiceEnum;
use App\Models\Enquiry\Enquiry;
use App\Models\Enquiry\EnquiryCarrierRate;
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
    public function __construct(private MailReaderFactory $readers, private MailAiAnalyser $ai)
    {
    }

    /**
     * Seconds one scheduled run may read for, all companies together (the schedule is every 5 minutes). Up to 25 emails are read per
     * company and each may go through the AI, so a run could take longer than its slot, and a run the host kills leaves its
     * scheduler lock behind. Past the budget a run stops reading, records what it did, and the rest stays unread for the next run.
     */
    public const TIME_BUDGET = 240;

    /** When the company being read must stop (a microtime), or null for no limit (a manual "Run now" has none). */
    private ?float $deadline = null;

    /** Set when the AI could not be used in this run (balance finished, no key, error): the rules decide instead. */
    private ?string $aiUnavailable = null;

    /** Emails the AI analysed in this run. */
    private int $aiCount = 0;

    /** Run for every company that has Auto Mail Detect switched on (used by the scheduled command). */
    public function runAll(int $limit = 25): array
    {
        $summary = [];
        $enabled = [];
        foreach (DB::table('companies')->whereNotNull('mail_settings')->pluck('id') as $companyId) {
            if (MailSettings::isEnabled(MailSettings::all((int) $companyId))) {
                $enabled[] = (int) $companyId;
            }
        }
        // every company gets its share of the budget, so the first one cannot use it all and starve the others
        $share = max(60, intdiv(self::TIME_BUDGET, max(1, count($enabled))));

        foreach ($enabled as $companyId) {
            $this->deadline = microtime(true) + $share;
            try {
                $summary[$companyId] = $this->runForCompany($companyId, $limit);
            } catch (\Throwable $e) {
                // A run that fails must still be seen. Without this nothing was saved: the last-run time stayed old, System Check kept
                // saying "not read for 15 minutes, check the scheduler" and the error only went to the cron output (thrown away).
                report($e);
                $summary[$companyId] = ['error' => $e->getMessage()];
                try {
                    MailSettings::rememberRun($companyId, ['messages' => 0, 'enquiries' => 0, 'supplier_invoices' => 0, 'ignored' => 0, 'note' => null,
                        'errors' => [get_class($e) . ': ' . $e->getMessage()]]);
                } catch (\Throwable) {
                    // the settings could not be saved either: the log above still has it
                }
            }
        }
        $this->deadline = null;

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
            'carrier_rates' => 0,
            'quotation_replies' => 0,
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

        // the AI usage is counted on this company (its token balance), also when this runs from the scheduler
        $previousCompany = session('company_id');
        session(['company_id' => $companyId]);
        $this->aiUnavailable = null;
        $this->aiCount = 0;

        $reader = $this->readers->for($settings);
        $userId = $this->runAsUserId($companyId);
        $mailboxes = MailSettings::mailboxes($settings);

        // Each mailbox is read on its own and only that mailbox: an email is never taken from a mailbox that is not listed.
        foreach ($mailboxes as $mailbox) {
            $box = array_merge($settings, ['mailbox' => $mailbox]);
            try {
                $messages = $reader->messages($box, $limit);
            } catch (\Throwable $e) {
                $result['errors'][] = $mailbox . ': ' . $e->getMessage();
                continue;
            }

            // One query for the whole batch instead of one per email.
            $keys = array_values(array_filter(array_map(fn ($message) => $this->messageKey($message), $messages)));
            $processed = $keys
                ? DB::table('mail_messages')->where('company_id', $companyId)->whereIn('message_id', $keys)->pluck('message_id')->flip()->all()
                : [];

            foreach ($messages as $message) {
                if ($this->deadline !== null && microtime(true) > $this->deadline) {
                    $result['partial'] = true;   // out of time: what is left stays unread and is taken on the next run
                    break 2;
                }
                $key = $this->messageKey($message);
                // the same email can be in two mailboxes (copied to both): it is handled once
                if ($key === '' || isset($processed[$key])) {
                    continue;
                }
                $message['mailbox'] = $mailbox;

                $result['messages']++;
                try {
                    $handled = $this->handleMessage($companyId, $box, $message, $userId, $mailboxes);
                } catch (\Throwable $e) {
                    $handled = ['type' => 'error', 'note' => $e->getMessage(), 'related_type' => null, 'related_id' => null];
                }

                if ($handled['type'] === 'waiting') {
                    $result['waiting'] = ($result['waiting'] ?? 0) + 1;
                    $result['messages']--;
                    continue;
                }
                $this->recordMessage($companyId, $box, $message, $key, $handled);
                $processed[$key] = true;
                $this->notify($companyId, $handled);

                match ($handled['type']) {
                    'enquiry' => $result['enquiries']++,
                    'supplier_invoice' => $result['supplier_invoices']++,
                    'carrier_rate' => $result['carrier_rates']++,
                    'quotation_reply' => $result['quotation_replies']++,
                    'error' => $result['errors'][] = trim(($message['subject'] ?: $message['id']) . ': ' . $handled['note']),
                    default => $result['ignored']++,
                };

                // Only an email that became a record is marked as read. One that is not an enquiry / invoice (a reply, a
                // notice, another sender) is left exactly as it is in the mailbox; an errored one stays unread too.
                if (in_array($handled['type'], ['enquiry', 'supplier_invoice', 'carrier_rate', 'quotation_reply'], true) && ($settings['mark_as_read'] ?? 'on') === 'on') {
                    try {
                        $reader->markAsRead($box, (string) $message['id']);
                    } catch (\Throwable $e) {
                        // reading the mail worked; a failed "mark as read" must not undo the created record
                    }
                }
            }
        }

        $result['ai'] = $this->aiCount;
        if (!empty($result['partial'])) {
            $result['note'] = __('Stopped after the time limit of this run: the emails not read yet are taken on the next run.');
        }
        if ($this->aiUnavailable) {
            $result['note'] = __('The AI could not be used (:why): :n email(s) wait and are read again on the next run.', ['why' => $this->aiUnavailable, 'n' => (int) ($result['waiting'] ?? 0)]);
        }
        $previousCompany ? session(['company_id' => $previousCompany]) : session()->forget('company_id');
        MailSettings::rememberRun($companyId, $result);

        return $result;
    }

    /**
     * Decide what an email is. Only what is switched on is read: with "Read enquiries" on, a new enquiry email becomes an
     * enquiry; a reply, an automatic message, an email of another sender, a duplicate or anything that is not an enquiry is
     * recorded as ignored and not touched.
     */
    private function handleMessage(int $companyId, array $settings, array $message, int $userId, array $mailboxes = []): array
    {
        $ignore = fn (string $note) => ['type' => 'ignored', 'related_type' => null, 'related_id' => null, 'note' => $note];

        $subject = (string) ($message['subject'] ?? '');
        $from = $this->normalizeEmail($message['from_email'] ?? null);
        $bodyText = EnquiryExtractor::plainText((string) ($message['body'] ?? '')) ?: strip_tags((string) ($message['preview'] ?? ''));

        // A customer's answer to one of our quotations (outside sender, the quotation number in the subject or the text): stored on the
        // quotation for a person to apply. No quotation is ever created from an email.
        if (($settings['read_quotation_reply'] ?? 'off') === 'on' && $from && !$this->isAutomatic($from, $subject)
            && !in_array($from, $mailboxes ?: [strtolower((string) ($settings['mailbox'] ?? ''))], true)) {
            $ownDomains = array_map(fn ($m) => str_contains((string) $m, '@') ? substr((string) $m, strpos((string) $m, '@') + 1) : '', $mailboxes ?: [(string) ($settings['mailbox'] ?? '')]);
            if (!in_array(substr($from, (int) strpos($from, '@') + 1), $ownDomains, true) && ($quotationId = $this->quotationOfReply($companyId, $subject, $bodyText))) {
                return $this->handleQuotationReply($companyId, $settings, $message, $quotationId);
            }
        }

        // An agent's answer to one of our enquiries (outside sender, our reference in the subject or the enquiry's own conversation)
        // becomes a carrier rate to confirm. It comes before the sender list and the "RE:" rule: those are for new enquiries.
        if (($settings['read_carrier_rate'] ?? 'off') === 'on' && $from && !$this->isAutomatic($from, $subject)
            && !in_array($from, $mailboxes ?: [strtolower((string) ($settings['mailbox'] ?? ''))], true)) {
            $internalDomains = array_map(fn ($m) => str_contains((string) $m, '@') ? substr((string) $m, strpos((string) $m, '@') + 1) : '', $mailboxes ?: [(string) ($settings['mailbox'] ?? '')]);
            if (!in_array(substr($from, (int) strpos($from, '@') + 1), $internalDomains, true) && ($enquiryId = $this->enquiryOfAnswer($companyId, $subject, $message['conversation_id'] ?? null))) {
                return $this->handleCarrierRate($companyId, $settings, $message, $userId, $enquiryId);
            }
        }

        if (!MailSettings::senderAllowed($settings, $from)) {
            return $ignore(__('Ignored: the sender is not in the list of senders to read.'));
        }
        if ($from && in_array($from, $mailboxes ?: [strtolower((string) ($settings['mailbox'] ?? ''))], true)) {
            return $ignore(__('Ignored: sent from the mailbox itself.'));
        }
        if ($this->isAutomatic($from, $subject)) {
            return $ignore(__('Ignored: an automatic message.'));
        }
        // "RE:" / "FW:" or a mail in an enquiry that is already in Flikma: a reply, not a new enquiry
        if (EnquiryExtractor::isReplySubject($subject) || $this->conversationHandled($companyId, $message['conversation_id'] ?? null)) {
            return $ignore(__('Ignored: a reply, not a new enquiry.'));
        }

        // our own reference in the subject (AL/11/263524) on mail from outside the company is a partner answering an RFQ we sent
        $domain = fn (?string $e) => $e && str_contains($e, '@') ? substr($e, strpos($e, '@') + 1) : '';
        $internal = array_map($domain, $mailboxes ?: [(string) ($settings['mailbox'] ?? '')]);
        if (EnquiryExtractor::reference($subject) && $from && !in_array($domain($from), $internal, true)) {
            return $ignore(__('Ignored: an answer from outside the company, not a new enquiry.'));
        }

        $readEnquiry = ($settings['read_enquiry'] ?? 'off') === 'on';
        $readInvoice = ($settings['read_supplier_invoice'] ?? 'off') === 'on';

        // the same enquiry sent again (same reference, or the same subject): the first one is the enquiry; checked before the AI so it costs nothing
        if ($readEnquiry && ($existing = $this->duplicateOf($companyId, $this->threadKey($subject)))) {
            return $ignore(__('Ignored: already in Flikma as :no.', ['no' => $existing]));
        }

        // ── the AI reads the email and decides (the rules below are used only when the AI cannot be used) ──
        $aiX = [];
        $kind = null;
        if (($settings['ai_analyse'] ?? 'on') === 'on' && !$this->aiUnavailable) {
            $analysis = $this->ai->analyse($message, $mailboxes ?: [(string) ($settings['mailbox'] ?? '')], (string) (DB::table('companies')->where('id', $companyId)->value('name') ?: ''), $readEnquiry, $readInvoice);
            if ($analysis['ok']) {
                $this->aiCount++;
                $kind = $analysis['kind'];
                $pct = (int) round($analysis['confidence'] * 100);
                if (!in_array($kind, ['new_enquiry', 'supplier_invoice'], true)) {
                    return $ignore(__('Ignored by AI: :kind (:why)', ['kind' => str_replace('_', ' ', $kind), 'why' => $analysis['reason']]));
                }
                if ($analysis['confidence'] < 0.6) {
                    return $ignore(__('Ignored by AI: not sure (:pct%) it is a :kind. :why', ['pct' => $pct, 'kind' => str_replace('_', ' ', $kind), 'why' => $analysis['reason']]));
                }
                $aiX = $analysis['x'];
            } else {
                $this->aiUnavailable = $analysis['unavailable'] ?: __('no answer');
            }
        }
        // The AI is switched on but cannot be used now: the email waits (not recorded, not marked read) and is read again on the next
        // run, once the AI is back, instead of being turned into a weakly understood enquiry. Switch "AI analyses each email" off to use the simpler rules.
        if (($settings['ai_analyse'] ?? 'on') === 'on' && $kind === null) {
            return ['type' => 'waiting', 'related_type' => null, 'related_id' => null, 'note' => (string) $this->aiUnavailable];
        }

        $isInvoice = $kind !== null ? $kind === 'supplier_invoice' : $this->looksLikeInvoice($subject, $bodyText, (array) ($message['attachments'] ?? []));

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

            return $ignore((string) $this->lastNote);
        }

        if (!$readEnquiry) {
            return $ignore($isInvoice ? __('Invoice email ignored: reading supplier invoices is off.') : __('Read enquiries is off.'));
        }
        if ($kind === null && !EnquiryExtractor::looksLikeEnquiry($subject, $bodyText)) {
            return $ignore(__('Ignored: not an enquiry.'));
        }
        if ($kind === 'supplier_invoice') {
            return $ignore(__('Ignored: an invoice, and reading supplier invoices is off.'));
        }

        $enquiry = $this->createEnquiry($companyId, $settings, $message, $userId, $mailboxes, $aiX);
        if (!$enquiry) {
            return $ignore((string) $this->lastNote);
        }

        return [
            'type' => 'enquiry',
            'related_type' => Enquiry::class,
            'related_id' => $enquiry->id,
            'note' => ($kind ? __('AI: new enquiry') . ' - ' : '') . __('Auto generated enquiry from email') . ': ' . $enquiry->row_no,
        ];
    }

    /**
     * The quotation a customer's email answers: a quotation number (QTN/2026/014, QTN/2026/014-R1 ...) in the subject, else in the text.
     * A number of a version replaced by a revision points at the newest version of that quotation.
     */
    private function quotationOfReply(int $companyId, string $subject, string $body): ?int
    {
        $find = function (string $text) use ($companyId) {
            preg_match_all('~\b([A-Z]{2,6}/\d{2,4}/\d{2,6}(?:-R\d{1,3})?)\b~', $text, $m);
            $numbers = array_values(array_unique($m[1] ?? []));
            if (!$numbers) {
                return collect();
            }

            return DB::table('quotations')->where('company_id', $companyId)->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereIn('row_no', $numbers)->orWhereIn('quotation_no', $numbers))
                ->get(['id', 'status', 'parent_quotation_id']);
        };
        $hits = $find($subject);
        if ($hits->isEmpty()) {
            $hits = $find(\Illuminate\Support\Str::limit($body, 4000, ''));
        }
        if ($hits->isEmpty()) {
            return null;
        }
        // one quotation (its versions count as one): the newest version of it
        $roots = $hits->map(fn ($q) => (int) ($q->parent_quotation_id ?: $q->id))->unique();
        if ($roots->count() !== 1) {
            return null;
        }
        $root = $roots->first();

        return (int) DB::table('quotations')->where('company_id', $companyId)->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('id', $root)->orWhere('parent_quotation_id', $root))
            ->where('status', '!=', \App\Enums\QuotationEnum::REVISED->value)
            ->orderByDesc('id')->value('id') ?: (int) $hits->first()->id;
    }

    /** The AI reads the customer's answer; it is stored on the quotation as a reply that waits for a person (apply or dismiss). */
    private function handleQuotationReply(int $companyId, array $settings, array $message, int $quotationId): array
    {
        $ignore = fn (string $note) => ['type' => 'ignored', 'related_type' => null, 'related_id' => null, 'note' => $note];
        $rowNo = (string) DB::table('quotations')->where('id', $quotationId)->value('row_no');

        if (($settings['ai_analyse'] ?? 'on') !== 'on') {
            return $ignore(__('Customer email for :no ignored: reading quotation replies needs "AI analyses each email".', ['no' => $rowNo]));
        }
        if ($this->aiUnavailable) {
            return ['type' => 'waiting', 'related_type' => null, 'related_id' => null, 'note' => (string) $this->aiUnavailable];
        }
        $analysis = $this->ai->analyseQuotationReply($message, $rowNo, (string) (DB::table('companies')->where('id', $companyId)->value('name') ?: ''));
        if (!$analysis['ok']) {
            $this->aiUnavailable = $analysis['unavailable'] ?: __('no answer');

            return ['type' => 'waiting', 'related_type' => null, 'related_id' => null, 'note' => (string) $this->aiUnavailable];
        }
        $this->aiCount++;
        if (!$analysis['is_reply']) {
            return $ignore(__('Email for :no ignored by AI: not a customer answer to the quotation (:why)', ['no' => $rowNo, 'why' => $analysis['reason']]));
        }

        $reply = new \App\Models\Quotation\QuotationReply([
            'quotation_id' => $quotationId,
            'decision' => $analysis['decision'],
            'confidence' => $analysis['confidence'],
            'summary' => $analysis['summary'],
            'requested_changes' => $analysis['changes'],
            'from_email' => Str::limit((string) ($message['from_email'] ?? ''), 255, '') ?: null,
            'from_name' => Str::limit((string) ($message['from_name'] ?? ''), 255, '') ?: null,
            'subject' => Str::limit((string) ($message['subject'] ?? ''), 500, '') ?: null,
            'received_at' => $this->dbDate($message['received_at'] ?? null) ?? now(),
            'status' => \App\Models\Quotation\QuotationReply::PENDING,
        ]);
        $reply->company_id = $companyId;
        $reply->save();

        return [
            'type' => 'quotation_reply',
            'related_type' => \App\Models\Quotation\QuotationReply::class,
            'related_id' => $reply->id,
            'note' => __('AI: customer reply') . ' (' . $analysis['decision'] . ') - ' . __('Stored on quotation :no', ['no' => $rowNo]),
        ];
    }

    /** The bell: what the mailbox reading just created, so people do not have to open the lists to find out. */
    private function notify(int $companyId, array $handled): void
    {
        $id = (int) ($handled['related_id'] ?? 0);
        $note = (string) ($handled['note'] ?? '');
        match ($handled['type']) {
            'enquiry' => \App\Services\Notifier::toCompany($companyId, 'mail-enquiry', 'bi-envelope-plus', __('New enquiry from email'), $note, url('/sales/enquiries?open=' . $id)),
            'supplier_invoice' => \App\Services\Notifier::toCompany($companyId, 'mail-supplier-invoice', 'bi-receipt', __('New supplier invoice from email'), $note, url('/invoice/supplier')),
            'carrier_rate' => $this->notifyRate($companyId, $id, $note),
            'quotation_reply' => \App\Services\Notifier::toCompany($companyId, 'quotation-reply', 'bi-chat-left-text', __('Customer replied to a quotation'), $note, url('/sales/quotations')),
            default => null,
        };
    }

    /** A carrier's rate reply goes to the enquiry's owner (everybody when it has none). */
    private function notifyRate(int $companyId, int $rateId, string $note): void
    {
        $enquiryId = (int) DB::table('enquiry_carrier_rates')->where('id', $rateId)->value('enquiry_id');
        $owner = (int) DB::table('enquiries')->where('id', $enquiryId)->value('user_id');
        $url = url('/sales/enquiries?open=' . $enquiryId . '&tab=rates');
        $title = __('Carrier rate received');
        $owner
            ? \App\Services\Notifier::send([$owner], $companyId, 'carrier-rate', 'bi-truck', $title, $note, $url)
            : \App\Services\Notifier::toCompany($companyId, 'carrier-rate', 'bi-truck', $title, $note, $url);
    }

    /** The one enquiry an agent's email answers: by our reference in the subject, else by the conversation of the enquiry's own email. */
    private function enquiryOfAnswer(int $companyId, string $subject, ?string $conversationId): ?int
    {
        if ($ref = EnquiryExtractor::reference($subject)) {
            $ids = DB::table('enquiries')->where('company_id', $companyId)->whereNull('deleted_at')
                ->where(fn ($q) => $q->where('reference_no', $ref)->orWhere('row_no', $ref))->pluck('id');
            if ($ids->count() === 1) {
                return (int) $ids->first();
            }
        }
        if ($conversationId) {
            $id = DB::table('mail_messages')->where('company_id', $companyId)->where('conversation_id', $conversationId)
                ->where('detected_type', 'enquiry')->where('related_type', Enquiry::class)->value('related_id');
            if ($id && DB::table('enquiries')->where('company_id', $companyId)->where('id', $id)->whereNull('deleted_at')->exists()) {
                return (int) $id;
            }
        }

        return null;
    }

    /** The AI reads the agent's offer; the charges are saved as a rate that waits for a person ("Auto-fetched") on the enquiry. */
    private function handleCarrierRate(int $companyId, array $settings, array $message, int $userId, int $enquiryId): array
    {
        $ignore = fn (string $note) => ['type' => 'ignored', 'related_type' => null, 'related_id' => null, 'note' => $note];
        $rowNo = (string) DB::table('enquiries')->where('id', $enquiryId)->value('row_no');

        if (($settings['ai_analyse'] ?? 'on') !== 'on') {
            return $ignore(__('Agent email for :no ignored: reading carrier rates needs "AI analyses each email".', ['no' => $rowNo]));
        }
        if ($this->aiUnavailable) {
            return ['type' => 'waiting', 'related_type' => null, 'related_id' => null, 'note' => (string) $this->aiUnavailable];
        }

        $cargo = self::cargoOf($enquiryId);
        $analysis = $this->ai->analyseRate($message, $rowNo, (string) (DB::table('companies')->where('id', $companyId)->value('name') ?: ''), $cargo);
        if (!$analysis['ok']) {
            $this->aiUnavailable = $analysis['unavailable'] ?: __('no answer');

            return ['type' => 'waiting', 'related_type' => null, 'related_id' => null, 'note' => (string) $this->aiUnavailable];
        }
        $this->aiCount++;

        // one rate per alternative of the email (another airline, routing, transit time ...), each with its own charges
        $options = array_values(array_filter($analysis['rates'] ?: [$analysis['rate']], fn ($o) => !empty($o['lines'])));
        if (!$analysis['is_rate'] || $analysis['confidence'] < 0.6 || !$options) {
            return $ignore(__('Agent email for :no ignored by AI: no rate found (:why)', ['no' => $rowNo, 'why' => $analysis['reason']]));
        }
        $x = $options[0];
        $base = strtoupper((string) (DB::table('companies')->where('id', $companyId)->value('base_currency') ?: 'SAR'));

        // the agent of Sales > Agents that sent it (by its email, else its company's domain; a new sender becomes an agent "to review"),
        // so its stars and history count in the comparison
        $agent = $this->agentFor($companyId, $message, $x, $userId);
        $newAgent = $agent && $this->newAgentId === $agent;
        $company = $x['carrier'] ?: __('Unknown');

        // the same agent sending the same prices again (a reminder, the reply copied to two mailboxes) is not a new rate
        $sender = strtolower((string) ($message['from_email'] ?? ''));
        $existing = EnquiryCarrierRate::where('enquiry_id', $enquiryId)->get()
            ->filter(fn ($r) => ($agent && (int) $r->agent_id === (int) $agent) || ($sender !== '' && str_contains(strtolower((string) $r->note), '<' . $sender . '>')));
        $ids = [];
        $skipped = 0;
        foreach ($options as $o) {
            if ($existing->contains(fn ($r) => self::unitPrices($r->lines ?? []) === self::unitPrices($o['lines']))) {
                $skipped++;
                continue;
            }
            // alternatives of one email are told apart by their own name: "Vega Port - EK Emirates Airlines"
            $name = count($options) > 1 && $o['option'] ? $company . ' - ' . $o['option'] : $company;
            $ids[] = $this->saveCarrierRate($companyId, $message, $userId, $enquiryId, $o, Str::limit($name, 100, ''), $agent, (float) $analysis['confidence'], $cargo, $base)->id;
        }
        if (!$ids) {
            return $ignore(__('Agent email for :no ignored: the same prices from this agent are already on the enquiry.', ['no' => $rowNo]));
        }

        if ($newAgent) {
            DB::table('agents')->where('id', $agent)->update(['source_rate_id' => $ids[0]]);
            \App\Services\Notifier::toCompany($companyId, 'agent-from-email', 'bi-person-plus', __('New agent from email'),
                __(':agent sent a rate for :no and was added to Agents to review.', ['agent' => $x['carrier'] ?: ($message['from_email'] ?? ''), 'no' => $rowNo]),
                url('/sales/agents?tab=review'));
        }

        return [
            'type' => 'carrier_rate',
            'related_type' => EnquiryCarrierRate::class,
            'related_id' => $ids[0],
            'note' => __('AI: agent rate') . ' - ' . __('Auto-fetched carrier rate for :no', ['no' => $rowNo])
                . (count($ids) > 1 ? ' - ' . __(':n options read from this email', ['n' => count($ids)]) : ''),
        ];
    }

    /**
     * "Read again" on a rate read from an agent's email: the AI reads that email once more and every alternative that is not on the
     * enquiry yet (another airline / routing ...) is added as a new pending rate. Rates already there are matched by their unit prices
     * and left as they are; only a pending one still named after the agent alone gets its alternative's name. The email comes from the
     * mailbox again when it can, else from the text saved with the rate.
     *
     * @return array{ok:bool, message:string, added:int, total:int}
     */
    public function rereadRate(EnquiryCarrierRate $rate): array
    {
        $fail = fn (string $m) => ['ok' => false, 'message' => $m, 'added' => 0, 'total' => 0];
        $companyId = (int) $rate->company_id;
        $enquiry = DB::table('enquiries')->where('company_id', $companyId)->where('id', $rate->enquiry_id)->first(['id', 'row_no']);
        if ($rate->source !== 'Email' || !$enquiry) {
            return $fail(__('Only a rate read from an email can be read again.'));
        }

        // the other rates read from the same email: same subject / sender lines on top of the saved text
        $head = implode("\n", array_slice(explode("\n", str_replace("\r", '', (string) $rate->note)), 0, 2));
        $siblings = EnquiryCarrierRate::where('enquiry_id', $rate->enquiry_id)->where('source', 'Email')->get()
            ->filter(fn ($r) => $r->id === $rate->id || implode("\n", array_slice(explode("\n", str_replace("\r", '', (string) $r->note)), 0, 2)) === $head)->values();

        $message = $this->rateMessage($rate, $siblings->pluck('id')->all());
        if (!$message) {
            return $fail(__('The email of this rate can no longer be found.'));
        }
        $cargo = self::cargoOf((int) $enquiry->id);
        $analysis = $this->ai->analyseRate($message, (string) $enquiry->row_no, (string) (DB::table('companies')->where('id', $companyId)->value('name') ?: ''), $cargo);
        if (!$analysis['ok']) {
            return $fail(__('The AI could not read the email now: :why', ['why' => $analysis['unavailable'] ?: __('no answer')]));
        }
        $options = array_values(array_filter($analysis['rates'] ?: [$analysis['rate']], fn ($o) => !empty($o['lines'])));
        if (!$analysis['is_rate'] || !$options) {
            return $fail(__('The AI found no rate in this email (:why).', ['why' => $analysis['reason'] ?: '-']));
        }

        // an alternative is already here when a rate from this email has the same unit prices
        $prices = fn (array $lines) => self::unitPrices($lines);
        $base = strtoupper((string) (DB::table('companies')->where('id', $companyId)->value('base_currency') ?: 'SAR'));
        // the same email, the same agent: its name and contact as the rate already has them (a person may have corrected them)
        $company = trim((string) preg_replace('/\s+-\s+.*$/', '', (string) $rate->carrier)) ?: ($options[0]['carrier'] ?: __('Unknown'));
        $agent = $rate->agent_id ?: $this->agentFor($companyId, $message, $options[0], (int) ($rate->created_by ?: auth()->id()));
        $several = count($options) > 1;
        $added = $fixed = $replaced = 0;
        $matched = [];
        foreach ($options as $o) {
            $name = Str::limit($several && $o['option'] ? $company . ' - ' . $o['option'] : $company, 100, '');
            $match = $siblings->first(fn ($r) => $prices($r->lines ?? []) === $prices($o['lines']));
            if ($match) {
                $matched[] = $match->id;
                if ($several && $o['option'] && $match->isPending() && strcasecmp(trim((string) $match->carrier), trim($company)) === 0) {
                    $match->update(['carrier' => $name]);
                }
                // a pending rate whose per-kg prices were saved without the weight gets the quantities of this reading
                if ($match->isPending() && $this->repairQuantities($match, $o['lines'], $cargo, $base)) {
                    $fixed++;
                }
                continue;
            }
            $o['contact'] = $rate->contact ?: $o['contact'];
            $new = $this->saveCarrierRate($companyId, $message, (int) (auth()->id() ?: $rate->created_by), (int) $enquiry->id, $o, $name, $agent,
                (float) $analysis['confidence'], $cargo, $base);
            $siblings->push($new);
            $matched[] = $new->id;
            $added++;
        }

        // a pending rate from before, that added several alternatives of this email up into one, is replaced by them
        if ($several) {
            $all = collect($options)->flatMap(fn ($o) => $prices($o['lines']))->sort()->values()->all();
            foreach ($siblings as $old) {
                if (!in_array($old->id, $matched, true) && $old->isPending() && $prices($old->lines ?? []) === $all) {
                    $old->delete();
                    $replaced++;
                }
            }
        }

        $said = array_filter([
            $added ? trans_choice(':n missing option was added as a rate waiting for your confirmation.|:n missing options were added as rates waiting for your confirmation.', $added, ['n' => $added]) : null,
            $fixed ? trans_choice(':n rate got the right quantities (per kg x chargeable weight).|:n rates got the right quantities (per kg x chargeable weight).', $fixed, ['n' => $fixed]) : null,
            $replaced ? trans_choice('The old rate that added the offers together was removed.|:n old rates that added the offers together were removed.', $replaced, ['n' => $replaced]) : null,
        ]);

        return [
            'ok' => true, 'added' => $added, 'total' => count($options),
            'message' => $said ? implode(' ', $said)
                : trans_choice('Nothing was missing: the email has :n offer and it is already here.|Nothing was missing: the email has :n offers and all are already here.', count($options), ['n' => count($options)]),
        ];
    }

    /**
     * Give a saved rate the quantities a new reading found for the same unit prices (a per-kg line kept at qty 1). Only the quantity of
     * each line changes (and a missing exchange rate is filled with today's); names and currencies stay. True when something changed.
     */
    private function repairQuantities(EnquiryCarrierRate $rate, array $aiLines, array $cargo, string $base): bool
    {
        [$fresh] = $this->prepareLines($aiLines, $cargo, $base);
        $pool = collect($fresh)->map(fn ($l) => ['rate' => round((float) $l['rate'], 2), 'qty' => (float) $l['qty']])->all();
        $lines = $rate->lines ?? [];
        $changed = false;
        foreach ($lines as &$line) {
            foreach ($pool as $k => $p) {
                if ($p['rate'] === round((float) ($line['rate'] ?? 0), 2)) {
                    if (abs($p['qty'] - (float) ($line['qty'] ?? 1)) > 0.0001) {
                        $line['qty'] = $p['qty'];
                        $changed = true;
                    }
                    unset($pool[$k]);
                    break;
                }
            }
        }
        unset($line);
        if (!$changed) {
            return false;
        }
        // a foreign line saved without an exchange rate gets today's, so the saved company-currency total is right too
        foreach ($lines as &$line) {
            $cur = strtoupper((string) ($line['currency'] ?? $base));
            if ($cur !== $base && EnquiryCarrierRate::noRate($line['ex_rate'] ?? null)) {
                $line['ex_rate'] = \App\Services\Common\ExchangeRate::rate($cur, $base) ?: ($line['ex_rate'] ?? 1);
            }
        }
        unset($line);
        [$lines, $freight, $other] = EnquiryCarrierRate::totalLines($lines, $base);
        $rate->update(['lines' => $lines, 'freight_total' => $freight, 'other_total' => $other, 'cost_total' => round($freight + $other, 2)]);

        return true;
    }

    /**
     * The email a rate was read from, to read it again: header from mail_messages, text from the mailbox (fresh) or else the text
     * saved with the rate. Attachments are not fetched again. Null when nothing is left to read.
     */
    private function rateMessage(EnquiryCarrierRate $rate, array $rateIds): ?array
    {
        $row = DB::table('mail_messages')->where('company_id', $rate->company_id)->where('related_type', EnquiryCarrierRate::class)
            ->whereIn('related_id', $rateIds)->orderBy('id')->first();
        $text = str_replace("\r", '', (string) $rate->note);
        $cut = strpos($text, "\n\n");
        $saved = $cut === false ? '' : trim(substr($text, $cut + 2));
        // the saved text starts "From email: <subject>" then "From: Name <address>"
        $fromLine = (string) (explode("\n", $text)[1] ?? '');
        $from = preg_match('/<([^>]+@[^>]+)>/', $fromLine, $m) ? $m[1] : null;
        $fromName = preg_match('/^[^:]+:\s*(.*?)\s*</', $fromLine, $m) ? trim($m[1]) : null;

        $message = [
            'id' => $row->message_id ?? '', 'subject' => $row->subject ?? trim(preg_replace('/^[^:]+:\s*/', '', (string) strtok($text, "\n"))),
            'from_email' => $row->from_email ?? $from, 'from_name' => $row->from_name ?? ($fromName ?: null), 'received_at' => $row->received_at ?? $rate->created_at?->toIso8601String(),
            'body' => nl2br(e($saved)), 'attachments' => [],
        ];
        if ($row) {
            try {
                $settings = MailSettings::all((int) $rate->company_id);
                if (MailSettings::isConfigured($settings)) {
                    $box = array_merge($settings, array_filter(['mailbox' => $row->mailbox, 'folder' => $row->folder]));
                    if ($found = $this->readers->for($box)->find($box, (string) $row->message_id)) {
                        $message['body'] = $found['body'];
                    }
                }
            } catch (\Throwable $e) {
                // the mailbox is not reachable now: the saved text is read instead
            }
        }

        return trim(strip_tags((string) $message['body'])) === '' ? null : $message;
    }

    /** The unit prices of a rate's lines, sorted: two rates of one agent with the same list are the same offer. */
    private static function unitPrices(array $lines): array
    {
        return collect($lines)->map(fn ($l) => round((float) ($l['rate'] ?? 0), 2))->filter()->sort()->values()->all();
    }

    /**
     * The AI's lines of one alternative made ready to save: per-kg / per-cbm / per-W/M lines multiplied by the cargo, currencies and
     * today's exchange rates filled in. [lines, freight total, other total, has a foreign line, units with no cargo to multiply by].
     */
    private function prepareLines(array $aiLines, array $cargo, string $base): array
    {
        $x = ['lines' => $aiLines];
        $foreign = false;
        // a per-kg / per-cbm price is multiplied by the enquiry's cargo, else "USD 8/kg" is compared as a USD 8 total
        $unitQty = ['kg' => $cargo['chargeable_kg'], 'cbm' => $cargo['volume'], 'wm' => $cargo['wm']];
        $perUnitMissing = [];
        foreach ($x['lines'] as &$line) {
            $basis = $line['basis'] ?? 'shipment';
            if ($basis === 'shipment' && EnquiryCarrierRate::saysPerKg((string) $line['description'])) {
                $basis = 'kg';   // "Air freight per KG" read as a flat price
            }
            if (array_key_exists($basis, $unitQty) && (float) $line['qty'] === 1.0) {
                if ($unitQty[$basis]) {
                    $line['qty'] = $unitQty[$basis];
                } else {
                    $perUnitMissing[$basis] = true;
                }
            }
            unset($line['basis']);
            $line['currency'] = strtoupper($line['currency'] ?: $base);
            if ($line['currency'] !== $base) {
                $foreign = true;
                // a rate read from an email carries no exchange rate: use today's, or leave it for the person to enter
                $line['ex_rate'] = \App\Services\Common\ExchangeRate::rate($line['currency'], $base);
            }
        }
        unset($line);
        [$lines, $freight, $other] = EnquiryCarrierRate::totalLines($x['lines'], $base);

        return [$lines, $freight, $other, $foreign, $perUnitMissing];
    }

    /** One rate (waiting for a person to confirm it) from one alternative of an agent's email. */
    private function saveCarrierRate(int $companyId, array $message, int $userId, int $enquiryId, array $x, string $carrier, ?int $agent, float $confidence, array $cargo, string $base): EnquiryCarrierRate
    {
        [$lines, $freight, $other, $foreign, $perUnitMissing] = $this->prepareLines($x['lines'], $cargo, $base);

        $rate = new EnquiryCarrierRate([
            'enquiry_id' => $enquiryId,
            'carrier' => $carrier,
            'contact' => $x['contact'], 'mode' => $x['mode'], 'origin' => $x['origin'], 'destination' => $x['destination'],
            'equipment' => $x['equipment'], 'transit_days' => $x['transit_days'], 'frequency' => $x['frequency'],
            'valid_until' => $x['valid_until'],
            'source' => 'Email',
            'note' => $this->rateNote($message, $foreign)
                . ($perUnitMissing ? "\n" . __('Rate is per :unit but the enquiry has no weight / volume: enter the quantity before comparing.', ['unit' => implode(' / ', array_keys($perUnitMissing))]) : ''),
            'lines' => $lines, 'freight_total' => $freight, 'other_total' => $other, 'cost_total' => round($freight + $other, 2),
            'status' => EnquiryCarrierRate::PENDING, 'created_by' => $userId,
            'ai_confidence' => round(min(1, max(0, $confidence)), 2),
            'agent_id' => $agent,
        ]);
        $rate->company_id = $companyId;
        $rate->save();

        return $rate;
    }

    /**
     * The enquiry's cargo for reading an agent's rate: gross kg, cbm, air chargeable kg (volume at 167 kg per cbm, IATA 1:6000)
     * and sea / land W/M (the larger of cbm and tonnes). Null where the enquiry does not say.
     *
     * @return array{mode: ?string, weight: ?float, volume: ?float, chargeable_kg: ?float, wm: ?float}
     */
    public static function cargoOf(int $enquiryId): array
    {
        $e = DB::table('enquiries')->where('id', $enquiryId)->first(['shipment_mode', 'weight', 'volume']);
        $kg = $e && (float) $e->weight > 0 ? (float) $e->weight : null;
        $cbm = $e && (float) $e->volume > 0 ? (float) $e->volume : null;
        $mode = $e->shipment_mode ?? null;
        $chargeable = $kg || $cbm ? round(max($kg ?? 0, $mode === 'air' ? ($cbm ?? 0) * 167 : 0), 2) : null;
        $wm = $kg || $cbm ? round(max($cbm ?? 0, ($kg ?? 0) / 1000), 3) : null;

        return ['mode' => $mode, 'weight' => $kg, 'volume' => $cbm, 'chargeable_kg' => $chargeable, 'wm' => $wm];
    }

    /** id of the agent agentFor() created during this message (0 = none), so the rate can be linked back to it */
    public int $newAgentId = 0;

    /**
     * The agent of an agent's rate reply. Its email first, then another agent of the same company domain (not for free mail like
     * gmail.com, where two addresses are two people), else a new agent made from the email and its signature, waiting for a person to
     * confirm it: until then it is not offered in the To list of the enquiry email. The email is unique per company (also in the database),
     * so the same sender never makes two agents.
     */
    public function agentFor(int $companyId, array $message, array $x, int $userId): ?int
    {
        $this->newAgentId = 0;
        $sender = $this->normalizeEmail($message['from_email'] ?? null);
        if (!$sender || !filter_var($sender, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $agents = fn () => DB::table('agents')->where('company_id', $companyId)->whereNull('deleted_at');

        if ($id = $agents()->where('live_email', strtolower($sender))->value('id')) {
            return (int) $id;
        }
        $domain = \App\Models\Sales\Agent::domainOf($sender);
        if ($domain && !in_array($domain, \App\Models\Sales\Agent::FREE_MAIL_DOMAINS, true)
            && ($id = $agents()->where('live_email', 'like', '%@' . addcslashes($domain, '%_\\'))->orderBy('id')->value('id'))) {
            return (int) $id;
        }

        $name = $x['carrier'] ?? null;
        if (!$name || strtolower($name) === $sender) {
            // no company name read: the domain's first part ("maersk" of maersk.com), else the sender's own name
            $name = $domain && !in_array($domain, \App\Models\Sales\Agent::FREE_MAIL_DOMAINS, true)
                ? Str::title(explode('.', $domain)[0]) : (trim((string) ($message['from_name'] ?? '')) ?: $sender);
        }
        // the country as the agent form lists it (United Arab Emirates, not UAE / uae)
        $country = $x['country'] ?? null;
        if ($country) {
            $short = ['uae' => 'United Arab Emirates', 'usa' => 'United States', 'us' => 'United States', 'uk' => 'United Kingdom', 'ksa' => 'Saudi Arabia'];
            $country = $short[strtolower(trim($country))] ?? $country;
            $country = collect(countries())->first(fn ($c) => strcasecmp($c, trim($country)) === 0) ?? $country;
        }
        try {
            $id = DB::table('agents')->insertGetId([
                'company_id' => $companyId, 'user_id' => $userId,
                'name' => Str::limit(trim($name), 150, ''),
                'email' => $sender,
                'contact_person' => Str::limit(trim((string) ($x['contact'] ?? '') ?: (string) ($message['from_name'] ?? '')), 120, '') ?: null,
                'phone' => $x['phone'] ?? null, 'country' => $country, 'city' => $x['city'] ?? null,
                'notes' => Str::limit(__('Created automatically from an email') . ': ' . trim((string) ($message['subject'] ?? '')), 500, ''),
                'is_active' => 1, 'source' => 'email', 'needs_review' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // another run created it a moment ago
            return ($id = $agents()->where('live_email', strtolower($sender))->value('id')) ? (int) $id : null;
        }
        $this->newAgentId = (int) $id;

        return (int) $id;
    }

    /** The note of an auto-fetched rate: the subject, who wrote it and the agent's whole email as plain text. */
    private function rateNote(array $message, bool $foreign): string
    {
        $text = EnquiryExtractor::plainText((string) ($message['body'] ?? '')) ?: strip_tags((string) ($message['preview'] ?? ''));
        $head = __('From email') . ': ' . trim((string) ($message['subject'] ?? ''));
        $from = trim((string) ($message['from_name'] ?? '') . ' <' . ($message['from_email'] ?? '') . '>');
        $note = $head . "\n" . __('From') . ': ' . $from . ($foreign ? "\n" . __('Check the exchange rates') : '') . "\n\n" . trim($text);

        return Str::limit($note, 40000, '…');
    }

    private function isAutomatic(?string $from, string $subject): bool
    {
        if ($from && preg_match('/^(no[-_.]?reply|do[-_.]?not[-_.]?reply|donotreply|mailer-daemon|postmaster|notifications?|bounce[sd]?)@/i', $from)) {
            return true;
        }

        return (bool) preg_match('/^\s*(automatic reply|auto[- ]?reply|autoreply|out of office|undeliverable|delivery (status|has failed)|mail delivery|read:|accepted:|declined:|tentative:)/i', $subject);
    }

    /** One key for "the same enquiry": the company's reference in the subject (AL/11/263524), else the subject text. */
    private function threadKey(string $subject): ?string
    {
        $key = EnquiryExtractor::reference($subject) ?: EnquiryExtractor::normalizedSubject($subject);

        return $key !== '' ? Str::limit(Str::lower($key), 190, '') : null;
    }

    /** Row number of the enquiry already made from the same reference / subject, if any (and still there). */
    private function duplicateOf(int $companyId, ?string $threadKey): ?string
    {
        if (!$threadKey) {
            return null;
        }
        $row = DB::table('mail_messages')->where('company_id', $companyId)->where('thread_key', $threadKey)
            ->where('detected_type', 'enquiry')->whereNotNull('related_id')->orderBy('id')->first(['related_id']);
        if (!$row) {
            return null;
        }

        return DB::table('enquiries')->where('company_id', $companyId)->where('id', $row->related_id)->whereNull('deleted_at')->value('row_no');
    }

    private function conversationHandled(int $companyId, ?string $conversationId): bool
    {
        if (!$conversationId) {
            return false;
        }

        return DB::table('mail_messages')->where('company_id', $companyId)->where('conversation_id', $conversationId)
            ->where('detected_type', 'enquiry')->exists();
    }

    private ?string $lastNote = null;

    private array $activityCache = [];

    private array $numberCache = [];

    private function createEnquiry(int $companyId, array $settings, array $message, int $userId, array $mailboxes = [], array $aiX = []): ?Enquiry
    {
        $this->lastNote = null;
        $email = $this->normalizeEmail($message['from_email'] ?? null);
        $name = trim((string) ($message['from_name'] ?? ''));
        $subject = trim((string) ($message['subject'] ?? '')) ?: __('No subject');

        $x = app(EnquiryExtractor::class)->extract($subject, (string) ($message['body'] ?? $message['preview'] ?? ''));
        // the AI's reading comes first; what it did not find is filled from the rule-based reading of the subject / body
        foreach ($aiX as $key => $value) {
            if (!blank($value) && array_key_exists($key, $x)) {
                $x[$key] = $value;
            }
        }
        $customerName = $aiX['customer_name'] ?? null;

        // the department (and with it the mode) comes from the settings; the email's own mode picks a department of that mode
        $activity = $this->activity($companyId, (int) ($settings['default_activity_id'] ?? 0), $x['mode']);
        if (!$activity) {
            $this->lastNote = __('No department found. Add a department in Masters or choose a default department in Auto Mail Detect.');

            return null;
        }

        // the customer the quote is for, when the AI found its name and it is one of the company's customers
        $customerId = $customerName
            ? (int) DB::table('customers')->where('company_id', $companyId)->whereNull('deleted_at')
                ->whereRaw('LOWER(name_en) = ?', [mb_strtolower($customerName)])->orderBy('id')->value('id')
            : 0;
        if (!$customerId && $email) {
            $customerId = (int) DB::table('customers')->where('company_id', $companyId)->whereNull('deleted_at')
                ->whereRaw('LOWER(email) = ?', [$email])->orderBy('id')->value('id');
        }
        $prospectId = 0;

        if (!$customerId && $email) {
            $prospectId = (int) DB::table('prospects')->where('company_id', $companyId)->whereNull('deleted_at')
                ->whereRaw('LOWER(email) = ?', [$email])->orderBy('id')->value('id');
        }
        if (!$customerId && !$prospectId) {
            $prospectId = $this->createProspect($companyId, $userId, $email, $name);
        }

        // a colleague who sends the enquiry from the company's own domain is the pricing executive handling it
        $handledBy = $email
            ? (int) DB::table('users')->where('company_id', $companyId)->whereRaw('LOWER(email) = ?', [$email])->value('id')
            : 0;

        $next = $this->nextNumber('enquiries:' . $companyId, fn () => DB::table('enquiries')->where('company_id', $companyId)->max('unique_row_no'));
        $from = trim(($message['from_name'] ?? '') . ' <' . ($message['from_email'] ?? '') . '>');
        $text = Str::limit(EnquiryExtractor::plainText((string) ($message['body'] ?? '')) ?: trim(strip_tags((string) ($message['preview'] ?? ''))), 3000);

        // a department chosen in the settings decides the mode (as on the enquiry form); otherwise the email's own mode
        $mode = !empty($settings['default_activity_id']) ? ($activity->mode ?: 'sea') : ($x['mode'] ?: ($activity->mode ?: 'sea'));
        $mode = in_array($mode, ['air', 'sea', 'road', 'rail'], true) ? $mode : 'sea';

        $enquiry = new Enquiry();
        $enquiry->unique_row_no = $next;
        $enquiry->row_no = 'ENQ' . sprintf('%03d', $next);
        $enquiry->customer_id = $customerId ?: null;
        $enquiry->prospect_id = $customerId ? null : ($prospectId ?: null);
        $enquiry->shipment_mode = $mode;
        $enquiry->shipment_category = $x['category'];
        $enquiry->incoterm = $x['incoterm'];
        $enquiry->pol = $x['pol'];
        $enquiry->pod = $x['pod'];
        $enquiry->weight = $x['weight'];
        $enquiry->volume = $x['volume'];
        $enquiry->place_of_receipt = $x['place_of_receipt'];
        $enquiry->shipper = $x['shipper'];
        $enquiry->pickup_date = $x['pickup_date'];
        $enquiry->reference_no = $x['reference'];
        $enquiry->commodity = $x['commodity'];
        $enquiry->service_type = $x['service_type'];
        $enquiry->origin_city = $x['origin'];
        $enquiry->destination_city = $x['destination'];
        $enquiry->activity_id = (int) $activity->id;
        $enquiry->status = EnquiryEnum::PENDING->value;
        $enquiry->remark = trim(
            __('Auto generated enquiry from email') . '. '
            . __('Subject') . ': ' . $subject . ' | ' . __('From') . ': ' . $from
            . ($x['route'] && !$x['pol'] && !$x['pod'] ? "\n" . __('Route') . ': ' . $x['route'] : '')
            . ($customerName && !$customerId ? "\n" . __('Customer') . ': ' . $customerName : '')
            . ($text !== '' ? "\n\n" . $text : '')
        );
        $enquiry->services = null;
        $enquiry->salesperson_id = null;
        $enquiry->handled_by = $handledBy ?: null;
        $enquiry->user_id = $userId;
        $enquiry->company_id = $companyId;
        $enquiry->save();

        // the containers asked for
        if ($x['category'] === 'container' && $x['containers']) {
            DB::table('enquiry_subs')->insert(array_map(fn ($c) => [
                'enquiry_id' => $enquiry->id,
                'type' => 'container',
                'container_type' => $c['type'],
                'container_size' => $c['size'],
                'container_quantity' => $c['quantity'],
                'container_hazardous' => 0,
            ], $x['containers']));
        }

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

    private function activity(int $companyId, int $preferredId, ?string $mode = null): ?object
    {
        $cacheKey = 'default:' . $companyId . ':' . ($preferredId ?: ($mode ?: ''));
        if (array_key_exists($cacheKey, $this->activityCache)) {
            return $this->activityCache[$cacheKey];
        }

        $shared = fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id');

        if ($preferredId) {
            $activity = DB::table('logistic_activities')->where('id', $preferredId)->where($shared)->whereNull('deleted_at')->first();
            if ($activity) {
                return $this->activityCache[$cacheKey] = $activity;
            }
        }
        if ($mode) {
            // a freight department of that mode when there is one (an enquiry is a request for a freight price)
            $byMode = DB::table('logistic_activities')->where($shared)->where('mode', $mode)->whereNull('deleted_at')
                ->orderByRaw("CASE WHEN LOWER(name) LIKE '%freight%' THEN 0 ELSE 1 END")->orderBy('id')->first();
            if ($byMode) {
                return $this->activityCache[$cacheKey] = $byMode;
            }
        }

        return $this->activityCache[$cacheKey] = DB::table('logistic_activities')->where($shared)->whereNull('deleted_at')->orderBy('id')->first();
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
        $haystack = str_replace('bill of lading', '', $haystack);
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
            'mailbox' => Str::limit((string) ($message['mailbox'] ?? $settings['mailbox'] ?? ''), 255, ''),
            'conversation_id' => Str::limit((string) ($message['conversation_id'] ?? ''), 255, '') ?: null,
            'thread_key' => $this->threadKey((string) ($message['subject'] ?? '')),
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
