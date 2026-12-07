<?php
/** Isolated source selection and immutable URL regression. */
define('ABSPATH',__DIR__.'/');
$root=dirname(__DIR__);
$tmp=sys_get_temp_dir().'/mad4b-form6-asset-'.bin2hex(random_bytes(8));
$files=[];$dirs=[];
register_shutdown_function(static function()use(&$files,&$dirs){
 foreach(array_reverse($files) as $p)if(is_file($p)||is_link($p))unlink($p);
 foreach(array_reverse($dirs) as $p)if(is_dir($p))rmdir($p);
});
function fixture_write($path,$bytes){
 global $files,$dirs;
 $pending=[];
 for($dir=dirname($path);!is_dir($dir);$dir=dirname($dir))$pending[]=$dir;
 foreach(array_reverse($pending) as $dir){mkdir($dir,0700);$dirs[]=$dir;}
 if(!in_array($path,$files,true))$files[]=$path;
 file_put_contents($path,$bytes);
}
function plugins_url($path,$owner){return 'https://fixture.invalid/plugins/'.basename(dirname($owner)).'/'.$path;}
function content_url($path){return 'https://fixture.invalid/'.$path;}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label.PHP_EOL;}
define('WPMU_PLUGIN_DIR',$tmp.'/mu-plugins');
$plugin=$tmp.'/plugins/mad4b-commerce';
$relative='legacy-mu-tree/shared-product-core/assets/';
$dir=$plugin.'/'.$relative;
$legacy=WPMU_PLUGIN_DIR.'/shared-product-core/assets/';
$name='presentation-fluent-quote-v1.js';
$bytes='const currentQuote = 1;';
$digest=hash('sha256',$bytes);
$hashed='presentation-fluent-quote-v1-'.substr($digest,0,16).'.js';
$resolver=$plugin.'/modules/presentation/company-runtime-capability-contract-v1.php';
fixture_write($resolver,file_get_contents($root.'/modules/presentation/company-runtime-capability-contract-v1.php'));
fixture_write($legacy.$name,'const legacyQuote = 1;');
fixture_write($legacy.$hashed,$bytes);
fixture_write($dir.$name,$bytes);
require $resolver;
$c=MAD4B_Company_Runtime_Capability_Contract_V1::class;
$a=$c::shared_asset($name);
ck($a['path']===$dir.$name&&$a['version']===$digest,'canonical source without published artifact');
fixture_write($dir.$hashed,$bytes);
$a=$c::shared_asset($name);
ck($a['path']===$dir.$hashed&&$a['url']==='https://fixture.invalid/plugins/mad4b-commerce/'.$relative.$hashed&&$a['version']===$digest,'verified immutable native asset selected');
fixture_write($dir.$hashed,'corrupt');
ck($c::shared_asset($name)===null,'corrupt immutable artifact rejected without fallback');
fixture_write($dir.$hashed,$bytes);
fixture_write($dir.$name,'const currentQuote = 2;');
$a=$c::shared_asset($name);
ck($a['path']===$dir.$name&&$a['version']===hash_file('sha256',$dir.$name),'changed source does not reuse old immutable artifact');
unlink($dir.$name);
$a=$c::shared_asset($name);
ck($a['path']===$legacy.$name&&$a['source']==='legacy_mu','legacy-only compatibility uses own source');
