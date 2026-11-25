import pathlib,sys,base64,json
d=pathlib.Path(sys.argv[1]);print('<?php')
p='plugins/mad4b-platform/'
files={'scope/test.php':d/'scope/test.php','scope/cases.json':d/'scope/cases.json','scope/portable-tenant-loader.php':d/'scope/portable-tenant-loader.php','scope/'+p+'includes/class-mad4b-portable-module-scope.php':d/'scope/class-mad4b-portable-module-scope.php','scope/plugins/mad4b-experience/src/shared/class-mad4b-experience-site-scope.php':d/'scope/class-mad4b-experience-site-scope.php'}
for n,g in [('311-mad4b-explore-global-contrast.php','services'),('327-mad4b-fluent-passport-locale.php','presentation'),('338-mad4b-js-cpu-intelligence.php','compat')]:files['scope/'+p+'modules/'+g+'/'+n]=d/'scope'/n
for n in ['test.php','candidate.php','astra.php','astra-test.php']:files['paint/'+n]=d/'paint'/n
for n,f in files.items():print('$files["'+n+'"]=base64_decode("'+base64.b64encode(f.read_bytes()).decode()+'");')
print(r'''
$root=sys_get_temp_dir().'/mad4b-platform-qualification-'.bin2hex(random_bytes(8));mkdir($root,0700);
function run($cmd){$p=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes);$o=stream_get_contents($pipes[1]);$e=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);echo $o;if(proc_close($p)!==0||$e!=='')throw new RuntimeException($e);}
try{
 foreach($files as $n=>$body){$f=$root.'/'.$n;if(!is_dir(dirname($f)))mkdir(dirname($f),0700,true);file_put_contents($f,$body);}
 foreach(json_decode(file_get_contents($root.'/scope/cases.json'),true) as $c)run([PHP_BINARY,$root.'/scope/test.php',json_encode($c)]);
 $base=$root.'/paint';$plugins=$base.'/plugins';
 foreach(['etg-traveller-nationality-switcher','mad4b-traveller-nationality','missing'] as $n){$dir=$plugins.'/'.$n;mkdir($dir.'/assets',0700,true);file_put_contents($dir.'/provider.php','<?php class Travel_Booking_Traveller_Nationality_Switcher {}');if($n!=='missing')file_put_contents($dir.'/assets/nationality.css','/* fixture */');}
 mkdir($base.'/outside/assets',0700,true);file_put_contents($base.'/outside/provider.php','<?php class Travel_Booking_Traveller_Nationality_Switcher {}');file_put_contents($base.'/outside/assets/nationality.css','/* fixture */');
 foreach(['etg','mad4b','registered','absent','missing','outside','admin'] as $case){
 $owner=$case==='outside'?$base.'/outside/provider.php':$plugins.'/'.($case==='mad4b'?'mad4b-traveller-nationality':($case==='missing'?'missing':'etg-traveller-nationality-switcher')).'/provider.php';
 run([PHP_BINARY,$base.'/test.php',$base.'/candidate.php',$plugins,$case,$owner]);}
 foreach(['disabled','missing','enabled'] as $case)run([PHP_BINARY,$base.'/astra-test.php',$case]);
}finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
''')
