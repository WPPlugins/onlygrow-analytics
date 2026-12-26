OG.core.render = {
  types: {},

  register(type, fn) { this.types[type] = fn; },

  identSlug(v) { return String(v).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); },

  ident(el, base, id) {
    if (id == null || id === '') return;
    el.classList.add(base, base + '--' + this.identSlug(id));
  },

  target(node, el) {
    if (!node || !node.showIf) return el;
    const holder = document.createElement('div');
    holder.className = 'og-cond';
    holder.dataset.showif = JSON.stringify(node.showIf);
    el.appendChild(holder);
    return holder;
  },

  title: {
    live(tpl) {
      if (Array.isArray(tpl)) return tpl.some(t => this.live(t));
      return !!tpl && (tpl.indexOf('{field:') >= 0 || tpl.indexOf('{fn:') >= 0);
    },

    resolve(tpl, scope, o) {
      o = o || {};
      if (Array.isArray(tpl)) {
        let last = '';
        for (const t of tpl) {
          last = this.resolve(t, scope, o);
          if (last.trim() !== '') return last;
        }
        return last;
      }
      let s = String(tpl == null ? '' : tpl);
      for (const k in (o.vars || {})) s = s.replace(new RegExp('\\{' + k + '\\}', 'g'), o.vars[k]);
      if (s.indexOf('{field:') >= 0)
        s = s.replace(/\{field:([^}]+)\}/g, (_, name) => this.val(scope, name.trim(), o.own));
      if (s.indexOf('{fn:') >= 0)
        s = s.replace(/\{fn:([^}]+)\}/g, (_, path) => {
          const fn = path.trim().split('.').reduce((x, k) => (x ? x[k] : null), window);
          if (typeof fn !== 'function') { console.warn('[OG] título {fn}:', path, 'no es función'); return ''; }
          try { return fn(scope, { index: o.index, inst: o.inst }) || ''; }
          catch (e) { console.warn('[OG] título {fn}:', path, e); return ''; }
        });
      return s;
    },

    val(scope, base, own) {
      for (const c of scope.querySelectorAll('[name]')) {
        if ((c.dataset.ogName || c.getAttribute('name')) !== base) continue;
        if (own && !own(c)) continue;
        if (c.type === 'checkbox') return c.checked ? (c.value || '✓') : '';
        if (c.type === 'radio')    { if (c.checked) return c.value; continue; }
        if (c.tagName === 'SELECT') { const o = c.options[c.selectedIndex]; return o ? o.textContent : c.value; }
        return c.value;
      }
      return '';
    },

    watch(scope, own, update) {
      scope.querySelectorAll('input, select, textarea').forEach(c => {
        if (own && !own(c)) return;
        c.addEventListener('input', update);
        c.addEventListener('change', update);
      });
    }
  },

  async node(node, el, inst) {
    if (node == null) return;
    if (Array.isArray(node)) {
      for (const n of node) await this.node(n, el, inst);
      return;
    }
    if (typeof node === 'string') {
      el.insertAdjacentHTML('beforeend', node);
      return;
    }
    if (node.can && inst) {
      const acc = OG.auth.access(inst, node.can);
      if (acc === 'hide') return;
      if (acc === 'disable') {
        const before = el.lastChild;
        await this.node({ ...node, can: null }, el, inst);
        const added = [];
        for (let c = before ? before.nextSibling : el.firstChild; c; c = c.nextSibling) added.push(c);
        OG.auth.disable(added, inst);
        return;
      }
    }
    let fn = this.types[node.type];
    if (!fn && OG.core.components && await OG.core.components.ensure(node.type)) {
      fn = this.types[node.type];
    }
    if (!fn) {
      el.insertAdjacentHTML('beforeend', `<!-- og: tipo desconocido "${node.type}" -->`);
      return;
    }
    await fn(node, el, inst);
  }
};


OG.core.render.register('html', (node, el) => {
  el.insertAdjacentHTML('beforeend', node.html || '');
});

OG.core.render.register('card', async (node, el, inst) => {
  el = OG.core.render.target(node, el);
  const box = document.createElement('div');
  box.className = 'og-card' + (node.static ? ' og-card-static' : '') + (node.class ? ' ' + node.class : '');
  OG.core.render.ident(box, 'og-card', node.id);
  el.appendChild(box);
  await OG.core.render.node(node.children || [], box, inst);
});

