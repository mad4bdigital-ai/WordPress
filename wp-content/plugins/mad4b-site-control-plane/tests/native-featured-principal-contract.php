<?php
/** Hermetic native featured-media principal checks; no persistent writes. */
define('ABSPATH',__DIR__);
define('WP_CLI',true);
define('ARRAY_A','ARRAY_A');
function get_option($k,$v=null){return $k==='mad4b_mcp_principal_mode'?($GLOBALS['principal_mode']??$v):$v;}
function get_current_user_id(){return 7;}
function get_userdata($id){return $id===7?(object)['ID'=>7]:null;}
function absint($v){return abs((int)$v);}
function user_can($u,$cap,$id=null){return $cap==='read'||($cap==='manage_options'&&$GLOBALS['admin'])||($cap==='edit_post'&&$id===11&&$GLOBALS['edit'])||($cap==='read_post'&&$id===12&&$GLOBALS['image_read']);}
function get_post($id){return $id===11?(object)['post_type'=>$GLOBALS['type']]:null;}
function get_post_type($id){return $id===12?'attachment':($id===11?$GLOBALS['type']:false);}
function wp_attachment_is_image($id){return $id===12&&$GLOBALS['image'];}
function get_post_thumbnail_id($id){return $GLOBALS['thumbnail'];}
function esc_sql($v){return $v;}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error{public $code;public $message;function __construct($code,$message=''){$this->code=$code;$this->message=$message;}}
class WP_CLI{static function get_config($n){return $GLOBALS['cli'];}}
class MAD4B_SCP_Site_Profile{
 static function origin_enrolled(){return true;}
 static function site_uuid(){return 'fixture-site';}
}
class MAD4B_SCP_Policy{static function can_mutate(){return $GLOBALS['gate'];} static function can_connect_user($id){return $id===7;}}
class MAD4B_SCP_Agent_Registry{static $lookups=0; static function resolve_agent($i){self::$lookups++;return ['id'=>42,'status'=>'enabled','wp_user_id'=>7];}}
class MAD4B_SCP_Schema{static function tables(){return ['mutations'=>'fixture_mutations'];}}
class FakeDB{public $last_error='';public $override=null;function get_results($q,$mode){return $this->override??($GLOBALS['journal']?[['Field'=>'principal_type'],['Field'=>'agent_id','Null'=>'YES'],['Field'=>'wp_user_id']]:[]);}}
$GLOBALS['wpdb']=new FakeDB;
$GLOBALS['admin']=true;$GLOBALS['edit']=true;$GLOBALS['image_read']=true;$GLOBALS['image']=true;$GLOBALS['type']='post';$GLOBALS['thumbnail']=4;$GLOBALS['cli']='7';$GLOBALS['gate']=true;$GLOBALS['journal']=true;
require dirname(__DIR__).'/includes/class-mad4b-scp-delegation-mode.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-mutation-principal.php';
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label
";}
$c=MAD4B_SCP_Mutation_Principal::class;$d=MAD4B_SCP_Delegation_Mode::class;$a='media/set-featured';
$i=['post_id'=>11,'attachment_id'=>12,'expected_thumbnail_id'=>4];
ck(in_array($a,$d::native_write_abilities(),true)&&in_array($a,$c::allowed_native_abilities(),true),'both original declarations agree');
$r=$c::resolve([],$a,$i);
ck(is_array($r)&&$r['principal_type']==='wordpress_user'&&$r['agent_id']===null&&$r['wp_user_id']===7,'verified native principal uses typed journal');
foreach(['admin'=>false,'edit'=>false,'image_read'=>false,'image'=>false,'type'=>'attachment','thumbnail'=>5,'gate'=>false,'journal'=>false] as $k=>$bad){
 $old=$GLOBALS[$k];$GLOBALS[$k]=$bad;
 ck(is_wp_error($c::resolve([],$a,$i)),'reject '.$k);
 $GLOBALS[$k]=$old;
}
$valid_fields=[['Field'=>'principal_type'],['Field'=>'agent_id','Null'=>'YES'],['Field'=>'wp_user_id']];
$GLOBALS['wpdb']->last_error='fixture metadata error';
ck(!$c::schema_ready(),'metadata query error denies journal readiness');
$GLOBALS['wpdb']->last_error='';
foreach ([
 [['Field'=>'principal_type'],['Field'=>'agent_id'],['Field'=>'wp_user_id']],
 array_merge($valid_fields,[['Field'=>'agent_id','Null'=>'YES']]),
 array_merge($valid_fields,[['Field'=>[]]]),
 array_merge($valid_fields,[null])
] as $invalid_fields) {
 $GLOBALS['wpdb']->override=$invalid_fields;
 ck(!$c::schema_ready(),'incomplete or malformed journal metadata denied');
}
$GLOBALS['wpdb']->override=null;
ck($c::schema_ready(),'valid journal schema retained');
$no=$i;unset($no['expected_thumbnail_id']);
ck(is_wp_error($c::resolve([],$a,$no)),'reject missing CAS');
$record=['principal_type'=>'wordpress_user','ability_name'=>$a,'wp_user_id'=>7,'subject_fingerprint'=>$c::fingerprint('fixture-site',7)];
ck(is_array($c::owner_for_undo([],$record,null,['post_id'=>11])),'original owner can resolve undo');
ck(is_wp_error($c::owner_for_undo([],array_replace($record,['wp_user_id'=>8]),null,['post_id'=>11])),'foreign undo rejected');
$GLOBALS['edit']=false;
ck(is_wp_error($c::owner_for_undo([],$record,null,['post_id'=>11])),'undo retains object capability');

