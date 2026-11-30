<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code){} function get_error_code(){return $this->code;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function absint($x){return abs((int)$x);}function get_post_type($id){return [20=>'tour-rates',60=>'properties',64=>'properties',65=>'units',11=>'transportations',52=>'train_line',62=>'stations',63=>'stations',70=>'tours-and-activities'][$id]??false;}function get_post_status($id){return $GLOBALS['statuses'][$id]??'publish';}
class WP_Term{}function get_term($id,$tax){return new WP_Term();}function wp_get_object_terms(...$a){return [90];}
function get_post_meta($id,$key=null,$single=false){if($key===null)return array_map(static fn($v)=>[$v],$GLOBALS['meta']);return $GLOBALS['meta'][$key]??'';}
function update_post_meta($id,$key,$value){$GLOBALS['writes']++;$GLOBALS['meta'][$key]=$value;}function delete_post_meta($id,$key){$GLOBALS['writes']++;unset($GLOBALS['meta'][$key]);}
function current_user_can(...$a){return !in_array($a[0],$GLOBALS['denied_caps']??[],true)&&!in_array($a[1]??0,$GLOBALS['denied']??[],true);}function wp_is_post_revision($id){return false;}function wp_unslash($v){return $v;}function maybe_unserialize($v){return $v;}function sanitize_text_field($v){return $v;}function get_current_user_id(){return 1;}function set_transient($k,$v,$t){$GLOBALS['notice']=$v;}function wp_verify_nonce(...$a){return true;}
function add_filter($tag,$cb,...$a){$GLOBALS['filters'][$tag][]=$cb;}function add_action($tag,$cb,...$a){$GLOBALS['actions'][$tag][]=$cb;}
function shared_product_rate_related_options($id){$GLOBALS['base_reads']++;return ['properties'=>[['id'=>60]],'transportation'=>[]];}
function ck($condition,$name){if(!$condition)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
define('WP_CLI',true);
class WP_CLI{static function add_command($name,$callback,$options=[]){$GLOBALS['commands'][$name]=['callback'=>$callback,'options'=>$options];}static function error($code){throw new RuntimeException($code);}static function line($json){$GLOBALS['cli_output']=$json;}}
class StageFixtureAbility {function __construct(public array $args){}function get_meta(){return $this->args['meta'];}function get_input_schema(){return $this->args['input_schema'];}function execute($input){return ($this->args['permission_callback'])()?($this->args['execute_callback'])($input):new WP_Error('permission_denied');}}
function wp_register_ability($name,$args){return $GLOBALS['abilities'][$name]=new StageFixtureAbility($args);}function wp_has_ability($name){return isset($GLOBALS['abilities'][$name]);}function wp_get_ability($name){return $GLOBALS['abilities'][$name]??null;}function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-pricing-registry/includes/native-read-abilities.php';$registrar=MAD4B_Pricing_Native_Read_Abilities_V1::class;$registrar::register();
ck(!wp_has_ability('mad4b/pricing-package-stage-inspection'),'absent Booking Experience owner not advertised');
$root=dirname(__DIR__,3).'/wp-content/plugins/booking-experience/includes';require $root.'/tour-stay-stages.php';require $root.'/tour-stay-fields.php';require $root.'/tour-stay-admin.php';
use function BookingExperience\tour_stay_rate_plan as plan;use function BookingExperience\tour_stay_native_save as save;use function BookingExperience\tour_stay_has_typed_rows as typed;
$key='_booking_experience_stay_stages_v1';$legacy=['key'=>'hotel-first','label'=>'Hotel','day_offset'=>0,'nights'=>1,'traveler_group'=>'all','destination_term_id'=>0,'properties'=>[60],'transport_ids'=>[],'price_policy'=>'inquiry'];$meta=['has_properties'=>'1','has_multiple_accommodation_stages'=>'1','related_properties_id'=>[60],'related_tour_id'=>70,'related_package_term_id'=>90,$key=>[$legacy]];$writes=0;$base_reads=0;
ck(!typed([$legacy])&&plan(20)['mode']==='multi_stage','legacy hotel stage unchanged');
$meta['has_multiple_accommodation_stages']='0';ck(plan(20)['mode']==='simple_or','legacy simple OR unchanged');
$typedRow=array_replace($legacy,['stage_kind'=>'sleeper_train','properties'=>[],'transport_ids'=>[11],'route_line_id'=>52]);$meta[$key]=[$legacy,$typedRow];$before=$meta;$base_reads=0;
ck(plan(20)->get_error_code()==='tour_stay_typed_consumer_not_qualified'&&$base_reads===0,'typed stages never fall through to hotel OR');
$meta['has_multiple_accommodation_stages']='1';ck(plan(20)->get_error_code()==='tour_stay_typed_consumer_not_qualified','typed stages not interpreted as legacy multiple');$meta['has_multiple_accommodation_stages']='0';
$meta['has_properties']='0';ck(plan(20)->get_error_code()==='tour_stay_typed_consumer_not_qualified','typed stage state remains explicit when accommodation disabled');$meta['has_properties']='1';
$_POST=['has_multiple_accommodation_stages'=>'1',$key=>[]];ck(save(false,20,$key)===true&&$writes===0&&$meta===$before&&$notice==='tour_stay_typed_editor_not_qualified','legacy empty repeater cannot erase typed rows');
$_POST=[$key=>[$legacy],'has_multiple_accommodation_stages'=>'1'];save(false,20,$key);ck($writes===0&&$meta===$before,'legacy replacement cannot erase typed rows');
$_POST=['has_multiple_accommodation_stages'=>'1'];foreach($filters['cx_post_meta/pre_process_key/has_multiple_accommodation_stages'] as $cb)$cb(false,20,'has_multiple_accommodation_stages');ck($writes===0&&$meta===$before,'legacy stage toggle preserves typed contract');
$_POST=['related_properties_id'=>[60]];foreach($filters['cx_post_meta/pre_process_key/related_properties_id'] as $cb)$cb(false,20,'related_properties_id');ck($writes===0&&$meta===$before,'legacy property editor preserves typed contract');
$_POST=['tour_stay_stages_nonce'=>'fixture','tour_stay_simple_price_policy'=>'included','tour_stay_transport_policies_json'=>''];foreach($actions['save_post_tour-rates'] as $cb)$cb(20,null);ck($writes===0&&$meta===$before,'legacy policy editor preserves typed contract');
$meta[$key]=[$legacy];$meta['has_multiple_accommodation_stages']='1';$_POST=['has_multiple_accommodation_stages'=>'1',$key=>[$legacy]];save(false,20,$key);ck($writes===1&&$meta[$key]===[$legacy],'legacy hotel editor remains operational');

use function BookingExperience\tour_stay_stage_inspection as inspect;
$hotel=array_replace($legacy,['stage_kind'=>'hotel','service_date'=>'2026-12-12','unit_ids'=>[]]);
$rail=array_replace($typedRow,['key'=>'rail-next','day_offset'=>1,'service_date'=>'2026-12-13','boarding_station_id'=>62,'arrival_station_id'=>63,'cabin_class'=>'Standard']);
$cruise=array_replace($legacy,['key'=>'cruise-next','stage_kind'=>'cruise','day_offset'=>2,'nights'=>3,'properties'=>[64],'unit_ids'=>[65],'service_date'=>'2026-12-14','sailing_date'=>'2026-12-14','cruise_program_id'=>95,'sailing_run_key'=>'asw-lux-3n']);
$meta[$key]=[$hotel,$rail,$cruise];$before=$meta;$writes=0;
$v=inspect(20);ck($v['typed_rows_present']&&$v['stage_count']===3&&$v['rows'][1]['references']['transport_ids'][0]['id']===11&&$v['rows'][2]['references']['unit_ids'][0]['id']===65&&!$v['assignment_verified']&&!$v['checkout_ready']&&!$v['commercially_approved'],'staff inspection projects typed reference rows only');
ck(!array_filter(array_column($v['rows'],'issues'))&&$writes===0&&$meta===$before,'valid saved shape readback has no writes or inferred approval');
$statuses[65]='draft';$v=inspect(20);ck(in_array('unit_ids_reference_unavailable',$v['rows'][2]['issues'],true),'unpublished cabin reference identified');$statuses=[];
$meta[$key][1]['arrival_station_id']='62';$v=inspect(20);ck(in_array('rail_station_pair_invalid',$v['rows'][1]['issues'],true),'station identity checked after normalization');$meta=$before;
$meta[$key][2]['sailing_date']='2026-12-15';ck(in_array('cruise_sailing_date_mismatch',inspect(20)['rows'][2]['issues'],true),'inconsistent stored sailing date identified');$meta=$before;
$meta[$key][1]['properties']=[60];ck(in_array('rail_stage_shape_invalid',inspect(20)['rows'][1]['issues'],true),'rail cannot masquerade as hotel');$meta=$before;
$meta[$key][1]['private_cost_secret']='not exposed';$v=inspect(20);ck(in_array('stage_fields_outside_kind',$v['rows'][1]['issues'],true)&&!str_contains(json_encode($v),'not exposed'),'unknown fields flagged without revealing contents');$meta=$before;
$meta[$key][2]['key']=$rail['key'];ck(in_array('stage_key_invalid_or_duplicate',inspect(20)['rows'][2]['issues'],true),'duplicate stage identified');$meta=$before;
$denied=[20];ck(is_wp_error(inspect(20)),'rate edit access required');$denied=[70];ck(is_wp_error(inspect(20)),'owning tour edit access required');$denied=[];
class WP_REST_Request{function get_param($k){return 20;}}
function register_rest_route($ns,$path,$args){$GLOBALS['routes'][$path]=$args;}function rest_ensure_response($v){return $v;}
require $root.'/tour-stay-rest.php';foreach($actions['rest_api_init'] as $cb)$cb();$route=$routes['/tour-stay-stage-inspection'];$req=new WP_REST_Request();
ck($route['methods']==='GET'&&$route['permission_callback']($req)&&$route['callback']($req)===inspect(20),'REST uses exact same staff readback');
$denied=[20];ck(!$route['permission_callback']($req)&&is_wp_error($route['callback']($req)),'REST permission checked at both boundaries');$denied=[];
$meta[$key]=[$legacy];ck(!inspect(20)['typed_rows_present']&&plan(20)['mode']==='multi_stage','legacy plans remain compatible');

// Actual native registrar, original owner, and CLI share the same staff projection.
$registrar::register();$name='mad4b/pricing-package-stage-inspection';$op='package-stage-inspection';$a=wp_get_ability($name);ck(is_object($a),'loaded owner discovered by original registrar');
$meta[$key]=[$hotel,$rail,$cruise];$before=$meta;$writes=0;$expected=inspect(20);
ck($a->execute(['rate_id'=>20])===$expected,'ability executes original owner with exact input');
$rows=$registrar::project([]);$descriptor=$rows['pricing-package-stage-inspection'];ck($descriptor['remote_ability']===$name&&$descriptor['trust_class']==='informational'&&$descriptor['production_policy']==='deny'&&$descriptor['remote_mode']==='native_read_only','catalog discovers registered private read without new authority');
ck($registrar::cli_read($op,[],['rate-id'=>'20'])===$expected,'CLI dispatches same original ability');
$cmd=$commands['mad4b pricing package-stage-inspection'];($cmd['callback'])([],['rate-id'=>'20']);ck(json_decode($cli_output,true)===$expected&&$cmd['options']['synopsis'][0]['name']==='rate-id','CLI registration and required argument');
foreach([[],['rate_id'=>20],['rate_id'=>'20'],['rate_id'=>0],['rate_id'=>20,'action'=>'save']] as $input){if($input===['rate_id'=>20])continue;ck(is_wp_error($a->execute($input)),'invalid ability input rejected');}
ck(is_wp_error($registrar::cli_read($op,[],[]))&&is_wp_error($registrar::cli_read($op,[],['rate-id'=>'0']))&&is_wp_error($registrar::cli_read($op,[],['rate-id'=>'20','force'=>true]))&&is_wp_error($registrar::cli_read($op,['20'],[])),'invalid CLI inputs rejected');
$denied_caps=['manage_woocommerce'];ck(is_wp_error($a->execute(['rate_id'=>20]))&&is_wp_error($registrar::cli_read($op,[],['rate-id'=>'20'])),'original pricing registry permission enforced');$denied_caps=[];
$denied=[70];ck(is_wp_error($a->execute(['rate_id'=>20]))&&is_wp_error($registrar::cli_read($op,[],['rate-id'=>'20'])),'owning tour permission still enforced by owner');$denied=[];
$abilities[$name]=new StageFixtureAbility($a->args);ck(!isset($registrar::project([])['pricing-package-stage-inspection'])&&is_wp_error($registrar::cli_read($op,[],['rate-id'=>'20'])),'foreign registration cannot enter native catalog or CLI');$abilities[$name]=$a;
ck($writes===0&&$meta===$before,'all new channels are read-only');
