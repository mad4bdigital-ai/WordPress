<?php
/**
 * Plugin Name: MAD4B Dropdown UX Parity & Pre-Init Carousel Sizing
 * Description: Upgrades WPML legacy-dropdown switchers to true floating Dropbars (position:absolute, zero layout shift, viewport/direction-aware flip, high-specificity footer open/close parity) and prevents JetEngine Swiper FOUC/CLS before JS initialization across the fleet.
 * Version: 2.1.1
 */
defined('ABSPATH') || exit;

add_action('wp_head', static function () {
    if (is_admin()) return;
    ?>
    <style id="mad4b-dropdown-ux-parity-css">
      /* Base: anchor every dropdown item without shifting surrounding layout */
      .wpml-ls-legacy-dropdown,
      .wpml-ls-legacy-dropdown > ul,
      .wpml-ls-legacy-dropdown > ul > li {
        position: relative !important;
      }
      /* Always float submenu out of document flow (zero layout shift) */
      html body .wpml-ls-legacy-dropdown .wpml-ls-sub-menu,
      html body .elementor-location-footer .mad4b-footer-root .mad4b-footer-social .mad4b-footer-languages .wpml-ls-legacy-dropdown .wpml-ls-current-language > .wpml-ls-sub-menu,
      html body footer .mad4b-footer-languages .wpml-ls-legacy-dropdown .wpml-ls-current-language > .wpml-ls-sub-menu {
        position: absolute !important;
        top: 100% !important;
        bottom: auto !important;
        left: 0 !important;
        right: auto !important;
        min-width: 100% !important;
        width: max-content !important;
        max-width: min(92vw, 280px) !important;
        margin: 6px 0 0 0 !important;
        max-height: min(65dvh, 360px) !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
        overscroll-behavior: contain;
        box-sizing: border-box !important;
        z-index: 99999 !important;
        visibility: hidden !important;
        opacity: 0 !important;
        pointer-events: none !important;
        transform: translateY(-4px);
        transition: opacity .15s ease, transform .15s ease, visibility 0s linear .15s;
      }
      /* Upward Dropbar: default in footer (no-JS safe) + JS-flipped when near bottom */
      html body footer .wpml-ls-legacy-dropdown:not(.mad4b-drop-down) .wpml-ls-sub-menu,
      html body .elementor-location-footer .wpml-ls-legacy-dropdown:not(.mad4b-drop-down) .wpml-ls-sub-menu,
      html body .elementor-location-footer .mad4b-footer-root .mad4b-footer-social .mad4b-footer-languages .wpml-ls-legacy-dropdown:not(.mad4b-drop-down) .wpml-ls-current-language > .wpml-ls-sub-menu,
      html body .wpml-ls-legacy-dropdown.mad4b-drop-up .wpml-ls-sub-menu {
        top: auto !important;
        bottom: 100% !important;
        margin: 0 0 6px 0 !important;
        transform: translateY(4px);
      }
      /* Horizontal edge / RTL alignment */
      html[dir="rtl"] body .wpml-ls-legacy-dropdown:not(.mad4b-align-start) .wpml-ls-sub-menu,
      html body .elementor-location-header .wpml-ls-legacy-dropdown:not(.mad4b-align-start) .wpml-ls-sub-menu,
      html body .wpml-ls-legacy-dropdown.mad4b-align-end .wpml-ls-sub-menu {
        left: auto !important;
        right: 0 !important;
      }
      html body .wpml-ls-legacy-dropdown.mad4b-align-start .wpml-ls-sub-menu {
        left: 0 !important;
        right: auto !important;
      }
      /* Visible states: hover, focus-within (unless explicitly closed), or JS open class (parity specificity for footer) */
      html body .wpml-ls-legacy-dropdown > ul > li.mad4b-dd-open > .wpml-ls-sub-menu,
      html body .wpml-ls-legacy-dropdown:not(.mad4b-dd-closed) > ul > li:hover > .wpml-ls-sub-menu,
      html body .wpml-ls-legacy-dropdown:not(.mad4b-dd-closed) > ul > li:focus-within > .wpml-ls-sub-menu,
      html body footer .mad4b-footer-languages .wpml-ls-legacy-dropdown .wpml-ls-current-language.mad4b-dd-open > .wpml-ls-sub-menu,
      html body footer .mad4b-footer-languages .wpml-ls-legacy-dropdown:not(.mad4b-dd-closed) .wpml-ls-current-language:hover > .wpml-ls-sub-menu,
      html body footer .mad4b-footer-languages .wpml-ls-legacy-dropdown:not(.mad4b-dd-closed) .wpml-ls-current-language:focus-within > .wpml-ls-sub-menu,
      html body .elementor-location-footer .mad4b-footer-root .mad4b-footer-social .mad4b-footer-languages .wpml-ls-legacy-dropdown .wpml-ls-current-language.mad4b-dd-open > .wpml-ls-sub-menu,
      html body .elementor-location-footer .mad4b-footer-root .mad4b-footer-social .mad4b-footer-languages .wpml-ls-legacy-dropdown:not(.mad4b-dd-closed) .wpml-ls-current-language:hover > .wpml-ls-sub-menu,
      html body .elementor-location-footer .mad4b-footer-root .mad4b-footer-social .mad4b-footer-languages .wpml-ls-legacy-dropdown:not(.mad4b-dd-closed) .wpml-ls-current-language:focus-within > .wpml-ls-sub-menu {
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
        pointer-events: auto !important;
        transform: translateY(0) !important;
        transition: opacity .15s ease, transform .15s ease, visibility 0s linear 0s !important;
      }
      /* Keep switcher above adjacent cards/sections without shifting height */
      html body .elementor-widget-wpml-language-switcher:has(.mad4b-dd-open),
      html body .elementor-widget-wpml-language-switcher:hover,
      html body .elementor-widget-wpml-language-switcher:focus-within {
        z-index: 2200 !important;
        overflow: visible !important;
      }
      /* Prevent content-visibility:auto / paint containment on footer from clipping upward language dropbars */
      html body [data-elementor-type="footer"],
      html body .elementor-location-footer,
      html body footer,
      html body .mad4b-footer-root,
      html body .mad4b-footer-social,
      html body .mad4b-footer-languages {
        overflow: visible !important;
      }
      html body [data-elementor-type="footer"]:has(.mad4b-dd-open, .wpml-ls-current-language:hover, .wpml-ls-current-language:focus-within),
      html body .elementor-location-footer:has(.mad4b-dd-open, .wpml-ls-current-language:hover, .wpml-ls-current-language:focus-within),
      html body footer:has(.mad4b-dd-open, .wpml-ls-current-language:hover, .wpml-ls-current-language:focus-within) {
        content-visibility: visible !important;
        contain: none !important;
        position: relative !important;
        z-index: 9999 !important;
      }
      html body .wpml-elementor-ls {
        overflow: visible !important;
      }
      /* Preserve Fluent Form select readability and width containment */
      .fluentform .ff-el-input--content select,
      .fluentform .select2-container {
        max-width: 100%;
      }
      /* Prevent JetEngine Swiper destination/city cards from flashing full-width before JS init */
      .jet-listing-grid__slider.swiper:not(.swiper-initialized) {
        overflow: hidden;
      }
      .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .jet-listing-grid__items.swiper-wrapper {
        display: flex;
        flex-wrap: nowrap;
      }
      @media (min-width: 1025px) {
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-desk-2.swiper-wrapper > .swiper-slide {
          flex: 0 0 50%;
          width: 50%;
          max-width: 50%;
        }
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-desk-3.swiper-wrapper > .swiper-slide {
          flex: 0 0 33.3333%;
          width: 33.3333%;
          max-width: 33.3333%;
        }
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-desk-4.swiper-wrapper > .swiper-slide {
          flex: 0 0 25%;
          width: 25%;
          max-width: 25%;
        }
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-desk-5.swiper-wrapper > .swiper-slide {
          flex: 0 0 20%;
          width: 20%;
          max-width: 20%;
        }
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-desk-6.swiper-wrapper > .swiper-slide {
          flex: 0 0 16.6667%;
          width: 16.6667%;
          max-width: 16.6667%;
        }
      }
      @media (min-width: 768px) and (max-width: 1024px) {
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-tablet-1.swiper-wrapper > .swiper-slide {
          flex: 0 0 100%;
          width: 100%;
          max-width: 100%;
        }
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-tablet-2.swiper-wrapper > .swiper-slide {
          flex: 0 0 50%;
          width: 50%;
          max-width: 50%;
        }
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-tablet-3.swiper-wrapper > .swiper-slide {
          flex: 0 0 33.3333%;
          width: 33.3333%;
          max-width: 33.3333%;
        }
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-tablet-4.swiper-wrapper > .swiper-slide {
          flex: 0 0 25%;
          width: 25%;
          max-width: 25%;
        }
      }
      @media (max-width: 767px) {
        .jet-listing-grid__slider.swiper:not(.swiper-initialized) > .grid-col-mobile-2.swiper-wrapper > .swiper-slide {
          flex: 0 0 50%;
          width: 50%;
          max-width: 50%;
        }
      }
    </style>
    <?php
}, 95);

