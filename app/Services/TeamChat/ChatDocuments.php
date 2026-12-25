<?php

namespace App\Services\TeamChat;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Flikma records a person may link in the team chat ("/" picks a module, "#" searches all): jobs, customers, quotations and
 * every job document in job_links (invoices, credit notes, collections, payments, proformas). Only the person's company and
 * only what they may view (userCan), always re-read by type + id, so a chat card never carries a made-up or forbidden record.
 * Same types, numbers and links as the FlikmaChat phone app (app/Services/OfficialDocuments there), so both show the same card.
 */
class ChatDocuments
{
    /** type => [label, right, path (ending "/" = path + id, otherwise list path + ?open=id), icon]; also the order of the "/" menu */
    public const TYPES = [
        'job' => ['Job', 'operations.jobs', '/operation/jobs', 'bi-truck'],
        'customer' => ['Customer', 'customers.list', '/customers/', 'bi-person-vcard'],
        'quotation' => ['Quotation', 'sales.quotations', '/sales/quotations', 'bi-file-earmark-text'],
        'customer_invoice' => ['Customer invoice', 'finances.customer-invoices', '/invoice/customer', 'bi-receipt'],
        'supplier_invoice' => ['Supplier invoice', 'finances.supplier-invoices', '/invoice/supplier', 'bi-receipt-cutoff'],
        'collection' => ['Collection', 'transactions.collections', '/transaction/collections', 'bi-cash-coin'],
        'payment' => ['Payment', 'transactions.payments', '/transaction/payments', 'bi-wallet2'],
        'credit_note' => ['Credit note', 'finances.credit-notes', '/adjustment/credit-note', 'bi-file-earmark-minus'],
        'proforma' => ['Proforma invoice', 'finances.proforma', '/invoice/proforma', 'bi-file-earmark-ruled'],
    ];

    private const OWN_TABLE = ['job', 'customer', 'quotation'];

    private ?array $allowed = null;

    private ?string $currency = null;

    public function __construct(private User $user)
    {
    }

    public function allowedTypes(): array
    {
        return $this->allowed ??= array_keys(array_filter(self::TYPES, fn ($t) => userCan($t[1], 'view', $this->user)));
    }

    /** The "/" menu: modules the person may open, in menu order. */
    public function modules(): array
    {
        return array_map(fn ($type) => ['type' => $type, 'label' => __(self::TYPES[$type][0]), 'icon' => self::TYPES[$type][3]], $this->allowedTypes());
    }

