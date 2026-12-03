<?php
define('ABSPATH',__DIR__.'/');
$mode=$argv[1]??'native';
if(!in_array($mode,['native','legacy','disabled','missing','late','filter-late','router','partial'],true))throw new RuntimeException('mode');
if($mode!=='disabled')define('TK_ELEMENTOR_DTAG_PROBE',true);
if($mode!=='missing')define('ELEMENTOR_VERSION','fixture');
define('TK_ELEMENTOR_DTAG_PROBE_LOG_MAX_CHARS',20);
$GLOBALS['hooks']=[];
function add_action($h,$cb,$p=10,$a=1){$GLOBALS['hooks'][]=[$h,$cb,$p,$a];}
function add_filter($h,$cb,$p=10,$a=1){add_action($h,$cb,$p,$a);}
function did_action($h){return (int)($GLOBALS['mode']==='late'&&$h==='elementor/frontend/widget/before_render');}
function did_filter($h){return (int)($GLOBALS['mode']==='filter-late'&&$h==='elementor/dynamic_tags/parse');}
function wp_json_encode($v){return json_encode($v);}
if($mode==='router'){class MAD4B_MU_File_Resolver_V1{}}
if($mode==='partial'){function tk_elementor_dtag_probe_encode_for_log($v){return '';}}
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
if($mode==='legacy'){
    $dir=sys_get_temp_dir().'/mad4b-dtag-fixture-'.bin2hex(random_bytes(8));mkdir($dir,0700);
    define('WPMU_PLUGIN_DIR',$dir);$copy=$dir.'/elementor-dtag-probe.php';
    register_shutdown_function(static function()use($copy,$dir){unlink($copy);rmdir($dir);});
    if(!copy($root.'/modules/diagnostics/elementor-dtag-probe.php',$copy))throw new RuntimeException('copy');
    require_once $copy;
}
require_once $root.'/includes/class-mad4b-native-presentation-loader.php';
$check=static function($ok,$label){if(!$ok)throw new RuntimeException($label);};
MAD4B_Native_Presentation_Loader_V1::boot_compatibility_diagnostics();
$expected=match($mode){'native'=>'loaded','legacy','partial'=>'existing_owner','disabled'=>'module_disabled','missing'=>'dependency_missing','late','filter-late'=>'registration_already_completed','router'=>'legacy_router_present'};
$check(MAD4B_Native_Presentation_Loader_V1::status()['elementor_dtag_probe']===$expected,'status');
if(in_array($mode,['native','legacy'],true)){
    $check(array_map(static fn($x)=>[$x[0],$x[2],$x[3]],$GLOBALS['hooks'])===[
        ['elementor/frontend/widget/before_render',10,1],['elementor/dynamic_tags/parse',10,2],['elementor_pro/dynamic_tags/parse',10,2]],'hook contract');
    $check(($GLOBALS['hooks'][1][1])('scalar')==='scalar','unchanged scalar');
    $check(str_ends_with(tk_elementor_dtag_probe_encode_for_log([str_repeat('a',40)]),'...[truncated]'),'log length');
    MAD4B_Native_Presentation_Loader_V1::boot_compatibility_diagnostics();
    $check(count($GLOBALS['hooks'])===3,'no duplicate registration');
}else{$check($GLOBALS['hooks']===[],'no new registration');}
echo "PASS $mode\n";
