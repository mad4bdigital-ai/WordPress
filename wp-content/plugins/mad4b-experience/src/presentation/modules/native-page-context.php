<?php
/** Portable native page-context rendering; local WordPress/WPML authority. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Native_Page_Modes',false)) return;
if (class_exists('MAD4B_Experience_Page_Context_V1',false)) return;
if (!class_exists('MAD4B_Presentation_Experience',false)
    || !MAD4B_Presentation_Experience::enabled('native-page-context')) return;
if (!class_exists('MAD4B_Experience_Page_Context_V1',false)) {
final class MAD4B_Experience_Page_Context_V1 {
    private static ?\WeakMap $registered_managers=null;
    const PAGE = 'look-and-feel';
    const META_HEADING = '_mad4b_presentation_heading';
    const META_INTRO = '_mad4b_presentation_intro';
    private static function text($value): string {
        return is_scalar($value) ? (string)$value : '';
    }
    private static function locale_override_approved(string $object,int $id): bool {
        $lang=(string)apply_filters('wpml_current_language','en');
        $source=(string)apply_filters('wpml_default_language','en');
        if($lang===$source)return true;
        $marked=$object==='term'?get_term_meta($id,'_mad4b_presentation_authoring_lang',true)
            :get_post_meta($id,'_mad4b_presentation_authoring_lang',true);
        return $marked===$lang;
    }

    public static function context(): array {
        if(is_404())return ['kind'=>'404','heading'=>'','intro'=>'','id'=>0];
        $kind='unknown';$heading='';$intro='';$id=0;
        if(is_search()) {
            $kind='search';$query=get_search_query(false);
            $options=(array)get_option(self::PAGE,[]);
            $default=sprintf(__('Search Results for: %s'),$query);
            $stored=self::text($options['mad4b_mode_search_heading']??'');
            $current=(string)apply_filters('wpml_current_language','en');
            $source=(string)apply_filters('wpml_default_language','en');
            $heading=($stored!=='' && $current===$source)
                ?str_replace('%search_query%',$query,$stored):$default;
            $intro=($current===$source)
                ?self::text($options['mad4b_mode_search_intro']??''):'';
        } elseif(is_front_page()){
            $kind='home';$id=(int)get_option('page_on_front');
            $heading=$id?get_the_title($id):get_bloginfo('name');
        } elseif(is_home()){
            $kind='blog';$id=(int)get_option('page_for_posts');
            $heading=$id?get_the_title($id):__('Blog');
            $intro=$id?get_post_field('post_excerpt',$id):'';
        } elseif(is_post_type_archive()){
            $kind='archive';$type=get_query_var('post_type');
            if(is_array($type))$type=reset($type);
            $pt=get_post_type_object((string)$type);
            $heading=$pt?$pt->labels->name:post_type_archive_title('',false);
            $intro=get_the_archive_description();
        } elseif(is_tax()||is_category()||is_tag()){
            $term=get_queried_object();
            if($term instanceof WP_Term){
                $kind='term';$id=(int)$term->term_id;
                $heading=$term->name;$intro=term_description($id,$term->taxonomy);
                if(self::locale_override_approved('term',$id)) {
                    $headingOverride=get_term_meta($id,self::META_HEADING,true);
                    $introOverride=get_term_meta($id,self::META_INTRO,true);
                    if(is_string($headingOverride)&&$headingOverride!=='')$heading=$headingOverride;
                    if(is_string($introOverride)&&$introOverride!=='')$intro=$introOverride;
                }
            }
        } elseif(is_singular()){
            $post=get_queried_object();
            if($post instanceof WP_Post){
                $kind='single';$id=(int)$post->ID;
                $heading=get_the_title($id);
                $intro=get_post_field('post_excerpt',$id);
                if(self::locale_override_approved('post',$id))
                    foreach(['heading'=>self::META_HEADING,'intro'=>self::META_INTRO] as $key=>$name){
                        $v=get_post_meta($id,$name,true);
                        if(is_string($v)&&trim($v)!==''){
                            if($key==='heading')$heading=$v;else $intro=$v;
                        }
                    }
            }
        }
        return ['kind'=>$kind,'heading'=>(string)$heading,'intro'=>(string)$intro,'id'=>$id];
    }
    public static function text_field(string $field): string {
        if(!in_array($field,['heading','intro'],true))return '';
        return (string)(self::context()[$field]??'');
    }
    public static function shortcode($atts): string {
        $atts=shortcode_atts(['field'=>'heading'],(array)$atts,'mad4b_page_context');
        $field=sanitize_key((string)$atts['field']);
        $text=self::text_field($field);
        return $field==='intro'?wp_kses_post($text):esc_html($text);
    }
    public static function jet_h1_value($current,$settings,$widget) {
        if($current!==null || !is_singular() || !is_array($settings))return $current;
        $post=get_queried_object();
        if(!($post instanceof WP_Post) || $post->post_status!=='publish')return $current;
        if(!self::locale_override_approved('post',$post->ID))return $current;
        $value=get_post_meta($post->ID,self::META_HEADING,true);
        if(!is_string($value)||trim($value)==='')return $current;
        // Only the main queried post's H1 Post Title JetEngine field.
        // Listing cards, recommendations, nested service widgets and SEO
        // tags must not inherit an unrelated post's presentation title.
        if(($settings['field_tag']??'')!=='h1' ||
            !is_object($widget)||!method_exists($widget,'get') ||
            (string)$widget->get('dynamic_field_source')!=='object' ||
            (string)$widget->get('dynamic_field_post_object')!=='post_title')return $current;
        $context=(string)($settings['object_context']??'');
        if($context!=='' && function_exists('jet_engine')){
            $obj=jet_engine()->listings->data->get_object_by_context($context);
            if($obj instanceof WP_Post && $obj->ID!==$post->ID)return $current;
        }
        return sanitize_text_field($value);
    }


    public static function register_tag($manager): void {
        if(!class_exists('Elementor\\Core\\DynamicTags\\Tag'))return;
        if(!is_object($manager)||!is_callable([$manager,'register']))return;
        if(self::$registered_managers===null)self::$registered_managers=new \WeakMap();
        if(isset(self::$registered_managers[$manager]))return;
        if(!class_exists('MAD4B_Experience_Page_Context_Dynamic_Tag',false))
            require_once __DIR__.'/native-page-context/elementor-tag.php';
        if(class_exists('MAD4B_Experience_Page_Context_Dynamic_Tag',false)) {
            $manager->register(new MAD4B_Experience_Page_Context_Dynamic_Tag());
            self::$registered_managers[$manager]=true;
        }
    }
}
}
add_filter('jet-engine/listings/dynamic-field/custom-value',['MAD4B_Experience_Page_Context_V1','jet_h1_value'],35,3);
add_shortcode('mad4b_page_context',['MAD4B_Experience_Page_Context_V1','shortcode']);
add_action('elementor/dynamic_tags/register',['MAD4B_Experience_Page_Context_V1','register_tag'],65);
