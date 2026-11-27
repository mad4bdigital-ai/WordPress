<?php
namespace BookingExperience;
if(!defined('ABSPATH'))return;

/** Reuse the existing package taxonomy; never infer eligibility from property type. */
add_action('init',static function(){
 if(taxonomy_exists('package_levels'))register_taxonomy_for_object_type('package_levels','properties');
},99);
function tour_stay_property_package_allowed($rate_id,$property_id,$package_override=null){
 $rate_id=absint($rate_id);$property_id=absint($property_id);
 if(get_post_type($rate_id)!=='tour-rates'||
    !in_array(get_post_status($rate_id),['publish','draft','pending','private'],true)||
    get_post_type($property_id)!=='properties'||get_post_status($property_id)!=='publish')return false;
 $package=$package_override??get_post_meta($rate_id,'related_package_term_id',true);
 if($package!==''&&$package!==null&&(!is_scalar($package)||!ctype_digit((string)$package)))return false;
 $package=(int)$package;
 if($package && !(get_term($package,'package_levels') instanceof \WP_Term))return false;
 $terms=wp_get_object_terms($property_id,'package_levels',['fields'=>'ids']);
 if(is_wp_error($terms))return false;
 if($package && $terms)return in_array($package,array_map('intval',$terms),true);
 // Optional item taxonomy: a pre-existing explicit Rate -> Property link is
 // authoritative when the Property carries no package taxonomy. No discovery.
 $linked=get_post_meta($rate_id,'related_properties_id',true);
 // Older JetEngine single-select Rates legitimately store one published
 // Property ID as a digit string. Read it as a one-item relation without
 // rewriting saved metadata or widening eligibility to a different Property.
 if(is_scalar($linked)&&!is_bool($linked)&&ctype_digit((string)$linked))
   $linked=[(string)$linked];
 if(!is_array($linked)||count($linked)>80)return false;
 foreach($linked as $value){
   if(!is_scalar($value)||is_bool($value)||!ctype_digit((string)$value))return false;
 }
 return in_array($property_id,array_map('absint',$linked),true);
}
add_filter('cx_post_meta/pre_process_key/related_properties_id',static function($processed,$id,$key){
 if(get_post_type($id)!=='tour-rates')return $processed;
 if(!current_user_can('edit_post',$id)||(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE))return true;
 if(!tour_stay_legacy_editor_compatible($id)){tour_stay_stage_notice('tour_stay_typed_editor_not_qualified');return true;}
 if(!array_key_exists($key,$_POST))return true;
 $multiple=$_POST['has_multiple_accommodation_stages']??(tour_stay_has_multiple($id)?'1':'0');
 if((string)$multiple==='1')return true;
 $raw=wp_unslash($_POST[$key]);
 if(is_string($raw))$raw=trim($raw)===''?[]:preg_split('/\s*,\s*/',trim($raw));
 if(!is_array($raw))$raw=[$raw];
 foreach($raw as $property){
  if(!is_scalar($property)||!ctype_digit((string)$property)||get_post_type((int)$property)!=='properties'||get_post_status((int)$property)!=='publish'||!tour_stay_property_package_allowed($id,(int)$property,$_POST['related_package_term_id']??null)){
   tour_stay_stage_notice('tour_property_package_not_allowed');return true;
  }
 }
 // An explicit empty choice still requires the rate package before a manual accommodation edit.
 $package=$_POST['related_package_term_id']??get_post_meta($id,'related_package_term_id',true);
 if(!is_scalar($package)||!ctype_digit((string)$package)||!(int)$package||!get_term((int)$package,'package_levels') instanceof \WP_Term){tour_stay_stage_notice('tour_property_package_required');return true;}
 update_post_meta($id,$key,array_values(array_map('intval',$raw)));return true;
},10,3);

/** Missing helper preserves the historical nonempty-stage meaning without record migration. */
function tour_stay_has_multiple($id){
 $meta=get_post_meta($id);
 if(isset($meta['has_multiple_accommodation_stages']))
  return (string)maybe_unserialize($meta['has_multiple_accommodation_stages'][0])==='1';
 $rows=get_post_meta($id,'_booking_experience_stay_stages_v1',true);
 return is_array($rows)&&!empty($rows);
}
add_filter('get_post_metadata',static function($value,$id,$key,$single){
 if($key!=='has_multiple_accommodation_stages'||$value!==null||get_post_type($id)!=='tour-rates')return $value;
 $meta=get_post_meta($id);
 if(isset($meta[$key]))return $value;
 $inferred=tour_stay_has_multiple($id)?'1':'0';
 return $single?$inferred:[$inferred];
},10,4);

