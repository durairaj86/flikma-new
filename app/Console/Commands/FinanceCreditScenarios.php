<?php

namespace App\Console\Commands;

use App\Enums\CollectionEnum;
use App\Enums\CreditNoteEnum;
use App\Enums\DebitNoteEnum;
use App\Enums\PaymentEnum;
use App\Enums\SupplierInvoiceEnum;
use App\Http\Controllers\Finance\Adjustment\CreditNoteController;
use App\Http\Controllers\Finance\Adjustment\DebitNoteController;
use App\Http\Controllers\Finance\Invoice\SupplierInvoiceController;
use App\Http\Controllers\Transaction\CollectionController;
use App\Http\Controllers\Transaction\PaymentController;
use App\Models\Finance\Adjustment\CreditNote;
use App\Models\Finance\Adjustment\DebitNote;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use App\Models\Finance\SupplierInvoice\SupplierInvoice;
use App\Models\Finance\Collection\Collection;
use App\Models\Finance\Payment\Payment;
use App\Services\Finance\LedgerReports;
use App\Services\Finance\PartyAdvance;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Credit / debit note and settlement scenarios on top of the chain test's customer, job and supplier, through the real controllers:
 * a credit note on an unpaid, a part-paid and a fully paid invoice (customer credit), credit used on a later collection, notes
 * larger than the invoice, undoing a note whose credit was used, an overpaid collection (advance) used and refunded, a refund of
 * credit-note credit, a cancelled collection, debit notes on a part-paid and a fully paid bill (supplier credit). After each step the
 * customer / supplier ledger balance is checked against the documents, and at the end the trial balance, statements, aging and
 * finance:reconcile run on the uncommitted data. Everything is rolled back.   php artisan finance:credit-scenarios [--out=path.xlsx]
 */
class FinanceCreditScenarios extends FinanceChainTest
{
    protected $signature = 'finance:credit-scenarios {--out= : report file}';
    protected $description = 'Credit note / debit note / advance / refund scenarios with ledger, statement, aging and reconcile checks (rolled back)';
    protected string $reportTitle = 'Finance credit scenarios (credit notes on unpaid / part-paid / paid invoices, customer credit, advances, refunds, debit notes, supplier credit)';
    protected string $reportPrefix = 'Finance-Credit-Scenarios';

    public function handle(): int
    {
        auth()->loginUsingId(1);
        session(['company_id' => 1]);

        DB::beginTransaction();
        try {
            \App\Services\Finance\FinanceSettings::save(['cost_sheet' => 'off']);
            DB::table('period_closings')->where('company_id', 1)->delete();   // the test dates are in November (rolled back)
            \Illuminate\Support\Facades\Cache::forget('period-closing-lock:1');
            // what finance:reconcile already reports on the company's own data before the scenarios: only new problems count at the end
            $this->baseline = $this->reconcileFails();
            $this->step('Set-up', fn () => $this->customerChain());
            $this->step('Set-up', fn () => $this->supplierChain());
            $this->checks = array_values(array_filter($this->checks, fn ($c) => !$c[4] || $c[0] === 'Set-up'));

            $this->step('S1 credit note on an unpaid invoice', fn () => $this->s1());
            $this->step('S2 credit note on a part-paid invoice', fn () => $this->s2());
            $this->step('S3 too-large credit notes', fn () => $this->s3());
            $this->step('S4 customer credit used on a collection', fn () => $this->s4());
            $this->step('S5 undo a credit note whose credit was used', fn () => $this->s5());
            $this->step('S6 overpaid collection: advance', fn () => $this->s6());
            $this->step('S7 refunds', fn () => $this->s7());
            $this->step('S8 cancel a collection', fn () => $this->s8());
            $this->step('S9 debit note on a fully paid bill', fn () => $this->s9());
            $this->step('S11 USD invoice paid, then a USD credit note at another rate', fn () => $this->s11());
            $this->step('S12 a group account is refused as bank / cash', fn () => $this->s12());
            $this->step('S13 another company\'s customer / supplier is refused', fn () => $this->s13());
            $this->step('S10 books and reports', fn () => $this->s10());
        } finally {
            DB::rollBack();
            \Illuminate\Support\Facades\Cache::forget('period-closing-lock:1');
        }

        $file = $this->report();
        $fail = collect($this->checks)->where(4, false)->count();
        $this->info(count($this->checks) . ' checks, ' . $fail . ' failed. Report: ' . $file . ' (everything rolled back)');
        foreach (collect($this->checks)->where(4, false) as [$area, $name, $exp, $act]) {
            $this->line("  FAIL [$area] $name — expected $exp, got $act");
        }

        return $fail ? 1 : 0;
    }

    /** finance:reconcile check label => failing count, now. */
    private array $baseline = [];

