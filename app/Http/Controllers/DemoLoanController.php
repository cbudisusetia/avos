<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DemoLoan;
use App\Models\StockUnit;
use App\Models\User;
use App\Services\DemoService;
use Illuminate\Http\Request;

/** Demo units and loans (GEN-AVT loan form). */
class DemoLoanController extends Controller
{
    public function __construct(private DemoService $demo) {}

    public function index(Request $request)
    {
        $tab = in_array($request->tab, ['out', 'units', 'done'], true) ? $request->tab : 'out';
        $loans = $tab === 'units' ? null : DemoLoan::with(['customer', 'sales', 'units.product'])
            ->whereIn('status', $tab === 'out' ? ['out', 'partially_returned'] : ['returned', 'sold'])
            ->orderBy($tab === 'out' ? 'planned_return_date' : 'loan_date', $tab === 'out' ? 'asc' : 'desc')->paginate(25)->withQueryString();
        $pool = $tab === 'units' ? StockUnit::with(['product', 'loans' => fn ($q) => $q->wherePivotNull('returned_date')])
            ->where('is_demo', true)->whereIn('status', ['demo', 'loaned', 'in_service'])->orderBy('product_id')->get() : null;
        $candidates = $tab === 'units' ? StockUnit::with('product')->where('status', 'in_stock')->where('is_demo', false)->where('qty', 1)
            ->whereNull('reserved_project_id')->whereNull('reserved_sales_order_line_id')->orderBy('product_id')->get() : null;
        $counts = [
            'out' => DemoLoan::whereIn('status', ['out', 'partially_returned'])->count(),
            'overdue' => DemoLoan::whereIn('status', ['out', 'partially_returned'])->whereDate('planned_return_date', '<', today())->count(),
            'units' => StockUnit::where('is_demo', true)->whereIn('status', ['demo', 'loaned', 'in_service'])->count(),
        ];

        return view('demo.index', compact('tab', 'loans', 'pool', 'candidates', 'counts'));
    }

    public function create(Request $request)
    {
        return view('demo.create', [
            'loan' => new DemoLoan(['loan_date' => today(), 'planned_return_date' => today()->addDays(14), 'sales_user_id' => $request->user()->hasRole('sales') ? $request->user()->id : null]),
            'units' => DemoService::lendable()->get(),
            'customers' => Customer::active()->orderBy('name')->pluck('name', 'id'),
            'salesUsers' => User::active()->withRole('sales')->orderBy('name')->pluck('name', 'id'),
            'selected' => (array) $request->input('unit', []),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'borrower_name' => ['required', 'string', 'max:255'],
            'borrower_company' => ['nullable', 'string', 'max:255'],
            'borrower_phone' => ['nullable', 'string', 'max:50'],
            'location' => ['nullable', 'string', 'max:1000'],
            'sales_user_id' => ['nullable', 'exists:users,id'],
            'loan_date' => ['required', 'date'],
            'planned_return_date' => ['required', 'date', 'after_or_equal:loan_date'],
            'purpose' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'units' => ['required', 'array', 'min:1'],
            'units.*' => ['integer'],
            'accessories' => ['array'],
            'accessories.*' => ['nullable', 'string', 'max:255'],
        ]);
        if (empty($data['borrower_company']) && ! empty($data['customer_id'])) {
            $data['borrower_company'] = Customer::find($data['customer_id'])->name;
        }
        $loan = $this->demo->lend(collect($data)->except(['units', 'accessories'])->all(), $data['units'], $data['accessories'] ?? [], $request->user());

        return redirect()->route('demo.show', $loan)->with('status', __('Loan :no saved.', ['no' => $loan->number]));
    }

    public function show(DemoLoan $demo)
    {
        $demo->load(['customer', 'sales', 'units.product']);

        return view('demo.show', ['loan' => $demo]);
    }

    public function print(DemoLoan $demo)
    {
        $demo->load(['customer', 'sales', 'units.product']);

        return view('demo.print', ['loan' => $demo]);
    }

    public function giveBack(Request $request, DemoLoan $demo)
    {
        $data = $request->validate([
            'returned_date' => ['required', 'date', 'after_or_equal:'.$demo->loan_date->toDateString()],
            'return' => ['required', 'array', 'min:1'],
            'condition' => ['array'],
            'condition.*' => ['nullable', 'string', 'max:255'],
        ]);
        $returns = collect($data['return'])->keys()->mapWithKeys(fn ($id) => [(int) $id => $data['condition'][$id] ?? null])->all();
        $this->demo->giveBack($demo, $returns, $data['returned_date'], $request->user());

        return back()->with('status', __('Return recorded.'));
    }

    public function extend(Request $request, DemoLoan $demo)
    {
        $data = $request->validate(['planned_return_date' => ['required', 'date', 'after_or_equal:'.$demo->loan_date->toDateString()]]);
        $demo->update($data);

        return back()->with('status', __('Return date changed.'));
    }

    public function markUnit(Request $request)
    {
        $data = $request->validate(['units' => ['required', 'array', 'min:1'], 'units.*' => ['integer', 'exists:stock_units,id']]);
        foreach (StockUnit::whereIn('id', $data['units'])->get() as $unit) {
            $this->demo->markDemo($unit, $request->user());
        }

        return back()->with('status', __('Demo units added.'));
    }

    public function releaseUnit(Request $request, StockUnit $unit)
    {
        $this->demo->release($unit, $request->user());

        return back()->with('status', __('Unit returned to sellable stock as ex-demo.'));
    }
}
