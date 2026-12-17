// يُحمَّل في كل صفحة وكل إطار: يستبدل window.print بطباعة مباشرة على الطابعة المختارة
// (الإيصال 80mm، الفاتورة A4، ملصقات الباركود). إن لم تُضبط طابعة للنوع تظهر نافذة الطباعة العادية.
'use strict';
const { contextBridge, ipcRenderer, webFrame } = require('electron');

const isTop = (() => { try { return window.top === window; } catch (e) { return false; } })();

function toast(text, bad) {
  const show = () => {
    const t = document.createElement('div');
    t.textContent = text;
    t.setAttribute('style', 'position:fixed;z-index:2147483647;bottom:22px;left:50%;transform:translateX(-50%);padding:12px 20px;border-radius:12px;'
      + 'font:600 15px system-ui,Tahoma,sans-serif;color:#fff;direction:rtl;box-shadow:0 8px 24px rgba(0,0,0,.25);background:' + (bad ? '#c62828' : '#1f7a3f'));
    document.body.appendChild(t);
    setTimeout(() => t.remove(), bad ? 6000 : 2200);
  };
  if (document.body) show(); else window.addEventListener('DOMContentLoaded', show);
}

const api = {
  isDesktop: true,
  // يرجع true إذا طُبع مباشرة، وإلا false (فتظهر نافذة الطباعة العادية)
  print(job) {
    if (!job || typeof job !== 'object') return false;
    let conf = {};
    try { conf = ipcRenderer.sendSync('print:conf') || {}; } catch (e) { return false; }
    if (!conf[job.kind]) return false;
    if (isTop) ipcRenderer.send('print:page', { kind: job.kind, mode: job.mode || '' });
    else ipcRenderer.send('print:url', { kind: job.kind, url: String(job.url || location.href) });
    return true;
  },
  openSettings: () => ipcRenderer.invoke('app:settings'),
  // لصفحات البرنامج نفسه فقط (الإعدادات وعدم الاتصال) — الخادم الرئيسي يرفضها لغيرها
  getConfig: () => ipcRenderer.invoke('cfg:get'),
  getPrinters: () => ipcRenderer.invoke('cfg:printers'),
  save: d => ipcRenderer.invoke('cfg:save', d),
  testPrint: kind => ipcRenderer.invoke('cfg:test', kind),
  retry: () => ipcRenderer.invoke('app:retry'),
};
contextBridge.exposeInMainWorld('FenesaDesktop', api);

if (isTop) {
  ipcRenderer.on('print:done', (e, r) => {
    if (r && r.ok) toast('🖨 تمت الطباعة');
    else toast('تعذّرت الطباعة المباشرة' + (r && r.why ? ' (' + r.why + ')' : '') + ' — تأكد من الطابعة في «الطابعات والإعدادات»', true);
  });
}

// يعمل داخل الصفحة نفسها: يحدد نوع الطباعة من محتوى الصفحة
function patchPrint() {
  if (window.__fenesaPrint) return;
  window.__fenesaPrint = true;
  const desk = window.FenesaDesktop;
  const original = window.print.bind(window);
  const kind = () => {
    const top = window.top === window;
    const area = document.getElementById('printArea');
    if (top && area && /(^|\s)lbl-/.test(area.className) && area.children.length) {
      const mode = (area.className.match(/lbl-(\w+)/) || [])[1] || '';
      return mode === 'a4' ? { kind: 'a4' } : { kind: 'label', mode };
    }
    const css = Array.prototype.map.call(document.querySelectorAll('style'), s => s.textContent).join(' ');
    if (!top || /^\/(r|po)\//.test(location.pathname)) {
      if (/size:\s*A4/i.test(css)) return { kind: 'a4', url: location.href };
      if (/\d+mm\s+auto/i.test(css)) return { kind: 'receipt', url: location.href };
    }
    return null;
  };
  window.print = function () {
    const job = kind();
    try { if (job && desk && desk.print(job)) return; } catch (e) {}
    original();
  };
}
try {
  if (contextBridge.executeInMainWorld) contextBridge.executeInMainWorld({ func: patchPrint });
  else throw new Error('old');
} catch (e) {
  webFrame.executeJavaScript('(' + patchPrint.toString() + ')()');
}
