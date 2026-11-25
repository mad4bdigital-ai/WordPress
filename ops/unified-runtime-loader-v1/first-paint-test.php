<?php
namespace Elementor { class Plugin {} }
namespace {
define('ABSPATH',__DIR__);define('WP_PLUGIN_DIR',$argv[2]);
$GLOBALS['hooks']=[];$GLOBALS['styles']=[];$GLOBALS['queued']=[];
function add_action($name,$fn,$priority){$GLOBALS['hooks'][]=[$name,$fn,$priority];}
function is_admin(){return $GLOBALS['admin']??false;}
function is_front_page(){return $GLOBALS['front']??false;}
function wp_style_is($h,$state){return isset($GLOBALS['styles'][$h]);}
function plugins_url($asset,$owner){return dirname($owner).'/'.$asset;}
function wp_register_style($handle,$url,$deps,$version){$GLOBALS['styles'][$handle]=[$url,$version];}
function wp_enqueue_style($handle){$GLOBALS['queued'][]=$handle;}
function ck($ok,$message){if(!$ok)throw new \RuntimeException($message);echo "PASS $message\n";}
$kind=$argv[3];$owner=$argv[4];$handle='travel-booking-nationality-switcher';
if($kind!=='absent')require $owner;
if($kind==='registered')$GLOBALS['styles'][$handle]=['existing-provider-url','custom'];
if($kind==='admin')$GLOBALS['admin']=true;
require $argv[1];
ck(count($GLOBALS['hooks'])===1&&$GLOBALS['hooks'][0][0]==='wp_head'&&$GLOBALS['hooks'][0][2]===7,'original hook priority '.$kind);
($GLOBALS['hooks'][0][1])();
if(in_array($kind,['absent','missing','outside','admin'],true))ck(!in_array($handle,$GLOBALS['queued'],true)&&!isset($GLOBALS['styles'][$handle]),'no guessed asset '.$kind);
elseif($kind==='registered')ck($GLOBALS['styles'][$handle]===['existing-provider-url','custom']&&$GLOBALS['queued']===[$handle],'registered owner preserved');
else ck($GLOBALS['styles'][$handle]===[dirname($owner).'/assets/nationality.css','0.3.0']&&$GLOBALS['queued']===[$handle],'actual owner '.$kind);
}
