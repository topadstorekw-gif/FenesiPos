'use strict';
(async () => {
  const D = window.FenesaDesktop;
  const $ = s => document.querySelector(s);
  const $$ = s => Array.from(document.querySelectorAll(s));
  const first = new URLSearchParams(location.search).get('first') === '1';
  const msg = (t, bad) => { const m = $('#msg'); m.textContent = t || ''; m.className = 'msg' + (bad ? ' bad' : ''); };
  let cfg = await D.getConfig();

  if (first) {
    $('#ttl').textContent = 'أهلاً بك في فينيسا';
    $('#sub').textContent = 'اكتب رابط لوحة التحكم واختر الطابعات، ثم اضغط «حفظ وابدأ».';
    $('#save').textContent = 'حفظ وابدأ';
  }
  $('#url').value = cfg.url || cfg.defaultUrl;
  $('#fullscreen').checked = !!cfg.fullscreen;
  $('#autostart').checked = !!cfg.autostart;
  $('#ver').textContent = 'الإصدار ' + cfg.version;

  async function fill() {
    const list = await D.getPrinters();
    $$('.pr').forEach(box => {
      const k = box.dataset.k;
      const cur = (cfg.printers[k] || {}).name || '';
      const sel = box.querySelector('[data-name]');
      sel.innerHTML = '';
      const none = document.createElement('option');
      none.value = ''; none.textContent = list.length ? '— اختر الطابعة —' : 'لا توجد طابعات معرّفة على الجهاز';
      sel.appendChild(none);
      list.forEach(p => {
        const o = document.createElement('option');
        o.value = p.name; o.textContent = p.label + (p.isDefault ? ' (الافتراضية)' : '');
        sel.appendChild(o);
      });
      if (cur && !list.some(p => p.name === cur)) {
        const o = document.createElement('option');
        o.value = cur; o.textContent = cur + ' (غير متصلة)';
        sel.appendChild(o);
      }
      sel.value = cur;
      box.querySelector('[data-silent]').checked = (cfg.printers[k] || {}).silent !== false;
    });
  }
  await fill();
  $('#reload').onclick = fill;

  function collect() {
    const printers = {};
    $$('.pr').forEach(box => {
      printers[box.dataset.k] = { name: box.querySelector('[data-name]').value, silent: box.querySelector('[data-silent]').checked };
    });
    return { url: $('#url').value, fullscreen: $('#fullscreen').checked, autostart: $('#autostart').checked, printers };
  }
  $('#save').onclick = async () => {
    msg('');
    const r = await D.save(collect());
    if (!r.ok) return msg(r.message || 'تعذّر الحفظ', true);
    cfg = await D.getConfig();
    msg('تم الحفظ ✓');
  };
  $$('[data-test]').forEach(b => {
    b.onclick = async () => {
      const k = b.closest('.pr').dataset.k;
      msg('جاري الطباعة…');
      const r = await D.testPrint(k);
      msg(r.message || (r.ok ? 'تم' : 'فشلت الطباعة'), !r.ok);
    };
  });
})();
