<?php
namespace Elementor\Core\DynamicTags { class Data_Tag {} }
namespace {
define('ABSPATH',__DIR__);
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
$case=$argv[1]??'native';
$GLOBALS['hooks']=[];
$GLOBALS['language']='es';
$GLOBALS['mapped']=12;
class WP_Term {
    public function __construct(public int $term_id,public string $taxonomy='destinations'){}
}
function add_action($h,$cb,$p=10,$args=1){$GLOBALS['hooks'][$h][]=$cb;}
function add_filter($h,$cb,$p=10,$args=1){add_action($h,$cb,$p,$args);}
function did_action($h){return (int)($GLOBALS['case']==='late'&&$h==='elementor/dynamic_tags/register');}
function get_locale(){return 'de_DE';}
function apply_filters($h,$v,...$args){
    if($h==='wpml_default_language')return $GLOBALS['language'];
    if($h==='wpml_object_id'){
        $GLOBALS['requested_language']=$args[2];
        return $GLOBALS['mapped'];
    }
    return $v;
}
function get_term($id,$tax=''){return $id===12?new WP_Term(12,$GLOBALS['term_taxonomy']??'destinations'):null;}
function wp_doing_ajax(){return false;}
function number_format_i18n($n){return (string)$n;}
function check($ok,$msg){if(!$ok)throw new \RuntimeException($msg);}
function service_channel_allowed(...$args){return true;}
function destinations_activation_allowed($id){return true;}
function registry_extra_trip_child_active($id){return true;}
function registry_extra_trip_parent_tours($id){return [];}
function registry_extra_trip_view_tour_url($id,$parent){return '';}
if($case!=='missing_owner'){function jet_engine(){return (object)[];}}
if($case==='partial'){function registry_destination_activity_ids($id){return [];}}
if($case==='existing'){
    require $root.'/modules/operations/registry-destination-activity.php';
    require $root.'/modules/operations/registry-destination-activity-count.php';
}
require $root.'/includes/class-mad4b-native-destination-activity-loader.php';
MAD4B_Native_Destination_Activity_Loader_V1::boot();
$s=MAD4B_Native_Destination_Activity_Loader_V1::status();
if($case==='missing_owner'||$case==='late'||$case==='partial'){
    $expected=['missing_owner'=>'dependency_missing','late'=>'registration_already_completed','partial'=>'partial_existing_owner'][$case];
    check($s['activity']===$expected,'blocked state '.json_encode($s));
    check(empty($GLOBALS['hooks']),'no hooks on incomplete owner');
}else{
    $expected=$case==='existing'?'existing_owner':'loaded';
    check($s['activity']===$expected&&$s['count']===$expected,'owner state '.json_encode($s));
    MAD4B_Native_Destination_Activity_Loader_V1::boot();
    check(count($GLOBALS['hooks']['elementor/dynamic_tags/register']??[])===2,'single hook per tag');
    $manager=new class{public array $tags=[];function register($tag){$this->tags[]=$tag->get_name();}};
    foreach($GLOBALS['hooks']['elementor/dynamic_tags/register'] as $cb)$cb($manager);
    sort($manager->tags);
    check($manager->tags===['registry-activity-count','registry-extra-parent-url'],'native tags '.json_encode($manager->tags));
    check(registry_destination_activity_canonical_term(7)===12&&$GLOBALS['requested_language']==='es','WPML configured language');
    $GLOBALS['language']='';
    check(registry_destination_activity_canonical_term(7)===12&&$GLOBALS['requested_language']==='de','WordPress locale fallback');
    $GLOBALS['mapped']=0;
    check(registry_destination_activity_canonical_term(7)===0,'unmapped term rejected');
    $GLOBALS['mapped']=12;$GLOBALS['term_taxonomy']='category';
    check(registry_destination_activity_canonical_term(7)===0,'wrong taxonomy rejected');
    check(registry_destination_activity_visible_count()===0,'missing context count');
    require $root.'/modules/operations/registry-destination-facets.php';
    check(empty($GLOBALS['hooks']['jet-smart-filters/filters/filter-options']),'original gated facets unchanged');
    check(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED'),'commerce mode unchanged');
}
echo "PASS $case\n";
}
