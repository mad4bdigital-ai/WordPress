<?php
namespace Elementor\Core\DynamicTags { class Tag {} }
namespace {
define('ABSPATH',__DIR__);
define('WP_PLUGIN_DIR',dirname(__DIR__).'/wp-content/plugins');
$root=WP_PLUGIN_DIR.'/mad4b-platform';
$owner=WP_PLUGIN_DIR.'/mad4b-experience/src/presentation/modules/tour-gallery';
function do_action($h,...$args){$GLOBALS['events'][]=$h;}
$case=$argv[1]??'native';
$GLOBALS['hooks']=[];
function add_action($hook,$callback,$priority=10,$args=1){$GLOBALS['hooks'][$hook][]=$callback;}
function did_action($hook){return (int)(in_array($GLOBALS['case'],['late','bridge-late'],true)&&$hook==='elementor/dynamic_tags/register');}
function check($ok,$message){if(!$ok)throw new \RuntimeException($message);}
$bridge=$root.'/modules/presentation/tour-gallery/mad4b-tour-gallery-popup-layout.php';
if(in_array($case,['bridge-late','bridge-missing','bridge-mu-first'],true)){
    $mu=dirname(WP_PLUGIN_DIR).'/mu-plugins/mad4b-tour-gallery-popup-layout.php';
    require $mu;
    require $bridge;
    if($case==='bridge-mu-first'){
        check(class_exists('MAD4B_JetEngine_Elementor_Frame_Focus_V2',false),'canonical owner loaded');
        check(count($GLOBALS['hooks']['elementor/dynamic_tags/register']??[])===1,'single tag registration across both bridges');
        check(count($GLOBALS['hooks']['wp_enqueue_scripts']??[])===2,'single gallery asset registration pair');
    }else{
        check(!class_exists('MAD4B_JetEngine_Elementor_Frame_Focus_V2',false),'partial or late component not loaded');
        check(empty($GLOBALS['hooks']),'no premature hook registration');
        check(($GLOBALS['events']??[])===['mad4b/tour_gallery/hold','mad4b/tour_gallery/hold'],'both compatibility holds observed');
    }
    echo "PASS $case\n";exit;
}
if($case==='existing')require $bridge;
if($case==='native') {class MAD4B_Tour_Layout_Control_V1 {}}
if($case==='standalone'){
    require $owner.'/class-mad4b-experience-tour-gallery-loader.php';
    check(MAD4B_Experience_Tour_Gallery_Loader_V1::boot()==='loaded','standalone gallery');
    check(MAD4B_Experience_Tour_Gallery_Loader_V1::boot()==='existing_owner','standalone idempotent');
    $s=MAD4B_Experience_Tour_Gallery_Loader_V1::status();
    check($s['gallery_resolution']==='dependency_missing'&&$s['visual_lineage']==='dependency_missing','unverified frame dependencies not concealed');
    check(count($GLOBALS['hooks']['elementor/dynamic_tags/register']??[])===1,'single tag hook');
    check((new ReflectionClass('MAD4B_JetEngine_Elementor_Frame_Focus_V2'))->getFileName()===$owner.'/mad4b-tour-gallery-popup-layout.php','canonical owner');
    echo "PASS standalone\n";exit;
}
require $root.'/includes/class-mad4b-native-tour-gallery-loader.php';
MAD4B_Native_Tour_Gallery_Loader_V1::boot();
$s=MAD4B_Native_Tour_Gallery_Loader_V1::status();
if($case==='late'||$case==='missing'){
    check($s['gallery']===($case==='late'?'registration_already_completed':'file_missing'),'blocked state '.json_encode($s));
    check(empty($GLOBALS['hooks']),'no hooks with incomplete component');
}else{
    check($s['gallery']===($case==='existing'?'existing_owner':'loaded'),'gallery owner');
    if($case==='native'){
        check($s['layout_controller']==='available','layout detected');
        check(class_exists('MAD4B_Gallery_Resolution_Engine_V1',false),'resolution engine');
        check(class_exists('MAD4B_Media_Visual_Lineage_V1',false),'lineage engine');
    }
    if($case==='without_layout')check($s['layout_controller']==='dependency_missing','layout missing not concealed');
    check((new ReflectionClass('MAD4B_JetEngine_Elementor_Frame_Focus_V2'))->getFileName()===$owner.'/mad4b-tour-gallery-popup-layout.php','canonical owner');
    check(count($GLOBALS['hooks']['elementor/dynamic_tags/register']??[])===1,'one tag hook');
    MAD4B_Native_Tour_Gallery_Loader_V1::boot();
    check(count($GLOBALS['hooks']['elementor/dynamic_tags/register'])===1,'idempotent');
    $m=new class{public array $tags=[];function register_group($id,$args){}function register($tag){$this->tags[]=$tag->get_name();}};
    foreach($GLOBALS['hooks']['elementor/dynamic_tags/register'] as $callback)$callback($m);
    check($m->tags===['mad4b-jetengine-frame-focus'],'native dynamic tag');
}
echo "PASS $case\n";
}
