OG.dateRange.attach = function (trigger, opts = {}) {
  const C    = OG.dateRange;
  const inst = opts.inst || null;
  const lang = (inst && inst.lang) || 'es';

  const tr = (key, fb, params) => {
    const s = inst && inst.t ? inst.t('{{' + key + '}}', params) : key;
    if (s && s !== key) return s;
    let out = fb;
    for (const k in (params || {})) out = out.split('{' + k + '}').join(params[k]);
    return out;
  };

  const months  = opts.months || 2;
  const hoy     = C.ymd(new Date());
  const max     = opts.maxDate || hoy;
  const maxDays = Number(opts.maxDays) > 0 ? Math.floor(Number(opts.maxDays)) : 0;
  const cabe    = (from, to) => !maxDays || C.span(from, to) <= maxDays;
  const presets = (Array.isArray(opts.presets) && opts.presets.length
    ? opts.presets
    : C.PRESETS.map(p => ({ value: p.value, label: tr('core.daterange.presets.' + p.value, p.label) })))
    .filter(p => { const r = C.resolve(p.value, hoy); return !r || cabe(r.from, r.to); });
  const hoyD    = C.parse(hoy);

  const normal = (v) => {
    const out = v && v.from
      ? { preset: C.match(v.from, v.to, hoy), from: v.from, to: v.to }
      : (() => { const r = C.resolve((v && v.preset) || 'last7', hoy); return r ? Object.assign({ preset: (v && v.preset) || 'last7' }, r) : null; })();
    if (!out) return null;
    return cabe(out.from, out.to) ? out : { preset: 'custom', from: C.addDays(out.to, -(maxDays - 1)), to: out.to };
  };

  let val    = normal(opts.value) || normal({ preset: 'last7' });
  let draft  = Object.assign({}, val);
  let anchor = null;
  let cursor = null;
  const toCursor = () => {
    const d = C.parse(draft.to);
    cursor = new Date(d.getFullYear(), d.getMonth() - (months - 1), 1, 12);
  };


  const topeFuturo = () => {
    const ultimo = new Date(cursor.getFullYear(), cursor.getMonth() + (months - 1), 1, 12);
    return ultimo >= new Date(hoyD.getFullYear(), hoyD.getMonth(), 1, 12);
  };

  const meses = () => {
    let h = '';
    for (let i = 0; i < months; i++) {
      const d  = new Date(cursor.getFullYear(), cursor.getMonth() + i, 1, 12);
      const y  = d.getFullYear(), m = d.getMonth();
      const wd = C.weekdays(lang, opts.firstDay);

      h += '<div class="og-dr-month">'
        +   '<div class="og-dr-mhead">'
        +     (i === 0 ? '<button type="button" class="og-dr-nav" data-nav="-1" aria-label="' + tr('core.daterange.prev', 'Anterior') + '">‹</button>'
                       : '<span class="og-dr-nav is-void"></span>')
        +     (i === 0 && months > 1
                ? '<button type="button" class="og-dr-nav is-narrow" data-nav="1" aria-label="' + tr('core.daterange.next', 'Siguiente') + '"'
                  + (topeFuturo() ? ' disabled' : '') + '>›</button>'
                : '')
        +     '<span class="og-dr-mtitle">' + C.monthName(y, m, lang) + ' ' + y + '</span>'
        +     (i === months - 1
                ? '<button type="button" class="og-dr-nav" data-nav="1" aria-label="' + tr('core.daterange.next', 'Siguiente') + '"'
                  + (topeFuturo() ? ' disabled' : '') + '>›</button>'
                : '<span class="og-dr-nav is-void"></span>')
        +   '</div>'
        +   '<div class="og-dr-wd">' + wd.map(w => '<span>' + w + '</span>').join('') + '</div>'
        +   '<div class="og-dr-days">'
        +     C.grid(y, m, opts.firstDay).map(c => {
              if (c.other) return '<span class="og-dr-day is-void"></span>';

              const dentro = c.ymd >= draft.from && c.ymd <= draft.to;
              const futuro = c.ymd > max;
              const lejos  = anchor !== null && !cabe(c.ymd < anchor ? c.ymd : anchor, c.ymd < anchor ? anchor : c.ymd);
              return '<button type="button" class="og-dr-day'
                + (dentro ? ' is-in' : '')
                + (c.ymd === draft.from ? ' is-edge is-start' : '')
                + (c.ymd === draft.to ? ' is-edge is-end' : '')
                + (c.ymd === hoy ? ' is-today' : '')
                + '" data-day="' + c.ymd + '"' + (futuro || lejos ? ' disabled' : '') + '>' + c.day + '</button>';
            }).join('')
        +   '</div>'
        + '</div>';
    }
    return h;
  };

  const panel = () =>
      '<div class="og-dr-panel" role="dialog">'
    +   '<div class="og-dr-presets">'
    +     presets.map(p => '<button type="button" class="og-dr-preset'
          + (p.value === draft.preset ? ' is-on' : '') + '" data-preset="' + p.value + '">'
          + p.label + '</button>').join('')
    +   '</div>'
    +   '<div class="og-dr-cal">'
    +     '<div class="og-dr-months">' + meses() + '</div>'
    +     '<div class="og-dr-foot">'
    +       '<span class="og-dr-sel">' + C.fmt(draft.from, lang)
    +         (draft.from === draft.to ? '' : ' – ' + C.fmt(draft.to, lang)) + '</span>'
    +       (maxDays ? '<span class="og-dr-hint">' + tr('core.daterange.max_days', 'Hasta {n} días', { n: maxDays }) + '</span>' : '')
    +       '<button type="button" class="og-btn og-btn-sm og-btn-ghost" data-act="cancel">' + tr('common.cancel', 'Cancelar') + '</button>'
    +       '<button type="button" class="og-btn og-btn-sm og-btn-primary" data-act="apply"'
    +         (cabe(draft.from, draft.to) ? '' : ' disabled') + '>' + tr('core.daterange.apply', 'Aplicar') + '</button>'
    +     '</div>'
    +   '</div>'
    + '</div>';

  let pan = null;

  const place = () => {
    if (!pan) return;
    const b = trigger.getBoundingClientRect();
    const M = 8;
    const w = pan.offsetWidth, h = pan.offsetHeight;

    let left = (opts.align === 'right') ? (b.right - w) : b.left;
    left = Math.min(left, window.innerWidth - w - M);
    left = Math.max(M, left);

    let top = b.bottom + 6;
    if (top + h > window.innerHeight - M && b.top - h - 6 > M) { top = b.top - h - 6; }

    pan.style.left = Math.round(left) + 'px';
    pan.style.top  = Math.round(top) + 'px';
  };

  const drawPanel = () => {
    if (!pan) {
      pan = document.createElement('div');
      const root = (inst && inst.root) || trigger.closest('.og-instance') || document.querySelector('.og-instance');
      pan.className = 'og-instance og-dr-layer';
      if (root) {
        if (root.dataset.theme) pan.dataset.theme = root.dataset.theme;
        if (root.dataset.mode)  pan.dataset.mode  = root.dataset.mode;
        if (root.dataset.ogSlug) pan.dataset.ogSlug = root.dataset.ogSlug;
      }
      const layer = trigger.closest('.og-modal-layer');
      const z = layer ? parseInt(getComputedStyle(layer).zIndex, 10) : NaN;
      if (!Number.isNaN(z)) pan.style.zIndex = String(z + 1);
      pan.addEventListener('click', onPanel);
      document.body.appendChild(pan);
    }
    pan.innerHTML = panel();
    place();
  };

  const onDown   = (e) => { if (!trigger.contains(e.target) && !(pan && pan.contains(e.target))) cancel(); };
  const onKey    = (e) => { if (e.key === 'Escape') cancel(); };
  const onScroll = () => place();

  const isOpen = () => !!pan;

  const open = () => {
    if (pan) return;
    if (opts.onOpen) opts.onOpen(api);
    draft  = Object.assign({}, val);
    anchor = null;
    toCursor();
    trigger.setAttribute('aria-expanded', 'true');
    drawPanel();
    document.addEventListener('mousedown', onDown);
    document.addEventListener('keydown', onKey);
    window.addEventListener('scroll', onScroll, true);
    window.addEventListener('resize', onScroll);
  };

  const close = () => {
    if (!pan) return;
    pan.remove();
    pan = null;
    trigger.setAttribute('aria-expanded', 'false');
    document.removeEventListener('mousedown', onDown);
    document.removeEventListener('keydown', onKey);
    window.removeEventListener('scroll', onScroll, true);
    window.removeEventListener('resize', onScroll);
  };

  const cancel = () => {
    if (!pan) return;
    close();
    if (opts.onCancel) opts.onCancel(api);
  };

  function onPanel(e) {
    const t = e.target.closest('button');
    if (!t || t.disabled) return;

    if (t.dataset.nav) {
      const paso   = Number(t.dataset.nav);
      const ultimo = new Date(cursor.getFullYear(), cursor.getMonth() + paso + (months - 1), 1, 12);
      const tope   = new Date(hoyD.getFullYear(), hoyD.getMonth(), 1, 12);
      if (paso > 0 && ultimo > tope) {
        return;
      }
      cursor = new Date(cursor.getFullYear(), cursor.getMonth() + paso, 1, 12);
      return drawPanel();
    }
    if (t.dataset.preset) {
      const p = t.dataset.preset;
      const r = C.resolve(p, hoy);
      draft  = r ? { preset: p, from: r.from, to: r.to } : Object.assign({}, draft, { preset: 'custom' });
      anchor = null;
      if (r) toCursor();
      return drawPanel();
    }
    if (t.dataset.day) {
      const d = t.dataset.day;
      if (anchor === null) { anchor = d; draft = { preset: 'custom', from: d, to: d }; }
      else {
        draft = { preset: 'custom', from: (d < anchor ? d : anchor), to: (d < anchor ? anchor : d) };
        anchor = null;
      }
      draft.preset = C.match(draft.from, draft.to, hoy);
      return drawPanel();
    }
    if (t.dataset.act === 'cancel') { return cancel(); }
    if (t.dataset.act === 'apply') {
      val = Object.assign({}, draft);
      close();
      if (opts.onChange) opts.onChange(Object.assign({}, val), api);
    }
  }

  trigger.setAttribute('aria-haspopup', 'dialog');
  trigger.setAttribute('aria-expanded', 'false');
  trigger.addEventListener('click', () => (isOpen() ? cancel() : open()));

  const api = {
    trigger,
    value: () => Object.assign({}, val),
    set(v) { const n = normal(v); if (n) { val = n; close(); } },
    open,
    close: cancel,
    isOpen,
    label: (compact = !!opts.compact) => C.label(val, lang, presets, compact),
  };
  return api;
};

