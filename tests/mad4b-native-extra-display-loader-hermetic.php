<?php
define('ABSPATH',__DIR__);
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
$case=$argv[1]??'commerce';
define('MAD4B_COMMERCE_RUNTIME_ENABLED',in_array($case,['commerce','existing','router','partial_helper','partial_shortcode','conflict','late'],true));
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',in_array($case,['presentation','conflict'],true));
$GLOBALS['hooks']=[];$GLOBALS['shortcodes']=[];$GLOBALS['meta']=[1=>['mode'=>'carousel'],2=>['mode'=>'']];
function add_action($h,$cb,$p=10,$args=1){$GLOBALS['hooks'][$h][]=[$cb,$p,$args];}
function add_filter($h,$cb,$p=10,$args=1){add_action($h,$cb,$p,$args);}
function add_shortcode($name,$cb){if(shortcode_exists($name))throw new RuntimeException('duplicate shortcode');$GLOBALS['shortcodes'][$name]=$cb;}
function shortcode_exists($name){return isset($GLOBALS['shortcodes'][$name]);}
function did_action($h){return (int)($GLOBALS['case']==='late'&&$h==='init');}
function check($ok,$reason){if(!$ok)throw new RuntimeException($reason);}
function update_option(...$args){throw new RuntimeException('unexpected option mutation');}
function delete_option(...$args){throw new RuntimeException('unexpected option mutation');}
function add_option(...$args){throw new RuntimeException('unexpected option mutation');}
class WP_Post {public function __construct(public int $ID,public string $post_type='tours-and-activities',public string $post_status='publish'){}}
function shared_presentation_primary_tour_post_v1(){return $GLOBALS['primary_tour']??null;}
function get_post_type($id){return in_array($id,[1,2,3,5],true)?'tours-and-activities':'post';}
function get_post_status($id){return in_array($id,$GLOBALS['draft_ids']??[5],true)?'draft':'publish';}
function metadata_exists($type,$id,$key){return array_key_exists($key,$GLOBALS['meta'][$id]??[]);}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function apply_filters($tag,$v,...$args){return $tag==='wpml_default_language'?'en':($tag==='wpml_object_id'?1:$v);}
if($case==='router'){class MAD4B_MU_File_Resolver_V1{}}
require $root.'/modules/presentation/company-runtime-capability-contract-v1.php';
// The independent native layout and language owners already exist.
require $root.'/modules/compat/tour-content-layout-control.php';
require $root.'/modules/compat/tour-rate-language-policy.php';
$baseline=$GLOBALS['hooks'];
if($case==='existing')require $root.'/modules/compat/shared-extra-display-mode.php';
if($case==='partial_helper'){function mad4b_shared_extra_locale_value_v1($id,$key){return '';}}
if($case==='partial_shortcode')add_shortcode('extra_options_field',static function(){return '';});
require $root.'/modules/presentation/native-extra-display-loader-v1.php';
MAD4B_Native_Extra_Display_Loader_V1::boot();
$expected=['commerce'=>'loaded','router'=>'loaded','existing'=>'existing_owner','partial_helper'=>'partial_owner_hold','partial_shortcode'=>'partial_owner_hold','presentation'=>'inactive_mode','disabled'=>'inactive_mode','conflict'=>'inactive_mode','late'=>'registration_already_completed'][$case];
check(MAD4B_Native_Extra_Display_Loader_V1::status()===$expected,'owner status');
if(in_array($case,['commerce','router','existing'],true)){
 check(function_exists('mad4b_shared_extra_locale_value_v1') && shortcode_exists('extra_options_field'),'owner symbols');
 $expected_hooks=['init'=>[[65,1]],'body_class'=>[[10,1]],'wp_enqueue_scripts'=>[[55,1]],'elementor/frontend/container/should_render'=>[[40,2]]];
 $delta=[];foreach($GLOBALS['hooks'] as $h=>$rows){
   $before=$baseline[$h]??[];
   check(array_slice($rows,0,count($before))===$before,'existing owner changed');
   $extra=array_slice($rows,count($before));
   if($extra)$delta[$h]=array_map(fn($r)=>[$r[1],$r[2]],$extra);
 }
 ksort($delta);ksort($expected_hooks);check($delta===$expected_hooks,'hook parity');
 check(mad4b_shared_extra_locale_value_v1(1,'mode')==='carousel','local value');
 check(mad4b_shared_extra_locale_value_v1(2,'mode')==='','explicit empty preserved');
 check(mad4b_shared_extra_locale_value_v1(3,'mode')==='carousel','missing value inherits default');
 check(mad4b_shared_extra_locale_value_v1(4,'mode')==='','non tour rejected');
 check(mad4b_shared_extra_locale_value_v1(5,'mode')==='','draft tour rejected');
 $GLOBALS['draft_ids']=[1,5];
 check(mad4b_shared_extra_locale_value_v1(3,'mode')==='','draft canonical source rejected');
 unset($GLOBALS['draft_ids']);
 $GLOBALS['meta'][2]['mode']=['malformed'];
 check(mad4b_shared_extra_locale_value_v1(2,'mode')==='','malformed explicit override does not inherit');
 $GLOBALS['meta'][2]['mode']='';
 $GLOBALS['primary_tour']=new WP_Post(1);
 check(mad4b_shared_extra_tour_v1()->ID===1,'published primary tour');
 $GLOBALS['primary_tour']=new WP_Post(5,'tours-and-activities','draft');
 check(mad4b_shared_extra_tour_v1()===null,'draft primary tour rejected');
 $GLOBALS['primary_tour']=new WP_Post(4,'post');
 check(mad4b_shared_extra_tour_v1()===null,'foreign post context rejected');

 $before=$GLOBALS['hooks'];$shortcodes=$GLOBALS['shortcodes'];
 MAD4B_Native_Extra_Display_Loader_V1::boot();
 check(MAD4B_Native_Extra_Display_Loader_V1::status()==='existing_owner','idempotence');
 check($GLOBALS['hooks']===$before && $GLOBALS['shortcodes']===$shortcodes,'duplicate owners');
}else{
 check($GLOBALS['hooks']===$baseline,'unexpected hook registration');
 check(shortcode_exists('extra_options_field')===($case==='partial_shortcode'),'unexpected shortcode');
}
echo "PASS $case\n";
