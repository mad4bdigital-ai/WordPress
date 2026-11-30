<?php
define('ABSPATH',__DIR__);define('DB_NAME','etg_commerce_staging');
$GLOBALS['env']='staging';$GLOBALS['preferred']='production';$GLOBALS['targets']=[];
function wp_get_environment_type(){return $GLOBALS['env'];}
function home_url($p){return 'https://tours.dev.mad4b.com/';}
function untrailingslashit($s){return rtrim($s,'/');}
function get_option($k,$d=[]){return $k==='mad4b_company_default_execution_environment_v1'?['demo'=>$GLOBALS['preferred']]:$d;}
function wp_is_uuid($s){return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$s)===1;}
function add_action(...$a){$GLOBALS['hooks'][]=$a;}
class MAD4B_Company_Portfolio_Manager_V1 {static function public_origin($s){return preg_match('~^https://[a-z.]+$~D',$s)?$s:'';}}
class MAD4B_Company_Execution_Resolver_V1 {static function discover(){return $GLOBALS['targets'];}}
function ck($x,$n){if(!$x)throw new Exception($n);echo "PASS $n\n";}
function target($env,$verified=true){return ['company_id'=>'demo','environment'=>$env,'site_uuid'=>'12345678-1234-1234-1234-123456789abc','canonical_origin'=>'https://'.$env.'.example','identity'=>['site_profile_v4_verified'=>$verified]];}

require $argv[1];
$c='MAD4B_Manager_Auto_Write_V1';
$GLOBALS['targets']=['demo:production'=>target('production'),'demo:staging'=>target('staging')];
ck($c::company_target('demo')['environment']==='production','default unchanged');
ck($c::company_target('demo','staging')['environment']==='staging','explicit staging');
ck($c::company_target('demo','production')['environment']==='production','explicit production');
ck($c::company_target('demo','qa')['blockers']===['requested_environment_not_verified'],'unknown explicit environment rejected');
$GLOBALS['preferred']='staging';ck($c::company_target('demo')['environment']==='staging','configured default preserved');
$GLOBALS['targets']['demo:staging']=target('staging',false);
ck($c::company_target('demo','staging')['state']==='TARGET_IDENTITY_NOT_VERIFIED','explicit unverified rejected without fallback');
ck($c::company_target('demo')['environment']==='production','implicit verified fallback preserved');
$GLOBALS['targets']['demo:staging']=target('staging');$GLOBALS['targets']['demo:staging']['site_uuid']='invalid';
ck($c::company_target('demo','staging')['state']==='TARGET_IDENTITY_NOT_VERIFIED','invalid UUID rejected');
$GLOBALS['targets']['demo:staging']=target('staging');$GLOBALS['targets']['demo:staging']['company_id']='other';
ck($c::company_target('demo','staging')['state']==='TARGET_IDENTITY_NOT_VERIFIED','cross company rejected');
ck($c::company_target('unknown','production')['state']==='TARGET_NOT_ENROLLED','unknown company rejected');
$GLOBALS['targets']['demo:production']=target('production',false);
ck($c::company_target('demo')['state']==='TARGET_IDENTITY_NOT_VERIFIED','no verified environment rejected');
$GLOBALS['env']='production';ck($c::company_target('demo','production')['state']==='RESOLVER_UNAVAILABLE','controller site gate unchanged');
ck(count($GLOBALS['hooks'])===7,'original hook count');