OG.core.render.register('date-range', async (node, el, inst) => {
  const box = document.createElement('div');
  box.className = 'og-daterange' + (node.align === 'right' ? ' is-right' : '')
                + (node.class ? ' ' + node.class : '');
  if (node.id) box.id = node.id;

  if (!OG.icons) { try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (err) {  } }

  box.innerHTML =
      '<button type="button" class="og-dr-btn og-btn og-btn-sm">'
    +   '<span class="og-btn-ico">' + ((OG.icons && OG.icons.get('calendar')) || '') + '</span>'
    +   '<span class="og-dr-label"></span>'
    +   '<span class="og-dr-caret">▾</span>'
    + '</button>';
  const btn = box.firstChild;

  const sync = (dr) => {
    const v = dr.value();
    box.dataset.preset = v.preset;
    box.dataset.from   = v.from;
    box.dataset.to     = v.to;
    btn.querySelector('.og-dr-label').textContent = dr.label();
  };
  const dr = OG.dateRange.attach(btn, Object.assign({}, node, {
    inst,
    onOpen:   () => box.classList.add('is-open'),
    onCancel: () => box.classList.remove('is-open'),
    onChange: (v, d) => {
      box.classList.remove('is-open');
      sync(d);
      if (node.onChange) inst._runHook(node.onChange, box);
    },
  }));
  box._ogDr = dr;
  sync(dr);
  el.appendChild(box);
});

OG.dateRange.set = function (el, value) {
  const g = el && el.closest ? (el.closest('.og-daterange') || el) : el;
  const dr = g && g._ogDr;
  if (!dr) return;
  dr.set(value);
  g.classList.remove('is-open');
  const v = dr.value();
  g.dataset.preset = v.preset;
  g.dataset.from   = v.from;
  g.dataset.to     = v.to;
  const lab = g.querySelector('.og-dr-label');
  if (lab) lab.textContent = dr.label();
};

OG.dateRange.value = function (el) {
  const g = el && el.closest ? (el.closest('.og-daterange') || el) : el;
  return g ? { preset: g.dataset.preset, from: g.dataset.from, to: g.dataset.to } : null;
};
