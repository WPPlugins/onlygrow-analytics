window.ogAnalyticsLines = (() => {
  const NS = 'http://www.w3.org/2000/svg';
  const PAD = { top: 12, right: 12, bottom: 24, left: 40 };

  function nice(max) {
    if (max <= 0) return 4;
    const p = Math.pow(10, Math.floor(Math.log10(max)));
    const n = [1, 2, 2.5, 5, 10].find(m => m * p >= max) || 10;
    return n * p;
  }
  const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  const STYLE = { stroke: 2, dot: 2.5, area: 0.1, smooth: false, grid: true };

  function path(pts, smooth) {
    if (!smooth || pts.length < 3) return pts.map((p, i) => (i ? 'L' : 'M') + p[0].toFixed(1) + ',' + p[1].toFixed(1)).join('');
    let d = 'M' + pts[0][0].toFixed(1) + ',' + pts[0][1].toFixed(1);
    for (let i = 0; i < pts.length - 1; i++) {
      const p0 = pts[i - 1] || pts[i], p1 = pts[i], p2 = pts[i + 1], p3 = pts[i + 2] || p2;
      const c1 = [p1[0] + (p2[0] - p0[0]) / 6, p1[1] + (p2[1] - p0[1]) / 6];
      const c2 = [p2[0] - (p3[0] - p1[0]) / 6, p2[1] - (p3[1] - p1[1]) / 6];
      d += 'C' + [c1, c2, p2].map(p => p[0].toFixed(1) + ',' + p[1].toFixed(1)).join(' ');
    }
    return d;
  }

  function create(el, cfg) {
    const height = cfg.height || 220;
    const st = { ...STYLE, ...(cfg.style || {}) };
    const fmt = cfg.format || (v => String(v));
    el.classList.add('oga-lines');
    el.innerHTML = '<svg class="oga-lines-svg" xmlns="' + NS + '"></svg><div class="oga-lines-tip" hidden></div>';
    const svg = el.firstChild;
    const tip = el.lastChild;
    let rows = [];
    let geo = null;
    const hidden = new Set(cfg.hidden || []);
    const shown = () => cfg.series.filter(s => !hidden.has(s.key));

    function draw() {
      const w = Math.max(200, el.clientWidth);
      const n = cfg.labels.length;
      svg.setAttribute('viewBox', `0 0 ${w} ${height}`);
      svg.setAttribute('width', w);
      svg.setAttribute('height', height);
      const iw = w - PAD.left - PAD.right;
      const ih = height - PAD.top - PAD.bottom;
      const max = nice(Math.max(0, ...rows.flatMap(r => shown().map(s => +(r && r[s.key]) || 0))));
      const x = i => PAD.left + (n <= 1 ? iw / 2 : (iw * i) / (n - 1));
      const y = v => PAD.top + ih - (ih * v) / max;
      let out = '';
      for (let k = 0; k <= 4; k++) {
        const v = (max * k) / 4;
        out += (st.grid || k === 0 ? `<line class="oga-lines-grid" x1="${PAD.left}" x2="${w - PAD.right}" y1="${y(v)}" y2="${y(v)}"/>` : '')
          + `<text class="oga-lines-y" x="${PAD.left - 6}" y="${y(v) + 4}" text-anchor="end">${esc(fmt(v))}</text>`;
      }
      const step = Math.max(1, Math.ceil(n / Math.max(1, Math.floor(iw / 34))));
      cfg.labels.forEach((l, i) => {
        if (i % step === 0) out += `<text class="oga-lines-x" x="${x(i)}" y="${height - 6}" text-anchor="middle">${esc(l)}</text>`;
      });
      shown().forEach((s, si) => {
        if (!rows.length) return;
        const pts = rows.map((r, i) => [x(i), y(+(r && r[s.key]) || 0)]);
        const line = path(pts, st.smooth);
        if (si === 0 && st.area > 0) {
          out += `<path class="oga-lines-area" style="fill:${s.color};opacity:${st.area}" d="${line}L${pts[pts.length - 1][0].toFixed(1)},${y(0)}L${pts[0][0].toFixed(1)},${y(0)}Z"/>`;
        }
        out += `<path class="oga-lines-line" style="stroke:${s.color};stroke-width:${st.stroke}" d="${line}"/>`;
        out += pts.map((p, i) => `<circle class="oga-lines-dot" data-s="${si}" data-i="${i}" style="fill:${s.color}" cx="${p[0].toFixed(1)}" cy="${p[1].toFixed(1)}" r="${st.dot}"/>`).join('');
      });
      out += `<line class="oga-lines-guide" x1="0" x2="0" y1="${PAD.top}" y2="${PAD.top + ih}" visibility="hidden"/>`;
      svg.innerHTML = out;
      geo = { x, n, iw, ih };
    }

    function hover(e) {
      if (!geo || !rows.length) return;
      const box = svg.getBoundingClientRect();
      const px = e.clientX - box.left;
      const i = Math.max(0, Math.min(geo.n - 1, Math.round(((px - PAD.left) / Math.max(1, geo.iw)) * (geo.n - 1))));
      const gx = geo.x(i);
      const guide = svg.querySelector('.oga-lines-guide');
      guide.setAttribute('x1', gx); guide.setAttribute('x2', gx); guide.setAttribute('visibility', 'visible');
      svg.querySelectorAll('.oga-lines-dot').forEach(d => d.setAttribute('r', +d.dataset.i === i ? Math.max(4.5, st.dot + 2) : st.dot));
      tip.innerHTML = `<p>${esc(cfg.title ? cfg.title(i) : cfg.labels[i])}</p>`
        + shown().map(s => `<span><i style="background:${s.color}"></i>${esc(s.label)}<b>${esc(fmt(+(rows[i] && rows[i][s.key]) || 0))}</b></span>`).join('');
      tip.hidden = false;
      const left = gx + 12 + tip.offsetWidth > box.width ? gx - 12 - tip.offsetWidth : gx + 12;
      tip.style.left = Math.max(0, left) + 'px';
      tip.style.top = PAD.top + 'px';
    }
    function leave() {
      tip.hidden = true;
      const guide = svg.querySelector('.oga-lines-guide');
      if (guide) guide.setAttribute('visibility', 'hidden');
      svg.querySelectorAll('.oga-lines-dot').forEach(d => d.setAttribute('r', st.dot));
    }
    svg.addEventListener('mousemove', hover);
    svg.addEventListener('mouseleave', leave);
    const ro = window.ResizeObserver ? new ResizeObserver(() => { if (el.isConnected) draw(); }) : null;
    if (ro) ro.observe(el);
    draw();

    return {
      setData(next) { rows = next || []; draw(); },
      setStyle(next) { Object.assign(st, next || {}); draw(); },
      toggle(key, on) {
        if (on === undefined ? hidden.has(key) : on) hidden.delete(key); else hidden.add(key);
        leave();
        draw();
        return !hidden.has(key);
      },
      destroy() { if (ro) ro.disconnect(); },
    };
  }

  return { create };
})();
