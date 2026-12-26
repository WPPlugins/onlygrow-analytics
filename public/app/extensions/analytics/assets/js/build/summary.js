window.ogAnalyticsBuild.render.summary = function (inst, el, opts, ctx) {
  const B = window.ogAnalyticsBuild;
  const cards = [].concat(B.opt(opts, 'cards') || ['visits']);
  const own = B.opt(opts, 'labels') || {};
  const label = k => inst.t('{{analytics.' + (own[k] || 'summary.' + (k === 'first' ? 'first_short' : k)) + '}}');
  const small = { first: 'first_upct', returning: 'returning_upct' };
  const n = Math.min(cards.length, 4) || 1;
  el.innerHTML = `<div class="og-cols og-desktop-${n} og-tablet-${Math.min(n, 2)} og-mobile-1 og-cols-flush oga-summary oga-summary-sm" data-oga-summary>`
    + cards.map(k => `<div class="og-card"><div class="og-card-value"><span data-oga-stat="${k}">–</span>`
      + (small[k] ? ` <small data-oga-stat="${small[k]}"></small>` : '') + `</div><div class="og-card-label">${label(k)}</div></div>`).join('') + '</div>';
  const box = el.firstChild;
  const piece = window.ogAnalyticsSummary.mount(inst, box, {
    deltas: cards.filter(k => ['visits', 'views', 'unique', 'first', 'returning', 'online'].includes(k)),
    eyeKey: 'og-analytics:overlay:' + ((ctx && ctx.builder && window.ogAnalyticsBuildReport
      && (window.ogAnalyticsBuildReport.of(ctx.builder.node.id) || {}).eyes) || 'build'),
    onChange: () => window.ogAnalyticsReport.each(el, 'chart', c => c.refresh()),
    onEye: name => window.ogAnalyticsReport.each(el, 'chart', c => c.overlay && c.overlay(name)),
  });
  window.ogAnalyticsReport.add(el, piece);
};
