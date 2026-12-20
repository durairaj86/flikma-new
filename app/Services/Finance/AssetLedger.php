<?php

namespace App\Services\Finance;

use App\Enums\AssetStatusEnum;
use App\Models\Finance\Account\Account;
use App\Models\Finance\Asset\Asset;
use App\Models\Finance\Asset\AssetDepreciation;
use App\Models\Finance\Finance;
use App\Models\Master\PeriodClosing;
use App\Services\DocumentNumber;
use App\Services\Payroll\PayrollLedger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Accounting for fixed assets (ported from fatoora-invoice FixedAssetService). Every posting is one balanced voucher
 * (finance + finance_subs, voucher type FA), so it shows in the Journal, General Ledger, Trial Balance and Balance Sheet:
 *
 *   purchase      DR Asset                 CR Cash / Bank / Payable   (funding = account; nothing when the asset is already
 *                                                                       in the books through a supplier invoice or expense)
 *   brought fwd   DR Asset                 CR Accumulated Depreciation + Owner Capital   (funding = opening)
 *   depreciation  DR Depreciation Expense  CR Accumulated Depreciation   (one voucher per month, dated the month end)
 *   disposal      DR Accumulated + money received, CR Asset, gain / loss to "Gain / Loss on Asset Disposal"
 *
 * These vouchers are managed from the Assets screen only. Every failure is a RuntimeException with a message for the user.
 */
class AssetLedger
{
    public const VOUCHER_TYPE = 'FA';

    /** Default accounts by code: [name, type, parent code]. Found in the chart, created for the company when missing. */
    private const DEFAULTS = [
        'asset' => ['1220', 'Office Equipment', 'Asset', '1200'],
        'accumulated' => ['1250', 'Accumulated Depreciation', 'Asset', '1200'],
        'expense' => ['5270', 'Depreciation Expense', 'Expense', '5000'],
        'disposal' => ['4185', 'Gain / Loss on Asset Disposal', 'Income', '4000'],
        'opening' => ['3100', 'Owner Capital', 'Equity', '3000'],
    ];

    public function defaultAccount(string $key): Account
    {
        [$code, $name, $type, $parent] = self::DEFAULTS[$key];

        return app(PayrollLedger::class)->account($code, $type, $name, $parent);
    }