$GLOBALS['edit']=true;
$remote=['authenticated'=>true,'wp_user_id'=>7,'subject_type'=>'oauth','subject_fingerprint'=>str_repeat('a',64),'auth_method'=>'oauth2_bearer','origin'=>'mcp','token_scopes'=>['mad4b:read']];
$nhi_record=['principal_type'=>'independent_nhi','agent_id'=>42];
foreach (['oauth','wp_app_password'] as $type) {
 $identity=array_replace($remote,['subject_type'=>$type]);
 $before=MAD4B_SCP_Agent_Registry::$lookups;
 $result=$c::resolve($identity,$a,$i);
 ck(is_wp_error($result)&&$result->code==='mad4b_principal_delegated_identity_required','unverified delegated '.$type.' cannot become independent agent');
 $result=$c::owner_for_undo($identity,$nhi_record,null,[]);
 ck(is_wp_error($result)&&$result->code==='mad4b_principal_delegated_identity_required','delegated '.$type.' cannot undo as independent agent');
 ck(MAD4B_SCP_Agent_Registry::$lookups===$before,'delegated failure never looks up NHI');
}
$GLOBALS['principal_mode']='independent_nhi';
$r=$c::resolve($remote,$a,$i);
ck(is_array($r)&&$r['principal_type']==='independent_nhi'&&$r['agent_id']===42,'explicit independent mode retains registered principal');
$GLOBALS['principal_mode']='delegated_user';
$r=$c::resolve(array_replace($remote,['subject_type'=>'service']),$a,$i);
ck(is_array($r)&&$r['principal_type']==='independent_nhi','autonomous non-delegated subject retains original lane');

$declared=$d::native_principal_contracts();
$boundary=$d::native_write_abilities();
$journal=$c::allowed_native_abilities();
ck(count($boundary)===16 && count($journal)===7,'Only exact query journal membership added; original boundary preserved');
$q='jetengine/update-existing-query';
ck(in_array($q,$journal,true)&&!in_array($q,$boundary,true),'Query uses existing journal lane only');
$qprincipal=$c::resolve([],$q,[]);
ck(is_array($qprincipal)&&$qprincipal['principal_type']==='wordpress_user'&&$qprincipal['agent_id']===null,'Existing administrator uses native journal principal');
$qrecord=['principal_type'=>'wordpress_user','ability_name'=>$q,'wp_user_id'=>7,'subject_fingerprint'=>$c::fingerprint('fixture-site',7)];
ck(is_array($c::owner_for_undo([],$qrecord,null,[])),'Original query owner may undo');
$GLOBALS['admin']=false;
ck(is_wp_error($c::resolve([],$q,[])),'Query journal rejects nonadministrator');
ck(is_wp_error($c::owner_for_undo([],$qrecord,null,[])),'Query undo rejects revoked administrator permission');
$GLOBALS['admin']=true;
foreach (['seo/update-meta','media/update-metadata','media/set-featured'] as $name)
 ck(in_array($name,$boundary,true)&&in_array($name,$journal,true),'shared native contract '.$name);
foreach (['mad4b/content-create-post','mad4b/taxonomy-create-term','mad4b/taxonomy-set-object-terms'] as $name)
 ck(!in_array($name,$boundary,true)&&in_array($name,$journal,true),'journal-only route not expanded '.$name);
ck(!in_array('mad4b/content-job-create',$journal,true)&&in_array('mad4b/content-job-create',$boundary,true),'boundary-only route not expanded');
ck(!isset($declared['mad4b/database-raw-query'])&&!isset($declared['mad4b/plugin-activate']),'exceptional abilities not promoted');
ck($d::native_principal_abilities_for_lane('unknown')===[],'unknown lane fails closed');

 // Journal observation is separate from authorization and keeps v1 owner
 // fingerprints stable across releases. No profile or epoch mutation.
