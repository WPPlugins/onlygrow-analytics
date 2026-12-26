OG.tabs = OG.tabs || {};

OG.tabs.showPanel = async function (panel, tab, inst) {
  if (!panel || !tab) return;

  const cache = panel.closest('.og-tabs')._cache;

  for (const el of panel.children) {
    el.hidden = el.dataset.tab !== tab.id;
  }

  const root = panel.closest('.og-tabs');
  const shown = (box, first) => root.dispatchEvent(new CustomEvent('og:tabs:show',
    { bubbles: true, detail: { id: tab.id, panel: box, first } }));

  if (cache.has(tab.id)) { shown(cache.get(tab.id), false); return; }

  const box = document.createElement('div');
  box.className = 'og-tab-body';
  box.dataset.tab = tab.id;
  panel.appendChild(box);

  try {
    if (tab.src) {
      const data = await inst.loadViewData(tab.src);
      await inst.renderViewData(data, box);
    } else {
      await OG.core.render.node(tab.children || [], box, inst);
    }
    await OG.tabs._wireForm(box, inst);

    if (tab.onLoad) inst._runHook(tab.onLoad, box);
  } catch (e) {
    console.error('[OG] tab', tab.id, e);
    box.innerHTML = `<div class="og-view-error">No se pudo cargar la pestaña "${tab.id}"</div>`;
  }

  cache.set(tab.id, box);
  shown(box, true);
};

OG.tabs._wireForm = async function (box, inst) {
  const form = box.closest('form');
  if (!form || !OG.form) return;

  if (OG.form.loadRemoteSelects) await OG.form.loadRemoteSelects(box, inst);
  if (OG.form.refill)            await OG.form.refill(box);
  if (OG.form.conditions)        OG.form.conditions.init(form);
  if (OG.form.setupMirrors)      OG.form.setupMirrors(form, inst);
  if (OG.expander)               OG.expander.scan(box, inst);
  if (OG.form.format)            OG.form.format.scan(box);
};

OG.tabs.revealFor = function (el, inst) {
  let opened = false;
  let body   = el && el.closest ? el.closest('.og-tab-body') : null;

  while (body) {
    const root = body.parentElement && body.parentElement.closest('.og-tabs');
    if (body.hidden && root) {
      const btn = root.querySelector(`:scope > .og-tabs-header > [data-tab="${body.dataset.tab}"]`);
      if (btn) { btn.click(); opened = true; }
    }
    body = root ? root.closest('.og-tab-body') : null;
  }
  return opened;
};
