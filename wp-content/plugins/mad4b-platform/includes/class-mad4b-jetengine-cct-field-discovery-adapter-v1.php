<?php
/** Read-only adapter from JetEngine's registered CCT factories to Platform Field Mapping Discovery. */
defined('ABSPATH') || exit;
final class MAD4B_JetEngine_CCT_Field_Discovery_Adapter_V1 {
 const PROVIDER='jetengine_cct';
 const MAX_CONTEXTS=100;
 const MAX_FIELDS=500;
 const MAX_DEPTH=5;
 public static function boot():void {
  add_filter('mad4b/field_mapping_discovery/contexts',[self::class,'contexts'],20,2);
  add_filter('mad4b/field_mapping_discovery/schema_adapters',[self::class,'schemas'],20,2);
 }
 private static function manager(){
  $class='Jet_Engine\\Modules\\Custom_Content_Types\\Module';
  if(!class_exists($class,false))return null;
  try{$module=$class::instance();$manager=is_object($module)?($module->manager??null):null;
   return is_object($manager)&&get_class($manager)==='Jet_Engine\\Modules\\Custom_Content_Types\\Manager'
    &&is_callable([$manager,'get_content_types'])?$manager:null;
  }catch(Throwable $e){return null;}
 }
 private static function key($value):bool {
  return is_string($value)&&strlen($value)<=120&&preg_match('/^[A-Za-z_][A-Za-z0-9_.:-]*$/D',$value)===1
   &&!preg_match('/(?:password|passwd|secret|token|credential|private[_-]?key|auth[_-]?key|nonce|session)/i',$value);
 }
 public static function contexts($contexts,$contract=null):array {
  if(!is_array($contexts))$contexts=[];$manager=self::manager();if(!$manager)return $contexts;
  try{$types=$manager->get_content_types();if(!is_array($types))return $contexts;
   foreach(array_slice($types,0,self::MAX_CONTEXTS,true) as $slug=>$factory){
    if(!self::validFactory($slug,$factory))continue;
    $name=is_callable([$factory,'get_arg'])?$factory->get_arg('name'):null;
    $contexts['cct:'.$slug]=['kind'=>'cct','slug'=>$slug,'label'=>is_string($name)&&$name!==''?$name:$slug,
      'provider'=>self::PROVIDER];
   }
  }catch(Throwable $e){}
  return $contexts;
 }
 private static function validFactory($slug,$factory):bool {
  return is_string($slug)&&preg_match('/^[a-z0-9_-]{1,80}$/D',$slug)
   &&is_object($factory)&&get_class($factory)==='Jet_Engine\\Modules\\Custom_Content_Types\\Factory'
   &&is_callable([$factory,'get_fields_list'])&&is_object($factory->db??null)
   &&get_class($factory->db)==='Jet_Engine\\Modules\\Custom_Content_Types\\DB'
   &&(string)($factory->args['slug']??'')===$slug
   &&isset($factory->type_id)&&ctype_digit((string)$factory->type_id);
 }
 private static function flatten(array &$out,$slug,$key,$definition,array $prefix,int $depth,int &$budget):array {
  if($depth>self::MAX_DEPTH||$budget<=0)return ['state'=>'partial','ambiguous_count'=>0];
  $budget--;
  if(!is_array($definition))return ['state'=>'partial','ambiguous_count'=>0];
  $name=$definition['name']??$definition['id']??$definition['value']??$key;
  if(!self::key($name))return ['state'=>'partial','ambiguous_count'=>0];
  $type=is_string($definition['type']??null)?$definition['type']:'unknown';
  $children=$definition['fields']??$definition['repeater-fields']??$definition['repeater_fields']??[];
  if(!is_array($children))return ['state'=>'partial','ambiguous_count'=>0];
  $path=array_merge($prefix,[(string)$name]);$nested=[];$state='complete';$ambiguous=0;
  if($children){
   $counts=[];foreach($children as $child){if(is_array($child)){$childName=$child['name']??$child['id']??$child['value']??null;if(self::key($childName))$counts[$childName]=($counts[$childName]??0)+1;}}
   if(count($counts)!==count($children))$state='partial';
   foreach($children as $childKey=>$child){
    $childName=is_array($child)?($child['name']??$child['id']??$child['value']??$childKey):null;
    if(is_string($childName)&&($counts[$childName]??0)>1){$ambiguous++;$state='partial';continue;}
    $result=self::flatten($nested,$slug,$childKey,$child,$path,$depth+1,$budget);
    $ambiguous+=$result['ambiguous_count'];if($result['state']!=='complete')$state='partial';
   }
  }
  $pathString=implode('.',$path);
  $row=['key'=>(string)$name,'path'=>$pathString,'field_id'=>0,'field_type'=>$type,
   'kind'=>self::kind($type),'source'=>'adapter_'.self::PROVIDER,
   'storage'=>$depth===0?'jetengine_cct_row':'jetengine_cct_nested',
   'independent_storage'=>$depth===0,'selectable'=>$depth===0&&self::kind($type)!=='repeater'];
  if($nested){$row['children']=$nested;$row['children_state']=$state;$row['children_ambiguous_count']=$ambiguous;}
  elseif($children){$row['children_state']=$state;$row['children_ambiguous_count']=$ambiguous;}
  $out[]=$row;
  return ['state'=>$state,'ambiguous_count'=>$ambiguous];
 }
 private static function kind(string $type):string {
  $t=strtolower($type);
  if(in_array($t,['number','number-range','number-range-field','range','integer','int','float','decimal'],true))return 'number';
  if(in_array($t,['date','datetime','time'],true))return 'date';
  if(in_array($t,['select','radio','checkbox','switcher','checkboxes'],true))return 'choice';
  if($t==='repeater')return 'repeater';
  if(in_array($t,['media','gallery','image'],true))return 'media';
  return 'scalar';
 }
 public static function schemas($schemas,$context):array {
  if(!is_array($schemas))$schemas=[];
  if(!is_array($context)||($context['kind']??'')!=='cct'||!is_string($context['slug']??null))return $schemas;
  $manager=self::manager();if(!$manager)return $schemas;
  try{
   $slug=$context['slug'];$factory=$manager->get_content_types($slug);
   if(!self::validFactory($slug,$factory))return $schemas;
   $definitions=$factory->get_fields_list('all','blocks');if(!is_array($definitions))return $schemas;
   $out=[];$budget=self::MAX_FIELDS;$state='complete';$ambiguous=0;$counts=[];
   foreach($definitions as $key=>$definition){
    $name=is_array($definition)?($definition['name']??$definition['id']??$definition['value']??$key):$key;
    if(is_string($name))$counts[$name]=($counts[$name]??0)+1;
   }
   foreach($definitions as $key=>$definition){
    $name=is_array($definition)?($definition['name']??$definition['id']??$definition['value']??$key):$key;
    if(is_string($name)&&($counts[$name]??0)>1){$state='partial';$ambiguous++;continue;}
    $result=self::flatten($out,$slug,$key,$definition,[],0,$budget);
    if($result['state']!=='complete')$state='partial';$ambiguous+=$result['ambiguous_count'];
   }
   if(count($definitions)>self::MAX_FIELDS||$budget<=0)$state='partial';
   $schemas[self::PROVIDER]=['context_kind'=>'cct','context_slug'=>$slug,'complete'=>$state==='complete',
    'enumeration_state'=>$state,'ambiguous_count'=>$ambiguous,'definition_count'=>count($definitions),
    'factory_id'=>(string)$factory->type_id,'fields'=>[]];
   foreach($out as $field){
    $path=$field['path'];
    $schemas[self::PROVIDER]['fields'][$path]=[
     'field_type'=>$field['field_type'],'storage'=>$field['storage'],
     'independent_storage'=>$field['independent_storage'],'selectable'=>$field['selectable'],
     'path'=>$path,'source'=>$field['source'],'kind'=>$field['kind'],
     'children'=>$field['children']??[],'children_state'=>$field['children_state']??'complete',
     'children_ambiguous_count'=>$field['children_ambiguous_count']??0,
    ];
   }
  }catch(Throwable $e){}
  return $schemas;
 }
}
