<?php
/** Non-authorizing, exact before-image review of the corrected PDF source metadata. */
defined('ABSPATH')&&defined('WP_CLI')&&WP_CLI||exit(2);
final class MAD4B_Transport_PDF_Meta_Review_V2 {
 const FIELD='_mad4b_transfer_pdf_2026_raw_vehicles';
 const SHA_FIELD='_mad4b_transfer_pdf_2026_sha256';
 const KEY_FIELD='_mad4b_transfer_pdf_2026_source_key';
 const LANG_FIELD='_mad4b_transfer_pdf_2026_editorial_language';
 public static function ids($raw):array {
  if(is_string($raw)){ $d=json_decode($raw,true);$raw=is_array($d)?$d:preg_split('/[,|]/',$raw); }
  return array_values(array_unique(array_map('intval',array_filter(is_array($raw)?$raw:[],static fn($x)=>is_scalar($x)&&ctype_digit((string)$x)&&(int)$x>0))));
 }
 public static function classify($actual,array $expected):string {
  if(!is_array($actual)||array_diff_key($actual,$expected)||array_diff_key($expected,$actual))return 'conflict';
  $normalize=static function($r){foreach($r as &$v){if($v===null||$v==='')$v=null;elseif(!is_bool($v)&&is_numeric($v))$v=(float)$v;}unset($v);ksort($r);return $r;};
  $a=$normalize($actual);$e=$normalize($expected);
  if($a===$e)return 'correct';
  $old=$e;[$old['hiace'],$old['luxury_7_seats']]=[$old['luxury_7_seats'],$old['hiace']];
  return $a===$old?'reversed':'conflict';
 }
 public static function review(array $source):array {
  if(!is_callable(['MAD4B_SCP_Site_Profile','site_urls_match_enrollment'])||!MAD4B_SCP_Site_Profile::site_urls_match_enrollment())throw new RuntimeException('site_not_enrolled');
  $sha=$source['source_sha256']??'';
  if($sha!=='c3bde2be4ac89f1b7b9671720b552d39646c93ea9fa5a786fe2a9bde8f1644cd')throw new RuntimeException('source_identity_mismatch');
  $expected=[];foreach($source['rows'] as $row)if($row['city']==='Cairo'){$key=$row['source_key'];if(isset($expected[$key]))throw new RuntimeException('duplicate_source_key');$expected[$key]=$row['vehicle_rates_unverified'];}
  if(count($expected)!==13)throw new RuntimeException('source_coverage_mismatch');
  $site=['site_uuid'=>MAD4B_SCP_Site_Profile::site_uuid(),'origin'=>home_url('/'),'environment'=>wp_get_environment_type()];
  $query=['post_status'=>['draft','publish','pending','private'],'posts_per_page'=>-1,'fields'=>'ids','suppress_filters'=>true,'no_found_rows'=>true,'orderby'=>'ID','order'=>'ASC'];
  $entries=[];$seen=[];$issues=[];$affected=[];$languages=[];
  $ids=get_posts($query+['post_type'=>'transportations','meta_key'=>self::SHA_FIELD,'meta_value'=>$sha]);
  foreach($ids as $id){
   $key=get_post_meta($id,self::KEY_FIELD,true);if(!isset($expected[$key]))continue;
   $lang=(string)get_post_meta($id,self::LANG_FIELD,true);
   $wpml=apply_filters('wpml_post_language_details',null,$id);
   $identity=$key.'|'.$lang;
   if($lang===''||!is_array($wpml)||($wpml['language_code']??null)!==$lang||isset($seen[$identity]))$issues[]=['post_id'=>$id,'issue'=>'translation_identity'];
   $seen[$identity]=true;$languages[$lang]=true;
   $values=get_post_meta($id,self::FIELD,false);$before=count($values)===1?$values[0]:null;
   $state=self::classify($before,$expected[$key]);$after=$before;
   if($state==='reversed'){[$after['hiace'],$after['luxury_7_seats']]=[$after['luxury_7_seats'],$after['hiace']];$affected[(int)$id]=true;}
   if($state==='conflict')$issues[]=['post_id'=>$id,'issue'=>'exact_source_meta_conflict'];
   $entries[]=['post_id'=>(int)$id,'source_key'=>$key,'language'=>$lang,'post_status'=>get_post_status($id),'state'=>$state,'before'=>$before,'after'=>$after,'before_sha256'=>hash('sha256',serialize($before))];
  }
  foreach(array_keys($expected) as $key)foreach(array_keys($languages) as $lang)if(!isset($seen[$key.'|'.$lang]))$issues[]=['source_key'=>$key,'language'=>$lang,'issue'=>'missing_translation'];
  $active=apply_filters('wpml_active_languages',null,['skip_missing'=>0]);
  if(!is_array($active)||!$active||array_diff(array_keys($active),array_keys($languages))||array_diff(array_keys($languages),array_keys($active)))$issues[]=['issue'=>'active_language_scope_unverified'];
  $transport=[];foreach(get_posts($query+['post_type'=>'transport-rates']) as $id)if(isset($affected[(int)get_post_meta($id,'source_post_id',true)]))$transport[]=(int)$id;
  $tour=[];foreach(get_posts($query+['post_type'=>'tour-rates']) as $id){
   $links=self::ids(get_post_meta($id,'related_transportations_id',true));
   $stages=get_post_meta($id,'_mad4b_transport_stages_v1',true);
   foreach(is_array($stages)?$stages:[] as $s)if(is_array($s))$links=array_merge($links,self::ids($s['transport_ids']??[]));
   $lines=get_post_meta($id,'_mad4b_transport_component_cost_inputs_v1',true);
   foreach(is_array($lines)?$lines:[] as $line)if(is_array($line))$links=array_merge($links,self::ids([$line['transportation_id']??0]));
   if(array_intersect($links,array_keys($affected)))$tour[]=(int)$id;
  }
  $plan=['contract'=>'mad4b.transport-pdf-meta-review.v2','site'=>$site,'source_sha256'=>$sha,'field'=>self::FIELD,'entries'=>$entries,'issues'=>$issues,'transport_rate_refs'=>$transport,'tour_rate_refs'=>$tour,'reference_scope'=>'explicit_native_post_meta_only','authorizing'=>false,'mutation_performed'=>false];
  $plan['review_sha256']=hash('sha256',wp_json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  return $plan;
 }
}
