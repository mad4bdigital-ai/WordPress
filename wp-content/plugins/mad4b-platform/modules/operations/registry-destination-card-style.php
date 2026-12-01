<?php
defined('ABSPATH') || exit;
if((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED))return;
/** Decode historical option values as style names, never as post references. */
function registry_destination_card_style_key($value):string {
 return match(is_scalar($value)?(string)$value:''){
  'image-description','15672'=>'image-description',
  'hero-image','15666'=>'hero-image',
  default=>'hero-image',
 };
}
function registry_destination_card_style(){
 $v=get_option('look-and-feel',[]);
 $v=is_array($v)?$v:[];
 return ['primary'=>registry_destination_card_style_key($v['destination_activity_card_primary']??'hero-image'),'alternate'=>'none'];
}
add_filter('elementor/frontend/builder_content_data',static function($nodes,$template_id){
 if(!is_array($nodes))return $nodes;
 $language=registry_destination_card_document_language((int)$template_id);
 if($language==='')return $nodes;
 $values=registry_destination_card_listing_map($language,registry_destination_card_style());
 if(!$values['primary'])return $nodes;
 $visit=function(&$nodes)use(&$visit,$values){
  foreach($nodes as &$node){
   if(($node['widgetType']??'')==='jet-listing-grid'&&($node['settings']['_element_id']??'')==='registry_destination_activity_grid'){
    $s=&$node['settings'];
    $s['lisitng_id']=(string)$values['primary'];
    // All cards in a view use one Listing. Alternate controls List mode only.
    $s['inject_alternative_items']='';
    $s['injection_items']=[];
    unset($s);
   }
   if(!empty($node['elements']))$visit($node['elements']);
  }
  unset($node);
 };
 $visit($nodes);
 return $nodes;
},35,2);

/** Exact local document identity. No fixed post IDs or fabricated translations. */
function registry_destination_card_document_language(int $id):string {
 $p=get_post($id);
 if(!$p||$p->post_type!=='elementor_library'||$p->post_status!=='publish'
  ||!preg_match('/^destination-explore-activities-masonry-([a-z][a-z0-9_-]*)$/D',$p->post_name,$m))return '';
 $lang=(string)apply_filters('wpml_element_language_code',null,['element_id'=>$id,'element_type'=>'post_elementor_library']);
 if(defined('ICL_SITEPRESS_VERSION')&&$lang!==$m[1])return '';
 return $lang!==''&&$lang!==$m[1]?'':$m[1];
}
/** Resolve an exact semantic Listing slug in the document language. */
function registry_destination_card_listing_map(string $language,array $style):array {
 $empty=['primary'=>0,'alternate'=>0,'list'=>0];
 if(!preg_match('/^[a-z][a-z0-9_-]*$/D',$language))return $empty;
 $stem=registry_destination_card_style_key($style['primary']??'hero-image')==='image-description'
  ?'destination-activity-image-description-list-card-':'destination-activity-hero-image-card-';
 $slug=$stem.$language;
 $ids=get_posts(['post_type'=>'jet-engine','post_status'=>'publish','name'=>$slug,
  'numberposts'=>2,'fields'=>'ids','suppress_filters'=>true]);
 if(count($ids)!==1)return $empty;
 $primary=(int)$ids[0];
 $listing=get_post($primary);
 $source=get_post_meta($primary,'_listing_data',true);
 if(!$listing||$listing->post_name!==$slug||$listing->post_type!=='jet-engine'||$listing->post_status!=='publish'
  ||!is_array($source)||($source['source']??'')!=='posts'||($source['post_type']??'')!=='tours-and-activities')return $empty;
 $lang=(string)apply_filters('wpml_element_language_code',null,['element_id'=>$primary,'element_type'=>'post_jet-engine']);
 if((defined('ICL_SITEPRESS_VERSION')||$lang!=='')&&$lang!==$language)return $empty;
 return ['primary'=>$primary,'alternate'=>0,'list'=>$primary];
}
/**
 * Keep native Elementor Document settings in sync with the JetEngine Look and
 * Feel Options Page. The layout-switcher addon reads stored Elementor data
 * directly, so a frontend dynamic-only override is insufficient.
 */
function registry_destination_card_sync_native_documents(array $style):array {
	if((!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED))return [];
	$changed=[];
	$documents=get_posts(['post_type'=>'elementor_library','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids','suppress_filters'=>true]);
	foreach($documents as $template_id){
		$lang=registry_destination_card_document_language((int)$template_id);
		if($lang==='')continue;
		$source=(string)get_post_meta($template_id,'_elementor_data',true);
		$nodes=json_decode($source,true);
		if(!is_array($nodes)||!$nodes)continue;
		$values=registry_destination_card_listing_map($lang,$style);
		if(!$values['primary'])continue;
		$found=['grid'=>0,'switcher'=>0];
		$walk=function(&$items)use(&$walk,&$found,$values){
			foreach($items as &$node){
				$type=$node['widgetType']??'';
				if($type==='jet-listing-grid'&&($node['settings']['_element_id']??'')==='registry_destination_activity_grid'){
					$s=&$node['settings'];
					$s['lisitng_id']=(string)$values['primary'];
					// Never mix the List card into a Grid view.
					$s['inject_alternative_items']='';
					$s['injection_items']=[];
					unset($s);
					$found['grid']++;
				}
				if($type==='jet-engine-layout-switcher'){
					foreach($node['settings']['layouts'] as &$layout){
						if(in_array(($layout['slug']??''),['grid','list'],true))
							$layout['lisitng_id']=(string)$values['primary'];
					}
					unset($layout);
					$found['switcher']++;
				}
				if(!empty($node['elements']))$walk($node['elements']);
			}
			unset($node);
		};
		$walk($nodes);
		if($found!==['grid'=>1,'switcher'=>1])continue;
		$next=wp_json_encode($nodes);
		if(!is_string($next)||$next===$source)continue;
		update_post_meta($template_id,'_elementor_data',wp_slash($next));
		if(class_exists('\Elementor\Core\Files\CSS\Post')){
			(new \Elementor\Core\Files\CSS\Post($template_id))->update();
		}
		$changed[]=['id'=>$template_id,'primary'=>$values['primary'],'list'=>$values['list']];
	}
	return $changed;
}
add_action('updated_option',static function($name,$previous,$current){
	if($name!=='look-and-feel')return;
	$old=is_array($previous)?$previous:[];
	$new=is_array($current)?$current:[];
	if(registry_destination_card_style_key($old['destination_activity_card_primary']??'hero-image')===registry_destination_card_style_key($new['destination_activity_card_primary']??'hero-image'))return;
	registry_destination_card_sync_native_documents(registry_destination_card_style());
},100,3);
