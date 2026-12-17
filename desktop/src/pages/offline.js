'use strict';
(() => {
  const D = window.FenesaDesktop;
  const q = new URLSearchParams(location.search);
  document.getElementById('err').textContent = (q.get('u') || '') + (q.get('e') ? '  (' + q.get('e') + ')' : '');
  document.getElementById('retry').onclick = () => D.retry();
  document.getElementById('set').onclick = () => D.openSettings();
  setInterval(() => { if (navigator.onLine) D.retry(); }, 15000);
})();
