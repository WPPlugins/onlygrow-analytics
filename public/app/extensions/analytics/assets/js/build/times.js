(() => {
  const B = window.ogAnalyticsBuild;
  const LINES = { stroke: 2, dot: 2.5, area: 0.1, smooth: false, grid: true };
  const live = new Map();
  function fetchTimes(inst, period, fresh) {
    const key = period + (window.ogAnalyticsApi.extra() || '');
    const hit = live.get(key);
    if (hit && !fresh && Date.now() - hit.at < 4000) return hit.promise;
    const promise = window.ogAnalyticsApi.get(inst, 'stats/times?period=' + encodeURIComponent(period));
    live.set(key, { at: Date.now(), promise });
    promise.catch(() => live.delete(key));
    return promise;
  }

  B.render.times = function (inst, el, opts) {
    const view = B.opt(opts, 'view') || 'hours';
    const t = k => inst.t('{{analytics.times.' + k + '}}');
    const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const one = window.ogAnalyticsFormat.number(inst, { maximumFractionDigits: 1 });
    const num = window.ogAnalyticsFormat.number(inst);
    const first = window.ogAnalyticsFormat.weekStart(inst);
    const order = [0, 1, 2, 3, 4, 5, 6].map(k => (first + k) % 7);
    const dayFmt = new Intl.DateTimeFormat(inst.lang === 'es' ? 'es' : 'en', { weekday: 'short' });
    const dayLong = new Intl.DateTimeFormat(inst.lang === 'es' ? 'es' : 'en', { weekday: 'long' });
    const dayName = (d, f) => { const s = f.format(new Date(2024, 0, 7 + d)); return s.charAt(0).toUpperCase() + s.slice(1); };
    const hh = h => String(h).padStart(2, '0') + ':00';

    const legend = view === 'grid' ? '' : `<span class="oga-times-legend"><i class="is-visits"></i>${esc(t('visits'))}<i class="is-views"></i>${esc(t('views'))}</span>`;
    const dl = `<button type="button" class="oga-times-dl" data-oga-times-dl title="${esc(t('download'))}" aria-label="${esc(t('download'))}">`
      + `${(window.OG && OG.icons && OG.icons.get('download')) || '⬇'}</button>`;
    el.innerHTML = `<div class="og-card og-card-static oga-times"><h3 class="oga-times-title"><span>${esc(t('title_' + view))}</span>`
      + `<span class="oga-times-tools">${legend}${dl}</span></h3>`
      + `<div class="oga-times-body" data-oga-times></div><p class="oga-status" data-oga-status hidden></p></div>`;
    const card = el.firstChild;
    const body = card.querySelector('[data-oga-times]');
    const status = card.querySelector('[data-oga-status]');
    const series = [
      { key: 'visits', label: t('visits'), color: 'var(--og-primary, #2271b1)' },
      { key: 'views', label: t('views'), color: 'var(--og-analytics-times-views, #9aa5b1)' },
    ];
    const chart = view === 'grid' ? null : window.ogAnalyticsLines.create(body, {
      height: 220, series, format: v => one.format(v), style: LINES,
      labels: view === 'hours' ? Array.from({ length: 24 }, (_, h) => String(h)) : order.map(d => dayName(d, dayFmt)),
      title: i => (view === 'hours' ? hh(i) + ' – ' + hh((i + 1) % 24) : dayName(order[i], dayLong)) + ' · ' + t('per_day'),
    });

    function grid(d) {
      const max = Math.max(1, ...d.grid.flat());
      const head = '<tr><th></th>' + Array.from({ length: 24 }, (_, h) => `<th>${h % 3 === 0 ? h : ''}</th>`).join('') + '</tr>';
      const rows = order.map(day => `<tr><th>${esc(dayName(day, dayFmt))}</th>` + d.grid[day].map((n, h) => {
        const tip = fill(t('grid_tip'), [dayName(day, dayLong), hh(h), num.format(n)]);
        return `<td style="--oga-heat:${(n / max).toFixed(3)}" data-og-tooltip="${esc(tip)}" aria-label="${esc(tip)}"></td>`;
      }).join('') + '</tr>').join('');
      body.innerHTML = `<table class="oga-heat"><thead>${head}</thead><tbody>${rows}</tbody></table>`
        + `<p class="oga-heat-legend"><span>${esc(t('less'))}</span><i></i><span>${esc(t('more'))}</span></p>`;
    }
    const fill = (str, args) => { let i = 0; return String(str).replace(/%(\d+)\$s|%s/g, (m, n) => String(args[n ? n - 1 : i++] ?? '')); };

    let data = null;
    function csv() {
      if (!data) return;
      const cell = v => { const s = String(v == null ? '' : v); return /[",\r\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; };
      const line = cells => cells.map(cell).join(',') + '\r\n';
      const r1 = v => Math.round((Number(v) || 0) * 10) / 10;
      let out = '';
      if (view === 'hours') {
        out = line(['hour', 'visits_per_day', 'views_per_day']) + data.hours.map((x, h) => line([hh(h), r1(x.visits), r1(x.views)])).join('');
      } else if (view === 'weekdays') {
        out = line(['weekday', 'visits_per_day', 'views_per_day', 'days']) + order.map(day => {
          const x = data.weekdays[day] || {};
          return line([dayName(day, dayLong), r1(x.visits), r1(x.views), x.days || 0]);
        }).join('');
      } else {
        out = line(['weekday', ...Array.from({ length: 24 }, (_, h) => hh(h))]) + order.map(day => line([dayName(day, dayLong), ...data.grid[day]])).join('');
      }
      const url = URL.createObjectURL(new Blob(['\ufeff' + out], { type: 'text/csv;charset=utf-8' }));
      const a = Object.assign(document.createElement('a'), { href: url, download: 'og-analytics-times-' + view + '-' + String(period).replace(/[^\w-]+/g, '_') + '.csv' });
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
    card.querySelector('[data-oga-times-dl]').addEventListener('click', csv);

    let period = null;
    async function load(p, fresh) {
      period = p || period || 'today';
      card.classList.add('is-loading');
      try {
        const d = await fetchTimes(inst, period, fresh);
        if (!card.isConnected) return;
        data = d;
        status.hidden = true;
        if (view === 'grid') grid(d);
        else chart.setData(view === 'hours' ? d.hours : order.map(day => d.weekdays[day]));
      } catch (e) {
        status.textContent = OG.http.message(e, t('error'));
        status.hidden = false;
      } finally {
        card.classList.remove('is-loading');
      }
    }
    window.ogAnalyticsReport.add(el, { load, refresh: () => (period ? load(period) : null) });
  };
})();
