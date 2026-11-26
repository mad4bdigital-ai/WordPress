<?php
define('ABSPATH',__DIR__);define('WP_CLI',true);
require dirname(__DIR__).'/tools/review-pdf-vehicle-meta-v2.php';
$c=MAD4B_Transport_PDF_Meta_Review_V2::class;
function ck($a,$label){if(!$a)throw new RuntimeException($label);echo "PASS $label\n";}
$e=['hiace'=>1600,'luxury_7_seats'=>1400,'limousine'=>1300,'coaster'=>2600,'bus'=>4650];
ck($c::classify($e,$e)==='correct','correct exact row');
$x=$e;[$x['hiace'],$x['luxury_7_seats']]=[$x['luxury_7_seats'],$x['hiace']];
ck($c::classify($x,$e)==='reversed','inverted exact row');
$x['bus']=1;ck($c::classify($x,$e)==='conflict','unrelated cell drift');
$x=$e;unset($x['hiace']);ck($c::classify($x,$e)==='conflict','missing field');
$x=$e;$x['extra']=1;ck($c::classify($x,$e)==='conflict','extra field');
$e['luxury_7_seats']=null;$x=$e;$x['luxury_7_seats']='';ck($c::classify($x,$e)==='correct','blank remains unavailable');
$x['luxury_7_seats']=0;ck($c::classify($x,$e)==='conflict','zero not missing');
ck($c::ids('[12,13,12]')===[12,13],'JSON link normalization');
ck($c::ids('12|13')===[12,13],'pipe link normalization');
ck($c::ids(['12','bad',0,13])===[12,13],'strict positive link normalization');
final class MAD4B_SCP_Site_Profile {
 static function site_urls_match_enrollment(){return $GLOBALS['enrolled'];}
 static function site_uuid(){return 'fixture-uuid';}
}
function home_url($p){return 'https://fixture.invalid'.$p;}
function wp_get_environment_type(){return 'staging';}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_posts($q){if($q['post_type']==='transportations')$GLOBALS['source_query']=$q;return $GLOBALS['by_type'][$q['post_type']]??[];}
function get_post_meta($id,$key,$single=true){$v=$GLOBALS['meta'][$id][$key]??'';return $single?$v:(($key===MAD4B_Transport_PDF_Meta_Review_V2::FIELD&&isset($GLOBALS['duplicate'][$id])||isset($GLOBALS['identity_duplicate'][$id][$key]))?[$v,$v]:[$v]);}
function get_post_status($id){return 'draft';}
function apply_filters($name,$v,...$args){
 if($name==='wpml_active_languages')return ['en'=>[]];
 if($name==='wpml_post_language_details')return ['language_code'=>'en'];
 return $v;
}
$GLOBALS['enrolled']=true;$GLOBALS['by_type']=['transportations'=>[],'transport-rates'=>[700],'tour-rates'=>[800,801,802,803]];
$source=require dirname(__DIR__).'/data/transport-pdf-2026-localized.php';
$i=100;
foreach($source['rows'] as $row){
 if($row['city']!=='Cairo')continue;
 $i++;$GLOBALS['by_type']['transportations'][]=$i;
 $v=$row['vehicle_rates_unverified'];[$v['hiace'],$v['luxury_7_seats']]=[$v['luxury_7_seats'],$v['hiace']];
 $GLOBALS['meta'][$i]=[$c::FIELD=>$v,$c::KEY_FIELD=>$row['source_key'],$c::LANG_FIELD=>'en',$c::SHA_FIELD=>$source['source_sha256'],$c::PROVIDER_FIELD=>'self'];
}
$GLOBALS['meta'][700]=['source_post_id'=>101];
$GLOBALS['meta'][800]=['related_transportations_id'=>'101|999'];
$GLOBALS['meta'][801]=['_mad4b_transport_stages_v1'=>[['transport_ids'=>[102]]]];
$GLOBALS['meta'][802]=['_mad4b_transport_component_cost_inputs_v1'=>[['transportation_id'=>103]]];
$GLOBALS['meta'][803]=['related_transportations_id'=>[999]];
$p=$c::review($source);
ck(count($p['entries'])===13&&!$p['issues']&&!$p['authorizing']&&!$p['mutation_performed'],'complete exact scoped preview');
ck($p['transport_rate_refs']===[700]&&$p['tour_rate_refs']===[800,801,802],'all three original tour reference forms');
ck($p['review_sha256']===$c::review($source)['review_sha256'],'deterministic review digest');
ck($p['entries'][0]['before']['bus']===$p['entries'][0]['after']['bus']&&$p['entries'][0]['before']['hiace']===$p['entries'][0]['after']['luxury_7_seats'],'only two columns exchanged');
$GLOBALS['duplicate'][101]=true;$p=$c::review($source);
ck($p['entries'][0]['state']==='conflict'&&count($p['issues'])===1,'duplicate raw metadata rejected');
$GLOBALS['duplicate']=[];$GLOBALS['meta'][101][$c::LANG_FIELD]='es';
$p=$c::review($source);ck(count($p['issues'])>0,'language mismatch detected');
$GLOBALS['enrolled']=false;
try{$c::review($source);throw new LogicException('accepted unenrolled site');}catch(RuntimeException $e){ck($e->getMessage()==='site_not_enrolled','unenrolled site rejected');}
$GLOBALS['enrolled']=true;$GLOBALS['meta'][101][$c::LANG_FIELD]='en';
$p=$c::review($source);$entry=$p['entries'][0];
$raw=['meta_id'=>'901','post_id'=>'101','meta_key'=>$c::FIELD,'meta_value'=>serialize($entry['before'])];
$storage=$c::storage_row_evidence($entry,[$raw]);
ck($storage['meta_id']===901&&$storage['before_raw_sha256']===$entry['before_sha256']&&$storage['after_raw_sha256']===hash('sha256',serialize($entry['after'])),'physical row exact digests');
ck($storage['rollback_expected_raw_sha256']===$storage['after_raw_sha256']&&$storage['rollback_restore_raw_sha256']===$storage['before_raw_sha256']&&!$storage['authorizing'],'rollback comparison bound, not granted');
function reject_storage($entry,$rows,$label){try{MAD4B_Transport_PDF_Meta_Review_V2::storage_row_evidence($entry,$rows);throw new LogicException('unexpected acceptance');}catch(RuntimeException $e){ck(true,$label);}}
reject_storage($entry,[$raw,$raw],'duplicate storage rows rejected');
$x=$raw;$x['meta_key']='rate_title';reject_storage($entry,[$x],'different field rejected');
$x=$raw;$x['post_id']='102';reject_storage($entry,[$x],'different post rejected');
$x=$raw;$x['meta_value'].=' ';reject_storage($entry,[$x],'noncanonical physical bytes rejected');
$x=$entry;$x['after']['bus']=1;reject_storage($x,[$raw],'unrelated postimage mutation rejected');
$x=$entry;$x['source_key']='Cairo:2';reject_storage($x,[$raw],'different document row rejected');
$x=$entry;$x['before_sha256']=str_repeat('0',64);reject_storage($x,[$raw],'stale preimage digest rejected');
$x=$source;$x['rows'][0]['vehicle_rates_unverified']['bus']=1;
try{$c::review($x);throw new LogicException('accepted untrusted source');}catch(RuntimeException $e){ck($e->getMessage()==='bundled_source_content_mismatch','same SHA claim cannot replace bundled source');}
define('ARRAY_A','ARRAY_A');
class FixtureDB {
 public $postmeta='wp_postmeta';
 function prepare($sql,$id,$key){return [$id,$key];}
 function get_results($q,$mode){
  [$id,$key]=$q;$v=$GLOBALS['meta'][$id][$key];
  return [['meta_id'=>(string)($id+800),'post_id'=>(string)$id,'meta_key'=>$key,'meta_value'=>serialize($v)]];
 }
}
$GLOBALS['wpdb']=new FixtureDB();
$obs=$c::review_storage();
ck(count($obs['rows'])===13&&!$obs['issues']&&!$obs['atomic_snapshot_verified']&&!$obs['commercial_write_provider_qualified']&&!$obs['authorizing'],'full storage review remains non-authorizing');
ck($obs['storage_review_sha256']===$c::review_storage()['storage_review_sha256'],'storage review deterministic');
class DriftDB extends FixtureDB {
 function get_results($q,$mode){$rows=parent::get_results($q,$mode);if($q[0]===101)$rows[0]['meta_value'].=' ';return $rows;}
}
$GLOBALS['wpdb']=new DriftDB();$obs=$c::review_storage();
ck(count($obs['rows'])===12&&$obs['issues']===[['post_id'=>101,'issue'=>'storage_raw_preimage_mismatch']],'raw readback drift reported without certification');
class ConcurrentDB extends FixtureDB {
 function get_results($q,$mode){$rows=parent::get_results($q,$mode);if($q[0]===101)$GLOBALS['meta'][101][MAD4B_Transport_PDF_Meta_Review_V2::FIELD]['bus']=1;return $rows;}
}
$GLOBALS['wpdb']=new ConcurrentDB();$obs=$c::review_storage();
ck(in_array(['issue'=>'logical_review_changed_during_storage_observation'],$obs['issues'],true)&&!$obs['atomic_snapshot_verified'],'concurrent logical changes reported');

