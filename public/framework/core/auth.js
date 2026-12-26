OG.auth = {
  _def: { login: '/auth/login', logout: '/auth/logout', me: '/auth/me' },

  _key(inst)  { return 'og:token:' + inst.slug; },
  _ukey(inst) { return 'og:user:'  + inst.slug; },
  _akey(inst) { return 'og:acl:'   + inst.slug; },

  user(inst)  { try { return JSON.parse(localStorage.getItem(this._ukey(inst)) || 'null'); } catch (e) { return null; } },
  setUser(inst, u) {
    try {
      if (u) localStorage.setItem(this._ukey(inst), JSON.stringify(u));
      else   localStorage.removeItem(this._ukey(inst));
    } catch (e) {  }
  },
  role(inst)  { return this.user(inst)?.role || ''; },

  acl(inst) {
    if (inst._acl) return inst._acl;
    try { inst._acl = JSON.parse(localStorage.getItem(this._akey(inst)) || 'null'); } catch (e) {  }
    return inst._acl || { abilities: [], disable: [] };
  },
  setAcl(inst, d) {
    inst._acl = d ? { abilities: d.abilities || [], disable: d.disable || [] } : null;
    try {
      if (inst._acl) localStorage.setItem(this._akey(inst), JSON.stringify(inst._acl));
      else           localStorage.removeItem(this._akey(inst));
    } catch (e) {  }
  },

  access(inst, ability) {
    if (!ability) return 'show';
    if (!inst?.config?.auth?.enabled) {
      const host = inst?.config?.abilities;
      return Array.isArray(host) ? (host.includes(ability) ? 'show' : 'hide') : 'show';
    }
    const acl = this.acl(inst);
    if (acl.abilities.includes(ability)) return 'show';
    return acl.disable.includes(ability) ? 'disable' : 'hide';
  },
  can(inst, ability) { return this.access(inst, ability) === 'show'; },

  disable(els, inst) {
    const title = inst.t('{{core.denied}}');
    for (const el of els) {
      if (!(el instanceof Element)) continue;
      el.classList.add('og-denied');
      el.setAttribute('aria-disabled', 'true');
      el.title = title;
      [el, ...el.querySelectorAll('button, input, select, textarea, fieldset')]
        .forEach(c => { if ('disabled' in c) c.disabled = true; });
    }
  },

  async hydrate(inst) {
    try {
      const d = await OG.http.get(this._url(inst, 'me'), { headers: this.headers(inst) });
      if (d && d.user) { this.setUser(inst, d.user); this.setAcl(inst, d); }
    } catch (e) {  }
  },

  TZ_KEY: 'og:tz',

  tz()       { try { return localStorage.getItem(this.TZ_KEY) || ''; } catch (e) { return ''; } },
  setTz(tz)  {
    try {
      if (tz) localStorage.setItem(this.TZ_KEY, tz);
      else    localStorage.removeItem(this.TZ_KEY);
    } catch (e) {  }
  },

  _url(inst, name) {
    const path = (inst.config.auth?.apis?.[name] || this._def[name]).replace(/^\/+/, '');
    const base = (inst.config.api || (OG.base + '../')).replace(/\/+$/, '');
    return base + '/' + path;
  },

  token(inst)   { try { return localStorage.getItem(this._key(inst)); } catch (e) { return null; } },
  has(inst)     { return !!this.token(inst); },
  headers(inst) {
    const h = {};
    const t = this.token(inst);
    if (t) h.Authorization = 'Bearer ' + t;
    const nonce = inst && inst.config && inst.config.wpNonce;
    if (nonce) h['X-WP-Nonce'] = nonce;
    return h;
  },

  async showLogin(inst) {
    await OG.core.layout.build(inst, 'auth');
    await inst.loadView(inst.config.auth.views.login);
  },

  submit(inst, form) { return OG.auth.login(inst, OG.form.collect(form)); },

  async login(inst, creds) {
    try {
      const data = await OG.http.post(this._url(inst, 'login'), { body: creds });
      if (!data.token) return OG.toast.error(data.message || inst.t('{{auth.invalid}}'));
      try { localStorage.setItem(this._key(inst), data.token); } catch (e) {  }
      this.setTz(data.user?.config?.tz || '');
      this.setUser(inst, data.user || null);
      this.setAcl(inst, data);
      await inst.enter(inst.config.auth.views.afterLogin);
    } catch (e) {
      OG.toast.error(e.status === 401 ? inst.t('{{auth.invalid}}') : inst.t('{{auth.offline}}'));
    }
  },

  async logout(inst) {
    if (inst._closing) return;
    inst._closing = true;
    this.unwatch(inst);
    try { await OG.http.post(this._url(inst, 'logout'), { headers: this.headers(inst) }); } catch (e) {  }
    try { localStorage.removeItem(this._key(inst)); } catch (e) {  }
    this.setUser(inst, null);
    this.setAcl(inst, null);
    this.setTz('');

    OG.cache.clear();
    OG.core.i18n.reset();
    await Promise.all(Object.values(OG.instances).map(i => i._loadCore()));
    try { await OG.auth.showLogin(inst); } finally { inst._closing = false; }
  },

  watch(inst) {
    this.unwatch(inst);
    const secs = inst.config.auth?.check | 0;
    if (secs <= 0) return;
    inst._authWatch = setInterval(async () => {
      if (!this.has(inst)) return this.unwatch(inst);
      try {
        const d = await OG.http.get(this._url(inst, 'me'), { headers: this.headers(inst) });
        if (d && d.user) { OG.auth.setUser(inst, d.user); OG.auth.setAcl(inst, d); }
      } catch (e) { if (e.status === 401) OG.auth.logout(inst); }
    }, secs * 1000);
  },

  unwatch(inst) { if (inst._authWatch) { clearInterval(inst._authWatch); inst._authWatch = null; } }
};
