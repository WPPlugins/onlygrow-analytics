window.ogAnalyticsReportFilters = (() => {
  const persistKey = (report) => 'analytics.filters.' + report;

  function catalog(inst, opts) {
    const t = (k) => inst.t('{{analytics.filters.' + k + '}}');
    const values = (list) => ({ url: 'stats/filter-values?list=' + list, limit: 50 });
    const pages = values('pages');
    const done = { variant: 'outline' };
    const pick = (ph, source) => [{ type: 'picker', name: 'value', multiple: true, search: true, marker: 'check', placeholder: ph, source, done }];
    const filters = [
      { id: 'page', label: t('page'), desc: t('page_desc'), icon: 'file-text', category: 'content', ops: ['is', 'not'], fields: pick(t('pick_page'), pages), keywords: 'url path' },
      { id: 'entry', label: t('entry'), desc: t('entry_desc'), icon: 'home', category: 'content', ops: ['is', 'not'], fields: pick(t('pick_page'), pages), keywords: 'landing' },
      { id: 'exit', label: t('exit'), desc: t('exit_desc'), icon: 'log-out', category: 'content', ops: ['is', 'not'], fields: pick(t('pick_page'), pages) },
      { id: 'page_text', label: t('page_text'), desc: t('page_text_desc'), icon: 'search', category: 'content',
        ops: ['contains', 'not_contains', 'is', 'starts'], keywords: 'url title text match compare', summary: 'ogAnalyticsReportFilters.textSummary',
        fields: [{ type: 'group', cols: 2, fields: [
          { type: 'select', name: 'field', label: t('text_field'), value: 'url',
            options: [{ value: 'url', label: t('text_url') }, { value: 'title', label: t('text_title') }] },
          { type: 'text', name: 'text', label: t('text_value'), placeholder: '/blog/', required: true }] }] },
    ];
    if ((opts.post_types || []).length) {
      filters.push({ id: 'page_type', label: t('page_type'), icon: 'layers', category: 'wordpress', ops: ['is', 'not'],
        fields: [{ type: 'picker', name: 'value', multiple: true, marker: 'check', placeholder: t('pick'), options: opts.post_types, done }], keywords: 'post type' });
    }
    const terms = (id, list, icon, keywords) => {
      if ((opts[list] || []).length) {
        filters.push({ id, label: t(id), desc: t(id + '_desc'), icon, category: 'wordpress', ops: ['is', 'not'], keywords,
          fields: [{ type: 'picker', name: 'value', multiple: true, search: true, marker: 'check', placeholder: t('pick'), options: opts[list], done }] });
      }
    };
    if ((opts.post_types || []).length) {
      filters.push({ id: 'search', label: t('search'), desc: t('search_desc'), icon: 'search', category: 'wordpress', ops: ['is', 'not'],
        keywords: 'site search query internal', fields: pick(t('pick_value'), values('searches')) });
    }
    terms('author', 'authors', 'user', 'writer');
    terms('category', 'categories', 'folder', 'taxonomy');
    terms('tag', 'tags', 'tag', 'taxonomy');
    if ((opts.post_types || []).length) {
      filters.push(
        { id: 'published', label: t('published'), desc: t('published_desc'), icon: 'calendar', category: 'wordpress', ops: ['before', 'after', 'on'],
          keywords: 'publish date post', fields: [{ type: 'date', name: 'value', required: true }] },
        { id: 'comments', label: t('comments'), desc: t('comments_desc'), icon: 'message', category: 'wordpress', ops: ['gt', 'lt', 'is'],
          fields: [{ type: 'number', name: 'value', min: 0, placeholder: '5', required: true }] },
      );
    }
    filters.push(
      { id: 'status', label: t('status'), desc: t('status_desc'), icon: 'alert-triangle', category: 'content', keywords: '404 410 not found',
        fields: [{ type: 'radio', name: 'value', buttons: true, value: '404', options: [{ value: '404', label: '404' }, { value: '410', label: '410' }] }] },
      { id: 'url_param', label: t('url_param'), desc: t('url_param_desc'), icon: 'hash', category: 'content', keywords: 'query gclid fbclid',
        fields: [{ type: 'group', cols: 2, fields: [
          { type: 'text', name: 'key', label: t('param_key'), placeholder: 'fbclid', pattern: '^(?![Uu][Tt][Mm]_).*$', errors: { pattern: t('param_no_utm') } },
          { type: 'text', name: 'val', label: t('param_val'), placeholder: t('param_any') }] }] },
    );
    const ch = (k) => inst.t('{{analytics.sources.ch_' + k + '}}');
    const channels = ['direct', 'organic_search', 'paid_search', 'paid_ai', 'ai_assistants', 'organic_social', 'paid_social', 'email',
      'affiliates', 'paid_other', 'referral', 'unassigned'].map(k => ({ value: k, label: ch(k) }));
    filters.push(
      { id: 'referrer', label: t('referrer'), desc: t('referrer_desc'), icon: 'link', category: 'sources', ops: ['is', 'not'], fields: pick(t('pick_value'), values('referrers')), keywords: 'domain referer' },
      { id: 'channel', label: t('channel'), desc: t('channel_desc'), icon: 'signpost', category: 'sources', ops: ['is', 'not'], keywords: 'source category',
        fields: [{ type: 'picker', name: 'value', multiple: true, marker: 'check', placeholder: t('pick'), options: channels, done }] },
    );
    const continents = ['AF', 'AN', 'AS', 'EU', 'NA', 'OC', 'SA'].map(c => ({ value: c, label: t('cont_' + c) }));
    filters.push(
      { id: 'continent', label: t('continent'), icon: 'globe', category: 'location', ops: ['is', 'not'], keywords: 'europe asia america',
        fields: [{ type: 'picker', name: 'value', multiple: true, marker: 'check', placeholder: t('pick'), options: continents, done }] },
      { id: 'country', label: t('country'), icon: 'flag', category: 'location', ops: ['is', 'not'],
        fields: [{ type: 'picker', name: 'value', multiple: true, search: true, marker: 'check', countries: true, done,
          image: 'extensions/analytics/assets/img/flags/{lower}.svg', placeholder: t('pick_country') }] },
      { id: 'city', label: t('city'), icon: 'building', category: 'location', ops: ['is', 'not'], fields: pick(t('pick_value'), values('cities')) },
      { id: 'device', label: t('device'), icon: 'monitor', category: 'tech', ops: ['is', 'not'], fields: pick(t('pick_value'), values('device_types')), keywords: 'mobile desktop tablet' },
      { id: 'os', label: t('os'), icon: 'cpu', category: 'tech', ops: ['is', 'not'], fields: pick(t('pick_value'), values('os')), keywords: 'system windows android ios' },
      { id: 'browser', label: t('browser'), icon: 'globe', category: 'tech', ops: ['is', 'not'], fields: pick(t('pick_value'), values('browsers')) },
    );
    const num = (ph, suffix) => [{ type: 'number', name: 'value', min: 0, placeholder: ph, suffix, required: true }];
    filters.push(...[['m_visits', 'users', '100'], ['m_views', 'eye', '200'], ['m_ppv', 'layers', '2'], ['m_duration', 'clock', '60', 's'],
      ['m_bounce', 'log-out', '40', '%']].map(([id, icon, ph, suffix]) => ({ id, label: t(id), desc: t('math_desc'), icon, category: 'math',
      ops: ['gt', 'lt', 'is'], fields: num(ph, suffix), keywords: 'threshold more less number' })));
    const cat = { filters, categories: [{ id: 'content', label: t('cat_content') }, { id: 'wordpress', label: t('cat_wordpress') },
      { id: 'sources', label: t('cat_sources') }, { id: 'location', label: t('cat_location') }, { id: 'tech', label: t('cat_tech') },
      { id: 'math', label: t('cat_math') }] };
    const out = window.OG && OG.hooks ? OG.hooks.apply('analytics:report_filters', cat, { inst, opts, values, pick, done }) : cat;
    const first = (opts.blocks || []).filter(id => out.categories.some(c => c.id === id));
    out.categories = first.map(id => out.categories.find(c => c.id === id)).concat(out.categories.filter(c => !first.includes(c.id)));
    return out;
  }

  function changed(inst, wrap) {
    const box = wrap.closest('[data-oga-filters]');
    if (box && box._ogaReport) box._ogaReport.emit();
  }

  async function mount(inst, box, cfg) {
    const own = { box, query: '', btn: null };
    box._ogaReport = own;
    const value = () => (window.OG && OG.filter && box.querySelector('.og-filter-field') ? OG.filter.value(box.querySelector('.og-filter-field')) : []);
    const count = (v) => Array.isArray(v) ? v.length : (v && v.groups ? v.groups.reduce((n, g) => n + g.items.length, 0) : 0);
    const paint = () => {
      const n = count(value());
      if (!own.btn) return;
      let b = own.btn.querySelector('.oga-filter-count');
      if (!b && n) { b = document.createElement('span'); b.className = 'oga-filter-count'; own.btn.appendChild(b); }
      if (b) { b.textContent = n || ''; b.hidden = !n; }
      own.btn.classList.toggle('is-active', n > 0);
      own.btn.setAttribute('aria-expanded', box.hidden ? 'false' : 'true');
    };
    own.emit = () => {
      const v = value();
      own.query = count(v) ? '&filters=' + encodeURIComponent(JSON.stringify(v)) : '';
      paint();
      if (cfg.onChange) cfg.onChange(own.query);
    };

    let opts = { post_types: [], authors: [], categories: [], tags: [] };
    try {
      await OG.core.components.ensure('filter');
      opts = await window.ogAnalyticsApi.get(inst, 'stats/filter-options', { cache: 'analytics.filter-options', ttl: 300000 });
    } catch (e) { console.error('[OG Analytics] filter options', e); }
    const cat = catalog(inst, { ...opts, blocks: cfg.blocks });
    await OG.core.render.node({
      type: 'filter', id: 'oga-filters-' + cfg.report, persist: persistKey(cfg.report), pin: true,
      filters: cat.filters, categories: cat.categories, onChange: 'ogAnalyticsReportFilters.changed',
    }, box, inst);
    const v = value();
    own.query = count(v) ? '&filters=' + encodeURIComponent(JSON.stringify(v)) : '';
    if (own.query) box.hidden = false;

    return {
      query: () => own.query,
      toggle(btn) {
        own.btn = btn;
        box.hidden = !box.hidden;
        paint();
        if (!box.hidden && !count(value())) {
          const add = box.querySelector('.og-filter-add');
          if (add) add.click();
        }
      },
      bind(btn) { own.btn = btn; paint(); },
    };
  }

  function pinned(report) {
    try { const s = OG.cache.local.get('filter.' + persistKey(report)); return !!(s && s.pinned); } catch (e) { return false; }
  }

  async function toggleFrom(inst, btn) {
    const box = btn.closest('.og-view') && btn.closest('.og-view').querySelector('[data-oga-filters]');
    if (!box || !box._ogaReady) return;
    const f = await box._ogaReady;
    if (f) f.toggle(btn);
  }

  function attach(ctx) {
    const { inst, el, report, group, chartBox } = ctx;
    const chartEl = chartBox && chartBox.querySelector('[data-oga-chart], [data-oga-map], [data-oga-scene]');
    if (!group || !chartEl) return null;
    let box = el.querySelector('[data-oga-filters]');
    if (!box) {
      box = document.createElement('div');
      box.className = 'oga-report-filters';
      box.setAttribute('data-oga-filters', '');
      box.hidden = true;
      chartEl.parentElement.insertBefore(box, chartEl);
    }
    let btn = group.querySelector('.oga-filters-btn');
    if (!btn) {
      const title = inst.t('{{analytics.filters.button}}');
      btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'og-btn-group-i is-action oga-filters-btn';
      btn.dataset.action = 'ogAnalyticsReportFilters.toggleFrom';
      btn.title = title;
      btn.setAttribute('aria-label', title);
      btn.innerHTML = '<span class="og-btn-ico">' + ((OG.icons && OG.icons.get('filter')) || '') + '</span>';
      group.insertBefore(btn, group.querySelector('.oga-print-btn'));
    }
    box._ogaReady = mount(inst, box, { report, blocks: ctx.blocks, onChange: (q) => ctx.setQuery(q) })
      .then((f) => { ctx.initQuery(f.query()); f.bind(btn); return f; })
      .catch((e) => { console.error('[OG Analytics] filters', e); return null; });
    return pinned(report) ? box._ogaReady : null;
  }

  async function toggle(view, id, val, keep = false) {
    const box = view && view.querySelector('[data-oga-filters]');
    const f = box && box._ogaReady ? await box._ogaReady : null;
    const el = f && box.querySelector('.og-filter-field');
    if (!el) return;
    const v = OG.filter.value(el) || [];
    const groups = Array.isArray(v) ? [{ items: v }] : (v.groups || []);
    const had = groups.some(g => g.items.some(c => c.id === id && c.op === 'is' && (c.value || []).length === 1 && String(c.value[0]) === String(val)));
    if (had && keep) return;
    groups.forEach((g) => { g.items = g.items.filter(c => c.id !== id); });
    if (!had || keep) {
      if (!groups.length) groups.push({ match: 'and', items: [] });
      groups[0].items.push({ id, op: 'is', value: [val] });
      box.hidden = false;
    }
    OG.filter.set(el, Array.isArray(v) ? groups[0].items : { ...v, groups }, true);
  }

  const ROUTE_IDS = ['category', 'tag', 'author', 'page_type'];
  async function routeFilter(inst, params) {
    const id = String((params && params.id) || '');
    const val = decodeURIComponent(String((params && params.value) || ''));
    const per = decodeURIComponent(String((params && params.period) || ''));
    let box = null;
    for (let i = 0; i < 100 && !box && ROUTE_IDS.includes(id) && val; i++) {
      box = [...document.querySelectorAll('.og-view [data-oga-filters]')].find(b => b._ogaReady && b.closest('.og-view').offsetParent !== null) || null;
      if (!box) await new Promise(r => setTimeout(r, 50));
    }
    if (box) {
      const view = box.closest('.og-view');
      await box._ogaReady;
      const btn = per && view.querySelector('.og-btn-group [data-value="' + CSS.escape(per) + '"]');
      if (btn && OG.buttonGroup.value(btn.closest('.og-btn-group')) !== per) btn.click();
      await toggle(view, id, val, true);
    }
    if (OG.core.router && OG.core.router.exitAction) OG.core.router.exitAction({ replace: true });
  }

  function selected(view, id) {
    const el = view && view.querySelector('[data-oga-filters] .og-filter-field');
    const v = el && window.OG && OG.filter ? OG.filter.value(el) : null;
    const items = !v ? [] : Array.isArray(v) ? v : (v.groups || []).flatMap(g => g.items);
    return items.filter(c => c.id === id && c.op === 'is').flatMap(c => c.value || []).map(String);
  }

  function textSummary(cond, def, inst) {
    const v = cond.values || {};
    if (!v.text) return '';
    return inst.t('{{analytics.filters.' + (v.field === 'title' ? 'text_title' : 'text_url') + '}}') + ': ' + v.text;
  }

  return { mount, changed, pinned, toggleFrom, attach, textSummary, toggle, selected, routeFilter };
})();
