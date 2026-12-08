<?php
/**
 * Plugin Name: MAD4B — Native Header WPML Layer
 * Version: 1.1.0
 * Description: Native WPML dropdown remains above the mobile Elementor menu while expanded.
 */
defined('ABSPATH') || exit;

// Installed only on the two enrolled company/source sites.
// No translated get_option('home') host guard: WPML changes this per locale.
add_action('wp_head', static function (): void {
    if (is_admin()) {
        return;
    }
    ?>
<style id="mad4b-native-header-wpml-layer-v1" data-no-optimize="1">
@media (max-width:767px) {
  /* Elementor menu's button has z-index:1000; only the OPEN WPML dropdown
     needs its top header row to paint above the lower navigation row. */
  .elementor-location-header .elementor-element-e9d5787:has(
    .elementor-element-798db22 :is(
      .wpml-ls-item-toggle:focus,
      .wpml-ls-current-language:hover,
      .wpml-ls-sub-menu:hover
    )
  ) {
    z-index:2100 !important;
    overflow:visible !important;
  }
  /* Keep the native WPML popover out of document flow.
     The previous attempted "position:static" caused header layout shifts. */
  html body .elementor-location-header .elementor-element-798db22.clean-wpml
  .wpml-ls-legacy-dropdown > ul > li > .wpml-ls-sub-menu {
    position:absolute !important;
    left:auto !important;
    right:0 !important;
    z-index:500 !important;
    max-height:min(70dvh,420px);
    overflow-y:auto !important;
    overflow-x:hidden !important;
    overscroll-behavior:contain;
  }
}
</style>
    <?php
}, 60);
