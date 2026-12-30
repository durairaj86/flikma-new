<?php

namespace App\Scopes;

use App\Support\OwnRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Scope;

/** "Own records only" for a model (see App\Support\OwnRecords). Add it with App\Traits\OwnRecordsTrait. */
class OwnRecordsScope implements Scope
{
    public function apply(Builder $builder, Model $model)
    {
        $table = $model->getTable();
        if (! OwnRecords::active($table) || self::loadingRelation()) {
            return;
        }

        OwnRecords::mine($builder, $table, (int) auth()->id(), $table);
    }

    /**
     * A record reached through another record (an invoice's customer or job, an enquiry's quotations) is shown whatever its owner:
     * the list and the lookups of the section are what Own only limits, and a hidden customer must not blank the name on an invoice.
     */
    private static function loadingRelation(): bool
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS, 30) as $frame) {
            if (isset($frame['object']) && $frame['object'] instanceof Relation) {
                return true;
            }
        }

        return false;
    }
}
