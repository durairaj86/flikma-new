<?php

namespace App\Http\Controllers\Finance\Asset;

use App\Enums\AssetStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Finance\Account\Account;
use App\Models\Finance\Asset\Asset;
use App\Models\Finance\Asset\AssetCategory;
use App\Models\Finance\Asset\AssetDepreciation;
use App\Services\Finance\AssetLedger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

/**
 * Fixed assets: register, monthly depreciation, disposal. Everything that touches the books goes through AssetLedger
 * (one posted voucher per entry); this controller only validates and answers.
 */
class AssetController extends Controller
{
    public function __construct(private AssetLedger $ledger) {}

    public function fetchAllRows(Request $request)
    {
        $filter = $request->filterData ?? [];

        $rows = Asset::with(['category:id,name_en,name_ar', 'supplier:id,name_en', 'depreciations:id,asset_id,amount'])
            ->when(!empty($filter['customSearch']), function ($q) use ($filter) {
                $s = $filter['customSearch'];
                $q->where(function ($w) use ($s) {
                    $w->where('name_en', 'like', "%{$s}%")
                        ->orWhere('name_ar', 'like', "%{$s}%")
                        ->orWhere('row_no', 'like', "%{$s}%")
                        ->orWhere('serial_no', 'like', "%{$s}%")
                        ->orWhere('invoice_number', 'like', "%{$s}%");
                });
            })
            ->orderByDesc('assets.id');

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => fn($m) => $m->id,
                'data-name' => fn($m) => 'Asset #' . htmlspecialchars($m->row_no ?? $m->id, ENT_QUOTES, 'UTF-8'),
                'class' => 'row-item',
                'id' => fn($m) => 'asset-' . str_replace('/', '-', strtolower($m->row_no ?? $m->id)),
            ])
            ->addColumn('category_name', fn($m) => $m->category?->name_en ?? '-')
            ->addColumn('supplier_name', fn($m) => $m->supplier?->name_en ?? '-')
            ->editColumn('acquisition_date', fn($m) => $m->acquisition_date)
            ->editColumn('invoice_date', fn($m) => $m->invoice_date ? Carbon::parse($m->invoice_date)->format('d-m-Y') : '-')
            ->addColumn('status_badge', function ($m) {
                $status = (int) $m->status;
                $cls = match ($status) {
                    AssetStatusEnum::RUNNING->value => 'info',
                    AssetStatusEnum::CLOSED->value => 'dark',
                    AssetStatusEnum::DISPOSED->value => 'danger',
                    default => 'secondary',
                };
                $label = AssetStatusEnum::tryFrom($status)?->label() ?? __('Unknown');

                return '<span class="badge bg-' . $cls . '">' . e($label) . '</span>';
            })
            ->addColumn('accumulated', fn($m) => number_format($m->accumulated(), decimals()))
            ->addColumn('book_value', fn($m) => number_format($m->isDisposed() ? 0 : max(0, $m->bookValue()), decimals()))
            ->rawColumns(['actions', 'status_badge'])
            ->toJson();
    }

    public function modal(Request $request)
    {
        $asset = new Asset([
            'row_no' => $this->ledger->nextAssetNo(),
            'acquisition_date' => today(), 'depreciation_start_date' => today()->startOfMonth(),
            'useful_life_months' => 60, 'residual_value' => 0, 'initial_accumulated' => 0, 'funding' => 'none',
            'depreciation_method' => 'straight_line',
            // the default accounts when they exist; otherwise they are created on save, not on opening the form
            'running_asset_account_id' => $this->ledger->findDefaultAccount('asset')?->id,
            'accumulated_account_id' => $this->ledger->findDefaultAccount('accumulated')?->id,
            'depreciation_expense_account_id' => $this->ledger->findDefaultAccount('expense')?->id,
        ]);

        return view('modules.finance.asset.asset-form', $this->formData($asset));
    }

    public function edit(Request $request, $id)
    {
        $asset = Asset::with(['category', 'depreciations'])->findOrFail($id);

        return view('modules.finance.asset.asset-form', $this->formData($asset));
    }

    public function store(Request $request)
    {
        $id = $request->input('data-id');
        $asset = $id ? Asset::findOrFail($id) : null;
        if ($asset?->isDisposed()) {
            return $this->fail(__('A disposed asset cannot be edited. Undo the disposal first.'));
        }

        $data = $this->validated($request, $asset);

        try {
            $asset = DB::transaction(function () use ($data, $asset) {
                if ($asset) {
                    $asset->fill($data + ['updated_by' => auth()->id()])->save();
                } else {
                    // the list is company scoped: an asset saved without its company never shows again
                    $asset = Asset::create($data + ['company_id' => companyId(), 'created_by' => auth()->id(), 'status' => AssetStatusEnum::CURRENT->value, 'is_active' => 1]);
                }
                if (! $asset->depreciations()->exists()) {
                    $this->ledger->recordPurchase($asset);
                }

                return $asset;
            });
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => $id ? __('Asset updated successfully') : __('Asset created successfully'),
            'id' => $asset->id,
        ]);
    }

    public function actions($id)
    {
        $asset = Asset::select('id', 'row_no', 'status', 'company_id')->findOrFail($id);
        $disposed = $asset->isDisposed();
        $contextMenu = collect([]);

        $contextMenu->push(['label' => __('View'), 'id' => 'row_view', 'class' => 'row_view', 'data-id' => $asset->id, 'type' => 'item', 'icon' => 'view']);
        $contextMenu->push([
            'label' => __('Print'), 'id' => 'row_print', 'class' => 'row_print', 'data-id' => $asset->id, 'type' => 'item', 'icon' => 'print',
            'onclick' => 'ASSET.printPreview(' . $asset->id . ')', 'separator' => 'after',
        ]);
        if ($disposed) {
            $contextMenu->push(['label' => __('Undo disposal'), 'id' => 'row_undo_disposal', 'class' => 'row_undo_disposal', 'data-id' => $asset->id, 'type' => 'item', 'icon' => 'rejected']);
        } else {
            $contextMenu->push(['label' => __('Dispose / Sell'), 'id' => 'row_dispose', 'class' => 'row_dispose', 'data-id' => $asset->id, 'type' => 'item', 'icon' => 'action']);
            $contextMenu->push(['label' => __('Edit'), 'id' => 'row_edit', 'class' => 'row_edit', 'data-id' => $asset->id, 'type' => 'item', 'icon' => 'edit']);
        }
        $contextMenu->push(['label' => __('Delete'), 'id' => 'row_delete', 'class' => 'row_delete', 'data-id' => $asset->id, 'type' => 'item', 'icon' => 'delete']);

        return response()->json($contextMenu->values());
    }

    public function overview($id)
    {
        return view('modules.finance.asset.view-overview', $this->overviewData($id));
    }

    public function print($id)
    {
        return view('modules.finance.asset.asset-print', $this->overviewData($id));
    }

    // ───────────────────────── depreciation ─────────────────────────

    public function runModal()
    {
        $last = AssetDepreciation::max('period');
        $suggest = $last ? Carbon::parse($last . '-01')->startOfMonth()->addMonth()->format('Y-m') : now()->subMonth()->format('Y-m');
        if ($suggest > now()->format('Y-m')) {
            $suggest = now()->format('Y-m');
        }
        $months = collect(range(0, 23))->mapWithKeys(fn ($i) => [now()->startOfMonth()->subMonths($i)->format('Y-m') => now()->startOfMonth()->subMonths($i)->translatedFormat('F Y')]);

        return view('modules.finance.asset.asset-run', ['months' => $months, 'suggest' => $suggest, 'last' => $last ? Carbon::parse($last . '-01')->translatedFormat('F Y') : null]);
    }

    public function run(Request $request)
    {
        $data = $request->validate(['period' => ['required', 'date_format:Y-m', 'before_or_equal:' . now()->format('Y-m')]]);

        try {
            $posted = $this->ledger->run($data['period']);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
        if (! $posted) {
            return response()->json(['status' => 'success', 'message' => __('Nothing to post: depreciation is already up to date until :p.', ['p' => Carbon::parse($data['period'] . '-01')->translatedFormat('F Y')])]);
        }
        $months = collect($posted)->map(fn ($v, $p) => Carbon::parse($p . '-01')->translatedFormat('M Y') . ' ' . number_format($v, 2))->implode(', ');

        return response()->json(['status' => 'success', 'message' => __('Depreciation posted: :m', ['m' => $months])]);
    }

    public function undoDepreciation()
    {
        try {
            $period = $this->ledger->undoLast();
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return response()->json(['status' => 'success', 'message' => $period
            ? __('Depreciation for :p removed.', ['p' => Carbon::parse($period . '-01')->translatedFormat('F Y')])
            : __('No depreciation to undo.')]);
    }

    // ───────────────────────── disposal ─────────────────────────

    public function disposeModal($id)
    {
        $asset = Asset::findOrFail($id);
        if ($asset->isDisposed()) {
            return response('<div class="p-4">' . e(__('This asset is already disposed.')) . '</div>');
        }

        return view('modules.finance.asset.asset-dispose', ['asset' => $asset, 'accounts' => $this->cashBankAccounts()]);
    }

    public function dispose(Request $request, $id)
    {
        $asset = Asset::findOrFail($id);
        if ($asset->isDisposed()) {
            return $this->fail(__('This asset is already disposed.'));
        }
        $data = $request->validate([
            'disposed_at' => ['required', 'date'],
            'disposal_amount' => ['nullable', 'string', 'max:20'],
            'disposal_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
        ]);
        $amount = (float) str_replace(',', '', $data['disposal_amount'] ?? 0);
        if ($amount < 0) {
            throw ValidationException::withMessages(['disposal_amount' => __('The amount cannot be negative.')]);
        }
        if ($amount > 0 && empty($data['disposal_account_id'])) {
            throw ValidationException::withMessages(['disposal_account_id' => __('Pick the account the sale money was received in.')]);
        }
        $date = formDate($data['disposed_at']);
        if ($date < Carbon::parse($asset->getRawOriginal('acquisition_date'))->toDateString()) {
            throw ValidationException::withMessages(['disposed_at' => __('The disposal date cannot be before the purchase date.')]);
        }

        try {
            $this->ledger->dispose($asset, $date, $amount, $data['disposal_account_id'] ?? null);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return response()->json(['status' => 'success', 'message' => __('Asset :no disposed.', ['no' => $asset->row_no])]);
    }

    public function undoDisposal($id)
    {
        $asset = Asset::findOrFail($id);
        if (! $asset->isDisposed()) {
            return $this->fail(__('This asset is not disposed.'));
        }
        try {
            $this->ledger->undoDisposal($asset);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return response()->json(['status' => 'success', 'message' => __('Disposal undone. The asset is active again.')]);
    }

    public function destroy($id)
    {
        $asset = Asset::findOrFail($id);
        try {
            $this->ledger->delete($asset);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return response()->json(['status' => 'success', 'message' => __('Asset deleted')]);
    }

    // ───────────────────────── helpers ─────────────────────────

    private function fail(string $message)
    {
        return response()->json(['status' => 'error', 'message' => $message], 422);
    }

    private function cashBankAccounts()
    {
        return Account::query()->active()->posting()->cashOrBank()->orderBy('code')->get(['id', 'code', 'name']);
    }

    private function formData(Asset $asset): array
    {
        $leaf = fn () => Account::query()->active()->posting();
        // asset accounts: the leaf accounts under Fixed Assets (1200); expense: any leaf expense account
        $fixedParent = Account::withoutGlobalScopes()->where('code', '1200')->value('id');

        return [
            'asset' => $asset,
            'categories' => AssetCategory::where('is_active', 1)->orderBy('name_en')->get(),
            'locked' => $asset->exists && $asset->depreciations()->exists(),
            'assetAccounts' => $leaf()->where('type', 'Asset')->where('parent_id', $fixedParent)->orderBy('code')->get(['id', 'code', 'name']),
            'accumulatedAccounts' => Account::query()->active()->where('type', 'Asset')->where(fn ($q) => $q->where('parent_id', $fixedParent)->orWhere('accounts.code', '1250'))->where(fn ($q) => $q->where('accounts.is_last', 1)->orWhere('accounts.code', '1250'))->orderBy('code')->get(['id', 'code', 'name']),
            'expenseAccounts' => $leaf()->where('type', 'Expense')->orderBy('code')->get(['id', 'code', 'name']),
            // paid from: cash / bank, or a payable when it was bought on credit
            'fundingAccounts' => $this->cashBankAccounts(),
        ];
    }

    private function overviewData($id): array
    {
        $asset = Asset::with(['category', 'supplier', 'depreciations' => fn ($q) => $q->orderBy('period')])->findOrFail($id);

        // the months still to come, so the user sees when the asset is fully depreciated
        $schedule = [];
        if (! $asset->isDisposed()) {
            $left = $asset->remainingDepreciable();
            $last = $asset->depreciations->max('period');
            $month = $last ? Carbon::parse($last . '-01')->startOfMonth()->addMonth() : $asset->startMonth();
            $book = $asset->bookValue();
            while ($left > 0.004 && count($schedule) < 600) {
                $amount = round(min($asset->monthlyDepreciation(), $left), 2);
                $left = round($left - $amount, 2);
                $book = round($book - $amount, 2);
                $schedule[] = ['period' => $month->translatedFormat('M Y'), 'amount' => $amount, 'book' => $book];
                $month->addMonth();
            }
        }

        return ['asset' => $asset, 'schedule' => $schedule, 'entries' => $this->ledger->entriesFor($asset)];
    }

    private function validated(Request $request, ?Asset $asset): array
    {
        $locked = $asset && $asset->depreciations()->exists();
        $rules = [
            'name_en' => ['required', 'string', 'max:255'],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer'],
            'serial_no' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
        // once depreciation is posted the figures behind it stay fixed (undo the months to change them)
        if (! $locked) {
            $rules += [
                'row_no' => ['nullable', 'string', 'max:30'],
                'acquisition_date' => ['required', 'date'],
                'depreciation_start_date' => ['nullable', 'date'],
                'cost' => ['required', 'string', 'max:20'],
                'residual_value' => ['nullable', 'string', 'max:20'],
                'initial_accumulated' => ['nullable', 'string', 'max:20'],
                'useful_life_months' => ['required', 'integer', 'min:1', 'max:1200'],
                'depreciation_method' => ['nullable', 'in:straight_line'],
                'running_asset_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
                'accumulated_account_id' => ['nullable', 'integer', 'exists:accounts,id', 'different:running_asset_account_id'],
                'depreciation_expense_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
                'funding' => ['required', 'in:none,account,opening'],
                'funding_account_id' => ['nullable', 'required_if:funding,account', 'integer', 'exists:accounts,id'],
            ];
        }
        $data = $request->validate($rules, [], [
            'useful_life_months' => __('Useful life'), 'funding_account_id' => __('Paid from'),
            'running_asset_account_id' => __('Asset account'), 'accumulated_account_id' => __('Accumulated depreciation account'),
            'depreciation_expense_account_id' => __('Depreciation expense account'), 'initial_accumulated' => __('Depreciation already charged'),
        ]);

        if (! $locked) {
            $num = fn ($v) => (float) str_replace(',', '', (string) ($v ?? 0));
            $data['acquisition_date'] = formDate($data['acquisition_date']);
            $data['depreciation_start_date'] = Carbon::parse(formDate($data['depreciation_start_date'] ?? null) ?: $data['acquisition_date'])->startOfMonth()->toDateString();
            $data['cost'] = $num($data['cost']);
            $data['residual_value'] = $num($data['residual_value'] ?? 0);
            $data['initial_accumulated'] = $num($data['initial_accumulated'] ?? 0);
            $data['depreciation_method'] = 'straight_line';

            if ($data['cost'] <= 0) {
                throw ValidationException::withMessages(['cost' => __('The cost must be more than 0.')]);
            }
            if ($data['residual_value'] >= $data['cost']) {
                throw ValidationException::withMessages(['residual_value' => __('The residual value must be less than the cost.')]);
            }
            if ($data['initial_accumulated'] > $data['cost'] - $data['residual_value']) {
                throw ValidationException::withMessages(['initial_accumulated' => __('Depreciation already charged cannot be more than the cost less the residual value.')]);
            }
            foreach (['asset' => 'running_asset_account_id', 'accumulated' => 'accumulated_account_id', 'expense' => 'depreciation_expense_account_id'] as $key => $field) {
                $data[$field] = ($data[$field] ?? null) ?: $this->ledger->defaultAccount($key)->id;
            }
            if ($data['funding'] !== 'account') {
                $data['funding_account_id'] = null;
            }
            if ($data['funding'] !== 'opening') {
                $data['initial_accumulated'] = $data['funding'] === 'none' ? $data['initial_accumulated'] : 0.0;
            }

            $number = trim((string) ($data['row_no'] ?? '')) ?: ($asset?->row_no ?: $this->ledger->nextAssetNo());
            $duplicate = Asset::withTrashed()->where('row_no', $number)->when($asset, fn ($q) => $q->where('id', '!=', $asset->id))->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['row_no' => __('This asset number is already used.')]);
            }
            $data['row_no'] = $number;
        }

        return $data;
    }
}
