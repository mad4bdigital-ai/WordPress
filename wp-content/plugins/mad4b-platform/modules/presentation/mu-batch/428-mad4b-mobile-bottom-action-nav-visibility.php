<?php
/**
 * Plugin Name: MAD4B Mobile Bottom Actions Navigation Visibility
 * Version: 1.2.5
 * Description: Give the real Elementor mobile menu priority over fixed lower
 * booking/inquiry actions, release layout containment and parent stacking-context
 * caps so single-tour sticky-bottom mobile CTA docks stay fixed above content
 * controls (sliders, arrows, form steppers) at the viewport bottom.
 */
defined('ABSPATH') || exit;

add_action('wp_head', static function (): void {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }
    echo <<<'HTML'
<style id="mad4b-mobile-bottom-nav-policy-v1" data-no-optimize="1">
/* Only a genuinely OPEN Elementor mobile menu suspends floating page actions.
   Retain original Elementor dock and invisible layout spacer in the DOM.
   No page body transforms, reparenting, polling, or click interception. */
@media (max-width:1024px) {
 body.post-type-archive-tours-and-activities
 .mad4b-archive-dock:not([data-mad4b-dock-mounted])
 .mad4b-archive-price-value {
   visibility:hidden!important;
   pointer-events:none!important;
 }
 /* Release layout containment on ancestor template wrappers holding a
    sticky-bottom dock; contain:layout creates a containing block that traps
    position:fixed at the bottom of the template instead of the viewport. */
 body.single-tours-and-activities
 :is(.elementor-widget-template,.elementor-widget-template>.elementor-widget-container>.elementor-template>[data-elementor-type="section"]):has([data-settings*='"sticky":"bottom"']) {
   contain:style!important;
 }
 /* Prevent parent container --z-index (e.g. 999) from capping the fixed CTA
    dock below later page carousels, slider arrows, or form controls. */
 body.single-tours-and-activities
 .elementor-element:has(> [data-settings*='"sticky":"bottom"']) {
   z-index:auto!important;
 }
 /* Scope fixed docking strictly to Elementor's active sticky state so the
    bar floats cleanly at the viewport bottom while above its anchor, and
    returns naturally to its original in-flow position once scrolled there.
    (z-index:9990 stays above page controls and below open menus/dialogs.) */
 body.single-tours-and-activities
 [data-settings*='"sticky":"bottom"'].elementor-sticky--active:not(.elementor-sticky__spacer) {
   position:fixed!important;
   left:0!important;
   right:0!important;
   bottom:0!important;
   width:100%!important;
   z-index:9990!important;
   margin:0!important;
   padding-bottom:env(safe-area-inset-bottom,0px)!important;
 }
 body:has(.elementor-location-header .e-n-menu-toggle[aria-expanded="true"])
 :is(
  .mad4b-mobile-dock-host,
  [data-settings*='"sticky":"bottom"']:not(.elementor-sticky__spacer),
  .elementor-sticky--active[data-settings*='"sticky":"bottom"'],
  .mad4b-tour-mobile-action-dock.elementor-sticky--active,
  #ast-scroll-top,
  .ahc-btn
 ) {
   visibility:hidden!important;
   pointer-events:none!important;
   opacity:0!important;
 }
}
/* Single-tour inline-start icon-boxes (e.g. "Make it yours" card):
   keep logical start alignment consistently across desktop & mobile,
   preventing conflicting Elementor text-align:end and mobile text-align:center. */
body.single-tours-and-activities
.elementor-widget-icon-box.elementor-position-inline-start .elementor-icon-box-wrapper {
  align-items:flex-start!important;
  text-align:start!important;
}
body.single-tours-and-activities
.elementor-widget-icon-box.elementor-position-inline-start .elementor-icon-box-content {
  text-align:start!important;
}
</style>
HTML;
}, 6);

/* One-shot safe cleanup of Elementor template 24784 widget ae46f19 ('Make it yours') alignment: end/right/center -> start. */
add_action('init', static function () {
    $opt_key = 'mad4b_fix_24784_ae46f19_align_v1';
    if (get_option($opt_key)) {
        return;
    }
    $post_id = 24784;
    if (!get_post_status($post_id)) {
        update_option($opt_key, wp_json_encode(['status' => 'skipped_no_post']), false);
        return;
    }
    $raw = get_post_meta($post_id, '_elementor_data', true);
    if (!is_string($raw) || strpos($raw, 'ae46f19') === false) {
        update_option($opt_key, wp_json_encode(['status' => 'skipped_no_widget']), false);
        return;
    }
    $tree = json_decode($raw, true);
    if (!is_array($tree)) {
        return;
    }
    $changes = [];
    $walk = static function (&$nodes) use (&$walk, &$changes) {
        if (!is_array($nodes)) return;
        foreach ($nodes as &$node) {
            if (!is_array($node)) continue;
            if (($node['id'] ?? '') === 'ae46f19' && ($node['widgetType'] ?? '') === 'icon-box') {
                if (!isset($node['settings']) || !is_array($node['settings'])) {
                    $node['settings'] = [];
                }
                foreach (['text_align', 'text_align_tablet', 'text_align_mobile'] as $k) {
                    $val = $node['settings'][$k] ?? null;
                    if (is_string($val) && in_array($val, ['end', 'right', 'center'], true)) {
                        $node['settings'][$k] = 'start';
                        $changes[$k] = ['from' => $val, 'to' => 'start'];
                    }
                }
                if (empty($node['settings']['text_align'])) {
                    $node['settings']['text_align'] = 'start';
                    $changes['text_align'] = ['from' => '', 'to' => 'start'];
                }
                if (empty($node['settings']['text_align_mobile'])) {
                    $node['settings']['text_align_mobile'] = 'start';
                    $changes['text_align_mobile'] = ['from' => '', 'to' => 'start'];
                }
            }
            if (!empty($node['elements']) && is_array($node['elements'])) {
                $walk($node['elements']);
            }
        }
    };
    $walk($tree);
    if (!empty($changes)) {
        if (!get_option('mad4b_backup_24784_elementor_data_v1')) {
            update_option('mad4b_backup_24784_elementor_data_v1', $raw, false);
        }
        $encoded = wp_json_encode($tree);
        if (is_string($encoded) && $encoded !== '') {
            update_post_meta($post_id, '_elementor_data', wp_slash($encoded));
            delete_post_meta($post_id, '_elementor_css');
            if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
                \Elementor\Plugin::$instance->files_manager->clear_cache();
            }
        }
    }
    update_option($opt_key, wp_json_encode(['status' => empty($changes) ? 'already_clean' : 'updated', 'changes' => $changes]), false);
}, 25);