    private function reconcileFails(): array
    {
        // the reporting columns and allocations are filled by the hourly sync jobs on the server: run them first, as the server would
        Artisan::call('finance:sync-columns');
        Artisan::call('finance:sync-allocations');
        Artisan::call('finance:reconcile', ['--company' => 1]);
        $fails = [];
        foreach (explode("\n", Artisan::output()) as $l) {
            if (preg_match('/^FAIL (.+?) \((\d+)\)\s*$/', trim($l), $m)) {
                $fails[$m[1]] = (int) $m[2];
            }
        }

        return $fails;
    }

    // ───────────── helpers ─────────────

    /** Customer / supplier balance on the receivable / payable account, from the approved ledger (debit - credit, company currency). */
    private function ar(): float
    {
        return round((float) DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('f.company_id', 1)
            ->where('s.account_id', self::AR)->where('s.customer_id', $this->ids['customer'])->selectRaw('SUM(s.base_debit - s.base_credit) b')->value('b'), 2);
    }

    private function ap(): float
    {
        return round((float) DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('f.company_id', 1)
            ->where('s.account_id', self::AP)->where('s.supplier_id', $this->ids['supplier'])->selectRaw('SUM(s.base_credit - s.base_debit) b')->value('b'), 2);
    }

    /** What the customer owes on open invoices minus credit and advance held, worked out from the documents (not the ledger). */
    private function docBalance(): float
    {
        $inv = CustomerInvoice::where('customer_id', $this->ids['customer'])->where('status', 3)->get(['grand_total', 'paid_amount']);
        $t = PartyAdvance::totals('customer', $this->ids['customer']);
        $refunds = (float) Collection::where('customer_id', $this->ids['customer'])->where('doc_type', 'refund')->where('status', CollectionEnum::APPROVED->value)->sum('advance_used');

        return round($inv->sum(fn ($i) => (float) $i->grand_total - (float) $i->paid_amount) - ($t['given'] - $t['used']) + 0 * $refunds, 2);
    }

    private function credit(): float
    {
        $m = new \ReflectionMethod(CollectionController::class, 'creditSources');
        $m->setAccessible(true);

        return round((float) $m->invoke(app(CollectionController::class), $this->ids['customer'], null)->sum('available'), 2);
    }

    private function creditNote(string $key, int $invoiceId, float $price, bool $confirm = false, bool $approve = true): array
    {
        $res = $this->send(app(CreditNoteController::class), 'store', array_filter([
            'credit_note_type' => '1', 'invoice_id' => $invoiceId, 'customer' => encodeId($this->ids['customer']), 'credit_note_date' => '2026-11-20',
            'job_id' => $this->ids['job'], 'reason' => self::TAG . ' ' . $key, 'terms' => self::TAG . ' ' . $key, 'description_id' => ['2'],
            'comment' => [self::TAG . ' ' . $key], 'unit_id' => ['1'], 'quantity' => [1], 'unit_price' => [(string) $price], 'tax' => ['STANDARD'],
            'account' => [self::REVENUE], 'confirm_credit' => $confirm ? 1 : null,
        ], fn ($v) => $v !== null));
        $cn = CreditNote::where('terms', self::TAG . ' ' . $key)->latest('id')->first();
        if ($cn && $approve) {
            $this->status(app(CreditNoteController::class), $cn->id, CreditNoteEnum::APPROVED->value);
            $cn->refresh();
            $this->doc('Credit note ' . $key, $cn);
        }

        return [$res, $cn];
    }

    private function tryStore(callable $fn): array
    {
        try {
            return ['ok', $fn()];
        } catch (\Illuminate\Validation\ValidationException $e) {
            return ['refused', collect($e->errors())->flatten()->implode(' ')];
        } catch (\Throwable $e) {
            return ['error', $e->getMessage()];
        }
    }

    private function balanceCheck(string $area, string $when): void
    {
        // an over-settled invoice (customer credit) already counts as a negative open amount in docBalance()
        $this->chk($area, "Customer ledger balance = what the documents say is open, less advance held ($when)", $this->docBalance(), $this->ar());
    }

    // ───────────── customer scenarios ─────────────

