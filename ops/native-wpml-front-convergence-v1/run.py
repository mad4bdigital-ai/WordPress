import pathlib,sys,json,base64
d=pathlib.Path(sys.argv[1]);print('<?php')
base='wp-content/plugins/mad4b-platform/'
paths={'test.php':'test.php','portable-tenant-loader.php':'portable-tenant-loader.php',base+'includes/class-mad4b-portable-module-scope.php':'class-mad4b-portable-module-scope.php',base+'includes/wpml-design-sync-policy.php':'wpml-design-sync-policy.php',base+'modules/compat/340-mad4b-critical-front-scripts.php':'340-mad4b-critical-front-scripts.php','wp-content/plugins/mad4b-experience/src/shared/class-mad4b-experience-site-scope.php':'class-mad4b-experience-site-scope.php'}
for n,f in paths.items():print('$files["'+n+'"]=base64_decode("'+base64.b64encode((d/f).read_bytes()).decode()+'");')
cases=[]
def add(label,**kw):cases.append(dict(label=label,**kw))
add('tenant explicit policy',master='yes',policy=True)
add('tenant missing setting held',policy=False)
add('tenant disabled',master='no',policy=False)
add('tenant source exclusion',master='yes',excluded=[1],policy=False)
add('tenant target exclusion',master='yes',excluded=[2],policy=False)
add('tenant owner absent',master='yes',no_owner=True,policy=False)
add('tenant host mismatch',master='yes',host='other.example',policy=False)
add('tenant WPML absent',master='yes',no_wpml=True,policy=False)
add('central original default',site='central',policy=True)
add('central missing provider',site='central',no_policy=True,policy=False)
add('central canonical asset fallback',site='central')
add('tenant canonical asset fallback')
add('tenant legacy asset precedence',asset='legacy')
add('no loader preserves original',asset='none',removed=False)
add('invalid ids preserve original',bad_ids=True,removed=False)
add('inline failure preserves original',inline_fail=True,removed=False)
add('checkout support unchanged',checkout=True,removed=False)
add('admin unchanged',admin=True,removed=False,rewrite=False,preload=False)
add('ajax unchanged',ajax=True,removed=False,rewrite=False,preload=False)
add('foreign script and poster untouched',script='https://other.example/wp-content/test.js',poster='https://other.example/wp-content/uploads/test.jpg',rewrite=False,preload=False)
add('protocol relative foreign script untouched',script='//other.example/wp-content/test.js',rewrite=False)
add('wrong port untouched',script='https://company.example:444/wp-content/test.js',rewrite=False)
add('root relative local script',script='/wp-content/test.js')
add('foreign host denied',host='other.example',removed=False,rewrite=False,preload=False)
add('poster traversal denied',poster='https://company.example/wp-content/uploads/../test.jpg',preload=False)
(d/'cases.json').write_text(json.dumps(cases,indent=2)+'\n')
print('$cases=json_decode(base64_decode("'+base64.b64encode(json.dumps(cases).encode()).decode()+'"),true);')
print(r'''
foreach($cases as $case){
 $root=sys_get_temp_dir().'/mad4b-native-front-'.bin2hex(random_bytes(8));mkdir($root,0700);
 try{foreach($files as $n=>$body){$f=$root.'/'.$n;if(!is_dir(dirname($f)))mkdir(dirname($f),0700,true);file_put_contents($f,$body);}
 $p=proc_open([PHP_BINARY,$root.'/test.php',json_encode($case)],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $o=stream_get_contents($pipes[1]);$e=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);echo $o;
 if(proc_close($p)!==0||$e!=='')throw new RuntimeException($e);
 }finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($it as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
}
''')
