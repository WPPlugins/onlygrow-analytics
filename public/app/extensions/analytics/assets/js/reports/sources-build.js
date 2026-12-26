window.ogAnalyticsReportSourcesBuild = window.ogAnalyticsBuildReport.create({
  report: 'sources-build',
  builder: 'oga-build-sources',
  intro: 'sources_intro',
  blocks: ['sources'],
  eyes: 'sources-build',
  layout: {
    bar: { text: '', period: true },
    rows: [
      { cols: 1, cells: [[{ el: 'summary', opts: ['visits', 'unique', 'avg_duration'] }]] },
      { cols: 1, cells: [[{ el: 'channel_cards' }]] },
      { cols: 1, cells: [[{ el: 'table_sources', opts: { group: 'sources', columns: true } }]] },
      { cols: 2, cells: [[{ el: 'list_pages', opts: ['entry'] }], [{ el: 'list_geo', opts: ['countries'] }]] },
    ],
  },
});
