OG.table = OG.table || {};

OG.table._hintSeen = OG.table._hintSeen || new Set();

OG.table.moreHint = function (wrap, frame, node, inst) {
  if (node.moreHint === false) return;
  const key = node.id || location.pathname;
  if (OG.table._hintSeen.has(key)) return;
  const label = OG.table._msg(inst, 'table_more', 'Más columnas →');
  const btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'og-table-more';
  btn.hidden = true;
  btn.title = label;
  btn.setAttribute('aria-label', label);
  btn.innerHTML = (OG.icons && OG.icons.get('chevron-right')) || '›';
  if (!OG.icons) OG.core.loader.script(OG.base + 'icons/set.js').then(() => { btn.innerHTML = OG.icons.get('chevron-right') || '›'; }).catch(() => {});
  frame.appendChild(btn);
  let done = false;
  const dismiss = () => {
    if (done) return;
    done = true;
    OG.table._hintSeen.add(key);
    btn.classList.add('is-gone');
    setTimeout(() => btn.remove(), 250);
  };
  const sync = () => { if (!done) btn.hidden = !wrap.classList.contains('can-right'); };
  new MutationObserver(sync).observe(wrap, { attributes: true, attributeFilter: ['class'] });
  sync();
  wrap.addEventListener('scroll', () => { if (wrap.scrollLeft > 24) dismiss(); }, { passive: true });
  btn.addEventListener('click', () => {
    wrap.scrollTo({ left: wrap.scrollWidth, behavior: 'smooth' });
    dismiss();
  });
};

OG.table.truncateTips = function (tbody, node, inst) {
  if (node.truncateTips === false) return;
  let tip = null, on = null;
  const cut = (el) => {
    const cs = getComputedStyle(el);
    return cs.textOverflow === 'ellipsis' && el.scrollWidth > el.clientWidth + 1;
  };
  tbody.addEventListener('pointerover', (e) => {
    let el = e.target;
    while (el && el !== tbody && !(el.nodeType === 1 && cut(el))) el = el.tagName === 'TD' ? null : el.parentElement;
    if (!el || el === tbody || el === on) return;
    on = el;
    const text = el.textContent.trim();
    if (!text) return;
    Promise.resolve(OG.tooltip.show(el, { text, trigger: 'manual', placement: 'top' }, inst)).then((h) => {
      if (on === el) tip = h; else if (h) OG.tooltip.hide(h);
    });
  });
  tbody.addEventListener('pointerout', (e) => {
    if (!on || (e.relatedTarget && on.contains(e.relatedTarget))) return;
    on = null;
    if (tip) { OG.tooltip.hide(tip); tip = null; }
  });
};
