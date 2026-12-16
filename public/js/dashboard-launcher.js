// لوحة التحكم ← تصميم الواجهة 2 «أيقونات نقطة البيع» (Settings dashboard.layout = pos، من admin/auth/me ‏ui)
// html.ui-pos: القائمة الجانبية تختفي، والرئيسية فيها مربعات أيقونات مبنية من أزرار القائمة نفسها
// (فتظهر فقط الأقسام المسموحة: أقفال المطوّر، الصلاحيات، والأقسام المخفية) + زر «بيع جديد» كبير.
// الإعدادات ← عام ← بطاقة «تصميم الواجهة» (#uiCard) تختار 1 أو 2 (PUT admin/dashboard-ui، المالك والمدير).
(function () {
  const $ = id => document.getElementById(id);
  const root = document.documentElement;
  if (!$('home')) return;

  // ألوان المربعات حسب القسم (data-v للوحة و pos:<صفحة> لنقطة البيع)
  const COLORS = {
    orders: '#ea580c', returns: '#dc2626', products: '#0d9488', categories: '#65a30d', brands: '#d97706', media: '#6366f1',
    customers: '#0284c7', reviews: '#f59e0b', questions: '#8b5cf6', tracking: '#0891b2', coupons: '#e11d48', apppush: '#7c3aed',
    appmanage: '#475569', shipping: '#0369a1', payments: '#059669', notifications: '#db2777', backups: '#334155', changelog: '#1e293b',
    developer: '#7c3aed', settings: '#64748b',
    'pos:sales': '#2563eb', 'pos:customers': '#f97316', 'pos:expenses': '#e11d48', 'pos:used': '#475569', 'pos:purchases': '#7c3aed',
    'pos:suppliers': '#0891b2', 'pos:serials': '#0f766e', 'pos:movements': '#ca8a04', 'pos:labels': '#0ea5e9', 'pos:settings': '#64748b',
    'pos:reports': '#16a34a'
  };
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  // ===== تطبيق التصميم =====
  function apply(layout) {
    const pos = layout === 'pos' && !(window.AdminMe && window.AdminMe.role === 'cashier');
    root.classList.toggle('ui-pos', pos);
    try { localStorage.setItem('dash-ui', pos ? 'pos' : 'classic'); } catch (e) { /* */ }
    if (pos) build();
    paintCard(layout);
  }
  window.DashUi = { apply };

  // الزر ظاهر فعلاً في القائمة؟ (hidden / dev-off / ui-off / حسب الصلاحية)
  const shown = el => {
    for (let n = el; n && n !== $('side'); n = n.parentElement) {
      if (n.hidden || n.classList.contains('dev-off') || n.classList.contains('ui-off') || getComputedStyle(n).display === 'none') return false;
    }
    return true;
  };
  const label = nav => { const c = nav.cloneNode(true); c.querySelectorAll('svg, .n').forEach(x => x.remove()); return c.textContent.trim(); };
  const badge = nav => { const n = nav.querySelector('.n'); const t = n && !n.hidden ? n.textContent.trim() : ''; return t && t !== '0' ? t : ''; };
  const keyOf = nav => nav.dataset.pos ? 'pos:' + nav.dataset.pos : nav.dataset.go === 'shippingCard' ? 'shipping' : nav.dataset.v;

  function tile(nav, i) {
    const k = keyOf(nav), b = badge(nav), svg = nav.querySelector('svg');
    return `<button type="button" class="lc-t" data-lc="${i}" style="--c:${COLORS[k] || '#475569'}">${b ? `<span class="lc-bd">${esc(b)}</span>` : ''}<i>${svg ? svg.outerHTML : ''}</i><span>${esc(label(nav))}</span></button>`;
  }

  let navs = [];
  function build() {
    if (!root.classList.contains('ui-pos')) return;
    let box = $('launch');
    if (!box) {
      box = document.createElement('div');
      box.id = 'launch';
      box.className = 'lc';
      ($('home').querySelector('.kpis') || $('home').querySelector('.head')).insertAdjacentElement('afterend', box);
    }
    const all = [...document.querySelectorAll('#side .nav')].filter(n => n.dataset.v !== 'home' && shown(n));
    const sell = all.find(n => n.dataset.pos === 'sell');
    const shop = all.filter(n => n.dataset.pos && n !== sell);
    const admin = all.filter(n => !n.dataset.pos);
    navs = [...shop, ...admin];
    const grid = (title, list, off, lead) => list.length || lead
      ? `<h3 class="lc-h">${title}</h3><div class="lc-grid">${lead || ''}${list.map((n, i) => tile(n, off + i)).join('')}</div>` : '';
    const sellTile = sell ? `<button type="button" class="lc-t lc-sell" data-lc="sell"><i>${sell.querySelector('svg').outerHTML}</i><span>بيع جديد<small>افتح شاشة الكاشير</small></span></button>` : '';
    box.innerHTML = grid('المحل', shop, 0, sellTile) + grid('الإدارة', admin, shop.length);
  }

  document.addEventListener('click', e => {
    const t = e.target.closest('[data-lc]');
    if (t) {
      const nav = t.dataset.lc === 'sell' ? document.querySelector('#side .nav[data-pos="sell"]') : navs[+t.dataset.lc];
      nav && nav.click();
      return;
    }
    if (e.target.closest('#gridBtn')) document.querySelector('#side .nav[data-v="home"]')?.click();
    const out = e.target.closest('#uiLogout');
    if (out) $('logoutBtn').click();
  });

  // الأرقام (طلبات جديدة…) والأزرار اللي تظهر بعد التحميل ← إعادة بناء المربعات
  let t = 0;
  new MutationObserver(() => { clearTimeout(t); t = setTimeout(build, 150); })
    .observe($('side'), { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['hidden', 'class'] });

  // حساب المستخدم في الشريط العلوي (القائمة الجانبية فيها الخروج، وهي مخفية في التصميم 2)
  function fillUser(admin) {
    const u = $('uiUser');
    if (!u || !admin) return;
    u.querySelector('.av').textContent = (admin.name || 'م').trim().charAt(0);
    u.querySelector('.uu-name').textContent = admin.name;
    u.querySelector('.uu-sub').textContent = $('meSub').textContent;
  }

  // ===== بطاقة «تصميم الواجهة» في الإعدادات =====
  let current = 'classic';
  function paintCard(layout) {
    current = layout === 'pos' ? 'pos' : 'classic';
    document.querySelectorAll('#uiOpts [data-ui]').forEach(b => { const on = b.dataset.ui === current; b.classList.toggle('on', on); b.setAttribute('aria-checked', on); });
  }
  $('uiOpts')?.addEventListener('click', async e => {
    const b = e.target.closest('[data-ui]');
    if (!b || b.disabled || b.dataset.ui === current) return;
    const msg = $('uiMsg'), prev = current;
    paintCard(b.dataset.ui);
    msg.textContent = 'جارٍ الحفظ…'; msg.className = 'save-msg';
    try {
      const r = await Api.put('admin/dashboard-ui', { layout: b.dataset.ui });
      apply(r.layout);
      msg.textContent = r.message; msg.className = 'save-msg ok';
    } catch (err) {
      paintCard(prev);
      msg.textContent = err.message || 'تعذّر الحفظ.'; msg.className = 'save-msg err';
    }
  });

  // ===== بطاقة «تصميم شاشة البيع» (sell.js يقرأ التصميم من sell/boot) =====
  let sellCur = 'classic';
  function paintSell(d) {
    sellCur = d || 'classic';
    document.querySelectorAll('#sellOpts [data-sell]').forEach(b => { const on = b.dataset.sell === sellCur; b.classList.toggle('on', on); b.setAttribute('aria-checked', on); });
  }
  $('sellOpts')?.addEventListener('click', async e => {
    const b = e.target.closest('[data-sell]');
    if (!b || b.disabled || b.dataset.sell === sellCur) return;
    const msg = $('sellMsg'), prev = sellCur;
    paintSell(b.dataset.sell);
    msg.textContent = 'جارٍ الحفظ…'; msg.className = 'save-msg';
    try {
      const r = await Api.put('admin/dashboard-ui', { sell: b.dataset.sell });
      paintSell(r.sell);
      msg.textContent = r.message; msg.className = 'save-msg ok';
    } catch (err) {
      paintSell(prev);
      msg.textContent = err.message || 'تعذّر الحفظ.'; msg.className = 'save-msg err';
    }
  });

  document.addEventListener('admin:ready', e => {
    const admin = e.detail;
    fillUser(admin);
    const ro = !['owner', 'manager'].includes(admin.role);
    document.querySelectorAll('#uiOpts [data-ui]').forEach(b => { b.disabled = ro; });
    $('uiRo') && ($('uiRo').hidden = !ro);
    document.querySelectorAll('#sellOpts [data-sell]').forEach(b => { b.disabled = ro; });
    $('sellRo') && ($('sellRo').hidden = !ro);
    if ($('sellOpts')) Api.get('admin/dashboard-ui').then(r => paintSell(r.sell)).catch(() => {});
    apply(window.AdminUi || 'classic');
    // بعض الأزرار تظهر بعد ملفاتها (إشعارات التطبيق، النسخ الاحتياطي…)
    setTimeout(build, 600);
  });
})();
