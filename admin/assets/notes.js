/* Standalone notes page (admin/notes.php): list, editor, client-side image compression, numbering buttons at the bottom. */
(function () {
  'use strict';
  var $ = function (s) { return document.querySelector(s); };
  var body = document.body, api = body.getAttribute('data-api'), app = body.getAttribute('data-app') || '0';
  var listEl = $('#list'), pager = $('#pager'), msg = $('#msg'), ed = $('#editor');
  var notes = [], csrf = '', cur = null, picked = [];
  var elId = $('#nId'), elTitle = $('#nTitle'), elApp = $('#nApp'), elBody = $('#nBody'), elPinned = $('#nPinned'), elImages = $('#nImages'), elThumbs = $('#nThumbs');

  function say(text, ok) { msg.innerHTML = ''; var d = document.createElement('div'); d.className = 'note ' + (ok ? 'ok' : 'bad'); d.textContent = text; msg.appendChild(d); }
  function esc(s) { return String(s == null ? '' : s); }

  function load() {
    fetch(api + '?api=list&app=' + encodeURIComponent(app), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) { say(j.error || 'تعذّر تحميل الملاحظات.', false); return; }
        notes = j.notes || []; csrf = j.csrf || csrf; render();
      })
      .catch(function () { say('تعذّر الاتصال بالخادم.', false); });
  }

  function render() {
    listEl.innerHTML = '';
    if (!notes.length) { listEl.innerHTML = '<p class="muted">لا توجد ملاحظات بعد — اضغط «+ ملاحظة».</p>'; }
    notes.forEach(function (n, i) {
      var c = document.createElement('article');
      c.className = 'note-card' + (cur && cur.id === n.id ? ' on' : '');
      c.setAttribute('data-i', i);
      var h = document.createElement('h3'); h.textContent = (n.pinned ? '📌 ' : '') + (n.title || 'بدون عنوان'); c.appendChild(h);
      var p = document.createElement('p'); p.textContent = n.body.length > 260 ? n.body.slice(0, 260) + '…' : n.body; c.appendChild(p);
      var m = document.createElement('div'); m.className = 'meta';
      var a = document.createElement('span'); a.textContent = '#' + (i + 1); m.appendChild(a);
      if (n.app) { var s = document.createElement('span'); s.textContent = '📱 ' + n.app; m.appendChild(s); }
      if (n.images.length) { var im = document.createElement('span'); im.textContent = '🖼 ' + n.images.length; m.appendChild(im); }
      var d = document.createElement('span'); d.dir = 'ltr'; d.textContent = n.updated; m.appendChild(d);
      c.appendChild(m);
      c.addEventListener('click', function () { open(n); });
      listEl.appendChild(c);
    });
    renderPager();
  }

  /* numbering buttons at the bottom: one button per note (windowed when there are many) */
  function renderPager() {
    pager.innerHTML = '';
    var n = notes.length, idx = cur ? notes.indexOf(cur) : -1, win = 4;
    if (!n) return;
    var from = Math.max(0, idx - win), to = Math.min(n - 1, from + win * 2);
    from = Math.max(0, to - win * 2);
    function add(label, target, on) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = label; if (on) b.className = 'on';
      b.setAttribute('aria-label', 'الملاحظة ' + label);
      b.addEventListener('click', function () { if (target >= 0) { open(notes[target]); window.scrollTo({ top: 0, behavior: 'smooth' }); } });
      pager.appendChild(b);
    }
    function gap() { var s = document.createElement('span'); s.className = 'gap'; s.textContent = '…'; pager.appendChild(s); }
    if (from > 0) { add('1', 0, false); gap(); }
    for (var i = from; i <= to; i++) add(String(i + 1), i, i === idx);
    if (to < n - 1) { gap(); add(String(n), n - 1, false); }
  }

  function open(n) {
    cur = n; picked = [];
    elId.value = n ? n.id : 0; elTitle.value = n ? n.title : ''; elApp.value = n ? n.app_id : parseInt(app, 10) || 0;
    elBody.value = n ? n.body : ''; elPinned.checked = !!(n && n.pinned); elImages.value = '';
    elThumbs.innerHTML = '';
    if (n) n.images.forEach(function (im) {
      var l = document.createElement('label'), img = document.createElement('img'), c = document.createElement('input');
      img.src = im.url; img.alt = ''; c.type = 'checkbox'; c.checked = true; c.name = 'keep'; c.value = im.name;
      l.appendChild(img); l.appendChild(c); elThumbs.appendChild(l);
    });
    $('#delBtn').style.display = n ? '' : 'none';
    ed.hidden = false; msg.innerHTML = ''; render();
    if (!n) elTitle.focus();
  }

  /* client-side compression: max 1280px, JPEG quality 0.7 (keeps mobile uploads small) */
  function compress(file) {
    return new Promise(function (resolve) {
      if (!/^image\//.test(file.type) || file.type === 'image/gif') { resolve(file); return; }
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        var max = 1280, w = img.naturalWidth, h = img.naturalHeight;
        if (w > max) { h = Math.round(h * max / w); w = max; }
        var c = document.createElement('canvas'); c.width = w; c.height = h;
        var ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h); ctx.drawImage(img, 0, 0, w, h);
        URL.revokeObjectURL(url);
        c.toBlob(function (blob) { resolve(blob ? new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.7);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  elImages.addEventListener('change', function () {
    var files = Array.prototype.slice.call(this.files || []);
    if (!files.length) { picked = []; return; }
    Promise.all(files.map(compress)).then(function (out) {
      picked = out;
      Array.prototype.forEach.call(elThumbs.querySelectorAll('label.new'), function (l) { l.remove(); });
      out.forEach(function (f) {
        var l = document.createElement('label'); l.className = 'new';
        var img = document.createElement('img'); img.src = URL.createObjectURL(f); img.alt = '';
        var s = document.createElement('span'); s.textContent = Math.max(1, Math.round(f.size / 1024)) + ' KB';
        l.appendChild(img); l.appendChild(s); elThumbs.appendChild(l);
      });
    });
  });

  function post(action, fd) {
    fd.append('_csrf', csrf);
    return fetch(api + '?api=' + action, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }

  $('#saveBtn').addEventListener('click', function () {
    var fd = new FormData();
    fd.append('id', elId.value); fd.append('app_id', elApp.value); fd.append('title', elTitle.value); fd.append('body', elBody.value);
    if (elPinned.checked) fd.append('pinned', '1');
    Array.prototype.forEach.call(elThumbs.querySelectorAll('input[name=keep]:checked'), function (c) { fd.append('keep_images[]', c.value); });
    picked.forEach(function (f) { fd.append('images[]', f, f.name); });
    var btn = this; btn.disabled = true; btn.textContent = '⏳ جارٍ الحفظ…';
    post('save', fd).then(function (j) {
      btn.disabled = false; btn.textContent = 'حفظ';
      if (!j.ok) { say(j.error || 'تعذّر الحفظ.', false); return; }
      cur = null; ed.hidden = true; say('تم حفظ الملاحظة ✓', true); load();
    }).catch(function () { btn.disabled = false; btn.textContent = 'حفظ'; say('تعذّر الاتصال بالخادم.', false); });
  });

  $('#delBtn').addEventListener('click', function () {
    if (!cur || !window.confirm('حذف هذه الملاحظة وصورها؟')) return;
    var fd = new FormData(); fd.append('id', cur.id);
    post('delete', fd).then(function (j) {
      if (!j.ok) { say(j.error || 'تعذّر الحذف.', false); return; }
      cur = null; ed.hidden = true; say('تم حذف الملاحظة.', true); load();
    }).catch(function () { say('تعذّر الاتصال بالخادم.', false); });
  });

  $('#newBtn').addEventListener('click', function () { open(null); });
  $('#cancelBtn').addEventListener('click', function () { cur = null; ed.hidden = true; render(); });
  $('#appSel').addEventListener('change', function () { app = this.value; cur = null; ed.hidden = true; load(); });

  load();
})();
