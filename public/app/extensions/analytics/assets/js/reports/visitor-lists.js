window.ogAnalyticsVisitorLists = (() => {
  const names = new Map();
  function language(inst, code) {
    const lang = inst.lang === 'es' ? 'es' : 'en';
    try {
      if (!names.has(lang)) names.set(lang, new Intl.DisplayNames([lang], { type: 'language' }));
      const name = names.get(lang).of(code);
      return name ? name.charAt(0).toUpperCase() + name.slice(1) : code;
    } catch (e) { return code; }
  }

  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  return window.ogAnalyticsListWidget.create({
    endpoint: 'stats/visitors',
    i18n: 'visitor_lists',
    detail: 'analytics/details/devices',
    search: 'local',
    row: (r, inst, list) => {
      const t = key => inst.t('{{analytics.visitor_lists.' + key + '}}');
      if (list === 'top') {
        const cc = r.cc ? r.cc.toUpperCase() : '';
        const country = cc && window.ogAnalyticsGeo ? window.ogAnalyticsGeo.country(inst, cc, cc) : '';
        const icon = cc
          ? `<img class="oga-list-ico" src="${inst.extPath('analytics', 'assets/img/flags/' + r.cc + '.svg')}" alt="" title="${esc(country)}" loading="lazy">`
          : '<svg class="oga-list-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>';
        const where = r.city || country || t('unknown_place');
        const tech = [r.browser, r.os].filter(x => x && x !== 'Unknown').join(' · ');
        const visits = r.visits === 1 ? t('visit_one') : t('visits_n').replace('%s', r.visits);
        return { key: r.key, label: [where, tech].filter(Boolean).join(' · '), icon, badge: `<span class="oga-list-badge">${esc(visits)}</span>` };
      }
      if (list === 'languages') {
        return { key: r.key, label: r.key === 'unknown' ? t('unknown') : language(inst, r.key) };
      }
      return { key: r.key, label: (r.key === '1' ? t('freq_once') : t('freq_times').replace('%s', r.key)) };
    },
  });
})();
