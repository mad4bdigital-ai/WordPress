<?php
/**
 * Plugin Name: Wayfa — Egypt SEO Topic Hubs
 * Version: 1.0.0
 * Description: Brand-kit-scoped EN/ES destination landing pages, dynamic published-tour cards and internal linking.
 */
defined('ABSPATH') || exit;
function wayfa_seo_hub_page_type(): string {
    if(!is_singular('page'))return '';
    $p=get_queried_object_id();
    $type=(string)get_post_meta($p,'_wayfa_seo_hub_type',true);
    return in_array($type,['packages','nile','season'],true)?$type:'';
}
add_filter('astra_the_title_enabled',static function($enabled){return wayfa_seo_hub_page_type()?false:$enabled;},90);
add_filter('body_class',static function($classes) {
    $type=wayfa_seo_hub_page_type();
    if($type){$classes[]='wayfa-seo-hub-page';$classes[]='wayfa-seo-hub-'.$type;}
    return $classes;
},25);
add_action('wp_enqueue_scripts',static function() {
    if(!wayfa_seo_hub_page_type())return;
    $file=(defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/assets/wayfa-seo-hubs.css';
    wp_enqueue_style('wayfa-seo-hubs',((defined('WPMU_PLUGIN_URL') ? WPMU_PLUGIN_URL : content_url('/mu-plugins')) . '/assets/wayfa-seo-hubs.css'),[],is_file($file)?(string)filemtime($file):'1.0.0');
},75);
add_shortcode('wayfa_research_tours',static function($attrs) {
    if(!is_singular('page')||!wayfa_seo_hub_page_type()||!class_exists('MAD4B_Site_Runtime_Context',false)||!MAD4B_Site_Runtime_Context::matches_option_host('mad4b_seo_hubs_hosts',false))return '';
    $params=shortcode_atts(['type'=>'packages','limit'=>'9'],$attrs,'wayfa_research_tours');
    $type=$params['type'];
    if(!in_array($type,['packages','nile','nile_packages'],true))return '';
    $max=max(1,min(12,(int)$params['limit']));
    $lang=apply_filters('wpml_current_language',null)==='es'?'es':'en';
    $slug=$type==='nile'?'nile-cruises':'packages';
    $q=new WP_Query([
        'post_type'=>'tours-and-activities',
        'post_status'=>'publish',
        'posts_per_page'=>20,
        'orderby'=>'date',
        'order'=>'DESC',
        'tax_query'=>[['taxonomy'=>'tour-types','field'=>'slug','terms'=>[$slug]]],
        'suppress_filters'=>false,
        'no_found_rows'=>true,
        'ignore_sticky_posts'=>true,
    ]);
    $cards=[];$seen=[];
    foreach($q->posts as $post){
        $info=apply_filters('wpml_post_language_details',null,$post->ID);
        if(($info['language_code']??'')!==$lang)continue;
        $title=html_entity_decode(wp_strip_all_tags(get_the_title($post)),ENT_QUOTES|ENT_HTML5,'UTF-8');
        if($type==='nile_packages' && !preg_match('/nile|nilo|crucero/iu',$title))continue;
        if($type==='packages' && preg_match('/jordan|jordania|dubai|dubái|saudi|arabia saudita/i',$title))continue;
        $url=get_permalink($post->ID);
        if(!is_string($url)||!str_starts_with($url,untrailingslashit(home_url('/')).'/'))continue;
        if(isset($seen[$url]))continue;
        $seen[$url]=true;
        $image=get_the_post_thumbnail($post->ID,'medium_large',[
           'loading'=>'lazy','decoding'=>'async','class'=>'wayfa-hub-card-image',
           'alt'=>$lang==='es'?'Imagen del tour publicado: '.$title:'Image from published tour listing: '.$title,
        ]);
        $category=$type==='nile'?($lang==='es'?'Crucero por el Nilo':'Nile cruise'):($lang==='es'?'Itinerario publicado':'Published itinerary');
        $cta=$lang==='es'?'Ver itinerario':'View itinerary';
        $cards[]='<article class="wayfa-hub-tour-card"><a class="wayfa-hub-tour-image-link" href="'.esc_url($url).'">'
          .($image?:'<span class="wayfa-hub-card-fallback" aria-hidden="true">'.($lang==='es'?'Explorar Egipto':'Explore Egypt').'</span>').'</a>'
          .'<div class="wayfa-hub-card-body"><p class="wayfa-hub-card-tag">'.esc_html($category).'</p>'
          .'<h3><a href="'.esc_url($url).'">'.esc_html($title).'</a></h3>'
          .'<a class="wayfa-hub-card-link" href="'.esc_url($url).'">'.esc_html($cta).' <span aria-hidden="true">→</span></a>'
          .'</div></article>';
        if(count($cards)>=$max)break;
    }
    wp_reset_postdata();
    if(!$cards)return '<p class="wayfa-hub-empty">'.esc_html($lang==='es'?'No hay itinerarios publicados en esta categoría.':'No published itineraries are listed in this category.').'</p>';
    return '<div class="wayfa-hub-tour-grid" data-wayfa-category="'.esc_attr($type).'">'.implode('',$cards).'</div>';
});

/**
 * Reciprocal language alternatives for the six verified WPML translations.
 * Keep the canonical Rank Math owns; add noindex-independent hreflang only.
 */
add_action('wp_head',static function() {
    $kind=wayfa_seo_hub_page_type();
    if(!$kind||!class_exists('MAD4B_Site_Runtime_Context',false)||!MAD4B_Site_Runtime_Context::matches_option_host('mad4b_seo_hubs_hosts',false))return;
    $pair=[
        'packages'=>['en'=>69020,'es'=>69021],
        'nile'=>['en'=>69022,'es'=>69023],
        'season'=>['en'=>69024,'es'=>69025],
    ][$kind]??null;
    if(!$pair||!in_array(get_queried_object_id(),array_values($pair),true))return;
    $links=[];
    foreach($pair as $language=>$id){
        if(get_post_status($id)!=='publish')return;
        $url=get_permalink($id);
        // WPML can adjust URL to active request language for get_permalink,
        // so use canonical verified permalink for this site's language directory.
        $slug=get_post_field('post_name',$id);
        $url=untrailingslashit(home_url('/')).'/'.($language==='es'?'es/':'').$slug.'/';
        $links[$language]=$url;
    }
    foreach($links as $language=>$url){
        echo '<link rel="alternate" hreflang="'.esc_attr($language).'" href="'.esc_url($url).'">'."\n";
    }
    echo '<link rel="alternate" hreflang="x-default" href="'.esc_url($links['en']).'">'."\n";
},10);

// Load the authoritative Elementor template CSS for the homepage EXPLORE EGYPT bar in <head>
// to prevent FOUC/style overlap before the template renders mid-body.
add_action('wp_enqueue_scripts', static function () {
    // wayfa_home_hub_head_css_v1
    if (!is_front_page() || !class_exists('\Elementor\Core\Files\CSS\Post')) return;
    if (!class_exists('MAD4B_Site_Runtime_Context', false) || !MAD4B_Site_Runtime_Context::matches_option_host('mad4b_seo_hubs_hosts', false)) return;
    $lang = (string)apply_filters('wpml_current_language', 'en');
    $tpl_id = ($lang === 'es') ? 68873 : 68807;
    \Elementor\Core\Files\CSS\Post::create($tpl_id)->enqueue();
}, 90);
