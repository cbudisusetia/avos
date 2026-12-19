<?php

namespace App\Http\Controllers;

use App\Models\Bast;
use App\Models\Project;
use App\Models\StockUnit;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** BAST: only the project's PM (or a superuser) creates and signs it. Warranty starts at BAST. */
class BastController extends Controller
{
    public function __construct(private DocumentNumber $numbers) {}

    private function authorizePm(Project $p): void
    {
        $u = auth()->user();
        abort_unless($u->isSuperuser() || ($p->pm_user_id && $p->pm_user_id === $u->id), 403, __('Only the project manager of this project (or a superuser) can do this.'));
    }

    public function create(Project $project)
    {
        $this->authorizePm($project);
        $project->load('customer', 'site', 'salesOrders.lines');

        return view('bast.create', ['project' => $project]);
    }

    public function store(Request $request, Project $project)
    {
        $this->authorizePm($project);
        $data = $request->validate([
            'sales_order_id' => ['nullable', 'exists:sales_orders,id'],
            'date' => ['required', 'date'],
            'site' => ['nullable', 'string', 'max:255'],
            'type_of_work' => ['nullable', 'string', 'max:255'],
            'scope' => ['nullable', 'string', 'max:5000'],
            'customer_signer_name' => ['nullable', 'string', 'max:255'],
            'customer_signer_title' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $bast = $project->basts()->create([
            'sales_order_id' => $data['sales_order_id'] ?? null, 'date' => $data['date'], 'site' => $data['site'] ?? null,
            'type_of_work' => $data['type_of_work'] ?? $project->type_of_work,
            'scope_items' => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($data['scope'] ?? ''))))),
            'customer_signer_name' => $data['customer_signer_name'] ?? null, 'customer_signer_title' => $data['customer_signer_title'] ?? null,
            'status' => 'issued', 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id,
            'number' => $this->numbers->next('BAST', Carbon::parse($data['date'])),
        ]);
        $project->update(['status' => 'implementation']);

        return redirect()->route('bast.show', $bast)->with('status', __('BAST :no issued.', ['no' => $bast->number]));
    }

    public function show(Bast $bast)
    {
        $bast->load('project.customer', 'project.pm', 'salesOrder', 'attachments');

        return view('bast.show', ['bast' => $bast]);
    }

    public function print(Bast $bast)
    {
        $bast->load('project.customer', 'project.pm', 'project.site', 'salesOrder');

        return view('bast.print', ['bast' => $bast]);
    }

    /** Signed BAST: warranty of delivered project units starts on the signing date. */
    public function sign(Request $request, Bast $bast)
    {
        $this->authorizePm($bast->project);
        $data = $request->validate(['signed_date' => ['required', 'date'], 'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']]);
        DB::transaction(function () use ($bast, $data, $request) {
            $date = Carbon::parse($data['signed_date']);
            $bast->update(['status' => 'signed', 'signed_date' => $date]);
            $project = $bast->project;
            // A BAST for one customer PO covers only that PO; a BAST without PO covers the whole project.
            $orderId = $bast->sales_order_id;
            $units = StockUnit::with('product')->where('project_id', $project->id)->where('status', 'delivered')->whereNull('warranty_start')
                ->when($orderId, fn ($q) => $q->whereHas('deliveryLine.deliveryOrder', fn ($d) => $d->where('sales_order_id', $orderId)));
            foreach ($units->get() as $u) {
                $u->update(['warranty_start' => $date, 'warranty_end' => $u->product->warranty_months ? $date->copy()->addMonths($u->product->warranty_months) : null]);
            }
            // BAST is optional: only POs with installation / professional services need one before the project counts as complete.
            $openOrders = $orderId ? $project->salesOrders()->whereNotIn('status', ['cancelled'])->whereKeyNot($orderId)
                ->whereHas('lines', fn ($l) => $l->where('item_group', 'service'))
                ->whereDoesntHave('basts', fn ($b) => $b->where('status', 'signed'))->exists() : false;
            $project->update(['bast_date' => $date] + ($openOrders ? [] : ['status' => 'bast_signed']));
            // Services are complete at BAST.
            foreach ($project->salesOrders()->when($orderId, fn ($q) => $q->whereKey($orderId))->with('lines')->get() as $o) {
                $o->lines->where('item_group', 'service')->each(fn ($l) => $l->update(['qty_delivered' => $l->qty]));
            }
            if ($request->hasFile('file')) {
                $f = $request->file('file');
                $bast->attachments()->create(['category' => 'signed_bast', 'original_name' => $f->getClientOriginalName(), 'disk' => 'local',
                    'path' => $f->store('attachments/'.now()->format('Y/m'), 'local'), 'mime' => $f->getMimeType(), 'size' => $f->getSize(), 'uploaded_by' => $request->user()->id]);
            }
        });

        return back()->with('status', __('BAST signed. Warranty starts :date.', ['date' => Carbon::parse($data['signed_date'])->format('d M Y')]));
    }
}
