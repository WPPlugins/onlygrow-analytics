OG.time = {
  locale: null,
  fallback: 'en',

  UNITS: [
    ['year',   31557600000],
    ['month',   2629800000],
    ['week',     604800000],
    ['day',       86400000],
    ['hour',       3600000],
    ['minute',       60000],
    ['second',        1000],
  ],

  THRESHOLDS: [
    ['second',   60000],
    ['minute',  3600000],
    ['hour',   86400000],
    ['day',   1209600000],
    ['week',  2629800000],
    ['month', 31557600000],
    ['year',  Infinity],
  ],

  STEPS: [
    [60000,     10000],
    [3600000,   60000],
    [86400000, 300000],
    [Infinity,    null],
  ],

  NOW_MS: 2000,

  _timer: null,

  use(locale, fallback) {
    this.locale = locale || this.locale;
    if (fallback) this.fallback = fallback;
    return this;
  },

  _lang() { return this.locale || document.documentElement.lang || 'es'; },

  _t(key, params) {
    return OG.core.i18n.key('core.time.' + key, this._lang(), this.fallback, params);
  },

  rel(date, parts, calendar) {
    const d = this.parse(date);
    if (!d) return '';

    const diff = Date.now() - d.getTime(), abs = Math.abs(diff);
    if (abs < this.NOW_MS) return this._t('now');

    if (calendar) {
      const cal = this._byCalendar(d, diff);
      if (cal !== null) return cal;
    }

    const unit = this.THRESHOLDS.find(([, max]) => abs < max)[0];
    const idx  = this.UNITS.findIndex(([u]) => u === unit);
    const ms   = this.UNITS[idx][1];
    const main = Math.floor(abs / ms);

    const chunks = [this._unit(main, unit)];
    if (parts > 1) {
      let rest = abs - main * ms;
      for (let i = idx + 1; i < this.UNITS.length && chunks.length < parts; i++) {
        const n = Math.floor(rest / this.UNITS[i][1]);
        if (n > 0) { chunks.push(this._unit(n, this.UNITS[i][0])); rest -= n * this.UNITS[i][1]; }
      }
    }

    const body = chunks.join(this._t('and'));
    return this._t(diff >= 0 ? 'past' : 'future', { 0: body });
  },

  _byCalendar(d, diff) {
    if (diff < 0) return null;

    const days = this._calDays(d, new Date());
    if (days <= 0) return null;
    if (days === 1) return this._t('yesterday');

    if (days < 14)  return this._t('past', { 0: this._unit(days, 'day') });
    if (days < 31)  return this._t('past', { 0: this._unit(Math.floor(days / 7), 'week') });
    if (days < 365) return this._t('past', { 0: this._unit(Math.max(1, Math.round(days / 30.44)), 'month') });

    return this._t('past', { 0: this._unit(Math.floor(days / 365.25), 'year') });
  },

  _dayWord(d, soloPasado) {
    const days = this._calDays(d, new Date());
    if (days === 0) return soloPasado ? '' : this._t('today');
    if (days === 1) return this._t('yesterday');
    return null;
  },

  _calDays(d, now) {
    const a = new Date(d.getFullYear(), d.getMonth(), d.getDate());
    const b = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    return Math.round((b - a) / 86400000);
  },

  _unit(n, unit) {
    try {
      return new Intl.NumberFormat(this._lang(), { style: 'unit', unit, unitDisplay: 'long' }).format(n);
    } catch (e) {
      return n + ' ' + unit;
    }
  },

  elapsed(sec) {
    const s = Math.max(0, sec | 0);
    if (s >= 3600) return `${Math.floor(s / 3600)}h ${String(Math.floor(s % 3600 / 60)).padStart(2, '0')}m`;
    if (s >= 60) return `${Math.floor(s / 60)}m ${String(s % 60).padStart(2, '0')}s`;
    return `${s}s`;
  },

  format(date, fmt) {
    const d = this.parse(date);
    if (!d) return '';
    const p = (n) => String(n).padStart(2, '0');
    return String(fmt)
      .replace('YYYY', d.getFullYear())
      .replace('MM',   p(d.getMonth() + 1))
      .replace('DD',   p(d.getDate()))
      .replace('HH',   p(d.getHours()))
      .replace('mm',   p(d.getMinutes()))
      .replace('ss',   p(d.getSeconds()));
  },

  parse(v) {
    if (v instanceof Date) return isNaN(v) ? null : v;
    if (!v) return null;
    const s = String(v).trim();
    const d = new Date(/\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(s) ? s.replace(' ', 'T') + 'Z' : s);
    return isNaN(d) ? null : d;
  },

  apply(root) {
    (root || document).querySelectorAll('[data-tempo]').forEach(el => this._paint(el));
    return this;
  },

  live(root) {
    this.stop();
    this._root = root || document;
    const tick = () => {
      const next = this._sweep();
      this._timer = next === null ? null : setTimeout(tick, next);
    };
    tick();
    return this;
  },

  stop() { if (this._timer) { clearTimeout(this._timer); this._timer = null; } return this; },

  _sweep() {
    let next = null;
    (this._root || document).querySelectorAll('[data-tempo]').forEach(el => {
      const every = this._paint(el);
      if (every !== null && (next === null || every < next)) next = every;
    });
    return next;
  },

  _paint(el) {
    const d = this.parse(el.getAttribute('data-tempo'));
    if (!d) return null;

    if (el.hasAttribute('data-elapsed')) {
      const text = this.elapsed(Math.floor((Date.now() - d.getTime()) / 1000));
      if (el.textContent !== text) el.textContent = text;
      return this._ms(el.getAttribute('data-every')) ?? 1000;
    }

    const fmt = el.getAttribute('data-format');
    if (fmt) {
      const modo = el.getAttribute('data-day');
      const dia  = el.hasAttribute('data-day') ? this._dayWord(d, modo === 'past') : null;
      const text = dia !== null ? dia : this.format(d, fmt);
      if (el.textContent !== text) el.textContent = text;
      return dia !== null ? this.STEPS.find(([max]) => Math.abs(Date.now() - d.getTime()) < max)[1] : null;
    }
    if (!el.hasAttribute('data-from-now')) return null;

    const age   = Math.abs(Date.now() - d.getTime());
    const until = this._ms(el.getAttribute('data-until'));

    if (until !== null && age > until) {
      if (el.textContent !== '') el.textContent = '';
      return null;
    }

    const text = this.rel(d, parseInt(el.getAttribute('data-parts') || '1', 10),
                          el.hasAttribute('data-calendar'));
    if (el.textContent !== text) el.textContent = text;

    const every = this._ms(el.getAttribute('data-every'));
    const live  = this._ms(el.getAttribute('data-live'));
    if (every !== null && (live === null || age <= live)) return every;

    return this.STEPS.find(([max]) => age < max)[1];
  },

  _ms(v) {
    if (!v) return null;
    const m = String(v).trim().match(/^(\d+)\s*(ms|s|m|h|d)?$/);
    if (!m) return null;
    const mult = { ms: 1, s: 1000, m: 60000, h: 3600000, d: 86400000 };
    return parseInt(m[1], 10) * (mult[m[2] || 'ms']);
  },
};
