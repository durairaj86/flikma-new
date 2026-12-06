<?php

namespace App\Http\Controllers\Job;

use App\Http\Controllers\Controller;
use App\Models\ColumnSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** "Alter columns" on the job list: each user picks up to 2 cards for the last two columns of the Rows look. */
class JobCardColumnsController extends Controller
{
    public const PAGE = 'job_cards';
    public const DEFAULT = ['eta', 'finance_amount'];
    public const KEYS = ['eta', 'finance_amount', 'finance_count', 'stages', 'customs', 'free_days'];

    /** The user's chosen cards (or the default), for the list page. */
    public static function cards(): array
    {
        $row = ColumnSetting::where(['page_name' => self::PAGE, 'user_id' => Auth::id(), 'company_id' => companyId()])->first();
        $cards = array_values(array_intersect((array) ($row->column_json['cards'] ?? []), self::KEYS));

        return $cards ? array_slice($cards, 0, 2) : self::DEFAULT;
    }

    public function save(Request $request): JsonResponse
    {
        $request->validate(['cards' => 'required|array|min:1|max:2', 'cards.*' => 'required|string|in:' . implode(',', self::KEYS)]);
        ColumnSetting::updateOrCreate(
            ['page_name' => self::PAGE, 'user_id' => Auth::id(), 'company_id' => companyId()],
            ['column_json' => ['cards' => array_values(array_unique($request->input('cards')))]]
        );

        return response()->json(['message' => __('Columns saved.')]);
    }

    public function reset(): JsonResponse
    {
        ColumnSetting::where(['page_name' => self::PAGE, 'user_id' => Auth::id(), 'company_id' => companyId()])->delete();

        return response()->json(['message' => __('Reset to defaults.')]);
    }
}
