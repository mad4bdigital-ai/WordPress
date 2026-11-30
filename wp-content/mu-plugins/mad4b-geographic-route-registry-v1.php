<?php
/**
 * Plugin Name: MAD4B Geographic Route Registry
 * Description: Shared read model for existing transport lines and native geographic points.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Geographic_Route_Registry_V1 {
 const CONTRACT='mad4b.geographic-route-registry.v1';
 const LINES=['train_line'=>['rail','train_line_','trans_train_line_id'],'shared-vehicle-lines'=>['road','shared-vehicle-line_','trans_shared_vehicle_line_id'],'shared-shuttle-lines'=>['road','shared-vehicle-line_','trans_shared_vehicle_line_id']];
 const POINTS_FIELD='route_points_v1';
 const LINKS_FIELD='trans_route_line_ids_v1';
 const RATE_LINE_FIELD='trans_route_line_id_v1';
 const RATE_POINTS_FIELD='trans_route_sector_points_v1';
 const POINTS=['station'=>['stations','station_map_location'],'property'=>['properties','property_map'],'tour_origin'=>['tours-and-activities','tour_origin_address'],'destination'=>['destinations','google_location']];
 private static function id($v):int {return (is_int($v)||is_string($v)&&ctype_digit($v))&&(int)$v>0?(int)$v:0;}
 private static function canonical(int $id,string $type):int {
  $en=(int)apply_filters('wpml_object_id',$id,$type,false,'en');
  return $en?:$id;
 }
 public static function coordinates($raw):?array {
  if(is_string($raw)&&preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$/D',$raw,$m))$raw=['lat'=>$m[1],'lng'=>$m[2]];
  if(!is_array($raw)||!is_numeric($raw['lat']??null)||!is_numeric($raw['lng']??null))return null;
  $lat=(float)$raw['lat'];$lng=(float)$raw['lng'];
  return is_finite($lat)&&is_finite($lng)&&abs($lat)<=90&&abs($lng)<=180?['latitude'=>$lat,'longitude'=>$lng]:null;
 }
 public static function point(array $ref):array|WP_Error {
  $kind=$ref['kind']??'';$id=self::id($ref['id']??0);
  if(!is_string($kind)||!isset(self::POINTS[$kind])||!$id)return new WP_Error('geographic_point_reference_invalid');
  [$type,$field]=self::POINTS[$kind];$isTerm=$kind==='destination';
  $canonical=self::canonical($id,$type);
  if($isTerm){
   $t=get_term($id,$type);$c=get_term($canonical,$type);if(!$t instanceof WP_Term||!$c instanceof WP_Term)return new WP_Error('geographic_destination_missing');
   $name=$t->name;$raw=get_term_meta($canonical,$field,true);$destinations=[$canonical];
  }else{
   if(get_post_type($id)!==$type||get_post_status($id)!=='publish'||get_post_type($canonical)!==$type||get_post_status($canonical)!=='publish')return new WP_Error('geographic_point_not_published');
   $name=get_the_title($id);$raw=get_post_meta($canonical,$field,true);
   if($kind==='tour_origin')$raw=['lat'=>get_post_meta($canonical,'tour_origin_address_lat',true),'lng'=>get_post_meta($canonical,'tour_origin_address_lng',true)];
   $ids=$kind==='tour_origin'?[get_post_meta($canonical,'tour_origin_location_term',true)]:wp_get_object_terms($canonical,'destinations',['fields'=>'ids']);
   $destinations=[];foreach(is_array($ids)?$ids:[] as $v){$d=self::id($v);if($d&&get_term($d,'destinations') instanceof WP_Term)$destinations[]=self::canonical($d,'destinations');}
   $destinations=array_values(array_unique($destinations));sort($destinations);
  }
  $coords=self::coordinates($raw);
  return ['kind'=>$kind,'id'=>$id,'canonical_id'=>$canonical,'identity'=>$kind.':'.$canonical,'name'=>(string)$name,'destination_term_ids'=>$destinations,'coordinates'=>$coords,'coordinate_source'=>$field,'coordinate_status'=>$coords?'native_coordinates':'coordinates_not_available'];
 }
 private static function legacy_point($raw,string $mode):array|WP_Error {
  $id=self::id($raw);$type=$id?get_post_type($id):'';
  $kind=$type==='stations'?'station':($mode==='road'&&$type==='properties'?'property':'');
  return self::point(['kind'=>$kind,'id'=>$id]);
 }
 /** Ordered geographic references: no copied coordinates and no implied reverse. */
 public static function typed_points($raw,string $mode):array|WP_Error {
  if(!is_array($raw)||!array_is_list($raw)||count($raw)<2||count($raw)>100)return new WP_Error('geographic_typed_points_invalid');
  $points=[];$seen=[];
  foreach($raw as $row){
   if(!is_array($row)||($mode==='rail'&&($row['kind']??'')!=='station'))return new WP_Error('geographic_typed_point_mode_invalid');
   $p=self::point(['kind'=>$row['kind']??'','id'=>$row['ref_id']??0]);if(is_wp_error($p))return $p;
   if(isset($seen[$p['identity']]))return new WP_Error('geographic_line_direction_or_stop_ambiguous');
   $seen[$p['identity']]=true;$points[]=$p;
  }
  return $points;
 }
 private static function typed_line(int $id,int $canonical,string $type,string $mode,string $prefix,array $points):array|WP_Error {
  $from=$points[0];$to=$points[count($points)-1];$keys=array_column($points,'identity');
  foreach(array_unique([$id,$canonical]) as $owner){
   foreach(['from_station'=>$from,'to_station'=>$to] as $suffix=>$expected){
    $raw=get_post_meta($owner,$prefix.$suffix,true);if($raw===''||$raw===null)continue;
    $legacy=self::legacy_point($raw,$mode);if(is_wp_error($legacy)||$legacy['identity']!==$expected['identity'])return new WP_Error('geographic_typed_legacy_endpoint_conflict');
   }
   $legacyStops=get_post_meta($owner,$prefix.'stops',true);if($legacyStops!==''&&$legacyStops!==null&&$legacyStops!==[]){
    if(!is_array($legacyStops))return new WP_Error('geographic_line_stops_invalid');$order=[];
    foreach($legacyStops as $row){if(!is_array($row))return new WP_Error('geographic_line_stop_invalid');$n=filter_var($row['sort_num']??null,FILTER_VALIDATE_INT);$ids=(array)($row['station_id']??[]);if($n===false||isset($order[$n])||count($ids)!==1)return new WP_Error('geographic_line_stop_order_ambiguous');$p=self::legacy_point(reset($ids),$mode);if(is_wp_error($p))return $p;$order[$n]=$p['identity'];}
    ksort($order);$previous=-1;foreach($order as $key){$position=array_search($key,$keys,true);if($position===false||$position<=$previous)return new WP_Error('geographic_typed_legacy_stop_conflict');$previous=$position;}
   }
  }
  return ['contract'=>self::CONTRACT,'line_id'=>$id,'canonical_line_id'=>$canonical,'post_type'=>$type,'mode'=>$mode,'origin'=>$from,'destination'=>$to,'points'=>$points,'intermediate_stops_known'=>count($points)>2,'identity'=>'line:'.$type.':'.$canonical,'point_source'=>'typed_native_references','commercial_ready'=>false,'schedule_verified'=>false];
 }
 public static function authoring_preview(int $id,$rows):array|WP_Error {
  if(!current_user_can('edit_post',$id))return new WP_Error('geographic_line_editor_forbidden');
  $type=get_post_type($id);if(!isset(self::LINES[$type]))return new WP_Error('geographic_line_type_invalid');
  [$mode,$prefix]=self::LINES[$type];$canonical=self::canonical($id,$type);
  if($canonical!==$id)return new WP_Error('geographic_edit_canonical_line_required');
  $points=self::typed_points($rows,$mode);if(is_wp_error($points))return $points;
  return self::typed_line($id,$canonical,$type,$mode,$prefix,$points);
 }
 public static function canonical_line_id(int $id):int {
  $type=get_post_type($id);return isset(self::LINES[$type])?self::canonical($id,$type):0;
 }
 public static function line(int $id):array|WP_Error {return self::resolve_line($id,false);}
 public static function authoring_line(int $id):array|WP_Error {
  if(!current_user_can('edit_post',$id))return new WP_Error('geographic_line_editor_forbidden');
  return self::resolve_line($id,true);
 }
 private static function resolve_line(int $id,bool $authoring):array|WP_Error {
  $type=get_post_type($id);$states=$authoring?['publish','draft','pending']:['publish'];
  if(!isset(self::LINES[$type])||!in_array(get_post_status($id),$states,true))return new WP_Error('geographic_line_not_published');
  [$mode,$prefix]=self::LINES[$type];$canonical=self::canonical($id,$type);
  if(get_post_type($canonical)!==$type||!in_array(get_post_status($canonical),$states,true)||($authoring&&get_post_status($canonical)!=='publish'&&!current_user_can('edit_post',$canonical)))return new WP_Error('geographic_line_canonical_missing');
  $typed=get_post_meta($canonical,self::POINTS_FIELD,true);$local=$id===$canonical?$typed:get_post_meta($id,self::POINTS_FIELD,true);
  if($typed!==''&&$typed!==null&&$typed!==[]){
   $points=self::typed_points($typed,$mode);if(is_wp_error($points))return $points;
   if($local!==''&&$local!==null&&$local!==[]&&$id!==$canonical){$lp=self::typed_points($local,$mode);if(is_wp_error($lp)||array_column($lp,'identity')!==array_column($points,'identity'))return new WP_Error('geographic_line_translation_point_conflict');}
   return self::typed_line($id,$canonical,$type,$mode,$prefix,$points);
  }
  if($local!==''&&$local!==null&&$local!==[])return new WP_Error('geographic_line_translation_source_missing');
  $from=self::legacy_point(get_post_meta($id,$prefix.'from_station',true),$mode);$to=self::legacy_point(get_post_meta($id,$prefix.'to_station',true),$mode);
  if(is_wp_error($from)||is_wp_error($to)||$from['identity']===$to['identity'])return new WP_Error('geographic_line_endpoints_invalid');
  if($canonical!==$id){
   $cf=self::legacy_point(get_post_meta($canonical,$prefix.'from_station',true),$mode);$ct=self::legacy_point(get_post_meta($canonical,$prefix.'to_station',true),$mode);
   if(is_wp_error($cf)||is_wp_error($ct)||$cf['identity']!==$from['identity']||$ct['identity']!==$to['identity'])return new WP_Error('geographic_line_translation_endpoint_conflict');
  }
  $raw=get_post_meta($canonical,$prefix.'stops',true);if($raw===''||$raw===null)$raw=[];
  if(!is_array($raw)||count($raw)>100)return new WP_Error('geographic_line_stops_invalid');
  $stops=[];$seen=[];
  foreach($raw as $row){
   if(!is_array($row))return new WP_Error('geographic_line_stop_invalid');
   $n=filter_var($row['sort_num']??null,FILTER_VALIDATE_INT);$ids=$row['station_id']??[];$ids=is_array($ids)?$ids:[$ids];
   if($n===false||$n<0||$n>1000||isset($seen[$n])||count($ids)!==1)return new WP_Error('geographic_line_stop_order_ambiguous');
   $p=self::legacy_point(reset($ids),$mode);if(is_wp_error($p))return $p;$stops[$n]=$p;$seen[$n]=true;
  }
  ksort($stops);$points=array_values($stops);
  if(!$points||$points[0]['identity']!==$from['identity'])array_unshift($points,$from);
  if($points[count($points)-1]['identity']!==$to['identity'])$points[]=$to;
  $keys=array_column($points,'identity');if(count(array_unique($keys))!==count($keys))return new WP_Error('geographic_line_direction_or_stop_ambiguous');
  return ['contract'=>self::CONTRACT,'line_id'=>$id,'canonical_line_id'=>$canonical,'post_type'=>$type,'mode'=>$mode,'origin'=>$from,'destination'=>$to,'points'=>$points,'intermediate_stops_known'=>count($points)>2,'identity'=>'line:'.$type.':'.$canonical,'commercial_ready'=>false,'schedule_verified'=>false];
 }
 public static function segment(int $line,array $from,array $to):array|WP_Error {
  $r=self::line($line);if(is_wp_error($r))return $r;$a=self::point($from);$b=self::point($to);if(is_wp_error($a)||is_wp_error($b))return new WP_Error('geographic_segment_point_invalid');
  $keys=array_column($r['points'],'identity');$start=array_search($a['identity'],$keys,true);$end=array_search($b['identity'],$keys,true);
  if($start===false||$end===false||$start>=$end)return new WP_Error('geographic_segment_direction_not_matched');
  return ['line_id'=>$line,'canonical_line_id'=>$r['canonical_line_id'],'mode'=>$r['mode'],'origin'=>$a,'destination'=>$b,'points'=>array_slice($r['points'],$start,$end-$start+1),'commercial_ready'=>false];
 }
 /** Native multiple post references, with scalar legacy references retained as a subset. */
 public static function line_references(int $id):array|WP_Error {
  if(get_post_type($id)!=='transportations')return new WP_Error('geographic_transportation_type_invalid');
  $legacy=[];foreach(array_unique(array_column(self::LINES,2)) as $field){
   $raw=get_post_meta($id,$field,true);if($raw===''||$raw===null||$raw==='0')continue;
   $line=self::id($raw);$type=$line?get_post_type($line):'';
   if(!$line||!isset(self::LINES[$type])||self::LINES[$type][2]!==$field)return new WP_Error('geographic_transportation_line_reference_invalid');
   $legacy[self::canonical_line_id($line)]=$line;
  }
  $raw=get_post_meta($id,self::LINKS_FIELD,true);
  if($raw===''||$raw===null||$raw===[])return array_values($legacy);
  if(!is_array($raw)||!array_is_list($raw)||count($raw)>100)return new WP_Error('geographic_transportation_multi_links_invalid');
  $modeId=self::id(get_post_meta($id,'trans_mode',true));$term=get_term($modeId,'transportation-types');
  $root=$term instanceof WP_Term?get_term(self::canonical($modeId,'transportation-types'),'transportation-types'):null;
  $mode=$root instanceof WP_Term&&!(int)$root->parent?(['train'=>'rail','street-transport'=>'road'][$root->slug]??''):'';
  $assigned=wp_get_object_terms($id,'transportation-types',['fields'=>'ids']);
  if(!$mode||!is_array($assigned)||!in_array($modeId,array_map('intval',$assigned),true))return new WP_Error('geographic_transportation_mode_unverified');
  $refs=[];foreach($raw as $value){$line=self::id($value);$type=$line?get_post_type($line):'';
   if(!$line||!isset(self::LINES[$type])||self::LINES[$type][0]!==$mode)return new WP_Error('geographic_transportation_line_mode_mismatch');
   $canonical=self::canonical_line_id($line);if(isset($refs[$canonical]))return new WP_Error('geographic_transportation_duplicate_line');$refs[$canonical]=$line;
  }
  if(array_diff_key($legacy,$refs))return new WP_Error('geographic_transportation_legacy_line_conflict');
  return array_values($refs);
 }
 /** Resolve a directional sector only on a line actually linked to this published service. */
 public static function transportation_segment(int $id,int $line,array $from,array $to):array|WP_Error {
  if(get_post_type($id)!=='transportations'||get_post_status($id)!=='publish')return new WP_Error('geographic_transportation_not_published');
  $refs=self::line_references($id);if(is_wp_error($refs))return $refs;
  $canonical=self::canonical_line_id($line);if(!$canonical||!in_array($canonical,array_map([self::class,'canonical_line_id'],$refs),true))return new WP_Error('geographic_transportation_line_not_linked');
  foreach($refs as $ref){if(self::canonical_line_id($ref)!==$canonical)continue;$linked=self::line($ref);if(is_wp_error($linked))return $linked;}
  $r=self::segment($line,$from,$to);if(is_wp_error($r))return $r;
  return $r+['transportation_id'=>$id,'segment_identity'=>'line:'.$canonical.':'.$r['origin']['identity'].'>'.$r['destination']['identity'],'intermediate_point_count'=>count($r['points'])-2];
 }
 public static function transportation_lines(int $id):array|WP_Error {
  if(get_post_type($id)!=='transportations'||get_post_status($id)!=='publish')return new WP_Error('geographic_transportation_not_published');
  $ids=self::line_references($id);if(is_wp_error($ids))return $ids;
  $out=[];foreach($ids as $line){$r=self::line($line);if(is_wp_error($r))return $r;$out[]=$r;}return $out;
 }
}
