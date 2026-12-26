(function () {
  'use strict';

  const settings = window.ogAnalyticsConfig;
  if (!settings || !settings.collectUrl) return;

  if (window.ogAnalyticsLoaded) return;
  window.ogAnalyticsLoaded = true;

  if (navigator.webdriver || window._phantom || window.__nightmare || window.Cypress) return;

  try {
    if (settings.unignore) localStorage.removeItem('og_analytics_ignore');
    else if (localStorage.getItem('og_analytics_ignore') === '1') return;
  } catch (e) {  }

  const OnlyGrowAnalytics = {

    config: {
      endpoint:            settings.collectUrl,
      state_url:           settings.stateUrl,
      trigger_process_url: settings.processUrl,
      fingerprint:         !!settings.fingerprint,
      instant:             !!settings.instant,
      user:                settings.user || null,
      is404:               typeof settings.is404 === 'boolean' ? settings.is404 : null,
      session_duration:    settings.sessionDuration || 1800000,
      heartbeat_interval:  settings.heartbeatInterval || 10000,
      process_check:       settings.processCheck || 60000,
      behavior:            !!settings.behavior,
      download_extensions: /\.(pdf|zip|rar|7z|doc|docx|xls|xlsx|ppt|pptx|csv|mp3|mp4|avi|mov|exe|dmg|iso|tar|gz)$/i
    },

    heartbeat_interval_id: null,
    fp: null,
    view_token: null,

    async visitor_token() {
      let token = this.storage('_ac_vt');
      if (token) return token;
      token = this.fp ? await this.fp.print() : this.uuid();
      this.storage('_ac_vt', token);
      return token;
    },

    storage(key, value) {
      if (key === '_ac_st' && value === undefined) {
        let token = this.local('_ac_st');
        const last_activity = +this.local('_ac_la') || 0;
        if (!token || Date.now() - last_activity >= this.config.session_duration) {
          token = this.uuid();
          this.local('_ac_st', token);
        }
        this.update_last_activity();
        return token;
      }
      if (value !== undefined) {
        this.local(key, value);
        if (this.fp) this.fp.cookie(key, value, 365);
        return value;
      }
      return this.local(key) || (this.fp ? this.fp.cookie(key) : null);
    },

    local(key, value) {
      try {
        if (value === undefined) return localStorage.getItem(key);
        localStorage.setItem(key, value);
      } catch (error) {}
      return value;
    },

    load_fp() {
      return new Promise((resolve) => {
        if (window.ogAnalyticsFp || !settings.fpUrl) return resolve(window.ogAnalyticsFp || null);
        const script = document.createElement('script');
        script.src = settings.fpUrl;
        script.onload = () => resolve(window.ogAnalyticsFp || null);
        script.onerror = () => resolve(null);
        document.head.appendChild(script);
      });
    },

    async pageview(from) {
      if (this.config.fingerprint) this.fp = await this.load_fp();
      const visitor_token = await this.visitor_token();
      const session_token = this.storage('_ac_st');
      const entry_params  = this.entry_params_manager(session_token);

      this.view_token = this.uuid();
      const payload = {
        action:        'pageview',
        visitor_token: visitor_token,
        session_token: session_token,
        view_token:    this.view_token,
        url:           location.href,
        referrer:      from || document.referrer,
        title:         document.title,
        viewport:      innerWidth + 'x' + innerHeight,
        page_status:   this.page_status()
      };
      if (navigator.maxTouchPoints > 0) payload.mtp = navigator.maxTouchPoints;
      const bt = this.bot_traits();
      if (bt) payload.bt = bt;
      const hx = await this.high_entropy();
      if (hx && (hx.m || hx.pv || hx.ff.length)) payload.hx = hx;

      if (entry_params) {
        payload.utm    = entry_params.utm;
        payload.params = entry_params.params;
      }

      if (this.config.user) {
        payload.user = this.config.user;
      }

      if (!this.storage('_ac_dp2')) {
        payload.device_profile = this.device_profile();
        this.storage('_ac_dp2', '1');
      }

      this.send(payload);
      this.start_heartbeat();
      if (this.config.instant) setTimeout(() => this.trigger_process(), 1000);
    },

    high_entropy() {
      const uad = navigator.userAgentData;
      if (!uad || typeof uad.getHighEntropyValues !== 'function') return null;
      const fresh = uad.getHighEntropyValues(['model', 'platformVersion', 'formFactors']).then(v => {
        const hx = { m: v.model || '', pv: v.platformVersion || '', ff: Array.isArray(v.formFactors) ? v.formFactors : [] };
        this.storage('_ac_hx', JSON.stringify(hx));
        return hx;
      }).catch(() => null);
      try {
        const saved = JSON.parse(this.storage('_ac_hx') || 'null');
        if (saved && typeof saved === 'object' && Array.isArray(saved.ff)) return saved;
      } catch (e) {  }
      return Promise.race([fresh, new Promise(r => setTimeout(() => r(null), 300))]);
    },

    trigger_process() {
      fetch(this.config.trigger_process_url, {
        method: 'POST', keepalive: true, body: new URLSearchParams({ action: 'onlygrow_analytics_process' })
      }).catch(() => {});
    },

    spa() {
      let path = location.pathname, href = location.href;
      const changed = () => setTimeout(() => {
        if (location.pathname === path) return;
        const from = href;
        path = location.pathname;
        href = location.href;
        this.config.is404 = null;
        this._duration = 0;
        this.pageview(from);
      }, 100);
      const push = history.pushState;
      history.pushState = function () {
        const result = push.apply(this, arguments);
        changed();
        return result;
      };
      addEventListener('popstate', changed);
    },

    bot_traits() {
      const n = navigator, s = screen, ua = n.userAgent, touch = n.maxTouchPoints > 0;
      return (!s.width || !s.height ? 1 : 0)
        | (!n.languages || !n.languages.length ? 2 : 0)
        | (/Chrome\//.test(ua) && !/; wv\)/.test(ua) && !window.chrome ? 4 : 0)
        | (!touch && n.plugins && !n.plugins.length ? 8 : 0)
        | (!touch && s.width > 0 && s.width === s.height ? 16 : 0)
        | (!outerWidth && !outerHeight ? 32 : 0);
    },

    device_profile() {
      return {
        tz:  Intl.DateTimeFormat().resolvedOptions().timeZone,
        dm:  navigator.deviceMemory || null,
        ts:  'ontouchstart' in window ? 1 : 0,
        cd:  screen.colorDepth,
        lg:  navigator.languages ? navigator.languages.join(',') : navigator.language,
        dnt: navigator.doNotTrack,
        ce:  navigator.cookieEnabled ? 1 : 0,
        aw:  screen.availWidth,
        ah:  screen.availHeight,
        sw:  screen.width,
        sh:  screen.height,
        pr:  window.devicePixelRatio || 1
      };
    },

    page_status() {
      if (typeof this.config.is404 === 'boolean') return this.config.is404 ? 404 : 200;
      const body  = document.body;
      const title = document.title.toLowerCase();
      if ((body && body.classList.contains('error404')) || title.includes('404') || title.includes('not found')) return 404;
      if (title.includes('410') || title.includes('gone')) return 410;
      return 200;
    },

    entry_params_manager(session_token) {
      if (this.local('_ac_ep') === session_token) return null;
      const search_params = new URLSearchParams(location.search);
      if (!search_params.toString()) return null;

      const utm = {};
      let has_utm = false;
      for (const key of ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content']) {
        const value = search_params.get(key);
        if (value) { utm[key] = value; has_utm = true; }
      }

      const params = {};
      let has_params = false;
      search_params.forEach((value, key) => {
        if (!key.startsWith('utm_')) { params[key] = value; has_params = true; }
      });

      if (!has_utm && !has_params) return null;
      this.local('_ac_ep', session_token);
      return { utm: has_utm ? utm : null, params: has_params ? params : null };
    },

    start_heartbeat() {
      if (this.heartbeat_interval_id) clearInterval(this.heartbeat_interval_id);
      if (!this._last_input) this._last_input = Date.now();
      let duration = this._duration || 0;
      this.heartbeat_interval_id = setInterval(() => {
        if (Date.now() - this._last_input >= this.config.session_duration) {
          clearInterval(this.heartbeat_interval_id);
          this._idle = true;
          return;
        }
        duration += this.config.heartbeat_interval / 1000;
        this._duration = duration;
        this.update_last_activity();
        this.send({
          action:        'heartbeat',
          session_token: this.storage('_ac_st'),
          view_token:    this.view_token,
          duration:      duration
        });
      }, this.config.heartbeat_interval);

      if (!this._listening) {
        this._listening = true;
        addEventListener('pagehide', () => {
          clearInterval(this.heartbeat_interval_id);
          this.send({ action: 'leave', session_token: this.storage('_ac_st'), view_token: this.view_token });
        });
        addEventListener('pageshow', (e) => { if (e.persisted && !document.hidden) this.wake(true); });
        document.addEventListener('visibilitychange', () => {
          document.hidden ? clearInterval(this.heartbeat_interval_id) : this.wake(true);
        });
        ['mousemove', 'pointerdown', 'keydown', 'wheel', 'touchstart', 'scroll'].forEach(type =>
          addEventListener(type, () => this.wake(false), { passive: true, capture: true }));
      }
    },

    wake(resume) {
      this._last_input = Date.now();
      if (!this._idle && !resume) return;
      this._idle = false;
      if (Date.now() - (+this.local('_ac_la') || 0) >= this.config.session_duration) {
        this._duration = 0;
        this.pageview(location.href);
      } else {
        this.start_heartbeat();
      }
    },

    start_auto_process() {
      const check = async () => {
        let due = false;
        try {
          const bucket   = Math.floor(Date.now() / this.config.process_check);
          const response = await fetch(this.config.state_url + '?t=' + bucket, { cache: 'no-cache' });
          if (response.status === 404) {
            due = true;
          } else if (response.ok) {
            const state = await response.json();
            due = !state || !state.next || Date.now() / 1000 >= state.next;
          }
        } catch (error) {}
        if (due) this.trigger_process();
        this.local('_ac_lp', String(Date.now()));
      };
      if (!this.config.state_url) return;
      const start_interval = () => setInterval(check, this.config.process_check);
      const elapsed = Date.now() - (+this.local('_ac_lp') || 0);
      if (elapsed >= this.config.process_check) {
        check();
        start_interval();
      } else {
        setTimeout(() => { check(); start_interval(); }, this.config.process_check - elapsed);
      }
    },

    update_last_activity() {
      this.local('_ac_la', String(Date.now()));
    },

    send(data) {
      const body = JSON.stringify(data);
      const sent = navigator.sendBeacon
        ? navigator.sendBeacon(this.config.endpoint, new Blob([body], { type: 'application/json' }))
        : false;
      if (!sent) {
        fetch(this.config.endpoint, {
          method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true
        }).catch(() => {});
      }
    },

    track(event_type, data = {}) {
      this.send({
        action: 'event', session_token: this.storage('_ac_st'), view_token: this.view_token,
        event_type: event_type, event_data: data
      });
    },

    plugin(plugin_slug, plugin_action, data = {}) {
      this.send({
        action: 'plugin', session_token: this.storage('_ac_st'), view_token: this.view_token,
        plugin_slug: plugin_slug, plugin_action: plugin_action, plugin_data: data
      });
    },

    auto_track() {
      document.addEventListener('click', (event) => {
        const anchor = event.target.closest && event.target.closest('a');
        if (!anchor || !anchor.href) return;
        if (['javascript:', 'mailto:', 'tel:', '#'].some(prefix => anchor.href.startsWith(prefix))) return;
        let url;
        try { url = new URL(anchor.href); } catch (error) { return; }

        if (this.config.download_extensions.test(url.pathname)) {
          const file_name = url.pathname.split('/').pop();
          this.track('download', { url: anchor.href, file: file_name, ext: file_name.split('.').pop().toLowerCase() });
        } else if (url.hostname !== location.hostname) {
          this.track('outbound', { url: anchor.href, domain: url.hostname, text: (anchor.textContent || '').trim().substring(0, 100) });
        }
      });
    },

    uuid() {
      return crypto.randomUUID
        ? crypto.randomUUID()
        : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, char => {
            const random = Math.random() * 16 | 0;
            return (char === 'x' ? random : (random & 0x3 | 0x8)).toString(16);
          });
    }
  };

  const init = () => {
    const queue = window.OnlyGrowAnalytics && window.OnlyGrowAnalytics._q;
    window.OnlyGrowAnalytics = OnlyGrowAnalytics;

    OnlyGrowAnalytics.pageview();
    OnlyGrowAnalytics.spa();
    OnlyGrowAnalytics.start_auto_process();
    if (OnlyGrowAnalytics.config.behavior) OnlyGrowAnalytics.auto_track();

    (queue || []).forEach(args => {
      if (args[0] === '_plugin') OnlyGrowAnalytics.plugin(args[1], args[2], args[3]);
      else OnlyGrowAnalytics.track(args[0], args[1]);
    });
  };

  const start = () => {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
  };
  const whenSeen = () => {
    if (document.visibilityState !== 'hidden') return start();
    const seen = () => {
      if (document.visibilityState === 'hidden') return;
      document.removeEventListener('visibilitychange', seen);
      start();
    };
    document.addEventListener('visibilitychange', seen);
  };
  if (document.prerendering) document.addEventListener('prerenderingchange', whenSeen, { once: true });
  else whenSeen();
})();
