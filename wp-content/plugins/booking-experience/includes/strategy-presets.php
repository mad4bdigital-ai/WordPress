<?php
namespace BookingExperience;
if (!defined('ABSPATH')) return;

/** Optional, portable preset layer. Existing price rules remain independent. */
/** Draft-only recipes for the existing JetEngine financial policy fields.
 * They are not separate storage and never silently activate taxes, fees or discounts.
 */
function pricing_financial_review_recipes(){
 $base=[
  'tax_price_basis'=>'exclusive',
  'discount_tax_order'=>'before_tax',
  'payment_fee_taxable'=>'no',
  'payment_fee_bearer'=>'merchant',
  'discount_scope'=>'none',
  'refund_allocation'=>'proportional',
  'refund_payment_fee'=>'proportional'
 ];
 return [
  'standard_review'=>['label'=>'Standard invoice review (draft)','choices'=>$base],
  'customer_fee_review'=>['label'=>'Customer payment fee review (draft)',
   'choices'=>array_replace($base,['payment_fee_bearer'=>'customer',
    'payment_fee_taxable'=>'yes'])],
  'base_discount_review'=>['label'=>'Base-only discount review (draft)',
   'choices'=>array_replace($base,['discount_scope'=>'base_only'])],
  'line_refund_review'=>['label'=>'Line-item refund review (draft)',
   'choices'=>array_replace($base,['refund_allocation'=>'line_based',
    'refund_payment_fee'=>'nonrefundable'])]
 ];
}
function pricing_preset_catalog(){
 return [
  'unchanged'=>'No change / inherit existing pricing',
  'percent'=>'Percent of resolved amount',
  'delta'=>'Add / subtract fixed amount',
  'fixed'=>'Explicit base amount',
  'floor'=>'Minimum base amount',
  'cap'=>'Maximum base amount'
 ];
}
function pricing_preset_dimensions(){
 return [
  'general'=>'General price',
  'market'=>'Approved market profile',
  'country'=>'Approved market country',
  'nationality'=>'Passport nationality',
  'season'=>'Season taxonomy',
  'package'=>'Package-level taxonomy',
  'group_tier'=>'Group-size tier taxonomy',
  'guide_language'=>'Guide language (existing taxonomy)',
  'guide_language_tier'=>'Guide language tier (existing term metadata)',
  'property_type'=>'Accommodation property type',
  'vehicle_class'=>'Transportation vehicle class',
  'transport_service'=>'Transportation service type',
  'transport_type'=>'Transportation type',
  'stay_price_basis'=>'Accommodation price unit',
  'booking_mode'=>'Booking mode',
  'audience'=>'Audience',
  'occupancy'=>'Occupancy',
  'tour_mode'=>'Tour mode / activity'
 ];
}
function pricing_preset_settings(){
 $v=get_option('booking_experience_pricing_preset_settings_v1',[]);
 return [
  'enabled'=>is_array($v)&&($v['enabled']??false)===true,
  'composition'=>is_array($v)&&($v['composition']??'single')==='stack'?'stack':'single'
 ];
}
function pricing_preset_rows(){
 $v=get_option('booking_experience_pricing_preset_rows_v1',[]);
 return is_array($v)?$v:[];
}
function pricing_preset_valid_scope_target($scope,$target){
 $types=function_exists(__NAMESPACE__.'\\booking_experience_managed_types')
  ?booking_experience_managed_types():['product'];
 $types=array_values(array_unique(array_merge(['product','tour-rates','tours-and-activities'],(array)$types)));
 if($scope==='global')return $target==='';
 if($scope==='post_type')return in_array($target,$types,true)&&post_type_exists($target);
 if($scope!=='product'||!ctype_digit($target)||(int)$target<1)return false;
 return in_array(get_post_type((int)$target),$types,true) &&
   get_post_status((int)$target)==='publish';
}
function pricing_preset_valid_selector($dimension,$selector){
 if($dimension==='general')return $selector==='';
 if($dimension==='market'){
  return $selector!==''&&class_exists('MAD4B_SCP_Market_Profiles')&&
   (bool)\MAD4B_SCP_Market_Profiles::approved($selector);
 }
 if($dimension==='country'){
  if(!preg_match('/^[A-Z]{2}$/D',$selector))return false;
  if(!class_exists('MAD4B_SCP_Market_Profiles'))return false;
  foreach(\MAD4B_SCP_Market_Profiles::approved_list() as $market)if($market['country']===$selector)return true;
  return false;
 }
 if($dimension==='nationality')
  return $selector!==''&&class_exists('ETG_Traveller_Nationality_Switcher')&&
   \ETG_Traveller_Nationality_Switcher::valid($selector)===$selector;
 $taxonomy=[
  'season'=>'season','package'=>'package_levels','group_tier'=>'group-size-tiers',
  'guide_language'=>'guide-languages','property_type'=>'property-types',
  'vehicle_class'=>'vehicle_classes','transport_service'=>'transport-service-type',
  'transport_type'=>'transportation-types'
 ][$dimension]??null;
 if($taxonomy!==null){
  return ctype_digit($selector)&&(int)$selector>0 && 
   (get_term((int)$selector,$taxonomy) instanceof \WP_Term);
 }
 if($dimension==='guide_language_tier'){
  if(!preg_match('/^[a-z0-9_-]{1,40}$/D',$selector)||!taxonomy_exists('guide-languages'))return false;
  if(function_exists(__NAMESPACE__.'\\commercial_guide_factory')&&isset(commercial_guide_factory()[$selector]))return true;
  $terms=get_terms(['taxonomy'=>'guide-languages','hide_empty'=>false]);
  if(is_wp_error($terms))return false;
  foreach($terms as $term)if(pricing_preset_language_tier($term->term_id)===$selector)return true;
  return false;
 }
 if($dimension==='stay_price_basis'){
  if(!function_exists('abk_price_unit_choices'))return false;
  $choices=abk_price_unit_choices();
  return is_array($choices)&&isset($choices['values'][$selector]);
 }
 if($dimension==='booking_mode')return in_array($selector,['group','private'],true);
 if($dimension==='audience')return in_array($selector,['general','egyptians'],true);
 if($dimension==='occupancy')return in_array($selector,['single','double','triple'],true);
 if($dimension==='tour_mode')return in_array($selector,['tour','activity','cruise_tour','extra_trip'],true);
 return false;
}
/** Reapproval after Guide language tier or group capacity changes. */
function pricing_preset_selector_fingerprint($dimension,$selector){
 if($dimension==='guide_language_tier'){
  $members=[];
  $terms=get_terms(['taxonomy'=>'guide-languages','hide_empty'=>false]);
  if(is_wp_error($terms))return '';
  foreach($terms as $term)if(pricing_preset_language_tier($term->term_id)===$selector)
   $members[]=(int)$term->term_id;
  sort($members,SORT_NUMERIC);
  return $members?hash('sha256',wp_json_encode(['guide_language_tier',$selector,$members])):'';
 }
 if($dimension==='group_tier'){
  $term=get_term(absint($selector),'group-size-tiers');
  if(!$term instanceof \WP_Term)return '';
  return hash('sha256',wp_json_encode(['group_tier',(int)$term->term_id,
   (string)get_term_meta($term->term_id,'tier_min',true),
   (string)get_term_meta($term->term_id,'tier_max',true),
   (string)get_term_meta($term->term_id,'tier_enabled',true)]));
 }
 return '';
}
function pricing_preset_validate_row($row){
 if(!is_array($row))return new \WP_Error('preset_invalid_row');
 $allowed=['id','enabled','approved','scope','target','dimension','selector','strategy','value','currency','additive_approved','note','template_id','template_revision','selector_revision'];
 if(array_diff(array_keys($row),$allowed))return new \WP_Error('preset_unexpected_fields');
 $id=(string)($row['id']??'');
 if(!preg_match('/^[a-zA-Z0-9_-]{4,80}$/D',$id))return new \WP_Error('preset_invalid_id');
 $scope=(string)($row['scope']??'');
 $target=(string)($row['target']??'');
 if(!pricing_preset_valid_scope_target($scope,$target))return new \WP_Error('preset_invalid_scope');
 $dimension=(string)($row['dimension']??'');
 if(!isset(pricing_preset_dimensions()[$dimension]))return new \WP_Error('preset_unknown_dimension');
 $selector=(string)($row['selector']??'');
 if(!pricing_preset_valid_selector($dimension,$selector))return new \WP_Error('preset_invalid_selector');
 $strategy=(string)($row['strategy']??'');
 if(!isset(pricing_preset_catalog()[$strategy]))return new \WP_Error('preset_unknown_strategy');
 $enabled=($row['enabled']??false)===true;
 $approved=($row['approved']??false)===true;
 $value=$row['value']??'';
 if($strategy==='unchanged')$value='';
 elseif($value==='' && !$enabled)$value='';
 elseif(!is_scalar($value)||!is_numeric($value)||!is_finite((float)$value)||
       abs((float)$value)>10000000)return new \WP_Error('preset_invalid_value');
 else if($value!==''){
  $value=round((float)$value,4);
  if(($strategy==='percent'&&($value<=0||$value>300))||
     (in_array($strategy,['fixed','floor','cap'],true)&&$value<=0))
      return new \WP_Error('preset_value_outside_bounds');
 }
 $currency=strtoupper((string)($row['currency']??''));
 if(in_array($strategy,['unchanged','percent'],true)){
  if($currency!=='')return new \WP_Error('preset_currency_not_applicable');
 }elseif($value!==''&&!preg_match('/^[A-Z]{3}$/D',$currency)&&!($strategy==='delta'&&(float)$value===0.0&&$currency===''))return new \WP_Error('preset_currency_required');
 $template_id=(string)($row['template_id']??'');
 $templates=pricing_preset_templates();
 if($template_id===''||!isset($templates[$template_id]))return new \WP_Error('preset_unknown_template');
 $template=$templates[$template_id];
 $version=$row['template_revision']??null;
 if(!is_int($version)||$version<1)return new \WP_Error('preset_invalid_template_revision');
 // Existing assignments can remain saved when their template changes; they will
 // not execute until explicitly reapproved against the new revision.
 if($enabled && $approved && $version===(int)$template['revision'] &&
    $strategy!==$template['strategy'])return new \WP_Error('preset_strategy_template_mismatch');
 $selector_revision=(string)($row['selector_revision']??'');
 if(in_array($dimension,['group_tier','guide_language_tier'],true) && $enabled && $approved &&
   !preg_match('/^[a-f0-9]{64}$/D',$selector_revision))
   return new \WP_Error('preset_taxonomy_revision_approval_required');
 $additive=($row['additive_approved']??false)===true;
 $note=sanitize_text_field((string)($row['note']??''));
 if($enabled&&$note==='')return new \WP_Error('preset_business_justification_required');
 return [
  'id'=>$id,'enabled'=>$enabled,'approved'=>$approved,
  'template_id'=>$template_id,'template_revision'=>$version,'scope'=>$scope,'target'=>$target,
  'dimension'=>$dimension,'selector'=>$selector,'strategy'=>$strategy,
  'value'=>$value,'currency'=>$currency,'selector_revision'=>$selector_revision,'additive_approved'=>$additive,
  'note'=>$note
 ];
}
function pricing_preset_validate_rows($rows){
 if(!is_array($rows)||count($rows)>150)return new \WP_Error('preset_invalid_rows');
 $out=[];$keys=[];$ids=[];
 foreach($rows as $row){
  $v=pricing_preset_validate_row($row);
  if(is_wp_error($v))return $v;
  $key=implode('|',[$v['scope'],$v['target'],$v['dimension'],$v['selector']]);
  if(isset($keys[$key])||isset($ids[$v['id']]))return new \WP_Error('preset_duplicate_scope_or_id');
  $keys[$key]=true;$ids[$v['id']]=true;$out[]=$v;
 }
 return $out;
}
/**
 * A resolved factor must come from actual server-validated state, not query
 * params. Taxonomy selectors never create or copy taxonomies.
 */