    /**
     * Records matching $q by number or party. With $type only that module, and an empty $q lists its latest records
     * (so picking "Job" in the "/" menu shows recent jobs straight away).
     */
    public function search(?string $q, ?string $type = null, int $limit = 20): array
    {
        $types = $type ? array_values(array_intersect([$type], $this->allowedTypes())) : $this->allowedTypes();
        $q = trim((string) $q);
        if (!$types || ($q === '' && !$type)) {
            return [];
        }
        $like = $q === '' ? null : '%' . addcslashes($q, '%_\\') . '%';
        $per = $type ? $limit : 8;
        $out = [];

        if (in_array('job', $types, true)) {
            $this->jobs()->when($like, fn ($w) => $w->where(fn ($x) => $x->where('j.row_no', 'like', $like)->orWhere('j.job_no', 'like', $like)->orWhere('c.name_en', 'like', $like)))
                ->orderByDesc('j.id')->limit($per)->get()
                ->each(function ($j) use (&$out) { $out[] = $this->jobCard($j); });
        }
        if (in_array('customer', $types, true)) {
            $this->customers()->when($like, fn ($w) => $w->where(fn ($x) => $x->where('name_en', 'like', $like)->orWhere('name_ar', 'like', $like)
                ->orWhere('row_no', 'like', $like)->orWhere('phone', 'like', $like)))
                ->orderBy($like ? 'name_en' : 'id', $like ? 'asc' : 'desc')->limit($per)->get()
                ->each(function ($c) use (&$out) { $out[] = $this->customerCard($c); });
        }
        if (in_array('quotation', $types, true)) {
            $this->quotations()->when($like, fn ($w) => $w->where(fn ($x) => $x->where('q.row_no', 'like', $like)->orWhere('c.name_en', 'like', $like)))
                ->orderByDesc('q.id')->limit($per)->get()
                ->each(function ($r) use (&$out) { $out[] = $this->quotationCard($r); });
        }
        $linkTypes = array_values(array_diff($types, self::OWN_TABLE));
        if ($linkTypes) {
            DB::table('job_links')->where('company_id', $this->user->company_id)->whereIn('doc_type', $linkTypes)->where('state', '!=', 'cancelled')
                ->when($like, fn ($w) => $w->where(fn ($x) => $x->where('doc_no', 'like', $like)->orWhere('party_name', 'like', $like)))
                ->orderByDesc('doc_date')->orderByDesc('id')->limit($limit * 2)
                ->get(['doc_type', 'linkable_id', 'doc_no', 'doc_date', 'party_name', 'amount', 'state'])
                ->unique(fn ($l) => $l->doc_type . ':' . $l->linkable_id)->take($limit)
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
        if ($type === 'customer') {
            $c = $this->customers()->where('id', $id)->first();

            return $c ? $this->customerCard($c) : null;
        }
        if ($type === 'quotation') {
            $r = $this->quotations()->where('q.id', $id)->first();

            return $r ? $this->quotationCard($r) : null;
        }
        $l = DB::table('job_links')->where('company_id', $this->user->company_id)->where('doc_type', $type)->where('linkable_id', $id)
            ->first(['doc_type', 'linkable_id', 'doc_no', 'doc_date', 'party_name', 'amount', 'state']);

        return $l ? $this->linkCard($l) : null;
    }

    private function jobs()
    {
        return DB::table('jobs as j')->leftJoin('customers as c', fn ($on) => $on->on('c.id', '=', 'j.customer_id')->where('c.company_id', $this->user->company_id))
            ->where('j.company_id', $this->user->company_id)->whereNull('j.deleted_at')
            ->select(['j.id', 'j.row_no', 'j.job_no', 'j.job_date', 'j.created_at', 'j.pol', 'j.pod', 'c.name_en']);
    }

    private function customers()
    {
        return DB::table('customers')->where('company_id', $this->user->company_id)->whereNull('deleted_at')
            ->select(['id', 'row_no', 'name_en', 'city_en', 'city', 'phone']);
    }

    private function quotations()
    {
        return DB::table('quotations as q')->leftJoin('customers as c', fn ($on) => $on->on('c.id', '=', 'q.customer_id')->where('c.company_id', $this->user->company_id))
            ->where('q.company_id', $this->user->company_id)->whereNull('q.deleted_at')
            ->select(['q.id', 'q.row_no', 'q.quotation_date', 'q.created_at', 'q.pol', 'q.pod', 'c.name_en']);
    }

    /** Customer · date · POL → POD */
    private function jobCard($j): array
    {
        return $this->card('job', $j->id, $j->row_no ?: ($j->job_no ?: '#' . $j->id), [$j->name_en, $this->date($j->job_date ?: $j->created_at), $this->route($j->pol, $j->pod)]);
    }

    private function quotationCard($r): array
    {
        return $this->card('quotation', $r->id, $r->row_no ?: '#' . $r->id, [$r->name_en, $this->date($r->quotation_date ?: $r->created_at), $this->route($r->pol, $r->pod)]);
    }

    /** Name as the number line; code · city · phone below. */
    private function customerCard($c): array
    {
        return $this->card('customer', $c->id, (string) ($c->name_en ?: '#' . $c->id), [$c->row_no, $c->city_en ?: $c->city, $c->phone]);
    }

    /** Party · date · amount (· Draft) */
    private function linkCard($l): array
    {
        $this->currency ??= DB::table('companies')->where('id', $this->user->company_id)->value('base_currency') ?: 'SAR';

        return $this->card($l->doc_type, $l->linkable_id, $l->doc_no ?: __('Draft'),
            [$l->party_name, $this->date($l->doc_date), $this->currency . ' ' . number_format((float) $l->amount, 2), $l->state === 'draft' ? __('Draft') : null]);
    }

    private function card(string $type, int $id, string $no, array $details): array
    {
        [$label, , $path, $icon] = self::TYPES[$type];
        $sub = implode(' · ', array_filter(array_map(fn ($v) => trim((string) $v), $details), fn ($v) => $v !== ''));

        return ['type' => $type, 'id' => (int) $id, 'label' => __($label), 'no' => $no, 'sub' => $sub, 'icon' => $icon,
            'url' => url(str_ends_with($path, '/') ? $path . $id : $path . '?open=' . $id)];
    }

    private function date($value): ?string
    {
        if (!$value) {
            return null;
        }
        try {
            return Carbon::parse($value)->format('d-m-Y');
        } catch (\Throwable) {
            return null;
        }
    }

    private function route($pol, $pod): ?string
    {
        return ($pol || $pod) ? trim(($pol ?: '?') . ' → ' . ($pod ?: '?')) : null;
    }
}
