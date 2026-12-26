window.ogAnalyticsListTable = (() => {
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function create(cfg) {
    const lists = () => (typeof cfg.lists === 'function' ? cfg.lists(st.inst) : cfg.lists);
    let st = { inst: null, box: null, period: null, visits: 0, list: null };

    const list = () => {
      const g = document.getElementById(cfg.group);
      const v = g && window.OG && OG.buttonGroup ? OG.buttonGroup.value(g) : st.list;
      const all = lists();
      return all.includes(v) ? v : all[0];
    };

    async function load(inst, node, pg) {
      if (!st.inst) st.inst = inst;
      const period = st.period || window.ogAnalyticsListTable.period(cfg) || 'today';
      const p = pg || { page: 1, perPage: 15 };
      const sort = p.sort ? '&sort=' + encodeURIComponent(p.sort.key) + '&dir=' + p.sort.dir : '';
      st.list = list();
      const uniq = (p.columns && p.columns.includes('visitors') ? '&visitors=1' : '')
        + (p.columns && (p.columns.includes('g_visits') || p.columns.includes('g_views')) ? '&growth=1' : '');
      const res = await window.ogAnalyticsApi.get(st.inst, cfg.endpoint + '?list=' + st.list + '&cols=1&period=' + encodeURIComponent(period)
        + '&page=' + p.page + '&limit=' + p.perPage + sort + uniq);
      st.visits = (res && res.visits) || 0;
      return res;
    }


    function label(v, r) {
      if (cfg.label) {
        const go = goBtn(r);
        return go ? `<span class="oga-lt-with-go">${cfg.label(st.inst, r, st.list)}${go}</span>` : cfg.label(st.inst, r, st.list);
      }
      const x = window[cfg.widget].row(r, st.inst, st.list);
      return `<span class="oga-lt-cell">${x.icon || '<span class="oga-lt-noicon" aria-hidden="true"></span>'}`
        + `<span class="oga-lt-text"><span class="oga-lt-name">${esc(x.label)}</span></span>${x.badge || ''}</span>`;
    }
    const GO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
      + '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
    function goBtn(r) {
      const id = cfg.go && cfg.rowFilter && cfg.rowFilter[st.list];
      if (!id) return '';
      const tip = st.inst.t('{{' + cfg.go.tip + '_' + id + '}}');
      return `<button type="button" class="oga-lt-go" data-oga-go="${esc(r.key)}" aria-label="${esc(tip)}" data-og-tooltip="${esc(tip)}">${GO}</button>`;
    }
    const n = v => esc(window.ogAnalyticsFormat.number(st.inst).format(v));
    const pct = x => esc(window.ogAnalyticsFormat.number(st.inst, { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(x) + ' %');
    const share = (v, r) => (st.visits ? pct(r.n / st.visits * 100) : '<span class="oga-detail-none">—</span>');
    const metric = (v, r, col) => window.ogAnalyticsDetails.fmt(st.inst, col.key, r);
    const channel = v => (v ? esc(st.inst.t('{{analytics.sources.ch_' + v + '}}')) : '<span class="oga-detail-none">—</span>');

    function group() {
      if (st.box && st.box.isConnected) OG.table.reload(cfg.table);
    }

    function mount(inst, box) {
      st = { inst, box, period: null, visits: st.visits, list: null };
      st.list = list();
      if (cfg.rowFilter && !box._ogaRowFilter) {
        box._ogaRowFilter = true;
        box.classList.add('oga-lt-clickable');
        box.addEventListener('click', (e) => {
          const tr = e.target.closest('tbody tr');
          const id = cfg.rowFilter[st.list];
          const go = e.target.closest('[data-oga-go]');
          if (go && id && cfg.go) {
            const per = st.period || window.ogAnalyticsListTable.period(cfg) || 'today';
            location.hash = '#/' + cfg.go.view + '/filter/' + id + '/' + encodeURIComponent(go.getAttribute('data-oga-go')) + '/' + encodeURIComponent(per);
            return;
          }
          const entry = OG.table._reg[cfg.table];
          if (!tr || !id || !entry || e.target.closest('a, button')) return;
          const row = ((entry.raw && entry.raw.rows) || [])[[...tr.parentElement.children].indexOf(tr)];
          if (row && window.ogAnalyticsReportFilters) window.ogAnalyticsReportFilters.toggle(box.closest('.og-view'), id, String(row.key));
        });
      }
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

    function csvLabel(v, r) {
      if (cfg.text) return cfg.text(st.inst, r, st.list);
      if (cfg.label === window.ogAnalyticsListTable.place) {
        const geo = window.ogAnalyticsGeo;
        if (st.list === 'countries') return r.cc ? geo.country(st.inst, r.cc, r.name) : st.inst.t('{{analytics.geo.unknown}}');
        return [r.name, geo.country(st.inst, r.cc, r.cc)].filter(Boolean).join(', ');
      }
      return window[cfg.widget].row(r, st.inst, st.list).label;
    }
    const csvN = (v, r) => r.n;
    const csvShare = (v, r) => (st.visits ? Math.round(r.n / st.visits * 1000) / 10 : '');
    const csvMetric = (v, r, col) => window.ogAnalyticsDetails.raw(col.key, r);
    const csvChannel = v => (v ? st.inst.t('{{analytics.sources.ch_' + v + '}}') : '');

    return { mount, load, group, label, n, share, metric, channel, csvLabel, csvN, csvShare, csvMetric, csvChannel };
  }

  function place(inst, r, list) {
    const geo = window.ogAnalyticsGeo;
    const flag = r.flag
      ? `<img class="oga-list-ico oga-flag" src="${inst.extPath('analytics', 'assets/img/flags/' + r.cc.toLowerCase() + '.svg')}" alt="" loading="lazy">`
      : '<span class="oga-lt-noicon is-flag" aria-hidden="true"></span>';
    if (list === 'countries') {
      const name = r.cc ? geo.country(inst, r.cc, r.name) : inst.t('{{analytics.geo.unknown}}');
      return `<span class="oga-lt-cell">${flag}<span class="oga-lt-text"><span class="oga-lt-name">${esc(name)}</span></span></span>`;
    }
    return `<span class="oga-lt-cell">${flag}<span class="oga-lt-text"><span class="oga-lt-name">${esc(r.name)}</span>`
      + `<span class="oga-lt-sub">${esc(geo.country(inst, r.cc, r.cc))}</span></span></span>`;
  }

  function period(cfg) {
    if (!window.OG || !OG.buttonGroup) return '';
    const view = document.getElementById(cfg.table)?.closest('.og-view');
    const g = cfg.period ? document.getElementById(cfg.period) : view && view.querySelector('.og-btn-group');
    return g ? OG.buttonGroup.value(g) : '';
  }

  return { create, place, period };
})();

window.ogAnalyticsGeoBuildTable = window.ogAnalyticsListTable.create({ table: 'geo-build-table-dt', endpoint: 'stats/geo',
  group: 'geo-build-group', lists: ['countries', 'regions', 'cities'], label: window.ogAnalyticsListTable.place });
window.ogAnalyticsSourcesBuildTable = window.ogAnalyticsListTable.create({ table: 'sources-build-table-dt', endpoint: 'stats/sources',
  group: 'sources-build-group', lists: ['sources', 'channels'], widget: 'ogAnalyticsSources' });
window.ogAnalyticsDevicesBuildTable = window.ogAnalyticsListTable.create({ table: 'devices-build-table-dt', endpoint: 'stats/devices',
  group: 'devices-build-group', lists: ['os', 'browsers', 'devices'], widget: 'ogAnalyticsDevices' });
window.ogAnalyticsContentBuildTable = window.ogAnalyticsListTable.create({ table: 'content-build-table-dt', endpoint: 'stats/content',
  group: 'content-build-group',
  lists: inst => ((inst && inst.config && inst.config.taxonomies) || [{ value: 'category' }, { value: 'post_tag' }]).map(x => x.value).concat('author'),
  label: (inst, r) => `<span class="oga-lt-cell"><span class="oga-lt-text"><span class="oga-lt-name">${String(r.name).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))}</span></span></span>`,
  text: (inst, r) => r.name,
  rowFilter: { category: 'category', post_tag: 'tag', author: 'author' },
  go: { view: 'visitors', tip: 'analytics.reports.content.go' } });
