<?php
/**
 * Plugin Name: MAD4B Tour Secondary Paint Defer
 * Description: Browser-native offscreen layout/paint deferral for static lower-page Elementor templates, never hides or removes content.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Tour_Secondary_Paint_V1 {
    private static function active():bool {
        if(!function_exists('mad4b_is_main_tour_singular') || !mad4b_is_main_tour_singular()
            || is_admin() || is_preview() || is_user_logged_in()
            || (defined('REST_REQUEST')&&REST_REQUEST))return false;
        $mode=(string)get_option('mad4b_tour_secondary_paint_mode','canary');
        return $mode==='active' || ($mode==='canary' && isset($_GET['mad4b_paint_canary']));
    }
    public static function role($widget):void {
        if(!self::active() || !is_object($widget)
            || !method_exists($widget,'get_name') || $widget->get_name()!=='template')return;
        $id=absint($widget->get_settings('template_id'));
        if(!$id)return;
        $default=(string)apply_filters('wpml_default_language','en');
        $canonical=absint(apply_filters('wpml_object_id',$id,'elementor_library',false,$default))?:$id;
        $roles=[25921=>'why-us',14557=>'newsletter'];
        if(isset($roles[$canonical]))
            $widget->add_render_attribute('_wrapper','class','mad4b-secondary-paint--'.$roles[$canonical]);
    }
    public static function css():void {
        if(!self::active())return;
        echo '<style id="mad4b-tour-secondary-paint-css">
@supports (content-visibility: auto) {
 .mad4b-secondary-paint--why-us {content-visibility:auto;contain-intrinsic-size:auto 700px}
 .mad4b-secondary-paint--newsletter {content-visibility:auto;contain-intrinsic-size:auto 600px}
 @media(max-width:767px){
  .mad4b-secondary-paint--why-us {contain-intrinsic-size:auto 1520px}
  .mad4b-secondary-paint--newsletter {contain-intrinsic-size:auto 700px}
 }
}</style>';
    }
}
add_action('elementor/frontend/widget/before_render',['MAD4B_Tour_Secondary_Paint_V1','role'],37,1);
add_action('wp_head',['MAD4B_Tour_Secondary_Paint_V1','css'],75);