$GLOBALS['meta'][101][$c::FIELD]['bus']=$entry['before']['bus'];
$GLOBALS['wpdb']=new FixtureDB();
$GLOBALS['meta'][101][$c::SHA_FIELD]=str_repeat('0',64);
$p=$c::review($source);
ck(count($p['entries'])===12&&in_array(['post_id'=>101,'issue'=>'source_identity_conflict'],$p['issues'],true),'wrong document identity visible');
$GLOBALS['meta'][101][$c::SHA_FIELD]=$source['source_sha256'];
$GLOBALS['meta'][101][$c::PROVIDER_FIELD]='supplier';
$p=$c::review($source);
ck(count($p['entries'])===12&&in_array(['post_id'=>101,'issue'=>'source_identity_conflict'],$p['issues'],true),'foreign provider excluded and reported');
$GLOBALS['meta'][101][$c::PROVIDER_FIELD]='self';
$GLOBALS['identity_duplicate'][101][$c::KEY_FIELD]=true;
$p=$c::review($source);
ck(count($p['entries'])===12&&in_array(['post_id'=>101,'issue'=>'source_identity_conflict'],$p['issues'],true),'duplicate source identity rejected');
unset($GLOBALS['identity_duplicate']);
$provider=$c::provider_review();
ck($provider['candidate_count']===13&&!$provider['issues']&&!$provider['provider_ready']&&!$provider['execution_eligible']&&in_array('NATIVE_STORAGE_OBSERVATION_UNAVAILABLE',$provider['blockers'],true),'missing original storage observation remains blocked');
if(!class_exists("MAD4B_SCP_Schema",false)){
final class MAD4B_SCP_Schema {
 public static function wordpress_typed_storage_status(){return ['contract'=>'mad4b.wordpress-typed-storage-observation.v1','ready'=>true,'authorizing'=>false,'observation_sha256'=>str_repeat('a',64)];}
}}
$provider=$c::provider_review();
ck($provider['physical_storage_observation_sha256']===str_repeat('a',64)&&!in_array('NATIVE_STORAGE_OBSERVATION_UNAVAILABLE',$provider['blockers'],true)&&!$provider['authorizing']&&!$provider['execution_eligible']&&!$provider['provider_ready'],'physical observation does not confer provider authority');
ck($provider['provider_review_sha256']===$c::provider_review()['provider_review_sha256'],'provider review deterministic');

