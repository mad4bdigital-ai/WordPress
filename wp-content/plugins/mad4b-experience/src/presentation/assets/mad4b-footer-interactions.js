/* Native WPML footer floating dropdown: Escape support + direction/viewport positioning. */
(() => {
  'use strict';
  const selector = '.elementor-location-footer .mad4b-footer-root .mad4b-footer-languages .wpml-ls-current-language';
  const clear = li => li?.classList.remove('mad4b-footer-wpml-dismissed');

  const positionMenu = li => {
    if (!li) return;
    const sub = li.querySelector(':scope > .wpml-ls-sub-menu');
    if (!sub) return;
    const rect = li.getBoundingClientRect();
    const isRtl = (getComputedStyle(li).direction || document.documentElement.dir || 'ltr').toLowerCase() === 'rtl';
    const menuHeight = Math.min(Math.max(sub.scrollHeight || 0, 180), Math.min(320, window.innerHeight * 0.5));
    const menuWidth = Math.max(sub.offsetWidth || 0, rect.width || 220);
    const spaceBelow = window.innerHeight - rect.bottom - 12;
    const spaceAbove = rect.top - 12;
    const openUp = spaceBelow < menuHeight && spaceAbove >= spaceBelow;
    li.classList.toggle('mad4b-footer-wpml-open-up', openUp);
    li.classList.toggle('mad4b-footer-wpml-open-down', !openUp);

    let alignEnd = false;
    if (isRtl) {
      if (rect.right - menuWidth < 12 && rect.left + menuWidth <= window.innerWidth - 12) {
        alignEnd = true;
      }
    } else {
      if (rect.left + menuWidth > window.innerWidth - 12 && rect.right - menuWidth >= 12) {
        alignEnd = true;
      }
    }
    li.classList.toggle('mad4b-footer-wpml-align-end', alignEnd);
  };

  document.addEventListener('pointerenter', event => {
    const li = event.target?.closest?.(selector);
    if (li) positionMenu(li);
  }, true);

  document.addEventListener('focusin', event => {
    const li = event.target?.closest?.(selector);
    if (li) {
      clear(li);
      positionMenu(li);
    }
  });

  document.addEventListener('pointerdown', event => {
    const li = event.target?.closest?.(selector);
    if (li) {
      clear(li);
      positionMenu(li);
    }
  });

  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const li = document.activeElement?.closest?.(selector) || document.querySelector(selector + ':hover');
    if (!li) return;
    li.classList.add('mad4b-footer-wpml-dismissed');
    if (li.contains(document.activeElement)) document.activeElement.blur();
  });

  document.addEventListener('pointerout', event => {
    const li = event.target?.closest?.(selector + '.mad4b-footer-wpml-dismissed');
    if (li && !li.contains(event.relatedTarget)) clear(li);
  });

  const repositionActive = () => {
    document.querySelectorAll(selector + ':hover, ' + selector + ':focus-within').forEach(positionMenu);
  };
  window.addEventListener('resize', repositionActive, { passive: true });
  window.addEventListener('scroll', repositionActive, { passive: true });
})();
