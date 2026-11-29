<?php

namespace App\Console\Commands;

use App\Enums\CollectionEnum;
use App\Enums\CreditNoteEnum;
use App\Enums\CustomerInvoiceEnum;
use App\Enums\DebitNoteEnum;
use App\Enums\ExpenseEnum;
use App\Enums\PaymentEnum;
use App\Enums\SupplierInvoiceEnum;
use App\Http\Controllers\Finance\Adjustment\CreditNoteController;
use App\Http\Controllers\Finance\Adjustment\DebitNoteController;
use App\Http\Controllers\Finance\Expense\ExpenseController;
use App\Http\Controllers\Finance\Invoice\CustomerInvoiceController;
use App\Http\Controllers\Finance\Invoice\SupplierInvoiceController;
use App\Http\Controllers\Supplier\SupplierController;
use App\Http\Controllers\Transaction\CollectionController;
use App\Http\Controllers\Transaction\PaymentController;
use App\Models\Finance\Adjustment\CreditNote;
use App\Models\Finance\Adjustment\DebitNote;
use App\Models\Finance\Collection\Collection;
use App\Models\Finance\CustomerInvoice\CustomerInvoice;
use App\Models\Finance\Expense\Expense;
use App\Models\Finance\Payment\Payment;
use App\Models\Finance\SupplierInvoice\SupplierInvoice;
use App\Models\Supplier\Supplier;
use App\Services\Finance\LedgerReports;
use App\Services\Finance\VatReturn;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Rounding test for 4-decimal document lines (6-decimal exchange rate, totals at 2): documents whose lines leave
 * a rounding remainder (several lines, several income / cost accounts, SAR and a foreign currency) are created and approved
 * through the real controllers, then every ledger entry is checked to the cent:
 *   debit = credit (document currency and SAR), receivable / payable = document total, VAT = VAT total, income / cost = subtotal,
 *   document total = subtotal + VAT, subtotal / VAT = the rounded sum of the lines;
 * and the books: trial balance, VAT return and customer / supplier balances move by exactly the document totals; finance:reconcile.
 * Everything is rolled back.   php artisan finance:rounding-test [--out=path.xlsx]
 */
class FinanceRoundingTest extends FinanceChainTest
{
    protected $signature = 'finance:rounding-test {--out= : report file}';
    protected $description = 'Post documents with 4-decimal lines (SAR and foreign currency) and check every entry and report to the cent';

    protected string $reportPrefix = 'Finance-Rounding-Test-Report';
    protected string $reportTitle = 'Rounding test: 4-decimal lines, 6-decimal rate, totals at 2 — every entry and report checked to the cent';

    private const INC_2 = 33, INC_3 = 36;     // more income accounts (4110 customs, 4140 handling)
    private const COST_2 = 46;                // 5150 handling & port charges
    private const RATE = '3.751234';
    /** qty, price, account: each line has a 4-decimal amount and VAT, and their sum leaves a remainder at 2 decimals */
    private array $lines = [];
    private const CENT = 0.004;   // compare money to the cent (floats: 7.92 vs 7.9200000001)

    public function handle(): int
    {
        auth()->loginUsingId(1);
        session(['company_id' => 1]);
        $this->lines = [[3, '12.3457', self::REVENUE], [7, '0.3333', self::INC_2], [1, '1.1111', self::INC_3], [9, '2.2229', self::REVENUE]];

        DB::beginTransaction();
        try {
            \App\Services\Finance\FinanceSettings::save(['cost_sheet' => 'off']);
            $this->step('Setup', fn () => $this->customerChain());
            $before = $this->books();
            $this->checks = [];   // the chain's own checks are not what this test reports
            $this->docs = [];
            $this->step('Customer documents', fn () => $this->customerDocs());
            $this->step('Supplier documents', fn () => $this->supplierDocs());
            $this->step('Expense', fn () => $this->expenseDoc());
            $this->step('Discount', fn () => $this->discountDocs());
            $this->step('Discount reports & FX', fn () => $this->discountReportsAndFx());
            $this->step('Discount screens', fn () => $this->discountScreens());
            $this->step('Books', fn () => $this->booksAfter($before));
        } finally {
            DB::rollBack();
        }

        $file = $this->report();
        $fail = collect($this->checks)->where(4, false)->count();
        $this->info(count($this->checks) . ' checks, ' . $fail . ' failed. Report: ' . $file . ' (everything rolled back)');
        foreach (collect($this->checks)->where(4, false) as [$area, $name, $exp, $act]) {
            $this->line("  FAIL [$area] $name — expected $exp, got $act");
        }

        return $fail ? 1 : 0;
    }

    private function lineArrays(int $costAccount = null, array $discounts = []): array
    {
        $a = ['description_id' => [], 'comment' => [], 'unit_id' => [], 'quantity' => [], 'unit_price' => [], 'tax' => [], 'account' => []];
        if ($discounts) $a['discount'] = [];
        foreach ($this->lines as $i => [$q, $p, $acc]) {
            $a['description_id'][] = '2'; $a['comment'][] = self::TAG . " line $i"; $a['unit_id'][] = '1';
            $a['quantity'][] = $q; $a['unit_price'][] = $p; $a['tax'][] = 'STANDARD';
            if ($discounts) $a['discount'][] = $discounts[$i] ?? '0';
            $a['account'][] = $costAccount ? ($i % 2 ? self::COST_2 : $costAccount) : $acc;
        }
        return $a;
    }

    // ───────────── documents ─────────────

