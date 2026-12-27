<?php
/**
 * Plugin Name: MAD4B JetSearch Chosen Semantic Controls
 * Description: Accessible JetSearch category dropdowns with crawlable-link semantics and keyboard parity, without vendor edits.
 * Version: 1.4.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

add_action( 'wp_enqueue_scripts', static function () {
    if ( ! wp_script_is( 'jquery-chosen', 'registered' ) ) { return; }
    $js = <<<'JS'
(function ($) {
  'use strict';
  var selectors = '.jet-ajax-search__categories select, .jet-search-suggestions__categories select';

  function refresh(select, instance) {
    var chosen = instance || $(select).data('chosen');
    if (!chosen || chosen.is_multiple || !chosen.selected_item) return;
    var $trigger = chosen.selected_item;
    var $list = chosen.search_results;
    var chosenId = chosen.container.attr('id') || (select.id ? select.id + '__chosen' : 'mad4b_jetsearch_categories');
    var listId = chosenId + '__options';
    var title = select.getAttribute('data-placeholder') || (select.options[0] ? select.options[0].text : '');
    var current = select.options[select.selectedIndex];
    var label = current && current.value !== '0' && current.value !== '' ? title + ': ' + current.text : title;

    // In this Chosen 1.8.7 build the vendor focus callback is not bound to the instance.
    // Do not let a newly keyboard-focusable anchor call it with an HTMLAnchorElement as `this`.
    $trigger.off('focus.chosen');
    $trigger.attr({
      role: 'button', tabindex: chosen.is_disabled ? '-1' : '0',
      'aria-haspopup': 'listbox', 'aria-controls': listId,
      'aria-expanded': chosen.container.hasClass('chosen-with-drop') ? 'true' : 'false',
      'aria-label': label || $trigger.text().trim()
    });
    // The listbox itself needs a localized accessible name (not only the trigger).
    $list.attr({id: listId, role: 'listbox', 'aria-label': title || label || $trigger.text().trim()});
    $list.find('li[data-option-array-index]').each(function () {
      $(this).attr({role: 'option', 'aria-selected': $(this).hasClass('result-selected') ? 'true' : 'false'});
      if ($(this).hasClass('disabled-result')) $(this).attr('aria-disabled', 'true');
    });
    // Escape should dismiss the list and restore focus rather than leaking into page-wide hotkeys.
    chosen.search_field.off('keydown.mad4bChosenEscape').on('keydown.mad4bChosenEscape', function (event) {
      if (event.key !== 'Escape' || !chosen.results_showing) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      chosen.close_field();
      $trigger.trigger('focus');
    });
    $trigger.off('.mad4bChosen')
      .on('keydown.mad4bChosen', function (event) {
        if (event.key === 'Escape' && chosen.results_showing) {
          event.preventDefault(); chosen.results_hide(); return;
        }
        if (event.key !== 'Enter' && event.key !== ' ' && event.key !== 'Spacebar' && event.key !== 'ArrowDown') return;
        if (chosen.is_disabled) return;
        event.preventDefault();
        event.stopPropagation();
      })
      .on('keyup.mad4bChosen', function (event) {
        if (event.key !== 'Enter' && event.key !== ' ' && event.key !== 'Spacebar' && event.key !== 'ArrowDown') return;
        if (chosen.is_disabled) return;
        event.preventDefault();
        event.stopPropagation();
        if (!chosen.results_showing) chosen.container_mousedown();
      });
  }

  // Delegated hooks handle widgets created by Elementor after DOM ready.
  $(document).on('chosen:ready chosen:updated', selectors, function (event, payload) { refresh(this, payload && payload.chosen); });
  $(document).on('chosen:showing_dropdown chosen:hiding_dropdown', selectors, function (event, payload) {
    var $trigger = $(this).next('.chosen-container').find('a.chosen-single');
    $trigger.attr('aria-expanded', event.type === 'chosen:showing_dropdown' ? 'true' : 'false');
    if (event.type === 'chosen:showing_dropdown') refresh(this, payload && payload.chosen);
  });
  $(document).on('change.mad4bChosen', selectors, function () { refresh(this); });
  var scheduled = false;
  function scheduleRefresh() {
    if (scheduled) return;
    scheduled = true;
    window.requestAnimationFrame(function () {
      scheduled = false;
      $(selectors).each(function () { refresh(this); });
    });
  }
  // Chosen can be initialized after DOM ready by delayed Elementor/asset loading.
  // Only react to newly inserted Chosen containers, not general DOM changes.
  $(function () {
    scheduleRefresh();
    if (window.MutationObserver && document.body) {
      var observer = new MutationObserver(function (records) {
        for (var i = 0; i < records.length; i++) {
          var nodes = records[i].addedNodes;
          for (var j = 0; j < nodes.length; j++) {
            var node = nodes[j];
            if (node.nodeType !== 1) continue;
            if ((node.matches && node.matches('.chosen-container')) ||
                (node.querySelector && node.querySelector('.chosen-container'))) {
              scheduleRefresh();
              return;
            }
          }
        }
      });
      observer.observe(document.body, {subtree: true, childList: true});
    }
  });
  $(window).on('load.mad4bChosen', scheduleRefresh);
})(jQuery);
JS;
    wp_add_inline_script( 'jquery-chosen', $js, 'after' );
    wp_add_inline_style( 'jquery-chosen', '.jet-ajax-search__categories .chosen-single:focus-visible,.jet-search-suggestions__categories .chosen-single:focus-visible{outline:2px solid currentColor;outline-offset:2px}' );
}, 999 );
