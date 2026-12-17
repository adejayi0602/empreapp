(function () {
  var bar = document.getElementById('asBar'), form = document.getElementById('asForm'); if (!bar || !form || !window.ASSESS) return;
  var left = parseInt(bar.dataset.left, 10) || 0, clock = document.getElementById('asClock'), done = document.getElementById('asDone'), prog = document.getElementById('asProg');
  var leaves = 0, lv = document.getElementById('asLeaves');
  document.addEventListener('visibilitychange', function () { if (document.hidden && !submitting) { leaves++; if (lv) lv.value = leaves; dirty = true; save(); } });
  var submitting = false, dirty = false, timer = null, end = Date.now() + left * 1000;
  function fmt(s) { var m = Math.floor(s / 60), r = s % 60; return (m < 10 ? '0' : '') + m + ':' + (r < 10 ? '0' : '') + r; }
  function count() { var n = form.querySelectorAll('fieldset.as-q').length, d = 0; form.querySelectorAll('fieldset.as-q').forEach(function (f) { if (f.querySelector('input:checked')) d++; }); done.textContent = d; prog.style.width = (n ? 100 * d / n : 0) + '%'; }
  function tick() {
    var s = Math.max(0, Math.round((end - Date.now()) / 1000)); clock.textContent = fmt(s);
    bar.classList.toggle('low', s <= 300);
    if (s <= 0 && !submitting) { submitting = true; save(function () { form.submit(); }); }
  }
  function save(cb) {
    var fd = new FormData(form); fd.set('action', 'save');
    fetch(window.ASSESS.saveUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
      .then(function () { dirty = false; if (cb) cb(); }).catch(function () { if (cb) cb(); });
  }
  form.addEventListener('change', function () { dirty = true; count(); clearTimeout(timer); timer = setTimeout(function () { save(); }, 1200); });
  setInterval(function () { if (dirty && !submitting) save(); }, 30000);
  form.addEventListener('submit', function (e) {
    if (submitting) return;
    var n = form.querySelectorAll('fieldset.as-q').length, d = parseInt(done.textContent, 10);
    if (d < n && !confirm('You have answered ' + d + ' of ' + n + ' questions. Submit anyway? You cannot take it again.')) { e.preventDefault(); return; }
    submitting = true;
  });
  window.addEventListener('beforeunload', function (e) { if (!submitting) { e.preventDefault(); e.returnValue = ''; } });
  count(); tick(); setInterval(tick, 1000);
})();
