window.ogAnalyticsGeoMap = (() => {
  let shape = null;
  const world = inst => shape || (shape = OG.core.loader.json(inst.extPath('analytics', 'assets/data/world.json'), inst.version)
    .catch((e) => { shape = null; throw e; }));

  async function fill(inst, el, period, live = false) {
    const seq = (el._ogaSeq || 0) + 1;
    el._ogaSeq = seq;
    if (!live) el.classList.add('is-loading');
    let map = null;
    let data = null;
    let err = null;
    try {
      [map, data] = await Promise.all([
        world(inst),
        window.ogAnalyticsApi.get(inst, `stats/geo?period=${encodeURIComponent(period)}&list=countries&limit=300`),
      ]);
    } catch (e) { err = e;  }
    if (seq !== el._ogaSeq || !el.isConnected) return;
    el.classList.remove('is-loading');
    if (!map || !data || !Array.isArray(data.rows)) {
      if (!el.querySelector('svg')) {
        const p = document.createElement('p');
        p.className = 'oga-list-empty';
        p.textContent = OG.http.message(err, inst.t('{{analytics.geo.error}}'));
        el.replaceChildren(p);
      }
      return;
    }
    el._ogaMap = map;
    if (!el.querySelector('svg')) draw(inst, el, map);
    paint(el, data);
  }

  const RAD = Math.PI / 180;
  function project(p, lat, lon) {
    let l = (lon + p.r) % 360;
    if (l > 180) l -= 360;
    if (l < -180) l += 360;
    const lam = l * RAD, phi = lat * RAD, p2 = phi * phi, p4 = p2 * p2;
    const x = lam * (0.8707 - 0.131979 * p2 + p4 * (-0.013791 + p4 * (0.003971 * p2 - 0.001529 * p4)));
    const y = phi * (1.007226 + p2 * (0.015085 + p4 * (-0.044475 + 0.028874 * p2 - 0.005916 * p4)));
    const hi = p.hi;
    const dx = hi && lon >= hi.box[0] && lon <= hi.box[2] && lat >= hi.box[1] && lat <= hi.box[3] ? hi.dx : 0;
    return [p.x + p.k * x + dx, p.y - p.k * y];
  }

  const MERGE = 7;
  function cluster(map, rows, unit) {
    const out = [];
    [...rows].sort((a, b) => b.n - a.n).forEach((r) => {
      const [x, y] = project(map.p, r.lat, r.lon);
      const near = out.find(c => (c.x - x) ** 2 + (c.y - y) ** 2 <= (MERGE * unit) ** 2);
      if (near) { near.n += r.n; near.more++; } else out.push({ x, y, n: r.n, city: r.city, cc: r.cc, more: 0 });
    });
    return out;
  }

  async function dots(inst, el, period) {
    const map = el._ogaMap;
    const svg = el.querySelector('svg');
    if (!map || !map.p || !svg) return;
    let data = null;
    try { data = await window.ogAnalyticsApi.get(inst, `stats/geo-points?period=${encodeURIComponent(period)}`); } catch (e) { return; }
    if (!el.isConnected || !data) return;
    const unit = map.w / (svg.getBoundingClientRect().width || map.w);
    const pts = cluster(map, data.points || [], unit);
    const max = Math.max(1, ...pts.map(p => p.n));
    const circle = (p, cls, r, fill) => `<circle class="${cls}" cx="${p.x.toFixed(1)}" cy="${p.y.toFixed(1)}" r="${(r * unit).toFixed(2)}"`
      + `${fill ? ` style="fill:${fill}"` : ''} data-n="${p.n}" data-cc="${p.cc}" data-more="${p.more}" data-city="${(p.city || '').replace(/"/g, '&quot;')}"/>`;
    let g = svg.querySelector('g.oga-map-dots');
    if (!g) { g = document.createElementNS('http://www.w3.org/2000/svg', 'g'); g.setAttribute('class', 'oga-map-dots'); svg.appendChild(g); }
    g.innerHTML = pts.sort((a, b) => b.n - a.n).map((p) => {
      const t = Math.sqrt(p.n / max);
      return circle(p, 'oga-map-dot', 2.2 + 5 * t, `color-mix(in oklch, #f59e0b ${Math.round(t * 100)}%, #e5484d)`);
    }).join('');
    if (window.OG && OG.hooks) {
      const legend = el.nextElementSibling && el.nextElementSibling.classList.contains('oga-map-legend') ? el.nextElementSibling : null;
      OG.hooks.ready(inst).then(() => OG.hooks.apply('analytics:map_dots', data, {
        inst, el, svg, g, unit, period, legend, cluster: rows => cluster(map, rows, unit), circle,
      })).catch(() => {});
    }
  }

  function deltas(el, by) {
    const prev = el._ogaPrev;
    el._ogaPrev = by;
    if (!prev || !el.classList.contains('oga-map-modal')) return;
    const int = window.ogAnalyticsFormat.number(el._ogaInst);
    new Set([...by.keys(), ...prev.keys()]).forEach((cc) => {
      const diff = (by.get(cc) || 0) - (prev.get(cc) || 0);
      if (diff) badge(el, cc, (diff > 0 ? '+' : '−') + int.format(Math.abs(diff)), diff < 0);
    });
  }

  function spot(path) {
    const b = path.getBBox();
    const c = { x: b.x + b.width / 2, y: b.y + b.height / 2 };
    const inside = (x, y) => path.isPointInFill(new DOMPoint(x, y));
    if (inside(c.x, c.y)) return c;
    let best = null;
    for (let i = 0; i <= 8; i++) {
      for (let j = 0; j <= 8; j++) {
        const x = b.x + b.width * i / 8, y = b.y + b.height * j / 8;
        const d = (x - c.x) ** 2 + (y - c.y) ** 2;
        if (inside(x, y) && (!best || d < best.d)) best = { x, y, d };
      }
    }
    return best || c;
  }

  function badge(el, cc, text, down) {
    const svg = el.querySelector('svg');
    const path = svg && svg.querySelector(`path[data-cc="${cc}"]`);
    if (!path) return;
    const p = spot(path);
    const m = svg.getScreenCTM();
    const r = el.getBoundingClientRect();
    const b = document.createElement('span');
    b.className = 'oga-map-delta is-on' + (down ? ' is-down' : '');
    b.textContent = text;
    b.style.left = (p.x * m.a + m.e - r.left) + 'px';
    b.style.top = (p.y * m.d + m.f - r.top) + 'px';
    el.appendChild(b);
    b.addEventListener('animationend', () => b.remove());
  }

  function draw(inst, el, map) {
    const accent = window.ogAnalyticsVisitsChart && window.ogAnalyticsVisitsChart.accent(inst.config.ui || {});
    if (accent) el.style.setProperty('--og-analytics-map-hi', accent);
    el.innerHTML = `<svg class="oga-map-svg" viewBox="0 0 ${map.w} ${map.h}" role="img" aria-hidden="true">`
      + Object.entries(map.c).map(([cc, d]) => `<path data-cc="${cc}" d="${d}"/>`).join('')
      + '</svg><div class="oga-map-tip" hidden></div>';
    const tip = el.querySelector('.oga-map-tip');
    const num = window.ogAnalyticsFormat.number(inst);
    const pct = window.ogAnalyticsFormat.number(inst, { maximumFractionDigits: 1 });
    el.addEventListener('pointermove', (e) => {
      const d = e.target.closest && e.target.closest('circle.oga-map-dot');
      if (d) {
        const n = +d.dataset.n, cc = d.dataset.cc, more = +d.dataset.more;
        const where = (d.dataset.city ? d.dataset.city + ', ' : '') + window.ogAnalyticsGeo.country(inst, cc, cc);
        tip.innerHTML = `<div class="oga-map-tip-name"><img class="oga-flag" alt="" src="${inst.extPath('analytics', 'assets/img/flags/' + cc.toLowerCase() + '.svg')}" onerror="this.remove()"><b></b></div><span></span>`;
        tip.querySelector('b').textContent = where;
        tip.querySelector('span').textContent = (d.dataset.label || inst.t('{{analytics.geo.dot_visits}}'))
          .replace('%s', num.format(n)) + (more ? ' · ' + inst.t('{{analytics.geo.dot_more}}').replace('%s', more) : '');
        const r = el.getBoundingClientRect();
        tip.hidden = false;
        const x = e.clientX - r.left + 12;
        tip.style.left = (x + tip.offsetWidth > r.width ? x - tip.offsetWidth - 24 : x) + 'px';
        tip.style.top = (e.clientY - r.top + 12) + 'px';
        return;
      }
      const p = e.target.closest && e.target.closest('path[data-cc]');
      if (!p) { tip.hidden = true; return; }
      const n = +(p.dataset.n || 0);
      const total = el._ogaTotal || 0;
      const cc = p.dataset.cc;
      tip.innerHTML = `<div class="oga-map-tip-name"><img class="oga-flag" alt=""`
        + ` src="${inst.extPath('analytics', 'assets/img/flags/' + cc.toLowerCase() + '.svg')}"`
        + ` onerror="this.remove()"><b></b></div>`
        + `<span>${num.format(n)} ${inst.t('{{analytics.geo.n_countries}}').toLowerCase()}`
        + (n && total ? ` · ${pct.format(n / total * 100)}%` : '') + '</span>';
      tip.querySelector('b').textContent = window.ogAnalyticsGeo.country(inst, cc, cc);
      const r = el.getBoundingClientRect();
      tip.hidden = false;
      const x = e.clientX - r.left + 12;
      tip.style.left = (x + tip.offsetWidth > r.width ? x - tip.offsetWidth - 24 : x) + 'px';
      tip.style.top = (e.clientY - r.top + 12) + 'px';
    });
    el.addEventListener('pointerleave', () => { tip.hidden = true; });
  }

  function paint(el, data) {
    const by = new Map(data.rows.filter(r => r.cc).map(r => [r.cc, r.n]));
    deltas(el, by);
    const max = Math.max(1, ...by.values());
    el._ogaTotal = data.total || 0;
    el.querySelectorAll('path[data-cc]').forEach((p) => {
      const n = by.get(p.dataset.cc) || 0;
      p.dataset.n = n;
      p.style.fill = n ? `color-mix(in oklch, var(--og-analytics-map-hi) ${Math.round(25 + 75 * Math.sqrt(n / max))}%, var(--og-analytics-map-lo))` : '';
    });
  }

  const visible = widget => [...widget.querySelectorAll('[data-oga-map]')].filter(el => !el.closest('[hidden]'));

  function mount(inst, widget) {
    widget.addEventListener('og:tabs:show', (e) => {
      const period = widget.dataset.ogaPeriod;
      const el = !e.detail.first && period && e.detail.panel.querySelector('[data-oga-map]');
      if (el) fill(inst, el, period, true);
    });
    return {
      load(period) {
        widget.dataset.ogaPeriod = period;
        visible(widget).forEach(el => fill(inst, el, period));
      },
      refresh() {
        if (widget.dataset.ogaPeriod) visible(widget).forEach(el => fill(inst, el, widget.dataset.ogaPeriod, true));
      },
    };
  }

  function open(inst, box) {
    const el = box.querySelector('[data-oga-map]');
    const period = el && el.closest('.og-widget')?.dataset.ogaPeriod;
    if (el && period) fill(inst, el, period);
  }

  async function expand(inst, btn) {
    const widget = btn.closest('.og-widget');
    const tab = widget && widget.querySelector('.og-tab-btn.is-active');
    const period = (widget && widget.dataset.ogaPeriod) || 'today';
    const entry = await OG.openModal({
      inst, size: { width: '860px' },
      title: '<span class="oga-live-dot" aria-hidden="true"></span>' + (tab ? tab.textContent.trim() : ''),
      html: '<div class="oga-map oga-map-modal" data-oga-map></div>',
    });
    const el = entry && entry.layer && entry.layer.querySelector('[data-oga-map]');
    if (!el) return;
    el._ogaInst = inst;
    el.insertAdjacentHTML('afterend', `<div class="oga-map-legend"><span class="oga-map-key"></span>${inst.t('{{analytics.geo.legend_visits}}')}</div>`);
    await fill(inst, el, period);
    await dots(inst, el, period);
    if (!OG.Heartbeat) await OG.core.loader.script(OG.base + 'utils/heartbeat/heartbeat.js');
    if (el.isConnected) new OG.Heartbeat({ alive: () => el.isConnected }).add(() => fill(inst, el, period, true).then(() => dots(inst, el, period)));
  }

  function stage(inst, box) {
    const el = box.querySelector('[data-oga-map]');
    if (!el) return null;
    el._ogaInst = inst;
    if (!el.nextElementSibling || !el.nextElementSibling.classList.contains('oga-map-legend')) {
      el.insertAdjacentHTML('afterend', `<div class="oga-map-legend"><span class="oga-map-key"></span>${inst.t('{{analytics.geo.legend_visits}}')}</div>`);
    }
    let period = null;
    return {
      load(next) {
        period = next;
        el._ogaPrev = null;
        return fill(inst, el, next).then(() => dots(inst, el, next));
      },
      refresh() {
        if (period && el.isConnected) return fill(inst, el, period, true).then(() => dots(inst, el, period));
      },
    };
  }

  return { mount, open, expand, stage };
})();
