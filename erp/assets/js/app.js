/* NEON COSMO — client behavior */
(function () {
  'use strict';

  // Auto-dismiss flash alerts
  document.querySelectorAll('.alert').forEach(function (el) {
    setTimeout(function () {
      el.style.transition = 'opacity 300ms ease-out';
      el.style.opacity = '0';
      setTimeout(function () { el.remove(); }, 320);
    }, 4000);
  });

  // Confirm destructive actions
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm') || 'Are you sure?')) ev.preventDefault();
    });
  });

  // ---------------------------------------------------------------- items --
  // Dynamic line-item tables: <table class="items-editor" data-tax-default="10">
  var editors = document.querySelectorAll('table.items-editor');
  editors.forEach(function (tbl) {
    var body = tbl.querySelector('tbody');
    var idx = body.querySelectorAll('tr.item-row').length;

    function recalc() {
      var sub = 0, tax = 0;
      body.querySelectorAll('tr.item-row').forEach(function (tr) {
        var qty = parseFloat(tr.querySelector('.i-qty').value) || 0;
        var price = parseFloat(tr.querySelector('.i-price').value) || 0;
        var disc = parseFloat(tr.querySelector('.i-disc').value) || 0;
        var rate = parseFloat(tr.querySelector('.i-tax').value) || 0;
        var line = qty * price * (1 - disc / 100);
        var lineTax = line * rate / 100;
        tr.querySelector('.i-total').textContent = line.toFixed(2);
        sub += line;
        tax += lineTax;
      });
      var set = function (sel, v) { var el = document.querySelector(sel); if (el) el.textContent = v.toFixed(2); };
      set('[data-sum=subtotal]', sub);
      set('[data-sum=tax]', tax);
      set('[data-sum=total]', sub + tax);
    }

    function bindRow(tr) {
      tr.querySelectorAll('.i-qty,.i-price,.i-disc,.i-tax').forEach(function (inp) {
        inp.addEventListener('input', recalc);
      });
      var sel = tr.querySelector('.i-product');
      if (sel) {
        sel.addEventListener('change', function () {
          var opt = sel.options[sel.selectedIndex];
          if (!opt || !opt.value) return;
          tr.querySelector('.i-desc').value = opt.getAttribute('data-name') || '';
          tr.querySelector('.i-price').value = opt.getAttribute('data-price') || '0';
          if (opt.getAttribute('data-tax') !== null && opt.getAttribute('data-tax') !== '') {
            tr.querySelector('.i-tax').value = opt.getAttribute('data-tax');
          }
          recalc();
        });
      }
      var rm = tr.querySelector('.i-remove');
      if (rm) rm.addEventListener('click', function () {
        if (body.querySelectorAll('tr.item-row').length > 1) { tr.remove(); renumber(); recalc(); }
      });
    }

    function renumber() {
      body.querySelectorAll('tr.item-row').forEach(function (tr, i) {
        tr.querySelectorAll('[name]').forEach(function (el) {
          el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']');
        });
      });
      idx = body.querySelectorAll('tr.item-row').length;
    }

    var addBtn = document.querySelector(tbl.getAttribute('data-add-btn') || '#add-item');
    if (addBtn) addBtn.addEventListener('click', function (ev) {
      ev.preventDefault();
      var tpl = document.getElementById('item-row-tpl');
      if (!tpl) return;
      var html = tpl.innerHTML.replace(/__IDX__/g, String(idx));
      var tmp = document.createElement('tbody');
      tmp.innerHTML = html.trim();
      var tr = tmp.querySelector('tr');
      body.appendChild(tr);
      idx++;
      bindRow(tr);
      recalc();
      var first = tr.querySelector('.i-product, .i-desc');
      if (first) first.focus();
    });

    body.querySelectorAll('tr.item-row').forEach(bindRow);
    recalc();
  });

  // Print button
  document.querySelectorAll('[data-print]').forEach(function (b) {
    b.addEventListener('click', function (ev) { ev.preventDefault(); window.print(); });
  });
})();
