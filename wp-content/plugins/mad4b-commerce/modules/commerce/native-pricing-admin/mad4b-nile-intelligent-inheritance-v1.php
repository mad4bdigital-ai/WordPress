<?php
/**
 * Plugin Name: MAD4B Nile Cruise — Intelligent Taxonomy & Property Inheritance
 * Version: 1.0.0
 * Description: Source-aware, site-neutral Tour Type + vessel classification resolution. No automatic taxonomy, Price, Rate, or Property mutations.
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Nile_Intelligent_Inheritance_V1', false)) {
final class MAD4B_Nile_Intelligent_Inheritance_V1 {
 const CONTRACT='mad4b.nile-intelligent-inheritance.v1';
 const ROOT_TOUR_SLUG='nile-cruises';
 const SOURCE=['explicit_tour'=>'tour_term_explicit', 'property_tour'=>'property_tour_term',
  'property_type'=>'property_type_verified_slug', 'root'=>'verified_cruise_root'];
 private static array $memo=[];
 private static function terms(int $id,string $taxonomy):array {
  if(!$id||!taxonomy_exists($taxonomy))return [];
  $rows=wp_get_object_terms($id,$taxonomy,['fields'=>'all']);
  return is_wp_error($rows)?[]:array_values(array_filter((array)$rows,fn($t)=>$t instanceof WP_Term));
 }
 private static function term(int $id,string $tax):?WP_Term {
  $term=get_term($id,$tax);
  return $term instanceof WP_Term && !is_wp_error($term)?$term:null;
 }
 private static function descendants_of(WP_Term $term,int $root,string $taxonomy):bool {
  if(!$root)return false;
  if((int)$term->term_id===$root)return true;
  return in_array($root,array_map('intval',(array)get_ancestors($term->term_id,$taxonomy,'taxonomy')),true);
 }
 private static function axis(WP_Term $term):string {
  $meta=sanitize_key((string)get_term_meta($term->term_id,'mad4b_classification_axis_v1',true));
  if(in_array($meta,['vessel_family','experience_tier','cruise_root'],true))return $meta;
  $slug=(string)$term->slug;
  if(in_array($slug,['nile-cruises','nile-cruise'],true))return 'cruise_root';
  // Backward compatible inference only. Site-level term metadata takes precedence
  // and can support new taxonomy children without hardcoding term IDs.
  if(preg_match('/(?:dahabiya|felucca|lake-nasser)/i',$slug))return 'vessel_family';
  if(preg_match('/(?:standard|deluxe|luxury)/i',$slug))return 'experience_tier';
  return 'unclassified';
 }
 private static function issue(array &$issues,string $code,string $severity,string $detail,array $refs=[]):void {
  if(!isset($issues[$code]))$issues[$code]=['code'=>$code,'severity'=>$severity,'detail'=>$detail,'refs'=>$refs];
 }
 private static function row(WP_Term $term,string $origin,string $axis):array {
  return ['term_id'=>(int)$term->term_id,'slug'=>$term->slug,'label'=>$term->name,
    'axis'=>$axis,'origin'=>$origin,'parent_id'=>(int)$term->parent,
    'inherited'=>$origin!=='tour_term_explicit'];
 }
 private static function verified_slug(WP_Term $source,int $tourRoot):?WP_Term {
  $override=sanitize_title((string)get_term_meta($source->term_id,'mad4b_tour_type_slug_v1',true));
  $slug=$override?:($source->slug==='nile-cruise'?'nile-cruises':(string)$source->slug);
  $match=get_term_by('slug',$slug,'tour-types');
  if(!($match instanceof WP_Term)||!self::descendants_of($match,$tourRoot,'tour-types'))return null;
  return $match;
 }
 /**
  * Pure classification precedence, testable without WordPress writes.
  * Multiple classification axes can complement; contradictory values on one
  * axis require editorial review and may never overwrite an explicit term.
  */
 public static function decide(array $explicit,array $proposals):array {
  $effective=$explicit;$inherited=[];$issues=[];$byAxis=[];
  foreach($explicit as $row){
    if(!isset($row['term_id'],$row['axis'],$row['slug']))continue;
    $byAxis[$row['axis']][]=$row;
  }
  foreach($proposals as $termId=>$row){
    $termId=absint($termId);
    if(!$termId||isset($explicit[$termId]))continue;
    $axis=(string)($row['axis']??'unclassified');
    $selected=$byAxis[$axis]??[];
    if($axis==='cruise_root' && ($explicit || count($proposals)>1))continue;
    if($axis==='unclassified'){
      self::issue($issues,'inheritance_unclassified_property_term','medium',
        'Property classification lacks a registered axis; review term metadata',['term_id'=>$termId]);
      continue;
    }
    if($selected && $axis!=='cruise_root'){
      if(!in_array((string)($row['slug']??''),array_column($selected,'slug'),true)){
        $code=$axis==='vessel_family'?'vessel_family_classification_conflict':'experience_tier_classification_conflict';
        self::issue($issues,$code,'high',
          'Tour has an explicit '.str_replace('_',' ',$axis).' different from selected vessel. Preserve native Tour taxonomy.',
          ['tour_term_ids'=>array_column($selected,'term_id'),'property_term_id'=>$termId]);
      }
      continue;
    }
    if(in_array($axis,['vessel_family','experience_tier'],true)){
      $prior=array_filter($effective,fn($r)=>($r['axis']??'')===$axis);
      if($prior){
        $code=$axis==='vessel_family'?'property_multiple_vessel_families':'property_multiple_experience_tiers';
        self::issue($issues,$code,'high','Property suggests incompatible values of the same classification axis');
        continue;
      }
    }
    $effective[$termId]=$row;
    $inherited[]=$row;
  }
  return ['effective'=>$effective,'inherited'=>$inherited,'issues'=>array_values($issues)];
 }
 public static function resolve(int $tour,int $rate=0):array {
  $key=$tour.':'.$rate;
  if(isset(self::$memo[$key]))return self::$memo[$key];
  $out=['contract'=>self::CONTRACT,'tour_id'=>$tour,'rate_id'=>$rate,
    'applicable'=>false,'property_id'=>0,'status'=>'not_applicable',
    'taxonomy'=>'tour-types','tour_type_root_slug'=>self::ROOT_TOUR_SLUG,
    'explicit'=>[],'inherited'=>[],'effective'=>[],'display_terms'=>[],
    'filter_term_ids'=>[],'sources'=>[],'vessel_stars'=>null,
    'vessel_amenities'=>[],'vessel_amenities_source'=>'unavailable',
    'rate_property_state'=>null,'issues'=>[], 'automatic_term_writes'=>false,
    'needs_materialization_review'=>false];
  if(get_post_type($tour)!=='tours-and-activities'||
     (string)get_post_meta($tour,'tour_mode',true)!=='cruise_tour')return $out;
  $out['applicable']=true;
  $issues=[];
  $root=get_term_by('slug',self::ROOT_TOUR_SLUG,'tour-types');
  $rootId=$root instanceof WP_Term?(int)$root->term_id:0;
  if(!$rootId)self::issue($issues,'nile_tour_root_missing','high','Nile Cruises root is missing from Tour Types taxonomy');
  $context=class_exists('MAD4B_Tour_Cruise_Property_Field_V1',false)
    ?(array)MAD4B_Tour_Cruise_Property_Field_V1::context($tour,$rate):[];
  $property=absint($context['property_id']??get_post_meta($tour,'tour_cruise_property_id',true));
  if(!$property||get_post_type($property)!=='properties'||get_post_status($property)!=='publish'){
    $property=0;self::issue($issues,'inheritance_property_unavailable','high','A published and eligible Cruise Property is required');
  }
  $out['property_id']=$property;
  $out['rate_property_state']=$context['rate_relation_state']??null;
  if($rate&&($out['rate_property_state']??'')==='vessel_not_in_rate')
    self::issue($issues,'inheritance_rate_property_conflict','high','The selected Tour Rate does not include the Tour vessel',['rate_id'=>$rate,'property_id'=>$property]);
  $explicit=[];$explicitByAxis=[];
  foreach(self::terms($tour,'tour-types') as $term){
    if($rootId&&!self::descendants_of($term,$rootId,'tour-types'))continue;
    $axis=self::axis($term);
    $row=self::row($term,self::SOURCE['explicit_tour'],$axis);
    $explicit[$term->term_id]=$row;
    $explicitByAxis[$axis][]=$row;
  }
  $out['explicit']=array_values($explicit);
  // Native Tour taxonomy ALWAYS outranks Property suggestions on the same axis.
  $proposals=[];
  if($property&&$rootId){
    foreach(self::terms($property,'tour-types') as $term){
      if(!self::descendants_of($term,$rootId,'tour-types'))continue;
      $proposals[$term->term_id]=self::row($term,self::SOURCE['property_tour'],self::axis($term));
    }
    foreach(self::terms($property,'property-types') as $propertyType){
      $term=self::verified_slug($propertyType,$rootId);
      if(!$term)continue;
      if(!isset($proposals[$term->term_id]))
        $proposals[$term->term_id]=self::row($term,self::SOURCE['property_type'],self::axis($term));
    }
    $stars=self::terms($property,'stars');
    if($stars){
      usort($stars,fn($a,$b)=>strcmp($a->slug,$b->slug));
      $star=$stars[0];
      $out['vessel_stars']=['term_id'=>(int)$star->term_id,'slug'=>$star->slug,'label'=>$star->name,
        'origin'=>'property_stars','verified'=>true];
      $tourStars=self::terms($tour,'stars');
      foreach($tourStars as $ts){
        if($ts->slug!==$star->slug){self::issue($issues,'tour_star_vs_vessel_star_conflict','medium',
          'Tour star term differs from the vessel star taxonomy; vessel stars remain authoritative for onboard rating',
          ['tour_star_id'=>$ts->term_id,'vessel_star_id'=>$star->term_id]);break;}
      }
    }else self::issue($issues,'vessel_stars_missing','medium','Cruise vessel has no verified Stars taxonomy');
    $out['vessel_amenities']=array_values(array_unique(array_map('intval',(array)($context['effective_amenity_ids']??[]))));
    $out['vessel_amenities_source']='verified_property_with_tour_overrides';
    if(!$out['vessel_amenities'])self::issue($issues,'vessel_amenities_missing','medium','Cruise vessel amenities need source-backed Content Job verification');
  }
  $decision=self::decide($explicit,$proposals);
  $effective=$decision['effective'];
  $out['inherited']=$decision['inherited'];
  foreach($decision['issues'] as $issue)$issues[$issue['code']]=$issue;
  if(!$effective&&$root instanceof WP_Term){
    $effective[$rootId]=self::row($root,self::SOURCE['root'],'cruise_root');
    self::issue($issues,'cruise_child_classification_missing','medium',
      'Only a generic Nile Cruises fallback is available; choose a child classification before publication');
  }
  $specific=array_filter($effective,fn($r)=>($r['axis']??'')!=='cruise_root');
  if(!$specific)self::issue($issues,'cruise_child_classification_missing','medium',
    'No specific Nile Cruise child Tour Type is resolved; the root alone cannot identify a vessel family or tier');
  // Parent is a navigation/filter ancestor, not a competing visible card.
  $filter=[];
  foreach($effective as $row){
    $term=self::term($row['term_id'],'tour-types');
    if(!$term)continue;
    $filter[$term->term_id]=$term->term_id;
    foreach((array)get_ancestors($term->term_id,'tour-types','taxonomy') as $ancestor){
      $ancestor=absint($ancestor);
      if($rootId && ($ancestor===$rootId || self::descendants_of(self::term($ancestor,'tour-types')??$term,$rootId,'tour-types')))
        $filter[$ancestor]=$ancestor;
    }
  }
  $out['filter_term_ids']=array_values($filter);
  $display=array_filter($effective,fn($r)=>$r['axis']!=='cruise_root');
  if(!$display)$display=$effective;
  usort($display,fn($a,$b)=>
    (($a['origin']==='tour_term_explicit'?0:1)<=>($b['origin']==='tour_term_explicit'?0:1))
    ?:strcmp($a['axis'],$b['axis'])?:strcmp($a['slug'],$b['slug']));
  $out['effective']=array_values($effective);
  $out['display_terms']=array_values($display);
  if($out['inherited']){
    $out['needs_materialization_review']=true;
    self::issue($issues,'tour_type_inheritance_not_materialized','medium',
      'Property-derived Tour Types are effective for context but not physically assigned: archive filters require an authorized term-link operation',
      ['term_ids'=>array_column($out['inherited'],'term_id')]);
  }
  if(!$explicit && !$proposals)
    self::issue($issues,'tour_type_not_classified','high','Neither Tour nor Property supplies a verified specific Cruise Tour Type');
  $out['status']=$issues?'review_required':'resolved';
  $out['issues']=array_values($issues);
  return self::$memo[$key]=$out;
 }
 // Exact first-party Content Readiness provider contract. No GET writes.
 const ALERT_SEVERITY=[
  'inheritance_property_unavailable'=>'high',
  'inheritance_rate_property_conflict'=>'high',
  'vessel_family_classification_conflict'=>'high',
  'experience_tier_classification_conflict'=>'high',
  'property_multiple_vessel_families'=>'high',
  'property_multiple_experience_tiers'=>'high',
  'tour_type_not_classified'=>'high',
  'nile_tour_root_missing'=>'high',
  'tour_type_inheritance_not_materialized'=>'medium',
  'cruise_child_classification_missing'=>'medium',
  'vessel_stars_missing'=>'medium',
  'vessel_amenities_missing'=>'medium',
  'tour_star_vs_vessel_star_conflict'=>'medium',
  'inheritance_unclassified_property_term'=>'medium'
 ];
 public static function state_sha(int $tour):string {
  $p=get_post($tour);
  if(!$p||$p->post_type!=='tours-and-activities')return '';
  $prop=absint(get_post_meta($tour,'tour_cruise_property_id',true));
  $pp=$prop?get_post($prop):null;
  $set=function($id,$taxonomy){
    $ids=array_map(fn($term)=>(int)$term->term_id,self::terms($id,$taxonomy));
    sort($ids,SORT_NUMERIC);return $ids;
  };
  $data=[
   'contract'=>self::CONTRACT,'site_uuid'=>class_exists('MAD4B_SCP_Site_Profile',false)
       ?(string)MAD4B_SCP_Site_Profile::site_uuid():'',
   'tour'=>$tour,'tour_modified'=>$p->post_modified_gmt,
   'tour_status'=>$p->post_status,'tour_mode'=>get_post_meta($tour,'tour_mode',true),
   'tour_type_ids'=>$set($tour,'tour-types'),'tour_stars'=>$set($tour,'stars'),
   'property_id'=>$prop,'property_status'=>$pp->post_status??null,
   'property_modified'=>$pp->post_modified_gmt??null,
   'property_types'=>$set($prop,'property-types'),
   'property_tour_types'=>$set($prop,'tour-types'),
   'property_stars'=>$set($prop,'stars'),
   'property_amenities'=>$set($prop,'amenities')
  ];
  return hash('sha256',wp_json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
 }
 public static function accepts_issue($row):bool {
  if(!is_array($row)||get_post_type(absint($row['object_id']??0))!=='tours-and-activities')return false;
  $id=absint($row['object_id']??0);
  $code=(string)($row['code']??'');$e=(array)($row['source_evidence']??[]);
  if(get_post_status($id)!=='publish'||!isset(self::ALERT_SEVERITY[$code])||
    (string)($row['severity']??'')!==self::ALERT_SEVERITY[$code]||
    ($e['contract']??'')!==self::CONTRACT||
    (int)($e['tour_id']??0)!==$id||
    ($e['site_uuid']??'')!==(class_exists('MAD4B_SCP_Site_Profile',false)
       ?(string)MAD4B_SCP_Site_Profile::site_uuid():'')||
    !preg_match('/^[a-f0-9]{64}$/D',(string)($e['state_sha256']??''))||
    !hash_equals((string)$e['state_sha256'],self::state_sha($id)))return false;
  $out=self::resolve($id);
  return $out['applicable'] && in_array($code,array_column($out['issues'],'code'),true);
 }
 public static function external_issues($issues,$rules):array {
  if(!is_array($issues))return $issues;
  if(!is_array($rules)||!in_array('tours-and-activities',(array)($rules['post_types']??[]),true))return $issues;
  // User-initiated readiness scan only. There are no timers or page-load scans.
  $ids=get_posts(['post_type'=>'tours-and-activities','post_status'=>'publish',
    'fields'=>'ids','posts_per_page'=>3000,'no_found_rows'=>true,
    'orderby'=>'ID','order'=>'ASC','suppress_filters'=>true,
    'meta_query'=>[['key'=>'tour_mode','value'=>'cruise_tour','compare'=>'=']]]);
  foreach($ids as $id){
   $id=absint($id);
   if(!$id)continue;
   $default=(string)apply_filters('wpml_default_language',null);
   if($default){
     $source=apply_filters('wpml_object_id',$id,'tours-and-activities',false,$default);
     if($source && (int)$source!==$id)continue;
   }
   $r=self::resolve($id);
   if(!$r['applicable']||!$r['issues'])continue;
   $sha=self::state_sha($id);
   foreach($r['issues'] as $issue){
     $code=(string)$issue['code'];
     if(!isset(self::ALERT_SEVERITY[$code]))continue;
     $issues[]=[
      'id'=>hash('sha256',get_current_blog_id().'|tours-and-activities|'.$id.'|'.$code),
      'post_type'=>'tours-and-activities','object_id'=>$id,'code'=>$code,
      'severity'=>self::ALERT_SEVERITY[$code],
      'label'=>mb_substr((string)$issue['detail'],0,230),
      'source'=>'mad4b-nile-intelligent-inheritance',
      'source_evidence'=>[
       'contract'=>self::CONTRACT,'site_uuid'=>class_exists('MAD4B_SCP_Site_Profile',false)
           ?(string)MAD4B_SCP_Site_Profile::site_uuid():'',
       'tour_id'=>$id,'state_sha256'=>$sha,
       'writes_authorized'=>false,'rate_or_publication_authorized'=>false]
     ];
   }
  }
  return $issues;
 }
 public static function quick_audit(int $tour,int $rate=0):array {
  $r=self::resolve($tour,$rate);
  return ['contract'=>$r['contract'],'tour_id'=>$tour,'rate_id'=>$rate,'property_id'=>$r['property_id'],
    'status'=>$r['status'],'explicit'=>array_column($r['explicit'],'slug'),
    'inherited'=>array_column($r['inherited'],'slug'),
    'effective'=>array_column($r['effective'],'slug'),
    'display'=>array_column($r['display_terms'],'label'),
    'filter_term_ids'=>$r['filter_term_ids'],'vessel_stars'=>$r['vessel_stars'],
    'amenity_count'=>count($r['vessel_amenities']),'issues'=>$r['issues'],
    'no_taxonomy_mutation'=>true];
 }
 public static function meta_box():void {
  add_meta_box('mad4b-nile-inheritance','MAD4B · Smart Classification & Property Inheritance',
    [self::class,'render'],'tours-and-activities','normal','high');
 }
 public static function render(WP_Post $post):void {
  if(!current_user_can('edit_post',$post->ID))return;
  $r=self::resolve($post->ID);
  if(!$r['applicable']){echo '<p>Available when Tour Mode = Cruise Tour.</p>';return;}
  echo '<p><strong>Tour Types are editorial authority; Property type is evidence, not a silent replacement.</strong></p>';
  echo '<p>Tour Types: '.esc_html(implode(', ',array_column($r['explicit'],'label'))?:'None selected').'</p>';
  echo '<p>Suggested from vessel: '.esc_html(implode(', ',array_column($r['inherited'],'label'))?:'None').'</p>';
  echo '<p>Vessel rating: '.esc_html($r['vessel_stars']['label']??'Not verified').' · Amenities: '.esc_html((string)count($r['vessel_amenities'])).'</p>';
  if($r['issues']){
    echo '<ul>';foreach($r['issues'] as $issue)echo '<li><strong>'.esc_html(str_replace('_',' ',$issue['code'])).'</strong>: '.esc_html($issue['detail']).'</li>';echo '</ul>';
  }
  echo '<p>No categories were written. To make a suggested term work in archive filters, review and select it in the native Tour Types box, or use an approved CAS-backed Company operation.</p>';
 }
 public static function cli(array $args,array $assoc):void {
  $tour=absint($args[0]??0);if(!$tour||get_post_type($tour)!=='tours-and-activities')WP_CLI::error('Tour ID required');
  $rate=absint($assoc['rate']??0);
  WP_CLI::line(wp_json_encode(self::quick_audit($tour,$rate),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
}
add_filter('mad4b/content_readiness/external_issues',[MAD4B_Nile_Intelligent_Inheritance_V1::class,'external_issues'],35,2);
add_action('add_meta_boxes_tours-and-activities',[MAD4B_Nile_Intelligent_Inheritance_V1::class,'meta_box'],30);
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b nile-inheritance',[MAD4B_Nile_Intelligent_Inheritance_V1::class,'cli']);
}
