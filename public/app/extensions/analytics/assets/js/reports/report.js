window.ogAnalyticsReport = (() => {
  const MAX_DAYS = 366;
  const early = new WeakMap();
  const ownOf = (view) => { const d = view && view.querySelector('[data-oga-report]'); return (d && d._ogaOwn) || null; };

  function create(cfg) {
    const pieces = new WeakMap();
    const tag = '[OG Analytics] ' + cfg.report;

    function reload(own, period, fresh) {
      own.period = period;
      own.dyn = own.dyn.filter(p => p.box.isConnected);
      own.list = own.list.filter(p => !p.box || p.box.isConnected);
      own.list.forEach(p => p.load(period, fresh));
      if (own.hb) own.hb.restart();
    }

    async function range(inst, group, own) {
      const btn = group && group.querySelector('[data-value="custom"]');
      if (!btn) return;
      await OG.core.components.ensure('date-range');
      if (!btn.isConnected) return;
      own.btn  = btn;
      own.icon = btn.innerHTML;
      let prev = null;
      OG.dateRange.attach(btn, {
        inst, maxDays: MAX_DAYS, compact: true, align: 'right', value: { preset: 'last7' },
      firstDay: window.ogAnalyticsFormat.weekStart(inst),
        onOpen:   () => { prev = OG.buttonGroup.value(group); },
        onCancel: () => { if (prev && prev !== 'custom') OG.buttonGroup.set(group, prev); },
        onChange: (v, dr) => {
          OG.buttonGroup.set(group, 'custom');
          btn.innerHTML = own.icon + '<span>' + dr.label() + '</span>';
          reload(own, v.from + '_' + v.to);
        },
      });
    }

    async function mount(inst, el) {
      const chartBox = el.querySelector('.og-card--' + (cfg.stage || 'visits-chart'));
      const fixed = sel => [...el.querySelectorAll(sel)].find(x => !x.closest('.og-builder')) || null;
      const summaryBox = fixed('[data-oga-summary]');
      const dom = chartBox || summaryBox || fixed('.og-widgets');
      if (!dom || pieces.get(el)?.dom === dom) return;
      if (window.ogAnalyticsBars3d) el.style.setProperty('--og-analytics-plot-left', window.ogAnalyticsBars3d.PLOT_LEFT + 'px');
      const piece = (box, make) => {
        if (!box) return null;
        try { return make(box); } catch (e) { console.error(tag, e); return null; }
      };
      const chart = cfg.chart ? piece(chartBox, b => window.ogAnalyticsVisitsChart.mount(inst, b, cfg.chart)) : null;
      const scene = cfg.scene ? piece(chartBox, b => window[cfg.scene].stage(inst, b)) : null;
      const sum = piece(summaryBox, b => window.ogAnalyticsSummary.mount(inst, b, {
        ...(cfg.summary || {}),
        onChange: () => { if (chart) chart.refresh(); },
        onEye: name => { if (chart) chart.overlay(name); },
      }));
      const own_ = (map, sel) => Object.entries(map || {}).map(([id, g]) => piece(el.querySelector(sel + id), b => window[g].mount(inst, b)));
      const live = [sum, scene, ...own_(cfg.tables, '.og-card--'), ...own_(cfg.widgets, '.og-widget--')].filter(Boolean);
      const list = [chart, ...live].filter(Boolean);
      const own = { dom, list, hb: null, fquery: '', dyn: [], started: false };
      pieces.set(el, own);
      (early.get(el) || []).filter(p => p.box.isConnected).forEach(p => { own.dyn.push(p); own.list.push(p); });
      early.delete(el);
      dom.dataset.ogaReport = cfg.report;
      dom._ogaOwn = own;
      const group = el.querySelector('.og-btn-group');
      own.period = (group && OG.buttonGroup.value(group)) || 'today';
      window.ogAnalyticsApi.scope(dom, () => own.fquery);
      try {
        await OG.hooks.ready(inst);
        const ctx = {
          inst, el, report: cfg.report, blocks: cfg.blocks || [], group, chartBox,
          setQuery: (q) => { own.fquery = q || ''; reload(own, own.period, true); },
          initQuery: (q) => { own.fquery = q || ''; },
        };
        const own0 = window.ogAnalyticsReportFilters ? window.ogAnalyticsReportFilters.attach(ctx) : null;
        const wait = OG.hooks.apply('analytics:report', own0 ? [own0] : [], ctx);
        if (Array.isArray(wait) && wait.length) await Promise.all(wait);
      } catch (e) { console.error(tag, 'add-ons', e); }
      if (!dom.isConnected) return;
      own.started = true;
      own.list.forEach(p => p.load(own.period));
      range(inst, group, own).catch(e => console.error(tag, 'date range', e));

      if (!OG.Heartbeat) await OG.core.loader.script(OG.base + 'utils/heartbeat/heartbeat.js');
      if (!dom.isConnected) return;
      own.hb = new OG.Heartbeat({ alive: () => dom.isConnected });
      live.forEach(p => own.hb.add(() => p.refresh()));
      own.hb.add(() => own.dyn.forEach(p => { if (p.box.isConnected && p.kind !== 'chart' && p.refresh) p.refresh(); }));
    }

    function period(inst, group) {
      const own = pieces.get(group.closest('.og-view'));
      if (!own || group.dataset.value === 'custom') return;
      if (own.btn) own.btn.innerHTML = own.icon;
      reload(own, group.dataset.value);
    }

    return { mount, period };
  }

  function add(box, piece, kind = '') {
    const view = box.closest('.og-view');
    if (!view || !piece) return;
    const p = { ...piece, box, kind };
    const own = ownOf(view);
    if (!own) { early.set(view, (early.get(view) || []).concat(p)); return; }
    own.dyn = own.dyn.filter(x => x.box.isConnected).concat(p);
    own.list = own.list.filter(x => !x.box || x.box.isConnected).concat(p);
    if (own.started) p.load(own.period);
  }
  function each(box, kind, fn) {
    const view = box.closest('.og-view');
    const own = ownOf(view);
    (own ? own.dyn : (view && early.get(view)) || []).forEach(p => { if (p.kind === kind && p.box.isConnected) fn(p); });
  }

  return { create, add, each };
})();
