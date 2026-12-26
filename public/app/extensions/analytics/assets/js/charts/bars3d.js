window.ogAnalyticsBars3d = (() => {
  const CONFIG = {
    style: '3d', depth: 4, angle: 70, barWidth: 0.87, layerX: 3, layerY: 2, wall: 15, height: 300,
    gapTablet: 1, gapMobile: 3, gloss: true, shaded: false, outline: false, zeroCaps: true, bands: false,
    weekend: false, weekendColor: '#ff3300', column: true, pulse: true, animate: true,
    inset: 10, centerGroup: true,
    labelFront: true,
    barGrow: 0,
  };
  const PLOT_LEFT = 46;
  const mix = (a, b, t) => '#' + [1, 3, 5].map(i => Math.round(parseInt(a.substr(i, 2), 16) * (1 - t) + parseInt(b.substr(i, 2), 16) * t)
    .toString(16).padStart(2, '0')).join('');

  function niceTicks(max, count) {
    if (max <= 0) return { step: 1, top: count };
    const raw = max / count, mag = 10 ** Math.floor(Math.log10(raw)), n = raw / mag;
    const step = Math.max(1, (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * mag);
    return { step, top: Math.max(step, Math.ceil(max / step) * step) };
  }
  const fmtAxis = v => v >= 1e6 ? +(v / 1e6).toFixed(1) + 'M' : v >= 1000 ? +(v / 1000).toFixed(1) + 'k' : String(v);

  function create(box, { series: input = [], locale = 'en', labels = {}, config = {}, overlays: ovsIn = {} } = {}) {
    const cfg = { ...CONFIG, ...config };
    const e = cfg.style === 'flat' ? { ...cfg, depth: 0, layerX: 0, layerY: 0, wall: 0, shaded: false } : cfg;
    const series = input.map(s => ({ ...s, light: mix(s.top, '#ffffff', .35), dark: mix(s.bottom, '#000000', .15) }))
      .sort((a, b) => b.z - a.z);
    const dateLocale = locale === 'es' ? 'es' : 'en-GB';
    const fmtFull = new Intl.NumberFormat(locale === 'es' ? 'es' : 'en-US');

    const cv = document.createElement('canvas'), ctx = cv.getContext('2d');
    box.classList.add('oga-bars3d'); box.appendChild(cv);
    const arrows = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    arrows.setAttribute('class', 'oga-bars3d-arrows'); box.appendChild(arrows);
    const tips = series.map(s => {
      const el = document.createElement('div'); el.className = 'oga-bars3d-tip'; el.hidden = true;
      el.innerHTML = '<i></i><span></span><b></b>';
      el.querySelector('i').style.background = s.top; el.querySelector('span').textContent = s.label;
      box.appendChild(el); return el;
    });

    const ovs = {};
    for (const [name, o] of Object.entries(ovsIn || {})) {
      ovs[name] = { width: 2, smooth: false, dots: true, area: false, axis: true, format: String, formatAxis: String, ticks: niceTicks, ...o };
    }
    let ov = null;
    const ovTip = Object.keys(ovs).length ? (() => {
      const el = document.createElement('div'); el.className = 'oga-bars3d-tip is-overlay'; el.hidden = true;
      el.innerHTML = '<i></i><span></span><b></b>';
      box.appendChild(el); return el;
    })() : null;

    let data = [], unit = 'day', hidden = new Set(), hover = -1, prog = 1, geo = null, pulseRaf = 0;
    let lastLabelLeft = -1;
    const font = px => px + 'px ' + getComputedStyle(box).fontFamily;
    const ink = () => {
      const cs = getComputedStyle(box);
      const v = (name, def) => cs.getPropertyValue('--og-analytics-chart-' + name).trim() || def;
      return {
        band: v('band', '#efefef'), grid: v('grid', '#dbdbdb'), axis: v('axis', '#d0d0d0'),
        label: v('label', '#75757e'), tick: v('tick', '#555'), hover: v('hover', 'rgba(0,0,0,.05)'),
        pillBg: v('pill-bg', '#e6e6e6'), pillFg: v('pill-fg', '#222'), dot: v('dot', '#fff'),
      };
    };
    let C = ink();

    function bar(x, w, yTop, yBase, s) {
      const rad = e.angle * Math.PI / 180, ex = e.depth * Math.sin(rad), ey = -e.depth * Math.cos(rad);
      ctx.lineJoin = 'round'; ctx.lineWidth = 1; ctx.strokeStyle = s.edge;
      if (e.depth > 0 && Math.abs(ex) > .3) {
        const sx = ex < 0 ? x : x + w;
        ctx.beginPath(); ctx.moveTo(sx, yTop); ctx.lineTo(sx + ex, yTop + ey); ctx.lineTo(sx + ex, yBase + ey); ctx.lineTo(sx, yBase);
        ctx.closePath(); ctx.fillStyle = e.shaded ? s.dark : s.edge; ctx.fill(); if (cfg.outline) ctx.stroke();
      }
      if (e.depth > 0) {
        ctx.beginPath(); ctx.moveTo(x, yTop); ctx.lineTo(x + w, yTop); ctx.lineTo(x + w + ex, yTop + ey); ctx.lineTo(x + ex, yTop + ey);
        ctx.closePath(); ctx.fillStyle = e.shaded ? s.light : s.edge; ctx.fill(); if (cfg.outline) ctx.stroke();
      }
      const h = yBase - yTop;
      if (h > 0) {
        if (cfg.gloss) { const g = ctx.createLinearGradient(0, yTop, 0, yBase); g.addColorStop(0, s.top); g.addColorStop(1, s.bottom); ctx.fillStyle = g; }
        else ctx.fillStyle = s.top;
        ctx.fillRect(x, yTop, w, h);
        if (cfg.outline) ctx.strokeRect(x, yTop, w, h);
      } else if (!e.depth) { ctx.fillStyle = s.edge; ctx.fillRect(x, yBase - 1, w, 1); }
    }

    function roundRect(x, y, w, h, r) {
      ctx.beginPath(); ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + h, r); ctx.arcTo(x + w, y + h, x, y + h, r);
      ctx.arcTo(x, y + h, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath();
    }

    function draw() {
      C = ink();
      const dpr = window.devicePixelRatio || 1, W = box.clientWidth, H = cfg.height;
      if (!W) return;
      if (cv.width !== Math.round(W * dpr) || cv.height !== Math.round(H * dpr)) {
        cv.width = Math.round(W * dpr); cv.height = Math.round(H * dpr); cv.style.height = H + 'px';
      }
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0); ctx.clearRect(0, 0, W, H);
      if (!data.length) { geo = null; placeTips(); return; }

      const hours = unit === 'hour';
      const ovShow = !!(ov && data.some(d => d[ov.key] != null));
      const ot = ovShow ? ov.ticks(Math.max(1, ...data.map(d => d[ov.key]).filter(v => v != null)), Math.max(3, Math.round(H / 50))) : null;
      let axisW = 0;
      if (ot && ov.axis) {
        ctx.font = font(11);
        for (let v = 0; v <= ot.top + 1e-9; v += ot.step) axisW = Math.max(axisW, ctx.measureText(ov.formatAxis(v)).width);
      }
      const pad = { l: cfg.plotLeft || PLOT_LEFT, r: axisW ? Math.ceil(axisW) + 6 : 0, t: 10, b: 40 };
      const pw = W - pad.l - pad.r, ph = H - pad.t - pad.b, base = pad.t + ph, n = data.length;
      const inset = Math.max(0, cfg.inset || 0), x0 = pad.l + inset, slot = (pw - inset) / n;
      const shown = series.filter(s => !hidden.has(s.key));
      const maxZ = Math.max(0, ...shown.map(s => s.z));
      const maxV = Math.max(0, ...data.flatMap(d => shown.map(s => d[s.key] ?? 0)));
      const { step, top } = niceTicks(maxV, Math.max(3, Math.round(H / 34)));
      const ey = Math.abs(e.depth * Math.cos(e.angle * Math.PI / 180));
      const wx = Math.round(e.wall * .7), wy = wx;
      const scaleH = ph - Math.max(maxZ * e.layerY + ey, wy) - 2;
      const yOf = v => base - (v / top) * scaleH;
      const ease = 1 - (1 - prog) ** 3;

      ctx.font = font(11); ctx.textBaseline = 'middle';
      const right = pad.l + pw;
      let labelW = 0;
      for (let v = 0, i = 0; v <= top + 1e-9; v += step, i++) {
        const y = Math.round(yOf(v)) + .5, yw = y - wy;
        if (cfg.bands && i % 2 === 1) {
          const y0 = Math.round(yOf(v - step)) + .5, y0w = y0 - wy;
          ctx.beginPath(); ctx.moveTo(pad.l, y0); ctx.lineTo(pad.l + wx, y0w); ctx.lineTo(right, y0w);
          ctx.lineTo(right, yw); ctx.lineTo(pad.l + wx, yw); ctx.lineTo(pad.l, y); ctx.closePath();
          ctx.fillStyle = C.band; ctx.fill();
        }
        ctx.strokeStyle = C.grid; ctx.lineWidth = 1;
        ctx.beginPath(); ctx.moveTo(pad.l - 4, y); ctx.lineTo(pad.l, y); ctx.lineTo(pad.l + wx, yw); ctx.lineTo(right, yw); ctx.stroke();
        ctx.fillStyle = C.label; ctx.textAlign = 'right'; ctx.fillText(fmtAxis(v), pad.l - 7, y);
        labelW = Math.max(labelW, ctx.measureText(fmtAxis(v)).width);
      }
      const labelLeft = Math.max(0, Math.floor(pad.l - 7 - labelW));
      if (cfg.onLayout && labelLeft !== lastLabelLeft) { lastLabelLeft = labelLeft; cfg.onLayout({ labelLeft }); }
      ctx.strokeStyle = C.axis;
      ctx.beginPath(); ctx.moveTo(pad.l + .5, pad.t); ctx.lineTo(pad.l + .5, base + 3); ctx.stroke();
      ctx.beginPath(); ctx.moveTo(pad.l, base + .5); ctx.lineTo(right, base + .5); ctx.stroke();
      if (wx > .5) { ctx.beginPath(); ctx.moveTo(pad.l + wx + .5, base - wy); ctx.lineTo(pad.l + wx + .5, Math.round(yOf(top)) - wy); ctx.stroke(); }

      const extra = W < 600 ? cfg.gapMobile : W < 1024 ? cfg.gapTablet : 0;
      const ex = e.depth * Math.sin(e.angle * Math.PI / 180);
      const lead = cfg.centerGroup ? Math.max(0, maxZ * e.layerX) : 0;
      const w = Math.round(Math.max(2, Math.min(slot * cfg.barWidth - extra + (cfg.barGrow || 0), slot - 1)));
      const backW = w + Math.abs(ex);
      const backX = i => x0 + i * slot + (slot - backW - lead) / 2 + lead + Math.max(0, -ex);
      const gx = i => backX(i) - maxZ * e.layerX;
      if (hover >= 0 && cfg.column) {
        const m = Math.max(1, Math.min(3, (slot - backW) / 2));
        ctx.fillStyle = C.hover;
        ctx.fillRect(Math.round(backX(hover) + Math.min(0, ex) - m), pad.t, Math.round(backW + 2 * m), ph);
      }
      const pulse = hover >= 0 && cfg.pulse && prog >= 1
        ? .55 + .45 * (.5 + .5 * Math.cos(performance.now() / 1600 * Math.PI * 2)) : 1;

      const pos = {};
      for (const s of shown) {
        pos[s.key] = [];
        const order = [...data.keys()]; if (ex < 0) order.reverse();
        for (const i of order) {
          const v = data[i][s.key];
          if (v == null || (v === 0 && !cfg.zeroCaps)) continue;
          const x = Math.round(gx(i) + s.z * e.layerX) + .5, yBase = base - s.z * e.layerY;
          let yTop = yBase - (v / top) * scaleH * ease;
          if (v > 0) yTop = Math.min(yTop, yBase - 1.5);
          yTop = Math.round(yTop) + .5;
          ctx.globalAlpha = i === hover ? pulse : 1;
          bar(x, w, yTop, yBase, s);
          ctx.globalAlpha = 1;
          pos[s.key][i] = { x: x + w / 2, y: yTop };
        }
      }

      let ovPts = [];
      if (ovShow) {
        const yOv = v => base - (v / ot.top) * scaleH * ease;
        ovPts = data.map((d, i) => (d[ov.key] == null ? null : { x: backX(i) + w / 2, y: yOv(d[ov.key]), v: d[ov.key], i }));
        if (ov.axis) {
          ctx.font = font(11); ctx.textBaseline = 'middle'; ctx.textAlign = 'right'; ctx.fillStyle = ov.color; ctx.globalAlpha = .85;
          for (let v = 0; v <= ot.top + 1e-9; v += ot.step) ctx.fillText(ov.formatAxis(v), W, Math.round(base - (v / ot.top) * scaleH) + .5);
          ctx.globalAlpha = 1;
        }
        const runs = []; let run = [];
        ovPts.forEach(p => { if (p) run.push(p); else if (run.length) { runs.push(run); run = []; } });
        if (run.length) runs.push(run);
        const path = r => {
          ctx.moveTo(r[0].x, r[0].y);
          for (let k = 1; k < r.length; k++) {
            if (!ov.smooth) { ctx.lineTo(r[k].x, r[k].y); continue; }
            const a = r[k - 1], b = r[k], mx = (a.x + b.x) / 2;
            ctx.bezierCurveTo(mx, a.y, mx, b.y, b.x, b.y);
          }
        };
        if (ov.area) {
          runs.forEach(r => {
            ctx.beginPath(); path(r); ctx.lineTo(r[r.length - 1].x, base); ctx.lineTo(r[0].x, base); ctx.closePath();
            ctx.fillStyle = ov.color; ctx.globalAlpha = .12; ctx.fill(); ctx.globalAlpha = 1;
          });
        }
        ctx.lineWidth = ov.width; ctx.strokeStyle = ov.color; ctx.lineJoin = 'round'; ctx.lineCap = 'round';
        runs.forEach(r => { ctx.beginPath(); path(r); ctx.stroke(); });
        if (ov.dots) {
          for (const p of ovPts) {
            if (!p || p.i === hover) continue;
            ctx.beginPath(); ctx.arc(p.x, p.y, ov.width + 1, 0, Math.PI * 2); ctx.fillStyle = ov.color; ctx.fill();
          }
        }
      }

      const weeks = unit === 'week', months = unit === 'month';
      const minSlot = months ? 30 : 16;
      const every = slot < minSlot ? Math.ceil(minSlot / slot) : 1;
      let subEnd = -Infinity;
      ctx.textAlign = 'center';
      const labelX = i => (cfg.labelFront ? gx(i) + w / 2 : x0 + i * slot + slot / 2);
      data.forEach((d, i) => {
        const cx = labelX(i), dow = d.date.getDay();
        const weekend = cfg.weekend && !hours && !weeks && !months && (dow === 0 || dow === 6);
        ctx.fillStyle = C.axis; ctx.fillRect(Math.round(cx), base + 1, 1, 4);
        if (weekend) { ctx.fillStyle = cfg.weekendColor; ctx.fillRect(Math.round(cx - w / 2), base + 2, w, 2); }
        if (i !== hover && i % every === 0) {
          ctx.font = font(11); ctx.fillStyle = weekend ? cfg.weekendColor : C.tick;
          ctx.fillText(hours ? String(d.date.getHours()) : months ? d.date.toLocaleDateString(dateLocale, { month: 'short' }).replace('.', '')
            : String(d.date.getDate()), cx, base + 14);
        }
        const prev = i > 0 ? data[i - 1].date : null;
        const sub = hours ? (i === 0 ? labels.today || 'Today' : '')
          : weeks ? (!prev || prev.getMonth() !== d.date.getMonth() ? d.date.toLocaleDateString(dateLocale, { month: 'long' }) : '')
          : months ? (!prev || d.date.getMonth() === 0 ? String(d.date.getFullYear()) : '')
          : (dow === 0 ? d.date.toLocaleDateString(dateLocale, { day: 'numeric', month: 'long' }) : '');
        if (sub) {
          ctx.font = font(10);
          const sw = ctx.measureText(sub).width, sx = hours ? pad.l : Math.min(Math.max(cx - sw / 2, 0), W - sw);
          if (sx >= subEnd + 8) { ctx.fillStyle = C.label; ctx.textAlign = 'left'; ctx.fillText(sub, sx, base + 30); subEnd = sx + sw; }
          ctx.textAlign = 'center';
        }
      });

      if (hover >= 0 && data[hover]) {
        const d = data[hover], cx = labelX(hover), hh = d.date.getHours();
        const dm = x => x.toLocaleDateString(dateLocale, { day: 'numeric', month: 'short' });
        const label = hours ? `${String(hh).padStart(2, '0')}:00 – ${String((hh + 1) % 24).padStart(2, '0')}:00`
          : weeks ? `${dm(d.date)} – ${dm(d.end || d.date)}${d.partial ? ' *' : ''}`
          : months ? d.date.toLocaleDateString(dateLocale, { month: 'long', year: 'numeric' }) + (d.partial ? ' *' : '')
          : d.date.toLocaleDateString(dateLocale, { weekday: 'short', day: 'numeric', month: 'long' });
        ctx.font = font(11);
        const tw = ctx.measureText(label).width + 16, bx = Math.min(Math.max(cx - tw / 2, 0), W - tw);
        ctx.fillStyle = C.pillBg; roundRect(bx, base + 5, tw, 18, 4); ctx.fill();
        ctx.fillStyle = C.pillFg; ctx.fillText(label, bx + tw / 2, base + 14);
        for (const s of shown) {
          const p = pos[s.key][hover]; if (!p) continue;
          ctx.beginPath(); ctx.arc(p.x, p.y, 4, 0, Math.PI * 2);
          ctx.fillStyle = C.dot; ctx.fill(); ctx.lineWidth = 2; ctx.strokeStyle = s.edge; ctx.stroke();
        }
        const op = ovPts[hover];
        if (op) {
          ctx.beginPath(); ctx.arc(op.x, op.y, 4.5, 0, Math.PI * 2);
          ctx.fillStyle = C.dot; ctx.fill(); ctx.lineWidth = 2.5; ctx.strokeStyle = ov.color; ctx.stroke();
        }
      }
      geo = { pad, x0, slot, n, W, H, pos, ovPts };
      placeTips();
      if (pulse !== 1 && !pulseRaf) pulseRaf = requestAnimationFrame(() => { pulseRaf = 0; if (hover >= 0) draw(); });
    }

    function placeTips() {
      tips.forEach(t => t.hidden = true);
      if (ovTip) ovTip.hidden = true;
      arrows.innerHTML = '';
      if (hover < 0 || !geo || prog < 1) return;
      const items = [];
      series.forEach((s, k) => {
        const p = geo.pos[s.key]?.[hover], v = data[hover]?.[s.key];
        if (!p || v == null) return;
        const t = tips[k]; t.hidden = false; t.style.width = ''; t.querySelector('b').textContent = fmtFull.format(v);
        items.push({ t, x: p.x, y: p.y, w: t.offsetWidth });
      });
      const op = geo.ovPts?.[hover];
      if (op && ovTip) {
        ovTip.hidden = false; ovTip.style.width = ''; ovTip.querySelector('b').textContent = ov.format(op.v);
        items.push({ t: ovTip, x: op.x, y: op.y, w: ovTip.offsetWidth });
      }
      const maxW = Math.max(0, ...items.map(it => it.w));
      items.forEach(it => { it.t.style.width = maxW + 'px'; it.w = maxW; });
      items.sort((a, b) => a.y - b.y);
      const tipH = items[0]?.t.offsetHeight || 22, gap = tipH, minY = tipH / 2, maxY = geo.H - tipH / 2;
      for (let i = 0; i < items.length; i++) items[i].ty = Math.max(items[i].y, minY, i ? items[i - 1].ty + gap : -Infinity);
      for (let i = items.length - 1; i >= 0; i--) {
        const lim = i === items.length - 1 ? maxY : items[i + 1].ty - gap;
        if (items[i].ty > lim) items[i].ty = lim;
      }
      const reach = 14;
      const xMax = Math.max(...items.map(it => it.x)), xMin = Math.min(...items.map(it => it.x));
      const toRight = xMax + reach + maxW <= geo.W;
      const edge = toRight ? xMax + reach : xMin - reach;
      const half = Math.min(6, tipH / 2 - 4);
      let poly = '';
      items.forEach((it, i) => {
        const up = i > 0 && Math.abs(it.ty - items[i - 1].ty - gap) < .5;
        const down = i < items.length - 1 && Math.abs(items[i + 1].ty - it.ty - gap) < .5;
        it.t.className = 'oga-bars3d-tip' + (it.t === ovTip ? ' is-overlay' : '') + (up ? ' is-join-up' : '') + (down ? ' is-join-down' : '');
        it.t.style.left = (toRight ? edge : edge - it.w) + 'px';
        it.t.style.top = it.ty + 'px';
        const ex = toRight ? edge + 1 : edge - 1;
        const ang = Math.atan2(it.ty - it.y, ex - it.x);
        poly += `<polygon points="${ex},${it.ty - half} ${ex},${it.ty + half} ${it.x + 5 * Math.cos(ang)},${it.y + 5 * Math.sin(ang)}"/>`;
      });
      arrows.innerHTML = poly;
    }

    function play() {
      if (!cfg.animate) { prog = 1; draw(); return; }
      prog = 0; const start = performance.now();
      const step = t => { prog = Math.min(1, (t - start) / 650); draw(); if (prog < 1) requestAnimationFrame(step); };
      requestAnimationFrame(step);
    }

    function onMove(ev) {
      if (!geo) return;
      const r = cv.getBoundingClientRect(), mx = ev.clientX - r.left, my = ev.clientY - r.top;
      let i = Math.floor((mx - geo.x0) / geo.slot);
      if (mx < geo.x0 || i >= geo.n || my > geo.H || series.every(s => data[i]?.[s.key] == null)) i = -1;
      if (i !== hover) { hover = i; draw(); }
    }
    cv.addEventListener('pointermove', onMove);
    cv.addEventListener('pointerdown', onMove);
    cv.addEventListener('pointerleave', () => { if (hover !== -1) { hover = -1; draw(); } });

    const ro = new ResizeObserver(() => { if (!box.isConnected) { ro.disconnect(); return; } draw(); });
    ro.observe(box);

    return {
      series,
      setData(points, newUnit, opts = {}) {
        data = points; unit = newUnit;
        if (opts.quiet) { if (hover >= data.length) hover = -1; draw(); return; }
        hover = -1; play();
      },
      overlay(name) {
        ov = (name && ovs[name]) || null;
        if (ovTip && ov) {
          ovTip.querySelector('i').style.background = ov.color;
          ovTip.querySelector('span').textContent = ov.label || '';
        }
        draw(); return ov ? name : null;
      },
      configure(patch) {
        if (patch && typeof patch === 'object') { Object.assign(cfg, patch); draw(); }
      },
      toggle(key) {
        if (hidden.has(key)) hidden.delete(key); else if (hidden.size < series.length - 1) hidden.add(key);
        draw(); return !hidden.has(key);
      },
    };
  }

  return { create, CONFIG, PLOT_LEFT };
})();
