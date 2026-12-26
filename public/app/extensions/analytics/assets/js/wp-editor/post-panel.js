(() => {
  const cfg = window.ogAnalyticsPostPanel;
  const wp  = window.wp;
  if (!cfg || !wp || !wp.plugins || !wp.element || !window.ogAnalyticsPostChart || !window.ogAnalyticsBars3d || !window.ogAnalyticsVisitsChart) return;

  const Panel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
  if (!Panel) return;

  const { createElement: h, useEffect, useRef, useState } = wp.element;
  const PC = window.ogAnalyticsPostChart;
  const nf = new Intl.NumberFormat(cfg.locale);

  function ChartBox({ data }) {
    const box    = useRef(null);
    const legend = useRef(null);
    useEffect(() => {
      if (box.current && legend.current) {
        box.current.innerHTML = '';
        PC.mount(cfg, box.current, legend.current, data);
      }
    }, [data]);
    return h('div', null,
      h('div', { className: 'oga-legend', ref: legend }),
      h('div', { className: 'oga-pp-chart', ref: box }));
  }

  function StatsPanel() {
    const postId = wp.data.select('core/editor').getCurrentPostId();
    const [state, setState] = useState({ status: 'loading', data: null });

    useEffect(() => {
      let alive = true;
      PC.load(cfg, postId)
        .then(data => { if (alive) setState({ status: 'ok', data }); })
        .catch(() => { if (alive) setState({ status: 'error', data: null }); });
      return () => { alive = false; };
    }, [postId]);

    const data  = state.data;
    const empty = PC.empty(data);
    return h(Panel, { name: 'onlygrow-analytics-stats', title: cfg.t.title, className: 'oga-post-panel' },
      h('div', { className: 'og-analytics-app oga-pp' + (state.status === 'loading' ? ' is-loading' : '') },
        state.status === 'error' && h('p', { className: 'oga-pp-status' }, cfg.t.error),
        data && h('p', { className: 'oga-pp-total' },
          h('b', null, cfg.t.total.replace('%s', nf.format(data.total || 0))), ' · ', cfg.t.days),
        empty
          ? h('p', { className: 'oga-pp-empty' }, cfg.t.empty)
          : (state.status === 'ok' ? h(ChartBox, { data }) : null),
        h('a', { className: 'oga-pp-open', href: cfg.open }, cfg.t.open + ' →')));
  }

  const PLUGIN = 'onlygrow-analytics-post-stats';
  wp.plugins.registerPlugin(PLUGIN, { render: StatsPanel, icon: null });

  const NAME = PLUGIN + '/onlygrow-analytics-stats';
  const KEY  = 'og-analytics-pp-closed';
  const store = () => {
    const ed = wp.data.select('core/editor');
    if (ed && ed.isEditorPanelOpened) return { sel: ed, act: wp.data.dispatch('core/editor') };
    const ep = wp.data.select('core/edit-post');
    return ep && ep.isEditorPanelOpened ? { sel: ep, act: wp.data.dispatch('core/edit-post') } : null;
  };
  const closedByUser = () => { try { return localStorage.getItem(KEY) === '1'; } catch (e) { return false; } };
  wp.domReady && wp.domReady(() => {
    const st = store();
    if (!st) return;
    if (!closedByUser() && !st.sel.isEditorPanelOpened(NAME)) st.act.toggleEditorPanelOpened(NAME);
    let was = st.sel.isEditorPanelOpened(NAME);
    wp.data.subscribe(() => {
      const now = st.sel.isEditorPanelOpened(NAME);
      if (now === was) return;
      was = now;
      try { now ? localStorage.removeItem(KEY) : localStorage.setItem(KEY, '1'); } catch (e) {  }
    });
  });
})();
