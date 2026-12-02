<?php
/** No WordPress installation or database is touched. */
error_reporting(E_ALL);
define('ABSPATH','/isolated/');
$env=$argv[1]??'';
if(!in_array($env,['staging','production'],true))throw new RuntimeException('environment');
function apply_filters($name,$value){return $value;}
function absint($x){return abs((int)$x);}
function get_post_thumbnail_id($id){return 0;}
function get_current_user_id(){return 0;}
function wp_get_environment_type(){return $GLOBALS['env'];}
function get_post_type($id){return $id===123?'attachment':'post';}
function wp_attachment_is_image($id){return $id===123;}
function get_attached_file($id,$unfiltered=false){return __FILE__;}
function wp_get_attachment_image_src($id,$size){return ['http://fixture.invalid/image.jpg',1,1];}
function is_wp_error($value){return $value instanceof WP_Error;}
class WP_Error {public function __construct(public $code,public $message,public $data=[]) {}}
class FixtureRequest {
  function __construct(private array $params){}
  function get_param($key){return $this->params[$key]??null;}
  function has_param($key){return array_key_exists($key,$this->params);}
}
$GLOBALS['env']=$env;
require __DIR__.'/../../wp-content/plugins/mad4b-content-creation-control/class-mad4b-editorial-featured-image-gate.php';
$cls='MAD4B_Editorial_Featured_Image_Gate';
$draft=['post_type'=>'post','post_status'=>'draft'];
if($cls::before_save($draft,[],[],false)!==$draft)throw new RuntimeException('draft changed');
echo "PASS $env draft unchanged\n";
$publish=['post_type'=>'post','post_status'=>'publish'];
$blocked=$cls::before_save($publish,[],[],false);
if(($blocked['post_status']??'')!=='draft')throw new RuntimeException('missing image not blocked');
echo "PASS $env missing image blocks publish\n";
$valid=$cls::before_save($publish,[],['meta_input'=>['_thumbnail_id'=>123]],false);
if(($valid['post_status']??'')!=='publish')throw new RuntimeException('valid image blocked');
echo "PASS $env valid image allows publish\n";
$page=['post_type'=>'page','post_status'=>'publish'];
if($cls::before_save($page,[],[],false)!==$page)throw new RuntimeException('page changed');
echo "PASS $env page exempt\n";
$req=new FixtureRequest(['status'=>'publish']);
$rest=$cls::before_rest_post((object)$publish,$req);
if(!is_wp_error($rest)||$rest->code!=='mad4b_editorial_featured_image_required')throw new RuntimeException('REST missing image not rejected');
echo "PASS $env REST missing image rejected\n";
