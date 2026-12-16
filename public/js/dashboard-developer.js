// صفحة «المطوّر» (#developer): تشغيل/إيقاف أقسام لوحة التحكم — حساب المطوّر فقط (admins.is_developer)
// المفتاح المطفي يُحفظ في Settings dev_locks ← يختفي من لوحة غير المطوّر (dashboard.js applyDevLocks) ويُمنع من السيرفر (DevLock)
(function () {
  'use strict';
  const $ = id => document.getElementById(id);
  if (!$('developer')) return;
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  let locked = new Set(), loaded = false;

  const row = it => `<div class="sw-row"><div><b id="dv-${esc(it.key).replace(/:/g, '-')}">${esc(it.label)}</b></div>`
    + `<button type="button" class="tg${locked.has(it.key) ? '' : ' on'}" role="switch" aria-checked="${!locked.has(it.key)}" aria-labelledby="dv-${esc(it.key).replace(/:/g, '-')}" data-k="${esc(it.key)}"></button></div>`;
  function render(d) {
    locked = new Set(d.locked || []);
    $('devSections').innerHTML = d.sections.map(row).join('');
    $('devPos').innerHTML = d.pos_pages.map(row).join('');
  }
  function say(t, ok) { $('devMsg').textContent = t; $('devMsg').style.color = ok ? 'var(--g)' : ''; }
  async function load() {
    try { render(await Api.get('admin/developer')); loaded = true; say(''); }
    catch (e) { $('devSections').innerHTML = `<p class="mut">${esc(e.message)}</p>`; }
  }
  $('developer').addEventListener('click', e => {
    const b = e.target.closest('.tg[data-k]');
    if (!b) return;
    const on = !b.classList.contains('on');
    b.classList.toggle('on', on); b.setAttribute('aria-checked', String(on));
    on ? locked.delete(b.dataset.k) : locked.add(b.dataset.k);
    say('لم يُحفظ بعد');
  });
  $('devSave').addEventListener('click', async () => {
    const btn = $('devSave'); btn.disabled = true;
    try {
      const r = await Api.put('admin/developer', { locked: [...locked] });
      render(r); window.DevLocks = r.locked; say('✓ ' + r.message, true);
    } catch (e) { say(e.message); }
    finally { btn.disabled = false; }
  });
  document.addEventListener('dash:view', e => { if (e.detail === 'developer' && window.AdminMe && window.AdminMe.developer) load(); });
  document.addEventListener('admin:ready', e => {
    if (!e.detail.developer) return;
    if (location.hash.slice(1).split('/')[0] === 'developer' && !loaded) load();
  });
})();
