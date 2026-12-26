OG.widgets = OG.widgets || {};

OG.widgets.cols = {
  parse(bp, half = false) {
    const val = c => (half ? Math.round((parseFloat(c) || 1) * 2) / 2 : parseInt(c, 10) || 1);
    return Object.entries(bp || {})
      .map(([w, c]) => [parseInt(w, 10), Math.min(Math.max(val(c), 1), 6)])
      .filter(([w]) => Number.isFinite(w) && w >= 0)
      .sort((a, b) => b[0] - a[0]);
  },

  pick(list, width) {
    for (const [min, cols] of list) if (width >= min) return cols;
    return 1;
  },

  bind(box, node) {
    const list = this.parse(node.breakpoints);
    if (!list.length) return false;
    const screen = node.breakpointsBy === 'screen';
    let current = 0;
    let spans = '';

    const spanOf = (w, width) => {
      if (w.dataset.spans) {
        if (!w._ogSpans) { try { w._ogSpans = this.parse(JSON.parse(w.dataset.spans), true); } catch (e) { w._ogSpans = []; } }
        return w._ogSpans.length ? this.pick(w._ogSpans, width) : 1;
      }
      return Math.round((parseFloat(w.dataset.span) || 1) * 2) / 2;
    };

    const apply = () => {
      if (!box.isConnected) return stop();
      const width = Math.round(screen ? window.innerWidth : box.clientWidth);
      const cols = this.pick(list, width);
      const kids = [...box.querySelectorAll(':scope > .og-widget')];
      const want = kids.map(w => Math.round(Math.min(spanOf(w, width), cols) * 2));
      const sig = want.join();
      if (cols === current && sig === spans) return;
      if (sig !== spans) {
        kids.forEach((w, i) => { w.style.gridColumn = 'span ' + want[i]; });
        spans = sig;
      }
      if (cols === current) return;
      current = cols;
      ['desktop', 'tablet', 'mobile', 'mini'].forEach(bp => box.style.setProperty('--og-cols-' + bp, cols * 2));
      box.dataset.cols = cols;
      box.dispatchEvent(new CustomEvent('og:widgets:cols', { bubbles: true, detail: { id: node.id, cols, width } }));
    };

    let ro = null;
    const stop = () => { if (ro) ro.disconnect(); else window.removeEventListener('resize', apply); };
    if (!screen && typeof ResizeObserver !== 'undefined') {
      ro = new ResizeObserver(apply);
      ro.observe(box);
    } else {
      window.addEventListener('resize', apply);
    }
    apply();
    return true;
  },
};
