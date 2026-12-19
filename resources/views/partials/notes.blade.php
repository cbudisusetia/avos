{{-- Internal notes card. Params: $model, $type (key of NoteController::TYPES). --}}
@php($notePerm = \App\Http\Controllers\NoteController::TYPES[$type][1])
<div class="card" id="notes" style="margin-top:16px"><div class="card-head"><h2>{{ __('Notes') }}</h2><span class="muted small">{{ in_array($type, ['delivery', 'bast', 'purchase_order']) ? __('Also printed on the document.') : __('Internal, not printed.') }}</span></div><div class="card-body">
  @can($notePerm)
    <form method="post" action="{{ route('notes.update', [$type, $model->id]) }}">
      @csrf @method('patch')
      <textarea name="notes" rows="3" style="width:100%" placeholder="{{ __('Add a note or remark…') }}">{{ old('notes', $model->notes) }}</textarea>
      <div style="margin-top:8px"><button class="btn" type="submit">{{ __('Save notes') }}</button></div>
    </form>
  @else
    <div>{!! $model->notes ? nl2br(e($model->notes)) : '<span class="muted">-</span>' !!}</div>
  @endcan
</div></div>
