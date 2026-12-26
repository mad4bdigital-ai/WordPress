<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code,public string $message=''){}}
class WP_Term {public string $taxonomy='destination';public int $term_id=7;}
function is_wp_error($v){return $v instanceof WP_Error;}
function add_filter(...$a){}
function get_post_type($id){return $id===7?'tours-and-activities':'page';}
function get_post_status($id){return 'publish';}
function taxonomy_exists($t){return $t==='destination';}
function is_taxonomy_viewable($t){return true;}
function get_term($id,$t){return $id===7||$id===8?new WP_Term:null;}
function get_term_meta(...$a){return '9';}
function add_option(...$a){throw new Exception('unexpected mutation');}
class MAD4B_SCP_Site_Profile {static $s=[];static function status(){return self::$s;}}
function ck($v,$s){if(!$v)throw new RuntimeException($s);echo "PASS $s\n";}
$prefix=($argv[1]??'')==='overlay'?'ops/site-company-overlays/wayfatours/media-runtime/':'';
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-licensed-term-media-apply-v1.php';
require dirname(__DIR__).'/'.$prefix.'wp-content/plugins/mad4b-platform/modules/media/mad4b-unified-media-apply.php';
$c=MAD4B_Licensed_Term_Media_Apply_V1::class;
$good=array_fill_keys(['configured','authority_ready','deployment_binding_match','origin_match','environment_match','same_origin_clone_protection'],true)+['site_uuid'=>'fixture','mutation_pending_audit'=>false];
$a=['contract'=>$c::CONTRACT,'site_uuid'=>'fixture','taxonomy'=>'destination','term_id'=>7,'expected_featured_image'=>'9','sha256'=>'invalid','local_filename'=>'invalid','source_url'=>'','author'=>'','license_url'=>'','license_label'=>'','subject'=>'','approval_reference'=>''];
foreach(['configured','authority_ready','deployment_binding_match','origin_match','environment_match','same_origin_clone_protection'] as $flag){
 MAD4B_SCP_Site_Profile::$s=array_replace($good,[$flag=>false]);
 ck($c::validate($a)->code==='licensed_term_media_site_identity_mismatch','term reject '.$flag);
}
MAD4B_SCP_Site_Profile::$s=array_replace($good,['site_uuid'=>'']);ck($c::validate(array_replace($a,['site_uuid'=>'']))->code==='licensed_term_media_site_identity_mismatch','term reject empty matching UUID');
MAD4B_SCP_Site_Profile::$s=array_replace($good,['mutation_pending_audit'=>true]);ck($c::validate($a)->code==='licensed_term_media_site_identity_mismatch','term reject pending audit');
MAD4B_SCP_Site_Profile::$s=$good;
ck($c::validate(array_replace($a,['site_uuid'=>'foreign']))->code==='licensed_term_media_site_identity_mismatch','term reject foreign site');
ck($c::validate(array_replace($a,['term_id'=>8]))->code==='licensed_term_media_term_not_found','term reject mismatched provider target');
ck($c::validate(array_replace($a,['expected_featured_image'=>'10']))->code==='licensed_term_media_preimage_drift','term reject stale image');
ck($c::validate($a)->code==='licensed_term_media_file_identity_invalid','term reaches asset validation without bridge');
ck($c::execute($a)->code==='licensed_term_media_signed_host_required','term signed execution unchanged');
if(class_exists('MAD4B_Licensed_Media_Source_V1',false)){
 $c=MAD4B_Licensed_Media_Source_V1::class;
 $a=['contract'=>$c::CONTRACT,'site_uuid'=>'fixture','sha256'=>'invalid','local_filename'=>'invalid','source_url'=>'','license_url'=>'','license_label'=>'','author'=>'','subject'=>'','expected_gallery_sha256'=>'','intended_use'=>''];
 $t=['kind'=>'post','type'=>'tours-and-activities','id'=>7];
 foreach(['configured','authority_ready','deployment_binding_match','origin_match','environment_match','same_origin_clone_protection'] as $flag){
  MAD4B_SCP_Site_Profile::$s=array_replace($good,[$flag=>false]);
  ck($c::preflight($a,$t)->code==='mad4b_licensed_source_site_identity_not_bound','source reject '.$flag);
 }
 MAD4B_SCP_Site_Profile::$s=array_replace($good,['mutation_pending_audit'=>true]);ck($c::preflight($a,$t)->code==='mad4b_licensed_source_site_identity_not_bound','source reject pending audit');
 MAD4B_SCP_Site_Profile::$s=$good;
 ck($c::preflight(array_replace($a,['site_uuid'=>'foreign']),$t)->code==='mad4b_licensed_source_site_identity_not_bound','source reject foreign site');
 ck($c::preflight($a,array_replace($t,['id'=>8]))->code==='mad4b_licensed_source_tour_target_not_published','source reject wrong post type');
 ck($c::preflight($a,$t)->code==='mad4b_licensed_source_immutable_original_filename_invalid','source reaches exact asset validation without bridge');
}
