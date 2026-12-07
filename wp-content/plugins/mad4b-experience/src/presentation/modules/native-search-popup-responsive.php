<?php
/** Responsive native Jet AJAX Search popups; no template writes or JS optimizer changes. */
defined('ABSPATH') || exit;
add_action('wp_enqueue_scripts', static function (): void {
    if (is_admin() || !class_exists('Elementor\Plugin')) return;
    $flags=get_option(MAD4B_Presentation_Experience::OPTION,[]);
    if (is_array($flags) && array_key_exists('native-search-popup-responsive',$flags) && !$flags['native-search-popup-responsive']) return;
    $name='native-search-popup-responsive.css';
    $file=MAD4B_Presentation_Experience::asset_path($name);
    if (!is_readable($file)) return;
    $owner='MAD4B_SCP_Browser_Context_Coverage';
    if (!is_callable([$owner,'native_responsive_limits'])) return;
    $limits=$owner::native_responsive_limits();
    if (!is_array($limits)) return;
    $mobile=$limits['mobile_max']??null;$tablet=$limits['tablet_max']??null;
    if (!is_int($mobile)||!is_int($tablet)||$mobile<2||$tablet<=$mobile||$tablet>=16384) return;
    $css=file_get_contents($file);
    if (!is_string($css)||substr_count($css,'@media (max-width:767px)')!==1||
        substr_count($css,'@media (max-width:1024px)')!==1) return;
    // Render the existing reviewed stylesheet with the current native limits.
    $css=strtr($css,['@media (max-width:767px)'=>'@media (max-width:'.$mobile.'px)',
        '@media (max-width:1024px)'=>'@media (max-width:'.$tablet.'px)']);
    $handle='mad4b-native-search-popup-responsive';
    wp_register_style($handle,false,[],substr(hash('sha256',$css),0,12));
    wp_enqueue_style($handle);
    wp_add_inline_style($handle,$css);
}, 120);