    /** S1: unpaid invoice 1,150; credit note 230 → the invoice owes 920, no credit is created, no question is asked. */
    private function s1(): void
    {
        $a = 'S1 credit note on an unpaid invoice';
        $inv = $this->invoice('INV3', '2026-11-13', '2026-12-13', 1000);
        $ar0 = $this->ar();
        [$res, $cn] = $this->creditNote('CN-S1', $inv->id, 200);
        $this->ok($a, 'Saved without asking (it is less than what the invoice owes)', ($res['status'] ?? '') !== 'confirm', json_encode($res));
        $this->chk($a, 'Credit note approved', CreditNoteEnum::APPROVED->value, (int) $cn?->status, 0);
        $this->chk($a, 'Invoice still owes 920 (1,150 − 230)', 920.00, (float) $inv->fresh()->grand_total - (float) $inv->fresh()->paid_amount);
        $this->chk($a, 'Customer balance went down by 230', -230.00, $this->ar() - $ar0);
        $this->chk($a, 'No customer credit created (the chain\'s 230 credit was already used on its COL2)', 0.00, $this->credit());
        $v = DB::table('finance')->where('linked_type', CreditNote::class)->where('linked_id', $cn->id)->first();
        $lines = DB::table('finance_subs')->where('finance_id', $v->id ?? 0)->get();
        $this->chk($a, 'Voucher balances (Dr = Cr)', round((float) $lines->sum('base_debit'), 2), round((float) $lines->sum('base_credit'), 2));
        $this->chk($a, 'Revenue debited 200', 200.00, (float) $lines->where('account_id', self::REVENUE)->sum('base_debit'));
        $this->chk($a, 'Output VAT debited 30', 30.00, (float) $lines->where('account_id', self::VAT_OUT)->sum('base_debit'));
        $this->chk($a, 'Receivable credited 230 for this customer', 230.00, (float) $lines->where('account_id', self::AR)->where('customer_id', $this->ids['customer'])->sum('base_credit'));
        $this->balanceCheck($a, 'after S1');
    }

    /** S2: invoice 1,150, 1,000 collected; credit note 230 → asks, 150 settles the invoice, 80 becomes credit. */
    private function s2(): void
    {
        $a = 'S2 credit note on a part-paid invoice';
        $inv = $this->invoice('INV4', '2026-11-14', '2026-12-14', 1000);
        $this->collect('COL-S2', '2026-11-15', [$inv->id => 1000]);
        $credit0 = $this->credit();
        [$res, $cn] = $this->creditNote('CN-S2', $inv->id, 200, false, false);
        $this->ok($a, 'Asks first: 230 is more than the 150 still owed', ($res['status'] ?? '') === 'confirm', json_encode($res));
        $this->ok($a, 'Nothing saved before the answer', $cn === null);
        [, $cn] = $this->creditNote('CN-S2', $inv->id, 200, true);
        $this->chk($a, 'Invoice fully settled (paid 1,230 of 1,150: 80 over = credit)', 1230.00, (float) $inv->fresh()->paid_amount);
        $this->chk($a, 'Customer credit grew by 80', 80.00, $this->credit() - $credit0);
        $this->balanceCheck($a, 'after S2');
    }

    /** S3: a credit note above the invoice total, and a second one taking the total above it, are refused. */
    private function s3(): void
    {
        $a = 'S3 too-large credit notes';
        $inv = $this->invoice('INV5', '2026-11-16', '2026-12-16', 1000);
        $r = $this->tryStore(fn () => $this->creditNote('CN-S3a', $inv->id, 1200, true));
        $this->ok($a, 'A credit note of 1,380 on an invoice of 1,150 is refused', $r[0] === 'refused', $r[0] . ': ' . (is_string($r[1]) ? $r[1] : ''));
        $this->ok($a, 'Nothing saved', !CreditNote::where('terms', self::TAG . ' CN-S3a')->exists());
        $this->creditNote('CN-S3b', $inv->id, 600, true);
        $r = $this->tryStore(fn () => $this->creditNote('CN-S3c', $inv->id, 500, true));
        $this->ok($a, 'A second note taking the total to 1,265 > 1,150 is refused', $r[0] === 'refused', $r[0] . ': ' . (is_string($r[1]) ? $r[1] : ''));
        $this->balanceCheck($a, 'after S3');
    }

    /** S4: customer credit (230 + 80) used on a new invoice's collection; asking for more than there is is refused. */
    private function s4(): void
    {
        $a = 'S4 customer credit used on a collection';
        $inv = $this->invoice('INV6', '2026-11-17', '2026-12-17', 1000);
        $pool = $this->credit();
        $this->chk($a, 'Credit available = the 80 from S2', 80.00, $pool);
        $r = $this->tryStore(fn () => $this->collect('COL-S4x', '2026-11-18', [$inv->id => 500], [$inv->id => $pool + 100]));
        $this->ok($a, 'Using more credit than available is refused', $r[0] === 'refused', $r[0] . ': ' . (is_string($r[1]) ? $r[1] : ''));
        $this->collect('COL-S4', '2026-11-18', [$inv->id => 1150 - $pool], [$inv->id => $pool]);
        $this->chk($a, 'Invoice fully settled by cash 1,070 + credit 80', 1150.00, (float) $inv->fresh()->paid_amount);
        $this->chk($a, 'No credit left', 0.00, $this->credit());
        $this->balanceCheck($a, 'after S4');
    }

