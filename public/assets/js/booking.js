(function () {
  'use strict';

  function formatRupiah(amount) {
    const n = Math.round(Number(amount) || 0);
    return 'Rp' + n.toLocaleString('id-ID');
  }

  // Panel kalender interaktif
  function initCalendarPicker() {
    const wrap = document.querySelector('[data-sb-cal]');
    if (!wrap) return;

    const btn = wrap.querySelector('[data-cal-trigger]');
    const popover = wrap.querySelector('[data-cal-popover]');
    const grid = wrap.querySelector('[data-cal-grid]');
    const titleEl = wrap.querySelector('[data-cal-title]');
    const prevBtn = wrap.querySelector('[data-cal-prev]');
    const nextBtn = wrap.querySelector('[data-cal-next]');
    const dateInput = document.getElementById('dtTanggal');
    if (!btn || !popover || !grid || !dateInput) return;

    const todayStr = wrap.getAttribute('data-today') || new Date().toISOString().slice(0, 10);
    const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    let selectedStr = dateInput.value || todayStr;
    let viewDate = new Date(selectedStr + 'T00:00:00');
    if (isNaN(viewDate.getTime())) viewDate = new Date(todayStr + 'T00:00:00');

    function renderCal() {
      const year = viewDate.getFullYear();
      const month = viewDate.getMonth();
      if (titleEl) titleEl.textContent = months[month] + ' ' + year;

      const firstDay = new Date(year, month, 1);
      // Indeks dimulai dari Senin (0) hingga Minggu (6).
      const startOffset = (firstDay.getDay() + 6) % 7;
      const daysInMonth = new Date(year, month + 1, 0).getDate();

      grid.innerHTML = '';
      ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].forEach((wd) => {
        const d = document.createElement('div');
        d.className = 'sb-cal__wd';
        d.textContent = wd;
        grid.appendChild(d);
      });

      for (let i = 0; i < startOffset; i++) {
        grid.appendChild(document.createElement('div'));
      }

      for (let day = 1; day <= daysInMonth; day++) {
        const mm = String(month + 1).padStart(2, '0');
        const dd = String(day).padStart(2, '0');
        const dStr = `${year}-${mm}-${dd}`;
        const cell = document.createElement('button');
        cell.type = 'button';
        cell.className = 'sb-cal__day';
        cell.textContent = String(day);
        if (dStr === todayStr) cell.classList.add('is-today');
        if (dStr === selectedStr) cell.classList.add('is-selected');
        if (dStr < todayStr) cell.disabled = true;

        cell.addEventListener('click', () => {
          selectedStr = dStr;
          dateInput.value = dStr;
          popover.classList.remove('is-open');
          dateInput.dispatchEvent(new Event('change', { bubbles: true }));
        });
        grid.appendChild(cell);
      }
    }

    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      renderCal();
      const willOpen = !popover.classList.contains('is-open');
      popover.classList.toggle('is-open', willOpen);
      if (willOpen) {
        popover.style.left = '0';
        popover.style.right = 'auto';
        const r = popover.getBoundingClientRect();
        if (r.right > window.innerWidth - 12) {
          popover.style.left = 'auto';
          popover.style.right = '0';
          const r2 = popover.getBoundingClientRect();
          if (r2.left < 12) {
            const wr = wrap.getBoundingClientRect();
            popover.style.right = 'auto';
            popover.style.left = Math.max(-wr.left + 12, -(r2.width - wr.width)) + 'px';
          }
        }
      }
    });

    if (prevBtn) {
      prevBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        viewDate = new Date(viewDate.getFullYear(), viewDate.getMonth() - 1, 1);
        renderCal();
      });
    }
    if (nextBtn) {
      nextBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        viewDate = new Date(viewDate.getFullYear(), viewDate.getMonth() + 1, 1);
        renderCal();
      });
    }

    document.addEventListener('click', (e) => {
      if (!wrap.contains(e.target)) popover.classList.remove('is-open');
    });
  }

  // Pemilihan jadwal dan ringkasan reservasi
  function initBookingSelection() {
    const form = document.getElementById('sb-booking-form');
    const slotInput = document.getElementById('selectedScheduleId');
    const summaryCourt = document.getElementById('summaryCourt');
    const summaryDate = document.getElementById('summaryDate');
    const summaryTime = document.getElementById('summaryTime');
    const summaryDuration = document.getElementById('summaryDuration');
    const summaryPrice = document.getElementById('summaryPrice');
    const submitBtn = document.getElementById('btnBooking');
    const filterForm = document.getElementById('sb-schedule-filter');
    const dateInput = document.getElementById('dtTanggal');
    const courtSelect = document.getElementById('cmbLapangan');

    if (dateInput && filterForm) {
      dateInput.addEventListener('change', () => filterForm.submit());
    }
    if (courtSelect && filterForm) {
      courtSelect.addEventListener('change', () => filterForm.submit());
    }

    document.querySelectorAll('[data-date-quick]').forEach((chip) => {
      chip.addEventListener('click', () => {
        if (!dateInput || !filterForm) return;
        dateInput.value = chip.getAttribute('data-date-quick');
        filterForm.submit();
      });
    });

    // Beralih antara kartu slot dan matriks ketersediaan.
    document.querySelectorAll('[data-view-mode]').forEach((tab) => {
      tab.addEventListener('click', () => {
        const mode = tab.getAttribute('data-view-mode');
        document.querySelectorAll('[data-view-mode]').forEach((t) => {
          t.classList.toggle('sb-btn--primary', t === tab);
          t.classList.toggle('sb-btn--outline', t !== tab);
        });
        document.querySelectorAll('[data-view-panel]').forEach((p) => {
          p.style.display = p.getAttribute('data-view-panel') === mode ? 'block' : 'none';
        });
      });
    });

    document.addEventListener('click', (e) => {
      const pill = e.target.closest('[data-slot-select]');
      if (!pill || pill.disabled) return;

      const sid = pill.getAttribute('data-slot-id');
      document.querySelectorAll('[data-slot-select]').forEach((el) => {
        el.classList.toggle('is-selected', el.getAttribute('data-slot-id') === sid);
      });

      if (slotInput) slotInput.value = sid;
      if (summaryCourt) summaryCourt.textContent = pill.getAttribute('data-court-name') || '-';
      if (summaryDate) summaryDate.textContent = pill.getAttribute('data-date-label') || '-';
      if (summaryTime) summaryTime.textContent = pill.getAttribute('data-time-label') || '-';
      if (summaryDuration) summaryDuration.textContent = pill.getAttribute('data-duration-label') || '1 jam';
      if (summaryPrice) summaryPrice.textContent = formatRupiah(pill.getAttribute('data-price') || 0);
      if (submitBtn) submitBtn.disabled = false;
    });

    if (form) {
      form.addEventListener('submit', (e) => {
        if (!slotInput || !slotInput.value) {
          e.preventDefault();
          window.sbToast('warning', 'Pilih salah satu slot jadwal yang tersedia sebelum booking.');
        }
      });
    }
  }

  // Hitung mundur masa penahanan slot
  function initCountdowns() {
    const els = document.querySelectorAll('[data-countdown]');
    if (!els.length) return;

    function tick() {
      const now = Date.now();
      els.forEach((el) => {
        const targetIso = el.getAttribute('data-countdown');
        const target = Date.parse(targetIso);
        if (isNaN(target)) return;
        const diffSec = Math.max(0, Math.floor((target - now) / 1000));
        if (diffSec <= 0) {
          el.textContent = 'Kedaluwarsa';
          return;
        }
        const m = String(Math.floor(diffSec / 60)).padStart(2, '0');
        const s = String(diffSec % 60).padStart(2, '0');
        el.textContent = `${m}:${s}`;
      });
    }
    tick();
    setInterval(tick, 1000);
  }

  document.addEventListener('DOMContentLoaded', () => {
    initCalendarPicker();
    initBookingSelection();
    initCountdowns();
  });
})();
