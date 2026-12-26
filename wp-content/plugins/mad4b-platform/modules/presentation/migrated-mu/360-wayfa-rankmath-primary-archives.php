<?php
/**
 * Plugin Name: Wayfa — Rank Math EN/ES Primary Archives
 * Description: ES catalog SEO parity and EN/ES reciprocal hreflang on indexable Home and Tours catalog.
 * Version: 1.0.2
 */
defined('ABSPATH') || exit;

function wayfa_seo_primary_archive(): bool {
    return wp_parse_url(home_url('/'),PHP_URL_HOST) === 'wayfatours.com' &&
        is_post_type_archive('tours-and-activities') && !is_404();
}
function wayfa_seo_is_es(): bool {
    return apply_filters('wpml_current_language',null)==='es';
}

add_filter('rank_math/frontend/title',static function($title) {
    if(!wayfa_seo_primary_archive()||!wayfa_seo_is_es())return $title;
    return 'Excursiones y tours por Egipto - Wayfa Tours';
},40);
add_filter('rank_math/frontend/description',static function($description) {
    if(!wayfa_seo_primary_archive()||!wayfa_seo_is_es())return $description;
    return 'Explora excursiones por Egipto, rutas por El Cairo y Guiza, templos de Lúxor y cruceros por el Nilo. Consulta los itinerarios con Wayfa Tours.';
},40);

// Rank Math handles canonicals; these are additional reciprocal language
// alternatives for two independent public landing pages (not a canonical rewrite).
add_action('wp_head',static function() {
    if(wp_parse_url(home_url('/'),PHP_URL_HOST)!=='wayfatours.com' || is_404())return;
    if(is_front_page() || is_page([35138,43775])){
        $pair=[
            'en'=>'https://wayfatours.com/',
            'es'=>'https://wayfatours.com/es/pagina-de-inicio/',
        ];
    } elseif(wayfa_seo_primary_archive()){
        $pair=[
            'en'=>'https://wayfatours.com/tours-and-activities/',
            'es'=>'https://wayfatours.com/es/tours-and-activities/',
        ];
    } else {
        return;
    }
    if((int)get_option('blog_public')!==1)return;
    foreach($pair as $language=>$url){
        echo '<link rel="alternate" hreflang="'.esc_attr($language).'" href="'.esc_url($url).'" />'."\n";
    }
    echo '<link rel="alternate" hreflang="x-default" href="'.esc_url($pair['en']).'" />'."\n";
},9);
