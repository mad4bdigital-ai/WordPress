<?php
/**
 * Plugin Name: MAD4B Cruise Price Source Fallback v1
 * Description: In-memory Cruise vessel price source arbitration (Unit Rate → Property Rate → Unit Direct → Property Direct), Property/Unit Rates are selling prices; direct Property/Unit amounts default to acquisition costs.
 * Version: 1.2.0
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Cruise_Price_Source_Fallback_V1',false)){
final class MAD4B_Cruise_Price_Source_Fallback_V1{
 const CONTRACT='mad4b.cruise-price-source-fallback.v1';
 const ORDER=['unit_rate','property_rate','unit_direct','property_direct'];
 const BASES=['per_person','per_room_night','per_cabin_night','per_person_night','per_stay'];
 private static ?array $rateIndex=null;
 private static array $cache=[];
 private static function money($value):?float{
   if(!is_scalar($value)||is_bool($value)||!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,4})?$/D',(string)$value)|| (float)$value<=0)return null;
   return round((float)$value,4);
 }
 private static function date(string $date):bool{
   if(!preg_match('/^20\d{2}-\d{2}-\d{2}$/D',$date))return false;
   $r=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Africa/Cairo'));
   return $r&&$r->format('Y-m-d')===$date;
 }
 private static function base(int $id,string $kind,string $basisKey,string $priceKey,string $currencyKey,string $type):?array{
   $amount=self::money(get_post_meta($id,$priceKey,true));
   if($amount===null)return null;
   $basis=(string)get_post_meta($id,$basisKey,true);
   $currency=strtoupper((string)get_post_meta($id,$currencyKey,true));
   if(!in_array($basis,self::BASES,true)||!preg_match('/^[A-Z]{3}$/D',$currency))return null;
   if(function_exists('get_woocommerce_currencies') && !isset(get_woocommerce_currencies()[$currency]))return null;
   $declared=(string)get_post_meta($id,$kind,true);
   // Native Rates are selling prices; unclassified legacy Starting From
   // amounts are also selling references, NEVER private supplier cost.
   // Only a specifically tagged old direct amount may remain a cost.
   $role=in_array($type,['unit_rate','property_rate'],true)
      ?'sell':($declared==='cost'?'cost':'sell');
   return [
     'source'=>$type,'id'=>$id,'price_kind'=>$role,'kind_explicit'=>in_array($declared,['cost','sell'],true),
     'amount'=>$amount,'currency'=>$currency,'price_unit'=>$basis,
     'provider'=>'self','scope'=>$type==='property_direct'?'property':($type==='unit_direct'?'unit':'rate')
   ];
 }
 private static function rateIndex():array{
   if(self::$rateIndex!==null)return self::$rateIndex;
   $ids=get_posts(['post_type'=>'property-rates','post_status'=>'publish','fields'=>'ids',
     'posts_per_page'=>500,'no_found_rows'=>true,'suppress_filters'=>true]);
   self::$rateIndex=[];
   if(count($ids)>=500)return self::$rateIndex=['__LIMIT__'=>true];
   foreach($ids as $id){
     $id=(int)$id;$property=(int)get_post_meta($id,'prop_related_property_id',true);
     if($property>0)self::$rateIndex[$property][]=$id;
   }
   return self::$rateIndex;
 }
 private static function rate(int $id,int $property,int $unit,string $start,string $end,int $persons):?array{
   if(get_post_status($id)!=='publish')return null;
   if((int)get_post_meta($id,'prop_related_property_id',true)!==$property)return null;
   $linked=(int)get_post_meta($id,'prop_related_unit_id',true);
   $scope=(string)get_post_meta($id,'mad4b_rate_scope_v1',true);
   $rateKind=(string)get_post_meta($id,'mad4b_rate_price_kind_v1',true);
   // Existing source-sheet reference-cost Rates remain untouched but are
   // never rebranded as customer selling prices or used for fallback.
   if($rateKind==='cost'||($rateKind!==''&&$rateKind!=='sell'))return null;
   if($linked>0){
     if(!$unit || $linked!==$unit || !in_array($scope,['','unit'],true))return null;
     $type='unit_rate';
   }elseif($scope==='property')$type='property_rate';
   else return null;
   foreach(['_shared_generation_supplier_proposal','_mad4b_simulated_supplier_evidence',
     '_booking_experience_qa_pricing_fixture','_mad4b_is_test_data'] as $bad)
     if(get_post_meta($id,$bad,true))return null;
   if((string)get_post_meta($id,'_mad4b_supplier_sheet_quote_unapproved_v1',true)==='1')return null;
   $proposal=get_post_meta($id,'_mad4b_supplier_sheet_proposal_v1',true);
   if(is_array($proposal) && (empty($proposal['supplier_contract_verified'])||
      empty($proposal['nightly_basis_verified'])||empty($proposal['cost_receipt_approved'])))return null;
   foreach(['provider_id','supplier_id','_mad4b_provider_id'] as $provider){
     $v=(string)get_post_meta($id,$provider,true);
     if($v!==''&&$v!=='self')return null;
   }
   $p=self::base($id,'mad4b_rate_price_kind_v1','prop_price_unit','base_amount','currency',$type);
   if(!$p)return null;
   $p['price_kind']='sell';
   $p['margin_already_included']=true;
   $p['source_contract']='native_published_rate_retail_amount';
   $stop=(string)get_post_meta($id,'stop_sale',true);
   $p['stop_sale']=$stop;
   $p['available_for_quote']=$stop==='0';
   $window=class_exists('MAD4B_Stay_Layered_Pricing_V1',false)
      ?MAD4B_Stay_Layered_Pricing_V1::effectiveRateWindow($id)
      :['valid'=>false,'reason'=>'native_window_provider_missing'];
   $p['date_window']=$window;
   $p['date_covered']=!empty($window['valid'])&&$window['start']<=$start&&$window['end']>=$end;
   $min=(int)get_post_meta($id,'prop_min_nights',true);
   $max=(int)get_post_meta($id,'prop_max_nights',true);
   $nights=(int)(new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days;
   $p['stay_covered']=(!$min||$nights>=$min)&&(!$max||$nights<=$max);
   $quotedOcc=(string)get_post_meta($id,'_mad4b_supplier_sheet_occupancy_v1',true);
   $p['occupancy_covered']=($quotedOcc===''||($quotedOcc==='double'&&$persons===2)||
      ($quotedOcc==='triple'&&$persons===3));
   $p['rate_is_retail_not_cost']=true;
   $p['cost_receipt_authority']=false;
   $p['eligible_for_reference']=$p['available_for_quote']&&$p['date_covered']&&
       $p['stay_covered']&&$p['occupancy_covered'];
   return $p;
 }
 public static function choose(array $sources):array{
   $status=['contract'=>self::CONTRACT,'priority'=>self::ORDER,
     'source'=>null,'cost_reference'=>null,'selling_reference'=>null,
     'price_basis_ready'=>false,'price_authority'=>'none',
     'cost_certified'=>false,'checkout_ready'=>false,
     'margin_already_included'=>null,'alternatives'=>[],'warnings'=>[]];
   foreach(self::ORDER as $key){
     $arr=array_values(array_filter((array)($sources[$key]??[]),'is_array'));
     if(!$arr)continue;
     $elig=array_values(array_filter($arr,static fn($a)=>!array_key_exists('eligible_for_reference',$a)||$a['eligible_for_reference']));
     if(count($elig)>1){
       $status['warnings'][]=$key.'_overlapping_sources_need_selection';
       // Do not arbitrarily pick conflicting dated prices in one layer.
       continue;
     }
     foreach($arr as $a)$status['alternatives'][]=[
       'source'=>$key,'id'=>$a['id']??null,'eligible'=>$a['eligible_for_reference']??true,
       'role'=>$a['price_kind']??null,'amount'=>$a['amount']??null,
       'currency'=>$a['currency']??null,'basis'=>$a['price_unit']??null];
     if(!$elig)continue;
     $p=$elig[0];
     if($status['source']===null)$status['source']=$p;
     if(($p['price_kind']??'')==='cost' && $status['cost_reference']===null)
       $status['cost_reference']=$p;
     elseif(($p['price_kind']??'')==='sell'&&$status['selling_reference']===null)
       $status['selling_reference']=$p;
   }
   $chosen=$status['source'];
   if(!$chosen){$status['price_authority']='no_eligible_source';return $status;}
   $status['price_basis_ready']=true;
   $status['price_authority']=($chosen['source']==='unit_rate'||$chosen['source']==='property_rate')
      ? 'dated_rate_reference' : 'undated_direct_reference';
   $status['margin_already_included']=$chosen['price_kind']==='sell';
   $status['requires_total_cost_profit_policy']=$chosen['price_kind']==='cost';
   $status['cost_sources_are_not_rate_fields']=true;
   $status['selected_source_mode']=$chosen['price_kind']==='sell'
      ?'retail_rate_no_extra_margin':'direct_cost_total_composition_margin_required';
   // A standalone cost-kind direct field can be a legitimate reference but
   // never becomes an approved supplier receipt without a policy/attestation.
   $status['cost_certified']=false;
   return $status;
 }
 private static function direct(int $id,string $type):?array{
   if($id<1)return null;
   // Supplier acquisition cost is private metadata. Never reuse a public
   // starting-price field for new acquisition-cost authoring.
   $saved=get_post_meta($id,'_mad4b_direct_cost_v1',true);
   if(is_array($saved) && ($saved['contract']??'')==='mad4b.private-direct-acquisition-cost.v1'){
      $amount=self::money($saved['amount']??null);
      $currency=strtoupper((string)($saved['currency']??''));
      $basis=(string)($saved['price_unit']??'');
      if($amount!==null && preg_match('/^[A-Z]{3}$/D',$currency) &&
         in_array($basis,self::BASES,true)){
        return ['source'=>$type,'id'=>$id,'price_kind'=>'cost','kind_explicit'=>true,
          'source_contract'=>'mad4b.private-direct-acquisition-cost.v1',
          'source_reference'=>(string)($saved['source_reference']??''),
          'amount'=>$amount,'currency'=>$currency,'price_unit'=>$basis,
          'provider'=>'self','scope'=>$type==='property_direct'?'property':'unit',
          'cost_certified'=>false,'retail_quote_authorized'=>false];
      }
   }
   // Historical direct retail amount is optional but is NOT converted to
   // acquisition cost merely because the new private field is blank.
   if($type==='property_direct')
      return self::base($id,'prop_direct_price_kind','prop_direct_price_unit',
          'prop_start_price','prop_base_currency',$type);
   return self::base($id,'unit_direct_price_kind','unit_direct_price_unit',
       'unit_start_price','unit_base_currency',$type);
 }
 public static function preview(int $property,string $date,int $nights=4,int $persons=2,int $unit=0):array{
   $empty=['contract'=>self::CONTRACT,'property_id'=>$property,'unit_id'=>$unit,
     'travel_date'=>$date,'nights'=>$nights,'persons'=>$persons,
     'price_basis_ready'=>false,'source'=>null,'cost_reference'=>null,
     'selling_reference'=>null,'price_authority'=>'none',
     'cost_certified'=>false,'checkout_ready'=>false,'margin_already_included'=>null];
   if(!class_exists('MAD4B_Property_Cruise_Runs_V1',false)
      ||!MAD4B_Property_Cruise_Runs_V1::isCruise($property)
      ||get_post_status($property)!=='publish')return $empty+['reason'=>'not_published_cruise_property'];
   if(!self::date($date)||$nights<1||$nights>30||$persons<1||$persons>20)
      return $empty+['reason'=>'invalid_date_or_stay'];
   $hash=implode('|',[$property,$unit,$date,$nights,$persons]);
   if(isset(self::$cache[$hash]))return self::$cache[$hash];
   $sources=array_fill_keys(self::ORDER,[]);
   $end=(new DateTimeImmutable($date,new DateTimeZone('Africa/Cairo')))
      ->modify('+'.$nights.' days')->format('Y-m-d');
   $index=self::rateIndex();
   $rateIndexIncomplete=isset($index['__LIMIT__']);
   if($rateIndexIncomplete)$index=[]; // direct fallback must still work
   foreach((array)($index[$property]??[]) as $id){
     $r=self::rate((int)$id,$property,$unit,$date,$end,$persons);
     if($r)$sources[$r['source']][]=$r;
   }
   if($unit>0 && get_post_type($unit)==='units' && get_post_status($unit)==='publish'
        && function_exists('abk_entity_map')){
      $map=abk_entity_map();
      if(is_array($map)&&isset($map['relation_id'],$map['relation_table_suffix'])){
        global $wpdb;
        $suffix=(string)$map['relation_table_suffix'];
        if(preg_match('/^[A-Za-z0-9_]+$/D',$suffix)){
          $relation=$wpdb->prefix.$suffix;
          $linked=(int)$wpdb->get_var($wpdb->prepare(
             "SELECT COUNT(*) FROM {$relation} WHERE rel_id=%d AND parent_object_id=%d AND child_object_id=%d",
             (int)$map['relation_id'],$property,$unit));
          if($linked===1){
             $r=self::direct($unit,'unit_direct');
             if($r)$sources['unit_direct'][]=$r;
          }
        }
      }
   }
   $r=self::direct($property,'property_direct');
   if($r)$sources['property_direct'][]=$r;
   $selection=self::choose($sources);
   // Read-only source-sheet semantic diagnostics; never a selectable selling or cost source.
   $sheetSemantics=['source_rows'=>0,'identity_valid'=>0,'occupancy_valid'=>0,
     'meal_valid'=>0,'unverified_time_basis'=>0,'checkout_authorized'=>false,
     'source_scope'=>'sheet_cost_reference_only','qualification_blockers'=>[],
     'source_value_approved'=>0,'pricing_qualified'=>0];
   if(class_exists('MAD4B_Commerce_Source_Semantic_Map_V1',false)){
     $matrix=get_post_meta($property,'_mad4b_company_sheet_property_cost_sources_v1',true);
     if(is_array($matrix) && ($matrix['contract']??'')==='mad4b.company-property-cost-source-matrix.v1'
        && (int)($matrix['property_id']??0)===$property
        && ($matrix['checkout_authorized']??true)===false){
       $sheetId=(string)($matrix['source_sheet_id']??'');
       foreach((array)($matrix['sources']??[]) as $row){
         if(!is_array($row)||($row['source_tab']??'')!=='Cruises')continue;
         $sem=MAD4B_Commerce_Source_Semantic_Map_V1::source($row,$sheetId);
         $qualification=MAD4B_Commerce_Source_Semantic_Map_V1::qualification($row,$sheetId);
         foreach($qualification['blockers'] as $blocker){
           $sheetSemantics['qualification_blockers'][$blocker]=
             ($sheetSemantics['qualification_blockers'][$blocker]??0)+1;
         }
         if($qualification['source_value_approved'])$sheetSemantics['source_value_approved']++;
         if($qualification['source_qualified_for_pricing'])$sheetSemantics['pricing_qualified']++;
         $sheetSemantics['source_rows']++;
         if($sem['valid_identity'])$sheetSemantics['identity_valid']++;
         if($sem['occupancy']['valid'])$sheetSemantics['occupancy_valid']++;
         if($sem['meal']['valid'])$sheetSemantics['meal_valid']++;
         if(($row['time_basis']??'')==='unverified')$sheetSemantics['unverified_time_basis']++;
       }
     }
   }
   if($rateIndexIncomplete)$selection['warnings'][]='rate_index_limit_direct_fallback_used';
   return self::$cache[$hash]=array_merge($empty,$selection,[
     'date_end_exclusive'=>$end,'source_counts'=>array_map('count',$sources),
     'source_sheet_semantics'=>$sheetSemantics,
     'quote_scope'=>'indicative_only','cost_scope'=>'company_supplier_reference_not_receipt']);
 }
 public static function resetCache():void {self::$cache=[];self::$rateIndex=null;}
}
}
