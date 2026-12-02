<?php
require dirname(__DIR__).'/architecture_filesystem_observation.php';
$root=sys_get_temp_dir().'/mad4b-fs-test-'.bin2hex(random_bytes(12));
mkdir($root,0700);mkdir($root.'/files',0700);
try{
    file_put_contents($root.'/files/secret-a','first');
    file_put_contents($root.'/files/secret-b','delete');
    $m=new MAD4B_Architecture_Filesystem_Observation($root,['fixture'=>'files','missing'=>'absent']);
    $m->begin();
    file_put_contents($root.'/files/secret-a','other'); // same byte length
    unlink($root.'/files/secret-b');
    file_put_contents($root.'/files/secret-c','new');
    $r=$m->finish();
    if($r['scopes'][0]['counts']!==['before'=>2,'after'=>2,'added'=>1,'removed'=>1,'changed'=>1]||
        $r['scopes'][1]['counts']!==['before'=>0,'after'=>0,'added'=>0,'removed'=>0,'changed'=>0]||
        str_contains(json_encode($r),'secret')||$r['certifies_writer_attribution'])throw new RuntimeException('filesystem delta');
    symlink($root.'/files/secret-a',$root.'/files/link');
    $m->begin();
    if($m->finish()['scopes'][0]['state']!=='UNRESOLVED')throw new RuntimeException('symlink qualification');
    unlink($root.'/files/link');
    $fp=fopen($root.'/files/large','wb');ftruncate($fp,2097153);fclose($fp);
    $m->begin();
    if($m->finish()['scopes'][0]['counts']!==null)throw new RuntimeException('budget qualification');
    echo "FILESYSTEM_OBSERVATION: PASS add/change/remove, same-size replacement, missing scope, symlink and budget\n";
}finally{
    foreach(['secret-a','secret-b','secret-c','link','large'] as $name)if(is_file($root.'/files/'.$name)||is_link($root.'/files/'.$name))unlink($root.'/files/'.$name);
    rmdir($root.'/files');rmdir($root);
}
