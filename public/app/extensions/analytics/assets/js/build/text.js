window.ogAnalyticsBuild.render.text = function (inst, el, opts) {
  const v = window.ogAnalyticsBuild.opt(opts, 'text') || '';
  el.innerHTML = '<p class="oga-build-text"></p>';
  el.firstChild.textContent = v;
};
