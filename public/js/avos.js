// AVOS small UI helpers (no build step needed on shared hosting).
document.addEventListener('click', function (e) {
  var toggle = e.target.closest('[data-nav-toggle]');
  if (toggle) {
    document.body.classList.toggle('nav-open');
    return;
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
    if (el) el.hidden = !e.target.checked;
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

  function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
  function recalc() {
    var sub = 0;
    body.querySelectorAll('[data-line]').forEach(function (row) {
      var t = num(row.querySelector('[data-qty]').value) * num(row.querySelector('[data-cost]').value);
      sub += t;
      row.querySelector('[data-line-total]').textContent = 'Rp ' + fmt.format(t);
    });
    var ppn = Math.round(sub * ppnRate * 100) / 100;
    form.querySelector('[data-subtotal]').textContent = 'Rp ' + fmt.format(sub);
    form.querySelector('[data-ppn-amount]').textContent = 'Rp ' + fmt.format(ppn);
    form.querySelector('[data-total]').textContent = 'Rp ' + fmt.format(sub + ppn);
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
