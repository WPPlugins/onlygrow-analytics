window.ogAnalyticsDashboard = (() => {
  const pieces = new WeakMap();
  const MAX_DAYS = 366;

  function reload(own, period) {
    own.list.forEach(p => p.load(period));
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
    const chart = el.querySelector('.og-card--visits-chart');
    const summary = el.querySelector('[data-oga-summary]');
    const pagesBox = el.querySelector('.og-widget--pages');
    const sourcesBox = el.querySelector('.og-widget--sources');
    const devicesBox = el.querySelector('.og-widget--devices');
    const geoBox = el.querySelector('.og-widget--geo');
    const onlineBox = el.querySelector('.og-card--online-visitors');
    const dom = chart || summary;
    if (pieces.get(el)?.dom === dom) return;
    el.style.setProperty('--og-analytics-plot-left', window.ogAnalyticsBars3d.PLOT_LEFT + 'px');
    const piece = (box, make) => {
      if (!box) return null;
      try { return make(box); } catch (e) { console.error('[OG Analytics] dashboard', e); return null; }
    };
    const visits  = piece(chart, b => window.ogAnalyticsVisitsChart.mount(inst, b));
    const pages   = piece(pagesBox, b => window.ogAnalyticsPages.mount(inst, b));
    const sources = piece(sourcesBox, b => window.ogAnalyticsSources.mount(inst, b));
    const devices = piece(devicesBox, b => window.ogAnalyticsDevices.mount(inst, b));
    const geo     = piece(geoBox, b => window.ogAnalyticsGeo.mount(inst, b));
    const geoMap  = piece(geoBox, b => window.ogAnalyticsGeoMap.mount(inst, b));
    const online  = piece(onlineBox, b => window.ogAnalyticsOnlineVisitors.mount(inst, b));
    piece(el.querySelector('[data-oga-health]'), b => window.ogAnalyticsHealth.mount(inst, b));
    const sum     = piece(summary, b => window.ogAnalyticsSummary.mount(inst, b, {
      onChange: keys => { if (visits && keys.some(k => k !== 'online')) visits.refresh(); },
      onEye: name => { if (visits && visits.overlay) visits.overlay(name); },
    }));
    const list = [visits, sum, pages, sources, devices, geoMap, geo].filter(Boolean);
    const own = { dom, list, hb: null };
    pieces.set(el, own);

    const group = el.querySelector('.og-btn-group');
    const period = (group && OG.buttonGroup.value(group)) || 'today';
    list.forEach(p => p.load(period));
    range(inst, group, own).catch(e => console.error('[OG Analytics] date range', e));

    if (!OG.Heartbeat) await OG.core.loader.script(OG.base + 'utils/heartbeat/heartbeat.js');
    if (!dom.isConnected) return;
    own.hb = new OG.Heartbeat({ alive: () => dom.isConnected });
    if (sum) own.hb.add(() => sum.refresh());
    if (online) own.hb.add(() => online.refresh());
    if (pages) own.hb.add(() => pages.refresh());
    if (sources) own.hb.add(() => sources.refresh());
    if (devices) own.hb.add(() => devices.refresh());
    if (geo) own.hb.add(() => geo.refresh());
    if (geoMap) own.hb.add(() => geoMap.refresh());
  }

  function period(inst, group) {
    const own = pieces.get(group.closest('.og-view'));
    if (!own || group.dataset.value === 'custom') return;
    if (own.btn) own.btn.innerHTML = own.icon;
    reload(own, group.dataset.value);
  }

  return { mount, period };
})();
