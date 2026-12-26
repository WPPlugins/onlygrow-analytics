window.ogAnalyticsDetails = (() => {
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const MIN = 2;
  const WAIT = 250;
  const PER = 15;
  const ALL = 300;
  const CACHE_MS = 5 * 60 * 1000;
  const TABLE = 'oga-detail-table';

  const METRICS = {
    views:       { v: r => r.views, f: 'int' },
    visits:      { v: r => r.visits, f: 'int' },
    visitors:    { v: r => r.visitors, f: 'int' },
    posts:       { v: r => r.posts, f: 'int' },
    vpp:         { v: r => r.vpp, f: 'dec' },
    g_visits:    { v: r => r.g_visits, f: 'growth', was: r => r.p_n },
    g_views:     { v: r => r.g_views, f: 'growth', was: r => r.p_views },
    entries:     { v: r => r.entries, f: 'int' },
    exits:       { v: r => r.exits, f: 'int' },
    ppv:         { v: r => (r.n ? r.views / r.n : null), f: 'dec' },
    avg_visit:   { v: r => (r.n ? r.duration / r.n : null), f: 'dur' },
    bounce:      { v: r => (r.n ? r.bounces / r.n * 100 : null), f: 'pct' },
    avg_time:    { v: r => (r.views ? r.duration / r.views : null), f: 'dur' },
    page_bounce: { v: r => (r.entries ? r.bounces / r.entries * 100 : null), f: 'pct' },
    exit_rate:   { v: r => (r.views ? r.exits / r.views * 100 : null), f: 'pct' },
    bounces:     { v: r => r.bounces, f: 'int' },
    time_total:  { v: r => r.duration, f: 'dur' },
    entry_ppv:   { v: r => (r.entries ? r.entry_views / r.entries : null), f: 'dec' },
    entry_dur:   { v: r => (r.entries ? r.entry_duration / r.entries : null), f: 'dur' },
  };
  const dur = (s) => {
    s = Math.round(s);
    return s >= 3600 ? `${Math.floor(s / 3600)}h ${String(Math.floor(s % 3600 / 60)).padStart(2, '0')}m`
      : s >= 60 ? `${Math.floor(s / 60)}m ${String(s % 60).padStart(2, '0')}s` : `${s}s`;
  };

  let cur = null;

  const get = (inst, path) => window.ogAnalyticsApi.get(inst, path, { cache: 'analytics.detail.' + path, ttl: CACHE_MS });

  async function load(inst, node, pg) {
    const c = cur;
    const p = pg || { page: 1, perPage: PER };
    const t = key => inst.t('{{analytics.details.' + key + '}}');
    node.empty = t(c && c.q ? 'no_match' : 'empty');
    if (!c) return [];
    const sort = p.sort ? '&sort=' + encodeURIComponent(p.sort.key) + '&dir=' + p.sort.dir : '';
    if (c.cfg.search !== 'local') return get(inst, c.cfg.path(encodeURIComponent(c.q), p.page, p.perPage) + sort);
    if (!c.all) c.all = ((await get(inst, c.cfg.path('', 0, ALL))) || {}).rows || [];
    const needle = c.q.toLowerCase();
    let rows = needle ? c.all.filter(r => String(c.cfg.row(r).label).toLowerCase().includes(needle)) : c.all;
    if (p.sort) rows = sortRows(rows, p.sort);
    const last = Math.max(1, Math.ceil(rows.length / p.perPage));
    const page = Math.min(p.page, last);
    return { rows: rows.slice((page - 1) * p.perPage, page * p.perPage), total: rows.length, per_page: p.perPage, current_page: page, last_page: last };
  }

  function sortRows(rows, sort) {
    const val = r => (sort.key === 'n' ? r.n : (METRICS[sort.key] ? METRICS[sort.key].v(r) : null));
    const m = sort.dir === 'asc' ? 1 : -1;
    return rows.slice().sort((a, b) => {
      const x = val(a), y = val(b);
      const nx = x == null || !isFinite(x), ny = y == null || !isFinite(y);
      if (nx || ny) return (nx - ny) || (b.n - a.n);
      return m * (x - y) || (b.n - a.n);
    });
  }

  function label(v, r) {
    const x = cur.cfg.row(r);
    return `<span class="oga-detail-label">${x.icon || ''}<span class="oga-detail-text">${esc(x.label)}</span>${x.badge || ''}</span>`;
  }
  const n = v => esc(window.ogAnalyticsFormat.number(cur.inst).format(v));
  function fmt(inst, key, r) {
    const m = METRICS[key];
    const x = m ? m.v(r) : null;
    if (m && m.f === 'growth') {
      if (x == null) return m.was(r) === 0 ? `<span class="oga-growth is-new">${esc(inst.t('{{analytics.details.growth_new}}'))}</span>` : '<span class="oga-detail-none">—</span>';
      const p = window.ogAnalyticsFormat.number(inst, { maximumFractionDigits: 1 }).format(Math.abs(x)) + ' %';
      return x === 0 ? `<span class="oga-growth">0 %</span>`
        : `<span class="oga-growth ${x > 0 ? 'is-up' : 'is-down'}">${x > 0 ? '↗' : '↘'} ${esc(p)}</span>`;
    }
    if (x == null || !isFinite(x)) return '<span class="oga-detail-none">—</span>';
    const F = window.ogAnalyticsFormat;
    if (m.f === 'dur') return esc(dur(x));
    if (m.f === 'pct') return esc(F.number(inst, { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(x) + ' %');
    if (m.f === 'dec') return esc(F.number(inst, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(x));
    return esc(F.number(inst).format(x));
  }
  function raw(key, r) {
    const m = METRICS[key];
    const x = m ? m.v(r) : null;
    if (x == null || !isFinite(x)) return '';
    if (m.f === 'dur') {
      const s = Math.max(0, Math.round(x));
      return Math.floor(s / 3600) + ':' + String(Math.floor(s % 3600 / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    }
    if (m.f === 'pct' || m.f === 'growth') return Math.round(x * 10) / 10;
    if (m.f === 'dec') return Math.round(x * 100) / 100;
    return x;
  }
  const metric = (v, r, col) => fmt(cur.inst, col.key, r);

  const SESSIONS = ['views', 'ppv', 'avg_visit', 'bounce'];
  const PAGES = {
    top:      ['views', 'entries', 'exits', 'avg_time', 'page_bounce'],
    entry:    ['visits', 'views', 'exits', 'avg_time', 'page_bounce'],
    exit:     ['visits', 'views', 'entries', 'avg_time', 'page_bounce'],
    notfound: ['visits'],
  };
  const SESSION_ENDPOINTS = ['stats/sources', 'stats/devices', 'stats/geo'];
  function columns(inst, endpoint, list) {
    if (endpoint === 'stats/devices' && list === 'models') return [];
    const keys = endpoint === 'stats/pages' ? PAGES[list] : (SESSION_ENDPOINTS.includes(endpoint) ? SESSIONS : null);
    return (keys || []).map(k => ({ key: k, label: inst.t('{{analytics.details.m_' + k + '}}'), align: 'right', format: 'ogAnalyticsDetails.metric', sortable: true }));
  }

  async function open(inst, cfg) {
    const entry = await OG.openModal({ inst, view: cfg.view });
    const layer = entry && entry.layer;
    if (!layer) return;
    const title = layer.querySelector('[data-oga-detail-title]');
    const input = layer.querySelector('[data-oga-detail-search]');
    const list = layer.querySelector('[data-oga-detail-list]');
    if (title) title.textContent = cfg.title || '';
    cur = { inst, cfg, q: '', all: null };

    let timer = null;
    if (input) {
      input.addEventListener('input', () => {
        clearTimeout(timer);
        const v = input.value.trim();
        timer = setTimeout(() => {
          const q = v.length >= MIN ? v : '';
          if (q === cur.q) return;
          cur.q = q;
          OG.table.reload(TABLE);
        }, WAIT);
      });
      layer.addEventListener('keydown', (e) => {
        if (e.key === '/' && e.target !== input) { e.preventDefault(); input.focus(); }
      });
    }
    await OG.core.render.node({
      type: 'datatable', id: TABLE, class: 'oga-detail-table', skeleton: PER, moreHint: false,
      load: 'ogAnalyticsDetails.load', paginate: { mode: 'api', size: PER },
      columns: [
        { key: 'label', label: cfg.col, format: 'ogAnalyticsDetails.label' },
        { key: 'n', label: cfg.n, align: 'right', format: 'ogAnalyticsDetails.n', sortable: !!(cfg.cols && cfg.cols.length) },
        ...(cfg.cols || []),
      ],
    }, list, inst);
  }

  return { open, load, label, n, metric, fmt, raw, columns };
})();
