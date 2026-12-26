OG.core.subnav = {
  BAR_AT: 768,
  STACK_AT: 1024,

  dock(inst, app) {
    inst._dockOff?.();
    const cfg = inst.config.layout || {};
    const pos = cfg.position || 'bottom';
    const mqBar   = window.matchMedia(`(max-width: ${cfg.barAt || this.BAR_AT}px)`);
    const mqStack = window.matchMedia(`(max-width: ${cfg.stackAt || this.STACK_AT}px)`);
    const set = () => {
      const bar = pos === 'bottom' || (pos === 'auto' && mqBar.matches);
      app.dataset.dock = bar ? 'bar' : 'rail';
      app.toggleAttribute('data-stack', bar || mqStack.matches);
      this._redock(inst);
    };
    set();
    mqBar.addEventListener('change', set);
    mqStack.addEventListener('change', set);
    inst._dockOff = () => { mqBar.removeEventListener('change', set); mqStack.removeEventListener('change', set); };
  },

  init(inst, menu) {
    inst._subGroups = new Map(menu.filter(m => m.children && m.id).map(g => [g.id, g]));
    inst._subLast   = {};
    inst._subGroup  = null;

    const box  = inst.el.querySelector('.og-subnav');
    const back = inst.el.querySelector('.og-subnav-back');
    if (back) {
      back.innerHTML = OG.core.nav.icon('chevron-left');
      back.setAttribute('aria-label', inst.t('{{core.back}}'));
      back.addEventListener('click', () => inst._subGroup && this.open(inst, inst._subGroup));
    }
    box?.addEventListener('click', (e) => {
      const a = e.target.closest('.og-subnav-item');
      if (!a || a.classList.contains('og-denied')) return;
      e.preventDefault();
      OG.core.nav.select(inst, a.dataset.view);
    });
  },

  open(inst, id) {
    const g = inst._subGroups?.get(id);
    if (!g) return;
    if (!this._stacked(inst)) {
      const view = inst._subLast[id] || this._first(g);
      if (view) OG.core.nav.select(inst, view);
      return;
    }
    this._render(inst, g);
    this._app(inst).dataset.sub = 'list';
    this._markTab(inst, id);
    const title = inst.el.querySelector('.og-header-title');
    if (title) title.textContent = g.label || g.id;
  },

  sync(inst, view) {
    const app = this._app(inst);
    const g = [...(inst._subGroups?.values() || [])].find(gr => OG.core.nav._leaves(gr.children).some(l => l.view === view));
    if (!g) { delete app.dataset.sub; inst._subGroup = null; return; }
    inst._subLast[g.id] = view;
    if (inst._subGroup !== g.id) this._render(inst, g);
    app.dataset.sub = 'view';
    this._markTab(inst, g.id);
    inst.el.querySelectorAll('.og-subnav-item').forEach(a => a.classList.toggle('is-active', a.dataset.view === view));
  },

  _redock(inst) {
    if (!this._stacked(inst) && this._app(inst).dataset.sub === 'list' && inst._subGroup) this.open(inst, inst._subGroup);
  },

  _render(inst, g) {
    const box = inst.el.querySelector('.og-subnav');
    if (!box) return;
    inst._subGroup = g.id;
    const secs = [{ title: '', items: [] }];
    for (const it of g.children) {
      if (it.separator !== undefined) secs.push({ title: it.separator || '', items: [] });
      else if (it.view) secs[secs.length - 1].items.push(it);
    }
    const nav = OG.core.nav;
    const chev = nav.icon('chevron-right');
    box.innerHTML = `<div class="og-subnav-head"><span class="og-subnav-title">${g.label || g.id}</span></div>`
      + secs.filter(s => s.items.length).map(s => `
        <div class="og-subnav-sec">
          ${s.title ? `<div class="og-subnav-sec-title">${s.title}</div>` : ''}
          <div class="og-subnav-sec-items">${s.items.map(it => `
            <a class="og-subnav-item${it.denied ? ' og-denied' : ''}" data-view="${it.view}" href="#">
              <span class="og-subnav-ico">${nav.icon(it.icon)}</span>
              <span class="og-subnav-label">${it.label || it.id}</span>
              <span class="og-subnav-chev">${chev}</span>
            </a>`).join('')}
          </div>
        </div>`).join('');
  },

  _markTab(inst, id) {
    inst._nav?.querySelectorAll('.og-nav-item').forEach(a => a.classList.toggle('is-active', a.dataset.group === id));
  },

  _first(g) { return OG.core.nav._leaves(g.children).find(l => !l.denied)?.view; },
  _app(inst)  { return inst.el.querySelector('.og-app'); },
  _stacked(inst) { return !!this._app(inst)?.hasAttribute('data-stack'); }
};
