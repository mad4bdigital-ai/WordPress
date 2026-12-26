<?php
/** Native Tour Rate planning: partial evidence, existing Rate owner and MAD4B readiness. */
defined('ABSPATH')||exit;
final class MAD4B_Rate_Planner {
 const SOURCE='mad4b-rate-planner';
 const TYPE='mad4b_rate_plan';
 private static bool $writing=false;
 private static array $registeredAbilities=[];
 /** Read-only component coverage; unknown costs are never counted as zero. */
 public static function componentCostCoverage(array $components):array {
  $known=[];$missing=[];$currencies=[];
  foreach($components as $index=>$component){
   $component=is_array($component)?$component:[];
   $key=(string)($component['key']??$index);
   if(array_key_exists($key,$known)||in_array($key,$missing,true)){
    $base=$key;$key.='#'.$index;
    while(array_key_exists($key,$known)||in_array($key,$missing,true))$key.='#'.$index;
   }
   $amount=$component['cost']??null;
   $currency=$component['currency']??null;
   if(!is_scalar($amount)||is_bool($amount)||!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/D',(string)$amount)||
      !is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency)){
    $missing[]=$key;continue;
   }
   $known[$key]=['cost'=>(string)$amount,'currency'=>$currency];
   $currencies[$currency]=true;
  }
  $subtotal=null;
  if(count($currencies)===1&&$known){
   $minor=0;
   foreach($known as $row){
    $parts=explode('.',$row['cost'],2);
    // Stay within the downstream company-profit preview's minor-unit bound.
    if(strlen($parts[0])>7){$minor=null;break;}
    $itemMinor=(int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
    if($itemMinor>1000000000-$minor){$minor=null;break;}
    $minor+=$itemMinor;
   }
   if($minor!==null)$subtotal=number_format($minor/100,2,'.','');
  }
  $status=!$known?'no_known_costs':(count($currencies)>1?'mixed_currencies':($subtotal===null?'cost_out_of_range':($missing?'partial_costs':'all_referenced_costs_known')));
  return ['contract'=>'mad4b.component-cost-coverage.v1',
   'status'=>$status,
   'known_cost_subtotal'=>$subtotal,
   'known'=>$known,'missing'=>$missing,'known_count'=>count($known),
   'total_count'=>count($components),'complete'=>count($components)>0&&count($missing)===0&&$subtotal!==null,
   'single_currency'=>count($currencies)===1?array_key_first($currencies):null,
   'display_estimate_only'=>true,
   'checkout_ready'=>false];
 }
 /** Both hotels and Nile cruises are accommodation; their cost engines differ. */
 public static function accommodationStageKind(string $kind):bool {
  return in_array($kind,['hotel','cruise'],true);
 }
 /** Only hotel lodging stages may consume the hotel-night cost normalization. */
 public static function hotelStayStageEligible(string $kind,string $postType,string $priceUnit,bool $receiptQualified):bool {
  return self::accommodationStageKind($kind)&&$kind==='hotel'&&$postType==='property-rates'&&$receiptQualified&&
   in_array($priceUnit,['per_stay','per_room_night','per_person_night','per_person'],true);
 }
 /** Normalize one verified hotel rate for a double-occupancy stay. */
 public static function stageStayCost($amount,string $unit,int $nights):?string {
  if(!is_scalar($amount)||is_bool($amount)||!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/D',(string)$amount)||$nights<1||$nights>90)return null;
  $factor=match($unit){'per_stay'=>1,'per_room_night'=>$nights,'per_person_night'=>$nights*2,'per_person'=>2,default=>0};
  if(!$factor)return null;
  $parts=explode('.',(string)$amount,2);
  if(strlen($parts[0])>7)return null;
  $minor=((int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0'))*$factor;
  return $minor>0&&$minor<=1000000000?number_format($minor/100,2,'.',''):null;
 }
 /** Apply the existing company profit preview to known costs only. */
 public static function partialCostPricePreview(array $coverage):array {
  $result=['status'=>'unavailable','amount'=>null,'currency'=>null,
   'partial'=>true,'checkout_ready'=>false,'commercial_approved'=>false];
  $subtotal=$coverage['known_cost_subtotal']??null;
  if(($coverage['status']??'')==='mixed_currencies'){$result['status']='mixed_currencies';return $result;}
  if(($coverage['status']??'')==='cost_out_of_range'){$result['status']='cost_out_of_range';return $result;}
  $currency=$coverage['single_currency']??null;
  if(!is_string($subtotal)||!is_string($currency)||
     !preg_match('/^[0-9]+\.[0-9]{2}$/D',$subtotal)||
     !preg_match('/^[A-Z]{3}$/D',$currency))return $result;
  if(!class_exists('MAD4B_Company_Global_Profit_V1',false)||
     !is_callable(['MAD4B_Company_Global_Profit_V1','preview'])){
   $result['status']='profit_provider_missing';return $result;
  }
  $parts=explode('.',$subtotal,2);
  if(strlen($parts[0])>7){$result['status']='cost_out_of_range';return $result;}
  $minor=(int)$parts[0]*100+(int)$parts[1];
  if($minor<1||$minor>1000000000){$result['status']='cost_out_of_range';return $result;}
  $quote=MAD4B_Company_Global_Profit_V1::preview($minor,$currency);
  if(is_wp_error($quote)){$result['status']=$quote->get_error_code();return $result;}
  $selling=$quote['indicative_selling_price_minor']??null;
  if(!is_int($selling)||$selling<1){$result['status']='profit_preview_amount_missing';return $result;}
  $result['status']='estimated_from_known_costs';
  $result['amount']=number_format($selling/100,2,'.','');
  $result['currency']=$currency;
  $result['company_profit_preview']=$quote;
  $result['partial']=empty($coverage['complete'])||empty($coverage['package_cost_complete']);
  return $result;
 }
 public static function allowed():bool {if(get_current_user_id()&&get_user_meta(get_current_user_id(),'mad4b_company_suspension_v1',true))return false;return class_exists('MAD4B_Lifecycle_Access')&&MAD4B_Lifecycle_Access::can('commerce_manage_pricing');}
 private static function date($v):bool {if(!is_string($v)||!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$v))return false;$d=is_string($v)?DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('UTC')):false;return $d&&$d->format('Y-m-d')===$v;}
 public static function canonical(int $id,string $type):int {return (int)apply_filters('wpml_object_id',$id,$type,true,apply_filters('wpml_default_language',null));}
 private static function terms(int $id,string $tax):array {$r=wp_get_object_terms($id,$tax,['fields'=>'ids']);if(is_wp_error($r))return [];return array_values(array_unique(array_map(static fn($v)=>self::canonical((int)$v,$tax),$r)));}
 public static function options(array $o):array|WP_Error {
  if(array_diff(array_keys($o),['tour_ids','from','to','locale_mode','auto_recheck','accommodation']))return new WP_Error('rate_plan_unknown_option');
  if(!self::date($o['from']??null)||!self::date($o['to']??null)||$o['from']>$o['to'])return new WP_Error('rate_plan_period_invalid');
  if(isset($o['auto_recheck'])&&!is_bool($o['auto_recheck']))return new WP_Error('rate_plan_auto_recheck_invalid');
  $ids=$o['tour_ids']??[];if(!is_array($ids))return new WP_Error('rate_plan_ids_invalid');
  foreach($ids as $id)if(!is_scalar($id)||!ctype_digit((string)$id)||(int)$id<1)return new WP_Error('rate_plan_ids_invalid');
  $ids=array_values(array_unique(array_map('intval',$ids)));sort($ids);
  $stay=$o['accommodation']??'auto';if(!in_array($stay,['auto','include','exclude'],true))return new WP_Error('rate_plan_accommodation_invalid');
  $locale=$o['locale_mode']??'inherit';if(!in_array($locale,['inherit','independent'],true))return new WP_Error('rate_plan_locale_invalid');
  return ['tour_ids'=>$ids,'from'=>$o['from'],'to'=>$o['to'],'locale_mode'=>$locale,'auto_recheck'=>!empty($o['auto_recheck']),'accommodation'=>$stay];
 }
 private static function issue(array &$plan,int $tour,string $reason,string $label,string $context,string $group='pricing',string $severity='high',?string $variant=null):void {
  $code='rate_plan_'.sanitize_key($reason).'_'.substr(hash('sha256',$context),0,12);$id=hash('sha256',get_current_blog_id().'|tours-and-activities|'.$tour.'|'.$code);
  if(!isset($plan['issues'][$id]))$plan['issues'][$id]=['id'=>$id,'post_type'=>'tours-and-activities','object_id'=>$tour,'code'=>$code,'severity'=>$severity,'label'=>mb_substr($label,0,230),'source'=>self::SOURCE,'source_evidence'=>['planner_scope'=>$plan['scope'],'reason'=>$reason,'owner_group'=>$group,'fix_url'=>get_edit_post_link($tour,'raw'),'variant_keys'=>[]]];
  if($variant)$plan['issues'][$id]['source_evidence']['variant_keys'][]=$variant;
 }
 private static function windows(array $seasons,array $o):array {
  if(!$seasons)return [['season_id'=>0,'from'=>$o['from'],'to'=>$o['to'],'evidence'=>'explicit_period_no_season']];$rows=[];
  foreach($seasons as $sid){if(get_term_meta($sid,'season_enabled',true)!=='1')continue;$mode=(string)get_term_meta($sid,'season_mode',true);if($mode!==''&&$mode!=='travel')continue;
   $sm=(int)get_term_meta($sid,'season_start_month',true);$sd=(int)get_term_meta($sid,'season_start_day',true);$em=(int)get_term_meta($sid,'season_end_month',true);$ed=(int)get_term_meta($sid,'season_end_day',true);$cross=get_term_meta($sid,'season_cross_year',true)==='1';
   for($y=(int)substr($o['from'],0,4)-1;$y<=(int)substr($o['to'],0,4);$y++){if(!checkdate($sm,$sd,$y)||!checkdate($em,$ed,$y+($cross?1:0)))continue;$a=sprintf('%04d-%02d-%02d',$y,$sm,$sd);$b=sprintf('%04d-%02d-%02d',$y+($cross?1:0),$em,$ed);$a=max($a,$o['from']);$b=min($b,$o['to']);if($a<=$b)$rows[]=['season_id'=>$sid,'from'=>$a,'to'=>$b,'evidence'=>'native_season_calendar'];}
  }
  return $rows?:[['season_id'=>0,'from'=>null,'to'=>null,'evidence'=>'no_valid_season_window']];
 }
 private static function policy(int $tour,?int $rate=null):array {
  $r=Commerce\Composition\CompanyCommercePolicy::resolve($tour,$rate);
  if(is_wp_error($r))return ['status'=>'unresolved','error'=>$r->get_error_code(),'digest'=>hash('sha256',wp_json_encode([$r->get_error_code(),get_option(Commerce\Composition\CompanyCommercePolicy::OPTION,[])])),'effective'=>[]];
  return ['status'=>'resolved','digest'=>$r['policy_digest'],'revision'=>$r['policy_revision'],'effective'=>$r['effective'],'provenance'=>$r['provenance']];
 }
 private static function source(int $tour,array $rates,array $window,int $package):array {
  $direct=null;$rateChoices=[];$amount=null;$currency='';
  if(function_exists('mad4b_tour_cost_mapped_selling_price_v1')){
   $mapped=mad4b_tour_cost_mapped_selling_price_v1((int)$tour,(int)$package);
   if(is_array($mapped)&&($mapped['status']??'')==='available'&&is_numeric($mapped['selling_amount']??null)&&(float)$mapped['selling_amount']>0&&is_string($mapped['selling_currency']??null)&&preg_match('/^[A-Z]{3}$/D',$mapped['selling_currency'])){
    $amount=(float)$mapped['selling_amount'];$currency=$mapped['selling_currency'];
   }
  }
  if($amount===null){
   $amount=get_post_meta($tour,'start_price',true);
   $currency=class_exists('MAD4B_Component_Selling_Basis_V1',false)
     ?MAD4B_Component_Selling_Basis_V1::currency($tour)
     :(string)get_post_meta($tour,'tour_base_currency',true);
  }
  $basis=class_exists('MAD4B_Component_Selling_Basis_V1',false)
    ?MAD4B_Component_Selling_Basis_V1::unit($tour)
    :get_post_meta($tour,'tour_price_unit',true);
  if(is_numeric($amount)&&(float)$amount>0&&$basis==='per_person'&&isset(get_woocommerce_currencies()[$currency]))$direct=['kind'=>'tour_initial_retail','id'=>$tour,'amount'=>(string)$amount,'currency'=>$currency,'factors'=>shared_product_tour_seed_factors($tour),'occupancy_cost_verified'=>false];
  foreach($rates as $rid){if((int)get_post_meta($rid,'related_tour_id',true)!==$tour)continue;
   if(get_post_meta($rid,'_mad4b_package_market_scope_v1',false)!==[]||get_post_meta($rid,'_mad4b_package_scoped_price_approval_sha256',false)!==[])continue;
   if(in_array(strtolower((string)get_post_meta($rid,'stop_sale',true)),['1','true','yes','on'],true)||(string)get_post_meta($rid,'avilabile_status',true)==='0')continue;
   if(function_exists('shared_product_rate_locale_decision')&&!shared_product_rate_locale_decision((int)$rid,$tour)['allowed'])continue;
   if($package&&self::canonical((int)get_post_meta($rid,'related_package_term_id',true),'package_levels')!==$package)continue;
   // The native calendar helper owns explicit period and Season inheritance.
   if(!$window['from']||!$window['to']||
     !function_exists('shared_product_booking_v2_rate_covers_window')||
     !shared_product_booking_v2_rate_covers_window($rid,$window['from'],$window['to']))continue;
   if(get_post_meta($rid,'unit_type',true)!=='per_person')continue;$money=[];foreach(['single','double','triple'] as $key){$v=get_post_meta($rid,$key.'_price',true);if(is_numeric($v)&&(float)$v>0)$money[$key]=(string)$v;}
   $cc=(string)get_post_meta($rid,'base_currency',true);if(!isset(get_woocommerce_currencies()[$cc])||!$money)continue;$base=$money['double']??reset($money);$f=[];foreach($money as $key=>$v)$f[$key]=number_format((float)$v/(float)$base,4,'.','');
   $rateChoices[]=['kind'=>'existing_rate_retail','id'=>(int)$rid,'amount'=>$base,'currency'=>$cc,'factors'=>$f,'known_prices'=>$money,'occupancy_cost_verified'=>false];
  }
  $rate=null;$rateError=null;$signatures=[];foreach($rateChoices as $r){$normal=array_map(static fn($v)=>number_format((float)$v,4,'.',''),$r['known_prices']);$signatures[hash('sha256',wp_json_encode([$r['currency'],$normal]))]=true;}
  if(count($signatures)>1)$rateError='ambiguous_native_rate_sources';elseif($rateChoices){usort($rateChoices,static fn($a,$b)=>$a['id']<=>$b['id']);$rate=$rateChoices[0];}
  $mode=(string)get_post_meta($tour,'tour_mode',true);$candidates=[];if($direct)$candidates['direct']=['amount'=>$direct['amount'],'currency'=>$direct['currency']];if($rate)$candidates['rate']=['amount'=>$rate['amount'],'currency'=>$rate['currency']];
  $decision=function_exists('shared_product_resolve_price_sources')?shared_product_resolve_price_sources($candidates,$mode):new WP_Error('native_price_source_provider_missing');
  if(!is_wp_error($decision)){$chosen=$decision['source']==='rate'?$rate:$direct;$chosen['source_policy']=$decision['policy'];$chosen['source_decision']=$decision['source'];if($rateError)$chosen['source_review']=$rateError;return $chosen;}
  $reference=$direct??($rateChoices[0]??null);if(!$reference&&is_numeric($amount)&&(float)$amount>0&&isset(get_woocommerce_currencies()[$currency])&&$basis!=='per_person')$reference=['id'=>$tour,'amount'=>(string)$amount,'currency'=>$currency];if($reference)return ['kind'=>'held_reference','id'=>$reference['id'],'amount'=>$reference['amount'],'currency'=>$reference['currency'],'factors'=>[],'source_review'=>$rateError??($basis!=='per_person'?'price_unit_model_requires_review':$decision->get_error_code()),'reference_only'=>true];
  return ['kind'=>'missing','amount'=>null,'currency'=>null,'factors'=>[],'source_review'=>$decision->get_error_code()];
 }
 /** Native storage representation; calculate once for both the provider and consumer. */
 public static function packageNetRepresentation(array $prices):array|WP_Error {
  if(count($prices)!==3||array_diff(array_keys($prices),['single','double','triple']))return new WP_Error('package_composition_occupancy_prices_missing');
  foreach($prices as $minor)if(!is_int($minor)||$minor<1||$minor>5000000000)return new WP_Error('package_composition_occupancy_price_invalid');
  $base=$prices['double'];$amount=number_format($base/100,2,'.','');$factors=[];
  foreach(['single','double','triple'] as $key){
   $minor=$prices[$key];$factor=number_format($minor/$base,4,'.','');
   if((float)$factor<=0||(float)$factor>100||number_format((float)$amount*(float)$factor,2,'.','')!==number_format($minor/100,2,'.',''))return new WP_Error('package_composition_native_factor_precision_conflict');
   $factors[$key]=$factor;
  }
  return ['amount'=>$amount,'factors'=>$factors,'net_person_minor'=>$prices,'price_basis'=>'net_exclusive_tax'];
 }
 /** Consume only the original approved-price provider output; this is not an approval issuer. */
 public static function approvedPackagePrice($approved,int $tour,int $tier,array $window,array $stageReview,array $policy):array|WP_Error {
  if(!is_array($approved))return new WP_Error('package_approved_composition_provider_missing');
  if(($stageReview['ready']??null)!==true||($stageReview['applies']??null)!==true||!empty($stageReview['blockers'])||!is_string($stageReview['source_digest']??null)||!preg_match('/^[a-f0-9]{64}$/D',$stageReview['source_digest']))return new WP_Error('package_stage_source_incomplete');
  if(($approved['contract']??null)!=='mad4b.package-approved-price-composition.v1'||($approved['cost_receipts_verified']??null)!==true||($approved['profit_policy_verified']??null)!==true||($approved['complete_component_coverage']??null)!==true||($approved['commercial_fx_verified']??null)!==true||($approved['tax_policy_verified']??null)!==true||($approved['price_basis']??null)!=='net_exclusive_tax'||!is_string($approved['approval_ref']??null)||trim($approved['approval_ref'])==='')return new WP_Error('package_composition_evidence_incomplete');
  if(($approved['origin']??null)!==home_url('/')||($approved['tour_id']??null)!==$tour||($approved['package_id']??null)!==$tier||!self::date($window['from']??null)||!self::date($window['to']??null)||$window['from']>$window['to']||($approved['valid_from']??null)!==$window['from']||($approved['valid_to']??null)!==$window['to']||($approved['season_id']??null)!==($window['season_id']??0)||($approved['source_digest']??null)!==$stageReview['source_digest']||($policy['status']??null)!=='resolved'||!is_string($policy['digest']??null)||($approved['commerce_policy_digest']??null)!==$policy['digest'])return new WP_Error('package_composition_scope_mismatch');
  if(!class_exists('MAD4B_Company_Global_Profit_V1',false))return new WP_Error('package_company_profit_provider_missing');
  $profit=MAD4B_Company_Global_Profit_V1::current();if(is_wp_error($profit))return $profit;
  if(($approved['profit_policy_sha256']??null)!==hash('sha256',wp_json_encode($profit)))return new WP_Error('package_composition_profit_policy_changed');
  $currency=$approved['currency']??null;$cohorts=$approved['occupancy_costs']??null;
  if(!in_array($currency,['USD','EGP','EUR','GBP'],true)||!is_array($cohorts)||array_diff(array_keys($cohorts),['single','double','triple'])||count($cohorts)!==3)return new WP_Error('package_composition_occupancy_costs_missing');
  $prices=[];$proof=[];
  foreach(['single'=>1,'double'=>2,'triple'=>3] as $key=>$adults){
   $row=$cohorts[$key]??null;$cost=$row['total_cost_minor']??null;
   if(!is_array($row)||($row['adults']??null)!==$adults||($row['children']??null)!==0||($row['infants']??null)!==0||!is_int($cost)||$cost<1||$cost>1000000000||!is_string($row['composition_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$row['composition_sha256']))return new WP_Error('package_composition_occupancy_cost_invalid');
   $q=MAD4B_Company_Global_Profit_V1::preview($cost,$currency);if(is_wp_error($q)||($q['policy']??null)!==$profit)return new WP_Error('package_composition_profit_recheck_failed');
   // Round up per-person net once after applying profit to the entire cohort cost.
   $prices[$key]=intdiv($q['indicative_selling_price_minor']+$adults-1,$adults);$proof[$key]=$row['composition_sha256'];
  }
  if(count(array_unique($proof))!==3)return new WP_Error('package_composition_occupancy_evidence_reused');
  $representation=self::packageNetRepresentation($prices);if(is_wp_error($representation))return $representation;
  $amount=$representation['amount'];$factors=$representation['factors'];
  // The provider must attest the exact values actually representable by native Rate Generation.
  if(($approved['amount']??null)!==$amount||($approved['factors']??null)!==$factors)return new WP_Error('package_composition_price_arithmetic_mismatch');
  return ['amount'=>$amount,'currency'=>$currency,'factors'=>$factors,'net_person_minor'=>$prices,'composition_digest'=>hash('sha256',wp_json_encode($approved))];
 }
 /** Add independent exact-departure market variants, never replace general seasonal candidates. */
 public static function scopedCandidates(int $tour,int $family,array $o):array|WP_Error {
  $g=MAD4B_Generic_Cost_Composition_V1::class;
  if(!is_callable([$g,'discoverPackageScopedPrices']))return new WP_Error('rate_plan_scoped_discovery_provider_missing');
  $d=$g::discoverPackageScopedPrices($tour,$o['from'],$o['to']);if(is_wp_error($d))return $d;
  $out=['candidates'=>[],'issues'=>$d['issues'],'outside_period_count'=>$d['outside_period_count']];
  foreach($d['prices'] as $v){
   $identity=['family'=>$family,'period'=>[$v['valid_from'],$v['valid_to']],'package'=>$v['package_id'],'season'=>0,'price_unit'=>'per_person','price_locale'=>'inherit','market_profile_id'=>$v['market_profile_id'],'nationality'=>$v['nationality'],'currency'=>$v['currency'],'scope'=>'signed_package_price'];
   $key=hash('sha256',wp_json_encode($identity));
   $input=['kind'=>'tour','parent_id'=>$tour,'package_term_id'=>$v['package_id'],'valid_from'=>$v['valid_from'],'valid_to'=>$v['valid_to'],'package_scoped_price'=>array_intersect_key($v,array_flip(['nationality','currency','market_profile_id','approval_sha256']))];
   $native=$o['accommodation']==='exclude'?new WP_Error('rate_plan_scoped_stay_exclusion_invalid'):Shared_Product_Rate_Generation::prepare($input);
   $source=['kind'=>'approved_scoped_composition','approval_sha256'=>$v['approval_sha256'],'market_candidate_sha256'=>$v['market_candidate_sha256'],'amount'=>$v['amount'],'currency'=>$v['currency'],'nationality'=>$v['nationality'],'market_profile_id'=>$v['market_profile_id'],'expires_epoch'=>$v['expires_epoch']];
   $c=['key'=>$key,'identity'=>$identity,'tour_id'=>$tour,'family_id'=>$family,'languages'=>[],'window'=>['season_id'=>0,'from'=>$v['valid_from'],'to'=>$v['valid_to'],'evidence'=>'exact_signed_departure'],'package_id'=>$v['package_id'],'policy'=>['status'=>'scoped_native_review'],'policy_review'=>['price_approved'=>true,'automatic_margin_applied'=>false],'source'=>$source,'assignment'=>['status'=>'native_scoped_generator'],'state'=>'proposal','input'=>null,'existing_ids'=>[],'overlap_ids'=>[],'reasons'=>[]];
   if(is_wp_error($native)){$c['reasons'][]=$native->get_error_code();}
   else{
    $c['input']=$input;$c['state']='priced_draft_from_scoped_cost';$c['prepared_fingerprint']=$native['fingerprint'];
    $c['policy']['digest']=$native['parameters']['package_scoped_price']['commerce_policy_digest'];
    $c['assignment']=['status'=>'ready','stage_source_digest'=>$native['parameters']['package_stage_source_digest']];
    $c['existing_ids']=array_map('intval',get_posts(['post_type'=>'tour-rates','post_status'=>'any','fields'=>'ids','posts_per_page'=>2,'suppress_filters'=>true,'meta_key'=>Shared_Product_Rate_Generation::META,'meta_value'=>$native['fingerprint']]));
    if(count($c['existing_ids'])>1){$c['input']=null;$c['state']='proposal';$c['reasons'][]='rate_generator_duplicate_fingerprint';}
   }
   $c['evidence_digest']=hash('sha256',wp_json_encode($c));$out['candidates'][]=$c;
  }
  return $out;
 }
 public static function plan(array $options):array|WP_Error {
  if(!self::allowed())return new WP_Error('rate_plan_permission_denied');$o=self::options($options);if(is_wp_error($o))return $o;
  if(!function_exists('mad4b_rate_authoring_enabled')||!mad4b_rate_authoring_enabled())return new WP_Error('rate_plan_authoring_disabled');
  $ids=$o['tour_ids']?:get_posts(['post_type'=>'tours-and-activities','post_status'=>'publish','fields'=>'ids','posts_per_page'=>-1,'suppress_filters'=>true]);
  $scopeOptions=$o;unset($scopeOptions['auto_recheck']);$scope=substr(hash('sha256',wp_json_encode($scopeOptions)),0,24);$p=['contract'=>'mad4b.rate-plan.v1','options'=>$o,'scope'=>$scope,'origin'=>home_url('/'),'candidates'=>[],'issues'=>[],'covered_ids'=>[],'families'=>[],'counts'=>[],'checkout_ready'=>false];$seen=[];
  foreach($ids as $id){$id=(int)$id;if(get_post_type($id)!=='tours-and-activities'||get_post_status($id)!=='publish'||!current_user_can('edit_post',$id)){if($o['tour_ids'])return new WP_Error('rate_plan_tour_permission_denied');continue;}
   $family=self::canonical($id,'tours-and-activities');if(!$family)$family=$id;if(isset($seen[$family]))continue;$seen[$family]=true;
   $siblings=function_exists('shared_product_assignment_tour_siblings')?shared_product_assignment_tour_siblings($id):[$id];$parent=in_array($family,$siblings,true)&&get_post_status($family)==='publish'?$family:$id;$p['families'][$family]=$siblings;
   $baseGeo=shared_product_assignment_cities($parent);foreach($siblings as $sibling){$siblingGeo=shared_product_assignment_cities((int)$sibling);if(is_array($baseGeo)&&is_array($siblingGeo)&&array_keys($baseGeo)!==array_keys($siblingGeo))self::issue($p,$parent,'locale_geo_drift','Translated Tour destination scopes differ; canonical Tour drives this plan.',$scope,'wpml','high');}
   $parents=$o['locale_mode']==='independent'?$siblings:[$parent];
   foreach($parents as $tour){$tour=(int)$tour;if(!current_user_can('edit_post',$tour))continue;$p['covered_ids'][]=$tour;
    $rates=get_posts(['post_type'=>'tour-rates','post_status'=>'publish','fields'=>'ids','posts_per_page'=>-1,'suppress_filters'=>true,'meta_query'=>[['key'=>'related_tour_id','value'=>array_map('strval',$siblings),'compare'=>'IN']]]);
    $packages=self::terms($tour,'package_levels');$seasons=self::terms($tour,'season');
    if(!$packages)foreach($rates as $rid){$v=(int)get_post_meta($rid,'related_package_term_id',true);if($v)$packages[]=self::canonical($v,'package_levels');}
    if(!$seasons)foreach($rates as $rid)$seasons=array_merge($seasons,self::terms($rid,'season'));
    $packages=array_values(array_unique(array_filter($packages)));$seasons=array_values(array_unique(array_filter($seasons)));
    if(!$packages)self::issue($p,$tour,'package_missing','No package split was assigned; preserving only the default draft variant.',$scope,'pricing','low');
    if(!$seasons)self::issue($p,$tour,'season_missing','No assigned season; explicit requested period is the only period authority.',$scope,'pricing','medium');
    $policy=self::policy($tour);if($policy['status']!=='resolved')self::issue($p,$tour,'policy_unresolved','Company policy needs review: '.$policy['error'],$scope);
    if($o['locale_mode']==='inherit'&&$tour===$family&&MAD4B_Package_Stage_Rate_Guard_V1::applies($tour)){
     $scoped=self::scopedCandidates($tour,$family,$o);
     if(is_wp_error($scoped))self::issue($p,$tour,'scoped_price_discovery','Scoped commercial price discovery: '.$scoped->get_error_code(),$scope);
     else{
      foreach($scoped['issues'] as $error)self::issue($p,$tour,'scoped_price_review','Stored scoped price needs review: '.$error['error'],$error['slot_sha256']);
      foreach($scoped['candidates'] as $candidate){
       foreach($candidate['reasons'] as $reason)self::issue($p,$tour,'scoped_price_generation','Scoped draft needs review: '.$reason,$candidate['key'],'pricing','high',$candidate['key']);
       $p['candidates'][]=$candidate;
      }
     }
    }
    $windows=self::windows($seasons,$o);
    foreach($packages?:[0] as $package)foreach($windows as $w){
     $lang=apply_filters('wpml_element_language_code',null,['element_id'=>$tour,'element_type'=>'post_tours-and-activities']);
     $identity=['family'=>$family,'period'=>[$w['from'],$w['to']],'package'=>$package,'season'=>$w['season_id'],'price_unit'=>(get_post_meta($tour,'tour_price_unit',true)?:'unconfigured'),'price_locale'=>$o['locale_mode']==='independent'?$lang:'inherit'];$key=hash('sha256',wp_json_encode($identity));
     $source=self::source($tour,$rates,$w,$package);$stayRequested=$o['accommodation']==='include';if($o['accommodation']==='auto')foreach($rates as $rr){$rp=(int)get_post_meta($rr,'related_package_term_id',true);if($package&&$rp&&self::canonical($rp,'package_levels')!==$package)continue;if((string)get_post_meta($rr,'has_properties',true)==='1'||get_post_meta($rr,'_booking_experience_stay_stages_v1',true)){$stayRequested=true;break;}}
     $assignment=$stayRequested?shared_product_accommodation_assignment($tour,0,$package):['status'=>'not_requested','property_ids'=>[]];
     $c=['key'=>$key,'identity'=>$identity,'tour_id'=>$tour,'family_id'=>$family,'languages'=>[],'window'=>$w,'package_id'=>$package,'policy'=>$policy,'policy_review'=>['context'=>$identity,'state'=>$policy['status']==='resolved'?'resolved_intent_price_unverified':'missing_policy_partial_allowed','automatic_margin_applied'=>false,'price_approved'=>false],'source'=>$source,'assignment'=>is_wp_error($assignment)?['status'=>$assignment->get_error_code()]:$assignment,'state'=>'proposal','input'=>null,'existing_ids'=>[],'overlap_ids'=>[],'reasons'=>[]];
     foreach($siblings as $s)$c['languages'][]=apply_filters('wpml_element_language_code',null,['element_id'=>$s,'element_type'=>'post_tours-and-activities']);$c['languages']=array_values(array_unique(array_filter($c['languages'])));
     if(!empty($source['source_review']))self::issue($p,$tour,'source_policy_review','Source policy needs review: '.$source['source_review'],$key,'pricing','high',$key);
     if($policy['status']==='resolved'&&in_array($policy['effective']['pricing_source']??'',['supplier_contract','manual_quote'],true)&&$source['kind']!=='missing')self::issue($p,$tour,'policy_source_review','Policy requires supplier/quote evidence; the available retail reference remains an unapproved draft.',$scope,'pricing','high',$key);
     if($w['evidence']==='no_valid_season_window'){$c['reasons'][]='period_missing';self::issue($p,$tour,'period_missing','Season calendars provide no usable period; keeping an unpriced proposal.',$key,'pricing','high',$key);}
     if($source['kind']==='missing'){self::issue($p,$tour,'price_missing','No usable original selling price; no zero price was substituted.',$scope,'pricing','high',$key);$c['reasons'][]='price_missing';}
     else {
      self::issue($p,$tour,'profit_unverified','Retail reference available; supplier costs and profitability remain unverified.',$scope,'pricing','medium',$key);
      if(count($source['factors'])<3){$c['reasons'][]='occupancy_missing';self::issue($p,$tour,'occupancy_missing','Source Rate lacks an occupancy tier; unknown prices remain unset.',$key,'pricing','high',$key);}
      elseif($w['from']){$input=['kind'=>'tour','parent_id'=>$tour,'amount'=>$source['amount'],'currency'=>$source['currency'],'price_unit'=>'per_person','valid_from'=>$w['from'],'valid_to'=>$w['to'],'single_factor'=>$source['factors']['single'],'double_factor'=>$source['factors']['double'],'triple_factor'=>$source['factors']['triple'],'accommodation_assignment_mode'=>$stayRequested?'auto':'manual'];if($package)$input['package_term_id']=$package;if($w['season_id'])$input['season_term_id']=$w['season_id'];if($o['locale_mode']==='independent'){$input['pricing_locale_mode']='independent';$input['pricing_language']=$lang;}
       $prepared=Shared_Product_Rate_Generation::prepare($input);if(is_wp_error($prepared)){self::issue($p,$tour,'native_prepare','Native draft preparation needs review: '.$prepared->get_error_code(),$key,'pricing','high',$key);$c['reasons'][]=$prepared->get_error_code();}else{if($source['kind']==='existing_rate_retail')foreach($source['known_prices'] as $tier=>$expected)if(abs((float)$prepared['meta'][$tier.'_price']-(float)$expected)>0.00001){self::issue($p,$tour,'occupancy_precision','Occupancy ratio precision would change a source price; preserving exact known prices in a proposal.',$key,'pricing','high',$key);$input=null;break;}$c['input']=$input;$c['state']=$input?'priced_draft':'proposal';$c['prepared_fingerprint']=$prepared['fingerprint'];$owned=get_posts(['post_type'=>'tour-rates','post_status'=>'any','fields'=>'ids','posts_per_page'=>1,'suppress_filters'=>true,'meta_key'=>'_mad4b_rate_plan_key','meta_value'=>$key]);$overlap=Shared_Product_Rate_Generation::overlap_review($prepared,(int)($owned[0]??0));if(is_wp_error($overlap)){self::issue($p,$tour,'overlap_unknown','Existing Rate overlap could not be fully checked.',$key,'pricing','high',$key);$c['reasons'][]='overlap_unknown';}else $c['overlap_ids']=array_map('intval',array_column($overlap['matches'],'rate_id'));}
      }
     }
     foreach($rates as $rid){$rid=(int)$rid;$rp=(int)get_post_meta($rid,'related_package_term_id',true);$rp=$rp?self::canonical($rp,'package_levels'):0;
      if($rp===$package&&$w['from']&&$w['to']&&
         function_exists('shared_product_booking_v2_rate_covers_window')&&
         shared_product_booking_v2_rate_covers_window($rid,$w['from'],$w['to'])&&
         ($o['locale_mode']==='inherit'||(int)get_post_meta($rid,'related_tour_id',true)===$tour))
        $c['existing_ids'][]=$rid;
     }
     if($c['existing_ids'])$c['state']='existing_review';elseif($c['overlap_ids']){self::issue($p,$tour,'overlap','Existing Rates overlap this proposed period; no existing Rate will be overwritten.',$key,'pricing','high',$key);$c['reasons'][]='overlap';}
     if(!in_array($c['assignment']['status'],['ready','not_requested'],true))self::issue($p,$tour,'stay_'.sanitize_key($c['assignment']['status']),'Accommodation needs review: '.$c['assignment']['status'],$scope,'operations','high',$key);
     if(!empty($c['assignment']['classification_review_required']))self::issue($p,$tour,'hotel_classification','Hotel package/star classification needs verification.',$scope,'pricing','high',$key);
     if($stayRequested&&$package&&!shared_product_assignment_stars_tier($package))self::issue($p,$tour,'stars_policy_missing','Package has no stars-tier rule; no hotel category was invented.',$scope,'pricing','medium',$key);
     $ownedRate=get_posts(['post_type'=>'tour-rates','post_status'=>'any','fields'=>'ids','posts_per_page'=>1,'suppress_filters'=>true,'meta_key'=>'_mad4b_rate_plan_key','meta_value'=>$key]);
     if($ownedRate&&get_post_status((int)$ownedRate[0])==='draft'&&get_post_meta((int)$ownedRate[0],'_mad4b_rate_plan_owned_snapshot',true)!==self::managedSnapshot((int)$ownedRate[0]))self::issue($p,$tour,'generation_review','Draft generation requires review: draft_manually_changed_review_required',$key,'pricing','high',$key);
     // Read stage-specific Package source even where no retail input exists.
     $stageReview=MAD4B_Package_Stage_Rate_Guard_V1::review(
        $tour,(int)$package,(string)($w['from']??''),(string)($w['to']??''));
     if(!empty($stageReview['applies'])){
       $c['package_stage_review']=[
          'contract'=>$stageReview['contract'],
          'applies'=>$stageReview['applies'],
          'source_tour_id'=>$stageReview['source_tour_id'],
          'ready'=>$stageReview['ready'],
          'blockers'=>$stageReview['blockers'],
          'source_digest'=>$stageReview['source_digest'],
          'stage_count'=>count($stageReview['stages']),
          'supplier_default_policy'=>$stageReview['supplier_default_policy']??null,
          'stage_suppliers'=>array_map(static function($stage){
             $x=(array)($stage['supplier_resolution']??[]);
             return ['stage_key'=>$stage['key']??'',
                'supplier_mode'=>$x['supplier_mode']??'unresolved',
                'supplier_id'=>$x['supplier_id']??'',
                'source'=>$x['source']??'',
                'supplier_cost_verified'=>false];
          },(array)($stageReview['stages']??[])),
          'checkout_ready'=>false
       ];
       if(array_intersect(array_column($stageReview['stages']??[],'kind'),['cruise','sleeper_train'])&&$w['from']&&$w['from']===$w['to']&&function_exists('BookingExperience'.chr(92).'tour_stay_source_assignment')){
          $typed=BookingExperience\tour_stay_source_assignment($tour,(int)$package,$w['from']);
          $c['package_stage_review']['typed_assignment_preview']=is_wp_error($typed)?['error'=>$typed->get_error_code(),'checkout_ready'=>false]:$typed;
       }
       // Display-only coverage reads the existing stage source references. A
       // reference amount is not an approved composition or booking quote.
       $coverageRows=[];
       foreach((array)($stageReview['stages']??[]) as $stageIndex=>$stage){
          $rate=(int)($stage['cost_rate_id']??0);
          // Only an explicitly typed, verified cost may enter a subtotal.
          // Supported hotel units are normalized to stage nights and two adults.
          // Other component types remain missing until composed by their provider.
          // Stay-stage normalization is hotel-specific. Property-rates remain
          // available to other property/service types through their own pricing
          // components; meals and venues must not inherit a nightly multiplier.
          $valid=$rate>0&&self::hotelStayStageEligible(
             (string)($stage['kind']??''),
             (string)get_post_type($rate),
             (string)get_post_meta($rate,'prop_price_unit',true),
             (($stage['hotel_cost_receipt_review']['cohorts']['double']['qualified']??false)===true))&&
             get_post_status($rate)==='publish'&&
             (string)get_post_meta($rate,'mad4b_rate_price_kind_v1',true)==='cost'&&
             (string)get_post_meta($rate,'stop_sale',true)==='0'&&
             !get_post_meta($rate,'_mad4b_supplier_sheet_quote_unapproved_v1',true)&&
             !get_post_meta($rate,'_shared_generation_supplier_proposal',true);
          $stageCost=$valid?self::stageStayCost(get_post_meta($rate,'base_amount',true),(string)get_post_meta($rate,'prop_price_unit',true),(int)($stage['nights']??0)):null;
          $native=(array)($stage['native_component_review']??[]);
          $double=(array)($native['cohorts']['double']??[]);
          $nativeCostUsed=false;
          if(in_array((string)($stage['kind']??''),['cruise','sleeper_train'],true)&&
             ($native['native_assignment_verified']??false)===true&&
             ($double['receipt_qualified']??false)===true&&
             empty($native['blockers'])&&isset($double['composed_reference_cost'],$double['composed_reference_currency'])){
             $stageCost=$double['composed_reference_cost'];
             $nativeCostUsed=true;
          }
          $coverageRows[]=['key'=>(string)($stage['key']??$stageIndex),
             'cost'=>$stageCost,
             'currency'=>$stageCost!==null?($nativeCostUsed?($double['composed_reference_currency']??null):get_post_meta($rate,'currency',true)):null];
       }
       // Keep non-hotel source readiness visible without treating an uncomposed
       // cabin/rail reference as a complete package-stage cost.
       $nonHotelGaps=[];
       foreach((array)($stageReview['stages']??[]) as $stageIndex=>$stage){
          $kind=(string)($stage['kind']??'');
          if(!in_array($kind,['cruise','sleeper_train'],true))continue;
          $review=(array)($stage['native_component_review']??[]);
          $double=(array)($review['cohorts']['double']??[]);
          $nativeReady=($double['reference_cost_available']??false)===true&&
             ($double['receipt_qualified']??false)===true&&
             ($review['native_assignment_verified']??false)===true&&
             empty($review['blockers'])&&
             isset($double['composed_reference_cost'],$double['composed_reference_currency']);
          $nonHotelGaps[]=['stage_key'=>(string)($stage['key']??$stageIndex),
             'kind'=>$kind,
             'reference_cost_available'=>($double['reference_cost_available']??false)===true,
             'receipt_qualified'=>($double['receipt_qualified']??false)===true,
             'native_assignment_verified'=>($review['native_assignment_verified']??false)===true,
             'blockers'=>array_values((array)($review['blockers']??[])),
             'cost_included_in_subtotal'=>$nativeReady,
             'status'=>$nativeReady?'verified_cost_included':((($double['reference_cost_available']??false)!==true
                ?'supplier_cost_reference_missing'
                :(($double['receipt_qualified']??false)!==true
                   ?'supplier_cost_receipt_unqualified'
                   :(($review['native_assignment_verified']??false)!==true
                      ?'native_stage_assignment_unverified'
                      :'requires_native_stage_cost_composition'))))];
       }
       // Rechecks must observe changes in source cost amounts and status,
       // even when the stage assignment itself has not changed.
       $sourceEvidence=[];
       foreach((array)($stageReview['stages']??[]) as $stage){
          $rate=(int)($stage['cost_rate_id']??0);
          $sourceEvidence[]=['stage_key'=>$stage['key']??'',
             'nights'=>(int)($stage['nights']??0),
             'double_receipt_qualified'=>($stage['hotel_cost_receipt_review']['cohorts']['double']['qualified']??false)===true,
             'native_component_evidence_sha256'=>isset($stage['native_component_review'])?hash('sha256',wp_json_encode($stage['native_component_review'])):null,
             'native_assignment_evidence_sha256'=>$stage['native_assignment_evidence_sha256']??null,
             'rate_id'=>$rate,
             'status'=>$rate?get_post_status($rate):null,
             'kind'=>$rate?get_post_meta($rate,'mad4b_rate_price_kind_v1',true):null,
             'unit'=>$rate?get_post_meta($rate,'prop_price_unit',true):null,
             'amount'=>$rate?get_post_meta($rate,'base_amount',true):null,
             'currency'=>$rate?get_post_meta($rate,'currency',true):null,
             'stop_sale'=>$rate?get_post_meta($rate,'stop_sale',true):null];
       }
       $c['package_stage_review']['cost_source_digest']=hash('sha256',wp_json_encode($sourceEvidence));
       $c['package_stage_review']['cost_coverage']=self::componentCostCoverage($coverageRows);
       $c['package_stage_review']['cost_coverage']['basis']='verified_double_occupancy_stage_cost_reference_only';
       $c['package_stage_review']['cost_coverage']['package_cost_complete']=false;
       $c['package_stage_review']['cost_coverage']['package_cost_scope']='lodging_stages_only_excludes_transport_guides_activities_and_extras';
       $c['package_stage_review']['cost_coverage']['non_hotel_stage_gaps']=$nonHotelGaps;
       // These costs are not in lodging stage coverage. A published guide policy
       // is not proof of guide days, assignment or supplier availability.
       $c['package_stage_review']['cost_coverage']['excluded_components']=[
          'ground_transport'=>['status'=>'composition_not_verified','included_in_subtotal'=>false],
          'guides'=>['status'=>'guided_days_and_assignment_not_verified','included_in_subtotal'=>false],
          'activities'=>['status'=>'supplier_cost_composition_not_verified','included_in_subtotal'=>false],
          'extras'=>['status'=>'supplier_cost_composition_not_verified','included_in_subtotal'=>false],
       ];

       $c['package_stage_review']['partial_cost_price_preview']=self::partialCostPricePreview($c['package_stage_review']['cost_coverage']);
       if(!$stageReview['ready']){
          $c['reasons'][]='package_stage_source_incomplete';
          $c['input']=null;
          $c['state']='proposal';
          self::issue($p,$tour,'package_stage_source_incomplete',
            'Package destination/Unit/cost-stage sources are incomplete. Open Pricing Lab for individual stage blockers.',
            $key,'pricing','high',$key);
       }
       // A previously published Rate is a historical RETAIL reference, never
       // a replacement cost+margin input for a new MAD4B-generated Package.
       // Even after native stage admission turns ready, an independent
       // approved priced-composition receipt must supply the new amount.
       // This holds commercial generation without blocking review/alerts.
       if($stageReview['ready']){
          $approved=apply_filters('mad4b/package_rate_generator/approved_price',null,
             $tour,(int)$package,$w,$stageReview,$policy);
          $verified=self::approvedPackagePrice($approved,$tour,(int)$package,$w,$stageReview,$policy);
          $valid=!is_wp_error($verified);
          if($valid){
             $c['input']=['kind'=>'tour','parent_id'=>$tour,
                'amount'=>(string)$approved['amount'],
                'currency'=>$approved['currency'],'price_unit'=>'per_person',
                'valid_from'=>$w['from'],'valid_to'=>$w['to'],
                'single_factor'=>(string)$approved['factors']['single'],
                'double_factor'=>(string)$approved['factors']['double'],
                'triple_factor'=>(string)$approved['factors']['triple'],
                'accommodation_assignment_mode'=>'auto',
                'package_term_id'=>(int)$package];
             if($w['season_id'])$c['input']['season_term_id']=(int)$w['season_id'];
             $c['state']='priced_draft_from_verified_cost';
             $c['source']=['kind'=>'approved_self_composition',
                'source_digest'=>$stageReview['source_digest'],
                'cost_receipts_verified'=>true,
                'profit_policy_verified'=>true,
                'composition_digest'=>$verified['composition_digest'],
                'amount'=>$verified['amount'],'currency'=>$verified['currency']];
          }else{
             $c['reasons'][]='package_approved_cost_plus_profit_quote_missing';
             $c['reasons'][]=$verified->get_error_code();
             $c['input']=null;$c['state']='proposal';
             self::issue($p,$tour,'package_cost_composition_missing',
                'Package price composition: '.$verified->get_error_code().'. Old published Rate prices cannot seed a replacement.',
                $key,'pricing','high',$key);
          }
       }
     }
     // Combined Tours have cross-border flights, lodging and local partners.
     // Their Tour Mode may still be 'tour' and Stage Guard deliberately only
     // applies to Packages. Never turn an old starting retail price into a
     // self-generated international Rate without a dedicated composition.
     $types=wp_get_object_terms($tour,'tour-types',['fields'=>'slugs']);
     if(is_array($types)&&in_array('combined-tours',$types,true)){
        $c['input']=null;
        $c['state']='proposal';
        $c['reasons'][]='combined_tour_international_cost_composition_missing';
        self::issue($p,$tour,'combined_tour_supplier_cost_missing',
          'Combined international Tour needs independently verified destination, flights, lodging and partner costs; old retail prices cannot seed new Rates.',
          $key,'pricing','high',$key);
     }
     $c['reasons']=array_values(array_unique($c['reasons']));
     // Preserve the original non-Package evidence digest and Rate identities.
     $digestInput=[$c['identity'],$source,$policy,$c['assignment'],
        $c['existing_ids'],$c['overlap_ids']];
     if(isset($c['package_stage_review'])){$digestInput[]=$c['package_stage_review'];$digestInput[]=$c['source']['composition_digest']??null;$digestInput[]=$c['input'];$digestInput[]=$c['reasons'];}
     $c['evidence_digest']=hash('sha256',wp_json_encode($digestInput));
     $p['candidates'][]=$c;
    }
   }
  }
  for($i=0;$i<count($p['candidates']);$i++)for($j=$i+1;$j<count($p['candidates']);$j++){
   $a=$p['candidates'][$i];$b=$p['candidates'][$j];if(($a['source']['kind']??'')==='approved_scoped_composition'||($b['source']['kind']??'')==='approved_scoped_composition')continue;if($a['family_id']!==$b['family_id']||$a['package_id']!==$b['package_id']||$a['identity']['price_locale']!==$b['identity']['price_locale']||$a['window']['season_id']===$b['window']['season_id']||!$a['window']['from']||!$b['window']['from'])continue;
   if($a['window']['from']<=$b['window']['to']&&$b['window']['from']<=$a['window']['to']){self::issue($p,$a['tour_id'],'season_overlap','Assigned season windows overlap; no seasonal priority or price adjustment was assumed.',$a['key'],'pricing','high',$a['key']);$p['candidates'][$i]['reasons'][]='season_overlap';$p['candidates'][$j]['reasons'][]='season_overlap';}
  }
  $p['covered_ids']=array_values(array_unique($p['covered_ids']));foreach($p['candidates'] as $c)$p['counts'][$c['state']]=($p['counts'][$c['state']]??0)+1;
  foreach($p['issues'] as &$issue)$issue['source_evidence']['variant_keys']=array_values(array_unique($issue['source_evidence']['variant_keys']));unset($issue);
  $p['counts']['gaps']=count($p['issues']);$p['digest']=hash('sha256',wp_json_encode($p));return $p;
 }
 public static function persist(array $p,bool $generate=false):array|WP_Error {
  if(!self::allowed()||($p['origin']??'')!==home_url('/'))return new WP_Error('rate_plan_permission_denied');
  // Re-plan immediately before writes; client-supplied candidates never authorize writes.
  $fresh=self::plan($p['options']);if(is_wp_error($fresh))return $fresh;if(!hash_equals($p['digest'],$fresh['digest']))return new WP_Error('rate_plan_changed_replan_required');$p=$fresh;
  if(!class_exists('MAD4B_SCP_Content_Readiness_Alerts')||!method_exists('MAD4B_SCP_Content_Readiness_Alerts','reconcile_rate_plan'))return new WP_Error('rate_plan_alert_owner_missing');
  $issues=MAD4B_SCP_Content_Readiness_Alerts::reconcile_rate_plan(array_values($p['issues']),$p['covered_ids'],$p['scope']);if(is_wp_error($issues))$issues=['status'=>'native_alerts_pending','error'=>$issues->get_error_code()];
  self::$writing=true;
  try {
   $run=wp_insert_post(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>'Rate plan '.wp_date('Y-m-d H:i:s'),'post_author'=>get_current_user_id()],true);if(is_wp_error($run))return $run;
   $results=[];foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','fields'=>'ids','posts_per_page'=>-1,'meta_key'=>'_rate_plan_scope','meta_value'=>$p['scope']]) as $oldRun)update_post_meta($oldRun,'_rate_plan_auto',0);
   foreach($p['candidates'] as $c){if(!$generate){$results[]=['key'=>$c['key'],'state'=>$c['state']];continue;}$results[]=self::emit($c);}
   foreach($results as $r)if(!empty($r['error']))self::issue($p,(int)($p['candidates'][array_search($r['key'],array_column($p['candidates'],'key'),true)]['tour_id']??0),'generation_review','Draft generation requires review: '.$r['error'],$r['key'],'pricing','high',$r['key']);
   if(array_filter($results,static fn($r)=>!empty($r['error']))){$more=MAD4B_SCP_Content_Readiness_Alerts::reconcile_rate_plan(array_values($p['issues']),$p['covered_ids'],$p['scope']);$issues=is_wp_error($more)?['status'=>'native_alerts_pending','error'=>$more->get_error_code()]:$more;}
   update_post_meta($run,'_rate_plan_scope',$p['scope']);update_post_meta($run,'_rate_plan_snapshot',$p);update_post_meta($run,'_rate_plan_results',$results);update_post_meta($run,'_rate_plan_actor',get_current_user_id());update_post_meta($run,'_rate_plan_generate',$generate?1:0);update_post_meta($run,'_rate_plan_auto',$p['options']['auto_recheck']?1:0);
   do_action('mad4b/rate-planner/completed',$run,$p,$results);
   return ['run_id'=>$run,'plan_digest'=>$p['digest'],'counts'=>$p['counts'],'results'=>$results,'native_alerts'=>$issues,'checkout_ready'=>false];
  } finally {self::$writing=false;}
 }
 private static function emit(array $c):array {
  $result=['key'=>$c['key'],'state'=>$c['state'],'post_id'=>null];
  // A Rate Plan may report a missing-price finding; it must never create
  // an empty tour-rates CPT object as a stand-in for commercial evidence.
  if(empty($c['input']))return array_replace($result,[
   'state'=>'price_pending_no_rate',
   'reason'=>'positive_priced_rate_input_required','rate_created'=>false]);
  if(($c['source']['kind']??'')==='approved_scoped_composition'){
   // The original generator revalidates stored evidence and owns scope locking,
   // readback and reuse. Never refresh this draft via generic retail meta edits.
   $r=Shared_Product_Rate_Generation::create($c['input']);
   if(is_wp_error($r))return $result+['error'=>$r->get_error_code()];
   return array_replace($result,['post_id'=>(int)$r['post_id'],'state'=>match($r['status']){'reused'=>'reused','reconciled'=>'reconciled_scoped_draft',default=>'created_scoped_draft'}]);
  }
  // A cost-certified new Package Rate must coexist with the published
  // Legacy Rate until the replacement is released and independently checked.
  if($c['existing_ids'] && ($c['source']['kind']??'')!=='approved_self_composition')
     return $result+['existing_ids'=>$c['existing_ids']];
  if(!current_user_can('edit_post',$c['tour_id']))return $result+['error'=>'parent_permission_denied'];global $wpdb;$lock='rate_plan_'.substr($c['key'],0,48);if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1)return $result+['error'=>'rate_plan_busy'];
  try {
   $found=get_posts(['post_type'=>'tour-rates','post_status'=>'any','fields'=>'ids','posts_per_page'=>2,'suppress_filters'=>true,'meta_key'=>'_mad4b_rate_plan_key','meta_value'=>$c['key']]);if(count($found)>1)return $result+['error'=>'duplicate_semantic_key'];
   if($found){$id=(int)$found[0];if(get_post_status($id)!=='draft')return $result+['error'=>'existing_rate_not_draft'];$stored=get_post_meta($id,'_mad4b_rate_plan_evidence',true);if($stored!==$c['evidence_digest'])return self::refreshDraft($id,$c,$result);return array_replace($result,['post_id'=>$id,'state'=>'reused']);}
   $r=Shared_Product_Rate_Generation::create($c['input']);
   if(is_wp_error($r))return $result+['error'=>$r->get_error_code()];
   $id=(int)$r['post_id'];
   if($r['status']==='reused' && get_post_meta($id,'_mad4b_rate_plan_key',true)!==$c['key'])
    return array_replace($result,['post_id'=>$id,'state'=>'existing_native_draft_review']);
   update_post_meta($id,'_mad4b_rate_plan_owned_snapshot',self::managedSnapshot($id));
   update_post_meta($id,'_mad4b_rate_plan_key',$c['key']);update_post_meta($id,'_mad4b_rate_plan_evidence',$c['evidence_digest']);update_post_meta($id,'_mad4b_rate_plan_snapshot',$c);update_post_meta($id,'_mad4b_rate_plan_price_state',
        ($c['source']['kind']??'')==='approved_self_composition'
          ?'approved_cost_composition_generated_draft'
          :'reference_retail_profit_unverified');
   return array_replace($result,['post_id'=>(int)$id,'state'=>'created_draft']);
  }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
 }
 private static function managedKeys():array {return ['related_tour_id','related_package_term_id','related_program_term_id','tour_rate_start_date','tour_rate_end_date','stop_sale','is_on_sale','avilabile_status','unit_type','base_currency','single_price','double_price','triple_price','has_properties','related_properties_id','has_multiple_accommodation_stages','_booking_experience_stay_stages_v1','_accommodation_assignment_status','_accommodation_assignment_receipt','_shared_generated_rate_key','_shared_generation_schema','_shared_generation_source','_shared_generation_season_term_id','_mad4b_unpriced_proposal'];}
 private static function managedSnapshot(int $id):array {$out=[];foreach(self::managedKeys() as $k)$out[$k]=metadata_exists('post',$id,$k)?get_post_meta($id,$k,true):null;$out['season_terms']=self::terms($id,'season');return $out;}
 private static function refreshDraft(int $id,array $c,array $result):array {
  if(get_post_meta($id,'_mad4b_rate_plan_owned_snapshot',true)!==self::managedSnapshot($id))return array_replace($result,['post_id'=>$id,'error'=>'draft_manually_changed_review_required']);
  if(!$c['input']){
   $known=self::managedSnapshot($id);if(!empty($known['single_price'])||!empty($known['double_price'])||!empty($known['triple_price']))return array_replace($result,['post_id'=>$id,'error'=>'source_price_removed_review_required']);
   update_post_meta($id,'_mad4b_rate_plan_snapshot',$c);update_post_meta($id,'_mad4b_rate_plan_evidence',$c['evidence_digest']);return array_replace($result,['post_id'=>$id,'state'=>'updated_proposal']);
  }
  $native=Shared_Product_Rate_Generation::prepare($c['input']);if(is_wp_error($native))return array_replace($result,['post_id'=>$id,'error'=>$native->get_error_code()]);
  $collision=get_posts(['post_type'=>'tour-rates','post_status'=>'any','fields'=>'ids','posts_per_page'=>-1,'suppress_filters'=>true,'meta_key'=>Shared_Product_Rate_Generation::META,'meta_value'=>$native['fingerprint']]);if(array_diff(array_map('intval',$collision),[$id]))return array_replace($result,['post_id'=>$id,'error'=>'existing_native_draft_requires_reconciliation']);
  foreach(self::managedKeys() as $k)if(!array_key_exists($k,$native['meta']))delete_post_meta($id,$k);
  foreach($native['meta'] as $k=>$v)update_post_meta($id,$k,$v);
  wp_set_object_terms($id,$c['window']['season_id']?[$c['window']['season_id']]:[],'season');
  update_post_meta($id,'_mad4b_rate_plan_snapshot',$c);update_post_meta($id,'_mad4b_rate_plan_evidence',$c['evidence_digest']);update_post_meta($id,'_mad4b_rate_plan_price_state',
        ($c['source']['kind']??'')==='approved_self_composition'
          ?'approved_cost_composition_generated_draft'
          :'reference_retail_profit_unverified');update_post_meta($id,'_mad4b_rate_plan_owned_snapshot',self::managedSnapshot($id));
  return array_replace($result,['post_id'=>$id,'state'=>'updated_draft']);
 }
 public static function recheck(int $run):void {
  $p=get_post_meta($run,'_rate_plan_snapshot',true);$actor=(int)get_post_meta($run,'_rate_plan_actor',true);if(!is_array($p))return;if(!user_can($actor,'commerce_manage_pricing')||get_user_meta($actor,'mad4b_company_suspension_v1',true)){update_post_meta($run,'_rate_plan_held','actor_permission_revoked');return;}
  $old=get_current_user_id();wp_set_current_user($actor);try{$fresh=self::plan($p['options']);if(!is_wp_error($fresh)){$r=self::persist($fresh,(bool)get_post_meta($run,'_rate_plan_generate',true));update_post_meta($run,'_rate_plan_rechecked_at',gmdate('c'));if(!is_wp_error($r)){update_post_meta($run,'_rate_plan_auto',0);update_post_meta($run,'_rate_plan_successor',$r['run_id']);}}}finally{wp_set_current_user($old);}
 }
 public static function schedule():void {
  if(self::$writing)return;foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','fields'=>'ids','posts_per_page'=>-1,'meta_key'=>'_rate_plan_auto','meta_value'=>'1']) as $run)if(!wp_next_scheduled('mad4b_rate_plan_recheck',[(int)$run]))wp_schedule_single_event(time()+60,'mad4b_rate_plan_recheck',[(int)$run]);
 }
 public static function schema():array {return ['type'=>'object','required'=>['from','to'],'properties'=>['tour_ids'=>['type'=>'array','items'=>['type'=>'integer','minimum'=>1]],'from'=>['type'=>'string','format'=>'date'],'to'=>['type'=>'string','format'=>'date'],'locale_mode'=>['type'=>'string','enum'=>['inherit','independent']],'accommodation'=>['type'=>'string','enum'=>['auto','include','exclude']],'auto_recheck'=>['type'=>'boolean']],'additionalProperties'=>false];}
 public static function cli(array $args,array $assoc):void {
  if(!self::allowed())WP_CLI::error('Pricing permission required; use an authorized --user.');
  $op=$args[0]??'preview';if($op==='recheck'){self::recheck((int)($assoc['run']??0));WP_CLI::line('Recheck completed or held by actor/source permissions.');return;}
  if(!in_array($op,['preview','generate'],true))WP_CLI::error('Use preview, generate or recheck.');
  $ids=isset($assoc['tour-ids'])?array_values(array_filter(array_map('trim',explode(',',$assoc['tour-ids'])))):[];
  $p=self::plan(['tour_ids'=>$ids,'from'=>$assoc['from']??'','to'=>$assoc['to']??'','locale_mode'=>$assoc['locale-mode']??'inherit','auto_recheck'=>isset($assoc['auto-recheck']),'accommodation'=>$assoc['accommodation']??'auto']);
  if(is_wp_error($p))WP_CLI::error($p->get_error_code());
  $r=$op==='generate'||isset($assoc['record-gaps'])?self::persist($p,$op==='generate'):$p;
  if(is_wp_error($r))WP_CLI::error($r->get_error_code());WP_CLI::line(wp_json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
 /** The catalog projects these same original callbacks, not a second operation registry. */
 public static function abilityAvailable(bool $write):bool {
  return function_exists('mad4b_rate_authoring_enabled')&&mad4b_rate_authoring_enabled()
   &&is_callable(['Shared_Product_Rate_Generation','prepare'])
   &&is_callable(['MAD4B_Package_Stage_Rate_Guard_V1','review'])
   &&is_callable(['Commerce\Composition\CompanyCommercePolicy','resolve'])
   &&function_exists('shared_product_assignment_cities')
   &&(!$write||(is_callable(['Shared_Product_Rate_Generation','create'])&&is_callable(['MAD4B_SCP_Content_Readiness_Alerts','reconcile_rate_plan'])));
 }
 private static function abilitySchema(bool $write=false):array {
  $schema=['type'=>'object','required'=>['options'],'properties'=>['options'=>self::schema()],'additionalProperties'=>false];
  if($write){
   $schema['required'][]='expected_plan_sha256';
   $schema['properties']['expected_plan_sha256']=['type'=>'string','pattern'=>'^[a-f0-9]{64}$'];
  }
  return $schema;
 }
 public static function executeAbility(bool $write,$input):array|WP_Error {
  if(!self::allowed())return new WP_Error('rate_plan_permission_denied');
  if(!self::abilityAvailable($write))return new WP_Error('rate_plan_provider_unavailable');
  $required=$write?['options','expected_plan_sha256']:['options'];
  if(!is_array($input)||count($input)!==count($required)||array_diff(array_keys($input),$required)||!is_array($input['options']??null))return new WP_Error('rate_plan_request_invalid');
  if($write&&(!is_string($input['expected_plan_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['expected_plan_sha256'])))return new WP_Error('rate_plan_expected_digest_invalid');
  $p=self::plan($input['options']);if(is_wp_error($p)||!$write)return $p;
  // Match the exact reviewed plan, not a fresh set of candidates chosen after review.
  if(!hash_equals($p['digest'],$input['expected_plan_sha256']))return new WP_Error('rate_plan_changed_replan_required');
  return self::persist($p,true);
 }
 public static function registerAbilities():void {
  if(!function_exists('wp_register_ability'))return;
  foreach(['preview'=>false,'generate'=>true] as $op=>$write){
   $name='mad4b/rate-plan-'.$op;
   if(!self::abilityAvailable($write)||(function_exists('wp_has_ability')&&wp_has_ability($name)))continue;
   $a=wp_register_ability($name,[
    'label'=>'Rate plan '.$op,'description'=>$write?'Create or reconcile eligible stopped Tour Rate drafts from the exact reviewed native plan digest. No publication, payment or supplier booking.':'Review native Rate candidates, verified scoped costs and readiness gaps without writing.',
    'category'=>$write?'mad4b-write':'mad4b-read','input_schema'=>self::abilitySchema($write),'output_schema'=>['type'=>'object','additionalProperties'=>true],
    'permission_callback'=>static fn()=>self::allowed()&&self::abilityAvailable($write),'execute_callback'=>static fn($input)=>self::executeAbility($write,$input),
    'meta'=>['show_in_rest'=>true,'rate_plan_native_operation'=>$op,'mcp'=>['public'=>false,'type'=>'tool','surface'=>$write?'write':'read'],'annotations'=>['readonly'=>!$write,'destructive'=>$write,'idempotent'=>!$write]]
   ]);
   if(is_object($a)&&!is_wp_error($a))self::$registeredAbilities[$name]=$a;
  }
 }
 public static function projectAbilities(array $rows):array {
  if(!function_exists('wp_get_ability')||!function_exists('wp_has_ability')||(function_exists('doing_action')&&doing_action('wp_abilities_api_init')))return $rows;
  foreach(self::$registeredAbilities as $name=>$registered){
   $a=wp_get_ability($name);if($a!==$registered||!is_callable([$a,'get_meta'])||!is_callable([$a,'get_input_schema'])||!is_callable([$a,'execute']))continue;
   $m=$a->get_meta();$op=$m['rate_plan_native_operation']??null;
   if(!in_array($op,['preview','generate'],true)||$name!=='mad4b/rate-plan-'.$op)continue;
   $write=$op==='generate';$key='rate-plan-'.$op;$surface=$write?'write':'read';
   if(isset($rows[$key])||!self::abilityAvailable($write)||!wp_has_ability($name)||$a->get_input_schema()!==self::abilitySchema($write)||($m['mcp']['public']??null)!==false||($m['mcp']['surface']??null)!==$surface||($m['annotations']['readonly']??null)!==!$write||($m['annotations']['destructive']??null)!==$write||($m['annotations']['idempotent']??null)!==!$write)continue;
   // Reuse the original pair registry for read admission; discovery alone grants nothing.
   $provider='mad4b-commerce';$trust='informational';
   if(!$write&&is_callable(['MAD4B_SCP_Addon_Registry','execution_binding'])){
    $binding=MAD4B_SCP_Addon_Registry::execution_binding('mad4b-commerce');
    if(is_array($binding)&&is_string($binding['provider_id']??null)&&preg_match('/^[a-z0-9_-]{1,96}$/D',$binding['provider_id'])&&is_string($binding['pair_fingerprint']??null)&&preg_match('/^[a-f0-9]{64}$/D',$binding['pair_fingerprint'])&&is_string($binding['certification_fingerprint']??null)&&preg_match('/^[a-f0-9]{64}$/D',$binding['certification_fingerprint'])){
     $provider=$binding['provider_id'];$trust='certified_addon';
    }
   }
   $rows[$key]=['feature_id'=>'pricing-management','capability_tags'=>['pricing','tour-rate','native','planner',$surface,'scoped-package'],'provider'=>$provider,'status_ability'=>'mad4b/rate-plan-preview','local_surface'=>'wp-admin:Commercial Rate Plan; REST:shared-product/v1/rate-plan; WP-CLI:mad4b rate-plan '.$op,'remote_ability'=>$name,'authority_surface'=>'mad4b-'.$surface,'executor'=>'wordpress_native','remote_mode'=>$write?'reviewed_native_stopped_draft_generation':'native_read_only','remote_caller_role'=>$write?'owner':'operator','production_policy'=>'deny','human_decision_required'=>$write,'registrar_id'=>'mad4b-commerce','source_plugin'=>'mad4b-commerce','trust_class'=>$trust];
  }
  return $rows;
 }
 public static function boot():void {
  if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b rate-plan',[self::class,'cli']);
  add_action('init',static function(){register_post_type(self::TYPE,['label'=>'Rate Planning Runs','public'=>false,'show_ui'=>false,'supports'=>['title'],'capability_type'=>['commerce_rate','commerce_rates'],'map_meta_cap'=>true]);});
  add_action('mad4b_rate_plan_recheck',[self::class,'recheck']);
  foreach(['updated_post_meta','added_post_meta','deleted_post_meta'] as $hook)add_action($hook,static function($mid,$id,$key){if(str_starts_with($key,'_rate_plan_')||str_starts_with($key,'_mad4b_rate_plan'))return;if(in_array(get_post_type($id),['tours-and-activities','tour-rates','properties','units','property-rates'],true))self::schedule();},100,3);
  foreach(['updated_term_meta','added_term_meta','deleted_term_meta'] as $hook)add_action($hook,static function(){self::schedule();},100);
  add_action('save_post',static function($id){if(in_array(get_post_type($id),['tours-and-activities','tour-rates','properties','units','property-rates'],true))self::schedule();},100);
  add_action('set_object_terms',static function(){self::schedule();},100);add_action('edited_term',static function(){self::schedule();},100);foreach(['added_option','updated_option','deleted_option'] as $hook)add_action($hook,static function($key){if(str_contains($key,'site_profile')||preg_match('/(?:^|_)shared_/',$key)||in_array($key,['commerce_company_policy_registry_v1','service-activation','commerce_management_company_definitions_v1','mad4b_content_readiness_workflow_v1','commerce_request_review_board'],true))self::schedule();},100);
  add_filter('mad4b/content_readiness/external_issues',static function($rows){if(!is_array($rows))return $rows;foreach((array)get_option(MAD4B_SCP_Content_Readiness_Alerts::STORE,[]) as $r)if(($r['source']??'')===self::SOURCE&&($r['status']??'open')!=='resolved')$rows[]=array_intersect_key($r,array_flip(['id','post_type','object_id','code','severity','label','source']));return $rows;},35);
  add_action('wp_abilities_api_init',[self::class,'registerAbilities'],61);
  add_filter('mad4b_scp_remote_operation_catalog',[self::class,'projectAbilities'],30);
  add_action('rest_api_init',static function(){register_rest_route('shared-product/v1','/rate-plan',['methods'=>'POST','permission_callback'=>[self::class,'allowed'],'callback'=>static function($r){$body=$r->get_json_params();if(!is_array($body)||array_diff(array_keys($body),['options','generate','persist'])||(isset($body['generate'])&&!is_bool($body['generate']))||(isset($body['persist'])&&!is_bool($body['persist'])))return new WP_Error('rate_plan_request_invalid','Invalid request',['status'=>400]);$p=self::plan((array)($body['options']??[]));if(is_wp_error($p))return $p;return rest_ensure_response(!empty($body['persist'])?self::persist($p,!empty($body['generate'])):$p);}]);});
  add_action('admin_menu',static function(){add_submenu_page('edit.php?post_type=tour-rates','Commercial Rate Plan','Plan & Generate','commerce_manage_pricing','mad4b-rate-planner',[self::class,'page']);});
 }
 public static function page():void {
  if(!self::allowed())wp_die('Forbidden',403);echo '<div class="wrap"><h1>Commercial Rate Plan</h1><p>Generate available draft prices and unpriced proposals. Missing evidence becomes a MAD4B gap; no Rate is published.</p>';
  if(($_SERVER['REQUEST_METHOD']??'')==='POST'){check_admin_referer('mad4b_rate_plan');$raw=wp_unslash($_POST);$ids=array_filter(array_map('trim',explode(',',(string)($raw['tour_ids']??''))));$p=self::plan(['tour_ids'=>array_values($ids),'from'=>$raw['from']??'','to'=>$raw['to']??'','locale_mode'=>$raw['locale_mode']??'inherit','auto_recheck'=>isset($raw['auto_recheck']),'accommodation'=>$raw['accommodation']??'auto']);if(is_wp_error($p))echo '<p>'.esc_html($p->get_error_code()).'</p>';else {$operation=(string)($raw['operation']??'preview');
   if($operation==='preview'){
    $rows=[];
    foreach($p['candidates'] as $candidate){
     $review=$candidate['package_stage_review']??[];
     if(!$review)continue;
     $rows[]=['tour_id'=>$candidate['tour_id'],'package_id'=>$candidate['package_id'],
      'window'=>$candidate['window'],'state'=>$candidate['state'],
      'cost_coverage'=>$review['cost_coverage']??null,
      'indicative_price'=>$review['partial_cost_price_preview']??null,
      'checkout_ready'=>false];
    }
    $r=['counts'=>$p['counts'],'package_cost_previews'=>$rows,
     'notice'=>'Indicative only: incomplete sources are excluded; no rate is published or checkout enabled.'];
   }else $r=self::persist($p,$operation==='generate');
   echo '<pre>'.esc_html(wp_json_encode(is_wp_error($r)?['error'=>$r->get_error_code()]:$r,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';}}
  echo '<h2>MAD4B planning gaps</h2><table class="widefat striped"><tr><th>Tour</th><th>Gap</th><th>Owner group</th><th>Boards task</th></tr>';foreach((array)get_option(MAD4B_SCP_Content_Readiness_Alerts::STORE,[]) as $gap)if(($gap['source']??'')===self::SOURCE&&($gap['status']??'open')!=='resolved'&&current_user_can('edit_post',(int)$gap['object_id']))echo '<tr><td><a href="'.esc_url(get_edit_post_link((int)$gap['object_id'])).'">#'.(int)$gap['object_id'].'</a></td><td>'.esc_html($gap['label']).'</td><td>'.esc_html($gap['source_evidence']['owner_group']??'pricing').'</td><td>'.(int)($gap['board_task_id']??0).'</td></tr>';echo '</table>';
  echo '<form method="post">';wp_nonce_field('mad4b_rate_plan');echo '<p>Tour IDs (comma-separated; empty means all published Tour families) <input name="tour_ids"></p><p>From <input type="date" name="from" required value="'.esc_attr(wp_date('Y-m-d')).'"> To <input type="date" name="to" required value="'.esc_attr(wp_date('Y-m-d',strtotime('+1 year'))).'"></p><p><select name="accommodation"><option value="auto">Accommodation: only native linked stay evidence</option><option value="include">Plan accommodation explicitly</option><option value="exclude">No accommodation in this plan</option></select></p><p><select name="locale_mode"><option value="inherit">Shared commercial price family</option><option value="independent">Independent published language variants</option></select></p><p><label><input type="checkbox" name="auto_recheck" value="1">Recheck after source data or policy changes</label></p><button class="button" name="operation" value="preview">Review plan and gaps</button> <button class="button button-primary" name="operation" value="generate">Generate draft Rates</button></form></div>';
 }
}
MAD4B_Rate_Planner::boot();
