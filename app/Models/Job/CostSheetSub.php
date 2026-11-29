<?php

namespace App\Models\Job;

use App\Traits\CompanyScopeTrait;
use App\Traits\Log\LogHistoryTrait;
use Illuminate\Database\Eloquent\Model;

/** One line of a cost sheet: sale side, cost side and the "Bill to customer" tick (like customer_invoice_subs). */
class CostSheetSub extends Model
{
    use CompanyScopeTrait, LogHistoryTrait;

    protected $fillable = ['company_id', 'cost_sheet_id', 'sort', 'description_id', 'comment', 'unit_id', 'bill', 'quantity', 'unit_price', 'discount', 'tax_code',
        'cost_quantity', 'cost_unit_price', 'cost_tax_code', 'source_type', 'source_id', 'source_sub_id', 'source_label'];

    // decimal casts: an unchanged 1 vs "1.0000" is not a change, so the history shows only what was really edited
    protected $casts = ['bill' => 'boolean', 'quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'discount' => 'decimal:4', 'cost_quantity' => 'decimal:4', 'cost_unit_price' => 'decimal:4'];

    public function costSheet(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CostSheet::class);
    }

    /** The line in the shape the Sale | Cost grid reads (addRow) and the cost sheet works with. */
    public function toLine(): array
    {
        return [
            'id' => $this->id, 'description_id' => (int) $this->description_id, 'unit_id' => $this->unit_id ? (int) $this->unit_id : null, 'comment' => $this->comment,
            'bill' => (bool) $this->bill, 's_qty' => (float) $this->quantity, 's_price' => (float) $this->unit_price, 'discount' => (float) $this->discount, 'tax' => $this->tax_code,
            'c_qty' => (float) $this->cost_quantity, 'c_price' => (float) $this->cost_unit_price, 'c_tax' => $this->cost_tax_code,
            'source_type' => $this->source_type, 'source_id' => $this->source_id, 'source_sub_id' => $this->source_sub_id, 'source_label' => $this->source_label,
        ];
    }
}
