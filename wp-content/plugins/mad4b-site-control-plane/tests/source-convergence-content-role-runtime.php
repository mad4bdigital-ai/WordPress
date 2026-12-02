<?php
/** Read-only content role resolution from the existing experience configuration. */
define('ABSPATH',__DIR__.'/');
define('ARRAY_A','ARRAY_A');
class WP_Error {public function __construct($code,$message=''){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function add_action(...$args){}
function current_user_can($cap){return $cap==='manage_options';}
class MAD4B_SCP_Site_Profile {
 public static $enrolled=false,$same_origin=false;
 public static function origin_enrolled(){return self::$enrolled;}
 public static function site_urls_match_enrollment(){return self::$same_origin;}
 public static function status(){return ['site_uuid'=>'fixture','origin_match'=>self::$same_origin,'environment_match'=>true,'deployment_binding_match'=>self::$enrolled];}
}
$GLOBALS['profiles']=[];$GLOBALS['types']=[];$GLOBALS['type_reads']=0;
function get_option($name,$default=[]){return $name==='mad4b_content_experience_profiles_v1'?$GLOBALS['profiles']:$default;}
function get_post_type_object($name){++$GLOBALS['type_reads'];return $GLOBALS['types'][$name]??null;}
function post_type_exists($name){return isset($GLOBALS['types'][$name]);}
function taxonomy_exists($name){return false;}
function get_registered_meta_keys($type,$sub){return ['hero_image'=>['type'=>'string']];}
function apply_filters($hook,$value,...$args){return $value;}
function register_rest_route($ns,$path,$config){$GLOBALS['route']=$config;}
function rest_ensure_response($v){return $v;}
class FixtureRoleDB {
 public $posts='fixture_posts',$postmeta='fixture_postmeta',$last_error='';
 public function prepare($q,...$args){return $q;}
 public function get_results($q,$format){return [];}
}
$GLOBALS['wpdb']=new FixtureRoleDB();
require dirname(__DIR__).'/includes/class-mad4b-scp-content-experience-profiles.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-provider-field-intelligence.php';
$c=MAD4B_SCP_Content_Experience_Profiles::class;
$d=MAD4B_SCP_Provider_Field_Intelligence::class;
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$observe=static fn($role)=>$c::observe_content_role($role);
$configure=static function($role,$type,$enabled=true)use($c){$GLOBALS['profiles'][$role]=['post_type'=>$type,'enabled'=>$enabled,'revision'=>4];$c::reset_request_cache();};
$configure('tour','travel-program');
$GLOBALS['types']['travel-program']=(object)['public'=>true,'_builtin'=>false];
ck($observe('tour')['reason']==='SITE_IDENTITY_UNVERIFIED'&&$GLOBALS['type_reads']===0,'unenrolled site does not inspect type');
MAD4B_SCP_Site_Profile::$enrolled=true;
ck($observe('tour')['state']==='UNRESOLVED','mismatched origin denied');
MAD4B_SCP_Site_Profile::$same_origin=true;
ck($observe('unknown')['state']==='UNRESOLVED','unconfigured role not guessed');
$x=$observe('tour');
ck($x['post_type']==='travel-program'&&!$x['authorizing']&&!$x['write_qualified']&&!$x['profile_authority_verified'],'explicit configured role resolved without grant');
$configure('property','lodging');
$GLOBALS['types']['lodging']=(object)['public'=>true,'_builtin'=>false];
ck($observe('property')['post_type']==='lodging','arbitrary second role resolved');
$configure('property','lodging',false);
ck($observe('property')['state']==='UNRESOLVED','disabled role denied');
$configure('property','post');$GLOBALS['types']['post']=(object)['public'=>true,'_builtin'=>true];
ck($observe('property')['state']==='UNRESOLVED','built-in role denied');
$configure('property','private-list');$GLOBALS['types']['private-list']=(object)['public'=>false,'_builtin'=>false];
ck($observe('property')['state']==='UNRESOLVED','nonpublic role denied');
$configure('property','missing');
ck($observe('property')['state']==='UNRESOLVED','unregistered type denied');
ck($observe('TOUR')['state']==='UNRESOLVED'&&$observe([])['state']==='UNRESOLVED','invalid role rejected');
$r=$d::discover(['role'=>'tour']);
ck(is_array($r)&&$r['subtype']==='travel-program'&&!$r['role_observation']['authorizing'],'field inventory consumes original role owner');
ck(is_wp_error($d::discover(['role'=>'tour','subtype'=>'post'])),'conflicting role and subtype denied');
ck(is_wp_error($d::discover(['role'=>'tour','object'=>'term'])),'taxonomy role not inferred');
ck(is_wp_error($d::discover(['role'=>'unknown'])),'unknown role does not fall back to post');
$d::rest_route();$route=$GLOBALS['route'];
$r=$route['callback'](['role'=>'tour']);
ck($r['subtype']==='travel-program'&&$route['methods']==='GET','REST consumes configured role');
$configure('tour','travel-program',false);
ck(is_wp_error($d::discover(['role'=>'tour'])),'disabled role refuses field inventory');
echo "SOURCE_CONVERGENCE_CONTENT_TYPE_ROLE: PASS\n";
