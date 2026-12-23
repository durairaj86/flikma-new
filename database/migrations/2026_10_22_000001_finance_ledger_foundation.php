<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance redesign, phase 1 (docs/finance-ledger-design.md): ADDITIVE columns + indexes on finance / finance_subs, then a
 * backfill. Nothing existing is changed or dropped; every current report keeps working. Guarded, so safe to run twice.
 * (This project applies migrations to existing tables by loading the file, never with a blanket `migrate`.)
 */
return new class extends Migration
{
    private const MORPH = [
        'supplier_invoice' => 'supplier_invoice',
        'App\\Models\\Finance\\CustomerInvoice\\CustomerInvoice' => 'customer_invoice',
        'App\\Models\\Finance\\SupplierInvoice\\SupplierInvoice' => 'supplier_invoice',
        'App\\Models\\Finance\\Adjustment\\CreditNote' => 'credit_note',
        'App\\Models\\Finance\\Adjustment\\DebitNote' => 'debit_note',
        'App\\Models\\Finance\\Adjustment\\CustomerDebitNote' => 'customer_debit_note',
        'App\\Models\\Finance\\Collection\\Collection' => 'collection',
        'App\\Models\\Finance\\Payment\\Payment' => 'payment',
        'App\\Models\\Finance\\Expense\\Expense' => 'expense',
    ];

    private const VOUCHER_SOURCE = ['OB' => 'opening_balance', 'JV' => 'journal_voucher', 'TV' => 'transfer_voucher', 'PR' => 'payroll', 'LV' => 'payroll'];

    public function up(): void
    {
        // ---- columns -------------------------------------------------------------------------------------------
        Schema::table('finance', function (Blueprint $t) {
            if (!Schema::hasColumn('finance', 'state')) $t->string('state', 12)->default('posted')->after('is_approved');
            if (!Schema::hasColumn('finance', 'is_provisional')) $t->boolean('is_provisional')->default(false)->after('state');
            if (!Schema::hasColumn('finance', 'reverses_id')) $t->unsignedBigInteger('reverses_id')->nullable()->after('is_provisional');
            if (!Schema::hasColumn('finance', 'reversed_by_id')) $t->unsignedBigInteger('reversed_by_id')->nullable()->after('reverses_id');
            if (!Schema::hasColumn('finance', 'period_year')) $t->unsignedSmallInteger('period_year')->nullable()->after('reversed_by_id');
            if (!Schema::hasColumn('finance', 'period_month')) $t->unsignedTinyInteger('period_month')->nullable()->after('period_year');
            if (!Schema::hasColumn('finance', 'source_type')) $t->string('source_type', 40)->nullable()->after('period_month');
            if (!Schema::hasColumn('finance', 'source_id')) $t->unsignedBigInteger('source_id')->nullable()->after('source_type');
        });

        Schema::table('finance_subs', function (Blueprint $t) {
            if (!Schema::hasColumn('finance_subs', 'entry_date')) $t->date('entry_date')->nullable()->after('reference_date');
            if (!Schema::hasColumn('finance_subs', 'partner_type')) $t->string('partner_type', 10)->nullable()->after('entry_date');
            if (!Schema::hasColumn('finance_subs', 'partner_id')) $t->unsignedBigInteger('partner_id')->nullable()->after('partner_type');
            if (!Schema::hasColumn('finance_subs', 'tax_code')) $t->string('tax_code', 20)->nullable()->after('is_tax_line');
            if (!Schema::hasColumn('finance_subs', 'tax_rate')) $t->decimal('tax_rate', 7, 4)->nullable()->after('tax_code');
            if (!Schema::hasColumn('finance_subs', 'tax_type')) $t->string('tax_type', 8)->nullable()->after('tax_rate');
            if (!Schema::hasColumn('finance_subs', 'taxable_base')) $t->decimal('taxable_base', 15, 2)->nullable()->after('tax_type');
            if (!Schema::hasColumn('finance_subs', 'source_type')) $t->string('source_type', 40)->nullable()->after('taxable_base');
            if (!Schema::hasColumn('finance_subs', 'source_id')) $t->unsignedBigInteger('source_id')->nullable()->after('source_type');
            if (!Schema::hasColumn('finance_subs', 'is_reconcilable')) $t->boolean('is_reconcilable')->default(false)->after('source_id');
        });

        $this->backfill();

        // ---- indexes -------------------------------------------------------------------------------------------
        $this->index('finance', 'fin_company_type_posted', ['company_id', 'voucher_type', 'posted_at']);
        $this->index('finance', 'fin_company_posted', ['company_id', 'posted_at']);
        $this->index('finance', 'fin_source', ['source_type', 'source_id']);
        $this->index('finance_subs', 'fsub_company_account_date', ['company_id', 'account_id', 'entry_date']);
        $this->index('finance_subs', 'fsub_company_partner', ['company_id', 'partner_type', 'partner_id', 'account_id', 'entry_date']);
        $this->index('finance_subs', 'fsub_company_job', ['company_id', 'job_id', 'account_id']);
        $this->index('finance_subs', 'fsub_company_tax', ['company_id', 'tax_type', 'entry_date']);
        $this->index('finance_subs', 'fsub_finance', ['finance_id']);
        $this->index('finance_subs', 'fsub_source', ['source_type', 'source_id']);

        // unique voucher number per company and type: only when there are no duplicates today
        $dups = DB::table('finance')->select('company_id', 'voucher_type', 'voucher_no')->groupBy('company_id', 'voucher_type', 'voucher_no')->havingRaw('count(*) > 1')->get()->count();
        if ($dups === 0 && !$this->hasIndex('finance', 'fin_unique_voucher')) {
            DB::statement('ALTER TABLE finance ADD UNIQUE KEY fin_unique_voucher (company_id, voucher_type, voucher_no)');
        }

        // line -> entry foreign key, only when no line is orphaned
        $orphans = DB::table('finance_subs as s')->leftJoin('finance as f', 'f.id', '=', 's.finance_id')->whereNull('f.id')->count();
        $fk = DB::selectOne("SELECT COUNT(*) c FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'finance_subs' AND constraint_name = 'finance_subs_finance_id_foreign'")->c;
        if ($orphans === 0 && !$fk) {
            DB::statement('ALTER TABLE finance_subs ADD CONSTRAINT finance_subs_finance_id_foreign FOREIGN KEY (finance_id) REFERENCES finance (id) ON DELETE CASCADE');
        }
    }

    /**
     * Fill the reporting columns that are still empty (idempotent). $companyId limits every statement to one company: report
     * pages run it for the current company (LedgerSync::ensureFresh); the migration and the hourly command run it for all.
     */
    public function backfill(?int $companyId = null): void
    {
        $co = fn ($q, string $col = 'company_id') => $companyId ? $q->where($col, $companyId) : $q;
        $raw = $companyId ? ' AND f.company_id = ' . (int) $companyId : '';
        $rawSub = $companyId ? ' AND company_id = ' . (int) $companyId : '';
        // shared accounts (company_id NULL) and the company's own
        $accounts = fn (string $code) => DB::table('accounts')->where('code', $code)
            ->when($companyId, fn ($q) => $q->where(fn ($w) => $w->where('company_id', $companyId)->orWhereNull('company_id')))->pluck('id')->all();

        $co(DB::table('finance'))->where('is_approved', 0)->where('state', 'posted')->update(['state' => 'draft']);
        DB::statement("UPDATE finance f SET f.period_year = YEAR(COALESCE(f.posted_at, f.reference_date)), f.period_month = MONTH(COALESCE(f.posted_at, f.reference_date)) WHERE f.period_year IS NULL AND COALESCE(f.posted_at, f.reference_date) IS NOT NULL$raw");

        foreach (self::MORPH as $class => $name) {
            $co(DB::table('finance'))->whereNull('source_type')->where('linked_type', $class)->update(['source_type' => $name, 'source_id' => DB::raw('linked_id')]);
        }
        foreach (self::VOUCHER_SOURCE as $voucher => $name) {
            $co(DB::table('finance'))->whereNull('source_type')->where('voucher_type', $voucher)->update(['source_type' => $name, 'source_id' => DB::raw('COALESCE(linked_id, id)')]);
        }

        // lines and their entry always share the company (s.company_id = f.company_id)
        DB::statement("UPDATE finance_subs s JOIN finance f ON f.id = s.finance_id AND f.company_id = s.company_id SET s.entry_date = COALESCE(s.reference_date, f.reference_date, f.posted_at) WHERE s.entry_date IS NULL$raw");
        DB::statement("UPDATE finance_subs s JOIN finance f ON f.id = s.finance_id AND f.company_id = s.company_id SET s.source_type = f.source_type, s.source_id = f.source_id WHERE s.source_type IS NULL AND f.source_type IS NOT NULL$raw");
        // a line without a job takes the job of its entry
        DB::statement("UPDATE finance_subs s JOIN finance f ON f.id = s.finance_id AND f.company_id = s.company_id SET s.job_id = f.job_id, s.job_no = COALESCE(s.job_no, f.job_no) WHERE s.job_id IS NULL AND f.job_id IS NOT NULL$raw");

        // receivable / payable control lines: the only lines that can be settled, and the only ones that carry the partner
        $ar = $accounts('1130');
        $ap = $accounts('2110');
        if ($ar) {
            $co(DB::table('finance_subs'))->whereIn('account_id', $ar)->whereNotNull('customer_id')->whereNull('partner_type')
                ->update(['partner_type' => 'customer', 'partner_id' => DB::raw('customer_id'), 'is_reconcilable' => 1]);
        }
        if ($ap) {
            $co(DB::table('finance_subs'))->whereIn('account_id', $ap)->whereNotNull('supplier_id')->whereNull('partner_type')
                ->update(['partner_type' => 'supplier', 'partner_id' => DB::raw('supplier_id'), 'is_reconcilable' => 1]);
        }

        // tax lines: type from the VAT account; rate = tax / taxable base of the entry (approximate where one entry mixes rates)
        $in = $accounts('1150');
        $out = $accounts('2130');
        if ($in) $co(DB::table('finance_subs'))->where('is_tax_line', 1)->whereNull('tax_type')->whereIn('account_id', $in)->update(['tax_type' => 'input']);
        if ($out) $co(DB::table('finance_subs'))->where('is_tax_line', 1)->whereNull('tax_type')->whereIn('account_id', $out)->update(['tax_type' => 'output']);
        DB::statement("
            UPDATE finance_subs s
            JOIN (
                SELECT t.finance_id,
                       SUM(ABS(t.base_debit - t.base_credit)) AS tax_amt,
                       MAX(f.base_total_debit) - SUM(ABS(t.base_debit - t.base_credit)) AS base_amt
                FROM finance_subs t JOIN finance f ON f.id = t.finance_id AND f.company_id = t.company_id
                WHERE t.is_tax_line = 1$raw
                GROUP BY t.finance_id
            ) x ON x.finance_id = s.finance_id
            SET s.taxable_base = ROUND(x.base_amt, 2),
                s.tax_rate = IF(x.base_amt > 0, ROUND(x.tax_amt / x.base_amt * 100, 4), NULL)
            WHERE s.is_tax_line = 1 AND s.tax_rate IS NULL AND x.base_amt > 0" . ($companyId ? ' AND s.company_id = ' . (int) $companyId : '') . "
        ");
        DB::statement("UPDATE finance_subs SET tax_code = CONCAT('S', ROUND(tax_rate)) WHERE is_tax_line = 1 AND tax_code IS NULL AND tax_rate > 0$rawSub");
    }

    public function down(): void
    {
        // Intentionally empty: the columns are additive and hold backfilled data; remove them by hand if ever needed.
    }

    private function hasIndex(string $table, string $name): bool
    {
        return (bool) DB::selectOne('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1', [$table, $name]);
    }

    private function index(string $table, string $name, array $cols): void
    {
        if (!$this->hasIndex($table, $name)) {
            DB::statement(sprintf('ALTER TABLE `%s` ADD INDEX `%s` (%s)', $table, $name, implode(',', array_map(fn ($c) => "`$c`", $cols))));
        }
    }
};
