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
      courtSelect.addEventListener('change', () => {
        if (chosen.size) {
          const carry = document.createElement('input');
          carry.type = 'hidden';
          carry.name = 'pilihan';
          carry.value = [...chosen.keys()].join(',');
          filterForm.append(carry);
        }
        filterForm.submit();
      });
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

    if (!form || !slotInput) return;
    const chosen = new Map();
    const list = document.getElementById('pickedSlots');
    const buttons = [...document.querySelectorAll('[data-slot-select]')];
    const initialCourt = summaryCourt.textContent;
    function render() {
      const items = [...chosen.values()].sort((a,b) => a.timeLabel.localeCompare(b.timeLabel) || a.courtName.localeCompare(b.courtName));
      for (const btn of buttons) {
        const pressed = chosen.has(btn.dataset.slotId);
        btn.classList.toggle('is-selected', pressed);
        btn.setAttribute('aria-pressed', String(pressed));
        if (!btn.disabled && btn.closest('[data-view-panel="matrix"]')) btn.textContent = pressed ? 'Dipilih' : 'Pilih';
      }
      const courts = new Set(items.map(x => x.courtName));
      const minutes = items.reduce((total,x) => total + Number(x.minutes), 0);
      summaryCourt.textContent = courts.size > 1 ? courts.size + ' lapangan' : items[0]?.courtName || initialCourt;
      summaryTime.textContent = items.length > 1 ? items.length + ' slot dipilih' : items[0]?.timeLabel || 'Belum dipilih';
      summaryDuration.textContent = [minutes >= 60 && Math.floor(minutes / 60) + ' jam', minutes % 60 && minutes % 60 + ' menit'].filter(Boolean).join(' ') || '-';
      summaryPrice.textContent = formatRupiah(items.reduce((sum,x) => sum + Number(x.price), 0));
      submitBtn.disabled = !items.length;
      slotInput.value = items[0]?.slotId || '';
      if (items.length) form.elements.court_id.value = items[0].courtId;
      form.querySelectorAll('[name="extra_slots[]"]').forEach(el => el.remove());
      list.replaceChildren();
      items.forEach((item,i) => {
        if (i > 0) {
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'extra_slots[]';
          input.value = item.slotId;
          form.append(input);
        }
        const row = document.createElement('div');
        row.className = 'sb-picked';
        const name = document.createElement('div');
        name.style.flex = '1';
        name.textContent = item.courtName;
        const time = document.createElement('small');
        time.style.display = 'block';
        time.textContent = item.timeLabel;
        name.append(time);
        const price = document.createElement('strong');
        price.textContent = formatRupiah(item.price);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.setAttribute('aria-label', 'Lepas ' + item.courtName + ' ' + item.timeLabel);
        remove.textContent = '×';
        remove.addEventListener('click', () => { chosen.delete(item.slotId); render(); });
        row.append(name,price,remove);
        list.append(row);
      });
    }
    const url = new URL(location.href);
    for (const id of (url.searchParams.get('pilihan') || '').split(',')) {
      const match = buttons.find(btn => !btn.disabled && btn.dataset.slotId === id);
      if (match) chosen.set(id,match.dataset);
    }
    if (url.searchParams.has('pilihan')) {
      url.searchParams.delete('pilihan');
      history.replaceState(history.state, '', url);
    }
    for (const btn of buttons) {
      btn.addEventListener('click', () => {
        const id = btn.dataset.slotId;
        if (chosen.has(id)) chosen.delete(id);
        else chosen.set(id,btn.dataset);
        render();
      });
    }
    render();

    if (form) {
      form.addEventListener('submit', (e) => {
        if (!slotInput || !slotInput.value) {
          e.preventDefault();
          window.sbToast('warning', 'Pilih minimal satu slot jadwal yang tersedia sebelum booking.');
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
