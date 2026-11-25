<?php
$root=sys_get_temp_dir().'/mad4b-portable-observer-'.bin2hex(random_bytes(6));
mkdir($root.'/mu/portable-modules',0700,true);mkdir($root.'/plugins/mad4b-platform/modules/compat',0700,true);
define('ABSPATH',$root.'/');define('WP_CLI',true);define('WPMU_PLUGIN_DIR',$root.'/mu');define('WP_PLUGIN_DIR',$root.'/plugins');
function home_url($s='/'){return 'https://fixture.example'.$s;}function wp_json_encode($d,$f=0){return json_encode($d,$f|JSON_THROW_ON_ERROR);}
function ck($v,$m){if(!$v)throw new RuntimeException($m);echo "PASS $m\n";}
$n='fixture.php';$old=WPMU_PLUGIN_DIR.'/portable-modules/'.$n;$new=WP_PLUGIN_DIR.'/mad4b-platform/modules/compat/'.$n;$rootmu=WPMU_PLUGIN_DIR.'/'.$n;
try{
 file_put_contents($old,'<?php class PortableFixture {static function run(){}}');
 file_put_contents($new,'<?php class CanonicalFixture {static function run(){}}');
 file_put_contents($rootmu,'<?php class RootFixture {static function run(){}}');
 require $old;require $new;require $rootmu;
 $GLOBALS['wp_filter']=[];
 ob_start();require $argv[1];ob_end_clean();
 $rows=[['module'=>$n,'path'=>'wp-content/plugins/mad4b-platform/modules/compat/'.$n,'sha256'=>hash_file('sha256',$new)]];
 foreach([['none',[],'OWNER_UNPROVEN'],['portable',['PortableFixture'],'SINGLE_HOOK_OWNER_OBSERVED'],['canonical',['CanonicalFixture'],'SINGLE_HOOK_OWNER_OBSERVED'],['both',['PortableFixture','CanonicalFixture'],'MULTIPLE_HOOK_OWNERS_CONFLICT'],['root',['RootFixture','PortableFixture'],'MULTIPLE_HOOK_OWNERS_CONFLICT']] as [$label,$classes,$expected]){
  $GLOBALS['wp_filter']=['init'=>(object)['callbacks'=>[10=>array_map(fn($c)=>['function'=>[$c,'run']],$classes)]]];
  $r=mad4b_company_owner_observe_v1($rows);$x=$r['portable_relations'][0];
  ck($x['state']===$expected && $x['canonical_source_matches'] && !$x['signed_transition_authority'] && !$x['functional_parity_certified'] && !$r['authorization_issued'],'portable '.$label);
 }
 $rows[0]['sha256']=str_repeat('0',64);ck(!mad4b_company_owner_observe_v1($rows)['portable_relations'][0]['canonical_source_matches'],'source mismatch detected');
 $rows[0]['path']='wp-content/plugins/mad4b-platform/modules/../fixture.php';
 try{mad4b_company_owner_observe_v1($rows);throw new LogicException('unsafe path accepted');}catch(RuntimeException $e){ck($e->getMessage()==='PORTABLE_DISCOVERY_INVALID','invalid path rejected');}
}finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