    /** S5: the credit notes whose credit was used cannot be deleted / disapproved (the money already moved to another invoice). */
    private function s5(): void
    {
        $a = 'S5 undo a credit note whose credit was used';
        $cn = CreditNote::where('terms', self::TAG . ' CN-S2')->first();
        $ar0 = $this->ar();
        $del = $this->tryStore(fn () => $this->send(app(CreditNoteController::class), 'delete', [], [$cn->id]));
        $stillThere = CreditNote::whereKey($cn->id)->exists() && (int) CreditNote::find($cn->id)->status === CreditNoteEnum::APPROVED->value;
        $this->ok($a, 'Deleting it is refused (its 80 credit paid part of INV6)', $stillThere, $del[0] . ' ' . json_encode($del[1]));
        $dis = $this->tryStore(fn () => $this->status(app(CreditNoteController::class), $cn->id, CreditNoteEnum::DRAFT->value));
        $this->ok($a, 'Moving it back to draft is refused', (int) CreditNote::find($cn->id)?->status === CreditNoteEnum::APPROVED->value, $dis[0] . ' ' . json_encode($dis[1]));
        $this->chk($a, 'Customer balance unchanged by the attempts', $ar0, $this->ar());
        $this->balanceCheck($a, 'after S5');
    }

    /** S6: collection of 1,500 for an invoice of 1,150 → 350 advance; next invoice uses it. */
    private function s6(): void
    {
        $a = 'S6 overpaid collection: advance';
        $inv = $this->invoice('INV7', '2026-11-19', '2026-12-19', 1000);
        $adv0 = PartyAdvance::available('customer', $this->ids['customer']);
        $this->send(app(CollectionController::class), 'store', [
            'customer' => encodeId($this->ids['customer']), 'collection_date' => '2026-11-20', 'account' => [self::BANK], 'reference_no' => self::TAG,
            'currency' => 'SAR', 'currency_rate' => 1, 'customer_invoice_ids' => [$inv->id], 'invoice_amounts' => [$inv->id => 1150], 'total_received' => 1500,
            'notes' => self::TAG . ' COL-S6',
        ]);
        $c = Collection::where('notes', self::TAG . ' COL-S6')->latest('id')->firstOrFail();
        $this->status(app(CollectionController::class), $c->id, CollectionEnum::APPROVED->value);
        $this->chk($a, 'Collection keeps 350 as advance', 350.00, (float) $c->fresh()->advance_amount);
        $this->chk($a, 'Advance available grew by 350', 350.00, PartyAdvance::available('customer', $this->ids['customer']) - $adv0);
        $bank = (float) DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('f.linked_type', Collection::class)->where('f.linked_id', $c->id)
            ->where('s.account_id', self::BANK)->sum('s.base_debit');
        $this->chk($a, 'Bank debited the full 1,500 received', 1500.00, $bank);
        $this->balanceCheck($a, 'after the overpayment');

        $inv2 = $this->invoice('INV8', '2026-11-21', '2026-12-21', 200);   // 230
        $this->send(app(CollectionController::class), 'store', [
            'customer' => encodeId($this->ids['customer']), 'collection_date' => '2026-11-22', 'account' => [self::BANK], 'reference_no' => self::TAG,
            'currency' => 'SAR', 'currency_rate' => 1, 'customer_invoice_ids' => [$inv2->id], 'invoice_amounts' => [$inv2->id => 230], 'total_received' => 0,
            'notes' => self::TAG . ' COL-S6b',
        ]);
        $c2 = Collection::where('notes', self::TAG . ' COL-S6b')->latest('id')->first();
        if ($c2) {
            $this->status(app(CollectionController::class), $c2->id, CollectionEnum::APPROVED->value);
        }
        $this->chk($a, 'Next invoice (230) settled from the advance, no cash', 230.00, (float) $inv2->fresh()->paid_amount);
        $this->chk($a, 'Advance left 120', 120.00, PartyAdvance::available('customer', $this->ids['customer']) - $adv0);
        $this->balanceCheck($a, 'after using the advance');
    }

