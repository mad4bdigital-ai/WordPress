<?php
/**
 * Plugin Name: MAD4B Reviews Gallery Layout & Resolution Contract
 * Description: Preserves full traveler photos in a consistent responsive UAEL carousel and enforces unified column collapse/expansion behavior for sibling reviews containers when dynamic visibility hides the gallery.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;

add_action('wp_head', static function():void {
    if (is_admin() || is_feed() || is_preview() || wp_doing_ajax())return;
    // The same gallery can appear on the home and multiple tour templates.
    // Rules do not select any other Elementor gallery or product image.
?>
<style id="mad4b-reviews-gallery-layout-v1" data-no-optimize="1">
.mad4b-role-reviews-section {
  display:flex!important;
  flex-direction:column!important;
  align-items:center!important;
  gap:24px!important;
  width:100%!important;
  min-width:0!important;
}
.mad4b-role-reviews-section > .e-con,
.mad4b-role-reviews-section > .e-con-inner > .e-con {
  width:100%!important;
  max-width:100%!important;
  min-width:0!important;
  flex:1 1 100%!important;
}
.mad4b-role-reviews-section .mad4b-role-reviews-gallery-container:empty {
  display:none!important;
}
.mad4b-role-reviews-section .mad4b-role-reviews-gallery-container {
  width:100%!important;
  min-width:0!important;
  max-width:100%!important;
  min-height:0!important;
}
.mad4b-role-reviews-section .mad4b-role-reviews-gallery {
  width:100%!important;
  min-width:0!important;
}
.mad4b-role-reviews-gallery .uael-img-carousel-wrap .slick-list {
  height:360px!important;
}
.mad4b-role-reviews-gallery .uael-img-carousel-wrap .uael-grid-item {
  padding-inline:7px!important;
  box-sizing:border-box;
}
.mad4b-role-reviews-gallery .uael-img-carousel-wrap .uael-grid-img,
.mad4b-role-reviews-gallery .uael-img-carousel-wrap .uael-grid-img-thumbnail {
  display:block;
  height:350px!important;
  overflow:hidden;
  border-radius:14px!important;
  background:#edf1f4;
}
.mad4b-role-reviews-gallery .uael-img-carousel-wrap .uael-grid-img-thumbnail img {
  display:block!important;
  width:100%!important;
  height:350px!important;
  max-height:350px!important;
  object-fit:contain!important;
  object-position:center center!important;
  border-radius:14px!important;
  background:#edf1f4;
}
@media(max-width:767px) {
  .mad4b-role-reviews-gallery .uael-img-carousel-wrap .slick-list {
    height:330px!important;
  }
  .mad4b-role-reviews-gallery .uael-img-carousel-wrap .uael-grid-img,
  .mad4b-role-reviews-gallery .uael-img-carousel-wrap .uael-grid-img-thumbnail,
  .mad4b-role-reviews-gallery .uael-img-carousel-wrap .uael-grid-img-thumbnail img {
    height:320px!important;
    max-height:320px!important;
  }
  .mad4b-role-reviews-gallery .uael-img-carousel-wrap .uael-grid-item {
    padding-inline:4px!important;
  }
}
@media(forced-colors:active) {
  .mad4b-role-reviews-gallery .uael-img-carousel-wrap .uael-grid-img-thumbnail {
    border:1px solid CanvasText!important;
  }
}
</style>
<?php
}, 110);
