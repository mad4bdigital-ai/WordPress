/* MAD4B: native Elementor Pro popup activation on touch/mobile, tour links only. */
(function () {
  'use strict';
  if (window.__mad4bNativeTourPopupBound) return;
  window.__mad4bNativeTourPopupBound = true;
  document.addEventListener('click', function (event) {
    if (!window.matchMedia || !window.matchMedia('(max-width: 1024px)').matches) return;
    var target = event.target;
    var link = target && target.closest && target.closest('a.elementor-button[href*="elementor-action"]');
    if (!link || !link.closest('.elementor-element[data-id="59e3135"]')) return;
    var href = link.getAttribute('href') || '';
    if (href.charAt(0) !== '#') return;
    var raw;
    try { raw = decodeURIComponent(href.substring(1)); } catch (err) { return; }
    var marker = 'elementor-action:action=popup:open&settings=';
    if (raw.indexOf(marker) !== 0) return;
    var data;
    try { data = JSON.parse(window.atob(raw.substring(marker.length))); } catch (err) { return; }
    var id = Number(data && data.id);
    if (!Number.isSafeInteger(id) || id <= 0) return;
    var engine = window.elementorProFrontend && window.elementorProFrontend.modules && window.elementorProFrontend.modules.popup;
    if (!engine || typeof engine.showPopup !== 'function') return;
    try { engine.showPopup({ id: id }); } catch (err) { return; }
    event.preventDefault();
    event.stopImmediatePropagation();
  }, true);
})();
