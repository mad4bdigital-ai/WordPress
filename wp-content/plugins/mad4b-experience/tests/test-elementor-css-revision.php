<?php
/** Hermetic tenant stylesheet cache revision test. */
define('ABSPATH','/tmp/');
class MAD4B_Presentation_Experience { const OPTION='mad4b-presentation-experience_features_v1'; }
$GLOBALS['functions']=[];$GLOBALS['features']=[];
function add_filter($hook,$callback,$priority=10,$args=1){$GLOBALS['functions'][$hook]=$callback;}
function get_option($key,$fallback=[]){return $GLOBALS['features'];}
function wp_parse_url($url,$component=null){return parse_url($url,$component);}
function wp_upload_dir($time=null,$create=false){return ['basedir'=>sys_get_temp_dir().'/mad4b-css-rev-test'];}
function trailingslashit($x){return rtrim($x,'/').'/';}
function add_query_arg($key,$value,$url){return $url.(str_contains($url,'?')?'&':'?').rawurlencode($key).'='.rawurlencode($value);}
require dirname(__DIR__).'/src/presentation/modules/377-mad4b-elementor-css-revision.php';
$asset='/tmp/mad4b-css-rev-test/elementor/css/post-9876.css';@mkdir(dirname($asset),0770,true);file_put_contents($asset,'before');
$filter=$GLOBALS['functions']['style_loader_src'];
$url='https://tenant.example/wp-content/uploads/elementor/css/post-9876.css';$a=$filter($url,'elementor-post-9876');
if(!str_contains($a,'mad4b_css_revision='))throw new Exception('no_version');
if($filter('https://tenant.example/style.css','x')!=='https://tenant.example/style.css')throw new Exception('out_of_scope');
$GLOBALS['features']=['elementor-css-revision'=>false];if($filter($url,'elementor-post-9876')!==$url)throw new Exception('opt_out');
@unlink($asset);echo "ELEMENTOR_CSS_REVISION_TEST:PASS\n";
