<?php
/**
 * Portable dynamic pricing market authority. Country and nationality are
 * separate, site-approved/evidence-bound claims, never IP based.
 *
 * Rules belong to WooCommerce Booking Experience; MAD4B remains the ONLY
 * Market Profile approval authority. Do not infer money from a switcher.
 */
if(!defined('ABSPATH'))return;

function shared_product_market_price_rules() {
 $rules=get_option('booking_experience_market_price_rules_v1',[]);
 return is_array($rules)?$rules:[];
}
function shared_product_market_current_context(){
 $empty=['status'=>'no_explicit_approved_market','profile_id'=>null,'country'=>null,
  'language'=>null,'nationality'=>null,'source'=>'none','nationality_source'=>'none'];
 if(!class_exists('MAD4B_SCP_Market_Profiles')||!class_exists('MAD4B_SCP_Market_Context'))return $empty;
 $context=MAD4B_SCP_Market_Context::current();
 $valid_sources=['explicit_woocommerce_session','approved_geo_country_default','approved_country_selection_default',
  'approved_unique_language_default','approved_configured_language_default',
  'approved_saved_billing_country_default'];
 if(!is_array($context)||!in_array($context['selected_source']??'', $valid_sources,true))return $empty;
 $market=$context['selected_market']??null;
 if(!is_array($market)||!isset($market['profile_id']))return $empty;
 $approved=MAD4B_SCP_Market_Profiles::approved((string)$market['profile_id']);
 if(!$approved || ($context['language']??'')!==$approved['language']
   ||($market['site_uuid']??'')!==$approved['site_uuid']
   ||($market['revision']??null)!==$approved['revision'])return $empty;
 // A manually chosen country must not disagree with an approved Market Profile.
 if(class_exists('MAD4B_Country_Switcher')){
  $selected=MAD4B_Country_Switcher::saved_country();
  if($selected!=='' && $selected!==$approved['country'])return $empty+['reason'=>'country_profile_mismatch'];
 }
 $nationality='';
 if(class_exists('ETG_Traveller_Nationality_Switcher')){
  $raw=ETG_Traveller_Nationality_Switcher::selected();
  if($raw!=='' && is_string($raw))$nationality=ETG_Traveller_Nationality_Switcher::valid($raw);
 }
 $automatic=($context['selected_source']??'')!=='explicit_woocommerce_session';
 if($automatic && empty($context['auto_approved']))return $empty;
 return ['status'=>$automatic?'auto_matched_site_approved_market':'explicit_site_approved_market',
  'profile_id'=>$approved['profile_id'],
  'profile_revision'=>$approved['revision'],'site_uuid'=>$approved['site_uuid'],
  'country'=>$approved['country'],'language'=>$approved['language'],
  'nationality'=>$nationality?:null,'source'=>$context['selected_source'],
  'nationality_source'=>$nationality?'self_declared_signed_preference':'none'];
}

