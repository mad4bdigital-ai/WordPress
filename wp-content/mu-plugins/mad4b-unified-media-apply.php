<?php
/**
 * Plugin Name: MAD4B Universal Media Apply Router
 * Description: Signed, typed media routing for public posts, taxonomies and registered JetEngine media adapters.
 * Version: 1.1.1
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Licensed_Media_Source_V1', false)) {
final class MAD4B_Licensed_Media_Source_V1 {
 const CONTRACT='mad4b.licensed-tour-source.v1';
 const STAGING='/tmp/mad4b-licensed-media-queue/';
 const REVIEW_PREFIX='mad4b_universal_media_source_review_';
 private static function err(string $s):WP_Error {return new WP_Error('mad4b_licensed_source_'.$s,$s);}
 private static function json(array $a):string {return (string)wp_json_encode($a,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
 private static function original_asset(array $payload):array {
  return $payload['asset']??$payload;
 }
 public static function preflight(array $asset,array $target):array|WP_Error {
  $required=['contract','site_uuid','sha256','local_filename','source_url',
    'license_url','license_label','author','subject','expected_gallery_sha256',
    'intended_use'];
  $keys=array_keys($asset);sort($keys);sort($required);
  if($keys!==$required||($asset['contract']??'')!==self::CONTRACT)
   return self::err('manifest_schema_invalid');
  if(($target['kind']??'')!=='post'||($target['type']??'')!=='tours-and-activities'
   ||!is_int($target['id']??null)||$target['id']<1||get_post_type($target['id'])!=='tours-and-activities'
   ||get_post_status($target['id'])!=='publish')return self::err('tour_target_not_published');
  $site=class_exists('MAD4B_SCP_Site_Profile',false)?MAD4B_SCP_Site_Profile::status():[];
  if(!is_array($site)||empty($site['configured'])||empty($site['authority_ready'])
    ||empty($site['same_origin_clone_protection'])||!empty($site['mutation_pending_audit'])
    ||!is_string($site['site_uuid']??null)||$site['site_uuid']===''
    ||!is_string($asset['site_uuid'])||!hash_equals($site['site_uuid'],$asset['site_uuid'])
    ||empty($site['origin_match'])||empty($site['environment_match'])
    ||empty($site['deployment_binding_match']))return self::err('site_identity_not_bound');
  $sha=$asset['sha256'];$file=$asset['local_filename'];
  if(!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha)
    ||!is_string($file)||!hash_equals($sha.'.jpg',$file))
   return self::err('immutable_original_filename_invalid');
  $root=realpath(self::STAGING);$path=$root?realpath($root.'/'.$file):false;
  if(!$root||!$path||!str_starts_with($path,$root.DIRECTORY_SEPARATOR)
    ||!is_file($path)||!is_readable($path)||filesize($path)<20000||filesize($path)>10000000)
   return self::err('staging_source_missing_or_invalid');
  if(!hash_equals($sha,(string)hash_file('sha256',$path)))return self::err('source_original_digest_drift');
  $info=@getimagesize($path);
  if(!is_array($info)||($info[2]??null)!==IMAGETYPE_JPEG||$info[0]<1200||$info[1]<700)
   return self::err('genuine_photo_dimensions_invalid');
  foreach(['source_url','license_url'] as $k){$u=wp_parse_url((string)$asset[$k]);
   if(!is_array($u)||($u['scheme']??'')!=='https'||!empty($u['user'])||!empty($u['pass']))
    return self::err('https_provenance_required');
  }
  if(wp_parse_url((string)$asset['source_url'],PHP_URL_HOST)!=='commons.wikimedia.org'
    ||!preg_match('~^https://commons\.wikimedia\.org/wiki/File:[^?#]{4,220}$~D',(string)$asset['source_url'])
    ||wp_parse_url((string)$asset['license_url'],PHP_URL_HOST)!=='creativecommons.org')
   return self::err('licensed_source_publisher_invalid');
  // Wikimedia may return license URLs with or without a trailing slash.
  // Both spellings represent the same canonical CC BY legal code.
  $licenseUrl=rtrim((string)$asset['license_url'],'/').'/';
  if(!preg_match('~^https://creativecommons\.org/licenses/by/(3\.0|4\.0)/$~D',$licenseUrl))
   return self::err('license_scheme_not_reviewed');
  $license='CC BY '.(str_contains($licenseUrl,'/3.0/')?'3.0':'4.0');
  if(($asset['license_label']??'')!==$license
    ||!is_string($asset['author'])||mb_strlen(trim($asset['author']))<5
    ||mb_strlen($asset['author'])>160
    ||!is_string($asset['subject'])||mb_strlen(trim($asset['subject']))<10
    ||mb_strlen($asset['subject'])>180
    ||($asset['intended_use']??'')!=='illustrative_nile_cruise_vessel_not_guaranteed')
   return self::err('source_editorial_and_license_metadata_invalid');
  $trid=apply_filters('wpml_element_trid',null,(int)$target['id'],'post_tours-and-activities');
  $family=$trid?apply_filters('wpml_get_element_translations',[],$trid,'post_tours-and-activities'):[];
  if(!isset($family['en'],$family['es'])||(int)$family['en']->element_id!==(int)$target['id']
    ||(int)$family['es']->element_id<1||(int)$family['es']->element_id===$target['id']
    ||get_post_type((int)$family['es']->element_id)!=='tours-and-activities'
    ||get_post_status((int)$family['es']->element_id)!=='publish')return self::err('wpml_en_es_family_not_verified');
  $gallery=(string)get_post_meta((int)$target['id'],'gallery',true);
  if(!is_string($asset['expected_gallery_sha256'])
    ||!hash_equals(hash('sha256',$gallery),$asset['expected_gallery_sha256']))
   return self::err('published_gallery_changed_since_review');
  return ['contract'=>self::CONTRACT,'status'=>'source_preflight_verified',
   'source_sha256'=>$sha,'original_file'=>$path,'source_page'=>$asset['source_url'],
   'license_label'=>$license,'original_dimensions'=>[$info[0],$info[1]],
   'source_tour_id'=>(int)$target['id'],'spanish_tour_id'=>(int)$family['es']->element_id,
   'observation_only'=>true,'execution_authorized'=>false,'signed_request_required'=>true,
   'rights_review_approval'=>false,'image_imported'=>false,'tour_hero_changed'=>false];
 }
 private static function approved_actor():array|WP_Error {
  if(!class_exists('MAD4B_Universal_Media_Apply_V1',false))return self::err('original_router_not_loaded');
  $actor=MAD4B_Universal_Media_Apply_V1::signed_media_source_reviewer();
  if(is_wp_error($actor))return $actor;
  return $actor;
 }
 private static function key(array $asset,array $target):string {
  return self::REVIEW_PREFIX.hash('sha256',self::json(['asset'=>$asset,'target'=>$target]));
 }
 private static function wpml_copy(int $id):int|WP_Error {
  // WPML's *already initialized* source duplication object, not a second
  // custom translation handler or manual icl_translations table mutation.
  $hook=$GLOBALS['wp_filter']['add_attachment']??null;
  foreach((array)($hook->callbacks??[]) as $entries){
   foreach($entries as $item){$fn=$item['function']??null;
    if(!is_array($fn)||!is_object($fn[0])||!($fn[0] instanceof WPML_Media_Attachments_Duplication))continue;
    if(!method_exists($fn[0],'create_duplicate_attachment'))continue;
    $result=$fn[0]->create_duplicate_attachment($id,0,'es');
    return is_int($result)&&$result>0?$result:self::err('wpml_original_duplication_failed');
   }
  }
  return self::err('wpml_original_media_provider_unavailable');
 }
 public static function run(array $payload,array $target,string $action):array|WP_Error {
  if(!in_array($action,['preflight','review','apply'],true))return self::err('unsupported_action');
  if($action==='review'){
   $keys=array_keys($payload);sort($keys);$expect=['asset','review'];sort($expect);
   if($keys!==$expect||!is_array($payload['asset'])||!is_array($payload['review']))
    return self::err('review_schema_invalid');
  }
  $asset=$action==='review'?$payload['asset']:$payload;
  $check=self::preflight($asset,$target);
  if(is_wp_error($check))return $check;
  if($action==='preflight')return $check;
  $actor=self::approved_actor();if(is_wp_error($actor))return $actor;
  $key=self::key($asset,$target);
  if($action==='review'){
   $review=$payload['review'];$expect=['decision','reviewed_sha256','visual_match_verified',
     'rights_verified','visual_description','rights_evidence'];$keys=array_keys($review);
   sort($keys);sort($expect);
   if($keys!==$expect||($review['decision']??'')!=='approve'
     ||($review['visual_match_verified']??false)!==true||($review['rights_verified']??false)!==true
     ||!hash_equals((string)$asset['sha256'],(string)$review['reviewed_sha256'])
     ||!is_string($review['visual_description'])||mb_strlen(trim($review['visual_description']))<70
     ||!is_string($review['rights_evidence'])||mb_strlen(trim($review['rights_evidence']))<90
     ||!str_contains($review['rights_evidence'],$asset['source_url'])
     ||!str_contains($review['rights_evidence'],$asset['license_url'])
     ||!str_contains($review['rights_evidence'],$asset['author']))
    return self::err('signed_photo_and_rights_review_incomplete');
   $old=get_option($key,null);
   if(is_array($old))return self::err('review_already_exists_reconcile');
   $receipt=['contract'=>self::CONTRACT,'status'=>'approved',
    'site_uuid'=>$actor['site_uuid'],'agent_public_id'=>$actor['agent_public_id'],
    'asset_sha256'=>$asset['sha256'],'scope_sha256'=>substr($key,strlen(self::REVIEW_PREFIX)),
    'review_sha256'=>hash('sha256',self::json($review)),
    'approved_utc'=>gmdate('c'),'expires_at'=>time()+86400];
   $rec=MAD4B_SCP_Audit::record('mad4b/signed-licensed-source-photo-review',[
    'site_uuid'=>$actor['site_uuid'],'agent_public_id'=>$actor['agent_public_id'],
    'post_id'=>$target['id'],'image_sha256'=>$asset['sha256'],
    'review_sha256'=>$receipt['review_sha256']]);
   if(is_wp_error($rec))return $rec;
   if(!add_option($key,$receipt,'','no'))return self::err('review_ledger_insert_failed');
   return ['status'=>'original_media_review_approved','rights_verified'=>true,
    'write_executed'=>false,'review_sha256'=>$receipt['review_sha256']];
  }
  $receipt=get_option($key,[]);
  if(!is_array($receipt)||($receipt['status']??'')!=='approved'
    ||(int)($receipt['expires_at']??0)<=time()
    ||!hash_equals((string)$actor['site_uuid'],(string)($receipt['site_uuid']??''))
    ||!hash_equals((string)$actor['agent_public_id'],(string)($receipt['agent_public_id']??''))
    ||($receipt['contract']??'')!==self::CONTRACT
    ||!hash_equals(substr($key,strlen(self::REVIEW_PREFIX)),(string)($receipt['scope_sha256']??''))
    ||!hash_equals((string)$asset['sha256'],(string)($receipt['asset_sha256']??'')))
   return self::err('fresh_signed_source_review_required');
  if(!class_exists('MAD4B_Media_Attribution_Registry_V1',false)
    ||!class_exists('MAD4B_SCP_Distributed_Lock',false))return self::err('original_credit_and_lock_provider_missing');
  $lock=MAD4B_SCP_Distributed_Lock::catalog_name('licensed-source-import:'.$asset['sha256']);
  $got=MAD4B_SCP_Distributed_Lock::acquire($lock);
  if(is_wp_error($got))return $got;
  $created=0;$created_es=0;$raw_path='';$credit_key='licensed_'.substr($asset['sha256'],0,16);
  $oldcredit=null;$credit_changed=false;$result=null;
  try {
   if(get_option($key,[])!==$receipt||(int)($receipt['expires_at']??0)<=time())throw new RuntimeException('approval_used_or_changed');
   $oldcredit=MAD4B_Media_Attribution_Registry_V1::credit_record($credit_key);
   if($oldcredit && ((string)$oldcredit['source_sha256']!==$asset['sha256']
     ||(string)$oldcredit['author']!==$asset['author']))throw new RuntimeException('existing_rights_credit_conflict');
   $duplicates=get_posts(['post_type'=>'attachment','post_status'=>'inherit',
    'posts_per_page'=>5,'fields'=>'ids','suppress_filters'=>true,
    'meta_query'=>[['key'=>'_mad4b_verified_source_sha256','value'=>$asset['sha256']]]]);
   $id=0;
   foreach($duplicates as $dup){$f=get_attached_file((int)$dup);
    if(is_file((string)$f)&&hash_equals($asset['sha256'],(string)hash_file('sha256',$f))){$id=(int)$dup;break;}}
   if(!$id){
    $bytes=file_get_contents($check['original_file']);
    if(!is_string($bytes)||!hash_equals($asset['sha256'],hash('sha256',$bytes)))
     throw new RuntimeException('source_file_changed_under_review');
    $stored=wp_upload_bits(sanitize_file_name($asset['subject']).'-'.substr($asset['sha256'],0,16).'.jpg',null,$bytes);
    if(!empty($stored['error'])||!is_file((string)($stored['file']??'')))
     throw new RuntimeException('native_media_upload_failed');
    $raw_path=$stored['file'];
    $id=wp_insert_attachment(['post_title'=>sanitize_text_field($asset['subject']),
       'post_status'=>'inherit','post_mime_type'=>'image/jpeg',
       'post_excerpt'=>'Photo: '.sanitize_text_field($asset['author']).' · '.sanitize_text_field($asset['license_label'])
           .' · '.esc_url_raw($asset['source_url']),
       'post_content'=>'Source: '.esc_url_raw($asset['source_url']).' · License: '.esc_url_raw($asset['license_url'])],
        $raw_path,0,true);
    if(is_wp_error($id)||!is_int($id)||$id<1)throw new RuntimeException('native_attachment_insert_failed');
    $created=$id;
    require_once ABSPATH.'wp-admin/includes/image.php';
    wp_update_attachment_metadata($id,wp_generate_attachment_metadata($id,$raw_path));
    update_post_meta($id,'_wp_attachment_image_alt','Nile cruise passenger ships near Luxor, illustrative vessels');
    update_post_meta($id,'_mad4b_verified_source_sha256',$asset['sha256']);
    update_post_meta($id,'_mad4b_license_source_url',$asset['source_url']);
    update_post_meta($id,'_mad4b_license',$asset['license_label']);
    update_post_meta($id,'_mad4b_creator',$asset['author']);
    $source_language=apply_filters('wpml_element_language_details',null,['element_id'=>$id,'element_type'=>'post_attachment']);
    if(!is_object($source_language)||($source_language->language_code??'')!=='en'){
     do_action('wpml_set_element_language_details',['element_id'=>$id,'element_type'=>'post_attachment','language_code'=>'en']);
    }
    $spanish=self::wpml_copy($id);
    if(is_wp_error($spanish))throw new RuntimeException($spanish->get_error_code());
    $created_es=$spanish;
   }
   if(!is_file((string)get_attached_file($id))
     ||!hash_equals($asset['sha256'],(string)hash_file('sha256',get_attached_file($id))))
    throw new RuntimeException('source_photo_post_upload_digest_drift');
   $translations=MAD4B_WPML_Attachment_Family_Readback_V1::translations($id);
   if(empty($translations['en'])||empty($translations['es']))throw new RuntimeException('wpml_photo_translation_incomplete');
   foreach(['en','es'] as $language){$lid=(int)$translations[$language]->element_id;$file=get_attached_file($lid);
    if(!is_file((string)$file)||!hash_equals($asset['sha256'],(string)hash_file('sha256',$file)))
     throw new RuntimeException('wpml_photo_binary_mismatch');}
   $credit_changed=true;
   if(!MAD4B_Media_Attribution_Registry_V1::upsert_credit($credit_key,[
     'subject'=>$asset['subject'],'author'=>$asset['author'],'source_url'=>$asset['source_url'],
     'license_url'=>$asset['license_url'],'license_label'=>$asset['license_label'],
     'source_sha256'=>$asset['sha256'],'attachment_id'=>$id]))throw new RuntimeException('original_rights_credit_persist_failed');
   $record=MAD4B_Media_Attribution_Registry_V1::credit_record($credit_key);
   if(!is_array($record)||($record['cct_status']??'')!=='publish'
     ||(string)$record['source_sha256']!==$asset['sha256'])
    throw new RuntimeException('original_rights_credit_readback_failed');
   $audit=MAD4B_SCP_Audit::record('mad4b/signed-source-image-library-import',[
      'site_uuid'=>$actor['site_uuid'],'post_id'=>$target['id'],
      'attachment_id'=>$id,'source_sha256'=>$asset['sha256'],
      'license_label'=>$asset['license_label'],'credit_key'=>$credit_key]);
   if(is_wp_error($audit))throw new RuntimeException('native_image_import_audit_failed');
   $receipt['status']='applied';$receipt['attachment_id']=$id;
   $receipt['credit_key']=$credit_key;$receipt['receipt_sha256']=hash('sha256',self::json($receipt));
   if(!update_option($key,$receipt,false))throw new RuntimeException('review_receipt_not_consumed');
   $result=['contract'=>self::CONTRACT,'status'=>'verified_license_library_import',
      'source_sha256'=>$asset['sha256'],'attachment_id'=>$id,
      'wpml_en_id'=>(int)$translations['en']->element_id,
      'wpml_es_id'=>(int)$translations['es']->element_id,
      'credit_key'=>$credit_key,'original_host_approval_consumed'=>true,
      'tour_hero_changed'=>false,'tour_gallery_changed'=>false,
      'rollback_supported'=>true,'write_executed'=>true];
  } catch(Throwable $e) {
   $restore_ok=!$credit_changed || MAD4B_Media_Attribution_Registry_V1::restore_credit($credit_key,$oldcredit);
   if($created_es)wp_delete_attachment($created_es,true);
   if($created)wp_delete_attachment($created,true);
   elseif($raw_path && is_file($raw_path))@unlink($raw_path);
   $result=self::err($restore_ok?'import_failed_rolled_back':'import_failed_credit_reconcile_required');
  } finally {MAD4B_SCP_Distributed_Lock::release($lock);}
  return $result;
 }
}
}

if(!class_exists('MAD4B_Universal_Media_Apply_V1',false)) {
final class MAD4B_Universal_Media_Apply_V1 {
 const CONTRACT='mad4b.media.apply.v1';
 public static function adapters():array {
  // Observe the optional signed provider once per catalog generation.
  $bound=self::signed_transport_binding_observed();
  $builtins=[
   'tour_association'=>['target_kind'=>'post','types'=>['tours-and-activities'],'storage'=>'_mad4b_tour_media_association_v1','signed_write'=>true],
   'term_featured_image'=>['target_kind'=>'term','types'=>'registered_public','storage'=>'featured_image','signed_write'=>true],
   'post_featured_image'=>['target_kind'=>'post','types'=>'registered_public','storage'=>'_thumbnail_id','signed_write'=>true],
   'post_registered_image'=>['target_kind'=>'post','types'=>'registered_public','storage'=>'registered_meta','signed_write'=>true],
   'term_registered_image'=>['target_kind'=>'term','types'=>'registered_public','storage'=>'registered_meta','signed_write'=>true],
  ];
  // Source import is a capability of the existing signed media router,
  // not a public upload endpoint or standalone executor.
  if(class_exists('MAD4B_Licensed_Media_Source_V1',false)){
   $sourceSite=class_exists('MAD4B_SCP_Site_Profile',false)
     ?MAD4B_SCP_Site_Profile::status():[];
   $sourcePolicy=class_exists('MAD4B_SCP_Context_Authority',false)
     ?MAD4B_SCP_Context_Authority::ai_review_policy_status():[];
   $sourceWriteAllowed=!empty($sourceSite['write_enabled'])
     &&!empty($sourceSite['authority_ready'])
     &&!empty($sourceSite['origin_match'])
     &&!empty($sourceSite['environment_match'])
     &&!empty($sourceSite['deployment_binding_match'])
     &&!empty($sourcePolicy['ready'])
     &&($sourcePolicy['mode']??'')==='ai_only'
     &&$bound;
   $sourceDependencies=is_callable(['MAD4B_Media_Attribution_Registry_V1','credit_record'])
     &&is_callable(['MAD4B_Media_Attribution_Registry_V1','upsert_credit'])
     &&is_callable(['MAD4B_Media_Attribution_Registry_V1','restore_credit'])
     &&is_callable(['MAD4B_SCP_Distributed_Lock','catalog_name'])
     &&is_callable(['MAD4B_SCP_Distributed_Lock','acquire'])
     &&is_callable(['MAD4B_SCP_Distributed_Lock','release']);
   $builtins['licensed_tour_source_image']=[
    'target_kind'=>'post','types'=>['tours-and-activities'],
    'storage'=>'media_library_and_native_credits',
    'signed_write'=>$sourceWriteAllowed,
    'effective_policy_admission'=>$sourceWriteAllowed?'eligible':'policy_gate_pending'];
  }
  // Composite operations are enrolled only if the active Provider exists.
  // An advertised adapter with no runtime executor is a false capability.
  // Installations grow dynamically without site/environment allowlists.
  if(class_exists('MAD4B_Composite_Media_Adapter_V1',false)){
   $builtins['post_registered_composite']=[
     'target_kind'=>'post','types'=>'registered_public',
     'storage'=>'registered_composite','signed_write'=>true];
   $builtins['term_registered_composite']=[
     'target_kind'=>'term','types'=>'registered_public',
     'storage'=>'registered_composite','signed_write'=>true];
  }
  $all=apply_filters('mad4b/media/apply/adapters',$builtins);
  if(!is_array($all))$all=$builtins;
  // Registry declarations describe capability, not an active signed request.
  // Only the existing dispatcher branches can report a transport candidate.
  $owners=[
   'tour_association'=>['MAD4B_Tour_Media_Association_V1','execute'],
   'term_featured_image'=>['MAD4B_Licensed_Term_Media_Apply_V1','validate'],
   'post_featured_image'=>[__CLASS__,'reviewed_local'],
   'post_registered_image'=>[__CLASS__,'reviewed_local'],
   'term_registered_image'=>[__CLASS__,'reviewed_local'],
   'post_registered_composite'=>['MAD4B_Composite_Media_Adapter_V1','run'],
   'term_registered_composite'=>['MAD4B_Composite_Media_Adapter_V1','run'],
  ];
  if(isset($builtins['licensed_tour_source_image']))$owners['licensed_tour_source_image']=['MAD4B_Licensed_Media_Source_V1','run'];
  foreach($all as $name=>&$row){
   if(!is_array($row))continue;
   $owner=$owners[$name]??null;
   $declared=isset($builtins[$name])&&($builtins[$name]['signed_write']??false)===true&&($row['signed_write']??false)===true;
   $present=is_array($owner)&&class_exists($owner[0],false)&&is_callable($owner);
   if($name==='licensed_tour_source_image')$present=$present&&!empty($sourceDependencies);
   $row['signed_write_declared']=$declared;
   $row['signed_transport_ready']=$declared&&$present&&$bound;
   $row['signed_write']=$row['signed_transport_ready'];
   $row['signed_transport_state']=!$present?'provider_unavailable':(!$declared?'policy_or_declaration_pending':(!$bound?'signed_transport_binding_pending':'binding_observed_request_proof_required'));
   $row['execution_authorized']=false;
  }
  unset($row);
  return $all;
 }
 private static function err(string $code):WP_Error {return new WP_Error($code,$code);}
 public static function check(array $input):array|WP_Error {
  $expected=['contract','target','adapter','action','payload'];$keys=array_keys($input);sort($expected);sort($keys);
  if($keys!==$expected || ($input['contract']??null)!==self::CONTRACT)return self::err('mad4b_unified_media_schema_invalid');
  $target=$input['target'];if(!is_array($target))return self::err('mad4b_unified_media_target_invalid');
  $keys=array_keys($target);sort($keys);$expected=['kind','type','id'];sort($expected);
  if($keys!==$expected||!in_array($target['kind'],['post','term'],true)||!is_string($target['type'])||!preg_match('/^[a-zA-Z0-9_-]{2,80}$/D',$target['type'])||!is_int($target['id'])||$target['id']<1)return self::err('mad4b_unified_media_target_invalid');
  $kind=$target['kind'];$type=$target['type'];$id=$target['id'];
  if($kind==='post') {
   $post=get_post($id);$registered=get_post_type_object($type);
   if(!$post||$post->post_type!==$type||!$registered||!$registered->public)return self::err('mad4b_unified_media_post_not_public');
  } else {
   $term=get_term($id,$type);$registered=get_taxonomy($type);
   if(!$term instanceof WP_Term||!$registered||!$registered->public)return self::err('mad4b_unified_media_term_not_public');
  }
  $name=$input['adapter'];$registry=self::adapters();
  if(!is_string($name)||!preg_match('/^[a-z][a-z0-9_-]{2,63}$/D',$name)||!isset($registry[$name]))return self::err('mad4b_unified_media_adapter_not_registered');
  $definition=$registry[$name];
  if(($definition['target_kind']??null)!==$kind||((($definition['types']??null)!=='registered_public')&&!in_array($type,(array)($definition['types']??[]),true)))return self::err('mad4b_unified_media_adapter_target_mismatch');
  if(!in_array($input['action'],['preflight','review','apply','revoke'],true)||!is_array($input['payload']))return self::err('mad4b_unified_media_action_invalid');
  return ['contract'=>self::CONTRACT,'target'=>$target,'adapter'=>$name,'action'=>$input['action'],'signed_write_supported'=>!empty($definition['signed_write'])];
 }
 /** Media fields may be contributed by JetEngine and WP register_meta
  * adapters, but never taken from untrusted request bodies alone.
  */
 public static function allowed_fields(string $kind,string $type):array {
  $registered=[];
  $meta=get_registered_meta_keys($kind==='term'?'term':'post',$type);
  foreach((array)$meta as $name=>$schema){
   if(!is_string($name) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{1,79}$/D',$name))continue;
   if(!in_array(($schema['type']??''),['integer','string'],true))continue;
   if(empty($schema['single']))continue;
   // Generic registered business fields are not image slots, even if
   // represented as a string or number. A specialized JetEngine adapter may
   // explicitly register exceptional custom image field names.
   if(!preg_match('/(?:image|photo|thumbnail|logo|cover|hero|poster|media)/i',$name))continue;
   $registered[]=$name;
  }
  // JetEngine meta definitions are authoritative for media fields that do
  // not register themselves through WordPress register_meta (notably terms).
  // Gallery/repeater fields are intentionally excluded from scalar writes.
  if(function_exists('jet_engine')){
   $je=jet_engine();$jet_fields=[];
   try{
    if($kind==='term' && isset($je->taxonomies))
     $jet_fields=$je->taxonomies->get_meta_fields_for_object($type);
    elseif($kind==='post' && isset($je->meta_boxes))
     $jet_fields=$je->meta_boxes->get_meta_fields_for_object($type);
   }catch(Throwable $ignored){$jet_fields=[];}
   foreach((array)$jet_fields as $f){
    if(!is_array($f)||($f['type']??'')!=='media')continue;
    $name=$f['name']??'';
    if(is_string($name)&&preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{1,79}$/D',$name))$registered[]=$name;
   }
  }
  $fields=apply_filters('mad4b/media/apply/fields',$registered,$kind,$type);
  if(!is_array($fields))return [];
  return array_slice(array_values(array_unique(array_filter($fields,static fn($x)=>
    is_string($x)&&preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{1,79}$/D',$x)))),0,100);
 }
 public static function local_attachment_preflight(array $payload,array $target,string $adapter):array|WP_Error {
  $required=['contract','site_uuid','field','attachment_id','sha256','expected_value_sha256'];
  $keys=array_keys($payload);sort($keys);sort($required);
  if($keys!==$required||($payload['contract']??'')!=='mad4b.media.local-attachment.v1')return self::err('mad4b_unified_media_attachment_schema_invalid');
  // Site identity is an observation, not signed execution authority. Keep
  // all review/apply/revoke gates in their existing signed dispatch paths.
  if(!class_exists('MAD4B_SCP_Site_Profile',false))return self::err('mad4b_unified_media_site_mismatch');
  $site=MAD4B_SCP_Site_Profile::status();
  if(!is_array($site)||empty($site['configured'])||empty($site['authority_ready'])
   ||empty($site['deployment_binding_match'])||empty($site['origin_match'])
   ||empty($site['environment_match'])||empty($site['same_origin_clone_protection'])
   ||!empty($site['mutation_pending_audit'])||empty($site['site_uuid']))return self::err('mad4b_unified_media_site_mismatch');
  if(!$site||!hash_equals((string)$site['site_uuid'],(string)$payload['site_uuid']))return self::err('mad4b_unified_media_site_mismatch');
  $kind=$target['kind'];$type=$target['type'];$id=$target['id'];$field=$payload['field'];
  if(!is_string($field)||!in_array($field,self::allowed_fields($kind,$type),true))return self::err('mad4b_unified_media_field_not_registered');
  $aid=$payload['attachment_id'];$sha=$payload['sha256'];$prev=$payload['expected_value_sha256'];
  if(!is_int($aid)||$aid<1||get_post_type($aid)!=='attachment'||!str_starts_with((string)get_post_mime_type($aid),'image/')||
   !is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!is_string($prev)||!preg_match('/^[a-f0-9]{64}$/D',$prev))return self::err('mad4b_unified_media_attachment_identity_invalid');
  $file=get_attached_file($aid);
  if(!is_string($file)||!is_file($file)||!hash_equals($sha,hash_file('sha256',$file)))return self::err('mad4b_unified_media_attachment_hash_mismatch');
  $getter=$kind==='post'?'get_post_meta':'get_term_meta';
  $old=$getter($id,$field,true);
  $fingerprint=hash('sha256',wp_json_encode($old,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
  if(!hash_equals($prev,$fingerprint))return self::err('mad4b_unified_media_value_drift');
  return ['contract'=>self::CONTRACT,'status'=>'existing_attachment_preflight_valid',
    'target'=>$target,'adapter'=>$adapter,'field'=>$field,'attachment_id'=>$aid,
    'attachment_sha256'=>$sha,'old_value_sha256'=>$fingerprint,
    'write_executed'=>false,'rights_verified'=>false,'approval_verified'=>false];
 }
 const REVIEW_OPTION='mad4b_media_reviewed_asset_v1_';
 private static function approval_key(array $asset):string {
  return self::REVIEW_OPTION.hash('sha256',wp_json_encode($asset,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
 }
 /** Observe the original transport binding; never grant an active request. */
 public static function signed_transport_binding_observed():bool {
  if(!class_exists('MAD4B_SCP_Host_Agent_Bridge',false)||!is_callable(['MAD4B_SCP_Host_Agent_Bridge','binding_ready']))return false;
  try{return MAD4B_SCP_Host_Agent_Bridge::binding_ready()===true;}catch(Throwable $e){return false;}
 }
 /** Recheck the original request proof on each call; no fallback actor. */
 public static function signed_transport_request_active():bool {
  if(!class_exists('MAD4B_SCP_Host_Agent_Bridge',false)||!is_callable(['MAD4B_SCP_Host_Agent_Bridge','active']))return false;
  try{return MAD4B_SCP_Host_Agent_Bridge::active()===true;}catch(Throwable $e){return false;}
 }
 private static function signed_ai():array|WP_Error {
  if(!self::signed_transport_request_active())
   return self::err('mad4b_media_signed_host_required');
  $policy=class_exists('MAD4B_SCP_Context_Authority',false)
      ?MAD4B_SCP_Context_Authority::ai_review_policy_status():[];
  $agent=MAD4B_SCP_Host_Agent_Bridge::agent();
  $site=MAD4B_SCP_Host_Agent_Bridge::site();
  if(!is_array($policy)||!($policy['ready']??false)||($policy['mode']??'')!=='ai_only'
      ||!is_array($agent)||!is_string($agent['public_id']??null)||$agent['public_id']===''
      ||!is_array($site)||!is_string($site['site_uuid']??null)||$site['site_uuid']===''
      ||!hash_equals((string)($policy['ai_agent_public_id']??''),$agent['public_id']))
   return self::err('mad4b_media_ai_reviewer_not_delegated');
  return ['agent_public_id'=>$agent['public_id'],'site_uuid'=>$site['site_uuid']];
 }
 /** Shared original signed-reviewer gate. No identity is accepted from caller
  * input, and the result alone does not authorize any adapter mutation. */
 public static function signed_media_reviewer():array|WP_Error {
  return self::signed_ai();
 }
 /** Imported sources inherit the same reviewer identity as all native media
  * writes, plus the effective production/write admission policy. A signed
  * Host alone must not turn an unavailable publishing gate into permission.
  */
 public static function signed_media_source_reviewer():array|WP_Error {
  $actor=self::signed_ai();if(is_wp_error($actor))return $actor;
  $site=class_exists('MAD4B_SCP_Site_Profile',false)?MAD4B_SCP_Site_Profile::status():[];
  // ai_review_policy_status.production_authorized is intentionally a
  // *non-authorizing* diagnostic (always false). Publication authority
  // comes from the exact Site Profile governed-write confirmation; the
  // signed Agent and original grant are independently checked by signed_ai.
  if(empty($site['write_enabled'])||empty($site['authority_ready'])
     ||empty($site['origin_match'])||empty($site['environment_match'])
     ||empty($site['deployment_binding_match']))
    return self::err('mad4b_media_source_publishing_not_authorized_by_effective_policy');
  return $actor;
 }
 private static function review_term(array $payload,array $target):array|WP_Error {
  $keys=array_keys($payload);sort($keys);$expected=['asset','review'];sort($expected);
  if($keys!==$expected || !is_array($payload['asset']) || !is_array($payload['review']))
   return self::err('mad4b_media_review_schema_invalid');
  $asset=$payload['asset'];$review=$payload['review'];
  if((int)($asset['term_id']??0)!==$target['id']||($asset['taxonomy']??'')!==$target['type'])
   return self::err('mad4b_media_review_target_mismatch');
  $check=MAD4B_Licensed_Term_Media_Apply_V1::validate($asset);
  if(is_wp_error($check))return $check;
  $expected=['decision','reviewed_sha256','subject_description','geographic_evidence','license_verified','visual_match_verified'];
  $keys=array_keys($review);sort($keys);sort($expected);
  if($keys!==$expected || ($review['decision']??'')!=='approve'
      || ($review['license_verified']??false)!==true || ($review['visual_match_verified']??false)!==true
      ||!hash_equals((string)$asset['sha256'],(string)$review['reviewed_sha256'])
      || mb_strlen((string)$review['subject_description'])<45
      ||mb_strlen((string)$review['geographic_evidence'])<25)
   return self::err('mad4b_media_review_evidence_incomplete');
  $actor=self::signed_ai();if(is_wp_error($actor))return $actor;
  if(!class_exists('MAD4B_SCP_Audit'))return self::err('mad4b_media_audit_unavailable');
  $key=self::approval_key($asset);
  $existing=get_option($key,[]);
  if(is_array($existing) && ($existing['status']??'')==='approved' && (int)($existing['expires_at']??0)>time())
   return ['status'=>'review_already_approved','approval_sha256'=>$existing['approval_sha256'],'expires_at'=>$existing['expires_at'],'write_executed'=>false];
  $approved=['contract'=>'mad4b.media.reviewed-asset.v1','status'=>'approved',
   'site_uuid'=>$actor['site_uuid'],'agent_public_id'=>$actor['agent_public_id'],
   'asset_sha256'=>$asset['sha256'],'asset_contract_sha256'=>substr($key,strlen(self::REVIEW_OPTION)),
   'subject_description'=>sanitize_text_field($review['subject_description']),
   'geographic_evidence'=>sanitize_text_field($review['geographic_evidence']),
   'approved_at'=>gmdate('c'),'expires_at'=>time()+86400];
  $approved['approval_sha256']=hash('sha256',wp_json_encode($approved,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  $audit=MAD4B_SCP_Audit::record('mad4b/media-ai-license-review-approved',[
   'site_uuid'=>$actor['site_uuid'],'agent_public_id'=>$actor['agent_public_id'],
   'target_kind'=>'term','type'=>$target['type'],'id'=>$target['id'],
   'asset_sha256'=>$asset['sha256'],'approval_sha256'=>$approved['approval_sha256'],
   'license_url'=>$asset['license_url'],'source_url'=>$asset['source_url']]);
  if(is_wp_error($audit))return $audit;
  if(!add_option($key,$approved,'','no'))return self::err('mad4b_media_review_ledger_write_failed');
  return ['status'=>'review_approved_signed','approval_sha256'=>$approved['approval_sha256'],
   'agent_public_id'=>$actor['agent_public_id'],'expires_at'=>$approved['expires_at'],'write_executed'=>false];
 }
 /** Confirm the bytes actually being uploaded, not only the preflight path. */
 private static function reviewed_asset_bytes_match($bytes,string $sha):bool {
  return is_string($bytes)&&preg_match('/^[a-f0-9]{64}$/D',$sha)===1
   &&hash_equals($sha,hash('sha256',$bytes));
 }
 private static function term_review_matches(array $approved,array $asset,array $actor,string $key):bool {
  return ($approved['contract']??'')==='mad4b.media.reviewed-asset.v1'
   &&($approved['status']??'')==='approved'&&(int)($approved['expires_at']??0)>time()
   &&hash_equals((string)($approved['agent_public_id']??''),(string)$actor['agent_public_id'])
   &&hash_equals((string)($approved['site_uuid']??''),(string)$actor['site_uuid'])
   &&hash_equals((string)($approved['asset_sha256']??''),(string)$asset['sha256'])
   &&hash_equals((string)($approved['asset_contract_sha256']??''),substr($key,strlen(self::REVIEW_OPTION)));
 }
 private static function apply_term(array $asset,array $target):array|WP_Error {
  if((int)($asset['term_id']??0)!==$target['id']||($asset['taxonomy']??'')!==$target['type'])
   return self::err('mad4b_media_apply_target_mismatch');
  $validation=MAD4B_Licensed_Term_Media_Apply_V1::validate($asset);
  if(is_wp_error($validation))return $validation;
  $actor=self::signed_ai();if(is_wp_error($actor))return $actor;
  $key=self::approval_key($asset);$approved=get_option($key,[]);
  if(!is_array($approved)||!self::term_review_matches($approved,$asset,$actor,$key))
   return self::err('mad4b_media_apply_approved_review_missing');
  if(!class_exists('MAD4B_Media_Attribution_Registry_V1',false))
   return self::err('mad4b_media_attribution_registry_missing');
  // Exact translated term family only; never update another taxonomy or tenant.
  $id=$target['id'];$trid=apply_filters('wpml_element_trid',null,$id,'tax_'.$target['type']);
  $translations=$trid?apply_filters('wpml_get_element_translations',[],$trid,'tax_'.$target['type']):[];
  $ids=[$id];foreach((array)$translations as $tr){$tid=(int)($tr->element_id??0);
   if($tid>0&&get_term($tid,$target['type']) instanceof WP_Term&&!in_array($tid,$ids,true))$ids[]=$tid;}
  $previous=[];foreach($ids as $tid){$previous[$tid]=(string)get_term_meta($tid,'featured_image',true);
   if($previous[$tid]!==$asset['expected_featured_image'])return self::err('mad4b_media_apply_translation_preimage_drift');}
  $lock='mad4b_media_apply_lock_'.$target['type'].'_'.$id;
  if(!add_option($lock,['at'=>time(),'approval'=>$approved['approval_sha256']],'','no'))return self::err('mad4b_media_apply_concurrent_operation');
  $created=0;$upload_path='';$changed=[];$credits_before=null;$credit_key='';
  $credits_updated=false;$result=null;
  try{
   if(get_option($key,[])!==$approved||!self::term_review_matches($approved,$asset,$actor,$key))throw new Exception('approval_used_or_changed');
   $attachment_ids=get_posts(['post_type'=>'attachment','post_status'=>'inherit','posts_per_page'=>3,'fields'=>'ids',
    'meta_query'=>[['key'=>'_mad4b_verified_source_sha256','value'=>$asset['sha256']]],'suppress_filters'=>true]);
   $aid=0;
   foreach($attachment_ids as $candidate){$f=get_attached_file($candidate);
    if(is_file((string)$f)&&hash_equals($asset['sha256'],hash_file('sha256',$f))){$aid=(int)$candidate;break;}}
   if(!$aid){
    $bytes=file_get_contents($validation['source_file']);
    if(!self::reviewed_asset_bytes_match($bytes,$asset['sha256']))throw new Exception('asset_read_or_digest_failed');
    $file=wp_upload_bits(sanitize_file_name($asset['subject']).'-licensed-'.substr($asset['sha256'],0,12).'.jpg',null,$bytes);
    if(!empty($file['error']))throw new Exception('media_upload_failed');
    $upload_path=$file['file'];
    $aid=wp_insert_attachment(['post_title'=>sanitize_text_field($asset['subject']).' — '.sanitize_text_field($asset['author']),
      'post_status'=>'inherit','post_mime_type'=>'image/jpeg',
      'post_excerpt'=>'Photo: '.sanitize_text_field($asset['author']).' · '.sanitize_text_field($asset['license_label']).' · '.esc_url_raw($asset['source_url']),
      'post_content'=>'Source: '.esc_url_raw($asset['source_url']).' License: '.esc_url_raw($asset['license_url'])],$upload_path,0,true);
    if(is_wp_error($aid))throw new Exception('attachment_create_failed');
    $created=(int)$aid;
    require_once ABSPATH.'wp-admin/includes/image.php';
    wp_update_attachment_metadata($aid,wp_generate_attachment_metadata($aid,$upload_path));
    update_post_meta($aid,'_wp_attachment_image_alt',sanitize_text_field($asset['subject']).', Egypt');
    update_post_meta($aid,'_mad4b_verified_source_sha256',$asset['sha256']);
    update_post_meta($aid,'_mad4b_license_source_url',$asset['source_url']);
    update_post_meta($aid,'_mad4b_license',$asset['license_label']);
    update_post_meta($aid,'_mad4b_creator',$asset['author']);
   }
   $url=wp_get_attachment_url($aid);
   $attached_file=get_attached_file($aid);
   if(!is_string($url)||!str_starts_with($url,home_url('/'))||!is_file((string)$attached_file)
      ||!hash_equals($asset['sha256'],(string)hash_file('sha256',$attached_file)))
     throw new Exception('attachment_readback_invalid');
   foreach($ids as $tid){
    if((string)get_term_meta($tid,'featured_image',true)!==$previous[$tid])throw new Exception('concurrent_term_change');
    if(!update_term_meta($tid,'featured_image',$url))throw new Exception('term_meta_save_failed');
    $changed[]=$tid;clean_term_cache($tid,$target['type']);
   }
   $credit_key='licensed_'.substr($asset['sha256'],0,16);
   $credits_before=MAD4B_Media_Attribution_Registry_V1::credit_record($credit_key);
   // Mark the CCT snapshot for compensation BEFORE writing: a partially failed
   // JetEngine insert must also be removed during the enclosing media rollback.
   $credits_updated=true;
   if(!MAD4B_Media_Attribution_Registry_V1::upsert_credit($credit_key,[
     'subject'=>$asset['subject'],'author'=>$asset['author'],'source_url'=>$asset['source_url'],
     'license_url'=>$asset['license_url'],'license_label'=>$asset['license_label'],
     'source_sha256'=>$asset['sha256'],'attachment_id'=>$aid]))throw new Exception('credits_cct_update_failed');
   $saved_credit=MAD4B_Media_Attribution_Registry_V1::credit_record($credit_key);
   if(!is_array($saved_credit)||$saved_credit['author']!==$asset['author'])throw new Exception('credits_cct_readback_failed');
   foreach($ids as $tid)if(get_term_meta($tid,'featured_image',true)!==$url)throw new Exception('image_readback_mismatch');
   $receipt=['status'=>'applied_verified','site_uuid'=>$actor['site_uuid'],'adapter'=>'term_featured_image',
    'term_ids'=>$ids,'attachment_id'=>$aid,'image_url'=>$url,'image_sha256'=>$asset['sha256'],
    'approval_sha256'=>$approved['approval_sha256'],'license'=>$asset['license_label'],
    'previous_values'=>$previous,'rollback'=>'restore_term_meta_and_remove_new_attachment_if_unused',
    'new_attachment'=>$created!==0,'attribution_visible'=>true,'write_executed'=>true];
   $audit=MAD4B_SCP_Audit::record('mad4b/signed-media-apply',[
    'site_uuid'=>$actor['site_uuid'],'approval_sha256'=>$approved['approval_sha256'],
    'target_kind'=>'term','type'=>$target['type'],'id'=>$id,'sha256'=>$asset['sha256'],'attachment_id'=>$aid]);
   if(is_wp_error($audit))throw new Exception('audit_receipt_failed');
   $receipt['receipt_sha256']=hash('sha256',wp_json_encode($receipt,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
   $approved['status']='applied';$approved['receipt_sha256']=$receipt['receipt_sha256'];
   if(!update_option($key,$approved,false))throw new Exception('approval_consumption_failed');
   $result=$receipt;
  }catch(Throwable $e){
   foreach($changed as $tid){if($previous[$tid]==='')delete_term_meta($tid,'featured_image');else update_term_meta($tid,'featured_image',$previous[$tid]);clean_term_cache($tid,$target['type']);}
   $credits_rollback_ok=!$credits_updated || MAD4B_Media_Attribution_Registry_V1::restore_credit($credit_key,$credits_before);
   if($created)wp_delete_attachment($created,true);elseif($upload_path && is_file($upload_path))@unlink($upload_path);
   $result=self::err($credits_rollback_ok?'mad4b_media_apply_failed_rolled_back':'mad4b_media_apply_cct_rollback_requires_reconciliation');
  }finally{delete_option($lock);}
  return $result;
 }
 /** Reviewed, one-use local-attachment approval for native/JetEngine media. */
 private static function local_review_key(array $target,string $adapter,array $asset):string {
  return self::REVIEW_OPTION.'local_'.hash('sha256',wp_json_encode([
    'target'=>$target,'adapter'=>$adapter,'asset'=>$asset],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
 }
 private static function image_slot(array $target,string $adapter,string $field):array|WP_Error {
  $kind=$target['kind'];$type=$target['type'];
  if($adapter==='post_featured_image'){
   if($kind!=='post'||$field!=='_thumbnail_id')return self::err('mad4b_media_image_slot_mismatch');
   return ['format'=>'id','field'=>'_thumbnail_id'];
  }
  if(!in_array($adapter,['post_registered_image','term_registered_image'],true))return self::err('mad4b_media_image_slot_adapter_unknown');
  if(!in_array($field,self::allowed_fields($kind,$type),true))return self::err('mad4b_media_image_slot_unregistered');
  $schema=get_registered_meta_keys($kind==='post'?'post':'term',$type);
  $declared=$schema[$field]??[];
  $format=($declared['type']??'')==='integer'?'id':'url';
  // A company JetEngine adapter may explicitly choose a storage format;
  // absent a registered image slot there is no write authorization.
  if(function_exists('jet_engine')){
   $je=jet_engine();$jet_fields=[];
   try{
    if($kind==='term' && isset($je->taxonomies))$jet_fields=$je->taxonomies->get_meta_fields_for_object($type);
    elseif($kind==='post' && isset($je->meta_boxes))$jet_fields=$je->meta_boxes->get_meta_fields_for_object($type);
   }catch(Throwable $ignored){$jet_fields=[];}
   foreach((array)$jet_fields as $definition){
    if(!is_array($definition)||($definition['name']??'')!==$field||($definition['type']??'')!=='media')continue;
    $value_format=$definition['value_format']??'';
    if(in_array($value_format,['id','url'],true))$format=$value_format;
   }
  }
  $mapped=apply_filters('mad4b/media/apply/field_format',$format,$kind,$type,$field);
  if(!in_array($mapped,['id','url'],true))return self::err('mad4b_media_image_slot_format_invalid');
  return ['format'=>$mapped,'field'=>$field];
 }
 /** Pure visual review decision. Existing library uploads with missing
  * rights metadata do not require a reviewer to fabricate license evidence.
  */
 public static function existing_library_visual_review_valid(array $review,string $attachmentSha):bool {
  $required=['decision','reviewed_sha256','visual_match_verified','subject_description'];
  $allowed=array_merge($required,['rights_verified','rights_evidence']);
  $keys=array_keys($review);
  $rightsClaim=$review['rights_verified']??false;
  $rightsNote=$review['rights_evidence']??'';
  return !array_diff($required,$keys) && !array_diff($keys,$allowed)
   &&($review['decision']??'')==='approve'
   &&($review['visual_match_verified']??false)===true
   &&is_bool($rightsClaim)
   &&preg_match('/^[a-f0-9]{64}$/D',$attachmentSha)
   &&hash_equals($attachmentSha,(string)($review['reviewed_sha256']??''))
   &&is_string($review['subject_description']) &&mb_strlen($review['subject_description'])>=35
   &&is_string($rightsNote) &&mb_strlen($rightsNote)<=1000;
 }
 private static function reviewed_local(array $payload,array $target,string $adapter,string $action):array|WP_Error {
  $asset=$action==='review'?($payload['asset']??null):$payload;
  if(!is_array($asset))return self::err('mad4b_media_attachment_review_asset_invalid');
  $field=$asset['field']??null;
  if(!is_string($field))return self::err('mad4b_media_attachment_field_invalid');
  $slot=self::image_slot($target,$adapter,$field);
  if(is_wp_error($slot))return $slot;
  // Scoped intrinsic _thumbnail_id is not necessarily registered in WP meta.
  $add=static function(array $fields,string $kind,string $type):array{
   if($kind==='post')$fields[]='_thumbnail_id';return $fields;
  };
  if($adapter==='post_featured_image')add_filter('mad4b/media/apply/fields',$add,10,3);
  try{$preflight=self::local_attachment_preflight($asset,$target,$adapter);}
  finally{if($adapter==='post_featured_image')remove_filter('mad4b/media/apply/fields',$add,10);}
  if(is_wp_error($preflight))return $preflight;
  if($action==='preflight')return $preflight;
  // Existing library image permissions are separate from license metadata.
  // Never treat a missing copyright field as a reason to block assignment.
  if(!class_exists('MAD4B_Media_Rights_Extraction_Intake_V1',false)
    ||!method_exists('MAD4B_Media_Rights_Extraction_Intake_V1','existing_library_publication_policy'))
   return self::err('mad4b_media_library_policy_provider_unavailable');
  $rights=MAD4B_Media_Rights_Extraction_Intake_V1::existing_library_publication_policy((int)$asset['attachment_id']);
  if(empty($rights['can_publish']))
   return self::err('mad4b_media_library_use_restricted');
  $actor=self::signed_ai();if(is_wp_error($actor))return $actor;
  $key=self::local_review_key($target,$adapter,$asset);
  if($action==='review'){
   $expected=['asset','review'];$keys=array_keys($payload);sort($expected);sort($keys);
   if($keys!==$expected||!is_array($payload['review']))return self::err('mad4b_media_attachment_review_schema_invalid');
   $review=$payload['review'];
   if(!self::existing_library_visual_review_valid($review,(string)$preflight['attachment_sha256']))
    return self::err('mad4b_media_attachment_review_evidence_missing');
   $rightsClaim=$review['rights_verified']??false;
   $rightsNote=$review['rights_evidence']??'';
   $existing=get_option($key,[]);
   if(is_array($existing)&&($existing['status']??'')==='applied')return self::err('mad4b_media_attachment_review_already_consumed');
   if(is_array($existing)&&($existing['status']??'')==='approved'&&($existing['expires_at']??0)>time())
    return ['status'=>'review_already_approved','approval_sha256'=>$existing['approval_sha256'],'write_executed'=>false];
   $approved=['contract'=>'mad4b.media.local-image-review.v1','status'=>'approved',
    'site_uuid'=>$actor['site_uuid'],'agent_public_id'=>$actor['agent_public_id'],
    'target'=>$target,'adapter'=>$adapter,'field'=>$field,
    'attachment_sha256'=>$preflight['attachment_sha256'],
    'original_value_sha256'=>$preflight['old_value_sha256'],
    'visual_evidence_sha256'=>hash('sha256',$review['subject_description']),
    'rights_evidence_sha256'=>$rightsNote!==''
      ?hash('sha256',$rightsNote):null,
    'rights_metadata_state'=>$rights['status'],
    'rights_verified_by_published_credit'=>(bool)$rights['rights_verified'],
    'rights_claim_was_submitted'=>$rightsClaim,
    'library_file_sha256'=>$rights['attachment_sha256'],
    'reviewed_at'=>gmdate('c'),'expires_at'=>time()+86400];
   $approved['approval_sha256']=hash('sha256',wp_json_encode($approved,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
   $audit=MAD4B_SCP_Audit::record('mad4b/media-local-image-review',[
    'site_uuid'=>$actor['site_uuid'],'agent_public_id'=>$actor['agent_public_id'],
    'rights_metadata_state'=>$rights['status'],
    'rights_verified_by_published_credit'=>(bool)$rights['rights_verified'],
    'kind'=>$target['kind'],'type'=>$target['type'],'id'=>$target['id'],
    'adapter'=>$adapter,'field'=>$field,'sha256'=>$preflight['attachment_sha256'],
    'approval_sha256'=>$approved['approval_sha256']]);
   if(is_wp_error($audit))return $audit;
   if(!add_option($key,$approved,'','no'))return self::err('mad4b_media_attachment_review_save_failed');
   return ['status'=>'review_approved_signed','approval_sha256'=>$approved['approval_sha256'],
     'expires_at'=>$approved['expires_at'],'write_executed'=>false];
  }
  if($action!=='apply')return self::err('mad4b_media_attachment_action_not_supported');
  $approved=get_option($key,[]);
  if(!is_array($approved)||($approved['status']??'')!=='approved'||(int)($approved['expires_at']??0)<=time()
   ||!hash_equals((string)($approved['site_uuid']??''),(string)$actor['site_uuid'])
   ||!hash_equals((string)($approved['agent_public_id']??''),(string)$actor['agent_public_id'])
   ||!hash_equals((string)($approved['attachment_sha256']??''),(string)$preflight['attachment_sha256'])
     ||!hash_equals((string)($approved['original_value_sha256']??''),(string)$preflight['old_value_sha256'])
     ||(isset($approved['library_file_sha256'])
       &&!hash_equals((string)$approved['library_file_sha256'],(string)$rights['attachment_sha256'])))
   return self::err('mad4b_media_attachment_approved_review_missing');
  $id=$target['id'];$kind=$target['kind'];$type=$target['type'];$aid=$asset['attachment_id'];
  $getter=$kind==='post'?'get_post_meta':'get_term_meta';
  $writer=$kind==='post'?'update_post_meta':'update_term_meta';
  $deleter=$kind==='post'?'delete_post_meta':'delete_term_meta';
  $new=$slot['format']==='id'?(string)$aid:(string)wp_get_attachment_url($aid);
  if($new==='' || ($slot['format']==='url'&&!str_starts_with($new,home_url('/'))))
   return self::err('mad4b_media_attachment_url_invalid');
  $lock='mad4b_media_local_apply_lock_'.hash('sha256',$kind.':'.$type.':'.$id.':'.$field);
  if(!add_option($lock,['at'=>time(),'approval'=>$approved['approval_sha256']],'','no'))
   return self::err('mad4b_media_attachment_concurrent_write');
  $old=$getter($id,$field,true);$changed=false;$result=null;
  try{
   $current=hash('sha256',wp_json_encode($getter($id,$field,true),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
   if(!hash_equals($asset['expected_value_sha256'],$current))throw new Exception('preimage_changed');
   if((string)$old!==(string)$new){
    if($adapter==='post_featured_image'){
     if(!set_post_thumbnail($id,$aid))throw new Exception('featured_image_write_failed');
    } elseif(!$writer($id,$field,$new))throw new Exception('registered_image_write_failed');
    $changed=true;
   }
   if((string)$getter($id,$field,true)!==(string)$new)throw new Exception('image_readback_failed');
   $receipt=['contract'=>self::CONTRACT,'status'=>'applied_verified','adapter'=>$adapter,
    'site_uuid'=>$actor['site_uuid'],'target'=>$target,'field'=>$field,'format'=>$slot['format'],
    'attachment_id'=>$aid,'attachment_sha256'=>$preflight['attachment_sha256'],
    'approval_sha256'=>$approved['approval_sha256'],'previous_value'=>$old,
    'rights_metadata_status'=>$rights['status'],
    'rights_verified'=>(bool)$rights['rights_verified'],
    'missing_rights_metadata_not_a_publication_block'=>true,
    'new_value'=>$new,'changed'=>$changed,'write_executed'=>true,'rollback_supported'=>true];
   $audit=MAD4B_SCP_Audit::record('mad4b/signed-media-apply',[
     'site_uuid'=>$actor['site_uuid'],'kind'=>$kind,'type'=>$type,'id'=>$id,
     'field'=>$field,'attachment_id'=>$aid,'approval_sha256'=>$approved['approval_sha256']]);
   if(is_wp_error($audit))throw new Exception('audit_failed');
   $receipt['receipt_sha256']=hash('sha256',wp_json_encode($receipt,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
   $approved['status']='applied';$approved['receipt_sha256']=$receipt['receipt_sha256'];
   if(!update_option($key,$approved,false))throw new Exception('consume_approval_failed');
   if($kind==='term')clean_term_cache($id,$type);else clean_post_cache($id);
   $result=$receipt;
  }catch(Throwable $e){
   if($changed){
    if($old===''||$old===null)$deleter($id,$field);
    else $writer($id,$field,$old);
    if($kind==='term')clean_term_cache($id,$type);else clean_post_cache($id);
   }
   $result=self::err('mad4b_media_attachment_apply_failed_rolled_back');
  }finally{delete_option($lock);}
  return $result;
 }
 public static function dispatch(array $input):array|WP_Error {
  // Route never exposes a generic meta-update, file write or direct SQL.
  $check=self::check($input);if(is_wp_error($check))return $check;
  $adapter=$check['adapter'];$action=$check['action'];$payload=$input['payload'];$id=$check['target']['id'];
  if($adapter==='term_featured_image') {
   if(!class_exists('MAD4B_Licensed_Term_Media_Apply_V1',false))return self::err('mad4b_unified_media_term_adapter_not_installed');
   $asset=$action==='review'?($payload['asset']??[]):$payload;
   if((int)($asset['term_id']??0)!==$id ||($asset['taxonomy']??'')!==$check['target']['type'])return self::err('mad4b_unified_media_payload_target_mismatch');
   if($action==='review')return self::review_term($payload,$check['target']);
   if($action==='apply')return self::apply_term($payload,$check['target']);
   if($action==='preflight'){
    $result=MAD4B_Licensed_Term_Media_Apply_V1::validate($payload);
    if(is_wp_error($result))return $result;
    return ['status'=>'preflight_valid_approval_pending','router'=>self::CONTRACT,'adapter'=>$adapter,'target'=>$check['target'],'preflight'=>$result,'write_executed'=>false];
   }
   // An actual licensed taxonomy image must be approved in the existing
   // governance ledger. A license label or signed caller is insufficient.
   return self::err('mad4b_unified_media_term_signed_approval_executor_pending');
  }
  if(in_array($adapter,['post_registered_composite','term_registered_composite'],true)) {
   if(!class_exists('MAD4B_Composite_Media_Adapter_V1',false))return self::err('mad4b_composite_adapter_missing');
   return MAD4B_Composite_Media_Adapter_V1::run($payload,$check['target'],$adapter,$action);
  }
  if(in_array($adapter,['post_featured_image','post_registered_image','term_registered_image'],true))
   return self::reviewed_local($payload,$check['target'],$adapter,$action);
  if($adapter==='licensed_tour_source_image') {
   if(!class_exists('MAD4B_Licensed_Media_Source_V1',false))
    return self::err('mad4b_licensed_source_adapter_missing');
   return MAD4B_Licensed_Media_Source_V1::run($payload,$check['target'],$action);
  }
  if($adapter==='tour_association') {
   if(!class_exists('MAD4B_Tour_Media_Association_V1',false))return self::err('mad4b_unified_media_tour_adapter_not_installed');
   if($action==='preflight'){
    if(!is_callable(['MAD4B_Tour_Media_Association_V1','preflight']))return self::err('mad4b_unified_media_tour_preflight_provider_unavailable');
    $state=MAD4B_Tour_Media_Association_V1::preflight($id);
    if(is_wp_error($state))return $state;
    return ['status'=>'association_state_observed','write_executed'=>false,'target'=>$check['target'],
      'adapter'=>$adapter,'preflight'=>$state,'signed_transport_binding_observed'=>$check['signed_write_supported'],
      'execution_authorized'=>false];
   }
   if((int)($payload['canonical_post_id']??0)!==$id||($payload['action']??'')!==$action)return self::err('mad4b_unified_media_payload_target_mismatch');
   if(!self::signed_transport_request_active())return self::err('mad4b_unified_media_signed_host_required');
   return MAD4B_Tour_Media_Association_V1::execute($payload);
  }
  // Custom JetEngine storage adapters are registered by exact name but
  // cannot become dynamic arbitrary callbacks through a signed envelope.
  return self::err('mad4b_unified_media_adapter_dispatch_not_implemented');
 }
 public static function cli($args,$assoc):void {
  if($assoc||count($args)!==1||$args[0]!=='preflight')WP_CLI::error('Only read-only preflight is exposed directly; writes require host-signed dispatch.');
  $raw=stream_get_contents(STDIN,24577);$input=json_decode((string)$raw,true);
  if(!is_array($input))WP_CLI::error('Invalid JSON manifest');
  if(($input['action']??'')!=='preflight')WP_CLI::error('Preflight action required');
  $res=self::dispatch($input);if(is_wp_error($res))WP_CLI::error($res->get_error_code());
  WP_CLI::line(wp_json_encode($res,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
 }
}
add_filter('mad4b/term_media/signed_transport_registered',static function($ready){
 if($ready)return true;
 if(!class_exists('MAD4B_Licensed_Term_Media_Apply_V1',false)
  ||!class_exists('MAD4B_SCP_Context_Authority',false)
  ||!MAD4B_Universal_Media_Apply_V1::signed_transport_binding_observed())return false;
 $review=MAD4B_SCP_Context_Authority::ai_review_policy_status();
 return is_array($review)&&($review['ready']??false)===true
   &&($review['mode']??'')==='ai_only';
},10,1);
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b media-apply',[MAD4B_Universal_Media_Apply_V1::class,'cli']);
}
