window.ogAnalyticsBuild.render.table = async function (inst, el, opts, ctx) {
  const B = window.ogAnalyticsBuild;
  const x = B.TABLES[ctx.def.id];
  if (!x) return;
  const v = x.id;
  const G = 'ogAnalytics' + v[0].toUpperCase() + v.slice(1);
  const c = await B.card(inst, x.part);
  if (!c.children) return;
  if (B.opt(opts, 'columns') === false || B.opt(opts, 'columns') === '') B.noColumns(c);
  const group = B.opt(opts, 'group');
  const g = c.children[0] && (c.children[0].right || []).find(b => b.id === v + '-build-group');
  if (g && x.taxonomies && inst.config && Array.isArray(inst.config.taxonomies) && inst.config.taxonomies.length) {
    g.options = inst.config.taxonomies.map(t => ({ value: t.value, label: t.label }))
      .concat({ value: 'author', label: inst.t('{{analytics.content.tab_author}}') });
  }
  if (g && x.lists.includes(group)) g.value = group;
  await OG.core.render.node(c, el, inst);
  const box = el.querySelector('.og-card--' + v + '-build-table');
  if (box) window.ogAnalyticsReport.add(el, window[G + 'BuildTable'].mount(inst, box));
};
