<?php
/** Plugin Name: MAD4B Generic Cost Composition
 * Version: 1.0.0
 * Reference-only cost math; original native evidence and commercial admission remain independent.
 */
defined('ABSPATH')||exit;
final class MAD4B_Generic_Cost_Composition_V1 {
 const CONTRACT='mad4b.generic-cost-composition.preview.v1';
 const CUR=['USD','EGP','EUR','GBP'];
 const LIMIT=1000000000;
 static function number($v,int $min,int $max):?int {
  if(!is_int($v)&&(!is_string($v)||!preg_match('/^[0-9]{1,6}$/D',$v)))return null;
  $n=(int)$v;return $n>=$min&&$n<=$max?$n:null;
 }
 static function context(array $o):array {
  $c=['currency'=>in_array($o['currency']??'USD',self::CUR,true)?($o['currency']??'USD'):null,
   'date'=>is_string($o['date']??null)?$o['date']:'',
   'tier_id'=>self::number($o['tier_id']??0,0,999999999)];
  foreach(['adults'=>[1,60],'children'=>[0,60],'infants'=>[0,30],'rooms'=>[1,60],
   'nights'=>[1,365],'days'=>[1,365],'vehicles'=>[1,60],'guides'=>[1,30],'cabins'=>[1,60],
   'guide_language_id'=>[1,999999999]] as $key=>$range)
   $c[$key]=self::number($o[$key]??null,$range[0],$range[1]);
  return $c;
 }
 /** Decimal major amount to ten-thousandths, exact and bounded. */
 static function decimal($raw):?int {
  if(is_float($raw)){if(!is_finite($raw))return null;$raw=number_format($raw,4,'.','');}
  if(!is_string($raw)&&!is_int($raw))return null;
  if(!preg_match('/^([0-9]{1,9})(?:\.([0-9]{1,4}))?$/D',(string)$raw,$m))return null;
  $v=(int)$m[1]*10000+(int)str_pad($m[2]??'',4,'0');return $v>0?$v:null;
 }
 static function quantity(array $m,string $basis,array $c):?int {
  $a=$c['adults'];$n=$c['nights'];$r=$c['rooms'];$d=$c['days'];$g=$c['guides'];$v=$c['vehicles'];$b=$c['cabins'];
  $src=$m['quantity_source']??'basis';$fixed=self::number($m['fixed_quantity']??1,1,10000);
  // A person price is not an adult-only price for a mixed party without policy.
  if(in_array($basis,['per_person','per_person_night','per_person_trip'],true)&&
   ($c['children']!==0||$c['infants']!==0))return null;
  $expected=match($basis){
   'per_person','per_person_trip'=>'travelers','per_person_night'=>'basis',
   'per_room_night','per_cabin_night','per_guide_day'=>'basis',
   'per_vehicle'=>'vehicles','per_day'=>'days','per_cabin_trip'=>'basis',
   'per_trip','per_group','per_stay','per_item'=>'fixed',default=>null};
  if($expected===null||($src!=='basis'&&$src!==$expected))return null;
  return match($basis){
   'per_person','per_person_trip'=>$a,
   'per_person_night'=>$a&&$n?$a*$n:null,
   'per_room_night'=>$r&&$n?$r*$n:null,
   'per_cabin_night'=>$b&&$n?$b*$n:null,
   'per_cabin_trip'=>$b,
   'per_guide_day'=>$g&&$d?$g*$d:null,
   'per_vehicle'=>$v,'per_day'=>$d,
   'per_trip','per_group','per_stay'=>($src==='fixed'?$fixed:1),
   'per_item'=>$src==='fixed'?$fixed:null,
   default=>null};
 }
 /** Planning placement only: balanced adults across explicitly requested identical units. */
 static function adultUnitAllocation(int $adults,int $units,int $capacity):array|WP_Error {
  if(!function_exists('abk_validate_room_occupancy'))return new WP_Error('native_stay_occupancy_provider_missing');
  if($adults<1||$adults>60||$units<1||$units>30||$capacity<1||$capacity>60||$units>$adults)return new WP_Error('stay_unit_allocation_invalid');
  $base=intdiv($adults,$units);$remainder=$adults%$units;$rows=[];
  for($i=0;$i<$units;$i++)$rows[]=['adults'=>$base+($i<$remainder?1:0),'children'=>0];
  $verified=abk_validate_room_occupancy($units,$adults,0,$capacity,0,$capacity,$rows);
  if(is_wp_error($verified))return $verified;
  return ['unit_count'=>$units,'adults'=>$adults,'max_adults_per_unit'=>$capacity,'assignments'=>$verified,'uniform_occupancy'=>$remainder===0,'planning_only'=>true,'inventory_verified'=>false];
 }
 /** Ages are supplied at the specific service date, never inferred from child counts. */
 static function mixedStayAllocation(int $property,int $unit,int $rate,array $party,int $units,int $capacity,string $date,array $scenario,string $domain='accommodation',?int $maxAdults=null):array|WP_Error {
  if(!class_exists('MAD4B_Age_Aware_Stay',false)||!function_exists('abk_validate_room_occupancy'))return new WP_Error('native_age_occupancy_provider_missing');
  $a=self::number($party['adults']??null,1,60);$c=self::number($party['children']??null,0,50);$i=self::number($party['infants']??null,0,50);
  if(!$a||$c===null||$i===null||$c+$i<1||$c+$i>50||$units<1||$units>30||$capacity<1||$capacity>60||($scenario['service_date']??null)!==$date)return new WP_Error('stay_age_service_context_required');
  $rows=$scenario['assignments']??null;if(!is_array($rows)||!array_is_list($rows)||count($rows)!==$units)return new WP_Error('stay_age_assignment_invalid');
  $native=[];$children=0;$infants=0;
  foreach($rows as $row){
   if(!is_array($row)||array_diff(array_keys($row),['adults','child_ages','infant_ages'])||!is_int($row['adults']??null)||$row['adults']<1||$row['adults']>60)return new WP_Error('stay_age_assignment_invalid');
   $ca=$row['child_ages']??null;$ia=$row['infant_ages']??null;
   if(!is_array($ca)||!array_is_list($ca)||!is_array($ia)||!array_is_list($ia)||count($ca)+count($ia)>50)return new WP_Error('stay_age_assignment_invalid');
   $children+=count($ca);$infants+=count($ia);$native[]=['adults'=>$row['adults'],'children'=>count($ca)+count($ia),'child_ages'=>array_merge($ca,$ia)];
  }
  if($children!==$c||$infants!==$i)return new WP_Error('stay_age_count_mismatch');
  // Do not mislabel the age bands declared as child/infant in the stay policy.
  $policy=MAD4B_Age_Aware_Stay::resolve(['domain'=>$domain,'product_id'=>$property,'unit_id'=>$unit,'rate_id'=>$rate]);
  if(is_wp_error($policy))return $policy;
  $bands=$policy['policy']['bands']??[];if(!$bands)return new WP_Error('stay_age_policy_unconfigured');
  foreach($rows as $row)foreach(['child_ages'=>['child','children'],'infant_ages'=>['infant','infants']] as $field=>$ids)foreach($row[$field] as $age){
   $normalized=MAD4B_Age_Occupancy_Registry::normalize_age($age);if(is_wp_error($normalized))return $normalized;
   $matched=false;foreach($bands as $band)if(in_array($band['id'],$ids,true)&&$normalized>=$band['min_age']&&$normalized<=$band['max_age']){$matched=true;break;}
   if(!$matched)return new WP_Error('stay_age_category_scope_review_required');
  }

  $receipt=MAD4B_Age_Aware_Stay::preview(['room_occupancy'=>$native],$property,$unit,$rate,$a,$c+$i,$units,$domain);
  if(is_wp_error($receipt))return $receipt;if(!is_array($receipt)||!isset($receipt['capacity_children']))return new WP_Error('stay_age_policy_unconfigured');
  // For direct unit references only total occupancy is known; no extra adult/child limit is invented.
  $verified=abk_validate_room_occupancy($units,$a,$c+$i,$maxAdults??$capacity,$capacity,$capacity,$native,$receipt['capacity_children']);
  if(is_wp_error($verified))return $verified;
  return ['unit_count'=>$units,'adults'=>$a,'children'=>$c,'infants'=>$i,'max_total_occupancy_per_unit'=>$capacity,'assignments'=>$verified,'capacity_children'=>$receipt['capacity_children'],'age_policy_sha256'=>$receipt['policy_sha256'],'age_policy_sources'=>$receipt['sources'],'allocation_scenario_sha256'=>hash('sha256',wp_json_encode($scenario)),'service_date'=>$date,'planning_only'=>true,'inventory_verified'=>false,'supplier_age_cost_verified'=>false];
 }
 /** Cost-only source record: percentages in basis points, distinct from retail age policy. */
 static function supplierAgePolicy($raw):array|WP_Error {
  if(!class_exists('MAD4B_Age_Occupancy_Registry',false))return new WP_Error('native_age_occupancy_provider_missing');
  if(!is_array($raw)||array_diff(array_keys($raw),['valid_from','valid_to','bands']))return new WP_Error('supplier_age_cost_policy_invalid');
  foreach(['valid_from','valid_to'] as $k){$v=$raw[$k]??null;if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))return new WP_Error('supplier_age_cost_date_invalid');$d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d')!==$v)return new WP_Error('supplier_age_cost_date_invalid');}
  $bands=$raw['bands']??null;if($raw['valid_from']>$raw['valid_to']||!is_array($bands)||!array_is_list($bands)||!count($bands)||count($bands)>30)return new WP_Error('supplier_age_cost_policy_invalid');
  $out=[];$ranges=[];
  foreach($bands as $b){if(!is_array($b)||array_diff(array_keys($b),['category','min_age','max_age','factor_bps'])||!in_array($b['category']??null,['child','infant'],true)||!is_int($b['factor_bps']??null)||$b['factor_bps']<0||$b['factor_bps']>20000)return new WP_Error('supplier_age_cost_band_invalid');
   $lo=MAD4B_Age_Occupancy_Registry::age_cents($b['min_age']??null);$hi=MAD4B_Age_Occupancy_Registry::age_cents($b['max_age']??null);if(is_wp_error($lo)||is_wp_error($hi)||$lo>$hi)return new WP_Error('supplier_age_cost_band_invalid');
   foreach($ranges as $range)if($lo<=$range[1]&&$hi>=$range[0])return new WP_Error('supplier_age_cost_band_overlap');$ranges[]=[$lo,$hi];
   $out[]=['category'=>$b['category'],'min_age'=>$lo/100,'max_age'=>$hi/100,'factor_bps'=>$b['factor_bps']];
  }
  return ['valid_from'=>$raw['valid_from'],'valid_to'=>$raw['valid_to'],'bands'=>$out];
 }
 /** Extend an explicitly adult-based per-person acquisition amount once; no retail factors. */
 static function supplierAgeCost(array $record,array $party,array $allocation,array $scenario,int $nights,string $date):array|WP_Error {
  if(($record['minor_cost_treatment']??null)!=='supplier_age_factors'||!is_string($record['source_reference']??null)||trim($record['source_reference'])===''||!in_array($record['price_unit']??null,['per_person_night','per_person_trip'],true)||!in_array($record['currency']??null,self::CUR,true))return new WP_Error('supplier_age_cost_policy_required');
  $policy=self::supplierAgePolicy($record['minor_age_cost_policy']??null);if(is_wp_error($policy))return $policy;
  $basis=$record['price_unit'];if($nights<1||$nights>40||($basis==='per_person_trip'&&$nights!==1))return new WP_Error('supplier_age_cost_basis_invalid');
  $start=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));if(!$start||$start->format('Y-m-d')!==$date||$date<$policy['valid_from']||$start->modify('+'.($nights-1).' days')->format('Y-m-d')>$policy['valid_to'])return new WP_Error('supplier_age_cost_date_uncovered');
  if(($allocation['service_date']??null)!==$date||($scenario['service_date']??null)!==$date||empty($allocation['age_policy_sha256'])||($allocation['allocation_scenario_sha256']??null)!==hash('sha256',wp_json_encode($scenario)))return new WP_Error('supplier_age_cost_allocation_required');
  foreach(['adults','children','infants'] as $k)if(!is_int($party[$k]??null)||($allocation[$k]??null)!==$party[$k])return new WP_Error('supplier_age_cost_allocation_required');
  $bps=$party['adults']*10000;$counts=['child'=>0,'infant'=>0];$detail=[];
  foreach(($scenario['assignments']??[]) as $row)foreach(['child'=>'child_ages','infant'=>'infant_ages'] as $cat=>$field)foreach(($row[$field]??[]) as $age){
   $v=MAD4B_Age_Occupancy_Registry::age_cents($age);if(is_wp_error($v))return $v;$match=null;
   foreach($policy['bands'] as $b)if($b['category']===$cat&&$v>=round($b['min_age']*100)&&$v<=round($b['max_age']*100)){$match=$b;break;}
   if(!$match)return new WP_Error('supplier_age_cost_band_missing');$bps+=$match['factor_bps'];$counts[$cat]++;$detail[]=['category'=>$cat,'factor_bps'=>$match['factor_bps']];
  }
  if($counts['child']!==$party['children']||$counts['infant']!==$party['infants'])return new WP_Error('supplier_age_cost_allocation_required');
  $dec=self::decimal($record['amount']??null);$qty=$bps*$nights;
  if(!$dec||$qty<1||$dec>intdiv(PHP_INT_MAX-999999,$qty))return new WP_Error('supplier_age_cost_arithmetic_invalid');
  $minor=intdiv($dec*$qty+999999,1000000);if($minor>self::LIMIT)return new WP_Error('supplier_age_cost_arithmetic_invalid');
  return ['reference_cost'=>$minor/100,'currency'=>$record['currency'],'adult_equivalent_bps'=>$bps,'quantity_basis'=>$basis,'minor_cost_factors'=>$detail,'source_total_minor'=>$minor,'valid_from'=>$policy['valid_from'],'valid_to'=>$policy['valid_to'],'commercially_approved'=>false];
 }
 /** A selected unit's private cost, not the public rate or a dated meal-inclusive quote. */
 static function familyRoomReference(int $property,int $unit,array $party,int $rooms,int $nights,string $date,array $scenario):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$property)||!current_user_can('edit_post',$unit)||get_post_type($property)!=='properties'||get_post_status($property)!=='publish'||get_post_type($unit)!=='units'||get_post_status($unit)!=='publish'||!function_exists('abk_entity_map')||!function_exists('abk_meta'))return new WP_Error('family_room_scope_unverified');
  $map=abk_entity_map();if(is_wp_error($map))return $map;
  global $wpdb;$table=$wpdb->prefix.$map['relation_table_suffix'];
  if((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE rel_id=%d AND parent_object_id=%d AND child_object_id=%d",(int)$map['relation_id'],$property,$unit))!==1)return new WP_Error('family_room_scope_unverified');
  $capacity=self::number(abk_meta($unit,'max_occupancy'),1,60);if(!$capacity||$nights<1||$nights>40)return new WP_Error('family_room_capacity_required');
  $allocation=self::mixedStayAllocation($property,$unit,0,$party,$rooms,$capacity,$date,$scenario);if(is_wp_error($allocation))return $allocation;
  $cost=get_post_meta($unit,'_mad4b_direct_cost_v1',true);
  if(!is_array($cost)||($cost['contract']??null)!=='mad4b.private-direct-acquisition-cost.v1'||!in_array($cost['price_unit']??null,['per_room_night','per_person_night'],true)||!is_string($cost['source_reference']??null)||trim($cost['source_reference'])===''||!in_array($cost['currency']??null,self::CUR,true))return new WP_Error('family_room_acquisition_cost_policy_required');
  if($cost['price_unit']==='per_person_night'){
   $weighted=self::supplierAgeCost($cost,$party,$allocation,$scenario,$nights,$date);if(is_wp_error($weighted))return $weighted;
   return $weighted+['status'=>'family_room_undated_acquisition_reference_only','property_id'=>$property,'unit_id'=>$unit,'quantity'=>null,'unit_amount'=>$cost['amount'],'unit_allocation'=>$allocation,'meal_plan_verified'=>false,'date_coverage_verified'=>false];
  }
  if(($cost['minor_cost_treatment']??null)!=='included_in_unit_cost')return new WP_Error('family_room_acquisition_cost_policy_required');
  $currency=$cost['currency'];$line=self::line('family-room:'.$unit,$cost['amount']??null,$currency,$rooms*$nights,$currency,null);
  if(!is_int($line['source_total_minor']))return new WP_Error('family_room_cost_invalid');
  return ['status'=>'family_room_undated_acquisition_reference_only','property_id'=>$property,'unit_id'=>$unit,'reference_cost'=>$line['source_total_minor']/100,'currency'=>$currency,'quantity'=>$rooms*$nights,'unit_amount'=>$cost['amount'],'unit_allocation'=>$allocation,'meal_plan_verified'=>false,'date_coverage_verified'=>false,'commercially_approved'=>false];
 }
 static function fxSnapshot():?array {
  if(!function_exists('pricing_public_fx_snapshot'))return null;
  $s=pricing_public_fx_snapshot();return is_array($s)?$s:null;
 }
 /** A single original public FX snapshot for the whole preview; never commercial FX approval. */
 static function conversion(string $from,string $to,?array $fx):?float {
  if(!in_array($from,self::CUR,true)||!in_array($to,self::CUR,true))return null;
  if($from===$to)return 1.0;
  if(($fx['base']??null)!=='USD'||!is_array($fx['rates']??null))return null;
  $stamp=strtotime((string)($fx['fetched_at']??''));if(!$stamp||abs(time()-$stamp)>172800)return null;
  $a=$from==='USD'?1:($fx['rates'][$from]??null);$b=$to==='USD'?1:($fx['rates'][$to]??null);
  if(!is_numeric($a)||!is_numeric($b)||!is_finite((float)$a)||!is_finite((float)$b)||(float)$a<=0||(float)$b<=0)return null;
  $rate=(float)$b/(float)$a;return is_finite($rate)&&$rate>0&&$rate<=100000?$rate:null;
 }
 static function line(string $key,$amount,string $currency,int $qty,string $target,?array $fx):array {
  $dec=self::decimal($amount);$rate=self::conversion($currency,$target,$fx);
  $out=['line_key'=>$key,'unit_amount'=>$amount,'source_currency'=>$currency,'quantity'=>$qty,
   'source_total_minor'=>null,'target_currency'=>$target,'target_total_minor'=>null,
   'fx_rate'=>$rate,'fx_status'=>$currency===$target?'same_currency':'public_reference_only','status'=>'missing_amount_or_quantity'];
  if(!$dec||$qty<1||$qty>100000||$dec>intdiv(PHP_INT_MAX-99,$qty))return $out;
  $scaled=$dec*$qty;$minor=intdiv($scaled+99,100);
  if($minor>self::LIMIT)return $out;
  $out['source_total_minor']=$minor;
  if($rate===null){$out['status']='fx_reference_missing';return $out;}
  // Convert exact extended source cost (not rounded per unit); round once per line.
  $converted=$scaled*$rate/100;
  if(!is_finite($converted)||$converted>self::LIMIT){$out['status']='amount_limit_exceeded';return $out;}
  $out['target_total_minor']=$currency===$target?$minor:(int)ceil($converted);
  $out['status']='reference_cost_calculated';return $out;
 }
 static function identity(array $v):string {
  $m=$v['mapping']??[];
  return hash('sha256',json_encode([$v['entity_kind']??null,$v['entity_type']??null,$v['entity_id']??null,
    $m['repeater_field']??null,$v['row_key']??null,$m['amount_field']??null],JSON_UNESCAPED_SLASHES));
 }
 static function totals(array $lines):array {
  $sum=0;$by=[];$missing=0;$count=0;
  foreach($lines as $l){
   $source=$l['source_total_minor']??null;$target=$l['target_total_minor']??null;
   if(is_int($source)){$cur=$l['source_currency'];$by[$cur]=($by[$cur]??0)+$source;}
   if(!is_int($target)||$sum>self::LIMIT-$target){$missing++;continue;}$sum+=$target;$count++;
  }
  ksort($by);return ['source_subtotals_minor'=>$by,'converted_reference_subtotal_minor'=>$count?$sum:null,
   'converted_line_count'=>$count,'unpriced_line_count'=>$missing];
 }
 static function profit(?int $cost,?string $currency):?array {
  if(!$cost||!$currency||!class_exists('MAD4B_Company_Global_Profit_V1',false))return null;
  $r=MAD4B_Company_Global_Profit_V1::preview($cost,$currency);
  if(is_wp_error($r))return ['error'=>$r->get_error_code()];
  return $r+['partial_scope_only'=>true,'commercial_price_approved'=>false];
 }
 /** Registry candidates remain separate from native accommodation/guide cost to avoid double counting. */
 static function generic(array $rows,array $c,?array $fx):array {
  $groups=[];$unassigned=0;$blockers=[];$lines=[];$other=[];$used=[];
  foreach($rows as $row){
   if(!str_starts_with((string)($row['source']??''),'registry:'))continue;
   $v=$row['value']??[];$m=$v['mapping']??[];
   if(($row['component']??'')==='Registry candidate limit')$blockers[]='partial_candidate_set';
   if(empty($m['component_key'])){$unassigned++;continue;}
   $groups[$m['component_key']][]=$row;
  }
  foreach($groups as $key=>$group){
   $policy=$group[0]['value']['mapping'];$mode=$policy['selection_mode']??'manual';
   $role=$policy['component_role']??'conditional';$inc=$policy['inclusion']??'included';
   $p=static fn($m)=>json_encode(array_intersect_key($m,array_flip(['component_role','selection_mode','inclusion','quantity_source','fixed_quantity'])));
   $valid=[];$issues=[];$seen=[];
   foreach($group as $row){
    $v=$row['value'];$m=$v['mapping'];
    if($p($m)!==$p($policy)){$issues[]='conflicting_component_policies';continue;}
    $id=self::identity($v);if(isset($seen[$id])){$issues[]='duplicate_source_instance';continue;}$seen[$id]=true;
    $basis=$v['basis']??null;$cur=$v['currency']??null;
    $qty=is_string($basis)?self::quantity($m,$basis,$c):null;
    if(($row['status']??'')!=='reverify'||!$qty||!is_string($cur)||!$c['currency']){$issues[]='missing_cost_or_quantity';continue;}
    $l=self::line($key.':'.$id,$v['amount'],$cur,$qty,$c['currency'],$fx);
    if($l['target_total_minor']===null){$issues[]=$l['status'];continue;}
    $valid[]=$l+['identity'=>$id,'source_entity_id'=>$v['entity_id']??null,'row_key'=>$v['row_key']??null,
      'basis'=>$basis,'priority'=>(int)($m['priority']??100),'weight'=>(int)($m['weight']??100)];
   }
   if($role!=='required'||$inc!=='included'){
    $other[]=['component_key'=>$key,'role'=>$role,'inclusion'=>$inc,'reference_candidates'=>$valid,'blockers'=>array_values(array_unique($issues))];
    if($inc==='included'&&$role==='conditional')$blockers[]=$key.':condition_unresolved';
    continue;
   }
   if($mode==='manual')$issues[]='manual_selection_required';
   if(!$valid)$issues[]='no_calculable_reference';
   if($issues){foreach(array_unique($issues) as $issue)$blockers[]=$key.':'.$issue;continue;}
   if(in_array($mode,['priority','cheapest_eligible'],true)){
    // Do not compare different billing bases even after FX; stage/eligibility are unverified.
    if(count(array_unique(array_column($valid,'basis')))!==1){$blockers[]=$key.':incomparable_basis';continue;}
    usort($valid,static fn($a,$b)=>($mode==='priority'?($a['priority']<=>$b['priority']):($a['target_total_minor']<=>$b['target_total_minor']))
      ?:($b['weight']<=>$a['weight'])?:($a['target_total_minor']<=>$b['target_total_minor'])?:strcmp($a['identity'],$b['identity']));
    $valid=[$valid[0]];
   }elseif($mode!=='all_required'){$blockers[]=$key.':invalid_selection_mode';continue;}
   foreach($valid as $l){
    if(isset($used[$l['identity']])){$blockers[]=$key.':source_already_counted';continue;}
    $used[$l['identity']]=true;$lines[]=$l;
   }
  }
  if($unassigned)$blockers[]='ungrouped_registry_references';
  if(!$groups)$blockers[]='no_grouped_registry_components';
  $t=self::totals($lines);
  return ['scope'=>'registry_only_not_merged_with_native','lines'=>$lines,'optional_extra_conditional'=>$other,
   'component_count'=>count($groups),'blockers'=>array_values(array_unique($blockers))]+$t+
   ['profit_preview'=>!$blockers&&!$t['unpriced_line_count']?self::profit($t['converted_reference_subtotal_minor'],$c['currency']):null,
    'native_eligibility_verified'=>false,'commercial_total_minor'=>null];
 }
 /** Compose admission-only and explicitly reviewed standalone daily references; never approve supplier cost. */
 static function dailyAdmissions(array $daily,array $c,?array $fx):array {
  $out=['lines'=>[],'blockers'=>[],'included_component_keys'=>[]];
  if(($daily['fresh']??false)!==true){$out['blockers'][]='daily_itinerary_review_missing_or_stale';return $out;}
  foreach(['date','currency','tier_id','adults','children','infants'] as $k){if(!array_key_exists($k,$daily['inspection_context']??[])||($daily['inspection_context'][$k]??null)!==($c[$k]??null)){$out['blockers'][]='daily_cost_context_mismatch';return $out;}}
  if(($daily['inspection_fx_sha256']??null)!==hash('sha256',wp_json_encode($fx))){$out['blockers'][]='daily_cost_fx_snapshot_mismatch';return $out;}
  $groups=[];$registryGroups=[];$keys=[];$invalidKeys=[];
  foreach((array)($daily['rows']??[]) as $row){
   if(!is_array($row)){$out['blockers'][]='daily_component_invalid';continue;}
   if(($row['inclusion']??null)!=='included')continue;
   $key=$row['component_key']??null;if(!is_string($key)||$key===''){$out['blockers'][]='daily_component_identity_missing';continue;}
   if(isset($keys[$key]))$invalidKeys[$key]=true;$keys[$key]=true;
   if(in_array($row['component_type']??null,['accommodation','guide','transportation'],true))continue;
   if(($row['tier_id']??0)&&($row['tier_id']??0)!==($c['tier_id']??0))continue;
   if(($row['requirement']??null)!=='required'){$out['blockers'][]=$key.':inclusion_review_required';continue;}
   if(str_starts_with((string)($row['component_type']??''),'registry:')){
    $ref=$row['registry_reference']??[];$identity=$ref['identity']??null;$day=$row['day_key']??null;
    if(($row['native_overlap_review']??'')!=='standalone_supplier_reference'||!is_string($identity)||!preg_match('/^[a-f0-9]{64}$/D',$identity)||!is_string($day)||!isset($daily['days'][$day])){$out['blockers'][]=$key.':standalone_cost_scope_review_required';continue;}
    $registryGroups[$day.':'.$identity][]=$row;continue;
   }
   if(($row['component_type']??null)!=='tickets'||($row['source_type']??null)!=='attraction'){$out['blockers'][]=$key.':cross_provider_cost_scope_review_required';continue;}
   $day=$row['day_key']??'';$ref=$row['source_ref']??0;
   if(!is_string($day)||$day===''||!is_int($ref)||$ref<1){$out['blockers'][]=$key.':admission_identity_invalid';continue;}
   $canonical=(int)apply_filters('wpml_object_id',$ref,'attractions',false,'en');
   $groups[$day.':'.($canonical?:$ref)][]=$row;
  }
  foreach($groups as $identity=>$rows){
   $row=$rows[0];$key=$row['component_key'];
   if(count($rows)!==1||isset($invalidKeys[$key])){$out['blockers'][]=$key.':duplicate_admission_scope';continue;}
   $resolved=$row['entrance_source']['dated_reference']??[];
   $date=class_exists('MAD4B_Entrance_Source_Rates_V1',false)?MAD4B_Entrance_Source_Rates_V1::serviceDate($c['date'],$daily['days'][$row['day_key']]??[]):null;
   if(!$date||($row['state']??null)!=='entrance_reference_calculated'||($resolved['status']??null)!=='entrance_reference_calculated'||($resolved['service_date']??null)!==$date||($row['quantity_source']??null)!=='basis'){$out['blockers'][]=$key.':admission_reference_missing';continue;}
   $entries=[];$sum=0;$valid=true;$partKeys=[];
   foreach((array)($resolved['lines']??[]) as $i=>$l){
    $source=$l['source_total_minor']??null;$target=$l['target_total_minor']??null;$cur=$l['source_currency']??null;$fee=$l['fee_key']??null;$category=$l['visitor_category']??null;
    if(!is_int($source)||$source<0||!is_int($target)||$target<0||!is_string($cur)||!in_array($cur,self::CUR,true)||($l['target_currency']??null)!==$c['currency']||($l['price_role']??null)!=='entrance_cost_reference'||!is_string($fee)||!is_string($category)||isset($partKeys[$fee.':'.$category])||empty($l['evidence_ref'])){$valid=false;break;}
    $partKeys[$fee.':'.$category]=true;
    $rate=self::conversion($cur,$c['currency'],$fx);if($rate===null||$sum>self::LIMIT-$target){$valid=false;break;}
    $sum+=$target;$entries[]=$l+['line_key'=>'daily:admission:'.$key.':'.$i,'basis'=>'native_extended_admission_cost','day_key'=>$row['day_key'],'service_date'=>$date,'attraction_id'=>$row['source_ref']];
    // The resolver supplies extended amounts. Keep its rounding and replace the fee-only key.
    $entries[count($entries)-1]['line_key']='daily:admission:'.$key.':'.$i;
   }
   if(!$valid||!$entries||$sum!==($resolved['reference_total_minor']??null)){$out['blockers'][]=$key.':admission_total_mismatch';continue;}
   $out['lines']=array_merge($out['lines'],$entries);$out['included_component_keys'][]=$key;
  }
  foreach($registryGroups as $identity=>$rows){
   $row=$rows[0];$key=$row['component_key'];$ref=$row['registry_reference'];$l=$row['reference_line']??[];
   if(count($rows)!==1||isset($invalidKeys[$key])){$out['blockers'][]=$key.':duplicate_daily_source_scope';continue;}
   // Never import a native provider-owned field or known retail amount via registry aliases.
   $reserved=['properties','units','property-rates','tour-rates','transportations','transport-rates','attractions','guide-languages'];
   $sp=(string)($ref['source_provider']??'');
   $admitted_sp=[''=>true,'company_tour_sheet'=>true,'company_transport_sheet'=>true,'native_cct'=>true,'google_sheets_sync'=>true];
   if(class_exists('MAD4B_Cost_Source_Registry_V1',false)&&method_exists('MAD4B_Cost_Source_Registry_V1','providers')){
    foreach(array_keys(MAD4B_Cost_Source_Registry_V1::providers()) as $apk){if($apk!=='company_hotel_sheet')$admitted_sp[$apk]=true;}
   }
   $sp_ok=array_key_exists($sp,$admitted_sp);
   if(($row['state']??null)!=='reference_calculated'||empty($ref['source_published'])||($ref['role']??null)!=='unverified_cost_reference'||!empty($ref['source_issue'])||!$sp_ok||in_array($ref['source_type']??null,$reserved,true)||preg_match('/(?:start_price|selling|retail|sale_price|^price$|^base_amount$)/i',(string)($ref['amount_field']??''))||!in_array($ref['basis']??null,['per_person','per_group','per_day','per_item'],true)){$out['blockers'][]=$key.':standalone_source_not_eligible';continue;}
   $date=class_exists('MAD4B_Entrance_Source_Rates_V1',false)?MAD4B_Entrance_Source_Rates_V1::serviceDate($c['date'],$daily['days'][$row['day_key']]??[]):null;
   if(!$date||!is_int($l['quantity']??null)||!is_string($l['source_currency']??null)){$out['blockers'][]=$key.':daily_reference_missing';continue;}
   $check=self::line('daily:service:'.$key,$l['unit_amount']??null,$l['source_currency'],$l['quantity'],$c['currency'],$fx);
   if(!is_int($check['target_total_minor'])||$check['source_total_minor']!==($l['source_total_minor']??null)||$check['target_total_minor']!==($l['target_total_minor']??null)){$out['blockers'][]=$key.':daily_reference_total_mismatch';continue;}
   $out['lines'][]=$check+['basis'=>'standalone_daily_supplier_reference','day_key'=>$row['day_key'],'service_date'=>$date,'source_identity'=>$ref['identity'],'source_id'=>$ref['source_id']];$out['included_component_keys'][]=$key;
  }
  if(!empty($daily['unmapped_days']))$out['blockers'][]='daily_itinerary_coverage_incomplete';
  return $out;
 }
 /** Report declared coverage separately from commercial admission; absence is not zero cost. */
 static function coverageSummary(array $preflight,array $native):array {
  $stages=(array)($preflight['stages']??[]);$keys=[];$priced=[];
  foreach($stages as $row){$key=$row['stage_key']??null;if(is_string($key)&&$key!=='')$keys[]=$key;}
  foreach((array)($native['lines']??[]) as $line){$key=$line['line_key']??'';if(is_string($key)&&str_starts_with($key,'native:')&&in_array(substr($key,7),$keys,true)&&is_int($line['target_total_minor']??null))$priced[]=substr($key,7);}
  $transport=$preflight['transport_itinerary_coverage']??[];$guide=$preflight['native_guide_cost_references']??[];$daily=$preflight['daily_component_cost_review']??[];
  $guidePriced=($native['guide_reference_state']??null)==='not_required'||($native['guide_reference_state']??null)==='costed';
  $dailyMissing=[];$included=(array)($native['included_daily_component_keys']??[]);
  foreach((array)($daily['rows']??[]) as $row){if(($row['inclusion']??null)!=='included'||in_array($row['component_type']??null,['accommodation','guide','transportation'],true))continue;$key=$row['component_key']??'';if(($row['tier_id']??0)&&($row['tier_id']??0)!==($preflight['tier_id']??0))continue;if(!in_array($key,$included,true))$dailyMissing[]=$key;}
  $groups=['stay_stages'=>['required'=>count($stages),'costed'=>count(array_unique($priced)),'state'=>$stages&&count(array_unique($keys))===count($stages)&&count(array_unique($priced))===count($stages)&&empty($preflight['source_errors'])?'declared_references_costed':'missing_or_unpriced'],
   'road_transfers'=>['required'=>$transport['required_count']??null,'costed'=>$transport['matched_count']??null,'state'=>($transport['declared_requirements_covered']??false)===true?'declared_requirements_matched':'coverage_unverified'],
   'guide'=>['state'=>$guidePriced?($native['guide_reference_state']==='not_required'?'explicitly_not_required':'declared_reference_costed'):'coverage_unverified'],
   'daily_services'=>['state'=>($daily['fresh']??false)===true&&empty($daily['unmapped_days'])&&!$dailyMissing?'reviewed_rows_matched':'coverage_unverified','unmatched_required_keys'=>$dailyMissing]];
  return ['groups'=>$groups,'declared_reference_coverage_only'=>true,'commercial_cost_approved'=>false,'complete_package_cost_minor'=>null,'commercial_blockers'=>['supplier_cost_receipts','supplier_inventory_and_exact_service_scope','commercial_fx_tax_and_price_admission']];
 }
 /** Explicit what-if tax preview using Woo's current base standard rates; not customer tax determination. */
 static function financialIllustration(array $native,array $c,bool $taxScenario=false):array {
  $out=['status'=>'reference_cost_unavailable','cost_minor'=>null,'profit_minor'=>null,'net_minor'=>null,'tax_minor'=>null,'gross_minor'=>null,'currency'=>$c['currency']??null,'tax_status'=>'not_requested','commercially_approved'=>false,'rate_generation_ready'=>false,'checkout_ready'=>false];
  $cost=$native['converted_reference_subtotal_minor']??null;$currency=$out['currency'];
  if(!is_int($cost)||$cost<=0||!in_array($currency,self::CUR,true))return $out;
  $out['cost_minor']=$cost;$profit=self::profit($cost,$currency);
  if(!is_array($profit)||isset($profit['error']))return array_replace($out,['status'=>'company_profit_policy_unavailable','profit_error'=>$profit['error']??null]);
  $out=array_replace($out,['status'=>'partial_reference_illustration_only','profit_minor'=>$profit['profit_minor'],'net_minor'=>$profit['indicative_selling_price_minor'],'profit_policy'=>$profit['policy'],'unpriced_line_count'=>$native['unpriced_line_count']??null]);
  if(!$taxScenario)return $out;
  if(!function_exists('wc_tax_enabled')||!class_exists('WC_Tax')||!function_exists('wc_get_price_decimals'))return array_replace($out,['tax_status'=>'woocommerce_tax_provider_unavailable']);
  if(!wc_tax_enabled())return array_replace($out,['tax_status'=>'woocommerce_tax_disabled']);
  if(wc_get_price_decimals()!==2)return array_replace($out,['tax_status'=>'woocommerce_currency_precision_review_required']);
  $rates=WC_Tax::get_base_tax_rates('');if(!is_array($rates)||!$rates)return array_replace($out,['tax_status'=>'woocommerce_base_standard_rates_missing']);
  $taxes=WC_Tax::calc_tax($out['net_minor']/100,$rates,false);if(!is_array($taxes)||!$taxes)return array_replace($out,['tax_status'=>'woocommerce_tax_calculation_unavailable']);
  $sum=0.0;foreach($taxes as $tax){if(!is_numeric($tax)||!is_finite((float)$tax)||$tax<0)return array_replace($out,['tax_status'=>'woocommerce_tax_amount_invalid']);$sum+=(float)$tax;}
  if(!is_finite($sum)||$sum>self::LIMIT/100)return array_replace($out,['tax_status'=>'woocommerce_tax_amount_invalid']);
  $minor=(int)round($sum*100,0,PHP_ROUND_HALF_UP);
  return array_replace($out,['tax_status'=>'illustrative_woocommerce_base_standard_tax','tax_minor'=>$minor,'gross_minor'=>$out['net_minor']+$minor,'tax_rate_ids'=>array_keys($rates),'tax_scope'=>'hypothetical_taxable_standard_class_at_shop_base','tax_rates_sha256'=>hash('sha256',wp_json_encode($rates))]);
 }
 static function native(array $preflight,array $c,?array $fx,bool $previewMargin=true):array {
  $lines=[];$blockers=(array)($preflight['missing_cost_groups']??$preflight['missing_groups']??[]);
  $seen=[];$target=$c['currency'];$guide=$preflight['native_guide_cost_references']??[];
  if(!$target)return ['blockers'=>['target_currency_invalid'],'commercial_total_minor'=>null];
  if(!empty($preflight['missing_source_errors'])||!empty($preflight['source_errors']))$blockers[]='native_stage_source_errors';
  foreach((array)($preflight['stages']??[]) as $s){
   $key=(string)($s['stage_key']??$s['key']??'');
   if(!$key||isset($seen[$key])){$blockers[]='duplicate_or_missing_native_stage';continue;}$seen[$key]=true;
   if(isset($s['family_room_reference'])){
    $allocation=$s['family_room_reference']['unit_allocation']??[];$aligned=($s['family_room_trip_start_date']??null)===$c['date']&&($allocation['unit_count']??null)===($c['rooms']??null);
    foreach(['adults','children','infants'] as $k)$aligned=$aligned&&is_int($c[$k]??null)&&($allocation[$k]??null)===$c[$k];
    if(!$aligned){$blockers[]=$key.':family_room_context_mismatch';continue;}
    $blockers[]=$key.':family_room_date_and_meal_scope_unverified';
   }
   $cur=$s['currency']??$preflight['currency']??null;
   if(!is_string($cur)||!self::decimal($s['reference_cost']??null)){$blockers[]=$key.':cost_missing';continue;}
   // Native stage already includes the entire room/party/night quantity. Never multiply again.
   $lines[]=self::line('native:'.$key,$s['reference_cost'],$cur,1,$target,$fx)+['basis'=>'native_extended_stage_total','property_id'=>$s['property_id']??$s['pricing_property_id']??null,'cost_rate_id'=>$s['cost_rate_id']??null];
  }
  $transport=$preflight['selected_transport_cost_reference']??null;
  $noTransport=($preflight['transport_itinerary_coverage']['declared_requirements_covered']??false)===true&&($preflight['transport_itinerary_coverage']['required_count']??null)===0&&empty($transport['selected_route_inputs'])&&empty($transport['lines']);
  if(is_array($transport)&&!$noTransport){
   $party=$transport['party']??[];$aligned=($transport['trip_start_date']??null)===$c['date'];
   foreach(['adults','children','infants'] as $k)$aligned=$aligned&&is_int($c[$k]??null)&&($party[$k]??null)===$c[$k];
   if(($transport['status']??'')!=='selected_transport_cost_reference_only'||!$aligned||empty($transport['saved_selection_coverage_verified']))$blockers[]='selected_transport_scope_or_occupancy_unverified';
   else{
    $seenTransport=[];$transportLines=[];$sum=0;$valid=true;
    foreach((array)($transport['lines']??[]) as $row){
     $key=$row['stage_key']??null;$amount=$row['selected_line_cost_egp']??null;
     if(!is_string($key)||$key===''||isset($seenTransport[$key])||!self::decimal($amount)){$valid=false;break;}$seenTransport[$key]=true;$sum+=(float)$amount;
     $transportLines[]=self::line('native:transport:'.$key,$amount,'EGP',1,$target,$fx)+['basis'=>'native_extended_transport_stage_total','transportation_id'=>$row['transportation_id']??null,'service_date'=>$row['service_date']??null,'quantity_vehicles'=>$row['quantity_vehicles']??null];
    }
    if(!$valid||!$transportLines||!is_numeric($transport['cost_egp']??null)||abs($sum-(float)$transport['cost_egp'])>0.005)$blockers[]='selected_transport_line_total_mismatch';
    else $lines=array_merge($lines,$transportLines);
    if(empty($transport['whole_itinerary_covered']))$blockers[]='transport_whole_itinerary_coverage_unverified';
   }
  }
  $language=$c['guide_language_id'];$options=(array)($guide['priced_language_options']??[]);
  $guideState='unpriced';
  if(($guide['zero_cost_reference']['tier']??null)==='not_required'&&($guide['zero_cost_reference']['cost']??null)===0&&!empty($guide['zero_cost_reference']['cost_fingerprint']))$guideState='not_required';
  elseif($language===null)$blockers[]='guide_language_selection_required';
  else{
   $matches=array_values(array_filter($options,static fn($g)=>(int)($g['language_id']??0)===$language));
   if(count($matches)!==1||!self::decimal($matches[0]['internal_cost']??null)||!is_string($matches[0]['currency']??null))
    $blockers[]='guide_cost_reference_missing';
   else{
    $g=$matches[0];$qty=$c['guides'];
    if(!$qty)$blockers[]='guide_count_required';
    else {$line=self::line('native:guide:'.$language,$g['internal_cost'],$g['currency'],$qty,$target,$fx)+['basis'=>'native_whole_program_per_guide','guide_language_id'=>$language];$lines[]=$line;if(is_int($line['target_total_minor']))$guideState='costed';}
   }
  }
  $admissions=self::dailyAdmissions((array)($preflight['daily_component_cost_review']??[]),$c,$fx);
  if(isset($preflight['daily_component_cost_review'])){$lines=array_merge($lines,$admissions['lines']);$blockers=array_merge($blockers,$admissions['blockers']);}
  $t=self::totals($lines);
  if($t['unpriced_line_count'])$blockers[]='native_line_fx_or_amount_missing';
  return ['scope'=>'native_partial_reference_only','guide_reference_state'=>$guideState,'lines'=>$lines,'included_daily_admission_keys'=>array_values(array_filter($admissions['included_component_keys'],static fn($key)=>!in_array('daily:service:'.$key,array_column($admissions['lines'],'line_key'),true))),'included_daily_component_keys'=>$admissions['included_component_keys'],'blockers'=>array_values(array_unique($blockers))]+$t+
   ['profit_preview'=>$previewMargin?self::profit($t['converted_reference_subtotal_minor'],$target):null,'commercial_total_minor'=>null];
 }
 /** Revalidate persisted native stay receipts before extending their unit cost.
  * Source currency subtotals only: no FX, profit, tax, or package approval.
  */
 static function verifiedStayComposition(int $tour,int $tier,string $departure,int $adults):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('stay_composition_forbidden');
  $date=DateTimeImmutable::createFromFormat('!Y-m-d',$departure,new DateTimeZone('UTC'));
  if(!$date||$date->format('Y-m-d')!==$departure||$tier<1||!in_array($adults,[1,2,3],true))return new WP_Error('stay_composition_scope_invalid');
  $a=MAD4B_Package_Supplier_Admission_V1::class;
  if(!is_callable([$a,'verifiedReceiptReadback']))return new WP_Error('stay_composition_receipt_provider_missing');
  $plan=get_post_meta($tour,'_mad4b_package_accommodation_source_plan_v1',true);$links=get_post_meta($tour,$a::LINK_META,true);
  $stages=$a::sourceStages($tour,$plan,$links);if(is_wp_error($stages))return $stages;
  $out=['contract'=>'mad4b.verified-stay-cost-composition.v1','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'expected_stages'=>count($stages),'lines'=>[],'blockers'=>[],'source_subtotals_minor'=>[],'stay_cost_coverage_complete'=>false,'commercial_total_minor'=>null,'rate_generation_ready'=>false,'checkout_ready'=>false];
  foreach($stages as $stage){
   $key=$stage['stage_key'];$service=$date->modify('+'.($stage['source_day_start']-1).' days')->format('Y-m-d');
   $receipt=$a::occupancyReceipt($stage,$adults,0,0,$service);
   if(is_wp_error($receipt)){$out['blockers'][]=$key.':'.$receipt->get_error_code();continue;}
   $proof=$a::verifiedReceiptReadback($tour,$tier,$departure,$key,$receipt);
   if(is_wp_error($proof)){$out['blockers'][]=$key.':'.$proof->get_error_code();continue;}
   $basis=$proof['basis'];$currency=$proof['currency'];$minor=$proof['unit_cost_minor'];$kind=$stage['lodging_kind'];
   $rooms=null;$cabins=null;
   if($basis==='per_room_night'){
    $rooms=self::number($receipt['room_count']??null,1,30);$unit=(int)($receipt['unit_id']??0);
    $stock=$receipt['availability']??[];
    $capacity=$unit?(int)get_post_meta($unit,'unit_max_occupancy',true):0;
    if(!$rooms||!$unit||!$capacity||($stock['quantity_unit']??null)!=='room'||($stock['available_quantity']??0)<$rooms||is_wp_error(self::adultUnitAllocation($adults,$rooms,$capacity))){$out['blockers'][]=$key.':room_quantity_or_capacity_unverified';continue;}
   }
   if(in_array($basis,['per_cabin_night','per_cabin_trip'],true))$cabins=self::number($receipt['cabin_count']??null,1,30);
   $context=self::context(['adults'=>$adults,'children'=>0,'infants'=>0,'rooms'=>$rooms,'cabins'=>$cabins,'nights'=>$stage['nights'],'currency'=>$currency]);
   $qty=self::quantity(['quantity_source'=>'basis'],$basis,$context);
   if(!is_int($qty)||$qty<1||!is_int($minor)||$minor<1||!in_array($currency,self::CUR,true)||$minor>intdiv(self::LIMIT,$qty)){$out['blockers'][]=$key.':verified_cost_arithmetic_invalid';continue;}
   $total=$minor*$qty;$subtotal=$out['source_subtotals_minor'][$currency]??0;
   if($subtotal>self::LIMIT-$total){$out['blockers'][]=$key.':verified_cost_subtotal_overflow';continue;}
   $out['source_subtotals_minor'][$currency]=$subtotal+$total;
   $out['lines'][]=['stage_key'=>$key,'kind'=>$kind,'service_date'=>$service,'basis'=>$basis,'currency'=>$currency,'unit_cost_minor'=>$minor,'quantity'=>$qty,'source_total_minor'=>$total,'receipt_sha256'=>$proof['receipt_sha256'],'verification_sha256'=>$proof['verification_sha256']];
  }
  if(get_post_meta($tour,'_mad4b_package_accommodation_source_plan_v1',true)!==$plan||get_post_meta($tour,$a::LINK_META,true)!==$links)return new WP_Error('stay_composition_source_changed');
  $out['stay_cost_coverage_complete']=count($out['lines'])===$out['expected_stages']&&!$out['blockers'];
  $out['composition_sha256']=hash('sha256',wp_json_encode($out));
  return $out;
 }
 /** Native daily admissions, preserving source currencies and independent from the indicative total. */
 static function verifiedEntranceComposition(int $tour,int $tier,string $departure,int $adults,string $nationality):array|WP_Error {
  return self::verifiedDailyComposition($tour,$tier,$departure,$adults,$nationality,'entrance_admission');
 }
 static function verifiedDailyServiceComposition(int $tour,int $tier,string $departure,int $adults,string $nationality):array|WP_Error {
  return self::verifiedDailyComposition($tour,$tier,$departure,$adults,$nationality,'daily_service');
 }
 private static function verifiedDailyComposition(int $tour,int $tier,string $departure,int $adults,string $nationality,string $kind):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('entrance_composition_forbidden');
  $daily=MAD4B_Daily_Cost_Components_V1::class;$a=MAD4B_Package_Supplier_Admission_V1::class;$guard=MAD4B_Package_Stage_Rate_Guard_V1::class;
  if(!is_callable([$daily,'source'])||!is_callable([$a,'verifiedEntranceReceiptReadback'])||!is_callable([$guard,'canonicalTier']))return new WP_Error('entrance_composition_provider_missing');
  $date=DateTimeImmutable::createFromFormat('!Y-m-d',$departure,new DateTimeZone('UTC'));
  if(!$date||$date->format('Y-m-d')!==$departure||$tier<1||!in_array($adults,[1,2,3],true)||!preg_match('/^[A-Z]{2}$/D',$nationality)||$guard::canonicalTour($tour)!==$tour||$guard::canonicalTier($tier)!==$tier||!$guard::applies($tour))return new WP_Error('entrance_composition_scope_invalid');
  $source=$daily::source($tour,0);if(is_wp_error($source))return $source;
  $record=$daily::current($tour,0);
  if((int)($source['program_id']??0)!==0||!isset($source['source_hash'])||($record['source_hash']??null)!==$source['source_hash']||!is_array($record['rows']??null))return new WP_Error('entrance_composition_itinerary_stale');
  $out=['contract'=>'mad4b.verified-entrance-cost-composition.v1','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'nationality'=>$nationality,'expected_admissions'=>0,'lines'=>[],'source_subtotals_minor'=>[],'blockers'=>[],'declared_admission_cost_coverage_complete'=>false,'whole_daily_itinerary_covered'=>false,'commercial_total_minor'=>null,'rate_generation_ready'=>false,'checkout_ready'=>false];
  $seen=[];$covered=[];
  foreach($record['rows'] as $row){
   if(!is_array($row))return new WP_Error('entrance_composition_daily_row_invalid');
   $v=$daily::normalize($row,$source);if(is_wp_error($v))return $v;
   $key=$v['component_key'];if(isset($seen[$key]))return new WP_Error('entrance_composition_duplicate_component');$seen[$key]=true;
   if($v['tier_id']&&$v['tier_id']!==$tier)continue;
   $covered[$v['day_key']]=true;
   if($v['inclusion']!=='included'||($kind==='daily_service'?!str_starts_with($v['component_type'],'registry:'):$v['component_type']!=='tickets'))continue;
   $out['expected_admissions']++;
   if(($kind==='entrance_admission'&&!in_array($v['source_type'],['attraction','activity'],true))||$v['requirement']!=='required'){$out['blockers'][]=$key.':entrance_scope_review_required';continue;}
   $r=$a::verifiedEntranceReceiptReadback($tour,$tier,$departure,$adults,$nationality,$key,$kind);
   if(is_wp_error($r)){$out['blockers'][]=$key.':'.$r->get_error_code();continue;}
   $total=$r['source_total_minor'];$currency=$r['currency'];$sum=$out['source_subtotals_minor'][$currency]??0;
   if(!in_array($currency,self::CUR,true)||!is_int($total)||$total<1||$sum>self::LIMIT-$total){$out['blockers'][]=$key.':entrance_cost_subtotal_invalid';continue;}
   $out['source_subtotals_minor'][$currency]=$sum+$total;$out['lines'][]=array_intersect_key($r,array_flip(['stage_key','service_date','source_id','currency','basis','unit_cost_minor','quantity','source_total_minor','receipt_sha256','source_evidence_sha256']));
  }
  if($daily::current($tour,0)!==$record)return new WP_Error('entrance_composition_source_changed');
  $out['unmapped_days']=array_values(array_diff(array_keys($source['days']??[]),array_keys($covered)));
  $out['declared_admission_cost_coverage_complete']=count($out['lines'])===$out['expected_admissions']&&!$out['blockers']&&!$out['unmapped_days']&&!empty($source['days']);
  if($kind==='daily_service'){
   $out['contract']='mad4b.verified-daily-service-cost-composition.v1';
   $out['expected_services']=$out['expected_admissions'];
   $out['declared_service_cost_coverage_complete']=$out['declared_admission_cost_coverage_complete'];
   unset($out['expected_admissions'],$out['declared_admission_cost_coverage_complete']);
  }
  $out['composition_sha256']=hash('sha256',wp_json_encode($out));return $out;
 }
 /** Compose only stored signed road receipts for the exact original itinerary and party. */
 static function verifiedRoadComposition(int $tour,int $tier,int $tourRate,string $departure,int $adults,int $bags):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||!current_user_can('edit_post',$tourRate)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('road_composition_forbidden');
  $date=DateTimeImmutable::createFromFormat('!Y-m-d',$departure,new DateTimeZone('UTC'));
  if(!$date||$date->format('Y-m-d')!==$departure||$tier<1||!in_array($adults,[1,2,3],true)||$bags<0||$bags>480)return new WP_Error('road_composition_scope_invalid');
  $pre=MAD4B_Package_Commercial_Cost_Preflight_V1::class;$needs=MAD4B_Package_Transport_Needs_V2::class;$a=MAD4B_Package_Supplier_Admission_V1::class;
  if(!is_callable([$pre,'transportReference'])||!is_callable([$needs,'coverage'])||!is_callable([$a,'verifiedRoadReceiptReadback'])||get_post_meta($tourRate,'related_program_term_id',true))return new WP_Error('road_composition_provider_or_program_unqualified');
  $reference=$pre::transportReference($tour,$tier,$tourRate,['start_date'=>$departure,'adults'=>$adults,'children'=>0,'infants'=>0],$bags);
  $demand=$needs::inspect($tour,$tier,0,$departure);$coverage=$needs::coverage($demand,$reference);
  $out=['contract'=>'mad4b.verified-road-cost-composition.v1','tour_id'=>$tour,'tier_id'=>$tier,'tour_rate_id'=>$tourRate,'departure'=>$departure,'adults'=>$adults,'large_bags'=>$bags,'expected_transfers'=>$coverage['required_count'],'lines'=>[],'source_subtotals_minor'=>[],'blockers'=>$coverage['blockers'],'road_cost_coverage_complete'=>false,'commercial_total_minor'=>null,'rate_generation_ready'=>false,'checkout_ready'=>false];
  if(!$coverage['declared_requirements_covered'])$out['blockers'][]='road_itinerary_coverage_unverified';
  $seen=[];$sum=0;
  foreach($coverage['matches'] as $match){
   $key=$match['stage_key'];
   if(isset($seen[$key])){$out['blockers'][]='road_duplicate_stage';continue;}$seen[$key]=true;
   $r=$a::verifiedRoadReceiptReadback($tour,$tier,$tourRate,$departure,$adults,$bags,$key);
   if(is_wp_error($r)){$out['blockers'][]=$key.':'.$r->get_error_code();continue;}
   $total=$r['source_total_minor'];
   if(!is_int($total)||$total<1||$sum>self::LIMIT-$total){$out['blockers'][]=$key.':road_cost_subtotal_invalid';continue;}
   $sum+=$total;$out['lines'][]=array_intersect_key($r,array_flip(['stage_key','service_date','currency','unit_cost_minor','quantity','source_total_minor','receipt_sha256','source_evidence_sha256']));
  }
  if($out['lines'])$out['source_subtotals_minor']['EGP']=$sum;
  $out['road_cost_coverage_complete']=$coverage['declared_requirements_covered']&&count($out['lines'])===$out['expected_transfers']&&!$out['blockers'];
  $out['composition_sha256']=hash('sha256',wp_json_encode($out));return $out;
 }
 /** Read original internal guide cost, not a signed supplier or retail approval. */
 static function nativeGuideEvidence(int $tour,?int $language,?int $guides):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('guide_cost_scope_forbidden');
  $provider=MAD4B_Guide_Service_Composition_V1::class;$admission=MAD4B_Package_Supplier_Admission_V1::class;
  if(!is_callable([$provider,'guide'])||!is_callable([$admission,'guideEvidenceReady']))return new WP_Error('guide_cost_provider_missing');
  // Only the original provider can establish that a guide is not required.
  $receipt=$provider::guide($tour,$language??0,0,$guides??1);
  if(is_wp_error($receipt))return $receipt;
  if(!$admission::guideEvidenceReady($receipt)||($receipt['tour_id']??null)!==$tour)return new WP_Error('guide_native_evidence_invalid');
  $zero=($receipt['tier']??null)==='not_required';
  if($zero){
   if((float)$receipt['cost']!==0.0||$receipt['guide_count']!==0||(float)$receipt['effective_guide_days']!==0.0)return new WP_Error('guide_zero_scope_invalid');
   $minor=0;
  }else{
   if(!$language||!$guides||$receipt['guide_count']!==$guides||(float)$receipt['cost']<=0)return new WP_Error('guide_selection_required');
   if(($receipt['source_currency']??null)!=='EGP'||($receipt['fx_source']??null)!=='same_currency'||(float)($receipt['fx_rate']??0)!==1.0||self::decimal($receipt['source_unit_cost']??null)!==self::decimal($receipt['unit_cost']))return new WP_Error('guide_source_fx_requires_commercial_review');
   $amount=self::decimal($receipt['cost']);if($amount===null||$amount%100!==0||$amount/100>self::LIMIT)return new WP_Error('guide_cost_arithmetic_invalid');
   $minor=intdiv($amount,100);
  }
  return ['status'=>$zero?'explicitly_not_required':'native_internal_cost_verified','currency'=>'EGP','source_total_minor'=>$minor,'guide_count'=>$receipt['guide_count'],'language_code'=>$receipt['language_code']??null,'effective_guide_days'=>$receipt['effective_guide_days'],'source_revision'=>$receipt['source_record_revision'],'source_hash'=>$receipt['source_hash'],'cost_fingerprint'=>$receipt['cost_fingerprint'],'supplier_receipt_signed'=>false,'commercially_approved'=>false,'checkout_ready'=>false];
 }
 /** One read-only package projection from the original verified component owners.
  * Signed supplier subtotals never absorb indicative or unsigned internal costs.
  */
 static function verifiedPackageComposition(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate=0,?int $bags=null,?int $language=null,?int $guides=null):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('package_composition_forbidden');
  $guard=MAD4B_Package_Stage_Rate_Guard_V1::class;$daily=MAD4B_Daily_Cost_Components_V1::class;$needs=MAD4B_Package_Transport_Needs_V2::class;
  if(!is_callable([$guard,'canonicalTier'])||!is_callable([$daily,'source'])||!is_callable([$needs,'coverage']))return new WP_Error('package_composition_provider_missing');
  $date=DateTimeImmutable::createFromFormat('!Y-m-d',$departure,new DateTimeZone('UTC'));
  if(!$date||$date->format('Y-m-d')!==$departure||$tier<1||!in_array($adults,[1,2,3],true)||!preg_match('/^[A-Z]{2}$/D',$nationality)||$guard::canonicalTour($tour)!==$tour||$guard::canonicalTier($tier)!==$tier||!$guard::applies($tour)||$tourRate<0||($bags!==null&&($bags<0||$bags>480)))return new WP_Error('package_composition_scope_invalid');
  $source=$daily::source($tour,0);if(is_wp_error($source))return $source;
  if((int)($source['program_id']??0)!==0||empty($source['source_hash']))return new WP_Error('package_composition_program_unqualified');
  $record=$daily::current($tour,0);
  $plan=get_post_meta($tour,$guard::SOURCE,true);$bindings=get_post_meta($tour,$guard::BINDINGS,true);
  $out=['contract'=>'mad4b.verified-package-cost-composition.v1','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'nationality'=>$nationality,'tour_rate_id'=>$tourRate?:null,'large_bags'=>$bags,'guide_language_id'=>$language,'guides'=>$guides,'groups'=>[],'lines'=>[],'signed_source_subtotals_minor'=>[],'internal_source_subtotals_minor'=>[],'blockers'=>[],'declared_component_cost_coverage_complete'=>false,'whole_itinerary_cost_coverage_certified'=>false,'commercial_total_minor'=>null,'approved_price'=>null,'rate_generation_ready'=>false,'checkout_ready'=>false];
  $stay=self::verifiedStayComposition($tour,$tier,$departure,$adults);
  $entry=self::verifiedEntranceComposition($tour,$tier,$departure,$adults,$nationality);
  $services=self::verifiedDailyServiceComposition($tour,$tier,$departure,$adults,$nationality);
  $guide=self::nativeGuideEvidence($tour,$language,$guides);
  if($tourRate>0&&(!is_callable(['MAD4B_Transport_Native_Cost_Inheritance_V1','exact_reference_id'])||!current_user_can('edit_post',$tourRate)||get_post_type($tourRate)!=='tour-rates'||MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($tourRate,'related_tour_id',true))!==$tour||MAD4B_Transport_Native_Cost_Inheritance_V1::exact_reference_id(get_post_meta($tourRate,'related_package_term_id',true))!==$tier))$road=new WP_Error('transport_rate_scope_mismatch');
  elseif($tourRate>0&&$bags!==null)$road=self::verifiedRoadComposition($tour,$tier,$tourRate,$departure,$adults,$bags);
  elseif(!$tourRate){
   $demand=$needs::inspect($tour,$tier,0,$departure);$coverage=$needs::coverage($demand,[]);
   $none=$coverage['declared_requirements_covered']&&$coverage['required_count']===0&&($demand['source_hash']??null)===$source['source_hash'];
   $road=['contract'=>'mad4b.verified-road-cost-composition.v1','lines'=>[],'source_subtotals_minor'=>[],'road_cost_coverage_complete'=>$none,'blockers'=>$none?[]:['explicit_transport_selection_required']];
  }else $road=new WP_Error('explicit_luggage_required');
  $groups=['stay'=>[$stay,'stay_cost_coverage_complete'],'road'=>[$road,'road_cost_coverage_complete'],'entrance'=>[$entry,'declared_admission_cost_coverage_complete'],'daily_service'=>[$services,'declared_service_cost_coverage_complete']];
  $seen=[];$receiptSeen=[];$invalid=false;
  foreach($groups as $group=>[$result,$coverage]){
   if(is_wp_error($result)){$out['groups'][$group]=['error'=>$result->get_error_code()];$out['blockers'][]=$group.':'.$result->get_error_code();continue;}
   $out['groups'][$group]=$result;
   if(($result[$coverage]??false)!==true)$out['blockers'][]=$group.':declared_cost_coverage_incomplete';
   foreach($result['blockers']??[] as $blocker)$out['blockers'][]=$group.':'.$blocker;
   $sub=[];
   foreach($result['lines']??[] as $line){
    $key=$line['stage_key']??null;$currency=$line['currency']??null;$qty=$line['quantity']??null;$unit=$line['unit_cost_minor']??null;$total=$line['source_total_minor']??null;$proof=$line['receipt_sha256']??null;
    $identity=($group==='entrance'||$group==='daily_service'?'daily':$group).':'.$key;
    if(!is_string($key)||$key===''||isset($seen[$identity])||!is_string($proof)||!preg_match('/^[a-f0-9]{64}$/D',$proof)||isset($receiptSeen[$proof])||!in_array($currency,self::CUR,true)||!is_int($qty)||$qty<1||!is_int($unit)||$unit<1||$unit>intdiv(self::LIMIT,$qty)||$total!==$unit*$qty){$invalid=true;continue;}
    $seen[$identity]=true;$receiptSeen[$proof]=true;
    $sum=$out['signed_source_subtotals_minor'][$currency]??0;
    if($sum>self::LIMIT-$total){$invalid=true;continue;}
    $sub[$currency]=($sub[$currency]??0)+$total;$out['signed_source_subtotals_minor'][$currency]=$sum+$total;
    $out['lines'][]=['component_group'=>$group,'component_identity'=>$identity]+$line;
   }
   $expected=$result['source_subtotals_minor']??[];ksort($sub);ksort($expected);
   if($sub!==$expected)$invalid=true;
  }
  if($invalid){$out['lines']=[];$out['signed_source_subtotals_minor']=[];$out['blockers'][]='package_signed_line_identity_or_arithmetic_conflict';}
  if(is_wp_error($guide)){$out['groups']['guide']=['error'=>$guide->get_error_code()];$out['blockers'][]='guide:'.$guide->get_error_code();}
  else{
   $out['groups']['guide']=$guide;
   if(($guide['source_hash']??null)!==$source['source_hash'])$out['blockers'][]='guide:itinerary_scope_mismatch';
   elseif($guide['status']!=='explicitly_not_required'){
    $proof=MAD4B_Package_Supplier_Admission_V1::verifiedEntranceReceiptReadback($tour,$tier,$departure,$adults,$nationality,'guide-'.$language.'-'.$guides,'guide_service');
    if(is_wp_error($proof)){
     $out['internal_source_subtotals_minor']['EGP']=$guide['source_total_minor'];
     $out['blockers'][]='guide:commercial_admission_required';
     $out['groups']['guide']['receipt_error']=$proof->get_error_code();
    }else{
     $minor=$proof['source_total_minor'];$sum=$out['signed_source_subtotals_minor']['EGP']??0;$hash=$proof['receipt_sha256'];
     if($invalid||!is_int($minor)||$minor!==$guide['source_total_minor']||$minor<1||$proof['currency']!=='EGP'||$proof['unit_cost_minor']!==$minor||$proof['quantity']!==1||isset($receiptSeen[$hash])||$sum>self::LIMIT-$minor){
      $out['blockers'][]='guide:signed_cost_arithmetic_or_identity_conflict';
     }else{
      $out['signed_source_subtotals_minor']['EGP']=$sum+$minor;
      $out['lines'][]=['component_group'=>'guide','component_identity'=>'guide:'.$proof['stage_key']]+array_intersect_key($proof,array_flip(['stage_key','service_date','currency','basis','unit_cost_minor','quantity','source_total_minor','receipt_sha256','source_evidence_sha256']));
      $out['groups']['guide']['supplier_receipt_signed']=true;
      $out['groups']['guide']['verified_receipt']=$proof;
     }
    }
   }
  }
  // Check unsupported included daily scopes separately; group coverage cannot hide an unpriced flight or meal.
  if(($record['source_hash']??null)!==$source['source_hash']||!is_array($record['rows']??null))$out['blockers'][]='daily:itinerary_review_missing_or_stale';
  else{
   foreach($record['rows'] as $row){
    $v=is_array($row)?$daily::normalize($row,$source):new WP_Error('daily_row_invalid');
    if(is_wp_error($v)){$out['blockers'][]='daily:invalid_requirement';continue;}
    if($v['tier_id']&&$v['tier_id']!==$tier)continue;
    if($v['inclusion']!=='included')continue;
    if($v['requirement']!=='required')$out['blockers'][]='daily:'.$v['component_key'].':inclusion_review_required';
    if(!in_array($v['component_type'],['accommodation','guide','transportation','tickets'],true)&&!str_starts_with($v['component_type'],'registry:'))$out['blockers'][]='daily:'.$v['component_key'].':native_cost_provider_unqualified';
   }
  }
  if(!is_array($plan)||(int)($plan['tour_days']??0)!==count($source['days']??[]))$out['blockers'][]='stay:itinerary_day_count_mismatch';
  $fresh=$daily::source($tour,0);
  if(is_wp_error($fresh)||($fresh['source_hash']??null)!==$source['source_hash']||$daily::current($tour,0)!==$record||get_post_meta($tour,$guard::SOURCE,true)!==$plan||get_post_meta($tour,$guard::BINDINGS,true)!==$bindings)return new WP_Error('package_composition_source_changed');
  ksort($out['signed_source_subtotals_minor']);$out['blockers']=array_values(array_unique($out['blockers']));
  $out['declared_component_cost_coverage_complete']=!$out['blockers'];
  $out['commercial_blockers']=['whole_itinerary_inclusion_authority_required','commercial_fx_and_tax_policy_required','commercial_price_approval_required','full_rate_window_and_occupancy_approval_required'];
  $out['composition_sha256']=hash('sha256',wp_json_encode($out));return $out;
 }
 /** Explicit review of all original itinerary days against current signed component costs.
  * No persisted authority is inferred from an editorial row or an unsigned statement.
  */
 static function packageCoverageReview(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate,?int $bags,?int $language,?int $guides,array $statement,bool $request=false):array|WP_Error {
  $package=self::verifiedPackageComposition($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides);
  if(is_wp_error($package))return $package;
  if(!$package['declared_component_cost_coverage_complete']||!$package['lines']||$package['internal_source_subtotals_minor'])return new WP_Error('package_coverage_costs_incomplete','All declared component costs must be verified',['blockers'=>$package['blockers']]);
  $daily=MAD4B_Daily_Cost_Components_V1::class;$source=$daily::source($tour,0);if(is_wp_error($source))return $source;
  $record=$daily::current($tour,0);
  if(($record['source_hash']??null)!==($source['source_hash']??null)||!is_array($source['days']??null)||!$source['days'])return new WP_Error('package_coverage_daily_source_stale');
  $allowed=['contract','tour_id','tier_id','departure','adults','nationality','tour_rate_id','large_bags','guide_language_id','guides','composition_sha256','day_reviews','approval_ref','commercial_approval'];
  if(array_diff(array_keys($statement),$allowed)||($statement['contract']??null)!=='mad4b.package-coverage-review.v1'||!is_string($statement['approval_ref']??null)||trim($statement['approval_ref'])===''||strlen($statement['approval_ref'])>500)return new WP_Error('package_coverage_statement_invalid');
  foreach(['tour_id','tier_id','departure','adults','nationality','tour_rate_id','large_bags','guide_language_id','guides','composition_sha256'] as $key)if(!array_key_exists($key,$statement)||$statement[$key]!==$package[$key])return new WP_Error('package_coverage_statement_scope_changed');
  $dayReviews=$statement['day_reviews']??null;
  if(!is_array($dayReviews)||array_diff(array_keys($source['days']),array_keys($dayReviews))||array_diff(array_keys($dayReviews),array_keys($source['days'])))return new WP_Error('package_coverage_all_days_required');
  $keysByDay=[];$excludedByDay=[];
  foreach($record['rows'] as $row){
   $v=$daily::normalize($row,$source);if(is_wp_error($v))return $v;
   if($v['tier_id']&&$v['tier_id']!==$tier)continue;
   if($v['inclusion']==='included')$keysByDay[$v['day_key']][]=$v['component_key'];
   else $excludedByDay[$v['day_key']][]=$v['component_key'];
  }
  foreach($source['days'] as $day=>$data){
   $r=$dayReviews[$day];$inc=$keysByDay[$day]??[];$exc=$excludedByDay[$day]??[];sort($inc,SORT_STRING);sort($exc,SORT_STRING);
   if(!is_array($r)||array_diff(array_keys($r),['included_keys','excluded_keys','all_required_services_reviewed','native_provider_overlap_reviewed','review_note'])||($r['all_required_services_reviewed']??null)!==true||($r['native_provider_overlap_reviewed']??null)!==true||!is_string($r['review_note']??null)||trim($r['review_note'])===''||strlen($r['review_note'])>1000||($r['included_keys']??null)!==$inc||($r['excluded_keys']??null)!==$exc)return new WP_Error('package_coverage_day_review_incomplete','Exact included and excluded keys and explicit day review required',['day_key'=>$day]);
  }
  $ctx=['kind'=>'package_coverage','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'nationality'=>$nationality,'source_evidence_sha256'=>hash('sha256',wp_json_encode([$package['composition_sha256'],$source,$record]))];
  // Re-read the original native composition to detect intervening source changes.
  $fresh=self::verifiedPackageComposition($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides);
  if(is_wp_error($fresh)||$fresh['composition_sha256']!==$package['composition_sha256']||$daily::current($tour,0)!==$record)return new WP_Error('package_coverage_source_changed');
  $gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;
  if($request){
   $envelope=$gate::unsignedCoverageEnvelope($statement,$ctx);if(is_wp_error($envelope))return $envelope;
   return ['contract'=>'mad4b.package-coverage-signing-request.v1','envelope'=>$envelope,'whole_itinerary_cost_coverage_certified'=>false,'commercial_total_minor'=>null,'checkout_ready'=>false];
  }
  if(!$gate::verifyCommercialApproval(false,$statement,$ctx))return new WP_Error('package_coverage_signed_authority_required');
  return ['contract'=>'mad4b.verified-package-coverage.v1','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'nationality'=>$nationality,'composition_sha256'=>$package['composition_sha256'],'coverage_sha256'=>hash('sha256',wp_json_encode([$statement,$ctx])),'whole_itinerary_cost_coverage_certified'=>true,'signed_source_subtotals_minor'=>$package['signed_source_subtotals_minor'],'commercial_total_minor'=>null,'approved_price'=>null,'rate_generation_ready'=>false,'checkout_ready'=>false];
 }
 private static function coverageSlot(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate,?int $bags,?int $language,?int $guides):string {
  return '_mad4b_package_coverage_review_v1_'.hash('sha256',wp_json_encode([$tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides]));
 }
 private static function packageEvidenceReview(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate,?int $bags,?int $language,?int $guides,array $statement):array|WP_Error {
  if(($statement['contract']??null)==='mad4b.package-scoped-price-review.v1'){
   if($adults!==0||$tourRate!==0||$bags!==null||$language!==null||$guides!==null||($statement['nationality']??null)!==$nationality)return new WP_Error('package_scoped_price_intake_scope_invalid');
   return self::packageScopedPriceReview($tour,$tier,$departure,$statement);
  }
  return ($statement['contract']??null)==='mad4b.package-fx-review.v1'?self::packageFxReview($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$statement):self::packageCoverageReview($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$statement);
 }
 private static function fxSlot(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate,?int $bags,?int $language,?int $guides,string $target):string {
  return '_mad4b_package_fx_review_v1_'.hash('sha256',wp_json_encode([$tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$target]));
 }
 private static function coverageIntakePlan(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate,?int $bags,?int $language,?int $guides,array $statement):array|WP_Error {
  $review=self::packageEvidenceReview($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$statement);if(is_wp_error($review))return $review;
  $isFx=($statement['contract']??null)==='mad4b.package-fx-review.v1';
  $isPrice=($statement['contract']??null)==='mad4b.package-scoped-price-review.v1';
  $slot=$isPrice?self::scopedPriceSlot($tour,$tier,$departure,$statement['nationality'],$statement['target_currency'],$statement['market_profile_id']):($isFx?self::fxSlot($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$statement['target_currency']):self::coverageSlot($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides));
  $previous=get_post_meta($tour,$slot,false);
  if(!is_array($previous)||count($previous)>1||($previous&&!is_array($previous[0])))return new WP_Error('package_coverage_slot_conflict');
  $unchanged=$previous===[$statement];
  if($previous&&!$unchanged&&!is_wp_error(self::packageEvidenceReview($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$previous[0])))return new WP_Error('package_coverage_active_conflict');
  $preview=array_replace($review,['contract'=>$isPrice?'mad4b.package-scoped-price-intake-preview.v1':($isFx?'mad4b.package-fx-intake-preview.v1':'mad4b.package-coverage-intake-preview.v1'),'saved'=>false,'unchanged'=>$unchanged,'replacement_required'=>(bool)$previous&&!$unchanged,'slot_sha256'=>hash('sha256',wp_json_encode([$slot,$previous]))]);
  $preview['preview_sha256']=hash('sha256',wp_json_encode($preview));
  return ['preview'=>$preview,'slot'=>$slot,'previous'=>$previous];
 }
 static function packageCoverageIntakePreview(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate,?int $bags,?int $language,?int $guides,array $statement):array|WP_Error {
  $p=self::coverageIntakePlan($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$statement);return is_wp_error($p)?$p:$p['preview'];
 }
 static function packageCoverageIntakeApply(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate,?int $bags,?int $language,?int $guides,array $statement,string $expected):array|WP_Error {
  if(!preg_match('/^[a-f0-9]{64}$/D',$expected)||!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities')return new WP_Error('package_coverage_intake_forbidden');
  global $wpdb;$lock='mad4b_daily_cost_'.get_current_blog_id().'_'.$tour;
  if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1)return new WP_Error('package_coverage_intake_busy');
  try{
   $p=self::coverageIntakePlan($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$statement);if(is_wp_error($p))return $p;
   $v=$p['preview'];$slot=$p['slot'];
   if(!hash_equals($expected,$v['preview_sha256'])||get_post_meta($tour,$slot,false)!==$p['previous'])return new WP_Error('package_coverage_preview_changed');
   if(!$v['unchanged']){
    $written=$p['previous']?update_post_meta($tour,$slot,wp_slash($statement),$p['previous'][0]):add_post_meta($tour,$slot,wp_slash($statement),true);
    if(!$written||get_post_meta($tour,$slot,false)!==[$statement])return new WP_Error('package_coverage_readback_failed');
   }
   $read=self::packageCoverageIntakePreview($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$statement);
   if(is_wp_error($read)||!$read['unchanged'])return new WP_Error('package_coverage_postwrite_revalidation_failed');
   $prefix=match($statement['contract']??null){'mad4b.package-scoped-price-review.v1'=>'scoped_price','mad4b.package-fx-review.v1'=>'fx',default=>'coverage'};
   return array_replace($v,['saved'=>true,'status'=>$v['unchanged']?'unchanged':($v['replacement_required']?$prefix.'_replaced':$prefix.'_recorded')]);
  }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
 }
 static function verifiedPackageCoverageReadback(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate=0,?int $bags=null,?int $language=null,?int $guides=null):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities')return new WP_Error('package_coverage_readback_forbidden');
  $slot=self::coverageSlot($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides);
  $rows=get_post_meta($tour,$slot,false);
  if(count($rows)!==1||!is_array($rows[0]))return new WP_Error('package_coverage_missing_or_ambiguous');
  $read=self::packageCoverageReview($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$rows[0]);
  if(is_wp_error($read))return $read;
  if(get_post_meta($tour,$slot,false)!==$rows)return new WP_Error('package_coverage_readback_changed');
  return $read+['saved'=>true];
 }
 /** Recompute exact commercial FX against persisted coverage, never infer approval from WCML/public rates.
  * Rate integers are millionths of target major units per source major unit.
  * Convert each currency subtotal once, with a conservative ceiling to minor units.
  */
 static function packageFxReview(int $tour,int $tier,string $departure,int $adults,string $nationality,int $tourRate,?int $bags,?int $language,?int $guides,array $statement,bool $request=false):array|WP_Error {
  $coverage=self::verifiedPackageCoverageReadback($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides);
  if(is_wp_error($coverage))return $coverage;
  $allowed=['contract','tour_id','tier_id','departure','adults','nationality','tour_rate_id','large_bags','guide_language_id','guides','composition_sha256','coverage_sha256','target_currency','rates_micros','source_kind','source_document_ref','source_document_sha256','quoted_epoch','valid_until_epoch','approval_ref','commercial_approval'];
  if(array_diff(array_keys($statement),$allowed)||($statement['contract']??null)!=='mad4b.package-fx-review.v1')return new WP_Error('package_fx_statement_invalid');
  $scope=['tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'nationality'=>$nationality,'tour_rate_id'=>$tourRate?:null,'large_bags'=>$bags,'guide_language_id'=>$language,'guides'=>$guides,'composition_sha256'=>$coverage['composition_sha256'],'coverage_sha256'=>$coverage['coverage_sha256']];
  foreach($scope as $key=>$value)if(!array_key_exists($key,$statement)||$statement[$key]!==$value)return new WP_Error('package_fx_scope_changed');
  $target=$statement['target_currency']??null;$rates=$statement['rates_micros']??null;$source=$statement['source_kind']??null;
  if(!in_array($target,self::CUR,true)||!is_array($rates)||!in_array($source,['documented_commercial_quote','same_currency'],true))return new WP_Error('package_fx_rate_source_invalid');
  $subtotals=$coverage['signed_source_subtotals_minor'];$needed=array_values(array_diff(array_keys($subtotals),[$target]));sort($needed,SORT_STRING);$actual=array_keys($rates);sort($actual,SORT_STRING);
  if($needed!==$actual||($needed&&$source!=='documented_commercial_quote')||(!$needed&&$source!=='same_currency'))return new WP_Error('package_fx_exact_currency_set_required');
  foreach(['source_document_ref','approval_ref'] as $k)if(!is_string($statement[$k]??null)||trim($statement[$k])===''||strlen($statement[$k])>500)return new WP_Error('package_fx_document_required');
  if(!is_string($statement['source_document_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$statement['source_document_sha256']))return new WP_Error('package_fx_document_required');
  $now=time();$quoted=$statement['quoted_epoch']??null;$expires=$statement['valid_until_epoch']??null;
  if(!is_int($quoted)||!is_int($expires)||$quoted>$now+60||$quoted<$now-172800||$expires<=$now||$expires<=$quoted||$expires-$quoted>172800)return new WP_Error('package_fx_quote_expired_or_invalid');
  $lines=[];$total=0;$scale=1000000;
  foreach($subtotals as $currency=>$amount){
   $rate=$currency===$target?$scale:($rates[$currency]??null);
   if(!in_array($currency,self::CUR,true)||!is_int($amount)||$amount<1||$amount>self::LIMIT||!is_int($rate)||$rate<1||$rate>100000*$scale||$rate>intdiv(self::LIMIT*$scale,$amount))return new WP_Error('package_fx_rate_or_amount_out_of_bounds');
   $converted=intdiv($amount*$rate+$scale-1,$scale);
   if($total>self::LIMIT-$converted)return new WP_Error('package_fx_total_overflow');
   $total+=$converted;$lines[]=['source_currency'=>$currency,'source_total_minor'=>$amount,'target_currency'=>$target,'rate_micros'=>$rate,'target_total_minor'=>$converted];
  }
  if($total<1)return new WP_Error('package_fx_cost_missing');
  $ctx=['kind'=>'package_fx','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'nationality'=>$nationality,'target_currency'=>$target,'source_evidence_sha256'=>hash('sha256',wp_json_encode([$coverage['coverage_sha256'],$coverage['composition_sha256'],$subtotals,$lines]))];
  $fresh=self::verifiedPackageCoverageReadback($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides);
  if(is_wp_error($fresh)||$fresh['coverage_sha256']!==$coverage['coverage_sha256'])return new WP_Error('package_fx_coverage_changed');
  $gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;
  if($request){
   $env=$gate::unsignedCoverageEnvelope($statement,$ctx);if(is_wp_error($env))return $env;
   return ['contract'=>'mad4b.package-fx-signing-request.v1','envelope'=>$env,'converted_cost_preview_minor'=>$total,'commercial_fx_verified'=>false,'commercial_total_minor'=>null,'checkout_ready'=>false];
  }
  if(!$gate::verifyCommercialApproval(false,$statement,$ctx))return new WP_Error('package_fx_signed_authority_required');
  return ['contract'=>'mad4b.verified-package-fx.v1','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'nationality'=>$nationality,'composition_sha256'=>$coverage['composition_sha256'],'coverage_sha256'=>$coverage['coverage_sha256'],'fx_sha256'=>hash('sha256',wp_json_encode([$statement,$ctx])),'target_currency'=>$target,'source_kind'=>$source,'lines'=>$lines,'commercial_fx_verified'=>true,'converted_cost_minor'=>$total,'rounding'=>'ceil_per_currency_subtotal_minor','approved_price'=>null,'rate_generation_ready'=>false,'checkout_ready'=>false];
 }
 static function verifiedPackageFxReadback(int $tour,int $tier,string $departure,int $adults,string $nationality,string $target,int $tourRate=0,?int $bags=null,?int $language=null,?int $guides=null):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||!in_array($target,self::CUR,true))return new WP_Error('package_fx_readback_forbidden');
  $slot=self::fxSlot($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$target);
  $rows=get_post_meta($tour,$slot,false);
  if(count($rows)!==1||!is_array($rows[0])||($rows[0]['target_currency']??null)!==$target)return new WP_Error('package_fx_missing_or_ambiguous');
  $read=self::packageFxReview($tour,$tier,$departure,$adults,$nationality,$tourRate,$bags,$language,$guides,$rows[0]);
  if(is_wp_error($read))return $read;
  if(get_post_meta($tour,$slot,false)!==$rows)return new WP_Error('package_fx_readback_changed');
  return $read+['saved'=>true];
 }
 /** Calculate a dated adult-cohort price from saved FX and current original company policy.
  * Net per person is the Rate Generator basis. Tax is a separate base-location scenario,
  * not a checkout tax decision or authority for a different customer location.
  */
 static function packageFinancialComposition(int $tour,int $tier,string $departure,int $adults,string $nationality,string $target,int $tourRate=0,?int $bags=null,?int $language=null,?int $guides=null,string $taxScope='base_standard'):array|WP_Error {
  $fx=self::verifiedPackageFxReadback($tour,$tier,$departure,$adults,$nationality,$target,$tourRate,$bags,$language,$guides);
  if(is_wp_error($fx))return $fx;
  if($taxScope!=='base_standard')return new WP_Error('package_financial_tax_scope_unqualified');
  $profit=MAD4B_Company_Global_Profit_V1::class;
  if(!is_callable([$profit,'current'])||!is_callable([$profit,'preview']))return new WP_Error('package_financial_profit_provider_missing');
  $policy=$profit::current();if(is_wp_error($policy))return $policy;
  $cost=$fx['converted_cost_minor'];
  $q=$profit::preview($cost,$target);
  if(is_wp_error($q)||($q['policy']??null)!==$policy||($q['total_cost_minor']??null)!==$cost||($q['currency']??null)!==$target)return new WP_Error('package_financial_profit_policy_changed');
  $net=$q['indicative_selling_price_minor']??null;
  if(!is_int($net)||$net<$cost||$net>self::LIMIT||($q['profit_minor']??null)!==$net-$cost)return new WP_Error('package_financial_net_invalid');
  $person=intdiv($net+$adults-1,$adults);$cohortNet=$person*$adults;
  if($cohortNet>self::LIMIT)return new WP_Error('package_financial_net_overflow');
  // The original generator stores a net-exclusive price. Never feed it a gross price.
  if(!function_exists('wc_tax_enabled')||!class_exists('WC_Tax')||!function_exists('wc_get_price_decimals')||!wc_tax_enabled()||wc_get_price_decimals()!==2)return new WP_Error('package_financial_woo_tax_provider_unqualified');
  $settings=['prices_include_tax'=>get_option('woocommerce_prices_include_tax'),'tax_based_on'=>get_option('woocommerce_tax_based_on'),'round_at_subtotal'=>get_option('woocommerce_tax_round_at_subtotal'),'shop_base'=>get_option('woocommerce_default_country')];
  if($settings['prices_include_tax']!=='no'||$settings['tax_based_on']!=='base'||!in_array($settings['round_at_subtotal'],['yes','no'],true)||!is_string($settings['shop_base'])||!preg_match('/^[A-Z]{2}(?::[A-Z0-9_-]+)?$/D',$settings['shop_base']))return new WP_Error('package_financial_woo_tax_scope_or_basis_unqualified');
  $rates=WC_Tax::get_base_tax_rates('');
  if(!is_array($rates)||!$rates)return new WP_Error('package_financial_woo_tax_rates_missing');
  foreach($rates as $id=>$rate)if(!is_array($rate)||!is_numeric($rate['rate']??null)||!is_finite((float)$rate['rate'])||(float)$rate['rate']<0||!in_array($rate['compound']??null,['yes','no'],true))return new WP_Error('package_financial_woo_tax_rate_invalid');
  $taxes=WC_Tax::calc_tax($cohortNet/100,$rates,false);
  if(!is_array($taxes)||!$taxes||array_diff_key($taxes,$rates)||array_diff_key($rates,$taxes))return new WP_Error('package_financial_woo_tax_calculation_unqualified');
  $raw=0.0;$rounded=0;
  foreach($taxes as $tax){
   if(!is_numeric($tax)||!is_finite((float)$tax)||$tax<0||$tax>self::LIMIT/100)return new WP_Error('package_financial_tax_amount_invalid');
   $raw+=(float)$tax;$rounded+=(int)round((float)$tax*100,0,PHP_ROUND_HALF_UP);
  }
  $minor=$settings['round_at_subtotal']==='yes'?(int)round($raw*100,0,PHP_ROUND_HALF_UP):$rounded;
  if($minor<0||$minor>self::LIMIT-$cohortNet)return new WP_Error('package_financial_gross_overflow');
  $fresh=self::verifiedPackageFxReadback($tour,$tier,$departure,$adults,$nationality,$target,$tourRate,$bags,$language,$guides);
  $current=$profit::current();
  if(is_wp_error($fresh)||$fresh['fx_sha256']!==$fx['fx_sha256']||is_wp_error($current)||$current!==$policy||WC_Tax::get_base_tax_rates('')!==$rates||$settings!==['prices_include_tax'=>get_option('woocommerce_prices_include_tax'),'tax_based_on'=>get_option('woocommerce_tax_based_on'),'round_at_subtotal'=>get_option('woocommerce_tax_round_at_subtotal'),'shop_base'=>get_option('woocommerce_default_country')]||!wc_tax_enabled()||wc_get_price_decimals()!==2)return new WP_Error('package_financial_native_policy_or_cost_changed');
  $out=['contract'=>'mad4b.package-financial-composition.v1','tour_id'=>$tour,'tier_id'=>$tier,'departure'=>$departure,'adults'=>$adults,'nationality'=>$nationality,'tour_rate_id'=>$tourRate?:null,'large_bags'=>$bags,'guide_language_id'=>$language,'guides'=>$guides,'currency'=>$target,'composition_sha256'=>$fx['composition_sha256'],'coverage_sha256'=>$fx['coverage_sha256'],'fx_sha256'=>$fx['fx_sha256'],'cost_receipts_verified'=>true,'complete_component_coverage'=>true,'commercial_fx_verified'=>true,'profit_policy_verified'=>true,'profit_policy'=>$policy,'profit_policy_sha256'=>hash('sha256',wp_json_encode($policy)),'total_cost_minor'=>$cost,'policy_profit_minor'=>$net-$cost,'policy_net_minor'=>$net,'net_person_minor'=>$person,'cohort_net_minor'=>$cohortNet,'per_person_rounding_delta_minor'=>$cohortNet-$net,'price_basis'=>'net_exclusive_tax','tax_scope'=>$taxScope,'tax_configuration'=>$settings,'tax_configuration_sha256'=>hash('sha256',wp_json_encode([$settings,$rates])),'tax_rate_ids'=>array_keys($rates),'cohort_tax_preview_minor'=>$minor,'cohort_gross_preview_minor'=>$cohortNet+$minor,'tax_configuration_verified'=>true,'tax_policy_verified'=>false,'approved_price'=>null,'rate_generation_ready'=>false,'checkout_ready'=>false];
  $out['financial_sha256']=hash('sha256',wp_json_encode($out));return $out;
 }
 /** Read all three independent, stored commercial cost paths for the same departure and nationality.
  * This is a scoped candidate, not a general Rate or a signed approved-price provider.
  */
 static function packageOccupancyComposition(int $tour,int $tier,string $departure,string $nationality,string $target,array $scenarios):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('package_occupancy_composition_forbidden');
  $planner=MAD4B_Rate_Planner::class;
  if(!is_callable([$planner,'packageNetRepresentation']))return new WP_Error('package_occupancy_native_representation_missing');
  $keys=['single'=>1,'double'=>2,'triple'=>3];
  if(count($scenarios)!==3||array_diff(array_keys($scenarios),array_keys($keys))||!in_array($target,self::CUR,true)||!preg_match('/^[A-Z]{2}$/D',$nationality))return new WP_Error('package_occupancy_scope_invalid');
  $out=['contract'=>'mad4b.package-occupancy-price-candidate.v1','tour_id'=>$tour,'package_id'=>$tier,'valid_from'=>$departure,'valid_to'=>$departure,'currency'=>$target,'nationality'=>$nationality,'price_basis'=>'net_exclusive_tax','occupancy_costs'=>[],'financial_cohorts'=>[],'blockers'=>[],'amount'=>null,'factors'=>null,'cost_receipts_verified'=>false,'complete_component_coverage'=>false,'commercial_fx_verified'=>false,'profit_policy_verified'=>false,'tax_policy_verified'=>false,'nationality_scope_verified'=>false,'approved_price'=>null,'rate_generation_ready'=>false,'checkout_ready'=>false];
  $prices=[];$proofs=[];$policy=null;$tax=null;
  foreach($keys as $key=>$adults){
   $scenario=$scenarios[$key];
   if(!is_array($scenario)||count($scenario)!==4||array_diff(array_keys($scenario),['tour_rate_id','large_bags','guide_language_id','guides']))return new WP_Error('package_occupancy_scenario_invalid','Exact scenario required',['cohort'=>$key]);
   foreach($scenario as $field=>$value)if(($field==='tour_rate_id'&&!is_int($value))||($value!==null&&(!is_int($value)||$value<0)))return new WP_Error('package_occupancy_scenario_invalid','Invalid dimension',['cohort'=>$key,'field'=>$field]);
   $f=self::packageFinancialComposition($tour,$tier,$departure,$adults,$nationality,$target,$scenario['tour_rate_id'],$scenario['large_bags'],$scenario['guide_language_id'],$scenario['guides']);
   if(is_wp_error($f)){$out['blockers'][]=$key.':'.$f->get_error_code();continue;}
   if(($policy!==null&&$policy!==$f['profit_policy_sha256'])||($tax!==null&&$tax!==$f['tax_configuration_sha256'])||isset($proofs[$f['composition_sha256']]))return new WP_Error('package_occupancy_shared_policy_or_identity_changed');
   $policy=$f['profit_policy_sha256'];$tax=$f['tax_configuration_sha256'];$proofs[$f['composition_sha256']]=true;
   $out['occupancy_costs'][$key]=['adults'=>$adults,'children'=>0,'infants'=>0,'total_cost_minor'=>$f['total_cost_minor'],'composition_sha256'=>$f['composition_sha256']];
   $out['financial_cohorts'][$key]=$f;$prices[$key]=$f['net_person_minor'];
  }
  if(count($prices)===3){
   // Recheck the native evidence after reading all cohorts, rather than combining different revisions.
   foreach($keys as $key=>$adults){
    $s=$scenarios[$key];$fresh=self::packageFinancialComposition($tour,$tier,$departure,$adults,$nationality,$target,$s['tour_rate_id'],$s['large_bags'],$s['guide_language_id'],$s['guides']);
    if(is_wp_error($fresh)||$fresh['financial_sha256']!==$out['financial_cohorts'][$key]['financial_sha256'])return new WP_Error('package_occupancy_financial_source_changed');
   }
   $out['cost_receipts_verified']=$out['complete_component_coverage']=$out['commercial_fx_verified']=$out['profit_policy_verified']=true;
   $out['profit_policy_sha256']=$policy;$out['tax_configuration_sha256']=$tax;
   $r=$planner::packageNetRepresentation($prices);
   if(is_wp_error($r))$out['blockers'][]=$r->get_error_code();
   else{$out['amount']=$r['amount'];$out['factors']=$r['factors'];$out['net_person_minor']=$r['net_person_minor'];}
  }
  $out['blockers'][]='commercial_tax_scope_approval_required';
  $out['blockers'][]='native_market_rate_scope_required';
  $out['blockers'][]='signed_approved_price_provider_required';
  $out['candidate_sha256']=hash('sha256',wp_json_encode($out));
  return $out;
 }
 /** Prospective market-specific price, never a general Rate. */
 static function packageMarketComposition(int $tour,int $tier,string $departure,string $nationality,string $target,array $scenarios,string $profile,?int $marketRate=null):array|WP_Error {
  $candidate=self::packageOccupancyComposition($tour,$tier,$departure,$nationality,$target,$scenarios);
  if(is_wp_error($candidate))return $candidate;
  if(!$candidate['cost_receipts_verified']||!$candidate['amount']||!is_array($candidate['factors']))return new WP_Error('package_market_occupancy_incomplete','Independent cohort prices required',['blockers'=>$candidate['blockers']]);
  if(!function_exists('shared_product_market_composed_net_review'))return new WP_Error('package_market_native_provider_missing');
  if($marketRate!==null&&(string)get_post_meta($marketRate,'related_package_term_id',true)!==(string)$tier)return new WP_Error('package_market_rate_tier_mismatch');
  $reviews=[];$rule=null;
  foreach(['single'=>1,'double'=>2,'triple'=>3] as $key=>$adults){
   $f=$candidate['financial_cohorts'][$key];
   $r=shared_product_market_composed_net_review($tour,$marketRate,$profile,$nationality,$adults,$f['cohort_net_minor'],$target);
   if(is_wp_error($r))return $r;
   $identity=[$r['market_rule_target_id'],$r['profile_revision'],$r['site_uuid'],$r['nationality']];
   if($rule!==null&&$rule!==$identity)return new WP_Error('package_market_cohort_rule_conflict');
   $rule=$identity;$reviews[$key]=$r;
  }
  $fresh=self::packageOccupancyComposition($tour,$tier,$departure,$nationality,$target,$scenarios);
  if(is_wp_error($fresh)||$fresh['candidate_sha256']!==$candidate['candidate_sha256'])return new WP_Error('package_market_cost_changed');
  foreach(['single'=>1,'double'=>2,'triple'=>3] as $key=>$adults){
   $r=shared_product_market_composed_net_review($tour,$marketRate,$profile,$nationality,$adults,$candidate['financial_cohorts'][$key]['cohort_net_minor'],$target);
   if(is_wp_error($r)||$r!==$reviews[$key])return new WP_Error('package_market_rule_changed');
  }
  $out=['contract'=>'mad4b.package-market-price-candidate.v1','tour_id'=>$tour,'package_id'=>$tier,'departure'=>$departure,'nationality'=>$nationality,'currency'=>$target,'market_profile_id'=>$profile,'market_rate_id'=>$marketRate,'occupancy_candidate'=>$candidate,'market_cohorts'=>$reviews,'market_policy_matches'=>true,'nationality_scenario_verified'=>true,'actual_passports_verified'=>false,'nationality_scope_verified'=>false,'blockers'=>['commercial_tax_scope_approval_required','native_booking_market_scope_enforcement_required','signed_approved_price_provider_required'],'approved_price'=>null,'rate_generation_ready'=>false,'checkout_ready'=>false];
  $out['market_candidate_sha256']=hash('sha256',wp_json_encode($out));return $out;
 }
 /** Signed commercial acceptance of an exact market/occupancy candidate.
  * Base tax treatment is explicitly reviewed, not inferred from tax settings.
  * Never return the unscoped Rate Planner approval contract from this method.
  */
 static function packageScopedPriceReview(int $tour,int $tier,string $departure,array $statement,bool $request=false):array|WP_Error {
  $allowed=['contract','tour_id','package_id','departure','nationality','target_currency','scenarios','market_profile_id','market_rate_id','market_candidate_sha256','tax_configuration_sha256','tax_treatment','tax_document_ref','tax_document_sha256','approval_ref','commercial_approval'];
  if(array_diff(array_keys($statement),$allowed)||($statement['contract']??null)!=='mad4b.package-scoped-price-review.v1'||($statement['tour_id']??null)!==$tour||($statement['package_id']??null)!==$tier||($statement['departure']??null)!==$departure||!is_string($statement['nationality']??null)||!is_string($statement['target_currency']??null)||!is_array($statement['scenarios']??null)||!is_string($statement['market_profile_id']??null)||!array_key_exists('market_rate_id',$statement)||($statement['market_rate_id']!==null&&!is_int($statement['market_rate_id'])))return new WP_Error('package_scoped_price_statement_invalid');
  if(($statement['tax_treatment']??null)!=='standard_taxable_net_exclusive_shop_base')return new WP_Error('package_scoped_price_tax_treatment_unqualified');
  foreach(['tax_document_ref','approval_ref'] as $k)if(!is_string($statement[$k]??null)||trim($statement[$k])===''||strlen($statement[$k])>500)return new WP_Error('package_scoped_price_document_required');
  if(!is_string($statement['tax_document_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$statement['tax_document_sha256']))return new WP_Error('package_scoped_price_document_required');
  $args=[$tour,$tier,$departure,$statement['nationality'],$statement['target_currency'],$statement['scenarios'],$statement['market_profile_id'],$statement['market_rate_id']];
  $m=self::packageMarketComposition(...$args);if(is_wp_error($m))return $m;
  $c=$m['occupancy_candidate'];
  if(($statement['market_candidate_sha256']??null)!==$m['market_candidate_sha256']||($statement['tax_configuration_sha256']??null)!==$c['tax_configuration_sha256'])return new WP_Error('package_scoped_price_evidence_changed');
  $cohorts=[];
  foreach(['single','double','triple'] as $key){
   $f=$c['financial_cohorts'][$key];
   if(($f['tax_configuration_verified']??null)!==true||($f['tax_scope']??null)!=='base_standard'||($f['price_basis']??null)!=='net_exclusive_tax')return new WP_Error('package_scoped_price_tax_source_unqualified');
   $cohorts[$key]=array_intersect_key($f,array_flip(['financial_sha256','fx_sha256','coverage_sha256','composition_sha256','total_cost_minor','net_person_minor','cohort_net_minor','cohort_tax_preview_minor','cohort_gross_preview_minor']));
  }
  $ctx=['kind'=>'package_scoped_price','tour_id'=>$tour,'package_id'=>$tier,'departure'=>$departure,'nationality'=>$m['nationality'],'target_currency'=>$m['currency'],'market_profile_id'=>$m['market_profile_id'],'source_evidence_sha256'=>hash('sha256',wp_json_encode([$m['market_candidate_sha256'],$c['tax_configuration_sha256'],$c['profit_policy_sha256'],$cohorts]))];
  $fresh=self::packageMarketComposition(...$args);
  if(is_wp_error($fresh)||$fresh['market_candidate_sha256']!==$m['market_candidate_sha256'])return new WP_Error('package_scoped_price_source_changed');
  $gate=MAD4B_Package_Cost_Receipt_Gate_V1::class;
  if($request){
   $env=$gate::unsignedCoverageEnvelope($statement,$ctx);if(is_wp_error($env))return $env;
   return ['contract'=>'mad4b.package-scoped-price-signing-request.v1','envelope'=>$env,'market_candidate_sha256'=>$m['market_candidate_sha256'],'amount'=>$c['amount'],'factors'=>$c['factors'],'scoped_price_approved'=>false,'tax_policy_verified'=>false,'rate_generation_ready'=>false,'checkout_ready'=>false];
  }
  if(!$gate::verifyCommercialApproval(false,$statement,$ctx))return new WP_Error('package_scoped_price_signed_authority_required');
  $profile=$m['market_cohorts']['single'];
  return ['contract'=>'mad4b.package-scoped-approved-price.v1','origin'=>home_url('/'),'tour_id'=>$tour,'package_id'=>$tier,'valid_from'=>$departure,'valid_to'=>$departure,'nationality'=>$m['nationality'],'market_profile_id'=>$m['market_profile_id'],'profile_revision'=>$profile['profile_revision'],'site_uuid'=>$profile['site_uuid'],'market_rate_id'=>$m['market_rate_id'],'scenarios'=>$statement['scenarios'],'currency'=>$m['currency'],'amount'=>$c['amount'],'factors'=>$c['factors'],'net_person_minor'=>$c['net_person_minor'],'occupancy_costs'=>$c['occupancy_costs'],'cohort_evidence'=>$cohorts,'market_candidate_sha256'=>$m['market_candidate_sha256'],'tax_configuration_sha256'=>$c['tax_configuration_sha256'],'profit_policy_sha256'=>$c['profit_policy_sha256'],'price_basis'=>'net_exclusive_tax','cost_receipts_verified'=>true,'complete_component_coverage'=>true,'commercial_fx_verified'=>true,'profit_policy_verified'=>true,'tax_policy_verified'=>true,'tax_scope'=>'reviewed_shop_base_standard_only','approval_ref'=>$statement['approval_ref'],'approval_sha256'=>hash('sha256',wp_json_encode([$statement,$ctx])),'expires_epoch'=>$statement['commercial_approval']['expires_epoch'],'scoped_price_approved'=>true,'rate_generation_ready'=>false,'checkout_ready'=>false,'generation_blockers'=>['native_stage_and_commerce_policy_admission_required','scope_preserving_rate_writer_required','other_runtime_surfaces_require_acceptance']];
 }
 private static function scopedPriceSlot(int $tour,int $tier,string $departure,string $nationality,string $target,string $profile):string {
  return '_mad4b_package_scoped_price_v1_'.hash('sha256',wp_json_encode([$tour,$tier,$departure,$nationality,$target,$profile]));
 }
 static function verifiedPackageScopedPriceReadback(int $tour,int $tier,string $departure,string $nationality,string $target,string $profile):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||!in_array($target,self::CUR,true)||!preg_match('/^[A-Z]{2}$/D',$nationality)||!preg_match('/^[a-z0-9_-]{1,100}$/D',$profile))return new WP_Error('package_scoped_price_readback_forbidden');
  $slot=self::scopedPriceSlot($tour,$tier,$departure,$nationality,$target,$profile);$rows=get_post_meta($tour,$slot,false);
  if(!is_array($rows)||count($rows)!==1||!is_array($rows[0])||($rows[0]['nationality']??null)!==$nationality||($rows[0]['target_currency']??null)!==$target||($rows[0]['market_profile_id']??null)!==$profile)return new WP_Error('package_scoped_price_missing_or_ambiguous');
  $read=self::packageScopedPriceReview($tour,$tier,$departure,$rows[0]);if(is_wp_error($read))return $read;
  if(get_post_meta($tour,$slot,false)!==$rows)return new WP_Error('package_scoped_price_readback_changed');
  return $read+['saved'=>true];
 }
 /** Discover the original signed review slots; never manufacture a price from their raw JSON. */
 static function discoverPackageScopedPrices(int $tour,string $from,string $to):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('manage_woocommerce')||!current_user_can('edit_post',$tour)||get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return new WP_Error('package_scoped_discovery_forbidden');
  $guard=MAD4B_Package_Stage_Rate_Guard_V1::class;
  if($guard::canonicalTour($tour)!==$tour||!$guard::applies($tour))return new WP_Error('package_scoped_discovery_source_invalid');
  foreach([$from,$to] as $date){$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d')!==$date)return new WP_Error('package_scoped_discovery_period_invalid');}
  if($from>$to)return new WP_Error('package_scoped_discovery_period_invalid');
  $keys=get_post_custom_keys($tour);if($keys===null||$keys===false)$keys=[];
  if(!is_array($keys))return new WP_Error('package_scoped_discovery_storage_invalid');
  $keys=array_values(array_unique(array_filter($keys,static fn($k)=>is_string($k)&&str_starts_with($k,'_mad4b_package_scoped_price_v1_'))));sort($keys,SORT_STRING);
  if(count($keys)>250)return new WP_Error('package_scoped_discovery_limit_requires_review');
  $out=['contract'=>'mad4b.package-scoped-price-discovery.v1','tour_id'=>$tour,'from'=>$from,'to'=>$to,'prices'=>[],'issues'=>[],'outside_period_count'=>0,'checkout_ready'=>false];
  foreach($keys as $key){
   $rows=get_post_meta($tour,$key,false);$r=count($rows)===1&&is_array($rows[0])?$rows[0]:null;
   $issue=['slot_sha256'=>hash('sha256',$key)];
   if(!$r||($r['contract']??null)!=='mad4b.package-scoped-price-review.v1'||($r['tour_id']??null)!==$tour||!is_int($r['package_id']??null)||$r['package_id']<1||!is_string($r['departure']??null)||!is_string($r['nationality']??null)||!is_string($r['target_currency']??null)||!is_string($r['market_profile_id']??null)||$key!==self::scopedPriceSlot($tour,$r['package_id'],$r['departure'],$r['nationality'],$r['target_currency'],$r['market_profile_id'])){
    $out['issues'][]=$issue+['error'=>'package_scoped_discovery_invalid_slot'];continue;
   }
   if($r['departure']<$from||$r['departure']>$to){$out['outside_period_count']++;continue;}
   $v=self::verifiedPackageScopedPriceReadback($tour,$r['package_id'],$r['departure'],$r['nationality'],$r['target_currency'],$r['market_profile_id']);
   if(is_wp_error($v)){$out['issues'][]=$issue+['error'=>$v->get_error_code()];continue;}
   $out['prices'][]=array_intersect_key($v,array_flip(['tour_id','package_id','valid_from','valid_to','nationality','currency','market_profile_id','profile_revision','site_uuid','approval_sha256','expires_epoch','amount','factors','net_person_minor','market_rate_id','market_candidate_sha256']));
  }
  return $out;
 }
 /** Project current service references without upgrading editorial coverage into commercial authority. */
 static function serviceCostEvidence(int $tour,array $preflight,array $c,array $native):array {
  $guide=self::nativeGuideEvidence($tour,$c['guide_language_id']??null,$c['guides']??null);
  $coverage=self::coverageSummary($preflight,$native);
  $transport=$preflight['transport_itinerary_coverage']??[];$reference=$preflight['selected_transport_cost_reference']??[];
  $transportNone=($transport['declared_requirements_covered']??false)===true&&($transport['required_count']??null)===0&&empty($reference['selected_tour_rate_id'])&&empty($reference['selected_route_inputs'])&&empty($reference['lines']);
  $daily=$preflight['daily_component_cost_review']??[];
  $dailyKeys=(array)($native['included_daily_component_keys']??[]);
  return ['contract'=>'mad4b.native-service-cost-evidence.v1','tour_id'=>$tour,'tier_id'=>$c['tier_id']??null,'departure'=>$c['date']??null,'adults'=>$c['adults']??null,
   'guide'=>is_wp_error($guide)?['status'=>$guide->get_error_code(),'source_total_minor'=>null]:$guide,
   'transport'=>['status'=>$transportNone?'declared_not_required':(($transport['declared_requirements_covered']??false)===true?'reference_coverage_matched':'reference_coverage_unverified'),'required_count'=>$transport['required_count']??null,'matched_count'=>$transport['matched_count']??null,'reference_cost_egp'=>$reference['cost_egp']??null,'commercial_cost_approved'=>false],
   'daily_services'=>['status'=>$coverage['groups']['daily_services']['state'],'source_review_fresh'=>($daily['fresh']??false)===true,'included_reference_keys'=>$dailyKeys,'unmatched_required_keys'=>$coverage['groups']['daily_services']['unmatched_required_keys'],'commercial_cost_approved'=>false],
   'commercial_total_minor'=>null,'commercial_blockers'=>['transport_supplier_cost_and_inventory_authority_required','daily_service_cost_and_inclusion_authority_required','guide_commercial_admission_required'],'rate_generation_ready'=>false,'checkout_ready'=>false];
 }
 static function inspect(array $rows,array $options,array $native=[]):array {
  $c=self::context($options);$fx=self::fxSnapshot();
  return ['contract'=>self::CONTRACT,'context'=>$c,'fx_snapshot'=>$fx?['source'=>$fx['source']??null,
   'fetched_at'=>$fx['fetched_at']??null,'sha256'=>hash('sha256',wp_json_encode($fx)),'commercially_approved'=>false]:null,
   'registry_composition'=>self::generic($rows,$c,$fx),
   'native_composition'=>$native?self::native($native,$c,$fx):null,
   'native_and_registry_not_summed'=>true,'commercial_total_minor'=>null,'approved_price'=>null,
   'rate_generation_ready'=>false,'checkout_ready'=>false,
   'generator_contract'=>'mad4b.package-approved-price-composition.v1',
   'commercial_blockers'=>['independent_signed_receipts_and_native_eligibility_required','complete_component_coverage_and_deduplication_required','commercial_fx_and_tax_policy_required','occupancy_and_date_window_approval_required']];
 }
}
