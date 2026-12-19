// AVOS small UI helpers (no build step needed on shared hosting).
document.addEventListener('click', function (e) {
  var toggle = e.target.closest('[data-nav-toggle]');
  if (toggle) {
    document.body.classList.toggle('nav-open');
    return;
  }
  if (document.body.classList.contains('nav-open') && e.target.closest('.sidebar a[href]')) {
    document.body.classList.remove('nav-open');
  }
  var confirmEl = e.target.closest('[data-confirm]');
  if (confirmEl && !window.confirm(confirmEl.getAttribute('data-confirm'))) {
    e.preventDefault();
  }
});

// Category drives product/service defaults on the product form.
document.addEventListener('change', function (e) {
  if (e.target.matches('select[data-category]')) {
    var opt = e.target.selectedOptions[0];
    var serial = document.querySelector('input[name=is_serial_tracked]');
    var pph = document.querySelector('input[name=pph23_applicable]');
    if (opt && opt.dataset.group) {
      if (serial) { serial.checked = opt.dataset.serial === '1'; serial.disabled = opt.dataset.group === 'service'; }
      if (pph) { pph.checked = opt.dataset.pph === '1'; }
    }
  }
});

// Show/hide a block from a checkbox: data-toggle-target="#id"
document.addEventListener('change', function (e) {
  var sel = e.target.getAttribute && e.target.getAttribute('data-toggle-target');
  if (sel) {
    var el = document.querySelector(sel);
    if (el) el.hidden = e.target.hasAttribute('data-toggle-off') ? e.target.checked : !e.target.checked;
  }
});

// Line editor (supplier PO, later quotations/orders): add/remove rows, fill from catalog, totals.
(function () {
  var form = document.querySelector('[data-po-form]');
  if (!form) return;
  var body = form.querySelector('[data-lines]');
  var tpl = form.querySelector('[data-line-template]');
  var catalogEl = document.getElementById('product-catalog');
  var catalog = catalogEl ? JSON.parse(catalogEl.textContent || '{}') : {};
  var ppnRate = parseFloat(form.getAttribute('data-ppn') || '11') / 100;
  var fmt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  var next = body.querySelectorAll('[data-line]').length + 1000;
  var minMargin = parseFloat(form.getAttribute('data-min-margin') || '10');

  function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
  function recalc() {
    var sub = 0, cost = 0;
    body.querySelectorAll('[data-line]').forEach(function (row) {
      var q = num(row.querySelector('[data-qty]').value);
      var priceEl = row.querySelector('[data-price]');
      var discEl = row.querySelector('[data-disc]');
      var c = num(row.querySelector('[data-cost]').value);
      var t = q * (priceEl ? num(priceEl.value) : c) - (discEl ? num(discEl.value) : 0);
      sub += t; cost += q * c;
      row.querySelector('[data-line-total]').textContent = 'Rp ' + fmt.format(t);
      var m = row.querySelector('[data-line-margin]');
      if (m) {
        var pct = t > 0 && c > 0 ? ((t - q * c) / t * 100) : null;
        m.textContent = pct === null ? '-' : pct.toFixed(1) + '%';
        m.style.color = pct === null ? '' : (pct < 0 ? 'var(--red)' : (pct < minMargin ? 'var(--amber)' : 'var(--green)'));
      }
    });
    var totalDisc = form.querySelector('[data-total-disc]');
    var dpp = sub - (totalDisc ? num(totalDisc.value) : 0);
    var ppn = Math.round(dpp * ppnRate * 100) / 100;
    form.querySelector('[data-subtotal]').textContent = 'Rp ' + fmt.format(sub);
    form.querySelector('[data-ppn-amount]').textContent = 'Rp ' + fmt.format(ppn);
    form.querySelector('[data-total]').textContent = 'Rp ' + fmt.format(dpp + ppn);
    var mEl = form.querySelector('[data-margin]');
    if (mEl) mEl.textContent = dpp > 0 && cost > 0 ? 'Rp ' + fmt.format(dpp - cost) + ' (' + ((dpp - cost) / dpp * 100).toFixed(1) + '%)' : '-';
  }
  form.addEventListener('input', recalc);
  form.addEventListener('change', function (e) {
    if (e.target.matches('[data-part]')) {
      var item = catalog[e.target.value.trim()];
      var row = e.target.closest('[data-line]');
      if (item && row) {
        var d = row.querySelector('[data-desc]'), b = row.querySelector('[data-brand]'), u = row.querySelector('[data-uom]');
        if (!d.value) d.value = item.name || '';
        if (!b.value) b.value = item.brand || '';
        if (item.uom) u.value = item.uom;
        var g = row.querySelector('select[name$="[item_group]"]'); if (g && item.group) g.value = item.group;
        var pr = row.querySelector('[data-price]'); if (pr && !pr.value && item.price) pr.value = item.price;
        var co = row.querySelector('[data-cost]');
        if (co && item.cost && !co.value && item.cost.avg) co.value = item.cost.avg;
        var hint = row.querySelector('[data-cost-hint]');
        if (hint && item.cost) {
          var parts = [];
          if (item.cost.avg) parts.push((item.cost.basis === 'manual' ? 'manual ' : 'avg ') + fmt.format(item.cost.avg));
          if (item.cost.last) parts.push('last ' + fmt.format(item.cost.last.cost) + ' ' + item.cost.last.supplier);
          if (item.cost.min) parts.push('min ' + fmt.format(item.cost.min.cost));
          if (item.cost.max) parts.push('max ' + fmt.format(item.cost.max.cost));
          hint.textContent = parts.join(' · ');
        }
        var st = row.querySelector('[data-stock]');
        if (st && item.stock) st.textContent = 'Stock: free ' + item.stock.free + ', incoming ' + item.stock.incoming + (item.stock.next_eta ? ' (ETA ' + item.stock.next_eta + ')' : '');
      }
    }
    recalc();
  });
  form.addEventListener('click', function (e) {
    if (e.target.closest('[data-add-line]')) {
      var html = tpl.innerHTML.replace(/__I__/g, String(next++));
      body.insertAdjacentHTML('beforeend', html);
      recalc();
    }
    var rm = e.target.closest('[data-remove-line]');
    if (rm && body.querySelectorAll('[data-line]').length > 1) {
      rm.closest('[data-line]').remove();
      recalc();
    }
  });
  recalc();
})();

