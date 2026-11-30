<?php
// Actual WP core registry and REST run controller, without booting a site,
// database, HTTP listener, OAuth identities, or any production data.
$w=getenv('MAD4B_WP_CORE');
if(!$w||!is_file($w.'/abilities-api.php'))throw new RuntimeException('WP core fixture required');
define('ABSPATH',dirname($w).'/');define('WPINC','wp-includes');
foreach(['class-wp-error.php','plugin.php','rest-api.php','class-wp-http-response.php','rest-api/class-wp-rest-response.php','rest-api/class-wp-rest-request.php','rest-api/endpoints/class-wp-rest-controller.php','rest-api/endpoints/class-wp-rest-abilities-v1-run-controller.php','abilities-api/class-wp-ability.php','abilities-api/class-wp-ability-category.php','abilities-api/class-wp-ability-categories-registry.php','abilities-api/class-wp-abilities-registry.php','abilities-api.php'] as $file)require_once $w.'/'.$file;
function __($s,$d=''){return $s;}
function _doing_it_wrong($f,$m,$v){throw new RuntimeException($f.': '.$m);}
function wp_parse_args($a,$d=[]){return array_merge($d,(array)$a);}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function wp_check_invalid_utf8($v){return $v;}
function sanitize_text_field($s){return trim(strip_tags($s));}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function absint($v){return abs((int)$v);}
function get_option($k,$default=false){return $default;}
function current_user_can($cap,...$ids){return !in_array($ids[0]??$cap,$GLOBALS['denied']??[],true);}
function is_user_logged_in(){return true;}
function get_post_type($id){return $id===71?'units':false;}
function get_post_meta($id,$key,$single=true){return $GLOBALS['fixture_meta'][$id][$key]??'';}
function maybe_unserialize($v){return $v;}
function get_current_blog_id(){return 1;}
function wp_is_numeric_array($data){return is_array($data)&&array_is_list($data);}
function wp_is_valid_utf8($s){return preg_match('//u',$s)===1;}
function _deprecated_function(...$a){throw new RuntimeException('deprecated '.implode(' ', $a));}
function wp_json_file_decode(...$a){throw new RuntimeException('unexpected file decode');}
$p=dirname(__DIR__,3).'/wp-content/plugins/';
require $p.'accommodation-booking-core/includes/099-entity-map.php';
require $p.'accommodation-booking-core/includes/105-accommodation-inventory.php';
require $p.'accommodation-booking-core/includes/120-accommodation-sharing.php';
require $p.'accommodation-booking-core/includes/147-native-abilities.php';
require $p.'mad4b-site-control-plane/includes/class-mad4b-scp-ability-contract-inspector.php';
require $p.'mad4b-site-control-plane/includes/class-mad4b-scp-capability-descriptor-registry.php';
require $p.'mad4b-site-control-plane/includes/class-mad4b-scp-remote-operation-parity.php';
$n=0;function ck($ok,$s){global $n;if(!$ok)throw new RuntimeException($s);echo 'PASS '.$s.PHP_EOL;$n++;}
function err($r,$s){return is_wp_error($r)&&$r->get_error_code()===$s;}
$GLOBALS['fixture_meta']=[71=>['unit_inventory_calendar'=>['2027-08-15'=>['allotment'=>5,'held'=>1,'sold'=>1],'2027-08-16'=>['allotment'=>4,'held'=>1,'sold'=>1]]]];
// Only the catalog component is under test; full Control Plane boot needs the site policy runtime.
remove_action('wp_abilities_api_init',[MAD4B_SCP_Remote_Operation_Parity::class,'register_abilities'],13);
do_action('init');
$all=array_filter(wp_get_abilities(),static fn($a)=>str_starts_with($a->get_name(),'mad4b/accommodation-'));
ck(count($all)===10,'actual WordPress registry discovers ten original operations');
foreach($all as $name=>$ability){
 $d=MAD4B_SCP_Ability_Contract_Inspector::inspect($name);
 ck($ability instanceof WP_Ability&&is_array($d)&&$d['lane']==='read'&&$d['execution_eligible']&&$ability->get_meta_item('show_in_rest')===true,'native ability and original inspector: '.$name);
 $binding=MAD4B_SCP_Capability_Descriptor_Registry::binding($name,'catalog');
 ck(is_array($binding)&&$binding['ability_name']===$name&&$binding['execution_lane']==='read'&&!$binding['authorizing']&&MAD4B_SCP_Capability_Descriptor_Registry::assert_binding($name,$binding,'catalog')===$binding,'canonical catalog binding: '.$name);
}
$name='mad4b/accommodation-inventory-read';
$input=['unit_id'=>71,'checkin'=>'2027-08-15','checkout'=>'2027-08-17','rooms'=>1];
$controller=new WP_REST_Abilities_V1_Run_Controller();
$req=static function($method,$input,$name='mad4b/accommodation-inventory-read'){
 $r=new WP_REST_Request($method,'/wp-abilities/v1/abilities/'.$name.'/run');
 $r->set_url_params(['name'=>$name]);$r->set_query_params(['input'=>$input]);return $r;
};
$r=$req('GET',$input);
ck($controller->check_ability_permissions($r)===true,'native REST permission callback allows exact read');
$v=$controller->execute_ability($r);$expected=abk_stay_inventory_check(71,$input['checkin'],$input['checkout'],1);
ck(!is_wp_error($expected)&&$v instanceof WP_REST_Response&&$v->get_data()===$expected,'native REST run controller returns original inventory result');
ck(wp_get_ability($name)->execute($input)===$expected,'native Ability executes same callback and output');
ck(err($controller->check_ability_permissions($req('POST',$input)),'rest_ability_invalid_method'),'wrong HTTP method denied');
$GLOBALS['denied']=['manage_options'];ck(is_wp_error($controller->check_ability_permissions($r)),'REST denies actor without manage_options');
$GLOBALS['denied']=[71];ck(is_wp_error($controller->execute_ability($r)),'native operation denies unauthorized unit');
$GLOBALS['denied']=[];
ck(is_wp_error($controller->check_ability_permissions($req('GET',$input+['company_id'=>123]))),'REST rejects unknown company override');
ck(is_wp_error($controller->check_ability_permissions($req('GET',array_replace($input,['rooms'=>true])))),'REST rejects boolean quantity');
ck(err($controller->check_ability_permissions($req('GET',$input,'mad4b/accommodation-member-transfer')),'rest_ability_not_found'),'unapproved transfer has no REST execution route');
$discovery=MAD4B_SCP_Remote_Operation_Parity::discover(['query'=>'accommodation','limit'=>50]);
ck($discovery['state']==='ready'&&$discovery['count']===10&&$discovery['rejected_registration_count']===0,'original operation-discover finds ten registered accommodation capabilities');
foreach($discovery['operations'] as $row)ck($row['remote_registered']===true&&$row['trust_class']==='informational'&&!$row['execution_eligible']&&!$row['remote_parity_ready'],'honest uncertified discovery: '.$row['operation_id']);
ck(MAD4B_SCP_Remote_Operation_Parity::discover(['query'=>'accommodation','remote_ready_only'=>true])['count']===0,'uncertified provider not admitted by ready-only discovery');
$page=MAD4B_SCP_Remote_Operation_Parity::discover(['query'=>'accommodation','limit'=>3]);
ck($page['count']===3&&$page['total_match_count']===10&&$page['next_offset']===3,'existing dynamic catalog pagination reused');
$collision=['accommodation-inventory-read'=>['preserve'=>true]];
ck(abk_native_operation_catalog($collision)['accommodation-inventory-read']===$collision['accommodation-inventory-read'],'existing catalog row not overwritten');
echo 'NATIVE_ABILITY_REST_CORE: PASS '.$n.PHP_EOL;
