window.ogAnalyticsPageTable = (() => {
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const OPEN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14 21 3"/></svg>';
  const LINK = '<svg class="oga-list-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.5 1.5"/><path d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.5-1.5"/></svg>';

  function create(cfg) {
    let st = { inst: null, box: null, period: null, visits: 0 };
    const t = key => st.inst.t('{{analytics.reports.pages.' + key + '}}');

    async function load(inst, node, pg) {
      if (!st.inst) st.inst = inst;
      const g = cfg.periodId ? document.getElementById(cfg.periodId) : document.getElementById(cfg.table)?.closest('.og-view')?.querySelector('.og-btn-group');
      const period = st.period || (g && window.OG && OG.buttonGroup && OG.buttonGroup.value(g)) || 'today';
      const p = pg || { page: 1, perPage: 15 };
      const sort = p.sort ? '&sort=' + encodeURIComponent(p.sort.key) + '&dir=' + p.sort.dir : '';
      const uniq = (p.columns && p.columns.includes('visitors') ? '&visitors=1' : '')
        + (p.columns && (p.columns.includes('g_visits') || p.columns.includes('g_views')) ? '&growth=1' : '');
      const res = await window.ogAnalyticsApi.get(st.inst, 'stats/pages?list=' + cfg.list + '&cols=1&period=' + encodeURIComponent(period)
        + '&page=' + p.page + '&limit=' + p.perPage + sort + uniq);
      st.visits = (res && res.visits) || 0;
      return res;
    }


    function page(v, r) {
      const title = r.title && r.title !== r.path ? r.title : '';
      const link = r.url ? `<a class="oga-page-open" href="${esc(r.url)}" target="_blank" rel="noopener" title="${esc(t('open'))}" aria-label="${esc(t('open'))}">${OPEN}</a>` : '';
      return `<span class="oga-page-cell"><span class="oga-page-text">${title ? `<span class="oga-page-title">${esc(title)}</span>` : ''}`
        + `<span class="oga-page-path${title ? '' : ' is-only'}">${esc(r.path)}</span></span>${link}</span>`;
    }
    function type(v, r) {
      if (r.not_found && r.not_found * 2 >= r.views) return `<span class="oga-page-404">${esc(t('type_404'))}</span>`;
      if (r.type) return esc(r.type);
      if (r.path === '/') return esc(t('type_home'));
      return '<span class="oga-muted">—</span>';
    }
    const n = (v) => esc(window.ogAnalyticsFormat.number(st.inst).format(v));
    const pct = x => esc(window.ogAnalyticsFormat.number(st.inst, { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(x) + ' %');
    const share = (v, r) => (st.visits ? pct(r.n / st.visits * 100) : '<span class="oga-muted">—</span>');
    const metric = (v, r, col) => window.ogAnalyticsDetails.fmt(st.inst, col.key, r);
    const none = '<span class="oga-muted">—</span>';
    const text = v => (v ? esc(v) : none);
    function published(v) {
      if (!v) return none;
      const [y, m, d] = String(v).split('-').map(Number);
      return esc(new Date(y, m - 1, d).toLocaleDateString(st.inst.lang === 'es' ? 'es' : 'en-US', { day: 'numeric', month: 'short', year: 'numeric' }));
    }
    const comments = v => (v == null ? none : esc(window.ogAnalyticsFormat.number(st.inst).format(v)));

    function from(v, r) {
      const f = r.from;
      if (!f || !f.rows || !f.rows.length) return '<span class="oga-muted">—</span>';
      const img = (name, mono) => `<img class="oga-list-ico${mono ? ' is-mono' : ''}" src="${st.inst.extPath('analytics', 'assets/img/sources/' + name + '.svg')}" alt="" loading="lazy">`;
      const line = (label, x, icon, cls = '') => `<span class="oga-from-item${cls}">${icon}<span class="oga-from-name">${esc(label)}</span>`
        + `<b>${pct(x / r.n * 100)}</b></span>`;
      const items = f.rows.map((s) => {
        const name = s.key === '' ? st.inst.t('{{analytics.reports.visitors.direct}}') : (s.app ? s.key.slice(4) : s.key);
        const fav = s.favicon ? `<img class="oga-list-ico oga-favicon" src="${s.favicon}" alt="" loading="lazy">` : '';
        return line(name, s.n, s.icon ? img(s.icon, s.mono) : fav || LINK);
      });
      if (f.others) items.push(line(t('others'), f.others, '<span class="oga-list-ico" aria-hidden="true"></span>', ' is-others'));
      return `<span class="oga-from">${items.join('')}</span>`;
    }

    function mount(inst, box) {
      st = { inst, box, period: null, visits: st.visits };
      return {
        load(next) {
          const first = !st.period;
          st.period = next;
          if (first && !window.ogAnalyticsApi.extra()) return Promise.resolve();
          return OG.table.reload(cfg.table);
        },
        refresh() {
          const e = OG.table._reg && OG.table._reg[cfg.table];
          if (!st.period || !box.isConnected || (e && e.pg && e.pg.page > 1)) return;
          OG.table.reload(cfg.table, { quiet: true, keepPage: true });
        },
      };
    }

    const csvPage = (v, r) => r.path || '';
    function csvType(v, r) {
      if (r.not_found && r.not_found * 2 >= r.views) return t('type_404');
      return r.type || (r.path === '/' ? t('type_home') : '');
    }
    const csvN = (v, r) => r.n;
    const csvShare = (v, r) => (st.visits ? Math.round(r.n / st.visits * 1000) / 10 : '');
    const csvMetric = (v, r, col) => window.ogAnalyticsDetails.raw(col.key, r);
    const csvText = v => v || '';
    const csvNum = v => (v == null ? '' : v);
    function csvFrom(v, r) {
      const f = r.from;
      if (!f || !f.rows || !f.rows.length || !r.n) return '';
      const name = s => (s.key === '' ? st.inst.t('{{analytics.reports.visitors.direct}}') : (s.app ? s.key.slice(4) : s.key));
      const part = (label, x) => label + ' ' + (Math.round(x / r.n * 1000) / 10) + ' %';
      return f.rows.map(s => part(name(s), s.n)).concat(f.others ? [part(t('others'), f.others)] : []).join('; ');
    }

    return { mount, load, page, type, n, share, metric, from, text, published, comments,
      csvPage, csvType, csvN, csvShare, csvMetric, csvText, csvNum, csvFrom };
  }

  return { create };
})();

window.ogAnalyticsPagesBuildTable = window.ogAnalyticsPageTable.create({ table: 'pages-build-table-dt', list: 'top', report: 'pages-build' });
window.ogAnalyticsEntryBuildTable = window.ogAnalyticsPageTable.create({ table: 'entry-build-table-dt', list: 'entry', report: 'entry-pages-build' });
