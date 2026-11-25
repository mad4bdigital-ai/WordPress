import pathlib,sys,base64,json
d=pathlib.Path(sys.argv[1]);print('<?php')
s=(d/'349-mad4b-wpml-design-reconciliation.php').read_text()
policy='<?php\n'+s[s.index('function mad4b_wpml_auto_sync_allowed_v1'):s.index('final class MAD4B_WPML_Design_Reconciliation_V1')]
(d/'policy.php').write_text(policy)
paths={'test.php':'test.php','policy.php':'policy.php','portable-tenant-loader.php':'portable-tenant-loader.php','plugins/mad4b-platform/includes/class-mad4b-portable-module-scope.php':'class-mad4b-portable-module-scope.php','plugins/mad4b-experience/src/shared/class-mad4b-experience-site-scope.php':'class-mad4b-experience-site-scope.php'}
for n in ['301-mad4b-elementor-localization.php','305-mad4b-elementor-style-parity.php']:paths['plugins/mad4b-platform/modules/presentation/'+n]=n
for n,f in paths.items():print('$files["'+n+'"]=base64_decode("'+base64.b64encode((d/f).read_bytes()).decode()+'");')
cases=[]
for module in ['301','305']:
 def add(label,expected=0,**kw):cases.append({'label':module+' '+label,'module':module,'expected':expected,**kw})
 add('tenant eligible non-six-language locale',1)
 add('central eligible',1,site='central')
 add('preview',apply=False)
 add('policy absent',policy=False,error=True)
 add('master disabled',master=False,error=True)
 add('source excluded',excluded=[1],error=module=='301')
 add('target excluded',excluded=[2])
 add('wrong target trid',wrong_trid=True)
 add('wrong target language',wrong_lang=True)
 add('wrong target type',wrong_type=True)
 add('bad backup readback',bad_backup=True,error=True)
(d/'cases.json').write_text(json.dumps(cases,indent=2)+'\n')
print('$cases=json_decode(base64_decode("'+base64.b64encode(json.dumps(cases).encode()).decode()+'"),true);')
print(r'''
$root=sys_get_temp_dir().'/mad4b-wpml-scope-'.bin2hex(random_bytes(8));mkdir($root,0700);
foreach($files as $n=>$body){$f=$root.'/'.$n;if(!is_dir(dirname($f)))mkdir(dirname($f),0700,true);file_put_contents($f,$body);}
try{foreach($cases as $case){
 $p=proc_open([PHP_BINARY,$root.'/test.php',json_encode($case)],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $o=stream_get_contents($pipes[1]);$e=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);echo $o;
 if(proc_close($p)!==0||$e!=='')throw new RuntimeException($e);
}}finally{
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($it as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
''')
