<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u->canDo('projects.manage') || $u->canDo('orders.manage') || $u->hasRole('project_manager'), 403);
        $projects = Project::with(['customer', 'endUser', 'pm'])
            ->when(! $u->isSuperuser() && ! $u->hasRole('operations'), fn ($q) => $q->where(fn ($w) => $w->where('pm_user_id', $u->id)->orWhereHas('accountManagers', fn ($a) => $a->where('users.id', $u->id))))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('code', 'like', "%$s%")->orWhere('name', 'like', "%$s%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%"))->orWhereHas('endUser', fn ($c) => $c->where('name', 'like', "%$s%"))))
            ->when($request->status, fn ($q, $st) => $q->where('status', $st))
            ->latest('id')->paginate(25)->withQueryString();

        return view('projects.index', compact('projects'));
    }

    public function show(Project $project)
    {
        $this->authorizeView($project);
        $project->load(['customer', 'endUser', 'costLines', 'site', 'pm', 'accountManagers', 'salesOrders.lines', 'deliveryOrders', 'invoices', 'basts', 'purchaseOrders.supplier', 'stockUnits.product']);
        $reserved = \App\Models\StockUnit::with('product')->where('reserved_project_id', $project->id)->where('status', 'reserved')->get();

        return view('projects.show', ['project' => $project, 'reserved' => $reserved, 'pms' => User::active()->withRole('project_manager')->orderBy('name')->get(),
            'customers' => \App\Models\Customer::orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, Project $project)
    {
        abort_unless($request->user()->isSuperuser() || $request->user()->hasRole('operations') || $project->accountManagers->contains($request->user()), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'pm_user_id' => ['nullable', 'exists:users,id'],
            'status' => ['required', 'in:active,implementation,bast_signed,closed,cancelled'],
            'type_of_work' => ['nullable', 'string', 'max:255'],
            'end_user_id' => ['nullable', 'exists:customers,id'],
            'est_start_date' => ['nullable', 'date'], 'est_do_date' => ['nullable', 'date'],
            'est_bast_date' => ['nullable', 'date'], 'est_final_payment_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $project->update($data);

        return back()->with('status', __('Project saved.'));
    }

    private function authorizeView(Project $p): void
    {
        $u = auth()->user();
        abort_unless($u->isSuperuser() || $u->hasRole('operations') || $p->pm_user_id === $u->id || $p->accountManagers()->where('users.id', $u->id)->exists(), 403);
    }
}
