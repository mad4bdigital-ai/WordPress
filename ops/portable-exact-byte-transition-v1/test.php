<?php
define('ABSPATH',__DIR__.'/');define('WP_CONTENT_DIR',__DIR__);define('WPMU_PLUGIN_DIR',__DIR__.'/mu-plugins');define('WP_PLUGIN_DIR',__DIR__.'/plugins');
define('MAD4B_TENANT_SITE_UUID','12345678-1234-1234-1234-123456789abc');define('MAD4B_TENANT_ORIGIN','https://fixture.example');define('MAD4B_TENANT_ENVIRONMENT','production');
define('LSCWP_V','7.0');define('ELEMENTOR_VERSION','4.0');
$GLOBALS['hooks']=[];$GLOBALS['writes']=0;
function add_action($n,$fn,$p=10,$a=1){$GLOBALS['hooks'][]=[$n,is_array($fn)?implode('::',$fn):(is_string($fn)?$fn:'closure'),$p,$a];}
function add_filter(...$a){add_action(...$a);}
function get_option($k,$d=false){return match($k){'home'=>MAD4B_TENANT_ORIGIN,'mad4b_scp_brand_context_profile_v1'=>['site_uuid'=>MAD4B_TENANT_SITE_UUID],'litespeed.conf.optm-css_comb','litespeed.conf.cache-mobile'=>'1',default=>$d};}
function wp_parse_url($u,$p=-1){return parse_url($u,$p);}
function untrailingslashit($s){return rtrim($s,'/');}
function wp_get_environment_type(){return 'production';}
function wp_is_uuid($s){return $s===MAD4B_TENANT_SITE_UUID;}
function update_option(...$a){$GLOBALS['writes']++;}
require __DIR__.'/plan.php';require __DIR__.'/contract.php';
$manifest=json_decode(file_get_contents(__DIR__.'/map.json'),true);$entries=$manifest['ordered_entries'];$index=array_column($entries,1,0);
$data=json_decode(file_get_contents(__DIR__.'/readback.json'),true);
$names=array_column($data['rows'],'module');$reviewed=[];
foreach($data['rows'] as $r){
 $n=$r['module'];$legacy=WPMU_PLUGIN_DIR.'/portable-modules/'.$n;
 if($r['byte_equal_legacy']){
  $reviewed[$n]=$r['sha256'];$canonical=WP_CONTENT_DIR.'/plugins/'.$index[$n];
  if(!is_dir(dirname($canonical)))mkdir(dirname($canonical),0700,true);
  copy(__DIR__.'/sources/'.$n,$legacy);copy(__DIR__.'/sources/'.$n,$canonical);
 }else file_put_contents($legacy,'<?php /* inert unqualified module */');
}
function ck($x,$l){if(!$x)throw new RuntimeException($l);}
function reject($fn,$expected){try{$fn();}catch(RuntimeException $e){ck($e->getMessage()===$expected,$e->getMessage());return;}throw new RuntimeException('expected refusal '.$expected);}
$case=$argv[1];
$plan=fn($r,$m=null)=>MAD4B_Runtime_Load_Plan_V1::portable_transition($names,$entries,$m??$manifest,$r);
if($case==='old'||$case==='new'){
 $paths=$case==='old'?MAD4B_Runtime_Load_Plan_V1::portable($names):$plan($reviewed);
 ck(count($paths)===18&&array_map('basename',$paths)===$names,'original order');
 foreach($paths as $p)require_once $p;
 MAD4B_LSC_Local_Provider_V1::boot();
 echo json_encode(['hooks'=>$GLOBALS['hooks'],'identity'=>MAD4B_LSC_Local_Provider_V1::identity(),'eligible'=>MAD4B_LSC_Local_Provider_V1::local_css_eligible(),'writes'=>$GLOBALS['writes']]);
 exit;
}
$n=array_key_first($reviewed);$legacy=WPMU_PLUGIN_DIR.'/portable-modules/'.$n;$canonical=WP_CONTENT_DIR.'/plugins/'.$index[$n];
switch($case){
 case 'empty':ck($plan([])===MAD4B_Runtime_Load_Plan_V1::portable($names),'unchanged');break;
 case 'unknown':reject(fn()=>$plan(['unknown.php'=>str_repeat('a',64)]),'MAD4B_TRANSITION_NOT_SELECTED');break;
 case 'unselected':$other=array_values(array_diff(array_keys($index),$names))[0];reject(fn()=>$plan([$other=>str_repeat('a',64)]),'MAD4B_TRANSITION_NOT_SELECTED');break;
 case 'tamper':$manifest['ordered_entries_sha256']=str_repeat('0',64);reject(fn()=>$plan($reviewed,$manifest),'MAD4B_TRANSITION_MAP_INVALID');break;
 case 'root':file_put_contents(WPMU_PLUGIN_DIR.'/'.$n,'<?php');reject(fn()=>$plan($reviewed),'MAD4B_TRANSITION_PATH_CONFLICT');break;
 case 'missing':unlink($canonical);reject(fn()=>$plan($reviewed),'MAD4B_TRANSITION_PATH_CONFLICT');break;
 case 'legacy_missing':unlink($legacy);reject(fn()=>$plan($reviewed),'MAD4B_TRANSITION_NOT_SELECTED');break;
 case 'drift':file_put_contents($canonical,'<?php /* drift */');reject(fn()=>$plan($reviewed),'MAD4B_TRANSITION_DIGEST_MISMATCH');break;
 case 'legacy_drift':file_put_contents($legacy,'<?php /* drift */');reject(fn()=>$plan($reviewed),'MAD4B_TRANSITION_DIGEST_MISMATCH');break;
 case 'symlink':unlink($canonical);symlink($legacy,$canonical);reject(fn()=>$plan($reviewed),'MAD4B_TRANSITION_PATH_CONFLICT');break;
 case 'loaded':require_once $legacy;reject(fn()=>$plan($reviewed),'MAD4B_TRANSITION_ALREADY_LOADED');break;
 case 'selection':$paths=$plan($reviewed);foreach($paths as $p){$name=basename($p);ck(str_starts_with($p,WP_CONTENT_DIR.'/plugins/')===isset($reviewed[$name]),'only reviewed paths');}break;
 default:throw new RuntimeException('unknown case');
}
echo 'PASS '.$case."\n";
