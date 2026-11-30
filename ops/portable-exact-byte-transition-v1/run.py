import pathlib,sys,base64,json
d=pathlib.Path(sys.argv[1]);print('<?php')
for n in ['test.php','plan.php','contract.php','map.json','readback.json']:
 print('$files["'+n+'"]=base64_decode("'+base64.b64encode((d/n).read_bytes()).decode()+'");')
for row in json.loads((d/'readback.json').read_text())['rows']:
 if row['byte_equal_legacy']:
  n=row['module'];print('$files["sources/'+n+'"]=base64_decode("'+base64.b64encode((d/n).read_bytes()).decode()+'");')
print(r'''
$results=[];
foreach(['old','new','empty','unknown','unselected','tamper','root','missing','legacy_missing','drift','legacy_drift','symlink','loaded','selection'] as $case){
 $root=sys_get_temp_dir().'/mad4b-transition-'.bin2hex(random_bytes(8));mkdir($root,0700);
 try{mkdir($root.'/mu-plugins/portable-modules',0700,true);
 foreach($files as $n=>$body){$f=$root.'/'.$n;if(!is_dir(dirname($f)))mkdir(dirname($f),0700,true);file_put_contents($f,$body);}
 $p=proc_open([PHP_BINARY,$root.'/test.php',$case],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $o=stream_get_contents($pipes[1]);$e=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
 if(proc_close($p)!==0||$e!=='')throw new RuntimeException($e);
 if(in_array($case,['old','new'],true))$results[$case]=json_decode($o,true,512,JSON_THROW_ON_ERROR);else echo $o;
 }finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isDir()&&!$f->isLink())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
}
if($results['old']!==$results['new']||$results['new']['writes']!==0||!$results['new']['eligible'])throw new RuntimeException('behavior divergence');
echo 'PASS exact original versus canonical actual hook registration and CSS eligibility ('.count($results['new']['hooks'])." hooks)\n";
''')
