@extends('layouts.app')
@section('title', __('Data import'))
@section('content')
<div class="page-head"><div class="grow"><h1>{{ __('Data import') }}</h1><div class="sub">{{ __('Read old supplier PO Excel files into AVOS. Files are checked first; nothing is saved as a PO until you confirm.') }}</div></div></div>
<div class="grid grid-2">
  <div class="card"><div class="card-body">
    <h3 style="margin-top:0">{{ __('Supplier POs or customer invoices from Excel') }}</h3>
    <form method="POST" action="{{ route('imports.store') }}" enctype="multipart/form-data">@csrf
      <div class="field"><label for="kind">{{ __('Type of files') }}</label>
        <select id="kind" name="kind"><option value="supplier_po">{{ __('Supplier POs') }}</option><option value="customer_invoice" @selected(old('kind') === 'customer_invoice')>{{ __('Customer invoices') }}</option><option value="project" @selected(old('kind') === 'project')>{{ __('Running projects (Project Costing 3.5)') }}</option><option value="faktur" @selected(old('kind') === 'faktur')>{{ __('Faktur Pajak from Coretax (PDF or Excel list)') }}</option><option value="customer_po" @selected(old('kind') === 'customer_po')>{{ __('Customer PO copies (PDF / photo)') }}</option></select></div>
      <div class="field"><label for="files">{{ __('Files (Excel, PDF, photo) or one .zip of the folder') }}</label>
        <input type="file" id="files" name="files[]" multiple accept=".xlsx,.xls,.zip,.pdf,.jpg,.jpeg,.png" required>
        @error('files')<div class="error">{{ $message }}</div>@enderror @error('files.*')<div class="error">{{ $message }}</div>@enderror</div>
      <p class="muted small">{{ __('Up to 20 files per upload. For a whole folder, zip it first (right click > Send to > Compressed folder).') }}</p>
      <button class="btn primary">{{ __('Read files') }}</button>
    </form>
  </div></div>
  <div class="card"><div class="card-body small">
    <form method="POST" action="{{ route('imports.unpaid') }}" style="margin-bottom:16px">@csrf
      <div class="field"><label for="unpaid">{{ __('Invoices not paid yet (one per line)') }}</label>
        <textarea id="unpaid" name="unpaid" rows="5" class="mono" placeholder="13/INV-AVT/XI/2026">{{ \App\Models\Setting::get('import_unpaid_invoices', '') }}</textarea></div>
      <p class="muted">{{ __('These invoice numbers get "Not paid yet" ticked automatically when invoices are imported.') }}</p>
      <button class="btn small">{{ __('Save') }}</button>
    </form>
    <h3 style="margin-top:0">{{ __('How files are handled') }}</h3>
    <ul style="padding-left:18px;margin:0;line-height:1.7">
      <li>{{ __('Files with "cancelled" in the name are skipped.') }}</li>
      <li>{{ __('Several revisions of one PO: only the highest "rev" is kept.') }}</li>
      <li>{{ __('Files without a real PO number (PO-XX) are set aside; you can still import them.') }}</li>
      <li>{{ __('PO numbers already in AVOS are skipped.') }}</li>
      <li>{{ __('Imported POs keep their number and count as received history (no stock added). Tick "Still open" for POs still waiting for goods.') }}</li>
      <li>{{ __('New suppliers and part numbers are created and flagged for review.') }}</li>
      <li>{{ __('Customer invoices: only files titled INVOICE are imported; PROFORMA INVOICE files are skipped. PDFs are ignored (the Excel file has the same invoice). Imported invoices count as paid; tick "Not paid yet" for open ones.') }}</li>
    </ul>
  </div></div>
</div>
<div class="card"><div class="card-body">
  <h3 style="margin-top:0">{{ __('Opening stock (stock opname)') }}</h3>
  <p class="muted small">{{ __('The opname sheet (SKU, description, QTY, remark) is today\'s real stock. The Accurate inventory valuation file is optional: it adds rows that still have a quantity and are not in the opname, and gives purchase cost.') }}</p>
  <form method="POST" action="{{ route('imports.stock') }}" enctype="multipart/form-data" class="grid grid-2" style="align-items:end">@csrf
    <div class="field"><label for="opname">{{ __('Stock opname file') }}</label><input type="file" id="opname" name="opname" accept=".xlsx,.xls" required>@error('opname')<div class="error">{{ $message }}</div>@enderror</div>
    <div class="field"><label for="valuation">{{ __('Inventory valuation file (optional)') }}</label><input type="file" id="valuation" name="valuation" accept=".xlsx,.xls">@error('valuation')<div class="error">{{ $message }}</div>@enderror</div>
    <div><button class="btn primary">{{ __('Read files') }}</button></div>
  </form>
</div></div>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>{{ __('Import') }}</th><th>{{ __('By') }}</th><th class="num">{{ __('Files') }}</th><th class="num">{{ __('To check') }}</th><th class="num">{{ __('Imported') }}</th><th class="num">{{ __('Skipped') }}</th><th></th></tr></thead>
    <tbody>
    @forelse($batches as $b)
      <tr>
        <td><a href="{{ route('imports.show', $b) }}">#{{ $b->id }} · {{ ['opening_stock' => __('Opening stock'), 'customer_invoice' => __('Customer invoices'), 'project' => __('Running projects'), 'faktur' => __('Faktur Pajak (Coretax)'), 'customer_po' => __('Customer PO copies')][$b->kind] ?? __('Supplier POs') }} · {{ $b->created_at->format('d M Y H:i') }}</a> <span class="muted small">{{ $b->source }}</span></td>
        <td class="small">{{ $b->creator?->name }}</td>
        <td class="num">{{ $b->rows_count }}</td>
        <td class="num">@if($b->pending_count)<span class="badge amber">{{ $b->pending_count }}</span>@else 0 @endif</td>
        <td class="num">{{ $b->imported_count }}</td>
        <td class="num">{{ $b->skipped_count }}</td>
        <td>@if(! $b->imported_count)<form method="POST" action="{{ route('imports.destroy', $b) }}" onsubmit="return confirm(this.dataset.msg)" data-msg="{{ __('Delete this import? Nothing was imported from it yet.') }}">@csrf @method('DELETE')<button class="btn small">{{ __('Delete') }}</button></form>@endif</td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">{{ __('No imports yet.') }}</td></tr>
    @endforelse
    </tbody>
  </table></div>
  {{ $batches->links() }}
</div>
@endsection
