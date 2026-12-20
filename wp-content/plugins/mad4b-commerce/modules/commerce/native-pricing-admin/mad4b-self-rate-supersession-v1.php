<?php
/**
 * Plugin Name: MAD4B Self-Generated Rate Supersession v1
 * Description: Retire source Legacy Tour Rates only after generated replacements cover the same commercial scope and pass native proofs.
 * Version: 1.1.0
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Self_Rate_Supersession_V1',false)){
final class MAD4B_Self_Rate_Supersession_V1 {
 const CONTRACT='mad4b.rate-supersession.v1';
 const LEDGER='_mad4b_rate_supersession_receipt_v1';
 const EVENT='mad4b_rate_supersession_review_v1';
 private static function source():bool{
   return (bool)apply_filters('mad4b_self_rate_supersession_allowed', class_exists('MAD4B_Company_Runtime_Capability_Contract_V1',false) && MAD4B_Company_Runtime_Capability_Contract_V1::runtime_mode()==='commerce');
 }
 private static function isGenerated(int $rate):bool{
   return get_post_type($rate)==='tour-rates' &&
    get_post_status($rate)==='publish' &&
    (string)get_post_meta($rate,'_shared_generated_rate_key',true)!=='' &&
    (string)get_post_meta($rate,'_shared_generation_schema',true)==='shared-rate-generation.v1' &&
    (string)get_post_meta($rate,'_shared_generation_source',true)==='parameterized_proposal';
 }
 private static function isLegacy(int $rate):bool{
   return get_post_type($rate)==='tour-rates' &&
    get_post_status($rate)==='publish' &&
    get_post_meta($rate,'_shared_generated_rate_key',true)==='';
 }
 private static function scope(int $id):array{
   return [
      'tour'=>(int)get_post_meta($id,'related_tour_id',true),
      'tier'=>(int)get_post_meta($id,'related_package_term_id',true),
      'program'=>(int)get_post_meta($id,'related_program_term_id',true),
      'currency'=>(string)get_post_meta($id,'base_currency',true),
      'unit'=>(string)get_post_meta($id,'unit_type',true),
      'from'=>(int)get_post_meta($id,'tour_rate_start_date',true),
      'to'=>(int)get_post_meta($id,'tour_rate_end_date',true)
   ];
 }
 private static function currentOrders(int $legacy):array{
   // Conservative WooCommerce/HPOS read: an open order for this exact tour
   // can still rely on the former Rate ID in order items or custom metadata.
   // Do not archive that Rate while fulfillment is unresolved.
   if(!function_exists('wc_get_orders'))return ['safe'=>false,'reason'=>'woocommerce_order_lookup_unavailable'];
   static $cached=null;
   if($cached===null){
      try {$cached=wc_get_orders([
        'status'=>['pending','on-hold','processing','checkout-draft'],
        'limit'=>201,'return'=>'objects'
      ]);}catch(Throwable $e){$cached=false;}
   }
   if(!is_array($cached))return ['safe'=>false,'reason'=>'open_order_lookup_failed'];
   if(count($cached)>=201)return ['safe'=>false,'reason'=>'open_order_scan_limit'];
   $tour=(int)get_post_meta($legacy,'related_tour_id',true);
   $matches=0;
   foreach($cached as $order){
     if(!is_object($order)||!method_exists($order,'get_items'))
       return ['safe'=>false,'reason'=>'open_order_object_invalid'];
     foreach(['rate_id','_rate_id','tour_rate_id','_tour_rate_id','mad4b_rate_id','_mad4b_rate_id'] as $key)
       if((int)$order->get_meta($key,true)===$legacy)$matches++;
     foreach((array)$order->get_items('line_item') as $item){
       if(!is_object($item)||!method_exists($item,'get_product_id'))
         return ['safe'=>false,'reason'=>'open_order_item_unreadable'];
       if((int)$item->get_product_id()===$tour)$matches++;
       foreach(['rate_id','_rate_id','tour_rate_id','_tour_rate_id','mad4b_rate_id','_mad4b_rate_id'] as $key)
         if((int)$item->get_meta($key,true)===$legacy)$matches++;
     }
   }
   return ['safe'=>$matches===0,
     'reason'=>$matches?'open_tour_order_or_rate_reference':'no_open_order_references',
     'count'=>$matches];
 }
 private static function verifiedSuccessor(int $id,array $legacyScope):array{
   $out=['id'=>$id,'status'=>'rejected'];
   if(!self::isGenerated($id))return $out+['reason'=>'not_published_generated_rate'];
   $scope=self::scope($id);
   foreach(['tour','tier','program','currency','unit'] as $field)
     if((string)$scope[$field]!== (string)$legacyScope[$field])
       return $out+['reason'=>'scope_'.$field.'_mismatch'];
   if($scope['from']<1||$scope['to']<$scope['from'])
     return $out+['reason'=>'invalid_period'];
   $stop=strtolower(trim((string)get_post_meta($id,'stop_sale',true)));
   if(!in_array($stop,['','0','false','no'],true)||
      (string)get_post_meta($id,'avilabile_status',true)!=='1')
      return $out+['reason'=>'stop_sale_or_availability_unreleased'];
   foreach(['single','double','triple'] as $occ) {
      $p=get_post_meta($id,$occ.'_price',true);
      if(!is_numeric($p)||(float)$p<=0)return $out+['reason'=>'occupancy_price_incomplete'];
   }
   if(get_post_meta($id,'_shared_generation_supplier_proposal',true))
      return $out+['reason'=>'unapproved_supplier_proposal'];
   if((string)get_post_meta($id,'_mad4b_rate_plan_price_state',true)==='reference_retail_profit_unverified')
      return $out+['reason'=>'retail_seed_unverified_not_successor'];
   // A native fingerprint proves a generator invocation, NOT approved pricing.
   // Retirement requires a new, independent, certified cost+profit plan receipt.
   $snapshot=get_post_meta($id,'_mad4b_rate_plan_snapshot',true);
   if(!is_array($snapshot) ||
      ($snapshot['source']['kind']??'')!=='approved_self_composition' ||
      empty($snapshot['source']['cost_receipts_verified']) ||
      empty($snapshot['source']['profit_policy_verified']))
      return $out+['reason'=>'approved_self_composition_receipt_missing'];
   if(!class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false))
      return $out+['reason'=>'stage_guard_unavailable'];
   $review=MAD4B_Package_Stage_Rate_Guard_V1::review($scope['tour'],$scope['tier'],
      gmdate('Y-m-d',$scope['from']),gmdate('Y-m-d',$scope['to']));
   if(empty($review['applies'])||empty($review['ready']))
      return $out+['reason'=>'package_component_cost_stages_unverified'];
   if(!hash_equals((string)($review['source_digest']??''),
                   (string)($snapshot['source']['source_digest']??'')))
      return $out+['reason'=>'package_cost_composition_source_changed'];
   if(class_exists('MAD4B_Package_Rate_Component_Contract_V1',false)){
      $geo=MAD4B_Package_Rate_Component_Contract_V1::ratePropertyScope($id);
      if(($geo['status']??'')==='destination_mismatch')
        return $out+['reason'=>'wrong_property_destination'];
   }
   if(!class_exists('Shared_Product_Rate_Generation',false))
      return $out+['reason'=>'generator_missing'];
   $ready=Shared_Product_Rate_Generation::readiness($id);
   if(is_wp_error($ready)||!empty($ready['blocking_conditions']))
      return $out+['reason'=>'native_rate_readiness_blocked'];
   // A generated draft is not retirement proof. The replacement must already
   // be published, available, unstopped, priced, cost-backed and scoped.
   return ['id'=>$id,'status'=>'eligible','from'=>$scope['from'],'to'=>$scope['to'],
      'proof_digest'=>$review['source_digest']];
 }
 public static function assess(int $legacy):array{
   $out=['contract'=>self::CONTRACT,'legacy'=>$legacy,'action'=>'hold'];
   if(!self::source())return $out+['reason'=>'not_source_site'];
   if(!self::isLegacy($legacy))return $out+['reason'=>'not_published_legacy_rate'];
   $old=self::scope($legacy);
   if(!$old['tour']||!$old['tier']||$old['from']<1||$old['to']<$old['from'])
      return $out+['reason'=>'legacy_scope_incomplete'];
   $new=get_posts(['post_type'=>'tour-rates','post_status'=>'publish','fields'=>'ids',
      'posts_per_page'=>200,'suppress_filters'=>true,'no_found_rows'=>true,
      'meta_key'=>'related_tour_id','meta_value'=>(string)$old['tour']]);
   if(count($new)>=200)return $out+['reason'=>'successor_query_limit'];
   $valid=[];$denied=[];
   foreach($new as $id){
      $id=(int)$id;
      if($id===$legacy||!self::isGenerated($id))continue;
      $proof=self::verifiedSuccessor($id,$old);
      if($proof['status']==='eligible')$valid[]=$proof;
      else $denied[$proof['reason']??'unknown']=($denied[$proof['reason']??'unknown']??0)+1;
   }
   if(!$valid)return $out+['reason'=>'no_verified_published_generated_successor','rejection_reasons'=>$denied];
   usort($valid,static fn($a,$b)=>($a['from']<=>$b['from'])?:($a['to']<=>$b['to']));
   $cursor=$old['from'];$coverage=[];$day=86400;
   foreach($valid as $v) {
      if($v['to']<$cursor)continue;
      if($v['from']>$cursor)return $out+['reason'=>'successor_date_gap','gap_from'=>gmdate('Y-m-d',$cursor)];
      $coverage[]=$v;
      $cursor=max($cursor,$v['to']+$day);
      if($cursor>$old['to'])break;
   }
   if($cursor<=$old['to'])return $out+['reason'=>'incomplete_coverage','covered_until'=>gmdate('Y-m-d',$cursor-$day)];
   $order=self::currentOrders($legacy);
   if(!$order['safe'])return $out+['reason'=>$order['reason']];
   return [
      'contract'=>self::CONTRACT,'legacy'=>$legacy,'action'=>'trash_when_applied',
      'scope'=>$old,'successors'=>array_map(static fn($s)=>$s['id'],$coverage),
      'source_digests'=>array_values(array_unique(array_column($coverage,'proof_digest'))),
      'verified_at'=>gmdate('c'),'open_order_references'=>$order['count']
   ];
 }
 public static function inspect(int $tour=0):array{
   $args=['post_type'=>'tour-rates','post_status'=>'publish','posts_per_page'=>1000,
      'fields'=>'ids','suppress_filters'=>true,'no_found_rows'=>true];
   if($tour)$args['meta_query']=[['key'=>'related_tour_id','value'=>(string)$tour]];
   $ids=get_posts($args);$legacy=[];
   foreach($ids as $id)if(self::isLegacy((int)$id))$legacy[]=self::assess((int)$id);
   $states=[];foreach($legacy as $row)$states[$row['reason']??$row['action']]=($states[$row['reason']??$row['action']]??0)+1;
   return ['contract'=>self::CONTRACT,'source_enabled'=>self::source(),
      'legacy_count'=>count($legacy),'summary'=>$states,'rows'=>$legacy];
 }
 public static function run(int $tour=0):array{
   if(!self::source())return ['status'=>'not_source_site','trashed'=>[]];
   global $wpdb;
   $lock='mad4b_rate_retirement_v1';
   if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1)
      return ['status'=>'busy','trashed'=>[]];
   try {
     $snapshot=self::inspect($tour);$trashed=[];$held=[];
     foreach($snapshot['rows'] as $candidate){
       $id=(int)$candidate['legacy'];
       if($candidate['action']!=='trash_when_applied'){
         $held[$candidate['reason']??'unverified']=($held[$candidate['reason']??'unverified']??0)+1;continue;
       }
       // Race-safe full revalidation before any irreversible status change.
       $current=self::assess($id);
       if($current['action']!=='trash_when_applied'||$current['successors']!==$candidate['successors']){
         $held['changed_during_review']=($held['changed_during_review']??0)+1;continue;
       }
       $receipt=['contract'=>self::CONTRACT,'created_at'=>gmdate('c'),
          'previous_status'=>'publish','successor_ids'=>$current['successors'],
          'source_digests'=>$current['source_digests'],'scope'=>$current['scope']];
       update_post_meta($id,self::LEDGER,$receipt);
       $changed=wp_trash_post($id);
       if($changed instanceof WP_Post && get_post_status($id)==='trash'){
         $trashed[]=$id;
         foreach($current['successors'] as $new)
           add_post_meta($new,'_mad4b_retired_legacy_rate_id_v1',$id,false);
       }else{
         delete_post_meta($id,self::LEDGER);
         $held['trash_operation_failed']=($held['trash_operation_failed']??0)+1;
       }
     }
     return ['contract'=>self::CONTRACT,'source_enabled'=>true,
       'status'=>'processed','trashed'=>$trashed,'held'=>$held];
   }finally{
     $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
   }
 }
 public static function whenRatePublished(string $to,string $from,WP_Post $post):void{
   if(!self::source()||$post->post_type!=='tour-rates'||$to!=='publish'||$from==='publish')return;
   if(!self::isGenerated((int)$post->ID))return;
   $tour=(int)get_post_meta($post->ID,'related_tour_id',true);
   if($tour && !wp_next_scheduled(self::EVENT,[$tour]))
      wp_schedule_single_event(time()+90,self::EVENT,[$tour]);
 }
 public static function cli(array $args,array $opts):void{
   $task=$args[0]??'scan';$tour=absint($opts['tour']??0);
   if(!in_array($task,['scan','run'],true))WP_CLI::error('Use scan or run');
   if($task==='run' && !current_user_can('commerce_manage_pricing'))
      WP_CLI::error('Pricing authority required');
   $v=$task==='run'?self::run($tour):self::inspect($tour);
   WP_CLI::line(wp_json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
 public static function onRateEdited(int $id):void {
   if(!self::source()||!self::isGenerated($id))return;
   $tour=(int)get_post_meta($id,'related_tour_id',true);
   if($tour>0 && !wp_next_scheduled(self::EVENT,[$tour]))
      wp_schedule_single_event(time()+120,self::EVENT,[$tour]);
 }
 public static function onRateMeta($mid,int $id,string $key):void {
   if(!in_array($key,['stop_sale','avilabile_status','_mad4b_rate_plan_snapshot',
     '_shared_generation_source','single_price','double_price','triple_price'],true))return;
   self::onRateEdited($id);
 }
 public static function dailySchedule():void {
   if(!self::source())return;
   if(!wp_next_scheduled(self::EVENT,[0]))
      wp_schedule_event(time()+3600,'daily',self::EVENT,[0]);
 }
 public static function boot():void {
   add_action('transition_post_status',[self::class,'whenRatePublished'],90,3);
   add_action('save_post_tour-rates',[self::class,'onRateEdited'],90,1);
   add_action('added_post_meta',[self::class,'onRateMeta'],90,3);
   add_action('updated_post_meta',[self::class,'onRateMeta'],90,3);
   add_action('deleted_post_meta',[self::class,'onRateMeta'],90,3);
   add_action('init',[self::class,'dailySchedule'],95);
   add_action(self::EVENT,[self::class,'run'],10,1);
   if(defined('WP_CLI')&&WP_CLI)
      WP_CLI::add_command('mad4b rate-supersession',[self::class,'cli']);
 }
}
MAD4B_Self_Rate_Supersession_V1::boot();
}
