window.ogAnalyticsVisitor = window.ogAnalyticsVisitor || (() => {
  let pending = null;

  async function open(inst, session) {
    const id = parseInt(session, 10);
    if (!inst || !id) return null;
    pending = { inst, session: id };
    return OG.openModal({ inst, view: 'analytics/modals/visitor' });
  }

  const take = () => pending;

  function instOf(el) {
    const all = Object.values((window.OG && OG.instances) || {});
    const host = el.closest('[data-og-slug]');
    return all.find(i => i.el && i.el.contains(el)) || (host && OG.instances[host.getAttribute('data-og-slug')]) || null;
  }
  function fire(e) {
    const el = e.target.closest && e.target.closest('[data-oga-visitor]');
    if (!el) return;
    if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
    e.preventDefault();
    e.stopPropagation();
    open(instOf(el), el.getAttribute('data-oga-visitor'));
  }
  document.addEventListener('click', fire, true);
  document.addEventListener('keydown', fire, true);

  return { open, take };
})();
