<?php
/** Hermetic tenant CSS/JS content revision tests. */
define('ABSPATH','/tmp/');
define('WP_CONTENT_DIR',sys_get_temp_dir().'/mad4b-css-rev-test-'.getmypid());
define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');
class MAD4B_Presentation_Experience { const OPTION='mad4b-presentation-experience_features_v1'; }
$GLOBALS['functions']=[];$GLOBALS['features']=[];
function add_filter($hook,$callback,$priority=10,$args=1){$GLOBALS['functions'][$hook]=$callback;}
function get_option($key,$fallback=[]){return $GLOBALS['features'];}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function plugins_url(){return 'https://tenant.example/wp-content/plugins';}
function content_url($path=''){return 'https://tenant.example/wp-content'.$path;}
function wp_upload_dir($time=null,$create=false){return ['basedir'=>WP_CONTENT_DIR.'/uploads','baseurl'=>content_url('/uploads')];}
function add_query_arg($key,$value,$url){return $url.(str_contains($url,'?')?'&':'?').rawurlencode($key).'='.rawurlencode($value);}
require dirname(__DIR__).'/src/presentation/modules/377-mad4b-elementor-css-revision.php';
$files=['uploads/elementor/css/post-9876.css'=>'before','plugins/example/a.css'=>'a{}','plugins/example/a.js'=>'void 0','themes/example/a.css'=>'b{}'];
$check=function($condition,$name){if(!$condition)throw new Exception($name);};
try{
 foreach($files as $path=>$body){$file=WP_CONTENT_DIR.'/'.$path;@mkdir(dirname($file),0770,true);file_put_contents($file,$body);}
 $style=$GLOBALS['functions']['style_loader_src'];$script=$GLOBALS['functions']['script_loader_src'];
 foreach($files as $path=>$body){
  $f=str_ends_with($path,'.js')?$script:$style;$url=content_url('/'.$path);
  $check($f($url,'x')===$url.'?mad4b_css_revision='.substr(hash('sha256',$body),0,12),'digest '.$path);
 }
 $url=plugins_url().'/example/a.css';$check(str_contains($style($url.'?ver=1','x'),'&mad4b_css_revision='),'existing version');
 $check($style('/wp-content/plugins/example/a.css','x')==='/wp-content/plugins/example/a.css?mad4b_css_revision='.substr(hash('sha256','a{}'),0,12),'relative path');
 foreach(['https://other.example/wp-content/plugins/example/a.css','https://tenant.example/style.css',plugins_url().'/example/absent.css',plugins_url().'/example/%2e%2e/example/a.css',plugins_url().'/example/a.png','https://tenant.example:8443/wp-content/plugins/example/a.css'] as $x)$check($style($x,'x')===$x,'out of scope');
 file_put_contents(WP_PLUGIN_DIR.'/example/a.css','longer revision');clearstatcache();
 $check(str_contains($style($url,'x'),substr(hash('sha256','longer revision'),0,12)),'changed bytes');
 $GLOBALS['features']=['elementor-css-revision'=>false];
 $check($style($url,'x')===$url && $script(plugins_url().'/example/a.js','x')===plugins_url().'/example/a.js','opt out');
 echo "ELEMENTOR_CSS_REVISION_TEST:PASS (14 assertions)\n";
}finally{
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(WP_CONTENT_DIR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f){$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());}rmdir(WP_CONTENT_DIR);
}
