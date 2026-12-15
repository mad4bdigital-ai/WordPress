<?php
/** Hermetic contract for targeted invalidation and non-target projection. */
define('ABSPATH', '/tmp/');
$GLOBALS['deleted_cache'] = [];
$GLOBALS['deleted_meta'] = [];
$GLOBALS['purges'] = [];
function add_action($hook,$callback,$priority=10){}
function add_filter($hook,$callback,$priority=10,$accepted=1){}
function get_post_type(){return true;}
function get_post_status(){return true;}
function taxonomy_exists(){return true;}
function post_type_exists(){return true;}
function is_admin(){return false;}
function apply_filters($name,$value,...$args){
 if($name==='wpml_active_languages')return ['en'=>[], 'es'=>[]];
 return $value;
}
function get_option($key,$default=[]){
 if($key==='mad4b_tour_menu_elementor_documents')return $GLOBALS['menu_index']??[14,14,0,23];
 return $default;
}
function update_option($key,$value,$autoload=false){if($key!=='mad4b_tour_menu_elementor_documents')throw new RuntimeException('unrelated_option');$GLOBALS['menu_index']=$value;$GLOBALS['menu_writes']=($GLOBALS['menu_writes']??0)+1;return true;}
function wp_cache_delete($key,$group){$GLOBALS['deleted_cache'][]=[$key,$group];}
function delete_post_meta($id,$key){$GLOBALS['deleted_meta'][]=[$id,$key];}
function do_action($hook,...$args){$GLOBALS['purges'][]=[$hook,...$args];}
function absint($value){return abs((int)$value);}
function get_current_blog_id(){return 1;}
class MAD4B_SCP_Site_Profile {public static function status(){return ['site_uuid'=>'test-tenant'];}}
require dirname(__DIR__).'/modules/compat/341-mad4b-tour-query-mega-tree.php';
$c='MAD4B_Tour_Query_Mega_Tree';
$nodes=[['widgetType'=>'heading','settings'=>['title'=>'Unrelated'],'elements'=>[]]];
if($c::project($nodes,12)!==$nodes)throw new RuntimeException('unrelated_document_modified');
$c::flush_on_term();
if(count($GLOBALS['deleted_cache'])!==2)throw new RuntimeException('language_cache_not_scoped');
foreach($GLOBALS['deleted_cache'] as $row)if($row[1]!=='mad4b_public_tour_mega_tree')throw new RuntimeException('global_cache_flush');
if($GLOBALS['deleted_meta']!==[[14,'_elementor_element_cache'],[14,'_elementor_element_cache'],[23,'_elementor_element_cache']])throw new RuntimeException('document_cache_scope_drift');
if($GLOBALS['purges']!==[['mad4b/public_html/safe_purge_all','341_mad4b_tour_query_mega_tree']])throw new RuntimeException('purge_hook_drift');
echo "TOUR_MEGA_TREE_CACHE_PROJECTION:PASS\n";

$target=[['widgetType'=>'mega-menu','settings'=>['_css_classes'=>'product-native-navigation','menu_items'=>[['product_navigation_key'=>'tours']]],'elements'=>[['elements'=>[]]]]];
$c::project($target,42);$c::project($target,42);
if(($GLOBALS['menu_index']??[])!==[14,14,23,42]||($GLOBALS['menu_writes']??0)!==1)throw new RuntimeException('target_registration_or_deduplication');
echo "TOUR_MEGA_TREE_TARGET_INDEX:PASS\n";
