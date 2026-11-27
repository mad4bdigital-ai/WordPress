<?php
define('ABSPATH',__DIR__);
class WP_Error {function __construct(public string $code, ...$args){} function get_error_code(){return $this->code;}}
class WP_Term {function __construct(public int $term_id,public string $name){}}
class WP_Query {public array $posts;public int $max_num_pages=2;function __construct($args){$GLOBALS['last_query']=$args;$this->posts=$args['post_type']==='transportations'?[20,21]:($args['post_type']==='properties'?[4,6]:[1,2]);}}
function add_action(...$args){} function is_wp_error($v){return $v instanceof WP_Error;}
function current_user_can($cap,$id){return ($GLOBALS['permissions'][$id]??true);}
function get_post_type($id){return $GLOBALS['types'][$id]??false;}
function get_post_status($id){return $GLOBALS['status'][$id]??'publish';}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function get_term($id,$type){return $type==='destinations'&&in_array($id,[100,101],true)?new WP_Term($id,'Destination '.$id):null;}
function get_terms($a){return [get_term(100,'destinations'),get_term(101,'destinations')];}
function get_term_meta($id,$key,$single){return '30,31';}
function get_ancestors($id,$type,$resource){return $id===101?[100]:[];}
function wp_get_object_terms($id,$type,$args){return $id===4?[101]:($id===6?[]:[100]);}
function get_the_title($id){return 'Item '.$id;}
function apply_filters($tag,$id,...$args){return $id;}
function ck($ok,$name){if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
require dirname(__DIR__,3).'/wp-content/mu-plugins/mad4b-geographic-route-registry-v1.php';
require dirname(__DIR__,3).'/wp-content/mu-plugins/mad4b-geographic-line-editor-v1.php';
$c=MAD4B_Geographic_Line_Editor_V1::class;
$types=[1=>'stations',2=>'stations',4=>'properties',6=>'properties',10=>'train_line',11=>'shared-vehicle-lines',20=>'transportations',21=>'transportations'];$status=[21=>'draft'];$permissions=[21=>false];
$meta=[1=>['station_map_location'=>'30,31'],2=>['station_map_location'=>'31,32'],4=>['property_map'=>'29,32'],10=>['train_line_from_station'=>'1','train_line_to_station'=>'2'],11=>['shared-vehicle-line_from_station'=>'1','shared-vehicle-line_to_station'=>'4']];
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
