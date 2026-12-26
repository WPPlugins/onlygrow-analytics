OG.menu = {
  _n: 0,
  esc: s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])),

  async attach(btn, items, inst, opts = {}) {
    if (!btn || btn._ogMenu) return btn && btn._ogMenu;
    if (!OG.icons) { try { await OG.core.loader.script(OG.base + 'icons/set.js'); } catch (e) {  } }
    const id = 'og-menu-' + (++OG.menu._n);
    const anchor = document.createElement('span');
    anchor.className = 'og-menu-anchor';
    anchor.innerHTML = `<div class="og-menu-pop" id="${id}" role="menu" tabindex="-1" hidden><ul class="og-menu-list"></ul></div>`;
    btn.insertAdjacentElement('afterend', anchor);
    const m = { btn, inst, items: items || [], opts, anchor, pop: anchor.firstChild, open: false, active: -1 };
    m.list = m.pop.firstChild;
    btn._ogMenu = m;
    btn.setAttribute('aria-haspopup', 'menu');
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-controls', id);
    OG.menu._paint(m);

    btn.addEventListener('mousedown', (e) => { if (e.button === 0) { e.preventDefault(); if (m.open) OG.menu.close(btn); else OG.menu.open(btn); } });
    btn.addEventListener('keydown', (e) => {
      if (['Enter', ' ', 'ArrowDown', 'ArrowUp'].includes(e.key)) { e.preventDefault(); OG.menu.open(btn, e.key === 'ArrowUp' ? 'last' : 'first'); }
    });
    m.list.addEventListener('mousemove', (e) => { const li = e.target.closest('.og-menu-item'); if (li) OG.menu._activate(m, +li.dataset.i); });
    m.list.addEventListener('mousedown', (e) => e.preventDefault());
    m.list.addEventListener('click', (e) => { const li = e.target.closest('.og-menu-item'); if (li) OG.menu._choose(m, +li.dataset.i); });
    m.pop.addEventListener('keydown', (e) => OG.menu._key(m, e));
    return m;
  },

  _paint(m) {
    const ico = n => (n ? `<span class="og-menu-ico">${(OG.icons && OG.icons.get(n)) || OG.menu.esc(n)}</span>` : '');
    m.list.innerHTML = m.items.map((it, i) => {
      if (it.divider) return '<li class="og-menu-divider" role="separator"></li>';
      if (it.group) return `<li class="og-menu-group" role="presentation">${OG.menu.esc(it.group)}</li>`;
      const cls = 'og-menu-item' + (it.danger ? ' is-danger' : '') + (it.disabled ? ' is-disabled' : '');
      return `<li class="${cls}" role="menuitem" id="${m.pop.id}-${i}" data-i="${i}"${it.disabled ? ' aria-disabled="true"' : ''}>${ico(it.icon)}`
        + `<span class="og-menu-text"><span class="og-menu-label">${OG.menu.esc(it.label)}</span>`
        + (it.desc ? `<span class="og-menu-desc">${OG.menu.esc(it.desc)}</span>` : '') + '</span></li>';
    }).join('');
  },

  _pickable: m => m.items.map((it, i) => (it.divider || it.group || it.disabled ? -1 : i)).filter(i => i >= 0),

  _activate(m, i) {
    m.active = i;
    m.list.querySelectorAll('.og-menu-item').forEach(li => li.classList.toggle('is-active', +li.dataset.i === i));
    const li = m.list.querySelector(`.og-menu-item[data-i="${i}"]`);
    if (li) { m.pop.setAttribute('aria-activedescendant', li.id); li.scrollIntoView({ block: 'nearest' }); } else m.pop.removeAttribute('aria-activedescendant');
  },

  open(btn, start = '') {
    const m = btn && btn._ogMenu;
    if (!m || m.open) return;
    m.open = true;
    m.pop.hidden = false;
    btn.setAttribute('aria-expanded', 'true');
    btn.classList.add('is-open');
    OG.menu._place(m);
    const p = OG.menu._pickable(m);
    OG.menu._activate(m, start === 'last' ? p[p.length - 1] : start === 'first' ? p[0] : -1);
    m.pop.focus({ preventScroll: true });
    m._outside = (e) => { if (!m.anchor.contains(e.target) && !btn.contains(e.target)) OG.menu.close(btn, false); };
    m._reflow = () => OG.menu._place(m);
    document.addEventListener('mousedown', m._outside, true);
    window.addEventListener('resize', m._reflow);
  },

  close(btn, focus = true) {
    const m = btn && btn._ogMenu;
    if (!m || !m.open) return;
    m.open = false;
    m.pop.hidden = true;
    btn.setAttribute('aria-expanded', 'false');
    btn.classList.remove('is-open');
    document.removeEventListener('mousedown', m._outside, true);
    window.removeEventListener('resize', m._reflow);
    if (focus) btn.focus();
  },

  _choose(m, i) {
    const it = m.items[i];
    if (!it || it.divider || it.group || it.disabled) return;
    OG.menu.close(m.btn);
    const arg = { value: it.value !== undefined ? it.value : i, item: it, btn: m.btn };
    const ref = it.onClick || m.opts.onSelect;
    if (typeof ref === 'function') ref(m.inst, arg);
    else if (ref && m.inst) m.inst._runHook(ref, arg);
    m.btn.dispatchEvent(new CustomEvent('og:menu:select', { bubbles: true, detail: { value: arg.value, item: it } }));
  },

  _key(m, e) {
    const p = OG.menu._pickable(m);
    const at = p.indexOf(m.active);
    const go = (k) => { e.preventDefault(); OG.menu._activate(m, p[k]); };
    if (e.key === 'ArrowDown') go(at < 0 ? 0 : (at + 1) % p.length);
    else if (e.key === 'ArrowUp') go(at <= 0 ? p.length - 1 : at - 1);
    else if (e.key === 'Home') go(0);
    else if (e.key === 'End') go(p.length - 1);
    else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); if (m.active >= 0) OG.menu._choose(m, m.active); }
    else if (e.key === 'Escape') { e.preventDefault(); OG.menu.close(m.btn); }
    else if (e.key === 'Tab') OG.menu.close(m.btn, false);
  },

  _place(m) {
    if (!m.open) return;
    const a = m.btn.getBoundingClientRect();
    const h = m.anchor.getBoundingClientRect();
    const w = m.pop.offsetWidth;
    const vw = document.documentElement.clientWidth || window.innerWidth;
    let left = m.opts.align === 'left' ? a.left : a.right - w;
    if (left + w > vw - 8) left = a.right - w;
    if (left < 8) left = Math.min(a.left, vw - 8 - w);
    m.pop.style.left = (left - h.left) + 'px';
    m.pop.style.top = (a.bottom - h.top + 4) + 'px';
  },
};