    private function customerDocs(): void
    {
        $c = app(CustomerInvoiceController::class);
        foreach (['SAR' => 1, 'USD' => self::RATE] as $cur => $rate) {
            DB::table('customers')->where('id', $this->ids['customer'])->update(['currency' => $cur]);   // rolled back
            $key = "RND-CI-$cur";
            $this->send($c, 'store', ['job_id' => $this->ids['job'], 'customer' => encodeId($this->ids['customer']), 'invoice_date' => '2026-11-14',
                'due_date' => '2026-12-14', 'currency' => $cur, 'currency_rate' => $rate, 'terms' => $key] + $this->lineArrays());
            $inv = CustomerInvoice::where('terms', $key)->latest('id')->firstOrFail();
            $this->status($c, $inv->id, CustomerInvoiceEnum::APPROVED->value);
            $inv->refresh();
            $this->ids[$key] = $inv->id;
            $this->doc("Customer invoice $cur", $inv);
            $this->checkDoc("Customer invoice $cur", $inv, $inv->customerInvoiceSubs);
            $this->checkEntry("Customer invoice $cur", 'CI', $inv->row_no, $inv, self::AR, 'debit', self::VAT_OUT, 'credit');
        }
        // collection of the USD invoice at another rate (FX difference)
        $usd = CustomerInvoice::find($this->ids['RND-CI-USD']);
        $colRes = $this->send(app(CollectionController::class), 'store', ['customer' => encodeId($this->ids['customer']), 'collection_date' => '2026-11-20',
            'account' => [self::BANK], 'reference_no' => self::TAG, 'currency' => 'USD', 'currency_rate' => '3.749871',
            'customer_invoice_ids' => [$usd->id], 'invoice_amounts' => [$usd->id => (float) $usd->grand_total], 'notes' => self::TAG . ' RND-COL']);
        $col = Collection::where('notes', self::TAG . ' RND-COL')->latest('id')->first();
        if ($col) {
            $this->status(app(CollectionController::class), $col->id, CollectionEnum::APPROVED->value);
            $col->refresh();
            $this->docs[] = ['Collection USD (other rate)', $col->row_no, 0, 0, (float) $col->grand_total, (string) $col->status];
            $this->checkBalanced('Collection USD', 'CV', $col->row_no);
            $this->chk('Collection USD', 'USD invoice fully settled', (float) $usd->grand_total, (float) $usd->fresh()->paid_amount, self::CENT);
        } else {
            $this->ok('Collection USD', 'Collection saved', false, json_encode($colRes));
        }
        DB::table('customers')->where('id', $this->ids['customer'])->update(['currency' => 'SAR']);

        // credit note on the SAR invoice (also 4-decimal lines)
        $sar = CustomerInvoice::find($this->ids['RND-CI-SAR']);
        $this->lines = [[1, '3.3333', self::REVENUE], [2, '1.7777', self::INC_2]];
        $this->send(app(CreditNoteController::class), 'store', ['credit_note_type' => '1', 'invoice_id' => $sar->id, 'customer' => encodeId($this->ids['customer']),
            'credit_note_date' => '2026-11-15', 'job_id' => $this->ids['job'], 'reason' => 'rate_correction', 'terms' => self::TAG . ' RND-CN', 'confirm_credit' => 1] + $this->lineArrays());
        $cn = CreditNote::where('terms', self::TAG . ' RND-CN')->latest('id')->firstOrFail();
        $this->status(app(CreditNoteController::class), $cn->id, CreditNoteEnum::APPROVED->value);
        $cn->refresh();
        $this->doc('Credit note', $cn);
        $this->checkDoc('Credit note', $cn, $cn->creditNoteSubs);
        $this->checkEntry('Credit note', 'CN', $cn->row_no, $cn, self::AR, 'credit', self::VAT_OUT, 'debit');
        $this->lines = [[3, '12.3457', self::REVENUE], [7, '0.3333', self::INC_2], [1, '1.1111', self::INC_3], [9, '2.2229', self::REVENUE]];
    }

    private function supplierDocs(): void
    {
        $this->send(app(SupplierController::class), 'store', ['name_en' => self::TAG . ' RND Supplier', 'name_ar' => 'مورد', 'currency' => 'SAR',
            'business_type' => 'unregistered', 'country' => 'Saudi Arabia', 'email' => 'rnd.supplier@example.test', 'phone' => '+966500000789', 'credit_days' => 15]);
        $sup = Supplier::where('name_en', self::TAG . ' RND Supplier')->latest('id')->firstOrFail();
        $this->ids['supplier'] = $sup->id;
        $s = app(SupplierInvoiceController::class);
        foreach (['SAR' => 1, 'USD' => self::RATE] as $cur => $rate) {
            DB::table('suppliers')->where('id', $sup->id)->update(['currency' => $cur]);   // rolled back
            $key = "RND-SI-$cur";
            $this->send($s, 'store', ['job_id' => $this->ids['job'], 'supplier' => encodeId($sup->id), 'invoice_date' => '2026-11-14', 'invoice_number' => $key,
                'due_date' => '2026-11-30', 'currency' => $cur, 'currency_rate' => $rate, 'terms' => $key] + $this->lineArrays(self::COST));
            $si = SupplierInvoice::where('invoice_number', $key)->latest('id')->firstOrFail();
            $this->status($s, $si->id, SupplierInvoiceEnum::APPROVED->value);
            $si->refresh();
            $this->ids[$key] = $si->id;
            $this->doc("Supplier invoice $cur", $si);
            $this->checkDoc("Supplier invoice $cur", $si, $si->supplierInvoiceSubs);
            $this->checkEntry("Supplier invoice $cur", 'SI', $si->row_no, $si, self::AP, 'credit', self::VAT_IN, 'debit');
        }
        // payment of the USD bill at another rate
        $usd = SupplierInvoice::find($this->ids['RND-SI-USD']);
        $payRes = $this->send(app(PaymentController::class), 'store', ['supplier' => encodeId($sup->id), 'payment_date' => '2026-11-20', 'account' => [self::BANK],
            'reference_no' => self::TAG, 'currency' => 'USD', 'currency_rate' => '3.752917', 'supplier_invoice_ids' => [$usd->id],
            'invoice_amounts' => [$usd->id => (float) $usd->grand_total], 'notes' => self::TAG . ' RND-PAY']);
        $pay = Payment::where('notes', self::TAG . ' RND-PAY')->latest('id')->first();
        if ($pay) {
            $this->status(app(PaymentController::class), $pay->id, PaymentEnum::APPROVED->value);
            $pay->refresh();
            $this->docs[] = ['Payment USD (other rate)', $pay->row_no, 0, 0, (float) $pay->grand_total, (string) $pay->status];
            $this->checkBalanced('Payment USD', 'PV', $pay->row_no);
            $this->chk('Payment USD', 'USD bill fully settled', (float) $usd->grand_total, (float) $usd->fresh()->paid_amount, self::CENT);
        } else {
            $this->ok('Payment USD', 'Payment saved', false, json_encode($payRes));
        }
        DB::table('suppliers')->where('id', $sup->id)->update(['currency' => 'SAR']);

        // debit note on the SAR bill
        $sar = SupplierInvoice::find($this->ids['RND-SI-SAR']);
        $this->lines = [[1, '3.3333', self::COST], [2, '1.7777', self::COST_2]];
        $this->send(app(DebitNoteController::class), 'store', ['invoice_id' => $sar->id, 'supplier' => encodeId($sup->id), 'debit_note_date' => '2026-11-15',
            'job_id' => $this->ids['job'], 'reason' => 'overcharge', 'terms' => self::TAG . ' RND-DN'] + $this->lineArrays(self::COST));
        $dn = DebitNote::where('terms', self::TAG . ' RND-DN')->latest('id')->firstOrFail();
        $this->status(app(DebitNoteController::class), $dn->id, DebitNoteEnum::APPROVED->value);
        $dn->refresh();
        $this->doc('Debit note', $dn);
        $this->checkDoc('Debit note', $dn, $dn->debitNoteSubs);
        $this->checkEntry('Debit note', 'DN', $dn->row_no, $dn, self::AP, 'debit', self::VAT_IN, 'credit');
        $this->lines = [[3, '12.3457', self::REVENUE], [7, '0.3333', self::INC_2], [1, '1.1111', self::INC_3], [9, '2.2229', self::REVENUE]];
    }