OG.core.render.register('section', async (node, el, inst) => {
  el = OG.core.render.target(node, el);
  const act = node.active || {};
  const box = document.createElement('div');
  box.className = 'og-section'
    + ((node.open || node.alwaysOpen) ? ' is-open' : '')
    + (node.alwaysOpen ? ' og-section--locked' : '')
    + (node.class ? ' ' + node.class : '');
  OG.core.render.ident(box, 'og-section', node.id);
  const badge = node.badge
    ? `<span class="og-badge og-badge-${node.badge.variant || 'info'} og-section-badge">${node.badge.text || ''}</span>`
    : '';
  const toggle = node.alwaysOpen ? ''
    : '<span class="og-section-toggle"><svg viewBox="0 0 24 24" width="14" height="14" fill="none"'
      + ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
      + '<path d="M9 6l6 6-6 6"/></svg></span>';
  box.innerHTML = '<div class="og-section-header">' + toggle + badge
    + '<span class="og-section-title"></span><span class="og-section-hint"></span><span class="og-section-count"></span>'
    + '<div class="og-section-actions"></div></div>'
    + '<div class="og-section-body"></div>';
  el.appendChild(box);

  const body = box.querySelector('.og-section-body');
  const out  = box.querySelector('.og-section-title');
  const hint = box.querySelector('.og-section-hint');
  const own  = (c) => c.closest('.og-section-body') === body;

  out.textContent = OG.core.render.title.resolve(node.title, body, { own, inst });
  hint.textContent = OG.core.render.title.resolve(node.hint, body, { own, inst });
  if (node.desc) {
    const d = document.createElement('p');
    d.className = 'og-section-desc';
    d.textContent = node.desc;
    body.appendChild(d);
  }
  await OG.core.render.node(node.children || [], body, inst);
  if (OG.core.render.title.live(node.title)) {
    const paint = () => { out.textContent = OG.core.render.title.resolve(node.title, body, { own, inst }); };
    paint();
    OG.core.render.title.watch(body, own, paint);
  }

  if (OG.core.render.title.live(node.hint)) {
    const paint = () => { hint.textContent = OG.core.render.title.resolve(node.hint, body, { own, inst }); };
    paint();
    OG.core.render.title.watch(body, own, paint);
    box.querySelector('.og-section-actions').addEventListener('change', paint);
  }

  if (act.enabled) {
    const actions = box.querySelector('.og-section-actions');
    if (act.states) {
      for (const k of ['on', 'off']) {
        const s = document.createElement('span');
        s.className = 'og-section-state og-section-state--' + k;
        s.textContent = act.states[k] || '';
        actions.appendChild(s);
      }
    }
    const cb = document.createElement('input');
    cb.type = 'checkbox';
    cb.className = 'og-section-active';
    if (act.switch) {
      cb.setAttribute('role', 'switch');
      cb.classList.add('og-switch');
      if (act.switch === 'text') cb.classList.add('og-switch-text');
    }
    cb.checked = act.value !== false;
    cb.title = act.label || 'Activo';
    cb.setAttribute('aria-label', act.label || 'Activo');
    cb.setAttribute('name', act.name || 'activo');
    cb.addEventListener('click', (e) => e.stopPropagation());
    actions.appendChild(cb);
  }

  if (!node.alwaysOpen)
    box.querySelector('.og-section-header').addEventListener('click', () => box.classList.toggle('is-open'));

  if (node.count) {
    const cnt  = box.querySelector('.og-section-count');
    const tick = () => { cnt.textContent = body.querySelectorAll(node.count).length || ''; };
    new MutationObserver(tick).observe(body, { childList: true, subtree: true });
    tick();
  }
});

OG.core.render.prefixView = function (node, prefix) {
  if (!prefix) return node;
  const pon = (v) => (typeof v === 'string' && v ? prefix + '.' + v : v);

  const walk = (n) => {
    if (Array.isArray(n)) return n.forEach(walk);
    if (!n || typeof n !== 'object') return;

    if (n.name && n.type !== 'section' && n.type !== 'view') n.name = pon(n.name);
    if (n.showIf && n.showIf.field) n.showIf.field = pon(n.showIf.field);
    if (n.type === 'fields-from') { n.on = pon(n.on); n.into = pon(n.into); }

    Object.keys(n).forEach((k) => {
      if (k === 'fields' && n.type === 'repeater') return;
      if (n[k] && typeof n[k] === 'object') walk(n[k]);
    });
  };

  walk(node);
  return node;
};

OG.core.render.register('view', async (node, el, inst) => {
  const box = document.createElement('div');
  box.className = 'og-view';
  el.appendChild(box);
  let data;
  try {
    data = await inst.loadViewData(node.src);
  } catch (e) {
    console.error('[OG] view', node.src, e);
    box.remove();
    return;
  }
  const ext = node.src.split('/')[0];
  OG.core.render.ident(box, 'og-view', ext + '-' + (data.id || node.src.split('/').pop()));
  if (node.prefix) {
    data = OG.core.render.prefixView(JSON.parse(JSON.stringify(data)), node.prefix);
  }
  await inst.renderViewData(data, box);
});
