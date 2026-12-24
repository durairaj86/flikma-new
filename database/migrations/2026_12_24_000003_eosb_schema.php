<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * End of service benefit (Saudi Labour Law art. 84 / 85):
 *  - eosb_runs: one monthly accrual per company, posted as one voucher (DR EOSB expense / CR 2230 EOSB provision);
 *  - eosb_accruals: the employee lines of a run (entitlement to date and the movement booked that month);
 *  - eosb_settlements: the benefit paid when an employee leaves, releasing the provision;
 *  - companies.eosb_wage_basis: which part of the salary the benefit is worked out on.
 * Additive and guarded.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('eosb_runs')) {
            Schema::create('eosb_runs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedTinyInteger('month');
                $t->unsignedSmallInteger('year');
                $t->date('posting_date');
                $t->decimal('total', 15, 2)->default(0);
                $t->unsignedSmallInteger('employee_count')->default(0);
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'year', 'month']);
            });
        }

        if (!Schema::hasTable('eosb_accruals')) {
            Schema::create('eosb_accruals', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('run_id')->index();
                $t->unsignedBigInteger('employee_id')->index();
                $t->date('as_of');
                $t->decimal('service_years', 8, 4)->default(0);
                $t->decimal('wage', 15, 2)->default(0);
                $t->decimal('entitlement', 15, 2)->default(0);
                $t->decimal('amount', 15, 2)->default(0);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('eosb_settlements')) {
            Schema::create('eosb_settlements', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('employee_id')->index();
                $t->string('reason', 30);
                $t->date('last_working_day');
                $t->decimal('service_years', 8, 4)->default(0);
                $t->decimal('wage', 15, 2)->default(0);
                $t->decimal('full_entitlement', 15, 2)->default(0);
                $t->decimal('factor', 6, 4)->default(1);
                $t->decimal('amount', 15, 2)->default(0);
                $t->decimal('provision_released', 15, 2)->default(0);
                $t->string('status', 20)->default('draft');
                $t->date('payment_date')->nullable();
                $t->unsignedBigInteger('bank_account_id')->nullable();
                $t->string('remarks', 1000)->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamps();
            });
        }

        if (Schema::hasTable('companies') && !Schema::hasColumn('companies', 'eosb_wage_basis')) {
            Schema::table('companies', fn(Blueprint $t) => $t->string('eosb_wage_basis', 20)->default('basic_housing'));
        }
    }

    public function down(): void
    {
    }
};
