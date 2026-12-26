window.ogAnalyticsBuild = (() => {
  const render = {};
  const t = (inst, k) => inst.t('{{analytics.build.' + k + '}}');
  const tr = (inst, k) => inst.t('{{analytics.' + k + '}}');

  const LISTS = {
    list_geo:      { global: 'ogAnalyticsGeo', i18n: 'geo', lists: ['countries', 'regions', 'cities'], icon: 'map-pin' },
    list_tech:     { global: 'ogAnalyticsDevices', i18n: 'devices', lists: ['os', 'browsers', 'devices'], icon: 'monitor' },
    list_sources:  { global: 'ogAnalyticsSources', i18n: 'sources', lists: ['sources', 'channels'], icon: 'link' },
    list_pages:    { global: 'ogAnalyticsPages', i18n: 'pages', lists: ['top', 'entry', 'exit', 'notfound'], icon: 'file-text' },
    list_visitors: { global: 'ogAnalyticsVisitorLists', i18n: 'visitor_lists', lists: ['top', 'languages', 'frequency'], icon: 'users' },
  };
  const TABLES = {
    table_geo:     { part: 'table-geo', id: 'geo', i18n: 'geo', lists: ['countries', 'regions', 'cities'], icon: 'map-pin' },
    table_tech:    { part: 'table-tech', id: 'devices', i18n: 'devices', lists: ['os', 'browsers', 'devices'], icon: 'monitor' },
    table_sources: { part: 'table-sources', id: 'sources', i18n: 'sources', lists: ['sources', 'channels'], icon: 'link' },
    table_pages:   { part: 'table-pages', id: 'pages', lists: [], icon: 'file-text', columns: false },
    table_entry:   { part: 'table-entry', id: 'entry', lists: [], icon: 'link', columns: false },
    table_content: { part: 'table-content', id: 'content', i18n: 'content', lists: ['category', 'post_tag', 'author'], icon: 'folder', taxonomies: true },
  };
  const CARDS = ['visits', 'views', 'unique', 'first', 'returning', 'online', 'avg_duration', 'pages_per_visit', 'bounce_rate'];

  function elements(inst) {
    const cardLabel = k => tr(inst, 'summary.' + (k === 'first' ? 'first_short' : k));
    const list = [
      { id: 'summary', label: t(inst, 'summary'), desc: t(inst, 'summary_desc'), icon: 'grid', category: 'data', fits: [1, 2, 3], render: 'ogAnalyticsBuild.render.summary',
        fields: [{ type: 'picker', name: 'cards', label: t(inst, 'cards'), multiple: true, marker: 'check', done: true, required: true,
          value: ['unique', 'first', 'returning'], options: CARDS.map(k => ({ value: k, label: cardLabel(k) })) }] },
      { id: 'chart', label: t(inst, 'chart'), desc: t(inst, 'chart_desc'), icon: 'bar-chart', category: 'charts', fits: [1, 2], render: 'ogAnalyticsBuild.render.chart',
        fields: [{ type: 'group', cols: 2, fields: [
          { type: 'select', name: 'metric', label: t(inst, 'metric'), value: 'unique',
            options: ['unique', 'visits', 'views'].map(k => ({ value: k, label: tr(inst, 'chart.' + k) })) },
          { type: 'select', name: 'palette', label: t(inst, 'palette'), value: '',
            options: [{ value: '', label: t(inst, 'palette_site') }].concat(['wordpress', 'sunset', 'ga4']
              .map(k => ({ value: k, label: tr(inst, 'settings.design.palette_' + k) }))) }] }] },
      { id: 'times', label: t(inst, 'times'), desc: t(inst, 'times_desc'), icon: 'clock', category: 'charts', fits: [1, 2], render: 'ogAnalyticsBuild.render.times',
        fields: [{ type: 'select', name: 'view', label: t(inst, 'times_view'), value: 'hours',
          options: ['hours', 'weekdays', 'grid'].map(k => ({ value: k, label: tr(inst, 'times.title_' + k) })) }] },
      { id: 'map', label: t(inst, 'map'), desc: t(inst, 'map_desc'), icon: 'globe', category: 'charts', fits: [1, 2], max: 1, render: 'ogAnalyticsBuild.render.map' },
      { id: 'device_cards', label: t(inst, 'device_cards'), desc: t(inst, 'device_cards_desc'), icon: 'smartphone', category: 'charts', fits: [1, 2], max: 1,
        render: 'ogAnalyticsBuild.render.device_cards' },
      { id: 'channel_cards', label: t(inst, 'channel_cards'), desc: t(inst, 'channel_cards_desc'), icon: 'signpost', category: 'charts', fits: [1, 2], max: 1,
        render: 'ogAnalyticsBuild.render.channel_cards' },
      { id: 'content_cards', label: t(inst, 'content_cards'), desc: t(inst, 'content_cards_desc'), icon: 'layers', category: 'charts', fits: [1, 2], max: 1,
        render: 'ogAnalyticsBuild.render.content_cards' },
      { id: 'visits', label: t(inst, 'visits'), desc: t(inst, 'visits_desc'), icon: 'list', category: 'data', fits: [1], max: 1, render: 'ogAnalyticsBuild.render.visits',
        fields: [{ type: 'checkbox', name: 'columns', label: t(inst, 'columns_button'), value: true },
          { type: 'checkbox', name: 'download', label: t(inst, 'download_button'), value: true }] },
    ];
    Object.entries(LISTS).forEach(([id, l]) => list.push({
      id, label: t(inst, id), desc: t(inst, 'list_desc'), icon: l.icon, category: 'lists', fits: [1, 2, 3], render: 'ogAnalyticsBuild.render.list',
      fields: [{ type: 'picker', name: 'tabs', label: t(inst, 'tabs'), multiple: true, marker: 'check', done: true, required: true, value: [l.lists[0]],
        options: l.lists.map(x => ({ value: x, label: tr(inst, l.i18n + '.tab_' + x) })) }],
    }));
    Object.entries(TABLES).forEach(([id, x]) => list.push({
      id, label: t(inst, id), desc: t(inst, 'table_desc'), icon: x.icon, category: 'data', fits: [1], max: 1, render: 'ogAnalyticsBuild.render.table',
      fields: x.lists.length ? [{ type: 'group', cols: 2, fields: [
        { type: 'select', name: 'group', label: t(inst, 'table_group'), value: x.lists[0],
          options: x.lists.map(v => ({ value: v, label: tr(inst, x.i18n + '.tab_' + v) })) },
        { type: 'checkbox', name: 'columns', label: t(inst, 'columns_button'), value: true }] }] : undefined,
    }));
    list.push({ id: 'text', label: t(inst, 'text'), desc: t(inst, 'text_desc'), icon: 'edit', category: 'other', fits: [1, 2, 3], render: 'ogAnalyticsBuild.render.text',
      fields: [{ type: 'textarea', name: 'text', label: t(inst, 'text'), required: true }] });
    return window.OG && OG.hooks ? OG.hooks.apply('analytics:build_elements', list, { inst }) : list;
  }

  const categories = inst => [{ id: 'data', label: t(inst, 'cat_data') }, { id: 'charts', label: t(inst, 'cat_charts') },
    { id: 'lists', label: t(inst, 'cat_lists') }, { id: 'other', label: t(inst, 'cat_other') }];

  const opt = (opts, key) => (opts && typeof opts === 'object' && !Array.isArray(opts) ? opts[key] : opts);

  const parts = {};
  const json = (inst, part) => parts[part] || (parts[part] = OG.core.loader.json(inst.extPath('analytics', 'views/build/' + part + '.json'), inst.version)
    .catch((e) => { delete parts[part]; throw e; }));
  const translate = (inst, v) => (typeof v === 'string' ? v.replace(/\{\{[^}]+\}\}/g, m => inst.t(m))
    : Array.isArray(v) ? v.map(x => translate(inst, x)) : v && typeof v === 'object' ? Object.fromEntries(Object.entries(v).map(([k, x]) => [k, translate(inst, x)])) : v);
  async function card(inst, part) {
    return translate(inst, JSON.parse(JSON.stringify(await json(inst, part) || {})));
  }
  function noExport(c) {
    const bar = c.children && c.children[0];
    if (bar && bar.right) bar.right = bar.right.filter(b => b.icon !== 'download');
    const dt = (c.children || []).find(x => x.type === 'datatable');
    if (dt) delete dt.export;
    return c;
  }
  function noColumns(c) {
    const bar = c.children && c.children[0];
    if (bar && bar.right) bar.right = bar.right.filter(b => b.icon !== 'columns');
    const dt = (c.children || []).find(x => x.type === 'datatable');
    if (dt) delete dt.columnPicker;
    return c;
  }

  return { elements, categories, render, LISTS, TABLES, opt, card, noColumns, noExport };
})();
