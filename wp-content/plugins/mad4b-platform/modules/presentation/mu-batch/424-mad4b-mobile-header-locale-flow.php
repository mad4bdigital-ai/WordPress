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
  /* Only header layout containers containing an interactive WPML dropdown
     rise above the mobile menu. No site-local Elementor element IDs. */
  .elementor-location-header :is(.e-con,.elementor-section):has(
    .clean-wpml :is(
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
  html body .elementor-location-header .clean-wpml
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