    private function expenseDoc(): void
    {
        $l = $this->lineArrays(self::EXPENSE);
        $this->send(app(ExpenseController::class), 'store', ['posted_at' => '2026-11-16', 'reference_number' => self::TAG . '-RND-EXP', 'payment_status' => 'paid',
            'main_account' => self::BANK, 'account' => $l['account'], 'comment' => $l['comment'], 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'],
            'tax' => $l['tax'], 'item_id' => [], 'employee_id' => array_fill(0, count($l['quantity']), '')]);
        $e = Expense::where('reference_number', self::TAG . '-RND-EXP')->latest('id')->firstOrFail();
        $this->send(app(ExpenseController::class), 'updateStatus', [], [$e->id, ExpenseEnum::APPROVED->value]);
        $e->refresh();
        $this->doc('Expense', $e);
        $subs = DB::table('expense_subs')->where('expense_id', $e->id)->get();
        $this->chk('Expense', 'Subtotal = sum of the lines rounded to 2', round($subs->sum(fn ($l) => (float) $l->total), 2), (float) $e->base_sub_total, self::CENT);
        $this->chk('Expense', 'VAT total = sum of the line VAT rounded to 2', round($subs->sum(fn ($l) => (float) $l->total_with_tax - (float) $l->total), 2), (float) $e->base_tax_total, self::CENT);
        $this->chk('Expense', 'Total = subtotal + VAT', round((float) $e->base_sub_total + (float) $e->base_tax_total, 2), (float) $e->grand_total, self::CENT);
        $this->checkBalanced('Expense', null, null, Expense::class, $e->id);
    }

