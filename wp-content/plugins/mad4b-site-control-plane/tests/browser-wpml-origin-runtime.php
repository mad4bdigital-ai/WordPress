<?php
define('ABSPATH', __DIR__);
function home_url($path){return 'https://main.example'.$path;}
function wp_parse_url($url){return parse_url($url);}
function has_filter($hook){return $GLOBALS['wpml']?10:false;}
function get_option($key,$default=[]){return $GLOBALS['settings'];}
require __DIR__.'/../includes/class-mad4b-scp-locale-experience-alerts.php';
$c='MAD4B_SCP_Locale_Experience_Alerts';
$GLOBALS['wpml']=true;
$GLOBALS['settings']=['language_negotiation_type'=>2,'language_domains'=>[
'es'=>'https://es.example','fr'=>'fr.example','de'=>'https://de.example/',
'bad'=>'https://user@foreign.example','port'=>'https://foreign.example:8443',
'path'=>'https://foreign.example/path','http'=>'http://foreign.example','ip'=>'https://127.0.0.1',
'internal'=>'https://admin.internal','query'=>'https://foreign.example/?a=b']];
$expected=['https://de.example','https://es.example','https://fr.example','https://main.example'];
if($c::trusted_browser_origins()!==$expected)throw new RuntimeException('domain registry mismatch');
$method=new ReflectionMethod($c,'local_url');
foreach(['https://es.example/tour/'=>true,'https://main.example/'=>true,'https://foreign.example/'=>false,'https://es.example:8443/'=>false,'https://user@es.example/'=>false,'http://es.example/'=>false] as $url=>$want){
 if($method->invoke(null,$url)!==$want)throw new RuntimeException($url);
}
$GLOBALS['settings']['language_negotiation_type']=1;
if($c::trusted_browser_origins()!==['https://main.example'])throw new RuntimeException('directory mode');
$GLOBALS['settings']['language_negotiation_type']=2;$GLOBALS['wpml']=false;
if($c::trusted_browser_origins()!==['https://main.example'])throw new RuntimeException('WPML disabled');
echo "browser-wpml-origin-runtime: PASS\n";
