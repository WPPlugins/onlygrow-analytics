window.ogAnalyticsVisitorsTable = (() => {
  function create(cfg) {
  const TABLE = cfg.table;
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const svg = d => `<svg class="oga-list-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const GLOBE = svg('<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>');
  const LINK  = svg('<path d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.5 1.5"/><path d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.5-1.5"/>');
  const fmtDur = s => s >= 3600 ? `${Math.floor(s / 3600)}h ${String(Math.floor(s % 3600 / 60)).padStart(2, '0')}m`
    : s >= 60 ? `${Math.floor(s / 60)}m ${String(s % 60).padStart(2, '0')}s` : `${s}s`;

  let st = { inst: null, box: null, period: null };

  const t = key => st.inst.t('{{analytics.reports.visitors.' + key + '}}');
  const img = (dir, name, mono, title) =>
    `<img class="oga-list-ico${mono ? ' is-mono' : ''}" src="${st.inst.extPath('analytics', 'assets/img/' + dir + '/' + name + '.svg')}" alt="" title="${esc(title)}" loading="lazy">`;

  function period() {
    const g = cfg.period ? document.getElementById(cfg.period) : document.getElementById(TABLE)?.closest('.og-view')?.querySelector('.og-btn-group');
    return st.period || (g && window.OG && OG.buttonGroup && OG.buttonGroup.value(g)) || 'today';
  }

  async function load(inst, node, pg) {
    if (!st.inst) st.inst = inst;
    const p = pg || { page: 1, perPage: 15 };
    const sort = p.sort ? '&sort=' + encodeURIComponent(p.sort.key) + '&dir=' + p.sort.dir : '';
    const cols = p.columns ? '&columns=' + encodeURIComponent(p.columns.join(',')) : '';
    return window.ogAnalyticsApi.get(st.inst, 'stats/visitors?list=recent&period=' + encodeURIComponent(period())
      + '&page=' + p.page + '&per_page=' + p.perPage + sort + cols);
  }

  async function exportRows(inst, node, x) {
    if (!st.inst) st.inst = inst;
    const sort = x.sort ? '&sort=' + encodeURIComponent(x.sort.key) + '&dir=' + x.sort.dir : '';
    const res = await window.ogAnalyticsApi.get(st.inst, 'stats/visitors?list=recent&export=1&period=' + encodeURIComponent(period())
      + '&page=1&per_page=' + (x.max || 5000) + sort + '&columns=' + encodeURIComponent((x.columns || []).join(',')));
    return (res && res.rows) || [];
  }


  function when(at) {
    const [d, h] = String(at).split(' ');
    const today = new Date();
    const pad = n => String(n).padStart(2, '0');
    const ymd = `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`;
    if (d === ymd) return h.slice(0, 5);
    const [y, m, dd] = d.split('-').map(Number);
    return new Date(y, m - 1, dd).toLocaleDateString(st.inst.lang === 'es' ? 'es' : 'en-US', { day: 'numeric', month: 'short' }) + ' ' + h.slice(0, 5);
  }
  function time(at, r) {
    if (!r || !r.id || !window.ogAnalyticsVisitor) return esc(when(at));
    return `<span class="oga-visitor-link" role="button" tabindex="0" data-oga-visitor="${esc(r.id)}" title="${esc(t('journey'))}">${esc(when(at))}</span>`;
  }

  function place(v, r) {
    const cc = r.cc ? r.cc.toUpperCase() : '';
    const country = cc && window.ogAnalyticsGeo ? window.ogAnalyticsGeo.country(st.inst, cc, cc) : '';
    return '<span class="oga-recent-cell">' + (cc
      ? `${img('flags', r.cc, false, country)}<span class="oga-recent-text">${esc(r.city || country)}</span>`
      : `${GLOBE}<span class="oga-recent-text oga-muted">${esc(t('unknown_place'))}</span>`) + '</span>';
  }

  function device(v, r) {
    const type = window.ogAnalyticsDevices.type(st.inst, r.type);
    const tip = [type.label, r.brand].filter(Boolean).join(' · ');
    return '<span class="oga-recent-cell">'
      + `<span class="oga-recent-type" tabindex="0" role="img" aria-label="${esc(tip)}" data-og-tooltip="${esc(tip)}">${type.icon}</span>`
      + (r.os_icon && r.os_icon[0] ? img('os', r.os_icon[0], r.os_icon[1], r.os) : '')
      + (r.browser_icon && r.browser_icon[0] ? img('browsers', r.browser_icon[0], r.browser_icon[1], r.browser) : '')
      + `<span class="oga-recent-text oga-muted">${esc(r.browser !== 'Unknown' ? r.browser : r.os)}</span></span>`;
  }

  function source(v, r) {
    const name = r.source === '' ? t('direct') : (r.app ? r.source.slice(4) : r.source);
    const fav = r.source_favicon ? `<img class="oga-list-ico oga-favicon" src="${esc(r.source_favicon)}" alt="" loading="lazy">` : '';
    return '<span class="oga-recent-cell">' + (r.source_icon ? img('sources', r.source_icon, r.source_mono, name) : fav || LINK)
      + `<span class="oga-recent-text">${esc(name)}</span>` + (r.app ? '<span class="oga-app-mark" aria-hidden="true"></span>' : '') + '</span>';
  }

  const duration = (v, r) => r.bounce ? `<span class="oga-muted">${esc(t('bounce'))}</span>` : esc(fmtDur(r.duration));

  function kind(v, r) {
    const n = r.visit_n || 1;
    return `<span class="oga-recent-kind${n === 1 ? ' is-new' : ''}">${esc(t(n === 1 ? 'visit_first' : 'visit_nth').replace('%s', n))}</span>`;
  }

  const none = '<span class="oga-muted">—</span>';
  const page = (v) => (v && v.path ? `<span class="oga-recent-text" title="${esc(v.title || v.path)}">${esc(v.path)}</span>` : none);
  const text = (v) => (v ? esc(v) : none);
  const langNames = new Map();
  function langName(v) {
    if (!v) return '';
    const ui = st.inst.lang === 'es' ? 'es' : 'en';
    try {
      if (!langNames.has(ui)) langNames.set(ui, new Intl.DisplayNames([ui], { type: 'language' }));
      const n = langNames.get(ui).of(v);
      return n ? n.charAt(0).toUpperCase() + n.slice(1) : v;
    } catch (e) { return v; }
  }
  const language = v => (v ? esc(langName(v)) : none);
  const logged = (v) => (v ? '<span class="oga-recent-kind is-new">✓</span>' : none);
  const browser = (v, r) => '<span class="oga-recent-cell">' + (r.browser_icon && r.browser_icon[0] ? img('browsers', r.browser_icon[0], r.browser_icon[1], r.browser) : GLOBE)
    + `<span class="oga-recent-text">${esc(r.browser)}</span></span>`;
  const os = (v, r) => '<span class="oga-recent-cell">' + (r.os_icon && r.os_icon[0] ? img('os', r.os_icon[0], r.os_icon[1], r.os) : GLOBE)
    + `<span class="oga-recent-text">${esc(r.os)}</span></span>`;
  const screen = (v) => (v ? esc(v + ' px') : none);

  const country = r => (r.cc && window.ogAnalyticsGeo ? window.ogAnalyticsGeo.country(st.inst, r.cc.toUpperCase(), r.cc) : '');
  const csvAt = v => v || '';
  const csvPlace = (v, r) => [r.city, r.region, country(r)].filter((x, i, a) => x && a.indexOf(x) === i).join(', ');
  const csvDevice = (v, r) => [window.ogAnalyticsDevices.type(st.inst, r.type).label, r.brand].filter(Boolean).join(' · ');
  const csvSource = (v, r) => (r.source === '' ? t('direct') : (r.app ? r.source.slice(4) : r.source));
  const csvDuration = (v, r) => {
    const s = Math.max(0, r.duration | 0);
    return Math.floor(s / 3600) + ':' + String(Math.floor(s % 3600 / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
  };
  const csvKind = (v, r) => r.visit_n || 1;
  const csvPage = v => (v && v.path) || '';
  const csvText = v => v || '';
  const csvLanguage = v => langName(v);
  const csvLogged = v => t(v ? 'yes' : 'no');
  const csvScreen = v => v || '';

  function mount(inst, box) {
    st = { inst, box, period: null };
    const pull = () => OG.table.reload(TABLE);
    return {
      load(next, fresh) {
        const first = !st.period;
        st.period = next;
        if (first && !window.ogAnalyticsApi.extra()) return Promise.resolve();
        return pull();
      },
      refresh() {
        const e = OG.table._reg && OG.table._reg[TABLE];
        if (!st.period || !box.isConnected || (e && e.pg && e.pg.page > 1)) return;
        OG.table.reload(TABLE, { quiet: true, keepPage: true });
      },
    };
  }

  function bind(inst) { if (!st.inst) st.inst = inst; }

  return { mount, load, exportRows, time, when, place, device, source, duration, kind, bind, page, text, language, logged, browser, os, screen,
    csvAt, csvPlace, csvDevice, csvSource, csvDuration, csvKind, csvPage, csvText, csvLanguage, csvLogged, csvScreen };
  }
  return { create };
})();

window.ogAnalyticsVisitorsRecent = window.ogAnalyticsVisitorsTable.create({ table: 'visitors-recent-table' });
window.ogAnalyticsVisitorsBuildTable = window.ogAnalyticsVisitorsTable.create({ table: 'visitors-build-table' });
