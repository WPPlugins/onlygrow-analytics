OG.core.loader = {
  _seen: new Set(),
  _inflight: new Map(),

  _bust(url, ver) {
    return url + (url.indexOf('?') === -1 ? '?v=' + (ver || OG.version) : '');
  },

  script(url, ver) {
    url = this._bust(url, ver);
    if (this._seen.has(url)) return Promise.resolve(true);
    if (this._inflight.has(url)) return this._inflight.get(url);
    const p = new Promise((res, rej) => {
      const s = document.createElement('script');
      s.async = false;
      s.src = url;
      s.onload = () => { this._seen.add(url); res(true); };
      s.onerror = () => rej(new Error('script: ' + url));
      document.head.appendChild(s);
    });
    this._inflight.set(url, p);
    p.catch(() => {}).then(() => this._inflight.delete(url));
    return p;
  },

  style(url, ver) {
    url = this._bust(url, ver);
    if (this._seen.has(url)) return Promise.resolve(true);
    return new Promise((res, rej) => {
      const l = document.createElement('link');
      l.rel = 'stylesheet';
      l.href = url;
      l.onload = () => { this._seen.add(url); res(true); };
      l.onerror = () => rej(new Error('style: ' + url));
      document.head.appendChild(l);
    });
  },

  async json(url, ver) {
    const r = await fetch(this._bust(url, ver));
    if (!r.ok) throw new Error('HTTP ' + r.status + ' en ' + url);
    return r.json();
  }
};
