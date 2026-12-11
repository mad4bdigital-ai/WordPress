<?php
define('ABSPATH', __DIR__);
define('MAD4B_COMMERCE_RUNTIME_ENABLED', true);
class WP_Post {public function __construct(public string $post_type){}}
class WP_Term {}
function add_action(...$args){}
function add_filter($hook,$callback,...$args){$GLOBALS['filters'][$hook]=$callback;}
function is_admin(){return false;}
function wp_doing_ajax(){return false;}
function has_action($hook){return true;}
function service_visible_in_current_page($key){return $key==='tours';}
function do_action($hook,...$args){$GLOBALS['events'][]=[$hook,$args];}
set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
require $argv[1]??dirname(__DIR__).'/wp-content/plugins/mad4b-platform/modules/presentation/098-service-visibility-elementor.php';
$filter=$GLOBALS['filters']['jet-engine/query-builder/query/items'];
$items=[new WP_Term(),(object)['ID'=>1],['x'=>1],null,5,new WP_Post('tours-and-activities'),new WP_Post('properties'),(object)['ID'=>2,'post_type'=>'units'],new WP_Post('page')];
$expected=[$items[0],$items[1],$items[2],$items[3],$items[4],$items[5],$items[8]];
$out=$filter($items,(object)['query_type'=>'posts']);
if($out!==$expected)throw new RuntimeException('post policy mismatch');
if($GLOBALS['events'][0][1][4]!==[true,true,true,true,true,true,false,false,true])throw new RuntimeException('observer mismatch');
$terms=[$items[0],$items[1],$items[2],null,5];
if($filter($terms,(object)['query_type'=>'terms'])!==$terms||count($GLOBALS['events'])!==1)throw new RuntimeException('term policy mismatch');
echo "PASS mixed rows, terms, service filtering and observer parity\n";
