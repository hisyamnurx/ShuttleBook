(function () {
  'use strict';

  function formatRupiah(num) {
    const n = Math.round(Number(num) || 0);
    return 'Rp' + n.toLocaleString('id-ID');
  }

  // Pencarian cepat kode produk (FR-10 dan Tugas 9 PS-01 sampai PS-10)
  function initPosQuickForm() {
    const txtKode = document.getElementById('txtKode');
    const numQty = document.getElementById('numQty');
    const lblHarga = document.getElementById('lblHarga');
    const lblSubtotal = document.getElementById('lblSubtotal');
    const lblNama = document.getElementById('lblProdukNama');
    const form = document.getElementById('sb-pos-quick-form');
    if (!txtKode || !numQty) return;

    let currentPrice = 0;

    function updatePreview() {
      const qtyStr = numQty.value.trim();
      const qty = /^\d+$/.test(qtyStr) ? parseInt(qtyStr, 10) : 0;
      if (lblHarga) lblHarga.textContent = currentPrice > 0 ? formatRupiah(currentPrice) : '-';
      if (lblSubtotal) lblSubtotal.textContent = (currentPrice > 0 && qty > 0) ? formatRupiah(currentPrice * qty) : '-';
    }

    async function lookupCode() {
      const kode = txtKode.value.trim();
      if (!kode) {
        currentPrice = 0;
        if (lblNama) lblNama.textContent = '';
        updatePreview();
        return;
      }
      try {
        const res = await fetch('/api/produk/lookup?kode=' + encodeURIComponent(kode));
        const data = await res.json();
        if (data.found) {
          currentPrice = Number(data.product.harga) || 0;
          if (lblNama) lblNama.textContent = window.sbDisplayText(`${data.product.nama} (Stok: ${data.product.stok} ${data.product.satuan})`);
        } else {
          currentPrice = 0;
          if (lblNama) lblNama.textContent = 'Produk tidak tersedia';
        }
      } catch (_) {
        currentPrice = 0;
      }
      updatePreview();
    }

    let timer = null;
    txtKode.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(lookupCode, 180);
    });
    numQty.addEventListener('input', updatePreview);

    document.querySelectorAll('[data-pick-kode]').forEach((btn) => {
      btn.addEventListener('click', () => {
        txtKode.value = btn.getAttribute('data-pick-kode') || '';
        lookupCode();
        numQty.focus();
      });
    });

    if (form) {
      form.addEventListener('submit', (e) => {
        const kode = txtKode.value.trim();
        const qStr = numQty.value.trim();
        if (!kode) {
          e.preventDefault();
          window.sbToast('error', 'Masukkan kode produk terlebih dahulu.');
          txtKode.focus();
          return;
        }
        if (!qStr || !/^\d+$/.test(qStr) || parseInt(qStr, 10) < 1) {
          e.preventDefault();
          window.sbToast('error', 'Jumlah item harus berupa bilangan bulat positif minimal 1.');
          numQty.focus();
        }
      });
    }
  }

  // Pemilihan kartu metode pembayaran
  function initCheckoutMethods() {
    const options = document.querySelectorAll('[data-method-card]');
    const channelBox = document.querySelector('[data-digital-channel-box]');
    if (!options.length) return;

    function syncCards() {
      let activeChannel = 'digital';
      options.forEach((opt) => {
        const radio = opt.querySelector('input[type="radio"]');
        const checked = !!(radio && radio.checked);
        opt.classList.toggle('is-selected', checked);
        if (checked && radio) activeChannel = radio.value;
      });
      if (channelBox) {
        channelBox.hidden = activeChannel !== 'digital';
      }
    }

    options.forEach((opt) => {
      const triggerEl = opt.querySelector('[data-pay-option-head]') || opt;
      triggerEl.addEventListener('click', () => {
        const radio = opt.querySelector('input[type="radio"]');
        if (radio) radio.checked = true;
        syncCards();
      });
    });

    syncCards();
  }

  // Perhitungan kembalian di kasir Admin (FR-12 dan Tugas 9 BY-01 sampai BY-06)
  function initCashCalculator() {
    const txtBayar = document.getElementById('txtBayar');
    const lblTotal = document.getElementById('lblTotal');
    const lblKembali = document.getElementById('lblKembali');
    const hintEl = document.getElementById('cashStatusHint');
    if (!txtBayar || !lblTotal || !lblKembali) return;

    const totalDue = Number(lblTotal.getAttribute('data-amount') || 0);

    function parseLooseClientMoney(raw) {
      const clean = String(raw || '').replace(/[^\d.,-]/g, '').trim();
      if (!clean || clean.includes(',,') || clean.includes('..')) return NaN;
      if (/^\d{1,3}(\.\d{3})+$/.test(clean)) return Number(clean.replace(/\./g, ''));
      if (/^\d+$/.test(clean)) return Number(clean);
      return NaN;
    }

    function updateChange() {
      const val = parseLooseClientMoney(txtBayar.value);
      if (isNaN(val)) {
        lblKembali.textContent = 'Rp0';
        if (hintEl) {
          hintEl.textContent = txtBayar.value.trim() ? 'Periksa format nominal uang diterima.' : 'Masukkan nominal uang diterima.';
          hintEl.style.color = '#647572';
        }
        return;
      }
      if (val < totalDue) {
        const diff = totalDue - val;
        lblKembali.textContent = 'Kurang ' + formatRupiah(diff);
        lblKembali.style.color = '#9A4134';
        if (hintEl) {
          hintEl.textContent = 'Kekurangan pembayaran ' + formatRupiah(diff);
          hintEl.style.color = '#9A4134';
        }
      } else {
        const change = val - totalDue;
        lblKembali.textContent = formatRupiah(change);
        lblKembali.style.color = '#063C39';
        if (hintEl) {
          hintEl.textContent = 'Uang mencukupi untuk pelunasan.';
          hintEl.style.color = '#006B63';
        }
      }
    }

    txtBayar.addEventListener('input', updateChange);
    document.querySelectorAll('[data-cash-preset]').forEach((chip) => {
      chip.addEventListener('click', () => {
        txtBayar.value = chip.getAttribute('data-cash-preset') || '';
        updateChange();
      });
    });
    updateChange();
  }

  document.addEventListener('DOMContentLoaded', () => {
    initPosQuickForm();
    initCheckoutMethods();
    initCashCalculator();
  });
})();
