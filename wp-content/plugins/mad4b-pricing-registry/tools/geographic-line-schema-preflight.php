<?php
/** Read-only JetEngine schema plan. No schema or post mutation. */
defined('ABSPATH') || exit;
final class MAD4B_Geographic_Line_Schema_Preflight_V1 {
 public static function plan(string $type,array $fields):array|WP_Error {
  $registry=MAD4B_Geographic_Route_Registry_V1::class;
  if(!isset($registry::LINES[$type]))return new WP_Error('geographic_schema_type_invalid');
  [$mode,$prefix]=$registry::LINES[$type];$names=array_column($fields,'name');
  if(count($names)!==count($fields)||count(array_unique($names))!==count($names))return new WP_Error('geographic_schema_field_identity_ambiguous');
  foreach(['from_station'=>'posts','to_station'=>'posts','stops'=>'repeater'] as $suffix=>$expected){$i=array_search($prefix.$suffix,$names,true);if($i===false||($fields[$i]['type']??'')!==$expected)return new WP_Error('geographic_schema_native_field_missing');}
  $kinds=$mode==='rail'?['station']:array_keys($registry::POINTS);
  $used=[];$walk=static function(array $rows)use(&$walk,&$used){foreach($rows as $row){if(!is_array($row))continue;if(isset($row['id'])&&is_numeric($row['id']))$used[]=(int)$row['id'];if(is_array($row['repeater-fields']??null))$walk($row['repeater-fields']);}};$walk($fields);
  $next=max(array_merge([0],$used))+1;
  $options=array_map(static fn($k)=>['key'=>$k,'value'=>ucwords(str_replace('_',' ',$k))],$kinds);
  $desired=['name'=>$registry::POINTS_FIELD,'title'=>'Geographic Route Points (ordered)','type'=>'repeater','object_type'=>'field','options_source'=>'manual','width'=>'100%','repeater_save_separate'=>false,'repeater_title_field'=>'kind','id'=>$next++,'description'=>'First point is origin, last point is destination. Intermediate points follow row order. Existing station fields remain supported.','repeater-fields'=>[
   ['name'=>'kind','title'=>'Geographic point type','type'=>'select','object_type'=>'field','options_source'=>'manual','options'=>$options,'id'=>$next++],
   ['name'=>'ref_id','title'=>'Native post or destination term ID','type'=>'number','object_type'=>'field','min_value'=>1,'step_value'=>1,'id'=>$next++]
  ]];
  $index=array_search($registry::POINTS_FIELD,$names,true);$state='append';
  if($index!==false){
   $existing=$fields[$index];$children=$existing['repeater-fields']??null;
   if(($existing['type']??'')!=='repeater'||!empty($existing['repeater_save_separate'])||!is_array($children)||array_column($children,'name')!==['kind','ref_id']||($children[0]['type']??'')!=='select'||($children[0]['options_source']??'')!=='manual'||array_column($children[0]['options']??[],'key')!==$kinds||($children[1]['type']??'')!=='number')return new WP_Error('geographic_schema_existing_contract_conflict');
   $state='already_present';
  }else $fields[]=$desired;
  return ['post_type'=>$type,'mode'=>$mode,'state'=>$state,'old_count'=>count($names),'new_count'=>count($fields),'fields'=>$fields,'legacy_required_fields_unchanged'=>true,'write_performed'=>false];
 }
 public static function transport_plan(array $fields,array $lineTypes):array|WP_Error {
  $names=array_column($fields,'name');if(count($names)!==count($fields)||count(array_unique($names))!==count($names))return new WP_Error('geographic_schema_field_identity_ambiguous');
  foreach(array_unique(array_column(MAD4B_Geographic_Route_Registry_V1::LINES,2)) as $name){$i=array_search($name,$names,true);if($i===false||($fields[$i]['type']??'')!=='posts')return new WP_Error('geographic_schema_native_field_missing');}
  $lineTypes=array_values(array_intersect(array_keys(MAD4B_Geographic_Route_Registry_V1::LINES),$lineTypes));if(!$lineTypes)return new WP_Error('geographic_schema_line_types_missing');
  $used=[];$walk=static function(array $rows)use(&$walk,&$used){foreach($rows as $row){if(isset($row['id'])&&is_numeric($row['id']))$used[]=(int)$row['id'];if(is_array($row['repeater-fields']??null))$walk($row['repeater-fields']);}};$walk($fields);
  $name=MAD4B_Geographic_Route_Registry_V1::LINKS_FIELD;$index=array_search($name,$names,true);$state='append';
  if($index===false)$fields[]=['name'=>$name,'title'=>'Related Geographic Lines / Routes','type'=>'posts','object_type'=>'field','options_source'=>'manual','is_multiple'=>true,'search_post_type'=>$lineTypes,'width'=>'100%','id'=>max(array_merge([0],$used))+1,'description'=>'Choose existing lines matching Transport Mode. Preserve any existing primary legacy line.'];
  else{$f=$fields[$index];if(($f['type']??'')!=='posts'||empty($f['is_multiple'])||array_values(array_unique((array)($f['search_post_type']??[])))!==$lineTypes)return new WP_Error('geographic_schema_existing_contract_conflict');$state='already_present';}
  return ['post_type'=>'transportations','state'=>$state,'old_count'=>count($names),'new_count'=>count($fields),'fields'=>$fields,'legacy_required_fields_unchanged'=>true,'write_performed'=>false];
 }
 public static function rate_plan(array $fields,array $lineTypes):array|WP_Error {
  $names=array_column($fields,'name');if(count($names)!==count($fields)||count(array_unique($names))!==count($names))return new WP_Error('geographic_schema_field_identity_ambiguous');
  foreach(['source_post_id'=>'posts','trans_from_term_id'=>'select','trans_to_term_id'=>'select'] as $name=>$type){$i=array_search($name,$names,true);if($i===false||($fields[$i]['type']??'')!==$type)return new WP_Error('geographic_schema_native_field_missing');}
  $lineTypes=array_values(array_intersect(array_keys(MAD4B_Geographic_Route_Registry_V1::LINES),$lineTypes));if(!$lineTypes)return new WP_Error('geographic_schema_line_types_missing');
  $used=[];$walk=static function(array $rows)use(&$walk,&$used){foreach($rows as $row){if(isset($row['id'])&&is_numeric($row['id']))$used[]=(int)$row['id'];if(is_array($row['repeater-fields']??null))$walk($row['repeater-fields']);}};$walk($fields);
  $name=MAD4B_Geographic_Route_Registry_V1::RATE_LINE_FIELD;$index=array_search($name,$names,true);$state='append';
  if($index===false)$fields[]=['name'=>$name,'title'=>'Geographic Line / Route Scope','type'=>'posts','object_type'=>'field','options_source'=>'manual','is_multiple'=>false,'search_post_type'=>$lineTypes,'width'=>'100%','id'=>max(array_merge([0],$used))+1,'description'=>'Optional exact line for a directional sector. Must belong to Related Transportation. Leave empty for existing unscoped rates. Sector cost requires one exact From and To destination.'];
  else{$f=$fields[$index];if(($f['type']??'')!=='posts'||!empty($f['is_multiple'])||array_values(array_unique((array)($f['search_post_type']??[])))!==$lineTypes)return new WP_Error('geographic_schema_existing_contract_conflict');$state='already_present';}
  $pointName=MAD4B_Geographic_Route_Registry_V1::RATE_POINTS_FIELD;$pointIndex=array_search($pointName,$names,true);$kinds=array_keys(MAD4B_Geographic_Route_Registry_V1::POINTS);$next=max(array_merge([0],$used))+2;
  if($pointIndex===false){
   $fields[]=['name'=>$pointName,'title'=>'Exact Geographic Sector Points','type'=>'repeater','object_type'=>'field','options_source'=>'manual','width'=>'100%','repeater_save_separate'=>false,'id'=>$next++,'description'=>'Optional exact From and To point references, in that order. Two rows only; legacy destination scope must agree.','repeater-fields'=>[
    ['name'=>'kind','title'=>'Point type','type'=>'select','object_type'=>'field','options_source'=>'manual','options'=>array_map(static fn($k)=>['key'=>$k,'value'=>ucwords(str_replace('_',' ',$k))],$kinds),'id'=>$next++],
    ['name'=>'ref_id','title'=>'Native reference ID','type'=>'number','object_type'=>'field','min_value'=>1,'step_value'=>1,'id'=>$next++]]];$state='append';
  }else{$f=$fields[$pointIndex];$children=$f['repeater-fields']??[];if(($f['type']??'')!=='repeater'||!empty($f['repeater_save_separate'])||array_column($children,'name')!==['kind','ref_id']||($children[0]['type']??'')!=='select'||array_column($children[0]['options']??[],'key')!==$kinds||($children[1]['type']??'')!=='number')return new WP_Error('geographic_schema_existing_contract_conflict');}
  $policy='trans_geographic_price_scope_v1';$policyIndex=array_search($policy,$names,true);
  $options=[['key'=>'exact','value'=>'Exact scope only (default)'],['key'=>'destination_scope','value'=>'Allow exact destination pair to cover linked geographic sectors']];
  if($policyIndex===false){$walk($fields);$fields[]=['name'=>$policy,'title'=>'Geographic Price Scope','type'=>'select','object_type'=>'field','options_source'=>'manual','is_multiple'=>false,'options'=>$options,'default_val'=>'exact','width'=>'100%','id'=>max(array_merge([0],$used))+1,'description'=>'Opt in only when this supplier cost covers any verified point within the exact directional From/To destination pair. Exact point prices take priority.'];$state='append';}
  else{$f=$fields[$policyIndex];if(($f['type']??'')!=='select'||!empty($f['is_multiple'])||($f['options_source']??'')!=='manual'||array_column($f['options']??[],'key')!==array_column($options,'key'))return new WP_Error('geographic_schema_existing_contract_conflict');}
  if(in_array('train_line',$lineTypes,true)){
   $rail='trans_rail_cabin_class_v1';$railIndex=array_search($rail,$names,true);$classes=[['key'=>'Standard','value'=>'Standard'],['key'=>'Elite','value'=>'Elite']];
   if($railIndex===false){$walk($fields);$fields[]=['name'=>$rail,'title'=>'Sleeper Train Cabin Class','type'=>'select','object_type'=>'field','options_source'=>'manual','is_multiple'=>false,'options'=>$classes,'width'=>'100%','id'=>max(array_merge([0],$used))+1,'description'=>'Required for exact rail sector cost references. Leave empty for non-rail rates.'];$state='append';}
   else{$f=$fields[$railIndex];if(($f['type']??'')!=='select'||!empty($f['is_multiple'])||($f['options_source']??'')!=='manual'||array_column($f['options']??[],'key')!==array_column($classes,'key'))return new WP_Error('geographic_schema_existing_contract_conflict');}
  }
  if(in_array('train_line',$lineTypes,true)){
   $capacity='trans_rail_cabin_max_adults_v1';$i=array_search($capacity,$names,true);
   if($i===false){$walk($fields);$fields[]=['name'=>$capacity,'title'=>'Rail Cabin Maximum Adults','type'=>'number','object_type'=>'field','min_value'=>1,'max_value'=>60,'step_value'=>1,'width'=>'100%','id'=>max(array_merge([0],$used))+1,'description'=>'Required for cabin-priced rail cost references; use supplier-specific adult capacity.'];$state='append';}
   else{$f=$fields[$i];if(($f['type']??'')!=='number'||(string)($f['min_value']??'')!=='1'||(string)($f['max_value']??'')!=='60'||(string)($f['step_value']??'')!=='1')return new WP_Error('geographic_schema_existing_contract_conflict');}
  }
  if(in_array('train_line',$lineTypes,true)){
   $fieldsToAdd=['trans_rail_cabin_max_occupancy_v1'=>['title'=>'Rail Cabin Maximum Occupancy','type'=>'number','min_value'=>1,'max_value'=>60,'step_value'=>1], 'trans_rail_minor_cost_treatment_v1'=>['title'=>'Rail Cabin Minor Acquisition Cost','type'=>'select','options_source'=>'manual','is_multiple'=>false,'options'=>[['key'=>'unconfigured','value'=>'Not established'],['key'=>'included_in_unit_cost','value'=>'Minors included in documented cabin cost'],['key'=>'supplier_age_factors','value'=>'Adult-based fare with documented age factors']]],'trans_rail_minor_age_cost_policy_v1'=>['title'=>'Rail Minor Acquisition Age Policy (JSON)','type'=>'textarea']];
   foreach($fieldsToAdd as $name=>$contract){$index=array_search($name,$names,true);if($index===false){$walk($fields);$fields[]=['name'=>$name,'object_type'=>'field','width'=>'100%','id'=>max(array_merge([0],$used))+1]+$contract;$state='append';}else{foreach($contract as $k=>$v){if($k==='title')continue;if(($fields[$index][$k]??null)!==$v)return new WP_Error('geographic_schema_existing_contract_conflict');}}}
  }
  return ['post_type'=>'transport-rates','state'=>$state,'old_count'=>count($names),'new_count'=>count($fields),'fields'=>$fields,'legacy_required_fields_unchanged'=>true,'write_performed'=>false];
 }
 public static function discover():array|WP_Error {
  global $wpdb;$table=$wpdb->prefix.'jet_post_types';$out=[];
  foreach(array_keys(MAD4B_Geographic_Route_Registry_V1::LINES) as $type){
   $rows=$wpdb->get_results($wpdb->prepare("SELECT id,slug,status,meta_fields FROM {$table} WHERE slug=%s",$type),ARRAY_A);
   if(!is_array($rows))return new WP_Error('geographic_schema_discovery_failed');
   if(!$rows)continue;
   if(count($rows)!==1||$rows[0]['status']!=='publish')return new WP_Error('geographic_schema_native_owner_ambiguous');
   $raw=(string)$rows[0]['meta_fields'];$fields=maybe_unserialize($raw);
   if(!is_array($fields))return new WP_Error('geographic_schema_native_fields_invalid');
   $plan=self::plan($type,$fields);if(is_wp_error($plan))return $plan;
   $plan['schema_id']=(int)$rows[0]['id'];$plan['before_sha256']=hash('sha256',$raw);$plan['after_sha256']=hash('sha256',serialize($plan['fields']));unset($plan['fields']);$out[]=$plan;
  }
  $relation=null;$rows=$wpdb->get_results($wpdb->prepare("SELECT id,slug,status,meta_fields FROM {$table} WHERE slug=%s",'transportations'),ARRAY_A);
  if(!is_array($rows))return new WP_Error('geographic_schema_discovery_failed');
  if($rows){
   if(count($rows)!==1||$rows[0]['status']!=='publish')return new WP_Error('geographic_schema_native_owner_ambiguous');
   $raw=(string)$rows[0]['meta_fields'];$fields=maybe_unserialize($raw);if(!is_array($fields))return new WP_Error('geographic_schema_native_fields_invalid');
   $relation=self::transport_plan($fields,array_column($out,'post_type'));if(is_wp_error($relation))return $relation;
   $relation['schema_id']=(int)$rows[0]['id'];$relation['before_sha256']=hash('sha256',$raw);$relation['after_sha256']=hash('sha256',serialize($relation['fields']));unset($relation['fields']);
  }
  $rate=null;$rows=$wpdb->get_results($wpdb->prepare("SELECT id,slug,status,meta_fields FROM {$table} WHERE slug=%s",'transport-rates'),ARRAY_A);
  if(!is_array($rows))return new WP_Error('geographic_schema_discovery_failed');
  if($rows){
   if(count($rows)!==1||$rows[0]['status']!=='publish')return new WP_Error('geographic_schema_native_owner_ambiguous');
   $raw=(string)$rows[0]['meta_fields'];$fields=maybe_unserialize($raw);if(!is_array($fields))return new WP_Error('geographic_schema_native_fields_invalid');
   $rate=self::rate_plan($fields,array_column($out,'post_type'));if(is_wp_error($rate))return $rate;
   $rate['schema_id']=(int)$rows[0]['id'];$rate['before_sha256']=hash('sha256',$raw);$rate['after_sha256']=hash('sha256',serialize($rate['fields']));unset($rate['fields']);
  }
  return ['status'=>'read_only_preflight','schemas'=>$out,'transportation_relation_schema'=>$relation,'transport_rate_scope_schema'=>$rate,'schema_mutated'=>false,'post_meta_mutated'=>false];
 }
}
