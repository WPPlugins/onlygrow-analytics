window.ogAnalyticsSources = window.ogAnalyticsListWidget.create({
  endpoint: 'stats/sources',
  i18n: 'sources',
  detail: 'analytics/details/sources',
  search: 'local',
  row: (r, inst, list) => {
    const t = key => inst.t('{{analytics.sources.' + key + '}}');
    if (list === 'channels') return { key: r.key, label: t('ch_' + r.key) };
    const link = '<svg class="oga-list-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.5 1.5"/><path d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.5-1.5"/></svg>';
    const icon = r.icon
      ? `<img class="oga-list-ico${r.mono ? ' is-mono' : ''}" src="${inst.extPath('analytics', 'assets/img/sources/' + r.icon + '.svg')}" alt="" loading="lazy">`
      : r.favicon ? `<img class="oga-list-ico oga-favicon" src="${r.favicon}" alt="" loading="lazy" referrerpolicy="no-referrer">` : link;
    if (r.app) return { key: r.key, label: r.key.slice(4), icon, badge: '<span class="oga-app-mark" aria-hidden="true"></span>' };
    return { key: r.key, label: r.key === '' ? t('direct') : r.key, icon };
  },
});
