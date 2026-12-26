window.ogAnalyticsPages = window.ogAnalyticsListWidget.create({
  endpoint: 'stats/pages',
  i18n: 'pages',
  detail: 'analytics/details/pages',
  row: r => ({ key: r.path, label: r.path, title: r.title || r.path }),
});
