<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;
/** Neutral editable recipes. Not a price, supplier cost or booking approval. */
function commercial_group_factory(){
 return [
  'group-4-8'=>['label'=>'Small Group · 4–8','min'=>4,'max'=>8],
  'group-9-16'=>['label'=>'Small Group · 9–16','min'=>9,'max'=>16],
  'group-17-30'=>['label'=>'Medium Group · 17–30','min'=>17,'max'=>30],
  'group-31-50'=>['label'=>'Large Group · 31–50','min'=>31,'max'=>50],
  'group-51-99'=>['label'=>'Large Group · 51–99','min'=>51,'max'=>99],
  'group-100-plus'=>['label'=>'Group / MICE · 100–999','min'=>100,'max'=>999]
 ];
}
function commercial_guide_factory(){
 return [
  'standard'=>['label'=>'Standard guide language','money_effect'=>'none'],
  'specialist'=>['label'=>'Specialist language service','money_effect'=>'none'],
  'rare'=>['label'=>'Rare language / subject specialist','money_effect'=>'none']
 ];
}
function commercial_source_factory(){
 return [
  'accommodation'=>['per_room_night','per_person_night','per_person','per_cabin_night','per_stay'],
  'transportation'=>['per_person','per_vehicle','per_trip','per_day','per_cabin']
 ];
}
/** Draft-only money recipes. Price execution still uses approved existing rules. */
function commercial_rule_recipes(){
 return [
  'group'=>['pricing_template_id'=>'base-percent','value'=>100,
    'scope'=>'tour-rate-and-group-tier','enabled'=>false,'approved'=>false,
    'price_source'=>'validated_tour_rate','inventory_required'=>false],
  'guide'=>['pricing_template_id'=>'base-percent','value'=>100,
    'scope'=>'tour-and-guide-language-tier','enabled'=>false,'approved'=>false,
    'price_source'=>'validated_tour_rate','inventory_required'=>false],
  'accommodation'=>['source'=>'published_property_rate','unit_source'=>'jetengine_glossary',
    'amount'=>null,'currency'=>null,'inventory_required'=>false,'enabled'=>false],
  'transportation'=>['source'=>'approved_transport_unit_rate','unit_source'=>'jetengine_glossary',
    'amount'=>null,'currency'=>null,'inventory_required'=>false,'enabled'=>false]
 ];
}
function commercial_group_term($code){
 foreach(get_terms(['taxonomy'=>'group-size-tiers','hide_empty'=>false])?:[] as $term)
  if($term instanceof \WP_Term&&get_term_meta($term->term_id,'_booking_experience_group_preset_code',true)===$code)
   return $term;
 return null;
}
/** Explicit installer. No auto-seeding on plugin activation or on public requests. */
function commercial_presets_seed(){
 if(!(PHP_SAPI==='cli'&&wp_get_environment_type()==='local') && !current_user_can('manage_woocommerce'))
  return new \WP_Error('commercial_seed_forbidden');
 if(!taxonomy_exists('group-size-tiers')||!taxonomy_exists('guide-languages'))
  return new \WP_Error('commercial_source_taxonomies_missing');
 $result=['created'=>[],'reused'=>[],'languages_defaulted'=>[]];
 foreach(commercial_group_factory() as $slug=>$preset){
  $term=commercial_group_term($slug);
  if(!$term){
   $existing=get_term_by('slug',$slug,'group-size-tiers');
   if($existing)return new \WP_Error('commercial_preset_slug_collision',$slug);
   $insert=wp_insert_term($preset['label'],'group-size-tiers',[
    'slug'=>$slug,'description'=>'Editable group-size eligibility preset. No automatic price, discount, inventory or sale authority.']);
   if(is_wp_error($insert))return $insert;
   $term=get_term($insert['term_id'],'group-size-tiers');
   update_term_meta($term->term_id,'_booking_experience_group_preset_code',$slug);
   update_term_meta($term->term_id,'_booking_experience_group_factory_snapshot_v1',$preset);
   update_term_meta($term->term_id,'tier_min',$preset['min']);
   update_term_meta($term->term_id,'tier_max',$preset['max']);
   update_term_meta($term->term_id,'tier_enabled','1');
   $result['created'][$slug]=$term->term_id;
  }else{
   // Preserve existing customizations. Repair missing technical metadata only.
   if(!metadata_exists('term',$term->term_id,'_booking_experience_group_factory_snapshot_v1'))
    update_term_meta($term->term_id,'_booking_experience_group_factory_snapshot_v1',$preset);
   $result['reused'][$slug]=$term->term_id;
  }
 }
 $languages=get_terms(['taxonomy'=>'guide-languages','hide_empty'=>false]);
 if(is_wp_error($languages))return $languages;
 foreach($languages as $term){
  if(get_term_meta($term->term_id,'_booking_experience_qa_pricing_fixture',true)!=='')continue;
  if(!get_term_meta($term->term_id,'_booking_experience_pricing_tier',true)){
   update_term_meta($term->term_id,'_booking_experience_pricing_tier','standard');
   $result['languages_defaulted'][$term->slug]=$term->term_id;
  }
 }
 // Editable catalog: defining tiers and source models does not authorize prices.
 if(get_option('booking_experience_commercial_tier_catalog_v1',null)===null)
  add_option('booking_experience_commercial_tier_catalog_v1',[
   'version'=>1,'group_codes'=>array_keys(commercial_group_factory()),
   'guide_levels'=>commercial_guide_factory(),'source_units'=>commercial_source_factory(),
   'price_policy'=>'requires_explicit_rate_and_approval','inventory_for_price'=>false,
   'draft_rule_recipes'=>commercial_rule_recipes()], '',false);
 // Schema extension is additive and never overwrites existing user edits.
 $catalog=get_option('booking_experience_commercial_tier_catalog_v1',[]);
 if(is_array($catalog) && !isset($catalog['draft_rule_recipes'])){
  $catalog['draft_rule_recipes']=commercial_rule_recipes();
  update_option('booking_experience_commercial_tier_catalog_v1',$catalog,false);
 }
 return $result;
}
/** Below the first selected Group tier is a Private *candidate*, never a Group price. */
function commercial_group_classification($tour_id,$persons){
 $tour_id=absint($tour_id);
 $persons=filter_var($persons,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($persons===false||get_post_type($tour_id)!=='tours-and-activities')return new \WP_Error('group_classification_invalid_input');
 $terms=wp_get_post_terms($tour_id,'group-size-tiers');if(is_wp_error($terms))return $terms;
 $active=[];
 foreach($terms as $term){
  if(!get_term_meta($term->term_id,'tier_enabled',true))continue;
  $min=(int)get_term_meta($term->term_id,'tier_min',true);
  $max=(int)get_term_meta($term->term_id,'tier_max',true);
  if($min<1||$max<$min)return new \WP_Error('group_tier_invalid_range');
  $active[]=['id'=>$term->term_id,'min'=>$min,'max'=>$max];
 }
 if(!$active)return ['status'=>'not_configured','mode'=>null,'tier_id'=>null,'checkout_ready'=>false];
 $matches=array_values(array_filter($active,static fn($r)=>$persons>=$r['min']&&$persons<=$r['max']));
 if(count($matches)>1)return new \WP_Error('group_tier_overlap');
 if($matches)return ['status'=>'within_group_tier','mode'=>'group','tier_id'=>$matches[0]['id'],
  'checkout_ready'=>false,'pricing_rule_required'=>true];
 $first=min(array_column($active,'min'));
 if($persons<$first){
  $modes=\shared_product_booking_modes_from_taxonomy($tour_id);
  if(is_wp_error($modes))return $modes;
  return ['status'=>'below_group_minimum','mode'=>in_array('private',$modes['modes'],true)?'private':null,
   'tier_id'=>null,'private_pricing_required'=>true,'checkout_ready'=>false];
 }
 return ['status'=>'no_matching_tier','mode'=>null,'tier_id'=>null,'checkout_ready'=>false];
}
