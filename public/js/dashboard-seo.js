// SEO في لوحة التحكم:
// 1) SeoBox: صندوق «تحسين الظهور في جوجل» مع عدّاد الأحرف ومعاينة نتيجة البحث (الأقسام، العلامات، الصفحة الرئيسية)
// 2) صفحة «SEO ومحركات البحث»: عنوان ووصف المتجر، صورة المشاركة، تحقق جوجل وبينج، Google Analytics، وفحص سريع
const SeoBox = (function () {
  const LIM = { t: [30, 60, 70], d: [70, 160, 170] };
  function count(el, n, [lo, hi]) {
    if (!n) return;
    const len = el.value.trim().length;
    n.textContent = len ? `${len} حرف` : '';
    n.className = 'seo-n' + (len && (len < lo || len > hi) ? ' warn' : '');
  }
  /**
   * opts: { title, desc (عناصر الإدخال), box (الحاوية), url(), fallbackTitle(), fallbackDesc(), suffix }
   */
  function attach(o) {
    const box = o.box, pv = box.querySelector('.seo-prev');
    const nT = box.querySelector(`.seo-n[data-for="${o.title.id}"]`), nD = box.querySelector(`.seo-n[data-for="${o.desc.id}"]`);
    function update() {
      count(o.title, nT, LIM.t); count(o.desc, nD, LIM.d);
      if (!pv) return;
      const t = (o.title.value.trim() || (o.fallbackTitle ? o.fallbackTitle() : '')) + (o.suffix ? o.suffix() : '');
      const d = o.desc.value.trim() || (o.fallbackDesc ? o.fallbackDesc() : '');
      pv.querySelector('.seo-prev-url').textContent = o.url ? o.url() : location.host;
      pv.querySelector('.seo-prev-t').textContent = t.length > 65 ? t.slice(0, 63) + '…' : t;
      pv.querySelector('.seo-prev-d').textContent = d.length > 160 ? d.slice(0, 158) + '…' : d;
    }
    box.addEventListener('input', update);
    (o.watch || []).forEach(el => el && el.addEventListener('input', update));
    update();
    return { update };
  }
  const storeName = () => (window.StoreName || document.getElementById('sNameAr')?.value || 'FenesiPos');
  return { attach, storeName };
})();
