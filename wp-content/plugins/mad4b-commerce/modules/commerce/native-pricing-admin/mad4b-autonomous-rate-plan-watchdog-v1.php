<?php
/**
 * Plugin Name: MAD4B Autonomous Rate Plan Watchdog v1
 * Description: Daily WP-Cron integrity fallback for event-driven MAD4B rate planning. Schedules reviews, never invents cost or publishes Rates.
 * Version: 1.0.0
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Autonomous_Rate_Plan_Watchdog_V1',false)){
final class MAD4B_Autonomous_Rate_Plan_Watchdog_V1 {
 const CONTRACT='mad4b.autonomous-rate-plan-watchdog.v1';
 const EVENT='mad4b_autonomous_rate_plan_watchdog_v1';
 const MIN_AGE=82800; // 23h since creation or last review
 public static function scheduled():void{
   if(!class_exists('MAD4B_Rate_Planner',false))return;
   if(!wp_next_scheduled(self::EVENT))
      wp_schedule_event(time()+10800,'daily',self::EVENT);
 }
 public static function inspect():array{
   $v=['contract'=>self::CONTRACT,'site'=>home_url(),'runs'=>[],
       'active'=>0,'overdue'=>0,'scope_count'=>0,
       'rate_created'=>false,'rate_published'=>false];
   if(!class_exists('MAD4B_Rate_Planner',false))
      return $v+['status'=>'planner_unavailable'];
   $ids=get_posts(['post_type'=>MAD4B_Rate_Planner::TYPE,
      'post_status'=>'private','posts_per_page'=>101,'fields'=>'ids',
      'suppress_filters'=>true,'no_found_rows'=>true,
      'meta_key'=>'_rate_plan_auto','meta_value'=>'1']);
   if(count($ids)>=101)return $v+['status'=>'active_run_query_limit'];
   $scopes=[];
   foreach($ids as $id){
     $id=(int)$id;$actor=(int)get_post_meta($id,'_rate_plan_actor',true);
     $scope=(string)get_post_meta($id,'_rate_plan_scope',true);
     $created=strtotime((string)get_post_field('post_date_gmt',$id).' UTC')?:0;
     $checked=strtotime((string)get_post_meta($id,'_rate_plan_rechecked_at',true))?:0;
     $latest=max($created,$checked);
     $next=wp_next_scheduled('mad4b_rate_plan_recheck',[$id])?:0;
     $allowed=$actor>0&&user_can($actor,'commerce_manage_pricing')&&
       !get_user_meta($actor,'mad4b_company_suspension_v1',true);
     $overdue=$latest>0&&time()-$latest>=self::MIN_AGE;
     $v['runs'][]=['id'=>$id,'scope'=>$scope,
       'authorized'=>$allowed,'stale'=>$overdue,
       'scheduled'=>(bool)$next,'last_check_at'=>$latest?$latest:null];
     $v['active']++;
     if($overdue)$v['overdue']++;
     $scopes[$scope]=true;
   }
   $v['scope_count']=count($scopes);
   $v['status']='review_only';
   return $v;
 }
 public static function run():array {
   $v=self::inspect();
   if(($v['status']??'')!=='review_only')return $v;
   $scheduled=[];$skipped=[];
   foreach($v['runs'] as $row){
     if(!$row['authorized']){$skipped[$row['id']]='pricing_principal_unavailable';continue;}
     if(!$row['stale'] || $row['scheduled'])continue;
     $id=(int)$row['id'];
     if(wp_schedule_single_event(time()+300,'mad4b_rate_plan_recheck',[$id]))
       $scheduled[]=$id;
     else $skipped[$id]='scheduling_failed';
   }
   $v['scheduled_review_ids']=$scheduled;$v['skipped']=$skipped;
   $v['status']='watchdog_review_scheduled';
   return $v;
 }
 public static function boot():void{
   add_action('init',[self::class,'scheduled'],100);
   add_action(self::EVENT,[self::class,'run'],10,0);
   if(defined('WP_CLI')&&WP_CLI)
     WP_CLI::add_command('mad4b rate-plan-watchdog',static function($args,$assoc){
        if(($args[0]??'inspect')!=='inspect')WP_CLI::error('Only inspect is supported');
        WP_CLI::line(wp_json_encode(self::inspect(),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
     });
 }
}
MAD4B_Autonomous_Rate_Plan_Watchdog_V1::boot();
}
