<?php
/** Exercise the real shared planning guard. No WP database, network or writes. */
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code,public string $message=''){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function get_post_thumbnail_id($id){return 11;}
class MAD4B_SCP_Content_Experience_Media {
 static function effective_meta_state($id,$fields,$meta){return $meta;}
 static function effective_state_sha256($state){return hash('sha256',json_encode($state));}
}
class MAD4B_SCP_Content_Experience_Media_Rights {
 static $calls=0,$deny=false;
 static function publish_guard($fields,$state){self::$calls++;return self::$deny?new WP_Error('expired_usage'):['checked'=>true];}
}
class MAD4B_SCP_Remote_Media_Rights {
 static $calls=0,$deny=false;
 static function state_evidence($featured,$fields,$state){return ['remote_state_sha256'=>str_repeat('a',64)];}
 static function publish_guard($featured,$fields,$state){self::$calls++;return self::$deny?new WP_Error('expired_remote'):['checked'=>true];}
}
class MAD4B_SCP_Content_Experience_Media_Manifest {
 static function plan_guard(...$a){return ['normalized'=>[],'receipt'=>null,'binding_state_sha256'=>''];}
}
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-experience-media-planning.php';
$c=MAD4B_SCP_Content_Experience_Media_Planning::class;
$u=MAD4B_SCP_Content_Experience_Media_Rights::class;
$r=MAD4B_SCP_Remote_Media_Rights::class;
$fields=['gallery_usage'=>['publish_rights_policy'=>'require_valid']];
foreach([
 ['publish','draft',true],['update','publish',true],['update','private',true],['update','future',true],
 ['create','publish',true],['create','private',true],['create','future',true],
 ['update','draft',false],['update','pending',false],['create','draft',false]
] as [$op,$status,$live]){
 $profile=['creation_status'=>$status,'media_meta_fields'=>$fields];
 $post=$op==='create'?null:(object)['ID'=>7,'post_status'=>$status];
 $u::$calls=$r::$calls=0;$u::$deny=$r::$deny=false;
 $v=$c::guard($op,$post,$profile,[],[]);
 ck(is_array($v)&&$u::$calls===(int)$live&&$r::$calls===(int)$live,$op.' '.$status.' exact rights checks');
 if($live){
  $u::$deny=true;$v=$c::guard($op,$post,$profile,[],[]);
  ck(is_wp_error($v)&&$v->code==='expired_usage',$op.' '.$status.' rejects explicit usage restriction');
  $u::$deny=false;$r::$deny=true;$v=$c::guard($op,$post,$profile,[],[]);
  ck(is_wp_error($v)&&$v->code==='expired_remote',$op.' '.$status.' rejects explicit remote restriction');
 }
}
$u::$deny=$r::$deny=false;$u::$calls=$r::$calls=0;
$v=$c::guard('update',(object)['ID'=>7,'post_status'=>'publish'],['media_meta_fields'=>[]],[],[]);
ck(is_array($v)&&$u::$calls===0&&$r::$calls===1,'original profile opt-in preserved, provenance guard always used for live effect');
