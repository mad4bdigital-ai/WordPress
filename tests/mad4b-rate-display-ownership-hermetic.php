<?php
/** Exercise real legacy adapters and Commerce providers, in independent PHP processes. */
$mode=$argv[1]??'legacy-first';
if (!in_array($mode,['legacy-first','commerce-first','disabled','missing'],true)) exit(2);
define('ABSPATH',__DIR__);
define('MAD4B_COMMERCE_RUNTIME_ENABLED',$mode!=='disabled');
$plugins=dirname(__DIR__).'/wp-content/plugins';
$names=['tour-rate-structured-tags.inc.php','tour-rate-package-disclosure.inc.php','tour-rate-original-price-svg.inc.php','tour-rate-occupancy-label.inc.php'];
$hooks=[];$holds=[];
function add_action($hook,$callback,$priority=10,$accepted=1){$GLOBALS['hooks'][]=[$hook,$priority];}
function add_filter($hook,$callback,$priority=10,$accepted=1){add_action($hook,$callback,$priority,$accepted);}
function do_action($hook,$value=[]){$GLOBALS['holds'][]=[$hook,$value];}
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$legacy=$plugins.'/mad4b-platform/legacy-mu-tree/assets';
$canonical=$plugins.'/mad4b-commerce/modules/compat/assets';
if($mode==='missing'){
    $tmp=sys_get_temp_dir().'/mad4b-rate-owner-'.bin2hex(random_bytes(8));
    $dir=$tmp.'/mad4b-platform/legacy-mu-tree/assets';
    mkdir($dir,0700,true);
    try {
        foreach($names as $name){copy($legacy.'/'.$name,$dir.'/'.$name);require $dir.'/'.$name;}
        check(count($holds)===4,'missing dependency per component');
        check(!$hooks&&!function_exists('tour_rate_structured_quote'),'no partial provider');
    } finally {
        foreach($names as $name)unlink($dir.'/'.$name);
        rmdir($dir);rmdir(dirname($dir));rmdir(dirname($dir,2));rmdir($tmp);
    }
} else {
    $order=$mode==='commerce-first'?[$canonical,$legacy]:[$legacy,$canonical];
    foreach($order as $dir){
        foreach($names as $name)require_once $dir.'/'.$name;
        if($mode==='disabled' && $dir===$legacy)check(!$hooks&&!function_exists('tour_rate_structured_quote'),'disabled legacy adapter inert');
        if($mode!=='disabled'){
            foreach(['tour_rate_structured_quote'=>'tour-rate-structured-tags.inc.php','tour_rate_structured_value'=>'tour-rate-structured-tags.inc.php','tour_rate_dynamic_occupancy_label'=>'tour-rate-occupancy-label.inc.php'] as $symbol=>$name)
                check((new ReflectionFunction($symbol))->getFileName()===$canonical.'/'.$name,'canonical owner '.$symbol);
            check(count($hooks)===4,'exactly four registration hooks: '.json_encode($hooks));
        }
    }
    check(!$holds,'unexpected missing dependencies');
    if($mode==='disabled')check(!$hooks,'disabled direct provider registers no hooks');
}
echo "PASS $mode\n";
