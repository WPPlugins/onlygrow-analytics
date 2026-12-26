OG.tooltipPosition = (() => {
  const OPP = { top: 'bottom', bottom: 'top', left: 'right', right: 'left' };

  function room(r, vw, vh) {
    return { top: r.top, bottom: vh - r.bottom, left: r.left, right: vw - r.right };
  }

  function compute(r, size, o = {}) {
    const vw = window.innerWidth, vh = window.innerHeight;
    const off = o.offset != null ? o.offset : 10;
    const m = o.margin != null ? o.margin : 8;
    const pad = o.arrowPad != null ? o.arrowPad : 14;
    const space = room(r, vw, vh);
    const need = { top: size.h + off, bottom: size.h + off, left: size.w + off, right: size.w + off };

    let side = o.placement || 'top';
    if (side === 'auto') side = Object.keys(space).sort((a, b) => space[b] - space[a])[0];
    if (o.flip !== false && space[side] < need[side] + m && space[OPP[side]] >= need[OPP[side]] + m) side = OPP[side];

    const vertical = side === 'top' || side === 'bottom';
    const align = o.align || 'center';
    let x, y;
    if (vertical) {
      y = side === 'top' ? r.top - off - size.h : r.bottom + off;
      x = align === 'start' ? r.left : align === 'end' ? r.right - size.w : r.left + r.width / 2 - size.w / 2;
      x = Math.max(m, Math.min(x, vw - m - size.w));
    } else {
      x = side === 'left' ? r.left - off - size.w : r.right + off;
      y = align === 'start' ? r.top : align === 'end' ? r.bottom - size.h : r.top + r.height / 2 - size.h / 2;
      y = Math.max(m, Math.min(y, vh - m - size.h));
    }

    const len = vertical ? size.w : size.h;
    const start = vertical ? r.left - x : r.top - y;
    const end = start + (vertical ? r.width : r.height);
    let arrow = align === 'start' ? pad : align === 'end' ? len - pad : len / 2;
    if (align === 'center') arrow = start + (end - start) / 2;
    arrow = Math.max(Math.max(pad, start + 4), Math.min(arrow, Math.min(len - pad, end - 4)));
    if (end - start < 8) arrow = Math.max(pad, Math.min((start + end) / 2, len - pad));
    return { side, x: Math.round(x), y: Math.round(y), arrow: Math.round(arrow) };
  }

  return { compute, opposite: (s) => OPP[s] };
})();
