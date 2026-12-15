<?php
// Isolated asset lookup and enqueue tests. No WP runtime or data.
define('ABSPATH','/fixture/');
$root=sys_get_temp_dir().'/mad4b-assets-'.bin2hex(random_bytes(8));
define('WP_PLUGIN_DIR',dirname(__DIR__).'/wp-content/plugins');
define('WP_CONTENT_DIR',$root);define('WPMU_PLUGIN_DIR',$root.'/mu-plugins');
$GLOBALS['actions']=[];$GLOBALS['enqueued']=[];$GLOBALS['archive']=true;$GLOBALS['singular']=false;
function add_action($n,$f,$p=10){$GLOBALS['actions'][$n][]=$f;}
function add_filter(...$a){}
function plugins_url($s,$plugin){return 'https://fixture.invalid/content/plugins/'.basename(dirname($plugin)).'/'.$s;}
function content_url($s){return 'https://fixture.invalid/content/'.ltrim($s,'/');}
function is_post_type_archive($t){return $GLOBALS['archive'];}
function is_singular($t=null){return $GLOBALS['singular'];}
function is_tax($t){return false;}
class MAD4B_Taxonomy_FAQ_Source {public static function enabled_taxonomies(){return [];}}
function wp_enqueue_style(...$a){$GLOBALS['enqueued'][]=$a;}
function wp_enqueue_script(...$a){$GLOBALS['enqueued'][]=$a;}
function wp_add_inline_script(...$a){}
function esc_url_raw($s){return $s;}
function rest_url($s){return 'https://fixture.invalid/wp-json/'.$s;}
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function check($v,$n){if(!$v)throw new RuntimeException($n);echo 'PASS '.$n.PHP_EOL;}
function asset($base,$name,$text){$p=$base.'/'.$name;@mkdir(dirname($p),0700,true);file_put_contents($p,$text);}
function remove_tree($p){if(!is_dir($p))return;foreach(scandir($p) as $f){if($f==='.'||$f==='..')continue;$x=$p.'/'.$f;is_dir($x)?remove_tree($x):unlink($x);}rmdir($p);}
$canonical=$root.'/plugins/mad4b-platform/legacy-mu-tree/assets';$legacy=WPMU_PLUGIN_DIR.'/assets';
$css='feature009-mobile-filters/mad4b-feature009-mobile-filters.css';$js='feature009-mobile-filters/mad4b-feature009-mobile-filters.js';$faq='mad4b-taxonomy-faq-runtime.js';
$mode=$argv[1]??'native';
if($mode==='native-no-helper'){
    require WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/mu-batch/mad4b-taxonomy-faq-runtime.php';
    check(!function_exists('mad4b_native_asset_v1'),'shared asset resolver absent');
    MAD4B_Taxonomy_FAQ_Runtime::assets();
    $asset=WP_PLUGIN_DIR.'/mad4b-platform/legacy-mu-tree/assets/'.$faq;
    check(count($GLOBALS['enqueued'])===1 && str_contains($GLOBALS['enqueued'][0][1],'/mad4b-platform/legacy-mu-tree/assets/') && $GLOBALS['enqueued'][0][3]===hash_file('sha256',$asset),'native FAQ package asset without MU or Experience');
    $GLOBALS['enqueued']=[];$GLOBALS['singular']=true;
    MAD4B_Taxonomy_FAQ_Runtime::assets();check(!$GLOBALS['enqueued'],'native single tour server render');
    exit;
}
require $mode==='mu'?dirname(__DIR__).'/wp-content/mu-plugins/mad4b-safe-tour-context.php':WP_PLUGIN_DIR.'/mad4b-experience/src/presentation/modules/tour-navigation/mad4b-safe-tour-context.php';
require dirname(__DIR__).'/wp-content/mu-plugins/mad4b-feature009-mobile-filters.php';
$nativeFaq=dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/presentation/mu-batch/mad4b-taxonomy-faq-runtime.php';
$legacyFaq=dirname(__DIR__).'/wp-content/mu-plugins/mad4b-taxonomy-faq-runtime.php';
check(hash_file('sha256',$nativeFaq)===hash_file('sha256',$legacyFaq),'native and compatibility runtime sources match');
require ($argv[1]??'native')==='mu'?$legacyFaq:$nativeFaq;
$platform=file_get_contents(dirname(__DIR__).'/wp-content/plugins/mad4b-platform/mad4b-platform.php');
check(str_contains($platform,"if (!class_exists('MAD4B_Taxonomy_FAQ_Runtime', false)) require_once __DIR__.'/modules/presentation/mu-batch/mad4b-taxonomy-faq-runtime.php';"),'Platform loads native FAQ runtime only without MU owner');
check(count($GLOBALS['actions']['init']??[])===1,'one FAQ initialization callback');
$enqueue=$GLOBALS['actions']['wp_enqueue_scripts'][0];
try {
    check(mad4b_native_asset_v1('../file')===null && mad4b_native_asset_v1('https://evil.invalid/x')===null && mad4b_native_asset_v1('a/../b')===null,'reject nonlocal or traversal paths');
    check(mad4b_native_navigation_asset_v1($js)===null,'old navigation contract remains flat');
    $enqueue();check(!$GLOBALS['enqueued'],'missing pair does not enqueue');
    asset($legacy,$css,'legacy css');asset($legacy,$js,'legacy js');asset($legacy,$faq,'legacy faq');
    $enqueue();check(count($GLOBALS['enqueued'])===2 && str_contains($GLOBALS['enqueued'][1][1],'/mu-plugins/assets/'),'legacy mobile pair works');
    $GLOBALS['enqueued']=[];asset($canonical,$css,'canonical css');$enqueue();check(!$GLOBALS['enqueued'],'mixed source pair fails closed');
    asset($canonical,$js,'canonical js');asset($canonical,$faq,'canonical faq');$enqueue();
    check(count($GLOBALS['enqueued'])===2 && str_contains($GLOBALS['enqueued'][0][1],'/mad4b-platform/legacy-mu-tree/assets/') && $GLOBALS['enqueued'][1][3]===hash('sha256','canonical js'),'canonical pair preferred and content fingerprinted');
    $GLOBALS['enqueued']=[];$GLOBALS['archive']=false;$enqueue();check(!$GLOBALS['enqueued'],'mobile filters remain archive-only');
    $GLOBALS['archive']=true;MAD4B_Taxonomy_FAQ_Runtime::assets();check(count($GLOBALS['enqueued'])===1 && str_contains($GLOBALS['enqueued'][0][1],'/mad4b-platform/legacy-mu-tree/assets/') && $GLOBALS['enqueued'][0][3]===hash('sha256','canonical faq'),'FAQ uses canonical source');
    $GLOBALS['enqueued']=[];unlink($canonical.'/'.$faq);MAD4B_Taxonomy_FAQ_Runtime::assets();check(count($GLOBALS['enqueued'])===1 && str_contains($GLOBALS['enqueued'][0][1],'/mu-plugins/assets/'),'FAQ legacy fallback');
    $GLOBALS['enqueued']=[];$GLOBALS['singular']=true;MAD4B_Taxonomy_FAQ_Runtime::assets();check(!$GLOBALS['enqueued'],'tour single keeps server render');
}finally{remove_tree($root);}
