window.ogAnalyticsBuildReport = (() => {
  const byBuilder = {};

  function create(cfg) {
    byBuilder[cfg.builder] = cfg;
    const LAYOUT = cfg.layout;
    const report = window.ogAnalyticsReport.create({ report: cfg.report, stage: cfg.report + '-bar', blocks: cfg.blocks });
    const t = (inst, k) => inst.t('{{analytics.build.' + k + '}}');
    const builder = () => document.getElementById(cfg.builder);

    function bar(inst, el) {
      const b = LAYOUT.bar || {};
      const intro = el.querySelector('.oga-build-bar [data-oga-build-intro]');
      if (intro) intro.textContent = b.text || t(inst, cfg.intro);
      const group = el.querySelector('#' + cfg.report + '-period');
      if (group) group.hidden = b.period === false;
    }

    function edit(inst, btn) {
      const b = builder();
      if (!b) return;
      const editing = !!b.querySelector('.og-builder.is-edit');
      OG.builder.mode(b, editing ? 'live' : 'edit');
      if (btn && btn.lastChild && btn.lastChild.nodeType === 3) btn.lastChild.textContent = t(inst, editing ? 'edit' : 'done');
      const view = b.closest('.og-view');
      if (view) view.classList.toggle('oga-build-editing', !editing);
    }

    function periodText(inst, group) {
      if (!group) return '';
      const v = OG.buttonGroup.value(group);
      const b = group.querySelector(`[data-value="${v}"]`);
      if (v === 'custom') return (b && b.querySelector('span') && b.querySelector('span').textContent) || '';
      const days = { today: 1, d7: 7, d15: 15 }[v] || 1;
      const to = new Date();
      const from = new Date(to.getFullYear(), to.getMonth(), to.getDate() - (days - 1));
      const f = d => d.toLocaleDateString(inst.lang === 'es' ? 'es' : 'en-US', { day: 'numeric', month: 'short', year: 'numeric' });
      return ((b && b.textContent.trim()) || '') + ' · ' + (days === 1 ? f(to) : f(from) + ' – ' + f(to));
    }

    function print(inst, btn) {
      const view = (btn && btn.closest('.og-view')) || document.querySelector('.og-content');
      if (!view) return;
      let head = view.querySelector(':scope > .oga-print-head');
      if (!head) { head = document.createElement('div'); head.className = 'oga-print-head'; view.prepend(head); }
      const now = new Date();
      const pad = n => String(n).padStart(2, '0');
      const day = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
      const title = (document.querySelector('.og-header-title') || {}).textContent || '';
      head.innerHTML = '<div class="oga-print-top"><span class="oga-print-site"></span><span class="oga-print-brand"></span></div>'
        + '<h1></h1><p class="oga-print-period"></p><p class="oga-print-date"></p>';
      head.querySelector('.oga-print-site').textContent = location.host;
      const brand = t(inst, 'print_brand');
      head.querySelector('.oga-print-brand').textContent = window.OG && OG.hooks ? OG.hooks.apply('analytics:print_brand', brand, { inst }) : brand;
      head.querySelector('h1').textContent = title;
      head.querySelector('.oga-print-period').textContent = periodText(inst, view.querySelector('#' + cfg.report + '-period'));
      head.querySelector('.oga-print-date').textContent = t(inst, 'print_generated') + ' ' + now.toLocaleString(inst.lang === 'es' ? 'es' : 'en-US');
      const old = document.title;
      document.title = cfg.report.replace(/-build$/, '') + '-' + day;
      const back = () => { document.title = old; window.removeEventListener('afterprint', back); };
      window.addEventListener('afterprint', back);
      window.print();
    }

    function reset() {
      try { OG.cache.local.delete('builder.' + cfg.builder); } catch (e) {  }
      const b = builder();
      if (b) OG.builder.set(b, LAYOUT);
    }

    return { ...report, mount(inst, el) { bar(inst, el); return report.mount(inst, el); }, LAYOUT, edit, reset, print };
  }

  return { create, of: id => byBuilder[id] || null };
})();
