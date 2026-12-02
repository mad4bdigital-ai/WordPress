<?php
/** Pure PHP, read-only runtime ownership evidence tests. */
declare(strict_types=1);
error_reporting(E_ALL);
$root=sys_get_temp_dir().'/mad4b-owner-test-'.bin2hex(random_bytes(5));
$pluginDir=$root.'/wp-content/plugins';$muDir=$root.'/wp-content/mu-plugins';
$layout=$argv[1]??'src';
if(!in_array($layout,['src','modules/operations','legacy-mu-tree/shared-product-core/adapters'],true))throw new RuntimeException('fixture layout');
if(!mkdir($pluginDir.'/mad4b-example/'.$layout,0700,true) || !mkdir($muDir,0700,true))throw new RuntimeException('fixture dirs');
define('ABSPATH',$root.'/');define('WP_CLI',true);
define('WP_PLUGIN_DIR',$pluginDir);define('WPMU_PLUGIN_DIR',$muDir);
function home_url(string $path='/'):string{return 'https://example.invalid'.$path;}
function wp_json_encode($data,int $flags=0):string{return json_encode($data,$flags|JSON_THROW_ON_ERROR);}
$old=$muDir.'/357-example.php';$new=$pluginDir.'/mad4b-example/'.$layout.'/bridge.php';
file_put_contents($old,'<?php class TestLegacyModule { public static function handler():void {} }');
file_put_contents($new,'<?php class TestPluginModule { public static function handler():void {} }');
file_put_contents($pluginDir.'/mad4b-example/mad4b-portability.json',json_encode([
  'contract'=>'mad4b.plugin-portability-profile.v1','plugin'=>'mad4b-example',
  'company_specific_legacy_mu_replacements'=>[[
    'legacy_file'=>'357-example.php','replacement'=>$layout.'/bridge.php',
    'reconcile_contract'=>'mad4b.test-owner-v1','owner_class'=>'TestLegacyModule']],
],JSON_THROW_ON_ERROR));
require $old;require $new;
$observer=getenv('MAD4B_OBSERVER_SOURCE_FILE')?:dirname(__DIR__).'/runtime_owner_observer.php';
if(!is_file($observer))throw new RuntimeException('missing observer');
$GLOBALS['wp_filter']=[];
ob_start();require $observer;$first=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
if($first['relations'][0]['state']!=='OWNER_UNPROVEN')throw new RuntimeException('no hook evidence must not infer owner');
if(($first['relations'][0]['owner_class_observation']['declared_by']??null)!=='legacy'||$first['relations'][0]['owner_class_observation']['authorizing']!==false)throw new RuntimeException('class-only observation missing or authorizing');
echo 'PASS class owner observed without hook or authority inference'.PHP_EOL;
$set=function(bool $legacy,bool $canonical):void {
  $hooks=[];
  if($legacy)$hooks[]=['function'=>['TestLegacyModule','handler']];
  if($canonical)$hooks[]=['function'=>['TestPluginModule','handler']];
  $GLOBALS['wp_filter']=['init'=>(object)['callbacks'=>[10=>$hooks]]];
};
foreach([
  'legacy'=>[true,false,'LEGACY_HOOK_OWNER_OBSERVED'],
  'canonical'=>[false,true,'PLUGIN_HOOK_OWNER_OBSERVED'],
  'both'=>[true,true,'DUAL_HOOK_OWNERS_CONFLICT'],
  'none'=>[false,false,'OWNER_UNPROVEN'],
] as $case=>$inputs){
    [$legacy,$canonical,$wanted]=$inputs;$set($legacy,$canonical);
    $result=mad4b_company_owner_observe_v1();
    $entry=$result['relations'][0];
    if($entry['state']!==$wanted)throw new RuntimeException($case.' wrong state '.$entry['state']);
    if($result['mutation_performed']!==false || $entry['functional_parity_certified']!==false ||
       $entry['signed_transition_authority']!==false)throw new RuntimeException('read-only contract broken');
    if(!$entry['legacy']['file_present'] || !$entry['canonical']['file_present'])throw new RuntimeException('files lost');
    echo 'PASS '.$case.' '.$entry['state'].PHP_EOL;
}
if($first['native_principal_observation']!==null)throw new RuntimeException('missing provider inferred');
if(true){
class MAD4B_SCP_Site_Profile {
  static $enrolled=true;
  static function origin_enrolled(){return self::$enrolled;}
  static function site_uuid(){return '11111111-1111-4111-8111-111111111111';}
  static function current_origin(){return 'https://example.invalid';}
  static function current_environment(){return 'staging';}
}
class MAD4B_Authority_Enrollment_Read_Interface {
  static $authorizing=false;
  static function native_provider_inventory(){return ['contract'=>'mad4b.native-wordpress-principal-inventory.v1','authorization_conferred'=>self::$authorizing,'execution_ready'=>false,'registered_abilities'=>['seo/update-meta']];}
}
}
$a=mad4b_company_owner_observe_v1()['native_principal_observation'];
if($a['site_uuid']!==MAD4B_SCP_Site_Profile::site_uuid()||$a['environment']!=='staging'||$a['canonical_origin']!=='https://example.invalid'||$a['authorizing']!==false)throw new RuntimeException('exact observation invalid');
echo 'PASS exact local authority inventory'.PHP_EOL;
MAD4B_SCP_Site_Profile::$enrolled=false;
if(mad4b_company_owner_observe_v1()['native_principal_observation']!==null)throw new RuntimeException('unenrolled origin inferred');
echo 'PASS unenrolled origin rejected'.PHP_EOL;
MAD4B_SCP_Site_Profile::$enrolled=true;MAD4B_Authority_Enrollment_Read_Interface::$authorizing=true;
if(mad4b_company_owner_observe_v1()['native_principal_observation']!==null)throw new RuntimeException('authorizing metadata accepted');
echo 'PASS authorizing metadata rejected'.PHP_EOL;
$GLOBALS['wp_filter']=[
 'wp_ajax_nopriv_fixture_read'=>(object)['callbacks'=>[10=>[['function'=>['TestPluginModule','handler'],'accepted_args'=>1]]]],
 'wp_ajax_fixture_write'=>(object)['callbacks'=>[10=>[['function'=>['TestLegacyModule','handler']]]]],
 'wp_ajax_nopriv_fixture_unknown'=>(object)['callbacks'=>[10=>[['function'=>static function(){}]]]]
];
$inventory=mad4b_ajax_operation_observe_v1();$ops=array_column($inventory['operations'],null,'action');
if(count($ops)!==3||!$ops['fixture_read']['resolved']||!$ops['fixture_read']['anonymous']||
    !$ops['fixture_write']['resolved']||$ops['fixture_write']['anonymous']||
    $ops['fixture_unknown']['resolved']||$ops['fixture_unknown']['callback_digest']!==null||
    $inventory['authorizing']||$inventory['read_only_certified'])throw new RuntimeException('ajax discovery invalid');
if(str_contains(json_encode($inventory),$root))throw new RuntimeException('absolute path leaked');
$before=$ops['fixture_read']['callback_digest'];
file_put_contents($new,"\n// fixture source drift",FILE_APPEND);
$after=array_column(mad4b_ajax_operation_observe_v1()['operations'],null,'action')['fixture_read']['callback_digest'];
if($before===$after)throw new RuntimeException('source drift not detected');
echo 'PASS dynamic AJAX inventory, unresolved closures, source fingerprints and privacy'.PHP_EOL;
$files=glob($root.'/wp-content/plugins/mad4b-example/*');
if(!is_file($old)||!is_file($new))throw new RuntimeException('read-only probe modified files');
$paths=[$pluginDir.'/mad4b-example/mad4b-portability.json',$old,$new];
foreach($paths as $p)unlink($p);
$dir=dirname($new);while($dir!==$pluginDir){rmdir($dir);$dir=dirname($dir);}rmdir($pluginDir);rmdir($muDir);rmdir($root.'/wp-content');rmdir($root);
echo 'PASS runtime-owner-observer 4/4 observational states'.PHP_EOL;
