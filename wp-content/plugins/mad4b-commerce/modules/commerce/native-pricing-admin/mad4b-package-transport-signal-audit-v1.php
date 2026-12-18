<?php
/**
 * Plugin Name: MAD4B Package Itinerary Transport Signal Audit v1
 * Description: Detects unstructured transport demand in canonical multi-day itineraries; review-only Content Readiness integration.
 * Version: 1.0.0
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Package_Transport_Signal_Audit_V1',false)){
final class MAD4B_Package_Transport_Signal_Audit_V1{
 const CONTRACT='mad4b.package-itinerary-transport-signal.v1';
 const SOURCE='mad4b-itinerary-transport-signals';
 private static function source(int $tour):int{
   $source=(int)apply_filters('wpml_object_id',$tour,'tours-and-activities',false,'en');
   return $source>0&&get_post_type($source)==='tours-and-activities'?$source:$tour;
 }
 private static function isMulti(int $tour):bool{
   if(get_post_type($tour)!=='tours-and-activities'||get_post_status($tour)!=='publish')return false;
   $terms=wp_get_post_terms($tour,'tour-types',['fields'=>'slugs']);
   return is_array($terms) && (in_array('packages',$terms,true)||in_array('combined-tours',$terms,true));
 }
 private static function signal(string $title,string $content):array{
   $text=mb_strtolower(wp_strip_all_tags($title.' '.strip_shortcodes($content)));
   // These are language cues to REVIEW, never evidence of an actual supplier
   // itinerary leg, route origin/destination, fleet, flight or rate price.
   $found=[];
   foreach([
      'flight'=>'/\b(?:flight|fly to|fly from|airport|airline|fly back|flying)\b/iu',
      'rail'=>'/\b(?:train|railway|station|sleeper)\b/iu',
      'road'=>'/\b(?:transfer|drive to|drive from|road trip|pick[\-\s]?up|drop[\-\s]?off|vehicle|bus to|coach to)\b/iu',
      'water'=>'/\b(?:embark|disembark|sail(?:ing)?|boat transfer|ferry)\b/iu',
      'arabic'=>'/(?:المطار|الانتقال|استقبال|توصيل|الطيران|القطار|الإبحار)/u',
      'spanish'=>'/\b(?:traslado|aeropuerto|vuelo|tren|trasporte)\b/iu',
   ] as $type=>$pattern)if(preg_match($pattern,$text))$found[]=$type;
   return array_values(array_unique($found));
 }
 public static function inspect(int $tour):array{
   $source=self::source($tour);
   $out=['contract'=>self::CONTRACT,'tour_id'=>$tour,'source_id'=>$source,
      'status'=>'not_applicable','transport_requirements_authorized'=>false,
      'price_changed'=>false,'checkout_ready'=>false,'unreviewed_days'=>[],
      'confirmed_days'=>0,'explicit_none_days'=>0,'days'=>0];
   if(!self::isMulti($source))return $out;
   $rows=get_post_meta($source,'itinerary_item',true);
   if(!is_array($rows)||count($rows)<2)return $out+['reason'=>'itinerary_missing'];
   $out['status']='review';
   foreach(array_values($rows) as $index=>$day){
      if(!is_array($day))continue;
      $out['days']++;
      $need=(string)($day['mad4b_transport_need_v1']??'review');
      $origin=(int)($day['mad4b_transport_from_term_v1']??0);
      $destination=(int)($day['mad4b_transport_to_term_v1']??0);
      $signals=self::signal((string)($day['title']??''),(string)($day['description']??''));
      if(in_array($need,['required','optional'],true) && $origin && $destination){
         $out['confirmed_days']++;continue;
      }
      if($need==='none'){$out['explicit_none_days']++;continue;}
      if(!$signals)continue;
      $out['unreviewed_days'][]=[
        'day'=>$index+1,'key'=>'item-'.$index,
        'title'=>mb_substr(sanitize_text_field((string)($day['title']??'')),0,140),
        'signals'=>$signals,
        'existing_need'=>$need,
        'origin_term_id'=>$origin,'destination_term_id'=>$destination,
        'suggestion'=>'review_itinerary_day_transport_fields_then_approve_rate_stage'
      ];
   }
   $out['unreviewed_count']=count($out['unreviewed_days']);
   if(!$out['unreviewed_count'])$out['status']='no_unreviewed_language_signals';
   return $out;
 }
 public static function issues(array $existing):array{
   if(!is_array($existing))return $existing;
   $ids=get_posts(['post_type'=>'tours-and-activities','post_status'=>'publish',
       'posts_per_page'=>250,'fields'=>'ids','suppress_filters'=>true,
       'no_found_rows'=>true,'meta_key'=>'tour_mode','meta_value'=>'tour']);
   if(count($ids)>=250)return $existing; // bounded without dropping older ledger entries
   $seen=[];
   foreach($ids as $id){
      $id=(int)$id;$source=self::source($id);
      if(isset($seen[$source]))continue;$seen[$source]=true;
      $v=self::inspect($source);
      if(empty($v['unreviewed_count']))continue;
      $count=(int)$v['unreviewed_count'];
      $code='package_transport_days_need_structured_review';
      $key=hash('sha256',get_current_blog_id().'|'.$source.'|'.$code);
      $existing[]=[
         'id'=>$key,'post_type'=>'tours-and-activities','object_id'=>$source,
         'code'=>$code,'severity'=>'medium',
         'label'=>sprintf('%d itinerary days mention transport but have no verified day route/Rate stage. Review structured From/To, mode, and supplier cost.',$count),
         'source'=>self::SOURCE,
         'source_evidence'=>[
           'contract'=>self::CONTRACT,
           'unreviewed_days'=>$count,'confirmed_days'=>$v['confirmed_days'],
           'sample_days'=>array_slice(array_column($v['unreviewed_days'],'day'),0,12),
           'price_authority'=>false,'review_url'=>get_edit_post_link($source,'raw')
         ]
      ];
   }
   return $existing;
 }
 public static function cli(array $args,array $assoc):void{
   $id=absint($assoc['tour']??0);
   if(!$id)WP_CLI::error('--tour=<id> required');
   $report=self::inspect($id);
   WP_CLI::line(wp_json_encode($report,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
 public static function boot():void{
   add_filter('mad4b/content_readiness/external_issues',[self::class,'issues'],33,1);
   if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b transport-signal-audit',[self::class,'cli']);
 }
}
MAD4B_Package_Transport_Signal_Audit_V1::boot();
}
