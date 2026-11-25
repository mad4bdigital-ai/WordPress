<?php
define('ABSPATH',__DIR__);
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function wp_get_environment_type(){return 'staging';}
function apply_filters($name,$value,...$args){return $value;}
function get_post_status($id){return [1=>'publish',2=>'draft',3=>'private',4=>'future'][$id]??false;}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error {}
class MAD4B_SCP_Content_Experience_Profiles {
 static function profile_for_ability($name){
  $routes=['create_apply'=>'fixture/create','update_apply'=>'fixture/update','publish_apply'=>'fixture/publish'];
  return in_array($name,$routes,true)?['enabled'=>true,'routes'=>$routes]:new WP_Error;
 }
}
require dirname(__DIR__).'/includes/class-mad4b-scp-impact-policy.php';
function check($label,$ok){if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}echo "PASS $label\n";}
$c='MAD4B_SCP_Impact_Policy';
foreach([
 ['mad4b/content-set-meta',['meta_key'=>'adult_price']],
 ['mad4b/content-delete-meta',['key'=>'booking_deposit']],
 ['mad4b/content-update-post',['post_id'=>1]],
 ['mad4b/content-update-post',['post_id'=>3]],
 ['mad4b/content-update-post',['post_id'=>4]],
 ['mad4b/content-update-post',['post_id'=>999]],
 ['mad4b/content-create-post',['post_status'=>'future']],
 ['mad4b/content-apply-bundle',['mode'=>'update','post_id'=>1]],
 ['mad4b/agent-permission-apply',[]],
 ['mad4b/runtime-release-set-apply',[]],
 ['mad4b/control-plane-selected-head-apply',[]],
 ['fixture/publish',[]],
 ['fixture/update',['post_id'=>1]],
 ['fixture/update',['post_id'=>999]],
 ['fixture/create',['post_status'=>'publish']],
] as [$name,$input]){
 check($name.' '.json_encode($input),$c::impact_for($name,'core',$input)==='high'&&$c::requires_approval($name,'core',$input)===true);
}
check('draft update remains existing baseline',$c::impact_for('mad4b/content-update-post','core',['post_id'=>2])==='low');
check('ordinary metadata remains existing baseline',$c::impact_for('mad4b/content-set-meta','core',['meta_key'=>'editorial_note'])==='low');
check('incident human boundary',$c::classify('mad4b/original305-incident-review')['ai_approval_eligible']===false);
check('exceptional unchanged',$c::impact_for('mad4b/database-raw-query')==='exceptional');
