<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Project;
use App\Models\ServiceContract;
use App\Models\ServiceVisit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Maintenance / support contracts with scheduled preventive visits. */
class ServiceContractController extends Controller
{
    public function index()
    {
        $contracts = ServiceContract::with(['customer', 'project'])->withCount(['visits as visits_done' => fn ($q) => $q->where('status', 'done')])->withCount('visits')
            ->orderByRaw("status = 'active' desc")->orderBy('end_date')->paginate(25);

        return view('service.index', compact('contracts'));
    }

    public function create(Request $request)
    {
        return view('service.form', [
            'contract' => new ServiceContract(['start_date' => now(), 'end_date' => now()->addYear()->subDay(), 'visits_per_year' => 4, 'project_id' => $request->project, 'customer_id' => $request->project ? Project::find($request->project)?->customer_id : null]),
            'customers' => Customer::active()->orderBy('name')->pluck('name', 'id'),
            'projects' => Project::orderByDesc('id')->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' · '.$p->name]),
            'salesUsers' => User::active()->withRole('sales')->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'visits_per_year' => ['required', 'integer', 'min:0', 'max:52'],
            'sales_user_id' => ['nullable', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $contract = DB::transaction(function () use ($data) {
            $c = ServiceContract::create($data + ['status' => 'active']);
            foreach (self::schedule(Carbon::parse($data['start_date']), Carbon::parse($data['end_date']), (int) $data['visits_per_year']) as $date) {
                $c->visits()->create(['scheduled_date' => $date, 'status' => 'scheduled']);
            }

            return $c;
        });

        return redirect()->route('service.show', $contract)->with('status', __('Service contract saved with :n visits.', ['n' => $contract->visits()->count()]));
    }

    /** Spread visits evenly, each in the middle of its slot: 4 per year = mid Feb, May, Aug, Nov. */
    public static function schedule(Carbon $start, Carbon $end, int $perYear): array
    {
        $span = $start->diffInDays($end) + 1;
        $n = (int) round($perYear * $span / 365);
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $out[] = $start->copy()->addDays((int) floor($span * ($i - 0.5) / $n))->toDateString();
        }

        return $out;
    }

    public function show(ServiceContract $service)
    {
        $service->load(['customer', 'project', 'visits']);
        $units = $service->project_id ? \App\Models\StockUnit::with('product')->where('project_id', $service->project_id)->where('status', 'delivered')->get() : collect();

        return view('service.show', ['contract' => $service, 'units' => $units]);
    }

    public function visit(Request $request, ServiceContract $service, ServiceVisit $visit)
    {
        abort_unless($visit->service_contract_id === $service->id, 404);
        $data = $request->validate([
            'scheduled_date' => ['required', 'date'],
            'done_date' => ['nullable', 'date'],
            'technician' => ['nullable', 'string', 'max:255'],
            'report' => ['nullable', 'string', 'max:5000'],
        ]);
        $visit->update($data + ['status' => ! empty($data['done_date']) ? 'done' : 'scheduled']);

        return back()->with('status', __('Visit saved.'));
    }
}
