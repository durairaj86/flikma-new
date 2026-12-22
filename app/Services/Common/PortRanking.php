<?php

namespace App\Services\Common;

use App\Models\Master\TransportDirectory\Airport;
use App\Models\Master\TransportDirectory\Port;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ranks the ports (sea) and airports (air) a company uses, by how often they appear as POL / POD / origin / destination on its
 * documents, into port_ranks (1 = used most; ties go to the one used last). The POL / POD searches list ranked ones first.
 * Rebuilt by `ports:rank` (hourly) and, the first time a company searches, straight away.
 */
class PortRanking
{
    /** documents that carry a port, as [table, columns, mode filter] (mode filter: column with sea/air, or null) */
    private const SOURCES = [
        ['enquiries', ['pol', 'pod'], 'shipment_mode'],
        ['quotations', ['pol', 'pod'], 'shipment_mode'],
        ['jobs', ['pol', 'pod'], 'shipment_mode'],
        ['bookings', ['pol', 'pod'], 'shipment_mode'],
        ['arrival_notices', ['pol', 'pod'], null],
        ['master_bls', ['pol', 'pod'], 'shipment_mode'],
        ['airway_bills', ['origin_airport', 'destination_airport'], 'air'],
    ];

    public static function refresh(int $companyId): void
    {
        foreach (['sea', 'air'] as $mode) {
            self::refreshMode($companyId, $mode);
        }
        Cache::put(self::stamp($companyId), now()->timestamp, now()->addDay());
    }

    /** First search of a company (nothing ranked yet, not tried today): rank it now. */
    public static function ensure(int $companyId): void
    {
        if ($companyId && Cache::add(self::stamp($companyId), now()->timestamp, now()->addDay())
            && !DB::table('port_ranks')->where('company_id', $companyId)->exists()) {
            self::refresh($companyId);
        }
    }

    private static function stamp(int $companyId): string
    {
        return 'port-ranks:' . $companyId;
    }

    private static function refreshMode(int $companyId, string $mode): void
    {
        // every value used, how often, and when last
        $counts = [];
        foreach (self::SOURCES as [$table, $cols, $modeCol]) {
            if (!Schema::hasTable($table) || ($modeCol === 'air' && $mode !== 'air')) {
                continue;
            }
            $cols = array_values(array_filter($cols, fn ($c) => Schema::hasColumn($table, $c)));
            if (!$cols || !Schema::hasColumn($table, 'company_id')) {
                continue;
            }
            foreach ($cols as $col) {
                $q = DB::table($table)->where('company_id', $companyId)->whereNotNull($col)->where($col, '!=', '')
                    ->selectRaw("trim({$col}) as v, count(*) as n, max(created_at) as last")->groupBy(DB::raw("trim({$col})"));
                if (Schema::hasColumn($table, 'deleted_at')) {
                    $q->whereNull('deleted_at');
                }
                if ($modeCol && $modeCol !== 'air' && Schema::hasColumn($table, $modeCol)) {
                    $q->where($modeCol, $mode);
                }
                foreach ($q->get() as $row) {
                    $c = &$counts[$row->v];
                    $c = ['n' => ($c['n'] ?? 0) + $row->n, 'last' => max($c['last'] ?? '', (string) $row->last)];
                    unset($c);
                }
            }
        }

        // values saved as "CODE - Name", a code, or a name -> port ids (in a few queries)
        $model = $mode === 'air' ? Airport::class : Port::class;
        $codeOf = fn ($v) => trim(str_contains($v, ' - ') ? explode(' - ', $v, 2)[0] : $v);
        $byCode = $model::query()->withoutGlobalScopes()->whereIn('code', collect(array_keys($counts))->map($codeOf)->unique()->values())
            ->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $missing = collect(array_keys($counts))->filter(fn ($v) => !isset($byCode[strtoupper($codeOf($v))]));
        $byName = $missing->isEmpty() ? collect() : $model::query()->withoutGlobalScopes()->whereIn('name', $missing->values())->pluck('id', 'name')
            ->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);

        $ports = [];
        foreach ($counts as $value => $c) {
            $id = $byCode[strtoupper($codeOf($value))] ?? $byName[mb_strtolower($value)] ?? null;
            if (!$id && strlen($codeOf($value)) === 3) {   // JED -> SAJED (looked up one by one, only for leftovers)
                $id = $model::query()->withoutGlobalScopes()->where('code', 'like', '__' . strtoupper($codeOf($value)))->value('id');
            }
            if ($id) {
                $p = &$ports[$id];
                $p = ['uses' => ($p['uses'] ?? 0) + $c['n'], 'last' => max($p['last'] ?? '', $c['last'])];
                unset($p);
            }
        }
        uksort($ports, fn ($a, $b) => [$ports[$b]['uses'], $ports[$b]['last']] <=> [$ports[$a]['uses'], $ports[$a]['last']]);

        $now = now();
        $rows = [];
        $rank = 0;
        foreach ($ports as $id => $p) {
            $rows[] = ['company_id' => $companyId, 'mode' => $mode, 'port_id' => $id, 'uses' => $p['uses'],
                'last_used_at' => $p['last'] ?: null, 'rank' => ++$rank, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::transaction(function () use ($companyId, $mode, $rows) {
            DB::table('port_ranks')->where('company_id', $companyId)->where('mode', $mode)->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('port_ranks')->insert($chunk);
            }
        });
    }
}
