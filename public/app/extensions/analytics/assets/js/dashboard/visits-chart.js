window.ogAnalyticsVisitsChart = (() => {
  const PALETTES = {
    histats:   { weekend: '#ff3300', views: ['#5a8bbc', '#365f90', '#123872'], visits: ['#fbc44c', '#ffa60a', '#ca7900'], first: ['#ee4c4c', '#af1313', '#990000'] },
    wordpress: { weekend: '#d63638', views: ['#3582c4', '#135e96', '#0a4b78'], visits: ['#9ec2e6', '#72aee6', '#4f94d4'], first: ['#c3c4c7', '#8c8f94', '#646970'] },
    cobalt:    { weekend: '#ed2236', views: ['#4a4a52', '#1c1c1e', '#000000'], visits: ['#a8a8b0', '#7c7c85', '#55555c'], first: ['#e4e4e8', '#c6c6cc', '#9a9aa2'] },
    ocean:     { weekend: '#e76f51', views: ['#2a9d8f', '#1d6f65', '#0f4a43'], visits: ['#8ecae6', '#52a7cc', '#2a7fa3'], first: ['#ffb703', '#fb8500', '#c25e00'] },
  };
  const SERIES = [['views', 2], ['visits', 1], ['first', 0]];

  const STYLE = { width: 2, smooth: false, dots: true, area: true, axis: true };
  const COLORS = { dur: '#f58220', ppv: '#14b8a6', bounce: '#a855f7', online: '#30bd1b' };
  COLORS.new = '#f58220';
  COLORS.ret = '#a855f7';
  const dur = s => s >= 3600 ? `${Math.floor(s / 3600)}h ${String(Math.floor(s % 3600 / 60)).padStart(2, '0')}m`
    : s >= 60 ? `${Math.floor(s / 60)}m ${String(s % 60).padStart(2, '0')}s` : `${s}s`;
  const durAxis = s => s < 60 ? `${s}s` : (s % 60 ? `${Math.floor(s / 60)}m${s % 60}` : `${s / 60}m`);
  const durTicks = (max, count) => {
    const step = [5, 10, 15, 30, 60, 120, 300, 600, 900, 1800, 3600].find(st => max / st <= count) || 3600;
    return { step, top: Math.max(step, Math.ceil(max / step) * step) };
  };
  const ppvTicks = (max, count) => {
    const step = [.25, .5, 1, 2, 5, 10, 20].find(st => max / st <= count) || 20;
    return { step, top: Math.max(step, Math.ceil(max / step) * step) };
  };
  const pctTicks = (max, count) => {
    const step = [5, 10, 20, 25, 50].find(st => Math.min(100, max) / st <= count) || 50;
    return { step, top: Math.min(100, Math.max(step, Math.ceil(max / step) * step)) };
  };

  const intTicks = (max, count) => {
    const step = [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000].find(st => max / st <= count) || 1000;
    return { step, top: Math.max(step, Math.ceil(max / step) * step) };
  };

  const CLASSIC = {
    style: '3d', depth: 0, angle: -80, barWidth: .9, layerX: 0, layerY: 0, wall: 0, height: 290,
    gapTablet: 1, gapMobile: 1, gloss: true, shaded: false, outline: false, zeroCaps: true, bands: false,
    weekend: false, column: true, pulse: true, animate: true,
  };
  const BASES = { sunset: '#e8590c', ga4: '#1a73e8' };
  const WP_FALLBACK = '#2271b1';

  const mix = (a, b, t) => '#' + [1, 3, 5].map(i => Math.round(parseInt(a.substr(i, 2), 16) * (1 - t) + parseInt(b.substr(i, 2), 16) * t)
    .toString(16).padStart(2, '0')).join('');

  function wpAccent() {
    const a = document.querySelector('#adminmenu li.current > a.menu-top, #adminmenu li.wp-has-current-submenu > a.menu-top');
    const m = a && getComputedStyle(a).backgroundColor.match(/^rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
    if (!m || m[4] === '0') return WP_FALLBACK;
    return '#' + m.slice(1, 4).map(n => (+n).toString(16).padStart(2, '0')).join('');
  }

  function fromBase(base) {
    const tone = { first: base, unique: base, visits: mix(base, '#ffffff', .45), views: mix(base, '#ffffff', .72) };
    const pal = { weekend: mix(base, '#000000', .3) };
    for (const [key, c] of Object.entries(tone)) pal[key] = [mix(c, '#ffffff', .12), c, mix(c, '#000000', .22)];
    return pal;
  }

  function theme(ui = {}) {
    if (ui.chart_theme !== 'classic') return { palette: PALETTES.histats, config: {} };
    return { palette: fromBase(classicBase(ui)), config: CLASSIC };
  }
  const classicBase = ui => (ui.chart_palette === 'wordpress' || !BASES[ui.chart_palette] ? wpAccent() : BASES[ui.chart_palette]);

  function accent(ui = {}) {
    return ui.chart_theme === 'classic' ? classicBase(ui) : PALETTES.histats.views[1];
  }

  function mount(inst, card, opts = {}) {
    const t = key => inst.t('{{analytics.chart.' + key + '}}');
    const dec1 = window.ogAnalyticsFormat.number(inst, { maximumFractionDigits: 1 });
    const dec2 = window.ogAnalyticsFormat.number(inst, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const int  = window.ogAnalyticsFormat.number(inst);
    const { palette: pal, config } = theme(opts.classic ? { ...(inst.config.ui || {}), chart_theme: 'classic', ...(opts.palette ? { chart_palette: opts.palette } : {}) } : inst.config.ui);
    const chart = window.ogAnalyticsBars3d.create(card.querySelector('[data-oga-chart]'), {
      locale: inst.lang,
      labels: { today: t('today') },
      config: { ...config, weekendColor: pal.weekend,
        onLayout: ({ labelLeft }) => card.style.setProperty('--og-analytics-plot-left', labelLeft + 'px') },
      series: (opts.series || SERIES).map(([key, z, label]) => {
        const [top, bottom, edge] = pal[key];
        return { key, z, top, bottom, edge, label: label ? inst.t(label) : t(key) };
      }),
      overlays: {
        dur:    { ...STYLE, color: COLORS.dur, key: 'dur', label: t('avg_duration'), format: dur, formatAxis: durAxis, ticks: durTicks },
        ppv:    { ...STYLE, color: COLORS.ppv, key: 'ppv', label: t('pages_per_visit'), format: v => dec2.format(v), formatAxis: v => dec1.format(v), ticks: ppvTicks },
        bounce: { ...STYLE, color: COLORS.bounce, key: 'bounce', label: t('bounce_rate'), format: v => dec1.format(v) + ' %', formatAxis: v => v + '%', ticks: pctTicks },
        online: { ...STYLE, color: COLORS.online, key: 'online', label: t('online_peak'), format: v => int.format(v), formatAxis: v => int.format(v), ticks: intTicks },
        new:    { ...STYLE, color: COLORS.new, key: 'new', label: t('new_visitors'), format: v => int.format(v), formatAxis: v => int.format(v), ticks: intTicks },
        ret:    { ...STYLE, color: COLORS.ret, key: 'ret', label: t('returning'), format: v => int.format(v), formatAxis: v => int.format(v), ticks: intTicks },
      },
    });

    const legend = card.querySelector('[data-oga-legend]');
    chart.series.slice().sort((a, b) => a.z - b.z).forEach(s => {
      const b = document.createElement('button');
      b.type = 'button';
      b.innerHTML = '<i></i><span></span>';
      b.querySelector('i').style.background = s.top;
      b.querySelector('span').textContent = s.label;
      b.addEventListener('click', () => b.classList.toggle('is-off', !chart.toggle(s.key)));
      legend.appendChild(b);
    });

    const status = card.querySelector('[data-oga-status]');
    let seq = 0;
    let current = null;
    let hooked = null;
    const hooks = () => hooked || (hooked = (window.OG && OG.hooks ? OG.hooks.ready(inst) : Promise.resolve())
      .then(() => { if (window.OG && OG.hooks) chart.configure(OG.hooks.apply('analytics:chart_config', {}, { inst, palette: pal })); })
      .catch(() => {}));

    const load = async (period, quiet = false) => {
      const mine = ++seq;
      current = period;
      if (!quiet) {
        card.classList.add('is-loading');
        status.hidden = true;
      }
      try {
        const [res] = await Promise.all([window.ogAnalyticsApi.get(inst, 'stats/chart?period=' + encodeURIComponent(period) + (opts.query || '')), hooks()]);
        if (mine !== seq) return;
        const points = res.points.map(p => {
          const [y, m, d, h] = p.t.split(/[- ]/).map(Number);
          const hasU = p.unique !== undefined && p.unique !== null && p.first !== null;
          const end = p.end ? (([ey, em, ed]) => new Date(ey, em - 1, ed))(p.end.split('-').map(Number)) : null;
          return { date: new Date(y, m - 1, d, h || 0), end, partial: !!p.partial, views: p.views, visits: p.visits, first: p.first, unique: p.unique,
            dur: p.dur, bounce: p.bounce, online: p.online, ppv: p.visits ? p.views / p.visits : null,
            new: hasU ? p.first : null, ret: hasU ? Math.max(0, p.unique - p.first) : null };
        });
        chart.setData(points, res.unit, { quiet });
        status.hidden = true;
      } catch (err) {
        if (mine !== seq || quiet) return;
        status.textContent = OG.http.message(err, t('error'));
        status.hidden = false;
      } finally {
        if (mine === seq) card.classList.remove('is-loading');
      }
    };

    const refresh = () => current && !card.classList.contains('is-loading') ? load(current, true) : undefined;

    return { chart, load, refresh, overlay: name => chart.overlay(name) };
  }

  return { mount, PALETTES, CLASSIC, theme, accent, OVERLAY_COLORS: COLORS };
})();
