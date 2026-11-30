<?php
define('ABSPATH',__DIR__);
$c=json_decode($argv[2],true,512,JSON_THROW_ON_ERROR);
foreach(($c['constants']??[]) as $k=>$v)define($k,$v);
function get_option($k,$default=null){global $c;return $k==='home'?($c['home']??$default):($k==='mad4b_scp_brand_context_profile_v1'?($c['profile']??$default):$default);}
function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
function wp_get_environment_type(){global $c;return $c['environment'];}
function wp_is_uuid($s){return preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$s)===1;}
if(isset($c['native_uuid'])){
 class MAD4B_SCP_Site_Profile {static function site_uuid(){global $c;return $c['native_uuid'];}}
}
require $argv[1];
if(MAD4B_Experience_Site_Scope_V1::bound()!==$c['expect'])throw new RuntimeException($c['label']);
echo 'PASS '.$c['label']."\n";
