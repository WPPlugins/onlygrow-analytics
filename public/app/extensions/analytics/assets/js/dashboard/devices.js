window.ogAnalyticsDevices = (() => {
  const svg = d => `<svg class="oga-list-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const ICONS = {
    globe:   svg('<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>'),
    Desktop: svg('<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>'),
    Mobile:  svg('<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/>'),
    Tablet:  svg('<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M11 18h2"/>'),
    Bot:     svg('<rect x="4" y="8" width="16" height="12" rx="2"/><path d="M12 8V4M9 13h.01M15 13h.01"/>'),
    TV:      svg('<rect x="2" y="5" width="20" height="13" rx="2"/><path d="M7 21h10M8 2l4 3 4-3"/>'),
    Console: svg('<path d="M6 11h4M8 9v4M15 12h.01M18 10h.01"/><rect x="2" y="6" width="20" height="12" rx="6"/>'),
    Car:     svg('<path d="M5 17h14M3 13l2-6h14l2 6v4H3z"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/>'),
    Wearable: svg('<rect x="6" y="6" width="12" height="12" rx="3"/><path d="M9 6l1-4h4l1 4M9 18l1 4h4l1-4"/>'),
    Camera:  svg('<path d="M4 7h3l2-3h6l2 3h3a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="4"/>'),
    'Media player':  svg('<rect x="6" y="2" width="12" height="20" rx="2"/><circle cx="12" cy="14" r="3"/><path d="M10 6h4"/>'),
    'Smart display': svg('<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M9 20l3-4 3 4z"/>'),
    'Smart speaker': svg('<rect x="7" y="2" width="10" height="20" rx="3"/><circle cx="12" cy="14" r="3"/><path d="M12 6h.01"/>'),
    Peripheral: svg('<rect x="2" y="7" width="20" height="10" rx="2"/><path d="M6 11h.01M10 11h.01M14 11h.01M18 11h.01M8 14h8"/>'),
    Unknown: svg('<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/>'),
  };
  const DIRS = { browsers: 'browsers', os: 'os' };

  function type(inst, key) {
    const tk = 'type_' + String(key).toLowerCase().replace(/[^a-z0-9]+/g, '_');
    const label = inst.t('{{analytics.devices.' + tk + '}}');
    return { label: label && !label.includes(tk) ? label : key, icon: ICONS[key] || ICONS.Unknown };
  }

  const widget = window.ogAnalyticsListWidget.create({
    endpoint: 'stats/devices',
    i18n: 'devices',
    detail: 'analytics/details/devices',
    search: 'local',
    row: (r, inst, list) => {
      const t = key => inst.t('{{analytics.devices.' + key + '}}');
      if (list === 'devices') return { key: r.key, ...type(inst, r.key) };
      if (list === 'models') return { key: r.key, label: r.key, icon: ICONS.Mobile };
      const icon = r.icon
        ? `<img class="oga-list-ico${r.mono ? ' is-mono' : ''}" src="${inst.extPath('analytics', 'assets/img/' + DIRS[list] + '/' + r.icon + '.svg')}" alt="" loading="lazy">`
        : (r.key === 'Unknown' ? ICONS.Unknown : list === 'os' ? ICONS.Desktop : ICONS.globe);
      return { key: r.key, label: r.key === 'Unknown' ? t('unknown') : r.key, icon };
    },
  });
  widget.type = type;
  return widget;
})();
