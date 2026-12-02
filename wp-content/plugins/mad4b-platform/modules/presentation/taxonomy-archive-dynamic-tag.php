<?php
/** Source-owned native taxonomy archive tag; no template or query hooks. */
defined('ABSPATH')||exit;
function shared_archive_presentation_current():?array {
 if(!class_exists('Shared_Product_Taxonomy_Archive_Presentation_v1'))return null;
 $term=Shared_Product_Taxonomy_Archive_Presentation_v1::current();
 return $term?Shared_Product_Taxonomy_Archive_Presentation_v1::resolve($term):null;
}
add_action('elementor/dynamic_tags/register',static function($registry):void{
 if(!class_exists('Elementor\\Core\\DynamicTags\\Tag'))return;
 if(!class_exists('Shared_Taxonomy_Archive_Dynamic_Tag',false)){
  class Shared_Taxonomy_Archive_Dynamic_Tag extends \Elementor\Core\DynamicTags\Tag{
   public function get_name(){return 'shared-taxonomy-archive-context';}
   public function get_title(){return 'Unified Taxonomy Archive Context';}
   public function get_group(){return 'site';}
   public function get_categories(){return ['text'];}
   protected function register_controls(){
    $this->add_control('field',[
      'label'=>'Source field','type'=>\Elementor\Controls_Manager::SELECT,
      'options'=>[
        'name'=>'Current Term Name','parent'=>'Immediate Parent Name',
        'description'=>'Current Term Description','service_state'=>'Service Discovery State',
      ],'default'=>'name'
    ]);
   }
   public function render(){
    $ctx=shared_archive_presentation_current();
    if(!$ctx||empty($ctx['ok']))return;
    $field=(string)$this->get_settings('field');
    $value='';
    if($field==='name')$value=$ctx['name'];
    elseif($field==='parent')$value=$ctx['parent']?->name??'';
    elseif($field==='description'){
      $t=Shared_Product_Taxonomy_Archive_Presentation_v1::current();
      $value=$t?wp_strip_all_tags($t->description):'';
    }elseif($field==='service_state')
      $value=!$ctx['discovery_allowed']?'Unavailable':($ctx['verified_count']>0?'Available to explore':'No public options');
    echo esc_html($value);
   }
  }
 }
 $registry->register(new Shared_Taxonomy_Archive_Dynamic_Tag);
},55);
