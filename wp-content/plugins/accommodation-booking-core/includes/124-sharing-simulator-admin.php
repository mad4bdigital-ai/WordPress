<?php
/** Read-only admin simulator. No inventory, consent, order or settings writes. */
if(!defined('ABSPATH'))return;
require_once __DIR__.'/125-sharing-workspace-admin.php';
require_once __DIR__.'/147-native-abilities.php';
function abk_sharing_simulator_panel(array $source):void {
 $source['labels']=['traveler'=>__('Traveler','accommodation-booking-core'),'unoccupied'=>__('Unoccupied','accommodation-booking-core'),'scenario'=>__('places in this scenario','accommodation-booking-core')];
 echo '<section class="abk-sim-panel" data-abk-simulator="'.esc_attr(wp_json_encode($source)).'">';
 echo '<h2>'.esc_html__('Occupancy simulator','accommodation-booking-core').'</h2>';
 echo '<p class="description">'.esc_html__('Hypothetical independent adult travelers in one shared unit. Not a stock check or confirmed booking.','accommodation-booking-core').'</p>';
 echo '<fieldset><legend>'.esc_html__('Travelers in the unit','accommodation-booking-core').'</legend><div class="abk-sim-segments">';
 for($i=1;$i<=$source['capacity'];$i++)
  echo '<label><input type="radio" name="abk_sim_travelers" value="'.$i.'"'.($i===1?' checked':'').'><span>'.$i.'</span></label>';
 echo '</div></fieldset><div class="abk-sim-places" data-abk-places aria-hidden="true"></div>';
 echo '<dl class="abk-sim-metrics">';
 foreach(['units'=>'Physical units required','perPlace'=>'Price per traveler','vacant'=>'Unoccupied places','potential'=>'Potential sales of unoccupied places'] as $key=>$label)
  echo '<div><dt>'.esc_html__($label,'accommodation-booking-core').'</dt><dd data-abk-value="'.$key.'">—</dd></div>';
 echo '</dl><div class="abk-sim-total" aria-live="polite" aria-atomic="true"><span>'.esc_html__('Group selling reference','accommodation-booking-core').'</span><strong data-abk-value="total">—</strong><span data-abk-summary class="description"></span></div>';
 echo '<p class="description">'.esc_html__('No supplier cost, profit, payment, actual matching or single supplement is calculated.','accommodation-booking-core').'</p>';
 echo '<noscript><p>'.esc_html__('JavaScript is required for interactive occupancy selection.','accommodation-booking-core').'</p></noscript></section>';
}
function abk_sharing_simulator_page():void {
 if(!current_user_can('manage_options'))wp_die(esc_html__('Access denied.','accommodation-booking-core'),'',403);
 $map=abk_entity_map();
 echo '<div class="wrap abk-sim"><h1>'.esc_html__('Accommodation Sharing Simulator','accommodation-booking-core').'</h1>';
 echo '<p>'.esc_html__('Select a published shared-place Rate and stay dates to calculate a live scenario from its native price. The simulator is read-only. Explicit reassignment actions are separate.','accommodation-booking-core').'</p>';
 if(is_wp_error($map)){echo '<p role="alert">'.esc_html($map->get_error_code()).'</p></div>';return;}
 $q=isset($_GET['abk_search'])&&is_string($_GET['abk_search'])?substr(sanitize_text_field(wp_unslash($_GET['abk_search'])),0,120):'';
 $id=isset($_GET['abk_rate'])&&is_string($_GET['abk_rate'])?absint($_GET['abk_rate']):0;
 $start=isset($_GET['abk_start'])&&is_string($_GET['abk_start'])?sanitize_text_field(wp_unslash($_GET['abk_start'])):'';
 $end=isset($_GET['abk_end'])&&is_string($_GET['abk_end'])?sanitize_text_field(wp_unslash($_GET['abk_end'])):'';
 $page=isset($_GET['abk_page'])&&is_string($_GET['abk_page'])?max(1,min(10000,absint($_GET['abk_page']))):1;
 $args=['page'=>'abk-sharing-simulator','abk_search'=>$q,'abk_start'=>$start,'abk_end'=>$end];
 $url=static fn($extra)=>add_query_arg(array_merge($args,$extra),admin_url('tools.php'));
 echo '<form method="get" class="abk-sim-source"><input type="hidden" name="page" value="abk-sharing-simulator">';
 foreach(['abk_start'=>$start,'abk_end'=>$end] as $k=>$v)echo '<input type="hidden" name="'.$k.'" value="'.esc_attr($v).'">';
 echo '<label for="abk-search">'.esc_html__('Search shared Rates','accommodation-booking-core').'</label><div class="abk-sim-search"><input type="search" id="abk-search" name="abk_search" value="'.esc_attr($q).'"><button class="button">'.esc_html__('Search','accommodation-booking-core').'</button></div></form>';
 $results=new WP_Query(['post_type'=>$map['rate_post_type'],'post_status'=>'publish','has_password'=>false,'s'=>$q,
  'meta_query'=>[['key'=>'_abk_shared_rate_offer_v1','compare'=>'EXISTS']],'posts_per_page'=>20,'paged'=>$page,
  'orderby'=>['title'=>'ASC','ID'=>'ASC'],'ignore_sticky_posts'=>true,'update_post_term_cache'=>false]);
 echo '<div class="abk-sim-source"><h2>'.esc_html__('Shared Rates','accommodation-booking-core').'</h2><ul class="abk-sim-results">';
 $shown=0;
 foreach($results->posts as $post){
  if(!current_user_can('edit_post',$post->ID))continue;
  $shown++;echo '<li><a href="'.esc_url($url(['abk_rate'=>$post->ID,'abk_page'=>$page])).'">'.esc_html(get_the_title($post)).' <span class="description">#'.(int)$post->ID.'</span></a></li>';
 }
 echo '</ul>';
 if(!$shown)echo '<p>'.esc_html__('No accessible shared Rates on this page. Search or enter a Rate ID below.','accommodation-booking-core').'</p>';
 if($page>1)echo '<a class="button" href="'.esc_url($url(['abk_page'=>$page-1])).'">'.esc_html__('Previous','accommodation-booking-core').'</a> ';
 if($page<$results->max_num_pages)echo '<a class="button" href="'.esc_url($url(['abk_page'=>$page+1])).'">'.esc_html__('Next','accommodation-booking-core').'</a>';
 echo '</div><form class="abk-sim-source" data-abk-rate-form method="get"><input type="hidden" name="page" value="abk-sharing-simulator"><input type="hidden" name="abk_search" value="'.esc_attr($q).'">';
 echo '<div class="abk-sim-fields"><label>'.esc_html__('Rate ID','accommodation-booking-core').'<input name="abk_rate" type="number" min="1" required value="'.esc_attr($id?:'').'"></label>';
 foreach(['abk_start'=>[$start,'Check-in / sailing date'],'abk_end'=>[$end,'Check-out / return date']] as $key=>$v)
  echo '<label>'.esc_html__($v[1],'accommodation-booking-core').'<input type="date" name="'.$key.'" required value="'.esc_attr($v[0]).'"></label>';
 echo '<button class="button button-primary">'.esc_html__('Load / refresh rate','accommodation-booking-core').'</button></div></form>';
 if($id&&$start!==''&&$end!==''){
  $source=abk_sharing_simulator_source($id,$start,$end);
  if(is_wp_error($source))echo '<div class="notice notice-error inline" role="alert"><p>'.esc_html__('Rate preview unavailable:','accommodation-booking-core').' '.esc_html($source->get_error_code()).'</p></div>';
  else{
   echo '<div class="abk-sim-source"><h2>'.esc_html(get_the_title($id)).'</h2><p>'.esc_html(get_the_title($source['property_id'])).' · '.esc_html(get_the_title($source['unit_id'])).' · '.esc_html((string)$source['nights']).' '.esc_html__('nights','accommodation-booking-core').' · '.esc_html($source['basis']).' · '.esc_html($start).' — '.esc_html($end).'</p><p class="description">'.esc_html__('Snapshot at page load. Refresh to revalidate the native rate and policy.','accommodation-booking-core').' '.esc_html($source['policy_source']).' / '.esc_html($source['unmatched_policy']).'</p></div>';
   abk_sharing_simulator_panel($source);
   abk_sharing_workspace_panel($source,$start,$end,$url);
  }
 }
 echo '</div>';
}
add_action('admin_post_abk_apply_reassignment','abk_reassignment_admin_post');
add_action('admin_menu',static function(){
 $hook=add_management_page(__('Accommodation Sharing Simulator','accommodation-booking-core'),__('Accommodation Sharing Simulator','accommodation-booking-core'),'manage_options','abk-sharing-simulator','abk_sharing_simulator_page');
 if(!$hook)return;
 add_action('admin_enqueue_scripts',static function($current)use($hook){
  if($current!==$hook)return;
  $base=plugin_dir_url(dirname(__DIR__).'/accommodation-booking-core.php');
  wp_enqueue_style('abk-sharing-simulator',$base.'assets/sharing-simulator.css',[],ABK_CORE_VERSION);
  wp_enqueue_script('abk-sharing-simulator',$base.'assets/js/sharing-simulator.js',[],ABK_CORE_VERSION,true);
 });
});
