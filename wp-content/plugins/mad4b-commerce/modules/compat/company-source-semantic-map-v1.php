<?php
/** Read-only source semantic mapping; never grants price, rate, or checkout authority. */
defined('ABSPATH') || exit;
final class MAD4B_Commerce_Source_Semantic_Map_V1 {
 public const CONTRACT='mad4b.commerce.source-semantic-map.v1';
 public static function occupancy($raw):array {
  if(!is_string($raw))return ['valid'=>false,'raw'=>$raw,'normalized'=>null,'reason'=>'non_string'];
  $key=strtolower(trim($raw));
  $map=['single'=>'single','double'=>'double','triple'=>'triple','trl'=>'triple'];
  return ['valid'=>isset($map[$key]),'raw'=>$raw,'normalized'=>$map[$key]??null,'reason'=>isset($map[$key])?'mapped':'unknown_occupancy'];
 }
 public static function meal($raw):array {
  if(!is_string($raw))return ['valid'=>false,'raw'=>$raw,'normalized'=>null,'reason'=>'non_string'];
  $key=strtoupper(trim($raw));
  $map=['BB'=>'BB','HB'=>'HB','FB'=>'FB','AI'=>'AI'];
  return ['valid'=>isset($map[$key]),'raw'=>$raw,'normalized'=>$map[$key]??null,'reason'=>isset($map[$key])?'mapped':'unapproved_meal_semantics'];
 }
 public static function qualification(array $row,string $sheetId):array {
  $source=self::source($row,$sheetId);
  $amount=$row['source_amount_usd']??null;
  $amountValid=is_numeric($amount) && is_finite((float)$amount)
    && (float)$amount>0 && (float)$amount<=100000
    && abs(round((float)$amount*100)-(float)$amount*100)<0.0001;
  $blockers=[];
  if(!$source['valid_identity'])$blockers[]='source_identity_invalid';
  if(!$source['meal']['valid'])$blockers[]='meal_mapping_unapproved';
  if(!$amountValid)$blockers[]='source_amount_invalid';
  if(($row['cost_value_owner_approved']??false)!==true)$blockers[]='cost_value_not_owner_approved';
  if(($row['time_basis']??'unverified')==='unverified')$blockers[]='time_basis_unverified';
  if(($row['inventory_confirmed']??false)!==true)$blockers[]='inventory_unconfirmed';
  if(empty($row['native_property_rate_id']))$blockers[]='native_rate_unlinked';
  $blockers[]='currency_receipt_unverified';
  $blockers[]='commercial_authority_missing';
  return ['contract'=>'mad4b.commerce.source-qualification.v1',
    'source_identity_sha256'=>$source['identity_sha256'],
    'source_value_approved'=>$amountValid&&($row['cost_value_owner_approved']??false)===true,
    'source_qualified_for_pricing'=>false,
    'native_rate_creation_authorized'=>false,
    'checkout_authorized'=>false,'blockers'=>$blockers];
 }
 public static function source(array $row,string $sheetId):array {
  $tab=$row['source_tab']??null;$cell=$row['source_cell']??null;
  $entity=$row['source_entity']??null;$season=$row['source_season']??null;
  $occ=self::occupancy($row['source_occupancy_label']??null);
  $meal=self::meal($row['source_meal_label']??null);
  $valid=$sheetId!==''&&is_string($tab)&&$tab!==''
    &&is_string($cell)&&preg_match('/^[A-Z]{1,3}[0-9]{1,6}$/D',$cell)
    &&is_string($entity)&&trim($entity)!==''&&is_string($season)&&$season!==''
    &&$occ['valid'];
  $identity=$valid?hash('sha256',json_encode([$sheetId,$tab,$cell,$entity,$season,$occ['normalized']],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)):null;
  return ['contract'=>self::CONTRACT,'valid_identity'=>(bool)$valid,'identity_sha256'=>$identity,
    'source_sheet_id'=>$sheetId,'source_tab'=>$tab,'source_cell'=>$cell,
    'source_entity'=>$entity,'source_season'=>$season,'occupancy'=>$occ,'meal'=>$meal,
    'time_basis_verified'=>false,'retail_authorized'=>false,'checkout_authorized'=>false];
 }
}

final class MAD4B_Commerce_Commercial_Qualification_V1 {
 const CONTRACT='mad4b.commerce.commercial-qualification.v1';
 public static function evaluate(int $id):array {
  $type=get_post_type($id);
  $supported=in_array($type,['property-rates','tour-rates','transport-rates'],true);
  $status=get_post_status($id);
  $mode=get_post_meta($id,'_mad4b_commercial_approval_mode_v1',true);
  if(!in_array($mode,['auto','approved','hold','rejected'],true))$mode='auto';
  $policy=get_option('commerce_company_policy_registry_v1',[]);
  $rules=is_array($policy)?($policy['rules']??[]):[];
  $saleMode=$rules[0]['settings']['rate_sale_mode']??'disabled';
  $costQualified=false;
  if($type==='property-rates'&&class_exists('MAD4B_Company_Cost_Source_Admission_V1',false)
     &&$status==='publish'){
   $proof=MAD4B_Company_Cost_Source_Admission_V1::verify($id);
   $costQualified=($proof['qualified']??false)===true;
  }
  $blockers=[];
  if(!$supported)$blockers[]='unsupported_rate_type';
  if($status!=='publish')$blockers[]='rate_not_published';
  if(in_array($mode,['hold','rejected'],true))$blockers[]='manual_approval_block';
  if(!$costQualified)$blockers[]='cost_proof_not_qualified';
  if($saleMode!=='enabled'||($policy['status']??'')!=='active')$blockers[]='commercial_policy_not_active';
  if((string)get_post_meta($id,'stop_sale',true)!=='0')$blockers[]='stop_sale_not_cleared';
  $blockers[]='availability_and_checkout_authority_not_verified';
  return ['contract'=>self::CONTRACT,'rate_id'=>$id,'rate_type'=>$type,
    'approval_mode'=>$mode,'cost_qualified'=>$costQualified,
    'publish_candidate'=>$supported&&$status==='draft'&&!in_array($mode,['hold','rejected'],true),
    'sellable'=>false,'checkout_authorized'=>false,'blockers'=>$blockers];
 }
}
