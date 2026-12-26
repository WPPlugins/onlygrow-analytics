class Og {
  constructor(config) {
    this.config = config;
    this.slug   = config.slug;
    this.el     = document.querySelector(config.mount);
    this.appUrl = config.paths?.app || './';
    this.middleUrl = config.paths?.middle || this.appPath('../middle/');
    this.middleExts = new Set();
    this.outerExts = config.paths?.extensions || {};
    this.views  = new Map();
    this.version = OG.dev ? OG.version : (config.version || OG.version);
  }

  appPath(p) {
    const b = this.appUrl.endsWith('/') ? this.appUrl : this.appUrl + '/';
    return b + p;
  }

  middlePath(p) {
    const b = this.middleUrl.endsWith('/') ? this.middleUrl : this.middleUrl + '/';
    return b + p;
  }

  extPath(slug, p) {
    const rel = `extensions/${slug}/${p}`;
    const outer = Object.prototype.hasOwnProperty.call(this.outerExts, slug) && this.outerExts[slug];
    if (outer) return (outer.endsWith('/') ? outer : outer + '/') + rel;
    return this.middleExts.has(slug) ? this.middlePath(rel) : this.appPath(rel);
  }

  assetPath(p) {
    const m = /^extensions\/([^/]+)\/(.+)$/.exec(p);
    return m ? this.extPath(m[1], m[2]) : this.appPath(p);
  }

  _loadCore() {
    const i18n = OG.core.i18n;
    return Promise.all([i18n.loadCore(this.lang), this.fallbackLang !== this.lang ? i18n.loadCore(this.fallbackLang) : null]);
  }

  async _loadLayers() {
    try {
      const m = await OG.core.loader.json(this.middlePath('manifest.json'), this.version);
      (m.extensions || []).forEach(slug => this.middleExts.add(slug));
    } catch (e) {  }
  }

  resourceUrl(kind, src) {
    const [ext, ...rest] = src.split('/');
    return this.extPath(ext, `${kind}/${rest.join('/')}.json`);
  }

  apiUrl(path = '') {
    const base = (this.config.api || (OG.base + '../')).replace(/\/+$/, '');
    return base + '/' + String(path).replace(/^\/+/, '');
  }

  t(str, params) {
    return OG.core.i18n.translate(str, this.lang, this.fallbackLang, params);
  }

  mode() { return this.el.getAttribute('data-mode') || 'light'; }

  setMode(m) {
    const mode = Og.resolveMode(m);
    this.el.setAttribute('data-mode', mode);
    document.documentElement.setAttribute('data-mode', mode);
    try { localStorage.setItem('og:mode:' + this.slug, mode); } catch (e) {  }
    this._syncModeBtn();
    return mode;
  }

  static resolveMode(m) {
    if (m === 'auto') return window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    return m === 'dark' ? 'dark' : 'light';
  }

  toggleMode() { return this.setMode(this.mode() === 'dark' ? 'light' : 'dark'); }

  _syncModeBtn() {
    if (!this._modeBtn) return;
    const dark = this.mode() === 'dark';
    this._modeBtn.textContent = dark ? '☀' : '☾';
    this._modeBtn.title = dark ? 'Modo claro' : 'Modo oscuro';
  }

  async boot() {
    if (!this.el) { console.error('[OG] mount no encontrado:', this.config.mount); return; }

    this.lang         = this.config.lang || 'en';
    this.fallbackLang = this.config.fallbackLang || this.lang;
    await Promise.all([this._loadCore(), this._loadLayers()]);
    this.config.title = this.t(this.config.title || '');

    this.el.classList.add('og-instance');
    if (this.slug) this.el.setAttribute('data-og-slug', this.slug);
    const themeName = this.config.theme?.name || 'default';
    this.el.setAttribute('data-theme', themeName);
    let savedMode = null;
    if (this.config.theme?.toggle !== false) {
      try { savedMode = localStorage.getItem('og:mode:' + this.slug); } catch (e) {  }
    }
    const initialMode = Og.resolveMode(savedMode || this.config.theme?.mode || 'light');
    this.el.setAttribute('data-mode', initialMode);
    document.documentElement.setAttribute('data-mode', initialMode);

    if (themeName !== 'default') {
      await OG.core.loader.style(OG.base + 'css/themes/' + themeName + '/theme.css');
    }

    if (this.config.auth?.enabled && !OG.auth.has(this)) return OG.auth.showLogin(this);

    if (this.config.auth?.enabled) await OG.auth.hydrate(this);
    if (this._closing) return;

    return this.enter();
  }

  async enter(target) {
    await OG.core.layout.build(this);
    await OG.core.nav.build(this);
    OG.core.layout.slots(this);

    this.routes = this.config.route?.enabled ? OG.core.router.claim(this) : false;

    if (target) {
      OG.core.nav.select(this, target, { replace: true });
    } else if (this.routes && OG.core.router.segments().length) {
      await OG.core.router.apply({ initial: true });
    } else {
      const def = this.config.nav?.default;
      if (def) OG.core.nav.select(this, def, { replace: true });
    }

    if (this.config.auth?.enabled) OG.auth.watch(this);
    this._intro();
  }

  async _intro() {
    if (this.config.site === null && OG.siteSetup) await OG.siteSetup.open(this);
    const wizard = [].concat(this.config.notices || []).find(n => n && n.wizard);
    if (!wizard) return;
    try {
      if (!OG.wizard) await OG.core.loader.script(OG.base + 'core/wizard.js', OG.version);
      await OG.wizard.open(this, wizard);
    } catch (e) {
      console.warn('[OG] wizard', e);
    }
  }

  async _applyRoute(segs, opts = {}) {
    const [navId, ...rest] = segs;
    const view = OG.core.nav.idToView(this, navId) || this.config.nav?.default;
    if (!view) return;

    const data  = await this.loadViewData(view);
    const isTab = rest.length && (data.tabs || []).some(t => t.id === rest[0]);
    const tabId = isTab ? rest[0] : null;

    if (this._screen !== view || this._screenTab !== tabId) {
      OG.core.nav.mark(this, view);
      await this.loadView(view, tabId);
    }

    await this._applyAction(data, isTab ? rest.slice(1) : rest, opts);
  }

  _routeBase() {
    const segs = OG.core.router.segments();
    return this._actionKey ? segs.slice(0, segs.length - this._actionKey.split('/').length) : segs;
  }

  async _applyAction(data, segs, opts = {}) {
    const key = segs.join('/');
    if (key === (this._actionKey || '')) return;
    this._exitAction();
    if (!key) return;

    const match = this._matchRoute(data.routes, segs);
    if (!match) return console.warn('[OG] ruta sin acción declarada:', key);

    this._actionKey = key;
    OG.core.router._action = { base: this._routeBase(), back: !opts.initial };
    await this._runHook(match.hook, match.params);
  }

  _exitAction() {
    if (!this._actionKey) return;
    this._actionKey = null;
    OG.core.router._action = null;
    OG.modal?.closeAll?.({ fromRoute: true });
  }

  _matchRoute(routes, segs) {
    if (!routes) return null;
    const entries = Object.entries(routes);
    for (const dynamic of [false, true]) {
      for (const [pattern, hook] of entries) {
        const p = pattern.split('/').filter(Boolean);
        if (p.length !== segs.length) continue;
        if (p.some(s => s[0] === ':') !== dynamic) continue;
        const params = {};
        let ok = true;
        for (let i = 0; i < p.length; i++) {
          if (p[i][0] === ':') params[p[i].slice(1)] = decodeURIComponent(segs[i]);
          else if (p[i] !== segs[i]) { ok = false; break; }
        }
        if (ok) return { hook, params };
      }
    }
    return null;
  }

  async loadViewData(src, kind = 'views') {
    const cacheKey = kind + ':' + src;
    if (this.views.has(cacheKey)) return this.views.get(cacheKey);

    await OG.core.i18n.ensureExt(this, src.split('/')[0]);
    const url  = this.resourceUrl(kind, src);
    const data = await OG.core.loader.json(url, this.version);
    OG.core.i18n.apply(this, data);

    if (data.styles)  await Promise.all(data.styles.map(s  => OG.core.loader.style(this.assetPath(s), this.version)));
    if (data.scripts) await Promise.all(data.scripts.map(s => OG.core.loader.script(this.assetPath(s), this.version)));

    this.views.set(cacheKey, data);
    return data;
  }

  async loadView(src, tab) {
    const content = this.el.querySelector('.og-content');
    if (!content) return;
    this._exitAction();
    this._kept = this._kept || new Map();
    const screen = () => [...content.childNodes].filter(n => !this._isSlot(n));
    if (this._screenKeep && this._screen && this._screen !== src) {
      const frag = document.createDocumentFragment();
      screen().forEach(n => frag.appendChild(n));
      this._kept.set(this._screen, frag);
    } else {
      screen().forEach(n => n.remove());
    }
    this._screen = src;
    this._screenTab = tab || null;
    try {
      const data = await this.loadViewData(src);
      const title = this.el.querySelector('.og-header-title');
      if (title && data.title) title.textContent = data.title;
      [...content.classList].forEach(c => c.startsWith('og-view--') && content.classList.remove(c));
      OG.core.render.ident(content, 'og-view', src.split('/')[0] + '-' + (data.id || src.split('/').pop()));
      this._screenKeep = !!data.keepAlive;
      const kept = data.keepAlive ? this._kept.get(src) : null;
      if (kept && this._screen === src) {
        this._kept.delete(src);
        content.appendChild(kept);
        this._slotsLast(content);
        await OG.core.layout.footer(this, data, src);
        this._fire(content, 'og:view:show', { id: data.id, kept: true });
        return;
      }
      await this.renderViewData(data, content, { tab, screen: true });
      this._slotsLast(content);
      if (this._screen === src) await OG.core.layout.viewSlot(this, content, src, data);
      if (this._screen === src) await OG.core.layout.footer(this, data, src);
    } catch (e) {
      console.error('[OG] vista', src, e);
      [...content.childNodes].filter(n => !this._isSlot(n)).forEach(n => n.remove());
      content.insertAdjacentHTML('beforeend', `<div class="og-view-error">${this.t('{{core.view_error}}', { src })}</div>`);
      this._slotsLast(content);
      OG.core.layout.footer(this, null, src);
    }
  }

  _isSlot(n) {
    return n.nodeType === 1 && (n.dataset.ogSlot === 'content_top' || n.dataset.ogSlot === 'content_bottom');
  }

  _slotsLast(content) {
    const bottom = content.querySelector(':scope > [data-og-slot="content_bottom"]');
    if (bottom && bottom !== content.lastElementChild) content.appendChild(bottom);
  }

  async renderViewData(data, el, opts = {}) {
    if (data.can && !OG.auth.can(this, data.can)) {
      el.insertAdjacentHTML('beforeend', `<div class="og-view-denied">${this.t('{{core.view_denied}}')}</div>`);
      return;
    }
    this._fire(el, 'og:view:render', { phase: 'start', id: data.id });
    if (data.tabs) {
      await OG.core.render.node(
        { type: 'tabs', tabs: data.tabs, level: 'view', active: opts.tab, screen: opts.screen },
        el, this);
    } else {
      await OG.core.render.node(data.children || [], el, this);
    }
    if (data.onLoad) this._runHook(data.onLoad, el);
    this._fire(el, 'og:view:render', { phase: 'end', id: data.id });
  }

  _fire(el, name, detail) {
    el.dispatchEvent(new CustomEvent(name, { bubbles: true, detail: { ...detail, inst: this } }));
  }

  _runHook(ref, arg) {
    try {
      const fn = ref.split('.').reduce((o, k) => (o ? o[k] : null), window);
      if (typeof fn === 'function') return fn(this, arg);
      console.warn('[OG] onLoad no encontrado:', ref);
    } catch (e) { console.error('[OG] onLoad', ref, e); }
  }
}


OG.boot = function (config) {
  const inst = new Og(config);
  OG.instances[config.slug] = inst;
  inst.boot();
  return inst;
};

OG._drain = function () {
  const q = Array.isArray(window.OGBoot) ? window.OGBoot : [];
  window.OGBoot = { push: (cfg) => OG.boot(cfg) };
  q.forEach((cfg) => OG.boot(cfg));
};

window.Og = Og;
