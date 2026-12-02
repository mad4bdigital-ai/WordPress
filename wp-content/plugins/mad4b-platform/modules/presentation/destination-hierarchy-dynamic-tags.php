<?php
/** Native destination hierarchy tags, with the existing destination eligibility owner. */
defined('ABSPATH')||exit;
function shared_destination_tag_current():?WP_Term {
 if(class_exists('Shared_Product_Destination_Term_Presentation_v1',false))return Shared_Product_Destination_Term_Presentation_v1::current();
 if(!is_tax('destinations'))return null;
 $term=get_queried_object();
 return $term instanceof WP_Term && $term->taxonomy==='destinations' && shared_destination_tag_activation($term)?$term:null;
}
function shared_destination_tag_activation(WP_Term $term):bool {
 if(class_exists('Shared_Product_Destination_Term_Presentation_v1',false))return Shared_Product_Destination_Term_Presentation_v1::activation($term);
 return $term->taxonomy==='destinations' && (string)get_term_meta($term->term_id,'is_public',true)==='1'
    && function_exists('native_destination_activation_visible') && native_destination_activation_visible((int)$term->term_id);
}
function shared_destination_tag_ancestor(WP_Term $term,string $type):?WP_Term {
 if(class_exists('Shared_Product_Destination_Term_Presentation_v1',false))return Shared_Product_Destination_Term_Presentation_v1::ancestor($term,$type);
 if(!in_array($type,['country','state_governorate','city','zone_area'],true))return null;
 foreach(get_ancestors((int)$term->term_id,'destinations','taxonomy') as $id){
  $parent=get_term((int)$id,'destinations');
  if(!$parent instanceof WP_Term || $parent->taxonomy!=='destinations')return null;
  if((string)get_term_meta($parent->term_id,'destination_type',true)===$type)return shared_destination_tag_activation($parent)?$parent:null;
 }
 return null;
}
add_action('elementor/dynamic_tags/register',static function($registry):void{
 if(!class_exists('Elementor\\Core\\DynamicTags\\Tag'))return;
 if(!class_exists('Shared_Destination_Ancestor_Dynamic_Tag',false)){
  class Shared_Destination_Ancestor_Dynamic_Tag extends \Elementor\Core\DynamicTags\Tag {
   public function get_name(){return 'shared-destination-ancestor';}
   public function get_title(){return 'Destination Ancestor (Unified Context)';}
   public function get_group(){return 'site';}
   public function get_categories(){return ['text'];}
   protected function register_controls(){
    $this->add_control('term_level',[
      'label'=>'Ancestor level',
      'type'=>\Elementor\Controls_Manager::SELECT,
      'options'=>['country'=>'Country','state_governorate'=>'Governorate','city'=>'City','zone_area'=>'Zone/Area'],
      'default'=>'country'
    ]);
    $this->add_control('link_to_term',[
      'label'=>'Link to ancestor archive',
      'type'=>\Elementor\Controls_Manager::SWITCHER,
      'label_on'=>'Yes','label_off'=>'No','return_value'=>'yes','default'=>'yes'
    ]);
   }
   public function render(){
    $term=shared_destination_tag_current();
    if(!$term)return;
    $level=(string)$this->get_settings('term_level');
    $a=shared_destination_tag_ancestor($term,$level);
    if(!$a||!shared_destination_tag_activation($a))return;
    if($this->get_settings('link_to_term')==='yes'){
      $url=get_term_link($a,'destinations');
      if(!is_wp_error($url)){echo '<a href="'.esc_url($url).'">'.esc_html($a->name).'</a>';return;}
    }
    echo esc_html($a->name);
   }
  }
 }
 $registry->register(new Shared_Destination_Ancestor_Dynamic_Tag);
},51);
add_action('elementor/dynamic_tags/register',static function($registry):void{
 if(!class_exists('Elementor\\Core\\DynamicTags\\Tag'))return;
 if(!class_exists('Shared_Destination_Hierarchy_Heading_Tag',false)){
  class Shared_Destination_Hierarchy_Heading_Tag extends \Elementor\Core\DynamicTags\Tag {
   public function get_name(){return 'shared-destination-hierarchy-heading';}
   public function get_title(){return 'Destination Relationship Heading';}
   public function get_group(){return 'site';}
   public function get_categories(){return ['text'];}
   protected function register_controls(){
    $this->add_control('heading_kind',[
      'label'=>'Relationship heading',
      'type'=>\Elementor\Controls_Manager::SELECT,
      'options'=>[
       'tree'=>'Explore the destination hierarchy',
       'regional_attractions'=>'Nearby attractions in current governorate'
      ],
      'default'=>'tree'
    ]);
   }
   public function render(){
    $term=shared_destination_tag_current();
    if(!$term){return;}
    $mode=$this->get_settings('heading_kind');
    if($mode==='regional_attractions'){
      $gov=shared_destination_tag_ancestor($term,'state_governorate');
      if(!$gov && get_term_meta($term->term_id,'destination_type',true)==='state_governorate')$gov=$term;
      if(!$gov){return;}
      $original='Explore Attractions Around %s';
      $label=__($original,'default');
      if(class_exists('MAD4B_Destination_Locale_Fallback',false)){
       $label=MAD4B_Destination_Locale_Fallback::dynamic_heading_translate($label,$original,'default');
      }
      echo esc_html(sprintf($label,$gov->name));
      return;
    }
    $original='Explore %s & Nearby Destinations';
    $label=__($original,'default');
    if(class_exists('MAD4B_Destination_Locale_Fallback',false)){
     $label=MAD4B_Destination_Locale_Fallback::dynamic_heading_translate($label,$original,'default');
    }
    echo esc_html(sprintf($label,$term->name));
   }
  }
 }
 $registry->register(new Shared_Destination_Hierarchy_Heading_Tag);
},52);