function shared_product_market_rule_validate($row){
 if(!is_array($row)||array_diff(array_keys($row),[
  'enabled','target_id','profile_id','nationality','percent','currency','note','post_type','profile_revision'
 ]))return new WP_Error('market_rule_invalid_fields');
 $enabled=in_array($row['enabled']??false,[true,1,'1','on','yes'],true);
 $id=filter_var($row['target_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($id===false||$id===null)return new WP_Error('market_rule_target_invalid');
 $type=get_post_type((int)$id);
 if(!$type||get_post_status($id)!=='publish')return new WP_Error('market_rule_product_missing');
 $accepted=['product','tours-and-activities','tour-rates'];
 if(function_exists('BookingExperience\booking_experience_managed_types'))
  $accepted=array_values(array_unique(array_merge($accepted,BookingExperience\booking_experience_managed_types())));
 $accepted=apply_filters('shared_product_market_supported_post_types',$accepted);
 if(!is_array($accepted)||!in_array($type,$accepted,true))return new WP_Error('market_rule_unmanaged_type');
 if(in_array($type,['properties','property-rates'],true)){
  // The native Accommodation Booking Core validates all stay eligibility and
  // computes money only from a published Property Rate. Never substitute the
  // editorial Property price fields or a Woo product price for its quote.
  if(!function_exists('abk_accommodation_shadow_quote')||!function_exists('abk_meta'))
   return new WP_Error('market_rule_accommodation_provider_unavailable');
  if($type==='properties'){
   // A published Property without a real Accommodation Rate is not a price source.
   $rates=get_posts(['post_type'=>'property-rates','post_status'=>'publish',
    'fields'=>'ids','posts_per_page'=>1,
    'meta_query'=>[['key'=>'prop_related_property_id','value'=>(string)$id,'compare'=>'=']]]);
   if(!$rates)return new WP_Error('market_rule_cpt_price_source_unavailable');
  }
  if($type==='property-rates'){
   $parent=absint(abk_meta($id,'related_property'));
   $unit=absint(abk_meta($id,'related_unit'));
   $amount=abk_meta($id,'base_amount');$cur=(string)abk_meta($id,'currency');
   if(get_post_type($parent)!=='properties'||get_post_status($parent)!=='publish'||
      get_post_type($unit)!=='units'||get_post_status($unit)!=='publish'||
      !is_numeric($amount)||(float)$amount<=0||!preg_match('/^[A-Z]{3}$/D',$cur))
    return new WP_Error('market_rule_accommodation_rate_not_certified');
  }
 }elseif($type==='transportations'){
  // Native transport CPT rates need a revision-pinned approved price source;
  // an indicative trans_start_price is not sale authority.
  $rates=function_exists('BookingExperience\\transport_rate_candidates')
   ?\BookingExperience\transport_rate_candidates($id):[];
  $approved=false;
  if($rates){foreach($rates as $rate)
   if(\BookingExperience\transport_rate_approval_verified($rate->ID)){$approved=true;break;}
  }else $approved=function_exists('BookingExperience\\transport_price_approval_verified')&&
   \BookingExperience\transport_price_approval_verified($id);
  if(!$approved)return new WP_Error('market_rule_transport_approval_missing_or_stale');
 }elseif(!in_array($type,['product','tours-and-activities','tour-rates'],true)){
  $mapped=class_exists('TinySolutions\cptwooint\Helpers\Fns') &&
    TinySolutions\cptwooint\Helpers\Fns::is_supported($type);
  $wc=$mapped&&function_exists('wc_get_product')?wc_get_product((int)$id):null;
  if(!$wc instanceof WC_Product||!is_numeric($wc->get_price())||(float)$wc->get_price()<=0)
   return new WP_Error('market_rule_cpt_price_source_unavailable');
 }
 $profile=sanitize_key((string)($row['profile_id']??''));
 if(!$profile||!class_exists('MAD4B_SCP_Market_Profiles'))return new WP_Error('market_rule_profile_missing');
 $approved=MAD4B_SCP_Market_Profiles::approved($profile);
 if(!$approved)return new WP_Error('market_rule_profile_not_approved');
 if(isset($row['profile_revision']) && $row['profile_revision']!==$approved['revision'])return new WP_Error('market_rule_approval_revision_changed');
 if(isset($row['post_type']) && $row['post_type']!==$type)return new WP_Error('market_rule_target_type_changed');
 $nationality=$row['nationality']??'';
 if(!is_string($nationality))return new WP_Error('market_rule_nationality_invalid');
 $nationality=strtoupper(trim($nationality));
 if($nationality!=='' && (!class_exists('ETG_Traveller_Nationality_Switcher') ||
   ETG_Traveller_Nationality_Switcher::valid($nationality)!==$nationality))
   return new WP_Error('market_rule_nationality_invalid');
 $pct=$row['percent']??null;
 if(!is_numeric($pct)||!is_finite((float)$pct)||(float)$pct<=0||(float)$pct>300)
   return new WP_Error('market_rule_percent_invalid');
 $currency=(string)($row['currency']??'');
 // No new currency authority: WCML/Price Presenter retains conversion.
 if($currency!=='' && (!preg_match('/^[A-Z]{3}$/D',$currency)||$currency!==''))
  return new WP_Error('market_rule_currency_must_inherit');
 return ['enabled'=>$enabled,'target_id'=>(int)$id,'post_type'=>$type,
  'profile_id'=>$profile,'profile_revision'=>$approved['revision'],
  'nationality'=>$nationality,'percent'=>round((float)$pct,2),
  'currency'=>'','note'=>sanitize_text_field((string)($row['note']??''))];
}
function shared_product_market_rules_validate($rows){
 if(!is_array($rows)||count($rows)>100)return new WP_Error('market_rules_invalid_list');
 $result=[];$keys=[];
 foreach($rows as $row){
  $r=shared_product_market_rule_validate($row);
  if(is_wp_error($r))return $r;
  $key=$r['target_id'].'/'.$r['profile_id'].'/'.$r['nationality'];
  if(isset($keys[$key]))return new WP_Error('market_rule_duplicate_target_profile_nationality');
  $keys[$key]=true;$result[]=$r;
 }
 return $result;
}

/** Resolve a single product-specific Market policy; Rate supersedes Tour. */
function shared_product_market_price_apply($tour_or_product,$rate,$base_amount,$currency,$context=null,$traveler_count=1,$price_reference=null){
 if(!is_numeric($base_amount)||!is_finite((float)$base_amount)||(float)$base_amount<=0)
   return new WP_Error('market_base_amount_invalid');
 if(!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency))
   return new WP_Error('market_price_currency_invalid');
 $context=is_array($context)?$context:shared_product_market_current_context();
 if(!in_array($context['status']??'', ['explicit_site_approved_market','auto_matched_site_approved_market'],true))
   return ['status'=>'no_explicit_approved_market','amount'=>round((float)$base_amount,2),'applied'=>false];
 $id=sanitize_key((string)($context['profile_id']??''));
 $approved=class_exists('MAD4B_SCP_Market_Profiles')?MAD4B_SCP_Market_Profiles::approved($id):[];
 if(!$approved || $approved['revision']!==($context['profile_revision']??null)
  || $approved['site_uuid']!==($context['site_uuid']??null)
  || $approved['country']!==($context['country']??null)
  || $approved['language']!==($context['language']??null))
   return new WP_Error('market_context_unapproved_or_stale');
 if($rate!==null && get_post_type((int)$rate)==='transport-rates'){
  $override=apply_filters('shared_product_market/transport_override',null,[
   'transport_id'=>(int)$tour_or_product,'rate_id'=>(int)$rate,
   'base_amount'=>(float)$base_amount,'currency'=>$currency,
   'market_context'=>$context,'traveller_count'=>$traveler_count,
   'price_reference'=>$price_reference]);
  if(is_wp_error($override))return $override;
  if(is_array($override)){
   if(!isset($override['amount'],$override['applied'])||
      !is_numeric($override['amount'])||(float)$override['amount']<=0||
      !is_bool($override['applied'])||($override['checkout_ready']??null)!==false)
     return new WP_Error('transport_market_override_invalid');
   return $override;
  }
 }
 if($rate!==null && get_post_type((int)$rate)==='property-rates'){
  $override=apply_filters('shared_product_market/accommodation_override',null,[
   'property_id'=>(int)$tour_or_product,'rate_id'=>(int)$rate,
   'base_amount'=>(float)$base_amount,'currency'=>$currency,
   'market_context'=>$context,'traveller_count'=>$traveler_count,
   'price_reference'=>$price_reference,
  ]);
  if(is_wp_error($override))return $override;
  if(is_array($override)){
   if(!isset($override['amount'],$override['applied'])||
      !is_numeric($override['amount'])||(float)$override['amount']<=0||
      !is_bool($override['applied'])||
      ($override['checkout_ready']??null)!==false)
     return new WP_Error('property_market_override_contract_invalid');
   return $override;
  }
 }
 $source_ids=[];
 if($rate!==null)$source_ids[]=(int)$rate;
 $source_ids[]=(int)$tour_or_product;
 foreach(array_unique($source_ids) as $target){
  $matched=[];
  foreach(shared_product_market_price_rules() as $row){
   $r=shared_product_market_rule_validate($row);
   // Stale/unapproved persisted rules are never used to price.
   if(is_wp_error($r)||!$r['enabled']||$r['target_id']!==$target||$r['profile_id']!==$id)continue;
   if($r['nationality']!==''){
    $source=$context['nationality_source']??'none';
    $verified_source=is_int($traveler_count)&&$traveler_count>0&&
     ($traveler_count===1?in_array($source,['self_declared_passenger_list',
      'self_declared_passenger_list_all_same'],true):$source==='self_declared_passenger_list_all_same');
    if(!$verified_source)continue;
    if($r['nationality']!==($context['nationality']??''))continue;
   }
   $matched[]=$r;
  }
  if(!$matched)continue;
  usort($matched,static fn($a,$b)=>(int)($b['nationality']!=='')<=>(int)($a['nationality']!==''));
  if(count($matched)>1&&($matched[0]['nationality']!=='' )===($matched[1]['nationality']!=='' ))
   return new WP_Error('market_rules_ambiguous');
  $rule=$matched[0];
  $final=round((float)$base_amount*$rule['percent']/100,2);
  return ['status'=>'approved_market_rule_applied','applied'=>true,'amount'=>$final,
   'receipt'=>['target_id'=>$target,'target_type'=>$rule['post_type'],
    'market_profile_id'=>$id,'market_revision'=>$approved['revision'],
    'market_country'=>$approved['country'],'market_language'=>$approved['language'],
    'nationality_scope'=>$rule['nationality']?:'any',
    'market_selection_source'=>$context['source']??'none',
    'market_auto_matched'=>($context['status']==='auto_matched_site_approved_market'),
    'nationality_source'=>$context['nationality_source']??'none',
    'percent'=>$rule['percent'],'base_amount'=>round((float)$base_amount,2),
    'adjusted_amount'=>$final,'currency'=>$currency,
    'status'=>'preview_only_requires_commercial_certification']];
 }
 return ['status'=>'no_market_rule_for_profile','amount'=>round((float)$base_amount,2),'applied'=>false,
  'market_profile_id'=>$id];
}


/** Read-only commercial scenario, not an assertion of actual passenger identity. */
function shared_product_market_composed_net_review(int $tour,?int $rate,string $profile,string $nationality,int $adults,int $net_minor,string $currency):array|WP_Error {
 if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('market_composed_net_review_forbidden');
 if(!in_array($adults,[1,2,3],true)||$net_minor<1||$net_minor>1000000000||!in_array($currency,['USD','EUR','EGP','GBP'],true)||!preg_match('/^[A-Z]{2}$/D',$nationality)||!preg_match('/^[a-z0-9_-]{1,100}$/D',$profile)||!class_exists('MAD4B_SCP_Market_Profiles')||!class_exists('ETG_Traveller_Nationality_Switcher')||ETG_Traveller_Nationality_Switcher::valid($nationality)!==$nationality)return new WP_Error('market_composed_net_scope_invalid');
 if($rate!==null&&($rate<1||get_post_type($rate)!=='tour-rates'||get_post_status($rate)!=='publish'||!current_user_can('edit_post',$rate)||(string)get_post_meta($rate,'related_tour_id',true)!==(string)$tour))return new WP_Error('market_composed_net_rate_scope_invalid');
 $p=MAD4B_SCP_Market_Profiles::approved($profile);
 if(!$p||($p['profile_id']??null)!==$profile||($p['authority_status']??null)!=='site_approved')return new WP_Error('market_composed_net_profile_not_approved');
 $context=['status'=>'explicit_site_approved_market','profile_id'=>$profile,'profile_revision'=>$p['revision'],'site_uuid'=>$p['site_uuid'],'country'=>$p['country'],'language'=>$p['language'],'nationality'=>$nationality,'source'=>'commercial_cost_review_scenario','nationality_source'=>$adults===1?'self_declared_passenger_list':'self_declared_passenger_list_all_same'];
 $rules=shared_product_market_price_rules();
 $r=shared_product_market_price_apply($tour,$rate,$net_minor/100,$currency,$context,$adults);
 if(is_wp_error($r))return $r;
 $receipt=$r['receipt']??[];
 if(($r['applied']??false)!==true||($receipt['nationality_scope']??null)!==$nationality||($receipt['market_profile_id']??null)!==$profile||($receipt['market_revision']??null)!==$p['revision'])return new WP_Error('market_composed_net_exact_rule_required');
 if((float)($receipt['percent']??0)!==100.0||(int)round((float)$r['amount']*100)!==$net_minor)return new WP_Error('market_composed_net_adjustment_requires_recomposition');
 if($rules!==shared_product_market_price_rules()||$p!==MAD4B_SCP_Market_Profiles::approved($profile))return new WP_Error('market_composed_net_source_changed');
 return ['contract'=>'mad4b.package-market-net-scenario.v1','tour_id'=>$tour,'rate_id'=>$rate,'profile_id'=>$profile,'profile_revision'=>$p['revision'],'site_uuid'=>$p['site_uuid'],'market_country'=>$p['country'],'market_language'=>$p['language'],'nationality'=>$nationality,'adults'=>$adults,'currency'=>$currency,'cohort_net_minor'=>$net_minor,'market_rule_target_id'=>$receipt['target_id'],'market_rule_sha256'=>hash('sha256',wp_json_encode([$p,$receipt,$rules])),'market_policy_matches'=>true,'scenario_only'=>true,'actual_passports_verified'=>false,'rate_generation_ready'=>false,'checkout_ready'=>false];
}


/** Restriction-only scope for a future composed Rate; absence preserves legacy Rates.
 * This is not a commercial approval or a writer. The caller supplies validated
 * Booking v2 context and the actual server-side Market Profile, not client claims.
 */
function shared_product_package_market_scope_review(int $rate,array $booking,array $market):array|WP_Error {
 if(get_post_meta($rate,'_mad4b_scoped_rate_reconciliation_pending_v1',false)!==[])return new WP_Error('booking_v2_package_market_reconciliation_pending');
 $rows=get_post_meta($rate,'_mad4b_package_market_scope_v1',false);
 if($rows===[])return ['restricted'=>false];
 if(!is_array($rows)||count($rows)!==1||!is_array($rows[0]))return new WP_Error('booking_v2_package_market_scope_invalid');
 $s=$rows[0];
 $required=['contract','rate_id','tour_id','package_id','departure','market_profile_id','profile_revision','site_uuid','nationality','currency','net_person_minor','candidate_sha256','expires_epoch'];
 if(array_diff(array_keys($s),$required)||array_diff($required,array_keys($s))||$s['contract']!=='mad4b.package-market-rate-scope.v1'||$s['rate_id']!==$rate||!is_int($s['tour_id'])||$s['tour_id']<1||!is_int($s['package_id'])||$s['package_id']<1||!is_string($s['departure'])||!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$s['departure'])||!is_string($s['market_profile_id'])||!preg_match('/^[a-z0-9_-]{1,100}$/D',$s['market_profile_id'])||!is_int($s['profile_revision'])||$s['profile_revision']<1||!is_string($s['site_uuid'])||$s['site_uuid']===''||!is_string($s['nationality'])||!preg_match('/^[A-Z]{2}$/D',$s['nationality'])||!in_array($s['currency'],['USD','EGP','EUR','GBP'],true)||!is_string($s['candidate_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$s['candidate_sha256'])||!is_int($s['expires_epoch'])||$s['expires_epoch']<=time())return new WP_Error('booking_v2_package_market_scope_invalid_or_expired');
 $prices=$s['net_person_minor'];
 if(!is_array($prices)||count($prices)!==3||array_diff(array_keys($prices),['single','double','triple']))return new WP_Error('booking_v2_package_market_prices_invalid');
 foreach($prices as $price)if(!is_int($price)||$price<1||$price>1000000000)return new WP_Error('booking_v2_package_market_prices_invalid');
 if(get_post_type($rate)!=='tour-rates'||get_post_status($rate)!=='publish'||(string)get_post_meta($rate,'related_tour_id',true)!==(string)$s['tour_id']||(string)get_post_meta($rate,'related_package_term_id',true)!==(string)$s['package_id'])return new WP_Error('booking_v2_package_market_rate_scope_changed');
 if(($booking['tour_id']??null)!==$s['tour_id']||($booking['travel_date']??null)!==$s['departure']||($booking['selections']['package_term_id']??null)!==$s['package_id'])return new WP_Error('booking_v2_package_market_departure_or_tier_mismatch');
 if(!in_array($booking['booking_intent']??null,['quote','inquiry'],true))return new WP_Error('booking_v2_package_market_booking_not_certified');
 $count=$booking['quantities']['persons']??null;$occupancy=$booking['occupancy']??null;
 if(!is_int($count)||!in_array($count,[1,2,3],true)||$occupancy!==[1=>'single',2=>'double',3=>'triple'][$count]||array_diff(array_keys($booking['quantities']),['persons']))return new WP_Error('booking_v2_package_market_occupancy_mismatch');
 $age=$booking['age_policy_receipt']??null;
 if(!is_array($age)||($age['children']??null)!==0||($age['infants']??null)!==0||($age['stay_children']??null)!==0||($age['product_id']??null)!==$s['tour_id']||($age['rate_id']??null)!==$rate||($age['age_pricing_status']??null)!=='not_required')return new WP_Error('booking_v2_package_market_adult_scope_required');
 $passports=$booking['traveller_nationalities']??null;
 if(($booking['explicit_passport_list']??false)!==true||!is_array($passports)||!array_is_list($passports)||count($passports)!==$count||array_unique($passports)!==[$s['nationality']])return new WP_Error('booking_v2_package_market_nationality_mismatch');
 if(!in_array($market['status']??null,['explicit_site_approved_market','auto_matched_site_approved_market'],true)||($market['profile_id']??null)!==$s['market_profile_id']||($market['profile_revision']??null)!==$s['profile_revision']||($market['site_uuid']??null)!==$s['site_uuid'])return new WP_Error('booking_v2_package_market_profile_mismatch');
 if(!empty($booking['extras'])||!empty($booking['package_pricing_apply'])||!empty($booking['tier_id'])||array_diff(array_keys($booking['selections']),['package_term_id','season_term_id']))return new WP_Error('booking_v2_package_market_additional_scope_unqualified');
 $market['nationality']=$s['nationality'];$market['nationality_source']=$count===1?'self_declared_passenger_list':'self_declared_passenger_list_all_same';
 $net=$prices[$occupancy]*$count;
 $native=shared_product_market_price_apply($s['tour_id'],$rate,$net/100,$s['currency'],$market,$count);
 if(is_wp_error($native))return $native;
 $receipt=$native['receipt']??[];
 if(($native['applied']??false)!==true||($receipt['nationality_scope']??null)!==$s['nationality']||($receipt['market_profile_id']??null)!==$s['market_profile_id']||($receipt['market_revision']??null)!==$s['profile_revision']||(float)($receipt['percent']??0)!==100.0||(int)round((float)$native['amount']*100)!==$net)return new WP_Error('booking_v2_package_market_rule_changed');
 return ['restricted'=>true,'scope_sha256'=>hash('sha256',wp_json_encode($s)),'candidate_sha256'=>$s['candidate_sha256'],'market_profile_id'=>$s['market_profile_id'],'nationality'=>$s['nationality'],'currency'=>$s['currency'],'net_minor'=>$net,'checkout_ready'=>false];
}
/** Reject price changes from native strategy, rounding, FX or later modifiers. */
function shared_product_package_market_quote_review(array $scope,array $quote):array|WP_Error {
 if(($scope['restricted']??false)!==true)return $quote;
 $amount=$quote['total']??null;$lines=$quote['lines']??null;
 if(($quote['currency']??null)!==$scope['currency']||!is_numeric($amount)||!is_finite((float)$amount)||(int)round((float)$amount*100)!==$scope['net_minor']||!is_array($lines)||count($lines)!==1||($lines[0]['kind']??null)!=='base'||!is_numeric($lines[0]['amount']??null)||(int)round((float)$lines[0]['amount']*100)!==$scope['net_minor']||($quote['checkout_ready']??null)!==false)return new WP_Error('booking_v2_package_market_composed_price_changed');
 $quote['package_market_scope_review']=$scope;
 return $quote;
}
