window.ogAnalyticsBuild.render.visits = async function (inst, el, opts) {
  const B = window.ogAnalyticsBuild;
  const on = k => B.opt(opts, k) !== false && B.opt(opts, k) !== '';
  const c = await B.card(inst, 'visits');
  if (!c.children) return;
  if (!on('columns')) B.noColumns(c);
  if (!on('download')) B.noExport(c);
  await OG.core.render.node(c, el, inst);
  const box = el.querySelector('.og-card--visitors-build');
  if (box) window.ogAnalyticsReport.add(el, window.ogAnalyticsVisitorsBuildTable.mount(inst, box));
};
