import pathlib,sys,base64
d=pathlib.Path(sys.argv[1]);print('<?php')
base='wp-content/plugins/mad4b-platform/'
paths={'test.php':'test.php','portable.php':'portable.php',base+'includes/class-mad4b-portable-module-scope.php':'scope.php',base+'modules/compat/341.php':'341.php',base+'modules/compat/342.php':'342.php','wp-content/plugins/mad4b-experience/src/shared/class-mad4b-experience-site-scope.php':'experience.php'}
for n,f in paths.items():print('$files["'+n+'"]=base64_decode("'+base64.b64encode((d/f).read_bytes()).decode()+'");')
print(r'''
$root=sys_get_temp_dir().'/mad4b-archive-'.bin2hex(random_bytes(8));mkdir($root,0700);
try{foreach($files as $n=>$body){$f=$root.'/'.$n;if(!is_dir(dirname($f)))mkdir(dirname($f),0700,true);file_put_contents($f,$body);}
$p=proc_open([PHP_BINARY,$root.'/test.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
$o=stream_get_contents($pipes[1]);$e=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);echo $o;if(proc_close($p)!==0||$e!=='')throw new RuntimeException($e);
}finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
'''.replace('RecursiveIteratorIteratorIterator','RecursiveIteratorIterator'))