ck($GLOBALS['source_query']['meta_query']['relation']==='OR'&&$GLOBALS['source_query']['meta_query'][0]['key']===$c::SHA_FIELD&&$GLOBALS['source_query']['meta_query'][1]['key']===$c::KEY_FIELD&&count($GLOBALS['source_query']['meta_query'][1]['value'])===13,'discovery includes exact keys independent of document hash');

$prior=$c::review_storage();
$rollback=$c::observe_outcome($prior,'rollback');
ck($rollback['exact_observed_rows_match']&&count($rollback['rows'])===13&&!$rollback['original_313_signed']&&!$rollback['authorizing'],'exact original preimage readback without certification');
$early=$c::observe_outcome($prior,'postimage');
ck(!$early['exact_observed_rows_match'],'unapplied data not accepted as postimage');
foreach($GLOBALS['by_type']['transportations'] as $id){
 $v=&$GLOBALS['meta'][$id][$c::FIELD];[$v['hiace'],$v['luxury_7_seats']]=[$v['luxury_7_seats'],$v['hiace']];unset($v);
}
$out=$c::observe_outcome($prior,'postimage');
ck($out['exact_observed_rows_match']&&count($out['rows'])===13&&!$out['atomic_snapshot_verified']&&!$out['independent_provider_receipt_verified'],'fresh exact postimage observed unsigned');
ck(!$c::observe_outcome($prior,'rollback')['exact_observed_rows_match'],'postimage not accepted as rollback');
$GLOBALS['wpdb']=new DriftDB();
ck(!$c::observe_outcome($prior,'postimage')['exact_observed_rows_match'],'physical drift rejected despite logical match');
class MovedMetaDB extends FixtureDB {
 function get_results($q,$mode){$rows=parent::get_results($q,$mode);if($q[0]===101)$rows[0]['meta_id']='9999';return $rows;}
}
$GLOBALS['wpdb']=new MovedMetaDB();
ck(!$c::observe_outcome($prior,'postimage')['exact_observed_rows_match'],'replaced metadata row rejected');
$GLOBALS['wpdb']=new FixtureDB();
$GLOBALS['meta'][101][$c::PROVIDER_FIELD]='supplier';
ck(!$c::observe_outcome($prior,'postimage')['exact_observed_rows_match'],'changed source owner rejected');
$GLOBALS['meta'][101][$c::PROVIDER_FIELD]='self';
$x=$prior;$x['rows'][0]['meta_id']=9999;
try{$c::observe_outcome($x,'postimage');throw new LogicException('accepted tampered prior');}catch(RuntimeException $e){ck($e->getMessage()==='outcome_prior_review_invalid','prior review digest tamper rejected');}
$x=$prior;unset($x['storage_review_sha256']);$x['rows'][]=$x['rows'][0];
$x['storage_review_sha256']=hash('sha256',wp_json_encode($x,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
try{$c::observe_outcome($x,'postimage');throw new LogicException('accepted duplicate');}catch(RuntimeException $e){ck($e->getMessage()==='outcome_prior_row_invalid','duplicate prior row rejected even with recomputed digest');}
