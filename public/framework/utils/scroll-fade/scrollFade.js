OG.scrollFade = {
  watch(el, toggleEl) {
    if (!el || el._ogFadeWired) return;
    el._ogFadeWired = true;
    const target = toggleEl || el;

    const update = () => {
      target.classList.toggle('can-left',  el.scrollLeft > 1);
      target.classList.toggle('can-right', el.scrollLeft + el.clientWidth < el.scrollWidth - 1);
    };
    el.addEventListener('scroll', update, { passive: true });
    if (window.ResizeObserver) new ResizeObserver(update).observe(el);
    update();
  },
};
