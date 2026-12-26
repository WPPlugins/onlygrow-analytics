(() => {
  const B = window.ogAnalyticsBuild;
  let n = 0;

  B.render.list = async function (inst, el, opts, ctx) {
    const fam = B.LISTS[ctx.def.id];
    if (!fam) return;
    const tabs = [].concat(B.opt(opts, 'tabs') || [fam.lists[0]]).filter(x => fam.lists.includes(x));
    const g = fam.global;
    const id = 'oga-build-w' + (++n);
    const expand = !(g === 'ogAnalyticsVisitorLists' && tabs.every(x => x !== 'top'));
    await OG.core.render.node({
      type: 'widgets', id: id + '-panel', breakpoints: { 0: 1 }, draggable: false,
      items: [{ id, actions: expand ? [{ type: 'button', icon: 'expand', variant: 'ghost', size: 'sm', onClick: g + '.expand' }] : [],
        tabs: tabs.map(x => ({ id: x, label: inst.t('{{analytics.' + fam.i18n + '.tab_' + x + '}}'), onLoad: g + '.open',
          children: [{ type: 'html', html: `<div data-oga-list='${x}'></div>` }] })) }],
    }, el, inst);
    const widget = el.querySelector('.og-widget');
    if (widget) window.ogAnalyticsReport.add(el, window[g].mount(inst, widget));
  };

  B.render.map = function (inst, el) {
    el.innerHTML = '<div class="oga-build-map"><div class="oga-map oga-map-modal" data-oga-map></div></div>';
    const piece = window.ogAnalyticsGeoMap.stage(inst, el.firstChild);
    if (piece) window.ogAnalyticsReport.add(el, piece);
  };

  const cards = (engine, cls = '') => function (inst, el) {
    el.innerHTML = `<div class="oga-build-cards"><div class="oga-dev-cards${cls}" data-oga-scene></div></div>`;
    const piece = window[engine].stage(inst, el.firstChild);
    if (piece) window.ogAnalyticsReport.add(el, piece);
  };
  B.render.device_cards = cards('ogAnalyticsDeviceCards');
  B.render.channel_cards = cards('ogAnalyticsChannelCards', ' is-wide');
  B.render.content_cards = cards('ogAnalyticsContentCards', ' is-wide');
})();
