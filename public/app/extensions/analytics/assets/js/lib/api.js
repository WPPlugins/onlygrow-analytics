window.ogAnalyticsApi = (() => {
  const headers = inst => Object.assign({ 'X-Lang': inst.lang || 'en' }, inst.config.wpNonce ? { 'X-WP-Nonce': inst.config.wpNonce } : {});

  const stale = err => !!(err && ((err.data && err.data.code === 'rest_cookie_invalid_nonce') || (err.status === 403 && err.data === -1)));

  const blocked = err => {
    if (!err || err.timeout || stale(err)) return false;
    if (err.status === 0 || err.status === undefined) return true;
    const code = err.data && err.data.code;
    return typeof code === 'string' && code.indexOf('rest_') === 0;
  };
  const empty = data => data && typeof data === 'object' && !Array.isArray(data) && Object.keys(data).length === 0;

  const viaAjax = (inst, method, path, body, opts = {}) => {
    const url = inst.config.ajaxUrl + '?action=onlygrow_analytics_rest&_wpnonce=' + encodeURIComponent(inst.config.wpNonce || '')
      + '&route=' + encodeURIComponent(path);
    const lang = { 'X-Lang': inst.lang || 'en' };
    return method === 'GET' ? OG.http.get(url, { ...opts, headers: lang }) : OG.http.post(url, { body, headers: lang });
  };

  const warn = inst => {
    if (inst._ogaRestWarned) return;
    inst._ogaRestWarned = true;
    if (window.OG && OG.toast) OG.toast.warning(inst.t('{{analytics.rest_fallback}}'));
  };

  const call = async (inst, method, path, body, opts = {}, retried = false) => {
    const again = async (err) => {
      if (retried || !stale(err) || !OG.http.wpRenew || !(await OG.http.wpRenew(inst.config.wpNonce))) throw err;
      return call(inst, method, path, body, opts, true);
    };
    if (inst._ogaAjax && inst.config.ajaxUrl) return viaAjax(inst, method, path, body, opts).catch(again);
    let data;
    try {
      data = method === 'GET'
        ? await OG.http.get(inst.apiUrl(path), { ...opts, headers: headers(inst) })
        : await OG.http.post(inst.apiUrl(path), { body, headers: headers(inst) });
    } catch (err) {
      if (!inst.config.ajaxUrl || !blocked(err)) throw err;
      inst._ogaAjax = true;
      warn(inst);
      return viaAjax(inst, method, path, body, opts);
    }
    if (empty(data) && inst.config.ajaxUrl) {
      inst._ogaAjax = true;
      warn(inst);
      return viaAjax(inst, method, path, body, opts);
    }
    return data;
  };

  const scopes = [];
  const extraFor = (path) => {
    if (path.indexOf('stats/') !== 0) return '';
    for (let i = scopes.length - 1; i >= 0; i--) {
      const sc = scopes[i];
      if (sc.el.isConnected && sc.el.getClientRects().length) return sc.extra() || '';
    }
    return '';
  };

  return {
    get(inst, path, opts = {}) {
      const extra = extraFor(path);
      if (extra) {
        path += (path.indexOf('?') < 0 ? '?' + extra.replace(/^&/, '') : extra);
        if (opts.cache) opts = { ...opts, cache: opts.cache + '|' + extra };
      }
      return call(inst, 'GET', path, null, opts);
    },
    scope(el, extra) {
      if (el && typeof extra === 'function' && !scopes.some(s => s.el === el)) scopes.push({ el, extra });
    },
    extra(path = 'stats/') {
      return extraFor(path);
    },
    post(inst, path, body) {
      return call(inst, 'POST', path, body);
    },
  };
})();
