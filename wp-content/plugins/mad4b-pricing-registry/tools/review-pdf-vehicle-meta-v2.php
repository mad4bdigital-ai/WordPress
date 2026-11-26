<?php
/** Non-authorizing, exact before-image review of the corrected PDF source metadata. */
defined('ABSPATH')&&defined('WP_CLI')&&WP_CLI||exit(2);
final class MAD4B_Transport_PDF_Meta_Review_V2 {
 const FIELD='_mad4b_transfer_pdf_2026_raw_vehicles';
 const SHA_FIELD='_mad4b_transfer_pdf_2026_sha256';
 const KEY_FIELD='_mad4b_transfer_pdf_2026_source_key';
 const PROVIDER_FIELD='_mad4b_transfer_pdf_2026_provider_id';
 const LANG_FIELD='_mad4b_transfer_pdf_2026_editorial_language';
 public static function ids($raw):array {
  if(is_string($raw)){ $d=json_decode($raw,true);$raw=is_array($d)?$d:preg_split('/[,|]/',$raw); }
  return array_values(array_unique(array_map('intval',array_filter(is_array($raw)?$raw:[],static fn($x)=>is_scalar($x)&&ctype_digit((string)$x)&&(int)$x>0))));
 }
 public static function classify($actual,array $expected):string {
  if(!is_array($actual)||array_diff_key($actual,$expected)||array_diff_key($expected,$actual))return 'conflict';
  $normalize=static function($r){foreach($r as &$v){if($v===null||$v==='')$v=null;elseif(!is_bool($v)&&is_numeric($v))$v=(float)$v;}unset($v);ksort($r);return $r;};
  $a=$normalize($actual);$e=$normalize($expected);
  if($a===$e)return 'correct';
  $old=$e;[$old['hiace'],$old['luxury_7_seats']]=[$old['luxury_7_seats'],$old['hiace']];
  return $a===$old?'reversed':'conflict';
 }
 public static function review(array $source):array {
  if(!is_callable(['MAD4B_SCP_Site_Profile','site_urls_match_enrollment'])||!MAD4B_SCP_Site_Profile::site_urls_match_enrollment())throw new RuntimeException('site_not_enrolled');
  if($source!==(require dirname(__DIR__).'/data/transport-pdf-2026-localized.php'))throw new RuntimeException('bundled_source_content_mismatch');
  $sha=$source['source_sha256']??'';
  if($sha!=='c3bde2be4ac89f1b7b9671720b552d39646c93ea9fa5a786fe2a9bde8f1644cd')throw new RuntimeException('source_identity_mismatch');
  $expected=[];foreach($source['rows'] as $row)if($row['city']==='Cairo'){$key=$row['source_key'];if(isset($expected[$key]))throw new RuntimeException('duplicate_source_key');$expected[$key]=$row['vehicle_rates_unverified'];}
  if(count($expected)!==13)throw new RuntimeException('source_coverage_mismatch');
  $site=['site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>home_url('/'),'environment'=>wp_get_environment_type()];
  $query=['post_status'=>['draft','publish','pending','private'],'posts_per_page'=>-1,'fields'=>'ids','suppress_filters'=>true,'no_found_rows'=>true,'orderby'=>'ID','order'=>'ASC'];
  $entries=[];$seen=[];$issues=[];$affected=[];$languages=[];
  // Discover both claimed source rows and matching source keys, so a wrong
  // document hash cannot silently hide an otherwise relevant candidate.
  $ids=get_posts(array_replace($query,['post_type'=>'transportations','posts_per_page'=>2049,
   'meta_query'=>['relation'=>'OR',
    ['key'=>self::SHA_FIELD,'value'=>$sha],
    ['key'=>self::KEY_FIELD,'value'=>array_keys($expected),'compare'=>'IN']]]));
  if(count($ids)>2048)throw new RuntimeException('source_review_scope_limit');
  foreach(array_unique($ids) as $id){
   $key=get_post_meta($id,self::KEY_FIELD,true);
   if(!is_string($key)||!isset($expected[$key])){
    // A claimed PDF row with an unknown key is not a verified non-Cairo row.
    $known=array_column($source['rows'],'source_key');
    if(!is_string($key)||!in_array($key,$known,true))$issues[]=['post_id'=>$id,'issue'=>'unknown_source_key'];
    continue;
   }
   $lang=get_post_meta($id,self::LANG_FIELD,true);
   $identity_valid=is_string($lang)&&$lang!=='';
   foreach([self::KEY_FIELD=>$key,self::LANG_FIELD=>$lang,self::SHA_FIELD=>$sha,self::PROVIDER_FIELD=>'self'] as $field=>$value){
    if(!is_string($value)||get_post_meta($id,$field,false)!==[$value])$identity_valid=false;
   }
   if(!$identity_valid){$issues[]=['post_id'=>$id,'issue'=>'source_identity_conflict'];continue;}
   $wpml=apply_filters('wpml_post_language_details',null,$id);
   $identity=$key.'|'.$lang;
   if($lang===''||!is_array($wpml)||($wpml['language_code']??null)!==$lang||isset($seen[$identity]))$issues[]=['post_id'=>$id,'issue'=>'translation_identity'];
   $seen[$identity]=true;$languages[$lang]=true;
   $values=get_post_meta($id,self::FIELD,false);$before=count($values)===1?$values[0]:null;
   $state=self::classify($before,$expected[$key]);$after=$before;
   if($state==='reversed'){[$after['hiace'],$after['luxury_7_seats']]=[$after['luxury_7_seats'],$after['hiace']];$affected[(int)$id]=true;}
   if($state==='conflict')$issues[]=['post_id'=>$id,'issue'=>'exact_source_meta_conflict'];
   $entries[]=['post_id'=>(int)$id,'source_key'=>$key,'language'=>$lang,'post_status'=>get_post_status($id),'state'=>$state,'before'=>$before,'after'=>$after,'before_sha256'=>hash('sha256',serialize($before))];
  }
  foreach(array_keys($expected) as $key)foreach(array_keys($languages) as $lang)if(!isset($seen[$key.'|'.$lang]))$issues[]=['source_key'=>$key,'language'=>$lang,'issue'=>'missing_translation'];
  $active=apply_filters('wpml_active_languages',null,['skip_missing'=>0]);
  if(!is_array($active)||!$active||array_diff(array_keys($active),array_keys($languages))||array_diff(array_keys($languages),array_keys($active)))$issues[]=['issue'=>'active_language_scope_unverified'];
  $transport=[];foreach(get_posts($query+['post_type'=>'transport-rates']) as $id)if(isset($affected[(int)get_post_meta($id,'source_post_id',true)]))$transport[]=(int)$id;
  $tour=[];foreach(get_posts($query+['post_type'=>'tour-rates']) as $id){
   $links=self::ids(get_post_meta($id,'related_transportations_id',true));
   $stages=get_post_meta($id,'_mad4b_transport_stages_v1',true);
   foreach(is_array($stages)?$stages:[] as $s)if(is_array($s))$links=array_merge($links,self::ids($s['transport_ids']??[]));
   $lines=get_post_meta($id,'_mad4b_transport_component_cost_inputs_v1',true);
   foreach(is_array($lines)?$lines:[] as $line)if(is_array($line))$links=array_merge($links,self::ids([$line['transportation_id']??0]));
   if(array_intersect($links,array_keys($affected)))$tour[]=(int)$id;
  }
  $plan=['contract'=>'mad4b.transport-pdf-meta-review.v2','site'=>$site,'source_sha256'=>$sha,'field'=>self::FIELD,'entries'=>$entries,'issues'=>$issues,'transport_rate_refs'=>$transport,'tour_rate_refs'=>$tour,'reference_scope'=>'explicit_native_post_meta_only','authorizing'=>false,'mutation_performed'=>false];
  $plan['review_sha256']=hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  return $plan;
 }
 /**
  * Physical storage observation, not an executor or an authorization.
  * Never deserialize arbitrary database bytes. The typed WP observation must
  * round-trip byte-for-byte to the single raw row before evidence is emitted.
  */
 public static function storage_row_evidence(array $entry,array $rows):array {
  $id=$entry['post_id']??null;
  if(!is_int($id)||$id<1||($entry['state']??null)!=='reversed'||count($rows)!==1)
   throw new RuntimeException('storage_exact_row_required');
  $row=$rows[0];
  if(!is_array($row)||!ctype_digit((string)($row['meta_id']??''))||
     (int)$row['meta_id']<1||(string)($row['post_id']??'')!==(string)$id||
     ($row['meta_key']??null)!==self::FIELD||!is_string($row['meta_value']??null))
   throw new RuntimeException('storage_scope_mismatch');
  $before=$entry['before']??null;$after=$entry['after']??null;
  if(!is_array($before)||!is_array($after)||count($before)!==5||
     !array_key_exists('hiace',$before)||!array_key_exists('luxury_7_seats',$before))
   throw new RuntimeException('storage_array_contract_invalid');
  $source=require dirname(__DIR__).'/data/transport-pdf-2026-localized.php';
  $expected=null;
  foreach($source['rows'] as $candidate)
   if($candidate['city']==='Cairo'&&$candidate['source_key']===($entry['source_key']??null))
    $expected=$candidate['vehicle_rates_unverified'];
  if($expected===null||self::classify($before,$expected)!=='reversed')
   throw new RuntimeException('storage_source_preimage_unverified');
  foreach($before as $v)if($v!==null&&!is_string($v)&&!is_int($v)&&!is_float($v))
   throw new RuntimeException('storage_scalar_cells_required');
  $swapped=$before;
  [$swapped['hiace'],$swapped['luxury_7_seats']]=[$swapped['luxury_7_seats'],$swapped['hiace']];
  if($after!==$swapped||self::classify($after,$expected)!=='correct')
   throw new RuntimeException('storage_postimage_not_exact_swap');
  $raw=$row['meta_value'];$next=serialize($after);
  if(strlen($raw)>4096||strlen($next)>4096||$raw!==serialize($before)||
     hash('sha256',$raw)!==($entry['before_sha256']??null)||$raw===$next)
   throw new RuntimeException('storage_raw_preimage_mismatch');
  return ['resource_type'=>'wordpress.post','resource_id'=>(string)$id,
   'post_type'=>'transportations','meta_id'=>(int)$row['meta_id'],'meta_key'=>self::FIELD,
   'source_key'=>$entry['source_key'],'language'=>$entry['language'],
   'storage_encoding'=>'php.serialized.scalar-map.v1',
   'before_raw_sha256'=>hash('sha256',$raw),'after_raw_sha256'=>hash('sha256',$next),
   'rollback_expected_raw_sha256'=>hash('sha256',$next),
   'rollback_restore_raw_sha256'=>hash('sha256',$raw),
   'authorizing'=>false,'mutation_performed'=>false];
 }
 public static function review_storage():array {
  global $wpdb;
  $source=require dirname(__DIR__).'/data/transport-pdf-2026-localized.php';
  $review=self::review($source);$rows=[];$issues=$review['issues'];
  foreach($review['entries'] as $entry){
   if($entry['state']!=='reversed')continue;
   $raw=$wpdb->get_results($wpdb->prepare(
    "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id",
    $entry['post_id'],self::FIELD),ARRAY_A);
   try{$rows[]=self::storage_row_evidence($entry,is_array($raw)?$raw:[]);}
   catch(RuntimeException $e){$issues[]=['post_id'=>$entry['post_id'],'issue'=>$e->getMessage()];}
  }
  // A second logical observation detects concurrent scope or content drift.
  if(self::review($source)['review_sha256']!==$review['review_sha256'])
   $issues[]=['issue'=>'logical_review_changed_during_storage_observation'];
  $out=['contract'=>'mad4b.transport-pdf-meta-storage-review.v1',
   'site'=>$review['site'],'source_sha256'=>$review['source_sha256'],
   'logical_review_sha256'=>$review['review_sha256'],'rows'=>$rows,'issues'=>$issues,
   'reference_scope'=>$review['reference_scope'],
   'transport_rate_refs'=>$review['transport_rate_refs'],'tour_rate_refs'=>$review['tour_rate_refs'],
   'independent_readback_required'=>true,'atomic_snapshot_verified'=>false,
   'commercial_write_provider_qualified'=>false,'authorizing'=>false,'mutation_performed'=>false];
  $out['storage_review_sha256']=hash('sha256',wp_json_encode($out,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  return $out;
 }

 /** Read-only provider qualification input; does not produce an apply plan.
  * The existing scalar CAS manifest is deliberately not reused.
  */
 public static function provider_review():array {
  $review=self::review_storage();
  $physical=is_callable(['MAD4B_SCP_Schema','wordpress_typed_storage_status'])
   ?MAD4B_SCP_Schema::wordpress_typed_storage_status():null;
  $blockers=['EXACT_COMMERCIAL_PROVIDER_NOT_ADMITTED','INDEPENDENT_ORIGINAL313_REQUIRED',
   'ATOMIC_LIVE_SNAPSHOT_NOT_VERIFIED','COMPLETE_DEPENDENCY_SCOPE_NOT_VERIFIED'];
  if($review['issues'])$blockers[]='SOURCE_REVIEW_CONFLICT';
  if(!is_array($physical)||($physical['ready']??false)!==true||
     ($physical['contract']??null)!=='mad4b.wordpress-typed-storage-observation.v1'||
     ($physical['authorizing']??null)!==false||
     !preg_match('/^[a-f0-9]{64}$/D',(string)($physical['observation_sha256']??'')))
   $blockers[]='NATIVE_STORAGE_OBSERVATION_UNAVAILABLE';
  $out=['contract'=>'mad4b.transport-pdf-commercial-provider-review.v1',
   'site'=>$review['site'],'source_sha256'=>$review['source_sha256'],
   'storage_review_sha256'=>$review['storage_review_sha256'],
   'physical_storage_observation_sha256'=>$physical['observation_sha256']??null,
   'candidate_count'=>count($review['rows']),'issues'=>$review['issues'],
   'dependency_reference_scope'=>$review['reference_scope'],
   'transport_rate_refs'=>$review['transport_rate_refs'],'tour_rate_refs'=>$review['tour_rate_refs'],
   'blockers'=>$blockers,'provider_ready'=>false,'execution_eligible'=>false,
   'authorizing'=>false,'mutation_performed'=>false];
  $out['provider_review_sha256']=hash('sha256',wp_json_encode($out,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  return $out;
 }

 /** Compare a previously observed exact review with a fresh independent
  * physical and logical read. No signing, writes, cache invalidation or
  * authority; the prior review digest is NOT a trusted execution receipt.
  */
 public static function observe_outcome(array $prior,string $direction):array {
  global $wpdb;
  if(!in_array($direction,['postimage','rollback'],true))throw new RuntimeException('outcome_direction_invalid');
  $digest=$prior['storage_review_sha256']??null;
  unset($prior['storage_review_sha256']);
  if(!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest)||
     !hash_equals($digest,hash('sha256',wp_json_encode($prior,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)))||
     ($prior['contract']??null)!=='mad4b.transport-pdf-meta-storage-review.v1'||
     ($prior['authorizing']??null)!==false||($prior['mutation_performed']??null)!==false||
     ($prior['issues']??null)!==[]||!is_array($prior['rows']??null)||!$prior['rows']||count($prior['rows'])>2048)
   throw new RuntimeException('outcome_prior_review_invalid');
  $source=require dirname(__DIR__).'/data/transport-pdf-2026-localized.php';
  $current=self::review($source);
  if($current['site']!==($prior['site']??null)||$current['source_sha256']!==($prior['source_sha256']??null))
   throw new RuntimeException('outcome_site_or_source_changed');
  $entries=[];foreach($current['entries'] as $e)$entries[$e['post_id']]=$e;
  $observations=[];$issues=$current['issues'];$seen=[];
  foreach($prior['rows'] as $r){
   $id=$r['resource_id']??null;$mid=$r['meta_id']??null;
   if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||!is_int($mid)||$mid<1||
      isset($seen[$id])||($r['resource_type']??null)!=='wordpress.post'||
      ($r['post_type']??null)!=='transportations'||($r['meta_key']??null)!==self::FIELD||
      ($r['storage_encoding']??null)!=='php.serialized.scalar-map.v1'||
      ($r['authorizing']??null)!==false||($r['mutation_performed']??null)!==false||
      !preg_match('/^[a-f0-9]{64}$/D',(string)($r['before_raw_sha256']??''))||
      !preg_match('/^[a-f0-9]{64}$/D',(string)($r['after_raw_sha256']??''))||
      $r['before_raw_sha256']===$r['after_raw_sha256']||
      ($r['rollback_expected_raw_sha256']??null)!==$r['after_raw_sha256']||
      ($r['rollback_restore_raw_sha256']??null)!==$r['before_raw_sha256'])
    throw new RuntimeException('outcome_prior_row_invalid');
   $seen[$id]=true;$entry=$entries[(int)$id]??null;
   $want=$direction==='postimage'?'correct':'reversed';
   $expected=$direction==='postimage'?$r['after_raw_sha256']:$r['before_raw_sha256'];
   $raw=$wpdb->get_results($wpdb->prepare(
    "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id",
    (int)$id,self::FIELD),ARRAY_A);
   $observed=null;$ok=false;
   if(is_array($raw)&&count($raw)===1&&is_string($raw[0]['meta_value']??null)){
    $row=$raw[0];$bytes=$row['meta_value'];$observed=hash('sha256',$bytes);
    $ok=(string)($row['meta_id']??'')===(string)$mid&&(string)($row['post_id']??'')===$id&&
     ($row['meta_key']??null)===self::FIELD&&is_array($entry)&&
     $entry['source_key']===($r['source_key']??null)&&$entry['language']===($r['language']??null)&&
     $entry['state']===$want&&serialize($entry['before'])===$bytes&&hash_equals($expected,$observed);
   }
   if(!$ok)$issues[]=['post_id'=>(int)$id,'issue'=>'outcome_exact_row_or_readback_mismatch'];
   $observations[]=['resource_id'=>$id,'meta_id'=>$mid,'expected_raw_sha256'=>$expected,
    'observed_raw_sha256'=>$observed,'matched'=>$ok];
  }
  // A whole-review comparison is a drift detector, not a locked snapshot.
  if(self::review($source)['review_sha256']!==$current['review_sha256'])
   $issues[]=['issue'=>'outcome_logical_review_changed'];
  $out=['contract'=>'mad4b.transport-pdf-outcome-observation.v1','site'=>$current['site'],
   'source_sha256'=>$current['source_sha256'],'prior_storage_review_sha256'=>$digest,
   'direction'=>$direction,'rows'=>$observations,'issues'=>$issues,
   'exact_observed_rows_match'=>!$issues,'atomic_snapshot_verified'=>false,
   'original_313_signed'=>false,'independent_provider_receipt_verified'=>false,
   'authorizing'=>false,'mutation_performed'=>false];
  $out['observation_sha256']=hash('sha256',wp_json_encode($out,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  return $out;
 }

}