document.addEventListener('click', function (e) {
  if (e.target.closest('[data-print]')) window.print();
});

// Submit the form when a select changes: <select data-autosubmit>
document.addEventListener('change', function (e) {
  if (e.target.hasAttribute && e.target.hasAttribute('data-autosubmit') && e.target.form) e.target.form.submit();
});

// Tick/untick all boxes of a group: <input type="checkbox" data-check-all="rows"> toggles name="rows[]".
document.addEventListener('change', function (e) {
  var group = e.target.getAttribute && e.target.getAttribute('data-check-all');
  if (group) {
    document.querySelectorAll('input[type=checkbox][name="' + group + '[]"]').forEach(function (b) { b.checked = e.target.checked; });
  }
});

// Select whose options belong to the value of another select (data-filter-by), e.g. delivery sites per customer.
(function () {
  document.querySelectorAll('select[data-filter-by]').forEach(function (sel) {
    var parent = sel.dataset.filterBy ? document.querySelector(sel.dataset.filterBy) : null;
    function apply() {
      if (!parent) return;
      sel.querySelectorAll('option[data-parent]').forEach(function (o) {
        var show = o.dataset.parent === parent.value;
        o.hidden = !show; o.disabled = !show;
        if (!show && o.selected) sel.value = '';
      });
    }
    if (parent) parent.addEventListener('change', apply);
    apply();
  });
  document.querySelectorAll('select[data-toggle-new]').forEach(function (sel) {
    var box = document.querySelector(sel.dataset.toggleNew);
    function apply() { if (box) box.hidden = sel.value !== 'new'; }
    sel.addEventListener('change', apply);
    apply();
  });
})();

document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') document.body.classList.remove('nav-open');
});