    /** a line discount (before VAT) on an invoice, a full credit note built from the credit note form's own prefill, and a cost sheet */
    private function discountDocs(): void
    {
        $disc = ['1.0000', '0.1234', '0', '3.3333'];
        $c = app(CustomerInvoiceController::class);
        $this->send($c, 'store', ['job_id' => $this->ids['job'], 'customer' => encodeId($this->ids['customer']), 'invoice_date' => '2026-11-17',
            'due_date' => '2026-12-17', 'currency' => 'SAR', 'currency_rate' => 1, 'terms' => 'RND-CI-DISC'] + $this->lineArrays(null, $disc));
        $inv = CustomerInvoice::where('terms', 'RND-CI-DISC')->latest('id')->firstOrFail();
        $this->status($c, $inv->id, CustomerInvoiceEnum::APPROVED->value);
        $inv->refresh();
        $this->doc('Invoice with line discounts', $inv);
        $subs = $inv->customerInvoiceSubs;
        $expectSub = round(collect($this->lines)->map(fn ($l, $i) => round($l[0] * (float) $l[1] - (float) $disc[$i], 4))->sum(), 2);
        $this->chk('Discount invoice', 'Subtotal = sum of (qty × price − discount) rounded to 2', $expectSub, (float) $inv->sub_total, self::CENT);
        $this->chk('Discount invoice', 'Discount total = sum of the line discounts', round(array_sum(array_map('floatval', $disc)), 2), (float) $inv->discount_total, self::CENT);
        $this->chk('Discount invoice', 'VAT is on the amount after discount', round($subs->sum(fn ($l) => round((float) $l->total * 0.15, 4)), 2), (float) $inv->tax_total, self::CENT);
        $this->chk('Discount invoice', 'Line 1 keeps its discount (1.0000)', 1.0, (float) $subs->first()->discount, 0.00001);
        $this->checkEntry('Discount invoice', 'CI', $inv->row_no, $inv, self::AR, 'debit', self::VAT_OUT, 'credit');
        $this->checkDiscountPosting('Discount invoice', 'CI', $inv, 'debit');

        // full credit note made the way the form makes it: the prefill's lines, discount = per unit × qty
        $pre = app(CreditNoteController::class)->invoiceLines($inv->id)->getData(true);
        $cn = ['credit_note_type' => '1', 'invoice_id' => $inv->id, 'customer' => encodeId($this->ids['customer']), 'credit_note_date' => '2026-11-18',
            'job_id' => $this->ids['job'], 'reason' => 'rate_correction', 'terms' => self::TAG . ' RND-CN-DISC', 'confirm_credit' => 1,
            'description_id' => [], 'comment' => [], 'unit_id' => [], 'quantity' => [], 'unit_price' => [], 'discount' => [], 'tax' => [], 'account' => []];
        foreach ($pre['lines'] ?? [] as $l) {
            $cn['description_id'][] = (string) $l['description_id']; $cn['comment'][] = $l['comment'] ?? ''; $cn['unit_id'][] = (string) $l['unit_id'];
            $cn['quantity'][] = $l['quantity']; $cn['unit_price'][] = (string) round((float) $l['unit_price'], 4); $cn['tax'][] = $l['tax_code'];
            $cn['discount'][] = (string) round((float) $l['discount_per_unit'] * (float) $l['quantity'], 4); $cn['account'][] = (string) $l['account_id'];
        }
        $res = $this->send(app(CreditNoteController::class), 'store', $cn);
        $note = CreditNote::where('terms', self::TAG . ' RND-CN-DISC')->latest('id')->first();
        $this->ok('Discount credit note', 'Full credit note saved', (bool) $note, json_encode($res));
        if ($note) {
            $this->status(app(CreditNoteController::class), $note->id, CreditNoteEnum::APPROVED->value);
            $note->refresh();
            $this->doc('Full credit note of the discount invoice', $note);
            $this->chk('Discount credit note', 'Credit note total = invoice total exactly', (float) $inv->grand_total, (float) $note->grand_total, self::CENT);
            $this->chk('Discount credit note', 'Credit note VAT = invoice VAT exactly', (float) $inv->tax_total, (float) $note->tax_total, self::CENT);
            $this->checkEntry('Discount credit note', 'CN', $note->row_no, $note, self::AR, 'credit', self::VAT_OUT, 'debit');
            $this->checkDiscountPosting('Discount credit note', 'CN', $note, 'credit');
            // invoice + its full credit note: 4190 Sales Discount nets to exactly 0 (SAR and document currency)
            $net = DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('s.account_id', \App\Models\Finance\Account\Account::salesDiscountAccountId())
                ->where(fn ($q) => $q->where(fn ($i) => $i->where('f.voucher_type', 'CI')->where('f.voucher_no', $inv->row_no))->orWhere(fn ($i) => $i->where('f.voucher_type', 'CN')->where('f.voucher_no', $note->row_no)))
                ->selectRaw('SUM(s.base_debit - s.base_credit) b, SUM(s.debit - s.credit) d')->first();
            $this->chk('Discount credit note', 'Sales Discount nets to 0 after the full credit note (SAR)', 0, (float) $net->b, self::CENT);
            $this->chk('Discount credit note', 'Sales Discount nets to 0 after the full credit note', 0, (float) $net->d, self::CENT);
        }

        // a cost sheet with discounts → its final invoice carries them
        \App\Services\Finance\FinanceSettings::save(['cost_sheet' => 'on']);   // rolled back
        $lines = [];
        foreach ($this->lines as $i => [$q, $p]) {
            $lines[] = ['description_id' => 2, 'unit_id' => 1, 'comment' => self::TAG . " sheet $i", 'bill' => 1, 's_qty' => $q, 's_price' => $p, 'discount' => $disc[$i],
                'tax' => 'STANDARD', 'c_qty' => 1, 'c_price' => '5.5555', 'c_tax' => 'STANDARD'];
        }
        $sheetRes = $this->send(app(\App\Http\Controllers\Job\CostSheetController::class), 'save', ['job_id' => $this->ids['job'], 'cost_sheet_date' => '17-11-2026',
            'currency' => 'SAR', 'currency_rate' => 1, 'terms' => self::TAG . ' sheet', 'lines' => $lines]);
        $sheet = \App\Models\Job\CostSheet::where('job_id', $this->ids['job'])->latest('id')->first();
        $this->ok('Discount cost sheet', 'Cost sheet saved', (bool) $sheet, json_encode($sheetRes));
        if ($sheet) {
            $this->chk('Discount cost sheet', 'Sheet sale total = after discount', $expectSub, (float) $sheet->sale_total, self::CENT);
            $this->ok('Discount cost sheet', 'Sheet line keeps its discount', abs((float) $sheet->subs()->orderBy('sort')->value('discount') - 1.0) < 0.00001);
            $this->request();   // invoice() takes only the job id: bind a request for it
            $out = app(\App\Http\Controllers\Job\CostSheetController::class)->invoice($this->ids['job']);
            $invRes = method_exists($out, 'getData') ? (array) $out->getData(true) : [];
            $fromSheet = CustomerInvoice::where('id', $sheet->fresh()->customer_invoice_id)->first();
            $this->ok('Discount cost sheet', 'Final invoice created from the sheet', (bool) $fromSheet, json_encode($invRes));
            if ($fromSheet) {
                $this->chk('Discount cost sheet', 'Invoice subtotal = sheet sale after discount', $expectSub, (float) $fromSheet->sub_total, self::CENT);
                $this->chk('Discount cost sheet', 'Invoice discount total = sheet discounts', round(array_sum(array_map('floatval', $disc)), 2), (float) $fromSheet->discount_total, self::CENT);
            }
        }
        \App\Services\Finance\FinanceSettings::save(['cost_sheet' => 'off']);
    }

