<?php
namespace Elementor\Core\DynamicTags { class Tag {} }
namespace {
define('ABSPATH',__DIR__);
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
$case=$argv[1]??'native';
$GLOBALS['hooks']=[];
function add_action($hook,$callback,$priority=10,$args=1){$GLOBALS['hooks'][$hook][]=$callback;}
function did_action($hook){return (int)($GLOBALS['case']==='late'&&$hook==='elementor/dynamic_tags/register');}
function check($ok,$message){if(!$ok)throw new \RuntimeException($message);}
if($case==='existing')require $root.'/modules/presentation/tour-gallery/mad4b-tour-gallery-popup-layout.php';
if($case==='native') {class MAD4B_Tour_Layout_Control_V1 {}}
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
    check(count($GLOBALS['hooks']['elementor/dynamic_tags/register']??[])===1,'one tag hook');
    MAD4B_Native_Tour_Gallery_Loader_V1::boot();
    check(count($GLOBALS['hooks']['elementor/dynamic_tags/register'])===1,'idempotent');
    $m=new class{public array $tags=[];function register_group($id,$args){}function register($tag){$this->tags[]=$tag->get_name();}};
    foreach($GLOBALS['hooks']['elementor/dynamic_tags/register'] as $callback)$callback($m);
    check($m->tags===['mad4b-jetengine-frame-focus'],'native dynamic tag');
}
echo "PASS $case\n";
}
