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
 public static function verifyEvidence(array $mapping,array $candidate,array $valueQualification):array {
  $fail=static fn($reason)=>['contract'=>'mad4b.cost-source-evidence-binding.v1','evidence_bound'=>false,
   'evidence_verified'=>false,'authority_verified'=>false,'qualified'=>false,'admission_state'=>'blocked',
   'reason'=>$reason,'commercially_authorized'=>false,'cost_receipt_qualified'=>false,'included_in_commercial_total'=>false];
  $valueCandidate=[];
  foreach(['entity_id','row_key','amount','currency','basis','cost_role'] as $key)if(array_key_exists($key,$candidate))$valueCandidate[$key]=$candidate[$key];
  $recomputed=self::evaluate($mapping,$valueCandidate);
  if(($recomputed['value_validated']??false)!==true)return $fail('cost_value_not_validated');
  if(!is_string($valueQualification['evidence_binding_sha256']??null)||!hash_equals((string)$recomputed['evidence_binding_sha256'],$valueQualification['evidence_binding_sha256']))return $fail('cost_value_evidence_binding_mismatch');
  $valueQualification=$recomputed;$fields=$mapping['field_map']??[];
  $schema=MAD4B_Field_Mapping_Discovery_V1::discover((string)($mapping['kind']??''),(string)($mapping['slug']??''));
  if(is_wp_error($schema)||!hash_equals((string)($mapping['schema_fingerprint']??''),(string)($schema['schema_fingerprint']??''))||empty($schema['enumeration_complete']))return $fail('supplier_evidence_schema_changed');
  $evidenceTypes=['document_ref'=>['number','media'],'document_sha256'=>['choice','scalar'],'supplier_ref'=>['choice','scalar'],'valid_from'=>['date'],'valid_to'=>['date']];
  foreach($evidenceTypes as $semantic=>$allowedKinds){
   $path=$fields[$semantic]['path']??null;if(!is_string($path)||$path==='')return $fail('supplier_evidence_mapping_incomplete_'.$semantic);
   $definition=MAD4B_Field_Mapping_Discovery_V1::field($schema,$path);
   if(!$definition||empty($definition['selectable'])||empty($definition['independent_storage'])||!in_array($definition['kind']??'',$allowedKinds,true))return $fail('supplier_evidence_field_binding_invalid_'.$semantic);
  }
  $ref=$candidate['document_ref']??null;$claimed=$candidate['document_sha256']??null;
  $supplier=$candidate['supplier_ref']??null;$from=$candidate['valid_from']??null;$until=$candidate['valid_to']??null;
  if(!is_int($ref)&&!(is_string($ref)&&ctype_digit($ref)))return $fail('supplier_document_reference_invalid');
  $ref=(int)$ref;if($ref<1||get_post_type($ref)!=='attachment'||get_post_status($ref)!=='inherit')return $fail('supplier_document_attachment_missing');
  if(!is_string($claimed)||!preg_match('/^[a-f0-9]{64}$/D',$claimed))return $fail('supplier_document_digest_invalid');
  if(!is_string($supplier)||trim($supplier)===''||strlen($supplier)>160)return $fail('supplier_identity_missing');
  foreach([$from,$until] as $date){
   if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))return $fail('supplier_evidence_date_invalid');
   $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
   if(!$parsed||$parsed->format('Y-m-d')!==$date)return $fail('supplier_evidence_date_invalid');
  }
  if($from>$until)return $fail('supplier_evidence_validity_range_invalid');
  $serviceDate=$candidate['service_date']??null;$dateCovered=false;
  if($serviceDate!==null){
   if(!is_string($serviceDate)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$serviceDate))return $fail('supplier_service_date_invalid');
   $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$serviceDate,new DateTimeZone('UTC'));
   if(!$parsed||$parsed->format('Y-m-d')!==$serviceDate)return $fail('supplier_service_date_invalid');
   if($serviceDate<$from||$serviceDate>$until)return $fail('supplier_evidence_outside_validity');
   $dateCovered=true;
  }
  $file=get_attached_file($ref,true);if(!is_string($file)||$file===''||!is_readable($file))return $fail('supplier_document_binary_unavailable');
  $real=realpath($file);if(!is_string($real)||!is_file($real))return $fail('supplier_document_path_invalid');
  $size=filesize($real);if(!is_int($size)||$size<1||$size>20971520)return $fail('supplier_document_size_out_of_bounds');
  $declaredMime=function_exists('get_post_mime_type')?get_post_mime_type($ref):'';
  $finfo=function_exists('finfo_open')?finfo_open(FILEINFO_MIME_TYPE):false;$actualMime=$finfo?finfo_file($finfo,$real):false;
  if(!in_array($declaredMime,['application/pdf','image/jpeg','image/png'],true)||$actualMime!==$declaredMime)return $fail('supplier_document_mime_not_allowed');
  $actual=hash_file('sha256',$real);if(!is_string($actual)||!hash_equals($actual,$claimed))return $fail('supplier_document_digest_mismatch');
  $identity=$valueQualification['source_identity'];
  $evidence=['attachment_id'=>$ref,'document_sha256'=>$actual,'document_mime'=>$declaredMime,'document_size'=>$size,
   'supplier_ref'=>trim($supplier),'valid_from'=>$from,'valid_to'=>$until,'service_date'=>$serviceDate,'service_date_covered'=>$dateCovered,
   'field_bindings'=>array_intersect_key(array_map(static fn($field)=>$field['path']??null,$fields),array_flip(['document_ref','document_sha256','supplier_ref','valid_from','valid_to']))];
  $binding=hash('sha256',wp_json_encode(['contract'=>'mad4b.cost-source-evidence-binding.v1',
   'source_identity'=>$identity,'value_binding_sha256'=>$valueQualification['evidence_binding_sha256']??null,'evidence'=>$evidence],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  $privacy=apply_filters('mad4b/cost-source-evidence/verify-private-storage',false,$ref,$identity,$evidence);
  $authority=apply_filters('mad4b/cost-source-evidence/verify-authority',false,$mapping,$identity,$evidence,$valueQualification);
  $privacyVerified=$privacy===true;$authorityVerified=$authority===true;$verified=$privacyVerified&&$authorityVerified;
  return ['contract'=>'mad4b.cost-source-evidence-binding.v1','evidence_bound'=>true,
   'evidence_verified'=>$verified,'authority_verified'=>$authorityVerified,'privacy_verified'=>$privacyVerified,'validity_scope_verified'=>$dateCovered,'qualified'=>false,
   'admission_state'=>$verified?($dateCovered?'awaiting_signed_supplier_cost_receipt':'awaiting_service_date_context'):(!$privacyVerified?'awaiting_private_storage_verifier':'awaiting_source_authority_verifier'),
   'reason'=>$verified?($dateCovered?'signed_supplier_cost_receipt_still_required':'document_verified_service_date_not_yet_bound'):(!$privacyVerified?'supplier_document_privacy_not_verified':'source_evidence_authority_unverified'),
   'source_evidence'=>$evidence,'evidence_binding_sha256'=>$binding,
   'commercially_authorized'=>false,'cost_receipt_qualified'=>false,'included_in_commercial_total'=>false,
   'checkout_authorized'=>false];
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
