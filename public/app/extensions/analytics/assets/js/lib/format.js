window.ogAnalyticsFormat = (() => {
  const cache = new Map();
  const locale = inst => (inst && inst.lang === 'es' ? 'es' : 'en-US');
  return {
    locale,
    weekStart(inst) {
      const cfg = (inst && inst.config) || {};
      const v = (cfg.ui || {}).week_start;
      const n = parseInt(v === 'wp' || v == null ? cfg.wpWeekStart : v, 10);
      return n >= 0 && n <= 6 ? n : 1;
    },
    number(inst, opts = {}) {
      const key = locale(inst) + JSON.stringify(opts);
      if (!cache.has(key)) cache.set(key, new Intl.NumberFormat(locale(inst), opts));
      return cache.get(key);
    },
    date(inst, ts) {
      const key = locale(inst) + '|date';
      if (!cache.has(key)) cache.set(key, new Intl.DateTimeFormat(locale(inst), { dateStyle: 'medium' }));
      return cache.get(key).format(new Date(ts * 1000));
    },
  };
})();
