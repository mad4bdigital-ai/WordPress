import pathlib,sys,base64,json,re
d=pathlib.Path(sys.argv[1]);print('<?php')
base='wp-content/plugins/mad4b-experience/src/'
files={'test.php':'test.php',base+'shared/scope.php':'scope.php'}
for group in ['presentation','visitor']:
 f=group+'.php';files[base+group+'/bootstrap.php']=f
 raw=(d/f).read_text();rows=re.findall(r"'([a-z0-9-]+)'\s*=>\s*'([a-zA-Z0-9._/-]+\.php)'",re.search(r'const MODULES\s*=\s*\[([^\]]*)\]',raw)[1])
 for _,p in rows:
  n=pathlib.Path(p).name
  files[base+group+'/modules/'+p]=n if (d/n).exists() else None
for n,p in json.loads((d/'paths.json').read_text()).items():
 if '/assets/' in p:files[p]=n
for path,n in files.items():
 b=(d/n).read_bytes() if n else b'<?php /* inert unrelated feature */'
 print('$files["'+path+'"]=base64_decode("'+base64.b64encode(b).decode()+'");')
print(r'''
foreach(['home','lazy_off','already_done','tour','property','archive','off','wrong_env','legacy_loaded'] as $case){
 $root=sys_get_temp_dir().'/mad4b-experience-'.bin2hex(random_bytes(8));mkdir($root,0700);
 try{foreach($files as $n=>$body){$f=$root.'/'.$n;if(!is_dir(dirname($f)))mkdir(dirname($f),0700,true);file_put_contents($f,$body);}
 $p=proc_open([PHP_BINARY,$root.'/test.php',$case],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $o=stream_get_contents($pipes[1]);$e=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);echo $o;
 if(proc_close($p)!==0||$e!=='')throw new RuntimeException($e);
 }finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
}
''')