    /**
     * A discounted invoice / credit note posts its revenue at the FULL amount (qty × price) and the discount to 4190 Sales Discount:
     * revenue − discount = the subtotal. $discountSide is the side the discount is on (invoice: debit, credit note: credit).
     */
    private function checkDiscountPosting(string $area, string $type, $doc, string $discountSide): void
    {
        $acc = \App\Models\Finance\Account\Account::salesDiscountAccountId();
        $this->ok($area, '4190 Sales Discount account exists', $acc > 0);
        $subs = $this->entryLines($type, $doc->row_no);
        $d = $subs->where('account_id', $acc);
        $other = $discountSide === 'debit' ? 'credit' : 'debit';
        // an invoice carries discount_total; a credit note's is the sum of its lines' discounts
        $discTotal = $type === 'CN' ? round((float) $doc->creditNoteSubs->sum('discount'), 2) : round((float) $doc->discount_total, 2);
        $discBase = $type === 'CN' ? round($discTotal * (float) ($doc->currency_rate ?: 1), 2) : round((float) $doc->base_discount_total, 2);
        $this->chk($area, 'Sales Discount line = discount total', $discTotal, $d->sum($discountSide) - $d->sum($other), self::CENT);
        $this->chk($area, 'Sales Discount line (SAR) = discount total in SAR', $discBase, $d->sum('base_' . $discountSide) - $d->sum('base_' . $other), self::CENT);
        $rev = $subs->whereNotIn('account_id', [self::AR, self::VAT_OUT, $acc]);
        $revSide = $discountSide === 'debit' ? 'credit' : 'debit';
        $revOther = $revSide === 'credit' ? 'debit' : 'credit';
        $grossExpected = round((float) $doc->sub_total + $discTotal, 2);
        $this->chk($area, 'Revenue lines are at the full amount (subtotal + discount)', $grossExpected, $rev->sum($revSide) - $rev->sum($revOther), self::CENT);
        $this->chk($area, 'Revenue − discount = subtotal', (float) $doc->sub_total, ($rev->sum($revSide) - $rev->sum($revOther)) - ($d->sum($discountSide) - $d->sum($other)), self::CENT);
    }

    /**
     * The screens people read, for the discounted documents: Trial Balance (data, page and the 4190 drill-down), the customer ledger
     * ("General Ledger" report) and the customer statement. Numbers are checked on the pages themselves, as printed.
     */
    private function discountScreens(): void
    {
        \App\Services\Finance\LedgerSync::ensureFresh();
        $acc = \App\Models\Finance\Account\Account::salesDiscountAccountId();
        $inv = CustomerInvoice::findOrFail($this->ids['RND-CI-DISC-USD']);
        $cn = CreditNote::where('terms', self::TAG . ' RND-CN-DISC')->first();
        $f = fn ($v) => number_format((float) $v, 2);

        // ── Trial Balance ──
        $dr = (float) DB::table('finance_subs')->where('company_id', 1)->where('account_id', $acc)->sum('base_debit');
        $cr = (float) DB::table('finance_subs')->where('company_id', 1)->where('account_id', $acc)->sum('base_credit');
        $tb = LedgerReports::trialBalance(self::FROM, self::TO);
        $row = collect($tb['accounts'])->firstWhere('account_code', '4190');
        $this->ok('Trial balance', 'Sales Discount (4190) has its own row', (bool) $row);
        $this->chk('Trial balance', '4190 debit = the invoices\' discounts (SAR)', $dr, (float) ($row['debit'] ?? 0), self::CENT);
        $this->chk('Trial balance', '4190 credit = the credit note reversal (SAR)', $cr, (float) ($row['credit'] ?? 0), self::CENT);
        $this->chk('Trial balance', 'Total debit = total credit', (float) $tb['total_debit'], (float) $tb['total_credit'], self::CENT);
        $tbText = $this->livewire(\App\Livewire\Report\Finance\TrialBalanceTable::class, [], true);
        $this->has('Trial balance', 'Page lists Sales Discount', $tbText, 'Sales Discount');
        $this->has('Trial balance', 'Page shows the 4190 debit ' . $f($dr), $tbText, $f($dr));
        if ($cr > 0) $this->has('Trial balance', 'Page shows the 4190 credit ' . $f($cr), $tbText, $f($cr));
        $this->has('Trial balance', 'Page shows the total ' . $f($tb['total_debit']), $tbText, $f($tb['total_debit']));

        // ── drill-down: the journal lines behind the 4190 debit ──
        $detail = app(\App\Http\Controllers\Finance\Report\TrialBalanceDetailController::class)->show($this->request(['account_id' => $acc, 'to' => self::TO, 'type' => 'debit'], 'GET'));
        $data = $detail->getData();
        $this->chk('Trial balance details', '4190 debit lines add up to the Trial Balance figure', $dr, (float) $data['total'], self::CENT);
        $this->ok('Trial balance details', 'Lists the discounted invoice ' . $inv->row_no, $data['lines']->contains(fn ($l) => $l->voucher_no === $inv->row_no));
        $detailText = $this->text($detail->render());
        $this->has('Trial balance details', 'Page shows the invoice discount ' . $f($inv->base_discount_total), $detailText, $f($inv->base_discount_total));
        $income = \App\Models\Finance\Account\Account::withoutGlobalScopes()->whereNull('company_id')->where('code', '4000')->value('id');
        $roll = app(\App\Http\Controllers\Finance\Report\TrialBalanceDetailController::class)->show($this->request(['account_id' => $income, 'to' => self::TO, 'type' => 'debit'], 'GET'))->getData();
        $this->ok('Trial balance details', 'The Income group (4000) drill-down includes the discount lines', $roll['lines']->contains(fn ($l) => (int) $l->account_id === $acc));

        // ── customer ledger ("General Ledger" report) and statement ──
        $cid = $this->ids['customer'];
        $bal = (float) DB::table('finance_subs')->where('company_id', 1)->where('account_id', self::AR)->where('customer_id', $cid)->sum(DB::raw('base_debit - base_credit'));
        $gl = $this->livewire(\App\Livewire\Report\Finance\GeneralLedgerTable::class, ['customerId' => (string) $cid], true);
        $cs = $this->livewire(\App\Livewire\Report\Finance\CustomerStatement::class, ['startDate' => self::FROM, 'endDate' => self::TO, 'customerId' => encodeId($cid)]);
        foreach (['General ledger' => $gl, 'Customer statement' => $cs] as $area => $text) {
            $this->has($area, 'Shows the discounted invoice ' . $inv->row_no, $text, (string) $inv->row_no);
            $this->has($area, 'Invoice amount in SAR ' . $f($inv->base_grand_total), $text, $f($inv->base_grand_total));
            if ($cn) {
                $this->has($area, 'Shows the full credit note ' . $cn->row_no, $text, (string) $cn->row_no);
            }
            $this->has($area, 'Customer balance ' . $f(abs($bal)), $text, $f(abs($bal)));
        }
        // the statement's own lines: the discounted USD invoice is collected in full, so its three entries net to 0 in SAR
        $lines = LedgerReports::statementLines('customer', $cid, 1, self::FROM, self::TO);
        $usdRows = $lines->filter(fn ($l) => $l->voucher_no === $inv->row_no || ($l->voucher_type === 'CV' && str_contains((string) $l->reference_no, (string) $inv->row_no)));
        $this->chk('Customer statement', 'The discounted USD invoice nets to 0 on the statement after its collections (SAR)', 0,
            round($usdRows->sum('base_debit') - $usdRows->sum('base_credit'), 2), self::CENT);
        $this->chk('Customer statement', 'Statement closing = receivable account for the customer', round($bal, 2),
            round($lines->sum('base_debit') - $lines->sum('base_credit') + (float) LedgerReports::statementOpening('customer', $cid, 1, self::FROM)->debit - (float) LedgerReports::statementOpening('customer', $cid, 1, self::FROM)->credit, 2), self::CENT);
    }

