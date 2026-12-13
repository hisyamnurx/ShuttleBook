(function () {
  'use strict';

  window.sbDisplayText = (text) => String(text).replace(/[\u2010-\u2015\u2212\u2e3a\u2e3b\ufe58\ufe63\uff0d]/g, '-');

  // Pemberitahuan singkat
  const toastStack = () => document.getElementById('sb-toast-stack');

  function makeToastIconSvg(type) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('width', '16');
    svg.setAttribute('height', '16');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2.2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    if (type === 'success') {
      svg.innerHTML = '<polyline points="20 6 9 17 4 12"/>';
    } else if (type === 'error') {
      svg.innerHTML = '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>';
    } else if (type === 'warning') {
      svg.innerHTML = '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>';
    } else {
      svg.innerHTML = '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>';
    }
    return svg;
  }

  window.sbToast = function (type, message) {
    const stack = toastStack();
    if (!stack || !message) return;
    const kind = type || 'info';
    const item = document.createElement('div');
    item.className = 'sb-toast sb-toast--' + kind;
    item.setAttribute('role', 'status');

    const iconWrap = document.createElement('span');
    iconWrap.className = 'sb-toast__icon';
    iconWrap.appendChild(makeToastIconSvg(kind));

    const textSpan = document.createElement('span');
    textSpan.className = 'sb-toast__msg';
    textSpan.textContent = window.sbDisplayText(message);

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'sb-toast__close';
    btn.setAttribute('aria-label', 'Tutup notifikasi');
    const closeSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    closeSvg.setAttribute('width', '15');
    closeSvg.setAttribute('height', '15');
    closeSvg.setAttribute('viewBox', '0 0 24 24');
    closeSvg.setAttribute('fill', 'none');
    closeSvg.setAttribute('stroke', 'currentColor');
    closeSvg.setAttribute('stroke-width', '2.2');
    closeSvg.setAttribute('stroke-linecap', 'round');
    closeSvg.setAttribute('aria-hidden', 'true');
    closeSvg.innerHTML = '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>';
    btn.appendChild(closeSvg);
    btn.addEventListener('click', () => item.remove());

    item.appendChild(iconWrap);
    item.appendChild(textSpan);
    item.appendChild(btn);
    stack.appendChild(item);

    setTimeout(() => {
      if (item.parentNode) item.remove();
    }, 4800);
  };

  // Kotak dialog
  function openModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    const firstInput = modal.querySelector('input:not([type="hidden"]), .sb-select__trigger, select:not(.sb-select__native-hidden), textarea, button:not([data-modal-close])');
    if (firstInput) setTimeout(() => firstInput.focus(), 40);
  }

  function closeModal(modal) {
    if (!modal) return;
    closeAllSelectMenus();
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
  }

  document.addEventListener('click', (e) => {
    const openBtn = e.target.closest('[data-modal-open]');
    if (openBtn) {
      e.preventDefault();
      openModal(openBtn.getAttribute('data-modal-open'));
      return;
    }
    const closeBtn = e.target.closest('[data-modal-close]');
    if (closeBtn) {
      closeModal(closeBtn.closest('.sb-modal'));
      return;
    }
    if (e.target.classList && e.target.classList.contains('sb-modal__backdrop')) {
      closeModal(e.target.closest('.sb-modal'));
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      document.querySelectorAll('.sb-modal.is-open').forEach(closeModal);
      closeAllSelectMenus();
      closeMobileNavs();
    }
  });

  // Panel samping pada ponsel
  function closeMobileNavs() {
    const pubDrawer = document.getElementById('sb-mobile-drawer');
    if (pubDrawer) pubDrawer.classList.remove('is-open');
    const adminSide = document.getElementById('sb-admin-sidebar');
    if (adminSide) adminSide.classList.remove('is-open');
    const adminBack = document.getElementById('sb-admin-backdrop');
    if (adminBack) adminBack.classList.remove('is-open');
  }

  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-mobile-nav-open]')) {
      const d = document.getElementById('sb-mobile-drawer');
      if (d) d.classList.add('is-open');
    }
    if (e.target.closest('[data-mobile-nav-close]')) {
      closeMobileNavs();
    }
    if (e.target.closest('[data-admin-nav-open]')) {
      const s = document.getElementById('sb-admin-sidebar');
      const b = document.getElementById('sb-admin-backdrop');
      if (s) s.classList.toggle('is-open');
      if (b) b.classList.toggle('is-open');
    }
    if (e.target.closest('[data-admin-nav-close]')) {
      closeMobileNavs();
    }
  });

  // Tombol untuk menampilkan atau menyembunyikan kata sandi
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-toggle-password]');
    if (!btn) return;
    const targetId = btn.getAttribute('data-toggle-password');
    const input = document.getElementById(targetId);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', String(show));
    btn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    const eyeOpen = btn.querySelector('[data-eye="open"]');
    const eyeOff = btn.querySelector('[data-eye="off"]');
    if (eyeOpen && eyeOff) {
      eyeOpen.style.display = show ? 'none' : 'block';
      eyeOff.style.display = show ? 'block' : 'none';
    }
  });

  // Daftar pilihan yang menyesuaikan posisi dengan ruang layar
  let openSelectEntry = null;

  function closeAllSelectMenus() {
    if (!openSelectEntry) return;
    openSelectEntry.menu.classList.remove('is-open');
    openSelectEntry.trigger.setAttribute('aria-expanded', 'false');
    openSelectEntry = null;
  }

  function positionSelectMenu(trigger, menu) {
    const rect = trigger.getBoundingClientRect();
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const isSm = !!trigger.closest('.sb-select--sm');
    const menuWidth = Math.max(rect.width, isSm ? 132 : 200);
    const maxW = vw - 24;
    const finalW = Math.min(menuWidth, maxW);
    let left = rect.left;
    if (left + finalW > vw - 12) {
      left = Math.max(12, vw - finalW - 12);
    }

    menu.style.width = finalW + 'px';
    menu.style.left = left + 'px';
    menu.classList.add('is-open');

    const maxMenuH = 320;
    const menuHeight = Math.min(maxMenuH, menu.scrollHeight || 220);
    const spaceBelow = vh - rect.bottom - 12;
    const spaceAbove = rect.top - 12;

    if (spaceBelow < menuHeight && spaceAbove > spaceBelow) {
      menu.style.top = 'auto';
      menu.style.bottom = (vh - rect.top + 6) + 'px';
      menu.style.maxHeight = Math.min(maxMenuH, spaceAbove) + 'px';
    } else {
      menu.style.bottom = 'auto';
      menu.style.top = (rect.bottom + 6) + 'px';
      menu.style.maxHeight = Math.min(maxMenuH, Math.max(140, spaceBelow)) + 'px';
    }
  }

  window.sbInitSelects = function (root) {
    const scope = root || document;
    scope.querySelectorAll('select[data-sb-select]').forEach((selectEl) => {
      if (selectEl.dataset.sbEnhanced === '1') return;
      selectEl.dataset.sbEnhanced = '1';

      const wrapper = document.createElement('div');
      const isCompact = selectEl.getAttribute('data-sb-size') === 'sm';
      wrapper.className = 'sb-select' + (isCompact ? ' sb-select--sm' : '');
      if (selectEl.style.width) {
        wrapper.style.width = selectEl.style.width;
        selectEl.style.width = '';
      }
      selectEl.parentNode.insertBefore(wrapper, selectEl);
      wrapper.appendChild(selectEl);
      selectEl.classList.add('sb-select__native-hidden');
      selectEl.tabIndex = -1;

      const trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'sb-select__trigger';
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');
      if (selectEl.id) {
        trigger.setAttribute('data-for-select', selectEl.id);
        const lbl = document.querySelector('label[for="' + selectEl.id + '"]');
        if (lbl) {
          lbl.addEventListener('click', (ev) => {
            ev.preventDefault();
            trigger.focus();
          });
        }
      }
      selectEl.addEventListener('focus', () => trigger.focus());

      const labelSpan = document.createElement('span');
      labelSpan.className = 'sb-select__label';
      const chev = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      chev.setAttribute('viewBox', '0 0 24 24');
      chev.setAttribute('fill', 'none');
      chev.setAttribute('stroke', 'currentColor');
      chev.setAttribute('stroke-width', '2');
      chev.setAttribute('class', 'sb-select__chevron');
      chev.innerHTML = '<path d="m6 9 6 6 6-6"/>';

      trigger.appendChild(labelSpan);
      trigger.appendChild(chev);
      wrapper.appendChild(trigger);

      const menu = document.createElement('div');
      menu.className = 'sb-select__menu';
      menu.setAttribute('role', 'listbox');
      if (selectEl.id) menu.setAttribute('data-menu-for', selectEl.id);
      document.body.appendChild(menu);

      let listBox = null;
      let focusedIdx = -1;

      function getVisibleOptions() {
        return Array.from(selectEl.options).filter((opt) => !opt.hidden && !(opt.parentElement && opt.parentElement.tagName === 'OPTGROUP' && opt.parentElement.hidden));
      }

      function makeCheckSvg() {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('width', '15');
        svg.setAttribute('height', '15');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2.5');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('class', 'sb-select__option-check');
        svg.setAttribute('aria-hidden', 'true');
        svg.innerHTML = '<polyline points="20 6 9 17 4 12"/>';
        return svg;
      }

      function renderOptionsList(filterText) {
        if (!listBox) return;
        listBox.innerHTML = '';
        focusedIdx = -1;

        const q = (filterText || '').toLowerCase().trim();
        const opts = getVisibleOptions();
        let lastGroupEl = null;
        let renderedCount = 0;

        opts.forEach((opt) => {
          const text = opt.textContent || '';
          if (q && !text.toLowerCase().includes(q)) return;

          const parentGroup = opt.parentElement && opt.parentElement.tagName === 'OPTGROUP' ? opt.parentElement : null;
          if (parentGroup && parentGroup !== lastGroupEl) {
            const grpLabel = document.createElement('div');
            grpLabel.className = 'sb-select__group-label';
            grpLabel.textContent = parentGroup.getAttribute('label') || '';
            listBox.appendChild(grpLabel);
            lastGroupEl = parentGroup;
          }

          const isSel = opt === selectEl.options[selectEl.selectedIndex];
          const item = document.createElement('button');
          item.type = 'button';
          item.className = 'sb-select__option' + (isSel ? ' is-selected' : '');
          item.setAttribute('role', 'option');
          item.setAttribute('aria-selected', String(isSel));
          item.disabled = opt.disabled;

          const txtSpan = document.createElement('span');
          txtSpan.className = 'sb-select__option-text';
          txtSpan.textContent = text;
          item.appendChild(txtSpan);
          if (isSel) {
            item.appendChild(makeCheckSvg());
          }

          item.addEventListener('click', (ev) => {
            ev.stopPropagation();
            if (opt.disabled) return;
            Array.from(selectEl.options).forEach((o) => { o.selected = (o === opt); });
            syncTriggerLabel();
            closeAllSelectMenus();
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            trigger.focus();
          });
          listBox.appendChild(item);
          renderedCount++;
        });

        if (renderedCount === 0) {
          const empty = document.createElement('div');
          empty.className = 'sb-select__empty';
          empty.textContent = 'Pilihan tidak ditemukan.';
          listBox.appendChild(empty);
        }
      }

      function buildMenuShell() {
        menu.innerHTML = '';
        const visibleOpts = getVisibleOptions();
        let searchInput = null;

        if (visibleOpts.length >= 8) {
          const searchWrap = document.createElement('div');
          searchWrap.className = 'sb-select__search-wrap';
          searchInput = document.createElement('input');
          searchInput.type = 'text';
          searchInput.className = 'sb-select__search';
          searchInput.placeholder = 'Cari pilihan...';
          searchInput.setAttribute('aria-label', 'Cari pilihan');
          searchInput.addEventListener('input', () => renderOptionsList(searchInput.value));
          searchInput.addEventListener('click', (ev) => ev.stopPropagation());
          searchInput.addEventListener('keydown', handleMenuKeydown);
          searchWrap.appendChild(searchInput);
          menu.appendChild(searchWrap);
        }

        listBox = document.createElement('div');
        listBox.className = 'sb-select__list';
        listBox.addEventListener('keydown', handleMenuKeydown);
        menu.appendChild(listBox);

        renderOptionsList('');
        if (searchInput) {
          setTimeout(() => { if (openSelectEntry && openSelectEntry.menu === menu) searchInput.focus(); }, 15);
        }
      }

      function handleMenuKeydown(ev) {
        if (!listBox) return;
        const buttons = Array.from(listBox.querySelectorAll('.sb-select__option:not(:disabled)'));
        if (!buttons.length) return;
        if (ev.key === 'ArrowDown') {
          ev.preventDefault();
          focusedIdx = (focusedIdx + 1) % buttons.length;
          buttons.forEach((b, idx) => b.classList.toggle('is-focused', idx === focusedIdx));
          buttons[focusedIdx].scrollIntoView({ block: 'nearest' });
        } else if (ev.key === 'ArrowUp') {
          ev.preventDefault();
          focusedIdx = (focusedIdx - 1 + buttons.length) % buttons.length;
          buttons.forEach((b, idx) => b.classList.toggle('is-focused', idx === focusedIdx));
          buttons[focusedIdx].scrollIntoView({ block: 'nearest' });
        } else if (ev.key === 'Enter' && focusedIdx >= 0 && buttons[focusedIdx]) {
          ev.preventDefault();
          buttons[focusedIdx].click();
        }
      }

      function syncTriggerLabel() {
        const selected = selectEl.options[selectEl.selectedIndex];
        labelSpan.textContent = selected ? selected.textContent : 'Pilih...';
        trigger.disabled = selectEl.disabled;
      }

      // Saring pilihan berdasarkan kelompok, misalnya Jenis Item -> Pilih Item pada dialog stok.
      const controllerId = selectEl.getAttribute('data-filter-group-by');
      if (controllerId) {
        const controllerEl = document.getElementById(controllerId);
        const applyGroupFilter = () => {
          if (!controllerEl) return;
          const wanted = controllerEl.value;
          Array.from(selectEl.querySelectorAll('optgroup[data-group]')).forEach((grp) => {
            const matches = grp.getAttribute('data-group') === wanted;
            grp.hidden = !matches;
            grp.disabled = !matches;
            Array.from(grp.querySelectorAll('option')).forEach((o) => {
              o.hidden = !matches;
              o.disabled = !matches;
            });
          });
          const curOpt = selectEl.options[selectEl.selectedIndex];
          if (!curOpt || curOpt.disabled || curOpt.hidden) {
            const firstMatch = getVisibleOptions()[0];
            if (firstMatch) {
              Array.from(selectEl.options).forEach((o) => { o.selected = (o === firstMatch); });
            }
          }
          syncTriggerLabel();
        };
        if (controllerEl) {
          controllerEl.addEventListener('change', applyGroupFilter);
          applyGroupFilter();
        }
      }

      syncTriggerLabel();

      selectEl.addEventListener('change', syncTriggerLabel);

      trigger.addEventListener('keydown', (ev) => {
        if (ev.key === 'ArrowDown' || ev.key === 'Enter' || ev.key === ' ') {
          ev.preventDefault();
          trigger.click();
        }
      });

      trigger.addEventListener('click', (ev) => {
        ev.preventDefault();
        ev.stopPropagation();
        if (selectEl.disabled) return;
        const alreadyOpen = openSelectEntry && openSelectEntry.menu === menu;
        closeAllSelectMenus();
        if (!alreadyOpen) {
          buildMenuShell();
          positionSelectMenu(trigger, menu);
          trigger.setAttribute('aria-expanded', 'true');
          openSelectEntry = { trigger, menu };
        }
      });
    });
  };

  document.addEventListener('click', (e) => {
    if (openSelectEntry && !openSelectEntry.menu.contains(e.target) && !openSelectEntry.trigger.contains(e.target)) {
      closeAllSelectMenus();
    }
  });
  window.addEventListener('scroll', (e) => {
    if (!openSelectEntry) return;
    if (e.target === openSelectEntry.menu || openSelectEntry.menu.contains(e.target)) return;
    closeAllSelectMenus();
  }, true);
  window.addEventListener('resize', closeAllSelectMenus);

  // Pemilihan bintang untuk penilaian (FR-16)
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-star-val]');
    if (!btn) return;
    const picker = btn.closest('[data-star-picker]');
    if (!picker) return;
    const val = parseInt(btn.getAttribute('data-star-val'), 10);
    const input = picker.querySelector('input[type="hidden"]');
    if (input) input.value = String(val);
    picker.querySelectorAll('[data-star-val]').forEach((b) => {
      const bv = parseInt(b.getAttribute('data-star-val'), 10);
      b.classList.toggle('is-active', bv <= val);
    });
  });

  // Pembagian halaman tabel dan daftar di peramban
  function makeChevronSvg(dir) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('width', '15');
    svg.setAttribute('height', '15');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2.2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.innerHTML = dir === 'prev' ? '<path d="m15 18-6-6 6-6"/>' : '<path d="m9 18 6-6-6-6"/>';
    return svg;
  }

  function buildPageNumbers(cur, total) {
    if (total <= 4) {
      return Array.from({ length: total }, (_, i) => i + 1);
    }
    if (cur === 1) return [1, 2, '...', total];
    if (cur === 2) return [1, 2, 3, '...', total];
    if (cur === total) return [1, '...', total - 1, total];
    if (cur === total - 1) return [1, '...', total - 2, total - 1, total];
    return [1, '...', cur, '...', total];
  }

  function attachPaginator(anchorEl, items, perPage, scrollTarget) {
    if (!anchorEl || items.length <= perPage) return;
    const total = items.length;
    const totalPages = Math.ceil(total / perPage);
    let current = 1;

    const bar = document.createElement('div');
    bar.className = 'sb-pagination';
    bar.setAttribute('role', 'navigation');
    bar.setAttribute('aria-label', 'Navigasi halaman data');

    const info = document.createElement('div');
    info.className = 'sb-pagination__info';
    const nav = document.createElement('div');
    nav.className = 'sb-pagination__nav';

    bar.appendChild(info);
    bar.appendChild(nav);
    anchorEl.parentNode.insertBefore(bar, anchorEl.nextSibling);

    function renderPage(nextPage, shouldScroll) {
      current = Math.min(totalPages, Math.max(1, nextPage));
      const startIdx = (current - 1) * perPage;
      const endIdx = Math.min(total, startIdx + perPage);

      items.forEach((el, idx) => {
        el.style.display = idx >= startIdx && idx < endIdx ? '' : 'none';
      });

      info.textContent = `Menampilkan ${startIdx + 1}-${endIdx} dari ${total} data`;
      nav.innerHTML = '';

      const prevBtn = document.createElement('button');
      prevBtn.type = 'button';
      prevBtn.className = 'sb-pagination__btn';
      prevBtn.setAttribute('aria-label', 'Halaman sebelumnya');
      prevBtn.disabled = current === 1;
      prevBtn.appendChild(makeChevronSvg('prev'));
      prevBtn.addEventListener('click', () => renderPage(current - 1, true));
      nav.appendChild(prevBtn);

      buildPageNumbers(current, totalPages).forEach((entry) => {
        if (entry === '...') {
          const dots = document.createElement('span');
          dots.className = 'sb-pagination__ellipsis';
          dots.textContent = '...';
          nav.appendChild(dots);
          return;
        }
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'sb-pagination__btn' + (entry === current ? ' is-active' : '');
        btn.textContent = String(entry);
        btn.setAttribute('aria-label', `Halaman ${entry}`);
        if (entry === current) btn.setAttribute('aria-current', 'page');
        btn.addEventListener('click', () => renderPage(entry, true));
        nav.appendChild(btn);
      });

      const nextBtn = document.createElement('button');
      nextBtn.type = 'button';
      nextBtn.className = 'sb-pagination__btn';
      nextBtn.setAttribute('aria-label', 'Halaman berikutnya');
      nextBtn.disabled = current === totalPages;
      nextBtn.appendChild(makeChevronSvg('next'));
      nextBtn.addEventListener('click', () => renderPage(current + 1, true));
      nav.appendChild(nextBtn);

      if (shouldScroll && scrollTarget) {
        const rect = scrollTarget.getBoundingClientRect();
        if (rect.top < 80) {
          scrollTarget.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }
    }

    renderPage(1, false);
  }

  window.sbInitPagination = function (root) {
    const scope = root || document;
    scope.querySelectorAll('table[data-sb-paginate]').forEach((tbl) => {
      if (tbl.dataset.sbPaginated === '1') return;
      const perPage = Math.max(1, parseInt(tbl.getAttribute('data-sb-paginate') || '10', 10) || 10);
      const tbody = tbl.tBodies && tbl.tBodies[0];
      if (!tbody) return;
      const rows = Array.from(tbody.rows).filter((tr) => !tr.querySelector('td[colspan]'));
      tbl.dataset.sbPaginated = '1';
      const wrap = tbl.closest('.sb-table-wrap') || tbl;
      attachPaginator(wrap, rows, perPage, wrap);
    });

    scope.querySelectorAll('[data-sb-paginate-list]').forEach((listEl) => {
      if (listEl.dataset.sbPaginated === '1') return;
      const perPage = Math.max(1, parseInt(listEl.getAttribute('data-sb-paginate-list') || '8', 10) || 8);
      const children = Array.from(listEl.children);
      listEl.dataset.sbPaginated = '1';
      attachPaginator(listEl, children, perPage, listEl);
    });
  };

  // Inisialisasi setelah struktur halaman siap
  document.addEventListener('DOMContentLoaded', () => {
    window.sbInitSelects(document);
    window.sbInitPagination(document);
    const flashEl = document.getElementById('sb-flash-json');
    if (flashEl) {
      try {
        const items = JSON.parse(flashEl.textContent || '[]');
        items.forEach((it) => window.sbToast(it.type, it.message));
      } catch (_) {}
    }
  });
})();
