window.ogAnalyticsReportVisitorsBuild = window.ogAnalyticsBuildReport.create({
  report: 'visitors-build',
  builder: 'oga-build-visitors',
  intro: 'visitors_intro',
  eyes: 'visitors',
  layout: {
    bar: { text: '', period: true },
    rows: [
      { cols: 1, cells: [[{ el: 'summary', opts: ['unique', 'first', 'returning'] }]] },
      { cols: 1, cells: [[{ el: 'chart', opts: { metric: 'unique', palette: '' } }]] },
      { cols: 1, cells: [[{ el: 'visits', opts: { columns: true, download: true } }]] },
      { cols: 2, cells: [[{ el: 'list_visitors', opts: ['top'] }], [{ el: 'list_geo', opts: ['countries'] }]] },
      { cols: 2, cells: [[{ el: 'list_geo', opts: ['cities'] }], [{ el: 'list_tech', opts: ['os'] }]] },
      { cols: 2, cells: [[{ el: 'list_tech', opts: ['browsers'] }], [{ el: 'list_tech', opts: ['devices'] }]] },
      { cols: 2, cells: [[{ el: 'list_visitors', opts: ['languages'] }], [{ el: 'list_visitors', opts: ['frequency'] }]] },
    ],
  },
});
