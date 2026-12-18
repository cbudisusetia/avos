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
