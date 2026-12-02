<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-content-readiness-alerts.php';
class WP_Post {
 public function __construct(public int $ID,public string $post_type,public string $post_status='publish'){}
}
class FixtureDB {
 public function prepare($sql,...$args){return $sql;}
 public function get_var($sql){return 1;}
}
$GLOBALS['wpdb']=new FixtureDB;
$GLOBALS['fixture_posts']=[1=>new WP_Post(1,'page'),2=>new WP_Post(2,'elementor_library'),3=>new WP_Post(3,'elementor_library'),4=>new WP_Post(4,'page','draft'),5=>new WP_Post(5,'private_type'),6=>new WP_Post(6,'page')];
$GLOBALS['fixture_options']=['elementor_active_kit'=>3];
function get_post($id){return $GLOBALS['fixture_posts'][$id]??null;}
function wp_is_post_revision($id){return $id===6;}
function wp_is_post_autosave($id){return false;}
function is_post_type_viewable($type){return $type==='page';}
function sanitize_key($v){return $v;}
function absint($v){return abs((int)$v);}
function get_current_blog_id(){return 1;}
function get_option($key,$default=[]){return $GLOBALS['fixture_options'][$key]??$default;}
function update_option($key,$value,$autoload=false){$GLOBALS['fixture_options'][$key]=$value;return true;}
function wp_generate_uuid4(){static $i=0;return 'generation-'.++$i;}
function check($ok,$name){if(!$ok)throw new RuntimeException($name);}
$c='MAD4B_SCP_Content_Readiness_Alerts';
$q=$c::BROWSER_QUEUE;
$entry=static fn($reason,$id)=>get_option($q)[hash('sha256',$reason.'|'.$id)]??null;
$c::browser_template_meta_changed(1,1,'_elementor_data','ignored');
check($entry('public_content_changed',1)!==null,'public ordinary document updated without save_post');
$first=$entry('public_content_changed',1)['generation'];
$c::browser_template_meta_changed(1,1,'_elementor_page_settings','ignored');
check($entry('public_content_changed',1)['generation']!==$first,'new generation on page settings');
$c::browser_template_meta_changed(1,2,'_elementor_conditions',[]);
check($entry('template_changed',2)!==null,'template scoped invalidation');
$c::browser_template_meta_changed(1,3,'_elementor_page_settings',[]);
check($entry('runtime_changed',0)!==null&&$entry('template_changed',3)===null,'active kit sitewide invalidation');
$old=$entry('runtime_changed',0)['generation'];
$c::browser_option_changed('elementor_active_kit');
check($entry('runtime_changed',0)['generation']!==$old,'kit switch invalidates prior generation');
$old=$entry('runtime_changed',0)['generation'];
$c::browser_post_changed(3,get_post(3),true);
check($entry('runtime_changed',0)['generation']!==$old,'kit native save');
$old=$entry('runtime_changed',0)['generation'];
$c::browser_post_status_changed('draft','publish',get_post(3));
check($entry('runtime_changed',0)['generation']!==$old,'kit status transition');
$before=get_option($q);
foreach([4,5,6,7] as $id)$c::browser_template_meta_changed(1,$id,'_elementor_data','ignored');
$c::browser_template_meta_changed(1,1,'_edit_lock','ignored');
$c::browser_option_changed('unrelated_option');
check(get_option($q)===$before,'drafts, revisions, private and unrelated changes do not enqueue');
echo "PRESENTATION_RECHECK_NATIVE_EVENTS: PASS native page metadata, template metadata, active kit and generation invalidation\n";
