<?php
/** Existing CPT rate generator: no new price store, no implicit publication. */
require_once __DIR__.'/rate-authoring-policy.php';
if(!defined('ABSPATH')||!mad4b_rate_authoring_enabled())return;

require_once __DIR__.'/accommodation-assignment.php';
require_once __DIR__.'/package-stage-rate-guard-v1.php';

final class Shared_Product_Rate_Generation {
 const SCHEMA='shared-rate-generation.v1';
 const META='_shared_generated_rate_key';

 public static function units($kind) {
  if($kind==='accommodation'){ $result=shared_product_unit_glossary('property-rates','prop_price_unit'); return is_wp_error($result)?[]:$result['values']; }
  $a=$kind==='tour'?['tour-rates','unit_type']:($kind==='transport'?['transport-rates','pricing_type']:null);
  if(!$a)return [];
  $result=shared_product_unit_glossary($a[0],$a[1]);
  return is_wp_error($result)?[]:$result['values'];
 }
 /** Universal package-tier differentiation gate (read-only; preserves legacy fingerprints). */
 public static function check_package_tier_parity(int $tour_id,int $package_term_id,float $double_price,int $program_term_id=0,int $season_term_id=0,int $exclude_rate_id=0):array {
  $out=['contract'=>'mad4b.rate-gen-differentiation-gate.v1','applies'=>false,'warnings'=>[],'suppressed'=>false,'tie_rate_ids'=>[]];
  if($tour_id<1||$package_term_id<1||$double_price<=0)return $out;
  $term=get_term($package_term_id,'package_levels');
  if(!$term||is_wp_error($term))return $out;
  $policy=get_option('mad4b_package_tier_parity_policy_v1',[]);
  if(!is_array($policy))$policy=[];
  $rank_map=is_array($policy['rank_order']??null)?$policy['rank_order']:['silver'=>10,'gold'=>20,'platinum'=>30,'diamond'=>40];
  $suppress_on_tie=!empty($policy['suppress_higher_on_tie']);
  $tier_of=static function(int $tid)use($rank_map):array{
   $t=get_term($tid,'package_levels');
   $slug=($t&&!is_wp_error($t))?strtolower((string)$t->slug):'';
   $key=$slug;$rank=999;
   foreach($rank_map as $rk=>$rv){if(strpos($slug,(string)$rk)!==false){$key=(string)$rk;$rank=(int)$rv;break;}}
   $rules=get_term_meta($tid,'mad4b_package_service_rules_v1',true);
   $inc=[];if(is_array($rules)){foreach($rules as $sk=>$sv){if(strtolower((string)$sv)==='included')$inc[]=(string)$sk;}}
   sort($inc);
   return ['term_id'=>$tid,'tier'=>$key,'rank'=>$rank,'included'=>$inc,'sig'=>implode(',',$inc)];
  };
  $mine=$tier_of($package_term_id);
  $out['applies']=true;
  $peers=get_posts(['post_type'=>'tour-rates','post_status'=>['publish','draft'],'numberposts'=>100,'fields'=>'ids','suppress_filters'=>true,'meta_query'=>[['key'=>'related_tour_id','value'=>(string)$tour_id,'compare'=>'=']]]);
  foreach((array)$peers as $pid){
   $pid=(int)$pid;if($pid<1||$pid===$exclude_rate_id)continue;
   $p_pkg=absint(get_post_meta($pid,'related_package_term_id',true));
   if($p_pkg<1||$p_pkg===$package_term_id)continue;
   if($program_term_id>0){
    $p_prog=absint(get_post_meta($pid,'related_program_term_id',true));
    if($p_prog>0&&$p_prog!==$program_term_id)continue;
   }
   if($season_term_id>0){
    $p_seasons=wp_get_object_terms($pid,'season',['fields'=>'ids']);
    if(!is_wp_error($p_seasons)&&!empty($p_seasons)&&!in_array($season_term_id,array_map('intval',$p_seasons),true))continue;
   }
   $p_dbl=(float)get_post_meta($pid,'double_price',true);
   if($p_dbl<=0||abs($p_dbl-$double_price)>=0.01)continue;
   $other=$tier_of($p_pkg);
   $is_higher=($mine['rank']>$other['rank']);
   if($mine['sig']===$other['sig']){
    $out['tie_rate_ids'][]=$pid;
    $out['warnings'][]=['code'=>'package_tier_price_tie_no_service_diff','severity'=>'high','peer_rate_id'=>$pid,'peer_tier'=>$other['tier'],'this_tier'=>$mine['tier'],'double_price'=>round($double_price,2),'suppressed'=>($suppress_on_tie&&$is_higher)];
    if($suppress_on_tie&&$is_higher)$out['suppressed']=true;
   }else{
    $out['tie_rate_ids'][]=$pid;
    $added=array_values(array_diff($is_higher?$mine['included']:$other['included'],$is_higher?$other['included']:$mine['included']));
    $out['warnings'][]=['code'=>'package_tier_price_tie_with_service_diff','severity'=>'medium','peer_rate_id'=>$pid,'peer_tier'=>$other['tier'],'this_tier'=>$mine['tier'],'double_price'=>round($double_price,2),'added_services'=>$added];
   }
  }
  $out['tie_rate_ids']=array_values(array_unique($out['tie_rate_ids']));
  return $out;
 }
 private static function money($value) {
  if(!is_scalar($value)||is_bool($value)||!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,4})?$/D',(string)$value)||
     (float)$value<=0)return new WP_Error('rate_generator_amount_invalid');
  return number_format((float)$value,4,'.','');
 }
 private static function day($value) {
  if(!is_string($value)||!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$value))return false;
  $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('UTC'));
  return $d&&$d->format('Y-m-d')===$value;
 }
 /** Resolve only a persisted signed price; no caller-supplied amount or scope marker. */
 public static function scopedPriceInput(array $request):array|WP_Error {
  if(!class_exists('MAD4B_Lifecycle_Access')||!MAD4B_Lifecycle_Access::can('commerce_manage_pricing')||!current_user_can('manage_woocommerce'))return new WP_Error('rate_generator_scoped_price_forbidden');
  $fields=['kind','parent_id','package_term_id','valid_from','valid_to','package_scoped_price'];
  if(array_diff(array_keys($request),$fields)||count($request)!==count($fields)||$request['kind']!=='tour'||!is_int($request['parent_id'])||!is_int($request['package_term_id'])||$request['package_term_id']<1||!self::day($request['valid_from'])||$request['valid_to']!==$request['valid_from'])return new WP_Error('rate_generator_scoped_price_request_invalid');
  $tour=$request['parent_id'];$tier=$request['package_term_id'];$date=$request['valid_from'];$selection=$request['package_scoped_price'];
  if(!is_array($selection)||count($selection)!==4||array_diff(array_keys($selection),['nationality','currency','market_profile_id','approval_sha256'])||!is_string($selection['nationality'])||!is_string($selection['currency'])||!is_string($selection['market_profile_id'])||!is_string($selection['approval_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$selection['approval_sha256'])||!current_user_can('edit_post',$tour))return new WP_Error('rate_generator_scoped_price_selection_invalid');
  $g=MAD4B_Generic_Cost_Composition_V1::class;
  if(!is_callable([$g,'verifiedPackageScopedPriceReadback']))return new WP_Error('rate_generator_scoped_price_provider_missing');
  $r=$g::verifiedPackageScopedPriceReadback($tour,$tier,$date,$selection['nationality'],$selection['currency'],$selection['market_profile_id']);
  if(is_wp_error($r))return $r;
  if(($r['contract']??null)!=='mad4b.package-scoped-approved-price.v1'||($r['saved']??null)!==true||($r['scoped_price_approved']??null)!==true||($r['tax_policy_verified']??null)!==true||($r['approval_sha256']??null)!==$selection['approval_sha256']||($r['origin']??null)!==home_url('/')||($r['market_rate_id']??null)!==null)return new WP_Error('rate_generator_scoped_price_evidence_mismatch');
  // New drafts must use the parent Tour market rule, not inherit a different Rate override.
  $stage=MAD4B_Package_Stage_Rate_Guard_V1::assertReady($tour,$tier,$date,$date);
  if(is_wp_error($stage))return $stage;
  if(($stage['applies']??null)!==true||($stage['ready']??null)!==true)return new WP_Error('rate_generator_scoped_price_stage_unqualified');
  $p=Commerce\Composition\CompanyCommercePolicy::class;
  $market=class_exists('MAD4B_SCP_Market_Profiles')?MAD4B_SCP_Market_Profiles::approved($selection['market_profile_id']):[];
  if(!is_callable([$p,'resolve'])||!$market||($market['revision']??null)!==$r['profile_revision']||($market['site_uuid']??null)!==$r['site_uuid'])return new WP_Error('rate_generator_scoped_price_policy_provider_missing');
  $policy=$p::resolve($tour,null,$market['country'],'web');
  if(is_wp_error($policy))return $policy;
  if(($policy['status']??null)!=='active'||($policy['site_uuid']??null)!==$r['site_uuid']||($policy['effective']['pricing_source']??null)!=='rate_engine'||($policy['effective']['tax_mode']??null)!=='woocommerce'||!is_string($policy['policy_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$policy['policy_digest']))return new WP_Error('rate_generator_scoped_price_commerce_policy_unqualified');
  $native=['kind'=>'tour','parent_id'=>$tour,'package_term_id'=>$tier,'valid_from'=>$date,'valid_to'=>$date,'amount'=>$r['amount'],'currency'=>$r['currency'],'price_unit'=>'per_person','accommodation_assignment_mode'=>'auto'];
  foreach(['single','double','triple'] as $key)$native[$key.'_factor']=$r['factors'][$key];
  $scope=['contract'=>'mad4b.package-market-rate-scope.v1','rate_id'=>0,'tour_id'=>$tour,'package_id'=>$tier,'departure'=>$date,'market_profile_id'=>$r['market_profile_id'],'profile_revision'=>$r['profile_revision'],'site_uuid'=>$r['site_uuid'],'nationality'=>$r['nationality'],'currency'=>$r['currency'],'net_person_minor'=>$r['net_person_minor'],'candidate_sha256'=>$r['market_candidate_sha256'],'expires_epoch'=>$r['expires_epoch']];
  return ['native_input'=>$native,'scope'=>$scope,'approval_sha256'=>$r['approval_sha256'],'scenarios'=>$r['scenarios'],'stage_source_digest'=>$stage['source_digest'],'commerce_policy_digest'=>$policy['policy_digest']];
 }
 public static function prepare($input) {
  if(!is_array($input))return new WP_Error('rate_generator_input_invalid');
  $scoped=null;
  if(array_key_exists('package_scoped_price',$input)){
   $scoped=self::scopedPriceInput($input);if(is_wp_error($scoped))return $scoped;
   $input=$scoped['native_input'];
  }
  $allowed=['kind','parent_id','unit_id','amount','currency','price_unit','valid_from','valid_to',
   'pricing_locale_mode','pricing_language','single_factor','double_factor','triple_factor','package_term_id','program_term_id','season_term_id','seed_origin','seed_source_rate_id','rate_scope',
   'min_nights','max_nights','max_adults','max_children','inventory_policy',
   'supplier_sku','supplier_cost','pricing_rule_kind','pricing_rule_value',
   'accommodation_assignment_mode','accommodation_stage_source_rate_id','property_generation_mode','transport_generation_mode'];
  if(array_diff(array_keys($input),$allowed))return new WP_Error('rate_generator_fields_unknown');
  $kind=$input['kind']??null;
  $types=['tour'=>'tour-rates','accommodation'=>'property-rates','transport'=>'transport-rates'];
  $parents=['tour'=>'tours-and-activities','accommodation'=>'properties','transport'=>'transportations'];
  if(!is_string($kind)||!isset($types[$kind]))return new WP_Error('rate_generator_kind_invalid');
  $id=filter_var($input['parent_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($id===false||$id===null||get_post_type($id)!==$parents[$kind]||get_post_status($id)!=='publish')
   return new WP_Error('rate_generator_parent_invalid');
  $propGenMode=(string)($input['property_generation_mode']??(!empty($input['unit_id'])?'unit_base':'property_base'));
  if($kind==='accommodation'&&!in_array($propGenMode,['property_base','unit_base'],true))return new WP_Error('rate_generator_property_mode_invalid');
  $transGenMode=(string)($input['transport_generation_mode']??'trans_type_base');
  if($kind==='transport'&&!in_array($transGenMode,['trans_type_base','trans_mode_base'],true))return new WP_Error('rate_generator_transport_mode_invalid');
  $hasPrice=isset($input['amount'])&&$input['amount']!=='';
  $hasCost=isset($input['supplier_cost'])&&$input['supplier_cost']!=='';
  $money=$hasPrice?self::money($input['amount']):null;
  if(is_wp_error($money))return $money;
  $currency=$input['currency']??null;
  // Retail-only authoring: inherit company base when omitted; never infer an
  // original SUPPLIER cost currency from a WooCommerce sales currency.
  if(($currency===null||$currency==='')&&!$hasCost &&
    class_exists('MAD4B_Component_Selling_Basis_V1',false))
      $currency=MAD4B_Component_Selling_Basis_V1::currency((int)$id);
  if(!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency)||
      !in_array($currency,array_keys(get_woocommerce_currencies()),true))
   return new WP_Error('rate_generator_currency_invalid');
  // Company admin policy restricts NEW Rate authoring only. Existing
  // saved Rate quotes, WCML conversion and checkout stay independent.
  if(class_exists('MAD4B_Pricing_Currency_Configuration_V1')
    &&!MAD4B_Pricing_Currency_Configuration_V1::authoring_allowed($currency))
   return new WP_Error('rate_generator_currency_policy_restricted');
  $from=$input['valid_from']??null;$to=$input['valid_to']??null;
  if(!self::day($from)||!self::day($to)||$to<$from)return new WP_Error('rate_generator_dates_invalid');
  $supplierProposal=null;$supplierContext=null;
  if($hasCost){
   $supplierCost=self::money($input['supplier_cost']);if(is_wp_error($supplierCost))return $supplierCost;
   $sku=$input['supplier_sku']??'';
   if(!is_string($sku)||!preg_match('/^[A-Za-z0-9._:-]{1,96}$/D',$sku))
    return new WP_Error('rate_generator_supplier_sku_invalid');
   $ruleKind=$input['pricing_rule_kind']??null;
   if(!in_array($ruleKind,['markup_percent','target_margin_percent','fixed_profit'],true))
    return new WP_Error('rate_generator_pricing_rule_kind_invalid');
   $ruleValue=self::money($input['pricing_rule_value']??null);
   if(is_wp_error($ruleValue))return new WP_Error('rate_generator_pricing_rule_value_invalid');
   if(!function_exists('BookingExperience'.chr(92).'supplier_price_proposal'))
    return new WP_Error('rate_generator_supplier_engine_unavailable');
   $domain=match($kind){'tour'=>'tour','accommodation'=>'accommodation','transport'=>'transportation'};
   $supplierProposal=BookingExperience\supplier_price_proposal([
    'supplier_sku'=>$sku,'product_type'=>$domain,'product_id'=>(int)$id,
    'currency'=>$currency,'travel_date'=>$from,'cost'=>$supplierCost
   ],[['id'=>'rate-generation-base','kind'=>$ruleKind,'value'=>(float)$ruleValue]]);
   if(is_wp_error($supplierProposal))return $supplierProposal;
   if(($supplierProposal['status']??'')!=='pending_approval'||
      ($supplierProposal['published']??true)!==false)
    return new WP_Error('rate_generator_supplier_proposal_not_governed');
   $proposed=self::money($supplierProposal['proposed_sell_price']??null);
   if(is_wp_error($proposed))return $proposed;
   if($money!==null&&abs((float)$money-(float)$proposed)>0.009)
    return new WP_Error('rate_generator_manual_supplier_price_conflict');
   $money=$proposed;
   $supplierContext=['supplier_sku'=>$sku,'supplier_cost'=>$supplierCost,
    'pricing_rule_kind'=>$ruleKind,'pricing_rule_value'=>$ruleValue,
    'source_quote_status'=>'pending_approval'];
  }elseif(isset($input['supplier_sku'])||isset($input['pricing_rule_kind'])||
         isset($input['pricing_rule_value']))
   return new WP_Error('rate_generator_supplier_fields_incomplete');
  if($money===null)return new WP_Error('rate_generator_amount_or_supplier_cost_required');
  $unit=$input['price_unit']??null;
  if(($unit===null||$unit==='') &&
    class_exists('MAD4B_Component_Selling_Basis_V1',false))
     $unit=MAD4B_Component_Selling_Basis_V1::unit((int)$id);
  $supported=self::units($kind);
  if(!is_string($unit)||!isset($supported[$unit]))return new WP_Error('rate_generator_unit_invalid');
  $rateType=$types[$kind];
  $meta=[];$params=['kind'=>$kind,'parent_id'=>(int)$id,'price_unit'=>$unit,
    'amount'=>$money,'currency'=>$currency,'valid_from'=>$from,'valid_to'=>$to];
  if($kind==='tour'){
   // Backward compatible: omitting the option or explicitly selecting
   // 'inherit' follows the original generator and preserves its fingerprint.
   // A localized override is opt-in; it never overwrites inherited Rates.
   $localeMode=$input['pricing_locale_mode']??'inherit';
   if(!is_string($localeMode)||!in_array($localeMode,['inherit','independent'],true))
     return new WP_Error('rate_generator_locale_mode_invalid');
   if($localeMode==='independent'){
    $detail=apply_filters('wpml_post_language_details',null,(int)$id);
    $language=is_array($detail)?($detail['language_code']??''):null;
    if(!is_string($language)||!preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/D',$language))
      return new WP_Error('rate_generator_parent_language_unverified');
    $requested=$input['pricing_language']??$language;
    if(!is_string($requested)||$requested!==$language)
      return new WP_Error('rate_generator_locale_parent_mismatch');
    $params['pricing_locale_mode']='independent';
    $params['pricing_language']=$language;
   }elseif(isset($input['pricing_language'])&&$input['pricing_language']!==''){
    return new WP_Error('rate_generator_locale_override_required');
   }
   $factors=[];
   foreach(['single','double','triple'] as $tier){
    $raw=$input[$tier.'_factor']??'1';
    if(!is_scalar($raw)||is_bool($raw)||!preg_match('/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,4})?$/D',(string)$raw)
        ||(float)$raw<=0||(float)$raw>100)return new WP_Error('rate_generator_factor_invalid');
    $factors[$tier]=number_format((float)$raw,4,'.','');
   }
   $package=absint($input['package_term_id']??0);
   if($package && !term_exists($package,'package_levels'))return new WP_Error('rate_generator_package_term_invalid');
   // Package source is a per-stage cost+location contract. Neither manual,
   // auto, excluded hotel mode nor a retail seed bypasses missing stage proof.
   $stageProof=MAD4B_Package_Stage_Rate_Guard_V1::assertReady(
     (int)$id,(int)$package,(string)$from,(string)$to);
   if(is_wp_error($stageProof))return $stageProof;
   if(!empty($stageProof['applies']))
     $params['package_stage_source_digest']=$stageProof['source_digest'];
   $params['factors']=$factors;$params['package_term_id']=$package;
   // Optional relations from the Tour CPT Seed. Native rate discovery reads the
   // Program ID from postmeta and Season from the actual WordPress taxonomy.
   $program=absint($input['program_term_id']??0);
   $season=absint($input['season_term_id']??0);
   if($program&&!term_exists($program,'programs'))return new WP_Error('rate_generator_program_term_invalid');
   if($season&&!term_exists($season,'season'))return new WP_Error('rate_generator_season_term_invalid');
   if($program){$params['program_term_id']=$program;}
   if($season){$params['season_term_id']=$season;}
   // An explicit Seed from the Tour editor must remain auditable. Original
   // unrelated generator callers omit these keys and keep their fingerprints.
   if(array_key_exists('seed_origin',$input)){
    $origin=$input['seed_origin'];
    if(!in_array($origin,['tour_cpt','tour_rate'],true))
      return new WP_Error('rate_generator_seed_origin_invalid');
    $source=absint($input['seed_source_rate_id']??0);
    if($origin==='tour_rate'){
      if(!$source||get_post_type($source)!=='tour-rates'||
        (int)get_post_meta($source,'related_tour_id',true)!==(int)$id||
        !in_array(get_post_status($source),['draft','publish'],true))
        return new WP_Error('rate_generator_seed_rate_not_related');
      $snapshot=[];
      foreach(['single_price','double_price','triple_price','unit_type','base_currency',
        'related_package_term_id','related_program_term_id','tour_rate_start_date',
        'tour_rate_end_date'] as $key)$snapshot[$key]=get_post_meta($source,$key,true);
    }else{
      if($source)return new WP_Error('rate_generator_seed_origin_source_conflict');
      if((string)get_post_meta($id,'start_price',true)!==(string)$input['amount']||
        (class_exists('MAD4B_Component_Selling_Basis_V1',false)
         ? MAD4B_Component_Selling_Basis_V1::currency((int)$id)
         : (string)get_post_meta($id,'tour_base_currency',true))!==$currency||
        (class_exists('MAD4B_Component_Selling_Basis_V1',false)
         ? MAD4B_Component_Selling_Basis_V1::unit((int)$id)
         : (string)get_post_meta($id,'tour_price_unit',true))!=='per_person')
        return new WP_Error('rate_generator_seed_direct_snapshot_mismatch');
      $snapshot=['start_price'=>get_post_meta($id,'start_price',true),
        'tour_base_currency'=>$currency,'tour_price_unit'=>'per_person'];
    }
    $params['seed_origin']=$origin;
    if($source)$params['seed_source_rate_id']=$source;
    $params['seed_source_hash']=hash('sha256',wp_json_encode($snapshot));
    $seedLineage=[
      'origin'=>$origin,'source_tour_id'=>(int)$id,
      'source_rate_id'=>$source?:null,'source_hash'=>$params['seed_source_hash']];
   }
   $meta=['related_tour_id'=>(int)$id,'avilabile_status'=>'0','stop_sale'=>'1',
    'tour_rate_start_date'=>(string)strtotime($from.' 00:00:00 UTC'),
    'tour_rate_end_date'=>(string)strtotime($to.' 00:00:00 UTC'),
    'base_currency'=>$currency,'unit_type'=>$unit,'is_on_sale'=>'0'];
   foreach($factors as $tier=>$factor)$meta[$tier.'_price']=number_format((float)$money*(float)$factor,2,'.','');
   if($localeMode==='independent'){
    $meta['_shared_generated_locale_policy']='independent';
    $meta['_shared_generated_locale_language']=$language;
    $meta['_shared_generated_price_authority']='explicit_locale_amount_and_currency';
   }
   if($package)$meta['related_package_term_id']=$package;
   if($program)$meta['related_program_term_id']=$program;
   if($season)$meta['_shared_generation_season_term_id']=$season;
   if(isset($seedLineage))$meta['_shared_generated_seed_lineage']=$seedLineage;
   $assignmentMode=$input['accommodation_assignment_mode']??'auto';
   if(!in_array($assignmentMode,['manual','auto'],true))return new WP_Error('accommodation_assignment_mode_invalid');
   $source=filter_var($input['accommodation_stage_source_rate_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
   if($source===false)return new WP_Error('accommodation_assignment_source_rate_invalid');
   if($assignmentMode==='manual'&&$source)return new WP_Error('accommodation_assignment_manual_source_conflict');
   $typedRequired=!empty($stageProof['applies'])&&array_intersect(array_column($stageProof['stages']??[],'kind'),['cruise','sleeper_train']);
   if($typedRequired){
    if($assignmentMode!=='auto'||$source||$program||$from!==$to)return new WP_Error('rate_generator_typed_assignment_scope_invalid');
    if(!function_exists('BookingExperience'.chr(92).'tour_stay_source_assignment'))return new WP_Error('rate_generator_typed_assignment_provider_missing');
    $typed=BookingExperience\tour_stay_source_assignment((int)$id,(int)$package,$from);
    if(is_wp_error($typed))return $typed;
    if(($typed['source_digest']??null)!==$stageProof['source_digest'])return new WP_Error('rate_generator_package_stage_source_changed');
    $params['typed_stage_assignment']=$typed;
    $meta['_booking_experience_stay_stages_v1']=$typed['rows'];
    $meta['accommodation_assignment_mode']='auto';$meta['has_multiple_accommodation_stages']='1';
    $meta['has_properties']=array_filter(array_column($typed['rows'],'properties'))?'1':'0';$meta['_accommodation_assignment_status']='typed_draft_references_only';
   }elseif($assignmentMode==='auto'){
    // Some early MU loaders evaluate this helper before their runtime grant.
    // A previously skipped include must not produce a fatal on Staging.
    if(!function_exists('shared_product_accommodation_assignment'))
      require __DIR__.'/accommodation-assignment.php';
    if(!function_exists('shared_product_accommodation_assignment'))
      return new WP_Error('rate_generator_assignment_provider_unavailable');
    $assignment=shared_product_accommodation_assignment((int)$id,(int)$source,(int)$package);if(is_wp_error($assignment))return $assignment;
    $params['accommodation_assignment']=$assignment;
    $meta['accommodation_assignment_mode']='auto';
    $meta['has_multiple_accommodation_stages']='0';
    $meta['_accommodation_assignment_status']=$assignment['status'];
    $meta['_accommodation_assignment_receipt']=$assignment;
    $meta['_accommodation_assignment_diagnostics']=['status'=>$assignment['status'],'city_groups'=>$assignment['groups'],'source_rate_id'=>(int)$source,'inventory_confirmed'=>false];
    if($assignment['status']==='ready'){
     $meta['has_properties']='1';$meta['related_properties_id']=$assignment['property_ids'];
     if($assignment['stages']){$meta['_booking_experience_stay_stages_v1']=$assignment['stages'];$meta['has_multiple_accommodation_stages']='1';}
    }
   }

  }elseif($kind==='accommodation'){
   $unitId=filter_var($input['unit_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if($unitId===false||$unitId===null||get_post_type($unitId)!=='units'||get_post_status($unitId)!=='publish')
     return new WP_Error('rate_generator_accommodation_unit_invalid');
   if(!function_exists('BookingExperience'.chr(92).'booking_experience_stay_context'))
     return new WP_Error('rate_generator_stay_relation_provider_missing');
   $related=BookingExperience\booking_experience_stay_context($id,$unitId);
   if(is_wp_error($related))return $related;
   $params['unit_id']=(int)$unitId;
   $meta=['prop_related_property_id'=>(int)$id,'prop_related_unit_id'=>(int)$unitId,
    'prop_price_unit'=>$unit,'base_amount'=>$money,'currency'=>$currency,
    'valid_from'=>$from,'valid_to'=>$to,'stop_sale'=>'1'];
   // Optional complete-stay terms from the same small supplier source.
   // Missing fields remain missing; never infer a supplier commitment.
   $limits=[];
   foreach(['min_nights','max_nights','max_adults','max_children'] as $field){
    if(!array_key_exists($field,$input)||$input[$field]==='')continue;
    $min=$field==='max_children'?0:1;
    $v=filter_var($input[$field],FILTER_VALIDATE_INT,
      ['options'=>['min_range'=>$min,'max_range'=>365]]);
    if($v===false)return new WP_Error('rate_generator_'.$field.'_invalid');
    $limits[$field]=(int)$v;
   }
   if(isset($limits['min_nights'],$limits['max_nights'])&&
      $limits['max_nights']<$limits['min_nights'])
    return new WP_Error('rate_generator_stay_night_limits_reversed');
   $maxUnit=absint(get_post_meta($unitId,'unit_max_occupancy',true));
   if($maxUnit>0&&isset($limits['max_adults'])&&$limits['max_adults']>$maxUnit)
    return new WP_Error('rate_generator_adults_exceed_unit_capacity');
   if($maxUnit>0&&isset($limits['max_children'])&&$limits['max_children']>$maxUnit)
    return new WP_Error('rate_generator_children_exceed_unit_capacity');
   $fields=['min_nights'=>'prop_min_nights','max_nights'=>'prop_max_nights',
    'max_adults'=>'prop_max_adults','max_children'=>'prop_max_children'];
   foreach($limits as $key=>$value)$meta[$fields[$key]]=$value;
   if($limits)$params['stay_limits']=$limits;
   if(isset($input['inventory_policy'])&&$input['inventory_policy']!==''){
    $inventory=(string)$input['inventory_policy'];
    if(!in_array($inventory,['on_request','allotment'],true))
     return new WP_Error('rate_generator_inventory_policy_invalid');
    $meta['prop_inventory_policy']=$inventory;
    $params['inventory_policy']=$inventory;
   }
  }else{
   $scope=$input['rate_scope']??'both';
   if(!in_array($scope,['both','standalone','tour_component'],true))return new WP_Error('rate_generator_transport_scope_invalid');
   $params['rate_scope']=$scope;
   $meta=['source_post_id'=>(int)$id,'currency'=>$currency,'base_amount'=>$money,
    'pricing_type'=>$unit,'valid_from'=>$from,'valid_to'=>$to,
    'rate_scope'=>$scope,'is_on_sale'=>'false','stop_sale'=>'true'];
  }
  if($supplierContext!==null){
   $params['supplier_pricing']=$supplierContext;
   $meta['_shared_generation_supplier_proposal']=$supplierProposal;
  }
  // Policy provenance is advisory. Existing amount/currency and fingerprint authority remain unchanged.
  $policyDecision=null;
  if(function_exists('mad4b_company_adaptive_pricing_resolve') && $kind!=='transport'){
   $policyDecision=mad4b_company_adaptive_pricing_resolve(
    $kind==='tour'?(int)$id:0,$kind==='accommodation'?(int)$id:0,0,
    absint($input['program_term_id']??0));
   $meta['_mad4b_policy_decision_v2']=$policyDecision;
  }
  if($scoped!==null){
   if(($params['package_stage_source_digest']??null)!==$scoped['stage_source_digest'])return new WP_Error('rate_generator_scoped_price_stage_changed');
   // Do not use a tour-wide pool when the signed cost is for one selected stay.
   if(!isset($params['typed_stage_assignment'])){
    $stages=$stageProof['stages']??[];
    if(count($stages)!==1||!in_array($stages[0]['kind']??null,['hotel','resort'],true)||!empty($stages[0]['selected_unit_ids'])||($params['accommodation_assignment']['status']??null)!=='ready'||($params['accommodation_assignment']['property_ids']??null)!==[$stages[0]['selected_property_id']??null])return new WP_Error('rate_generator_scoped_price_stay_assignment_unqualified');
   }
   foreach($scoped['scope']['net_person_minor'] as $occupancy=>$minor)if((int)round((float)$meta[$occupancy.'_price']*100)!==$minor)return new WP_Error('rate_generator_scoped_price_arithmetic_changed');
   $params['package_scoped_price']=['scope'=>$scoped['scope'],'approval_sha256'=>$scoped['approval_sha256'],'commerce_policy_digest'=>$scoped['commerce_policy_digest'],'scenarios'=>$scoped['scenarios']];
   $identity=hash('sha256',wp_json_encode(array_intersect_key($scoped['scope'],array_flip(['tour_id','package_id','departure','market_profile_id','nationality','currency']))));
   $params['package_scoped_price']['scope_identity']=$identity;
   $meta['_mad4b_package_scoped_rate_identity_v1']=$identity;
   $meta['_mad4b_package_scoped_price_scenarios_v1']=$scoped['scenarios'];
   $meta['_mad4b_package_scoped_stage_source_sha256']=$scoped['stage_source_digest'];
   $meta['_mad4b_package_market_scope_v1']=$scoped['scope'];
   $meta['_mad4b_package_scoped_price_approval_sha256']=$scoped['approval_sha256'];
   $meta['_mad4b_package_scoped_commerce_policy_sha256']=$scoped['commerce_policy_digest'];
  }
  $key=hash('sha256',wp_json_encode(['schema'=>self::SCHEMA,'parameters'=>$params]));
  $meta[self::META]=$key;
  $meta['_shared_generation_schema']=self::SCHEMA;
  $meta['_shared_generation_source']='parameterized_proposal';
  if($kind==='transport')$meta['rate_code']='generated-'.substr($key,0,18);
  $title=__('Draft generated rate','woocommerce').' · '.get_the_title($id).' · '.$from.' – '.$to;
  $result=['schema'=>self::SCHEMA,'kind'=>$kind,'post_type'=>$rateType,'parent_id'=>(int)$id,
    'fingerprint'=>$key,'parameters'=>$params,'meta'=>$meta,'post_title'=>$title,
    'company_policy_decision'=>$policyDecision,
    'post_status'=>'draft','commercial_ready'=>false,'checkout_ready'=>false,
    'requires_review'=>true,'warnings'=>['Rates are drafts with stop_sale enabled','Availability, inventory and supplier approval are not inferred']];
  if($kind==='tour'&&!empty($params['package_term_id'])){
   $tierParity=self::check_package_tier_parity((int)$id,(int)$params['package_term_id'],(float)($meta['double_price']??0),(int)($params['program_term_id']??0),(int)($params['season_term_id']??0),0);
   $result['package_tier_parity']=$tierParity;
   foreach($tierParity['warnings'] as $tw){
    $result['warnings'][]=$tw['code'].' (tier '.$tw['this_tier'].' vs '.$tw['peer_tier'].' at '.$tw['double_price'].')';
   }
   $result['warnings']=array_values(array_unique($result['warnings']));
  }
  $insight=apply_filters('mad4b/rate_generator/plan',[],$result,$input);
  if(is_array($insight)&&($insight['schema']??'')==='mad4b-rate-generator-hybrid-context.v1')$result['hybrid_policy_context']=$insight;
  return $result;
 }
 /**
  * Shared, read-only Rate-to-Rate comparison for saved CPTs and unsaved CSV rows.
  * Unknown date bounds mean potential overlap, not permission to select a rate.
  */
 public static function overlap_pair($left,$right){
  if(!is_array($left)||!is_array($right)||empty($left['meta'])||empty($right['meta']))
   return new WP_Error('rate_overlap_pair_invalid');
  $type=$left['post_type']??'';
  $keys=['tour-rates'=>'related_tour_id','property-rates'=>'prop_related_unit_id',
    'transport-rates'=>'source_post_id'];
  if(!isset($keys[$type])||!isset($keys[$right['post_type']??'']))
   return new WP_Error('rate_overlap_type_invalid');
  $not=['overlap'=>false,'certainty'=>'distinct_scope','review_required'=>false,
    'source_selection_performed'=>false];
  if($type!==$right['post_type'])return $not;
  $lm=$left['meta'];$rm=$right['meta'];$relation=$keys[$type];
  $lparent=absint($lm[$relation]??0);$rparent=absint($rm[$relation]??0);
  if($type==='property-rates'&&!$lparent&&!$rparent){$lparent=absint($lm['prop_related_property_id']??0);$rparent=absint($rm['prop_related_property_id']??0);}
  if(!$lparent||!$rparent)return new WP_Error('rate_overlap_parent_invalid');
  if($lparent!==$rparent)return $not;
  if($type==='property-rates'&&
     absint($lm['prop_related_property_id']??0)!==absint($rm['prop_related_property_id']??0))
   return $not;
  if($type==='tour-rates'){
   $a=absint($lm['related_package_term_id']??0);$b=absint($rm['related_package_term_id']??0);
   if($a&&$b&&$a!==$b)return $not;
  }elseif($type==='property-rates'){
   foreach(['prop_price_unit','prop_rate_board'] as $field){
    $a=(string)($lm[$field]??'');$b=(string)($rm[$field]??'');
    if($a!==''&&$b!==''&&$a!==$b)return $not;
   }
  }else{
   $a=(string)($lm['rate_scope']??'both');$b=(string)($rm['rate_scope']??'');
   if($a!==''&&$b!==''&&$a!=='both'&&$b!=='both'&&$a!==$b)return $not;
   $a=(string)($lm['pricing_type']??'');$b=(string)($rm['pricing_type']??'');
   if($a!==''&&$b!==''&&$a!==$b)return $not;
  }
  $parse=static function($meta,$start)use($type){
   $key=$type==='tour-rates'?($start?'tour_rate_start_date':'tour_rate_end_date'):
                                  ($start?'valid_from':'valid_to');
   $v=$meta[$key]??null;
   if($v===null||$v==='')return '';
   if($type==='tour-rates'){
    if(!is_numeric($v)||(float)$v<=0)return null;
    return gmdate('Y-m-d',(int)$v);
   }
   if(!is_string($v)||!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$v))return null;
   $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('UTC'));
   return $d&&$d->format('Y-m-d')===$v?$v:null;
  };
  $fromA=$parse($lm,true);$toA=$parse($lm,false);
  $fromB=$parse($rm,true);$toB=$parse($rm,false);
  if(in_array(null,[$fromA,$toA,$fromB,$toB],true)||
     ($fromA!==''&&$toA!==''&&$fromA>$toA)||
     ($fromB!==''&&$toB!==''&&$fromB>$toB))
   return new WP_Error('rate_overlap_dates_invalid');
  if($fromA!==''&&$toB!==''&&$fromA>$toB)return $not;
  if($fromB!==''&&$toA!==''&&$fromB>$toA)return $not;
  $certainty=($fromA!==''&&$toA!==''&&$fromB!==''&&$toB!=='')
    ?'overlapping_dates':'potential_open_window';
  return ['overlap'=>true,'certainty'=>$certainty,'review_required'=>true,
    'source_selection_performed'=>false];
 }
 /**
  * Read-only Rate window conflict preflight, never a price selector or publishing authority.
  * Compare only equivalent product/Unit, rate basis and package/scope when known.
  */
 public static function overlap_review($candidate,$exclude_id=0) {
  if(!is_array($candidate)||empty($candidate['post_type'])||empty($candidate['meta']))
   return new WP_Error('rate_overlap_candidate_invalid');
  $type=$candidate['post_type'];$meta=$candidate['meta'];
  $keys=['tour-rates'=>'related_tour_id','property-rates'=>'prop_related_unit_id',
   'transport-rates'=>'source_post_id'];
  if(!isset($keys[$type]))return new WP_Error('rate_overlap_type_invalid');
  $link=$keys[$type];$parent=absint($meta[$link]??0);
  if(!$parent)return new WP_Error('rate_overlap_parent_invalid');
  $from=$type==='tour-rates'
   ?(isset($meta['tour_rate_start_date'])?gmdate('Y-m-d',(int)$meta['tour_rate_start_date']):'')
   :(string)($meta['valid_from']??'');
  $to=$type==='tour-rates'
   ?(isset($meta['tour_rate_end_date'])?gmdate('Y-m-d',(int)$meta['tour_rate_end_date']):'')
   :(string)($meta['valid_to']??'');
  if(!$from||!$to||$from>$to)return new WP_Error('rate_overlap_dates_invalid');
  $posts=get_posts(['post_type'=>$type,'post_status'=>['draft','publish','private','pending'],
   'numberposts'=>101,'fields'=>'ids','suppress_filters'=>true,
   'meta_query'=>[['key'=>$link,'value'=>(string)$parent,'compare'=>'=']]]);
  if(count($posts)>=101)return new WP_Error('rate_overlap_source_limit_reached');
  $items=[];
  foreach($posts as $id){
   $id=(int)$id;if($id===(int)$exclude_id)continue;
   $other=['post_type'=>$type,'meta'=>[]];
   foreach(['related_tour_id','related_package_term_id','tour_rate_start_date','tour_rate_end_date',
     'prop_related_property_id','prop_related_unit_id','prop_price_unit','prop_rate_board',
     'source_post_id','valid_from','valid_to','pricing_type','rate_scope'] as $field){
    $value=get_post_meta($id,$field,true);
    if($value!=='')$other['meta'][$field]=$value;
   }
   $comparison=self::overlap_pair($candidate,$other);
   if(is_wp_error($comparison))return $comparison;
   if(!$comparison['overlap'])continue;
   $s=$type==='tour-rates'?(!empty($other['meta']['tour_rate_start_date'])
     ?gmdate('Y-m-d',(int)$other['meta']['tour_rate_start_date']):''):(string)($other['meta']['valid_from']??'');
   $e=$type==='tour-rates'?(!empty($other['meta']['tour_rate_end_date'])
     ?gmdate('Y-m-d',(int)$other['meta']['tour_rate_end_date']):''):(string)($other['meta']['valid_to']??'');
   $items[]=['rate_id'=>$id,'post_status'=>get_post_status($id),
    'valid_from'=>$s?:null,'valid_to'=>$e?:null,
    'certainty'=>$comparison['certainty'],
    'requires_owner_review'=>true];
  }
  usort($items,static fn($a,$b)=>$a['rate_id']<=>$b['rate_id']);
  return ['candidate'=>$candidate['fingerprint']??null,'rate_type'=>$type,
    'scope_parent_id'=>$parent,'valid_from'=>$from,'valid_to'=>$to,
    'matches'=>$items,'count'=>count($items),'has_published_overlap'=>count(array_filter($items,
     static fn($x)=>$x['post_status']==='publish'))>0,
    'source_selection_performed'=>false,'publication_authorized'=>false];
 }
 /**
  * Operator-only Rate selection inspection. Reuse each domain's pricing/eligibility
  * providers; never grant publication, inventory or Checkout authority.
  */
 public static function selection_inspect($input){
  if(!(class_exists('MAD4B_Lifecycle_Access') && \MAD4B_Lifecycle_Access::can('commerce_manage_pricing')))return new WP_Error('rate_choice_permission_denied');
  if(!mad4b_rate_authoring_enabled()||!is_array($input))return new WP_Error('rate_choice_context_invalid');
  $allowed=['kind','parent_id','unit_id','service_date','checkout','rooms','adults','children',
    'audience','occupancy','package_term_id','rate_scope','rate_id'];
  if(array_diff(array_keys($input),$allowed))return new WP_Error('rate_choice_context_fields_unknown');
  $kind=$input['kind']??null;
  $map=['tour'=>['tour-rates','tours-and-activities','related_tour_id'],
    'accommodation'=>['property-rates','properties','prop_related_property_id'],
    'transport'=>['transport-rates','transportations','source_post_id']];
  if(!is_string($kind)||!isset($map[$kind]))return new WP_Error('rate_choice_domain_invalid');
  [$type,$parentType,$link]=$map[$kind];
  $parent=filter_var($input['parent_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if(!$parent||get_post_type($parent)!==$parentType||get_post_status($parent)!=='publish')
   return new WP_Error('rate_choice_parent_invalid');
  $day=$input['service_date']??null;
  $dateValid=static function($date){
   if(!is_string($date)||!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$date))return false;
   $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
   return $d&&$d->format('Y-m-d')===$date;
  };
  if(!$dateValid($day))return new WP_Error('rate_choice_service_date_invalid');
  $rateId=isset($input['rate_id'])&&$input['rate_id']!==''
    ?filter_var($input['rate_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):0;
  if(array_key_exists('rate_id',$input)&&$input['rate_id']!==''&&$rateId===false)
   return new WP_Error('rate_choice_rate_id_invalid');
  $packageId=absint($input['package_term_id']??0);
  if($kind==='tour'){
   $occupancy=$input['occupancy']??'double';
   if(!in_array($occupancy,['single','double','triple'],true))return new WP_Error('rate_choice_occupancy_invalid');
   $audience=$input['audience']??'general';
   if(!in_array($audience,['general','egyptians'],true))return new WP_Error('rate_choice_audience_invalid');
   if($packageId&&(!term_exists($packageId,'package_levels')))
    return new WP_Error('rate_choice_package_invalid');
  }elseif($kind==='accommodation'){
   $unit=absint($input['unit_id']??0);
   if(!$unit||get_post_type($unit)!=='units'||get_post_status($unit)!=='publish')
    return new WP_Error('rate_choice_unit_invalid');
   $checkout=$input['checkout']??null;
   if(!$dateValid($checkout)||$checkout<=$day)return new WP_Error('rate_choice_checkout_invalid');
   $rooms=(int)($input['rooms']??1);
   $adults=(int)($input['adults']??2);
   $children=(int)($input['children']??0);
   if($rooms<1||$rooms>50||$adults<1||$adults>50||$children<0||$children>50)
    return new WP_Error('rate_choice_guests_invalid');
  }else{
   $scope=$input['rate_scope']??'tour_component';
   if(!in_array($scope,['standalone','tour_component'],true))
    return new WP_Error('rate_choice_transport_scope_invalid');
   if(function_exists('service_channel_allowed')&&!service_channel_allowed('transportations',$scope))
    return new WP_Error('rate_choice_transport_service_channel_disabled');
  }
  $posts=get_posts(['post_type'=>$type,'post_status'=>['publish','draft','pending','private'],
    'posts_per_page'=>101,'fields'=>'ids','suppress_filters'=>true,
    'meta_query'=>[['key'=>$link,'value'=>(string)$parent,'compare'=>'=']]]);
  if(count($posts)>100)return new WP_Error('rate_choice_source_limit_reached');
  $eligible=[];$excluded=[];$found=false;
  foreach($posts as $id){
   $id=(int)$id;if($id===$rateId)$found=true;
   $error=null;$sourceStatus=get_post_status($id);
   if($sourceStatus!=='publish')$error='rate_not_published';
   elseif($kind==='tour'){
    $candidatePackage=absint(get_post_meta($id,'related_package_term_id',true));
    if($packageId&&$candidatePackage&&$packageId!==$candidatePackage)
     $error='rate_package_mismatch';
    elseif(!function_exists('shared_product_booking_v2_rate_covers_date')||
           !shared_product_booking_v2_rate_covers_date($id,$day))$error='rate_outside_service_dates';
    elseif(in_array(strtolower((string)get_post_meta($id,'stop_sale',true)),['1','yes','true'],true)||
       (string)get_post_meta($id,'avilabile_status',true)==='0')$error='rate_stop_sale_or_unavailable';
    elseif($audience==='egyptians'&&(string)get_post_meta($id,'has_egyptians_price',true)!=='1')
     $error='rate_audience_unavailable';
    else{
     $field=($audience==='egyptians'?'egyptians_':'').$occupancy.'_price';
     $v=get_post_meta($id,$field,true);
     if(!is_numeric($v)||(float)$v<=0)$error='rate_occupancy_price_missing';
     $currency=(string)get_post_meta($id,$audience==='egyptians'?'egyptians_currency':'base_currency',true);
     if(!$error&&(!preg_match('/^[A-Z]{3}$/D',$currency)||
       !array_key_exists($currency,get_woocommerce_currencies())))$error='rate_currency_invalid';
    }
   }elseif($kind==='accommodation'){
    if((int)get_post_meta($id,'prop_related_unit_id',true)!==$unit)$error='rate_unit_mismatch';
    elseif(!function_exists('abk_accommodation_shadow_quote'))$error='stay_quote_provider_missing';
    else{
     $args=['rate_id'=>$id,'checkin'=>$day,'checkout'=>$checkout,'rooms'=>$rooms,
       'adults'=>$adults,'children'=>$children,'availability_mode'=>'price_only'];
     $quote=abk_accommodation_shadow_quote($args);
     if(is_wp_error($quote))$error=$quote->get_error_code();
     elseif(($quote['checkout_ready']??null)!==false)$error='stay_quote_safety_contract_invalid';
    }
   }else{
    if(!function_exists('BookingExperience'.chr(92).'transport_rate_eligible'))$error='transport_source_provider_missing';
    else{
     $src=BookingExperience\transport_rate_eligible($id,$day,$scope);
     if(is_wp_error($src))$error=$src->get_error_code();
    }
   }
   if($error)$excluded[]=['rate_id'=>$id,'reason'=>$error,'source_status'=>$sourceStatus];
   else $eligible[]=['rate_id'=>$id,'source_status'=>$sourceStatus,
     'kind'=>$kind,'date'=>$day,'availability_checked'=>false,'checkout_ready'=>false];
  }
  usort($eligible,static fn($a,$b)=>$a['rate_id']<=>$b['rate_id']);
  usort($excluded,static fn($a,$b)=>$a['rate_id']<=>$b['rate_id']);
  if($rateId&&(!$found||!in_array($rateId,array_column($eligible,'rate_id'),true)))
   return new WP_Error('rate_choice_explicit_rate_ineligible','Explicit Rate is not eligible for this context',
    ['rate_id'=>$rateId,'excluded'=>$excluded]);
  $selected=$rateId?:null;
  $status=$rateId?'explicit_rate_accepted_for_quote':
    (count($eligible)===0?'no_eligible_rate':
      (count($eligible)===1?'one_rate_candidate':'explicit_rate_selection_required'));
  $result=['schema'=>'shared-rate-choice-inspection.v1','kind'=>$kind,'parent_id'=>(int)$parent,
   'service_date'=>$day,'status'=>$status,'selected_rate_id'=>$selected,
   'company_policy_decision'=>function_exists('mad4b_company_adaptive_pricing_resolve')&&$kind!=='transport'
       ?mad4b_company_adaptive_pricing_resolve($kind==='tour'?(int)$parent:0,
          $kind==='accommodation'?(int)$parent:0,$rateId?:0,0):null,
   'eligible'=>$eligible,'excluded'=>$excluded,'candidate_count'=>count($eligible),
   'operator_review_required'=>count($eligible)!==1||!$selected,
   'native_quote_owner'=>['tour'=>'shared_product_booking_v2_preview',
     'accommodation'=>'abk_accommodation_shadow_quote',
     'transport'=>'BookingExperience\transport_rate_preview'][$kind],
   'rate_to_rate_auto_selection'=>false,
   'availability_checked'=>false,'finance_approved'=>false,
   'publication_authorized'=>false,'checkout_ready'=>false];
  $insight=apply_filters('mad4b/rate_generator/selection',[],$result,$input);
  if(is_array($insight)&&($insight['schema']??'')==='mad4b-rate-generator-hybrid-context.v1')$result['hybrid_policy_context']=$insight;
  return $result;
 }
 /** Recheck explicit Rate against native owner immediately before a price-only preview. */
 public static function quote_for_explicit_rate($input){
  if(!(class_exists('MAD4B_Lifecycle_Access') && \MAD4B_Lifecycle_Access::can('commerce_manage_pricing')))return new WP_Error('rate_quote_permission_denied');
  if(!mad4b_rate_authoring_enabled()||!is_array($input))return new WP_Error('rate_quote_context_invalid');
  $allowed=['kind','parent_id','rate_id','service_date','checkout','unit_id','rooms',
   'adults','children','persons','audience','occupancy','package_term_id','rate_scope'];
  if(array_diff(array_keys($input),$allowed))return new WP_Error('rate_quote_unexpected_fields');
  // A governed Property Rate may be auto-selected for an operator's
  // price-only quote when the company policy is dynamic/hybrid and a
  // fully specified stay has exactly one native-valid rate candidate.
  $autoHotel=null;
  if(($input['kind']??'')==='accommodation' && empty($input['rate_id']) &&
     function_exists('mad4b_policy_hotel_rate_select_v2')) {
   $autoHotel=mad4b_policy_hotel_rate_select_v2([
    'property_id'=>(int)($input['parent_id']??0),
    'unit_id'=>(int)($input['unit_id']??0),
    'checkin'=>$input['service_date']??'','checkout'=>$input['checkout']??'',
    'rooms'=>(int)($input['rooms']??1),'adults'=>(int)($input['adults']??2),
    'children'=>(int)($input['children']??0),
   ]);
   if(is_wp_error($autoHotel))return $autoHotel;
   $input['rate_id']=$autoHotel['rate_id'];
  }
  $rate=filter_var($input['rate_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($rate===false)return new WP_Error('rate_quote_explicit_rate_required');
  $persons=filter_var($input['persons']??2,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>99]]);
  if($persons===false)return new WP_Error('rate_quote_persons_invalid');
  $inspectInput=$input;unset($inspectInput['persons']);
  $check=self::selection_inspect($inspectInput);
  if(is_wp_error($check))return $check;
  if(($check['status']??'')!=='explicit_rate_accepted_for_quote'||
    (int)($check['selected_rate_id']??0)!==$rate)return new WP_Error('rate_quote_rate_not_selected');
  $kind=$check['kind'];$parent=$check['parent_id'];$day=$check['service_date'];
  if($kind==='tour'){
   if(!function_exists('shared_product_booking_v2_preview'))return new WP_Error('rate_quote_tour_provider_missing');
   $selection=[];
   if(!empty($input['package_term_id']))$selection['package_term_id']=absint($input['package_term_id']);
   $native=shared_product_booking_v2_preview([
    'schema_version'=>2,'tour_id'=>$parent,'source'=>'rate','rate_id'=>$rate,
    'travel_date'=>$day,'audience'=>$input['audience']??'general',
    'occupancy'=>$input['occupancy']??'double','quantities'=>['persons'=>$persons],
    'extras'=>[],'selections'=>$selection,'booking_intent'=>'quote']);
   $total=is_array($native)?($native['total']??null):null;
   $currency=is_array($native)?($native['currency']??null):null;
   $availability='not_checked_price_only';
  }elseif($kind==='accommodation'){
   if(!function_exists('abk_accommodation_shadow_quote'))return new WP_Error('rate_quote_stay_provider_missing');
   $native=abk_accommodation_shadow_quote([
    'rate_id'=>$rate,'checkin'=>$day,'checkout'=>$input['checkout'],
    'rooms'=>(int)($input['rooms']??1),'adults'=>(int)($input['adults']??2),
    'children'=>(int)($input['children']??0),'availability_mode'=>'price_only']);
   $total=is_array($native)?($native['total']??null):null;
   $currency=is_array($native)?($native['currency']??null):null;
   $availability=is_array($native)?($native['inventory_status']??'not_checked_price_only'):'not_checked_price_only';
  }else{
   if(!function_exists('BookingExperience'.chr(92).'transport_rate_preview'))return new WP_Error('rate_quote_transport_provider_missing');
   $native=BookingExperience\transport_rate_preview($parent,['persons'=>$persons],$day,
     $rate,$input['rate_scope']??'tour_component');
   $total=is_array($native)?($native['preview_price']??null):null;
   $currency=is_array($native)?($native['currency']??null):null;
   $availability=is_array($native)?($native['availability_status']??'not_checked_price_only'):'not_checked_price_only';
  }
  if(is_wp_error($native))return $native;
  if(!is_array($native)||($native['checkout_ready']??null)!==false||
     !is_numeric($total)||!is_finite((float)$total)||(float)$total<=0||
     !is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency))
   return new WP_Error('rate_quote_native_contract_unverified');
  $priceApproval='domain_price_approval_not_verified';
  $priceApprovalRevision=0;
  if($kind==='transport'){
   if(!function_exists('BookingExperience'.chr(92).'transport_rate_approval_verified')||
      !BookingExperience\transport_rate_approval_verified($rate))
    return new WP_Error('rate_quote_transport_price_approval_stale');
   $priceApprovalRevision=(int)($native['approval_revision']??0);
   if($priceApprovalRevision<1)return new WP_Error('rate_quote_transport_price_approval_receipt_missing');
   $priceApproval='transport_price_source_approved';
  }
  // Receiving a booking request and confirming supplier inventory are separate.
  // Use the existing Tour request owner; other domains need their own intake adapter.
  $requestPreflight='domain_booking_request_intake_not_connected';
  $requestWithoutStock=null;
  $requestModeVerified=null;
  if($kind==='tour'&&class_exists('Travel_Booking_Traveller_Management')){
   $request=Travel_Booking_Traveller_Management::assess_booking_request($parent,$persons,'group');
   if(!is_wp_error($request)){
    $requestPreflight=(string)($request['request_status']??'unverified');
    $requestWithoutStock=($request['request_allowed_without_stock']??null)===true;
    $requestModeVerified=($request['booking_mode_verified']??null)===true;
   }else $requestPreflight='tour_request_preflight_'.$request->get_error_code();
  }
  $provider=(string)($check['native_quote_owner']??'');
  $sourceFingerprint=hash('sha256',wp_json_encode([
    'post_id'=>$rate,'modified_gmt'=>get_post_field('post_modified_gmt',$rate),
    'rate_meta'=>get_post_meta($rate),'context'=>$input,'quote_status'=>$native['status']??null,
    'quote_total'=>$total,'currency'=>$currency]));
  $result=['contract'=>'shared-rate-choice-quote-handoff.v1','kind'=>$kind,
    'parent_id'=>$parent,'rate_id'=>$rate,'travel_date'=>$day,
    'amount'=>round((float)$total,2),'currency'=>$currency,
    'native_provider'=>$provider,'native_status'=>(string)($native['status']??'unknown'),
    'inventory_status'=>$availability,
    'rate_source_sha256'=>$sourceFingerprint,
    'company_policy_decision'=>$check['company_policy_decision']??null,
    'company_hotel_auto_rate'=>$autoHotel,
    'price_only'=>true,'native_price_approval_state'=>$priceApproval,
    'native_price_approval_revision'=>$priceApprovalRevision,
    'supplier_approval_verified'=>false,
    'finance_approval_verified'=>false,'inventory_reserved'=>false,
    // Inventory is NOT a prerequisite to submitting a booking request.
    // Request creation still depends on the owner intake/financial contracts.
    'inventory_precheck_required_for_request'=>false,
    'native_request_without_stock_supported'=>$requestWithoutStock,
    'native_booking_mode_verified'=>$requestModeVerified,
    'request_intake_preflight'=>$requestPreflight,
    'booking_request_created'=>false,
    'supplier_confirmation_received'=>false,
    'booking_confirmed'=>false,'publication_authorized'=>false,
    'checkout_ready'=>false,'mutation_performed'=>false];
  $insight=apply_filters('mad4b/rate_generator/quote',[],$result,$input);
  if(is_array($insight)&&($insight['schema']??'')==='mad4b-rate-generator-hybrid-context.v1')$result['hybrid_policy_context']=$insight;
  return $result;
 }
 /** Existing source readback, never an authority to publish or take payment. */
 public static function readiness($id){
  $id=absint($id);$post=get_post($id);
  $types=['tour-rates'=>'tour','property-rates'=>'accommodation','transport-rates'=>'transport'];
  if(!$post||!isset($types[$post->post_type]))return new WP_Error('rate_generator_readiness_source_invalid');
  $kind=$types[$post->post_type];$blockers=[];$warnings=[];
  if($post->post_status!=='publish')$blockers[]='rate_not_published';
  $stopped=strtolower(trim((string)get_post_meta($id,'stop_sale',true)));
  if(in_array($stopped,['1','true','yes','on'],true))$blockers[]='rate_stop_sale';
  if($kind==='tour'){
   if((string)get_post_meta($id,'accommodation_assignment_mode',true)==='auto'&&
      (string)get_post_meta($id,'_accommodation_assignment_status',true)!=='ready')
    $blockers[]='accommodation_assignment_'.((string)get_post_meta($id,'_accommodation_assignment_status',true)?:'unverified');
   if((string)get_post_meta($id,'avilabile_status',true)!=='1')
    $blockers[]='tour_rate_not_available';
   foreach(['single_price','double_price','triple_price'] as $field)
    if(!is_numeric(get_post_meta($id,$field,true)))$warnings[]=$field.'_missing';
   $r_tour=absint(get_post_meta($id,'related_tour_id',true));
   $r_pkg=absint(get_post_meta($id,'related_package_term_id',true));
   $r_prog=absint(get_post_meta($id,'related_program_term_id',true));
   $r_dbl=(float)get_post_meta($id,'double_price',true);
   $r_seasons=wp_get_object_terms($id,'season',['fields'=>'ids']);
   $r_season=(!is_wp_error($r_seasons)&&!empty($r_seasons))?(int)$r_seasons[0]:0;
   $tier_parity=self::check_package_tier_parity($r_tour,$r_pkg,$r_dbl,$r_prog,$r_season,$id);
   foreach($tier_parity['warnings'] as $tw){$warnings[]=$tw['code'];}
   if($post->post_status==='publish'&&function_exists('pricing_rate_presentation')){
    $pricing=pricing_rate_presentation($id);
    if(($pricing['status']??'')!=='available')$blockers[]='tour_price_projection_unavailable';
   }
  }elseif($kind==='accommodation'){
   $meta=['prop_min_nights','prop_max_nights','prop_max_adults','prop_max_children'];
   foreach($meta as $field)
    if(get_post_meta($id,$field,true)==='')$blockers[]=$field.'_required';
   $inventory=(string)get_post_meta($id,'prop_inventory_policy',true);
   if(!in_array($inventory,['on_request','allotment'],true))
    $blockers[]='accommodation_inventory_policy_required';
   if(function_exists('abk_meta')){
    $unit=(int)abk_meta($id,'related_unit');
    $property=(int)abk_meta($id,'related_property');
    if($unit<1||$property<1)$blockers[]='accommodation_parent_relation_missing';
   }
   $warnings[]='accommodation_board_and_supplier_policy_review';
  }else{
   if(function_exists('BookingExperience'.chr(92).'transport_rate_approval_verified')&&
      !BookingExperience\transport_rate_approval_verified($id))
    $blockers[]='transport_price_approval_missing_or_stale';
   $warnings[]='transport_schedule_and_supplier_capacity_review';
  }
  if(is_array(get_post_meta($id,'_shared_generation_supplier_proposal',true)))
   $warnings[]='supplier_cost_sell_price_proposal_pending_finance_review';
  $overlap=null;
  if((string)get_post_meta($id,self::META,true)!==''){
   $candidate=['post_type'=>$post->post_type,'fingerprint'=>get_post_meta($id,self::META,true),
    'meta'=>[]];
   foreach(['related_tour_id','related_package_term_id','tour_rate_start_date','tour_rate_end_date',
     'prop_related_property_id','prop_related_unit_id','prop_price_unit','prop_rate_board',
     'source_post_id','valid_from','valid_to','pricing_type','rate_scope'] as $field){
    $value=get_post_meta($id,$field,true);
    if($value!=='')$candidate['meta'][$field]=$value;
   }
   $overlap=self::overlap_review($candidate,$id);
   if(is_wp_error($overlap))$warnings[]='overlap_inspection_failed_'.$overlap->get_error_code();
   elseif($overlap['count']>0)$warnings[]='potential_rate_window_overlap_review_required';
  }
  $warnings[]='supplier_cost_and_margin_policy_not_verified';
  $activation_gate = null;
  if (class_exists('MAD4B_Package_Ops_Control_V1', false) && method_exists('MAD4B_Package_Ops_Control_V1', 'evaluate_component_activation')) {
   $gate_targets = [$id];
   if ($kind === 'accommodation') {
    foreach (['prop_related_property_id','prop_related_unit_id'] as $gk) {
     $gid = (int)get_post_meta($id, $gk, true);
     if ($gid > 0) $gate_targets[] = $gid;
    }
   } elseif ($kind === 'transport') {
    $gid = (int)get_post_meta($id, 'source_post_id', true);
    if ($gid > 0) $gate_targets[] = $gid;
   } else {
    $tid = (int)get_post_meta($id, 'related_tour_id', true);
    if ($tid > 0) $gate_targets[] = $tid;
    $rp = get_post_meta($id, 'rate_properties', true);
    if (is_array($rp)) foreach ($rp as $rid) if ((int)$rid > 0) $gate_targets[] = (int)$rid;
    elseif (is_string($rp) && $rp !== '') foreach (explode(',', $rp) as $rid) if ((int)$rid > 0) $gate_targets[] = (int)$rid;
   }
   $gate_evals = [];
   foreach (array_values(array_unique(array_map('intval', $gate_targets))) as $gtid) {
    $ev = \MAD4B_Package_Ops_Control_V1::evaluate_component_activation($gtid);
    $gate_evals[] = $ev;
    foreach ((array)($ev['reasons'] ?? []) as $gr) $blockers[] = 'gate_' . $ev['post_type'] . '_' . $gr;
    foreach ((array)($ev['blockers'] ?? []) as $gb) $warnings[] = 'gate_blocker_' . $ev['post_type'] . '_' . $gb;
   }
   $activation_gate = ['targets_checked'=>count($gate_evals),'evaluations'=>$gate_evals];
  }
  $warnings[]='checkout_inventory_and_hpos_acceptance_required';
  return ['post_id'=>$id,'kind'=>$kind,'post_type'=>$post->post_type,
   'commercial_ready'=>false,'checkout_ready'=>false,
   'blocking_conditions'=>array_values(array_unique($blockers)),
   'review_notes'=>array_values(array_unique($warnings)),
   'overlap_review'=>$overlap,
   'package_tier_parity'=>$tier_parity??null,
   'activation_gate'=>$activation_gate,
   'status'=>empty($blockers)?'source_requires_commercial_approval':'incomplete_draft_or_rate'];
 }
 /** Capture only generator-owned meta, preserving the actual WP scalar storage form. */
 private static function scopedDraftSnapshot(int $id,array $expected):array|WP_Error {
  $out=[];
  foreach($expected as $k=>$v){
   if($k==='_mad4b_package_market_scope_v1')$v['rate_id']=$id;
   $rows=get_post_meta($id,$k,false);
   if(count($rows)!==1||(is_array($v)?$rows[0]!==$v:(is_array($rows[0])||(string)$rows[0]!==(string)$v)))return new WP_Error('rate_generator_scoped_draft_reconciliation_required');
   $out[$k]=$rows[0];
  }
  return $out;
 }
 private static function scopedStoppedDraft(int $id):bool {
  return get_post_type($id)==='tour-rates'&&get_post_status($id)==='draft'&&current_user_can('edit_post',$id)&&(string)get_post_meta($id,'stop_sale',true)==='1'&&(string)get_post_meta($id,'avilabile_status',true)==='0';
 }
 /** Existing scope mutex is held. Refresh only a completely unchanged owned draft. */
 private static function reconcileScopedDraft(int $id,array $plan,array $input):array|WP_Error {
  $snapshotKey='_mad4b_scoped_rate_owned_snapshot_v1';$journalKey='_mad4b_scoped_rate_reconciliation_pending_v1';
  if(!self::scopedStoppedDraft($id)||get_post_meta($id,$journalKey,false)!==[])return new WP_Error('rate_generator_scoped_draft_reconciliation_required');
  $rows=get_post_meta($id,$snapshotKey,false);
  if(count($rows)!==1||!is_array($rows[0])||array_keys($rows[0])!==array_keys($plan['meta']))return new WP_Error('rate_generator_scoped_draft_reconciliation_required');
  $old=$rows[0];
  if(($old['_mad4b_package_scoped_rate_identity_v1']??null)!==$plan['meta']['_mad4b_package_scoped_rate_identity_v1']||($old['related_tour_id']??null)!==get_post_meta($id,'related_tour_id',true))return new WP_Error('rate_generator_scoped_draft_reconciliation_required');
  foreach($old as $key=>$value)if(get_post_meta($id,$key,false)!==[$value])return new WP_Error('rate_generator_scoped_draft_reconciliation_required');
  $new=$plan['meta'];$new['_mad4b_package_market_scope_v1']['rate_id']=$id;
  // Durable intent before the first mutation; interrupted writes remain held.
  $journal=['contract'=>'mad4b.scoped-rate-reconciliation.v1','old'=>$old,'new'=>$new,'target_fingerprint'=>$plan['fingerprint']];
  if(!add_post_meta($id,$journalKey,wp_slash($journal),true)||get_post_meta($id,$journalKey,false)!==[$journal])return new WP_Error('rate_generator_scoped_draft_journal_failed');
  foreach($new as $key=>$value){
   if(!self::scopedStoppedDraft($id)||get_post_meta($id,$key,false)!==[$old[$key]])return new WP_Error('rate_generator_scoped_draft_reconciliation_pending');
   if(is_array($value)?$value===$old[$key]:(string)$value===(string)$old[$key])continue;
   if(!update_post_meta($id,$key,wp_slash($value),$old[$key]))return new WP_Error('rate_generator_scoped_draft_reconciliation_pending');
  }
  $fresh=self::prepare($input);
  $actual=self::scopedDraftSnapshot($id,$plan['meta']);
  if(is_wp_error($fresh)||$fresh['fingerprint']!==$plan['fingerprint']||$fresh['meta']!==$plan['meta']||is_wp_error($actual)||!self::scopedStoppedDraft($id))return new WP_Error('rate_generator_scoped_draft_reconciliation_pending');
  if(!update_post_meta($id,$snapshotKey,wp_slash($actual),$old)||get_post_meta($id,$snapshotKey,false)!==[$actual])return new WP_Error('rate_generator_scoped_draft_reconciliation_pending');
  if(!delete_post_meta($id,$journalKey,$journal)||get_post_meta($id,$journalKey,false)!==[])return new WP_Error('rate_generator_scoped_draft_reconciliation_pending');
  return ['status'=>'reconciled','post_id'=>$id,'plan'=>$plan];
 }
 public static function create($input) {
  if(!(class_exists('MAD4B_Lifecycle_Access') && \MAD4B_Lifecycle_Access::can('commerce_manage_pricing')))return new WP_Error('rate_generator_permission_denied');
  if(!mad4b_rate_authoring_enabled())
   return new WP_Error('rate_generator_authoring_disabled');
  $plan=self::prepare($input);if(is_wp_error($plan))return $plan;
  $type=get_post_type_object($plan['post_type']);if(!current_user_can('edit_post',(int)$plan['parent_id'])||!$type||!current_user_can($type->cap->create_posts))return new WP_Error('rate_generator_object_permission_denied');
  // Unique wp_options key is an atomic mutex across PHP processes.
  // Locks never authorize publication; stale locks fail closed for operator review.
  $lockKey='shared_rate_generation_lock_'.($plan['parameters']['package_scoped_price']['scope_identity']??$plan['fingerprint']);
  $token=wp_generate_uuid4();
  if(!add_option($lockKey,['token'=>$token,'created_at'=>time()],'',false)){
   $held=get_option($lockKey);
   if(is_array($held)&&isset($held['created_at'])&&
      time()-(int)$held['created_at']>120)return new WP_Error('rate_generator_source_lock_stale');
   return new WP_Error('rate_generator_source_busy');
  }
  try {
  // Renew the package admission after native locking, before any reuse/write.
  if(($plan['kind']??'')==='tour' &&
     MAD4B_Package_Stage_Rate_Guard_V1::applies((int)$plan['parent_id'])){
    $proof=MAD4B_Package_Stage_Rate_Guard_V1::assertReady(
      (int)$plan['parent_id'],
      (int)($plan['parameters']['package_term_id']??0),
      (string)($plan['parameters']['valid_from']??''),
      (string)($plan['parameters']['valid_to']??''));
    if(is_wp_error($proof))return $proof;
    if(!is_string($plan['parameters']['package_stage_source_digest']??null) ||
       !hash_equals((string)$plan['parameters']['package_stage_source_digest'],
                    (string)($proof['source_digest']??'')))
      return new WP_Error('rate_generator_package_stage_source_changed');
  }
  if(isset($plan['parameters']['typed_stage_assignment'])||isset($plan['parameters']['package_scoped_price'])){
   $fresh=self::prepare($input);if(is_wp_error($fresh))return $fresh;
   if($fresh['fingerprint']!==$plan['fingerprint']||$fresh['meta']!==$plan['meta'])return new WP_Error('rate_generator_typed_assignment_changed');
  }
  if(isset($plan['parameters']['package_scoped_price'])){
   $scopeIdentity=$plan['parameters']['package_scoped_price']['scope_identity'];
   $scopeIds=get_posts(['post_type'=>'tour-rates','post_status'=>'any','numberposts'=>2,'suppress_filters'=>true,'fields'=>'ids','meta_key'=>'_mad4b_package_scoped_rate_identity_v1','meta_value'=>$scopeIdentity]);
   if(count($scopeIds)>1)return new WP_Error('rate_generator_duplicate_scoped_identity');
   if($scopeIds){
    $id=(int)$scopeIds[0];
    if(get_post_meta($id,'_mad4b_scoped_rate_reconciliation_pending_v1',false)!==[])return new WP_Error('rate_generator_scoped_draft_reconciliation_pending');
    if(get_post_meta($id,self::META,true)!==$plan['fingerprint'])return self::reconcileScopedDraft($id,$plan,$input);
   }
  }
  // Same input, same Rate; do not replicate CPT records on retries.
  $existing=get_posts(['post_type'=>$plan['post_type'],'post_status'=>'any','numberposts'=>2,
   'suppress_filters'=>true,'fields'=>'ids','meta_key'=>self::META,'meta_value'=>$plan['fingerprint']]);
  if(count($existing)>1)return new WP_Error('rate_generator_duplicate_fingerprint');
  if($existing){
   $found=(int)$existing[0];
   if(get_post_status($found)!=='draft')return new WP_Error('rate_generator_existing_rate_changed');
   if(isset($plan['parameters']['package_scoped_price'])&&!current_user_can('edit_post',$found))return new WP_Error('rate_generator_object_permission_denied');
   foreach($plan['meta'] as $k=>$v){
    if($k==='_mad4b_package_market_scope_v1'){
     $v['rate_id']=$found;
     if(get_post_meta($found,$k,false)!==[$v])return new WP_Error('rate_generator_scoped_price_readback_failed');
    }
    $current=get_post_meta($found,$k,true);
    if(is_array($v)||is_array($current)){
     if(wp_json_encode($current)!==wp_json_encode($v))return new WP_Error('rate_generator_existing_rate_modified');
    }elseif((string)$current!==(string)$v)return new WP_Error('rate_generator_existing_rate_modified');
   }
   if(!empty($plan['parameters']['season_term_id'])&&
      !has_term((int)$plan['parameters']['season_term_id'],'season',$found))
      return new WP_Error('rate_generator_existing_season_modified');
   if(isset($plan['parameters']['typed_stage_assignment'])&&get_post_meta($found,'_booking_experience_stay_stages_v1',false)!==[$plan['meta']['_booking_experience_stay_stages_v1']])return new WP_Error('rate_generator_typed_assignment_readback_failed');
   return ['status'=>'reused','post_id'=>$found,'plan'=>$plan];
  }
  $created=wp_insert_post(['post_type'=>$plan['post_type'],'post_title'=>$plan['post_title'],
   'post_status'=>'draft','post_author'=>get_current_user_id(),'meta_input'=>$plan['meta']],true);
  if(is_wp_error($created))return $created;
  if($plan['kind']==='tour'&&!empty($plan['parameters']['season_term_id'])){
   $assigned=wp_set_object_terms($created,[(int)$plan['parameters']['season_term_id']],'season',false);
   if(is_wp_error($assigned)||!has_term((int)$plan['parameters']['season_term_id'],'season',$created)){
    wp_delete_post($created,true);
    return new WP_Error('rate_generator_season_save_failed');
   }
  }
  if($plan['kind']==='tour'){
   $independent=($plan['parameters']['pricing_locale_mode']??'')==='independent';
   $parentLanguage=apply_filters('wpml_post_language_details',null,(int)$plan['parent_id']);
   $lang=$independent?$plan['parameters']['pricing_language']:
     (is_array($parentLanguage)?($parentLanguage['language_code']??null):null);
   // Both the inherited/default and override drafts belong to the selected
   // translated Tour; only override changes the price-provenance fingerprint.
   if(is_string($lang)&&preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/D',$lang)){
    do_action('wpml_set_element_language_details',[
     'element_id'=>(int)$created,'element_type'=>'post_tour-rates',
     'trid'=>false,'language_code'=>$lang,'source_language_code'=>null
    ]);
    $detail=apply_filters('wpml_post_language_details',null,(int)$created);
    if(!is_array($detail)||($detail['language_code']??'')!==$lang){
     wp_delete_post($created,true);
     return new WP_Error('rate_generator_locale_binding_failed');
    }
   }elseif($independent){
    wp_delete_post($created,true);
    return new WP_Error('rate_generator_parent_language_unverified');
   }
   // WordPress/WPML can remap the linked parent on insert. Rebind once,
   // then validate for both modes; do not touch source price or other Rates.
   if((int)get_post_meta($created,'related_tour_id',true)!==(int)$plan['parent_id'])
     update_post_meta($created,'related_tour_id',(int)$plan['parent_id']);
   if((int)get_post_meta($created,'related_tour_id',true)!==(int)$plan['parent_id']){
    wp_delete_post($created,true);
    return new WP_Error('rate_generator_locale_parent_binding_failed');
   }
  }
  if(get_post_type($created)!==$plan['post_type']||get_post_status($created)!=='draft'||
     get_post_meta($created,self::META,true)!==$plan['fingerprint']){
   wp_delete_post($created,true);
   return new WP_Error('rate_generator_storage_readback_failed');
  }
  if(isset($plan['parameters']['typed_stage_assignment'])){
   $rows=get_post_meta($created,'_booking_experience_stay_stages_v1',false);
   if($rows!==[$plan['meta']['_booking_experience_stay_stages_v1']]||(string)get_post_meta($created,'stop_sale',true)!=='1'||(string)get_post_meta($created,'avilabile_status',true)!=='0'){
    wp_delete_post($created,true);return new WP_Error('rate_generator_typed_assignment_readback_failed');
   }
  }
  if(isset($plan['parameters']['package_scoped_price'])){
   $scope=$plan['meta']['_mad4b_package_market_scope_v1'];$scope['rate_id']=(int)$created;
   // The insert already has a restrictive marker; until the actual ID is bound,
   // Booking v2 rejects it. Never leave a priced draft without a valid marker.
   update_post_meta($created,'_mad4b_package_market_scope_v1',$scope);
   $fresh=self::prepare($input);
   if(is_wp_error($fresh)||$fresh['fingerprint']!==$plan['fingerprint']||$fresh['meta']!==$plan['meta']||get_post_meta($created,'_mad4b_package_market_scope_v1',false)!==[$scope]||(string)get_post_meta($created,'stop_sale',true)!=='1'||(string)get_post_meta($created,'avilabile_status',true)!=='0'||get_post_status($created)!=='draft'){
    wp_delete_post($created,true);return new WP_Error('rate_generator_scoped_price_readback_failed');
   }
   foreach($plan['meta'] as $k=>$v){
    if($k==='_mad4b_package_market_scope_v1')$v=$scope;
    $actual=get_post_meta($created,$k,true);
    if(is_array($v)?$actual!==$v:(string)$actual!==(string)$v){wp_delete_post($created,true);return new WP_Error('rate_generator_scoped_price_readback_failed');}
   }
   $snapshot=self::scopedDraftSnapshot((int)$created,$plan['meta']);
   if(is_wp_error($snapshot)||!add_post_meta($created,'_mad4b_scoped_rate_owned_snapshot_v1',wp_slash($snapshot),true)||get_post_meta($created,'_mad4b_scoped_rate_owned_snapshot_v1',false)!==[$snapshot]){
    wp_delete_post($created,true);return new WP_Error('rate_generator_scoped_draft_snapshot_failed');
   }
  }
  return ['status'=>'created','post_id'=>(int)$created,'plan'=>$plan];
  } finally {
   $held=get_option($lockKey);
   if(is_array($held)&&($held['token']??null)===$token)delete_option($lockKey);
  }
 }
}