/* Unify mobile sticky dock price styling & markup across ALL tour price sources (tour-rates & simple fallback). */
add_action('wp_head', static function () {
    if (!is_singular('tours-and-activities')) {
        return;
    }
    echo '<style id="mad4b-mobile-dock-price-parity-css" data-no-optimize="1">'
        . 'body.single-tours-and-activities [data-settings*="\"sticky\":\"bottom\""]:not(.elementor-sticky__spacer) .etg-tour-price,'
        . 'body.single-tours-and-activities .mad4b-tour-mobile-action-dock .etg-tour-price{'
        . 'color:#ffffff!important;font-weight:700!important;font-size:14px!important;line-height:1.25!important;opacity:1!important;unicode-bidi:isolate;}'
        . 'body.single-tours-and-activities [data-settings*="\"sticky\":\"bottom\""]:not(.elementor-sticky__spacer) .etg-tour-price .etg-price-prefix,'
        . 'body.single-tours-and-activities .mad4b-tour-mobile-action-dock .etg-tour-price .etg-price-prefix{'
        . 'color:#edf5fc!important;font-weight:400!important;}'
        . 'body.single-tours-and-activities [data-settings*="\"sticky\":\"bottom\""]:not(.elementor-sticky__spacer) .etg-tour-price .etg-price-number,'
        . 'body.single-tours-and-activities .mad4b-tour-mobile-action-dock .etg-tour-price .etg-price-number{'
        . 'color:#ffffff!important;font-weight:700!important;}'
        . 'body.single-tours-and-activities [data-settings*="\"sticky\":\"bottom\""]:not(.elementor-sticky__spacer) .etg-tour-price .etg-price-code,'
        . 'body.single-tours-and-activities .mad4b-tour-mobile-action-dock .etg-tour-price .etg-price-code{'
        . 'color:#e2c18d!important;font-weight:600!important;}'
        . '</style>' . "\n";
}, 9);

add_action('wp_footer', static function () {
    if (!is_singular('tours-and-activities')) {
        return;
    }
    echo <<<'JS'
<script id="mad4b-mobile-dock-price-parity-js" data-no-optimize="1">
(function(){
  'use strict';
  var FROM_LABELS = {en:'From',ar:'من',es:'Desde',fr:'À partir de',de:'Ab',it:'Da'};
  function normalizeDockPrices(){
    var lang = (document.documentElement.lang || 'en').slice(0,2).toLowerCase();
    var prefixText = FROM_LABELS[lang] || FROM_LABELS.en;
    document.querySelectorAll('.etg-tour-price[data-price-source="simple"]:not([data-mad4b-price-normalized])').forEach(function(el){
      var inDock = el.closest('.mad4b-tour-mobile-action-dock') ||
        (el.closest('[data-settings]') && (el.closest('[data-settings]').getAttribute('data-settings') || '').indexOf('"sticky":"bottom"') !== -1);
      if (!inDock) return;
      var raw = (el.textContent || '').trim().replace(/\s+/g, ' ');
      var m = raw.match(/^([A-Z]{3})\s+([\d,.]+)$/) || raw.match(/^([\d,.]+)\s+([A-Z]{3})$/);
      if (!m) return;
      var code = /^[A-Z]{3}$/.test(m[1]) ? m[1] : m[2];
      var num = /^[A-Z]{3}$/.test(m[1]) ? m[2] : m[1];
      el.classList.add('etg-price-native');
      el.setAttribute('data-price-surface', 'dark');
      el.setAttribute('data-mad4b-price-normalized', '1');
      el.textContent = '';
      var sp = document.createElement('span');
      sp.className = 'etg-price-prefix';
      sp.textContent = prefixText;
      var st = document.createElement('strong');
      st.className = 'etg-price-number';
      st.textContent = num;
      var cd = document.createElement('span');
      cd.className = 'etg-price-code';
      cd.textContent = code;
      el.append(sp, document.createTextNode(' '), st, document.createTextNode(' '), cd);
    });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', normalizeDockPrices, {once:true});
  } else {
    normalizeDockPrices();
  }
})();
</script>
JS;
}, 95);