    /** Default account when it already exists; nothing is created just by opening the form. */
    public function findDefaultAccount(string $key): ?Account
    {
        [$code] = self::DEFAULTS[$key];
        $companyId = companyId() ?: null;

        return Account::withoutGlobalScopes()->where('code', $code)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))
            ->orderByRaw('company_id is null')->first();
    }

    public function nextAssetNo(): string
    {
        $prefix = 'FA/' . date('y') . '/';

        return $prefix . str_pad((string) DocumentNumber::next(Asset::class, $prefix), 4, '0', STR_PAD_LEFT);
    }

    // ───────────────────────── purchase ─────────────────────────

    /** The entry that brings the asset onto the books. Nothing is posted when it is already in the accounts. */
    public function recordPurchase(Asset $asset): void
    {
        if ($asset->purchase_finance_id) {
            $this->assertOpenFinance($asset->purchase_finance_id);
        }
        $this->removeFinance($asset->purchase_finance_id);
        $asset->purchase_finance_id = null;

        if ($asset->funding === 'none') {
            $asset->saveQuietly();

            return;
        }

        // an asset brought forward is opened the day before its depreciation starts here (the go-live date),
        // not on its old purchase date, which is usually inside a closed period
        $date = $asset->funding === 'opening'
            ? $asset->startMonth()->copy()->subDay()->toDateString()
            : Carbon::parse($asset->getRawOriginal('acquisition_date'))->toDateString();
        $this->assertOpen($date);

        $cost = round((float) $asset->cost, 2);
        $label = "{$asset->row_no} {$asset->name_en}";
        $lines = [[$asset->running_asset_account_id, $cost, 0, $label]];

        if ($asset->funding === 'opening') {
            $acc = round((float) $asset->initial_accumulated, 2);
            if ($acc > 0) {
                $lines[] = [$asset->accumulated_account_id, 0, $acc, __('Depreciation brought forward')];
            }
            $lines[] = [$this->defaultAccount('opening')->id, 0, round($cost - $acc, 2), __('Asset brought forward')];
        } else {
            $lines[] = [$asset->funding_account_id, 0, $cost, $label];
        }

        $finance = $this->post($date, __('Fixed asset :no - :name', ['no' => $asset->row_no, 'name' => $asset->name_en]), $lines, Asset::class, $asset->id, 'asset_purchase');
        $asset->purchase_finance_id = $finance->id;
        $asset->saveQuietly();
    }

    // ───────────────────────── depreciation ─────────────────────────

    /**
     * Post depreciation for every asset up to and including $untilPeriod (YYYY-MM). Missing months are caught up one voucher
     * per month, so the P&L of each month carries its own charge. Returns [period => amount] for what was posted.
     */
    public function run(string $untilPeriod): array
    {
        $until = Carbon::parse($untilPeriod . '-01')->startOfMonth();
        $assets = Asset::with('depreciations')
            ->where('status', '!=', AssetStatusEnum::DISPOSED->value)
            ->whereDate('depreciation_start_date', '<=', $until->copy()->endOfMonth()->toDateString())->get();

        $plan = [];   // period => [[asset, amount], ...]
        foreach ($assets as $asset) {
            $monthly = $asset->monthlyDepreciation();
            $left = $asset->remainingDepreciable();
            $last = $asset->depreciations->max('period');
            $month = $last ? Carbon::parse($last . '-01')->startOfMonth()->addMonth() : $asset->startMonth();

            while ($month->lessThanOrEqualTo($until) && $left > 0.004) {
                $amount = round(min($monthly, $left), 2);
                $plan[$month->format('Y-m')][] = [$asset, $amount];
                $left = round($left - $amount, 2);
                $month->addMonth();
            }
        }
        ksort($plan);

        $posted = [];
        DB::transaction(function () use ($plan, &$posted) {
            foreach ($plan as $period => $rows) {
                $date = Carbon::parse($period . '-01')->endOfMonth()->toDateString();
                $this->assertOpen($date);
                $lines = [];
                foreach ($rows as [$asset, $amount]) {
                    $label = "{$asset->row_no} {$asset->name_en}";
                    $lines[] = [$asset->depreciation_expense_account_id, $amount, 0, $label];
                    $lines[] = [$asset->accumulated_account_id, 0, $amount, $label];
                }
                $finance = $this->post($date, __('Depreciation for :p', ['p' => Carbon::parse($date)->format('M Y')]), $lines, null, null, 'asset_depreciation');
                foreach ($rows as [$asset, $amount]) {
                    $accumulated = round($asset->accumulated() + $amount, 2);
                    AssetDepreciation::create([
                        'company_id' => companyId(), 'asset_id' => $asset->id, 'finance_id' => $finance->id, 'period' => $period,
                        'period_start' => $period . '-01', 'period_end' => $date, 'amount' => $amount,
                        'accumulated' => $accumulated, 'book_value' => round((float) $asset->cost - $accumulated, 2), 'posted' => true,
                    ]);
                    $asset->unsetRelation('depreciations');
                }
                $posted[$period] = round(collect($rows)->sum(fn ($r) => $r[1]), 2);
            }
        });

        foreach ($assets as $asset) {
            $asset->refreshStatus();
        }

        return $posted;
    }

    /** Undo the latest depreciation month (all assets of that month), so it can be run again after a correction. */
    public function undoLast(): ?string
    {
        $period = AssetDepreciation::max('period');
        if (! $period) {
            return null;
        }
        $disposed = AssetDepreciation::where('period', $period)
            ->whereIn('asset_id', Asset::where('status', AssetStatusEnum::DISPOSED->value)->select('id'))->exists();
        if ($disposed) {
            throw new \RuntimeException(__('An asset disposed after this month is included. Undo its disposal first.'));
        }

        DB::transaction(function () use ($period) {
            $rows = AssetDepreciation::where('period', $period)->get();
            foreach ($rows->pluck('finance_id')->unique()->filter() as $financeId) {
                $this->assertOpenFinance($financeId);
                $this->removeFinance($financeId);
            }
            AssetDepreciation::where('period', $period)->delete();
            Asset::whereIn('id', $rows->pluck('asset_id'))->get()->each->refreshStatus();
        });

        return $period;
    }

    // ───────────────────────── disposal ─────────────────────────

    /** Sell or scrap: remove cost and accumulated depreciation, book the money received and the gain / loss. */
    public function dispose(Asset $asset, string $date, float $amount, ?int $accountId): void
    {
        $this->assertOpen($date);
        $last = $asset->lastPeriod();
        if ($last && $last > Carbon::parse($date)->format('Y-m')) {
            throw new \RuntimeException(__('Depreciation is already posted after this date. Undo it first or pick a later date.'));
        }

        DB::transaction(function () use ($asset, $date, $amount, $accountId) {
            $cost = round((float) $asset->cost, 2);
            $acc = $asset->accumulated();
            $amount = round($amount, 2);
            $gain = round($amount - ($cost - $acc), 2);
            $label = "{$asset->row_no} {$asset->name_en}";

            $lines = [];
            if ($acc > 0) {
                $lines[] = [$asset->accumulated_account_id, $acc, 0, $label];
            }
            if ($amount > 0) {
                $lines[] = [$accountId, $amount, 0, __('Sale of :a', ['a' => $label])];
            }
            $lines[] = [$asset->running_asset_account_id, 0, $cost, $label];
            if (abs($gain) >= 0.01) {
                $lines[] = [$this->defaultAccount('disposal')->id, $gain < 0 ? -$gain : 0, $gain > 0 ? $gain : 0, $gain > 0 ? __('Gain on disposal') : __('Loss on disposal')];
            }

            $finance = $this->post($date, __('Disposal of fixed asset :no - :name', ['no' => $asset->row_no, 'name' => $asset->name_en]), $lines, Asset::class, $asset->id, 'asset_disposal');
            $asset->forceFill([
                'status' => AssetStatusEnum::DISPOSED->value, 'disposed_at' => $date, 'disposal_amount' => $amount,
                'disposal_account_id' => $amount > 0 ? $accountId : null, 'disposal_finance_id' => $finance->id,
            ])->save();
        });
    }

    public function undoDisposal(Asset $asset): void
    {
        $this->assertOpen(Carbon::parse($asset->getRawOriginal('disposed_at'))->toDateString());
        DB::transaction(function () use ($asset) {
            $this->removeFinance($asset->disposal_finance_id);
            $asset->forceFill([
                'status' => AssetStatusEnum::CURRENT->value, 'disposed_at' => null, 'disposal_amount' => null,
                'disposal_account_id' => null, 'disposal_finance_id' => null,
            ])->save();
            $asset->refreshStatus();
        });
    }

    /** Removes the asset with every voucher it posted. Only allowed while no depreciation is posted. */
    public function delete(Asset $asset): void
    {
        if ($asset->depreciations()->exists()) {
            throw new \RuntimeException(__('Depreciation is posted for this asset. Undo the depreciation months first, or dispose of the asset instead.'));
        }
        DB::transaction(function () use ($asset) {
            foreach ([$asset->purchase_finance_id, $asset->disposal_finance_id] as $financeId) {
                if ($financeId) {
                    $this->assertOpenFinance($financeId);
                    $this->removeFinance($financeId);
                }
            }
            $asset->delete();
        });
    }

    // ───────────────────────── ledger ─────────────────────────

    /** The vouchers an asset is part of, for its overview: purchase, its depreciation months, disposal. */
    public function entriesFor(Asset $asset)
    {
        $ids = array_filter([$asset->purchase_finance_id, $asset->disposal_finance_id]);
        $ids = array_merge($ids, $asset->depreciations->pluck('finance_id')->filter()->all());

        return Finance::withoutGlobalScopes()->whereIn('id', array_unique($ids))->orderBy('reference_date')->orderBy('id')->get(['id', 'voucher_no', 'reference_date', 'narration', 'total_debit']);
    }

    /** $lines: [account_id, debit, credit, description]. */
    private function post(string $date, string $narration, array $lines, ?string $linkedType, ?int $linkedId, string $source): Finance
    {
        $company = companyId() ?: null;
        $cur = strtoupper((string) (optional(function_exists('authUserCompany') ? authUserCompany() : null)->base_currency ?: 'SAR'));
        $total = round(collect($lines)->sum(fn ($l) => $l[1]), 2);
        if (abs($total - round(collect($lines)->sum(fn ($l) => $l[2]), 2)) >= 0.005) {
            throw new \RuntimeException(__('The entry does not balance.'));
        }
        foreach ($lines as $l) {
            if (empty($l[0])) {
                throw new \RuntimeException(__('An account for the entry is missing.'));
            }
        }

        $yy = date('y', strtotime($date));
        $last = (int) DB::table('finance')->where('company_id', $company)->where('voucher_type', self::VOUCHER_TYPE)->where('voucher_no', 'like', self::VOUCHER_TYPE . "/$yy/%")
            ->lockForUpdate()->selectRaw("COALESCE(MAX(CAST(SUBSTRING_INDEX(voucher_no, '/', -1) AS UNSIGNED)), 0) n")->value('n');
        $voucherNo = sprintf('%s/%s/%04d', self::VOUCHER_TYPE, $yy, $last + 1);
        $now = now();

        $financeId = DB::table('finance')->insertGetId([
            'voucher_no' => $voucherNo, 'voucher_type' => self::VOUCHER_TYPE, 'reference_no' => $voucherNo, 'reference_date' => $date,
            'narration' => $narration, 'currency' => $cur, 'exchange_rate' => 1, 'base_currency' => $cur,
            'total_debit' => $total, 'total_credit' => $total, 'base_total_debit' => $total, 'base_total_credit' => $total,
            'is_approved' => 1, 'state' => 'posted', 'posted_at' => $now, 'period_year' => (int) date('Y', strtotime($date)), 'period_month' => (int) date('n', strtotime($date)),
            'linked_id' => $linkedId, 'linked_type' => $linkedType, 'source_type' => $source, 'source_id' => $linkedId,
            'company_id' => $company, 'user_id' => auth()->id(), 'created_at' => $now, 'updated_at' => $now,
        ]);

        DB::table('finance_subs')->insert(array_map(fn ($l) => [
            'finance_id' => $financeId, 'voucher_no' => $voucherNo, 'voucher_type' => self::VOUCHER_TYPE, 'reference_no' => $voucherNo,
            'reference_date' => $date, 'entry_date' => $date, 'account_id' => $l[0], 'description' => $l[3],
            'debit' => $l[1], 'credit' => $l[2], 'base_debit' => $l[1], 'base_credit' => $l[2],
            'currency' => $cur, 'base_currency' => $cur, 'exchange_rate' => 1, 'is_tax_line' => 0, 'is_auto_generated' => 1,
            'linked_id' => $linkedId, 'linked_type' => $linkedType, 'source_type' => $source, 'source_id' => $linkedId,
            'user_id' => auth()->id(), 'company_id' => $company, 'created_at' => $now, 'updated_at' => $now,
        ], $lines));

        return Finance::withoutGlobalScopes()->find($financeId);
    }

    private function removeFinance(?int $financeId): void
    {
        if (! $financeId) {
            return;
        }
        DB::table('finance_subs')->where('finance_id', $financeId)->where('company_id', companyId())->delete();
        Finance::where('id', $financeId)->delete();
    }

    private function assertOpen(string $date): void
    {
        if (PeriodClosing::isLocked($date, companyId())) {
            throw new \RuntimeException(__('The date :d is in a closed accounting period. Ask your administrator to reopen the period first.', ['d' => Carbon::parse($date)->format('d-m-Y')]));
        }
    }

    private function assertOpenFinance(?int $financeId): void
    {
        $date = $financeId ? Finance::where('id', $financeId)->value('reference_date') : null;
        if ($date) {
            $this->assertOpen(Carbon::parse($date)->toDateString());
        }
    }
}
