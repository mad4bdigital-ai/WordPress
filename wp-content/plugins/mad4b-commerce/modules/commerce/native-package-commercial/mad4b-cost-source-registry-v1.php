<?php
/** Plugin Name: MAD4B Dynamic Cost Source Registry
 * Tenant-scoped reference mappings. No receipt signing or commercial price authority.
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Pricing_Page_Context_V1',false)) require_once __DIR__.'/000-mad4b-pricing-page-context.php';
final class MAD4B_Cost_Source_Registry_V1 {
 const OPTION='mad4b_cost_source_registry_v1';
 const PAGE='mad4b-cost-source-registry';
 const BASIS=['per_person','per_person_night','per_room_night','per_cabin_night','per_guide_day','per_vehicle','per_trip','per_group','per_day','per_item','per_stay','per_person_trip','per_cabin_trip'];
 static function manageable():bool {return current_user_can('manage_options')&&current_user_can('commerce_manage_pricing');}
 static function validKey($v):bool {return is_string($v)&&preg_match('/^[a-zA-Z0-9_:-]{1,100}$/D',$v)===1;}
 static function validFieldPath($v):bool {if(!is_string($v)||strlen($v)>120)return false;foreach(explode('.',$v) as $part)if(!self::validKey($part))return false;return true;}
 static function basisDefinitions():array {
  $base=array_combine(self::BASIS,self::BASIS);
  $registered=apply_filters('mad4b/cost_source/basis_definitions',$base);
  if(!is_array($registered))return $base;$out=[];
  foreach($registered as $key=>$label){if(self::validKey($key)&&is_string($label)&&strlen($label)<=100)$out[$key]=$label;}
  return $out?:$base;
 }
 static function schema(string $kind,string $slug):array|WP_Error {
  if(!class_exists('MAD4B_Field_Mapping_Discovery_V1',false))return new WP_Error('cost_field_discovery_unavailable');
  return MAD4B_Field_Mapping_Discovery_V1::discover($kind,$slug);
 }
 static function providers():array {
  $defaults=[
   ''=>'Generic reference',
   'company_hotel_sheet'=>'Company hotel sheet — verified cost value only',
   'google_sheets_sync'=>'Google Sheets cost sync — reference metadata',
   'company_tour_sheet'=>'Company tour sheet — dynamic cost + markup',
   'company_transport_sheet'=>'Company transport sheet — dynamic cost + markup',
   'native_cct'=>'Native JetEngine CCT — internal cost table',
  ];
  if(function_exists('get_option')){
   $opt=get_option('mad4b_cost_source_providers_v1',[]);
   if(is_array($opt)){
    foreach($opt as $pk=>$pv){
     if(!is_string($pk)||($pk!==''&&!preg_match('/^[a-z0-9][a-z0-9_-]{1,63}$/D',$pk)))continue;
     if(is_array($pv)){
      if(isset($pv['enabled'])&&!$pv['enabled'])continue;
      $defaults[$pk]=is_string($pv['label']??null)?$pv['label']:$pk;
     }elseif(is_string($pv)){
      $defaults[$pk]=$pv;
     }
    }
   }
  }
  $filtered=function_exists('apply_filters')?apply_filters('mad4b/cost-source-registry/providers',$defaults):$defaults;
  if(function_exists('apply_filters'))$filtered=apply_filters('mad4b_cost_source_admitted_providers_v1',$filtered);
  if(!is_array($filtered))return $defaults;
  $out=[''=>'Generic reference'];
  foreach($filtered as $k=>$label){
   if(!is_string($k)||!is_string($label))continue;
   if($k!==''&&!preg_match('/^[a-z0-9][a-z0-9_-]{1,63}$/D',$k))continue;
   $out[$k]=$label;
  }
  return $out;
 }
 static function extra_meta_keys():array {
  return ['profit_override_mode_field','profit_override_percent_field','sheet_id_field','sheet_gid_field','sheet_row_field','sync_status_field'];
 }
 static function validate_field_map(string $kind,string $slug,array $map,string $fingerprint):array|WP_Error {
  $schema=self::schema($kind,$slug);if(is_wp_error($schema))return $schema;
  if(!hash_equals((string)$schema['schema_fingerprint'],$fingerprint))return new WP_Error('cost_schema_changed_refresh_mapping');
  $blocking=array_values(array_diff((array)($schema['incomplete_reasons']??[]),['nested_field_definition_incomplete']));
  if($blocking)return new WP_Error('cost_schema_discovery_incomplete',implode(',',$blocking));
  $out=[];$requirements=['amount'=>'number','currency'=>'choice_or_scalar','unit'=>'choice_or_scalar','cost_role'=>'choice_or_scalar','document_ref'=>'choice_or_scalar','document_sha256'=>'choice_or_scalar','document_signature'=>'choice_or_scalar','document_key_id'=>'choice_or_scalar','supplier_ref'=>'choice_or_scalar','valid_from'=>'date','valid_to'=>'date','service_date'=>'date','profit_override_mode'=>'choice_or_scalar','profit_override_percent'=>'number','sheet_id'=>'choice_or_scalar','sheet_gid'=>'choice_or_scalar','sheet_row'=>'number','sync_status'=>'choice_or_scalar'];
  foreach($requirements as $semantic=>$expected){
   $path=$map[$semantic]??'';
   // Persisted mappings contain the normalized descriptor; editor submissions
   // contain a path string. Always rediscover the descriptor from the live schema.
   if(is_array($path))$path=$path['path']??'';
   if($path==='')continue;
   if(!self::validFieldPath($path))return new WP_Error('cost_field_mapping_invalid');
   $field=MAD4B_Field_Mapping_Discovery_V1::field($schema,$path);
   if(!$field||empty($field['selectable'])||empty($field['independent_storage']))return new WP_Error('cost_field_not_selectable');
   $actual=$field['kind']??'scalar';
   if(($expected==='number'&&$actual!=='number')||($expected==='choice_or_scalar'&&!in_array($actual,['choice','scalar'],true))||($expected==='date'&&$actual!=='date'))return new WP_Error('cost_field_type_mismatch_'.$semantic);
   $out[$semantic]=['path'=>$field['path'],'field_id'=>(int)$field['field_id'],'field_type'=>$field['field_type'],'source'=>$field['source'],'storage'=>$field['storage']];
  }
  if(empty($out['amount']))return new WP_Error('cost_amount_field_required');
  return ['field_map'=>$out,'schema_fingerprint'=>$fingerprint,'schema_contract'=>$schema['contract']];
 }
 static function eligible(string $kind,string $slug):bool {
  if($kind==='post_type'){
   $o=get_post_type_object($slug);
   return $o&&$o->show_ui&&!in_array($slug,['attachment','shop_order','shop_order_refund','shop_coupon','tour_orders','tour_bookings','revision','user_request'],true);
  }
  if($kind==='taxonomy'){$o=get_taxonomy($slug);return $o&&$o->show_ui;}
  if($kind==='cct'){
   if(!class_exists('MAD4B_Field_Mapping_Discovery_V1',false))return false;
   $contexts=MAD4B_Field_Mapping_Discovery_V1::contexts();
   return isset($contexts['cct:'.$slug])&&($contexts['cct:'.$slug]['provider']??'')==='jetengine_cct';
  }
  return false;
 }
 static function validate(array $in):array|WP_Error {
  $kind=$in['kind']??'';$slug=$in['slug']??'';
  if(!is_string($kind)||!is_string($slug)||!self::eligible($kind,$slug))return new WP_Error('cost_source_type_invalid');
  $amount=$in['amount_field']??'';$relation=$in['relation_field']??'';
  $currency=$in['currency']??'';$basis=$in['basis']??'';
  $currencyField=$in['currency_field']??'';$basisField=$in['basis_field']??'';
  if(!self::validKey($amount)||!is_string($relation)||($relation!==''&&!self::validKey($relation))||
   ($kind==='taxonomy'&&$relation!=='')||($kind==='cct'&&((int)($in['relation_id']??0)<1||$relation!==''))||
   !is_string($currencyField)||($currencyField!==''&&!self::validKey($currencyField))||
   !is_string($basisField)||($basisField!==''&&!self::validKey($basisField))||
   (!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency))||!array_key_exists($basis,self::basisDefinitions()))
   return new WP_Error('cost_source_mapping_invalid');
  $provider=$in['source_provider']??'';
  if(!array_key_exists($provider,self::providers())||
   ($provider==='company_hotel_sheet'&&($kind!=='post_type'||$slug!=='property-rates'||$relation!==''||
   !empty($in['relation_id'])||!empty($in['repeater_field'])||
   (empty($in['field_map'])&&($amount!=='base_amount'||$currencyField!=='currency'||$basisField!=='prop_price_unit')))))
   return new WP_Error('cost_source_provider_mapping_invalid');
  // Only numeric cost references; never return arbitrary meta, secrets, callbacks or SQL.
  $base=['kind'=>$kind,'slug'=>$slug,'amount_field'=>$amount,'relation_field'=>$relation,
   'currency'=>$currency,'basis'=>$basis,'currency_field'=>$currencyField,'basis_field'=>$basisField,'role'=>'unverified_cost_reference','source_provider'=>$provider];
  foreach(self::extra_meta_keys() as $ek){
   $ev=$in[$ek]??'';
   if(!is_string($ev)||($ev!==''&&!self::validKey($ev)))return new WP_Error('cost_source_mapping_invalid');
   $base[$ek]=$ev;
  }
  if(array_key_exists('field_map',$in)||array_key_exists('schema_fingerprint',$in)){
   if(!is_array($in['field_map']??null)||!is_string($in['schema_fingerprint']??null))return new WP_Error('cost_field_map_contract_invalid');
   $mapped=self::validate_field_map($kind,$slug,$in['field_map'],$in['schema_fingerprint']);
   if(is_wp_error($mapped))return $mapped;
   $base=array_merge($base,$mapped);
   $base['amount_field']=$mapped['field_map']['amount']['path'];
   $base['currency_field']=$mapped['field_map']['currency']['path']??$currencyField;
   $base['basis_field']=$mapped['field_map']['unit']['path']??$basisField;
   foreach(['profit_override_mode'=>'profit_override_mode_field','profit_override_percent'=>'profit_override_percent_field','sheet_id'=>'sheet_id_field','sheet_gid'=>'sheet_gid_field','sheet_row'=>'sheet_row_field','sync_status'=>'sync_status_field'] as $sem=>$mk){
    if(!empty($mapped['field_map'][$sem]['path']))$base[$mk]=$mapped['field_map'][$sem]['path'];
   }
  }
  if(!class_exists('MAD4B_Cost_Component_Rules_V1'))return $base;
  $extra=MAD4B_Cost_Component_Rules_V1::normalize($in,$base);
  return is_wp_error($extra)?$extra:array_merge($base,$extra);
 }
 static function mappingKey(array $v):string {
  $key=$v['kind'].':'.$v['slug'].':'.$v['amount_field'];
  if(!empty($v['relation_id'])||!empty($v['repeater_field'])||!empty($v['component_key'])||!empty($v['relation_field'])||!empty($v['field_map']))
   $key.=':'.substr(hash('sha256',wp_json_encode([$v['relation_id']??0,$v['relation_direction']??'children',
     $v['repeater_field']??'',$v['component_key']??'',$v['relation_field']??'',
     $v['field_map']??[],$v['schema_fingerprint']??''])),0,20);
  return $key;
 }
 static function mappings():array {
  $stored=get_option(self::OPTION,[]);$out=[];
  foreach(is_array($stored)?$stored:[] as $raw){
   if(!is_array($raw))continue;$v=self::validate($raw);
   if(!is_wp_error($v))$out[self::mappingKey($v)]=$v;
  }
  ksort($out);return $out;
 }
 static function types(array $native):array {
  foreach(self::mappings() as $m)if($m['kind']==='post_type'){
   $o=get_post_type_object($m['slug']);$native[$m['slug']]=$o->labels->singular_name??$m['slug'];
  }
  return $native;
 }
 static function amount($raw):?string {
  if(!is_string($raw)&&!is_int($raw)&&!is_float($raw))return null;
  $s=(string)$raw;
  return preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,4})?$/D',$s)&&(float)$s>0?$s:null;
 }
 private static function cctRecord(string $slug,int $id,array $mapping):?array {
  if(!current_user_can('commerce_manage_pricing'))return null;
  $class='Jet_Engine\\Modules\\Custom_Content_Types\\Module';
  if(!class_exists($class,false))return null;
  try{
   $module=$class::instance();$manager=is_object($module)?($module->manager??null):null;
   if(!is_object($manager)||get_class($manager)!=='Jet_Engine\\Modules\\Custom_Content_Types\\Manager'||!is_callable([$manager,'get_content_types']))return null;
   $factory=$manager->get_content_types($slug);
   if(!is_object($factory)||get_class($factory)!=='Jet_Engine\\Modules\\Custom_Content_Types\\Factory'||
      ($factory->args['slug']??null)!==$slug||!is_callable([$factory,'get_fields_list']))return null;
   $db=$factory->db??null;
   if(!is_object($db)||get_class($db)!=='Jet_Engine\\Modules\\Custom_Content_Types\\DB'||!is_callable([$db,'query']))return null;
   $rows=$db->query([['field'=>'_ID','operator'=>'=','value'=>$id,'type'=>'integer']],1,0,[]);
   if(!is_array($rows)||count($rows)!==1)return null;
   $record=reset($rows);$record=is_object($record)?get_object_vars($record):$record;
   if(!is_array($record)||(int)($record['_ID']??0)!==$id)return null;
   $schema=self::schema('cct',$slug);if(is_wp_error($schema)||empty($schema['enumeration_complete']))return null;
   foreach(['amount','currency','unit','cost_role'] as $semantic){
    $path=$mapping['field_map'][$semantic]['path']??null;
    if($path!==null&&(!is_string($path)||strpos($path,'.')!==false||!array_key_exists($path,$record)))return null;
   }
   return $record;
  }catch(Throwable $e){return null;}
 }
 static function rows(int $id,string $type):array {
  if(!current_user_can('commerce_manage_pricing')||!current_user_can('edit_post',$id))return [];
  $out=[];
  foreach(self::mappings() as $key=>$m){
   $slug=$m['slug'];$kind=$m['kind'];$ids=[];
   if($kind==='taxonomy'){
    if(!is_object_in_taxonomy($type,$slug))continue;
    $terms=wp_get_object_terms($id,$slug,['fields'=>'ids']);
    if(is_wp_error($terms))continue;
    $ids=$terms;
   }elseif(!empty($m['relation_id'])){
    $r=MAD4B_Cost_Component_Rules_V1::relation((int)$m['relation_id']);
    $ends=MAD4B_Cost_Component_Rules_V1::relationEndpoints($r);
    if(!$ends||$ends[$m['relation_direction']==='children'?'parent':'child']!==$type)continue;
    $ids=MAD4B_Cost_Component_Rules_V1::linked($id,$type,$m);
    if(is_wp_error($ids)){
     $out[]=['component'=>$key,'source'=>'registry:'.$key,'status'=>'missing','value'=>['entity_kind'=>$kind,'entity_type'=>$slug,'entity_id'=>0,'amount'=>null,'currency'=>null,'basis'=>null,'mapping'=>$m,'issue'=>$ids->get_error_code(),'included_in_commercial_total'=>false,'commercially_authorized'=>false,'cost_receipt_qualified'=>false]];
     continue;
    }
   }elseif($type===$slug)$ids=[$id];
   elseif($m['relation_field']!==''){
    $raw=get_post_meta($id,$m['relation_field'],true);
    $ids=is_array($raw)?$raw:[$raw];
    if($raw===''||$raw===null)continue;
   }else continue;
   $begin=count($out);
   $overflow=count($ids)>50;
   $seen=[];
   foreach(array_slice($ids,0,50) as $raw){
    if(!is_scalar($raw)||!preg_match('/^[1-9][0-9]*$/D',(string)$raw))continue;
    $sid=(int)$raw;if(isset($seen[$sid]))continue;$seen[$sid]=true;
    if($kind==='cct'){
     $record=self::cctRecord($slug,$sid,$m);
     if(!$record){
      $out[]=['component'=>$slug.' #'.$sid,'source'=>'registry:'.$key,'status'=>'missing',
       'value'=>['entity_kind'=>'cct','entity_type'=>$slug,'entity_id'=>$sid,'amount'=>null,'currency'=>null,'basis'=>null,
        'mapping'=>$m,'issue'=>'cct_row_unavailable','cost_role_classification'=>'unverified',
        'commercially_authorized'=>false,'cost_receipt_qualified'=>false,'included_in_commercial_total'=>false]];
      continue;
     }
     $read=static fn($field)=>$record[$field]??null;$label=$slug.' #'.$sid;$url=null;
    }elseif($kind==='taxonomy'){
     $term=get_term($sid,$slug);
     if(!$term||is_wp_error($term)||!current_user_can('edit_term',$sid))continue;
     $read=static fn($field)=>get_term_meta($sid,$field,true);$label=$term->name;
     $url=get_edit_term_link($sid,$slug);
    }elseif($kind==='post_type'){
     if(get_post_type($sid)!==$slug||!current_user_can('edit_post',$sid))continue;
     $read=static fn($field)=>get_post_meta($sid,$field,true);$label=get_the_title($sid);
     $url=get_edit_post_link($sid,'raw');
    }else continue;
    $m=array_merge(['repeater_field'=>'','row_key_field'=>''],$m);
    $values=class_exists('MAD4B_Cost_Component_Rules_V1')?MAD4B_Cost_Component_Rules_V1::values(
      $m['repeater_field']!==''?$read($m['repeater_field']):null,$m,$read):
      [['row_key'=>null,'amount'=>$read($m['amount_field']),'currency'=>$m['currency_field']!==''?$read($m['currency_field']):$m['currency'],'basis'=>$m['basis_field']!==''?$read($m['basis_field']):$m['basis']]];
    $sourceAdmission=null;
    if(($m['source_provider']??'')==='company_hotel_sheet'){
     $sourceAdmission=class_exists('MAD4B_Company_Cost_Source_Admission_V1',false)?
      MAD4B_Company_Cost_Source_Admission_V1::verify($sid):['qualified'=>false,'reason'=>'source_provider_unavailable'];
    }
    foreach($values as $v){
     $amount=self::amount($v['amount']);
     if(is_array($sourceAdmission)&&empty($sourceAdmission['qualified']))$amount=null;
     $currency=is_string($v['currency']??null)&&preg_match('/^[A-Z]{3}$/D',strtoupper(trim($v['currency'])))?strtoupper(trim($v['currency'])):null;
     $basis=is_string($v['basis']??null)&&array_key_exists($v['basis'],self::basisDefinitions())?$v['basis']:null;
     $qualification=['contract'=>'mad4b.cost-source-value-qualification.v1','value_validated'=>false,'qualified'=>false,'admission_state'=>'unavailable','reason'=>'qualification_service_unavailable','commercially_authorized'=>false,'cost_receipt_qualified'=>false,'included_in_commercial_total'=>false];
     $evidence=['contract'=>'mad4b.cost-source-evidence-binding.v1','evidence_bound'=>false,'evidence_verified'=>false,'authority_verified'=>false,'qualified'=>false,'admission_state'=>'not_configured','reason'=>'supplier_evidence_not_mapped','commercially_authorized'=>false,'cost_receipt_qualified'=>false,'included_in_commercial_total'=>false];
     if(class_exists('MAD4B_Cost_Source_Qualification_V1',false)&&$amount!==null&&$currency!==null&&$basis!==null){
      $qualification=MAD4B_Cost_Source_Qualification_V1::evaluate($m+['mapping_key'=>$key],[
       'entity_id'=>$sid,'owner_id'=>$id,'owner_type'=>$type,'row_key'=>$v['row_key'],'amount'=>$amount,'currency'=>$currency,'basis'=>$basis,'cost_role'=>$v['cost_role']??null]);
      $evidence=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($m+['mapping_key'=>$key],[
       'entity_id'=>$sid,'owner_id'=>$id,'owner_type'=>$type,'row_key'=>$v['row_key'],'amount'=>$amount,'currency'=>$currency,'basis'=>$basis,'cost_role'=>$v['cost_role']??null,
       'document_ref'=>$v['document_ref']??null,'document_sha256'=>$v['document_sha256']??null,'document_signature'=>$v['document_signature']??null,'document_key_id'=>$v['document_key_id']??null,
       'supplier_ref'=>$v['supplier_ref']??null,'valid_from'=>$v['valid_from']??null,'valid_to'=>$v['valid_to']??null,
       'service_date'=>$v['service_date']??null],$qualification);
     }
     $out[]=['component'=>wp_strip_all_tags($label).' · '.$m['amount_field'].($v['row_key']!==null?' · '.$v['row_key']:''),
      'source'=>'registry:'.$key,'status'=>$amount===null||$currency===null||$basis===null?'missing':'reverify',
      'value'=>['entity_kind'=>$kind,'entity_type'=>$slug,'entity_id'=>$sid,'row_key'=>$v['row_key'],
       'amount'=>$amount,'currency'=>$currency,'basis'=>$basis,'cost_role_raw'=>$v['cost_role']??null,
       'cost_role_classification'=>'unverified','mapping'=>$m,'issue'=>$sourceAdmission!==null&&!$sourceAdmission['qualified']?($sourceAdmission['reason']??'source_admission_failed'):($v['issue']??null),
       'source_admission'=>$sourceAdmission,'qualification'=>$qualification,'evidence'=>$evidence,'native_edit_url'=>$url?:null,'commercially_authorized'=>false,'cost_receipt_qualified'=>false,'included_in_commercial_total'=>false]];
     if(count($out)>=100){
      $out[]=['component'=>'Registry candidate limit','source'=>'registry:'.$key,'status'=>'missing','value'=>['issue'=>'partial_candidate_set','amount'=>null,'currency'=>null,'basis'=>null,'mapping'=>$m,'entity_id'=>0,'entity_type'=>$slug,'entity_kind'=>$kind]];
      return $out;
     }
    }
   }
   if($overflow||($begin===count($out)&&!empty($m['component_key'])))
    $out[]=['component'=>$key,'source'=>'registry:'.$key,'status'=>'missing','value'=>['issue'=>$overflow?'partial_candidate_set':'no_accessible_related_source','amount'=>null,'currency'=>null,'basis'=>null,'mapping'=>$m,'entity_id'=>0,'entity_type'=>$slug,'entity_kind'=>$kind]];
  }
  return $out;
 }
 static function save():void {
  if(!self::manageable())wp_die('Registry configuration denied','Denied',['response'=>403]);
  check_admin_referer('mad4b_cost_source_registry');
  $raw=[];foreach(['kind','slug','amount_field','relation_field','currency','basis','currency_field','basis_field','relation_id','relation_direction','repeater_field','row_key_field','component_key','component_role','selection_mode','inclusion','quantity_source','fixed_quantity','priority','weight','source_provider','schema_fingerprint','profit_override_mode_field','profit_override_percent_field','sheet_id_field','sheet_gid_field','sheet_row_field','sync_status_field'] as $k){
   $v=$_POST[$k]??null;if($v===null)continue;if(!is_string($v))wp_die('Invalid mapping');
   $raw[$k]=wp_unslash($v);
  }
  if(isset($_POST['field_map'])){
   if(!is_array($_POST['field_map']))wp_die('Invalid field mapping');$fm=[];
   foreach(['amount','currency','unit','cost_role','document_ref','document_sha256','document_signature','document_key_id','supplier_ref','valid_from','valid_to','service_date','profit_override_mode','profit_override_percent','sheet_id','sheet_gid','sheet_row','sync_status'] as $semantic){$value=$_POST['field_map'][$semantic]??'';if(!is_string($value))wp_die('Invalid field mapping');$fm[$semantic]=wp_unslash($value);}
   $raw['field_map']=$fm;$raw['amount_field']=$fm['amount'];
  }
  $v=self::validate($raw);if(is_wp_error($v))wp_die(esc_html($v->get_error_code()));
  global $wpdb;$lock='mad4b_cost_source_registry_'.get_current_blog_id();
  if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1)wp_die('Registry busy');
  try{
   $all=get_option(self::OPTION,[]);if(!is_array($all))wp_die('Registry needs repair');
   $key=self::mappingKey($v);
   foreach($all as $storedKey=>$stored){if(!is_array($stored))continue;$old=self::validate($stored);
    if(!is_wp_error($old)&&self::mappingKey($old)===$key&&$storedKey!==$key)unset($all[$storedKey]);}
   if(count($all)>=100&&!isset($all[$key]))wp_die('Registry limit reached');
   if(($_POST['operation']??'')==='remove')unset($all[$key]);else $all[$key]=$v;
   update_option(self::OPTION,$all,false);
   if(get_option(self::OPTION,[])!==$all)wp_die('Registry readback mismatch');
  }finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));}
  $return=$_POST['return_page']??self::PAGE;
  if(!in_array($return,array_merge([self::PAGE],MAD4B_Pricing_Page_Context_V1::COMPATIBILITY_SLUGS),true))$return=self::PAGE;
  wp_safe_redirect(admin_url('admin.php?page='.$return));exit;
 }
 static function page():void {
  if(!self::manageable())wp_die('Registry configuration denied');
  echo '<div class="wrap"><h1>Cost Source Registry</h1><p><a href="'.esc_url(admin_url('admin.php?page=mad4b-pricing-workspace')).'">Pricing Workspace</a> &nbsp;|&nbsp; <a href="'.esc_url(admin_url('edit.php?post_type=tours-and-activities&page=mad4b-pricing-control')).'">Pricing Control</a> &nbsp;|&nbsp; <a href="'.esc_url(admin_url('edit.php?post_type=tours-and-activities&page=mad4b-tour-cost-sync')).'">Tour Cost Sync</a> &nbsp;|&nbsp; <a href="'.esc_url(admin_url('edit.php?post_type=properties&page=mad4b-property-cost-sync')).'">Property Cost Sync</a> &nbsp;|&nbsp; <a href="'.esc_url(admin_url('edit.php?post_type=tours-and-activities&page=mad4b-tour-cost-composition')).'">Cost Composition</a></p><p>Map discovered source fields and private supplier evidence references. Mapping and document integrity do not grant commercial admission; a verified supplier assignment, document-authority provider and signed supplier cost receipt are separate requirements. Existing native providers remain authoritative.</p>';
  if(class_exists('MAD4B_Supplier_Document_Trust_Registry_V1',false)){
   $trust=MAD4B_Supplier_Document_Trust_Registry_V1::status();
   echo '<div class="notice '.(!empty($trust['production_supplier_keys_configured'])?'notice-success':'notice-warning').' inline"><p><strong>Supplier Signing-Key Trust Registry:</strong> '.(int)$trust['active_keys'].' active keys, '.(int)$trust['revoked_keys'].' revoked. '.(!empty($trust['production_supplier_keys_configured'])?'Tenant-local public keys registered; private keys are not stored here.':'No supplier keys enrolled. Complete proof-of-possession and out-of-band issuer review before enabling document authenticity.').'</p></div>';
  }
  if(function_exists('has_filter')&&has_filter('mad4b/cost-source-evidence/resolve-document-signing-key')===false)
   echo '<div class="notice notice-warning inline"><p><strong>Supplier Document Authenticity:</strong> No trusted supplier signing-key resolver is registered. Detached signatures remain unverified until a tenant-bound trust provider is installed.</p></div>';
  if(class_exists('MAD4B_Private_Supplier_Evidence_Vault_V1',false)){
   $vault=MAD4B_Private_Supplier_Evidence_Vault_V1::status();
   echo '<div class="notice '.(!empty($vault['ready'])?'notice-success':'notice-warning').' inline"><p><strong>Private Supplier Evidence Vault:</strong> '.(!empty($vault['ready'])?'Configured and ready':'Not ready — provision a durable private root outside the webroot and a dedicated HMAC key in wp-config.php').'. Public Media Library fallback is disabled.</p></div>';
  }else echo '<div class="notice notice-warning inline"><p>Private Supplier Evidence Vault owner service is unavailable; supplier document admission is blocked.</p></div>';
  echo '<p>Post types and CCT rows are resolved through registered native sources and explicit JetEngine Relations. Taxonomies are limited to terms actually assigned to the product. CCT rows remain cost references and cannot authorize commercial totals or checkout.</p>';
  self::renderMappings();self::renderForm();echo '</div>';
 }
 static function renderMappings():void {
  if(!self::manageable())return;
  echo '<table class="widefat striped"><thead><tr><th>Kind / source</th><th>Amount field</th><th>Relation / repeater</th><th>Currency / basis</th><th>Supplier evidence mapping</th><th>Profit / Sheet sync</th><th>Component policy</th></tr></thead><tbody>';
  foreach(self::mappings() as $m){$fm=$m['field_map']??[];$evidenceFields=[];foreach(['document_ref','document_sha256','document_signature','document_key_id','supplier_ref','valid_from','valid_to'] as $semantic)if(!empty($fm[$semantic]['path']))$evidenceFields[]=$semantic.':'.$fm[$semantic]['path'];
   echo '<tr><td>'.esc_html($m['kind'].':'.$m['slug']).'</td><td>'.esc_html($m['amount_field'].(!empty($m['source_provider'])?' · '.$m['source_provider']:'' )).'</td><td>'.esc_html(($m['relation_id']??0)?('Relation #'.$m['relation_id'].' '.$m['relation_direction'].($m['repeater_field']?' / '.$m['repeater_field']:'')):($m['relation_field']?:($m['repeater_field']??'')?:'Native assignment / own record')).'</td><td>'.esc_html($m['currency'].' / '.$m['basis']).'</td><td>'.esc_html($evidenceFields?implode(' · ',$evidenceFields):'Not mapped').'</td><td>'.esc_html((static function($m){$p=[];foreach(['profit_override_mode_field'=>'profit_mode','profit_override_percent_field'=>'profit_%','sheet_id_field'=>'sheet','sheet_gid_field'=>'gid','sheet_row_field'=>'row','sync_status_field'=>'sync'] as $k=>$l){if(!empty($m[$k]))$p[]=$l.':'.$m[$k];}return $p?implode(' · ',$p):'—';})($m)).'</td><td>'.esc_html(($m['component_key']??'').' / '.($m['selection_mode']??'manual').' / Priority '.($m['priority']??100).' / Weight '.($m['weight']??100)).'</td></tr>';
  }
  echo '</tbody></table>';
 }
 static function render_field_options(array $schema,string $filter):void {
  foreach($schema['fields'] as $field){
   if(empty($field['selectable'])||empty($field['independent_storage']))continue;$kind=$field['kind']??'scalar';
   if(($filter==='number'&&$kind!=='number')||($filter==='attachment_ref'&&!in_array($kind,['number','media'],true))||($filter==='date'&&$kind!=='date')||($filter==='choice'&&!in_array($kind,['choice','scalar'],true)))continue;
   echo '<option value="'.esc_attr($field['path']).'">'.esc_html($field['path'].' · '.$field['field_type'].' · '.$field['source']).'</option>';
  }
 }
 static function renderForm():void {
  if(!self::manageable())return;
  if(!class_exists('MAD4B_Field_Mapping_Discovery_V1',false)){
   echo '<div class="notice notice-warning inline"><p>MAD4B Platform field discovery service is unavailable. Activate the MAD4B Platform owner plugin to discover declared WordPress / JetEngine fields. Existing mappings remain readable; new schema-backed mappings are paused.</p></div>';
   return;
  }
  echo '<h3>Add / update / remove mapping</h3><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
  $return=$_GET['page']??self::PAGE;
  echo '<input type="hidden" name="return_page" value="'.esc_attr(is_string($return)?$return:self::PAGE).'">';
  wp_nonce_field('mad4b_cost_source_registry');
  $selectedKind=isset($_GET['source_kind'])&&is_string($_GET['source_kind'])?sanitize_key($_GET['source_kind']):'post_type';
  $selectedSlug=isset($_GET['source_slug'])&&is_string($_GET['source_slug'])?sanitize_key($_GET['source_slug']):'';
  echo '<input type="hidden" name="action" value="mad4b_cost_source_registry_save"><p><label>Source kind <select id="mad4b-cost-kind" name="kind"><option value="post_type"'.selected('post_type',$selectedKind,false).'>Post type</option><option value="taxonomy"'.selected('taxonomy',$selectedKind,false).'>Taxonomy</option><option value="cct"'.selected('cct',$selectedKind,false).'>JetEngine CCT</option></select></label></p>';
  echo '<p><label>Registered slug <select id="mad4b-cost-slug" name="slug">';
  $contexts=MAD4B_Field_Mapping_Discovery_V1::contexts();foreach($contexts as $context)if($context['kind']===$selectedKind)echo '<option value="'.esc_attr($context['slug']).'"'.selected($context['slug'],$selectedSlug,false).'>'.esc_html($context['label'].' ('.$context['slug'].')').'</option>';
  echo '</select></label> <button type="button" class="button" id="mad4b-cost-discover">Discover fields</button></p>';
  echo '<script>(function(){var b=document.getElementById("mad4b-cost-discover");if(!b)return;b.addEventListener("click",function(){var q=new URLSearchParams({page:"'.esc_js(self::PAGE). '",source_kind:document.getElementById("mad4b-cost-kind").value,source_slug:document.getElementById("mad4b-cost-slug").value});window.location.href="'.esc_js(admin_url('admin.php')).'?"+q.toString();});})();</script>';
  $schema=$selectedSlug?self::schema($selectedKind,$selectedSlug):new WP_Error('source_context_not_selected');
  if(!is_wp_error($schema)){
   echo '<input type="hidden" name="schema_fingerprint" value="'.esc_attr($schema['schema_fingerprint']).'">';
   echo '<p><label>Cost Amount Field <select required name="field_map[amount]">';self::render_field_options($schema,'number');echo '</select></label></p>';
   foreach(['currency'=>'Currency Field','unit'=>'Cost Unit Field','cost_role'=>'Cost Role Field','document_ref'=>'Private Supplier Evidence Reference','document_sha256'=>'Supplier Document SHA-256','document_signature'=>'Supplier Detached Signature (Base64)','document_key_id'=>'Supplier Signing Key ID','supplier_ref'=>'Supplier Identity','valid_from'=>'Evidence Valid From','valid_to'=>'Evidence Valid To','service_date'=>'Source Service Date','profit_override_mode'=>'Profit Override Mode','profit_override_percent'=>'Profit Override %','sheet_id'=>'Google Sheet ID','sheet_gid'=>'Google Sheet Grid/Tab ID (gid)','sheet_row'=>'Google Sheet Row Number','sync_status'=>'Sheet Sync Status'] as $semantic=>$label){
    $filter=$semantic==='document_ref'?'choice':(in_array($semantic,['valid_from','valid_to','service_date'],true)?'date':(in_array($semantic,['profit_override_percent','sheet_row'],true)?'number':'choice'));
    echo '<p><label>'.esc_html($label).' <select name="field_map['.esc_attr($semantic).']"><option value="">Not mapped</option>';self::render_field_options($schema,$filter);echo '</select></label></p>';
   }
  }else echo '<p>Select a source context and discover its declared fields before saving a mapping.</p>';
  echo '<p><label>Related post IDs meta field (optional, post type only) <input name="relation_field"></label></p><p><label>Fallback currency <input name="currency" value="USD" maxlength="3" pattern="[A-Z]{3}" required></label> <label>Fallback cost basis <select name="basis">';
  foreach(self::basisDefinitions() as $basis=>$label)echo '<option value="'.esc_attr($basis).'">'.esc_html($label).'</option>';
  echo '</select></label></p>';
  echo '<p><label>Native source provider <select name="source_provider">';
  foreach(self::providers() as $pk=>$pl)echo '<option value="'.esc_attr($pk).'">'.esc_html($pl).'</option>';
  echo '</select></label></p>';
  echo '<h4>Profit override &amp; Google Sheets sync fields (optional meta keys)</h4>';
  echo '<p><label>Profit override mode field <input name="profit_override_mode_field" placeholder="e.g. tour_profit_override_mode"></label> ';
  echo '<label>Profit override % field <input name="profit_override_percent_field" placeholder="e.g. tour_profit_override_percent"></label></p>';
  echo '<p><label>Sheet ID field <input name="sheet_id_field" placeholder="e.g. cost_source_sheet_id"></label> ';
  echo '<label>Sheet gid field <input name="sheet_gid_field" placeholder="e.g. cost_source_gid"></label> ';
  echo '<label>Sheet row field <input name="sheet_row_field" placeholder="e.g. cost_source_row_start"></label> ';
  echo '<label>Sync status field <input name="sync_status_field" placeholder="e.g. cost_sync_status"></label></p>';
  echo '<h4>Relation &amp; repeater</h4><p><label>JetEngine Relation ID <input type="number" name="relation_id" min="0" value="0" list="mad4b-cost-relations"></label> <label>Direction <select name="relation_direction"><option value="children">Parent → children</option><option value="parents">Child → parents</option></select></label></p>';
  echo '<datalist id="mad4b-cost-relations">';
  if(function_exists('jet_engine')){
   $manager=jet_engine()->relations??null;
   if(is_object($manager)&&method_exists($manager,'get_active_relations'))foreach($manager->get_active_relations() as $id=>$r){
    $e=MAD4B_Cost_Component_Rules_V1::relationEndpoints($r);
    if($e)echo '<option value="'.esc_attr((string)$id).'">'.esc_html($e['parent'].' → '.$e['child']).'</option>';
   }
  }
  echo '</datalist><p><label>Repeater meta field <input name="repeater_field"></label> <label>Stable row key field <input name="row_key_field"></label></p>';
  echo '<h4>Component rules (reference preview)</h4><p><label>Component key (group alternatives) <input name="component_key"></label></p>';
  foreach(['component_role'=>['conditional','required','optional'],'selection_mode'=>['manual','all_required','cheapest_eligible','priority'],'inclusion'=>['included','extra','upgrade'],'quantity_source'=>MAD4B_Cost_Component_Rules_V1::QUANTITIES] as $field=>$choices){
   echo '<p><label>'.esc_html($field).' <select name="'.esc_attr($field).'">';
   foreach($choices as $v)echo '<option value="'.esc_attr($v).'">'.esc_html($v).'</option>';
   echo '</select></label></p>';
  }
  echo '<p><label>Fixed quantity <input type="number" name="fixed_quantity" min="1" max="10000" value="1"></label> <label>Priority (lower first) <input type="number" name="priority" min="0" max="10000" value="100"></label> <label>Weight (higher tie preference) <input type="number" name="weight" min="1" max="10000" value="100"></label></p>';
  echo '<p>Priority/weight rank comparable reference alternatives only. Quantity, eligibility, dates and commercial fallback require native composition validation. No cost total is generated here.</p>';
  echo '<button class="button button-primary" name="operation" value="save">Save mapping</button> <button class="button" name="operation" value="remove">Remove mapping</button></form>';
 }
 static function register_rest_routes():void {
  register_rest_route('mad4b-pricing/v1','/cost-sources',[
   'methods'=>'GET',
   'permission_callback'=>[self::class,'manageable'],
   'callback'=>static function(){return ['count'=>count(self::mappings()),'mappings'=>self::mappings()];},
  ]);
  register_rest_route('mad4b-pricing/v1','/cost-sources/providers',[
   'methods'=>'GET',
   'permission_callback'=>[self::class,'manageable'],
   'callback'=>static function(){return ['providers'=>self::providers()];},
  ]);
 }
 static function register_abilities():void {
  if(!function_exists('wp_register_ability'))return;
  if(function_exists('wp_has_ability')&&wp_has_ability('mad4b/list-cost-sources'))return;
  wp_register_ability('mad4b/list-cost-sources',[
   'label'=>'List Cost Source Registry Mappings',
   'description'=>'List validated cost source mappings, extra profit/sheet fields, and dynamic providers.',
   'category'=>'mad4b-pricing',
   'input_schema'=>['type'=>'object','additionalProperties'=>true],
   'output_schema'=>['type'=>'object','additionalProperties'=>true],
   'permission_callback'=>[self::class,'manageable'],
   'execute_callback'=>static fn()=>['count'=>count(self::mappings()),'providers'=>self::providers(),'mappings'=>self::mappings()],
   'meta'=>['show_in_rest'=>true,'annotations'=>['readonly'=>true]],
  ]);
 }
 static function cli_dispatch(array $args):void {
  $cmd=$args[0]??'list';
  if($cmd==='providers'){WP_CLI::line(wp_json_encode(self::providers(),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));return;}
  if($cmd==='validate'){
   $raw=get_option(self::OPTION,[]);$out=[];
   foreach(is_array($raw)?$raw:[] as $k=>$v){$r=is_array($v)?self::validate($v):new WP_Error('invalid');$out[$k]=is_wp_error($r)?$r->get_error_code():'OK';}
   WP_CLI::line(wp_json_encode($out,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));return;
  }
  WP_CLI::line(wp_json_encode(['count'=>count(self::mappings()),'mappings'=>self::mappings()],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
 }
 static function boot():void {
  add_action('admin_post_mad4b_cost_source_registry_save',[self::class,'save']);
  add_action('admin_menu',static function(){
   if(!self::manageable())return;
   add_submenu_page('mad4b-pricing-workspace','Cost Source Registry','Cost Source Registry','manage_options',self::PAGE,[self::class,'page']);
   $cpts=[];
   foreach(self::mappings() as $m){if(($m['kind']??'')==='post_type'&&!empty($m['slug'])&&post_type_exists($m['slug']))$cpts[$m['slug']]=true;}
   foreach(array_keys($cpts) as $cpt){
    $slug='mad4b-cost-source-map-'.$cpt;
    add_submenu_page('edit.php?post_type='.$cpt,'Cost Source Mapping','Cost Source Mapping','manage_options',$slug,static function() use ($cpt){
     $_GET['source_kind']='post_type';
     $_GET['source_slug']=$cpt;
     self::page();
    });
   }
  },871);
  add_action('add_meta_boxes',static function($post_type,$post){
   if(!self::manageable()||!($post instanceof WP_Post))return;
   $matched=[];
   foreach(self::mappings() as $key=>$m){
    if(($m['kind']??'')==='post_type'&&($m['slug']??'')===$post_type)$matched[$key]=$m;
   }
   if(!$matched)return;
   add_meta_box('mad4b-cost-source-mapping-box','MAD4B · Cost Source Mapping',static function($p) use ($matched,$post_type){
    echo '<table class="widefat striped" style="margin-bottom:8px"><thead><tr><th>Component</th><th>Currency / Basis</th><th>Mapped Fields &amp; Values</th><th>Schema</th></tr></thead><tbody>';
    foreach($matched as $key=>$m){
     $vals=[];
     foreach((array)($m['field_map']??[]) as $sem=>$meta){
      $path=is_array($meta)?(string)($meta['path']??''):(string)$meta;
      if($path==='')continue;
      $v=get_post_meta($p->ID,$path,true);
      if(is_array($v))$v=wp_json_encode($v);
      $vals[]=esc_html($sem.':'.$path.'='.($v===''?'—':(string)$v));
     }
     echo '<tr><td><code>'.esc_html($m['component_key']??$key).'</code></td><td>'.esc_html(($m['currency']??'').' / '.($m['basis']??'')).'</td><td>'.($vals?implode(' · ',$vals):'—').'</td><td><code>'.esc_html(substr((string)($m['schema_fingerprint']??''),0,12)).'</code></td></tr>';
    }
    echo '</tbody></table>';
    $url=admin_url('admin.php?page='.self::PAGE.'&source_kind=post_type&source_slug='.rawurlencode($post_type));
    echo '<p><a class="button button-small" href="'.esc_url($url).'">Manage in Cost Source Registry</a></p>';
   },$post_type,'normal','default');
  },45,2);
  add_action('rest_api_init',[self::class,'register_rest_routes']);
  add_action('wp_abilities_api_init',[self::class,'register_abilities'],46);
  if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b cost-sources',[self::class,'cli_dispatch']);
 }
}
MAD4B_Cost_Source_Registry_V1::boot();
