<tr data-line>
  <td><button type="button" class="btn small danger" data-remove-line title="{{ __('Remove line') }}" aria-label="{{ __('Remove line') }}">&times;</button></td>
  <td><input type="text" name="lines[{{ $i }}][part_no]" value="{{ $line['part_no'] ?? '' }}" list="product-parts" required aria-label="{{ __('Part no.') }}" data-part></td>
  <td><input type="text" name="lines[{{ $i }}][brand]" value="{{ $line['brand'] ?? '' }}" aria-label="{{ __('Brand') }}" data-brand></td>
  <td><input type="text" name="lines[{{ $i }}][description]" value="{{ $line['description'] ?? '' }}" aria-label="{{ __('Description') }}" data-desc></td>
  <td><input type="number" step="any" min="0" name="lines[{{ $i }}][qty]" value="{{ $line['qty'] ?? 1 }}" required aria-label="{{ __('Qty') }}" data-qty></td>
  <td><input type="text" name="lines[{{ $i }}][uom]" value="{{ $line['uom'] ?? 'Unit' }}" aria-label="{{ __('UOM') }}" data-uom></td>
  <td><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_cost]" value="{{ $line['unit_cost'] ?? '' }}" required aria-label="{{ __('Unit cost') }}" data-cost></td>
  <td><select name="lines[{{ $i }}][availability]" aria-label="{{ __('Availability') }}"><option value="ready" @selected(($line['availability'] ?? '') === 'ready')>{{ __('Ready') }}</option><option value="indent" @selected(($line['availability'] ?? '') === 'indent')>{{ __('Indent') }}</option></select></td>
  <td><input type="date" name="lines[{{ $i }}][eta]" value="{{ $line['eta'] ?? '' }}" aria-label="ETA"></td>
  <td class="num" data-line-total>-</td>
</tr>