    /** S7: refund the 120 advance (works); refund credit-note credit (no refund route exists for it). */
    private function s7(): void
    {
        $a = 'S7 refunds';
        $adv = PartyAdvance::available('customer', $this->ids['customer']);
        $r = $this->tryStore(fn () => $this->send(app(CollectionController::class), 'storeRefund', [
            'customer' => encodeId($this->ids['customer']), 'collection_date' => '2026-11-23', 'account' => [self::BANK], 'amount' => $adv + 50, 'notes' => self::TAG . ' RF-too-much',
        ]));
        $this->ok($a, 'Refunding more than the advance is refused', $r[0] === 'refused' || !Collection::where('notes', self::TAG . ' RF-too-much')->exists(), $r[0]);
        $ar0 = $this->ar();
        $this->send(app(CollectionController::class), 'storeRefund', [
            'customer' => encodeId($this->ids['customer']), 'collection_date' => '2026-11-23', 'account' => [self::BANK], 'amount' => $adv, 'notes' => self::TAG . ' RF1',
        ]);
        $rf = Collection::where('notes', self::TAG . ' RF1')->latest('id')->first();
        if ($rf) {
            $this->status(app(CollectionController::class), $rf->id, CollectionEnum::APPROVED->value);
        }
        $this->ok($a, 'Refund of the 120 advance saved and approved', $rf && (int) $rf->fresh()->status === CollectionEnum::APPROVED->value);
        $this->chk($a, 'Customer balance back up by 120 (Dr receivable, Cr bank)', 120.00, $this->ar() - $ar0);
        $this->chk($a, 'No advance left', 0.00, PartyAdvance::available('customer', $this->ids['customer']));

        // credit from a credit note on a paid invoice: can the customer get it back as money?
        $inv = $this->invoice('INV9', '2026-11-24', '2026-12-24', 100);   // 115
        $this->collect('COL-S7', '2026-11-24', [$inv->id => 115]);
        $this->creditNote('CN-S7', $inv->id, 100, true);                     // 115 credit
        $this->chk($a, 'Credit note on the paid INV9 leaves 115 customer credit', 115.00, $this->credit());
        $r = $this->tryStore(fn () => $this->send(app(CollectionController::class), 'storeRefund', [
            'customer' => encodeId($this->ids['customer']), 'collection_date' => '2026-11-25', 'account' => [self::BANK], 'amount' => 115, 'notes' => self::TAG . ' RF-CN',
        ]));
        $refunded = Collection::where('notes', self::TAG . ' RF-CN')->exists();
        $this->ok($a, 'The 115 credit-note credit can be refunded to the customer', $refunded, $r[0] . ': ' . (is_string($r[1]) ? $r[1] : json_encode($r[1])));
        $this->balanceCheck($a, 'after the refunds');
    }

    /** S8: cancelling an approved collection gives the invoice its open amount back and reverses the bank. */
    private function s8(): void
    {
        $a = 'S8 cancel a collection';
        $inv = $this->invoice('INV10', '2026-11-26', '2026-12-26', 500);   // 575
        $c = $this->collect('COL-S8', '2026-11-26', [$inv->id => 575]);
        $ar0 = $this->ar();
        $res = $this->tryStore(fn () => $this->status(app(CollectionController::class), $c->id, CollectionEnum::DRAFT->value));
        $c->refresh();
        $this->ok($a, 'Approved collection moved back to draft', (int) $c->status === CollectionEnum::DRAFT->value, $res[0] . ' ' . json_encode($res[1]));
        $this->chk($a, 'Invoice open again (paid 0)', 0.00, (float) $inv->fresh()->paid_amount);
        $this->chk($a, 'Customer balance back up by 575', 575.00, $this->ar() - $ar0);
        $this->ok($a, 'No ledger entry left for the collection', !DB::table('finance')->where('linked_type', Collection::class)->where('linked_id', $c->id)->exists());
        $this->balanceCheck($a, 'after cancelling');
    }

    // ───────────── supplier scenario ─────────────

