<?php
// Standalone contract fixture: no database, no WordPress writes.
define('ABSPATH', __DIR__);
$GLOBALS['hooks']=[]; $GLOBALS['mode']=true; $GLOBALS['posts']=[]; $GLOBALS['meta']=[]; $GLOBALS['queries']=0; $GLOBALS['term_calls']=0; $GLOBALS['events']=[]; $GLOBALS['caps']=[];
class MAD4B_Company_Runtime_Capability_Contract_V1 {public static function operational_provider_fallback_enabled():bool{return $GLOBALS['mode'];}}
class WP_Term {public function __construct(public string $name){}}
function add_filter($hook,$cb,$priority=10,$args=1){$GLOBALS['hooks'][$hook][$priority][]=$cb;}
function add_action($hook,$cb,$priority=10,$args=1){add_filter($hook,$cb,$priority,$args);}
function has_action($hook,$cb){foreach($GLOBALS['hooks'][$hook]??[] as $p=>$list)if(in_array($cb,$list,true))return $p;return false;}
function did_action($hook){return 0;}
function absint($v){return abs((int)$v);}
function get_posts($q){$GLOBALS['queries']++;$GLOBALS['query']=$q;return range(1,2501);}
function get_post_type($id){return $GLOBALS['posts'][$id][0]??null;}
function get_post_status($id){return $GLOBALS['posts'][$id][1]??null;}
function wp_get_object_terms($id,$tax,$args){$GLOBALS['term_calls']++;return $tax==='amenities'?($GLOBALS['posts'][$id][3]??[]):($GLOBALS['posts'][$id][2]??[]);}
function is_wp_error($v){return false;}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function get_the_title($id){return 'Property '.$id;}
function get_term($id,$tax){return new WP_Term('Amenity '.$id);}
function maybe_unserialize($v){return $v;}
function apply_filters($hook,$value,...$args){if($hook==='wpml_element_trid')return 9;if($hook==='wpml_get_element_translations')return [(object)['element_id'=>3002],(object)['element_id'=>3003]];return $value;}
function register_post_meta($type,$key,$args){$GLOBALS['registered']=[$type,$key,$args];}
function user_can($uid,$cap,...$args){return $uid===10 && ($cap==='edit_posts'||($cap==='edit_post'&&($args[0]??0)===3001));}
function wp_is_post_revision($id){return false;}
function do_action($hook,...$args){$GLOBALS['events'][]=[$hook,$args];}
function delete_post_meta(...$args){throw new RuntimeException('Unexpected destructive audit');}
function is_admin(){return false;}
function __($text,$domain){return $text;}
function wp_http_validate_url($url){return filter_var($url,FILTER_VALIDATE_URL);}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";$GLOBALS['passed']=($GLOBALS['passed']??0)+1;}
require __DIR__.'/../modules/presentation/native-cruise-property-loader-v1.php';
$loader=MAD4B_Native_Cruise_Property_Loader_V1::class;
$GLOBALS['mode']=false;check($loader::boot()==='runtime_not_selected','inactive runtime');
$GLOBALS['mode']=true;check($loader::boot()==='loaded','native load');
check($loader::boot()==='existing_owner','single owner idempotence');
$c=MAD4B_Tour_Cruise_Property_Field_V1::class;
check(count($GLOBALS['hooks']['init'][99])===1 && count($GLOBALS['hooks']['save_post_tours-and-activities'][999])===1,'single registration');
$ids=$c::allowed_ids();
check($ids===range(1,2501),'unbounded exact order >2000');
check($GLOBALS['queries']===1 && $GLOBALS['term_calls']===0,'single discovery query without N+1 validation');
$q=$GLOBALS['query'];check($q['posts_per_page']===-1&&$q['post_type']==='properties'&&$q['post_status']==='publish'&&$q['tax_query'][0]['include_children']===false&&$q['tax_query'][0]['terms']===['nile-cruise','dahabiya-nile-cruise'],'exact native predicates');
$GLOBALS['posts']=[1=>['properties','publish',['nile-cruise'],[51,52]],2=>['properties','publish',['hotel']],3=>['properties','draft',['nile-cruise']],4=>['properties','publish',['dahabiya-nile-cruise']],3001=>['tours-and-activities','publish',[]],3002=>['tours-and-activities','publish',[]],3003=>['tours-and-activities','draft',[]]];
check($c::sanitize('1')===1 && $c::sanitize([4])===4,'published vessels accepted');
check($c::sanitize(2)===0&&$c::sanitize(3)===0&&$c::sanitize('')===0&&$c::sanitize(999)===0,'invalid and empty selection rejected');
$c::register_meta();$reg=$GLOBALS['registered'];check($reg[0]==='tours-and-activities'&&$reg[1]==='tour_cruise_property_id'&&$reg[2]['type']==='integer'&&$reg[2]['show_in_rest'],'REST integer registry');
$auth=$reg[2]['auth_callback'];check($auth(false,'tour_cruise_property_id',3001,10)&&!$auth(true,'tour_cruise_property_id',3002,10)&&!$auth(true,'tour_cruise_property_id',3001,11),'object-scoped authorization');
$f=$c::field_schema();check($f['name']==='tour_cruise_property_id'&&$f['type']==='select'&&!$f['is_multiple']&&$f['conditions'][0]['value']==='cruise_tour','JetEngine conditional schema');
$fields=[['name'=>'tour_mode'],['name'=>'related_program_terms'],['name'=>'tour_cruise_property_id','custom'=>'retained']];
$out=$c::inject_fields($fields,null);check(count($out)===3&&$out[2]['custom']==='retained','native field ownership');
$GLOBALS['meta'][3001]=['tour_mode'=>'cruise_tour','tour_cruise_property_id'=>2,'tour_cruise_amenities'=>[52,53]];
$GLOBALS['meta'][3002]=['tour_cruise_property_id'=>1];
$GLOBALS['meta'][3003]=['tour_cruise_property_id'=>4];
$ctx=$c::context(3001);check($ctx['source']==='wpml_family_explicit'&&$ctx['property_id']===1,'published WPML sibling fallback');
check($ctx['effective_amenity_ids']===[51,52,53]&&$ctx['content_job']['state']==='source_url_missing','amenity union and read-only handoff');
$GLOBALS['meta'][3002]=['_mad4b_tour_archetype_property_id_v1'=>4];$ctx=$c::context(3001);check($ctx['source']==='existing_archetype_binding'&&$ctx['property_id']===4,'archetype fallback');
$c::audit_save(3001);check($GLOBALS['meta'][3001]['tour_cruise_property_id']===2&&$GLOBALS['events']===[['mad4b_tour_cruise_property_invalid_selection_v1',[3001,2]]],'invalid stored selection reported without deletion');
$job=$c::content_job_handoff(1);check(!$job['job_created']&&!$job['scraping_started']&&!$job['publish_authorized'],'handoff never grants writes');
echo "PASS ".$GLOBALS['passed']." assertions\n";
