<?php
// Isolated callback contract; a copied module simulates MU ownership, not live-site parity.
define('ABSPATH', __DIR__.'/');
$mode=$argv[1]??'native';
if(!in_array($mode,['native','legacy','disabled','inactive','conflict','partial','late','router','hook-only','commerce'],true))throw new RuntimeException('unknown mode');
if($mode==='disabled')define('TK_TOUR_ORIGIN_SYNC_ENABLED',false);
if(!in_array($mode,['inactive','commerce'],true))define('MAD4B_PRESENTATION_RUNTIME_ENABLED',true);
if(in_array($mode,['commerce','conflict'],true))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
if($mode==='partial'){function tk_tour_origin_sync_post_type(){return 'tours-and-activities';}}
if($mode==='router'){class MAD4B_MU_File_Resolver_V1{}}
$module=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/commerce/tour-origin-sync.php';
if($mode==='legacy'){
    $dir=sys_get_temp_dir().'/mad4b-origin-fixture-'.bin2hex(random_bytes(8));
    if(!mkdir($dir,0700))throw new RuntimeException('fixture mkdir');
    define('WPMU_PLUGIN_DIR',$dir);
    $copy=$dir.'/tour-origin-sync.php';
    register_shutdown_function(static function()use($copy,$dir){if(is_file($copy))unlink($copy);rmdir($dir);});
    if(!copy($module,$copy))throw new RuntimeException('fixture copy');
    $module=$copy;
}
class WP_Post{public function __construct(public string $post_type='tours-and-activities'){}}
class WP_Term{public function __construct(public string $name){}}
$GLOBALS['hooks']=[];$GLOBALS['writes']=[];$GLOBALS['meta']=[];$GLOBALS['terms']=[];
$GLOBALS['siblings']=[];$GLOBALS['status']=[];$GLOBALS['maps']=[];
$GLOBALS['wpml']=true;$GLOBALS['allowed']=true;$GLOBALS['taxonomy']=true;$GLOBALS['revision']=false;$GLOBALS['autosave']=false;
function add_action($hook,$cb,$priority=10,$argc=1){$GLOBALS['hooks'][]=[$hook,$cb,$priority,$argc];}
function has_action($hook,$cb){foreach($GLOBALS['hooks'] as $row)if($row[0]===$hook&&$row[1]===$cb)return $row[2];return false;}
function did_action($hook){return (int)($GLOBALS['mode']==='late'&&$hook==='init');}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function sanitize_text_field($v){return trim(strip_tags((string)$v));}
function get_option($k,$default=[]){return $k==='icl_sitepress_settings'?['default_language'=>'de']:$default;}
function has_filter($k){return $GLOBALS['wpml'];}
function apply_filters($k,$v,...$args){
    return match($k){
        'wpml_object_id'=>$GLOBALS['maps'][$v][$args[2]]??null,
        'wpml_element_trid'=>7,
        'wpml_get_element_translations'=>array_map(static fn($id)=>(object)['element_id'=>$id],$GLOBALS['siblings']),
        'wpml_post_language_details'=>['language_code'=>'fr'],
        default=>$v,
    };
}
function get_term_meta($id,$k,$single){return $GLOBALS['terms'][$id][$k]??'';}
function get_term($id,$tax){return isset($GLOBALS['terms'][$id])?new WP_Term('Term '.$id):null;}
function is_wp_error($v){return false;}
function get_post_meta($id,$k,$single){return $GLOBALS['meta'][$id][$k]??'';}
function update_post_meta($id,$k,$v){$GLOBALS['writes'][]=['update',$id,$k,$v];$GLOBALS['meta'][$id][$k]=$v;}
function delete_post_meta($id,$k){$GLOBALS['writes'][]=['delete',$id,$k];unset($GLOBALS['meta'][$id][$k]);}
function wp_is_post_revision($id){return $GLOBALS['revision'];}
function wp_is_post_autosave($id){return $GLOBALS['autosave'];}
function current_user_can($cap,$id){return $cap==='edit_post'&&$GLOBALS['allowed'];}
function taxonomy_exists($tax){return $GLOBALS['taxonomy']&&$tax==='destinations';}
function get_post_status($id){return $GLOBALS['status'][$id]??'draft';}
if($mode==='legacy')require_once $module;
if($mode==='hook-only')add_action('save_post_tours-and-activities','tk_tour_origin_sync_save',20,3);
require_once dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
require_once dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/native-tour-origin-loader.php';
$boot=MAD4B_Native_Tour_Origin_Loader_V1::boot();
$n=0;
$check=static function($ok,$label)use(&$n){if(!$ok)throw new RuntimeException($label);++$n;};
$check($GLOBALS['writes']===[],'no writes during bootstrap');
$expectedBoot=match($mode){'legacy'=>'existing_owner','disabled'=>'module_disabled','inactive','conflict'=>'runtime_not_selected','partial'=>'partial_existing_owner','late'=>'registration_already_completed','router'=>'legacy_router_present','hook-only'=>'existing_owner_hook_mismatch',default=>'loaded'};
$check($boot===$expectedBoot,'loader status '.$boot);
if(!in_array($mode,['native','legacy','commerce'],true)){
    $check(count($GLOBALS['hooks'])===($mode==='hook-only'?1:0)&&!function_exists('tk_tour_origin_sync_save'),'inactive or competing module inert');
    echo "PASS $mode $n assertions\n";exit;
}
$check(MAD4B_Native_Tour_Origin_Loader_V1::boot()==='existing_owner','idempotent boot');
$check($GLOBALS['hooks']===[['save_post_tours-and-activities','tk_tour_origin_sync_save',20,3]],'exact registration');
$check(tk_tour_origin_sync_reference_lang()==='de','configured default language');
foreach([[12,12],[['term_id'=>12],12],[[['ID'=>12]],12],[(object)['value'=>12],12],['invalid',0]] as [$raw,$expected])
    $check(tk_tour_origin_sync_extract_id($raw)===$expected,'ID normalization');
