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
 public static function supplierDocumentSignatureMessage(array $identity,array $evidence):?string {
  foreach(['owner_id','owner_type','kind','slug','entity_id','mapping_key'] as $key){
   if(!isset($identity[$key])||(!is_string($identity[$key])&&!is_int($identity[$key])))return null;
  }
  foreach(['evidence_ref','document_sha256','supplier_ref','document_key_id','valid_from','valid_to','amount','currency','basis'] as $key)
   if(!is_string($evidence[$key]??null)||$evidence[$key]==='')return null;
  if(!preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,4})?$/D',$evidence['amount'])
   ||!preg_match('/^[A-Z]{3}$/D',$evidence['currency'])
   ||!preg_match('/^[a-z][a-z0-9_]{1,63}$/D',$evidence['basis']))return null;
  $serviceDate=$evidence['service_date']??null;
  if($serviceDate!==null&&(!is_string($serviceDate)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$serviceDate)))return null;
  $payload=['contract'=>'mad4b.supplier-document-signature.v2','tenant'=>home_url('/'),
   'owner'=>['id'=>$identity['owner_id'],'type'=>$identity['owner_type']],
   'source'=>['kind'=>$identity['kind'],'type'=>$identity['slug'],'id'=>$identity['entity_id'],
    'mapping_key'=>$identity['mapping_key'],'row_key'=>$identity['row_key']??null,'supplier_stage_key'=>$identity['supplier_stage_key']??null],
   'cost_claim'=>['amount'=>$evidence['amount'],'currency'=>$evidence['currency'],'basis'=>$evidence['basis'],'service_date'=>$serviceDate],
   'evidence'=>['ref'=>$evidence['evidence_ref'],'sha256'=>$evidence['document_sha256'],
    'supplier_ref'=>$evidence['supplier_ref'],'key_id'=>$evidence['document_key_id'],'valid_from'=>$evidence['valid_from'],'valid_to'=>$evidence['valid_to']]];
  $json=wp_json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  return is_string($json)?"MAD4B-SUPPLIER-DOCUMENT-SIGNATURE-V2\n".$json:null;
 }
 public static function verifySupplierDocumentAuthenticity($unused,array $mapping,array $identity,array $evidence,array $valueQualification):array|false {
  if($unused!==false||!function_exists('openssl_verify')||!function_exists('openssl_pkey_get_public'))return false;
  $signatureB64=$evidence['document_signature']??null;
  if(!is_string($signatureB64)||strlen($signatureB64)>8192)return false;
  $signature=base64_decode($signatureB64,true);if(!is_string($signature)||strlen($signature)<32||strlen($signature)>1024)return false;
  $resolved=apply_filters('mad4b/cost-source-evidence/resolve-document-signing-key',null,
   $evidence['supplier_ref']??null,$evidence['document_key_id']??null,$identity['owner_id']??null,$identity['owner_type']??null,$mapping,$identity,$evidence);
  if(!is_array($resolved))return false;
  $keys=['contract','tenant','supplier_ref','key_id','issuer_ref','credential_ref','algorithm','public_key_pem','status','revoked','valid_from','valid_to','issuer_reviewed_out_of_band'];
  $actual=array_keys($resolved);sort($actual,SORT_STRING);sort($keys,SORT_STRING);if($actual!==$keys)return false;
  if(($resolved['contract']??null)!=='mad4b.supplier-document-signing-key.v1'||($resolved['tenant']??null)!==home_url('/')
    ||($resolved['supplier_ref']??null)!==($evidence['supplier_ref']??null)
    ||($resolved['key_id']??null)!==($evidence['document_key_id']??null)
    ||!is_string($resolved['key_id'])||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$resolved['key_id'])
    ||!is_string($resolved['issuer_ref'])||$resolved['issuer_ref']===''||!is_string($resolved['credential_ref'])||$resolved['credential_ref']===''
    ||($resolved['status']??null)!=='active'||($resolved['revoked']??true)!==false||($resolved['issuer_reviewed_out_of_band']??false)!==true
    ||!in_array($resolved['algorithm']??null,['rsa-sha256','ecdsa-sha256'],true)
    ||!is_string($resolved['public_key_pem'])||strlen($resolved['public_key_pem'])>16384)return false;
  foreach(['valid_from','valid_to'] as $field){
   if(!is_string($resolved[$field])||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$resolved[$field]))return false;
   $date=DateTimeImmutable::createFromFormat('!Y-m-d',$resolved[$field],new DateTimeZone('UTC'));
   if(!$date||$date->format('Y-m-d')!==$resolved[$field])return false;
  }
  $verificationDate=gmdate('Y-m-d');
  if($verificationDate<$resolved['valid_from']||$verificationDate>$resolved['valid_to'])return false;
  $public=openssl_pkey_get_public($resolved['public_key_pem']);if(!$public)return false;
  $details=openssl_pkey_get_details($public);if(!is_array($details))return false;
  if($resolved['algorithm']==='rsa-sha256'&&(($details['type']??null)!==OPENSSL_KEYTYPE_RSA||($details['bits']??0)<2048))return false;
  if($resolved['algorithm']==='ecdsa-sha256'&&(($details['type']??null)!==OPENSSL_KEYTYPE_EC||($details['ec']['curve_name']??'')!=='prime256v1'))return false;
  $signedEvidence=$evidence+['amount'=>(string)($valueQualification['normalized_value']['amount']??''),
   'currency'=>(string)($valueQualification['normalized_value']['currency']??''),
   'basis'=>(string)($valueQualification['normalized_value']['basis']??''),
   'service_date'=>$evidence['service_date']??null];
  $message=self::supplierDocumentSignatureMessage($identity,$signedEvidence);
  if(!is_string($message)||openssl_verify($message,$signature,$public,OPENSSL_ALGO_SHA256)!==1)return false;
  return ['verified'=>true,'key_id'=>$resolved['key_id'],'issuer_ref'=>$resolved['issuer_ref'],
   'credential_ref'=>$resolved['credential_ref'],'algorithm'=>$resolved['algorithm'],
   'signed_message_sha256'=>hash('sha256',$message),'signature_sha256'=>hash('sha256',$signature)];
 }
 public static function verifyEvidence(array $mapping,array $candidate,array $valueQualification):array {
  $fail=static fn($reason)=>['contract'=>'mad4b.cost-source-evidence-binding.v1','evidence_bound'=>false,
   'evidence_verified'=>false,'authority_verified'=>false,'qualified'=>false,'admission_state'=>'blocked',
   'reason'=>$reason,'commercially_authorized'=>false,'cost_receipt_qualified'=>false,'included_in_commercial_total'=>false];
  $valueCandidate=[];
  foreach(['entity_id','owner_id','owner_type','row_key','amount','currency','basis','cost_role','supplier_stage_key'] as $key)if(array_key_exists($key,$candidate))$valueCandidate[$key]=$candidate[$key];
  $recomputed=self::evaluate($mapping,$valueCandidate);
  if(($recomputed['value_validated']??false)!==true)return $fail('cost_value_not_validated');
  if(!is_string($valueQualification['evidence_binding_sha256']??null)||!hash_equals((string)$recomputed['evidence_binding_sha256'],$valueQualification['evidence_binding_sha256']))return $fail('cost_value_evidence_binding_mismatch');
  $valueQualification=$recomputed;$fields=$mapping['field_map']??[];
  $schema=MAD4B_Field_Mapping_Discovery_V1::discover((string)($mapping['kind']??''),(string)($mapping['slug']??''));
  if(is_wp_error($schema)||!hash_equals((string)($mapping['schema_fingerprint']??''),(string)($schema['schema_fingerprint']??''))||empty($schema['enumeration_complete']))return $fail('supplier_evidence_schema_changed');
  $evidenceTypes=['document_ref'=>['choice','scalar'],'document_sha256'=>['choice','scalar'],'document_signature'=>['choice','scalar'],'document_key_id'=>['choice','scalar'],'supplier_ref'=>['choice','scalar'],'valid_from'=>['date'],'valid_to'=>['date']];
  foreach($evidenceTypes as $semantic=>$allowedKinds){
   $path=$fields[$semantic]['path']??null;if(!is_string($path)||$path==='')return $fail('supplier_evidence_mapping_incomplete_'.$semantic);
   $definition=MAD4B_Field_Mapping_Discovery_V1::field($schema,$path);
   if(!$definition||empty($definition['selectable'])||empty($definition['independent_storage'])||!in_array($definition['kind']??'',$allowedKinds,true))return $fail('supplier_evidence_field_binding_invalid_'.$semantic);
  }
  $sourceId=$candidate['entity_id'];$ownerId=$candidate['owner_id'];$ownerType=$candidate['owner_type'];$kind=(string)($mapping['kind']??'');$slug=(string)($mapping['slug']??'');
  $relationVerified=false;
  if(!class_exists('MAD4B_Cost_Component_Rules_V1',false))return $fail('supplier_source_relation_provider_unavailable');
  if(!empty($mapping['relation_id'])){
   $linked=MAD4B_Cost_Component_Rules_V1::linked($ownerId,$ownerType,$mapping);
   if(is_wp_error($linked))return $fail('supplier_source_relation_invalid_'.$linked->get_error_code());
   $relationVerified=in_array($sourceId,array_map('intval',$linked),true);
  }elseif($kind==='taxonomy'){
   $assigned=wp_get_object_terms($ownerId,$slug,['fields'=>'ids']);
   if(is_wp_error($assigned))return $fail('supplier_taxonomy_assignment_unavailable');
   $relationVerified=in_array($sourceId,array_map('intval',(array)$assigned),true);
  }elseif($kind==='post_type'&&!empty($mapping['relation_field'])){
   $relationKey=(string)$mapping['relation_field'];$assigned=get_post_meta($ownerId,$relationKey,true);
   $assigned=is_array($assigned)?$assigned:[$assigned];$validIds=[];
   foreach($assigned as $raw){if((is_int($raw)||is_string($raw))&&ctype_digit((string)$raw)&&(int)$raw>0)$validIds[]=(int)$raw;}
   $relationVerified=in_array($sourceId,$validIds,true)&&get_post_type($sourceId)===$slug;
  }elseif($kind==='post_type'&&$ownerId===$sourceId&&$ownerType===$slug){
   $relationVerified=true;
  }
  if(!$relationVerified)return $fail('supplier_source_not_bound_to_owner');
  $ref=$candidate['document_ref']??null;$claimed=$candidate['document_sha256']??null;
  $supplier=$candidate['supplier_ref']??null;$from=$candidate['valid_from']??null;$until=$candidate['valid_to']??null;
  $ownerId=$candidate['owner_id']??null;$ownerType=$candidate['owner_type']??null;
  if(!is_string($ref)||!preg_match('/^[a-f0-9]{32}$/D',$ref))return $fail('supplier_document_private_reference_invalid');
  if(!is_string($claimed)||!preg_match('/^[a-f0-9]{64}$/D',$claimed))return $fail('supplier_document_digest_invalid');
  if(!is_string($supplier)||trim($supplier)===''||strlen($supplier)>160)return $fail('supplier_identity_missing');
  if(!is_int($ownerId)||$ownerId<1||!is_string($ownerType)||get_post_type($ownerId)!==$ownerType)return $fail('supplier_evidence_owner_identity_invalid');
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
  if(!class_exists('MAD4B_Private_Supplier_Evidence_Vault_V1',false))return $fail('supplier_private_evidence_vault_unavailable');
  $stored=MAD4B_Private_Supplier_Evidence_Vault_V1::read($ref,$claimed);
  if(is_wp_error($stored))return $fail($stored->get_error_code());
  $manifest=$stored['manifest'];
  if(($manifest['supplier_ref']??null)!==trim($supplier)||($manifest['valid_from']??null)!==$from||($manifest['valid_to']??null)!==$until||(int)($manifest['owner_id']??0)!==$ownerId)return $fail('supplier_private_evidence_manifest_binding_mismatch');
  $identity=$valueQualification['source_identity'];
  if(($identity['owner_id']??null)!==$ownerId||($identity['owner_type']??null)!==$ownerType)return $fail('supplier_evidence_owner_binding_mismatch');
  $mime=$manifest['mime'];$size=$manifest['size'];$actual=$manifest['sha256'];
  $evidence=['evidence_ref'=>$ref,'document_sha256'=>$actual,'document_mime'=>$mime,'document_size'=>$size,
   'supplier_ref'=>trim($supplier),'valid_from'=>$from,'valid_to'=>$until,'service_date'=>$serviceDate,'service_date_covered'=>$dateCovered,'owner_id'=>$ownerId,'owner_type'=>$ownerType,'source_relation_verified'=>true,
   'document_signature'=>$candidate['document_signature']??null,'document_key_id'=>$candidate['document_key_id']??null,
   'field_bindings'=>array_intersect_key(array_map(static fn($field)=>$field['path']??null,$fields),array_flip(['document_ref','document_sha256','document_signature','document_key_id','supplier_ref','valid_from','valid_to']))];
  $binding=hash('sha256',wp_json_encode(['contract'=>'mad4b.cost-source-evidence-binding.v1',
   'source_identity'=>$identity,'value_binding_sha256'=>$valueQualification['evidence_binding_sha256']??null,'evidence'=>$evidence],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  $privacy=apply_filters('mad4b/cost-source-evidence/verify-private-storage',false,$ref,$identity,$evidence);
  $assignment=apply_filters('mad4b/cost-source-evidence/verify-assigned-supplier',false,$mapping,$identity,$evidence,$valueQualification);
  $documentAuthority=self::verifySupplierDocumentAuthenticity(false,$mapping,$identity,$evidence,$valueQualification);
  $privacyVerified=$privacy===true;$assignmentVerified=$assignment===true;$documentAuthorityVerified=is_array($documentAuthority)&&($documentAuthority['verified']??false)===true;
  $verified=$privacyVerified&&$assignmentVerified&&$documentAuthorityVerified;
  $blocker=!$privacyVerified?'supplier_document_privacy_not_verified':(!$assignmentVerified?'supplier_assignment_not_verified':(!$documentAuthorityVerified?'supplier_document_authenticity_unverified':null));
  return ['contract'=>'mad4b.cost-source-evidence-binding.v1','evidence_bound'=>true,
   'evidence_verified'=>$verified,'document_integrity_verified'=>$privacyVerified,'authority_verified'=>$assignmentVerified,
   'supplier_assignment_verified'=>$assignmentVerified,'supplier_document_authenticity_verified'=>$documentAuthorityVerified,'document_authenticity'=>$documentAuthorityVerified?$documentAuthority:null,
   'privacy_verified'=>$privacyVerified,'validity_scope_verified'=>$dateCovered,'source_relation_verified'=>true,'qualified'=>false,
   'admission_state'=>$verified?($dateCovered?'awaiting_signed_supplier_cost_receipt':'awaiting_service_date_context'):($blocker==='supplier_document_privacy_not_verified'?'awaiting_private_storage_verifier':($blocker==='supplier_assignment_not_verified'?'awaiting_supplier_assignment_verifier':'awaiting_supplier_document_authority_verifier')),
   'reason'=>$verified?($dateCovered?'signed_supplier_cost_receipt_still_required':'document_verified_service_date_not_yet_bound'):$blocker,
   'source_evidence'=>$evidence,'source_identity'=>$identity,
   'normalized_value'=>$valueQualification['normalized_value']??[],
   'value_binding_sha256'=>$valueQualification['evidence_binding_sha256']??null,
   'evidence_binding_sha256'=>$binding,
   'commercially_authorized'=>false,'cost_receipt_qualified'=>false,'included_in_commercial_total'=>false,
   'checkout_authorized'=>false];
 }
 public static function bindCommercialReceipt(array $receipt,array $context,array $mapping,array $candidate,array $evidenceQualification):array|WP_Error {
  $priorValueProof=['evidence_binding_sha256'=>$evidenceQualification['value_binding_sha256']??null];
  $rechecked=self::verifyEvidence($mapping,$candidate,$priorValueProof);
  if(($rechecked['contract']??null)!=='mad4b.cost-source-evidence-binding.v1'
    ||($rechecked['evidence_verified']??false)!==true
    ||($evidenceQualification['qualified']??true)!==false
    ||!is_array($rechecked['source_evidence']??null)
    ||!is_string($rechecked['evidence_binding_sha256']??null)
    ||!preg_match('/^[a-f0-9]{64}$/D',$rechecked['evidence_binding_sha256']))return new WP_Error('generic_cost_evidence_not_verified');
  $evidenceQualification=$rechecked;$e=$evidenceQualification['source_evidence'];$identity=$evidenceQualification['source_identity']??[];
  foreach(['source_document_ref','source_document_sha256','supplier_ref','currency','basis','cost_minor'] as $field){
   if(!array_key_exists($field,$receipt))return new WP_Error('generic_cost_receipt_field_missing_'.$field);
  }
  if(!is_string($receipt['source_document_ref'])||!hash_equals((string)$e['evidence_ref'],$receipt['source_document_ref'])
    ||!is_string($receipt['source_document_sha256'])||!hash_equals((string)$e['document_sha256'],$receipt['source_document_sha256']))return new WP_Error('generic_cost_receipt_document_mismatch');
  if(!is_string($receipt['supplier_ref'])||!hash_equals((string)$e['supplier_ref'],$receipt['supplier_ref']))return new WP_Error('generic_cost_receipt_supplier_mismatch');
  $value=$evidenceQualification['normalized_value']??[];
  $amount=$value['amount']??null;$currency=$value['currency']??null;$basis=$value['basis']??null;
  if(!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency)||!class_exists('NumberFormatter'))return new WP_Error('generic_cost_currency_precision_unavailable');
  try{
   $formatter=new NumberFormatter('en_US',NumberFormatter::CURRENCY);
   if(!$formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE,$currency))return new WP_Error('generic_cost_currency_precision_unavailable');
   $decimals=$formatter->getAttribute(NumberFormatter::FRACTION_DIGITS);
  }catch(Throwable $exception){return new WP_Error('generic_cost_currency_precision_unavailable');}
  if(!is_int($decimals)||$decimals<0||$decimals>4)return new WP_Error('generic_cost_currency_precision_unavailable');
  if(!is_string($amount)||!preg_match('/^([0-9]{1,8})(?:\\.([0-9]{1,4}))?$/D',$amount,$parts))return new WP_Error('generic_cost_receipt_value_mismatch');
  $fraction=$parts[2]??'';
  if(strlen($fraction)>$decimals||($decimals===0&&$fraction!==''))return new WP_Error('generic_cost_receipt_value_mismatch');
  $minor=(int)$parts[1]*(10**$decimals)+(int)str_pad($fraction,$decimals,'0');
  if(!is_int($receipt['cost_minor'])||$minor!==$receipt['cost_minor']
    ||($receipt['currency']??null)!==$currency||($receipt['basis']??null)!==$basis)return new WP_Error('generic_cost_receipt_value_mismatch');
  if(($context['tour_id']??null)!==($identity['owner_id']??null)
    ||($context['stage_key']??null)!==($receipt['stage_key']??null)
    ||($context['kind']??null)!==($receipt['kind']??null)
    ||($context['currency']??null)!==$currency)return new WP_Error('generic_cost_receipt_context_mismatch');
  $mappingKey=$identity['mapping_key']??null;if(!is_string($mappingKey)||$mappingKey==='')return new WP_Error('generic_cost_mapping_identity_missing');
  $binding=['contract'=>'mad4b.generic-cost-commercial-evidence.v1','tenant'=>home_url('/'),
   'mapping_key'=>$mappingKey,'source_identity'=>$identity,'value_binding_sha256'=>$evidenceQualification['value_binding_sha256']??null,
   'evidence_binding_sha256'=>$evidenceQualification['evidence_binding_sha256'],
   'evidence_ref'=>$e['evidence_ref'],'document_sha256'=>$e['document_sha256'],
   'supplier_ref'=>$e['supplier_ref'],'currency'=>$currency,'basis'=>$basis,'amount'=>$amount,'cost_minor'=>$receipt['cost_minor'],
   'base_source_evidence_sha256'=>$context['source_evidence_sha256']??null];
  if(!is_string($binding['base_source_evidence_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$binding['base_source_evidence_sha256']))return new WP_Error('generic_cost_base_evidence_missing');
  $sourceHash=hash('sha256',wp_json_encode(['base_source_evidence_sha256'=>$binding['base_source_evidence_sha256'],
   'generic_cost_evidence_binding'=>$binding],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  $binding['commercial_binding_sha256']=hash('sha256',wp_json_encode($binding,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  $context['generic_cost_source_evidence']=$binding;
  $context['source_evidence_sha256']=$sourceHash;
  $context['requires_generic_cost_source_evidence']=true;
  return ['contract'=>'mad4b.generic-cost-commercial-evidence.v1','receipt'=>$receipt,
   'context'=>$context,'evidence_binding_sha256'=>$binding['commercial_binding_sha256'],
   'commercially_approved'=>false,'cost_receipt_qualified'=>false,'checkout_authorized'=>false];
 }
 public static function verifyCommercialReceiptBinding(array $receipt,array $context):bool {
  $b=$context['generic_cost_source_evidence']??null;
  if(($context['requires_generic_cost_source_evidence']??false)!==true)return true;
  if(!is_array($b)||($b['contract']??null)!=='mad4b.generic-cost-commercial-evidence.v1'
    ||($b['tenant']??null)!==home_url('/')||!is_string($b['evidence_binding_sha256']??null)
    ||!preg_match('/^[a-f0-9]{64}$/D',$b['evidence_binding_sha256'])
    ||!is_string($b['document_sha256']??null)||!is_string($b['evidence_ref']??null)
    ||!is_string($b['base_source_evidence_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$b['base_source_evidence_sha256'])
    ||!is_string($b['commercial_binding_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$b['commercial_binding_sha256'])
    ||!is_string($context['source_evidence_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$context['source_evidence_sha256']))return false;
  $unsigned=$b;unset($unsigned['commercial_binding_sha256']);
  $bindingHash=hash('sha256',wp_json_encode($unsigned,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  $sourceHash=hash('sha256',wp_json_encode(['base_source_evidence_sha256'=>$b['base_source_evidence_sha256'],
   'generic_cost_evidence_binding'=>$unsigned],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  if(!hash_equals($bindingHash,$b['commercial_binding_sha256'])||!hash_equals($sourceHash,$context['source_evidence_sha256']))return false;
  return ($receipt['source_document_ref']??null)===$b['evidence_ref']
   &&($receipt['source_document_sha256']??null)===$b['document_sha256']
   &&($receipt['supplier_ref']??null)===$b['supplier_ref']
   &&($receipt['currency']??null)===$b['currency']&&($receipt['basis']??null)===$b['basis']
   &&($receipt['cost_minor']??null)===$b['cost_minor'];
 }
 public static function verifyAssignedSupplier($trusted,array $mapping,array $identity,array $evidence,array $valueQualification):bool {
  if($trusted!==false||($identity['owner_type']??null)!=='tours-and-activities'||!is_int($identity['owner_id']??null)||$identity['owner_id']<1
    ||!is_string($evidence['supplier_ref']??null)||!class_exists('MAD4B_Package_Company_Supplier_V1',false))return false;
  try{
   $resolved=null;
   if(($identity['owner_type']??'')==='tours-and-activities'&&class_exists('MAD4B_Package_Company_Supplier_V1',false)){
    $sourceId=(int)($identity['entity_id']??0);$sourceType=(string)($identity['slug']??'');
   $sourceBinding=[];
   if(($identity['kind']??null)==='post_type'&&$sourceId>0&&$sourceType!==''&&get_post_type($sourceId)===$sourceType)
    $sourceBinding=['selected_daily_service_id'=>$sourceId,'selected_daily_service_type'=>$sourceType];
   $resolved=MAD4B_Package_Company_Supplier_V1::resolve($identity['owner_id'],
    ['lodging_kind'=>'daily_service','stage_key'=>(string)($identity['supplier_stage_key']??$identity['mapping_key']??'cost-source')],$sourceBinding);
   }
   $resolved=apply_filters('mad4b/cost-source-evidence/resolve-assigned-supplier',$resolved,
    $identity['owner_id'],$identity['owner_type'],$mapping,$identity);
   if(!is_array($resolved)||($resolved['identity_resolved']??false)!==true
      ||!in_array($resolved['supplier_mode']??'',['self','external'],true)
      ||($resolved['tenant']??null)!==home_url('/'))return false;
   $expected=($resolved['supplier_mode']??'')==='self'?'self':(string)($resolved['supplier_id']??'');
   return $expected!==''&&hash_equals($expected,trim($evidence['supplier_ref']));
  }catch(Throwable $e){return false;}
 }
 public static function boot():void {
  add_filter('mad4b/cost-source-evidence/verify-assigned-supplier',[self::class,'verifyAssignedSupplier'],100,5);
 }
 public static function evaluate(array $mapping,array $candidate):array {
  if(!class_exists('MAD4B_Field_Mapping_Discovery_V1',false))return self::fail('field_discovery_unavailable');
  $kind=$mapping['kind']??null;$slug=$mapping['slug']??null;$id=$candidate['entity_id']??null;$ownerId=$candidate['owner_id']??null;$ownerType=$candidate['owner_type']??null;
  if(!is_string($kind)||!is_string($slug)||!is_int($id)||$id<1||!is_int($ownerId)||$ownerId<1||!is_string($ownerType)||get_post_type($ownerId)!==$ownerType)return self::fail('source_identity_invalid');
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
  $identity=['kind'=>$kind,'slug'=>$slug,'entity_id'=>$id,'owner_id'=>$candidate['owner_id']??null,'owner_type'=>$candidate['owner_type']??null,'row_key'=>$candidate['row_key']??null,
   'mapping_key'=>$mapping['mapping_key']??null,'supplier_stage_key'=>$candidate['supplier_stage_key']??null,'amount_field'=>$amountField,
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