    /** what the report screens show for this test's customer / job / period (all in SAR) */
    private function reportFigures(): array
    {
        \App\Services\Finance\LedgerSync::ensureFresh();
        $vat = VatReturn::compute(self::FROM, self::TO);
        $stmt = LedgerReports::statementLines('customer', $this->ids['customer'], 1, self::FROM, self::TO);
        return [
            'revenue' => (float) LedgerReports::profitAndLoss(self::FROM, self::TO)['total_revenue'],
            'fx' => (float) DB::table('finance_subs')->where('company_id', 1)->where('account_id', \App\Models\Finance\Account\Account::exchangeAccountId())->sum(DB::raw('base_credit - base_debit')),
            'output_tax' => (float) LedgerReports::taxSummary(self::FROM, self::TO)['total_output_tax'],
            'output_lines' => (float) LedgerReports::taxLines('output', self::FROM, self::TO)['total'],
            'vat_sales_amount' => (float) data_get($vat, 'sales.standard.amount'),
            'vat_sales_vat' => (float) data_get($vat, 'sales.standard.vat'),
            'statement' => round((float) $stmt->sum('base_debit') - (float) $stmt->sum('base_credit'), 2),
            'job_income' => (float) (LedgerReports::jobActuals([$this->ids['job']])[$this->ids['job']]['income'] ?? 0),
            'sales_discount' => (float) DB::table('finance_subs')->where('company_id', 1)->where('account_id', \App\Models\Finance\Account\Account::salesDiscountAccountId())->sum(DB::raw('base_debit - base_credit')),
        ];
    }

    /** an open discounted USD invoice: every report moves by its after-discount SAR figures; collected in two parts at two other rates */
    private function discountReportsAndFx(): void
    {
        $before = $this->reportFigures();
        DB::table('customers')->where('id', $this->ids['customer'])->update(['currency' => 'USD']);   // rolled back
        $disc = ['1.0000', '0.1234', '0', '3.3333'];
        $c = app(CustomerInvoiceController::class);
        $this->send($c, 'store', ['job_id' => $this->ids['job'], 'customer' => encodeId($this->ids['customer']), 'invoice_date' => '2026-11-19',
            'due_date' => '2026-12-19', 'currency' => 'USD', 'currency_rate' => self::RATE, 'terms' => 'RND-CI-DISC-USD'] + $this->lineArrays(null, $disc));
        $inv = CustomerInvoice::where('terms', 'RND-CI-DISC-USD')->latest('id')->firstOrFail();
        $this->status($c, $inv->id, CustomerInvoiceEnum::APPROVED->value);
        $inv->refresh();
        $this->doc('USD invoice with line discounts', $inv);
        $this->ids['RND-CI-DISC-USD'] = $inv->id;
        $this->checkEntry('Discount USD invoice', 'CI', $inv->row_no, $inv, self::AR, 'debit', self::VAT_OUT, 'credit');
        $this->chk('Discount USD invoice', 'SAR discount total = discount × rate', round((float) $inv->discount_total * (float) self::RATE, 2), (float) $inv->base_discount_total, 0.011);

        $after = $this->reportFigures();
        $move = fn ($k) => round($after[$k] - $before[$k], 2);
        $net = (float) $inv->base_sub_total; $vat = (float) $inv->base_tax_total;
        $this->chk('Discount reports', 'P&L income moves by the SAR subtotal after discount', $net, $move('revenue'), self::CENT);
        $this->chk('Discount reports', 'Tax summary output VAT moves by the SAR VAT', $vat, $move('output_tax'), self::CENT);
        $this->chk('Discount reports', 'Output tax report moves by the SAR VAT', $vat, $move('output_lines'), self::CENT);
        $this->chk('Discount reports', 'VAT return taxable sales move by the SAR amount after discount', $net, $move('vat_sales_amount'), self::CENT);
        $this->chk('Discount reports', 'VAT return sales VAT moves by the SAR VAT', $vat, $move('vat_sales_vat'), self::CENT);
        $this->chk('Discount reports', 'Customer statement moves by the SAR total', (float) $inv->base_grand_total, $move('statement'), self::CENT);
        $this->chk('Discount reports', 'Job income moves by the SAR subtotal after discount', $net, $move('job_income'), self::CENT);
        $this->chk('Discount reports', 'Sales Discount account moves by the SAR discount (debit)', (float) $inv->base_discount_total, $move('sales_discount'), self::CENT);
        $pl = LedgerReports::profitAndLoss(self::FROM, self::TO);
        $plRows = collect($pl['revenue'] ?? [])->map(fn ($r) => (array) $r);
        $this->ok('Discount reports', 'P&L lists Sales Discount as its own line', $plRows->contains(fn ($r) => str_contains((string) ($r['account_name'] ?? $r['name'] ?? ''), 'Sales Discount')), 'rows: ' . $plRows->map(fn ($r) => (string) ($r['account_name'] ?? $r['name'] ?? '?'))->implode(', '));

        // collected in two parts at two other rates: the receivable ends at exactly 0 in SAR, the difference is an exchange gain / loss
        $grand = (float) $inv->grand_total;
        $part1 = round($grand / 3, 2);
        $cv = app(CollectionController::class);
        $bank = 0.0;
        foreach ([[$part1, '3.749871'], [round($grand - $part1, 2), '3.760001']] as $n => [$amt, $rate]) {
            $this->send($cv, 'store', ['customer' => encodeId($this->ids['customer']), 'collection_date' => '2026-11-2' . ($n + 1), 'account' => [self::BANK],
                'reference_no' => self::TAG, 'currency' => 'USD', 'currency_rate' => $rate, 'customer_invoice_ids' => [$inv->id],
                'invoice_amounts' => [$inv->id => $amt], 'notes' => self::TAG . ' RND-COL-DISC-' . $n]);
            $col = Collection::where('notes', self::TAG . ' RND-COL-DISC-' . $n)->latest('id')->firstOrFail();
            $this->status($cv, $col->id, CollectionEnum::APPROVED->value);
            $this->checkBalanced('Discount USD collection ' . ($n + 1), 'CV', $col->fresh()->row_no);
            $bank += round($amt * (float) $rate, 2);
        }
        $ar = DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('s.account_id', self::AR)
            ->where(fn ($q) => $q->where(fn ($i) => $i->where('f.voucher_type', 'CI')->where('f.voucher_no', $inv->row_no))
                ->orWhere(fn ($i) => $i->where('f.voucher_type', 'CV')->where('s.reference_no', $inv->row_no)))
            ->selectRaw('SUM(s.base_debit - s.base_credit) b, SUM(s.debit - s.credit) d')->first();
        $this->chk('Discount USD collection', 'Invoice fully collected (USD)', $grand, (float) $inv->fresh()->paid_amount, self::CENT);
        $this->chk('Discount USD collection', 'Receivable for the invoice ends at 0 in USD', 0, (float) $ar->d, self::CENT);
        $this->chk('Discount USD collection', 'Receivable for the invoice ends at 0 in SAR', 0, (float) $ar->b, self::CENT);
        $fxMove = round($this->reportFigures()['fx'] - $after['fx'], 2);
        $this->chk('Discount USD collection', 'Exchange gain / loss = bank SAR − invoice SAR', round($bank - (float) $inv->base_grand_total, 2), $fxMove, self::CENT);
        DB::table('customers')->where('id', $this->ids['customer'])->update(['currency' => 'SAR']);
    }

