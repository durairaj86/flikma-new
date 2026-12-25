<?php

namespace App\Services\TeamChat;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Flikma records a person may link in the team chat with # : jobs, quotations and every job document in job_links
 * (invoices, credit notes, collections, payments, proformas). Only the person's company and only what they may view
 * (userCan), always re-read by type + id, so a chat card never carries a made-up or forbidden document.
 * Same types, numbers and ?open= links as the FlikmaChat phone app (app/Services/OfficialDocuments there), so both show the same card.
 */
class ChatDocuments
{
    /** type => [label, right, list path (opened with ?open=id), icon] */
    public const TYPES = [
        'job' => ['Job', 'operations.jobs', '/operation/jobs', 'bi-truck'],
        'quotation' => ['Quotation', 'sales.quotations', '/sales/quotations', 'bi-file-earmark-text'],
        'customer_invoice' => ['Customer invoice', 'finances.customer-invoices', '/invoice/customer', 'bi-receipt'],
        'supplier_invoice' => ['Supplier invoice', 'finances.supplier-invoices', '/invoice/supplier', 'bi-receipt-cutoff'],
        'credit_note' => ['Credit note', 'finances.credit-notes', '/adjustment/credit-note', 'bi-file-earmark-minus'],
        'proforma' => ['Proforma invoice', 'finances.proforma', '/invoice/proforma', 'bi-file-earmark-ruled'],
        'collection' => ['Collection', 'transactions.collections', '/transaction/collections', 'bi-cash-coin'],
        'payment' => ['Payment', 'transactions.payments', '/transaction/payments', 'bi-wallet2'],
    ];

    private ?array $allowed = null;

    private ?string $currency = null;

    public function __construct(private User $user)
    {
    }

    public function allowedTypes(): array
    {
        return $this->allowed ??= array_keys(array_filter(self::TYPES, fn ($t) => userCan($t[1], 'view', $this->user)));
    }

    /** Records whose number or party matches $q (at most $limit). */
    public function search(string $q, int $limit = 20): array
    {
        $allowed = $this->allowedTypes();
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $out = [];

        if (in_array('job', $allowed, true)) {
            $this->jobs()->where(fn ($x) => $x->where('j.row_no', 'like', $like)->orWhere('j.job_no', 'like', $like)->orWhere('c.name_en', 'like', $like))
                ->orderByDesc('j.id')->limit(8)->get()
                ->each(function ($j) use (&$out) { $out[] = $this->jobCard($j); });
        }
        if (in_array('quotation', $allowed, true)) {
            $this->quotations()->where(fn ($x) => $x->where('q.row_no', 'like', $like)->orWhere('c.name_en', 'like', $like))
                ->orderByDesc('q.id')->limit(8)->get()
                ->each(function ($r) use (&$out) { $out[] = $this->card('quotation', $r->id, $r->row_no ?: '#' . $r->id, (string) $r->name_en); });
        }
        $linkTypes = array_values(array_diff($allowed, ['job', 'quotation']));
        if ($linkTypes) {
            DB::table('job_links')->where('company_id', $this->user->company_id)->whereIn('doc_type', $linkTypes)->where('state', '!=', 'cancelled')
                ->where(fn ($x) => $x->where('doc_no', 'like', $like)->orWhere('party_name', 'like', $like))
                ->orderByDesc('doc_date')->orderByDesc('id')->limit($limit)
                ->get(['doc_type', 'linkable_id', 'doc_no', 'party_name', 'amount', 'state'])
                ->unique(fn ($l) => $l->doc_type . ':' . $l->linkable_id)
                ->each(function ($l) use (&$out) { $out[] = $this->linkCard($l); });
        }

        return array_slice($out, 0, $limit);
    }

    /** One record, checked for company and right; null when it does not exist or may not be opened. */
    public function find(string $type, int $id): ?array
    {
        if (!in_array($type, $this->allowedTypes(), true)) {
            return null;
        }
        if ($type === 'job') {
            $j = $this->jobs()->where('j.id', $id)->first();

            return $j ? $this->jobCard($j) : null;
        }
        if ($type === 'quotation') {
            $r = $this->quotations()->where('q.id', $id)->first();

            return $r ? $this->card('quotation', $r->id, $r->row_no ?: '#' . $r->id, (string) $r->name_en) : null;
        }
        $l = DB::table('job_links')->where('company_id', $this->user->company_id)->where('doc_type', $type)->where('linkable_id', $id)
            ->first(['doc_type', 'linkable_id', 'doc_no', 'party_name', 'amount', 'state']);

        return $l ? $this->linkCard($l) : null;
    }

    private function jobs()
    {
        return DB::table('jobs as j')->leftJoin('customers as c', fn ($on) => $on->on('c.id', '=', 'j.customer_id')->where('c.company_id', $this->user->company_id))
            ->where('j.company_id', $this->user->company_id)->whereNull('j.deleted_at')
            ->select(['j.id', 'j.row_no', 'j.job_no', 'j.pol', 'j.pod', 'c.name_en']);
    }

    private function quotations()
    {
        return DB::table('quotations as q')->leftJoin('customers as c', fn ($on) => $on->on('c.id', '=', 'q.customer_id')->where('c.company_id', $this->user->company_id))
            ->where('q.company_id', $this->user->company_id)->whereNull('q.deleted_at')
            ->select(['q.id', 'q.row_no', 'c.name_en']);
    }

    private function jobCard($j): array
    {
        return $this->card('job', $j->id, $j->row_no ?: ($j->job_no ?: '#' . $j->id), trim($j->name_en . ' · ' . implode(' → ', array_filter([$j->pol, $j->pod])), ' ·'));
    }

    private function linkCard($l): array
    {
        $this->currency ??= DB::table('companies')->where('id', $this->user->company_id)->value('base_currency') ?: 'SAR';

        return $this->card($l->doc_type, $l->linkable_id, $l->doc_no ?: __('Draft'),
            trim($l->party_name . ' · ' . $this->currency . ' ' . number_format((float) $l->amount, 2) . ($l->state === 'draft' ? ' · ' . __('Draft') : ''), ' ·'));
    }

    private function card(string $type, int $id, string $no, string $sub): array
    {
        [$label, , $path, $icon] = self::TYPES[$type];

        return ['type' => $type, 'id' => (int) $id, 'label' => __($label), 'no' => $no, 'sub' => $sub, 'icon' => $icon, 'url' => url($path . '?open=' . $id)];
    }
}