function current_user_can($cap){return $cap==='manage_options' && $GLOBALS['admin'];}
class MAD4B_SCP_Restore_Epoch {
 static $facts=[];
 static $calls=0;
 static function status($initialize=false,$refresh=false){
  if($initialize!==false||$refresh!==true)throw new RuntimeException('Non-read-only epoch request');
  self::$calls++;
  return self::$facts;
 }
}
$uuid='123e4567-e89b-42d3-a456-426614174000';
$row=['principal_type'=>'wordpress_user','subject_type'=>'wordpress_user','wp_user_id'=>7,'subject_fingerprint'=>$c::fingerprint($uuid,7)];
foreach (['matching_unenrolled','matching_enrolled','foreign','stale','unknown','non_admin','invalid_fingerprint','nhi'] as $case) {
 $fixture=$row;
 $GLOBALS['admin']=$case!=='non_admin';
 MAD4B_SCP_Restore_Epoch::$facts=['site_uuid'=>$uuid,'storage_continuity_observed'=>true,'governed_site_identity_verified'=>$case==='matching_enrolled'];
 if($case==='foreign')MAD4B_SCP_Restore_Epoch::$facts['site_uuid']='123e4567-e89b-42d3-a456-426614174099';
 if($case==='stale')MAD4B_SCP_Restore_Epoch::$facts['storage_continuity_observed']=false;
 if($case==='unknown')unset(MAD4B_SCP_Restore_Epoch::$facts['storage_continuity_observed']);
 if($case==='invalid_fingerprint')$fixture['subject_fingerprint']='bad';
 if($case==='nhi')$fixture['principal_type']='independent_nhi';
 $before=MAD4B_SCP_Restore_Epoch::$calls;
 $out=$c::observe_journal_owner_continuity($fixture);
 $expected=in_array($case,['matching_unenrolled','matching_enrolled'],true)?true:($case==='foreign'?false:null);
 ck($out['storage_owner_fingerprint_matches']===$expected && !$out['authorizing'] && !$out['undo_authorized'] && !$out['mutation_performed'],'journal continuity '.$case);
 if(in_array($case,['non_admin','invalid_fingerprint','nhi'],true))ck($before===MAD4B_SCP_Restore_Epoch::$calls,'no storage probe '.$case);
}
$GLOBALS['admin']=true;
echo "Journal owner continuity: PASS (8 cases)\n";

 // Exercise the public evidence adapter, not only its underlying observer.
require dirname(__DIR__).'/includes/class-mad4b-scp-governed-ability-overrides.php';
class MAD4B_SCP_Mutation_Manager {
 static $record=null;
 static $requested=[];
 static function get($id){self::$requested[]=$id;return self::$record;}
}
$override=MAD4B_SCP_Governed_Ability_Overrides::class;
$input=['mutation_id'=>'fixture-mutation'];
$record=$row+['rollback_payload'=>'private-fixture','rollback_payload_sha256'=>str_repeat('b',64)];
foreach (['matching','foreign','unknown','non_admin'] as $case) {
 MAD4B_SCP_Mutation_Manager::$record=$record;
 $GLOBALS['admin']=$case!=='non_admin';
 MAD4B_SCP_Restore_Epoch::$facts=[
  'site_uuid'=>$case==='foreign'?'123e4567-e89b-42d3-a456-426614174099':$uuid,
  'storage_continuity_observed'=>$case!=='unknown',
  'governed_site_identity_verified'=>false
 ];
 $before=MAD4B_SCP_Restore_Epoch::$calls;
 $result=$override::mutation_get($input);
 $expected=$case==='matching'?true:($case==='foreign'?false:null);
 ck(is_array($result)&&isset($result['owner_continuity'])&&$result['owner_continuity']['storage_owner_fingerprint_matches']===$expected,'mutation evidence continuity '.$case);
 ck(!$result['owner_continuity']['authorizing']&&!$result['owner_continuity']['undo_authorized']&&!$result['owner_continuity']['mutation_performed'],'mutation evidence remains observational '.$case);
 ck(!array_key_exists('rollback_payload',$result['mutation'])&&!array_key_exists('rollback_payload_sha256',$result['mutation'])&&$result['mutation']['subject_fingerprint']===substr($record['subject_fingerprint'],0,16),'mutation evidence redaction '.$case);
 ck(MAD4B_SCP_Mutation_Manager::$record===$record,'journal unchanged '.$case);
 if($case==='non_admin')ck(MAD4B_SCP_Restore_Epoch::$calls===$before,'no owner probe without admin');
}
$GLOBALS['admin']=true;
MAD4B_SCP_Mutation_Manager::$record=null;
$missing=$override::mutation_get($input);
ck(is_wp_error($missing)&&$missing->code==='mad4b_mutation_missing','missing mutation remains missing');
ck(MAD4B_SCP_Mutation_Manager::$requested===array_fill(0,5,$input['mutation_id']),'only requested mutation queried');
