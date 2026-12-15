<?php
// Real reflection over fixture files; no callback invocation or autoload.
$root = sys_get_temp_dir() . '/mad4b-ownership-' . bin2hex(random_bytes(8));
mkdir($root,0700); mkdir($root.'/plugins'); mkdir($root.'/plugins/example'); mkdir($root.'/mu'); mkdir($root.'/themes'); mkdir($root.'/themes/example'); mkdir($root.'/wp-includes');
register_shutdown_function(static function()use($root){
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f){
        if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());
    }rmdir($root);
});
define('ABSPATH',$root.'/');define('WP_PLUGIN_DIR',$root.'/plugins');define('WPMU_PLUGIN_DIR',$root.'/mu');define('WP_CONTENT_DIR',$root);
define('WP_CLI',true);
class WP_Hook {public $callbacks=[];}
class MAD4B_SCP_Runtime_Phase_Diagnostics {const PHASES=['plugins_loaded','init','rest_api_init'];}
file_put_contents($root.'/plugins/example/callback.php','<?php function ownership_fixture_callback(){throw new Exception("must not execute");} class OwnershipFixture {public static function run(){throw new Exception("must not execute");} public function __invoke(){throw new Exception("must not execute");}}');
file_put_contents($root.'/mu/fixture.php','<?php return function(){throw new Exception("must not execute");};');
file_put_contents($root.'/themes/example/fixture.php','<?php return function(){throw new Exception("must not execute");};');
file_put_contents($root.'/wp-includes/fixture.php','<?php return function(){throw new Exception("must not execute");};');
require $root.'/plugins/example/callback.php';
$mu=require $root.'/mu/fixture.php';$theme=require $root.'/themes/example/fixture.php';$core=require $root.'/wp-includes/fixture.php';
$loads=0;spl_autoload_register(static function($name)use(&$loads){$loads++;});
$hook=new WP_Hook();
$callbacks=['ownership_fixture_callback','OwnershipFixture::run',[OwnershipFixture::class,'run'],new OwnershipFixture(),$mu,$theme,$core,'strlen','NeverLoadedOwnership::run',['NeverLoadedOwnership','run'],['bad'=>1,'other'=>2],null];
foreach($callbacks as $i=>$cb)$hook->callbacks[10][$i]=['function'=>$cb,'accepted_args'=>1];
// Repeat at a different priority: count registrations, not unique function names.
$hook->callbacks[20]['repeat']=['function'=>'ownership_fixture_callback','accepted_args'=>0];
$GLOBALS['wp_filter']=['init'=>$hook];
$before=serialize(array_map('array_keys',$hook->callbacks));
require __DIR__.'/../includes/class-mad4b-scp-runtime-callback-ownership.php';
$r=MAD4B_SCP_Runtime_Callback_Ownership::inspect();
$n=0;function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);$GLOBALS['n']++;echo "PASS $msg\n";}
check($r['state']==='INVENTORY_ONLY'&&$r['context']==='wp_cli','explicit context');
check($r['hooks']['init']['registered_count']===13,'counts all registrations');
check($r['hooks']['init']['owners']['plugin:example']===5,'plugin callback definition ownership');
check($r['hooks']['init']['owners']['mu:fixture.php']===1,'MU ownership');
check($r['hooks']['init']['owners']['theme:example']===1,'theme ownership');
check($r['hooks']['init']['owners']['core']===1,'core ownership');
check($r['hooks']['init']['unresolved_count']===5,'unknown and internal callbacks not invented');
check(array_sum($r['hooks']['init']['owners'])===13,'complete count reconciliation');
check($r['hooks']['plugins_loaded']['registered_count']===0,'absent hook explicit');
check($r['included_file_owners']['plugin:example']===1,'included file counts');
check($loads===0,'no callback class autoload');
check(serialize(array_map('array_keys',$hook->callbacks))===$before&&$hook->callbacks[10][4]['function']===$mu,'callback identity and keys preserved');
check(!$r['callback_invocation_performed']&&!$r['timing_attribution_available']&&!$r['root_cause_proven'],'inventory never claims measured time');
check($r['read_only']&&!$r['authority_granted']&&!$r['mutation_performed'],'non-authorizing evidence');
check(strpos(json_encode($r),$root)===false&&strpos(json_encode($r),'OwnershipFixture')===false,'no raw file paths or function identities');
echo "TOTAL $n PASS\n";
