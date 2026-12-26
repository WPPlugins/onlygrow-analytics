OG.cache = {
  _m: new Map(),
  ttl: 60 * 60 * 1000,

  get(key) {
    const it = this._m.get(key);
    if (!it) return null;
    if (Date.now() > it.expiry) { this._m.delete(key); return null; }
    return it.data;
  },

  set(key, data, ttl = this.ttl) {
    this._m.set(key, { data, expiry: Date.now() + ttl });
    return data;
  },

  delete(key) {
    if (key.endsWith('*')) {
      const pre = key.slice(0, -1);
      for (const k of this._m.keys()) if (k.startsWith(pre)) this._m.delete(k);
    } else {
      this._m.delete(key);
    }
  },

  clear() { this._m.clear(); },

  local: {
    prefix: 'og:cache:',
    get(key) {
      try { const v = localStorage.getItem(this.prefix + key); return v == null ? null : JSON.parse(v); }
      catch (e) { return null; }
    },
    set(key, data) {
      try { localStorage.setItem(this.prefix + key, JSON.stringify(data)); } catch (e) {  }
      return data;
    },
    delete(key) {
      try { localStorage.removeItem(this.prefix + key); } catch (e) {  }
    },
  },
};
