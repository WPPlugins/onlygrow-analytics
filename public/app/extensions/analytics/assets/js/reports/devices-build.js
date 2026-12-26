window.ogAnalyticsReportDevicesBuild = window.ogAnalyticsBuildReport.create({
  report: 'devices-build',
  builder: 'oga-build-devices',
  intro: 'devices_intro',
  blocks: ['tech'],
  eyes: 'devices',
  layout: {
    bar: { text: '', period: true },
    rows: [
      { cols: 1, cells: [[{ el: 'summary', opts: ['visits', 'unique', 'avg_duration'] }]] },
      { cols: 1, cells: [[{ el: 'device_cards' }]] },
      { cols: 1, cells: [[{ el: 'table_tech', opts: { group: 'os', columns: true } }]] },
    ],
  },
});