    /** S9: bill 1,150 paid in full; debit note 230 → supplier credit 230 (the bill is over-settled). Can it be used / refunded? */
    private function s9(): void
    {
        $a = 'S9 debit note on a fully paid bill';
        $this->send(app(SupplierInvoiceController::class), 'store', [
            'job_id' => $this->ids['job'], 'supplier' => encodeId($this->ids['supplier']), 'invoice_date' => '2026-11-20', 'invoice_number' => self::TAG . '-SI2',
            'due_date' => '2026-12-05', 'currency' => 'SAR', 'currency_rate' => 1, 'terms' => self::TAG . ' SI2', 'description_id' => ['2'], 'comment' => [self::TAG . ' SI2'],
            'unit_id' => ['1'], 'quantity' => [1], 'unit_price' => ['1000'], 'tax' => ['STANDARD'], 'account' => [self::COST],
        ]);
        $si = SupplierInvoice::where('invoice_number', self::TAG . '-SI2')->latest('id')->firstOrFail();
        $this->status(app(SupplierInvoiceController::class), $si->id, SupplierInvoiceEnum::APPROVED->value);
        $this->send(app(PaymentController::class), 'store', [
            'supplier' => encodeId($this->ids['supplier']), 'payment_date' => '2026-11-21', 'account' => [self::BANK], 'reference_no' => self::TAG,
            'currency' => 'SAR', 'currency_rate' => 1, 'supplier_invoice_ids' => [$si->id], 'invoice_amounts' => [$si->id => 1150], 'notes' => self::TAG . ' PAY-S9',
        ]);
        $p = Payment::where('notes', self::TAG . ' PAY-S9')->latest('id')->firstOrFail();
        $this->status(app(PaymentController::class), $p->id, PaymentEnum::APPROVED->value);
        $ap0 = $this->ap();
        $res = $this->send(app(DebitNoteController::class), 'store', [
            'invoice_id' => $si->id, 'supplier' => encodeId($this->ids['supplier']), 'debit_note_date' => '2026-11-22', 'job_id' => $this->ids['job'],
            'reason' => self::TAG . ' DN-S9', 'terms' => self::TAG . ' DN-S9', 'description_id' => ['2'], 'comment' => [self::TAG . ' DN-S9'],
            'unit_id' => ['1'], 'quantity' => [1], 'unit_price' => ['200'], 'tax' => ['STANDARD'], 'account' => [self::COST], 'confirm_credit' => 1,
        ]);
        $dn = DebitNote::where('terms', self::TAG . ' DN-S9')->latest('id')->first();
        $this->ok($a, 'Debit note on the paid bill saved', (bool) $dn, json_encode($res));
        if (!$dn) {
            return;
        }
        $this->status(app(DebitNoteController::class), $dn->id, DebitNoteEnum::APPROVED->value);
        $this->chk($a, 'Debit note approved', DebitNoteEnum::APPROVED->value, (int) $dn->fresh()->status, 0);
        $this->chk($a, 'Supplier balance went down by 230 (they owe us 230 now on this bill)', -230.00, $this->ap() - $ap0);
        $this->chk($a, 'Bill shows paid 1,380 of 1,150 (230 over = supplier credit)', 1380.00, (float) $si->fresh()->paid_amount);
        // can the supplier credit be used on the next bill's payment, or got back?
        $usable = \Illuminate\Support\Facades\Schema::hasTable('supplier_credit_applications');
        $refund = PartyAdvance::available('supplier', $this->ids['supplier']);
        $this->ok($a, 'The 230 supplier credit can be used on a later payment or refunded', $usable || $refund >= 230,
            'no supplier credit application exists and the supplier refund only covers payment advances (available ' . number_format($refund, 2) . ')');
    }

    // ───────────── foreign currency ─────────────

