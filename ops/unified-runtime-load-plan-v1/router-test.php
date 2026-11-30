<?php
// Hermetic actual-router test; module bodies are inert order-recording fixtures.
function run_case(string $router,string $map,string $contract,string $json,string $case):array {
 $root=sys_get_temp_dir().'/mad4b-router-fixture-'.bin2hex(random_bytes(8));
 mkdir($root,0700);mkdir($root.'/mu-plugins/assets',0700,true);
 mkdir($root.'/plugins/mad4b-platform/config',0700,true);
 mkdir($root.'/plugins/mad4b-platform/includes',0700,true);
 try {
  copy($router,$root.'/router.php');copy($map,$root.'/plugins/mad4b-platform/config/ordered-mu-map.php');
  copy($contract,$root.'/plugins/mad4b-platform/includes/class-mad4b-mu-map-contract.php');
  copy(dirname($router).'/class-mad4b-runtime-load-plan.php',$root.'/plugins/mad4b-platform/includes/class-mad4b-runtime-load-plan.php');
  copy($json,$root.'/plugins/mad4b-platform/config/ordered-mu-map-contract.json');
  $manifest=json_decode(file_get_contents($json),true,512,JSON_THROW_ON_ERROR);
  $rows=$manifest['ordered_entries'];
  foreach($rows as [$name,$relative]){
   $file=$root.'/plugins/'.$relative;
   if(!is_dir(dirname($file)))mkdir(dirname($file),0700,true);
   file_put_contents($file,'<?php $GLOBALS["trace"][]='.var_export($name,true).';');
  }
  $last=end($rows);
  if($case==='missing')unlink($root.'/plugins/'.$last[1]);
  if($case==='invalid_map'){ $manifest['ordered_entries_sha256']=str_repeat('0',64);file_put_contents($root.'/plugins/mad4b-platform/config/ordered-mu-map-contract.json',json_encode($manifest));}
  if($case==='legacy'){[$name,$path]=$rows[0];file_put_contents($root.'/mu-plugins/'.$name,'<?php $GLOBALS["trace"][]="legacy:".'.var_export($name,true).';');}
  if($case==='registry')file_put_contents($root.'/mu-plugins/assets/mad4b-public-route-registry-v1.php','<?php return ["/published-article/"=>true];');
  $child=<<<'CHILD'
<?php
define('ABSPATH',__DIR__);define('WP_CONTENT_DIR',__DIR__);define('WPMU_PLUGIN_DIR',__DIR__.'/mu-plugins');
$GLOBALS['trace']=[];$case=$argv[1];
$_SERVER=['REQUEST_METHOD'=>'GET','REQUEST_URI'=>'/','QUERY_STRING'=>'','HTTP_COOKIE'=>'','HTTP_AUTHORIZATION'=>''];
if($case==='cli')define('WP_CLI',true);
if($case==='rest')$_SERVER['REQUEST_URI']='/wp-json/mad4b/v1/status';
if($case==='unknown')$_SERVER['REQUEST_URI']='/unknown/';
if($case==='registry')$_SERVER['REQUEST_URI']='/published-article/';
if($case==='auth')$_SERVER['HTTP_AUTHORIZATION']='fixture';
if($case==='cookie')$_SERVER['HTTP_COOKIE']='wordpress_logged_in_fixture=x';
if($case==='query')$_SERVER['QUERY_STRING']='x=1';
if($case==='post')$_SERVER['REQUEST_METHOD']='POST';
if($case==='head')$_SERVER['REQUEST_METHOD']='HEAD';
if(in_array($case,['missing','invalid_map','legacy','repeat'],true))define('WP_CLI',true);
$error=null;
try{require __DIR__.'/router.php';if($case==='repeat')require __DIR__.'/router.php';}catch(Throwable $e){$error=$e->getMessage();}
echo json_encode(['trace'=>$GLOBALS['trace'],'error'=>$error],JSON_THROW_ON_ERROR);
CHILD;
  file_put_contents($root.'/child.php',$child);
  $process=proc_open([PHP_BINARY,$root.'/child.php',$case],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
  if(!is_resource($process))throw new RuntimeException('fixture subprocess unavailable');
  $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
  if(proc_close($process)!==0||$err!=='')throw new RuntimeException($err);
  return json_decode($out,true,512,JSON_THROW_ON_ERROR);
 } finally {
  $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
  foreach($it as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);
 }
}
function ck($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
[$script,$original,$candidate,$map,$contract,$json]=$argv;
$rows=json_decode(file_get_contents($json),true,512,JSON_THROW_ON_ERROR)['ordered_entries'];
$expected=array_column($rows,0);
foreach(['cli','rest','unknown','auth','cookie','query','post','repeat','legacy','public','head','registry','invalid_map'] as $case){
 $a=run_case($original,$map,$contract,$json,$case);
 $b=run_case($candidate,$map,$contract,$json,$case);
 ck($a===$b,'original parity '.$case);
 if(in_array($case,['cli','rest','unknown','auth','cookie','query','post','repeat'],true))ck($b['error']===null&&$b['trace']===$expected,'exact full map '.$case);
 if(in_array($case,['public','head','registry'],true))ck($b['error']===null&&count($b['trace'])===count($expected)-14,'original public defer '.$case);
 if($case==='legacy')ck($b['error']===null&&$b['trace'][0]==='legacy:'.$expected[0]&&count($b['trace'])===count($expected),'legacy precedence without duplicate');
 if($case==='invalid_map')ck($b['error']==='MAD4B_MU_MAP_INTEGRITY_MISMATCH'&&$b['trace']===[],'tampered map rejected before load');
}
$a=run_case($original,$map,$contract,$json,'missing');$b=run_case($candidate,$map,$contract,$json,'missing');
ck($a['trace']===[],'previous preflight rejects missing module');
ck($b['trace']===[]&&$b['error']===$a['error']&&str_starts_with($b['error'],'MAD4B_ORDERED_MODULE_MISSING:'),'candidate missing module rejected before any module load');
echo 'MAP_COUNT='.count($expected)."\n";
