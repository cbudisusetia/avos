<tr data-line>
  <td><button type="button" class="btn small danger" data-remove-line title="{{ __('Remove line') }}" aria-label="{{ __('Remove line') }}">&times;</button></td>
  <td><select name="lines[{{ $i }}][item_group]" aria-label="{{ __('Group') }}"><option value="product" @selected(($line['item_group'] ?? 'product') === 'product')>{{ __('Product') }}</option><option value="service" @selected(($line['item_group'] ?? '') === 'service')>{{ __('Service') }}</option></select></td>
  <td><input type="text" name="lines[{{ $i }}][part_no]" value="{{ $line['part_no'] ?? '' }}" list="product-parts" aria-label="{{ __('Part no.') }}" data-part></td>
  <td><input type="text" name="lines[{{ $i }}][brand]" value="{{ $line['brand'] ?? '' }}" aria-label="{{ __('Brand') }}" data-brand></td>
  <td><input type="text" name="lines[{{ $i }}][description]" value="{{ $line['description'] ?? '' }}" required aria-label="{{ __('Description') }}" data-desc><div class="muted small" data-stock></div></td>
  <td><input type="number" step="any" min="0" name="lines[{{ $i }}][qty]" value="{{ $line['qty'] ?? 1 }}" required aria-label="{{ __('Qty') }}" data-qty></td>
  <td><input type="text" name="lines[{{ $i }}][uom]" value="{{ $line['uom'] ?? 'Unit' }}" aria-label="{{ __('UOM') }}" data-uom></td>
  <td><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_price]" value="{{ $line['unit_price'] ?? '' }}" required aria-label="{{ __('Unit price') }}" data-price></td>
  <td><input type="number" step="any" min="0" name="lines[{{ $i }}][discount_amount]" value="{{ $line['discount_amount'] ?? '' }}" aria-label="{{ __('Discount') }}" data-disc></td>
  <td><input type="number" step="any" min="0" name="lines[{{ $i }}][unit_cost]" value="{{ $line['unit_cost'] ?? '' }}" aria-label="{{ __('Unit cost') }}" data-cost><div class="muted small" data-cost-hint></div></td>
  <td><input type="text" name="lines[{{ $i }}][availability]" value="{{ $line['availability'] ?? '' }}" list="availability" aria-label="{{ __('Availability') }}"></td>
  <td class="num" data-line-total>-</td>
  <td class="num small" data-line-margin>-</td>
</tr>
