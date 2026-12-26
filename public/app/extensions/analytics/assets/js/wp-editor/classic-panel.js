(() => {
  const cfg = window.ogAnalyticsPostPanel;
  const box = document.querySelector('[data-oga-classic-panel]');
  if (!cfg || !box || !window.ogAnalyticsPostChart || !window.ogAnalyticsBars3d || !window.ogAnalyticsVisitsChart) return;
  const nf    = new Intl.NumberFormat(cfg.locale);
  const total = box.querySelector('[data-oga-pp-total]');
  const body  = box.querySelector('[data-oga-pp-body]');
  const say   = (cls, text) => { body.innerHTML = ''; const p = document.createElement('p'); p.className = cls; p.textContent = text; body.appendChild(p); };

  window.ogAnalyticsPostChart.load(cfg, box.dataset.post)
    .then((data) => {
      box.classList.remove('is-loading');
      const b = document.createElement('b');
      b.textContent = cfg.t.total.replace('%s', nf.format(data.total || 0));
      total.replaceChildren(b, ' · ' + cfg.t.days);
      if (window.ogAnalyticsPostChart.empty(data)) return say('oga-pp-empty', cfg.t.empty);
      body.innerHTML = '<div class="oga-legend"></div><div class="oga-pp-chart"></div>';
      window.ogAnalyticsPostChart.mount(cfg, body.querySelector('.oga-pp-chart'), body.querySelector('.oga-legend'), data);
    })
    .catch(() => { box.classList.remove('is-loading'); say('oga-pp-status', cfg.t.error); });
})();
