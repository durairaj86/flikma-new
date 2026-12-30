<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * "Own records only": the single place that decides whether a user sees only their own records of a table and builds the filter for it.
 * Models get it through App\Scopes\OwnRecordsScope (lists, drawers, widgets, reports and exports then follow with no code of their own);
 * a query written with DB::table() calls restrict() once. The rule per table is in config/own_records.php.
 * Nobody logged in (scheduler, console, queue) and the Super User are never limited.
 */
class OwnRecords
{
    /** @var array<int,array<int>> user id => the sales_persons ids linked to their login, read once per request */
    private static array $salespersons = [];

    public static function rule(string $table): ?array
    {
        return config('own_records.' . $table);
    }

    /** Whether the current (or given) user sees only their own rows of this table. */
    public static function active(string $table, $user = null): bool
    {
        $rule = self::rule($table);
        $user ??= auth()->user();
        if (! $rule || ! $user || isSuperUser($user)) {
            return false;
        }

        return userOwnOnly($rule['module'], $user);
    }

    /** Limit a query on $table (Eloquent or DB::table) to the current user's own rows when they are restricted; a no-op otherwise. */
    public static function restrict($query, string $table, ?string $alias = null)
    {
        if (self::active($table)) {
            self::mine($query, $table, (int) auth()->id(), $alias ?? $table);
        }

        return $query;
    }

    /** Add "this row is mine" to $query: created by / handled by the user, assigned to their salesperson, or under a parent that is mine. */
    public static function mine($query, string $table, int $userId, string $prefix): void
    {
        $rule = self::rule($table);
        $query->where(function ($w) use ($rule, $userId, $prefix) {
            foreach ($rule['users'] ?? [] as $column) {
                $w->orWhere($prefix . '.' . $column, $userId);
            }
            if ($rule['salespersons'] ?? null) {
                $ids = self::salespersonIds($userId);
                foreach ($rule['salespersons'] as $column) {
                    if ($ids) $w->orWhereIn($prefix . '.' . $column, $ids);
                }
            }
            if ($rule['parent'] ?? null) {
                [$parentTable, $foreignKey] = $rule['parent'];
                $w->orWhereIn($prefix . '.' . $foreignKey, function ($sub) use ($parentTable, $userId) {
                    $sub->select($parentTable . '.id')->from($parentTable);
                    self::mine($sub, $parentTable, $userId, $parentTable);
                });
            }
        });
    }

    private static function salespersonIds(int $userId): array
    {
        return self::$salespersons[$userId] ??= DB::table('sales_persons')->where('user_id', $userId)->pluck('id')->all();
    }
}
