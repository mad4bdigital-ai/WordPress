<?php
/**
 * MAD4B Experience — native brand artwork provider
 * Description: Shared Brand Core artwork selector for Elementor container image backgrounds.
 * Version: 0.1.0
 */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Brand_Pattern_Library', false)) { return; }
// An already-loaded MU owner retains sole registration until its migration.
if (class_exists('MAD4B_Brand_Pattern_Library',false)) return;
if (!class_exists('MAD4B_Presentation_Experience',false)
    || !MAD4B_Presentation_Experience::enabled('brand-pattern-library')) return;


if (!class_exists('MAD4B_Brand_Pattern_Library',false)) {
final class MAD4B_Brand_Pattern_Library {
    private static ?\WeakMap $registered_managers=null;
    public const PAGE = 'look-and-feel';
    public const OPTION = 'company_pattern_library';

    public static function raw_fields($fields, $page) {
        if (!is_object($page) || ($page->slug ?? '') !== self::PAGE) return $fields;
        if (!is_array($fields)) $fields = [];
        foreach ($fields as $field) {
            if (is_array($field) && ($field['name'] ?? '') === self::OPTION) return $fields;
        }
        $fields[] = [
            'name'=>'company_pattern_library_tab', 'title'=>'Brand Patterns & Shapes · Asset Library',
            'type'=>'text', 'object_type'=>'tab', 'tab_layout'=>'vertical', 'width'=>'100%'
        ];
        $fields[] = [
            'name'=>self::OPTION, 'title'=>'Brand Core artwork library (shared across languages)',
            'type'=>'repeater', 'object_type'=>'field', 'width'=>'100%',
            'description'=>'Original approved artwork from Brand Core. Use the MAD4B Brand Pattern dynamic tag in an Elementor Container Background Image and select an artwork key. Editing an image here updates containers that reference that key. Existing default pattern remains independent.',
            'sanitize'=>'default', 'options'=>[], 'options_source'=>'manual',
            'repeater-fields'=>[
                ['name'=>'key','title'=>'Stable artwork key','type'=>'text','object_type'=>'field','sanitize'=>'default'],
                ['name'=>'title','title'=>'Display name','type'=>'text','object_type'=>'field','sanitize'=>'default'],
                ['name'=>'kind','title'=>'Pattern or Shape','type'=>'select','object_type'=>'field','sanitize'=>'default',
                 'options'=>[['key'=>'pattern','value'=>'Pattern'],['key'=>'shape','value'=>'Shape']]],
                ['name'=>'media','title'=>'Artwork Media Library image','type'=>'media','object_type'=>'field','sanitize'=>'default'],
                ['name'=>'usage','title'=>'Suggested usage (optional)','type'=>'text','object_type'=>'field','sanitize'=>'default'],
            ]
        ];
        return $fields;
    }

    public static function rows(): array {
        $o=get_option(self::PAGE, []);
        $rows=is_array($o) && isset($o[self::OPTION]) && is_array($o[self::OPTION]) ? $o[self::OPTION] : [];
        $result=[];
        foreach($rows as $row) {
            if(!is_array($row))continue;
            $key=(string)($row['key'] ?? '');
            if(!preg_match('/^[a-z0-9][a-z0-9-]{1,70}$/D',$key))continue;
            $id=is_array($row['media'] ?? null)?(int)($row['media']['id']??0):(int)($row['media']??0);
            if(!$id || get_post_type($id)!=='attachment')continue;
            $url=wp_get_attachment_url($id);
            if(!$url)continue;
            $result[$key]=['key'=>$key,'title'=>(string)($row['title']??$key),
                'kind'=>(string)($row['kind']??'pattern'),'id'=>$id,'url'=>$url,
                'usage'=>(string)($row['usage']??'')];
        }
        return $result;
    }

    public static function image(string $key): array {
        if(preg_match('/^[a-z0-9][a-z0-9-]{1,70}$/D',$key)
            && is_callable(['MAD4B_Page_Dependency_Cache','depend'])) {
            MAD4B_Page_Dependency_Cache::depend('brand_pattern:'.$key);
        }
        $all=self::rows();
        if(!isset($all[$key]))return [];
        $row=$all[$key];
        return ['id'=>$row['id'],'url'=>$row['url']];
    }

    public static function register_elementor($manager): void {
        if(!class_exists('Elementor\Core\DynamicTags\Data_Tag')
            || !class_exists('Elementor\Modules\DynamicTags\Module')
            || !class_exists('Elementor\Controls_Manager')) return;
        if(!is_object($manager)||!is_callable([$manager,'register'])||!is_callable([$manager,'register_group']))return;
        if(self::$registered_managers===null)self::$registered_managers=new \WeakMap();
        if(isset(self::$registered_managers[$manager]))return;
        if(!class_exists('MAD4B_Brand_Pattern_Image_Tag',false))require_once __DIR__.'/brand-pattern-library/elementor-tag.php';
        if(!class_exists('MAD4B_Brand_Pattern_Image_Tag',false))return;
        $manager->register_group('mad4b-brand-patterns',['title'=>'MAD4B · Brand Shapes & Patterns']);
        $manager->register(new MAD4B_Brand_Pattern_Image_Tag());
        self::$registered_managers[$manager]=true;
    }
}
}
add_filter('jet-engine/options-pages/raw-fields',['MAD4B_Brand_Pattern_Library','raw_fields'],50,2);
add_action('elementor/dynamic_tags/register',['MAD4B_Brand_Pattern_Library','register_elementor'],50);






/** Publish the precise changed artwork keys to the existing cache lifecycle. */
if (!function_exists('mad4b_brand_pattern_library_invalidate')) {
function mad4b_brand_pattern_library_invalidate($old,$new,$option): void {
    $index=static function($value): array {
        $out=[];
        foreach((array)(is_array($value)?($value['company_pattern_library']??[]):[]) as $row) {
            if(!is_array($row))continue;
            $key=(string)($row['key']??'');
            if(!preg_match('/^[a-z0-9][a-z0-9-]{1,70}$/D',$key))continue;
            $out[$key]=$row;
        }
        return $out;
    };
    $before=$index($old);$after=$index($new);$changed=[];
    foreach(array_unique(array_merge(array_keys($before),array_keys($after))) as $key) {
        if(($before[$key]??null)!==($after[$key]??null))$changed[]=$key;
    }
    if(!$changed)return;
    sort($changed,SORT_STRING);
    $deps=array_map(static fn($key)=>'brand_pattern:'.$key,$changed);
    $receipt=is_callable(['MAD4B_Page_Dependency_Cache','invalidate'])
        ? MAD4B_Page_Dependency_Cache::invalidate($deps,'brand_pattern_changed')
        : ['status'=>'dependency_provider_unavailable','fallback'=>true];
    // Page graph receipt alone does not establish generated CSS or full coverage.
    do_action('mad4b/experience/brand_pattern_invalidation',[
        'keys'=>$changed,'dependency_receipt'=>$receipt,'generated_css_verified'=>false
    ]);
}
add_action('update_option_look-and-feel','mad4b_brand_pattern_library_invalidate',10,3);
}
