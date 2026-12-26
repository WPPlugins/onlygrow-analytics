OG.core.nav = {
  async build(inst) {
    const box = inst.el.querySelector('.og-nav-menu') || inst.el.querySelector('.og-nav');
    if (!box) return;

    const icons = OG.core.loader.script(OG.base + 'icons/set.js').catch(() => {  });

    let menu = await this.collect(inst);
    OG.core.i18n.apply(inst, menu);

    menu = this._filterByRole(menu, OG.auth.role(inst), inst);

    const tabs = inst.config.layout?.type === 'iconbar';
    inst._subGroups = null;

    inst._navItems = this._leaves(menu);

    await icons;
    box.innerHTML = this._renderItems(menu, tabs);
    if (tabs) OG.core.subnav.init(inst, menu);

    box.addEventListener('click', (e) => {
      const grp = e.target.closest('.og-nav-group-btn');
      if (grp) { grp.closest('.og-nav-group')?.classList.toggle('is-open'); return; }
      const a = e.target.closest('.og-nav-item');
      if (!a) return;
      e.preventDefault();
      if (a.dataset.group) return OG.core.subnav.open(inst, a.dataset.group);
      this.select(inst, a.dataset.view);
    });

    inst._nav = box;
  },

  async collect(inst) {
    const sig = [inst.version, inst.lang, OG.auth.role(inst), Object.keys(inst.outerExts || {}).join(','),
      (inst.config.abilities || []).join(',')].join('|');
    const hit = this._cacheGet(inst, sig);
    if (hit) {
      await Promise.all(hit.exts.map(slug => OG.core.i18n.ensureExt(inst, slug)));
      return hit.menu;
    }

    const manifestPath = inst.config.nav?.manifest || 'manifest.json';
    let manifest;
    try {
      manifest = await OG.core.loader.json(inst.appPath(manifestPath), inst.version);
    } catch (e) {
      if (inst.config.nav?.source) {
        try { return this._order((await OG.core.loader.json(inst.appPath(inst.config.nav.source), inst.version)).items || []); }
        catch (e2) { return []; }
      }
      return [];
    }
    const slugs = [...inst.middleExts];
    for (const slug of manifest.extensions || []) {
      if (inst.middleExts.has(slug)) console.warn(`[OG] la extensión "${slug}" ya existe en middle/: se ignora la de app/`);
      else slugs.push(slug);
    }
    for (const slug of Object.keys(inst.outerExts || {})) {
      if (slugs.includes(slug)) console.warn(`[OG] la extensión "${slug}" ya existe: se ignora la de fuera`);
      else slugs.push(slug);
    }
    let complete = true;
    const loaded = await Promise.all(slugs.map(slug =>
      OG.core.loader.json(inst.extPath(slug, 'index.json'), inst.version)
        .then(ext => ({ slug, ext }), () => { complete = false; return null; })));
    const exts = loaded.filter(it => it
      && it.ext.enabled !== false
      && !(it.ext.role && OG.auth.role(inst) !== it.ext.role))
      .map(it => !it.ext.can ? it : { ...it, ext: { ...it.ext,
        menu: (it.ext.menu || []).map(m => m.can ? m : { ...m, can: it.ext.can }) } });

    await Promise.all(exts.map(({ slug }) => OG.core.i18n.ensureExt(inst, slug)));

    const usaZonas = exts.some(({ ext }) => (ext.menu || []).some(m => m.zone));
    const menu = usaZonas ? this._byZones(inst, exts, manifest.zones || {}) : this._byBlocks(exts);
    if (complete) this._cacheSet(inst, sig, exts.map(e => e.slug), menu);
    return menu;
  },

  _byBlocks(exts) {
    const menu   = [];
    const groups = new Map();
    for (const { ext } of this._sortByOrder(exts, e => e.ext.order)) {
      this._order(ext.menu || []).forEach(m => {
        if (m.children && m.id && groups.has(m.id)) {
          const g = groups.get(m.id);
          g.children = this._order([...g.children, ...m.children]);
          return;
        }
        const entry = m.children ? { ...m, children: [...m.children] } : m;
        if (entry.children && entry.id) groups.set(entry.id, entry);
        menu.push(entry);
      });
    }
    return menu;
  },

  _cacheKey(inst) { return 'og:nav:' + inst.slug; },

  _cacheGet(inst, sig) {
    try {
      const c = JSON.parse(localStorage.getItem(this._cacheKey(inst)) || 'null');
      return c && c.sig === sig && Array.isArray(c.menu) && Array.isArray(c.exts) ? c : null;
    } catch (e) { return null; }
  },

  _cacheSet(inst, sig, exts, menu) {
    try { localStorage.setItem(this._cacheKey(inst), JSON.stringify({ sig, exts, menu })); }
    catch (e) {  }
  },

  forget(inst) {
    try { localStorage.removeItem(this._cacheKey(inst)); } catch (e) {  }
  },

  ZONES: ['head', 'primary', 'secondary', 'system', 'foot'],

  ZONE_DEFAULT: 'primary',

  _byZones(inst, exts, labels) {
    const porZona = {};
    this.ZONES.forEach(z => { porZona[z] = []; });
    const groups = new Map();

    this._sortByOrder(exts, e => e.ext.order).forEach(({ slug, ext }, extIdx) => {
      (ext.menu || []).forEach((m, i) => {
        let zona = m.zone || this.ZONE_DEFAULT;
        if (!this.ZONES.includes(zona)) {
          console.warn(`[OG] zona desconocida "${m.zone}" en ${slug}: va a ${this.ZONE_DEFAULT}`);
          zona = this.ZONE_DEFAULT;
        }

        if (m.children && m.id && groups.has(m.id)) {
          const g = groups.get(m.id);
          g.entry.children = this._order([...g.entry.children, ...m.children]);
          return;
        }

        const entry = m.children ? { ...m, children: [...m.children] } : m;
        if (entry.children && entry.id) groups.set(entry.id, { entry, zona });
        porZona[zona].push({ entry, order: typeof m.order === 'number' ? m.order : (i + 1) * 10,
                             ext: extIdx, i });
      });
    });

    const menu = [];
    for (const z of this.ZONES) {
      const items = porZona[z]
        .sort((a, b) => (a.order - b.order) || (a.ext - b.ext) || (a.i - b.i))
        .map(w => w.entry);
      if (!items.length) continue;

      const label = this._zoneLabel(inst, labels[z]);
      if (label) menu.push({ separator: label, zone: z });
      else if (menu.length) menu.push({ separator: '', gap: true, zone: z });
      menu.push(...items);
    }
    return menu;
  },

  _zoneLabel(inst, def) {
    if (!def) return '';
    if (typeof def === 'string') return def;
    return def[inst.lang] || def[inst.fallbackLang] || def.en || Object.values(def)[0] || '';
  },

  _sortByOrder(list, getOrder) {
    return list
      .map((it, i) => ({ it, order: typeof getOrder(it) === 'number' ? getOrder(it) : (i + 1) * 10, i }))
      .sort((a, b) => (a.order - b.order) || (a.i - b.i))
      .map(w => w.it);
  },

  _order(list) {
    const withKids = list.map(it => it.children ? { ...it, children: this._order(it.children) } : it);
    return this._sortByOrder(withKids, it => it.order);
  },

  _filterByRole(list, role, inst) {
    const kept = list.reduce((out, it) => {
      if (it.role && it.role !== role) return out;
      const acc = it.can ? OG.auth.access(inst, it.can) : 'show';
      if (acc === 'hide') return out;
      if (it.children) {
        const kids = this._filterByRole(it.children, role, inst);
        if (kids.some(k => k.view || k.children)) out.push({ ...it, children: kids, denied: acc === 'disable' });
      } else {
        out.push(acc === 'disable' ? { ...it, denied: true } : it);
      }
      return out;
    }, []);
    return kept.filter((it, i) => {
      if (it.view || it.children) return true;
      for (let j = i + 1; j < kept.length; j++) {
        if (kept[j].view || kept[j].children) return true;
        if (kept[j].separator !== undefined) return false;
      }
      return false;
    });
  },

  _leaves(list) {
    const out = [];
    for (const it of list) {
      if (it.children) out.push(...this._leaves(it.children));
      else if (it.view) out.push(it);
    }
    return out;
  },

  _renderItems(list, tabs) {
    return list.map(it => {
      if (it.separator !== undefined) {
        return `<div class="og-nav-sep${it.gap ? ' og-nav-sep--gap' : ''}"${it.zone ? ` data-zone="${it.zone}"` : ''}>${it.separator || ''}</div>`;
      }
      if (it.children && tabs) return `<a class="og-nav-item${it.denied ? ' og-denied' : ''}" data-group="${it.id}" href="#">
          <span class="og-nav-icon">${this.icon(it.icon)}</span>
          <span class="og-nav-label">${it.label || it.id}</span>
        </a>`;
      if (it.children) return `
        <div class="og-nav-group${it.denied ? ' og-denied' : ''}">
          <button class="og-nav-group-btn" type="button">
            <span class="og-nav-icon">${this.icon(it.icon)}</span>
            <span class="og-nav-label">${it.label || it.id}</span>
            <span class="og-nav-chevron" aria-hidden="true"></span>
          </button>
          <div class="og-nav-group-items">${this._renderItems(it.children)}</div>
        </div>`;
      return `<a class="og-nav-item${it.denied ? ' og-denied' : ''}" data-view="${it.view}" href="#">
          <span class="og-nav-icon">${this.icon(it.icon)}</span>
          <span class="og-nav-label">${it.label || it.id}</span>
        </a>`;
    }).join('');
  },

  icon(name) {
    return (name && OG.icons && OG.icons.get(name)) || name || '';
  },

  mark(inst, view) {
    const nav = inst._nav;
    if (!nav) return;
    let active = null;
    nav.querySelectorAll('.og-nav-item').forEach(a => {
      const on = a.dataset.view === view;
      a.classList.toggle('is-active', on);
      if (on) active = a;
    });
    if (active) active.closest('.og-nav-group')?.classList.add('is-open');
    if (inst._subGroups) OG.core.subnav.sync(inst, view);
  },

  idToView(inst, id) {
    return (inst._navItems || []).find(it => it.id === id)?.view;
  },
  viewToId(inst, view) {
    return (inst._navItems || []).find(it => it.view === view)?.id || view;
  },

  select(inst, view, opts) {
    this.mark(inst, view);
    inst.loadView(view);
    if (inst.routes) OG.core.router.set([this.viewToId(inst, view)], opts);
  }
};
