<?php
define('ABSPATH',__DIR__.'/');
$mode=$argv[1]??'native';
if(!in_array($mode,['native','legacy','disabled','frontend','router','late','hook-only','class-only'],true))throw new RuntimeException('unknown mode');
if($mode==='disabled')define('TK_META_ADMIN_TOOLKIT_ENABLED',false);
if($mode==='router'){class MAD4B_MU_File_Resolver_V1{}}
if($mode==='class-only'){class TripKlik_MU_Meta_Admin_Toolkit_Safe{}}

define('ICL_SITEPRESS_VERSION','fixture');
$GLOBALS['meta']=[];$GLOBALS['writes']=0;$GLOBALS['fail']=false;$GLOBALS['hooks']=[];
function is_admin(){return $GLOBALS['mode']!=='frontend';}
function did_action($h){return (int)($GLOBALS['mode']==='late'&&$h==='admin_menu');}
function has_action($h){foreach($GLOBALS['hooks'] as $row)if($row[0]===$h)return true;return false;}
function current_user_can($cap){return $cap==='manage_options'&&$GLOBALS['allowed'];}
function esc_html__($s,$domain){return $s;}
function wp_die($s){throw new LogicException($s);}
function check_admin_referer($action){if($action!=='tk_mu_meta_admin_action')throw new RuntimeException('wrong nonce action');throw new LogicException('nonce rejected');}
$GLOBALS['allowed']=false;
function add_action($h,$cb,$p=10){$GLOBALS['hooks'][]=[$h,$cb,$p];}
function wp_slash($v){return $v;}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error{}
class WP_Term{public function __construct(public int $term_id,public int $term_taxonomy_id,public string $taxonomy){}}
function get_term($id,$tax){return $id===7&&$tax==='destinations'?new WP_Term(7,101,$tax):null;}
function get_term_by($field,$id,$tax){if($field!=='term_taxonomy_id')throw new RuntimeException('wrong lookup');return match($id){101=>new WP_Term(7,101,'destinations'),202=>new WP_Term(8,202,'destinations'),303=>new WP_Term(9,303,'other'),default=>false};}
function metadata_exists($mode,$id,$key){return array_key_exists($key,$GLOBALS['meta'][$mode][$id]??[]);}
function get_metadata($mode,$id,$key,$single){return $GLOBALS['meta'][$mode][$id][$key]??'';}
function update_metadata($mode,$id,$key,$value){++$GLOBALS['writes'];if($GLOBALS['fail'])return false;$GLOBALS['meta'][$mode][$id][$key]=$value;return true;}
function add_metadata($mode,$id,$key,$value,$unique){return update_metadata($mode,$id,$key,$value);}
function get_post_types($args,$output){return ['tours'=>(object)[],'attachment'=>(object)[]];}
function get_taxonomies($args,$output){return ['destinations'=>(object)[]];}
$wpdb=new class{public $prefix='wp_';function prepare($q,...$args){return [$q,$args];}function get_var($q){if($q[1]!==[101,'tax_destinations'])throw new RuntimeException('wrong source identity');return 42;}function get_col($q){if($q[1]!==[42,'tax_destinations'])throw new RuntimeException('wrong translation identity');return [101,202,303,404,202];}};
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
if($mode==='legacy'){
    $dir=sys_get_temp_dir().'/mad4b-meta-fixture-'.bin2hex(random_bytes(8));
    if(!mkdir($dir,0700))throw new RuntimeException('fixture mkdir');
    define('WPMU_PLUGIN_DIR',$dir);
    $copy=$dir.'/tripklik-mu-meta-admin-toolkit.php';
    register_shutdown_function(static function()use($copy,$dir){if(is_file($copy))unlink($copy);rmdir($dir);});
    if(!copy($root.'/modules/services/tripklik-mu-meta-admin-toolkit.php',$copy))throw new RuntimeException('fixture copy');
    require_once $copy;
}
if($mode==='hook-only')add_action('admin_post_tk_mu_meta_admin_run',static function(){});
require_once $root.'/includes/class-mad4b-native-presentation-loader.php';
MAD4B_Native_Presentation_Loader_V1::boot_compatibility_admin();
$check=static function($ok,$label){if(!$ok)throw new RuntimeException($label);};
$expected=match($mode){'native'=>'loaded','legacy','class-only'=>'existing_owner','disabled'=>'module_disabled','frontend'=>'not_admin','router'=>'legacy_router_present','late'=>'registration_already_completed','hook-only'=>'existing_owner_hook_mismatch'};
$check(MAD4B_Native_Presentation_Loader_V1::status()['meta_admin_toolkit']===$expected,'loader state');
if(!in_array($mode,['native','legacy'],true)){
    $check(count($GLOBALS['hooks'])===($mode==='hook-only'?1:0)&&$GLOBALS['writes']===0,'no unexpected registration');
    echo "PASS meta-admin-toolkit $mode\n";exit;
}
$check(count($GLOBALS['hooks'])===2&&$GLOBALS['writes']===0,'bootstrap registration only');
$check(array_map(static fn($row)=>[$row[0],$row[2]],$GLOBALS['hooks'])===[['admin_menu',99],['admin_post_tk_mu_meta_admin_run',10]],'original hooks');
MAD4B_Native_Presentation_Loader_V1::boot_compatibility_admin();
$check(count($GLOBALS['hooks'])===2,'idempotent registration');
$obj=$GLOBALS['hooks'][0][1][0];
foreach([false,true] as $allowed){
    $GLOBALS['allowed']=$allowed;$caught=false;
    try{$obj->handle_action();}catch(LogicException $e){$caught=$e->getMessage()===($allowed?'nonce rejected':'Unauthorized request.');}
    $check($caught&&$GLOBALS['writes']===0,'capability and nonce enforced');
}
$call=static function($method,...$args)use($obj){return (new ReflectionMethod($obj,$method))->invoke($obj,...$args);};
$check($call('get_wpml_translation_ids','term','destinations',7)===[7,8],'term taxonomy identity and deduplication');
$check($call('object_is_supported','post','tours')&&!$call('object_is_supported','post','attachment')&&!$call('object_is_supported','post','hidden'),'scope parity');
$check($call('object_is_supported','term','destinations')&&!$call('object_is_supported','term','other'),'taxonomy scope');
$value=['ids'=>[2,3],'text'=>'quoted'];
$check($call('persist_meta_value','post',1,'field',$value)==='verified','verified array write');
$check($call('persist_meta_value','post',1,'field',$value)==='unchanged'&&$GLOBALS['writes']===1,'unchanged no write');
$check($call('persist_meta_value','post',1,'field','new',true)==='skipped'&&$GLOBALS['writes']===1,'missing only preserves');
$GLOBALS['fail']=true;
$check($call('persist_meta_value','term',8,'field','x')==='failed','failed write not success');
$GLOBALS['fail']=false;
$check($call('persist_meta_value','term',8,'field','',true)==='verified'&&metadata_exists('term',8,'field'),'empty existing value distinct from missing');
echo "PASS meta-admin-toolkit $mode\n";
