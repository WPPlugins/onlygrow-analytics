OG.hooks = OG.hooks || {
  _map: new Map(),
  _ready: new WeakMap(),

  on(name, fn, order = 10) {
    if (typeof fn !== 'function') return;
    const list = this._map.get(name) || [];
    list.push({ fn, order: Number(order) || 10, i: list.length });
    list.sort((a, b) => (a.order - b.order) || (a.i - b.i));
    this._map.set(name, list);
  },

  apply(name, value, ...args) {
    for (const h of this._map.get(name) || []) {
      try {
        const out = h.fn(value, ...args);
        if (out !== undefined) value = out;
      } catch (e) { console.warn('[OG] hook ' + name, e); }
    }
    return value;
  },

  has(name) { return (this._map.get(name) || []).length > 0; },

  ready(inst) {
    if (!inst) return Promise.resolve();
    if (this._ready.has(inst)) return this._ready.get(inst);
    const slugs = Object.keys(inst.outerExts || {});
    const own = [].concat(inst.config.boot || []).reduce((chain, f) => chain
      .then(() => OG.core.loader.script(inst.assetPath(f), inst.version))
      .catch(e => console.warn('[OG] boot ' + f, e)), Promise.resolve());
    const p = Promise.all([own].concat(slugs.map(slug => Promise.all([
      OG.core.i18n.ensureExt(inst, slug),
      OG.core.loader.json(inst.extPath(slug, 'index.json'), inst.version)
        .then(ext => Promise.all([].concat((ext && ext.boot) || []).map(f => OG.core.loader.script(inst.extPath(slug, f), inst.version)))),
    ]).catch(e => console.warn('[OG] boot de ' + slug, e))))).then(() => {});
    this._ready.set(inst, p);
    return p;
  },
};
