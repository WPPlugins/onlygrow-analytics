window.ogAnalyticsBuild.render.chart = function (inst, el, opts) {
  const B = window.ogAnalyticsBuild;
  const metric = B.opt(opts, 'metric') || 'unique';
  const palette = B.opt(opts, 'palette') || '';
  el.innerHTML = '<div class="og-card og-card--visits-chart oga-build-chart"><div class="oga-legend" data-oga-legend></div>'
    + '<div data-oga-chart></div><p class="oga-status" data-oga-status hidden></p></div>';
  const piece = window.ogAnalyticsVisitsChart.mount(inst, el.firstChild, {
    series: [B.opt(opts, 'label') ? [metric, 0, '{{analytics.' + B.opt(opts, 'label') + '}}'] : [metric, 0]], classic: true, palette,
    query: metric === 'unique' ? '&series=unique' : '',
  });
  window.ogAnalyticsReport.add(el, piece, 'chart');
};
