// فينيسا — برنامج الويندوز: يفتح لوحة التحكم ونقطة البيع في نافذة خاصة،
// ويطبع الإيصالات والفواتير والملصقات مباشرة على الطابعة المختارة بدون نافذة الطباعة.
'use strict';
const { app, BrowserWindow, Menu, ipcMain, shell, session, dialog } = require('electron');
const path = require('path');
const fs = require('fs');

const DEFAULT_URL = 'https://fenesiphone.store/dashboard';
const KINDS = ['receipt', 'a4', 'label'];
const LABEL_SIZES = { thermal25: { width: 50000, height: 25000 }, thermal: { width: 50000, height: 30000 } };

app.setAppUserModelId('com.fenesa.desktop');
if (!app.requestSingleInstanceLock()) { app.quit(); }

// ---------- الإعدادات (ملف على الجهاز فقط) ----------
const cfgFile = () => path.join(app.getPath('userData'), 'config.json');
function defaults() {
  return { url: '', fullscreen: false, autostart: false, printers: { receipt: { name: '', silent: true }, a4: { name: '', silent: true }, label: { name: '', silent: true } } };
}
let cfg = defaults();
function loadCfg() {
  try {
    const raw = JSON.parse(fs.readFileSync(cfgFile(), 'utf8'));
    const d = defaults();
    cfg = { ...d, ...raw, printers: { ...d.printers } };
    KINDS.forEach(k => { cfg.printers[k] = { ...d.printers[k], ...((raw.printers || {})[k] || {}) }; });
  } catch (e) { cfg = defaults(); }
}
function saveCfg() {
  fs.mkdirSync(path.dirname(cfgFile()), { recursive: true });
  fs.writeFileSync(cfgFile(), JSON.stringify(cfg, null, 2));
}
function cleanUrl(u) {
  u = String(u || '').trim();
  if (!u) return '';
  if (!/^https?:\/\//i.test(u)) u = 'https://' + u;
  try { const x = new URL(u); if (!/^https?:$/.test(x.protocol)) return ''; return x.href; } catch (e) { return ''; }
}
const origin = () => { try { return new URL(cfg.url).origin; } catch (e) { return ''; } };
const sameOrigin = u => { try { return !!origin() && new URL(u).origin === origin(); } catch (e) { return false; } };
const isLocal = u => String(u || '').startsWith('file:');
const page = name => path.join(__dirname, 'pages', name);

// ---------- النوافذ ----------
let win = null;
let settingsWin = null;
const webPrefs = () => ({
  preload: path.join(__dirname, 'preload.js'),
  contextIsolation: true,
  nodeIntegration: false,
  nodeIntegrationInSubFrames: true,
  sandbox: true,
  spellcheck: false,
});

function guard(w) {
  const wc = w.webContents;
  wc.setWindowOpenHandler(({ url }) => {
    if (sameOrigin(url) || url.startsWith('blob:') || url === 'about:blank' || url === '') {
      return { action: 'allow', overrideBrowserWindowOptions: { autoHideMenuBar: true, icon: iconPath(), webPreferences: webPrefs() } };
    }
    openOutside(url);
    return { action: 'deny' };
  });
  wc.on('did-create-window', child => { child.setMenuBarVisibility(false); guard(child); });
  wc.on('will-navigate', (e, url) => {
    if (sameOrigin(url) || isLocal(url)) return;
    e.preventDefault();
    openOutside(url);
  });
}
function openOutside(url) {
  if (/^(https?:|mailto:|tel:|whatsapp:)/i.test(url)) shell.openExternal(url).catch(() => {});
}
const iconPath = () => path.join(__dirname, 'icon.png');

function createMain() {
  win = new BrowserWindow({
    width: 1366, height: 820, minWidth: 900, minHeight: 600, show: false,
    title: 'فينيسا', icon: iconPath(), backgroundColor: '#f4f5f7', webPreferences: webPrefs(),
  });
  guard(win);
  win.once('ready-to-show', () => { win.maximize(); win.show(); if (cfg.fullscreen) win.setFullScreen(true); });
  win.webContents.on('did-fail-load', (e, code, desc, url, isMain) => {
    if (!isMain || code === -3) return; // -3 = أُلغي (تنقّل عادي)
    win.loadFile(page('offline.html'), { query: { u: url || cfg.url, e: String(code) } });
  });
  win.webContents.on('page-title-updated', (e, t) => { e.preventDefault(); win.setTitle(t ? 'فينيسا — ' + t : 'فينيسا'); });
  win.on('closed', () => { win = null; });
  home();
}
function home() {
  if (!win) return;
  if (cfg.url) win.loadURL(cfg.url);
  else win.loadFile(page('settings.html'), { query: { first: '1' } });
}
function openSettings() {
  if (settingsWin) { settingsWin.focus(); return; }
  settingsWin = new BrowserWindow({
    width: 620, height: 760, parent: win || undefined, modal: false, title: 'إعدادات البرنامج والطابعات',
    icon: iconPath(), autoHideMenuBar: true, minimizable: false, webPreferences: webPrefs(),
  });
  settingsWin.setMenuBarVisibility(false);
  settingsWin.loadFile(page('settings.html'));
  settingsWin.on('closed', () => { settingsWin = null; });
}

function buildMenu() {
  const fw = () => BrowserWindow.getFocusedWindow() || win;
  const tpl = [
    { label: 'البرنامج', submenu: [
      { label: 'الصفحة الرئيسية', accelerator: 'Alt+Home', click: () => home() },
      { label: 'رجوع', accelerator: 'Alt+Left', click: () => { const w = fw(); if (w && w.webContents.navigationHistory.canGoBack()) w.webContents.navigationHistory.goBack(); } },
      { label: 'تحديث الصفحة', accelerator: 'F5', click: () => fw() && fw().webContents.reload() },
      { label: 'تحديث كامل (مسح الذاكرة المؤقتة)', accelerator: 'Ctrl+F5', click: () => fw() && fw().webContents.reloadIgnoringCache() },
      { type: 'separator' },
      { label: 'الخروج', accelerator: 'Alt+F4', role: 'quit' },
    ] },
    { label: 'الطابعات والإعدادات', submenu: [
      { label: 'إعدادات الطابعات والبرنامج…', accelerator: 'Ctrl+Shift+P', click: openSettings },
    ] },
    { label: 'العرض', submenu: [
      { label: 'ملء الشاشة', accelerator: 'F11', click: () => { const w = fw(); if (w) w.setFullScreen(!w.isFullScreen()); } },
      { label: 'تكبير', accelerator: 'Ctrl+=', click: () => { const w = fw(); if (w) w.webContents.setZoomLevel(w.webContents.getZoomLevel() + 0.5); } },
      { label: 'تصغير', accelerator: 'Ctrl+-', click: () => { const w = fw(); if (w) w.webContents.setZoomLevel(w.webContents.getZoomLevel() - 0.5); } },
      { label: 'الحجم الطبيعي', accelerator: 'Ctrl+0', click: () => { const w = fw(); if (w) w.webContents.setZoomLevel(0); } },
      { type: 'separator' },
      { label: 'أدوات المطوّر', accelerator: 'Ctrl+Shift+I', click: () => fw() && fw().webContents.toggleDevTools() },
    ] },
    { label: 'حول', submenu: [
      { label: 'فينيسا — الإصدار ' + app.getVersion(), enabled: false },
    ] },
  ];
  Menu.setApplicationMenu(Menu.buildFromTemplate(tpl));
}

// ---------- الطباعة ----------
// خيارات الطباعة الصامتة حسب النوع: إيصال 80mm، فاتورة A4، ملصق باركود
function printOpts(kind, extra) {
  const p = cfg.printers[kind] || {};
  const o = { silent: true, printBackground: true, deviceName: p.name, margins: { marginType: kind === 'a4' ? 'default' : 'none' } };
  if (kind === 'label' && extra && LABEL_SIZES[extra.mode]) o.pageSize = LABEL_SIZES[extra.mode];
  if (kind === 'a4') o.pageSize = 'A4';
  return o;
}
// للتجربة على جهاز المطوّر فقط: FENESA_PRINT_PDF=<مجلد> يحفظ كل طباعة PDF بدل الطابعة
function doPrint(wc, opts, cb) {
  const dir = process.env.FENESA_PRINT_PDF;
  if (!dir) return wc.print(opts, cb);
  wc.printToPDF({ printBackground: true, preferCSSPageSize: true }).then(buf => {
    fs.mkdirSync(dir, { recursive: true });
    fs.writeFileSync(path.join(dir, Date.now() + '-' + (opts.deviceName || 'x').replace(/\W+/g, '_') + '.pdf'), buf);
    cb(true, '');
  }, err => cb(false, String(err && err.message || err)));
}
const direct = kind => KINDS.includes(kind) && cfg.printers[kind] && cfg.printers[kind].silent && !!cfg.printers[kind].name;

function report(sender, ok, why) {
  try { if (sender && !sender.isDestroyed()) sender.send('print:done', { ok, why: why || '' }); } catch (e) {}
}
// طباعة رابط (إيصال داخل إطار مخفي) في نافذة مخفية ثم إغلاقها
function printUrl(url, kind, sender) {
  let u;
  try { u = new URL(url); u.searchParams.delete('print'); } catch (e) { return report(sender, false, 'رابط غير صالح'); }
  if (!sameOrigin(u.href)) return report(sender, false, 'رابط من موقع آخر');
  const job = new BrowserWindow({ show: false, width: kind === 'a4' ? 900 : 420, height: 1200, webPreferences: { ...webPrefs(), additionalArguments: ['--fenesa-print-job'] } });
  const done = (ok, why) => { report(sender, ok, why); setTimeout(() => { if (!job.isDestroyed()) job.destroy(); }, 500); };
  const timer = setTimeout(() => done(false, 'انتهت المهلة'), 30000);
  job.webContents.once('did-finish-load', async () => {
    try { await job.webContents.executeJavaScript('document.fonts ? document.fonts.ready.then(() => true) : true', true); } catch (e) {}
    setTimeout(() => {
      doPrint(job.webContents, printOpts(kind), (ok, why) => { clearTimeout(timer); done(ok, why); });
    }, 350);
  });
  job.webContents.once('did-fail-load', (e, code, desc, failedUrl, isMain) => { if (isMain && code !== -3) { clearTimeout(timer); done(false, desc); } });
  job.loadURL(u.href);
}

ipcMain.on('print:conf', e => {
  e.returnValue = { receipt: direct('receipt'), a4: direct('a4'), label: direct('label') };
});
ipcMain.on('print:url', (e, d) => {
  if (!d || !KINDS.includes(d.kind) || !direct(d.kind)) return;
  printUrl(String(d.url || ''), d.kind, e.sender);
});
ipcMain.on('print:page', (e, d) => {
  if (!d || !KINDS.includes(d.kind) || !direct(d.kind)) return;
  const wc = e.sender;
  doPrint(wc, printOpts(d.kind, d), (ok, why) => report(wc, ok, why));
});

// ---------- صفحة الإعدادات (ملفات البرنامج فقط) ----------
const fromLocal = e => isLocal(e.senderFrame && e.senderFrame.url);
ipcMain.handle('cfg:get', e => {
  if (!fromLocal(e)) return null;
  return { ...cfg, defaultUrl: DEFAULT_URL, version: app.getVersion() };
});
ipcMain.handle('cfg:printers', async e => {
  if (!fromLocal(e)) return [];
  try { return (await e.sender.getPrintersAsync()).map(p => ({ name: p.name, label: p.displayName || p.name, isDefault: !!p.isDefault })); } catch (x) { return []; }
});
ipcMain.handle('cfg:save', (e, d) => {
  if (!fromLocal(e) || !d) return { ok: false };
  const url = cleanUrl(d.url);
  if (!url) return { ok: false, message: 'اكتب رابط لوحة التحكم الصحيح' };
  const changed = url !== cfg.url;
  cfg.url = url;
  cfg.fullscreen = !!d.fullscreen;
  cfg.autostart = !!d.autostart;
  KINDS.forEach(k => {
    const p = (d.printers || {})[k] || {};
    cfg.printers[k] = { name: String(p.name || ''), silent: p.silent !== false };
  });
  saveCfg();
  try { app.setLoginItemSettings({ openAtLogin: cfg.autostart }); } catch (x) {}
  const fromWin = BrowserWindow.fromWebContents(e.sender);
  if (fromWin && fromWin === settingsWin) { if (changed) home(); setTimeout(() => settingsWin && settingsWin.close(), 150); }
  else home();
  return { ok: true };
});
ipcMain.handle('cfg:test', (e, kind) => {
  if (!fromLocal(e) || !KINDS.includes(kind)) return { ok: false };
  const p = cfg.printers[kind];
  if (!p || !p.name) return { ok: false, message: 'اختر الطابعة واحفظ أولاً' };
  return new Promise(resolve => {
    const job = new BrowserWindow({ show: false, webPreferences: { sandbox: true } });
    job.loadFile(page('test.html'), { query: { k: kind } });
    job.webContents.once('did-finish-load', () => {
      doPrint(job.webContents, printOpts(kind, { mode: 'thermal25' }), (ok, why) => { resolve({ ok, message: ok ? 'تم إرسال صفحة التجربة' : (why || 'فشلت الطباعة') }); setTimeout(() => job.destroy(), 300); });
    });
  });
});
ipcMain.handle('app:retry', e => { if (fromLocal(e)) home(); });
ipcMain.handle('app:settings', e => { if (fromLocal(e) || sameOrigin(e.senderFrame && e.senderFrame.url)) openSettings(); });

// ---------- التشغيل ----------
app.on('second-instance', () => { if (win) { if (win.isMinimized()) win.restore(); win.focus(); } });
app.whenReady().then(() => {
  loadCfg();
  // الكاميرا (قارئ الباركود) والإشعارات والحافظة مسموحة لموقع اللوحة فقط
  const ALLOW = ['media', 'notifications', 'clipboard-read', 'clipboard-sanitized-write', 'fullscreen'];
  session.defaultSession.setPermissionRequestHandler((wc, perm, cb, details) => {
    cb(ALLOW.includes(perm) && (sameOrigin(details.requestingUrl || wc.getURL()) || isLocal(wc.getURL())));
  });
  session.defaultSession.setPermissionCheckHandler((wc, perm, reqOrigin) => ALLOW.includes(perm) && (!!origin() && reqOrigin === origin()));
  buildMenu();
  createMain();
});
app.on('window-all-closed', () => app.quit());
process.on('uncaughtException', err => { try { dialog.showErrorBox('فينيسا', String(err && err.message || err)); } catch (e) {} });
