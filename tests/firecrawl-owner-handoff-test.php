<?php
// No network, real credentials, or WordPress writes.
define('ABSPATH',__DIR__);
define('WP_PLUGIN_DIR',dirname(__DIR__).'/wp-content/plugins');
$mode=$argv[1]??'mu-first';
$mu=dirname(__DIR__).'/wp-content/mu-plugins';
$platform=WP_PLUGIN_DIR.'/mad4b-platform/modules/integrations';
$owner=WP_PLUGIN_DIR.'/mad4b-site-control-plane/includes/research-compat';
$hooks=[];$events=[];
function add_action($h,$cb,$p=10,$args=1){$GLOBALS['hooks'][$h][]=$cb;$GLOBALS['priorities'][$h][]=$p;}
function admin_url($path=''){return 'https://fixture.invalid/wp-admin/'.$path;}
function add_query_arg($key,$value,$url){return $url.'?'.$key.'='.$value;}
function do_action($h,...$args){$GLOBALS['events'][]=$h;}
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$files=['mad4b-research-firecrawl.php'=>'MAD4B_Research_Firecrawl_Bridge',
'mad4b-research-firecrawl-cycles.php'=>'MAD4B_Firecrawl_Research_Cycles',
'mad4b-research-provider-connection.php'=>'MAD4B_Firecrawl_Provider_Connection'];
if($mode==='missing'){
    $tmp=sys_get_temp_dir().'/mad4b-research-missing-'.bin2hex(random_bytes(8));
    mkdir($tmp);
    // Simulate the legacy wrapper against a nonexistent provider file via
    // a local fixture; the original configured plugin directory is untouched.
    try{
        foreach($files as $file=>$symbol){
            $code=file_get_contents($mu.'/'.$file);
            $code=str_replace('WP_PLUGIN_DIR .',var_export($tmp,true).' .',$code);
            file_put_contents($tmp.'/'.$file,$code);
            require $tmp.'/'.$file;
            check(!class_exists($symbol,false),'missing capability must stay unavailable');
        }
        check(count($events)===3&&!$hooks,'missing provider diagnostic without hooks');
    }finally{foreach($files as $file=>$symbol)unlink($tmp.'/'.$file);rmdir($tmp);}
}else{
    $order=$mode==='platform-first'?[$platform,$mu,$owner]:($mode==='owner-first'?[$owner,$mu,$platform]:[$mu,$platform,$owner]);
    foreach($order as $dir)foreach($files as $file=>$symbol)require_once $dir.'/'.$file;
    foreach($files as $file=>$symbol)check((new ReflectionClass($symbol))->getFileName()===$owner.'/'.$file,'canonical owner '.$symbol);
    check(count($hooks['wp_abilities_api_init']??[])===3,'one registration per capability');
    check(count($hooks['admin_menu']??[])===1,'one admin menu');
    check($GLOBALS['priorities']['admin_menu'][0]>=MAD4B_SCP_Admin_Route_Registry::SUBMENU_PRIORITY,'submenu after parent');
    $route=MAD4B_SCP_Admin_Route_Registry::routes()['mad4b-firecrawl-provider']??[];
    check(($route['required_capability']??null)==='manage_options','exact registered route capability');

    check(count($hooks['admin_post_mad4b_firecrawl_provider_credentials']??[])===1,'one credential handler');
    check(!$events,'no spurious hold');
}
echo "PASS $mode\n";
