<?php
// Read-only integration contract for actual country/nationality preferences.
define('ABSPATH',__DIR__);define('WPMU_PLUGIN_DIR',__DIR__.'/nonexistent-mu');
function add_action(...$a){} function add_filter(...$a){} function add_shortcode(...$a){} function is_admin(){return false;} function has_filter(...$a){return false;} function apply_filters($k,$v,...$a){return $v;} function get_option($k,$d=false){return $d;}
$p=dirname(__DIR__,3).'/wp-content/plugins/';
require $p.'mad4b-country-switcher/mad4b-country-switcher.php';
require $p.'etg-traveller-nationality-switcher/etg-traveller-nationality-switcher.php';
require $p.'mad4b-cache-lifecycle/includes/runtime.php';
$c=MAD4B_Cache_Lifecycle_V1::class;$rules=file_get_contents($p.'mad4b-cache-lifecycle/config/private-cache.htaccess');
function ck($ok,$name){if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;}
$_GET=[];$_COOKIE=[];ck($c::context()===null,'anonymous stays public');
foreach([MAD4B_Country_Switcher::COOKIE,Travel_Booking_Traveller_Nationality_Switcher::COOKIE] as $cookie){
 $_COOKIE=[$cookie=>'fixture'];ck($c::context()==='personalized_cookie','origin isolates '.$cookie);
 $headers=$c::early_headers([]);ck(str_contains($headers['Cache-Control']??'','private, no-store'),'origin response is private '.$cookie);
 preg_match('/^RewriteCond %\\{HTTP_COOKIE\\} (.+) \\[NC,OR\\]$/m',$rules,$m);
 ck(isset($m[1])&&preg_match('~'.$m[1].'~i',$cookie.'=fixture')===1,'LiteSpeed policy isolates '.$cookie);
}
$_COOKIE=[];
foreach(['wcmlc','mad4b_date_from','mad4b_date_to','mad4b_date_mode','mad4b_date_clear'] as $key){
 $_GET=[$key=>'fixture'];ck($c::context()==='personalized_query','origin isolates '.$key);
}
$_GET=['utm_source'=>'campaign'];ck($c::context()===null,'analytics query stays public');
preg_match('/^RewriteCond %\{QUERY_STRING\} (.+) \[NC,OR\]$/m',$rules,$q);
foreach(['wcmlc','mad4b_date_from','mad4b_date_to','mad4b_date_mode','mad4b_date_clear'] as $key)
 ck(isset($q[1])&&preg_match('~'.$q[1].'~i','&'.$key.'=fixture')===1,'LiteSpeed query policy contains '.$key);
echo "CACHE_PERSONALIZATION_CONTEXT: PASS 19\n";
