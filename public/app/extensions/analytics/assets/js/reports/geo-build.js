window.ogAnalyticsReportGeoBuild = window.ogAnalyticsBuildReport.create({
  report: 'geo-build',
  builder: 'oga-build-geo',
  intro: 'geo_intro',
  blocks: ['location'],
  eyes: 'geo',
  layout: {
    bar: { text: '', period: true },
    rows: [
      { cols: 1, cells: [[{ el: 'summary', opts: ['visits', 'unique', 'avg_duration'] }]] },
      { cols: 1, cells: [[{ el: 'map' }]] },
      { cols: 1, cells: [[{ el: 'table_geo', opts: { group: 'countries', columns: true } }]] },
    ],
  },
});
