<?php
/** Hermetic readback: site profile is not a signed media execution grant. */
define('ABSPATH',__DIR__.'/');
class WP_Error {public function __construct(public string $code,public string $message=''){} public function get_error_code(){return $this->code;}}
class MAD4B_SCP_Site_Profile {public static $s=[];public static function status(){return self::$s;}}
function add_filter(...$a){} function add_action(...$a){} function apply_filters($n,$v,...$a){return $v;}
function get_registered_meta_keys(...$a){return ['featured_image'=>['type'=>'integer','single'=>true]];}
function wp_json_encode($v,$f=0){return json_encode($v,$f);} function get_post_type($id){return 'attachment';} function get_post_mime_type($id){return 'image/jpeg';} function get_attached_file($id){return __FILE__;}
function get_post_meta(...$a){return 7;} function get_term_meta(...$a){return 7;}
function update_option(...$a){throw new Exception('unexpected mutation');} function update_post_meta(...$a){throw new Exception('unexpected mutation');} function update_term_meta(...$a){throw new Exception('unexpected mutation');}
$root=dirname(__DIR__);$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';require $root.'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-unified-media-apply.php';
$c=MAD4B_Universal_Media_Apply_V1::class;$uuid='11111111-1111-4111-8111-111111111111';$good=['configured'=>true,'authority_ready'=>true,'deployment_binding_match'=>true,'origin_match'=>true,'environment_match'=>true,'same_origin_clone_protection'=>true,'mutation_pending_audit'=>false,'site_uuid'=>$uuid];$p=['contract'=>'mad4b.media.local-attachment.v1','site_uuid'=>$uuid,'field'=>'featured_image','attachment_id'=>8,'sha256'=>hash_file('sha256',__FILE__),'expected_value_sha256'=>hash('sha256','7')];$target=['kind'=>'post','type'=>'fixture','id'=>10];
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo 'PASS '.$s.PHP_EOL;}
function denied($r,$code){return $r instanceof WP_Error&&$r->get_error_code()===$code;}
MAD4B_SCP_Site_Profile::$s=$good;$r=$c::local_attachment_preflight($p,$target,'post_registered_image');ck(is_array($r)&&$r['status']==='existing_attachment_preflight_valid'&&$r['write_executed']===false&&$r['approval_verified']===false&&$r['rights_verified']===false,'verified local read only without bridge');
foreach(['configured','authority_ready','deployment_binding_match','origin_match','environment_match','same_origin_clone_protection'] as $key){MAD4B_SCP_Site_Profile::$s=array_replace($good,[$key=>false]);ck(denied($c::local_attachment_preflight($p,$target,'post_registered_image'),'mad4b_unified_media_site_mismatch'),'reject '.$key);}
MAD4B_SCP_Site_Profile::$s=array_replace($good,['mutation_pending_audit'=>true]);ck(denied($c::local_attachment_preflight($p,$target,'post_registered_image'),'mad4b_unified_media_site_mismatch'),'reject pending audit');
MAD4B_SCP_Site_Profile::$s=$good;ck(denied($c::local_attachment_preflight(array_replace($p,['site_uuid'=>'foreign']),$target,'post_registered_image'),'mad4b_unified_media_site_mismatch'),'reject foreign site');ck(denied($c::local_attachment_preflight(array_replace($p,['sha256'=>str_repeat('0',64)]),$target,'post_registered_image'),'mad4b_unified_media_attachment_hash_mismatch'),'reject wrong attachment hash');ck(denied($c::local_attachment_preflight(array_replace($p,['expected_value_sha256'=>str_repeat('0',64)]),$target,'post_registered_image'),'mad4b_unified_media_value_drift'),'reject stale preimage');
ck(denied((new ReflectionMethod($c,'signed_ai'))->invoke(null),'mad4b_media_signed_host_required'),'read identity never grants signed write');
