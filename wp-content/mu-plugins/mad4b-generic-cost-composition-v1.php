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
  return ['unit_count'=>$units,'adults'=>$a,'children'=>$c,'infants'=>$i,'max_total_occupancy_per_unit'=>$capacity,'assignments'=>$verified,'capacity_children'=>$receipt['capacity_children'],'age_policy_sha256'=>$receipt['policy_sha256'],'age_policy_sources'=>$receipt['sources'],'service_date'=>$date,'planning_only'=>true,'inventory_verified'=>false,'supplier_age_cost_verified'=>false];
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
  if(!is_array($cost)||($cost['contract']??null)!=='mad4b.private-direct-acquisition-cost.v1'||($cost['price_unit']??null)!=='per_room_night'||($cost['minor_cost_treatment']??null)!=='included_in_unit_cost'||!is_string($cost['source_reference']??null)||trim($cost['source_reference'])===''||!in_array($cost['currency']??null,self::CUR,true))return new WP_Error('family_room_acquisition_cost_policy_required');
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
   if(($row['state']??null)!=='reference_calculated'||empty($ref['source_published'])||($ref['role']??null)!=='unverified_cost_reference'||!empty($ref['source_issue'])||!empty($ref['source_provider'])||in_array($ref['source_type']??null,$reserved,true)||preg_match('/(?:start_price|selling|retail|sale_price|^price$|^base_amount$)/i',(string)($ref['amount_field']??''))||!in_array($ref['basis']??null,['per_person','per_group','per_day','per_item'],true)){$out['blockers'][]=$key.':standalone_source_not_eligible';continue;}
   $date=class_exists('MAD4B_Entrance_Source_Rates_V1',false)?MAD4B_Entrance_Source_Rates_V1::serviceDate($c['date'],$daily['days'][$row['day_key']]??[]):null;
   if(!$date||!is_int($l['quantity']??null)||!is_string($l['source_currency']??null)){$out['blockers'][]=$key.':daily_reference_missing';continue;}
   $check=self::line('daily:service:'.$key,$l['unit_amount']??null,$l['source_currency'],$l['quantity'],$c['currency'],$fx);
   if(!is_int($check['target_total_minor'])||$check['source_total_minor']!==($l['source_total_minor']??null)||$check['target_total_minor']!==($l['target_total_minor']??null)){$out['blockers'][]=$key.':daily_reference_total_mismatch';continue;}
   $out['lines'][]=$check+['basis'=>'standalone_daily_supplier_reference','day_key'=>$row['day_key'],'service_date'=>$date,'source_identity'=>$ref['identity'],'source_id'=>$ref['source_id']];$out['included_component_keys'][]=$key;
  }
  if(!empty($daily['unmapped_days']))$out['blockers'][]='daily_itinerary_coverage_incomplete';
  return $out;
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
  if(is_array($transport)){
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
  if($language===null)$blockers[]='guide_language_selection_required';
  else{
   $matches=array_values(array_filter($options,static fn($g)=>(int)($g['language_id']??0)===$language));
   if(count($matches)!==1||!self::decimal($matches[0]['internal_cost']??null)||!is_string($matches[0]['currency']??null))
    $blockers[]='guide_cost_reference_missing';
   else{
    $g=$matches[0];$qty=$c['guides'];
    if(!$qty)$blockers[]='guide_count_required';
    else $lines[]=self::line('native:guide:'.$language,$g['internal_cost'],$g['currency'],$qty,$target,$fx)+['basis'=>'native_whole_program_per_guide','guide_language_id'=>$language];
   }
  }
  $admissions=self::dailyAdmissions((array)($preflight['daily_component_cost_review']??[]),$c,$fx);
  if(isset($preflight['daily_component_cost_review'])){$lines=array_merge($lines,$admissions['lines']);$blockers=array_merge($blockers,$admissions['blockers']);}
  $t=self::totals($lines);
  if($t['unpriced_line_count'])$blockers[]='native_line_fx_or_amount_missing';
  return ['scope'=>'native_partial_reference_only','lines'=>$lines,'included_daily_admission_keys'=>array_values(array_filter($admissions['included_component_keys'],static fn($key)=>!in_array('daily:service:'.$key,array_column($admissions['lines'],'line_key'),true))),'included_daily_component_keys'=>$admissions['included_component_keys'],'blockers'=>array_values(array_unique($blockers))]+$t+
   ['profit_preview'=>$previewMargin?self::profit($t['converted_reference_subtotal_minor'],$target):null,'commercial_total_minor'=>null];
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
