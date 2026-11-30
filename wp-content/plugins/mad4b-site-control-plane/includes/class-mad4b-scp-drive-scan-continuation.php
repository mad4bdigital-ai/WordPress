<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Encrypted, bounded diagnostic progress. Never writes Context assets or grants. */
final class MAD4B_SCP_Drive_Scan_Continuation {
 const CONTRACT = 'mad4b.drive-scan-continuation.v1';
 const TTL = 7200;
 const MAX_BYTES = 8388608;
 const MAX_WORK_ITEMS = 4096;
 const MAX_REVISIONS = 8192;
 const MAX_METADATA_FILES_PER_STEP = 8;
 private static function error( $suffix ) { return new WP_Error( 'mad4b_scan_' . $suffix, 'Scan continuation stopped: ' . $suffix . '. Reinspect the exact source; no Context registry write was performed.' ); }
 private static function digest( $data ) { return hash( 'sha256', wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); }
 private static function key() { return hash( 'sha256', wp_salt( 'auth' ) . '|' . self::CONTRACT, true ); }
 /**
  * Historical partial-index observation only. A matching count and generation
  * do not prove current content bytes, audit-chain integrity or Drive freshness.
  * Never grants authority or changes checkpoint expiry.
  */
 public static function partial_index_observation(string $source_id,string $site_id): ?array {
  if(!preg_match('/^[a-f0-9]{64}$/D',$source_id)
   ||!preg_match('/^[a-f0-9-]{36}$/D',$site_id)
   ||!class_exists('MAD4B_SCP_Context_Authority',false)
   ||!class_exists('MAD4B_SCP_Schema',false)||!class_exists('MAD4B_SCP_Audit',false))return null;
  $revision=MAD4B_SCP_Context_Authority::registry_revision();
  $source=MAD4B_SCP_Context_Authority::source($source_id);
  if(!is_array($source)||($source['source_id']??null)!==$source_id
   ||($source['site_uuid']??null)!==$site_id||($source['provider']??null)!=='google_drive'
   ||($source['mode']??null)!=='governed'||($source['status']??null)!=='partial_scan'
   ||($source['last_scan_complete']??null)!==false)return null;
  $generation=$source['last_scan_generation']??null;$brand=$source['brand_id']??null;
  $count=(int)($source['asset_count']??0);
  $at=strtotime((string)($source['last_synced_at']??''));
  if(!is_string($generation)||!preg_match('/^[a-f0-9]{64}$/D',$generation)
   ||!is_string($brand)||$brand===''||$count<1||!$at||$at>time())return null;
  $tables=MAD4B_SCP_Schema::tables();$table=$tables['audit_events']??'';
  if(!is_string($table)||!preg_match('/^[a-zA-Z0-9_]+$/D',$table))return null;
  global $wpdb;
  // Exact source filter follows the original compact JSON audit summary format.
  $pattern='%'.$wpdb->esc_like('"source_id":"'.$source_id.'"').'%';
  $row=$wpdb->get_row($wpdb->prepare(
   "SELECT id,status,occurred_at,summary_json,entry_hash FROM `$table` WHERE chain_name=%s AND ability=%s AND summary_json LIKE %s ORDER BY sequence DESC LIMIT 1",
   MAD4B_SCP_Audit::CHAIN,'mad4b/context-source-scan',$pattern),ARRAY_A);
  if(!is_array($row)||!empty($wpdb->last_error)||($row['status']??null)!=='partial'
   ||!preg_match('/^[a-f0-9]{64}$/D',(string)($row['entry_hash']??'')))return null;
  $event=json_decode((string)($row['summary_json']??''),true);
  $receiptAt=strtotime((string)($row['occurred_at']??''));
  if(!is_array($event)||($event['source_id']??null)!==$source_id
   ||($event['provider']??null)!=='google_drive'||($event['mode']??null)!=='governed'
   ||($event['scan_generation']??null)!==$generation||($event['scan_complete']??null)!==false
   ||($event['observed_asset_count']??null)!==$count||($event['represented_asset_count']??null)!==$count
   ||!in_array('file_normalization_deferred',(array)($event['truncation_reasons']??[]),true)
   ||!$receiptAt||$receiptAt>time()||abs($receiptAt-$at)>600)return null;
  $assets=MAD4B_SCP_Context_Authority::assets();
  if(!is_array($assets))return null;
  $observed=0;
  foreach($assets as $asset){
   if(!is_array($asset)||($asset['source_id']??null)!==$source_id)continue;
   if(($asset['site_uuid']??null)!==$site_id||($asset['brand_id']??null)!==$brand
    ||($asset['content_complete']??null)!==true||self::legacy_visual_asset($asset)
    ||!preg_match('/^[a-f0-9]{64}$/D',(string)($asset['content_hash']??'')))return null;
   ++$observed;
  }
  if($observed!==$count||$revision!==MAD4B_SCP_Context_Authority::registry_revision())return null;
  return ['contract'=>'mad4b.drive-partial-index-observation.v1','state'=>'HISTORICAL_PARTIAL_INDEX_MATCH',
   'source_id'=>$source_id,'site_uuid'=>$site_id,'source_generation'=>$generation,'indexed_at'=>$at,
   'indexed_count'=>$observed,'audit_id'=>(int)$row['id'],'observed_registry_revision'=>$revision,
   'audit_chain_verified'=>false,'exact_content_hashes_verified'=>false,'provider_freshness_verified'=>false,
   'read_only'=>true,'publication_authorized'=>false];
 }
 public static function option_name( array $scope ) { return 'mad4b_scan_checkpoint_' . self::digest( $scope['checkpoint_owner'] ?? $scope ); }
 private static function cursor( array $state, $scope_sha ) {
  $body = $state['generation'] . ':' . $state['revision'];
  return $body . ':' . hash_hmac( 'sha256', $scope_sha . '|' . $body, self::key() );
 }
 private static function seal( array $state, $scope_sha ) {
  $plain = wp_json_encode( $state );
  if ( ! is_string( $plain ) || strlen( $plain ) > self::MAX_BYTES ) return self::error( 'checkpoint_size_limit' );
  $iv = random_bytes( 12 ); $tag = '';
  $cipher = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, $scope_sha );
  return false === $cipher ? self::error( 'checkpoint_encrypt_failed' ) : $scope_sha . ':' . base64_encode( $iv . $tag . $cipher );
 }
 private static function open( $raw, $scope_sha ) {
  if ( ! is_string( $raw ) || strlen( $raw ) > self::MAX_BYTES * 2 ) return self::error( 'checkpoint_unavailable' );
  if ( substr( $raw, 0, 65 ) !== $scope_sha . ':' ) return self::error( 'checkpoint_scope_changed' );
  $bytes = base64_decode( substr( $raw, 65 ), true );
  if ( false === $bytes || strlen( $bytes ) < 29 ) return self::error( 'checkpoint_corrupt' );
  $plain = openssl_decrypt( substr( $bytes, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $bytes, 0, 12 ), substr( $bytes, 12, 16 ), $scope_sha );
  $state = is_string( $plain ) ? json_decode( $plain, true ) : null;
  return is_array( $state ) && self::CONTRACT === ( $state['contract'] ?? '' ) ? $state : self::error( 'checkpoint_corrupt' );
 }
 // Diagnostic UI status only: not Content authority, not a write grant.
 public static function progress_option_name($source_id) {
  return 'mad4b_scan_ui_progress_' . hash('sha256',(string)$source_id);
 }
 /** Read only the existing diagnostic projection. It is not a decrypted
  * checkpoint, a Drive freshness proof, or a source scan authorization. */
 public static function progress_observation(array $source,string $site_id,int $revision): array {
  $out=['contract'=>'mad4b.drive-progress-observation.v1','state'=>'SOURCE_UNAVAILABLE',
   'current_projection'=>false,'counts'=>null,'checkpoint_verified'=>false,
   'provider_freshness_verified'=>false,'publication_authorized'=>false,'read_only'=>true];
  $id=$source['source_id']??null;
  if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)
   ||!preg_match('/^[a-f0-9-]{36}$/D',$site_id)
   ||($source['site_uuid']??null)!==$site_id||($source['provider']??null)!=='google_drive')return $out;
  $p=get_option(self::progress_option_name($id),null);
  $out['state']='NO_PROGRESS_OBSERVED';
  if($p===null||$p===false||$p===[])return $out;
  $out['state']='PROGRESS_SCOPE_MISMATCH';
  if(!is_array($p)||($p['contract']??null)!=='mad4b.scan-ui-progress.v1'
   ||($p['site_uuid']??null)!==$site_id||($p['source_id']??null)!==$id
   ||($p['readonly_evidence']??null)!==true||($p['registry_mutation_performed']??null)!==false)return $out;
  $out['state']='PROGRESS_EXPIRED_OR_INVALID';
  if(!is_int($p['expires_at']??null)||$p['expires_at']<=time())return $out;
  $definition=$p['source_definition_sha256']??null;
  $observed_revision=$p['observed_registry_revision']??null;
  $out['state']='LEGACY_PROGRESS_BINDING_UNOBSERVED';
  if(!is_string($definition)||!is_int($observed_revision))return $out;
  $current=wp_json_encode($source);
  $out['state']='SOURCE_DEFINITION_CHANGED';
  if(!is_string($current)||!hash_equals(hash('sha256',$current),$definition))return $out;
  $out['state']='REGISTRY_REVISION_CHANGED';
  if($revision<0||$revision!==$observed_revision)return $out;
  $out['state']='PROGRESS_COUNTERS_INVALID';
  $counts=[];
  foreach(['checkpoint_revision','verified_files','deferred_files','queued_folders','pending_files','observed_change_pages'] as $key){
   $v=$p[$key]??null;
   if(!is_int($v)||$v<0)return $out;
   $counts[$key]=$v;
  }
  if(!is_bool($p['inventory_complete']??null)||!is_bool($p['change_observation_pending']??null))return $out;
  if($p['inventory_complete']&&($counts['queued_folders']||$counts['pending_files']||$p['change_observation_pending']))return $out;
  $out['state']=$p['change_observation_pending']?'CHANGE_OBSERVATION_PENDING':
   ($p['inventory_complete']?'INVENTORY_COMPLETION_OBSERVED':'INVENTORY_PROGRESS_OBSERVED');
  $out['current_projection']=true;$out['counts']=$counts;
  return $out;
 }
 private static function save_ui_progress(array $scope,array $state) {
  $owner=(array)($scope['checkpoint_owner']??array());
  $site=(string)($owner[0]??''); $source=(string)($owner[4]??'');
  if(!preg_match('/^[a-f0-9-]{36}$/D',$site)
   ||!preg_match('/^[a-f0-9]{64}$/D',$source))return;
  $record=array(
   'contract'=>'mad4b.scan-ui-progress.v1','site_uuid'=>$site,'source_id'=>$source,
   'at'=>gmdate('c'),'checkpoint_revision'=>absint($state['revision']??0),
   'verified_files'=>count((array)($state['assets']??array())),
   'deferred_files'=>count((array)($state['deferred']??array())),
   'queued_folders'=>count((array)($state['queue']??array())),
   'pending_files'=>count((array)($state['pending']??array())),
   'discovered_folders'=>(int)($state['folders']??0),
   'seen_entries'=>count((array)($state['seen']??array())),
   'change_observation_pending'=>isset($state['change_observation']),
   'observed_change_pages'=>(int)($state['change_observation']['observed_page_count']??0),
   'total_known'=>false,
   'inventory_complete'=>!empty($state['complete']),
   'expires_at'=>(int)($state['expires_at']??0),
   'readonly_evidence'=>true,'registry_mutation_performed'=>false,
  );
  if(is_string($scope['source']??null)&&preg_match('/^[a-f0-9]{64}$/D',$scope['source']))
   $record['source_definition_sha256']=$scope['source'];
  if(is_int($scope['registry_revision']??null))
   $record['observed_registry_revision']=$scope['registry_revision'];
  update_option(self::progress_option_name($source),$record,false);
 }
 private static function read_raw( $name ) {
  wp_cache_delete( $name, 'options' ); wp_cache_delete( 'notoptions', 'options' );
  return get_option( $name, null );
 }
 private static function save( $name, $expected, $next ) {
  global $wpdb;
  if ( null === $expected ) $saved = add_option( $name, $next, '', false );
  else $saved = 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s", maybe_serialize( $next ), $name, maybe_serialize( $expected ) ) );
  wp_cache_delete( $name, 'options' ); wp_cache_delete( 'notoptions', 'options' );
  return $saved && $next === self::read_raw( $name ) ? true : self::error( 'checkpoint_cas_failed' );
 }
 /** Provider is private server code, never a callback or scope supplied by MCP. */
 public static function run( array $scope, array $root, $recursive, $cursor, $final_only, $provider, $restart = false ) {
  if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'wp_salt' ) || ! class_exists( 'MAD4B_SCP_Distributed_Lock' ) ) return self::error( 'checkpoint_runtime_unavailable' );
  if ( ! is_string( $cursor ) || strlen( $cursor ) > 120 || ! is_callable( $provider ) ) return self::error( 'cursor_invalid' );
  $name = self::option_name( $scope ); $scope_sha = self::digest( $scope );
  $lock = MAD4B_SCP_Distributed_Lock::catalog_name( $name );
  $held = MAD4B_SCP_Distributed_Lock::acquire( $lock ); if ( is_wp_error( $held ) ) return $held;
  try {
   $raw = self::read_raw( $name ); $state = null === $raw ? null : self::open( $raw, $scope_sha );
   if ( is_wp_error( $state ) ) {
    if ( '' === $cursor && ! $final_only && 'mad4b_scan_checkpoint_scope_changed' === $state->get_error_code() ) $state = null;
    else return $state;
   }
   if ( is_array( $state ) && $state['expires_at'] <= time() ) {
    if ( '' !== $cursor ) return self::error( 'checkpoint_expired' );
    $state = null;
   }
   if ( $restart ) {
    if ( $final_only || ! is_array( $state ) || ! hash_equals( self::cursor( $state, $scope_sha ), $cursor ) ) return self::error( 'restart_requires_current_cursor' );
    $state = null; $cursor = '';
   }
   if ( '' === $cursor && is_array( $state ) ) return self::readback( $state, $scope_sha, $provider );
   if ( null === $state ) {
    if ( '' !== $cursor || $final_only ) return self::error( 'checkpoint_missing' );
    $token = call_user_func( $provider, 'begin', $root ); if ( is_wp_error( $token ) ) return $token;
    if ( ! is_string( $token ) || '' === $token ) return self::error( 'provider_change_token_missing' );
    $state = array( 'contract'=>self::CONTRACT, 'generation'=>bin2hex( random_bytes( 16 ) ),
     'revision'=>0, 'expires_at'=>time()+self::TTL, 'started_at'=>gmdate('c'), 'completed_at'=>'', 'change_token'=>$token,
     'root'=>$root, 'queue'=>array( array('id'=>$root['id'],'path'=>$root['name'],'depth'=>0,'token'=>'') ),
     'pending'=>array(), 'seen'=>array($root['id']=>true), 'page_tokens'=>array(),
     'recursive'=>true===$recursive, 'folder_parents'=>array(),
     'assets'=>array(), 'deferred'=>array(),
     'folders'=>1, 'complete'=>false, 'last_request'=>'', 'blocked'=>'' );
   } else {
    if ( '' !== $state['blocked'] ) return self::error( $state['blocked'] );
    // Replayed page is readback only. Never append duplicates or rerun provider work.
    if ( hash_equals( $state['last_request'], hash( 'sha256', $cursor ) ) && ! $final_only ) return self::readback( $state, $scope_sha, $provider );
    if ( ! hash_equals( self::cursor( $state, $scope_sha ), $cursor ) ) return self::error( 'cursor_stale_or_foreign' );
   }
   if ( $state['revision'] >= self::MAX_REVISIONS ) return self::error( 'page_limit' );
   if ( $state['complete'] ) return self::readback( $state, $scope_sha, $provider );
   if ( $final_only ) return self::error( 'inventory_incomplete' );
   $next = self::advance( $state, $recursive, $provider ); if ( is_wp_error( $next ) ) return $next;
   $check = call_user_func( $provider, 'revalidate', $scope );
   if ( true !== $check ) return is_wp_error( $check ) ? $check : self::error( 'scope_changed' );
   if ( $next['expires_at'] <= time() ) return self::error( 'checkpoint_expired' );
   // Keep active large folders resumable. TTL is idle time between
   // successful bounded steps, never unlimited unattended authority.
   if(!isset($next['change_observation']))$next['expires_at']=time()+self::TTL;
   $next['revision']++; $next['last_request'] = hash( 'sha256', $cursor );
   $sealed = self::seal( $next, $scope_sha ); if ( is_wp_error( $sealed ) ) return $sealed;
   // Append-only intent precedes exact CAS. A failed CAS never claims completion.
   if ( ! class_exists( 'MAD4B_SCP_Audit' ) ) return self::error( 'audit_unavailable' );
   $audit = MAD4B_SCP_Audit::record( 'context/source-scan-plan', array( 'event'=>'diagnostic_checkpoint_intent',
    'scope_sha256'=>$scope_sha, 'generation'=>$next['generation'], 'revision'=>$next['revision'],
    'checkpoint_sha256'=>hash('sha256',$sealed), 'registry_mutation'=>false ) );
   if ( is_wp_error( $audit ) || ! $audit ) return self::error( 'audit_failed' );
   if ( ! MAD4B_SCP_Distributed_Lock::owns( $lock ) ) return self::error( 'checkpoint_lock_lost' );
   $saved = self::save( $name, $raw, $sealed );
   if(!is_wp_error($saved))self::save_ui_progress($scope,$next);
   return is_wp_error( $saved ) ? $saved : self::result( $next, $scope_sha );
  } finally { MAD4B_SCP_Distributed_Lock::release( $lock ); }
 }
 /** Legacy local SVG/drawing markup is not verified text evidence. */
 private static function legacy_visual_asset($asset): bool {
  if(!is_array($asset))return false;
  $mime=strtolower((string)($asset['mimeType']??$asset['mime_type']??''));
  $reason=(string)($asset['normalization_reason']??'');
  return ($mime==='image/svg+xml' && $reason==='markup_local')
    || ($mime==='application/vnd.google-apps.drawing' && $reason==='google_drawing_svg_export');
 }
 private static function quarantine_legacy_visual_assets(array $state): array {
  $kept=[];$deferred=is_array($state['deferred']??null)?$state['deferred']:[];
  $ids=[];
  foreach($deferred as $row)if(is_array($row)&&is_string($row['file_id']??null))$ids[$row['file_id']]=true;
  foreach($state['assets'] as $asset){
   if(!self::legacy_visual_asset($asset)){$kept[]=$asset;continue;}
   $id=$asset['file_id']??null;
   if(!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,255}$/D',$id))return $state;
   if(!isset($ids[$id])){
    $deferred[]=['file_id'=>$id,'title'=>(string)($asset['title']??''),
     'mime_type'=>strtolower((string)$asset['mimeType']),
     'normalization_reason'=>'visual_media_extraction_required','content_complete'=>false,
     'status'=>'deferred_review_required'];
    $ids[$id]=true;
   }
  }
  $state['assets']=$kept;$state['deferred']=$deferred;
  return $state;
 }
 private static function advance( array $state, $recursive, $provider ) {
  $state=self::quarantine_legacy_visual_assets($state);
  if ( $state['pending'] ) {
   $processed=0;
   do {
   $file = $state['pending'][0];
   // Content fetch is bounded to 16 MiB. Advertised larger binary files
   // are inventoried by verified Drive metadata, not downloaded into PHP.
   $binary_limit=class_exists('MAD4B_SCP_Google_Drive_Context',false)
    ? MAD4B_SCP_Google_Drive_Context::MAX_BINARY_BYTES : 16777216;
   $declared_size=(isset($file['size']) && ctype_digit((string)$file['size']))
    ? (int)$file['size'] : 0;
   $google_native=0===strpos((string)($file['mimeType']??''),'application/vnd.google-apps.');
   $metadata_only=$declared_size>$binary_limit && !$google_native;
   $asset=$metadata_only
    ? new WP_Error('mad4b_google_drive_binary_too_large',
       'File size exceeds the bounded scanner fetch limit.') : call_user_func( $provider, 'normalize', $file );
   // Distinguish a complete provider inventory from incomplete content
   // extraction. An oversized workbook is not allowed to prevent discovery
   // of other files or masquerade as an approved Context document.
   $defer_codes = array(
    'mad4b_context_spreadsheet_capacity',
    'mad4b_context_spreadsheet_row_invalid',
    'mad4b_context_spreadsheet_formula_uncached',
    'mad4b_context_spreadsheet_formula_error',
    'mad4b_context_spreadsheet_xml_invalid',
    'mad4b_context_spreadsheet_shared_string_invalid',
    'mad4b_context_archive_expanded_too_large',
    'mad4b_google_drive_binary_too_large',
    'mad4b_google_drive_export_too_large',
    'mad4b_context_spreadsheet_size_invalid'
   );
   $deferred_reason = '';
   if ( is_wp_error( $asset ) ) {
    if ( in_array( $asset->get_error_code(), $defer_codes, true ) )
     $deferred_reason = (string) $asset->get_error_code();
    else return $asset; // Provider/network/scope failure is never treated as indexed.
   } elseif ( is_array( $asset ) && empty( $asset['content_complete'] ) )
    $deferred_reason = sanitize_key((string)($asset['normalization_reason']??'content_incomplete'));
   if ( '' !== $deferred_reason ) {
    if ( ! is_string($file['id']??null) || !preg_match('/^[A-Za-z0-9_-]{1,255}$/D',$file['id']) )
     return self::error('deferred_file_identity_invalid');
    $state['deferred'][]=array(
     'file_id'=>$file['id'], 'title'=>mb_substr((string)($file['name']??''),0,250),
     'mime_type'=>substr((string)($file['mimeType']??''),0,191),
     'normalization_reason'=>$deferred_reason, 'content_complete'=>false,
     'status'=>'deferred_review_required'
    );
    array_shift($state['pending']);
   } else {
    if ( ! is_array( $asset ) || true !== ( $asset['content_complete'] ?? false )
     || ! preg_match('/^[a-f0-9]{64}$/D', (string)($asset['content_hash']??'')) )
     return self::error('file_normalization_incomplete');
    if ( $file['id'] !== ($asset['file_id']??'') ) return self::error('file_identity_changed');
    $state['assets'][]=$asset; array_shift($state['pending']);
    $state=self::quarantine_legacy_visual_assets($state);
   }
   ++$processed;
   if(!$metadata_only||$processed>=self::MAX_METADATA_FILES_PER_STEP)break;
   } while (!empty($state['pending']));
  } elseif ( $state['queue'] ) {
   $folder = $state['queue'][0];
   $page = call_user_func( $provider, 'list', $folder ); if ( is_wp_error( $page ) ) return $page;
   if ( ! is_array( $page ) || ! is_array( $page['files']??null ) || count( $page['files'] ) > 25
    || ! is_string( $page['nextPageToken']??'' ) || ! empty( $page['incompleteSearch'] ) ) return self::error( 'provider_page_invalid' );
   $token = $page['nextPageToken']??'';
   if ( '' !== $token && ( strlen($token)>2048 || isset($state['page_tokens'][$folder['id'].'|'.$token]) ) ) return self::error( 'page_token_repeated' );
   if ( '' !== $token ) $state['page_tokens'][$folder['id'].'|'.$token]=true;
   foreach ( $page['files'] as $file ) {
    $id = is_array($file) ? ($file['id']??'') : '';
    if ( ! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{1,255}$/D',$id) || isset($state['seen'][$id])
     || ! in_array($folder['id'], $file['parents']??array(), true) ) return self::error( 'duplicate_or_foreign_file' );
    $state['seen'][$id]=true; $file['path']=$folder['path'].'/'.($file['name']??$id);
    if ( 'application/vnd.google-apps.folder' === ($file['mimeType']??'') ) {
     if ( ! $recursive ) continue;
     if ( $folder['depth'] >= 8 || ++$state['folders'] > 120 ) return self::error( 'folder_limit' );
     $state['folder_parents'][$id]=$folder['id'];
     $state['queue'][]=array('id'=>$id,'path'=>$file['path'],'depth'=>$folder['depth']+1,'token'=>'');
    } else {
     if ( 'application/vnd.google-apps.shortcut' === ($file['mimeType']??'') ) return self::error( 'shortcut_scope_review_required' );
     if ( count($state['assets'])+count($state['pending'])+count((array)($state['deferred']??array())) >= self::MAX_WORK_ITEMS ) return self::error( 'file_limit' );
     $state['pending'][]=$file;
    }
   }
   if ( '' === $token ) array_shift($state['queue']); else $state['queue'][0]['token']=$token;
  }
  if ( ! $state['pending'] && ! $state['queue'] ) {
   $verified=call_user_func($provider,'verify',$state);
   if(is_array($verified)&&($verified['contract']??null)==='mad4b.drive-change-observation-continuation.v1'
    &&($verified['origin_sha256']??null)===hash('sha256',$state['change_token'])
    &&is_string($verified['next_token']??null)&&$verified['next_token']!==''
    &&is_int($verified['observed_page_count']??null)
    &&$verified['observed_page_count']>(int)($state['change_observation']['observed_page_count']??0)){
    // Diagnostic state only, under the original sealed CAS and scope revalidation.
    $state['change_observation']=$verified;
    return $state;
   }
   if ( true !== $verified ) return is_wp_error($verified)?$verified:self::error('provider_changed');
   if(isset($state['change_observation']))return self::error('change_observation_incomplete');
   $state['complete']=true; $state['completed_at']=gmdate('c');
  }
  return $state;
 }
 private static function readback( array $state, $scope_sha, $provider ) {
  if ( $state['complete'] ) {
   $verified=call_user_func($provider,'verify',$state);
   if ( true !== $verified ) return is_wp_error($verified)?$verified:self::error('provider_changed');
  }
  $valid=call_user_func($provider,'revalidate',array());
  if ( true !== $valid ) return is_wp_error($valid)?$valid:self::error('scope_changed');
  return self::result($state,$scope_sha);
 }
 /**
  * Strictly metadata-only routing for fully inventoried but unnormalized Drive
  * files. The result is a risk/discovery hint, never a permission to publish.
  * A rights decision always needs original provenance and review evidence.
  */
 public static function deferred_intake_triage(array $rows) {
  $counts=[];$reasons=[];$visual=0;
  foreach($rows as $row) {
   if(!is_array($row))continue;
   $mime=strtolower(trim((string)($row['mime_type']??$row['mimeType']??'')));
   $reason=sanitize_key((string)($row['normalization_reason']??'unknown'));
   $routes='specialist_extractor_review';
   if($mime==='image/svg+xml'||$mime==='application/vnd.google-apps.drawing'){$routes='svg_safety_rights_and_semantics';++$visual;}
   elseif(0===strpos($mime,'image/')){$routes='image_rights_and_destination_accuracy';++$visual;}
   elseif(0===strpos($mime,'font/') || 0===strpos($mime,'application/x-font-')
       || in_array($mime,['application/font-woff','application/vnd.ms-fontobject'],true))
       $routes='font_licensing_and_distribution';
   elseif(in_array($mime,['application/zip','application/x-zip-compressed',
         'application/x-tar','application/gzip','application/x-rar-compressed'],true))
       $routes='archive_expansion_and_rights';
   elseif($mime==='application/vnd.google-apps.spreadsheet'
       ||in_array($mime,['text/csv','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],true))
       $routes='bounded_structured_dataset_review';
   elseif(false!==strpos($mime,'executable')||false!==strpos($mime,'msdos')
       ||in_array($mime,['application/x-msdownload','application/x-dosexec'],true))
       $routes='executable_quarantine';
   $counts[$routes]=($counts[$routes]??0)+1;
   $reasons[$reason]=($reasons[$reason]??0)+1;
  }
  ksort($counts,SORT_STRING);ksort($reasons,SORT_STRING);
  return ['contract'=>'mad4b.scan-deferred-intake-triage.v1',
   'source_metadata_only'=>true,'asset_count'=>array_sum($counts),
   'visual_count'=>$visual,'nonvisual_count'=>array_sum($counts)-$visual,
   'intake_routes'=>$counts,'normalization_reasons'=>$reasons,
   'automatic_approval_count'=>0,'published_count'=>0,
   'requires_original_rights_and_source_evidence'=>true,
   'context_registry_mutated'=>false,'media_registry_mutated'=>false];
 }

 private static function result( array $state, $scope_sha ) {
  $state=self::quarantine_legacy_visual_assets($state);
  $deferred=is_array($state['deferred']??null)?$state['deferred']:array();
  $inventory_complete=!empty($state['complete']);
  $all_normalized=$inventory_complete && !$deferred;
  return array( 'contract'=>self::CONTRACT, 'scan_generation'=>hash('sha256',self::CONTRACT.'|'.$state['generation']),
   'started_at'=>$state['started_at'], 'completed_at'=>$state['completed_at'],
   'complete'=>$all_normalized, 'inventory_complete'=>$inventory_complete,
   'truncated'=>!$all_normalized,
   'partial_scan_requires_complete_rescan'=>!$all_normalized,
   'truncation_reasons'=>!$inventory_complete?array(isset($state['change_observation'])?'change_observation_pending':'scan_page_pending')
     : ($deferred?array('file_normalization_deferred'):array()),
   'deferred_files'=>$deferred,'deferred_count'=>count($deferred),
   'deferred_intake_triage'=>self::deferred_intake_triage($deferred),
   'assets'=>$state['assets'], 'asset_count'=>count($state['assets']),
   'scan_cursor'=>self::cursor($state,$scope_sha), 'expires_at'=>$state['expires_at'],
   'checkpoint_revision'=>$state['revision'], 'registry_mutation_performed'=>false,
   'change_observation_pending'=>isset($state['change_observation']),
   'observed_change_pages'=>(int)($state['change_observation']['observed_page_count']??0),
   'next_action'=>$inventory_complete?($deferred?'review_deferred_and_apply_verified_subset':'prepare_exact_source_scan_apply'):'continue_with_scan_cursor' );
 }
}
