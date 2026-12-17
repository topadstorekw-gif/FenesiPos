// نقطة البيع والمخزون داخل لوحة التحكم — ملف صغير يُحمَّل دائماً:
// صفحات «نقطة البيع والمخزون» ظاهرة مباشرة في القائمة، ويوجّه روابط #pos/<الصفحة>/<id>،
// ويحمّل ملفات نقطة البيع (css/pos.css + js/pos/*.js) عند أول فتح فقط حتى لا تثقل اللوحة.
(function () {
  'use strict';
  const $ = id => document.getElementById(id);
  const sec = $('pos'), sub = $('posSub');
  if (!sec) return;
  const FILES = ['barcode', 'scanner', 'core', 'money', 'reports', 'sell', 'sales', 'stock', 'used', 'extras'];
  // نفس رقم الإصدار الذي يضيفه build.sh لهذا الملف (?v=…) حتى يحمّل المتصفح النسخة الجديدة بعد كل تحديث
  const ver = document.currentScript && document.currentScript.src.split('?')[1];
  const V = ver ? '?' + ver : '';

  // ===== مجموعة القائمة =====
  // صفحات نقطة البيع ظاهرة دائماً في القائمة (بدون قائمة منسدلة)
  const openGroup = () => {};
  sub.addEventListener('click', e => {
    const b = e.target.closest('[data-pos]');
    if (!b) return;
    const path = 'pos/' + b.dataset.pos;
    if (location.hash.slice(1) === path) show(); else location.hash = path;
  });

  // ===== التحميل عند الحاجة =====
  let loading = null, cssOn = false;
  const loaded = {};
  function addCss() {
    if (cssOn) return; cssOn = true;
    const css = document.createElement('link');
    css.rel = 'stylesheet'; css.href = 'css/pos.css' + V;
    document.head.appendChild(css);
  }
  // قارئ الباركود وحده (للتحرير السريع في صفحة المنتجات) بدون تحميل نقطة البيع كاملة
  let scanLoading = null;
  window.PosLoadScanner = function () {
    if (window.PosScanner || loaded.scanner) return Promise.resolve(window.PosScanner);
    if (loading) return loading.then(() => window.PosScanner);   // نقطة البيع قيد التحميل وفيها القارئ
    addCss();
    scanLoading = scanLoading || new Promise((ok, fail) => {
      const s = document.createElement('script');
      s.src = 'js/pos/scanner.js' + V;
      s.onload = () => { loaded.scanner = true; ok(window.PosScanner); };
      s.onerror = () => { scanLoading = null; fail(new Error('تعذّر تحميل قارئ الباركود.')); };
      document.body.appendChild(s);
    });
    return scanLoading;
  };
  // ملفات نقطة البيع تُحمَّل مرة واحدة بالترتيب. لو فشل أي ملف (انقطاع إنترنت أو أثناء تحديث المتجر)
  // ما نكمّل بنصف الملفات (كان يسبب «reading 'start'» وتعليق الصفحة) — نطلب تحديث الصفحة.
  let broken = false;
  function load() {
    if (broken) return Promise.reject(new Error('RELOAD'));
    if (loading) return loading;
    loading = (scanLoading || Promise.resolve()).catch(() => {}).then(() => new Promise((ok, fail) => {
      addCss();
      const files = FILES.filter(f => !loaded[f] && !(f === 'scanner' && window.PosScanner));
      if (!files.length) { ok(); return; }
      let left = files.length, bad = false;
      const done = () => { if (--left) return; bad ? fail(new Error('RELOAD')) : ok(); };
      files.forEach(f => {
        const s = document.createElement('script');
        s.src = 'js/pos/' + f + '.js' + V; s.async = false;   // بالترتيب
        s.onload = () => { loaded[f] = true; done(); };
        s.onerror = () => { bad = true; done(); };
        document.body.appendChild(s);
      });
    })).then(() => {
      if (!window.POS || typeof window.POS.start !== 'function') throw new Error('RELOAD');
      return window.POS.start();
    }).catch(e => { if (e.message === 'RELOAD' || !window.POS) broken = true; else loading = null; throw e; });
    return loading;
  }
  // رسالة الخطأ مع زر تحديث الصفحة
  function failBox(e) {
    verAt = 0; checkVersion();
    const msg = e.message === 'RELOAD' ? 'تعذّر تحميل نقطة البيع (انقطع الإنترنت أو تحدّث المتجر قبل قليل).' : e.message;
    $('pzView').innerHTML = `<div class="empty"><p>${String(msg).replace(/</g, '&lt;')}</p><button type="button" class="btn" onclick="location.reload()">تحديث الصفحة</button></div>`;
  }

  // ===== التوجيه =====
  const current = () => { const h = decodeURIComponent(location.hash.slice(1)); return h === 'pos' || h.startsWith('pos/') ? h.slice(4) : null; };
  let last = 'sales';
  async function show() {
    const path = current();
    if (path === null) return;
    if (window.DevLocked && window.DevLocked('pos')) { window.DashView('home'); return; }   // مقفلة من المطوّر
    if (sec.hidden) {
      window.DashView('pos');   // يخفي باقي الصفحات ويضع #pos
      history.replaceState(null, '', '#pos' + (path ? '/' + path : ''));
    }
    openGroup(true);
    const name = (path || 'sell').split('/')[0];
    sub.querySelectorAll('[data-pos]').forEach(b => b.classList.toggle('on', b.dataset.pos === name));
    if (name !== 'sell') last = path || 'sales';
    try {
      await load();
      window.POS.route(path || 'sell');
    } catch (e) {
      failBox(e);
    }
  }
  window.addEventListener('hashchange', show);
  // ===== تنبيه «نسخة جديدة» (17 ديسمبر) =====
  // صفحة مفتوحة من قبل «حدّث المتجر» تبقى شغّالة بالملفات القديمة (كان يطلع خطأ reading 'start' القديم):
  // نقارن رقم نسخة هذه الصفحة برقم public/version.txt على السيرفر، ولو اختلف نُظهر شريط «تحديث الصفحة».
  const myVer = (ver || '').replace(/^v=/, '');
  let verBar = null, verAt = 0;
  async function checkVersion() {
    if (!/^\d{6,}$/.test(myVer) || verBar || Date.now() - verAt < 60000) return;
    verAt = Date.now();
    try {
      const r = await fetch('/version.txt?t=' + Date.now(), { cache: 'no-store', credentials: 'same-origin' });
      const live = r.ok ? (await r.text()).trim() : '';
      if (!/^\d{6,}$/.test(live) || live === myVer) return;
      verBar = document.createElement('div');
      verBar.className = 'ver-bar'; verBar.setAttribute('role', 'status');
      verBar.innerHTML = '<span>🔄 في نسخة جديدة من النظام. حدّث الصفحة عشان تشتغل بآخر نسخة.</span><button type="button" class="btn">تحديث الصفحة</button>';
      verBar.querySelector('button').onclick = () => location.reload();
      document.body.appendChild(verBar);
    } catch (e) { /* بدون إنترنت: نحاول لاحقاً */ }
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) checkVersion(); });
  window.addEventListener('focus', checkVersion);
  window.addEventListener('hashchange', checkVersion);
  setInterval(checkVersion, 10 * 60 * 1000);
  setTimeout(checkVersion, 5000);

  // عند الانتقال لصفحة أخرى في اللوحة: إغلاق وضع ملء الشاشة
  document.addEventListener('dash:view', e => {
    if (e.detail === 'pos') return;
    sec.classList.remove('full');
    document.documentElement.classList.remove('pz-full');
    sub.querySelectorAll('.on').forEach(b => b.classList.remove('on'));
  });
  // زر الإغلاق في شاشة البيع يرجع للصفحة السابقة في نقطة البيع
  $('pzClose').addEventListener('click', () => { location.hash = 'pos/' + (last === 'sell' ? 'sales' : last); });
  if (current() !== null) show();
})();
