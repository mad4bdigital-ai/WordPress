<?php
/**
 * Plugin Name: MAD4B Package Supplier Identity — Company Self Default
 * Version: 1.0.2
 * Description: Resolve the original tenant company as default package component supplier unless an explicit external supplier is assigned; never approves cost/price.
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Package_Company_Supplier_V1',false)){
final class MAD4B_Package_Company_Supplier_V1 {
 public const CONTRACT='mad4b.package-component-supplier-resolution.v1';
 private const ID_FIELDS=['external_supplier_id','assigned_supplier_id','supplier_id','provider_id','_mad4b_provider_id'];
 private const MODE_FIELDS=['supplier_mode','provider_mode'];
 public static function id(int $tour):int {
   $en=(int)apply_filters('wpml_object_id',$tour,'tours-and-activities',false,'en');
   return $en>0&&get_post_type($en)==='tours-and-activities'?$en:$tour;
 }
 private static function selection(array $source):?array{
   $mode='';$modes=[];$ids=[];
   foreach(self::MODE_FIELDS as $key)if(array_key_exists($key,$source)){
     $value=$source[$key];
     if(!is_scalar($value)||is_bool($value))return ['state'=>'unresolved_external','value'=>'','field'=>$key];
     $mode=strtolower(trim((string)$value));
     if(in_array($mode,['0','none','unassigned'],true))$mode='';
     if($mode!==''&&!in_array($mode,['auto','inherit','default'],true))$modes[$mode]=true;
   }
   if(count($modes)>1)return ['state'=>'conflicting_assignment','value'=>'','field'=>'supplier_mode'];
   $mode=$modes?array_key_first($modes):'';
   foreach(self::ID_FIELDS as $field)if(array_key_exists($field,$source)){
     $value=$source[$field];
     if(!is_scalar($value)||is_bool($value))return ['state'=>'unresolved_external','value'=>'','field'=>$field];
     $value=trim((string)$value);
     if(in_array(strtolower($value),['','0','none','unassigned','not_assigned'],true))continue;
     $self=in_array(strtolower($value),['self','company','internal'],true);
     if($mode==='external'&&$self)return ['state'=>'conflicting_assignment','value'=>$value,'field'=>$field];
     if($mode==='self'&&!$self)return ['state'=>'conflicting_assignment','value'=>$value,'field'=>$field];
     $ids[$self?'self':$value]=['state'=>$self?'self':'external','value'=>$self?'self':$value,'field'=>$field];
   }
   if(count($ids)>1)return ['state'=>'conflicting_assignment','value'=>'','field'=>'supplier_id'];
   if($ids){if($mode!==''&&!in_array($mode,['self','external'],true))return ['state'=>'unresolved_external','value'=>'','field'=>'supplier_mode'];return reset($ids);}
   if($mode==='external'){
      $ref=$source['supplier_ref']??null;
      if(is_scalar($ref)&&!is_bool($ref)&&trim((string)$ref)!=='')
        return ['state'=>'external','value'=>trim((string)$ref),'field'=>'supplier_ref'];
      return ['state'=>'unresolved_external','value'=>'','field'=>'supplier_mode'];
   }
   if($mode==='self')return ['state'=>'self','value'=>'self','field'=>'supplier_mode'];
   if($mode!==''&&!in_array($mode,['auto','inherit','default'],true))
     return ['state'=>'unresolved_external','value'=>'','field'=>'supplier_mode'];
   return null;
 }
 public static function resolve(int $tour,array $stage=[],array $binding=[]):array {
   $original=self::id($tour);
   $kind=sanitize_key((string)($stage['lodging_kind']??$binding['lodging_kind']??'component'));
   $key=sanitize_key((string)($stage['stage_key']??$binding['stage_key']??''));
   // The most specific original assignment wins. Connection/discovery of a
   // supplier is not an assignment. Never fabricate an external supplier ID.
   $sources=['stage_binding'=>$binding,'original_stage'=>$stage];
   // A Unit, Property, ship, train, or referenced source Rate may own an
   // explicit external supplier assignment even when the Tour has none.
   // Read the *selected* original entities only; do not scan unrelated offers.
   $unit=(int)($binding['selected_cabin_unit_id']??0);
   $units=(array)($binding['bookable_unit_ids']??[]);
   if(!$unit && count($units)===1)$unit=(int)reset($units);
   $property=(int)($binding['selected_property_id']??$stage['selected_property_id']??0);
   $vessel=(int)($binding['selected_vessel_id']??0);
   $train=(int)($binding['selected_train_id']??0);
   $road=(int)($binding['selected_transportation_id']??0);
   $entrance=(int)($binding['selected_entrance_id']??0);
   $daily=(int)($binding['selected_daily_service_id']??0);
   $receipt=(array)($binding['supplier_cost_receipt']??[]);
   $rate=(int)($receipt['rate_id']??0);
   foreach(['selected_unit'=>$unit,'selected_property'=>$property,
            'selected_vessel'=>$vessel,'selected_train'=>$train,'selected_transportation'=>$road,
            'selected_entrance'=>$entrance,'selected_daily_service'=>$daily,
            'selected_cost_rate'=>$rate] as $name=>$id){
      $valid=['selected_unit'=>'units','selected_property'=>'properties',
         'selected_vessel'=>'properties','selected_train'=>'transportations','selected_transportation'=>'transportations',
         'selected_entrance'=>($binding['selected_entrance_kind']??'')==='activity'?'tours-and-activities':'attractions',
         'selected_daily_service'=>(string)($binding['selected_daily_service_type']??''),
         'selected_cost_rate'=>in_array($kind,['sleeper_train','road_transport'],true)?'transport-rates':'property-rates'][$name];
      if($id<1||get_post_type($id)!==$valid)continue;
      $sources[$name.'_meta']=[];
      foreach(array_merge(self::ID_FIELDS,self::MODE_FIELDS,['supplier_ref']) as $field)
       $sources[$name.'_meta'][$field]=get_post_meta($id,$field,true);
   }
   // Tour-wide assignment is deliberately below explicit stage/property.
   if($original>0&&get_post_type($original)==='tours-and-activities')$sources['original_tour_meta']=[
     'supplier_mode'=>get_post_meta($original,'supplier_mode',true),
     'supplier_id'=>get_post_meta($original,'supplier_id',true),
     'provider_id'=>get_post_meta($original,'provider_id',true)
   ];
   if(count($units)>1){
      $selected=[];
      foreach($units as $uid){
       if((!is_int($uid)&&!is_string($uid))||!($uid=filter_var($uid,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]))||get_post_type($uid)!=='units'){$selected['invalid']=['state'=>'unresolved_external','value'=>'','field'=>'bookable_unit_ids'];continue;}
       $fields=[];foreach(array_merge(self::ID_FIELDS,self::MODE_FIELDS,['supplier_ref']) as $field)$fields[$field]=get_post_meta($uid,$field,true);
       $candidate=self::selection($fields);if($candidate!==null)$selected[$candidate['state'].'|'.$candidate['value']]=$candidate;
      }
      // All explicit selected-unit identities must agree. Do not drop a
      // multi-unit supplier assignment and silently fall back to the company.
      if(count($selected)>1||isset($selected['invalid']))$sources=['selected_units_conflict'=>['supplier_mode'=>'external']]+$sources;
      elseif($selected){$v=reset($selected);$sources=array_slice($sources,0,2,true)+['selected_units_meta'=>in_array($v['state'],['self','external'],true)?['supplier_mode'=>$v['state'],'supplier_id'=>$v['value']]:['supplier_mode'=>'external']]+array_slice($sources,2,null,true);}
   }
   $chosen=null;$source='company_default_no_explicit_external_assignment';
   foreach($sources as $name=>$record){
     $candidate=self::selection($record);
     if($candidate===null)continue;
     $chosen=$candidate;$source=$name.'.'.$candidate['field'];break;
   }
   $state=$chosen['state']??'self';
   $supplier=$state==='self'?'self':(string)($chosen['value']??'');
   $companyName=sanitize_text_field((string)get_option('blogname',''));
   if($companyName==='')$companyName=wp_parse_url(home_url(),PHP_URL_HOST)?:'Company';
   $external=$state==='external';
   $result=[
      'contract'=>self::CONTRACT,'tour_id'=>$original,'stage_key'=>$key,
      'service_kind'=>$kind,'tenant'=>home_url('/'),'company_name'=>$companyName,
      'supplier_mode'=>$external?'external':($state==='self'?'self':'unresolved'),
      'supplier_id'=>$supplier,
      'supplier_label'=>$state==='self'?$companyName:$supplier,
      'source'=>$source,'explicit_external_assignment'=>$external,
      'identity_resolved'=>in_array($state,['self','external'],true),
      'identity_issue'=>in_array($state,['self','external'],true)?null:$state,
      'needs_external_supplier_selection'=>false,
      'supplier_is_company'=>$state==='self',
      'supplier_cost_verified'=>false,'profit_verified'=>false,
      'supplier_stock_verified'=>false,'rate_price_approved'=>false,
      'checkout_ready'=>false
   ];
   return $result;
 }
 public static function receiptIdentityMatches($receipt,array $resolution):bool{
   if(!is_array($receipt)||!($resolution['identity_resolved']??false))return false;
   $mode=(string)($receipt['supplier_mode']??'');
   $ref=trim((string)($receipt['supplier_ref']??''));
   if($mode===''||$ref==='')return false;
   if($resolution['supplier_mode']==='self')
      return $mode==='self';
   return $mode==='external'&&$ref===(string)$resolution['supplier_id'];
 }
}
}

