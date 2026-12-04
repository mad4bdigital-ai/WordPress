<?php
/** Generic, non-commercial validation and evidence binding for discovered cost-source values. */
defined('ABSPATH') || exit;
final class MAD4B_Cost_Source_Qualification_V1 {
 const CONTRACT='mad4b.cost-source-value-qualification.v1';
 private static function fail(string $reason):array {
  return ['contract'=>self::CONTRACT,'value_validated'=>false,'qualified'=>false,
   'admission_state'=>'blocked','reason'=>$reason,'commercially_authorized'=>false,
   'cost_receipt_qualified'=>false,'included_in_commercial_total'=>false];
 }
 public static function evaluate(array $mapping,array $candidate):array {
  if(!class_exists('MAD4B_Field_Mapping_Discovery_V1',false))return self::fail('field_discovery_unavailable');
  $kind=$mapping['kind']??null;$slug=$mapping['slug']??null;$id=$candidate['entity_id']??null;
  if(!is_string($kind)||!is_string($slug)||!is_int($id)||$id<1)return self::fail('source_identity_invalid');
  $fieldMap=$mapping['field_map']??null;$fingerprint=$mapping['schema_fingerprint']??null;
  if(!is_array($fieldMap)||!is_string($fingerprint)||!preg_match('/^[a-f0-9]{64}$/D',$fingerprint))return self::fail('schema_binding_missing');
  $schema=MAD4B_Field_Mapping_Discovery_V1::discover($kind,$slug);
  if(is_wp_error($schema))return self::fail('source_schema_unavailable');
  if(($schema['enumeration_complete']??false)!==true)return self::fail('source_schema_incomplete');
  if(!hash_equals($schema['schema_fingerprint'],$fingerprint))return self::fail('source_schema_changed');
  $amountField=$fieldMap['amount']['path']??null;
  if(!is_string($amountField)||$amountField!==($mapping['amount_field']??null))return self::fail('amount_field_binding_mismatch');
  $amountFieldDef=MAD4B_Field_Mapping_Discovery_V1::field($schema,$amountField);
  if(!$amountFieldDef||($amountFieldDef['kind']??null)!=='number'||empty($amountFieldDef['selectable'])||empty($amountFieldDef['independent_storage']))return self::fail('amount_field_not_eligible');
  $amount=$candidate['amount']??null;
  if(!is_string($amount)&&!is_int($amount)&&!is_float($amount))return self::fail('amount_missing');
  $amount=(string)$amount;
  if(!preg_match('/^[0-9]{1,10}(?:\\.[0-9]{1,4})?$/D',$amount)||(float)$amount<=0)return self::fail('amount_invalid');
  $currency=$candidate['currency']??null;
  if(!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency))return self::fail('currency_invalid');
  $basis=$candidate['basis']??null;
  if(!is_string($basis)||!preg_match('/^[a-z][a-z0-9_]{1,63}$/D',$basis))return self::fail('cost_basis_invalid');
  foreach(['currency'=>'choice_or_scalar','unit'=>'choice_or_scalar','cost_role'=>'choice_or_scalar'] as $semantic=>$type){
   $path=$fieldMap[$semantic]['path']??null;if($path===null)continue;
   $def=MAD4B_Field_Mapping_Discovery_V1::field($schema,$path);
   if(!$def||empty($def['selectable'])||empty($def['independent_storage'])||!in_array($def['kind']??'',['choice','scalar'],true))return self::fail($semantic.'_field_binding_invalid');
  }
  $costRole=$candidate['cost_role']??null;
  if($costRole!==null&&!is_scalar($costRole))return self::fail('cost_role_value_invalid');
  $identity=['kind'=>$kind,'slug'=>$slug,'entity_id'=>$id,'row_key'=>$candidate['row_key']??null,
   'mapping_key'=>$mapping['mapping_key']??null,'amount_field'=>$amountField,
   'currency_field'=>$fieldMap['currency']['path']??null,'unit_field'=>$fieldMap['unit']['path']??null,
   'cost_role_field'=>$fieldMap['cost_role']['path']??null,'schema_fingerprint'=>$fingerprint];
  $value=['amount'=>$amount,'currency'=>$currency,'basis'=>$basis,'cost_role_raw'=>$costRole];
  $canonical=wp_json_encode(['contract'=>self::CONTRACT,'identity'=>$identity,'value'=>$value],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  if(!is_string($canonical))return self::fail('evidence_canonicalization_failed');
  return ['contract'=>self::CONTRACT,'value_validated'=>true,'qualified'=>false,
   'admission_state'=>'awaiting_source_admission','reason'=>'source_specific_evidence_required',
   'source_identity'=>$identity,'normalized_value'=>$value,
   'evidence_binding_sha256'=>hash('sha256',$canonical),
   'commercially_authorized'=>false,'cost_receipt_qualified'=>false,
   'included_in_commercial_total'=>false,'checkout_authorized'=>false];
 }
}
