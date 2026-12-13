(function () {
  'use strict';

  function formatRupiah(n) {
    return 'Rp' + Math.round(Number(n) || 0).toLocaleString('id-ID');
  }

  function renderBarChart(container) {
    const raw = container.getAttribute('data-series');
    if (!raw) return;
    let series;
    try { series = JSON.parse(raw); } catch (_) { return; }
    if (!Array.isArray(series) || !series.length) return;

    const maxVal = Math.max(100000, ...series.map((d) => Number(d.total) || 0));
    let maxIdx = 0;
    series.forEach((d, idx) => {
      if ((Number(d.total) || 0) > (Number(series[maxIdx].total) || 0)) maxIdx = idx;
    });

    const width = 620;
    const height = 220;
    const padL = 56;
    const padR = 16;
    const padT = 16;
    const padB = 34;
    const plotW = width - padL - padR;
    const plotH = height - padT - padB;
    const step = plotW / series.length;
    const barW = series.length <= 4 ? Math.min(26, step * 0.24) : Math.min(34, step * 0.48);

    const svgNS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.style.width = '100%';
    svg.style.height = 'auto';

    // Garis kisi
    for (let g = 0; g <= 3; g++) {
      const y = padT + (plotH * g) / 3;
      const line = document.createElementNS(svgNS, 'line');
      line.setAttribute('x1', String(padL));
      line.setAttribute('x2', String(width - padR));
      line.setAttribute('y1', String(y));
      line.setAttribute('y2', String(y));
      line.setAttribute('stroke', '#EAF0EE');
      line.setAttribute('stroke-width', '1');
      svg.appendChild(line);

      const labelVal = Math.round(maxVal * (1 - g / 3));
      const txt = document.createElementNS(svgNS, 'text');
      txt.setAttribute('x', String(padL - 8));
      txt.setAttribute('y', String(y + 4));
      txt.setAttribute('text-anchor', 'end');
      txt.setAttribute('font-size', '10.5');
      txt.setAttribute('fill', '#647572');
      txt.textContent = labelVal >= 1000000 ? 'Rp' + (labelVal / 1000000).toFixed(1) + 'jt' : (labelVal === 0 ? 'Rp0' : 'Rp' + Math.round(labelVal / 1000) + 'rb');
      svg.appendChild(txt);
    }

    const tooltip = document.createElement('div');
    tooltip.style.cssText = 'position:absolute;display:none;pointer-events:none;background:#101B1A;color:#fff;padding:6px 10px;border-radius:8px;font-size:12px;font-weight:600;box-shadow:0 6px 16px rgba(0,0,0,0.2);z-index:20;';
    container.style.position = 'relative';

    series.forEach((d, idx) => {
      const label = window.sbDisplayText(d.label);
      const val = Number(d.total) || 0;
      const barH = Math.max(val > 0 ? 8 : 3, (val / maxVal) * plotH);
      const x = padL + idx * step + (step - barW) / 2;
      const y = padT + plotH - barH;
      const isPeak = idx === maxIdx && val > 0;

      const rect = document.createElementNS(svgNS, 'rect');
      rect.setAttribute('x', String(x));
      rect.setAttribute('y', String(y));
      rect.setAttribute('width', String(barW));
      rect.setAttribute('height', String(barH));
      rect.setAttribute('rx', '6');
      rect.setAttribute('fill', isPeak ? '#FFA407' : (val > 0 ? '#006B63' : '#DDE7E4'));
      rect.style.cursor = 'pointer';
      rect.style.transition = 'opacity 150ms ease';

      rect.addEventListener('mouseenter', (ev) => {
        rect.style.opacity = '0.85';
        tooltip.textContent = `${label} (${d.date}): ${formatRupiah(val)}`;
        tooltip.style.display = 'block';
        tooltip.style.left = Math.min(container.clientWidth - 180, Math.max(8, (x / width) * container.clientWidth)) + 'px';
        tooltip.style.top = '4px';
      });
      rect.addEventListener('mouseleave', () => {
        rect.style.opacity = '1';
        tooltip.style.display = 'none';
      });
      svg.appendChild(rect);

      const xLbl = document.createElementNS(svgNS, 'text');
      xLbl.setAttribute('x', String(x + barW / 2));
      xLbl.setAttribute('y', String(height - 10));
      xLbl.setAttribute('text-anchor', 'middle');
      xLbl.setAttribute('font-size', '11');
      xLbl.setAttribute('fill', '#415452');
      xLbl.textContent = label;
      svg.appendChild(xLbl);
    });

    container.innerHTML = '';
    container.appendChild(svg);
    container.appendChild(tooltip);
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-sb-chart="bar"]').forEach(renderBarChart);
  });
})();
