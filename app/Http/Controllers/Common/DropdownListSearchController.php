<?php

namespace App\Http\Controllers\Common;

use App\Http\Controllers\Controller;
use App\Models\Customer\Customer;
use App\Models\Job\Job;
use App\Models\Master\TransportDirectory\Airport;
use App\Models\Master\TransportDirectory\CarrierLines;
use App\Models\Master\TransportDirectory\Port;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DropdownListSearchController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->get('query');
        $db = $request->get('db');

        // only the lookups below: the name comes from the request, so never any other method of the controller
        if (in_array($db, ['sea', 'air', 'seaLines', 'airLines', 'job'], true)) {
            return $this->$db($search);
        }

        // Fallback to default if function not found
        return $this->defaultSearch($search);
    }

    public function sea($search)
    {
        return $this->ports(Port::class, 'sea', $search);
    }

    public function air($search)
    {
        return $this->ports(Airport::class, 'air', $search);
    }

    /**
     * POL / POD / origin / destination search: the ports this company uses most first (port_ranks, kept by `ports:rank`),
     * then an exact code, then by code. Before typing: its most used ones, filled up with the ones used last.
     */
    private function ports(string $model, string $mode, $search)
    {
        $companyId = (int) companyId();
        \App\Services\Common\PortRanking::ensure($companyId);
        $table = (new $model)->getTable();
        $rank = fn ($col) => DB::table('port_ranks')->select($col)->whereColumn('port_ranks.port_id', $table . '.id')
            ->where('port_ranks.company_id', $companyId)->where('port_ranks.mode', $mode)->limit(1);

        if (!$search) {
            $top = $model::query()->select($table . '.id', $table . '.name', $table . '.code')
                ->addSelect(['uses' => $rank('uses'), 'rank_no' => $rank('rank')])
                ->whereIn($table . '.id', DB::table('port_ranks')->where('company_id', $companyId)->where('mode', $mode)->orderBy('rank')->limit(20)->pluck('port_id'))
                ->orderBy('rank_no')->get();
            if ($top->count() >= 20) {
                return $top;
            }
            $fill = \App\Services\Common\RecentPorts::get($mode)->reject(fn ($p) => $top->contains('id', $p->id));

            return $top->concat($fill)->take(20)->values();
        }

        $found = $model::query()->select($table . '.id', $table . '.name', $table . '.code')
            ->addSelect(['uses' => $rank('uses'), 'rank_no' => $rank('rank')])
            ->where(fn ($q) => $q->where($table . '.code', 'LIKE', "%{$search}%")->orWhere($table . '.name', 'LIKE', "%{$search}%"))
            ->orderByRaw('rank_no is null')->orderBy('rank_no')
            ->orderByRaw($table . '.code = ? desc', [strtoupper(trim($search))])
            // a name that starts with what was typed first ("jed" → Jeddah before Jebel Dhanna / Jedlina-Zdroj), then the rest by code
            ->orderByRaw($table . '.name LIKE ? desc', [trim($search) . '%'])
            ->orderByRaw('CHAR_LENGTH(' . $table . '.name)')
            ->orderBy($table . '.code')->limit(100)->get();

        return $found->isEmpty() ? collect(['No Data Found']) : $found;
    }

    public function seaLines($search)
    {
        $carrier = CarrierLines::where('name', 'LIKE', "%{$search}%")->select('id', 'name', 'mode')->where('mode', 'Sea')->orderBy('name')->limit(50)->get();
        if ($carrier->count() == 0) {
            return collect(['No Data Found']);
        }
        return $carrier;
    }

    public function airLines($search)
    {
        $carrier = CarrierLines::where('name', 'LIKE', "%{$search}%")->select('id', 'name', 'mode')->where('mode', 'Air')->orderBy('name')->limit(50)->get();
        if ($carrier->count() == 0) {
            return collect(['No Data Found']);
        }
        return $carrier;
    }

    public function job($search)
    {
        $jobs = Job::when($search, function ($q) use ($search) {
            $q->where('row_no', 'LIKE', "%{$search}%");
        })
            ->with('customer:id,name_en')
            ->select('id', 'row_no', 'customer_id')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn ($job) => [
                'id' => $job->id,
                'name' => $job->row_no,
                'code' => $job->customer?->name_en,
            ]);

        if ($jobs->count() == 0) {
            return collect(['No Data Found']);
        }
        return $jobs;
    }

    public function customerList()
    {
        $customers = Customer::confirmedCustomers();
        if ($customers->count() == 0) {
            return collect(['No Data Found']);
        }
        return $customers;
    }

    public function defaultSearch(): \Illuminate\Support\Collection
    {
        return collect(['No Data Found']);
    }

}
