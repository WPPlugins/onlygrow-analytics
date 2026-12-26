OG.dateRange = OG.dateRange || {};

Object.assign(OG.dateRange, {

  ymd(d) {
    const p = (n) => String(n).padStart(2, '0');
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  },

  parse(s) {
    const [y, m, d] = String(s).split('-').map(Number);
    return new Date(y, (m || 1) - 1, d || 1, 12, 0, 0);
  },

  addDays(s, n) {
    const d = this.parse(s);
    d.setDate(d.getDate() + n);
    return this.ymd(d);
  },

  span(from, to) {
    return Math.round((this.parse(to) - this.parse(from)) / 86400000) + 1;
  },

  PRESETS: [
    { value: 'today',      label: 'Hoy' },
    { value: 'yesterday',  label: 'Ayer' },
    { value: 'last7',      label: 'Últimos 7 días' },
    { value: 'last14',     label: 'Últimos 14 días' },
    { value: 'last30',     label: 'Últimos 30 días' },
    { value: 'last60',     label: 'Últimos 60 días' },
    { value: 'last90',     label: 'Últimos 90 días' },
    { value: 'this_month', label: 'Este mes' },
    { value: 'last_month', label: 'El mes pasado' },
    { value: 'last365',    label: 'Últimos 12 meses' },
    { value: 'this_year',  label: 'Este año' },
    { value: 'custom',     label: 'Personalizado' },
  ],

  resolve(preset, hoyStr) {
    const hoy  = hoyStr || this.ymd(new Date());
    const ayer = this.addDays(hoy, -1);
    const dias = { yesterday: 1, last7: 7, last14: 14, last28: 28, last30: 30, last60: 60, last90: 90, last365: 365 };

    if (preset === 'today') return { from: hoy, to: hoy };
    if (dias[preset])       return { from: this.addDays(ayer, -(dias[preset] - 1)), to: ayer };

    if (preset === 'this_month') {
      const primero = hoy.slice(0, 8) + '01';
      return { from: primero, to: (ayer < primero ? hoy : ayer) };
    }
    if (preset === 'last_month') {
      const finPasado = this.addDays(hoy.slice(0, 8) + '01', -1);
      return { from: finPasado.slice(0, 8) + '01', to: finPasado };
    }
    if (preset === 'this_year') {
      const primero = hoy.slice(0, 4) + '-01-01';
      return { from: primero, to: (ayer < primero ? hoy : ayer) };
    }
    return null;
  },

  match(from, to, hoyStr) {
    for (const p of this.PRESETS) {
      if (p.value === 'custom') continue;
      const r = this.resolve(p.value, hoyStr);
      if (r && r.from === from && r.to === to) return p.value;
    }
    return 'custom';
  },

  label(value, lang, presets, compact) {
    const list = presets || this.PRESETS;
    const def  = list.find(p => p.value === value.preset && p.value !== 'custom');
    const uno  = value.from === value.to;
    const dias = uno ? this.fmt(value.from, lang)
                     : this.fmt(value.from, lang) + ' – ' + this.fmt(value.to, lang);
    return def && !compact ? def.label + ': ' + dias : dias;
  },

  fmt(s, lang) {
    if (!s) return '';
    const d = this.parse(s);
    const opts = { day: 'numeric', month: 'short' };
    if (d.getFullYear() !== new Date().getFullYear()) opts.year = 'numeric';
    return d.toLocaleDateString(lang || 'es', opts).replace(/\.$/, '');
  },

  grid(year, month, firstDay) {
    const first  = new Date(year, month, 1, 12);
    const shift  = (first.getDay() - (firstDay == null ? 1 : firstDay) + 7) % 7;
    const inicio = new Date(year, month, 1 - shift, 12);
    const dias   = [];

    for (let i = 0; i < 42; i++) {
      const d = new Date(inicio.getFullYear(), inicio.getMonth(), inicio.getDate() + i, 12);
      dias.push({ ymd: this.ymd(d), day: d.getDate(), other: d.getMonth() !== month });
    }
    return dias;
  },

  weekdays(lang, firstDay) {
    const base = new Date(2024, 0, 1, 12);
    const out  = [];
    for (let i = 0; i < 7; i++) {
      const d = new Date(2024, 0, 1 + i + ((firstDay == null ? 1 : firstDay) - 1), 12);
      out.push(d.toLocaleDateString(lang || 'es', { weekday: 'short' }).replace(/\.$/, ''));
    }
    return out;
  },

  monthName(year, month, lang) {
    return new Date(year, month, 1, 12).toLocaleDateString(lang || 'es', { month: 'long' });
  },
});