function tour_stay_stage_notice($error){
 set_transient('tour_stay_save_error_'.get_current_user_id(),is_wp_error($error)?$error->get_error_code():$error,60);
}
function tour_stay_stage_normalize($rows){
 if(!is_array($rows))return new \WP_Error('tour_stage_list_invalid');
 foreach($rows as &$row){
  if(!is_array($row))return new \WP_Error('tour_stage_fields_invalid');
  foreach(['properties','transport_ids'] as $key){
   $v=$row[$key]??[];
   if(is_string($v))$v=trim($v)===''?[]:preg_split('/\\s*,\\s*/',trim($v));
   $row[$key]=is_array($v)?array_values($v):$v;
  }
 }
 unset($row);
 return array_values($rows);
}
/** Own this canonical field's save, including hidden/missing-input preservation. */
function tour_stay_native_save($processed,$id,$key,$field=null,$box=null){
 if(get_post_type($id)!=='tour-rates')return $processed;
 if(!current_user_can('edit_post',$id)||(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE)||wp_is_post_revision($id))return true;
 if(!tour_stay_legacy_editor_compatible($id)){tour_stay_stage_notice('tour_stay_typed_editor_not_qualified');return true;}
 $helper=isset($_POST['has_multiple_accommodation_stages'])?wp_unslash($_POST['has_multiple_accommodation_stages']):null;
 if($helper!==null&&!in_array($helper,['0','1'],true)){tour_stay_stage_notice('tour_stage_helper_invalid');return true;}
 $enabled=$helper!==null?$helper==='1':tour_stay_has_multiple($id);
 if(!$enabled||!array_key_exists($key,$_POST))return true;
 $raw=wp_unslash($_POST[$key]);
 // Empty native inputs are intentional only when the enabled repeater was submitted.
 if($raw===''||$raw===[])$rows=[];
 else $rows=tour_stay_stage_normalize($raw);
 if(is_wp_error($rows)){tour_stay_stage_notice($rows);return true;}
 $valid=tour_stay_stage_validate($id,$rows,$_POST['related_package_term_id']??null);
 if(is_wp_error($valid)){tour_stay_stage_notice($valid);return true;}
 if($valid===[])delete_post_meta($id,$key);
 else update_post_meta($id,$key,$valid);
 return true;
}
add_filter('cx_post_meta/pre_process_key/_booking_experience_stay_stages_v1',__NAMESPACE__.'\\tour_stay_native_save',10,5);
foreach(['accommodation_assignment_mode'=>['manual','auto'],'has_multiple_accommodation_stages'=>['0','1'],'prop_use_in_tour_rate_generation'=>['0','1']] as $meta_key=>$allowed){
 add_filter('cx_post_meta/pre_process_key/'.$meta_key,static function($processed,$id,$key)use($allowed){
  if(!current_user_can('edit_post',$id)||(defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE))return true;
  if(get_post_type($id)==='tour-rates'&&!tour_stay_legacy_editor_compatible($id)){tour_stay_stage_notice('tour_stay_typed_editor_not_qualified');return true;}
  if(!array_key_exists($key,$_POST))return true;
  $value=wp_unslash($_POST[$key]);
  if(!is_string($value)||!in_array($value,$allowed,true)){tour_stay_stage_notice('tour_accommodation_setting_invalid');return true;}
  // Do not activate an invalid new plan while preserving the last valid plan.
  if($key==='has_multiple_accommodation_stages'&&$value==='1'&&isset($_POST['_booking_experience_stay_stages_v1'])){
   $raw=wp_unslash($_POST['_booking_experience_stay_stages_v1']);
   $rows=$raw===''?[]:tour_stay_stage_normalize($raw);
   if(is_wp_error($rows)||($rows&&is_wp_error(tour_stay_stage_validate($id,$rows,$_POST['related_package_term_id']??null))))return true;
  }
  update_post_meta($id,$key,$value);return true;
 },10,3);
}

