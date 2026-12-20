/* Scope to known related-content blocks, not all Elementor widgets. A
 * pending/lazy-loading grid remains visible. Empty may change after AJAX. */
(() => {
  'use strict';
  const groups = [
    'body.single-tours-and-activities [data-mad4b-dynamic-empty="governorates"]', // Tour Governorates
    'body.single-tours-and-activities [data-mad4b-dynamic-empty="countries"]', // Tour Countries
    'body.tax-destinations [data-mad4b-dynamic-empty="recommended-tours"]', // Destination recommended tours
    'body.single-tours-and-activities .mad4b-hide-when-empty',
    'body.tax-destinations .mad4b-hide-when-empty',
    'body.single-tours-and-activities .e-con:has(> .elementor-widget-jet-listing-grid .jet-listing-not-found)',
    'body.tax-destinations .e-con:has(> .elementor-widget-jet-listing-grid .jet-listing-not-found)'
  ];
  const done = g => {
    if (g.classList.contains('jet-listing-grid-loading') ||
        g.classList.contains('jet-listing-grid--lazy-load')) return false;
    // The completed marker is authoritative for AJAX lazy grids; otherwise a
    // server-rendered grid without a lazy loader is already settled.
    return g.classList.contains('jet-listing-grid--lazy-load-completed') ||
           !g.hasAttribute('data-lazy-load');
  };
  const apply = root => {
    const grids = Array.from(root.querySelectorAll('.jet-listing-grid'));
    if (!grids.length) return;
    const settled = grids.every(done);
    const hasItems = grids.some(g => g.querySelector('.jet-listing-grid__item'));
    const shouldHide = settled && !hasItems;
    if (root.classList.contains('mad4b-dynamic-empty') !== shouldHide)
      root.classList.toggle('mad4b-dynamic-empty', shouldHide);
  };
  const init = () => {
    const roots = groups.flatMap(selector => [...document.querySelectorAll(selector)]);
    roots.forEach(root => {
      if (root.dataset.mad4bDynamicEmptyWatch === '1') return;
      root.dataset.mad4bDynamicEmptyWatch = '1';
      let queued = false;
      const update = () => {
        if (queued) return;
        queued = true;
        requestAnimationFrame(() => {queued = false; apply(root);});
      };
      const observer = new MutationObserver(update);
      observer.observe(root, {childList:true, subtree:true, attributes:true, attributeFilter:['class']});
      update();
    });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
  else init();
  document.addEventListener('mad4b:shell:ready', init);
})();