add_action('wp_footer', static function () {
    if (is_admin()) return;
    ?>
    <script id="mad4b-dropdown-ux-parity-js">
    (function () {
      'use strict';

      function getSwitcherRoots() {
        return Array.prototype.slice.call(document.querySelectorAll('.wpml-ls-legacy-dropdown'));
      }

      function positionDropbar(root) {
        if (!root) return;
        var li = root.querySelector('ul > li');
        var sub = root.querySelector('.wpml-ls-sub-menu');
        var toggle = root.querySelector('.js-wpml-ls-item-toggle, .wpml-ls-item-toggle') || li || root;
        if (!li || !sub || !toggle) return;

        var rect = toggle.getBoundingClientRect();
        var vw = window.innerWidth || document.documentElement.clientWidth || 1280;
        var vh = window.innerHeight || document.documentElement.clientHeight || 720;
        var isRtl = (window.getComputedStyle(root).direction === 'rtl') || (document.documentElement.dir === 'rtl');
        var inFooter = !!root.closest('footer, .elementor-location-footer');

        var maxCap = Math.min(Math.round(vh * 0.65), 360);
        var measuredH = Math.min(Math.max(sub.scrollHeight || 0, 140), maxCap);
        var neededH = measuredH + 14;
        var spaceBelow = vh - rect.bottom;
        var spaceAbove = rect.top;

        var shouldDropUp = (spaceBelow < neededH && spaceAbove > spaceBelow) || (inFooter && spaceAbove >= 140);
        root.classList.toggle('mad4b-drop-up', shouldDropUp);
        root.classList.toggle('mad4b-drop-down', !shouldDropUp);

        var menuW = Math.max(sub.offsetWidth || 0, rect.width || 180);
        var alignEnd;
        if (isRtl) {
          alignEnd = !(rect.right - menuW < 12 && rect.left + menuW <= vw - 12);
        } else {
          alignEnd = (rect.left + menuW > vw - 12 && rect.right - menuW >= 12);
        }
        root.classList.toggle('mad4b-align-end', alignEnd);
        root.classList.toggle('mad4b-align-start', !alignEnd);
      }

      function closeRoot(root, suppressHoverUntilLeave) {
        if (!root) return;
        var li = root.querySelector('ul > li');
        var toggle = root.querySelector('.js-wpml-ls-item-toggle, .wpml-ls-item-toggle');
        if (li) li.classList.remove('mad4b-dd-open');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
        if (suppressHoverUntilLeave) root.classList.add('mad4b-dd-closed');
      }

      function closeAllExcept(exceptRoot, suppress) {
        getSwitcherRoots().forEach(function (r) {
          if (r !== exceptRoot) closeRoot(r, suppress);
        });
      }

      function bindRoot(root) {
        if (!root || root.dataset.mad4bDdBound === '1') return;
        root.dataset.mad4bDdBound = '1';

        var li = root.querySelector('ul > li');
        var toggle = root.querySelector('.js-wpml-ls-item-toggle, .wpml-ls-item-toggle');
        if (!li || !toggle) return;

        root.addEventListener('mouseenter', function () {
          root.classList.remove('mad4b-dd-closed');
          positionDropbar(root);
        });
        root.addEventListener('focusin', function () {
          root.classList.remove('mad4b-dd-closed');
          positionDropbar(root);
        });
        toggle.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          var isOpen = li.classList.contains('mad4b-dd-open');
          closeAllExcept(root, false);
          if (isOpen) {
            closeRoot(root, true);
          } else {
            root.classList.remove('mad4b-dd-closed');
            positionDropbar(root);
            li.classList.add('mad4b-dd-open');
            toggle.setAttribute('aria-expanded', 'true');
          }
        });
        root.addEventListener('mouseleave', function () {
          root.classList.remove('mad4b-dd-closed');
        });
      }

      function initAll() {
        getSwitcherRoots().forEach(bindRoot);
      }

      var rafPending = false;
      function repositionOpen() {
        if (rafPending) return;
        rafPending = true;
        window.requestAnimationFrame(function () {
          rafPending = false;
          getSwitcherRoots().forEach(function (r) {
            if (r.querySelector('li.mad4b-dd-open') || r.matches(':hover') || r.matches(':focus-within')) {
              positionDropbar(r);
            }
          });
        });
      }

      document.addEventListener('click', function (e) {
        if (!e.target || !e.target.closest('.wpml-ls-legacy-dropdown')) {
          closeAllExcept(null, false);
        }
      });

      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' || e.key === 'Esc') {
          closeAllExcept(null, true);
        }
      });

      window.addEventListener('scroll', repositionOpen, { passive: true });
      window.addEventListener('resize', repositionOpen, { passive: true });

      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
      } else {
        initAll();
      }
      if (window.jQuery) {
        window.jQuery(document).on('elementor/popup/show', initAll);
      }
    })();
    </script>
    <?php
}, 95);
