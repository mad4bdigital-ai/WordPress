<?php
/**
 * Plugin Name: MAD4B Mobile Bottom Actions Navigation Visibility
 * Version: 1.2.0
 * Description: Give the real Elementor mobile menu priority over fixed lower
 * booking/inquiry actions, release layout containment on ancestor template
 * wrappers so single-tour sticky-bottom mobile CTA docks anchor to the
 * viewport bottom rather than the template box, and retain original Elementor spacers.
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
 /* Native CSS fallback for Elementor single-tour sticky-bottom CTA docks
    so they stay docked to the bottom viewport even while Elementor Pro sticky
    JS is deferred, delayed, or blocked by an ancestor layout/overflow context. */
 body.single-tours-and-activities
 [data-settings*='"sticky":"bottom"']:not(.elementor-sticky__spacer) {
   position:fixed!important;
   left:0!important;
   right:0!important;
   bottom:0!important;
   width:100%!important;
   z-index:998!important;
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
</style>
HTML;
}, 6);
