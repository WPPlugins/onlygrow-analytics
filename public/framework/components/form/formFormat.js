OG.form = OG.form || {};

OG.form.format = {

  rules: {
    slug: (v) => String(v)
      .normalize('NFD').replace(/[̀-ͯ]/g, '')
      .toLowerCase()
      .replace(/[^a-z0-9_-]+/g, '-')
      .replace(/-{2,}/g, '-')
      .replace(/^-+/, ''),

    lower:  (v) => String(v).toLowerCase(),
    upper:  (v) => String(v).toUpperCase(),
    digits: (v) => String(v).replace(/\D+/g, ''),
    alnum:  (v) => String(v).replace(/[^a-zA-Z0-9]+/g, ''),

    phone:  (v) => String(v).replace(/\D+/g, ''),

    nospace: (v) => String(v).replace(/\s+/g, '')
  },

  apply(name, value) {
    const fn = this.rules[name];
    return fn ? fn(value) : value;
  },

  scan(root) {
    (root || document).querySelectorAll('[data-og-format]').forEach((el) => {
      if (el._ogFormat) return;
      el._ogFormat = true;

      const name = el.getAttribute('data-og-format');
      el.addEventListener('input', () => this.reformat(el, name));

      if (el.value) this.reformat(el, name, true);
    });
    return this;
  },

  reformat(el, name, silent) {
    const before = el.value;
    const after  = this.apply(name, before);
    if (after === before) return;

    const pos = el.selectionStart;
    const cut = (pos == null) ? after.length : this.apply(name, before.slice(0, pos)).length;

    el.value = after;
    if (pos != null && el.setSelectionRange) {
      try { el.setSelectionRange(cut, cut); } catch (e) {  }
    }
    if (!silent) el.dispatchEvent(new Event('input', { bubbles: true }));
  }
};
