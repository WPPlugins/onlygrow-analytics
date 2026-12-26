OG.components = {
  tabs: {
    css: ['css/components/tabs/tabs.css'],
    js:  ['utils/scroll-fade/scrollFade.js',
          'components/tabs/tabsRender.js', 'components/tabs/tabsPanel.js', 'components/tabs/tabs.js']
  },
  button: {
    css: ['css/components/button/menu.css'],
    js: ['components/button/button.js', 'components/button/buttonMenu.js']
  },
  'button-group': {
    css: ['css/components/button-group/button-group.css'],
    js:  ['components/button-group/buttonGroup.js']
  },
  widgets: {
    css: ['css/components/widgets/widgets.css'],
    js:  ['components/widgets/widgetsDrag.js', 'components/widgets/widgetsCols.js', 'components/widgets/widgets.js']
  },
  picker: {
    css: ['css/components/picker/picker.css'],
    js:  ['components/picker/pickerData.js', 'components/picker/pickerRender.js', 'components/picker/pickerEvents.js', 'components/picker/pickerSource.js', 'components/picker/picker.js']
  },
  filter: {
    css: ['css/components/filter/filter.css'],
    js:  ['components/filter/filterModel.js', 'components/filter/filterRender.js', 'components/filter/filterPanel.js',
          'components/filter/filterKeys.js', 'components/filter/filterAdvanced.js', 'components/filter/filterChoose.js',
          'components/filter/filter.js']
  },
  builder: {
    css: ['css/components/builder/builder.css'],
    js:  ['components/builder/builder.js']
  },
  'date-range': {
    css: ['css/components/date-range/date-range.css'],
    js:  ['components/date-range/dateRangeCalc.js', 'components/date-range/dateRange.js']
  },
  toolbar: {
    css: ['css/components/toolbar/toolbar.css'],
    js:  ['utils/scroll-fade/scrollFade.js', 'components/toolbar/toolbar.js']
  },
  form: {
    css: ['css/components/form/form.css', 'css/components/form/repeater.css', 'css/components/form/checklist.css', 'css/components/button-group/button-group.css'],
    js:  ['components/form/formFields.js', 'components/form/formFormat.js', 'components/form/formConditions.js', 'components/form/formValidation.js', 'components/form/formRepeater.js', 'components/form/formFieldsFrom.js', 'components/form/formChecklistFrom.js', 'components/form/form.js']
  },
  group:           { alias: 'form' },
  repeater:        { alias: 'form' },
  'fields-from':   { alias: 'form' },
  'checklist-from':{ alias: 'form' },
  text:     { alias: 'form' },
  email:    { alias: 'form' },
  password: { alias: 'form' },
  number:   { alias: 'form' },
  date:     { alias: 'form' },
  textarea: { alias: 'form' },
  select:   { alias: 'form' },
  checkbox: { alias: 'form' },
  radio:    { alias: 'form' },
  uploader: {
    css: ['css/components/uploader/uploader.css'],
    js:  ['components/uploader/uploaderQueue.js',   'components/uploader/uploaderInput.js',
          'components/uploader/uploaderValue.js',   'components/uploader/uploaderDest.js',
          'components/uploader/uploaderFolderNew.js', 'components/uploader/uploaderFolders.js',
          'components/uploader/uploaderUrl.js',
          'components/uploader/uploaderZone.js',    'components/uploader/uploaderGallery.js',
          'components/uploader/uploader.js']
  },
  modal: {
    css: ['css/components/modal/modal.css'],
    js:  ['components/modal/modalRender.js', 'components/modal/modal.js']
  },
  datatable: {
    js: ['utils/scroll-fade/scrollFade.js',
         'components/datatable/datatablePaginate.js', 'components/datatable/datatableHints.js', 'components/datatable/datatableColumns.js',
         'components/datatable/datatableExport.js', 'components/datatable/datatableSelect.js',
         'components/datatable/datatable.js']
  },
  toast: {
    css: ['css/components/toast/toast.css'],
    js:  ['components/toast/toast.js']
  },
  expander: {
    css: ['css/components/expander/expander.css'],
    js:  ['components/expander/expander.js']
  },
  tooltip: {
    css: ['css/components/tooltip/tooltip.css'],
    js:  ['components/tooltip/tooltipPosition.js', 'components/tooltip/tooltipRender.js',
          'components/tooltip/tooltipTour.js', 'components/tooltip/tooltip.js']
  },
  preview: {
    css: ['css/components/preview/preview.css'],
    js:  ['components/preview/preview.js']
  },
  notice: {
    css: ['css/components/notice/notice.css'],
    js:  ['components/notice/notice.js']
  },
  consent: {
    css: ['css/components/consent/consent.css'],
    js:  ['components/consent/consent.js']
  },
  family: {
    css: ['css/components/family/family.css'],
    js:  ['components/family/family.js']
  }
};

