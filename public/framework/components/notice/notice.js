OG.notice = {
  TYPES: ['info', 'success', 'warning', 'error'],

  wp() { return document.body.classList.contains('wp-admin'); },

  get(id, root = document) {
    const el = root.querySelector(`[data-og-notice="${CSS.escape(String(id))}"]`);
    return el ? el._ogNotice : null;
  },

  build(cfg, inst) {
    const el = document.createElement('div');
    const handle = { el, cfg: { ...cfg }, inst };
    handle.update = (patch) => { Object.assign(handle.cfg, patch || {}); this._paint(handle); return handle; };
    handle.close = () => this._close(handle);
    el._ogNotice = handle;
    if (cfg.id) {
      el.dataset.ogNotice = cfg.id;
      OG.core.render.ident(el, 'og-notice', cfg.id);
    }
    this._paint(handle);
    return handle;
  },

  _paint(h) {
    const c = h.cfg, el = h.el, wp = this.wp();
    const type = this.TYPES.includes(c.notice) ? c.notice : 'info';
    const keep = [...el.classList].filter(k => k.startsWith('og-notice--'));
    el.className = ['notice', 'notice-' + type, 'inline', 'og-notice', 'og-notice-' + type,
      c.dismissible ? 'is-dismissible' : '', ...keep].filter(Boolean).join(' ');
    el.setAttribute('role', type === 'error' || type === 'warning' ? 'alert' : 'status');
    el.toggleAttribute('aria-busy', !!c.loading);
    el.innerHTML = '';

    const p = document.createElement('p');
    p.className = 'og-notice-text';
    if (c.title) {
      const b = document.createElement('strong');
      b.textContent = h.inst ? h.inst.t(c.title) : c.title;
      p.append(b, ' ');
    }
    const body = document.createElement('span');
    if (c.html != null) body.innerHTML = c.html;
    else body.textContent = h.inst ? h.inst.t(c.text || '') : (c.text || '');
    p.appendChild(body);
    el.appendChild(p);

    const buttons = [].concat(c.buttons || []);
    if (buttons.length || c.loading) {
      const row = document.createElement('p');
      row.className = 'og-notice-actions';
      for (const b of buttons) row.appendChild(this._button(h, b, wp));
      if (c.loading) {
        const s = document.createElement('span');
        s.className = wp ? 'spinner is-active og-notice-spinner-wp' : 'og-notice-spinner';
        s.setAttribute('aria-hidden', 'true');
        row.appendChild(s);
      }
      el.appendChild(row);
    }

    if (c.dismissible) {
      const x = document.createElement('button');
      x.type = 'button';
      x.className = 'notice-dismiss og-notice-dismiss';
      const sr = document.createElement('span');
      sr.className = 'screen-reader-text';
      sr.textContent = h.inst ? h.inst.t('{{core.notice_dismiss}}') : 'Dismiss this notice.';
      x.appendChild(sr);
      x.addEventListener('click', () => {
        this._call(h, c.onDismiss);
        h.close();
      });
      el.appendChild(x);
    }
  },

  _button(h, b, wp) {
    const btn = document.createElement(b.href ? 'a' : 'button');
    if (b.href) {
      btn.href = b.href;
      if (b.target) { btn.target = b.target; btn.rel = 'noopener'; }
    } else {
      btn.type = 'button';
      btn.disabled = !!h.cfg.loading || !!b.disabled;
    }
    btn.className = (wp ? (b.primary ? 'button button-primary' : 'button')
      : 'og-btn og-btn-sm ' + (b.primary ? 'og-btn-primary' : 'og-btn-outline')) + (b.focus ? ' og-notice-focus' : '');
    btn.textContent = h.inst ? h.inst.t(b.label || '') : (b.label || '');
    btn.addEventListener('click', () => {
      this._call(h, b.onClick);
      if (b.close) h.close();
    });
    return btn;
  },

  _call(h, ref) {
    if (!ref) return;
    try {
      if (typeof ref === 'function') return ref(h.inst, h);
      if (h.inst) return h.inst._runHook(ref, h);
      const fn = String(ref).split('.').reduce((o, k) => (o ? o[k] : null), window);
      if (typeof fn === 'function') return fn(null, h);
    } catch (e) { console.error('[OG] notice', ref, e); }
  },

  _close(h) {
    const el = h.el;
    if (!el.isConnected) return;
    el.classList.add('og-notice-leaving');
    setTimeout(() => el.remove(), 200);
  },
};

OG.core.render.register('notice', (node, el, inst) => {
  el.appendChild(OG.notice.build(node, inst).el);
});
