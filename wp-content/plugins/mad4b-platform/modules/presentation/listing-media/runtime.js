(() => {
  'use strict';
  if (window.mad4bAdaptiveMedia || !window.IntersectionObserver || !window.MutationObserver) return;
  const endpoint = document.currentScript?.dataset.mediaEndpoint || '/wp-json/mad4b-media/v1/observations';
  const adaptive = document.currentScript?.dataset.mediaMode !== 'observe';
  const scriptURL = document.currentScript?.src;
  const selector = '[data-mad4b-media], img';
  const css = document.createElement('style');
  css.textContent = '.jet-listing-grid__item [data-mad4b-media-pending]{background-image:none!important}';
  document.head.append(css);
  window.addEventListener('error', event => {
    if (!scriptURL || event.filename !== scriptURL) return;
    css.remove();
    document.querySelectorAll('[data-mad4b-media-pending]').forEach(el => el.removeAttribute('data-mad4b-media-pending'));
  });
  const seen = new WeakSet();
  const observations = [];
  const stats = { registered: 0, activated: 0, cssRestored: 0, failures: 0 };
  const hooked = new WeakSet();
  const timers = new WeakMap();
  function activate(el) {
    if (!el.hasAttribute('data-mad4b-media-pending')) return;
    el.removeAttribute('data-mad4b-media-pending');
    activation.unobserve(el);
    stats.activated++;
  }
  function bindSlider(el) {
    const root = el.closest('.swiper,.swiper-container');
    const sw = root?.swiper;
    if (!sw || hooked.has(sw)) return;
    const reveal = () => {
      const bounds = root.getBoundingClientRect();
      if (bounds.bottom < -500 || bounds.top > innerHeight + 500) return;
      if (!sw || sw.destroyed || !sw.slides) return;
      for (const index of [sw.activeIndex - 1, sw.activeIndex, sw.activeIndex + 1]) {
        sw.slides[index]?.querySelectorAll('[data-mad4b-media-pending]').forEach(activate);
      }
    };
    sw.on('slideChange',reveal);
    sw.on('transitionEnd',reveal);
    hooked.add(sw);
  }
  const visible = new WeakSet();
  let reportTimer = 0;
  const pending = [];
  function send() {
    reportTimer = 0;
    const batch = pending.splice(0,8);
    if (batch.length) fetch(endpoint, {method:'POST',credentials:'omit',headers:{'Content-Type':'application/json'},body:JSON.stringify(batch),keepalive:true}).catch(()=>{});
  }
  function inspect(el) {
    if (document.hidden || !visible.has(el) || !el.isConnected) return;
    const rect = el.getBoundingClientRect();
    if (rect.bottom <= 0 || rect.top >= innerHeight || rect.right <= 0 || rect.left >= innerWidth) return;
    if (el.hasAttribute('data-mad4b-media-pending')) {
      activate(el);
      timers.set(el,setTimeout(() => inspect(el),500));
      return;
    }
    const image = el.tagName === 'IMG';
    const style = getComputedStyle(el);
    const missing = image ? el.complete && !!el.currentSrc && !el.naturalWidth : style.backgroundImage === 'none' && getComputedStyle(el, '::before').backgroundImage === 'none' && getComputedStyle(el, '::after').backgroundImage === 'none' && !el.querySelector('.elementor-motion-effects-layer');
    if (!missing) return;
    if (adaptive && !image && el.dataset.mad4bSource && !el.hasAttribute('data-mad4b-recovery')) {
      const url = new URL(el.dataset.mad4bSource,location.href);
      if (url.origin === location.origin && ['https:','http:'].includes(url.protocol)) {
        el.setAttribute('data-mad4b-recovery','attempted');
        el.classList.add('mad4b-city-geometry-visible');
        el.style.backgroundImage = 'url(' + JSON.stringify(url.href) + ')';
        if (getComputedStyle(el).backgroundImage !== 'none') stats.cssRestored++;
        timers.set(el,setTimeout(() => inspect(el),1000));
        return;
      }
    }
    const event = { code: image ? 'media_asset_failed' : 'media_background_unresolved', widget: el.closest('[data-id]')?.dataset.id || '', locale: document.documentElement.lang };
    event.template = Number(el.closest('[data-elementor-id]')?.dataset.elementorId || 0);
    if (observations.length >= 32 || observations.some(old => old.template === event.template && old.code === event.code && old.widget === event.widget)) return;
    if (event.template && pending.length < 8) {
      pending.push(event);
      if (!reportTimer) reportTimer = setTimeout(send,1500);
    }
    if (observations.length < 32) observations.push(event);
    stats.failures++;
    document.dispatchEvent(new CustomEvent('mad4b:media-observation', {detail:event}));
  }
  const diagnostics = new IntersectionObserver(entries => {
    for (const {target, isIntersecting} of entries) {
      clearTimeout(timers.get(target));
      if (isIntersecting) { visible.add(target); timers.set(target,setTimeout(() => inspect(target),4000)); }
      else visible.delete(target);
    }
  });
  const activation = new IntersectionObserver(entries => {
    for (const {target,isIntersecting} of entries) if (isIntersecting) {
      activate(target);
    }
  }, {rootMargin:'500px 300px'});
  function register(el) {
    if (seen.has(el) || !el.closest('.jet-listing-grid__item')) return;
    seen.add(el);
    stats.registered++;
    diagnostics.observe(el);
    bindSlider(el);
    if (!adaptive || el.dataset.mad4bMedia !== 'background' || el.closest('header,[fetchpriority="high"],[data-mad4b-media-critical]')) return;
    el.setAttribute('data-mad4b-media-owned','');
    const rect = el.getBoundingClientRect();
    if (rect.height && rect.top > innerHeight + 500) {
      activation.observe(el);
      el.setAttribute('data-mad4b-media-pending','');
    }
  }
  function visit(node) {
    if (node.nodeType !== 1) return;
    if (node.matches(selector)) register(node);
    node.querySelectorAll(selector).forEach(register);
  }
  document.addEventListener('error', event => {
    const el = event.target;
    if (el instanceof HTMLImageElement && seen.has(el) && visible.has(el)) inspect(el);
  }, true);
  const changes = new MutationObserver(records => {
    for (const record of records) {
      if (record.addedNodes.length && record.target.nodeType === 1) bindSlider(record.target);
      record.addedNodes.forEach(visit);
    }
  });
  changes.observe(document.body,{childList:true,subtree:true});
  visit(document.body);
  window.mad4bAdaptiveMedia = {stats, observations};
})();
