window.ogAnalyticsSummary = (() => {
  const DELTAS   = ['views', 'visits', 'first', 'online'];


  const duration = s => s >= 3600 ? `${Math.floor(s / 3600)}h ${String(Math.floor(s % 3600 / 60)).padStart(2, '0')}m`
    : s >= 60 ? `${Math.floor(s / 60)}m ${String(s % 60).padStart(2, '0')}s` : `${s}s`;

  function mount(inst, box, opts = {}) {
    const deltas = opts.deltas || DELTAS;
    const int = window.ogAnalyticsFormat.number(inst);
    const dec = window.ogAnalyticsFormat.number(inst, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const pct = window.ogAnalyticsFormat.number(inst, { maximumFractionDigits: 1 });
    const stat = key => box.querySelector(`[data-oga-stat="${key}"]`);
    const set = (key, text) => { const el = stat(key); if (el) el.textContent = text; };
    let seq = 0;
    let period = null;
    let last = null;

    function badge(key, diff) {
      const el = stat(key);
      if (!el) return;
      let b = el.parentElement.querySelector(':scope > .oga-delta');
      if (!b) {
        b = document.createElement('span');
        b.className = 'oga-delta';
        el.after(b);
      }
      b.textContent = (diff > 0 ? '+' : '−') + int.format(Math.abs(diff));
      b.classList.toggle('is-down', diff < 0);
      b.style.left = (el.offsetLeft + el.offsetWidth + 2) + 'px';
      b.classList.remove('is-on');
      void b.offsetWidth;
      b.classList.add('is-on');
    }

    const fmt = {
      avg_duration:    v => duration(Math.round(v)),
      pages_per_visit: v => dec.format(v),
      bounce_rate:     v => pct.format(v) + ' %',
    };
    function trends(r) {
      const change = r.change || {};
      const prev = r.previous || {};
      const t = k => inst.t('{{analytics.summary.' + k + '}}');
      const vs = t('vs_' + (/^\d{4}-/.test(r.period) ? 'range' : r.period));
      Object.keys(change).forEach((key) => {
        const el = stat(key);
        if (!el) return;
        const value = el.parentElement;
        let a = value.querySelector(':scope > .oga-trend');
        const v = change[key];
        if (v === null || v === undefined) { if (a) a.remove(); return; }
        if (!a) {
          a = document.createElement('span');
          a.className = 'oga-trend';
          a.dataset.ogTooltipPlacement = 'bottom';
          a.dataset.ogTooltipMaxWidth = '260';
          value.appendChild(a);
        }
        const dir = v > 0 ? 'up' : v < 0 ? 'down' : 'flat';
        const good = key === 'bounce_rate' ? v < 0 : v > 0;
        const n = Math.abs(v);
        const arrow = dir === 'up' ? '↗' : dir === 'down' ? '↘' : '→';
        const f = fmt[key] || (x => int.format(x));
        a.textContent = arrow;
        a.className = 'oga-trend ' + (dir === 'flat' ? 'is-flat' : good ? 'is-up' : 'is-down');
        a.dataset.ogTooltip = arrow + ' ' + (n < 10 ? pct.format(n) : int.format(Math.round(n))) + ' % ' + vs;
        a.dataset.ogTooltipDesc = t('now') + ': ' + f(r[key] ?? 0) + ' · ' + t('before') + ': ' + f(prev[key] ?? 0)
          + (r.period === 'today' ? '. ' + t('same_time') : '.')
          + (key === 'bounce_rate' ? ' ' + t('lower_better') : '');
      });
    }

    function live(on) {
      const card = stat('online') && stat('online').closest('.og-card');
      if (card) card.classList.toggle('is-live', on);
    }

    let hooked = null;
    const ready = () => hooked || (hooked = OG.hooks.ready(inst).then(() => {
      OG.hooks.apply('analytics:summary_mount', null, { inst, box, eyeKey: opts.eyeKey, onEye: opts.onEye });
    }));
    function addons(r) {
      if (!window.OG || !OG.hooks) return;
      ready().then(() => OG.hooks.apply('analytics:summary', r, { inst, box })).catch(() => {});
    }

    async function pull(quiet) {
      const mine = ++seq;
      if (!quiet) box.classList.add('is-loading');
      try {
        const r = await window.ogAnalyticsApi.get(inst, 'stats/summary?period=' + encodeURIComponent(period));
        if (mine !== seq || r.period !== period) return;
        set('views', int.format(r.views));
        set('visits', int.format(r.visits));
        set('first', int.format(r.first));
        set('first_pct', `(${pct.format(r.first_pct)} %)`);
        set('online', int.format(r.online));
        live(r.online > 0);
        addons(r);
        set('avg_duration', duration(r.avg_duration));
        set('pages_per_visit', dec.format(r.pages_per_visit));
        set('unique', int.format(r.unique));
        set('first_upct', `(${pct.format(r.first_upct || 0)} %)`);
        set('returning', int.format(r.returning || 0));
        set('returning_upct', `(${pct.format(r.returning_upct || 0)} %)`);
        set('bounce_rate', pct.format(r.bounce_rate) + ' %');
        trends(r);
        const changed = last ? deltas.filter(k => r[k] !== last[k]) : [];
        changed.forEach(k => badge(k, r[k] - last[k]));
        last = r;
        if (changed.length && opts.onChange) opts.onChange(changed);
      } catch (err) {
        if (mine === seq && !quiet) box.querySelectorAll('[data-oga-stat]').forEach(el => { el.textContent = '–'; });
      } finally {
        if (mine === seq) box.classList.remove('is-loading');
      }
    }

    return {
      refresh() {
        if (period) pull(true);
      },
      load(next, fresh) {
        if (fresh || next !== period) last = null;
        period = next;
        box.querySelectorAll('.oga-delta').forEach(b => b.classList.remove('is-on'));
        return pull(false);
      },
    };
  }

  return { mount };
})();