    // ───────────── checks ─────────────

    /** subtotal / VAT = rounded sum of the lines, total = subtotal + VAT, and the lines themselves hold 4 decimals */
    private function checkDoc(string $area, $doc, $subs): void
    {
        $lineSum = $subs->sum(fn ($l) => (float) ($l->total ?? $l->line_total));
        $taxSum = $subs->sum(fn ($l) => (float) ($l->tax_amount ?? 0));
        $this->chk($area, 'Subtotal = sum of the lines rounded to 2', round($lineSum, 2), (float) $doc->sub_total, self::CENT);
        if ($taxSum > 0) $this->chk($area, 'VAT total = sum of the line VAT rounded to 2', round($taxSum, 2), (float) $doc->tax_total, self::CENT);
        $this->chk($area, 'Total = subtotal + VAT', round((float) $doc->sub_total + (float) $doc->tax_total, 2), (float) $doc->grand_total, self::CENT);
        $first = $subs->first();
        $this->ok($area, 'Line amount kept 4 decimals (' . ($first->total ?? $first->line_total) . ')', (string) round((float) ($first->total ?? $first->line_total), 4) === (string) round((float) $this->lines[0][0] * (float) $this->lines[0][1], 4));
        if ((float) ($doc->currency_rate ?? 1) != 1) {
            $this->chk($area, 'Exchange rate kept 6 decimals', (float) self::RATE, (float) $doc->currency_rate, self::CENT);
        }
    }

    /** the entry balances and its control / VAT / income-cost lines equal the document's totals, in both currencies */
    private function checkEntry(string $area, string $type, ?string $no, $doc, int $control, string $controlSide, int $vat, string $vatSide): void
    {
        $subs = $this->entryLines($type, $no);
        $this->balanced($area, $subs);
        $other = $controlSide === 'debit' ? 'credit' : 'debit';
        $ctl = $subs->where('account_id', $control);
        $this->chk($area, 'Receivable / payable line = document total', (float) $doc->grand_total, $ctl->sum($controlSide) - $ctl->sum($other), self::CENT);
        $this->chk($area, 'Receivable / payable line (SAR) = document total in SAR', (float) $doc->base_grand_total, $ctl->sum('base_' . $controlSide) - $ctl->sum('base_' . $other), self::CENT);
        $v = $subs->where('account_id', $vat);
        $this->chk($area, 'VAT line = VAT total', (float) $doc->tax_total, $v->sum($vatSide) - $v->sum($vatSide === 'debit' ? 'credit' : 'debit'), self::CENT);
        $this->chk($area, 'VAT line (SAR) = VAT total in SAR', (float) $doc->base_tax_total, $v->sum('base_' . $vatSide) - $v->sum('base_' . ($vatSide === 'debit' ? 'credit' : 'debit')), self::CENT);
        $rest = $subs->whereNotIn('account_id', [$control, $vat]);
        $this->chk($area, 'Income / cost lines = subtotal', (float) $doc->sub_total, abs($rest->sum('debit') - $rest->sum('credit')), self::CENT);
        $this->chk($area, 'Income / cost lines (SAR) = subtotal in SAR', (float) $doc->base_sub_total, abs($rest->sum('base_debit') - $rest->sum('base_credit')), self::CENT);
    }