foreach([['30.1,31.2',['30.1','31.2']],['{"lat":30.1,"lng":31.2}',['30.1','31.2']],[['location'=>['latitude'=>30.1,'longitude'=>31.2]],['30.1','31.2']],[[30.1,31.2],['30.1','31.2']],['bad',['','']]] as [$raw,$expected])
    $check(tk_tour_origin_sync_parse_lat_lng($raw)===$expected,'coordinate normalization');
$GLOBALS['terms']=[
    10=>['google_address'=>'Canonical address','google_place_id'=>'place-10','google_location'=>'30.1,31.2','destination_type'=>'city'],
    11=>['google_address'=>'Localized address','destination_type'=>'city'],
    20=>['google_address'=>'Other','google_place_id'=>'place-20','google_location'=>'20,21','destination_type'=>'city'],
    90=>['destination_type'=>'continent'],
];
$GLOBALS['maps']=[10=>['de'=>10,'fr'=>11],11=>['de'=>10,'fr'=>11],20=>['de'=>20],90=>['de'=>90]];
$keys=['tour_origin_address','tour_origin_address_place_id','tour_origin_address_lat','tour_origin_address_lng'];
$expected=array_combine($keys,['Canonical address','place-10','30.1','31.2']);
$save=static function($id=1,$type='tours-and-activities'){tk_tour_origin_sync_save($id,new WP_Post($type),true);};
$check_fields=static function($id,$values)use($check,$keys){$check(array_intersect_key($GLOBALS['meta'][$id]??[],array_flip($keys))===$values,'derived field values');};
$GLOBALS['meta'][1]=['tour_origin_location_term'=>11];
$save();$check_fields(1,$expected);
$check(count($GLOBALS['writes'])===4,'exact derived fields');
foreach(['allowed'=>false,'taxonomy'=>false,'revision'=>true,'autosave'=>true] as $flag=>$value){
    $old=$GLOBALS[$flag];$GLOBALS[$flag]=$value;$GLOBALS['writes']=[];$save();
    $check($GLOBALS['writes']===[],'guard '.$flag);$GLOBALS[$flag]=$old;
}
$GLOBALS['writes']=[];$save(1,'post');$check($GLOBALS['writes']===[],'other post type');
$GLOBALS['meta'][1]['tour_origin_location_term']=90;$save();$check_fields(1,[]);
$GLOBALS['meta'][1]=$expected;$GLOBALS['siblings']=[];$save();$check_fields(1,[]);
$GLOBALS['siblings']=[1,2,3];$GLOBALS['status']=[2=>'publish',3=>'publish'];
$GLOBALS['meta'][2]=['tour_origin_location_term'=>10];$GLOBALS['meta'][3]=['tour_origin_location_term'=>11];
$GLOBALS['meta'][1]=[];$save();
$check($GLOBALS['meta'][1]['tour_origin_location_term']===11,'translated term inheritance');$check_fields(1,$expected);
$GLOBALS['meta'][1]=$expected;$GLOBALS['meta'][3]=['tour_origin_location_term'=>20];$GLOBALS['writes']=[];$save();
$check(!isset($GLOBALS['meta'][1]['tour_origin_location_term']),'conflicting family not inherited');
$check_fields(1,$expected);$check($GLOBALS['writes']===[],'conflicting family preserves existing data');
$GLOBALS['meta'][3]=['tour_origin_location_term'=>10];unset($GLOBALS['maps'][10]['fr']);$GLOBALS['writes']=[];$save();
$check_fields(1,$expected);$check($GLOBALS['writes']===[],'missing target translation preserves existing data');
$GLOBALS['maps'][10]['fr']=11;
$GLOBALS['meta'][1]=[];$GLOBALS['status'][3]='draft';$save();$check_fields(1,$expected);
$GLOBALS['meta'][1]=['tour_origin_location_term'=>10];$GLOBALS['wpml']=false;$save();$check_fields(1,$expected);
require_once dirname(__DIR__).'/wp-content/plugins/mad4b-commerce/modules/presentation/company-runtime-capability-contract-v1.php';
$owner=MAD4B_Company_Runtime_Capability_Contract_V1::compatibility_owner_observations()['tour_origin_sync'];
$check($owner['state']===($mode==='legacy'?'legacy_mu':'native')&&!$owner['retirement_authorized'],'owner evidence without retirement grant');
echo "PASS $mode $n assertions\n";
