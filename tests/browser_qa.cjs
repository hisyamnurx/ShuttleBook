const { spawn } = require('node:child_process');
const fs = require('node:fs/promises');
const fsSync = require('node:fs');
const path = require('node:path');
const os = require('node:os');

const rootDir = path.resolve(__dirname, '..');
const shotsDir = path.join(rootDir, 'docs', 'screenshots');
const port = process.env.SB_QA_PORT || fsSync.readFileSync(path.join(rootDir, 'storage', 'server.port'), 'utf8').trim();
if (!/^\d{1,5}$/.test(port) || Number(port) < 1 || Number(port) > 65535) throw new Error('Port lokal tidak valid.');
const baseUrl = `http://127.0.0.1:${port}`;
const profile = path.join(os.tmpdir(), `sb-chrome-qa-${process.pid}-${Date.now()}`);

const chromePath = process.env.CHROME_PATH || (process.platform === 'win32'
  ? path.join(process.env.ProgramFiles || 'C:/Program Files', 'Google', 'Chrome', 'Application', 'chrome.exe')
  : 'google-chrome');
const pause = (ms) => new Promise((r) => setTimeout(r, ms));

async function connectCdp() {
  let debugPort = null;
  for (let i = 0; i < 60 && !debugPort; i++) {
    try {
      const content = await fs.readFile(path.join(profile, 'DevToolsActivePort'), 'utf8');
      debugPort = content.split(/\r?\n/)[0].trim();
    } catch {
      await pause(120);
    }
  }
  if (!debugPort) throw new Error('Chrome DevToolsActivePort tidak siap.');
  const targets = await (await fetch(`http://127.0.0.1:${debugPort}/json/list`)).json();
  const pageTarget = targets.find((t) => t.type === 'page') || targets[0];
  if (!pageTarget) throw new Error('Target tab browser tidak ditemukan.');
  const ws = new WebSocket(pageTarget.webSocketDebuggerUrl);
  await new Promise((resolve, reject) => {
    ws.addEventListener('open', resolve, { once: true });
    ws.addEventListener('error', reject, { once: true });
  });
  return ws;
}