/** Tier is attached to the existing Guide Language term, never a duplicate taxonomy. */
function pricing_preset_language_tier($term_id){
 $term=get_term(absint($term_id),'guide-languages');
 if(!$term instanceof \WP_Term)return '';
 $v=get_term_meta($term->term_id,'_booking_experience_pricing_tier',true);
 return is_string($v)&&preg_match('/^[a-z0-9_-]{1,40}$/D',$v)?$v:'';
}

/**
 * Assign a taxonomy factor only from actual WordPress object-term membership.
 * Ambiguous multi-term objects require an explicit choice from the booking engine.
 */
function pricing_preset_object_term($post,$taxonomy,$requested=null){
 if(!taxonomy_exists($taxonomy)||!$post||!get_post($post))return '';
 $terms=wp_get_post_terms((int)$post,$taxonomy,['fields'=>'ids']);
 if(is_wp_error($terms)||!is_array($terms)||!$terms)return '';
 $ids=array_map('intval',$terms);
 if($requested!==null&&$requested!==''){
  $id=filter_var($requested,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  return $id!==false&&in_array((int)$id,$ids,true)?(string)$id:'';
 }
 return count($ids)===1?(string)$ids[0]:'';
}
function pricing_preset_context($post_id,$booking=null){
 $ctx=['general'=>'','market'=>'','country'=>'','nationality'=>'','season'=>'','package'=>'',
  'group_tier'=>'','guide_language'=>'','guide_language_tier'=>'','property_type'=>'',
  'vehicle_class'=>'','transport_service'=>'','transport_type'=>'',
  'stay_price_basis'=>'','booking_mode'=>'','audience'=>'','occupancy'=>'','tour_mode'=>''];
 if(function_exists('shared_product_market_current_context')){
  $m=shared_product_market_current_context();
  if(is_array($m)&&($m['status']??'')==='explicit_site_approved_market'){
   $ctx['market']=(string)($m['profile_id']??'');
   $ctx['country']=(string)($m['country']??'');
   $ctx['nationality']=(string)($m['nationality']??'');
  }
 }
 $ctx['guide_language']=pricing_preset_object_term($post_id,'guide-languages');
 $ctx['property_type']=pricing_preset_object_term($post_id,'property-types');
 $ctx['vehicle_class']=pricing_preset_object_term($post_id,'vehicle_classes');
 $ctx['transport_service']=pricing_preset_object_term($post_id,'transport-service-type');
 $ctx['transport_type']=pricing_preset_object_term($post_id,'transportation-types');
 if($ctx['guide_language']!=='')$ctx['guide_language_tier']=pricing_preset_language_tier($ctx['guide_language']);
 if(!is_array($booking))return $ctx;
 $ctx['season']=(string)($booking['travel_season']['term_id']??'');
 $ctx['package']=(string)($booking['selections']['package_term_id']??'');
 $ctx['group_tier']=(string)($booking['tier_id']??'');
 $ctx['booking_mode']=(string)($booking['booking_mode']??'');
 $ctx['audience']=(string)($booking['audience']??'');
 $ctx['occupancy']=(string)($booking['occupancy']??'');
 $tour=(int)($booking['tour_id']??$post_id);
 $ctx['tour_mode']=sanitize_key((string)get_post_meta($tour,'tour_mode',true));
 if(isset($booking['guide_language_term_id'])||isset($booking['selections']['guide_language_term_id'])){
  // Only guide languages actually assigned to this Tour can be selected.
  $ctx['guide_language']=pricing_preset_object_term($tour,'guide-languages',
    $booking['guide_language_term_id']??$booking['selections']['guide_language_term_id']);
  $ctx['guide_language_tier']=$ctx['guide_language']!==''
    ?pricing_preset_language_tier($ctx['guide_language']):'';
 }
 // Native Accommodation Booking Core already verified the real unit/rate quote.
 if(($booking['domain']??'')==='accommodation' &&
    in_array($booking['price_basis']??'',['per_room_night','per_cabin_night','per_person','per_person_night','per_stay'],true))
    $ctx['stay_price_basis']=$booking['price_basis'];
 $passports=$booking['traveller_nationalities']??[];
 $people=(int)($booking['quantities']['persons']??1);
 if(is_array($passports)&&count($passports)===$people && count(array_unique($passports))===1){
  $ctx['nationality']=(string)reset($passports);
 }elseif($people>1)$ctx['nationality']='';
 // A selected package must belong to Tour or selected Rate.
 if($ctx['package']!==''){
  $id=(int)$ctx['package'];$assigned=wp_get_post_terms($tour,'package_levels',['fields'=>'ids']);
  $related=(int)get_post_meta((int)($booking['rate_id']??0),'related_package_term_id',true);
  if(is_wp_error($assigned)||(!in_array($id,array_map('intval',(array)$assigned),true)&&$related!==$id))
   $ctx['package']='';
 }
 return $ctx;
}

/** Immutable factory recipes; no commercial discount values are pre-authorized. */
function pricing_preset_factory(){
 return [
  'base-unchanged'=>['label'=>'Existing published pricing','strategy'=>'unchanged','value'=>'','currency'=>''],
  'base-percent'=>['label'=>'Percentage of existing price','strategy'=>'percent','value'=>100,'currency'=>''],
  'base-adjustment'=>['label'=>'Absolute price adjustment','strategy'=>'delta','value'=>0,'currency'=>''],
  'base-fixed'=>['label'=>'Fixed base price (requires amount)','strategy'=>'fixed','value'=>'','currency'=>''],
  'base-floor'=>['label'=>'Minimum base price (requires amount)','strategy'=>'floor','value'=>'','currency'=>''],
  'base-cap'=>['label'=>'Maximum base price (requires amount)','strategy'=>'cap','value'=>'','currency'=>''],
 ];
}
function pricing_preset_template_store(){
 $data=get_option('booking_experience_preset_template_library_v1',[]);
 return is_array($data)?$data:[];
}
function pricing_preset_templates(){
 $factory=pricing_preset_factory();$stored=pricing_preset_template_store();$result=[];
 foreach($factory as $id=>$defaults){
  $row=$stored[$id]??[];
  $result[$id]=array_merge($defaults,['id'=>$id,'revision'=>1,'kind'=>'builtin'],is_array($row)?$row:[]);
  $result[$id]['id']=$id;$result[$id]['kind']='builtin';
 }
 foreach($stored as $id=>$row){
  if(isset($factory[$id])||!is_array($row))continue;
  $result[$id]=$row;
 }
 return $result;
}
function pricing_preset_validate_template($row,$current_id=null){
 if(!is_array($row))return new \WP_Error('preset_template_invalid');
 $allowed=['id','label','strategy','value','currency','revision','kind','origin_id'];
 if(array_diff(array_keys($row),$allowed))return new \WP_Error('preset_template_fields_invalid');
 $id=(string)($row['id']??'');
 if(!preg_match('/^[a-z0-9][a-z0-9_-]{3,79}$/D',$id))return new \WP_Error('preset_template_id_invalid');
 $label=sanitize_text_field((string)($row['label']??''));
 if($label==='')return new \WP_Error('preset_template_label_required');
 $strategy=(string)($row['strategy']??'');
 if(!isset(pricing_preset_catalog()[$strategy]))return new \WP_Error('preset_template_strategy_invalid');
 $value=$row['value']??'';
 if($strategy==='unchanged')$value='';
 elseif($value===''){
  if(in_array($strategy,['percent','delta'],true))return new \WP_Error('preset_template_value_required');
 }else{
  if(!is_scalar($value)||!is_numeric($value)||!is_finite((float)$value)||abs((float)$value)>10000000)
   return new \WP_Error('preset_template_value_invalid');
  $value=round((float)$value,4);
  if(($strategy==='percent'&&($value<=0||$value>300))||
      (in_array($strategy,['fixed','floor','cap'],true)&&$value<=0))
   return new \WP_Error('preset_template_value_out_of_bounds');
 }
 $currency=strtoupper(trim((string)($row['currency']??'')));
 if(in_array($strategy,['unchanged','percent'],true)){
  if($currency!=='')return new \WP_Error('preset_template_currency_unexpected');
 }elseif($value!==''&&!preg_match('/^[A-Z]{3}$/D',$currency)&&!($strategy==='delta'&&(float)$value===0.0&&$currency===''))
  return new \WP_Error('preset_template_currency_required');
 elseif($value===''&&$currency!==''&&!preg_match('/^[A-Z]{3}$/D',$currency))
  return new \WP_Error('preset_template_currency_invalid');
 $revision=$row['revision']??1;
 if(!is_int($revision)||$revision<1||$revision>10000000)return new \WP_Error('preset_template_revision_invalid');
 $kind=(string)($row['kind']??'custom');
 if(!in_array($kind,['builtin','custom'],true))return new \WP_Error('preset_template_kind_invalid');
 $origin=(string)($row['origin_id']??'');
 return ['id'=>$id,'label'=>$label,'strategy'=>$strategy,'value'=>$value,'currency'=>$currency,
  'revision'=>$revision,'kind'=>$kind,'origin_id'=>$origin];
}
/** Saving a built-in changes only its override; Reset restores the original template and increments revision. */
function pricing_preset_template_save($id,$fields,$mode='update',$expected_revision=null){
 $existing=pricing_preset_templates();$factory=pricing_preset_factory();
 if(!in_array($mode,['update','clone','reset'],true))return new \WP_Error('preset_template_mode_invalid');
 if(!isset($existing[$id]))return new \WP_Error('preset_template_missing');
 $original=$existing[$id];
 if($mode!=='clone'){
  if(!is_int($expected_revision)||$expected_revision!==(int)$original['revision'])
   return new \WP_Error('preset_template_concurrency_conflict');
 }
 if($mode==='reset'){
  $defaults=$factory[$id]??null;
  if($defaults===null){
   $previous=get_option('booking_experience_preset_clone_defaults_v1',[]);
   $defaults=is_array($previous)?($previous[$id]??null):null;
  }
  if(!is_array($defaults))return new \WP_Error('preset_factory_snapshot_missing');
  $next=pricing_preset_validate_template(array_merge($original,$defaults,
    ['id'=>$id,'revision'=>$original['revision']+1]));
 }elseif($mode==='update'){
  if(!is_array($fields)||array_diff(array_keys($fields),['label','strategy','value','currency']))
   return new \WP_Error('preset_template_edit_fields');
  $next=pricing_preset_validate_template(array_merge($original,$fields,['revision'=>$original['revision']+1]));
 }else{
  $slug=sanitize_title((string)($fields['id']??''));
  if(!preg_match('/^custom-[a-z0-9_-]{4,72}$/D',$slug)||isset($existing[$slug]))
   return new \WP_Error('preset_template_clone_id_invalid_or_exists');
  $labels=['label','strategy','value','currency'];
  $edits=array_intersect_key(is_array($fields)?$fields:[],array_flip($labels));
  $next=pricing_preset_validate_template(array_merge($original,$edits,[
   'id'=>$slug,'kind'=>'custom','origin_id'=>$id,'revision'=>1]));
 }
 if(is_wp_error($next))return $next;
 $stored=pricing_preset_template_store();
 $stored[$next['id']]=$next;
 update_option('booking_experience_preset_template_library_v1',$stored,false);
 if($mode==='clone'){
  $snapshots=get_option('booking_experience_preset_clone_defaults_v1',[]);
  if(!is_array($snapshots))$snapshots=[];
  $snapshots[$next['id']]=$next;
  update_option('booking_experience_preset_clone_defaults_v1',$snapshots,false);
 }
 return $next;
}
/** Template versions make price-impacting changes require explicit reassignment. */
function pricing_preset_rule_matches_template($row){
 if(in_array($row['dimension']??'',['group_tier','guide_language_tier'],true)){
  $now=pricing_preset_selector_fingerprint($row['dimension'],$row['selector']);
  if($now===''||!is_string($row['selector_revision']??null)||
    !hash_equals($row['selector_revision'],$now))return false;
 }
 $template=pricing_preset_templates()[$row['template_id']??'']??null;
 return is_array($template) &&
   (int)($row['template_revision']??0)===(int)($template['revision']??-1) &&
   ($row['strategy']??null)===$template['strategy'];
}

function pricing_preset_rank($row,$post,$rate){
 if($row['scope']==='product'){
  if($rate!==null && (int)$row['target']===(int)$rate)return 400;
  if((int)$row['target']===(int)$post)return 300;
  return 0;
 }
 if($row['scope']==='post_type'){
  if($rate!==null && $row['target']===get_post_type((int)$rate))return 240;
  if($row['target']===get_post_type((int)$post))return 200;
  return 0;
 }
 return $row['scope']==='global'?100:0;
}
function pricing_preset_calculate($base,$row,$currency){
 if(!is_numeric($base)||!is_finite((float)$base)||(float)$base<=0)
  return new \WP_Error('preset_base_unavailable');
 $value=$row['value'];
 $strategy=$row['strategy'];
 if($strategy!=='unchanged'&&$value==='')return new \WP_Error('preset_value_unconfigured');
 if(in_array($strategy,['delta','fixed','floor','cap'],true) && $row['currency']!==$currency
   && !($strategy==='delta'&&(float)$value===0.0&&$row['currency']===''))
  return new \WP_Error('preset_explicit_currency_mismatch');
 $amount=(float)$base;
 if($strategy==='percent')$amount=$amount*(float)$value/100;
 elseif($strategy==='delta')$amount+=(float)$value;
 elseif($strategy==='fixed')$amount=(float)$value;
 elseif($strategy==='floor')$amount=max($amount,(float)$value);
 elseif($strategy==='cap')$amount=min($amount,(float)$value);
 if(!is_finite($amount)||$amount<=0)return new \WP_Error('preset_result_nonpositive');
 return round($amount,2);
}

/** Optional, deterministic server-side post-pricing adapter. */
function pricing_preset_apply($post_id,$rate_id,$base,$currency,$booking=null){
 if(!is_numeric($base)||!is_finite((float)$base)||(float)$base<=0)
  return new \WP_Error('preset_base_invalid');
 $initial=round((float)$base,2);
 $result=['status'=>'presets_disabled','applied'=>false,'amount'=>$initial,'receipts'=>[],'skipped'=>[]];
 $settings=pricing_preset_settings();
 if(!$settings['enabled'])return $result;
 $rows=pricing_preset_rows();
 if(!$rows)return array_replace($result,['status'=>'no_preset_assignments']);
 $ctx=pricing_preset_context($post_id,$booking);
 $matches=[];$stale=[];$staleRanks=[];
 foreach($rows as $raw){
  $r=pricing_preset_validate_row($raw);
  if(is_wp_error($r)||!$r['enabled']||!$r['approved'])continue;
  $rank=pricing_preset_rank($r,(int)$post_id,$rate_id===null?null:(int)$rate_id);
  if(!$rank)continue;
  $dimension=$r['dimension'];
  if($dimension!=='general' && ($ctx[$dimension]??'')!==$r['selector'])continue;
  if(!pricing_preset_rule_matches_template($r)){$stale[]=$r['id'];$staleRanks[]=$rank+($dimension==='general'?0:10);continue;}
  $existing=['season'=>'season','package'=>'package_level','group_tier'=>'group_tier',
   'booking_mode'=>'private_pricing','market'=>'market_pricing'];
  $has_legacy=is_array($booking)&&isset($existing[$dimension])&&
    !empty($booking['legacy_receipts'][$existing[$dimension]]);
  if($has_legacy && !$r['additive_approved']){
   $stale[]=$r['id'].':existing_legacy_modifier';$staleRanks[]=$rank+($dimension==='general'?0:10);continue;
  }
  $matches[]=['rule'=>$r,'rank'=>$rank+($dimension==='general'?0:10)];
 }
 if($matches && $staleRanks && max($staleRanks)>=max(array_column($matches,'rank')))
  return array_replace($result,['status'=>'specific_preset_paused_pending_reapproval','skipped'=>$stale]);
 if(!$matches)return array_replace($result,[
  'status'=>$stale?'matching_presets_need_reapproval_or_composition':'no_matching_preset',
  'skipped'=>$stale
 ]);
 usort($matches,static function($a,$b){
  if($a['rank']!==$b['rank'])return $b['rank']<=>$a['rank'];
  return strcmp($a['rule']['id'],$b['rule']['id']);
 });
 if($settings['composition']==='single'){
  $winner=$matches[0];
  if(count($matches)>1 && $matches[1]['rank']===$winner['rank'])
   return new \WP_Error('preset_equal_priority_ambiguous');
  $matches=[$winner];
 }else{
  foreach($matches as $m)if(!$m['rule']['additive_approved'])
   return new \WP_Error('preset_stack_requires_explicit_consent');
  $keys=[];
  foreach($matches as $m){
   $key=$m['rank'].'/'.$m['rule']['dimension'];
   if(isset($keys[$key]))return new \WP_Error('preset_stack_overlap');
   $keys[$key]=true;
  }
  $matches=array_reverse($matches);
 }
 $amount=$initial;$receipts=[];
 foreach($matches as $m){
  $row=$m['rule'];$after=pricing_preset_calculate($amount,$row,$currency);
  if(is_wp_error($after))return $after;
  $receipts[]=[
   'preset_id'=>$row['id'],'template_id'=>$row['template_id'],
   'template_revision'=>$row['template_revision'],'scope'=>$row['scope'],
   'target'=>$row['target'],'dimension'=>$row['dimension'],'selector'=>$row['selector'],
   'strategy'=>$row['strategy'],'value'=>$row['value'],'currency'=>$currency,
   'base_amount'=>$amount,'adjusted_amount'=>$after,
   'approval'=>'explicit_admin_assignment','status'=>'preview_only'
  ];
  $amount=$after;
 }
 return ['status'=>'optional_presets_applied','applied'=>true,'amount'=>$amount,
  'receipts'=>$receipts,'skipped'=>$stale,'composition'=>$settings['composition']];
}
