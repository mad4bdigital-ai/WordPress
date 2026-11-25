<?php
function run_portable($root,$loader,$case){
 $dir=$root.'/'.bin2hex(random_bytes(8));mkdir($dir,0700);
 mkdir($dir.'/mu-plugins/portable-modules',0700,true);
 mkdir($dir.'/mu-plugins/shared-product-core',0700,true);
 mkdir($dir.'/plugins/mad4b-platform/includes',0700,true);
 copy($loader,$dir.'/mu-plugins/loader.php');
 copy($root.'/class-mad4b-runtime-load-plan.php',$dir.'/plugins/mad4b-platform/includes/class-mad4b-runtime-load-plan.php');
 $names=array_column(json_decode(file_get_contents($root.'/discovery.json'),true)['portable'],'module');
 foreach($names as $n)if(!($case==='missing'&&$n===end($names)))file_put_contents($dir.'/mu-plugins/portable-modules/'.$n,'<?php $GLOBALS["trace"][]='.var_export($n,true).';');
 file_put_contents($dir.'/mu-plugins/shared-product-core/core.php','<?php $GLOBALS["trace"][]="core";');
 $child=<<<'CHILD'
<?php
define('ABSPATH',__DIR__);define('WP_CONTENT_DIR',__DIR__);define('WPMU_PLUGIN_DIR',__DIR__.'/mu-plugins');
define('MAD4B_TENANT_COMPANY_CODE','fixture');define('MAD4B_TENANT_ORIGIN','https://fixture.example');define('MAD4B_TENANT_SITE_UUID','12345678-1234-1234-1234-123456789abc');define('MAD4B_TENANT_ENVIRONMENT','production');
$case=$argv[1];$_SERVER['HTTP_HOST']=$case==='host'?'other.example':'fixture.example';
function wp_is_uuid($s){return true;}function wp_parse_url($s,$p=-1){return parse_url($s,$p);}
function get_option($n,$d=''){global $case;return $case==='origin'?'https://other.example':'https://fixture.example';}
function wp_get_environment_type(){global $case;return $case==='environment'?'staging':'production';}
function add_filter(...$a){$GLOBALS['trace'][]='date_filter';}
$GLOBALS['trace']=[];require WPMU_PLUGIN_DIR.'/loader.php';
echo json_encode($GLOBALS['trace']);
CHILD;
 file_put_contents($dir.'/child.php',$child);
 $p=proc_open([PHP_BINARY,$dir.'/child.php',$case],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $o=stream_get_contents($pipes[1]);$e=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
 if(proc_close($p)!==0||$e!=='')throw new RuntimeException($e);
 return json_decode($o,true,512,JSON_THROW_ON_ERROR);
}
$root=$argv[1];$names=array_column(json_decode(file_get_contents($root.'/discovery.json'),true)['portable'],'module');
foreach(['valid','missing','host','origin','environment'] as $case){
 $a=run_portable($root,$root.'/portable.original.php',$case);
 $b=run_portable($root,$root.'/portable.php',$case);
 $expected=in_array($case,['host','origin','environment'],true)?[]:array_merge(['core','date_filter'],$case==='missing'?array_slice($names,0,-1):$names);
 if($a!==$b||$b!==$expected)throw new RuntimeException('portable divergence '.$case);
 echo "PASS portable $case\n";
}
