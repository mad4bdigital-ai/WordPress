<?php
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/trait-mad4b-scp-content-readiness-browser-events.php';
class QueueFixture {
    use MAD4B_SCP_Content_Readiness_Browser_Events_Trait;
    const BROWSER_QUEUE='queue';
}
class DBFixture {
    function prepare($sql,...$args){return $sql;}
    function get_var($sql){return 1;}
}
$wpdb=new DBFixture();
$options=[];$statuses=[10=>'publish',20=>'publish'];$counter=0;
function sanitize_key($s){return $s;}
function absint($v){return abs((int)$v);}
function get_current_blog_id(){return 1;}
function get_option($key,$default=[]){global $options;return $options[$key]??$default;}
function update_option($key,$value,$autoload=false){global $options;$options[$key]=$value;return true;}
function wp_generate_uuid4(){global $counter;return 'generation-'.(++$counter);}
function get_post_status($id){global $statuses;return $statuses[$id]??false;}
function check($condition,$message){if(!$condition)throw new RuntimeException($message);}
function key_for($reason,$id){return hash('sha256',$reason.'|'.$id);}
check(QueueFixture::queue_browser_recheck('template_changed',10),'queue template');
check(QueueFixture::queue_browser_recheck('template_status_changed',10),'queue status');
check(QueueFixture::queue_browser_recheck('template_changed',20),'queue other');
check(QueueFixture::queue_browser_recheck('native_index_repaired',0),'queue repair');
$repair=key_for('native_index_repaired',0);
$options['queue'][$repair]['dispatch_lease']=['expires_at'=>PHP_INT_MAX,'revision'=>7];
$before=$options['queue'][$repair];
$other=$options['queue'][key_for('template_changed',20)];
$statuses[10]='trash';
check(QueueFixture::queue_browser_recheck('template_status_changed',10,null,$generation),'retire template');
$q=$options['queue'];
check(!isset($q[key_for('template_changed',10)])&&!isset($q[key_for('template_status_changed',10)]),'both retired events removed');
check($q['sitewide']['object_id']===0&&$q['sitewide']['generation']===$generation,'fresh sitewide coverage');
check($q[$repair]===$before&&$q[key_for('template_changed',20)]===$other,'preserve unrelated jobs and lease');
$statuses[10]='publish';
check(QueueFixture::queue_browser_recheck('template_status_changed',10),'restore template');
check(isset($options['queue'][key_for('template_status_changed',10)]),'restored template scoped again');
$statuses[10]='draft';
check(QueueFixture::queue_browser_recheck('runtime_changed',0),'clean legacy stale event on next mutation');
check(!isset($options['queue'][key_for('template_status_changed',10)])&&$options['queue']['sitewide']['generation']!==$generation,'legacy stale event replaced');
check($options['queue'][$repair]===$before,'repair still intact');
echo "browser-template-retirement-queue-runtime: PASS\n";
