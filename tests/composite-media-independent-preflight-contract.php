<?php
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
class WP_Error {function __construct(public string $code){}}
class WP_Term {public string $taxonomy='fixture';}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function maybe_unserialize($v){return unserialize($v,['allowed_classes'=>false]);}
function get_post($id){return $id===7?(object)['post_type'=>'fixture']:null;}
function get_post_type_object($t){return (object)['public'=>$t==='fixture'];}
function get_term($id,$t){return $id===7?new WP_Term:null;}
function get_taxonomy($t){return (object)['public'=>$t==='fixture'];}
function get_post_type($id){return $id===13?'attachment':'fixture';}
function get_post_mime_type($id){return 'image/jpeg';}
function get_attached_file($id){return __FILE__;}
function wp_get_attachment_url($id){return 'https://example.test/image.jpg';}
function wp_parse_url($s,$p){return parse_url($s,$p);}
function home_url($p){return 'https://example.test/';}
class MAD4B_SCP_Site_Profile {static $s=[];static function status(){return self::$s;}}
class MAD4B_Composite_Media_Integrity_V1 {static function fields($kind,$type){return ['gallery'=>['type'=>'gallery','format'=>'id'],'repeater'=>['type'=>'repeater','repeater_fields'=>[['name'=>'photo','type'=>'media','value_format'=>'id']]]];}}
$GLOBALS['wpdb']=new class {
 public $postmeta='wp_postmeta',$termmeta='wp_termmeta',$rows=[],$calls=0,$drift=false;
 function prepare($q,...$a){return $q;}
 function get_results($q,$f){$this->calls++;if($this->drift&&$this->calls>1)return [['meta_id'=>'20','meta_value'=>serialize([11,12])]];return $this->rows;}
 function query(...$a){throw new Exception('unexpected write');}
};
function add_option(...$a){throw new Exception('unexpected ledger write');}
function update_option(...$a){throw new Exception('unexpected ledger write');}
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-composite-media-patch.php';
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-composite-media-adapter.php';
$c=MAD4B_Composite_Media_Adapter_V1::class;
$good=array_fill_keys(['configured','authority_ready','deployment_binding_match','origin_match','environment_match','same_origin_clone_protection'],true)+['site_uuid'=>'fixture','mutation_pending_audit'=>false];
MAD4B_SCP_Site_Profile::$s=$good;
$db=$GLOBALS['wpdb'];$old=[11,12];$db->rows=[['meta_id'=>'19','meta_value'=>serialize($old)]];
$p=['contract'=>'mad4b.media.composite-attachment.v1','site_uuid'=>'fixture','field'=>'gallery','attachment_id'=>13,'sha256'=>hash_file('sha256',__FILE__),'expected_value_sha256'=>hash('sha256',json_encode($old)),'operation'=>['action'=>'append_gallery']];
foreach(['post','term'] as $kind){
 $target=['kind'=>$kind,'type'=>'fixture','id'=>7];$adapter=$kind.'_registered_composite';
 $r=$c::run($p,$target,$adapter,'preflight');
 ck(is_array($r)&&$r['new_sha256']===hash('sha256',json_encode([11,12,13])),$kind.' exact gallery plan without bridge');
 ck($r['observation_only']&&$r['signed_request_required']&&!$r['execution_authorized']&&!$r['approval_verified']&&!$r['rights_verified']&&!$r['write_executed'],$kind.' nonauthorizing');
 foreach(['review','apply','revoke'] as $action){
  $payload=$action==='review'?['asset'=>$p,'review'=>[]]:($action==='revoke'?['field'=>'gallery','identity_sha256'=>str_repeat('a',64),'receipt_sha256'=>str_repeat('b',64)]:$p);
  $x=$c::run($payload,$target,$adapter,$action);ck(is_wp_error($x)&&$x->code==='mad4b_composite_signed_host_required',$kind.' '.$action.' signed gate unchanged');
 }
}
$target=['kind'=>'post','type'=>'fixture','id'=>7];$adapter='post_registered_composite';
foreach(['origin_match','environment_match','same_origin_clone_protection','deployment_binding_match','authority_ready','configured'] as $flag){
 MAD4B_SCP_Site_Profile::$s=array_replace($good,[$flag=>false]);$r=$c::run($p,$target,$adapter,'preflight');ck(is_wp_error($r)&&$r->code==='mad4b_composite_site_mismatch','reject '.$flag);
}
MAD4B_SCP_Site_Profile::$s=$good;
foreach(['site_uuid'=>'foreign','sha256'=>str_repeat('0',64),'expected_value_sha256'=>str_repeat('0',64),'field'=>'unregistered'] as $k=>$v)ck(is_wp_error($c::run(array_replace($p,[$k=>$v]),$target,$adapter,'preflight')),'reject '.$k);
ck(is_wp_error($c::run($p,array_replace($target,['id'=>99]),$adapter,'preflight')),'reject missing target');
$db->rows[]=$db->rows[0];ck(is_wp_error($c::run($p,$target,$adapter,'preflight')),'reject duplicate preimage');
$db->rows=[['meta_id'=>'19','meta_value'=>serialize($old)]];$db->calls=0;$db->drift=true;ck(is_wp_error($c::run($p,$target,$adapter,'preflight')),'reject row drift at readback');$db->drift=false;
$old=[['photo'=>11,'caption'=>'preserve']];$db->rows=[['meta_id'=>'19','meta_value'=>serialize($old)]];
$p=array_replace($p,['field'=>'repeater','expected_value_sha256'=>hash('sha256',json_encode($old)),'operation'=>['action'=>'set_repeater_media','row'=>0,'field'=>'photo']]);
$r=$c::run($p,$target,$adapter,'preflight');ck(is_array($r)&&$r['new_sha256']===hash('sha256',json_encode([['photo'=>13,'caption'=>'preserve']])),'repeater exact patch preserves other fields');
