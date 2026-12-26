OG.form = OG.form || {};

OG.form.conditions = {
  init(form) {
    if (!form._ogCondBound) {
      form._ogCondBound = true;
      const apply = () => this.applyAll(form);
      form.addEventListener('input',  apply);
      form.addEventListener('change', apply);
    }
    this.applyAll(form);
  },

  applyAll(form) {
    form.querySelectorAll('.og-cond').forEach(h => this.toggle(form, h));
  },

  toggle(form, holder) {
    const item = holder.closest('.og-repeater-item');
    const show = this.eval(JSON.parse(holder.dataset.showif), form, item);
    holder.classList.toggle('og-hidden', !show);
    holder.querySelectorAll('input, select, textarea').forEach(c => { c.disabled = !show; });
  },

  eval(cond, form, item) {
    if (!cond) return true;
    if (cond.all) return cond.all.every(c => this.eval(c, form, item));
    if (cond.any) return cond.any.some(c => this.eval(c, form, item));
    return this.test(cond, form, item);
  },

  test(c, form, item) {
    const own = item ? this.itemValue(item, c.field) : undefined;
    const cur = own !== undefined ? own : this.value(form, c.field);
    switch (c.op || 'eq') {
      case 'eq': case '=': case '==': case '===': return cur == c.value;
      case 'ne': case '!=': case '!==': case '<>': return cur != c.value;
      case 'in': return Array.isArray(c.value) && c.value.includes(cur);
      case 'truthy':   return !!cur;
      case 'empty':    return cur === '' || cur == null || cur === false;
      case 'notEmpty': return !(cur === '' || cur == null || cur === false);
      case 'gt':  case '>':  return parseFloat(cur) >  parseFloat(c.value);
      case 'lt':  case '<':  return parseFloat(cur) <  parseFloat(c.value);
      case 'gte': case '>=': return parseFloat(cur) >= parseFloat(c.value);
      case 'lte': case '<=': return parseFloat(cur) <= parseFloat(c.value);
      default: return true;
    }
  },

  itemValue(item, base) {
    const own = item.parentElement;
    let radio;
    for (const c of item.querySelectorAll('[name]')) {
      if (c.closest('.og-repeater-items') !== own) continue;
      if ((c.dataset.ogName || c.getAttribute('name')) !== base) continue;
      if (c.type === 'checkbox') return c.checked;
      if (c.type === 'radio')    { if (c.checked) return c.value; radio = ''; continue; }
      return c.value;
    }
    return radio;
  },

  value(form, name) {
    const els = OG.form._fieldEls(form, name);
    if (!els.length) return undefined;
    const first = els[0];
    if (first.type === 'radio')    return (els.find(c => c.checked) || {}).value || '';
    if (first.type === 'checkbox') return els.length === 1 ? first.checked : '';
    return first.value;
  }
};
