<?php
/**
 * Plugin Name: MAD4B Transport — Native JetEngine Fact Visibility
 * Description: A condition for existing JetEngine Dynamic Visibility, no new widget or renderer.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Transport_Facts_Visibility_V1', false)) {
final class MAD4B_Transport_Facts_Visibility_V1 {
 const CONDITION = 'mad4b-transport-visible-facts';
 const WPML_DOMAIN = 'MAD4B Transportation Facts';
 // A request-local signal, never a persisted WordPress cache setting.
 private static bool $localized_transport_document=false;
 public static function owned_native_labels(array $elements):array {
  $found=[];
  $walk=static function(array $nodes)use(&$walk,&$found):void{
   foreach($nodes as $node){
    $classes=preg_split('/\\s+/',trim((string)($node['settings']['css_classes']??'')))?:[];
    if(in_array('mad4b-transport-mode-fact',$classes,true)){
     $children=$node['elements']??[];
     $h=$children[0]??[];$w=$children[1]??[];
     $field=(string)($w['settings']['dynamic_field_post_meta']??'');
     $title=(string)($h['settings']['title']??'');
     if(($h['widgetType']??'')==='heading'
      &&($w['widgetType']??'')==='jet-listing-dynamic-field'
      &&preg_match('/^trans_[a-z0-9_]{1,90}$/D',$field)
      &&$title!==''&&!isset($found[$field]))$found[$field]=$title;
    }
    if(is_array($node['elements']??null))$walk($node['elements']);
   }
  };
  $walk($elements);return $found;
 }
 public static function translate_native_labels($elements,$doc_id){
  if((int)$doc_id!==39694||!is_array($elements))return $elements;
  // This shared template has post-specific JetEngine fields and conditions.
  // Its persisted HTML must not be reused across different transports or
  // languages. Only this original Elementor document renders uncached.
  if(self::owned_native_labels($elements))self::$localized_transport_document=true;
  if(!has_filter('wpml_translate_single_string'))return $elements;
  $language=(string)apply_filters('wpml_current_language',null);
  $default=(string)apply_filters('wpml_default_language',null);
  if($language===''||$language===$default)return $elements;
  $count=0;
  $walk=static function(array &$nodes)use(&$walk,$language,&$count):void{
   foreach($nodes as &$node){
    $classes=preg_split('/\\s+/',trim((string)($node['settings']['css_classes']??'')))?:[];
    if(in_array('mad4b-transport-mode-fact',$classes,true)
      &&isset($node['elements'][0],$node['elements'][1])){
     $heading=&$node['elements'][0];$dynamic=$node['elements'][1];
     $field=(string)($dynamic['settings']['dynamic_field_post_meta']??'');
     $title=(string)($heading['settings']['title']??'');
     if(($heading['widgetType']??'')==='heading'
      &&($dynamic['widgetType']??'')==='jet-listing-dynamic-field'
      &&preg_match('/^trans_[a-z0-9_]{1,90}$/D',$field)
      &&$title!==''){
       $localized=apply_filters('wpml_translate_single_string',$title,
        MAD4B_Transport_Facts_Visibility_V1::WPML_DOMAIN,
        'field.'.$field,$language);
       if(is_string($localized)&&trim($localized)!=='')$heading['settings']['title']=$localized;
       $count++;
     }
     unset($heading);
    }
    if(is_array($node['elements']??null))$walk($node['elements']);
   }unset($node);
  };
  $walk($elements);
  return $elements;
 }
 public static function scoped_elementor_cache_option($value){
  // Native Elementor shared document fragments are not keyed by the
  // transported Post or WPML language. Disable only during this original
  // dynamic Transportation Hero render. Keep all global cache settings.
  return self::$localized_transport_document?'disable':$value;
 }
 public static function release_scoped_elementor_cache($document):void {
  if(!self::$localized_transport_document||!is_object($document)
    ||!method_exists($document,'get_post'))return;
  $post=$document->get_post();
  if($post&&((int)$post->ID)===39694)
   self::$localized_transport_document=false;
 }

 // Syntax: "568,1248:trans_model,trans_year|578,1412:trans_train_number".
 // WPML ids and field names are supplied by authored Elementor conditions.
 public static function has_relevant_facts(int $post_id, string $spec):bool {
  if($post_id<1||get_post_type($post_id)!=='transportations'||!taxonomy_exists('transportation-types'))return false;
  if(strlen($spec)>2000)return false;
  foreach(explode('|',$spec) as $group) {
   $parts=explode(':',trim($group),2);
   if(count($parts)!==2)continue;
   $ids=array_values(array_filter(array_map('absint',explode(',',$parts[0]))));
   if(!$ids||!has_term($ids,'transportation-types',$post_id))continue;
   $fields=array_unique(array_filter(array_map('trim',explode(',',$parts[1]))));
   if(count($fields)>40)return false;
   foreach($fields as $field) {
    if(!preg_match('/^trans_[a-z0-9_]{1,90}$/D',$field))continue;
    if(!metadata_exists('post',$post_id,$field))continue;
    $value=get_post_meta($post_id,$field,true);
    // "0" is meaningful False/NO for original switcher widgets, not absent.
    if(is_scalar($value)&&trim((string)$value)!=='')return true;
    if(is_array($value)&&count(array_filter($value,static fn($v)=>is_scalar($v)&&trim((string)$v)!==''))>0)return true;
   }
  }
  return false;
 }
}}
add_filter('elementor/frontend/builder_content_data',
 [MAD4B_Transport_Facts_Visibility_V1::class,'translate_native_labels'],12000,2);
add_filter('pre_option_elementor_element_cache_ttl',
 [MAD4B_Transport_Facts_Visibility_V1::class,'scoped_elementor_cache_option'],95,1);
add_action('elementor/frontend/get_builder_content',
 [MAD4B_Transport_Facts_Visibility_V1::class,'release_scoped_elementor_cache'],9999,1);
add_action('jet-engine/modules/dynamic-visibility/conditions/register',static function($manager){
 if(!is_object($manager)||!method_exists($manager,'register_condition')||
 !class_exists('Jet_Engine\\Modules\\Dynamic_Visibility\\Conditions\\Base'))return;
 if(!class_exists('MAD4B_Transport_Facts_Visibility_Condition_V1',false)){
  class MAD4B_Transport_Facts_Visibility_Condition_V1 extends \Jet_Engine\Modules\Dynamic_Visibility\Conditions\Base {
   public function get_id(){return MAD4B_Transport_Facts_Visibility_V1::CONDITION;}
   public function get_name(){return 'MAD4B: Transport Has Relevant Facts';}
   public function get_group(){return 'posts';}
   public function is_for_fields(){return false;}
   public function need_value_detect(){return true;}
   public function check($args=[]){
    $id=function_exists('jet_engine')?absint(jet_engine()->listings->data->get_current_object_id()):0;
    if(!$id&&get_post_type(get_the_ID())==='transportations')$id=(int)get_the_ID();
    $found=MAD4B_Transport_Facts_Visibility_V1::has_relevant_facts($id,(string)($args['value']??''));
    return ($args['type']??'show')==='hide'?!$found:$found;
   }
  }
 }
 $manager->register_condition(new MAD4B_Transport_Facts_Visibility_Condition_V1());
},20);
