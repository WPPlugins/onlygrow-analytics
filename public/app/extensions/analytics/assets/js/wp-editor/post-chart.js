window.ogAnalyticsPostChart = (() => {
  const THEME   = 'classic';
  const PALETTE = 'wordpress';
  const HEIGHT  = 150;
  const SERIES  = [['views', 2], ['visits', 1], ['first', 0]];
  const memo    = {};
  let tz = 'UTC';
  try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch (e) {  }

  async function load(cfg, id) {
    if (memo[id]) return memo[id];
    const res = await fetch(cfg.api + 'stats/post?post=' + encodeURIComponent(id), {
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': cfg.nonce, 'X-User-Timezone': tz },
    });
    if (!res.ok) throw new Error('HTTP ' + res.status);
    return (memo[id] = await res.json());
  }

  function mount(cfg, box, legend, data) {
    const { palette, config } = window.ogAnalyticsVisitsChart.theme({ chart_theme: THEME, chart_palette: PALETTE });
    const chart = window.ogAnalyticsBars3d.create(box, {
      locale: cfg.locale,
      labels: { today: cfg.t.today },
      config: { ...config, height: HEIGHT, plotLeft: 26, weekendColor: palette.weekend },
      series: SERIES.map(([key, z]) => {
        const [top, bottom, edge] = palette[key];
        return { key, z, top, bottom, edge, label: cfg.t[key] };
      }),
    });
    legend.innerHTML = '';
    chart.series.slice().sort((a, b) => a.z - b.z).forEach(s => {
      const b = document.createElement('button');
      b.type = 'button';
      b.innerHTML = '<i></i><span></span>';
      b.querySelector('i').style.background = s.top;
      b.querySelector('span').textContent = s.label;
      b.addEventListener('click', () => b.classList.toggle('is-off', !chart.toggle(s.key)));
      legend.appendChild(b);
    });
    chart.setData(data.points.map(p => {
      const [y, m, d] = p.t.split('-').map(Number);
      return { date: new Date(y, m - 1, d), views: p.views, visits: p.visits, first: p.first };
    }), data.unit || 'day');
    return chart;
  }

  const empty = data => !!data && !data.total && !data.points.some(p => p.views);

  return { load, mount, empty };
})();
