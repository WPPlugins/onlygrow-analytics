OG.widgets = OG.widgets || {};

OG.widgets.drag = {
  EDGE: 48,
  STEP: 14,

  bind(box, onDrop) {
    box.addEventListener('pointerdown', (e) => this._start(e, box, onDrop));
    box.addEventListener('keydown', (e) => this._key(e, box, onDrop));
  },

  _own(grip, box) {
    const w = grip && grip.closest('.og-widget');
    return w && w.parentElement === box ? w : null;
  },

  _start(e, box, onDrop) {
    const grip = e.target.closest('.og-widget-grip');
    const w = this._own(grip, box);
    if (!w || e.button !== 0) return;
    e.preventDefault();
    const sx = e.clientX, sy = e.clientY;
    let st = null;

    const move = (ev) => {
      if (!st) {
        if (Math.hypot(ev.clientX - sx, ev.clientY - sy) < 4) return;
        st = this._lift(w, box, sx, sy);
      }
      st.x = ev.clientX; st.y = ev.clientY;
      this._tick(st, box);
    };
    const end = (ev) => {
      grip.removeEventListener('pointermove', move);
      grip.removeEventListener('pointerup', end);
      grip.removeEventListener('pointercancel', end);
      document.removeEventListener('keydown', esc, true);
      if (grip.hasPointerCapture && grip.hasPointerCapture(e.pointerId)) grip.releasePointerCapture(e.pointerId);
      if (st) this._drop(st, box, ev && ev.type === 'pointerup', onDrop);
    };
    const esc = (ev) => { if (ev.key === 'Escape') { ev.preventDefault(); end(null); } };

    grip.setPointerCapture(e.pointerId);
    grip.addEventListener('pointermove', move);
    grip.addEventListener('pointerup', end);
    grip.addEventListener('pointercancel', end);
    document.addEventListener('keydown', esc, true);
  },

  _lift(w, box, sx, sy) {
    const r = w.getBoundingClientRect();
    const ph = document.createElement('div');
    ph.className = 'og-widget-ph';
    ph.style.gridColumn = getComputedStyle(w).gridColumn;
    ph.style.height = r.height + 'px';
    w.before(ph);

    w.classList.add('is-dragging');
    box.classList.add('is-dragging');
    Object.assign(w.style, { width: r.width + 'px', height: r.height + 'px', left: r.left + 'px', top: r.top + 'px' });
    const now = w.getBoundingClientRect();
    return {
      w, ph, x: sx, y: sy, raf: 0, last: null,
      ox: sx - r.left, oy: sy - r.top,
      dx: now.left - r.left, dy: now.top - r.top,
      sc: this._scroller(box),
    };
  },

  _tick(st, box) {
    if (st.raf) return;
    st.raf = requestAnimationFrame(() => { st.raf = 0; this._follow(st, box); });
  },

  _follow(st, box) {
    st.w.style.left = (st.x - st.ox - st.dx) + 'px';
    st.w.style.top  = (st.y - st.oy - st.dy) + 'px';

    const under = document.elementFromPoint(st.x, st.y);
    const t = under && under.closest('.og-widget, .og-widget-ph');
    const target = t && t.parentElement === box && t !== st.ph ? t : null;
    if (target !== st.last) {
      st.last = target;
      if (target) {
        const kids = [...box.children];
        if (kids.indexOf(st.ph) < kids.indexOf(target)) target.after(st.ph); else target.before(st.ph);
      }
    }

    const area = st.sc === document.scrollingElement
      ? { top: 0, bottom: window.innerHeight } : st.sc.getBoundingClientRect();
    const dir = st.y < area.top + this.EDGE ? -1 : st.y > area.bottom - this.EDGE ? 1 : 0;
    if (dir) {
      const before = st.sc.scrollTop;
      st.sc.scrollTop += dir * this.STEP;
      if (st.sc.scrollTop !== before) this._tick(st, box);
    }
  },

  _drop(st, box, keep, onDrop) {
    cancelAnimationFrame(st.raf);
    const before = this._ids(box);
    if (keep) st.ph.replaceWith(st.w); else st.ph.remove();
    st.w.classList.remove('is-dragging');
    box.classList.remove('is-dragging');
    ['width', 'height', 'left', 'top'].forEach(p => st.w.style.removeProperty(p));
    if (keep && this._ids(box).join() !== before.join()) onDrop();
  },

  _key(e, box, onDrop) {
    const grip = e.target.closest('.og-widget-grip');
    const w = this._own(grip, box);
    const back = e.key === 'ArrowLeft' || e.key === 'ArrowUp';
    if (!w || !(back || e.key === 'ArrowRight' || e.key === 'ArrowDown')) return;
    e.preventDefault();
    let s = back ? w.previousElementSibling : w.nextElementSibling;
    while (s && !s.classList.contains('og-widget')) s = back ? s.previousElementSibling : s.nextElementSibling;
    if (!s) return;
    if (back) s.before(w); else s.after(w);
    grip.focus();
    w.classList.remove('is-moved'); void w.offsetWidth; w.classList.add('is-moved');
    onDrop();
  },

  _ids(box) {
    return [...box.children].filter(c => c.classList.contains('og-widget')).map(c => c.dataset.id);
  },

  _scroller(el) {
    for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
      const o = getComputedStyle(p).overflowY;
      if ((o === 'auto' || o === 'scroll') && p.scrollHeight > p.clientHeight) return p;
    }
    return document.scrollingElement;
  },
};