    /** S11: USD customer; invoice USD 100 + VAT at 3.75 collected in full at 3.75; credit note USD 50 + VAT at 3.80 → USD credit. */
    private function s11(): void
    {
        $a = 'S11 USD invoice paid, then a USD credit note at another rate';
        $this->send(app(\App\Http\Controllers\Customer\CustomerController::class), 'store', [
            'name_en' => self::TAG . ' USD Customer', 'name_ar' => 'عميل دولار', 'currency' => 'USD', 'business_type' => 'unregistered',
            'country' => 'United States', 'email' => 'chaintest.usd@example.test', 'phone' => '+15550000123', 'credit_days' => 30,
        ]);
        $cust = \App\Models\Customer\Customer::where('name_en', self::TAG . ' USD Customer')->latest('id')->firstOrFail();
        $this->send(app(\App\Http\Controllers\Finance\Invoice\CustomerInvoiceController::class), 'store', [
            'general' => 1, 'customer' => encodeId($cust->id), 'invoice_date' => '2026-11-20', 'due_date' => '2026-12-20', 'currency' => 'USD', 'currency_rate' => 3.75,
            'terms' => self::TAG . ' INV-USD', 'description_id' => ['2'], 'comment' => [self::TAG . ' INV-USD'], 'unit_id' => ['1'], 'quantity' => [1],
            'unit_price' => ['100'], 'tax' => ['STANDARD'], 'account' => [self::REVENUE],
        ]);
        $inv = CustomerInvoice::where('terms', self::TAG . ' INV-USD')->latest('id')->first();
        $this->ok($a, 'USD invoice saved (no job)', (bool) $inv);
        if (!$inv) {
            return;
        }
        $this->status(app(\App\Http\Controllers\Finance\Invoice\CustomerInvoiceController::class), $inv->id, \App\Enums\CustomerInvoiceEnum::APPROVED->value);
        $this->send(app(CollectionController::class), 'store', [
            'customer' => encodeId($cust->id), 'collection_date' => '2026-11-21', 'account' => [self::BANK], 'reference_no' => self::TAG,
            'currency' => 'USD', 'currency_rate' => 3.75, 'customer_invoice_ids' => [$inv->id], 'invoice_amounts' => [$inv->id => 115], 'notes' => self::TAG . ' COL-USD',
        ]);
        $col = Collection::where('notes', self::TAG . ' COL-USD')->latest('id')->first();
        if ($col) {
            $this->status(app(CollectionController::class), $col->id, CollectionEnum::APPROVED->value);
        }
        $this->chk($a, 'USD invoice paid in full (115)', 115.00, (float) $inv->fresh()->paid_amount);
        $this->send(app(CreditNoteController::class), 'store', [
            'credit_note_type' => '1', 'invoice_id' => $inv->id, 'customer' => encodeId($cust->id), 'credit_note_date' => '2026-11-22',
            'currency' => 'USD', 'currency_rate' => 3.80, 'reason' => self::TAG . ' CN-USD', 'terms' => self::TAG . ' CN-USD', 'description_id' => ['2'],
            'comment' => [self::TAG . ' CN-USD'], 'unit_id' => ['1'], 'quantity' => [1], 'unit_price' => ['50'], 'tax' => ['STANDARD'],
            'account' => [self::REVENUE], 'confirm_credit' => 1,
        ]);
        $cn = CreditNote::where('terms', self::TAG . ' CN-USD')->latest('id')->first();
        $this->ok($a, 'USD credit note saved', (bool) $cn);
        if (!$cn) {
            return;
        }
        $this->status(app(CreditNoteController::class), $cn->id, CreditNoteEnum::APPROVED->value);
        $cn->refresh();
        $this->chk($a, 'Credit note approved', CreditNoteEnum::APPROVED->value, (int) $cn->status, 0);
        $this->chk($a, 'Credit note keeps its own rate (3.80) or the invoice\'s', 1, in_array(round((float) $cn->currency_rate, 4), [3.80, 3.75], true) ? 1 : 0, 0);
        $lines = DB::table('finance_subs')->whereIn('finance_id', DB::table('finance')->where('linked_type', CreditNote::class)->where('linked_id', $cn->id)->pluck('id'))->get();
        $this->chk($a, 'Credit note voucher balances in SAR', round((float) $lines->sum('base_debit'), 2), round((float) $lines->sum('base_credit'), 2));
        $this->chk($a, 'Credit note voucher balances in USD', round((float) $lines->sum('debit'), 2), round((float) $lines->sum('credit'), 2));
        $arUsd = round((float) DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('s.account_id', self::AR)->where('s.customer_id', $cust->id)
            ->selectRaw('SUM(s.debit - s.credit) b')->value('b'), 2);
        $arSar = round((float) DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('s.account_id', self::AR)->where('s.customer_id', $cust->id)
            ->selectRaw('SUM(s.base_debit - s.base_credit) b')->value('b'), 2);
        $this->chk($a, 'Customer owes USD -57.50 (the credit) in document currency', -57.50, $arUsd);
        $this->chk($a, 'In SAR the credit is 57.50 at the credit note rate', round(-57.50 * (float) $cn->currency_rate, 2), $arSar);
        $this->chk($a, 'Invoice shows paid 172.50 of 115 (57.50 USD credit)', 172.50, (float) $inv->fresh()->paid_amount);
    }

    /** S12: group 1120 "Bank Accounts" (has sub-accounts) posted directly as the bank of a collection / payment / refund must be refused. */
    private function s12(): void
    {
        $a = 'S12 a group account is refused as bank / cash';
        $group = 4;
        $inv = $this->invoice('INV11', '2026-11-27', '2026-12-27', 100);
        $before = DB::table('finance_subs')->where('account_id', $group)->count();
        $r = $this->tryStore(fn () => $this->send(app(CollectionController::class), 'store', [
            'customer' => encodeId($this->ids['customer']), 'collection_date' => '2026-11-27', 'account' => [$group], 'reference_no' => self::TAG,
            'currency' => 'SAR', 'currency_rate' => 1, 'customer_invoice_ids' => [$inv->id], 'invoice_amounts' => [$inv->id => 115], 'notes' => self::TAG . ' COL-GROUP',
        ]));
        $c = Collection::where('notes', self::TAG . ' COL-GROUP')->latest('id')->first();
        if ($c) {
            $this->tryStore(fn () => $this->status(app(CollectionController::class), $c->id, CollectionEnum::APPROVED->value));
        }
        $this->chk($a, 'Collection: nothing posted to the group account 1120', $before, DB::table('finance_subs')->where('account_id', $group)->count(), 0);
        $this->ok($a, 'Collection with group 1120 as bank is refused on save', $r[0] === 'refused' || ($r[1]['status'] ?? '') === 'error', $r[0] . ': ' . json_encode($r[1]));

        $r = $this->tryStore(fn () => $this->send(app(PaymentController::class), 'store', [
            'supplier' => encodeId($this->ids['supplier']), 'payment_date' => '2026-11-27', 'account' => [$group], 'reference_no' => self::TAG,
            'currency' => 'SAR', 'currency_rate' => 1, 'supplier_invoice_ids' => [$this->ids['supplier_invoice']], 'invoice_amounts' => [$this->ids['supplier_invoice'] => 100],
            'notes' => self::TAG . ' PAY-GROUP',
        ]));
        $p = Payment::where('notes', self::TAG . ' PAY-GROUP')->latest('id')->first();
        if ($p) {
            $this->tryStore(fn () => $this->status(app(PaymentController::class), $p->id, PaymentEnum::APPROVED->value));
        }
        $this->chk($a, 'Payment: nothing posted to the group account 1120', $before, DB::table('finance_subs')->where('account_id', $group)->count(), 0);
        $this->ok($a, 'Payment with group 1120 as bank is refused on save', $r[0] === 'refused' || ($r[1]['status'] ?? '') === 'error', $r[0] . ': ' . json_encode($r[1]));
    }

