OG.http = {
  _inflight: new Map(),
  _browserTz: null,

  TIMEOUT_MS: 45000,

  tz() {
    const suya = OG.auth && OG.auth.tz ? OG.auth.tz() : '';
    if (suya) return suya;
    if (this._browserTz) return this._browserTz;
    try { this._browserTz = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; }
    catch (e) { this._browserTz = 'UTC'; }
    return this._browserTz;
  },

  async request(method, url, { body, headers, cache, ttl, timeout, _wpRetry } = {}) {
    if (cache && method === 'GET') {
      const hit = OG.cache.get(cache);
      if (hit != null) return hit;
      const flying = this._inflight.get(cache);
      if (flying) return flying;
    }

    const exec = (async () => {
      const opt = { method, headers: { 'X-User-Timezone': OG.http.tz(), ...(headers || {}) } };
      if (body != null) {
        opt.headers['Content-Type'] = 'application/json';
        opt.body = JSON.stringify(body);
      }

      const ms  = timeout === undefined ? OG.http.TIMEOUT_MS : timeout;
      const ctl = (ms > 0 && typeof AbortController !== 'undefined') ? new AbortController() : null;
      const rel = ctl ? setTimeout(() => ctl.abort(), ms) : null;
      if (ctl) opt.signal = ctl.signal;

      if (opt.headers['X-WP-Nonce']) OG.http._wpListen();
      let r;
      try {
        r = await fetch(url, opt);
      } catch (e) {
        if (ctl && ctl.signal.aborted) {
          console.error('[OG:http]', method, url, 'sin respuesta en ' + ms + ' ms (abortada)');
          throw Object.assign(new Error('timeout'), { status: 0, timeout: true });
        }
        throw e;
      } finally {
        if (rel) clearTimeout(rel);
      }

      const data = await r.json().catch(() => ({}));
      if (!r.ok) {
        console.error('[OG:http]', method, url, r.status, data.message || data.error || r.statusText, data);
        if (r.status === 401) this._expired(opt.headers.Authorization);
        const old = opt.headers['X-WP-Nonce'];
        if (r.status === 403 && data.code === 'rest_cookie_invalid_nonce' && old && !_wpRetry) {
          const fresh = await OG.http.wpRenew(old);
          if (fresh) {
            const d = await OG.http.request(method, url, { body, headers: { ...(headers || {}), 'X-WP-Nonce': fresh }, timeout, _wpRetry: true });
            if (cache && method === 'GET') OG.cache.set(cache, d, ttl);
            return d;
          }
        }
        throw Object.assign(new Error(data.message || data.error || 'HTTP ' + r.status),
          { status: r.status, data });
      }
      if (cache && method === 'GET') OG.cache.set(cache, data, ttl);
      return data;
    })();

    if (cache && method === 'GET') {
      this._inflight.set(cache, exec);
      exec.finally(() => { if (this._inflight.get(cache) === exec) this._inflight.delete(cache); })
          .catch(() => {});
    }
    return exec;
  },

  _expired(authHeader) {
    if (!authHeader || !OG.auth) return;
    const token = String(authHeader).replace(/^Bearer\s+/i, '');
    if (!token) return;
    for (const inst of Object.values(OG.instances || {})) {
      if (OG.auth.token(inst) === token) { OG.auth.logout(inst); return; }
    }
  },

  wpRenew(old) {
    if (this._wpRenewing) return this._wpRenewing;
    const insts = Object.values(OG.instances || {}).filter(i => i.config && i.config.wpNonce && (!old || i.config.wpNonce === old));
    const ajax = window.ajaxurl || (insts[0] && insts[0].config.ajaxUrl);
    if (!ajax) return Promise.resolve('');
    this._wpRenewing = (async () => {
      try {
        const r = await fetch(ajax + (ajax.indexOf('?') < 0 ? '?' : '&') + 'action=rest-nonce', { credentials: 'same-origin' });
        const n = r.ok ? (await r.text()).trim() : '';
        if (!/^[a-f0-9]{10}$/.test(n)) return '';
        insts.forEach((i) => { i.config.wpNonce = n; });
        return n;
      } catch (e) { return ''; }
    })().finally(() => { this._wpRenewing = null; });
    return this._wpRenewing;
  },

  _wpListen() {
    if (this._wpBeat || !window.jQuery) return;
    this._wpBeat = true;
    window.jQuery(document).on('heartbeat-tick', (e, data) => {
      const n = data && data.rest_nonce;
      if (typeof n !== 'string' || !n) return;
      Object.values(OG.instances || {}).forEach((i) => { if (i.config && i.config.wpNonce) i.config.wpNonce = n; });
    });
  },

  USER_ERRORS: ['query_timeout'],
  message(err, fallback) {
    const d = err && err.data;
    return d && typeof d.message === 'string' && d.message && this.USER_ERRORS.indexOf(d.error) >= 0 ? d.message : fallback;
  },

  get   (url, o) { return this.request('GET',    url, o); },
  post  (url, o) { return this.request('POST',   url, o); },
  put   (url, o) { return this.request('PUT',    url, o); },
  patch (url, o) { return this.request('PATCH',  url, o); },
  delete(url, o) { return this.request('DELETE', url, o); }
};
