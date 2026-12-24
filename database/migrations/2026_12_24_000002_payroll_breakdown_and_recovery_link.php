<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll fixes (Dec 2026):
 *  - payroll_records keeps the parts of "other deductions" apart (unpaid days, GOSI employee share) plus the employer's GOSI share,
 *    so GOSI is posted to GOSI Payable instead of silently lowering the salary expense;
 *  - loan_installments.payroll_record_id ties a salary recovery to the payroll record that withheld it, so disapprove gives back
 *    exactly that recovery (it used to be matched on amount + date and missed capped or split recoveries).
 * Additive and guarded.
 */
return new class extends Migration
{
    public function up(): void
    {
        $add = function (string $table, string $col, callable $def) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, $col)) {
                Schema::table($table, fn(Blueprint $t) => $def($t));
            }
        };

        $add('payroll_records', 'absent_days', fn($t) => $t->decimal('absent_days', 6, 2)->default(0)->after('other_allowances'));
        $add('payroll_records', 'overtime_amount', fn($t) => $t->decimal('overtime_amount', 15, 2)->default(0)->after('absent_days'));
        $add('payroll_records', 'lop_deduction', fn($t) => $t->decimal('lop_deduction', 15, 2)->default(0)->after('loan_deduction'));
        $add('payroll_records', 'gosi_deduction', fn($t) => $t->decimal('gosi_deduction', 15, 2)->default(0)->after('lop_deduction'));
        $add('payroll_records', 'gosi_employer', fn($t) => $t->decimal('gosi_employer', 15, 2)->default(0)->after('net_payable'));
        $add('loan_installments', 'payroll_record_id', fn($t) => $t->unsignedBigInteger('payroll_record_id')->nullable()->index()->after('loan_id'));
    }

    public function down(): void
    {
    }
};
