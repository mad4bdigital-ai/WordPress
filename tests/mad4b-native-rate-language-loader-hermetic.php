<?php
define('ABSPATH',__DIR__);
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-commerce';
$case=$argv[1]??'commerce';
define('MAD4B_COMMERCE_RUNTIME_ENABLED',in_array($case,['commerce','existing','router','conflict','late'],true));
define('MAD4B_PRESENTATION_RUNTIME_ENABLED',in_array($case,['presentation','conflict'],true));
$GLOBALS['hooks']=[];
function add_action($h,$cb,$p=10,$args=1){$GLOBALS['hooks'][$h][]=[$cb,$p,$args];}
function add_filter($h,$cb,$p=10,$args=1){add_action($h,$cb,$p,$args);}
function did_action($h){return (int)($GLOBALS['case']==='late'&&$h==='init');}
function check($ok,$reason){if(!$ok)throw new RuntimeException($reason);}
function update_option(...$args){throw new RuntimeException('unexpected option mutation');}
function delete_option(...$args){throw new RuntimeException('unexpected option mutation');}
function add_option(...$args){throw new RuntimeException('unexpected option mutation');}
if($case==='router'){class MAD4B_MU_File_Resolver_V1{}}
require $root.'/modules/presentation/company-runtime-capability-contract-v1.php';
if($case==='existing')require $root.'/modules/compat/tour-rate-language-policy.php';
require $root.'/modules/presentation/native-rate-language-loader-v1.php';
MAD4B_Native_Rate_Language_Loader_V1::boot();
$expected=['commerce'=>'loaded','router'=>'loaded','existing'=>'existing_owner','presentation'=>'inactive_mode','disabled'=>'inactive_mode','conflict'=>'inactive_mode','late'=>'registration_already_completed'][$case];
check(MAD4B_Native_Rate_Language_Loader_V1::status()===$expected,'owner status');
if(in_array($case,['commerce','router','existing'],true)){
 $class='MAD4B_Tour_Rate_Language_Policy_V1';
 check(class_exists($class,false),'policy symbol');
 $wanted=[
 'jet-engine/query-builder/types/posts-query/args'=>['restrict_query',90,2],
 'elementor/frontend/builder_content_data'=>['rate_archive_visibility',8900,2],
 'jet-engine/meta-boxes/raw-fields'=>['option_fields',31,2],
 'admin_menu'=>['admin_menu',31,1],
 'admin_post_mad4b_rate_language_policy'=>['save_settings',10,1]];
 check(count($GLOBALS['hooks'])===count($wanted),'hook scope');
 foreach($wanted as $h=>[$method,$priority,$args]){
   check($GLOBALS['hooks'][$h]=== [[[$class,$method],$priority,$args]],'hook parity '.$h);
 }
 $before=$GLOBALS['hooks'];
 MAD4B_Native_Rate_Language_Loader_V1::boot();
 check(MAD4B_Native_Rate_Language_Loader_V1::status()==='existing_owner','idempotence');
 check($GLOBALS['hooks']===$before,'duplicate hooks');
}else{
 check(!class_exists('MAD4B_Tour_Rate_Language_Policy_V1',false),'unexpected policy');
 check($GLOBALS['hooks']===[],'unexpected hooks');
}
echo "PASS $case\n";
