/* Native WPML footer Escape support. Keep the original WPML navigation. */
(() => {
  'use strict';
  const selector = '.elementor-location-footer .mad4b-footer-root .mad4b-footer-languages .wpml-ls-current-language';
  const clear = li => li?.classList.remove('mad4b-footer-wpml-dismissed');
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const li = document.activeElement?.closest?.(selector) || document.querySelector(selector + ':hover');
    if (!li) return;
    li.classList.add('mad4b-footer-wpml-dismissed');
    if (li.contains(document.activeElement)) document.activeElement.blur();
  });
  document.addEventListener('pointerdown', event => {
    clear(event.target?.closest?.(selector));
  });
  document.addEventListener('focusin', event => {
    clear(event.target?.closest?.(selector));
  });
  document.addEventListener('pointerout', event => {
    const li = event.target?.closest?.(selector + '.mad4b-footer-wpml-dismissed');
    if (li && !li.contains(event.relatedTarget)) clear(li);
  });
})();
