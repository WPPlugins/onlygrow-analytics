OG.wizard = OG.wizard || {
  when: {
    consent_undecided: inst => !(inst.config.consent && inst.config.consent.state),
    consent_not_given: inst => !(inst.config.consent && inst.config.consent.state === 'yes'),
    consent_text_old: inst => {
      const c = inst.config.consent;
      return !!(c && c.state === 'yes' && (Number(c.v) || 1) < (Number(inst.config.consent_text) || 1));
    },
  },

  open(inst, notice) {
    const steps = ((notice && notice.wizard && notice.wizard.steps) || [])
      .filter(s => !s.when || typeof OG.wizard.when[s.when] !== 'function' || OG.wizard.when[s.when](inst));
    if (!inst || !inst.el || !steps.length || inst.el.querySelector(':scope > .og-wizard')) return Promise.resolve();
    return new Promise(async (done) => {
      try { await OG.core.loader.style(OG.base + 'core/wizard.css', OG.version); } catch (e) {  }
      const t = (s, p) => inst.t(String(s || ''), p);
      const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
      const wp = document.body.classList.contains('wp-core-ui');
      const btnClass = wp ? 'button button-primary button-hero' : 'og-btn og-btn-primary og-btn-lg';
      const type = inst.config.site && inst.config.site.type;
      const id = 'og-wizard-' + (inst.slug || 'x');
      const check = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
      const pic = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>';
      const src = img => /^(https?:)?\/\//.test(img) || img.startsWith('/') ? img : inst.appPath(img);

      const box = document.createElement('div');
      box.className = 'og-wizard';
      box.setAttribute('role', 'dialog');
      box.setAttribute('aria-modal', 'true');
      box.setAttribute('aria-labelledby', id);
      inst.el.classList.add('og-has-wizard');
      inst.el.appendChild(box);

      let closed = false;
      const close = (action) => {
        if (closed) return;
        closed = true;
        if (action) OG.core.layout._remember(inst, notice.id, action);
        inst.config.notices = [].concat(inst.config.notices || []).filter(n => n !== notice);
        box.classList.add('is-done');
        setTimeout(() => { box.remove(); inst.el.classList.remove('og-has-wizard'); done(); }, 300);
      };

      const marks = { yes: check, partial: '~', no: '–' };
      const table = (tb, p) => `<div class="og-wizard-table"><table><thead><tr><th></th>${tb.columns.map((c, i) => `<th${i === 0 ? ' class="is-ours"' : ''}>${esc(t(c, p))}</th>`).join('')}</tr></thead>`
        + `<tbody>${tb.rows.map(r => `<tr><th scope="row">${esc(t(r.label, p))}</th>${r.cells.map((c, i) => `<td class="is-${esc(c)}${i === 0 ? ' is-ours' : ''}">${marks[c] || '–'}</td>`).join('')}</tr>`).join('')}</tbody></table>`
        + `${tb.note ? `<p class="og-wizard-table-note">${esc(t(tb.note, p))}</p>` : ''}</div>`;

      const paint = (n) => {
        const last = n === steps.length - 1;
        const s = steps[n].consent ? Object.assign({
          title: steps[n].upgrade ? '{{core.wizard.consent.upgrade_title}}' : '{{core.wizard.consent.title}}', text: '{{core.wizard.consent.text}}',
          image: OG.base + 'core/img/consent.webp', image_alt: '{{core.wizard.consent.image_alt}}',
        }, steps[n]) : steps[n];
        const p = Object.assign({ plugin: inst.config.title || '' }, s.params || {});
        const media = s.image
          ? `<img class="og-wizard-media" src="${esc(src(s.image))}" alt="${esc(t(s.image_alt))}">`
          : (!s.image_alt ? '' : `<div class="og-wizard-media is-empty">${pic}<small>${esc(t(s.image_alt))}</small></div>`);
        const forType = type && s.by_type && s.by_type[type] ? `<p class="og-wizard-for">${esc(t(s.by_type[type], p))}</p>` : '';
        const label = last ? (s.button ? t(s.button.label, p) : t('{{core.wizard.done}}')) : t('{{core.wizard.next}}') + ' →';
        const skip = notice.wizard.skip && !last ? `<button type="button" class="og-wizard-skip" data-go="skip">${esc(t('{{core.wizard.skip}}'))}</button>` : '<span></span>';
        box.innerHTML = `<div class="og-wizard-box">
            <div class="og-wizard-top"><span class="og-wizard-brand">${esc(inst.config.title || '')}</span>${skip}</div>
            ${media}
            <p class="og-wizard-step">${esc(t('{{core.wizard.step}}', { n: n + 1, total: steps.length }))}</p>
            <h2 id="${id}">${esc(t(s.title, p))}</h2>
            ${s.text ? `<p class="og-wizard-lead">${esc(t(s.text, p))}</p>` : ''}${forType}
            ${s.consent ? (() => {
              const [intro, ...items] = t('{{core.wizard.consent.details}}').split('\n').filter(Boolean);
              const benefits = t('{{core.wizard.consent.benefits}}').split('\n').filter(Boolean);
              return `<details class="og-wizard-more"><summary>${esc(t('{{core.wizard.consent.more}}'))}</summary><p>${esc(intro || '')}</p><ul>${items.map(x => `<li>${esc(x)}</li>`).join('')}</ul></details>`
                + `<div class="og-wizard-benefits"><strong>${esc(t('{{core.wizard.consent.benefits_title}}'))}</strong><ul>${benefits.map(x => `<li>${check}${esc(x)}</li>`).join('')}</ul></div>`;
            })() : ''}
            ${s.quote ? `<blockquote class="og-wizard-quote">${esc(t(s.quote, p))}</blockquote>` : ''}
            ${s.table ? table(s.table, p) : ''}
            ${s.points && s.points.length ? `<ul class="og-wizard-points">${s.points.map(x => `<li>${check}${esc(t(x, p))}</li>`).join('')}</ul>` : ''}
            <div class="og-wizard-actions">
              ${s.consent
                ? `<button type="button" class="${btnClass} og-consent-focus" data-go="consent-yes">${esc(t('{{core.wizard.consent.yes}}'))}</button>
                   <button type="button" class="og-wizard-later is-plain" data-go="consent-no">${esc(t('{{core.wizard.consent.no}}'))}</button>`
                : `<button type="button" class="${btnClass}" data-go="${last ? 'end' : 'next'}">${esc(label)}</button>
                   ${last && s.later ? `<button type="button" class="og-wizard-later" data-go="later">${esc(t(s.later.label, p))}</button>` : ''}`}
            </div>
            <div class="og-wizard-dots" aria-hidden="true">${steps.map((x, i) => `<span class="${i === n ? 'on' : ''}"></span>`).join('')}</div>
          </div>`;
        box.scrollTop = 0;
        const main = box.querySelector('[data-go="next"], [data-go="end"], [data-go="consent-yes"]');
        if (main) main.focus({ preventScroll: true });
        box.onclick = (e) => {
          const b = e.target.closest('[data-go]');
          if (!b || e.detail > 1) return;
          const go = b.dataset.go;
          if (go === 'next') return paint(n + 1);
          if (go === 'consent-yes' || go === 'consent-no') {
            const state = go === 'consent-yes' ? 'yes' : 'no';
            if (state === 'no' && s.upgrade) return last ? close('done') : paint(n + 1);
            inst.config.consent = { state };
            document.dispatchEvent(new CustomEvent('og:consent', { detail: { state } }));
            OG.http.post(inst.apiUrl('_og/consent'), { body: { state, where: notice.wizard.where || 'wizard' }, headers: OG.auth.headers(inst) })
              .catch(e => console.warn('[OG] consent', e));
            return last ? close('done') : paint(n + 1);
          }
          if (go === 'skip') return close('dismiss');
          close('done');
          const link = go === 'later' ? s.later : s.button;
          if (link && link.href) {
            if (link.target === '_blank') window.open(link.href, '_blank', 'noopener');
            else if (link.href.startsWith('#')) location.hash = link.href;
            else location.href = link.href;
          }
        };
      };
      paint(0);
    });
  },
};