async function main() {
  await fs.mkdir(shotsDir, { recursive: true });
  const browser = spawn(
    chromePath,
    [
      '--headless=new',
      '--disable-gpu',
      '--no-first-run',
      '--no-default-browser-check',
      '--remote-debugging-port=0',
      '--user-data-dir=' + profile,
      'about:blank',
    ],
    { windowsHide: true, stdio: 'ignore' }
  );

  let ws;
  const jsErrors = [];
  const consoleErrors = [];
  const httpErrors = [];
  const phpErrors = [];
  const brokenImages = [];
  const overflows = [];
  const interactions = [];
  const screenshots = [];

  try {
    ws = await connectCdp();
    let seq = 0;
    const pending = new Map();

    ws.addEventListener('message', (evt) => {
      const msg = JSON.parse(evt.data);
      if (msg.id && pending.has(msg.id)) {
        const [resolve, reject] = pending.get(msg.id);
        pending.delete(msg.id);
        if (msg.error) reject(new Error(msg.error.message));
        else resolve(msg.result);
        return;
      }
      if (msg.method === 'Runtime.exceptionThrown') {
        const d = msg.params?.exceptionDetails;
        jsErrors.push(d?.exception?.description || d?.text || 'Kesalahan JavaScript tidak dikenal');
      } else if (msg.method === 'Log.entryAdded' && msg.params?.entry?.level === 'error') {
        consoleErrors.push(`${msg.params.entry.source}: ${msg.params.entry.text}`);
      } else if (msg.method === 'Network.responseReceived') {
        const r = msg.params?.response;
        if (r && r.status >= 400 && !r.url.includes('favicon')) {
          httpErrors.push(`${r.status} ${r.url}`);
        }
      }
    });

    const send = (method, params = {}) =>
      new Promise((resolve, reject) => {
        const id = ++seq;
        pending.set(id, [resolve, reject]);
        ws.send(JSON.stringify({ id, method, params }));
      });

    await send('Page.enable');
    await send('Runtime.enable');
    await send('Log.enable');
    await send('Network.enable');

    const evalJs = async (expression) => {
      const res = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
      if (res.exceptionDetails) {
        const desc = res.exceptionDetails.exception?.description || res.exceptionDetails.text || 'Evaluasi gagal';
        throw new Error(desc);
      }
      return res.result?.value;
    };

    const waitFor = async (expression, timeoutMs = 8000) => {
      const deadline = Date.now() + timeoutMs;
      while (Date.now() < deadline) {
        if (await evalJs(expression)) return true;
        await pause(100);
      }
      throw new Error('Batas waktu terlewati saat menunggu: ' + expression);
    };

    const setViewport = (w, h) =>
      send('Emulation.setDeviceMetricsOverride', {
        width: w,
        height: h,
        deviceScaleFactor: 1,
        mobile: w < 768,
      });

    const visitAndCheck = async (label, route, w, h, shotFile = null) => {
      await setViewport(w, h);
      const expectedPath = route.split('?')[0];
      await send('Page.navigate', { url: baseUrl + route });
      await waitFor(`location.pathname === ${JSON.stringify(expectedPath)} && document.readyState === "complete"`);
      await pause(300);

      const metrics = await evalJs(`(() => {
        const text = document.body ? document.body.innerText : '';
        const phpErr = /(Fatal error|Parse error|Warning:|Notice:|Uncaught PDOException|Uncaught Error|Deprecated:)/i.test(text);
        const imgs = Array.from(document.querySelectorAll('img')).map(i => ({
          src: i.getAttribute('src'),
          ok: i.complete && i.naturalWidth > 0
        }));
        const badImgs = imgs.filter(i => !i.ok);
        const unenhancedSelects = document.querySelectorAll('select:not([data-sb-enhanced="1"])').length;
        return {
          path: location.pathname,
          title: document.title,
          scrollW: document.documentElement.scrollWidth,
          innerW: window.innerWidth,
          phpErr,
          badImgs,
          unenhancedSelects
        };
      })()`);

      if (metrics.phpErr) phpErrors.push(`${label} (${route})`);
      if (metrics.badImgs.length > 0) brokenImages.push(`${label}: ${JSON.stringify(metrics.badImgs)}`);
      if (metrics.unenhancedSelects > 0) overflows.push(`${label}: unenhanced selects=${metrics.unenhancedSelects}`);
      if (metrics.scrollW > metrics.innerW + 1) {
        overflows.push(`${label} ${w}x${h}: scrollWidth=${metrics.scrollW} > innerWidth=${metrics.innerW}`);
      }
      if (shotFile) {
        const snap = await send('Page.captureScreenshot', { format: 'png' });
        await fs.writeFile(path.join(shotsDir, shotFile), Buffer.from(snap.data, 'base64'));
        screenshots.push(shotFile);
      }
      return metrics;
    };

    const loginAs = async (username, password, expectedPathPrefix) => {
      await visitAndCheck('login', '/login', 1440, 900);
      await waitFor('!!document.getElementById("txtLogin") && !!document.getElementById("btnLogin")');
      await evalJs(`(() => {
        document.getElementById('txtLogin').value = ${JSON.stringify(username)};
        document.getElementById('txtPass').value = ${JSON.stringify(password)};
        document.getElementById('btnLogin').form.submit();
      })()`);
      await waitFor(`location.pathname.startsWith(${JSON.stringify(expectedPathPrefix)}) && !document.getElementById("txtLogin") && document.readyState === "complete"`);
      await pause(250);
    };

    const logout = async () => {
      await evalJs(`(() => {
        const f = document.querySelector('form[action="/logout"]');
        if (f) f.submit();
      })()`);
      await waitFor('location.pathname === "/login" && !!document.getElementById("btnLogin") && document.readyState === "complete"');
      await pause(250);
    };

    // 1. Uji halaman publik sebagai tamu pada berbagai ukuran layar.
    await visitAndCheck('home-1440', '/', 1440, 900, 'home-desktop.png');
    const toastBorderOk = await evalJs(`(() => {
      window.sbToast('error', 'Slot sudah dipesan');
      window.sbToast('success', 'Slot Lapangan A berhasil ditahan.');
      const toasts = Array.from(document.querySelectorAll('.sb-toast'));
      return {
        ok: toasts.length >= 2 && toasts.every(t => getComputedStyle(t).borderLeftWidth === '1px' && t.querySelector('.sb-toast__icon')),
        borders: toasts.map(t => getComputedStyle(t).borderLeftWidth)
      };
    })()`);
    await pause(220);
    interactions.push({ name: 'Notifikasi tanpa garis warna di kiri', ok: !!toastBorderOk.ok, detail: toastBorderOk });
    const snapToast = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'toast-clean.png'), Buffer.from(snapToast.data, 'base64'));
    screenshots.push('toast-clean.png');
    await visitAndCheck('home-360', '/', 360, 780);
    await visitAndCheck('home-390', '/', 390, 844, 'home-mobile.png');
    await visitAndCheck('home-768', '/', 768, 1024);
    await visitAndCheck('home-1366', '/', 1366, 768);
    await visitAndCheck('home-1920', '/', 1920, 1080);

    await visitAndCheck('login-1440', '/login', 1440, 900, 'login-desktop.png');
    const loginClean = await evalJs(`(() => !document.querySelector('.sb-topbar') && !document.querySelector('.sb-footer') && !!document.querySelector('.sb-auth-wrap'))()`);
    await visitAndCheck('login-390', '/login', 390, 844, 'login-mobile.png');
    await visitAndCheck('register-1440', '/register', 1440, 900, 'register-desktop.png');
    const regClean = await evalJs(`(() => !document.querySelector('.sb-topbar') && !document.querySelector('.sb-footer') && !!document.querySelector('.sb-auth-wrap'))()`);
    await visitAndCheck('register-390', '/register', 390, 844, 'register-mobile.png');
    interactions.push({
      name: 'Halaman autentikasi tanpa kepala dan kaki halaman',
      ok: !!loginClean && !!regClean,
      detail: { loginClean, regClean },
    });
    await visitAndCheck('tentang-1440', '/tentang', 1440, 900, 'tentang-desktop.png');
    const aboutCheck = await evalJs(`(() => {
      const txt = document.querySelector('.sb-member-grid')?.textContent || '';
      const nims = ['103112400024', '103112400049', '103112400078', '103112400079'];
      const hasAll = nims.every(n => txt.includes(n));
      return { ok: hasAll, found: nims.filter(n => txt.includes(n)) };
    })()`);
    interactions.push({ name: 'Nama dan NIM anggota di halaman tentang aplikasi', ok: !!aboutCheck.ok, detail: aboutCheck });
    await visitAndCheck('tentang-390', '/tentang', 390, 844, 'tentang-mobile.png');

    // Uji pembukaan dan penutupan panel navigasi ponsel pada lebar 390 piksel.
    await setViewport(390, 844);
    const mobileDrawerOk = await evalJs(`(() => {
      const btn = document.querySelector('[data-mobile-nav-open]');
      const drawer = document.getElementById('sb-mobile-drawer');
      if (!btn || !drawer) return false;
      btn.click();
      const opened = drawer.classList.contains('is-open');
      const closeBtn = drawer.querySelector('[data-mobile-nav-close]');
      if (closeBtn) closeBtn.click();
      const closed = !drawer.classList.contains('is-open');
      return opened && closed;
    })()`);
    interactions.push({ name: 'Buka dan tutup panel navigasi publik di ponsel', ok: mobileDrawerOk });

    // 2. Masuk sebagai Penyewa dan uji pilihan jadwal, kalender, slot, serta pencarian produk.
    await loginAs(process.env.SB_QA_TENANT || 'rizky_r', 'password', '/');
    await visitAndCheck('jadwal-1440', '/jadwal', 1440, 900, 'jadwal-desktop.png');
    // Buka daftar cmbLapangan di /jadwal untuk memeriksa tampilannya.
    await evalJs(`document.querySelector('[data-for-select="cmbLapangan"]')?.click()`);
    await pause(220);
    const snapDropJadwal = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'dropdown-jadwal-desktop.png'), Buffer.from(snapDropJadwal.data, 'base64'));
    screenshots.push('dropdown-jadwal-desktop.png');
    await evalJs(`document.body.click()`);

    await visitAndCheck('jadwal-390', '/jadwal', 390, 844, 'jadwal-mobile.png');
    await setViewport(390, 844);
    await evalJs(`document.querySelector('[data-cal-trigger]')?.click()`);
    await pause(200);
    const calMobileFit = await evalJs(`(() => {
      const pop = document.querySelector('[data-cal-popover]');
      if (!pop || !pop.classList.contains('is-open')) return false;
      const r = pop.getBoundingClientRect();
      return r.left >= 0 && r.right <= window.innerWidth;
    })()`);
    interactions.push({ name: 'Kalender jadwal muat pada layar 390 piksel', ok: !!calMobileFit });
    await evalJs(`document.body.click()`);
    await setViewport(1440, 900);
    await visitAndCheck('jadwal-360', '/jadwal', 360, 780);
    await visitAndCheck('jadwal-768', '/jadwal', 768, 1024);

    // Uji pilihan lapangan, kalender, dan slot di /jadwal pada ukuran 1440 x 900 piksel.
    await setViewport(1440, 900);
    const jadwalUi = await evalJs(`(() => {
      const trig = document.querySelector('[data-for-select="cmbLapangan"]');
      if (!trig) return { ok: false, reason: 'Tombol pilihan tidak ditemukan' };
      trig.click();
      const menuOpen = document.querySelector('.sb-select__menu.is-open') !== null;
      document.body.click();

      const calTrig = document.querySelector('[data-cal-trigger]');
      if (!calTrig) return { ok: false, reason: 'Tombol kalender tidak ditemukan' };
      calTrig.click();
      const calOpen = document.querySelector('.sb-cal-popover.is-open') !== null;
      const nextBtn = document.querySelector('[data-cal-next]');
      if (nextBtn) nextBtn.click();
      document.body.click();

      const slotBtn = document.querySelector('[data-slot-id]:not([disabled])');
      let slotPicked = false;
      if (slotBtn) {
        slotBtn.click();
        slotPicked = slotBtn.classList.contains('is-selected');
      }
      return { ok: menuOpen && calOpen && slotPicked, menuOpen, calOpen, slotPicked };
    })()`);
    interactions.push({ name: 'Pilihan lapangan, kalender, dan slot jadwal', ok: !!jadwalUi.ok, detail: jadwalUi });

    // Uji pratinjau pencarian katalog POS dengan kode yang valid dan tidak valid (PS-02).
    await visitAndCheck('katalog-1440', '/katalog', 1440, 900, 'katalog-desktop.png');
    await visitAndCheck('katalog-390', '/katalog', 390, 844);
    await setViewport(1440, 900);
    await evalJs(`(() => {
      const kode = document.getElementById('txtKode');
      const qty = document.getElementById('numQty');
      kode.value = 'PRD-001';
      qty.value = '2';
      kode.dispatchEvent(new Event('input'));
      qty.dispatchEvent(new Event('input'));
    })()`);
    await pause(400);
    const posValid = await evalJs(`({
      nama: document.getElementById('lblProdukNama')?.textContent || '',
      harga: document.getElementById('lblHarga')?.textContent || '',
      sub: document.getElementById('lblSubtotal')?.textContent || ''
    })`);
    await evalJs(`(() => {
      const kode = document.getElementById('txtKode');
      kode.value = 'PRD-999';
      kode.dispatchEvent(new Event('input'));
    })()`);
    await pause(400);
    const posInvalid = await evalJs(`document.getElementById('lblProdukNama')?.textContent || ''`);
    interactions.push({
      name: 'Pencarian produk PRD-001 dan PRD-999',
      ok: posValid.sub.includes('Rp') && posInvalid.includes('Produk tidak tersedia'),
      detail: { posValid, posInvalid },
    });

    await visitAndCheck('keranjang-1440', '/keranjang', 1440, 900);
    await visitAndCheck('checkout-1440', '/checkout', 1440, 900, 'checkout-desktop.png');

    // Tambahkan satu produk ke keranjang sesi untuk menguji tombol jumlah dan kartu pembayaran.
    await visitAndCheck('katalog-add-tmp', '/katalog', 1440, 900);
    await evalJs(`(() => {
      const f = document.getElementById('sb-pos-quick-form');
      document.getElementById('txtKode').value = 'PRD-001';
      document.getElementById('numQty').value = '2';
      f.submit();
    })()`);
    await waitFor('Number(document.getElementById("sbCartBadge")?.textContent || "0") >= 2 && document.readyState === "complete"');
    await pause(200);
    await visitAndCheck('checkout-populated', '/checkout', 1440, 900, 'checkout-populated.png');
    await evalJs(`document.querySelector('.sb-checkout-items .sb-qty-stepper__btn[aria-label^="Tambah jumlah"]')?.click()`);
    await waitFor('document.querySelector(".sb-checkout-items .sb-qty-stepper__val")?.textContent.trim() === "3" && document.readyState === "complete"');
    await pause(220);
    const checkoutChecks = await evalJs(`(() => {
      const qtyVal = document.querySelector('.sb-checkout-items .sb-qty-stepper__val')?.textContent.trim() || '';
      const subLbl = document.querySelector('.sb-pay-sublabel');
      const subTag = subLbl ? subLbl.tagName : '';
      const subPe = subLbl ? getComputedStyle(subLbl).pointerEvents : '';
      const chBox = document.querySelector('[data-digital-channel-box]');
      if (subLbl) subLbl.click();
      const digMenuOpenAfterSubLblClick = !!document.querySelector('[data-menu-for="cmbDigitalMetode"].is-open');
      const cashHead = document.querySelectorAll('[data-pay-option-head]')[1];
      if (cashHead) cashHead.click();
      const cashHidSub = chBox ? chBox.hidden === true : false;
      const digHead = document.querySelectorAll('[data-pay-option-head]')[0];
      if (digHead) digHead.click();
      const digShownSub = chBox ? chBox.hidden === false : false;
      return {
        ok: qtyVal === '3' && subTag !== 'LABEL' && subPe === 'none' && !digMenuOpenAfterSubLblClick && cashHidSub && digShownSub,
        qtyVal,
        subTag,
        subPe,
        digMenuOpenAfterSubLblClick,
        cashHidSub,
        digShownSub
      };
    })()`);
    interactions.push({ name: 'Tombol jumlah barang dan tampilan kartu pembayaran', ok: !!checkoutChecks.ok, detail: checkoutChecks });
    await evalJs(`document.getElementById('sb-checkout-form')?.scrollIntoView({ block: 'center' })`);
    await pause(150);
    const snapPayCard = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'checkout-payment-card.png'), Buffer.from(snapPayCard.data, 'base64'));
    screenshots.push('checkout-payment-card.png');

    // Buka dialog Batalkan pesanan, simpan tangkapan layar, lalu konfirmasi pembatalan.
    await evalJs(`document.getElementById('btnCancelCheckout')?.click()`);
    await waitFor('document.getElementById("modalCancelCheckout")?.classList.contains("is-open")');
    await pause(180);
    const snapCancelModal = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'checkout-cancel-modal.png'), Buffer.from(snapCancelModal.data, 'base64'));
    screenshots.push('checkout-cancel-modal.png');

    await evalJs(`document.getElementById('btnConfirmCancelCheckout')?.click()`);
    await waitFor('location.pathname === "/katalog" && document.readyState === "complete"');
    await pause(180);
    const cancelResult = await evalJs(`(() => {
      const noBadge = !document.getElementById('sbCartBadge');
      const toastText = Array.from(document.querySelectorAll('#sb-toast-stack .sb-toast__msg')).map(el => el.textContent || '').join(' | ');
      return {
        ok: noBadge && toastText.includes('Pesanan dibatalkan'),
        noBadge,
        toastText,
        path: location.pathname
      };
    })()`);
    interactions.push({ name: 'Dialog pembatalan pesanan dan pengosongan keranjang', ok: !!cancelResult.ok, detail: cancelResult });
    await visitAndCheck('riwayat-1440', '/riwayat', 1440, 900, 'riwayat-desktop.png');
    const riwayatPagOk = await evalJs(`(() => {
      const pag = document.querySelector('.sb-pagination');
      if (!pag) return { ok: false, reason: 'Tidak ada .sb-pagination di /riwayat' };
      const btn2 = pag.querySelector('button[aria-label="Halaman 2"]');
      if (!btn2) return { ok: false, reason: 'Tombol halaman kedua tidak ditemukan di /riwayat' };
      btn2.click();
      const activeBtn = pag.querySelector('button[aria-current="page"]');
      return {
        ok: activeBtn && activeBtn.textContent.trim() === '2',
        activePage: activeBtn ? activeBtn.textContent.trim() : null,
        info: pag.querySelector('.sb-pagination__info')?.textContent || ''
      };
    })()`);
    interactions.push({ name: 'Navigasi halaman riwayat', ok: !!riwayatPagOk.ok, detail: riwayatPagOk });
    await visitAndCheck('riwayat-390', '/riwayat', 390, 844);
    await setViewport(390, 844);
    await evalJs(`document.querySelector('[data-for-select="fltStatus"]')?.click()`);
    await pause(220);
    const snapDropFilterMob = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'dropdown-filter-mobile.png'), Buffer.from(snapDropFilterMob.data, 'base64'));
    screenshots.push('dropdown-filter-mobile.png');
    await evalJs(`document.body.click()`);
    await visitAndCheck('riwayat-360', '/riwayat', 360, 780);
    await visitAndCheck('profil-1440', '/profil', 1440, 900);

    await logout();

    // 3. Masuk sebagai Admin dan uji dasbor, kasir, kotak dialog, serta tampilan responsif.
    await loginAs('admin_sb', 'password', '/admin');
    await visitAndCheck('admin-dash-1440', '/admin', 1440, 900, 'admin-dashboard-desktop.png');
    await visitAndCheck('admin-dash-1366', '/admin', 1366, 768);
    await visitAndCheck('admin-dash-768', '/admin', 768, 1024);
    await visitAndCheck('admin-dash-390', '/admin', 390, 844, 'admin-dashboard-mobile.png');
    await visitAndCheck('admin-dash-360', '/admin', 360, 780);

    await visitAndCheck('admin-res-1440', '/admin/reservasi', 1440, 900, 'admin-reservasi-desktop.png');
    const adminResPag = await evalJs(`(() => {
      const pag = document.querySelector('.sb-pagination');
      if (!pag) return { ok: false, reason: 'Tidak ada .sb-pagination di /admin/reservasi' };
      const btn2 = pag.querySelector('button[aria-label="Halaman 2"]');
      if (!btn2) return { ok: false, reason: 'Tombol halaman kedua tidak ditemukan di /admin/reservasi' };
      const firstRowBefore = document.querySelector('#tblReservasi tbody tr')?.innerText || '';
      btn2.click();
      const visibleAfter = Array.from(document.querySelectorAll('#tblReservasi tbody tr')).filter(tr => tr.style.display !== 'none');
      const activeBtn = pag.querySelector('button[aria-current="page"]');
      return {
        ok: activeBtn && activeBtn.textContent.trim() === '2' && visibleAfter.length > 0 && visibleAfter[0].innerText !== firstRowBefore,
        activePage: activeBtn ? activeBtn.textContent.trim() : null,
        info: pag.querySelector('.sb-pagination__info')?.textContent || '',
        visibleCount: visibleAfter.length
      };
    })()`);
    interactions.push({ name: 'Navigasi tabel reservasi Admin', ok: !!adminResPag.ok, detail: adminResPag });
    await evalJs(`document.querySelector('.sb-pagination')?.scrollIntoView({ block: 'center' })`);
    await pause(150);
    const snapPag = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'admin-reservasi-pagination.png'), Buffer.from(snapPag.data, 'base64'));
    screenshots.push('admin-reservasi-pagination.png');
    await visitAndCheck('admin-res-390', '/admin/reservasi', 390, 844);
    await visitAndCheck('admin-lap-1440', '/admin/lapangan', 1440, 900, 'admin-lapangan-desktop.png');
    // Uji daftar pilihan status di dalam tabel /admin/lapangan.
    const inlineDropOk = await evalJs(`(() => {
      const trig = document.querySelector('#tblLapangan .sb-select--sm .sb-select__trigger');
      if (!trig) return false;
      trig.click();
      return !!document.querySelector('.sb-select__menu.is-open');
    })()`);
    await pause(220);
    interactions.push({ name: 'Pembukaan daftar pilihan ringkas di tabel Admin', ok: !!inlineDropOk });
    const snapInlineDrop = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'dropdown-table-inline.png'), Buffer.from(snapInlineDrop.data, 'base64'));
    screenshots.push('dropdown-table-inline.png');
    await evalJs(`document.body.click()`);
    const adminLapPag = await evalJs(`(() => {
      const pag = document.querySelector('#tblJadwal')?.closest('.sb-table-wrap')?.nextElementSibling;
      if (!pag?.matches('.sb-pagination')) return { ok: false, reason: 'Navigasi halaman tidak ditemukan untuk #tblJadwal' };
      const tokens = (el) => Array.from(el.querySelectorAll('.sb-pagination__nav > *'))
        .map(n => n.classList.contains('sb-pagination__ellipsis') ? '...' : (n.textContent.trim() || n.getAttribute('aria-label')));
      const p1Tokens = tokens(pag);
      const hasEllipsisP1 = pag.querySelectorAll('.sb-pagination__ellipsis').length === 1;
      const btn2 = pag.querySelector('button[aria-label="Halaman 2"]');
      if (!btn2) return { ok: false, reason: 'Tombol halaman kedua tidak ditemukan di /admin/lapangan' };
      btn2.click();
      const p2Tokens = tokens(pag);
      const btn3 = pag.querySelector('button[aria-label="Halaman 3"]');
      if (btn3) btn3.click();
      const p3Tokens = tokens(pag);
      const activeBtn = pag.querySelector('button[aria-current="page"]');
      const hasTwoEllipsisP3 = pag.querySelectorAll('.sb-pagination__ellipsis').length === 2;
      return {
        ok: hasEllipsisP1 && hasTwoEllipsisP3 && activeBtn && activeBtn.textContent.trim() === '3',
        p1Tokens,
        p2Tokens,
        p3Tokens,
        info: pag.querySelector('.sb-pagination__info')?.textContent || ''
      };
    })()`);
    interactions.push({ name: 'Tanda elipsis pada navigasi tabel jadwal Admin', ok: !!adminLapPag.ok, detail: adminLapPag });
    await evalJs(`document.querySelector('#tblJadwal')?.closest('.sb-table-wrap')?.nextElementSibling?.scrollIntoView({ block: 'center' })`);
    await pause(150);
    const snapLapPag = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'admin-lapangan-pagination.png'), Buffer.from(snapLapPag.data, 'base64'));
    screenshots.push('admin-lapangan-pagination.png');
    await visitAndCheck('admin-lap-390', '/admin/lapangan', 390, 844);
    await setViewport(1440, 900);
    await pause(150);

    // Buka dialog di /admin/lapangan, periksa urutan lapisan daftar pilihan, lalu tutup dialog.
    const modalSlotDropdownOk = await evalJs(`(() => {
      const btn = document.querySelector('[data-modal-open="modalAddSlot"]');
      const modal = document.getElementById('modalAddSlot');
      if (!btn || !modal) return { ok: false, reason: 'Dialog modalAddSlot tidak ditemukan' };
      btn.click();
      const trig = modal.querySelector('[data-for-select="addSlotCourt"]');
      if (!trig) return { ok: false, reason: 'Tombol pilihan addSlotCourt tidak ditemukan' };
      trig.click();
      const menu = document.querySelector('[data-menu-for="addSlotCourt"]');
      if (!menu || !menu.classList.contains('is-open')) return { ok: false, reason: 'Menu tidak terbuka' };
      const zModal = Number(getComputedStyle(modal).zIndex) || 0;
      const zMenu = Number(getComputedStyle(menu).zIndex) || 0;
      const r = menu.getBoundingClientRect();
      const inViewport = r.left >= 0 && r.right <= window.innerWidth && r.top >= 0 && r.bottom <= window.innerHeight;
      return { ok: zMenu > zModal && inViewport && r.height > 40, zModal, zMenu, inViewport, rect: r };
    })()`);
    await pause(220);
    interactions.push({ name: 'Daftar pilihan muncul di atas dialog tambah slot', ok: !!modalSlotDropdownOk.ok, detail: modalSlotDropdownOk });
    const snapModalLap = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'modal-dropdown-lapangan.png'), Buffer.from(snapModalLap.data, 'base64'));
    screenshots.push('modal-dropdown-lapangan.png');
    await evalJs(`document.querySelector('#modalAddSlot [data-modal-close]')?.click()`);

    const modalOk = await evalJs(`(() => {
      const btn = document.querySelector('[data-modal-open="modalAddCourt"]');
      const modal = document.getElementById('modalAddCourt');
      if (!btn || !modal) return false;
      btn.click();
      const opened = modal.classList.contains('is-open');
      const closeBtn = modal.querySelector('[data-modal-close]');
      if (closeBtn) closeBtn.click();
      const closed = !modal.classList.contains('is-open');
      return opened && closed;
    })()`);
    interactions.push({ name: 'Buka dan tutup dialog Admin', ok: modalOk });

    await visitAndCheck('admin-kasir-1440', '/admin/kasir', 1440, 900, 'admin-kasir-desktop.png');
    await visitAndCheck('admin-kasir-pos-1440', '/admin/kasir?tab=pos', 1440, 900, 'admin-kasir-pos.png');
    await visitAndCheck('admin-kasir-390', '/admin/kasir', 390, 844);
    await visitAndCheck('admin-inv-1440', '/admin/inventori', 1440, 900, 'admin-inventori-desktop.png');

    // Uji pencarian dan pilihan bertingkat Jenis Item -> Pilih Item pada dialog Penyesuaian Stok di ponsel.
    const modalInvDropdownOk = await evalJs(`(() => {
      const btn = document.querySelector('[data-modal-open="modalAdjustStock"]');
      const modal = document.getElementById('modalAdjustStock');
      if (!btn || !modal) return { ok: false, reason: 'Dialog modalAdjustStock tidak ditemukan' };
      btn.click();
      const typeSel = document.getElementById('mutItemType');
      const itemSel = document.getElementById('mutItemId');
      if (!typeSel || !itemSel) return { ok: false, reason: 'Daftar pilihan tidak ditemukan' };
      typeSel.value = 'Raket';
      typeSel.dispatchEvent(new Event('change', { bubbles: true }));
      const trig = modal.querySelector('[data-for-select="mutItemId"]');
      if (!trig) return { ok: false, reason: 'Tombol pilihan mutItemId tidak ditemukan' };
      trig.click();
      const menu = document.querySelector('[data-menu-for="mutItemId"]');
      const optsText = menu ? Array.from(menu.querySelectorAll('.sb-select__option')).map(o => o.textContent.trim()) : [];
      const triggerText = trig.querySelector('.sb-select__label')?.textContent.trim() || '';
      const allRaket = optsText.length > 0 && optsText.every(t => t.startsWith('[Raket]')) && triggerText.startsWith('[Raket]');
      return { ok: menu && menu.classList.contains('is-open') && allRaket, count: optsText.length, first: optsText[0] || '', triggerText };
    })()`);
    await pause(220);
    interactions.push({ name: 'Pilihan bertingkat dan penyaring pada dialog penyesuaian stok', ok: !!modalInvDropdownOk.ok, detail: modalInvDropdownOk });
    const snapModalInv = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'modal-dropdown-inventori.png'), Buffer.from(snapModalInv.data, 'base64'));
    screenshots.push('modal-dropdown-inventori.png');

    // Periksa daftar pilihan dalam dialog pada layar 390 x 844 piksel.
    await setViewport(390, 844);
    await pause(160);
    await evalJs(`(() => {
      const trig = document.querySelector('#modalAdjustStock [data-for-select="mutItemId"]');
      const menu = document.querySelector('[data-menu-for="mutItemId"]');
      if (trig && (!menu || !menu.classList.contains('is-open'))) trig.click();
    })()`);
    await pause(200);
    const modalMobileCheck = await evalJs(`(() => {
      const menu = document.querySelector('[data-menu-for="mutItemId"]');
      if (!menu) return { ok: false };
      const r = menu.getBoundingClientRect();
      return {
        ok: menu.classList.contains('is-open') && r.left >= 0 && r.right <= window.innerWidth && r.height > 40 && document.documentElement.scrollWidth <= window.innerWidth + 1,
        right: r.right,
        innerWidth: window.innerWidth
      };
    })()`);
    interactions.push({ name: 'Daftar pilihan dialog muat pada layar 390 piksel', ok: !!modalMobileCheck.ok, detail: modalMobileCheck });
    const snapModalMob = await send('Page.captureScreenshot', { format: 'png' });
    await fs.writeFile(path.join(shotsDir, 'modal-dropdown-mobile.png'), Buffer.from(snapModalMob.data, 'base64'));
    screenshots.push('modal-dropdown-mobile.png');
    await evalJs(`document.querySelector('#modalAdjustStock [data-modal-close]')?.click()`);
    await setViewport(1440, 900);
    await visitAndCheck('admin-rep-1440', '/admin/laporan', 1440, 900, 'admin-laporan-desktop.png');

    // Uji perhitungan kembalian jika ada transaksi Pending di antrean kasir.
    await send('Page.navigate', { url: baseUrl + '/admin/kasir' });
    await waitFor('document.readyState === "complete"');
    const kasirPayLink = await evalJs(`document.querySelector('a[href^="/admin/kasir?pay="]')?.getAttribute('href') || ''`);
    if (kasirPayLink) {
      await visitAndCheck('admin-kasir-pay', kasirPayLink, 1440, 900);
      const calcRes = await evalJs(`(() => {
        const inp = document.getElementById('txtBayar');
        const kmb = document.getElementById('lblKembali');
        if (!inp || !kmb) return { ok: false };
        inp.value = '500000';
        inp.dispatchEvent(new Event('input'));
        return { ok: kmb.textContent.includes('Rp'), text: kmb.textContent };
      })()`);
      interactions.push({ name: 'Perhitungan kembalian tunai Admin', ok: !!calcRes.ok, detail: calcRes });
    }

    const report = {
      baseUrl,
      screenshotsCount: screenshots.length,
      screenshots,
      jsErrors,
      consoleErrors,
      httpErrors,
      phpErrors,
      brokenImages,
      overflows,
      interactions,
    };
    console.log(JSON.stringify(report, null, 2));

    const hasFailures =
      jsErrors.length > 0 ||
      consoleErrors.length > 0 ||
      httpErrors.length > 0 ||
      phpErrors.length > 0 ||
      brokenImages.length > 0 ||
      overflows.length > 0 ||
      interactions.some((i) => !i.ok);
    process.exitCode = hasFailures ? 1 : 0;
  } finally {
    if (ws) {
      try { ws.close(); } catch {}
    }
    try { browser.kill(); } catch {}
    await pause(300);
    await fs.rm(profile, { recursive: true, force: true }).catch(() => {});
  }
}

main().catch((err) => {
  console.error('Pengujian peramban terhenti:', err);
  process.exit(2);
});
