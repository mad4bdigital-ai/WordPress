import pathlib,sys,base64
d=pathlib.Path(sys.argv[1]);print('<?php')
for n in ['router.original.php','router.php','portable.original.php','portable.php','class-mad4b-runtime-load-plan.php','map.php','map.json','contract.php','router-test.php','portable-test.php','discovery.json']:
 print('$files["'+n+'"]=base64_decode("'+base64.b64encode((d/n).read_bytes()).decode()+'");')
print(r'''
$root=sys_get_temp_dir().'/mad4b-unified-plan-'.bin2hex(random_bytes(8));mkdir($root,0700);
try{foreach($files as $n=>$body)file_put_contents($root.'/'.$n,$body);
foreach([['router-test.php','router.original.php','router.php','map.php','contract.php','map.json'],['portable-test.php','.']] as $cmd){
 $p=proc_open(array_merge([PHP_BINARY],array_map(fn($n)=>$root.'/'.$n,$cmd)),[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $o=stream_get_contents($pipes[1]);$e=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);echo $o;
 if(proc_close($p)!==0||$e!=='')throw new RuntimeException($e);
}
}finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
''')
