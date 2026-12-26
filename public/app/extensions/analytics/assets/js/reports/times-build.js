window.ogAnalyticsReportTimesBuild = window.ogAnalyticsBuildReport.create({
  report: 'times-build',
  builder: 'oga-build-times',
  intro: 'times_intro',
  blocks: [],
  eyes: 'times-build',
  layout: {
    bar: { text: '', period: true },
    rows: [
      { cols: 1, cells: [[{ el: 'summary', opts: ['visits', 'unique', 'avg_duration'] }]] },
      { cols: 1, cells: [[{ el: 'times', opts: { view: 'hours' } }]] },
      { cols: 2, cells: [[{ el: 'times', opts: { view: 'weekdays' } }], [{ el: 'times', opts: { view: 'grid' } }]] },
      { cols: 2, cells: [[{ el: 'list_pages', opts: ['top'] }], [{ el: 'list_sources', opts: ['sources'] }]] },
    ],
  },
});
