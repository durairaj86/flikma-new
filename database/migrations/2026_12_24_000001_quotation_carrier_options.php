<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quotation carrier options (one quotation, several carriers for the same lane: Option 1 MSC, Option 2 Maersk ...), each with its
 * transit details (transit time, free time at POD, ETD, routing, truck type for land) and its own charge lines; lines without an
 * option apply to every option. A charge line has a basis: fixed (counted), approx (printed "approx.", not counted) or actual
 * (printed "As per actual", no amount). in_total = the line counts in the quotation value (fixed, common or the primary option),
 * kept on save so the list tiles, CRM report and job costs can keep summing in SQL.
 * Header: subject, customer reference / PO, cargo flags for the cargo summary line, term sections. Company: quotation letter settings.
 * Additive only; applied by loading this file (never migrate on flikma_apex).
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('quotation_options')) {
            Schema::create('quotation_options', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('quotation_id');
                $t->unsignedSmallInteger('option_no')->default(1);
                $t->string('carrier', 100)->nullable();
                $t->string('pol', 100)->nullable();
                $t->string('pod', 100)->nullable();
                $t->string('transit_time', 50)->nullable();
                $t->string('free_time', 50)->nullable();
                $t->string('etd', 50)->nullable();
                $t->string('routing', 100)->nullable();
                $t->string('truck_type', 50)->nullable();
                $t->string('remarks', 500)->nullable();
                $t->unsignedBigInteger('carrier_rate_id')->nullable();
                $t->boolean('is_primary')->default(false);
                $t->timestamps();
                $t->index('quotation_id');
                $t->foreign('quotation_id')->references('id')->on('quotations')->cascadeOnDelete();
            });
        }

        Schema::table('quotation_charges', function (Blueprint $t) {
            if (!Schema::hasColumn('quotation_charges', 'option_id')) {
                $t->unsignedBigInteger('option_id')->nullable()->after('quotation_id');
                $t->index('option_id');
            }
            if (!Schema::hasColumn('quotation_charges', 'basis')) {
                $t->string('basis', 10)->default('fixed')->after('option_id');
            }
            if (!Schema::hasColumn('quotation_charges', 'in_total')) {
                $t->boolean('in_total')->default(true)->after('basis');
            }
        });

        Schema::table('quotations', function (Blueprint $t) {
            foreach ([
                'subject' => fn() => $t->string('subject', 255)->nullable(),
                'customer_ref' => fn() => $t->string('customer_ref', 100)->nullable(),
                'stackable' => fn() => $t->boolean('stackable')->nullable(),
                'cargo_type' => fn() => $t->string('cargo_type', 20)->nullable(),
                'weight_class' => fn() => $t->string('weight_class', 20)->nullable(),
                'cargo_summary' => fn() => $t->string('cargo_summary', 255)->nullable(),
                'term_sections' => fn() => $t->json('term_sections')->nullable(),
            ] as $col => $add) {
                if (!Schema::hasColumn('quotations', $col)) {
                    $add();
                }
            }
        });

        if (!Schema::hasColumn('companies', 'quotation_settings')) {
            Schema::table('companies', fn(Blueprint $t) => $t->json('quotation_settings')->nullable());
        }

        // shared freight units (every company sees rows with no company), so a rate can read "USD / 20'" or "SAR / BL"
        foreach ([["20' Container", "20'"], ["40' Container", "40'"], ["40' High Cube", "40'HC"], ['Cubic Meter', 'CBM'], ['Weight / Measure', 'W/M'],
                  ['Bill of Lading', 'BL'], ['Truck', 'Truck'], ['Day', 'Day'], ['Shipment', 'Shipment'], ['Pallet', 'Pallet']] as [$name, $symbol]) {
            if (!DB::table('units')->whereNull('company_id')->where('unit_name', $name)->exists()) {
                DB::table('units')->insert(['unit_name' => $name, 'unit_symbol' => $symbol, 'company_id' => null, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_options');
        Schema::table('quotation_charges', fn(Blueprint $t) => $t->dropColumn(['option_id', 'basis', 'in_total']));
        Schema::table('quotations', fn(Blueprint $t) => $t->dropColumn(['subject', 'customer_ref', 'stackable', 'cargo_type', 'weight_class', 'cargo_summary', 'term_sections']));
        Schema::table('companies', fn(Blueprint $t) => $t->dropColumn('quotation_settings'));
    }
};
