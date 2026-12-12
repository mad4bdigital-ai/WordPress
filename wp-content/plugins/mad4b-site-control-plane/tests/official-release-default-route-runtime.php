<?php
/** Ordinary update source defaults, separate from Selected-HEAD authorization. */
define('ABSPATH', __DIR__);
$GLOBALS['stored'] = null;
$GLOBALS['env'] = 'staging';
function get_option($key,$default=null) { return $key==='mad4b_release_source_request_v1' ? ($GLOBALS['stored']??$default) : $default; }
function wp_get_environment_type(){return $GLOBALS['env'];}
class MAD4B_Release_Source_Admission {
    static function request(){return is_array($GLOBALS['stored'])?$GLOBALS['stored']:array();}
    static function validate_selection($kind,$ref){return in_array($kind,array('local_integration','github_master','github_candidate','live_toursdev'),true)?array('type'=>$kind,'reference'=>$ref):false;}
}
require dirname(__DIR__).'/includes/class-mad4b-scp-package-route-resolver.php';
function ck($pass,$label){if(!$pass)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
function request_fixture($kind,$ref=''){return array('contract'=>'mad4b.release-source-request.v1','authorizing'=>false,'type'=>$kind,'reference'=>$ref);}
foreach(array('local','development','staging','production') as $env){
    $GLOBALS['env']=$env;
    $r=MAD4B_SCP_Package_Route_Resolver::resolve('mad4b',$env,array());
    ck($r['route']==='control_plane_official_release'&&!$r['site_write_authorized']&&!$r['eligible_to_plan']&&!$r['auto_apply_allowed'],'unconfigured official default '.$env);
}
$GLOBALS['env']='staging';
ck(!MAD4B_SCP_Package_Route_Resolver::staging_local_route(),'default official staging native route');
ck(MAD4B_SCP_Package_Route_Resolver::local_source_selected(),'selected-head policy unchanged');
$GLOBALS['stored']=request_fixture('github_master');
ck(MAD4B_SCP_Package_Route_Resolver::official_release_selected(),'stored master preference');
foreach(array(request_fixture('local_integration','fix/local'),request_fixture('github_candidate','fix/pr'),request_fixture('live_toursdev'),request_fixture('unknown'),array('type'=>'github_master'),array(),false,'malformed') as $i=>$fixture){
    $GLOBALS['stored']=$fixture;
    ck(!MAD4B_SCP_Package_Route_Resolver::official_release_selected() && MAD4B_SCP_Package_Route_Resolver::staging_local_route(),'preserve nonofficial or invalid stored selection '.$i);
}
define('MAD4B_SCP_RELEASE_SOURCE_PROVIDER','github');
ck(MAD4B_SCP_Package_Route_Resolver::official_release_selected(),'explicit official configuration preserved');
echo "OFFICIAL_RELEASE_DEFAULT_ROUTE_PASS\n";
