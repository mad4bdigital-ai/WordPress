<?php
/** Tenant-isolated private binary vault for supplier evidence. No public Media Library URLs. */
defined('ABSPATH') || exit;
final class MAD4B_Private_Supplier_Evidence_Vault_V1 {
 const CONTRACT='mad4b.private-supplier-evidence-vault.v1';
 const MAX_BYTES=20971520;
 const ALLOWED_MIME=['application/pdf','image/jpeg','image/png'];
 private static function tenant():?string {
  if(class_exists('MAD4B_SCP_Site_Profile',false)){try{$status=MAD4B_SCP_Site_Profile::status();$uuid=$status['site_uuid']??null;if(is_string($uuid)&&function_exists('wp_is_uuid')&&wp_is_uuid($uuid))return strtolower($uuid);}catch(Throwable $e){}}
  $tenant=function_exists('home_url')?home_url('/'):'';
  return is_string($tenant)&&$tenant!==''?$tenant:null;
 }
 private static function root(bool $create=true) {
  if(!defined('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_ROOT'))return false;
  $configured=constant('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_ROOT');
  if(!is_string($configured)||$configured===''||$configured[0]!=='/'||is_link($configured)||in_array(basename($configured),['.','..',''],true))return false;
  $web=realpath(ABSPATH);$document=!empty($_SERVER['DOCUMENT_ROOT'])?realpath($_SERVER['DOCUMENT_ROOT']):false;
  $parent=realpath(dirname($configured));
  if(!$parent||!is_dir($parent))return false;
  $base=$parent.DIRECTORY_SEPARATOR.basename($configured);
  if(file_exists($base)&&is_link($base))return false;
  if(!is_dir($base)&&(!$create||!is_writable($parent)||!@mkdir($base,0700)))return false;
  @chmod($base,0700);$realBase=realpath($base);
  if(!$realBase||!is_dir($realBase)||(fileperms($realBase)&0077)!==0||($create&&!is_writable($realBase)))return false;
  foreach([$web,$document] as $webroot)if($webroot&&($realBase===$webroot||str_starts_with($realBase,rtrim($webroot,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)))return false;
  $tenant=self::tenant();if($tenant===null)return false;
  $site=$realBase.DIRECTORY_SEPARATOR.hash('sha256',$tenant);
  if(is_link($site))return false;
  if(!is_dir($site)&&(!$create||!is_writable($realBase)||!@mkdir($site,0700)))return false;
  @chmod($site,0700);$realSite=realpath($site);
  if(!$realSite||!is_dir($realSite)||(fileperms($realSite)&0077)!==0||!str_starts_with($realSite,$realBase.DIRECTORY_SEPARATOR)||($create&&!is_writable($realSite)))return false;
  return $realSite;
 }
 private static function canonical(array $data):string {
  ksort($data,SORT_STRING);return wp_json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
 }
 private static function keyring():array {
  $keys=[];
  if(defined('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_KEYS')){
   $configured=constant('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_KEYS');
   if(is_array($configured))foreach($configured as $id=>$secret)
    if(is_string($id)&&preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$id)&&is_string($secret)&&strlen($secret)>=64)$keys[$id]=$secret;
  }
  if(defined('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_KEY')){
   $legacy=constant('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_KEY');
   if(is_string($legacy)&&strlen($legacy)>=64)$keys['legacy']=$legacy;
  }
  return $keys;
 }
 private static function activeKeyId():?string {
  $keys=self::keyring();
  $id=defined('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_ACTIVE_KEY_ID')?constant('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_ACTIVE_KEY_ID'):'legacy';
  return is_string($id)&&isset($keys[$id])?$id:null;
 }
 private static function mac(array $manifest,?string $keyId=null):?string {
  $keys=self::keyring();$id=$keyId??self::activeKeyId();
  return $id!==null&&isset($keys[$id])?hash_hmac('sha256',self::canonical($manifest),$keys[$id]):null;
 }
 private static function validDate($date):bool {
  if(!is_string($date)||!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D',$date))return false;
  $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('UTC'));
  return $d&&$d->format('Y-m-d')===$date;
 }
 public static function storeBytes(string $bytes,string $mime,string $supplierRef,string $validFrom,string $validTo,int $ownerId=0):array|WP_Error {
  if(!current_user_can('commerce_manage_pricing'))return new WP_Error('supplier_evidence_upload_forbidden');
  if($bytes===''||strlen($bytes)>self::MAX_BYTES||!in_array($mime,self::ALLOWED_MIME,true))return new WP_Error('supplier_evidence_binary_invalid');
  if($ownerId<1||!current_user_can('edit_post',$ownerId)||strlen(trim($supplierRef))<1||strlen($supplierRef)>160||!self::validDate($validFrom)||!self::validDate($validTo)||$validFrom>$validTo)return new WP_Error('supplier_evidence_identity_or_validity_invalid');
  $finfo=function_exists('finfo_open')?finfo_open(FILEINFO_MIME_TYPE):false;
  if(!$finfo)return new WP_Error('supplier_evidence_mime_inspector_unavailable');
  $actualMime=finfo_buffer($finfo,$bytes);
  finfo_close($finfo);
  if($actualMime!==$mime)return new WP_Error('supplier_evidence_mime_mismatch');
  $root=self::root();if(!$root)return new WP_Error('supplier_evidence_private_storage_unavailable');
  $ref=bin2hex(random_bytes(16));$sha=hash('sha256',$bytes);
  $manifest=['contract'=>self::CONTRACT,'tenant'=>self::tenant(),'evidence_ref'=>$ref,'supplier_ref'=>trim($supplierRef),
   'valid_from'=>$validFrom,'valid_to'=>$validTo,'mime'=>$mime,'size'=>strlen($bytes),'sha256'=>$sha,
   'owner_id'=>$ownerId,'created_by'=>(int)get_current_user_id(),'created_epoch'=>time()];
  $mac=self::mac($manifest);if(!$mac)return new WP_Error('supplier_evidence_manifest_key_unavailable');
  $binary=$root.DIRECTORY_SEPARATOR.$ref.'.bin';$json=$root.DIRECTORY_SEPARATOR.$ref.'.json';
  $fp=@fopen($binary,'x+b');if(!$fp)return new WP_Error('supplier_evidence_reference_collision');
  @chmod($binary,0600);$ok=fwrite($fp,$bytes)===strlen($bytes)&&fflush($fp);fclose($fp);
  if(!$ok){@unlink($binary);return new WP_Error('supplier_evidence_binary_write_failed');}
  $keyId=self::activeKeyId();if($keyId===null){@unlink($binary);return new WP_Error('supplier_evidence_manifest_key_unavailable');}
  $record=['manifest'=>$manifest,'mac'=>$mac];if($keyId!=='legacy')$record['key_id']=$keyId;$saved=file_put_contents($json,self::canonical($record),LOCK_EX);
  @chmod($json,0600);if($saved===false){@unlink($binary);@unlink($json);return new WP_Error('supplier_evidence_manifest_write_failed');}
  $read=self::read($ref,$sha);
  if(is_wp_error($read)){@unlink($binary);@unlink($json);return $read;}
  return ['contract'=>self::CONTRACT,'evidence_ref'=>$ref,'sha256'=>$sha,'mime'=>$mime,'size'=>strlen($bytes),
   'tenant_bound'=>true,'private_storage_verified'=>true,'supplier_ref'=>trim($supplierRef),
   'valid_from'=>$validFrom,'valid_to'=>$validTo,'saved'=>true];
 }
 public static function read(string $ref,string $expectedSha=''):array|WP_Error {
  if(!preg_match('/^[a-f0-9]{32}$/D',$ref))return new WP_Error('supplier_evidence_reference_invalid');
  $root=self::root();if(!$root)return new WP_Error('supplier_evidence_private_storage_unavailable');
  $json=$root.DIRECTORY_SEPARATOR.$ref.'.json';$binary=$root.DIRECTORY_SEPARATOR.$ref.'.bin';
  if(is_link($json)||is_link($binary)||!is_file($json)||!is_file($binary))return new WP_Error('supplier_evidence_private_record_missing');
  if((fileperms($json)&0077)!==0||(fileperms($binary)&0077)!==0)return new WP_Error('supplier_evidence_file_permissions_invalid');
  $raw=file_get_contents($json);$record=is_string($raw)?json_decode($raw,true):null;
  $recordKeys=is_array($record)?array_keys($record):[];sort($recordKeys,SORT_STRING);
  if(!is_array($record)||!in_array($recordKeys,[['mac','manifest'],['key_id','mac','manifest']],true)||!is_array($record['manifest']??null)||!is_string($record['mac']??null))return new WP_Error('supplier_evidence_manifest_invalid');
  $m=$record['manifest'];$expected=['contract','tenant','evidence_ref','supplier_ref','valid_from','valid_to','mime','size','sha256','owner_id','created_by','created_epoch'];$keys=array_keys($m);sort($keys);sort($expected);
  if($keys!==$expected||($m['contract']??null)!==self::CONTRACT||($m['tenant']??null)!==self::tenant()||($m['evidence_ref']??null)!==$ref)return new WP_Error('supplier_evidence_tenant_or_manifest_mismatch');
  $keyId=$record['key_id']??'legacy';if(!is_string($keyId)||!preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$keyId))return new WP_Error('supplier_evidence_manifest_key_invalid');
  $mac=self::mac($m,$keyId);if(!$mac||!hash_equals($mac,$record['mac']))return new WP_Error('supplier_evidence_manifest_signature_invalid');
  if(!in_array($m['mime']??null,self::ALLOWED_MIME,true)||!is_int($m['size']??null)||$m['size']<1||$m['size']>self::MAX_BYTES||!preg_match('/^[a-f0-9]{64}$/D',(string)($m['sha256']??''))||($expectedSha!==''&&!hash_equals($m['sha256'],$expectedSha)))return new WP_Error('supplier_evidence_manifest_fields_invalid');
  if(!self::validDate($m['valid_from']??null)||!self::validDate($m['valid_to']??null)||$m['valid_from']>$m['valid_to'])return new WP_Error('supplier_evidence_validity_invalid');
  $real=realpath($binary);if(!$real||!is_file($real)||!str_starts_with($real,$root.DIRECTORY_SEPARATOR))return new WP_Error('supplier_evidence_binary_path_invalid');
  $size=filesize($real);$sha=hash_file('sha256',$real);
  if($size!==$m['size']||!is_string($sha)||!hash_equals($m['sha256'],$sha))return new WP_Error('supplier_evidence_binary_digest_mismatch');
  return ['manifest'=>$m,'path'=>$real,'private_storage_verified'=>true,'binary_sha256'=>$sha];
 }
 public static function verifyPrivateStorage($trusted,string $ref,array $identity,array $evidence):bool {
  if($trusted!==false)return false;
  $saved=self::read((string)($evidence['evidence_ref']??''),(string)($evidence['document_sha256']??''));
  if(is_wp_error($saved))return false;
  $m=$saved['manifest'];
  return ($m['supplier_ref']??null)===($evidence['supplier_ref']??null)
   &&($m['valid_from']??null)===($evidence['valid_from']??null)
   &&($m['valid_to']??null)===($evidence['valid_to']??null)
   &&($m['tenant']??null)===self::tenant()
   &&(int)($m['owner_id']??0)===(int)($evidence['owner_id']??-1);
 }
 public static function status():array {
  $root=self::root(false);$key=self::mac(['contract'=>self::CONTRACT.'.status-probe.v1']);$ready=$root!==false&&$key!==null;
  return ['contract'=>self::CONTRACT.'.status.v1','configured'=>defined('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_ROOT')&&defined('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_KEY'),
   'ready'=>$ready,'private_outside_webroot'=>$root!==false,'durable_root_required'=>true,
   'blocker'=>$ready?null:($root===false?'private_durable_root_not_configured_or_unsafe':'dedicated_hmac_key_not_configured_or_unsafe'),'public_media_fallback'=>false];
 }
 public static function delete(string $ref):bool {
  if(!current_user_can('commerce_manage_pricing')||!preg_match('/^[a-f0-9]{32}$/D',$ref))return false;
  $root=self::root(false);if(!$root)return false;$json=$root.DIRECTORY_SEPARATOR.$ref.'.json';$binary=$root.DIRECTORY_SEPARATOR.$ref.'.bin';
  if(is_link($json)||is_link($binary))return false;
  $record=self::read($ref);if(is_wp_error($record))return false;
  $a=@unlink($json);$b=@unlink($binary);return $a&&$b&&!file_exists($json)&&!file_exists($binary);
 }
 public static function restUpload($request) {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('upload_files'))return new WP_Error('supplier_evidence_upload_forbidden','Forbidden',['status'=>403]);
  $files=$request->get_file_params();$file=$files['file']??null;
  if(!is_array($file)||!isset($file['tmp_name'],$file['size'],$file['error'])||$file['error']!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']))return new WP_Error('supplier_evidence_upload_invalid','Invalid upload',['status'=>400]);
  $actualSize=filesize($file['tmp_name']);if(!is_int($actualSize)||$actualSize<1||$actualSize>self::MAX_BYTES||$actualSize!==(int)$file['size'])return new WP_Error('supplier_evidence_upload_size_invalid','Invalid size',['status'=>413]);
  $bytes=file_get_contents($file['tmp_name']);if(!is_string($bytes))return new WP_Error('supplier_evidence_upload_unreadable','Unreadable upload',['status'=>400]);
  $mime=function_exists('mime_content_type')?mime_content_type($file['tmp_name']):'';
  $supplier=(string)$request->get_param('supplier_ref');$from=(string)$request->get_param('valid_from');$to=(string)$request->get_param('valid_to');$owner=absint($request->get_param('owner_id'));
  $out=self::storeBytes($bytes,(string)$mime,$supplier,$from,$to,$owner);if(is_wp_error($out))return $out;
  return new WP_REST_Response($out,201);
 }
 public static function registerRoute():void {
  register_rest_route('mad4b/v1','/supplier-evidence',[ 'methods'=>'POST','permission_callback'=>static fn()=>current_user_can('commerce_manage_pricing')&&current_user_can('upload_files'),'callback'=>[self::class,'restUpload'] ]);
 }
 public static function boot():void {add_action('rest_api_init',[self::class,'registerRoute']);add_filter('mad4b/cost-source-evidence/verify-private-storage',[self::class,'verifyPrivateStorage'],100,4);}
}
MAD4B_Private_Supplier_Evidence_Vault_V1::boot();