function tour_stay_native_fields(){
 $child=static function($name,$title,$type,$extra=[]) {return array_merge(['name'=>$name,'title'=>$title,'type'=>$type,'options_source'=>'manual'],$extra);};
 $boolean=static function($name,$title,$extra=[]){return array_merge(['name'=>$name,'title'=>$title,'object_type'=>'field','type'=>'radio','options_source'=>'glossary','glossary_id'=>'321','default_val'=>'0','width'=>'50%','show_in_rest'=>false],$extra);};
 $defs=[
  'mode'=>$child('accommodation_assignment_mode','Accommodation Assignment Mode','select',['object_type'=>'field','default_val'=>'manual','width'=>'50%','options'=>[['key'=>'manual','value'=>'Manual custom rate'],['key'=>'auto','value'=>'Automatic generated rate']],'description'=>'Manual rates use authored hotels. Automatic generation discovers opted-in hotels in the linked tour destinations; stage dates and nights still require itinerary inputs.']),
  'helper'=>$boolean('has_multiple_accommodation_stages','Has Multiple Accommodation Stages'),
  'property'=>$boolean('prop_use_in_tour_rate_generation','Use in Tour Rate Generation',['description'=>'Explicit opt-in for hotel discovery during automatic Tour Rate generation. Default False.']),
  'stages'=>[
   'name'=>'_booking_experience_stay_stages_v1','title'=>'Accommodation Stages','object_type'=>'field','type'=>'repeater','width'=>'100%',
   'options'=>[],'options_source'=>'manual','repeater_save_separate'=>false,'repeater_title_field'=>'label','show_in_rest'=>false,
   'conditional_logic'=>true,'conditional_relation'=>'AND','conditions'=>[['field'=>'has_multiple_accommodation_stages','operator'=>'equal','value'=>'1','values'=>[]]],
   'description'=>'One row per itinerary stay. Key must remain stable when rows move. Alternative hotels within a row are OR choices; distinct rows are separate stays. Clearing all rows while enabled makes the plan incomplete.',
   'repeater-fields'=>[
    $child('key','Stable stage key','text'),$child('label','Stage label','text'),
    $child('day_offset','Day offset from departure','number',['min_value'=>0,'max_value'=>365,'step_value'=>1]),
    $child('nights','Nights','number',['min_value'=>1,'max_value'=>90,'step_value'=>1]),
    $child('traveler_group','Traveler group','text',['default_val'=>'all']),
    $child('destination_term_id','Destination term ID','number',['min_value'=>0,'step_value'=>1]),
    $child('properties','Alternative hotels (OR)','posts',['search_post_type'=>['properties'],'is_multiple'=>true]),
    $child('price_policy','Pricing policy','select',['default_val'=>'inquiry','options'=>[['key'=>'inquiry','value'=>'Inquiry'],['key'=>'included','value'=>'Included'],['key'=>'additional','value'=>'Additional']]]),
    $child('transport_ids','Linked internal transportation','posts',['search_post_type'=>['transportations'],'is_multiple'=>true]),
   ],
  ],
 ];
 $index=827100;
 foreach($defs as &$def){$def['id']=++$index;$def['isNested']=false;
  if(isset($def['repeater-fields']))foreach($def['repeater-fields'] as &$child)$child['id']=++$index;
 }unset($def,$child);
 return $defs;
}
/** Explicit installer; no automatic database mutation on normal requests. */
function tour_stay_install_native_fields($backup_dir){
 if(!defined('BOOKING_EXPERIENCE_INSTALL_NATIVE_FIELDS')||!BOOKING_EXPERIENCE_INSTALL_NATIVE_FIELDS)
  return new \WP_Error('tour_stage_install_not_authorized');
 global $wpdb;
 $defs=tour_stay_native_fields();
 foreach([328=>['tour-rates',['mode','helper','stages']],26=>['properties',['property']]] as $id=>$spec){
  $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}jet_post_types WHERE id=%d",$id),ARRAY_A);
  if(!$row||$row['slug']!==$spec[0])return new \WP_Error('tour_stage_definition_mismatch');
  $backup=rtrim($backup_dir,'/').'/jet-definition-'.$id.'.json';
  if(!file_exists($backup)&&file_put_contents($backup,wp_json_encode($row,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))===false)return new \WP_Error('tour_stage_backup_failed');
  $fields=maybe_unserialize($row['meta_fields']);
  if(!is_array($fields))return new \WP_Error('tour_stage_definition_invalid');
  foreach($fields as &$field){
   if($id===328&&($field['name']??'')==='related_properties_id'){
    $conditions=$field['conditions']??[];
    $conditions=array_values(array_filter($conditions,static function($c){return ($c['field']??'')!=='has_multiple_accommodation_stages';}));
    $conditions[]=['field'=>'has_multiple_accommodation_stages','operator'=>'not_equal','value'=>'1','values'=>[]];
    $field['conditions']=$conditions;$field['conditional_logic']=true;$field['conditional_relation']='AND';
   }
  }unset($field);
  foreach($spec[1] as $k){
   $def=$defs[$k];$found=false;
   foreach($fields as &$field)if(($field['name']??'')===$def['name']){$field=array_merge($field,$def);$found=true;}unset($field);
   if(!$found)$fields[]=$def;
  }
  jet_engine()->cpt->data->update_item_in_db(['id'=>$id,'meta_fields'=>$fields]);
 }
 return true;
}

