<?php
/** Native service scope integration on isolated synthetic posts only. */
if(PHP_SAPI!=='cli'||getenv('MAD4B_ISOLATED_NATIVE_FIXTURE')!=='1')exit(2);
require getcwd().'/wp-load.php';
if(!defined('WP_HOME')||WP_HOME!=='https://fixture.example.test'||wp_get_environment_type()!=='local')exit(2);
if(!defined('MAD4B_COMMERCE_RUNTIME_ENABLED'))define('MAD4B_COMMERCE_RUNTIME_ENABLED',true);
require_once ABSPATH.'observer/098-service-visibility-elementor.php';
$seed=json_decode(file_get_contents(ABSPATH.'service-ids.json'),true);
if(service_channel_mode('transportations')!=='tour_only'||service_channel_mode('properties')!=='standalone_and_tour')throw new RuntimeException('fixture policy state');
$a=MAD4B_SCP_Native_Presentation_Adapters::class;$a::observe_queries();
foreach(['allowed','empty','outside','drift'] as $mode){
 $q=new WP_Query();
 $fault=static function($items,$query)use($q,$mode,$seed){
  if($query===$q&&$mode==='outside')$items[]=get_post($seed['posts']['transportations']);
  return $items;
 };
 $drift=static function($query)use($q,$mode){
  if($query===$q&&$mode==='drift')$query->set('post_type',['transportations']);
 };
 add_filter('the_posts',$fault,1600,2);add_action('pre_get_posts',$drift,102);
 $items=$q->query(['post_type'=>$mode==='empty'?['transportations']:['properties','transportations'],
  'post_status'=>'publish','post__in'=>array_values($seed['posts']),'posts_per_page'=>5,'ignore_sticky_posts'=>true]);
 remove_filter('the_posts',$fault,1600);remove_action('pre_get_posts',$drift,102);
 $r=$a::native_wp_scope_observation($q);
 $expected=match($mode){'allowed','empty'=>'OWNER_SCOPE_MATCH','outside'=>'OWNER_SCOPE_MISMATCH',default=>'UNRESOLVED'};
 if(($r['state']??null)!==$expected)throw new RuntimeException('native service scope '.$mode.' '.json_encode($r));
 if($mode==='allowed'&&(count($items)!==1||$items[0]->post_type!=='properties'))throw new RuntimeException('service allowed membership');
 if($mode==='empty'&&count($items)!==0)throw new RuntimeException('service empty scope widened');
 if($mode==='outside'&&$r['outside_count']!==1)throw new RuntimeException('service outside count');
 echo wp_json_encode(['mode'=>'wp-posts-'.$mode,'scope'=>$r]).PHP_EOL;
}
