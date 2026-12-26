OG.core.i18n = {
  catalogs: {},
  _loaded:  new Map(),

  _tree(locale) { return this.catalogs[locale] || (this.catalogs[locale] = {}); },

  reset() {
    this.catalogs = {};
    this._loaded.clear();
  },

  _merge(dst, src) {
    for (const k in src) {
      const v = src[k];
      if (v && typeof v === 'object' && !Array.isArray(v)) {
        this._merge(dst[k] && typeof dst[k] === 'object' ? dst[k] : (dst[k] = {}), v);
      } else dst[k] = v;
    }
    return dst;
  },

  async loadCore(locale) {
    const tag = 'core:' + locale + ':' + (OG.version || '');
    if (!this._loaded.has(tag)) {
      this._loaded.set(tag, OG.core.loader.json(OG.base + 'lang/' + locale + '.json')
        .then(data => this._merge(this._tree(locale), data))
        .catch(() => {  }));
    }
    return this._loaded.get(tag);
  },

  async loadExt(inst, ext, locale) {
    const tag = 'ext:' + ext + ':' + locale + ':' + (inst.version || '');
    if (!this._loaded.has(tag)) {
      this._loaded.set(tag, OG.core.loader.json(inst.extPath(ext, 'lang/' + locale + '.json'), inst.version)
        .then(data => {
          const tree = this._tree(locale);
          this._merge(tree[ext] && typeof tree[ext] === 'object' ? tree[ext] : (tree[ext] = {}), data);
        })
        .catch(() => {  }));
    }
    return this._loaded.get(tag);
  },

  async ensureExt(inst, ext) {
    if (!ext) return;
    const locales = inst.fallbackLang !== inst.lang ? [inst.lang, inst.fallbackLang] : [inst.lang];
    await Promise.all(locales.map(l => this.loadExt(inst, ext, l)));
  },

  lookup(key, locale) {
    let node = this.catalogs[locale];
    for (const seg of key.split('.')) {
      if (!node || typeof node !== 'object') return null;
      node = node[seg];
    }
    return typeof node === 'string' ? node : null;
  },

  key(key, locale, fallback, params) {
    let text = this.lookup(key, locale);
    if (text == null && fallback && fallback !== locale) text = this.lookup(key, fallback);
    if (text == null) return key;
    if (params) {
      for (const k in params) text = text.split('{' + k + '}').join(params[k] == null ? '' : params[k]);
    }
    return text;
  },

  translate(str, locale, fallback, params) {
    if (typeof str !== 'string' || str.indexOf('{{') === -1) return str;
    return str.replace(/\{\{\s*([\w.\-]+)\s*\}\}/g, (_, k) => this.key(k, locale, fallback, params));
  },

  apply(inst, obj) {
    const walk = (v) => {
      if (typeof v === 'string') return this.translate(v, inst.lang, inst.fallbackLang);
      if (Array.isArray(v)) { for (let i = 0; i < v.length; i++) v[i] = walk(v[i]); return v; }
      if (v && typeof v === 'object') { for (const k in v) v[k] = walk(v[k]); return v; }
      return v;
    };
    return walk(obj);
  }
};
