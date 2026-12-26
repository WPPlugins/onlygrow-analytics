window.ogAnalyticsReportContentBuild = window.ogAnalyticsBuildReport.create({
  report: 'content-build',
  builder: 'oga-build-content',
  intro: 'content_intro',
  blocks: ['wordpress'],
  eyes: 'content',
  layout: {
    bar: { text: '', period: true },
    rows: [
      { cols: 1, cells: [[{ el: 'summary', opts: ['views', 'unique', 'avg_duration'] }]] },
      { cols: 1, cells: [[{ el: 'content_cards' }]] },
      { cols: 1, cells: [[{ el: 'table_content', opts: { group: 'category', columns: true } }]] },
      { cols: 2, cells: [[{ el: 'list_pages', opts: ['top'] }], [{ el: 'list_sources', opts: ['sources'] }]] },
    ],
  },
});
