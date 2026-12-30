<?php

namespace App\Traits;

use App\Scopes\OwnRecordsScope;

/** Limits the model to the user's own records when their rights row has Own only ticked (App\Support\OwnRecords, config/own_records.php). */
trait OwnRecordsTrait
{
    protected static function bootOwnRecordsTrait()
    {
        static::addGlobalScope(new OwnRecordsScope);
    }
}
