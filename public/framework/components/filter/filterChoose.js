OG.filter = OG.filter || {};

OG.filter.choose = async function (anchor, node, inst, preset = null) {
  if (!anchor || !anchor.isConnected) return null;
  const host = document.createElement('span');
  host.className = 'og-filter-anchor og-filter-chooser';
  anchor.insertAdjacentElement('afterend', host);
  const p = await OG.filter.mount({ ...node, layout: 'bar', pin: false, persist: null, onChange: null,
    value: preset ? [{ id: preset.id, op: preset.op, value: preset.value }] : [] }, host, inst);
  if (node.applyLabel) p.applyLabel = node.applyLabel;
  return new Promise((resolve) => {
    let done = false;
    const finish = (r) => {
      if (done) return;
      done = true;
      setTimeout(() => host.remove(), 0);
      resolve(r);
    };
    p.wrap.addEventListener('og:filter:change', (e) => {
      const v = (e.detail && e.detail.value) || [];
      const list = Array.isArray(v) ? v : (v.groups || []).flatMap(g => g.items);
      finish(list.length ? list[list.length - 1] : (preset ? { remove: true } : null));
    });
    p.onClose = () => setTimeout(() => finish(null), 0);
    const cond = preset && p.tree.groups[0].items[0];
    OG.filter.open(p, anchor, cond ? { uid: cond.uid } : {});
  });
};