OG.notice = OG.notice || { get() { return null; } };

OG.openModal = async function (cfg) {
  await OG.core.components.ensure('modal');
  return OG.modal.open(cfg);
};

OG.toast = (function () {
  const HANDLE = ['update', 'set', 'stripes', 'resolve', 'success', 'error', 'close'];
  const defer = (p) => {
    const stub = { then: (ok, err) => p.then(ok, err) };
    HANDLE.forEach(m => {
      stub[m] = (...a) => { p.then(h => h && typeof h[m] === 'function' && h[m](...a)); return stub; };
    });
    return stub;
  };
  const boot = {};
  ['show', 'success', 'error', 'warning', 'info', 'loading', 'progress', 'clearAll'].forEach(m => {
    boot[m] = (...a) => defer(OG.core.components.ensure('toast').then(() => OG.toast[m](...a)));
  });
  return boot;
})();

OG.expander = {
  scan(root, inst) {
    const r = root || document;
    const hit = (r.matches && r.matches('textarea[data-og-expand]'))
             || (r.querySelector && r.querySelector('textarea[data-og-expand]'));
    if (!hit) return Promise.resolve(false);
    return OG.core.components.ensure('expander').then(() => OG.expander.scan(r, inst));
  }
};

OG.preview = {
  open(url, opts) {
    return OG.core.components.ensure('preview').then(() => OG.preview.open(url, opts));
  }
};

OG.tooltip = {
  _wired: true,
  defaults: {},
  show(el, cfg, inst) { return OG.core.components.ensure('tooltip').then(() => OG.tooltip.show(el, cfg, inst)); },
  tour(steps, opts)   { return OG.core.components.ensure('tooltip').then(() => OG.tooltip.tour(steps, opts)); },
  hide() {}, hideAll() {},
  attach(el, cfg = {}) {
    el.setAttribute('data-og-tooltip', cfg.text || '');
    el.setAttribute('data-og-tooltip-opts', JSON.stringify({ ...cfg, text: undefined }));
    return el;
  },
};
['pointerover', 'focusin', 'click'].forEach((type) => document.addEventListener(type, (e) => {
  const t = e.target && e.target.closest && e.target.closest('[data-og-tooltip],[data-og-tooltip-desc]');
  if (!t) return;
  if (OG.tooltip._real) return OG.tooltip._handle(type, t, e);
  OG.core.components.ensure('tooltip').then(() => OG.tooltip._handle(type, t, e));
}, true));

OG.core.components = {
  loaded:   new Set(),
  _inflight: {},

  ensure(name) {
    if (this.loaded.has(name)) return Promise.resolve(true);
    if (this._inflight[name]) return this._inflight[name];

    const m = OG.components && OG.components[name];
    if (!m) return Promise.resolve(false);

    if (m.alias) {
      this._inflight[name] = this.ensure(m.alias).then(r => {
        this.loaded.add(name);
        delete this._inflight[name];
        return r;
      });
      return this._inflight[name];
    }

    this._inflight[name] = (async () => {
      await Promise.all((m.css || []).map(u => OG.core.loader.style(OG.base + u)));
      for (const j of (m.js || [])) await OG.core.loader.script(OG.base + j);
      this.loaded.add(name);
      delete this._inflight[name];
      return true;
    })();

    return this._inflight[name];
  }
};
