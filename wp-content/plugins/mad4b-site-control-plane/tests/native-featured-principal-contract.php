<?php
/** Hermetic native featured-media principal checks; no persistent writes. */
define('ABSPATH',__DIR__);
define('WP_CLI',true);
define('ARRAY_A','ARRAY_A');
function get_option($k,$v=null){return $v;}
function get_current_user_id(){return 7;}
function get_userdata($id){return $id===7?(object)['ID'=>7]:null;}
function absint($v){return abs((int)$v);}
function user_can($u,$cap,$id=null){return $cap==='read'||($cap==='manage_options'&&$GLOBALS['admin'])||($cap==='edit_post'&&$id===11&&$GLOBALS['edit'])||($cap==='read_post'&&$id===12&&$GLOBALS['image_read']);}
function get_post($id){return $id===11?(object)['post_type'=>$GLOBALS['type']]:null;}
function get_post_type($id){return $id===12?'attachment':($id===11?$GLOBALS['type']:false);}
function wp_attachment_is_image($id){return $id===12&&$GLOBALS['image'];}
function get_post_thumbnail_id($id){return $GLOBALS['thumbnail'];}
function esc_sql($v){return $v;}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error{public $code;public $message;function __construct($code,$message=''){$this->code=$code;$this->message=$message;}}
class WP_CLI{static function get_config($n){return $GLOBALS['cli'];}}
class MAD4B_SCP_Site_Profile{
 static function origin_enrolled(){return true;}
 static function site_uuid(){return 'fixture-site';}
}
class MAD4B_SCP_Policy{static function can_mutate(){return $GLOBALS['gate'];}}
class MAD4B_SCP_Schema{static function tables(){return ['mutations'=>'fixture_mutations'];}}
class FakeDB{function get_results($q,$mode){return $GLOBALS['journal']?[['Field'=>'principal_type'],['Field'=>'agent_id','Null'=>'YES'],['Field'=>'wp_user_id']]:[];}}
$GLOBALS['wpdb']=new FakeDB;
$GLOBALS['admin']=true;$GLOBALS['edit']=true;$GLOBALS['image_read']=true;$GLOBALS['image']=true;$GLOBALS['type']='post';$GLOBALS['thumbnail']=4;$GLOBALS['cli']='7';$GLOBALS['gate']=true;$GLOBALS['journal']=true;
require dirname(__DIR__).'/includes/class-mad4b-scp-delegation-mode.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-mutation-principal.php';
function ck($v,$label){if(!$v)throw new RuntimeException($label);echo "PASS $label
";}
$c=MAD4B_SCP_Mutation_Principal::class;$d=MAD4B_SCP_Delegation_Mode::class;$a='media/set-featured';
$i=['post_id'=>11,'attachment_id'=>12,'expected_thumbnail_id'=>4];
ck(in_array($a,$d::native_write_abilities(),true)&&in_array($a,$c::allowed_native_abilities(),true),'both original declarations agree');
$r=$c::resolve([],$a,$i);
ck(is_array($r)&&$r['principal_type']==='wordpress_user'&&$r['agent_id']===null&&$r['wp_user_id']===7,'verified native principal uses typed journal');
foreach(['admin'=>false,'edit'=>false,'image_read'=>false,'image'=>false,'type'=>'attachment','thumbnail'=>5,'gate'=>false,'journal'=>false] as $k=>$bad){
 $old=$GLOBALS[$k];$GLOBALS[$k]=$bad;
 ck(is_wp_error($c::resolve([],$a,$i)),'reject '.$k);
 $GLOBALS[$k]=$old;
}
$no=$i;unset($no['expected_thumbnail_id']);
ck(is_wp_error($c::resolve([],$a,$no)),'reject missing CAS');
$record=['principal_type'=>'wordpress_user','ability_name'=>$a,'wp_user_id'=>7,'subject_fingerprint'=>$c::fingerprint('fixture-site',7)];
ck(is_array($c::owner_for_undo([],$record,null,['post_id'=>11])),'original owner can resolve undo');
ck(is_wp_error($c::owner_for_undo([],array_replace($record,['wp_user_id'=>8]),null,['post_id'=>11])),'foreign undo rejected');
$GLOBALS['edit']=false;
ck(is_wp_error($c::owner_for_undo([],$record,null,['post_id'=>11])),'undo retains object capability');
