<?php
/**
 * Plugin Name: MAD4B Nile JetEngine Native Schema Reconciler
 * Description: Explicit, guarded repair of canonical Tour and Rate JetEngine fields. No request-time, cron or implicit writes.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
if (!class_exists('MAD4B_Nile_Jet_Schema_Reconciler_V1', false)) {
final class MAD4B_Nile_Jet_Schema_Reconciler_V1 {
 const CONTRACT='mad4b.nile-jet-schema-reconcile.v1';
 const VERSION=1;
 const TOUR='tours-and-activities';
 const RATE='tour-rates';
 const FIELD='tour_cruise_property_id';
 private static function conditional():array {
  return ['field'=>'tour_mode','operator'=>'equal','value'=>'cruise_tour','values'=>[],'id'=>20261112];
 }
 private static function row(string $slug):array {
  global $wpdb;
  if(!in_array($slug,[self::TOUR,self::RATE],true))throw new RuntimeException('invalid_schema_slug');
  $table=$wpdb->prefix.'jet_post_types';
  $row=$wpdb->get_row($wpdb->prepare("SELECT id,meta_fields FROM {$table} WHERE slug=%s LIMIT 1",$slug),ARRAY_A);
  if(!$row||!isset($row['meta_fields']))throw new RuntimeException('missing_jetengine_cpt_'.$slug);
  $row['schema']=maybe_unserialize($row['meta_fields']);
  if(!is_array($row['schema'])||count($row['schema'])<30)throw new RuntimeException('invalid_schema_'.$slug);
  return $row;
 }
 private static function unique(array $fields):bool {
  $names=[];
  foreach($fields as $f){if(!is_array($f)||empty($f['name'])||isset($names[$f['name']]))return false;$names[$f['name']]=true;}
  return true;
 }
 private static function moveAfter(array $fields,string $name,string $anchor):array {
  $from=null;$target=null;
  foreach($fields as $i=>$f){if(($f['name']??'')===$name)$from=$i;if(($f['name']??'')===$anchor)$target=$i;}
  if($from===null||$target===null)throw new RuntimeException('reorder_anchor_missing_'.$name);
  if($from===$target+1)return $fields;
  $entry=$fields[$from];array_splice($fields,$from,1);
  foreach($fields as $i=>$f)if(($f['name']??'')===$anchor){array_splice($fields,$i+1,0,[$entry]);return $fields;}
  throw new RuntimeException('reorder_failed_'.$name);
 }
 private static function tour(array $fields):array {
  if(!self::unique($fields))throw new RuntimeException('tour_fields_not_unique');
  $by=[];foreach($fields as $i=>$f)$by[$f['name']]=$i;
  foreach(['tour_mode','display_style','tour_rates_display_style','related_program_terms','cruise_runs','tour_optional_extras','tour_cruise_amenities',
    'vehicles_transport_services','train_transport_services','air_transport_services'] as $key)
    if(!isset($by[$key]))throw new RuntimeException('tour_field_missing_'.$key);
  $cond=self::conditional();
  foreach($fields as &$f){
   $name=$f['name'];
   if(in_array($name,['tour_mode','related_program_terms',self::FIELD,'vehicles_transport_services',
        'train_transport_services','air_transport_services','cruise_runs','tour_optional_extras','tour_cruise_amenities'],true))
     $f['is_required']=false; // Draft saves are permitted; readiness gates public promotion.
   if($name==='related_program_terms'||$name===self::FIELD){
     $f['conditional_logic']=true;$f['conditional_relation']='AND';$f['conditions']=[$cond];
   }
  }unset($f);
  if(!isset($by[self::FIELD])){
   $field=['title'=>'Cruise Property / Nile Vessel','name'=>self::FIELD,'object_type'=>'field',
     'type'=>'select','options_source'=>'manual','options'=>[],'is_multiple'=>false,'is_array'=>false,
     'is_required'=>false,'width'=>'50%','quick_editable'=>false,'revision_support'=>true,
     'show_in_rest'=>true,'default_val'=>'',
     'description'=>'Choose a published Nile vessel; amenities inherit from Property. Required for publication, not Draft save.',
     'conditional_logic'=>true,'conditional_relation'=>'AND','conditions'=>[$cond]];
   array_splice($fields,$by['tour_mode']+1,0,[$field]);
  }
  $fields=self::moveAfter($fields,'related_program_terms','display_style');
  $fields=self::moveAfter($fields,'cruise_runs','tour_rates_display_style');
  if(!self::unique($fields))throw new RuntimeException('tour_fields_not_unique_after');
  return $fields;
 }
 private static function rate(array $fields):array {
  if(!self::unique($fields))throw new RuntimeException('rate_fields_not_unique');
  $names=array_column($fields,'name');
  foreach(['related_tour_id','related_program_term_id','related_properties_id','tour_rate_start_date','tour_rate_end_date'] as $key)
    if(!in_array($key,$names,true))throw new RuntimeException('rate_field_missing_'.$key);
  $required=[
    ['title'=>'Cruise Route Variant · 7-night Combined Programs','name'=>'mad4b_cruise_route_variant_v1',
      'object_type'=>'field','type'=>'select','options_source'=>'manual','options'=>[
        ['key'=>'','value'=>'Select route / not applicable'],
        ['key'=>'luxor_roundtrip','value'=>'Luxor → Aswan → Luxor (4+3)'],
        ['key'=>'aswan_roundtrip','value'=>'Aswan → Luxor → Aswan (3+4)'],
        ['key'=>'luxor_to_aswan_leisure','value'=>'Luxor → Aswan + leisure'],
        ['key'=>'aswan_to_luxor_leisure','value'=>'Aswan → Luxor + leisure']],
      'default_val'=>'','is_required'=>false,'width'=>'50%',
      'description'=>'Combined 7-night program: choose operator-confirmed sailing route before publishing.',
      'conditional_logic'=>false,'conditions'=>[]],
    ['title'=>'Cruise Supplier Route Confirmation','name'=>'mad4b_cruise_supplier_confirmed_v1',
      'object_type'=>'field','type'=>'radio','options_source'=>'manual','options'=>[
        ['key'=>'0','value'=>'Not confirmed / do not publish'],
        ['key'=>'1','value'=>'Verified against vessel operator itinerary']],
      'default_val'=>'0','is_required'=>false,'width'=>'50%',
      'description'=>'Editor attestation only after supplier verification; does not replace signed source evidence.',
      'conditional_logic'=>true,'conditional_relation'=>'AND',
      'conditions'=>[['field'=>'mad4b_cruise_route_variant_v1','operator'=>'not_equal','value'=>'','values'=>[],'id'=>20261112]]],
  ];
  $anchor=array_search('related_program_term_id',array_column($fields,'name'),true);
  foreach($required as $field){
    if(in_array($field['name'],array_column($fields,'name'),true))continue;
    array_splice($fields,++$anchor,0,[$field]);
  }
  if(!self::unique($fields))throw new RuntimeException('rate_fields_not_unique_after');
  return $fields;
 }
 public static function inspect():array {
  $out=['contract'=>self::CONTRACT,'version'=>self::VERSION,'site'=>home_url(),'read_only'=>true,'schemas'=>[],'ready'=>true];
  foreach([self::TOUR,self::RATE] as $slug){
    $row=self::row($slug);$before=$row['schema'];
    $after=$slug===self::TOUR?self::tour($before):self::rate($before);
    $old=array_column($before,'name');$new=array_column($after,'name');
    $added=array_values(array_diff($new,$old));$removed=array_values(array_diff($old,$new));
    if($removed||count($added)>($slug===self::TOUR?1:2))throw new RuntimeException('unexpected_schema_impact_'.$slug);
    $raw=serialize($after);$identical=$row['meta_fields']===$raw;
    $out['schemas'][$slug]=['id'=>(int)$row['id'],'current_count'=>count($before),'target_count'=>count($after),
      'current_sha256'=>hash('sha256',$row['meta_fields']),'target_sha256'=>hash('sha256',$raw),
      'unchanged'=>$identical,'added_fields'=>$added,'removed_fields'=>$removed];
    $out['ready']=$out['ready']&&$identical;
  }
  return $out;
 }
 private static function backupDir(string $path):string {
  $dir=realpath($path);
  if(!$dir||!is_dir($dir)||!is_writable($dir))throw new RuntimeException('backup_directory_unavailable');
  $web=realpath(ABSPATH);
  $content=realpath(WP_CONTENT_DIR);
  if(($web&&str_starts_with($dir.'/',$web.'/'))||($content&&str_starts_with($dir.'/',$content.'/')))
    throw new RuntimeException('backups_must_be_outside_web_root');
  return $dir;
 }
 public static function apply(array $expected,string $backupDir):array {
  $backupDir=self::backupDir($backupDir);
  $plan=self::inspect();
  foreach([self::TOUR,self::RATE] as $slug){
    $sha=(string)($expected[$slug]??'');$actual=$plan['schemas'][$slug]['current_sha256'];
    if(!$sha||!hash_equals($actual,$sha))throw new RuntimeException('expected_schema_sha_mismatch_'.$slug);
  }
  if($plan['ready'])return ['status'=>'already_current','plan'=>$plan,'mutation_performed'=>false];
  global $wpdb;$table=$wpdb->prefix.'jet_post_types';$prepared=[];$files=[];
  $engine=$wpdb->get_var($wpdb->prepare(
    'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table));
  if(strtoupper((string)$engine)!=='INNODB')throw new RuntimeException('schema_table_not_transactional');
  foreach([self::TOUR,self::RATE] as $slug){
    $row=self::row($slug);
    $after=$slug===self::TOUR?self::tour($row['schema']):self::rate($row['schema']);
    $prepared[$slug]=['row'=>$row,'after'=>serialize($after)];
    $file=$backupDir.'/'.sanitize_file_name((string)parse_url(home_url(),PHP_URL_HOST)).'-'.$slug.'-'.hash('sha256',$row['meta_fields']).'.ser';
    if(!is_file($file)){
      if(file_put_contents($file,$row['meta_fields'],LOCK_EX)===false)throw new RuntimeException('backup_write_failed_'.$slug);
      chmod($file,0600);
    }elseif(hash_file('sha256',$file)!==hash('sha256',$row['meta_fields']))throw new RuntimeException('backup_collision_'.$slug);
    $files[$slug]=$file;
  }
  $transaction=$wpdb->query('START TRANSACTION');
  if($transaction===false)throw new RuntimeException('database_transaction_unavailable');
  $modified=[];
  try {
    foreach($prepared as $slug=>$item){
      $row=$item['row'];$after=$item['after'];
      if($after===$row['meta_fields'])continue;
      $ok=$wpdb->query($wpdb->prepare("UPDATE {$table} SET meta_fields=%s WHERE id=%d AND meta_fields=%s",
        $after,(int)$row['id'],$row['meta_fields']));
      if($ok!==1)throw new RuntimeException('cas_conflict_'.$slug);
      $modified[]=$slug;
    }
    foreach($prepared as $slug=>$item){
      $saved=$wpdb->get_var($wpdb->prepare("SELECT meta_fields FROM {$table} WHERE id=%d",(int)$item['row']['id']));
      if($saved!==$item['after'])throw new RuntimeException('independent_readback_failed_'.$slug);
    }
    if($wpdb->query('COMMIT')===false)throw new RuntimeException('commit_failed');
  }catch(Throwable $e){$wpdb->query('ROLLBACK');throw $e;}
  return ['status'=>'applied_verified','changed'=>$modified,'backups'=>$files,
    'after'=>self::inspect(),'mutation_performed'=>(bool)$modified];
 }
 public static function cli($args,$assoc):void {
  $sub=(string)($args[0]??'inspect');
  if($sub==='inspect')$result=self::inspect();
  elseif($sub==='apply'){
    if(empty($assoc['yes']))WP_CLI::error('Explicit --yes required');
    $expected=[self::TOUR=>(string)($assoc['tour-sha256']??''),self::RATE=>(string)($assoc['rate-sha256']??'')];
    try {$result=self::apply($expected,(string)($assoc['backup-dir']??''));}
    catch(Throwable $e){WP_CLI::error($e->getMessage());}
  }else WP_CLI::error('Only inspect or apply is supported; rollback uses verified preimage backups plus a separate approved CAS action.');
  WP_CLI::line(wp_json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
 }
}
if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b nile-jet-schema',[MAD4B_Nile_Jet_Schema_Reconciler_V1::class,'cli']);
}
