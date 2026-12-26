<?php
/**
 * Plugin Name: MAD4B Brand Pattern Library — JetEngine + Elementor
 * Description: Shared Brand Core artwork selector for Elementor container image backgrounds.
 * Version: 0.1.0
 */
defined('ABSPATH') || exit;

final class MAD4B_Brand_Pattern_Library {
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
            'description'=>'Original approved artwork from Brand Core. Use the Wayfa Brand Pattern dynamic tag in an Elementor Container Background Image and select an artwork key. Editing an image here updates containers that reference that key. Existing default pattern remains independent.',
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
        $all=self::rows();
        if(!isset($all[$key]))return [];
        $row=$all[$key];
        return ['id'=>$row['id'],'url'=>$row['url']];
    }

    public static function register_elementor($manager): void {
        if(!class_exists('Elementor\Core\DynamicTags\Data_Tag')
            || !class_exists('Elementor\Modules\DynamicTags\Module')
            || !class_exists('Elementor\Controls_Manager')) return;
        $manager->register_group('mad4b-brand-patterns',['title'=>'MAD4B · Brand Shapes & Patterns']);
        $manager->register(new MAD4B_Brand_Pattern_Image_Tag());
    }
}
add_filter('jet-engine/options-pages/raw-fields',['MAD4B_Brand_Pattern_Library','raw_fields'],50,2);
add_action('elementor/dynamic_tags/register',['MAD4B_Brand_Pattern_Library','register_elementor'],50);


add_action('elementor/init',static function () {
    if(!class_exists('Elementor\Core\DynamicTags\Data_Tag'))return;
    if(class_exists('MAD4B_Brand_Pattern_Image_Tag',false))return;
    class MAD4B_Brand_Pattern_Image_Tag extends \Elementor\Core\DynamicTags\Data_Tag {
        public function get_name(){return 'mad4b-brand-pattern-image';}
        public function get_title(){return 'MAD4B · Brand Pattern / Shape';}
        public function get_group(){return 'mad4b-brand-patterns';}
        public function get_categories(){return [\Elementor\Modules\DynamicTags\Module::IMAGE_CATEGORY];}
        protected function register_controls(){
            $opts=[''=>'Choose artwork'];
            foreach(MAD4B_Brand_Pattern_Library::rows() as $key=>$row){
                $opts[$key]=($row['kind']==='shape'?'Shape':'Pattern').' · '.$row['title'];
            }
            $this->add_control('pattern_key',[
                'label'=>'Brand Core artwork',
                'type'=>\Elementor\Controls_Manager::SELECT,
                'options'=>$opts
            ]);
        }
        public function get_value(array $options=[]){
            return MAD4B_Brand_Pattern_Library::image((string)$this->get_settings('pattern_key'));
        }
    }
},20);


/**
 * Refresh Elementor and LiteSpeed only when the shared artwork mapping changes.
 * Backgrounds embedded in multiple templates otherwise remain stale in combined CSS.
 */
function mad4b_brand_pattern_library_invalidate($old, $new, $option): void {
    $before=is_array($old)?($old['company_pattern_library']??[]):[];
    $after=is_array($new)?($new['company_pattern_library']??[]):[];
    if($before===$after)return;
    if(class_exists('Elementor\Plugin')) {
        $instance=\Elementor\Plugin::instance();
        if(isset($instance->files_manager))$instance->files_manager->clear_cache();
    }
    if(has_action('mad4b/public_html/safe_purge_all')) {
        do_action('mad4b/public_html/safe_purge_all', '356_mad4b_brand_pattern_library');
    }
}
add_action('update_option_look-and-feel','mad4b_brand_pattern_library_invalidate',10,3);
