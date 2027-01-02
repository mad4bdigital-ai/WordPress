<?php
/** Local Elementor kit roles and per-instance overrides. */
namespace MAD4B\TourBrand;
defined('ABSPATH') || exit;

function supported($widget): bool {
    return in_array($widget->get_name(), [
        'mega-menu','jet-ajax-search','jet-smart-filters-date-range','tour-rate-select-actions',
        'mad4b-extra-all','jet-listing-grid','shortcode','fluent-form-widget','fluentform',
    ], true);
}

add_action('elementor/element/after_section_end', static function ($widget) {
    static $seen;
    if (!($widget instanceof \Elementor\Widget_Base) || !supported($widget)) return;
    $seen ??= new \WeakMap();
    if (isset($seen[$widget])) return;
    $seen[$widget] = true;
    if ($widget->get_name()==='mega-menu') {
        $widget->start_controls_section('mad4b_tour_navigation',['label'=>__('Tour tabs','mad4b-platform')]);
        $widget->add_control('mad4b_tour_tabs',[
            'label'=>__('Visible tabs','mad4b-platform'),'type'=>\Elementor\Controls_Manager::SELECT2,
            'multiple'=>true,'default'=>[],
            'description'=>__('Leave empty to show all available tabs. Only eligible tours appear.','mad4b-platform'),
            'options'=>['tour-type'=>__('Tour type','mad4b-platform'),'tour-season'=>__('Season','mad4b-platform'),
                'good-for'=>__('Good for','mad4b-platform'),'tour-style'=>__('Style','mad4b-platform'),
                'day-of-week'=>__('Day of week','mad4b-platform'),'day-time'=>__('Day time','mad4b-platform')],
        ]);
        $widget->end_controls_section();
    }
    $widget->start_controls_section('mad4b_tour_brand', [
        'label'=>__('Tour brand colors','mad4b-platform'), 'tab'=>\Elementor\Controls_Manager::TAB_STYLE,
    ]);
    foreach ([
        'base'=>__('Button background','mad4b-platform'),
        'ink'=>__('Button text','mad4b-platform'),
        'over'=>__('Hover background','mad4b-platform'),
        'active'=>__('Selected background','mad4b-platform'),
        'contrast'=>__('Hover and selected text','mad4b-platform'),
        'focus'=>__('Focus ring','mad4b-platform'),
        'panel'=>__('Menu background','mad4b-platform'),
        'link'=>__('Menu links','mad4b-platform'),
    ] as $key=>$label) {
        if (in_array($key,['panel','link'],true) && $widget->get_name()!=='mega-menu') continue;
        $widget->add_control('mad4b_tour_'.$key, [
            'type'=>\Elementor\Controls_Manager::COLOR, 'label'=>$label,
            'description'=>__('Leave empty to inherit the local brand.','mad4b-platform'),
            'selectors'=>['{{WRAPPER}}, {{WRAPPER}} ~ .mad4b-ud-rate-apply'=>'--m4-tour-'.$key.': {{VALUE}};'],
        ]);
    }
    $widget->end_controls_section();
}, 20);

add_action('wp_enqueue_scripts', static function () {
    $css=__DIR__.'/assets/tour-brand.css';
    wp_enqueue_style('mad4b-tour-brand',plugins_url('assets/tour-brand.css',__FILE__),[],(string)filemtime($css));
}, 999);

