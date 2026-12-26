<?php
/**
 * Plugin Name: Wayfa — Tour Above-the-Fold First Paint
 * Version: 1.1.3
 * Description: Inline minimal, template-scoped first-paint layout before delayed Elementor CSS; preserve native hydrated styles.
 */
defined('ABSPATH') || exit;

add_action('wp_head', static function (): void {
    if (wp_parse_url(home_url('/'), PHP_URL_HOST) !== 'wayfatours.com' ||
        !is_singular('tours-and-activities') || is_admin() || is_preview() ||
        !class_exists('MAD4B_SCP_Site_Profile')) return;
    $profile = MAD4B_SCP_Site_Profile::status();
    if (empty($profile['origin_match']) || empty($profile['environment_match']) ||
        empty($profile['deployment_binding_match']) ||
        ($profile['environment'] ?? null) !== 'production') return;
    // Both EN and ES live Elementor single-tour documents share these element IDs.
    // :where() intentionally has zero selector specificity, letting Elementor's
    // generated CSS take ownership once fetched. No UI or JS hiding is used.
    ?>
<script id="wayfa-tour-css-readiness">
(function(d){
 var root=d.documentElement;
 var target=(root.lang||'').toLowerCase().indexOf('es')===0
  ? 'elementor-post-33711-css' : 'elementor-post-24780-css';
 root.classList.add('wayfa-tour-css-awaiting');
 d.addEventListener('load',function(ev){
  if(ev.target && ev.target.tagName==='LINK' && ev.target.id===target)
   root.classList.remove('wayfa-tour-css-awaiting');
 },true);
})(document);
</script>
<style id="wayfa-tour-first-paint-v1" data-no-optimize="1">
@media(min-width:768px){
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3efe513>.e-con-inner{
  display:flex;flex-direction:column;width:100%;max-width:1366px;margin-inline:auto;box-sizing:border-box;
 }
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-7828ab3 {
 display:flex; flex-direction:row; width:100%; padding:4px 10px; position:relative; box-sizing:border-box;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-7828ab3>.e-con-inner {
 display:flex; flex-direction:row; align-items:center; justify-content:space-between; width:100%; gap:10px;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-da5d4cf {
 display:flex; flex-direction:column; align-items:flex-start; min-width:0; width:80%; flex:0 0 80%; gap:5px; padding:0;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-fc16437 .jet-listing-dynamic-field__content {
 display:inline;
 font-family:var(--e-global-typography-ec1eeee-font-family,"Nunito"),sans-serif;
 font-size:var(--e-global-typography-ec1eeee-font-size,38.288px);
 font-weight:var(--e-global-typography-ec1eeee-font-weight,800);
 line-height:1.4;
 color:var(--e-global-color-primary,#102d40);
}
/* Tour Hero source-parity prepaint: original widgets in native text flow. */
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-a7f25d1,
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-b8f25d2 {
 display:block;width:100%;min-width:0;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-fc739e2 {
 display:inline-block;vertical-align:baseline;max-width:100%;white-space:nowrap;margin-inline-start:8px;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-1c313d9 .jet-listing-dynamic-field__content {
 display:inline;margin-bottom:0;margin-block-end:0;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-19c79e4 {
 display:inline-flex;vertical-align:baseline;margin-inline-start:8px;
}

:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3ef907f {
 display:flex; flex-direction:row; align-items:center; justify-content:flex-end; min-width:0; width:20%; flex:1 1 20%; gap:16px; padding:10px;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-bf8ad79 .jet-listing-dynamic-link__link {
 display:flex; align-items:center; justify-content:center; width:69px; height:49px; padding:10px 20px;
 background:var(--e-global-color-primary,#102d40); color:var(--e-global-color-accent,#b48a46);
 border-radius:8px; box-sizing:border-box; text-decoration:none;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-bf8ad79 .jet-listing-dynamic-link__link svg {
 width:29px; height:29px; flex:none;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3c17f4e .jet-dropbar {
 display:flex; flex-direction:row; align-items:center;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3c17f4e .jet-dropbar__button {
 display:flex; align-items:center; justify-content:center;
 width:69px; height:49px; padding:10px 20px; color:#fff;
 background:#204c50; border:0; border-radius:8px; box-sizing:border-box;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3c17f4e .jet-dropbar__button svg {
 width:29px; height:29px; flex:none;
}
body.single-tours-and-activities .mad4b-share-rail-prestyled .jet-dropbar:not(.jet-dropbar-open) .jet-dropbar__content-wrapper{
 display:none!important; visibility:hidden!important;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-ff019e1 {
 display:flex; flex-direction:column; width:100%; position:relative; padding:0;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-d46c904 {
 display:flex; flex-direction:row; align-items:stretch; justify-content:space-around;
 box-sizing:border-box; gap:10px; padding:0 10px 10px; width:100%;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-ef55af8 {
 display:flex; flex-direction:column; width:33%; flex:0 0 33%; min-height:610px; padding:0;
 background-color:var(--e-global-color-bnav001,#f6f2e9);
 background-position:center; background-size:cover; background-repeat:no-repeat;
 border-radius:25px; overflow:hidden; box-sizing:border-box;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3fd2b41 {
 display:flex; flex-direction:column; width:67%; flex:1 1 67%; min-width:0; padding:0;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-74f3fbc {
 display:grid; width:100%; grid-template-columns:repeat(2,minmax(0,1fr));
 grid-template-rows:repeat(2,minmax(300px,1fr)); gap:10px; padding:0; box-sizing:border-box;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-74f3fbc>.e-con {
 display:flex; flex-direction:column; min-width:0; min-height:300px;
 background-color:var(--e-global-color-bnav001,#f6f2e9);
 background-position:center; background-size:cover; background-repeat:no-repeat;
 border-radius:25px; overflow:hidden; position:relative; padding:0;
}
:where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-e6f8fc4 {
 position:absolute; bottom:0; right:0; z-index:1;
}
@media(max-width:767px){
 html.wayfa-tour-css-awaiting body.single-tours-and-activities :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3efe513 {
  width:100%; max-width:100%; margin-inline:0; padding-inline:10px;box-sizing:border-box;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3efe513 {
  padding-inline:10px;box-sizing:border-box;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3efe513>.e-con-inner {
  display:flex;flex-direction:column;width:100%;max-width:100%;margin-inline:0;padding:10px 0;row-gap:0;box-sizing:border-box;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-7828ab3 {
  padding:0 0 0 0; margin:0;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-7828ab3>.e-con-inner {
  flex-direction:row; align-items:flex-start; gap:5px;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-fc16437 .jet-listing-dynamic-field__content {
  font-size:var(--e-global-typography-ec1eeee-font-size,24.1163px); line-height:1.4;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3ef907f {
  gap:5px; padding:0; flex-direction:column; align-items:flex-end; justify-content:flex-start;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-bf8ad79 .jet-listing-dynamic-link__link,
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3c17f4e .jet-dropbar__button {
  width:45px; height:45px; padding:8px;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-ff019e1 {gap:10px}
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-d46c904 {
  flex-direction:column; gap:5px; padding:0; width:100%;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-ef55af8 {
  width:100%; flex:0 0 auto; min-height:400px;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-3fd2b41 {
  width:100%; flex:1 1 auto;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-74f3fbc {
  grid-template-columns:minmax(0,1fr); grid-template-rows:repeat(2,300px); gap:5px;
 }
 :where(body.single-tours-and-activities) :is(.elementor-24780,.elementor-33711) .elementor-element.elementor-element-74f3fbc>.elementor-hidden-mobile {
  display:none;
 }
}
</style>
    <?php
}, 1);
