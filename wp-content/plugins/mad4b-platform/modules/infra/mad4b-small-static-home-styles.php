<?php
/** Plugin Name: Small static styles for private homepage renders */
defined('ABSPATH') || exit;
add_filter('style_loader_tag', static function ($html,$handle,$href,$media) {
    static $used=0;
    if (!is_user_logged_in() || !is_front_page() || is_admin() || is_preview() || is_customize_preview()
        || isset($_GET['elementor-preview']) || !is_string($html) || $used>=49152) return $html;
    // Only ordinary public, immutable plugin styles. Keep special link attributes and cascade order.
    $tag=new WP_HTML_Tag_Processor($html);
    if (!$tag->next_tag('LINK') || $tag->get_attribute('rel')!=='stylesheet'
        || array_diff($tag->get_attribute_names_with_prefix(''),['id','href','rel','media','type'])) return $html;
    $prefix=trailingslashit(plugins_url());
    if (!str_starts_with($href,$prefix)) return $html;
    $relative=explode('?',substr($href,strlen($prefix)),2)[0];
    if (!preg_match('~^[a-zA-Z0-9_/-]+(?:[.][a-zA-Z0-9_-]+)*[.]css$~D',$relative)) return $html;
    $file=WP_PLUGIN_DIR.'/'.$relative;
    if (!is_file($file) || ($size=filesize($file))===false || $size>3072 || $used+$size>49152) return $html;
    $css=file_get_contents($file);
    if (!$css || preg_match('~url\s*\(|@import|@charset|</style|sourceMappingURL~i',$css)) return $html;
    $used+=strlen($css);
    return '<style id="'.esc_attr($tag->get_attribute('id')?:$handle.'-css').'" media="'.esc_attr($media?:'all').'">'.$css.'</style>';
},99,4);
