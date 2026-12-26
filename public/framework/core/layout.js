OG.core.layout = {
  css: { auth: 'css/layouts/auth.css', iconbar: 'css/layouts/iconbar.css' },
  js:  { iconbar: 'core/subnav.js' },

  SLOTS: '<div class="og-slot og-slot-top" data-og-slot="content_top"></div>'
       + '<div class="og-slot og-slot-bottom" data-og-slot="content_bottom"></div>',
  POINTS: { content_top: 'layout:content_top', content_bottom: 'layout:content_bottom' },

  types: {
    bare() {
      return `<div class="og-app og-layout-bare"><main class="og-content">${OG.core.layout.SLOTS}</main></div>`;
    },

    sidebar(inst) {
      return `
        <div class="og-app og-layout-sidebar" data-footer="${inst.config.layout?.footer ? '1' : '0'}">
          <header class="og-header">
            <button type="button" class="og-nav-toggle" aria-label="Menú">☰</button>
            <span class="og-header-title">${inst.config.title || ''}</span>
          </header>
          <aside class="og-nav"><div class="og-nav-menu"></div><div class="og-nav-foot"></div></aside>
          <div class="og-nav-scrim"></div>
          <main class="og-content">${OG.core.layout.SLOTS}</main>
          <footer class="og-footer"></footer>
        </div>`;
    },

    iconbar(inst) {
      return `
        <div class="og-app og-layout-iconbar" data-position="${inst.config.layout?.position || 'bottom'}">
          <header class="og-header">
            <button type="button" class="og-subnav-back"></button>
            <span class="og-header-title">${inst.config.title || ''}</span>
          </header>
          <aside class="og-subnav"></aside>
          <main class="og-content">${OG.core.layout.SLOTS}</main>
          <footer class="og-footer"></footer>
          <nav class="og-nav"></nav>
        </div>`;
    },

    auth() {
      return `<div class="og-app og-layout-auth"><main class="og-content"></main></div>`;
    }
  },

  async build(inst, typeOverride) {
    const type = typeOverride || inst.config.layout?.type || 'sidebar';
    await Promise.all([
      this.css[type] && OG.core.loader.style(OG.base + this.css[type]),
      this.js[type]  && OG.core.loader.script(OG.base + this.js[type], OG.version)
    ]);
    const fn = this.types[type] || this.types.sidebar;
    inst.el.innerHTML = fn(inst).trim();
    if (type === 'iconbar') OG.core.subnav.dock(inst, inst.el.querySelector('.og-app'));
    else inst._dockOff?.();
    if (!OG._touchActive) { OG._touchActive = true; document.addEventListener('touchstart', () => {}, { passive: true }); }

    const app  = inst.el.querySelector('.og-app');
    const btn  = inst.el.querySelector('.og-nav-toggle');
    const scrim = inst.el.querySelector('.og-nav-scrim');
    const close = () => app.classList.remove('og-nav-open');
    btn?.addEventListener('click', () => app.classList.toggle('og-nav-open'));
    scrim?.addEventListener('click', close);
    inst.el.querySelector('.og-nav')?.addEventListener('click', (e) => {
      if (e.target.closest('.og-nav-item')) close();
    });

    const header = inst.el.querySelector('.og-header');
    if (header) {
      const need = inst.config.theme?.toggleCan;
      const acc  = inst.config.theme?.toggle === false ? 'hide'
        : need && OG.auth.has(inst) ? OG.auth.access(inst, need) : 'show';
      if (acc !== 'hide') {
        const mb = document.createElement('button');
        mb.className = 'og-mode-toggle';
        mb.type = 'button';
        mb.setAttribute('aria-label', 'Cambiar modo de color');
        mb.addEventListener('click', () => inst.toggleMode());
        header.appendChild(mb);
        inst._modeBtn = mb;
        inst._syncModeBtn();
        if (acc === 'disable') OG.auth.disable([mb], inst);
      } else {
        inst._modeBtn = null;
      }

      if (inst.config.auth?.enabled) {
        const lb = document.createElement('button');
        lb.className = 'og-btn og-btn-outline og-btn-sm og-logout';
        lb.type = 'button';
        lb.textContent = inst.t('{{auth.logout}}');
        lb.addEventListener('click', () => OG.auth.logout(inst));
        header.appendChild(lb);
      }
    }

    this._versions(inst);
  },

  slot(inst, name) {
    return inst.el.querySelector(`.og-content > [data-og-slot="${name}"]`);
  },

  async slots(inst) {
    const gen = inst._slotsGen = (inst._slotsGen || 0) + 1;
    await OG.hooks.ready(inst);
    for (const [name, hook] of Object.entries(this.POINTS)) {
      const box = this.slot(inst, name);
      if (!box) continue;
      const own = name === 'content_top' ? this._configNotices(inst) : [];
      const nodes = this._sorted(OG.hooks.apply(hook, own, { inst, slot: name }));
      const tmp = document.createElement('div');
      await OG.core.render.node(nodes, tmp, inst);
      if (gen !== inst._slotsGen) return;
      box.replaceChildren(...tmp.childNodes);
    }
  },

  async footer(inst, data, src) {
    const box = inst.el.querySelector('.og-footer');
    if (!box) return;
    const gen = inst._footGen = (inst._footGen || 0) + 1;
    const app = [].concat(inst.config.layout?.footer || []).map(l => ({ order: 100, ...l }));
    let levels = app.concat([].concat((data && data.footer) || []));
    if (OG.hooks.has('layout:footer')) levels = OG.hooks.apply('layout:footer', levels, { inst, view: src, id: data && data.id });
    const tmp = document.createElement('div');
    for (const lv of this._sorted(levels)) {
      if (!lv || (lv.can && !OG.auth.can(inst, lv.can))) continue;
      const row = document.createElement('div');
      row.className = 'og-footer-level' + (lv.class ? ' ' + lv.class : '');
      OG.core.render.ident(row, 'og-footer-level', lv.id);
      await OG.core.render.node(lv.children || [], row, inst);
      tmp.appendChild(row);
    }
    if (gen !== inst._footGen) return;
    box.replaceChildren(...tmp.childNodes);
  },

  async viewSlot(inst, content, src, data) {
    if (!OG.hooks.has('layout:view_top')) return;
    const nodes = this._sorted(OG.hooks.apply('layout:view_top', [], { inst, view: src, id: data.id }));
    if (!nodes.length) return;
    const box = document.createElement('div');
    box.className = 'og-slot og-slot-view';
    box.dataset.ogSlot = 'view_top';
    const top = this.slot(inst, 'content_top');
    if (top) top.after(box); else content.prepend(box);
    await OG.core.render.node(nodes, box, inst);
  },

  _configNotices(inst) {
    const drop = (n) => { inst.config.notices = [].concat(inst.config.notices || []).filter(x => x !== n); };
    return [].concat(inst.config.notices || []).filter(n => n && !n.wizard).map(n => n.consent ? this._consentBar(inst, n, drop) : ({
      type: 'notice', ...n,
      buttons: [].concat(n.buttons || []).map(b => !(n.remember && (b.done || b.dismiss)) ? b : { ...b, close: true,
        onClick: (i, h) => { drop(n); this._remember(inst, n.id, b.done ? 'done' : 'dismiss'); if (b.onClick) OG.notice._call(h, b.onClick); } }),
      onDismiss: (i, h) => {
        drop(n);
        if (n.remember) this._remember(inst, n.id, 'dismiss');
        if (n.onDismiss) OG.notice._call(h, n.onDismiss);
      },
    }));
  },

  _consentBar(inst, n, drop) {
    const t = k => inst.t('{{core.wizard.consent.' + k + '}}', { plugin: inst.config.title || '' });
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const [intro, ...items] = t('details').split('\n').filter(Boolean);
    const benefits = t('benefits').split('\n').filter(Boolean);
    const html = `<div class="og-consent-bar"><p>${esc(t('text'))} <a href="#" class="og-consent-bar-more" aria-expanded="false">${esc(t('more'))}</a></p>`
      + `<div class="og-consent-bar-body" hidden><p>${esc(intro || '')}</p><ul>${items.map(x => `<li>${esc(x)}</li>`).join('')}</ul>`
      + `<div class="og-consent-benefits"><strong>${esc(t('benefits_title'))}</strong><ul>${benefits.map(x => `<li>${esc(x)}</li>`).join('')}</ul></div></div></div>`;
    if (!this._consentMore) {
      this._consentMore = true;
      document.addEventListener('click', (e) => {
        const a = e.target.closest && e.target.closest('.og-consent-bar-more');
        if (!a) return;
        e.preventDefault();
        const body = a.closest('.og-consent-bar').querySelector('.og-consent-bar-body');
        body.hidden = !body.hidden;
        a.setAttribute('aria-expanded', String(!body.hidden));
      });
    }
    const off = () => document.removeEventListener('og:consent', onElse);
    const onElse = () => { off(); drop(n); const h = OG.notice.get(n.id); if (h) h.close(); };
    document.addEventListener('og:consent', onElse);
    OG.core.loader.style(OG.base + 'css/components/consent/consent.css', OG.version).catch(() => {});
    return {
      type: 'notice', id: n.id, notice: n.notice || 'info', order: n.order, dismissible: n.dismissible !== false,
      title: t('title'), html,
      buttons: [{ label: t('yes'), primary: true, focus: true, close: true, onClick: () => {
        off();
        drop(n);
        inst.config.consent = { state: 'yes' };
        OG.http.post(inst.apiUrl('_og/consent'), { body: { state: 'yes', where: 'bar' }, headers: OG.auth.headers(inst) })
          .then(() => { if (OG.toast) OG.toast.success(t('thanks')); }, (e) => { console.warn('[OG] consent', e); if (OG.toast) OG.toast.error(t('error')); });
        this._remember(inst, n.id, 'done');
      } }],
      onDismiss: () => { off(); drop(n); this._remember(inst, n.id, 'dismiss'); },
    };
  },

  _remember(inst, id, action) {
    OG.http.post(inst.apiUrl('_og/notices'), { body: { id, action }, headers: OG.auth.headers(inst) })
      .catch(e => console.warn('[OG] notices ' + action, id, e));
  },

  _sorted(list) {
    return [].concat(list || []).filter(Boolean)
      .map((n, i) => ({ n, i }))
      .sort((a, b) => ((a.n.order ?? 10) - (b.n.order ?? 10)) || (a.i - b.i))
      .map(x => x.n);
  },

  async _versions(inst) {
    const want = inst.config.layout?.versions;
    const foot = inst.el.querySelector('.og-nav-foot');
    if (!foot || !want || (!want.app && !want.framework)) return;
    let v = {};
    if (inst.config.auth?.enabled && OG.auth.has(inst)) {
      try { v = await OG.http.get(inst.apiUrl('og/version'), { headers: OG.auth.headers(inst) }); } catch (e) {  }
    }
    const app = v.app || inst.config.version || null;
    const parts = [], tip = [];
    if (want.app && app) { parts.push(app); tip.push('app ' + app); }
    if (want.framework && v.framework) { parts.push(v.framework); tip.push('framework ' + v.framework); }
    if (!parts.length) return;
    foot.textContent = inst.t('{{core.version}}') + ': ' + parts.join(' | ');
    foot.title = tip.join(' · ');
  }
};
