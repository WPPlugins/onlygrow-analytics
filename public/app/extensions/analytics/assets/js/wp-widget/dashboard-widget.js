(() => {
  const THEME   = 'classic';
  const PALETTE = 'wordpress';
  const HEIGHT = 200;
  const ALL = [['views', 2], ['visits', 1], ['first', 0]];

  const cfg  = window.ogAnalyticsWidget;
  const SERIES = ALL.filter(([key]) => !cfg || !Array.isArray(cfg.series) || cfg.series.includes(key));
  const root = document.querySelector('[data-oga-wpw]');
  if (!cfg || !root || !window.ogAnalyticsBars3d || !window.ogAnalyticsVisitsChart) return;

  const { palette, config } = window.ogAnalyticsVisitsChart.theme({ chart_theme: THEME, chart_palette: PALETTE });
  const chart = window.ogAnalyticsBars3d.create(root.querySelector('[data-oga-chart]'), {
    locale: cfg.locale,
    labels: { today: cfg.t.today },
    config: { ...config, height: HEIGHT, weekendColor: palette.weekend },
    series: SERIES.map(([key, z]) => {
      const [top, bottom, edge] = palette[key];
      return { key, z, top, bottom, edge, label: cfg.t[key] };
    }),
  });

  const legend = root.querySelector('[data-oga-legend]');
  chart.series.slice().sort((a, b) => a.z - b.z).forEach(s => {
    const b = document.createElement('button');
    b.type = 'button';
    b.innerHTML = '<i></i><span></span>';
    b.querySelector('i').style.background = s.top;
    b.querySelector('span').textContent = s.label;
    b.addEventListener('click', () => b.classList.toggle('is-off', !chart.toggle(s.key)));
    legend.appendChild(b);
  });

  const status = root.querySelector('[data-oga-status]');
  let tz = 'UTC';
  try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch (e) {  }
  let seq = 0;

  const get = async (path, period) => {
    const res = await fetch(cfg.api + path + '?period=' + encodeURIComponent(period), {
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': cfg.nonce, 'X-User-Timezone': tz },
    });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    return res.json();
  };

  const totals = root.querySelector('[data-oga-totals]');
  const nf = new Intl.NumberFormat(cfg.locale);
  const pf = new Intl.NumberFormat(cfg.locale, { maximumFractionDigits: 1 });
  if (SERIES.length < 2) totals.remove();
  function renderTotals(sum) {
    if (SERIES.length < 2) return;
    const color = Object.fromEntries(chart.series.map(s => [s.key, s.top]));
    totals.innerHTML = '';
    for (const [key] of ALL.filter(([k]) => SERIES.some(([s]) => s === k))) {
      const box = document.createElement('div');
      box.className = 'oga-wpw-total';
      box.innerHTML = '<span class="oga-wpw-total-label"><i></i></span><b></b><small></small>';
      box.querySelector('i').style.background = color[key];
      box.querySelector('.oga-wpw-total-label').append(cfg.t[key]);
      box.querySelector('b').textContent = nf.format(sum[key] || 0);
      box.querySelector('small').textContent = key === 'first' ? cfg.t.first_pct.replace('%s', pf.format(sum.first_pct || 0) + ' %') : '';
      totals.appendChild(box);
    }
  }

  async function load(period) {
    const mine = ++seq;
    root.classList.add('is-loading');
    status.hidden = true;
    try {
      const [data, sum] = await Promise.all([get('stats/chart', period), get('stats/summary', period)]);
      if (mine !== seq) return;
      renderTotals(sum);
      const points = data.points.map(p => {
        const [y, m, d, h] = p.t.split(/[- ]/).map(Number);
        return { date: new Date(y, m - 1, d, h || 0), views: p.views, visits: p.visits, first: p.first };
      });
      chart.setData(points, data.unit);
    } catch (err) {
      if (mine !== seq) return;
      status.textContent = cfg.t.error;
      status.hidden = false;
    } finally {
      if (mine === seq) root.classList.remove('is-loading');
    }
  }

  const buttons = [...root.querySelectorAll('[data-period]')];
  buttons.forEach(btn => btn.addEventListener('click', () => {
    buttons.forEach(b => {
      const on = b === btn;
      b.classList.toggle('button-primary', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    load(btn.dataset.period);
  }));

  const cmp = root.querySelector('[data-oga-compare]');
  const esc = v => String(v).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  function delta(g) {
    if (g === null || g === undefined) return '<span class="oga-wpw-delta">—</span>';
    const cls = g > 0 ? ' is-up' : g < 0 ? ' is-down' : '';
    return `<span class="oga-wpw-delta${cls}">${g > 0 ? '↗' : g < 0 ? '↘' : ''} ${esc(pf.format(Math.abs(g)))} %</span>`;
  }
  const cell = (n, prev, g) => `<td title="${esc(cfg.t.prev.replace('%s', nf.format(prev)))}"><b>${esc(nf.format(n))}</b>${delta(g)}</td>`;
  async function compare() {
    try {
      const res = await fetch(cfg.api + 'stats/compare', { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce, 'X-User-Timezone': tz } });
      if (!res.ok) return;
      const d = await res.json();
      cmp.innerHTML = `<p class="oga-wpw-compare-title" title="${esc(cfg.t.compare_tip)}">${esc(cfg.t.compare)}</p>`
        + `<table><thead><tr><th>${esc(cfg.t.period)}</th><th>${esc(cfg.t.visits)}</th><th>${esc(cfg.t.views)}</th></tr></thead><tbody>`
        + (d.rows || []).map(r => `<tr><th scope="row">${esc(cfg.t['p_' + r.key] || r.key)}</th>${cell(r.visits, r.prev_visits, r.g_visits)}`
          + `${cell(r.views, r.prev_views, r.g_views)}</tr>`).join('') + '</tbody></table>';
      cmp.hidden = false;
    } catch (e) {  }
  }

  load('today');
  compare();
})();
