<?php

namespace App\Models\Finance\Account;

use App\Models\BaseModel;
use App\Traits\CompanyScopeWithNullTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Traits\CompanyOrGlobalScopeTrait;

class Account extends BaseModel
{
    use CompanyOrGlobalScopeTrait, CompanyScopeWithNullTrait, SoftDeletes;
    protected $fillable = [
        'name', 'code', 'type', 'parent_id', 'account_number',
        'is_grouped', 'is_last', 'is_level', 'is_active'
    ];

    // Parent account
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    // Child accounts
    public function children(): HasMany
    {
        return $this->hasMany(Account::class, 'parent_id');
    }

    public function scopeActive($q)
    {
        return $q->where('accounts.is_active', 1);
    }

    /** Accounts the finance reports show: active ones, plus inactive ones that still carry entries (else Dr ≠ Cr). */
    public function scopeReportable($q)
    {
        return $q->where(fn ($w) => $w->where('accounts.is_active', 1)
            ->orWhereIn('accounts.id', \App\Models\Finance\FinanceLedger::query()->select('account_id')));
    }

    /** True when entries are posted to the account (it must then stay active). */
    public static function hasEntries(int $id): bool
    {
        return \App\Models\Finance\FinanceLedger::query()->where('account_id', $id)->exists();
    }

    /** Leaf accounts only: entries are posted to these, never to a group. */
    public function scopePosting($q)
    {
        return $q->where('accounts.is_last', 1);
    }

    /**
     * Cash and bank accounts: asset accounts whose name says cash / bank, plus everything nested under them
     * (a sub-account such as "SBI" does not repeat the word "bank").
     */
    /**
     * Accounts a document line (invoice, note, expense) may never use: cash / bank and the receivable, payable and VAT
     * control accounts, which the poster adds itself. Shared by the save check and the line account dropdowns.
     */
    public static function blockedOnDocumentLines(): array
    {
        static $ids = [];
        $key = companyId();
        return $ids[$key] ??= array_values(array_unique(array_merge(
            static::query()->cashOrBank()->pluck('accounts.id')->all(),
            static::whereIn('code', ['1130', '2110', '1150', '2130', '4190'])->pluck('id')->all()   // + 4190 Sales Discount: posted by the system from the line discount
        )));
    }

    public function scopeCashOrBank($q)
    {
        $matched = static::query()->where('type', 'Asset')
            ->where(fn($w) => $w->where('name', 'like', '%cash%')->orWhere('name', 'like', '%bank%'))
            ->pluck('id')->all();
        if (!$matched) {
            return $q->whereRaw('1 = 0');
        }

        $all = $matched;
        $frontier = $matched;
        for ($depth = 0; $depth < 5 && $frontier; $depth++) {
            $children = array_values(array_diff(static::query()->whereIn('parent_id', $frontier)->pluck('id')->all(), $all));
            if (!$children) {
                break;
            }
            $all = array_merge($all, $children);
            $frontier = $children;
        }

        return $q->whereIn('accounts.id', $all);
    }

    /** 4190 Sales Discount: the discount given on customer invoice lines (before VAT), posted as a debit next to the gross revenue. */
    public static function salesDiscountAccountId(): int
    {
        static $id = null;

        return $id ??= (int) static::withoutGlobalScopes()->whereNull('company_id')->where('code', '4190')->value('id');
    }

    /** 4180 Exchange Gain / Loss: where the booking-rate vs settlement-rate difference of foreign-currency documents goes. */
    public static function exchangeAccountId(): int
    {
        static $id = null;

        return $id ??= (int) static::withoutGlobalScopes()->whereNull('company_id')->where('code', '4180')->value('id');
    }
}
