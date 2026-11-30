<?php
define('ABSPATH',__DIR__);define('WP_PLUGIN_DIR',dirname(__DIR__,3).'/wp-content/plugins');
class WP_Error {function __construct(public string $code, ...$args){} function get_error_code(){return $this->code;}}
class WP_Term {function __construct(public int $term_id,public string $name,public int $parent=0,public string $slug=""){}}
class WP_Query {public array $posts;public int $max_num_pages=2;function __construct($args){$GLOBALS['last_query']=$args;$this->posts=$args['post_type']==='transportations'?[20,21]:($args['post_type']==='properties'?[4,6]:[1,2]);}}
function add_action(...$args){} function is_wp_error($v){return $v instanceof WP_Error;}
function current_user_can($cap,$id){return ($GLOBALS['permissions'][$id]??true);}
function get_post_type($id){return $GLOBALS['types'][$id]??false;}
function get_post_status($id){return $GLOBALS['status'][$id]??'publish';}
function get_post_meta($id,$key,$single){$exists=array_key_exists($key,$GLOBALS['meta'][$id]??[]);return $single?($GLOBALS['meta'][$id][$key]??''):($exists?[$GLOBALS['meta'][$id][$key]]:[]);}
function add_post_meta($id,$key,$value,$unique){if(get_post_meta($id,$key,false))return false;$GLOBALS['meta'][$id][$key]=$value;return 1;}
function update_post_meta($id,$key,$value,$previous){if(get_post_meta($id,$key,true)!==$previous)return false;$GLOBALS['meta'][$id][$key]=$value;return true;}
function wp_generate_uuid4(){return 'test-lock';} function add_option($key,$v,...$args){if(isset($GLOBALS['options'][$key]))return false;$GLOBALS['options'][$key]=$v;return true;} function get_option($key){return $GLOBALS['options'][$key]??false;} function delete_option($key){unset($GLOBALS['options'][$key]);}
function maybe_unserialize($v){return unserialize($v,['allowed_classes'=>false]);}
const ARRAY_A='ARRAY_A';
class SchemaDB {public string $prefix='wp_';function prepare($sql,$slug){return $slug;}function get_results($slug,$mode){return isset($GLOBALS['schemas'][$slug])?[['id'=>1,'slug'=>$slug,'status'=>'publish','meta_fields'=>serialize($GLOBALS['schemas'][$slug])]]:[];}}
$wpdb=new SchemaDB;$schemas=[];$options=[];
function get_term($id,$type){return $type==='destinations'&&in_array($id,[100,101],true)?new WP_Term($id,'Destination '.$id):($type==='transportation-types'&&$id===200?new WP_Term($id,'Train',0,'train'):null);}
function get_terms($a){return [get_term(100,'destinations'),get_term(101,'destinations')];}
function get_term_meta($id,$key,$single){return '30,31';}
function get_ancestors($id,$type,$resource){return $id===101?[100]:[];}
function wp_get_object_terms($id,$type,$args){return $type==='transportation-types'?[200]:($id===4?[101]:($id===6?[]:[100]));}
function get_the_title($id){return 'Item '.$id;}
function apply_filters($tag,$id,...$args){return $id;}
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
require dirname(__DIR__,3).'/wp-content/mu-plugins/mad4b-geographic-route-registry-v1.php';
require dirname(__DIR__,3).'/wp-content/mu-plugins/mad4b-geographic-line-editor-v1.php';
$c=MAD4B_Geographic_Line_Editor_V1::class;
$types=[1=>'stations',2=>'stations',4=>'properties',6=>'properties',10=>'train_line',11=>'shared-vehicle-lines',20=>'transportations',21=>'transportations'];$status=[21=>'draft'];$permissions=[21=>false];
$meta=[20=>['trans_train_line_id'=>'10'],21=>['trans_train_line_id'=>'10'],1=>['station_map_location'=>'30,31'],2=>['station_map_location'=>'31,32'],4=>['property_map'=>'29,32'],10=>['train_line_from_station'=>'1','train_line_to_station'=>'2'],11=>['shared-vehicle-line_from_station'=>'1','shared-vehicle-line_to_station'=>'4']];
ck($c::kinds(10)===['station'],'rail point types constrained');
ck(count($c::kinds(11))===4,'road supports native point kinds');
$r=$c::search(11,'property','Hotel',1,100);ck(count($r['items'])===1&&$r['items'][0]['id']===4&&$r['next_page']===2,'native search scoped to destination hierarchy');
ck($last_query['post_type']==='properties'&&$last_query['post_status']==='publish'&&$last_query['s']==='Hotel','native post query');
ck(!array_key_exists('coordinates',$r['items'][0]),'search does not return raw coordinates');
$r=$c::search(11,'destination','Cairo');ck(count($r['items'])===2,'native destination term search');
ck(is_wp_error($c::search(10,'property','')),'invalid rail lookup rejected');
ck(is_wp_error($c::search(11,'property','',101)),'pagination bound');
$r=$c::preview(11,[['kind'=>'station','ref_id'=>1],['kind'=>'property','ref_id'=>6]]);ck($r['coordinates_missing']===1&&!$r['coordinate_complete']&&!$r['write_performed'],'missing geometry reported without save');
ck(is_wp_error($c::preview(11,[['kind'=>'station','ref_id'=>1],['kind'=>'station','ref_id'=>1]])),'duplicate reference rejected');
$r=$c::snapshot(10);ck($r['saved_state']==='saved_line_resolved'&&count($r['points'])===2&&count($r['linked_services'])===1,'saved line and permitted linked services');
ck($last_query['meta_query'][0]['key']==='trans_train_line_id','uses existing relation field');
$status[11]='draft';ck($c::snapshot(11)['saved_state']==='draft_line_resolved_for_editor'&&count($c::snapshot(11)['points'])===2&&is_wp_error(MAD4B_Geographic_Route_Registry_V1::line(11)),'draft points visible only to editor');
$permissions[11]=false;ck(is_wp_error($c::search(11,'property',''))&&is_wp_error($c::preview(11,[]))&&is_wp_error($c::snapshot(11)),'all operations require edit permission');

