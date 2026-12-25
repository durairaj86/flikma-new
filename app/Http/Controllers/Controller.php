<?php

namespace App\Http\Controllers;

use App\Models\Master\PeriodClosing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    /*public static function companySessionCache()
    {
        $cache = cacheName();
        $cacheResponse = $cache->getData(true);
        if ($cacheResponse['status'] == 'logout') {
            Auth::logout();
            session()->invalidate();
            session()->regenerateToken();
            return redirect()->route('login');
        }
        return $cache;
    }*/

    /**
     * An invoice, collection or payment is in the currency set on its customer / supplier (Customer / Supplier module);
     * it is never chosen per document, so a different one posted from a form is refused.
     */
    protected function assertPartyCurrency(string $partyClass, $partyId, ?string $currency): void
    {
        $party = $partyId ? $partyClass::find($partyId) : null;
        // "Allow other currencies" on the party: its currency is only the default, the document may be in another one
        // a supplier and a customer always may use another currency (the party's own currency is only the starting one)
        if ($party && ($party instanceof \App\Models\Supplier\Supplier || $party instanceof \App\Models\Customer\Customer || !empty($party->allow_multi_currency))) {
            return;
        }
        $partyCurrency = strtoupper((string) ($party->currency ?? ''));
        if ($partyCurrency !== '' && strtoupper((string) $currency) !== $partyCurrency) {
            throw ValidationException::withMessages(['currency' => __('The currency is set on the :party (:cur). Change it there, not on the document.', ['party' => $party instanceof \App\Models\Supplier\Supplier ? __('supplier') : __('customer'), 'cur' => $partyCurrency])]);
        }
    }

    /** A document in the company's own currency has no exchange rate: it is always 1 (a hand-typed 2 would double every amount). */
    protected function assertBaseRate(?string $currency, $rate): void
    {
        $base = strtoupper((string) (authUserCompany()->base_currency ?: 'SAR'));
        if (strtoupper((string) $currency) !== $base) {
            return;
        }
        if (abs((float) str_replace(',', '', (string) $rate) - 1) > 0.0000005) {
            throw ValidationException::withMessages(['currency_rate' => __('The document is in the company currency (:cur), so the exchange rate must be 1.', ['cur' => $base])]);
        }
    }

    /**
     * A payment / collection settles invoices in ITS OWN currency: for a party that may use other currencies, every ticked
     * invoice must be in the currency of the document (a USD bill is paid in USD, a SAR bill in SAR, never in one payment).
     * Parties with one currency are not checked here (their invoices are all in it).
     */
    protected function assertInvoicesInCurrency(string $partyClass, $partyId, string $invoiceTable, array $invoiceIds, ?string $currency, string $field = 'currency'): void
    {
        $party = $partyId ? $partyClass::find($partyId) : null;
        if (!$party || (empty($party->allow_multi_currency) && !$party instanceof \App\Models\Supplier\Supplier && !$party instanceof \App\Models\Customer\Customer) || !$invoiceIds) {
            return;
        }
        $other = \Illuminate\Support\Facades\DB::table($invoiceTable)->whereIn('id', $invoiceIds)
            ->whereRaw('UPPER(currency) <> ?', [strtoupper((string) $currency)])->pluck('currency')->unique()->values();
        if ($other->isNotEmpty()) {
            throw ValidationException::withMessages([$field => __('The ticked invoices are in :other but this document is in :cur. Settle invoices of one currency at a time, in that currency.', ['other' => $other->map(fn ($c) => strtoupper((string) $c))->implode(', '), 'cur' => strtoupper((string) $currency)])]);
        }
    }

    /**
     * Set common base columns for any model.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @param int|null $companyId
     * @return void
     */
    /** A row of the shared list (company_id NULL) is used by every company: nobody may change it, only add their own. */
    protected function refuseShared($model): ?\Illuminate\Http\JsonResponse
    {
        if ($model && $model->exists && $model->company_id === null) {
            $message = __('This entry is part of the shared list used by every company and cannot be changed. Add your own entry instead.');

            return response()->json(['status' => 'error', 'message' => $message, 'errors' => ['shared' => [$message]]], 422);
        }

        return null;
    }

    protected function setBaseColumns($model, $companyId = null): void
    {
        $model->user_id = Auth::id();
        $model->company_id = $companyId ?? (Auth::user()->company_id ?? null);
    }

    /**
     * Guard a financial transaction's date against Period Closing. Call
     * this after validation, before save, in any controller that posts to
     * the ledger (invoices, payments, collections, journal vouchers, credit
     * notes) — throws the same shape of error `$request->validate()` would,
     * so existing AJAX error handling on the frontend needs no changes.
     *
     * @param string $date
     * @param string $field The form field name to attach the error to.
     * @throws ValidationException
     */
    protected function assertPeriodOpen($date, string $field = 'date'): void
    {
        if (!PeriodClosing::isLocked($date)) {
            return;
        }

        $lockedThrough = PeriodClosing::lockedThroughDate()->format('d-m-Y');

        throw ValidationException::withMessages([
            $field => "This date falls within a closed accounting period (locked through {$lockedThrough}). Contact your administrator to reopen the period before saving.",
        ]);
    }

    /**
     * A blocked customer / supplier gets no new business documents (enquiry, quotation, job, invoice / bill), drafts made before
     * the block included; receiving or paying what is owed (collections, payments, notes) stays open. Refused with the saved reason.
     * @throws ValidationException
     */
    protected function assertPartyNotBlocked(string $kind, $partyId, string $field = null): void
    {
        if (!$partyId) {
            return;
        }
        [$model, $blocked, $field] = $kind === 'supplier'
            ? [\App\Models\Supplier\Supplier::class, \App\Enums\SupplierStatusEnum::BLOCKED->value, $field ?? 'supplier']
            : [\App\Models\Customer\Customer::class, \App\Enums\CustomerStatusEnum::BLOCKED->value, $field ?? 'customer'];
        $party = $model::whereKey((int) $partyId)->first(['id', 'name_en', 'status', 'status_reason']);
        if ($party && (int) $party->status === $blocked) {
            throw ValidationException::withMessages([$field => trim(__(':name is blocked, so no new documents can be made for it.', ['name' => $party->name_en])
                . ($party->status_reason ? ' ' . __('Reason: :r', ['r' => $party->status_reason]) : '') . ' ' . __('Unblock it first if this is intended.'))]);
        }
    }

    /**
     * The bank / cash account money is received into or paid from (collection, payment, refund): an active cash or bank posting
     * account of this company. A group such as 1120 Bank Accounts cannot take entries, and nothing else may stand in for the bank.
     * Empty is fine (an entry settled only from credit / advance has no bank line).
     * @throws ValidationException
     */
    protected function assertCashBankAccounts($accountIds, string $field = 'account'): void
    {
        foreach (collect((array) $accountIds)->filter(fn ($id) => filled($id)) as $id) {
            if (!\App\Models\Finance\Account\Account::query()->active()->posting()->cashOrBank()->whereKey((int) $id)->exists()) {
                throw ValidationException::withMessages([$field => __('Choose a cash or bank account (a group account such as Bank Accounts cannot take entries).')]);
            }
        }
    }

    /**
     * The account chosen on each line of an invoice / note / expense. The poster adds the receivable / payable, VAT and
     * cash-bank lines itself, so a line may not use those (an income line on the bank account was posted as cash), nor a
     * group account. Empty lines are fine (the poster falls back to its default account).
     * @throws ValidationException
     */
    protected function assertLineAccounts($accountIds, string $field = 'account'): void
    {
        $ids = collect((array) $accountIds)->filter(fn ($id) => filled($id))->map(fn ($id) => (int) $id);
        if ($ids->isEmpty()) {
            return;
        }
        $accounts = \App\Models\Finance\Account\Account::whereIn('id', $ids->unique())->get(['id', 'code', 'name', 'is_last'])->keyBy('id');
        $blocked = \App\Models\Finance\Account\Account::blockedOnDocumentLines();
        foreach ($ids as $n => $id) {
            $a = $accounts->get($id);
            if (!$a || !(int) $a->is_last || in_array($id, $blocked, true)) {
                throw ValidationException::withMessages([$field => __('Line :n: the account :account cannot be used on a document line (cash / bank, receivable, payable, VAT, sales discount or a group account).',
                    ['n' => $n + 1, 'account' => $a ? trim($a->code . ' ' . $a->name) : '#' . $id])]);
            }
        }
    }

    /**
     * Approving a document, or taking an approved one back (draft / cancel), writes or removes ledger entries on its
     * date: refused (422) when that date is in a closed period. Returns null when the change may go ahead.
     */
    protected function refuseInClosedPeriod($date, $previousStatus, $newStatus, int $approved): ?\Illuminate\Http\JsonResponse
    {
        $touchesLedger = (int) $newStatus === $approved || (int) $previousStatus === $approved;
        if (!$touchesLedger || (int) $newStatus === (int) $previousStatus || !PeriodClosing::isLocked($date)) {
            return null;
        }
        $lockedThrough = PeriodClosing::lockedThroughDate()->format('d-m-Y');

        return response()->json([
            'status' => 'error',
            'message' => __('This document is dated in a closed accounting period (locked through :date). Reopen the period to change its status.', ['date' => $lockedThrough]),
        ], 422);
    }
}