    private function checkBalanced(string $area, ?string $type, ?string $no, ?string $linkedType = null, $linkedId = null): void
    {
        $this->balanced($area, $this->entryLines($type, $no, $linkedType, $linkedId));
    }

    private function balanced(string $area, $subs): void
    {
        $this->ok($area, 'Ledger entry posted', $subs->count() > 0);
        $this->chk($area, 'Entry balances: debit = credit', $subs->sum('debit'), $subs->sum('credit'), self::CENT);
        $this->chk($area, 'Entry balances in SAR: debit = credit', $subs->sum('base_debit'), $subs->sum('base_credit'), self::CENT);
        $this->ok($area, 'Every ledger amount has at most 2 decimals', $subs->every(fn ($s) => abs(round((float) $s->base_debit, 2) - (float) $s->base_debit) < 1e-9 && abs(round((float) $s->base_credit, 2) - (float) $s->base_credit) < 1e-9));
    }

    private function entryLines(?string $type, ?string $no, ?string $linkedType = null, $linkedId = null)
    {
        $q = DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('f.company_id', 1);
        $linkedType ? $q->where('f.linked_type', $linkedType)->where('f.linked_id', $linkedId) : $q->where('f.voucher_type', $type)->where('f.voucher_no', $no);
        return $q->get(['s.account_id', 's.debit', 's.credit', 's.base_debit', 's.base_credit'])->map(function ($s) {
            foreach (['debit', 'credit', 'base_debit', 'base_credit'] as $k) $s->$k = (float) $s->$k;
            return $s;
        });
    }

    // ───────────── books ─────────────

    private function books(): array
    {
        $tb = LedgerReports::trialBalance(self::FROM, self::TO);
        return [
            'tb' => [(float) $tb['total_debit'], (float) $tb['total_credit']],
            'vat' => VatReturn::compute(self::FROM, self::TO),
            'ar' => (float) DB::table('finance_subs')->where('company_id', 1)->where('account_id', self::AR)->sum(DB::raw('base_debit - base_credit')),
            'ap' => (float) DB::table('finance_subs')->where('company_id', 1)->where('account_id', self::AP)->sum(DB::raw('base_credit - base_debit')),
        ];
    }

    private function booksAfter(array $before): void
    {
        \App\Services\Finance\LedgerSync::ensureFresh();
        $after = $this->books();
        $this->chk('Books', 'Trial balance: debit = credit', $after['tb'][0], $after['tb'][1], self::CENT);

        // every document this test made (the discount steps included)
        $ci = CustomerInvoice::where('terms', 'like', 'RND-CI-%')->where('status', CustomerInvoiceEnum::APPROVED->value)->get();
        $si = SupplierInvoice::whereIn('id', [$this->ids['RND-SI-SAR'], $this->ids['RND-SI-USD']])->get();
        $cn = CreditNote::where('terms', 'like', self::TAG . ' RND-CN%')->where('status', CreditNoteEnum::APPROVED->value)->get();
        $dn = DebitNote::where('terms', self::TAG . ' RND-DN')->get();
        $outVat = $ci->sum(fn ($d) => (float) $d->base_tax_total) - $cn->sum(fn ($d) => (float) $d->base_tax_total);
        $vatKey = fn ($v, $k) => (float) data_get($v, $k, 0);
        $this->chk('Books', 'VAT return: sales VAT moves by the invoices − credit note VAT (SAR)', round($outVat, 2),
            round($vatKey($after['vat'], 'salesTotal.vat') - $vatKey($before['vat'], 'salesTotal.vat'), 2), self::CENT);
        $exp = Expense::where('reference_number', self::TAG . '-RND-EXP')->get();
        $inVat = $si->sum(fn ($d) => (float) $d->base_tax_total) - $dn->sum(fn ($d) => (float) $d->base_tax_total) + $exp->sum(fn ($d) => (float) $d->base_tax_total);
        $this->chk('Books', 'VAT return: purchase VAT moves by the bills − debit note + expense VAT (SAR)', round($inVat, 2),
            round($vatKey($after['vat'], 'purchasesTotal.vat') - $vatKey($before['vat'], 'purchasesTotal.vat'), 2), self::CENT);

        $collected = (float) DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('f.voucher_type', 'CV')
            ->whereIn('f.voucher_no', Collection::where('notes', 'like', self::TAG . ' RND-COL%')->pluck('row_no'))->where('s.account_id', self::AR)->sum('s.base_credit');
        $arMove = $ci->sum(fn ($d) => (float) $d->base_grand_total) - $cn->sum(fn ($d) => (float) $d->base_grand_total) - $collected;
        $this->chk('Books', 'Receivable account moves by invoices − credit note − collection (SAR)', round($arMove, 2), round($after['ar'] - $before['ar'], 2), self::CENT);

        $paid = (float) DB::table('finance_subs as s')->join('finance as f', 'f.id', '=', 's.finance_id')->where('f.voucher_type', 'PV')
            ->where('f.voucher_no', Payment::where('notes', self::TAG . ' RND-PAY')->value('row_no'))->where('s.account_id', self::AP)->sum('s.base_debit');
        $apMove = $si->sum(fn ($d) => (float) $d->base_grand_total) - $dn->sum(fn ($d) => (float) $d->base_grand_total) - $paid;
        $this->chk('Books', 'Payable account moves by bills − debit note − payment (SAR)', round($apMove, 2), round($after['ap'] - $before['ap'], 2), self::CENT);

        // the reporting columns and allocations are filled by the scheduled syncs (ensureFresh runs at most once a minute)
        Artisan::call('finance:sync-columns');
        Artisan::call('finance:sync-allocations');
        Artisan::call('finance:reconcile');
        $out = Artisan::output();
        preg_match_all('/^FAIL (.*)$/m', $out, $m);
        $this->ok('Books', 'finance:reconcile passes', str_contains($out, 'All checks passed'), implode('; ', $m[1]));
    }
}
