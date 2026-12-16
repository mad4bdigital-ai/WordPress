<?php
/** Exercise exact loaded renderer identity and existing public cache partitions. */
define('ABSPATH',__DIR__);
define('WP_PLUGIN_DIR',__DIR__.'/absent-fixture-plugins');
function add_action(...$args){}
function add_filter(...$args){}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function wp_json_encode($value){return json_encode($value);}
function home_url($path){return $GLOBALS['site'].$path;}
function get_post_modified_time($format,$gmt,$id){return $GLOBALS['modified'][$id]??1;}
function get_post_type($id){return 'tours-and-activities';}
function get_post_status($id){return 'publish';}
function check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$root=dirname(__DIR__,2).'/wp-content/';
$native=$root.'plugins/mad4b-platform/modules/presentation/';
$mode=$argv[1]??'native';
require $native.'mu-batch/mad4b-uael-server-defer-v1.php';
$renderer=new ReflectionMethod(MAD4B_UAEL_Server_Defer_V1::class,'gallery_renderer_fingerprint');
$cache=new ReflectionMethod(MAD4B_UAEL_Server_Defer_V1::class,'gallery_html_cache_key');
$site='https://example.test';$options=[];$modified=[];
$node=['id'=>'1e96a81','settings'=>['gallery_style'=>'masonry']];
check($renderer->invoke(null)===null,'missing addon and story are not cacheable');
check($cache->invoke(null,42,'en',0,$node)===null,'missing renderer cannot use cached HTML');
require ($mode==='legacy'?$root.'mu-plugins/':$native.'tour-sections/').'mad4b-uael-tour-gallery-addon.php';
check($renderer->invoke(null)===null,'partial renderer is not cacheable');
require ($mode==='legacy'?$root.'mu-plugins/':$native.'tour-sections/').'mad4b-tour-story-gallery.php';
$owners=[MAD4B_UAEL_Server_Defer_V1::class,MAD4B_UAEL_Tour_Gallery_Addon_V1::class,MAD4B_Tour_Story_Gallery_V1::class];
$digests=[];
foreach($owners as $owner)$digests[$owner]=hash_file('sha256',(new ReflectionClass($owner))->getFileName());
check($renderer->invoke(null)===hash('sha256',serialize($digests)),'actual loaded owner bytes define fingerprint '.$mode);
$key=$cache->invoke(null,42,'en',0,$node);
check(is_string($key)&&strlen($key)===32,'cache key available');
check($key===$cache->invoke(null,42,'en',0,$node),'unchanged dependencies retain key');
foreach([[43,'en',0,$node],[42,'de',0,$node],[42,'en',7,$node],[42,'en',0,['id'=>'1e96a81','settings'=>['gallery_style'=>'grid']]]] as $args)
 check($key!==$cache->invoke(null,...$args),'tour, locale, program or saved widget changes key');
foreach(['mad4b_story_gallery_media_revision_v1'=>2,'mad4b_watermark_visual_evidence_v1'=>['evidence_revision'=>2],'mad4b_uael_tour_gallery_mode'=>'active'] as $name=>$value){
 $options[$name]=$value;
 check($key!==$cache->invoke(null,42,'en',0,$node),'revision or mode changes key '.$name);
 unset($options[$name]);
}
foreach([42,15284] as $id){
 $modified[$id]=2;
 check($key!==$cache->invoke(null,42,'en',0,$node),'post modification changes key '.$id);
 unset($modified[$id]);
}
$site='https://other.test';
check($key!==$cache->invoke(null,42,'en',0,$node),'site changes key');
