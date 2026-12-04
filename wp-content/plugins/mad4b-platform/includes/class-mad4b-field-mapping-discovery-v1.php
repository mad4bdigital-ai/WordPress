<?php
/**
 * Plugin Name: MAD4B Shared Field Mapping Discovery
 * Description: Read-only, context-exact WordPress and JetEngine schema discovery shared by catalog and commercial mappings.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Field_Mapping_Discovery_V1 {
 const CONTRACT='mad4b.field-mapping-discovery.v1';
 const MAX_FIELDS=500;
 const MAX_DEPTH=5;
 private static function valid($key):bool {
  return is_string($key)&&strlen($key)<=120
   &&preg_match('/^[A-Za-z_][A-Za-z0-9_.:-]*$/D',$key)===1
   &&!preg_match('/(?:password|passwd|secret|token|credential|private[_-]?key|auth[_-]?key|nonce|session)/i',$key);
 }
 private static function kind(string $type):string {
  $t=strtolower($type);
  if(in_array($t,['number','number-range','number-range-field','range','integer','int','float','decimal'],true))return 'number';
  if(in_array($t,['date','datetime','time'],true))return 'date';
  if(in_array($t,['select','radio','checkbox','switcher','checkboxes'],true))return 'choice';
  if(in_array($t,['repeater'],true))return 'repeater';
  if(in_array($t,['media','gallery','image'],true))return 'media';
  return 'scalar';
 }
 private static function nested(array $defs,array $prefix,int $depth,int &$budget):array {
  $out=[];$counts=[];$ambiguous=0;$ambiguousNames=[];$partial=false;
  if($depth>self::MAX_DEPTH)return ['state'=>'partial','fields'=>[],'ambiguous_count'=>0];
  foreach($defs as $def){
   if($budget--<=0)return ['state'=>'partial','fields'=>$out,'ambiguous_count'=>$ambiguous];
   if(!is_array($def)||!self::valid($def['name']??null))continue;
   $counts[$def['name']]=($counts[$def['name']]??0)+1;
  }
  foreach($defs as $def){
   if(!is_array($def)||!self::valid($def['name']??null))continue;
   if(($counts[$def['name']]??0)!==1){if(!isset($ambiguousNames[$def['name']])){$ambiguous++;$ambiguousNames[$def['name']]=true;}$partial=true;continue;}
   $name=$def['name'];if(($def['object_type']??'field')!=='field'||($def['type']??'')==='html')continue;
   $path=array_merge($prefix,[$name]);$type=(string)($def['type']??'unknown');
   $row=['key'=>$name,'path'=>implode('.',$path),'field_id'=>absint($def['id']??0),
    'field_type'=>$type,'kind'=>self::kind($type),'source'=>'jetengine_meta_box',
    'storage'=>'nested_meta','independent_storage'=>false,'selectable'=>self::kind($type)!=='repeater'];
   if(self::kind($type)==='repeater'){
    $child=self::nested((array)($def['repeater-fields']??[]),$path,$depth+1,$budget);
    $row['children']=$child['fields'];$row['children_state']=$child['state'];$row['children_ambiguous_count']=$child['ambiguous_count']??0;$ambiguous+=$child['ambiguous_count']??0;if($child['state']!=='complete')$partial=true;
   }
   $out[]=$row;
  }
  return ['state'=>$partial?'partial':'complete','fields'=>$out,'ambiguous_count'=>$ambiguous];
 }
 public static function contexts():array {
  $out=[];
  foreach(get_post_types(['show_ui'=>true],'objects') as $slug=>$object)
   if($slug!=='attachment')$out['post_type:'.$slug]=['kind'=>'post_type','slug'=>$slug,'label'=>$object->labels->singular_name??$slug];
  foreach(get_taxonomies(['show_ui'=>true],'objects') as $slug=>$object)
   $out['taxonomy:'.$slug]=['kind'=>'taxonomy','slug'=>$slug,'label'=>$object->labels->singular_name??$slug];
  // Provider-owned contexts (for example JetEngine CCTs) are added without
  // teaching the core about vendor-specific storage or row identity.
  $provided=apply_filters('mad4b/field_mapping_discovery/contexts',[],self::CONTRACT);
  if(is_array($provided))foreach(array_slice($provided,0,100,true) as $key=>$context){
   if(!is_array($context)||!is_string($context['kind']??null)||!is_string($context['slug']??null)||
      !preg_match('/^[a-z][a-z0-9_-]{1,31}$/D',$context['kind'])||!self::valid($context['slug'])||
      !is_string($context['label']??null))continue;
   $out[$context['kind'].':'.$context['slug']]=['kind'=>$context['kind'],'slug'=>$context['slug'],
      'label'=>$context['label'],'provider'=>$context['provider']??'adapter'];
  }
  ksort($out);return $out;
 }
 public static function discover(string $kind,string $slug):array|WP_Error {
  if(!self::valid($slug)||!preg_match('/^[a-z][a-z0-9_-]{1,31}$/D',$kind))return new WP_Error('field_discovery_context_invalid');
  $native=in_array($kind,['post_type','taxonomy'],true);
  $contexts=self::contexts();$contextKey=$kind.':'.$slug;
  if(!isset($contexts[$contextKey]))return new WP_Error('field_discovery_context_unavailable');
  $object=$native?($kind==='post_type'?get_post_type_object($slug):get_taxonomy($slug)):true;
  if(!$object||($native&&empty($object->show_ui)))return new WP_Error('field_discovery_context_unavailable');
  $fields=[];$incomplete=[];$wpType=$kind==='post_type'?'post':($kind==='taxonomy'?'term':null);
  $registered=$native?get_registered_meta_keys($wpType,$slug):[];
  if(!is_array($registered))$incomplete[]='wordpress_meta_registry_unavailable';
  else {
   if(count($registered)>self::MAX_FIELDS)$incomplete[]='wordpress_definition_incomplete';
   foreach(array_slice($registered,0,self::MAX_FIELDS,true) as $key=>$def){
   if(!self::valid($key)||!is_array($def))continue;
   $type=is_string($def['type']??null)?$def['type']:'unknown';
   $fields[$key]=['key'=>$key,'path'=>$key,'field_id'=>0,'field_type'=>$type,
    'kind'=>self::kind($type),'source'=>'wordpress_registered_meta',
    'storage'=>$kind==='taxonomy'?'term_meta_api':($kind==='post_type'?'post_meta_api':'provider_owned'),'independent_storage'=>true,
    'selectable'=>self::kind($type)!=='repeater','show_in_rest'=>!empty($def['show_in_rest'])];
   }
  }
  $jet=['available'=>false,'context_found'=>false,'context_basis'=>$native?'unavailable':'provider_context'];
  if($native&&function_exists('jet_engine')){
   try{
    $engine=jet_engine();$boxes=is_object($engine)?($engine->meta_boxes??null):null;
    if(is_object($boxes)){
     $jet['available']=true;$group=null;
     if(is_callable([$boxes,'get_fields_for_context'])){
      $group=$boxes->get_fields_for_context($kind==='taxonomy'?'taxonomy':'post_type',$slug);
      $jet['context_basis']='native_typed_context';
     }elseif(is_callable([$boxes,'get_registered_fields'])){
      $registeredJet=$boxes->get_registered_fields();
      $collision=$kind==='post_type'?taxonomy_exists($slug):post_type_exists($slug);
      if($collision){$incomplete[]='legacy_jetengine_context_ambiguous';$jet['context_basis']='ambiguous_legacy_context';}
      else{$group=is_array($registeredJet)?($registeredJet[$slug]??[]):null;$jet['context_basis']='legacy_untyped_context';}
     }
     if(is_array($group)){
      $jet['context_found']=true;$seen=[];
      foreach(array_slice($group,0,self::MAX_FIELDS) as $def){
       if(!is_array($def)||!self::valid($def['name']??null))continue;
       $key=$def['name'];$type=is_string($def['type']??null)?$def['type']:'unknown';
       $nested=[];$nestedState='complete';$nestedAmbiguous=0;
       if(self::kind($type)==='repeater'){$budget=250;$result=self::nested((array)($def['repeater-fields']??[]),[$key],1,$budget);$nested=$result['fields'];$nestedState=$result['state'];$nestedAmbiguous=$result['ambiguous_count']??0;if($nestedState!=='complete')$incomplete[]='nested_field_definition_incomplete';}
       elseif(!empty($def['repeater-fields']))$nestedState='non_repeater_review';
       $fields[$key]=['key'=>$key,'path'=>$key,'field_id'=>absint($def['id']??0),
        'field_type'=>$type,'kind'=>self::kind($type),'source'=>'jetengine_meta_box',
        'storage'=>$kind==='taxonomy'?'term_meta_api':'post_meta_api','independent_storage'=>true,'selectable'=>self::kind($type)!=='repeater',
        'show_in_rest'=>!empty($def['show_in_rest']),'children'=>$nested,'children_state'=>$nestedState,'children_ambiguous_count'=>$nestedAmbiguous];
      }
      if(count($group)>self::MAX_FIELDS)$incomplete[]='jetengine_definition_limit';
     }elseif($jet['context_basis']!=='ambiguous_legacy_context')$incomplete[]='jetengine_context_not_found';
    }
   }catch(Throwable $e){$incomplete[]='jetengine_discovery_failed';}
  }
  $adapterContext=['kind'=>$kind,'slug'=>$slug,'contract'=>self::CONTRACT];
  $adapters=apply_filters('mad4b/field_mapping_discovery/schema_adapters',[], $adapterContext);
  if(!is_array($adapters))$incomplete[]='schema_adapter_registry_invalid';
  else foreach(array_slice($adapters,0,20,true) as $provider=>$adapter){
   if(!is_string($provider)||!preg_match('/^[a-z][a-z0-9_-]{1,63}$/D',$provider)||!is_array($adapter)){$incomplete[]='schema_adapter_invalid';continue;}
   if(($adapter['context_kind']??$kind)!==$kind||($adapter['context_slug']??$slug)!==$slug)continue;
   if(($adapter['complete']??false)!==true)$incomplete[]='schema_adapter_incomplete_'.$provider;
   $adapterFields=$adapter['fields']??[];if(!is_array($adapterFields)){$incomplete[]='schema_adapter_fields_invalid_'.$provider;continue;}
   foreach(array_slice($adapterFields,0,self::MAX_FIELDS,true) as $key=>$definition){
    if(!self::valid($key)||!is_array($definition)){$incomplete[]='schema_adapter_field_invalid_'.$provider;continue;}
    $fieldType=is_string($definition['field_type']??null)?$definition['field_type']:'unknown';
    $storage=is_string($definition['storage']??null)?$definition['storage']:'provider_owned';
    $independent=($definition['independent_storage']??false)===true;
    $row=['key'=>is_string($definition['key']??null)?$definition['key']:$key,
     'path'=>is_string($definition['path']??null)?$definition['path']:$key,'field_id'=>0,'field_type'=>$fieldType,
     'kind'=>self::kind($fieldType),'source'=>'adapter_'.$provider,'storage'=>$storage,
     'independent_storage'=>$independent,
     'selectable'=>($definition['selectable']??false)===true && $independent];
    if(is_array($definition['children']??null)){
     $row['children']=[];
     foreach(array_slice($definition['children'],0,self::MAX_FIELDS,true) as $childIndex=>$child){
      if(!is_array($child)){$incomplete[]='schema_adapter_child_invalid_'.$provider;continue;}
      $childPath=is_string($child['path']??null)?$child['path']:(is_string($child['key']??null)?$row['path'].'.'.$child['key']:$row['path'].'.'.$childIndex);
      if(!self::valid($childPath)){$incomplete[]='schema_adapter_child_invalid_'.$provider;continue;}
      $childType=is_string($child['field_type']??null)?$child['field_type']:'unknown';
      $childStorage=is_string($child['storage']??null)?$child['storage']:'nested_provider';
      $row['children'][]=['key'=>$child['key']??$childPath,'path'=>$childPath,
       'field_id'=>0,'field_type'=>$childType,'kind'=>self::kind($childType),
       'source'=>'adapter_'.$provider,'storage'=>$childStorage,'independent_storage'=>false,'selectable'=>false,
       'children'=>(array)($child['children']??[])];
     }
     $row['children_state']=$definition['children_state']??'complete';
     $row['children_ambiguous_count']=(int)($definition['children_ambiguous_count']??0);
    }
    $fields[$key]=$row;
   }
  }
  if(!$native&&!$fields)$incomplete[]='schema_adapter_fields_unavailable';
  ksort($fields,SORT_STRING);$list=array_values($fields);
  $fingerprint=hash('sha256',wp_json_encode(['contract'=>self::CONTRACT,'kind'=>$kind,'slug'=>$slug,'context_provider'=>$contexts[$contextKey]['provider']??'wordpress','fields'=>$list,'incomplete'=>$incomplete]));
  return ['contract'=>self::CONTRACT,'kind'=>$kind,'slug'=>$slug,'context_provider'=>$contexts[$contextKey]['provider']??'wordpress','fields'=>$list,
   'field_count'=>count($list),'jetengine'=>$jet,'enumeration_complete'=>!$incomplete,
   'incomplete_reasons'=>array_values(array_unique($incomplete)),'schema_fingerprint'=>$fingerprint,
   'read_only'=>true,'values_read'=>false,'mutations_performed'=>false];
 }
 private static function find_field(array $rows,string $path):?array {
  foreach($rows as $row){if(($row['path']??null)===$path)return $row;$found=self::find_field((array)($row['children']??[]),$path);if($found)return $found;}
  return null;
 }
 public static function field(array $schema,string $path):?array {return self::find_field((array)($schema['fields']??[]),$path);}
}