/** Compute WCAG 2.1 luminance & auto-contrast + scrim tokens from active Elementor Kit (works even in inherit mode). */
function luminance(string $hex): ?float {
    $hex=ltrim(trim($hex),'#');
    if (!preg_match('/^[0-9a-f]{6}$/i',$hex)) return null;
    [$r,$g,$b]=array_map(static function($pair){
        $n=hexdec($pair)/255;
        return $n<=0.04045?$n/12.92:(($n+0.055)/1.055)**2.4;
    },str_split($hex,2));
    return 0.2126*$r+0.7152*$g+0.0722*$b;
}
function contrast_ink(string $hex): string {
    $lum=luminance($hex);
    return ($lum!==null && $lum>0.179)?'#102D40':'#FFFFFF';
}
add_action('wp_enqueue_scripts',static function(){
    $kit=absint(get_option('elementor_active_kit'));
    $palette=$kit?get_post_meta($kit,'_elementor_page_settings',true):[];
    $colors=['primary'=>'#102D40','secondary'=>'#204C50','accent'=>'#B48A46'];
    if (is_array($palette)) {
        foreach (($palette['system_colors']??[]) as $entry) {
            $id=(string)($entry['_id']??'');
            $c=(string)($entry['color']??'');
            if (isset($colors[$id]) && preg_match('/^#[0-9a-f]{6}$/i',$c)) $colors[$id]=$c;
        }
    }
    $accent_lum=luminance($colors['accent']);
    $auto_accent=($accent_lum!==null && $accent_lum>0.179)?'black':'white';
    $on_primary=contrast_ink($colors['primary']);
    $on_secondary=contrast_ink($colors['secondary']);
    // If primary itself is light, anchor the scrim to deep slate so overlay text stays WCAG AA/AAA legible over photos.
    $p_lum=luminance($colors['primary']);
    $scrim_base=($p_lum!==null && $p_lum>0.35)?'#102D40':$colors['primary'];
    $s_lum=luminance($colors['secondary']);
    $scrim_hover=($s_lum!==null && $s_lum>0.35)?'#102D40':$colors['secondary'];
    $vars=[
        '--m4-auto-contrast:'.$auto_accent,
        '--m4-on-primary:'.$on_primary,
        '--m4-on-secondary:'.$on_secondary,
        '--m4-on-dark-muted:#EEF3F4',
        '--m4-scrim-base:'.$scrim_base,
        '--m4-scrim-hover:'.$scrim_hover,
        '--m4-primary-scrim-soft:color-mix(in srgb, '.$scrim_base.' 68%, transparent)',
        '--m4-primary-scrim-strong:color-mix(in srgb, '.$scrim_base.' 84%, transparent)',
        '--m4-secondary-scrim-soft:color-mix(in srgb, '.$scrim_hover.' 76%, transparent)',
    ];
    wp_add_inline_style('mad4b-tour-brand','body{'.implode(';',$vars).';}');
},1000);

// Restrict the adapter to installations with a configured catalog and an existing native menu.
add_action('init',static function(){
    if (class_exists('MAD4B_Tour_Query_Mega_Tree') || !function_exists('product_navigation_source')
        || !class_exists('Presentation_Policy_Context_v1') || !get_option('mad4b_tour_menu_elementor_documents')) return;
    require_once dirname(__DIR__).'/compat/341-mad4b-tour-query-mega-tree.php';
},19);

add_filter('mad4b_tour_menu_facet_specs',static function($specs){
    if(!is_array($specs))return $specs;
    foreach($specs as &$facet){
        $id=absint($facet['filter_id']??0);
        if(!$id || empty($facet['taxonomy']))continue;
        if(get_post_type($id)==='jet-smart-filters' && get_post_status($id)==='publish'
            && get_post_meta($id,'_source_taxonomy',true)===$facet['taxonomy']
            && get_post_meta($id,'_filter_type',true)==='checkboxes')continue;
        $matches=get_posts(['post_type'=>'jet-smart-filters','post_status'=>'publish','fields'=>'ids',
            'suppress_filters'=>true,'posts_per_page'=>2,'meta_query'=>[
                ['key'=>'_mad4b_filter_source_identity','value'=>'central:'.$id],
                ['key'=>'_source_taxonomy','value'=>$facet['taxonomy']],
                ['key'=>'_filter_type','value'=>'checkboxes'],
            ]]);
        $facet['filter_id']=count($matches)===1?(int)$matches[0]:0;
    }
    unset($facet);
    return $specs;
},12);
