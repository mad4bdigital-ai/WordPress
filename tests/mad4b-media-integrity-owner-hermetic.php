<?php
/** Exercise local media owners without Elementor, Commerce, Central or outbound requests. */
define('ABSPATH',__DIR__);
define('WP_PLUGIN_DIR',dirname(__DIR__).'/wp-content/plugins');
define('WP_CLI',true);
$mode=$argv[1]??'service-first';
$owner=WP_PLUGIN_DIR.'/mad4b-platform/modules/services/media-integrity';
$legacy=WP_PLUGIN_DIR.'/mad4b-platform/modules/presentation/tour-gallery';
$mu=dirname(__DIR__).'/wp-content/mu-plugins';
$hooks=[];$commands=[];$signals=[];
function add_action($hook,$callback,$priority=10,$args=1){$GLOBALS['hooks'][$hook][]=$callback;}
function do_action($hook,...$args){$GLOBALS['signals'][]=$hook;}
function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
class WP_CLI {static function add_command($name,$fn){$GLOBALS['commands'][]=$name;}}
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
$files=['mad4b-gallery-resolution-engine.php'=>'MAD4B_Gallery_Resolution_Engine_V1','mad4b-media-visual-lineage-v1.php'=>'MAD4B_Media_Visual_Lineage_V1'];
if($mode==='missing'){
    $tmp=sys_get_temp_dir().'/mad4b-media-owner-'.bin2hex(random_bytes(8));
    mkdir($tmp,0700);
    try {
        foreach($files as $name=>$symbol){
            $code=str_replace('WP_PLUGIN_DIR.',var_export($tmp,true).'.',file_get_contents($mu.'/'.$name));
            file_put_contents($tmp.'/'.$name,$code);
            require $tmp.'/'.$name;
            check(!class_exists($symbol,false),'missing provider unavailable');
        }
        check(count($signals)===2&&!$hooks&&!$commands,'diagnostics only');
    }finally{foreach($files as $name=>$symbol)unlink($tmp.'/'.$name);rmdir($tmp);}
}elseif($mode==='existing'){
    class MAD4B_Media_Visual_Lineage_V1{}
    require $owner.'/class-mad4b-local-media-integrity-loader.php';
    $status=MAD4B_Local_Media_Integrity_Loader_V1::boot();
    check($status['MAD4B_Media_Visual_Lineage_V1']==='existing_owner','external provider retained');
    check($status['MAD4B_Gallery_Resolution_Engine_V1']==='loaded','independent resolution available');
    foreach($files as $name=>$symbol){require $legacy.'/'.$name;require $mu.'/'.$name;}
    check(!$commands,'no duplicate external CLI');
}else{
    require $owner.'/class-mad4b-local-media-integrity-loader.php';
    $order=$mode==='mu-first'?[$mu,$legacy]:[$legacy,$mu];
    if($mode==='service-first')MAD4B_Local_Media_Integrity_Loader_V1::boot();
    foreach($order as $dir)foreach($files as $name=>$symbol)require_once $dir.'/'.$name;
    $status=MAD4B_Local_Media_Integrity_Loader_V1::boot();
    foreach($files as $name=>$symbol){
        check($status[$symbol]==='existing_owner','idempotent owner selection');
        check((new ReflectionClass($symbol))->getFileName()===$owner.'/'.$name,'canonical provider '.$symbol);
    }
    foreach(['add_attachment','edit_attachment','delete_attachment','added_post_meta','updated_post_meta','deleted_post_meta'] as $hook)
        check(count($hooks[$hook]??[])===1,'single hook '.$hook);
    check($commands===['mad4b media-visual-lineage'],'single CLI contract');
    check(MAD4B_Gallery_Resolution_Engine_V1::parse('123')===['kind'=>'id','id'=>123],'ID parsing retained');
    check(MAD4B_Gallery_Resolution_Engine_V1::parse('https://fixture.invalid/wp-content/uploads/../bad.jpg')['kind']==='invalid','unsafe path rejected');
    check(!class_exists('MAD4B_JetEngine_Elementor_Frame_Focus_V2',false),'no UI dependency');
    check(!$signals,'no unexpected holds');
}
echo "PASS $mode\n";
