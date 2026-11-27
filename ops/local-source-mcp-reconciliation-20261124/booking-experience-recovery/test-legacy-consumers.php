<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code){} function get_error_code(){return $this->code;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function absint($x){return abs((int)$x);}function get_post_type($id){return $id===20?'tour-rates':($id===60?'properties':'tours-and-activities');}function get_post_status($id){return 'publish';}
class WP_Term{}function get_term($id,$tax){return new WP_Term();}function wp_get_object_terms(...$a){return [90];}
function get_post_meta($id,$key=null,$single=false){if($key===null)return array_map(static fn($v)=>[$v],$GLOBALS['meta']);return $GLOBALS['meta'][$key]??'';}
function update_post_meta($id,$key,$value){$GLOBALS['writes']++;$GLOBALS['meta'][$key]=$value;}function delete_post_meta($id,$key){$GLOBALS['writes']++;unset($GLOBALS['meta'][$key]);}
function current_user_can(...$a){return true;}function wp_is_post_revision($id){return false;}function wp_unslash($v){return $v;}function maybe_unserialize($v){return $v;}function sanitize_text_field($v){return $v;}function get_current_user_id(){return 1;}function set_transient($k,$v,$t){$GLOBALS['notice']=$v;}function wp_verify_nonce(...$a){return true;}
function add_filter($tag,$cb,...$a){$GLOBALS['filters'][$tag][]=$cb;}function add_action($tag,$cb,...$a){$GLOBALS['actions'][$tag][]=$cb;}
function shared_product_rate_related_options($id){$GLOBALS['base_reads']++;return ['properties'=>[['id'=>60]],'transportation'=>[]];}
function ck($condition,$name){if(!$condition)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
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
