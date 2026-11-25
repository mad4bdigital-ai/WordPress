<?php
define('ABSPATH',__DIR__);$case=$argv[1];define('ASTRA_ELEMENTOR_ACTION_COMPAT_ENABLED',$case!=='disabled');
$GLOBALS['hooks']=[];$GLOBALS['inline']=[];
function add_action($h,$fn,$p){$GLOBALS['hooks'][]=[$h,$fn,$p];}
function wp_script_is($h,$s){return $GLOBALS['case']!=='missing';}
function wp_add_inline_script($h,$s,$p){$GLOBALS['inline'][]=[$h,$s,$p];}
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
require __DIR__.'/astra.php';ck(count($GLOBALS['hooks'])===1&&$GLOBALS['hooks'][0][0]==='wp_enqueue_scripts'&&$GLOBALS['hooks'][0][2]===1000,'original hook');
($GLOBALS['hooks'][0][1])();
if($case==='enabled'){ck(count($GLOBALS['inline'])===1,'one script');[$h,$s,$p]=$GLOBALS['inline'][0];ck($h==='astra-theme-js'&&$p==='before'&&str_contains($s,'elementor-action')&&str_contains($s,'prefers-reduced-motion'),'original behavior');}
else ck(!$GLOBALS['inline'],'disabled or missing handle');
echo "PASS astra $case\n";
