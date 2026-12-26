OG.core.router = {
  owner:    null,
  _suppress: false,
  _action:  null,

  claim(inst) {
    if (this.owner) {
      if (this.owner !== inst)
        console.warn('[OG] route: la URL ya tiene dueña; instancia solo-vista:', inst.slug);
      return false;
    }
    this.owner = inst;
    window.addEventListener('hashchange', () => this._onChange());
    return true;
  },

  segments() {
    return location.hash.replace(/^#\/?/, '').split('/').filter(Boolean);
  },

  _hash(segments) {
    return '#/' + segments.filter(s => s !== '' && s != null).join('/');
  },

  set(segments, opts = {}) {
    if (!this.owner) return;
    const hash = this._hash(segments);
    if (hash === location.hash) return;
    if (opts.replace && history.replaceState) {
      history.replaceState(null, '', hash);
    } else {
      this._suppress = true;
      location.hash = hash;
    }
  },

  setTab(tabId) {
    const [navId] = this.segments();
    if (!navId) return;
    if (this.owner) this.owner._screenTab = tabId;
    this.set([navId, tabId]);
  },

  go(segments) {
    if (!this.owner) return false;
    const hash = this._hash(segments);
    if (hash === location.hash) { this.apply(); return true; }
    location.hash = hash;
    return true;
  },

  goAction(inst, segs) {
    if (!this.owner || this.owner !== inst) return false;
    return this.go([...inst._routeBase(), ...segs]);
  },

  inAction() { return !!this._action; },

  exitAction(opts = {}) {
    const a = this._action;
    if (!a) return;
    this.owner?._exitAction();
    this._action = null;
    if (a.back && !opts.replace) history.back();
    else this.set(a.base, { replace: true });
  },

  _onChange() {
    if (this._suppress) { this._suppress = false; return; }
    this.apply();
  },

  async apply(opts = {}) {
    if (!this.owner) return;
    await this.owner._applyRoute(this.segments(), opts);
  }
};