$permissions[11]=true;
$points=[['kind'=>'station','ref_id'=>1],['kind'=>'property','ref_id'=>4]];
$s=$c::snapshot(11);ck(!$s['writable']&&$s['save_blocker']==='geographic_line_schema_not_ready','native schema required before write');
$prefix='shared-vehicle-line_';$fields=[['name'=>$prefix.'from_station','type'=>'posts','id'=>1],['name'=>$prefix.'to_station','type'=>'posts','id'=>2],['name'=>$prefix.'stops','type'=>'repeater','id'=>3]];
$schemas['shared-vehicle-lines']=MAD4B_Geographic_Line_Schema_Preflight_V1::plan('shared-vehicle-lines',$fields)['fields'];
$s=$c::snapshot(11);ck($s['writable'],'canonical draft with native schema writable');
$before=$meta[11];$result=$c::save(11,$points,$s['expected_hash']);ck(is_array($result)&&$result['saved']&&$result['write_performed']&&$result['expected_hash']!==$s['expected_hash']&&$meta[11]['route_points_v1']===[['kind'=>'station','ref_id'=>'1'],['kind'=>'property','ref_id'=>'4']],'native draft save and readback');
ck(array_diff_key($meta[11],['route_points_v1'=>true])===$before&&$status[11]==='draft','legacy fields and draft status unchanged');
ck($c::save(11,$points,$s['expected_hash'])->get_error_code()==='geographic_line_stale_editor','stale revision rejected');
$hash=$result['expected_hash'];$result=$c::save(11,$points,$hash);ck($result['saved']&&!$result['write_performed'],'identical save is no-op');
$bad=array_reverse($points);ck($c::save(11,$bad,$hash)->get_error_code()==='geographic_typed_legacy_endpoint_conflict','legacy mismatch denied');
ck($c::save(10,[['kind'=>'station','ref_id'=>1],['kind'=>'station','ref_id'=>2]],$c::snapshot(10)['expected_hash'])->get_error_code()==='geographic_line_draft_required','published line remains read-only');
$options['mad4b_geographic_line_save_11']='other';ck($c::save(11,$points,$hash)->get_error_code()==='geographic_line_save_in_progress','parallel composer save blocked');unset($options['mad4b_geographic_line_save_11']);
$permissions[11]=false;ck($c::save(11,$points,$hash)->get_error_code()==='geographic_line_editor_forbidden','save requires edit capability');

$meta[20]=['trans_mode'=>'200','trans_route_line_ids_v1'=>['10']];$permissions[21]=true;$meta[21]=['trans_mode'=>'200','trans_route_line_ids_v1'=>['999']];
$r=$c::snapshot(10);ck(array_column($r['linked_services'],'id')===[20],'reverse lookup verifies multi relation and rejects unmatched candidate');
ck(in_array('trans_route_line_ids_v1',array_column($last_query['meta_query'],'key'),true),'reverse lookup queries native multiple field');
