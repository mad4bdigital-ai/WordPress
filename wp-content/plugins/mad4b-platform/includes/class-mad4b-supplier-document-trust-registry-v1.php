<?php
/** Tenant-local supplier signing-key registry with proof-of-possession and explicit human enrollment attestation. */
defined('ABSPATH') || exit;
final class MAD4B_Supplier_Document_Trust_Registry_V1 {
 const OPTION='mad4b_supplier_document_signing_trust_v1';
 const CHALLENGE_TTL=600;
 const CONFIRMATION='I_VERIFIED_SUPPLIER_CREDENTIAL_OUT_OF_BAND';
 private static function tenant():string {return (string)home_url('/');}
 private static function date($v):bool {
  if(!is_string($v)||!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D',$v))return false;
  $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('UTC'));
  return $d&&$d->format('Y-m-d')===$v;
 }
 private static function canManage():bool {return current_user_can('commerce_manage_pricing')&&current_user_can('manage_options');}
 private static function acquireRegistryLock():bool {
  global $wpdb;$name='mad4b_supplier_trust_'.(function_exists('get_current_blog_id')?(int)get_current_blog_id():1);
  return is_object($wpdb)&&is_callable([$wpdb,'prepare'])&&is_callable([$wpdb,'get_var'])
   &&(int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)',$name))===1;
 }
 private static function releaseRegistryLock():void {
  global $wpdb;$name='mad4b_supplier_trust_'.(function_exists('get_current_blog_id')?(int)get_current_blog_id():1);
  if(is_object($wpdb)&&is_callable([$wpdb,'prepare'])&&is_callable([$wpdb,'get_var']))$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name));
 }
 private static function key(string $pem,string $algorithm) {
  if(strlen($pem)<100||strlen($pem)>16384)return new WP_Error('supplier_key_pem_size_invalid');
  $key=openssl_pkey_get_public($pem);if(!$key)return new WP_Error('supplier_key_pem_invalid');
  $d=openssl_pkey_get_details($key);if(!is_array($d))return new WP_Error('supplier_key_details_unavailable');
  if($algorithm==='rsa-sha256'&&(($d['type']??null)!==OPENSSL_KEYTYPE_RSA||($d['bits']??0)<2048))return new WP_Error('supplier_key_rsa_strength_invalid');
  if($algorithm==='ecdsa-sha256'&&(($d['type']??null)!==OPENSSL_KEYTYPE_EC||($d['ec']['curve_name']??'')!=='prime256v1'))return new WP_Error('supplier_key_curve_invalid');
  if(!in_array($algorithm,['rsa-sha256','ecdsa-sha256'],true))return new WP_Error('supplier_key_algorithm_invalid');
  return $key;
 }
 private static function challengeMessage(array $record,string $nonce,int $issued,int $user):string {
  $payload=['contract'=>'mad4b.supplier-document-key-enrollment.v1','tenant'=>self::tenant(),
   'supplier_ref'=>$record['supplier_ref'],'key_id'=>$record['key_id'],'issuer_ref'=>$record['issuer_ref'],
   'credential_ref'=>$record['credential_ref'],'algorithm'=>$record['algorithm'],
   'public_key_sha256'=>hash('sha256',$record['public_key_pem']),'valid_from'=>$record['valid_from'],
   'valid_to'=>$record['valid_to'],'nonce'=>$nonce,'issued_epoch'=>$issued,'reviewer_user_id'=>$user];
  return "MAD4B-SUPPLIER-DOCUMENT-KEY-ENROLLMENT-V1\n".wp_json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
 }
 public static function issueChallenge(array $input,int $userId):array|WP_Error {
  if(!self::canManage()||$userId<1||$userId!==(int)get_current_user_id())return new WP_Error('supplier_key_enrollment_forbidden');
  $supplier=$input['supplier_ref']??null;$keyId=$input['key_id']??null;$issuer=$input['issuer_ref']??null;$credential=$input['credential_ref']??null;
  $algorithm=$input['algorithm']??null;$pem=$input['public_key_pem']??null;$from=$input['valid_from']??null;$to=$input['valid_to']??null;
  if(!is_string($supplier)||!preg_match('/^[A-Za-z0-9:_-]{1,160}$/D',$supplier)
   ||!is_string($keyId)||!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$keyId)
   ||!is_string($issuer)||!preg_match('/^[A-Za-z0-9:_-]{1,160}$/D',$issuer)
   ||!is_string($credential)||!preg_match('/^[A-Za-z0-9:_-]{1,160}$/D',$credential)
   ||!is_string($algorithm)||!is_string($pem)||!self::date($from)||!self::date($to)||$from>$to)
   return new WP_Error('supplier_key_enrollment_fields_invalid');
  $public=self::key($pem,$algorithm);if(is_wp_error($public))return $public;
  $today=gmdate('Y-m-d');if($today<$from||$today>$to)return new WP_Error('supplier_key_validity_not_current');
  try{$nonce=bin2hex(random_bytes(24));}catch(Throwable $e){return new WP_Error('supplier_key_enrollment_entropy_failed');}
  $record=['supplier_ref'=>$supplier,'key_id'=>$keyId,'issuer_ref'=>$issuer,'credential_ref'=>$credential,
   'algorithm'=>$algorithm,'public_key_pem'=>$pem,'valid_from'=>$from,'valid_to'=>$to];
  $issued=time();$message=self::challengeMessage($record,$nonce,$issued,$userId);
  $transient='mad4b_supplier_key_enroll_'.hash('sha256',self::tenant().'|'.$userId.'|'.$nonce);
  if(!set_transient($transient,['record'=>$record,'message'=>$message,'issued_epoch'=>$issued,'user_id'=>$userId,'tenant'=>self::tenant()],self::CHALLENGE_TTL))return new WP_Error('supplier_key_enrollment_challenge_store_failed');
  return ['contract'=>'mad4b.supplier-document-key-enrollment-challenge.v1','nonce'=>$nonce,
   'message'=>$message,'message_sha256'=>hash('sha256',$message),'expires_in'=>self::CHALLENGE_TTL,
   'supplier_ref'=>$supplier,'key_id'=>$keyId,'tenant'=>self::tenant(),'proof_of_possession_required'=>true,
   'out_of_band_issuer_review_required'=>true,'stored'=>false];
 }
 public static function completeEnrollment(string $nonce,string $signatureB64,string $confirmation,int $userId):array|WP_Error {
  if(!self::canManage()||$userId<1||$userId!==(int)get_current_user_id())return new WP_Error('supplier_key_enrollment_forbidden');
  if(!preg_match('/^[a-f0-9]{48}$/D',$nonce)||$confirmation!==self::CONFIRMATION||strlen($signatureB64)>8192)return new WP_Error('supplier_key_enrollment_confirmation_required');
  $transient='mad4b_supplier_key_enroll_'.hash('sha256',self::tenant().'|'.$userId.'|'.$nonce);$pending=get_transient($transient);
  if(!is_array($pending)||($pending['tenant']??null)!==self::tenant()||($pending['user_id']??null)!==$userId
   ||!is_int($pending['issued_epoch']??null)||$pending['issued_epoch']>time()+60||time()-$pending['issued_epoch']>self::CHALLENGE_TTL
   ||!is_array($pending['record']??null)||!is_string($pending['message']??null))return new WP_Error('supplier_key_enrollment_challenge_expired');
  $signature=base64_decode($signatureB64,true);if(!is_string($signature)||strlen($signature)<32||strlen($signature)>1024)return new WP_Error('supplier_key_enrollment_signature_invalid');
  $record=$pending['record'];$public=self::key((string)$record['public_key_pem'],(string)$record['algorithm']);
  if(is_wp_error($public)||openssl_verify($pending['message'],$signature,$public,OPENSSL_ALGO_SHA256)!==1)return new WP_Error('supplier_key_proof_of_possession_failed');
  if(!self::acquireRegistryLock())return new WP_Error('supplier_key_registry_busy');
  try {
   // Re-read under the shared lock so concurrent enrollment/revocation cannot overwrite updates.
   $registry=get_option(self::OPTION,[]);if(!is_array($registry))return new WP_Error('supplier_key_registry_corrupt');
   $slot=hash('sha256',self::tenant().'|'.$record['supplier_ref'].'|'.$record['key_id']);
   if(isset($registry[$slot]))return new WP_Error('supplier_key_id_already_registered');
   $registry[$slot]=['contract'=>'mad4b.supplier-document-signing-key.v1','tenant'=>self::tenant()]+$record+[
    'status'=>'active','revoked'=>false,'issuer_reviewed_out_of_band'=>true,'proof_of_possession_verified'=>true,
    'enrolled_by'=>$userId,'enrolled_at'=>gmdate('c'),'enrollment_message_sha256'=>hash('sha256',$pending['message']),
    'enrollment_signature_sha256'=>hash('sha256',$signature),'issuer_review_confirmation'=>self::CONFIRMATION];
   update_option(self::OPTION,$registry,false);
   if(get_option(self::OPTION,[])!==$registry)return new WP_Error('supplier_key_registry_readback_failed');
   delete_transient($transient);
   return ['contract'=>'mad4b.supplier-document-key-enrollment.v1','supplier_ref'=>$record['supplier_ref'],
    'key_id'=>$record['key_id'],'status'=>'active','proof_of_possession_verified'=>true,
    'issuer_reviewed_out_of_band'=>true,'enrolled_by'=>$userId,'tenant'=>self::tenant(),'saved'=>true,
    'commercially_authorized'=>false,'cost_receipt_qualified'=>false];
  } finally {self::releaseRegistryLock();}
 }
 public static function revoke(string $supplierRef,string $keyId,string $reason,int $userId):array|WP_Error {
  if(!self::canManage()||$userId<1||$userId!==(int)get_current_user_id())return new WP_Error('supplier_key_revocation_forbidden');
  if(!preg_match('/^[A-Za-z0-9:_-]{1,160}$/D',$supplierRef)||!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$keyId)||strlen(trim($reason))<8||strlen($reason)>500)return new WP_Error('supplier_key_revocation_input_invalid');
  if(!self::acquireRegistryLock())return new WP_Error('supplier_key_registry_busy');
  try {
   $registry=get_option(self::OPTION,[]);if(!is_array($registry))return new WP_Error('supplier_key_registry_corrupt');
   $slot=hash('sha256',self::tenant().'|'.$supplierRef.'|'.$keyId);
   if(!isset($registry[$slot])||!is_array($registry[$slot]))return new WP_Error('supplier_key_not_found');
   $registry[$slot]['status']='revoked';$registry[$slot]['revoked']=true;$registry[$slot]['revoked_by']=$userId;
   $registry[$slot]['revoked_at']=gmdate('c');$registry[$slot]['revocation_reason']=sanitize_text_field($reason);
   update_option(self::OPTION,$registry,false);if(get_option(self::OPTION,[])!==$registry)return new WP_Error('supplier_key_revocation_readback_failed');
   return ['supplier_ref'=>$supplierRef,'key_id'=>$keyId,'status'=>'revoked','revoked'=>true,'saved'=>true];
  } finally {self::releaseRegistryLock();}
 }
 public static function resolve($default,$supplierRef,$keyId,$ownerId,$ownerType,$mapping,$identity,$evidence) {
  if($default!==null||!is_string($supplierRef)||!is_string($keyId)||!is_int($ownerId)||$ownerId<1||!is_string($ownerType))return null;
  if(($identity['owner_id']??null)!==$ownerId||($identity['owner_type']??null)!==$ownerType
    ||($evidence['supplier_ref']??null)!==$supplierRef||($evidence['document_key_id']??null)!==$keyId
    ||!class_exists('MAD4B_Cost_Source_Qualification_V1',false))return null;
  $assigned=apply_filters('mad4b/cost-source-evidence/verify-assigned-supplier',false,$mapping,$identity,['supplier_ref'=>$supplierRef],[]);
  if($assigned!==true)return null;
  $registry=get_option(self::OPTION,[]);if(!is_array($registry))return null;
  foreach($registry as $record){
   if(!is_array($record)||($record['contract']??null)!=='mad4b.supplier-document-signing-key.v1'
    ||($record['tenant']??null)!==self::tenant()||($record['supplier_ref']??null)!==$supplierRef||($record['key_id']??null)!==$keyId
    ||($record['status']??null)!=='active'||($record['revoked']??true)!==false
    ||($record['issuer_reviewed_out_of_band']??false)!==true||($record['proof_of_possession_verified']??false)!==true
    ||!isset($record['enrolled_by'],$record['enrollment_message_sha256'],$record['enrollment_signature_sha256'])
    ||!self::date($record['valid_from']??null)||!self::date($record['valid_to']??null)||gmdate('Y-m-d')<$record['valid_from']||gmdate('Y-m-d')>$record['valid_to'])continue;
   return array_intersect_key($record,array_flip(['contract','tenant','supplier_ref','key_id','issuer_ref','credential_ref','algorithm','public_key_pem','status','revoked','valid_from','valid_to','issuer_reviewed_out_of_band']));
  }
  return null;
 }
 public static function status():array {
  $registry=get_option(self::OPTION,[]);$active=0;$revoked=0;$expired=0;$today=gmdate('Y-m-d');
  foreach(is_array($registry)?$registry:[] as $r){if(!is_array($r))continue;
   if(($r['revoked']??false)===true||($r['status']??'')==='revoked'){$revoked++;continue;}
   if(($r['status']??'')==='active'){
    if(!self::date($r['valid_from']??null)||!self::date($r['valid_to']??null)||$today<$r['valid_from']||$today>$r['valid_to']){$expired++;continue;}
    $active++;
   }
  }
  return ['contract'=>'mad4b.supplier-document-key-registry-status.v1','provider_registered'=>true,
   'tenant'=>self::tenant(),'active_keys'=>$active,'revoked_keys'=>$revoked,'expired_keys'=>$expired,'signing_private_keys_stored'=>false,
   'production_supplier_keys_configured'=>$active>0];
 }
 public static function registerRoutes():void {
  register_rest_route('mad4b/v1','/supplier-document-key-challenge',['methods'=>'POST',
   'permission_callback'=>[self::class,'authorized'],'callback'=>static function($request){
    $result=self::issueChallenge((array)$request->get_json_params(),(int)get_current_user_id());
    return is_wp_error($result)?$result:new WP_REST_Response($result,201);
   }]);
  register_rest_route('mad4b/v1','/supplier-document-keys',['methods'=>'POST',
   'permission_callback'=>[self::class,'authorized'],'callback'=>static function($request){$data=(array)$request->get_json_params();
    $result=self::completeEnrollment((string)($data['nonce']??''),(string)($data['signature_b64']??''),(string)($data['issuer_review_confirmation']??''),(int)get_current_user_id());
    return is_wp_error($result)?$result:new WP_REST_Response($result,201);
   }]);
  register_rest_route('mad4b/v1','/supplier-document-keys/revoke',['methods'=>'POST',
   'permission_callback'=>[self::class,'authorized'],'callback'=>static function($request){$data=(array)$request->get_json_params();
    $result=self::revoke((string)($data['supplier_ref']??''),(string)($data['key_id']??''),(string)($data['reason']??''),(int)get_current_user_id());
    return is_wp_error($result)?$result:new WP_REST_Response($result,200);
   }]);
 }
 public static function authorized():bool {return self::canManage();}
 public static function boot():void {
  add_action('rest_api_init',[self::class,'registerRoutes']);
  add_filter('mad4b/cost-source-evidence/resolve-document-signing-key',[self::class,'resolve'],100,8);
 }
}
MAD4B_Supplier_Document_Trust_Registry_V1::boot();
