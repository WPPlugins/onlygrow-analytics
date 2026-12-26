window.ogAnalyticsReportPagesBuild = window.ogAnalyticsBuildReport.create({
  report: 'pages-build',
  builder: 'oga-build-pages',
  intro: 'pages_intro',
  blocks: ['wordpress'],
  eyes: 'pages',
  layout: {
    bar: { text: '', period: true },
    rows: [
      { cols: 1, cells: [[{ el: 'summary', opts: ['views', 'avg_duration', 'bounce_rate'] }]] },
      { cols: 1, cells: [[{ el: 'chart', opts: { metric: 'views', palette: '' } }]] },
      { cols: 1, cells: [[{ el: 'table_pages' }]] },
      { cols: 2, cells: [[{ el: 'list_pages', opts: ['entry'] }], [{ el: 'list_pages', opts: ['exit'] }]] },
      { cols: 2, cells: [[{ el: 'list_pages', opts: ['notfound'] }], []] },
    ],
  },
});
