window.ogAnalyticsGeo = (() => {
  const names = new Map();
  function country(inst, cc, fallback = '') {
    if (!/^[A-Z]{2}$/.test(cc || '')) return fallback;
    const lang = inst.lang === 'es' ? 'es' : 'en';
    try {
      if (!names.has(lang)) names.set(lang, new Intl.DisplayNames([lang], { type: 'region' }));
      return names.get(lang).of(cc) || fallback || cc;
    } catch (e) { return fallback || cc; }
  }
  const flag = (inst, r) => r.flag
    ? `<img class="oga-list-ico oga-flag" src="${inst.extPath('analytics', 'assets/img/flags/' + r.cc.toLowerCase() + '.svg')}" alt="" loading="lazy">`
    : '<svg class="oga-list-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>';

  const widget = window.ogAnalyticsListWidget.create({
    endpoint: 'stats/geo',
    i18n: 'geo',
    detail: 'analytics/details/geo',
    search: list => (list === 'countries' ? 'local' : 'server'),
    empty: (inst) => {
      const n = [].concat(inst.config.notices || []).find(x => x && x.id === 'analytics-geo');
      if (!n) return null;
      const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
      if (n.loading) return `<p class="oga-list-empty">${esc(inst.t('{{analytics.geo.empty_downloading}}'))}</p>`;
      return `<p class="oga-list-empty">${esc(inst.t('{{analytics.geo.empty_nodb}}'))}</p>`
        + `<p class="oga-list-empty"><button type="button" class="og-btn og-btn-primary og-btn-sm" data-oga-geo-download>${esc(inst.t('{{analytics.notices.geo_download}}'))}</button></p>`;
    },
    row: (r, inst, list) => {
      if (list === 'countries') {
        const label = r.cc ? country(inst, r.cc, r.name) : inst.t('{{analytics.geo.unknown}}');
        return { key: r.key, label, icon: flag(inst, r) };
      }
      return { key: r.key, label: r.name, title: r.name + ', ' + country(inst, r.cc, r.cc), icon: flag(inst, r) };
    },
  });
  const expand = (inst, btn) => {
    const tab = btn.closest('.og-widget') && btn.closest('.og-widget').querySelector('.og-tab-btn.is-active');
    return tab && tab.dataset.tab === 'map' ? window.ogAnalyticsGeoMap.expand(inst, btn) : widget.expand(inst, btn);
  };
  return { ...widget, expand, country };
})();