    /** S13: a collection / payment / refund naming another company's customer or supplier must be refused, never saved. */
    private function s13(): void
    {
        $a = 'S13 another company\'s customer / supplier is refused';
        $cust = (int) DB::table('customers')->where('company_id', '!=', 1)->whereNull('deleted_at')->value('id');
        $sup = (int) DB::table('suppliers')->where('company_id', '!=', 1)->whereNull('deleted_at')->value('id');
        if ($cust) {
            $r = $this->tryStore(fn () => $this->send(app(CollectionController::class), 'store', [
                'customer' => encodeId($cust), 'collection_date' => '2026-11-27', 'account' => [self::BANK], 'reference_no' => self::TAG,
                'currency' => 'SAR', 'currency_rate' => 1, 'total_received' => 100, 'notes' => self::TAG . ' COL-OTHERCO',
            ]));
            $this->ok($a, 'Collection (advance) for another company\'s customer is refused', !Collection::withoutGlobalScopes()->where('notes', self::TAG . ' COL-OTHERCO')->exists(), $r[0] . ': ' . json_encode($r[1]));
            $r = $this->tryStore(fn () => $this->send(app(CollectionController::class), 'storeRefund', [
                'customer' => encodeId($cust), 'collection_date' => '2026-11-27', 'account' => [self::BANK], 'amount' => 10, 'notes' => self::TAG . ' RF-OTHERCO',
            ]));
            $this->ok($a, 'Refund to another company\'s customer is refused', !Collection::withoutGlobalScopes()->where('notes', self::TAG . ' RF-OTHERCO')->exists(), $r[0] . ': ' . json_encode($r[1]));
        }
        if ($sup) {
            $r = $this->tryStore(fn () => $this->send(app(PaymentController::class), 'store', [
                'supplier' => encodeId($sup), 'payment_date' => '2026-11-27', 'account' => [self::BANK], 'reference_no' => self::TAG,
                'currency' => 'SAR', 'currency_rate' => 1, 'total_paid' => 100, 'notes' => self::TAG . ' PAY-OTHERCO',
            ]));
            $this->ok($a, 'Payment (advance) to another company\'s supplier is refused', !Payment::withoutGlobalScopes()->where('notes', self::TAG . ' PAY-OTHERCO')->exists(), $r[0] . ': ' . json_encode($r[1]));
        }
    }

    // ───────────── books ─────────────

    private function s10(): void
    {
        $a = 'S10 books and reports';
        $tb = LedgerReports::trialBalance('2026-01-01', '2026-12-31');
        $this->chk($a, 'Trial balance: total debit = total credit', round((float) $tb['total_debit'], 2), round((float) $tb['total_credit'], 2));
        $unbalanced = DB::table('finance')->where('company_id', 1)->whereRaw('ROUND(base_total_debit,2) <> ROUND(base_total_credit,2)')->count();
        $this->chk($a, 'Every voucher balances', 0, $unbalanced, 0);
        $st = $this->livewire(\App\Livewire\Report\Finance\CustomerStatement::class, ['startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'customerId' => encodeId($this->ids['customer'])]);
        $this->has($a, 'Customer statement shows the ledger balance', $st, number_format(abs($this->ar()), 2));
        $now = $this->reconcileFails();
        $new = collect($now)->filter(fn ($n, $label) => $n > ($this->baseline[$label] ?? 0));
        $this->ok($a, 'finance:reconcile finds no new problem after the scenarios' . ($this->baseline ? ' (already failing before: ' . implode(', ', array_keys($this->baseline)) . ')' : ''),
            $new->isEmpty(), $new->map(fn ($n, $l) => "$l ($n)")->implode(' | '));
    }
}
