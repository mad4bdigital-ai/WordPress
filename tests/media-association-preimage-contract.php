<?php
/** Hermetic storage and rollback regression; no real site or authority. */
define('ABSPATH',__DIR__);
class WP_Error {public $code;function __construct($c,$m=''){$this->code=$c;}}
class MAD4B_SCP_Host_Agent_Bridge {public static $active=true;public static function active(){return self::$active;}}
class MAD4B_SCP_Site_Profile {public static function status(){return ['site_uuid'=>'fixture','authority_ready'=>true,'origin_match'=>true,'environment_match'=>true,'deployment_binding_match'=>true];}}
class MAD4B_WPML_Attachment_Family_Readback_V1 {public static function translations($id){return ['en'=>(object)['element_id'=>$id]];}}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function apply_filters($n,$v,...$a){return match($n){'wpml_element_trid'=>1,'wpml_get_element_translations'=>['en'=>(object)['element_id'=>7]],'wpml_default_language'=>'en',default=>$v};}
function get_post_type($id){return $id===7?'tours-and-activities':'attachment';}
function get_post_status($id){return 'publish';}
function get_attached_file($id){if($GLOBALS['break_readback']&&$GLOBALS['wrote']){if($GLOBALS['concurrent'])$GLOBALS['rows']=[['concurrent'=>true]];return '/not-a-file';}return $GLOBALS['files'][$id];}
function get_post_meta($id,$key,$single=false){return $single?($GLOBALS['rows'][0]??''):$GLOBALS['rows'];}
function update_post_meta($id,$key,$value,$prev=''){if($GLOBALS['rows']!==[$prev])return false;if($GLOBALS['wrote']&&$GLOBALS['fail_restore'])return false;$GLOBALS['rows']=[$value];$GLOBALS['wrote']=true;return true;}
function add_post_meta($id,$key,$value,$unique=false){if(!$unique||$GLOBALS['rows'])return false;$GLOBALS['rows']=[$value];$GLOBALS['wrote']=true;return true;}
function delete_post_meta($id,$key,$prev=''){if($GLOBALS['rows']!==[$prev])return false;$GLOBALS['rows']=[];return true;}
function check($v,$label){if(!$v)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';
function add_filter(...$a){}
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-unified-media-apply.php';
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-media-association-v1.php';
$c=MAD4B_Tour_Media_Association_V1::class;
$GLOBALS['files']=[];$items=[];
try{
 foreach(range(11,14) as $id){$p=tempnam(sys_get_temp_dir(),'mad4b-assoc-');file_put_contents($p,(string)$id);$GLOBALS['files'][$id]=$p;$items[]=['attachment_id'=>$id,'sha256'=>hash_file('sha256',$p)];}
 $old=['old'=>true];
 MAD4B_SCP_Host_Agent_Bridge::$active=false;
 $GLOBALS['rows']=[];$GLOBALS['wrote']=false;$GLOBALS['break_readback']=false;
 $r=$c::preflight(7);
 check(is_array($r)&&$r['association_state']==='empty'&&$r['expected_state_sha256']===$c::state_sha256(7),'native read without legacy bridge');
 check(!$r['execution_authorized']&&$r['signed_request_required']&&!$r['write_executed']&&!$GLOBALS['wrote'],'read never grants signed mutation');
 $GLOBALS['rows']=[$old];$r=$c::preflight(7);
 check($r['association_state']==='existing_association_unverified'&&$r['expected_state_sha256']===$c::state_sha256(7),'exact existing unverified preimage');
 $GLOBALS['rows']=[$old,$old];$r=$c::preflight(7);
 check($r instanceof WP_Error&&$r->code==='mad4b_media_associate_preimage_invalid','duplicate preimage refused before dispatch');
 $r=$c::preflight(999);check($r instanceof WP_Error,'wrong post refused');
 MAD4B_SCP_Host_Agent_Bridge::$active=true;
 foreach([
 ['new success',[],false,false,false,true,null],
 ['existing success',[$old],false,false,false,true,null],
 ['restore original on verification failure',[$old],true,false,false,false,'mad4b_media_associate_verified_readback_failed'],
 ['restore absence on verification failure',[],true,false,false,false,'mad4b_media_associate_verified_readback_failed'],
 ['concurrent value preserved',[$old],true,true,false,false,'mad4b_media_associate_rollback_drift'],
 ['rollback write failure reported',[$old],true,false,true,false,'mad4b_media_associate_rollback_failed'],
 ['duplicate preimage rejected',[$old,$old],false,false,false,false,'mad4b_media_associate_preimage_invalid'],
 ] as [$label,$rows,$break,$concurrent,$fail,$success,$code]){
  $GLOBALS['rows']=$rows;$GLOBALS['wrote']=false;$GLOBALS['break_readback']=$break;$GLOBALS['concurrent']=$concurrent;$GLOBALS['fail_restore']=$fail;
  $body=['contract'=>$c::CONTRACT,'site_uuid'=>'fixture','canonical_post_id'=>7,'expected_state_sha256'=>$c::state_sha256(7),'action'=>'apply','items'=>$items,'review'=>['contact_sheet_sha256'=>str_repeat('a',64),'method'=>'ai_visual_review','notes'=>str_repeat('n',40),'provenance_status'=>'unverified']];
  $r=$c::execute($body);
  check($success?is_array($r)&&$r['status']==='associated_verified':$r instanceof WP_Error&&$r->code===$code,$label);
  if($code==='mad4b_media_associate_verified_readback_failed')check($GLOBALS['rows']===$rows,'exact preimage restored');
  if($concurrent)check($GLOBALS['rows']===[['concurrent'=>true]],'concurrent value untouched');
 }
 $GLOBALS['rows']=[$old];$GLOBALS['wrote']=false;$GLOBALS['break_readback']=false;$GLOBALS['concurrent']=false;$GLOBALS['fail_restore']=false;
 $body['expected_state_sha256']=$c::state_sha256(7);$body['action']='revoke';$body['items']=[];
 MAD4B_SCP_Host_Agent_Bridge::$active=false;
 $r=$c::execute($body);check($r instanceof WP_Error&&$r->code==='mad4b_media_associate_signed_host_required'&&$GLOBALS['rows']===[$old],'signed admission unchanged');
 MAD4B_SCP_Host_Agent_Bridge::$active=true;
 $r=$c::execute($body);check(is_array($r)&&$r['status']==='revoked_verified'&&$GLOBALS['rows']===[],'exact revoke');
}finally{foreach($GLOBALS['files'] as $file)unlink($file);}
