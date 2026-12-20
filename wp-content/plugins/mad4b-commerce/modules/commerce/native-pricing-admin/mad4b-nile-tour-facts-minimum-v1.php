<?php
/**
 * Plugin Name: MAD4B Nile Tour Facts — Minimum Source-backed Facts
 * Description: Read-only inspection of native JetEngine Tour Facts, verified Program/Property projections and linked Extras; no invented supplier claims.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
if(!class_exists('MAD4B_Nile_Tour_Facts_Minimum_V1',false)) {
final class MAD4B_Nile_Tour_Facts_Minimum_V1 {
 const CONTRACT='mad4b.nile-tour-facts-minimum.v1';
 const REQUIREMENTS=[
  'destinations'=>'destinations',
  'duration'=>'duration-options',
  'guide_languages'=>'guide-languages',
  'tour_types'=>'tour-types',
  'tour_category'=>'tour_categories',
  'boards'=>'board-type'
 ];
 private static function terms(int $id,string $taxonomy):array {
  $x=wp_get_object_terms($id,$taxonomy,['fields'=>'all']);
  return is_wp_error($x)?[]:array_values(array_filter((array)$x,fn($t)=>$t instanceof WP_Term));
 }
 private static function summarize(array $terms):array {
  return array_map(fn($x)=>['id'=>(int)$x->term_id,'slug'=>$x->slug,'name'=>$x->name],$terms);
 }
 private static function ids($raw):array {
  if(is_string($raw))$raw=maybe_unserialize($raw);
  if(is_string($raw))$raw=$raw===''?[]:explode(',',$raw);
  if(!is_array($raw)||count($raw)>120)return [];
  $ids=[];
  foreach($raw as $id){
   if(!is_scalar($id)||!ctype_digit(trim((string)$id)))return [];
   $value=absint($id);if($value)$ids[$value]=$value;
  }
  return array_values($ids);
 }
 private static function propose_duration(int $tour):array {
  $terms=get_terms(['taxonomy'=>'duration-options','hide_empty'=>false]);
  if(is_wp_error($terms))return [];
  $indexed=[];
  foreach($terms as $term){
   if(preg_match('/^(\d+)-days?-(\d+)-nights?$/D',$term->slug,$m))$indexed[$m[1].':'.$m[2]]=$term;
  }
  $out=[];
  foreach(self::ids(get_post_meta($tour,'related_program_terms',true)) as $id){
   $p=get_term($id,'programs');
   if(!$p instanceof WP_Term||is_wp_error($p))continue;
   $slug=$p->slug;
   if(preg_match('/^(\d+)-nights?-(\d+)-day(?:s?)-itinerary$/D',$slug,$m)){
    $k=$m[2].':'.$m[1];
    if(isset($indexed[$k]))$out[$indexed[$k]->term_id]=$indexed[$k];
   }
  }
  return array_values($out);
 }
 private static function destination_parents(int $tour):array {
  $direct=self::terms($tour,'destinations');
  $ids=array_column(self::summarize($direct),'id');
  $out=[];
  foreach($direct as $term){
   foreach(get_ancestors((int)$term->term_id,'destinations','taxonomy') as $ancestor){
    $ancestor=(int)$ancestor;
    if(in_array($ancestor,$ids,true)
       ||(string)get_term_meta($ancestor,'destination_type',true)!=='country')continue;
    $a=get_term($ancestor,'destinations');
    if($a instanceof WP_Term&&!is_wp_error($a))$out[$ancestor]=$a;
   }
  }
  return array_values($out);
 }
 /** Only program-backed route locations, never optional tours counted as stops. */
 private static function destination_route_cities(int $tour):array {
  $governorates=[];
  foreach(self::terms($tour,'destinations') as $t){
    if(get_term_meta($t->term_id,'destination_type',true)==='state_governorate')$governorates[]=(int)$t->term_id;
  }
  if(!$governorates)return [];
  $titles=[];$descriptions=[];
  foreach(self::ids(get_post_meta($tour,'related_program_terms',true)) as $id){
    $program=get_term($id,'programs');if(!$program instanceof WP_Term||is_wp_error($program))continue;
    $rows=get_term_meta($id,'program_itinerary',true);
    if(!is_array($rows)||count($rows)>35)continue;
    foreach($rows as $row){
      if(!is_array($row))continue;
      $title=strtolower(wp_strip_all_tags(html_entity_decode((string)($row['title']??''))));
      $description=strtolower(wp_strip_all_tags(html_entity_decode((string)($row['description']??''))));
      if($title!=='')$titles[]=$title;
      if($description!=='')$descriptions[]=$description;
    }
  }
  if(!$titles)return [];
  $all=get_terms(['taxonomy'=>'destinations','hide_empty'=>false,'number'=>600]);
  if(is_wp_error($all))return [];
  $found=[];
  foreach($all as $city){
    if((string)get_term_meta($city->term_id,'destination_type',true)!=='city')continue;
    $ancestors=array_map('intval',(array)get_ancestors($city->term_id,'destinations','taxonomy'));
    if(!array_intersect($ancestors,$governorates))continue;
    $name=strtolower(preg_replace('/\s+city$/iu','',html_entity_decode($city->name)));
    $name=trim($name);
    if(strlen($name)<4)continue;
    $pattern='/(?<![\p{L}])'.preg_quote($name,'/').'(?![\p{L}])/iu';
    $inTitle=false;
    foreach($titles as $line){if(preg_match($pattern,$line)){$inTitle=true;break;}}
    if(!$inTitle && $name==='esna'){
      // A lock transit is a route waypoint, not an advertised excursion.
      foreach($descriptions as $line){if(preg_match('/\bvia\s+esna\s+lock\b/iu',$line)){$inTitle=true;break;}}
    }
    if($inTitle)$found[(int)$city->term_id]=$city;
  }
  return array_values($found);
 }
 public static function audit(int $tour):array {
  $r=['contract'=>self::CONTRACT,'tour'=>$tour,'status'=>get_post_status($tour),
    'applicable'=>false,'fields'=>[],'extras'=>[],'missing_required'=>[],
    'read_only'=>true,'booking_allowed'=>false];
  if(get_post_type($tour)!=='tours-and-activities'||get_post_meta($tour,'tour_mode',true)!=='cruise_tour')return $r;
  $r['applicable']=true;
  $ctx=class_exists('MAD4B_Nile_Intelligent_Inheritance_V1',false)
   ?MAD4B_Nile_Intelligent_Inheritance_V1::resolve($tour):[];
  foreach(self::REQUIREMENTS as $key=>$taxonomy){
    $direct=self::terms($tour,$taxonomy);$proposed=[];$evidence='native_tour_taxonomy';
    switch($key){
      case 'destinations':$proposed=array_merge(self::destination_parents($tour),self::destination_route_cities($tour));$evidence='native_country_ancestors_and_canonical_program_route_stops';break;
      case 'duration':$proposed=self::propose_duration($tour);$evidence='verified_program_days_nights';break;
      case 'tour_types':
        foreach((array)($ctx['inherited']??[]) as $x){$t=get_term((int)($x['term_id']??0),'tour-types');if($t instanceof WP_Term&&!is_wp_error($t))$proposed[]=$t;}
        $evidence='verified_property_type_to_tour_types';break;
      case 'boards':
        // The native Property board-type is the sole Cruise Tour Boards source.
        // Tour board terms are legacy duplicates, never a publication shortcut.
        $board=class_exists('MAD4B_Nile_Board_Property_Inheritance_V1',false)
         ?MAD4B_Nile_Board_Property_Inheritance_V1::resolve($tour):[];
        $direct=(array)($board['terms']??[]);
        $proposed=[];
        $evidence='property_board_type_inherited_no_tour_taxonomy_write';break;
    }
    $keyed=[];foreach($proposed as $term){
     if(!in_array($term->term_id,array_map(fn($v)=>$v->term_id,$direct),true))$keyed[$term->term_id]=$term;
    }
    $actual=!!$direct;
    if($key==='destinations' && $actual){
      // Destination counts must not say zero countries when Egypt is an
      // unlinked ancestor of two selected governorates.
      $country=false;
      foreach($direct as $term){
        if((string)get_term_meta($term->term_id,'destination_type',true)==='country')$country=true;
      }
      if(!$country)$actual=false;
    }
    $state=$actual?'linked':($keyed?'evidence_available_needs_link':'missing_supplier_or_editor_input');
    if($key==='boards')$state=$actual?'inherited_property':'missing_property_board_type';
    $r['fields'][$key]=[
      'taxonomy'=>$taxonomy,'state'=>$state,
      'linked'=>self::summarize($direct),'suggested'=>self::summarize(array_values($keyed)),
      'suggestion_source'=>$evidence,'required_for_publish'=>true,
      'automatic_taxonomy_write'=>false];
    if($key==='boards'){
      $r['fields'][$key]['source_owner']='property';
      $r['fields'][$key]['source_property_id']=absint($board['source_property_id']??0);
      $r['fields'][$key]['selected_property_id']=absint($board['property_id']??0);
      $r['fields'][$key]['source_translation_fallback']=
        !empty($board['source_property_id'])&&($board['source_property_id']!==$board['property_id']);
      $r['fields'][$key]['tour_board_terms_ignored']=self::summarize(self::terms($tour,'board-type'));
      $r['fields'][$key]['claim_scope']='property_board_type_available_options_not_approved_rate_inclusions';
    }
    if(!$actual)$r['missing_required'][]=$key;
  }
  $r['fields']['group_size']=['state'=>get_post_meta($tour,'group_size',true)!==''?'linked':'missing',
    'value'=>get_post_meta($tour,'group_size',true),'required_for_publish'=>true];
  if($r['fields']['group_size']['state']==='missing')$r['missing_required'][]='group_size';
  $runs=get_post_meta($tour,'cruise_runs',true);
  $r['fields']['cruise_runs']=['state'=>is_array($runs)&&$runs?'legacy_schedule_present':'missing',
    'count'=>is_array($runs)?count($runs):0,'authoritative_source'=>'program_taxonomy_and_confirmed_rate'];
  $r['facts_summary']=['complete'=>count($r['missing_required'])===0,
    'required_fields'=>count(self::REQUIREMENTS)+1,
    'missing'=>array_values(array_unique($r['missing_required']))];
  $links=self::ids(get_post_meta($tour,'tour_optional_extras',true));
  foreach($links as $id){
    $p=get_post($id);
    $mode=$p?get_post_meta($id,'tour_mode',true):null;
    $ok=$p&&$p->post_type==='tours-and-activities'&&$p->post_status==='publish'
      &&in_array($mode,['activity','extra_trip'],true)
      &&get_post_meta($id,'tour_public_status',true)!=='0';
    $r['extras'][]=['id'=>$id,'title'=>$p?$p->post_title:null,'status'=>$p->post_status??null,
      'tour_mode'=>$mode,'eligible_to_display'=>(bool)$ok,
      'reason'=>$ok?'linked_published_activity':'link_or_public_status_needs_review'];
  }
  return $r;
 }
 public static function meta_box():void {
  add_meta_box('mad4b-nile-minimum-facts','MAD4B · Nile Cruise minimum facts + Content Hub Extras',
   [self::class,'render'],'tours-and-activities','normal','high');
 }
 public static function render(WP_Post $post):void {
  if(!current_user_can('edit_post',$post->ID))return;
  $a=self::audit((int)$post->ID);
  if(!$a['applicable']){echo '<p>Available for Tour Mode: Cruise Tour.</p>';return;}
  echo '<p><strong>Draft is saveable. Only source-backed native taxonomies count toward Ready to Publish.</strong></p><table class="widefat striped"><thead><tr><th>Fact</th><th>Status</th><th>Existing</th><th>Source-backed suggestion</th></tr></thead><tbody>';
  foreach($a['fields'] as $name=>$row){
    if(!isset($row['taxonomy']))continue;
    $names=implode(', ',array_column($row['linked'],'name'));
    $proposed=implode(', ',array_column($row['suggested'],'name'));
    if($name==='boards')$proposed=($row['selected_property_id']??0)
      ?'Inherited from Property #'.(int)$row['selected_property_id']:'Cruise Property unavailable';
    echo '<tr><th>'.esc_html(str_replace('_',' ',ucwords($name,'_'))).'</th><td>'.esc_html($row['state']).'</td><td>'.esc_html($names?:'—').'</td><td>'.esc_html($proposed?:'—').'</td></tr>';
  }
  echo '</tbody></table><p><strong>Linked optional activities:</strong> '.(int)count($a['extras']).'. These are display candidates, NOT checkout approval.</p>';
 }
 public static function cli(array $args,array $flags):void {
  $tour=absint($args[0]??0);if(!$tour)WP_CLI::error('Tour ID required');
  WP_CLI::line(wp_json_encode(self::audit($tour),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
 }
}
add_action('add_meta_boxes_tours-and-activities',[MAD4B_Nile_Tour_Facts_Minimum_V1::class,'meta_box'],42);
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b nile-facts',[MAD4B_Nile_Tour_Facts_Minimum_V1::class,'cli']);
}
