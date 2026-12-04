/* Member prompt builder (app/pages/prompts.php): wizard helpers — category cards, name generator, numbered expandable features, copy/download. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var wiz = $('#wizard');

  function copyText(text, btn) {
    var done = function () { var o = btn.textContent; btn.textContent = '✓'; setTimeout(function () { btn.textContent = o; }, 1400); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return; }
    var a = document.createElement('textarea'); a.value = text; document.body.appendChild(a); a.select();
    try { document.execCommand('copy'); done(); } catch (e) {}
    a.remove();
  }
  function download(name, text) {
    var b = new Blob([text], { type: 'text/plain;charset=utf-8' }), u = URL.createObjectURL(b), a = document.createElement('a');
    a.href = u; a.download = name; document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(u); }, 2000);
  }

  /* category cards open the wizard with that category selected */
  $$('[data-pick-cat]').forEach(function (c) {
    c.addEventListener('click', function () {
      if (!wiz) return;
      wiz.open = true;
      var sel = $('select[name=category]', wiz); if (sel) sel.value = c.getAttribute('data-pick-cat');
    });
  });

  /* name generator: many names inside the prompt (all generated names are submitted with the form) */
  var gen = $('#genNames');
  if (gen && wiz) gen.addEventListener('click', function () {
    var parts = {}; try { parts = JSON.parse(wiz.getAttribute('data-parts') || '{}'); } catch (e) {}
    var pre = parts.prefix || [], suf = parts.suffix || [], ar = parts.arabic || [];
    var keys = ($('#nameKeys').value || '').split(/[\s,،]+/).filter(Boolean).slice(0, 3);
    var out = [], seen = {};
    function add(n) { n = n.trim(); if (n && !seen[n]) { seen[n] = 1; out.push(n); } }
    function pick(a, i) { return a[(i * 7 + 3) % a.length]; }
    for (var i = 0; i < 8; i++) {
      var p = pick(pre, i), s = pick(suf, i), a = pick(ar, i);
      if (keys.length) { add(keys[0] + ' ' + s); add(p + ' ' + keys[0]); add(keys.join(' ') + ' ' + a); }
      add(p + ' ' + s); add(p + ' ' + a);
    }
    var chips = $('#nameChips'), hidden = $('#nameHidden');
    chips.innerHTML = ''; hidden.innerHTML = '';
    out.slice(0, 18).forEach(function (n) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'chip'; b.textContent = n;
      b.addEventListener('click', function () { var f = $('#ideaName'); if (f) f.value = n; });
      chips.appendChild(b);
      var h = document.createElement('input'); h.type = 'hidden'; h.name = 'names[]'; h.value = n; hidden.appendChild(h);
    });
    if (!out.length) chips.textContent = '—';
  });

  /* numbered expandable feature fields */
  var feats = $('#features'), addBtn = $('#addFeature');
  function renumber() { $$('.feature', feats).forEach(function (d, i) { var n = $('.fnum', d); if (n) n.textContent = String(i + 1); }); }
  if (feats && addBtn) {
    addBtn.addEventListener('click', function () {
      if ($$('.feature', feats).length >= 20) return;
      var d = document.createElement('details'); d.className = 'feature'; d.open = true;
      d.style.cssText = 'margin-bottom:8px;border:1px solid var(--border);border-radius:12px;padding:10px 14px';
      var sum = document.createElement('summary'); sum.style.cssText = 'cursor:pointer;font-weight:700';
      var label = feats.getAttribute('data-label') || 'Feature'; sum.appendChild(document.createTextNode(label + ' '));
      var num = document.createElement('span'); num.className = 'fnum'; sum.appendChild(num); d.appendChild(sum);
      var ta = document.createElement('textarea'); ta.name = 'feature[]'; ta.rows = 2; ta.maxLength = 300;
      ta.placeholder = feats.getAttribute('data-ph') || ''; ta.style.marginTop = '8px'; d.appendChild(ta);
      var rm = document.createElement('button'); rm.type = 'button'; rm.className = 'btn btn-ghost remove-feature'; rm.style.marginTop = '6px';
      rm.textContent = feats.getAttribute('data-remove') || '×'; d.appendChild(rm);
      feats.appendChild(d); renumber(); ta.focus();
    });
    feats.addEventListener('click', function (e) {
      var t = e.target;
      if (t && t.classList && t.classList.contains('remove-feature')) {
        var d = t.closest('.feature');
        if (d && $$('.feature', feats).length > 1) { d.remove(); renumber(); }
      }
    });
    renumber();
  }

  /* copy + download */
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () { var el = $(b.getAttribute('data-copy')); if (el) copyText(el.textContent, b); });
  });
  $$('[data-copy-prev]').forEach(function (b) {
    b.addEventListener('click', function () { var d = b.closest('details'), pre = d ? $('pre', d) : null; if (pre) copyText(pre.textContent, b); });
  });
  var dl = $('#dlBuilt');
  if (dl) dl.addEventListener('click', function () { var pre = $('#builtText'); if (pre) download('prompt.txt', pre.textContent); });
})();
