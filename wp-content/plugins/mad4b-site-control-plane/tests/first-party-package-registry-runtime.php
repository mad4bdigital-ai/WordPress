<?php
/** Package-only contracts must never change the mandatory runtime catalog. */
define('ABSPATH', __DIR__.'/');
define('MAD4B_SCP_DIR', dirname(__DIR__).'/');
function apply_filters($name,$value){return $value;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_normalize_path($v){return str_replace(chr(92),'/',$v);}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function wp_http_validate_url($url){return $url;}
class WP_Error { public function __construct($code,$message,$data=null){} }
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-provider-contracts.php';
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-plugin-package.php';
require MAD4B_SCP_DIR.'includes/class-mad4b-scp-package-route-resolver.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$d=json_decode(file_get_contents(MAD4B_SCP_DIR.'config/certified-providers.json'),true);
$sources=json_decode(file_get_contents(MAD4B_SCP_DIR.'config/cross-plugin-sources.json'),true)['sources'];
$base=MAD4B_SCP_Provider_Contracts::all(); $packages=MAD4B_SCP_Provider_Contracts::package_inventory();
check($base===$d['providers'],'runtime catalog changed');
check(count($packages)===count($base)+count($d['package_only_providers']),'package inventory count mismatch');
$validator=new ReflectionMethod('MAD4B_SCP_Provider_Contracts','valid_package_only');
$authority=new ReflectionMethod('MAD4B_SCP_Plugin_Package','authority');
$guard=new ReflectionMethod('MAD4B_SCP_Plugin_Package','certified_upstream_release_state');
foreach(array($validator,$authority,$guard) as $method)if(PHP_VERSION_ID<80100)$method->setAccessible(true);
foreach($d['package_only_providers'] as $id=>$row){
    check(!isset($base[$id])&&!in_array($id,MAD4B_SCP_Provider_Contracts::required_providers(),true),'optional provider became required');
    check(MAD4B_SCP_Provider_Contracts::get($id)===array(),'behavioral authority inferred');
    check(MAD4B_SCP_Provider_Contracts::get_for_version($id,$row['version'])===array(),'runtime version certificate inferred');
    check(MAD4B_SCP_Provider_Contracts::package_contract($id)===$row,'native row missing');
    $a=$authority->invoke(null,$id,''); check(is_array($a)&&$a['archive_sha256']===$row['archive_sha256']&&$a['critical_files']===$row['critical_files'],'native package identity mismatch');
    check($guard->invoke(null,$a)['available']===true,'canonical native source rejected');
    foreach(array('production_authorized'=>true,'runtime_capability_certified'=>true,'site_write_authorized'=>true,'source_commit_sha'=>str_repeat('a',40),'archive_sha256'=>str_repeat('b',64),'critical_files'=>array(),'archive_bytes'=>0) as $k=>$v){$bad=array_replace($row,array($k=>$v));check(!$validator->invoke(null,$id,$bad,$sources),'invalid package row accepted '.$k);}
    $route=MAD4B_SCP_Package_Route_Resolver::resolve($id,'staging',$packages);check($route['route']==='certified_provider_package'&&!$route['site_write_authorized']&&!$route['auto_apply_allowed'],'staging routing grants authority');
    $prod=MAD4B_SCP_Package_Route_Resolver::resolve($id,'production',$packages);check(!$prod['eligible_to_plan']&&!$prod['site_write_authorized'],'production route widened');
    $ev_hist='mad4b-component-history-'.$id.'-'.$row['source_commit_sha'].'-'.str_repeat('c',64).'.zip';
    $ev_direct='mad4b-component-evidence-'.$row['source_commit_sha'].'-'.str_repeat('d',64).'.zip';
    $ev_bad='mad4b-component-untrusted-'.$row['source_commit_sha'].'-'.str_repeat('e',64).'.zip';
    check($validator->invoke(null,$id,array_replace($row,array('evidence_asset'=>$ev_hist)),$sources),'history evidence_asset rejected');
    check($validator->invoke(null,$id,array_replace($row,array('evidence_asset'=>$ev_direct)),$sources),'direct evidence_asset rejected');
    check(!$validator->invoke(null,$id,array_replace($row,array('evidence_asset'=>$ev_bad)),$sources),'untrusted evidence_asset accepted');
    echo 'FIRST_PARTY_PACKAGE_ONLY: PASS '.$id.' '.count($row['critical_files']).PHP_EOL;
}
check(!isset($packages['unknown-component']),'unknown provider admitted');
echo 'FIRST_PARTY_PACKAGE_ONLY_REGISTRY: PASS'.PHP_EOL;
