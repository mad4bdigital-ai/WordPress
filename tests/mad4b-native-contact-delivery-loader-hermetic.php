<?php
define('ABSPATH',__DIR__);define('ARRAY_A','ARRAY_A');
$root=dirname(__DIR__).'/wp-content/plugins/mad4b-platform';
$case=$argv[1]??'native';
$GLOBALS['hooks']=[];$GLOBALS['shortcodes']=['fluentform'=>'fixture'];$GLOBALS['options']=[];
function add_action($h,$cb,$p=10,$n=1){$GLOBALS['hooks'][$h][]=$cb;}
function add_filter($h,$cb,$p=10,$n=1){add_action($h,$cb,$p,$n);}
function add_shortcode($tag,$cb){$GLOBALS['shortcodes'][$tag]=$cb;}
function shortcode_exists($tag){return isset($GLOBALS['shortcodes'][$tag]);}
function did_action($h){return (int)($GLOBALS['case']==='late'&&$h==='init');}
function get_option($n,$d=[]){return $GLOBALS['options'][$n]??$d;}
function apply_filters($h,$v,...$args){return $h==='wpml_current_language'?'es':$v;}
function current_user_can($c){return false;}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES);}
function is_email($s){return filter_var($s,FILTER_VALIDATE_EMAIL);}
function do_shortcode($s){return 'FIXTURE_RENDER';}
function check($ok,$m){if(!$ok)throw new RuntimeException($m);}
class MAD4B_SCP_Company_Communication {
 static function recipients($event){return ['support@example.invalid'];}
 static function canSend(){return true;}
 static function config(){return ['fluent_forms_routing_policy'=>'enabled','email_transport'=>'wordpress_native'];}
}
class MAD4B_SCP_Company_Email_Routing {
 static function identity(){return ['verified'=>true];}
 static function resolve($c,$e){return ['would_send'=>true];}
 static function bindings(){return $GLOBALS['bindings']??[];}
}
$wpdb=new class {
 public string $prefix='fixture_';
 public function prepare($s,...$args){return $s;}
 public function get_row($s,$fmt){return str_contains($s,'form_meta')?['value'=>$GLOBALS['feed']]:['id'=>7,'status'=>$GLOBALS['form_status']??'published'];}
};
if($case==='existing')require $root.'/modules/presentation/contact/form-delivery.php';
if($case==='shortcode')$GLOBALS['shortcodes']['mad4b_contact_form']='original';
require $root.'/includes/class-mad4b-native-contact-delivery-loader.php';
MAD4B_Native_Contact_Delivery_Loader_V1::boot();
$expected=['native'=>'loaded','existing'=>'existing_owner','shortcode'=>'existing_shortcode_owner','late'=>'registration_already_completed','missing'=>'file_missing'][$case];
check(MAD4B_Native_Contact_Delivery_Loader_V1::status()===$expected,'owner status');
if(in_array($case,['native','existing'],true)){
 MAD4B_Native_Contact_Delivery_Loader_V1::boot();
 check(count($GLOBALS['hooks']['init'])===1,'one init');
 foreach($GLOBALS['hooks']['init'] as $cb){$cb();$cb();}
 check(count($GLOBALS['hooks']['fluentform/validation_errors'])===1,'one validation owner');
 check(!shortcode_exists('mad4b_contact_details'),'missing details not registered');
 check(MAD4B_Company_Contact_Delivery::configured_form()===0,'missing form safe');
 $GLOBALS['options']=['mad4b_contact_builder_v1'=>['general_contact_form_id'=>7],'look-and-feel'=>['contact_page_fluent_shortcode'=>'[fluentform id="7"]']];
 check(!MAD4B_Company_Contact_Delivery::route_ready(),'default disabled');
 check(!str_contains(MAD4B_Company_Contact_Delivery::render(),'FIXTURE_RENDER'),'disabled rendering');
 $GLOBALS['options']['mad4b_company_contact_form_public_enabled_v1']='yes';
 $GLOBALS['feed']=json_encode(['enabled'=>true,'mad4b_native_owner'=>'company_contact_v1']);
 check(!MAD4B_Company_Contact_Delivery::route_ready(),'unbound feed denied');
 $GLOBALS['bindings']=[['consumer'=>'fluent_forms','event'=>'traveler_support','form_id'=>7,'feed_id'=>8,'source_sha256'=>hash('sha256',$GLOBALS['feed'])]];
 check(MAD4B_Company_Contact_Delivery::route_ready(),'verified fixture');
 check(str_contains(MAD4B_Company_Contact_Delivery::render(),'FIXTURE_RENDER'),'ready fixture rendered');
 $GLOBALS['form_status']='draft';
 check(!MAD4B_Company_Contact_Delivery::route_ready(),'draft denied');
 $GLOBALS['form_status']='published';$GLOBALS['feed'].=' ';
 check(!MAD4B_Company_Contact_Delivery::route_ready(),'feed drift denied');
 check(!str_contains(MAD4B_Company_Contact_Delivery::render(),'FIXTURE_RENDER'),'drift render denied');
 check(isset(MAD4B_Company_Contact_Delivery::validate_submission([],[],(object)['id'=>7],[])['message']),'drift submission denied');
 check(MAD4B_Company_Contact_Delivery::validate_submission([],[],(object)['id'=>9],[])===[],'unrelated form untouched');
}else check(empty($GLOBALS['hooks']),'no unexpected hooks');
echo "PASS $case\n";
