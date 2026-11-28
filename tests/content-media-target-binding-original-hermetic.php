<?php
/** Existing-post binding plan and original update planning guard parity. */
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code,public string $message='',public array $data=[]){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return strtolower($v);}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function get_post_type($id){return in_array($id,[11,12,13,14],true)?'attachment':'trip';}
function wp_attachment_is_image($id){return get_post_type($id)==='attachment';}
function current_user_can($cap,$id){return !($id===7&&$GLOBALS['deny']);}
function get_post($id){return $id===7?(object)['ID'=>7,'post_type'=>$GLOBALS['type'],'post_modified_gmt'=>$GLOBALS['modified'],'post_status'=>'draft']:null;}
function get_post_thumbnail_id($id){return 11;}
class MAD4B_SCP_Content_Experience_Profiles {
 const MAX_MEDIA_GALLERY_ITEMS=50;
 static function profile($slug){return ['slug'=>$slug,'revision'=>1,'authority_sha256'=>str_repeat('a',64),'enabled'=>true,'post_type'=>'trip','featured_media'=>true,'media_meta_fields'=>['gallery'=>['kind'=>'image_gallery','storage'=>'array'],'other'=>['kind'=>'image_id','storage'=>'id']]];}
}
class MAD4B_SCP_Content_Experience_Media {
 static function normalize_meta_value($k,$v,$s){return $v;}
 static function validate_usage_bindings($s,$v){return true;}
 static function effective_meta_state($id,$fields,$meta){return $GLOBALS['invalid']?new WP_Error('invalid_stored_media'):array_replace(['gallery'=>[12],'other'=>14],$meta);}
 static function effective_state_sha256($s){return hash('sha256',json_encode($s));}
}
class MAD4B_SCP_Content_Experience_Media_Storage {static function reference_ids($v,$s){return (array)$v;}}
class MAD4B_SCP_Remote_Media_Rights {
 static function state_evidence($featured,$fields,$meta){return ['remote_state_sha256'=>hash('sha256',json_encode([$featured,$meta])),'featured'=>$featured,'meta'=>$meta];}
}
class MAD4B_SCP_Content_Experience_Media_Manifest {
 static function plan_guard(...$a){return ['normalized'=>[],'receipt'=>null,'binding_state_sha256'=>''];}
}
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
$base=dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/';
require $base.'class-mad4b-scp-content-experience-media-binding.php';
require $base.'class-mad4b-scp-content-experience-media-planning.php';
$c=MAD4B_SCP_Content_Experience_Media_Binding::class;
$g=MAD4B_SCP_Content_Experience_Media_Planning::class;
$GLOBALS['deny']=$GLOBALS['invalid']=false;$GLOBALS['type']='trip';$GLOBALS['modified']='2026-11-28 15:00:00';
$input=['profile_slug'=>'trip','items'=>[['attachment_id'=>13,'binding_role'=>'gallery','target_field'=>'gallery']]];
$legacy=$c::plan($input);
ck(is_array($legacy)&&!isset($legacy['content_input_fragment']['post_id'])&&$legacy['remote_media_state']['featured']===0,'original targetless plan preserved');
$update=$input+['post_id'=>7,'expected_modified_gmt'=>$GLOBALS['modified']];
$r=$c::plan($update);$f=$r['content_input_fragment'];
ck($f['post_id']===7&&$f['expected_modified_gmt']===$GLOBALS['modified'],'exact update target carried');
ck($f['meta']===['gallery'=>[13]]&&!isset($f['featured_media_id']),'only requested field is changed');
ck($r['remote_media_state']['featured']===11&&$r['remote_media_state']['meta']===['gallery'=>[13],'other'=>14],'effective media includes untouched fields and featured image');
$p=MAD4B_SCP_Content_Experience_Profiles::profile('trip');
$v=$g::guard('update',get_post(7),$p,$f['meta'],$f);
ck(is_array($v)&&$v['remote_media_state']['remote_state_sha256']===$f['expected_remote_media_state_sha256'],'original update guard accepts exact projected state');
ck(!$r['mutation_performed'],'planner remains read only');
ck(is_wp_error($c::plan($input+['post_id'=>7])),'missing revision denied');
ck(is_wp_error($c::plan(array_replace($update,['expected_modified_gmt'=>'stale']))),'stale target denied');
$GLOBALS['deny']=true;ck(is_wp_error($c::plan($update)),'unauthorized target denied');$GLOBALS['deny']=false;
$GLOBALS['type']='other';ck(is_wp_error($c::plan($update)),'foreign post type denied');$GLOBALS['type']='trip';
$GLOBALS['invalid']=true;ck(is_wp_error($c::plan($update)),'invalid existing media is not silently ignored');$GLOBALS['invalid']=false;
