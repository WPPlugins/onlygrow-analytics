window.ogAnalyticsReportEntryPagesBuild = window.ogAnalyticsBuildReport.create({
  report: 'entry-pages-build',
  builder: 'oga-build-entry-pages',
  intro: 'entry_intro',
  eyes: 'entry-pages',
  layout: {
    bar: { text: '', period: true },
    rows: [
      { cols: 1, cells: [[{ el: 'summary', opts: { cards: ['visits', 'bounce_rate', 'pages_per_visit'], labels: { visits: 'reports.entry.entries' } } }]] },
      { cols: 1, cells: [[{ el: 'chart', opts: { metric: 'visits', palette: '', label: 'reports.entry.entries' } }]] },
      { cols: 1, cells: [[{ el: 'table_entry' }]] },
      { cols: 2, cells: [[{ el: 'list_sources', opts: ['channels'] }], [{ el: 'list_sources', opts: ['sources'] }]] },
      { cols: 2, cells: [[{ el: 'list_geo', opts: ['countries'] }], []] },
    ],
  },
});
