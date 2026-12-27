<?php
/**
 * Plugin Name: MAD4B Extras → Fluent Forms 6 — Source-linked Preferences
 * Description: Mirror native Tour optional selections into an independently validated, nonfinancial Form 6 preference field without treating card clicks as booking authorization.
 * Version: 1.2.0
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Extra_Form6_Preferences_V1',false)){
final class MAD4B_Extra_Form6_Preferences_V1 {
 const FIELD='mad4b_extra_preferences_v1';
 public static function form_id():int { return (int)apply_filters('mad4b_extra_preferences_form_id',(int)get_option('mad4b_booking_form_id',0)); }
 public static function editor_preview(int $tour):bool {
  return function_exists('mad4b_native_extra_editor_preview')
   &&mad4b_native_extra_editor_preview($tour);
 }
 public static function allowed(int $tour,bool $preview=false):array {
  if(get_post_type($tour)!=='tours-and-activities'||
    (string)get_post_meta($tour,'tour_extras_status',true)!=='1')return [];
  if(get_post_status($tour)!=='publish'&&!($preview&&self::editor_preview($tour)))return [];
  $raw=get_post_meta($tour,'tour_optional_extras',true);
  if(is_string($raw))$raw=maybe_unserialize($raw);
  if(is_string($raw))$raw=explode(',',$raw);
  if(!is_array($raw))return [];
  $found=[];
  foreach($raw as $item){
   if(!is_scalar($item)||!ctype_digit(trim((string)$item)))continue;
   $id=absint($item);$p=get_post($id);
   if(!$id||$id===$tour||!$p||$p->post_type!=='tours-and-activities'
     ||$p->post_status!=='publish'||$p->post_password!==''
     ||!in_array((string)get_post_meta($id,'tour_mode',true),['activity','extra_trip'],true)
     ||(!$preview&&(string)get_post_meta($id,'tour_public_status',true)==='0')
     ||in_array(strtolower((string)get_post_meta($id,'stop_sale',true)),['1','yes','true'],true))continue;
   $found[$id]=['id'=>$id,'label'=>html_entity_decode(wp_strip_all_tags(get_the_title($id)),ENT_QUOTES|ENT_HTML5,'UTF-8')];
  }
  return $found;
 }
 private static function context():array {
  global $wp_the_query;
  if(is_admin()||wp_doing_ajax()||(defined('REST_REQUEST')&&REST_REQUEST)
    ||!($wp_the_query instanceof WP_Query)
    ||!$wp_the_query->is_singular('tours-and-activities'))return [0,false];
  $id=absint($wp_the_query->get_queried_object_id());
  $preview=self::editor_preview($id);
  if(get_post_status($id)!=='publish'&&!$preview)return [0,false];
  return [$id,$preview];
 }
 public static function field($form){
  [$tour,$preview]=self::context();
  if(!$tour||!is_object($form)||(int)($form->id??0)!==self::form_id()
    ||!isset($form->fields['fields'])||!is_array($form->fields['fields'])
    ||!self::allowed($tour,$preview))return $form;
  foreach($form->fields['fields'] as $entry)if(($entry['attributes']['name']??'')===self::FIELD)return $form;
  $new=['element'=>'input_hidden','attributes'=>[
    'type'=>'hidden','name'=>self::FIELD,'value'=>''],
    'settings'=>['admin_field_label'=>'MAD4B selected extras (preferences only)']];
  $items=$form->fields['fields'];$at=count($items);
  foreach($items as $i=>$row)if(($row['element']??'')==='custom_submit_button'){$at=$i;break;}
  array_splice($items,$at,0,[$new]);$form->fields['fields']=$items;
  return $form;
 }
 private static function submitted():array {
  $form='';$raw=$_POST['data']??null;$data=[];
  if(is_string($raw)&&strlen($raw)<110000)parse_str(wp_unslash($raw),$data);
  $embedded=absint($data['__fluent_form_embded_post_id']??$_POST['__fluent_form_embded_post_id']??0);
  $value=$data[self::FIELD]??$_POST[self::FIELD]??null;
  if(is_string($value))$value=wp_unslash($value);
  return [$embedded,$value,$data];
 }
 public static function validate_selection(int $tour,$raw,bool $allowDraft=false):array|WP_Error {
  if(!is_string($raw)||strlen($raw)>1048576||$raw==='')return new WP_Error('extras_selection_payload_invalid');
  $x=json_decode($raw,true);
  if(!is_array($x)||array_diff(array_keys($x),['tour_id','extra_ids'])
     ||absint($x['tour_id']??0)!==$tour||!is_array($x['extra_ids']??null)
     ||!array_is_list($x['extra_ids']))
    return new WP_Error('extras_selection_payload_invalid');
  $allowed=self::allowed($tour,$allowDraft);$ids=[];
  foreach($x['extra_ids'] as $value){
   if(!is_int($value)||$value<=0||!isset($allowed[$value])||isset($ids[$value]))
    return new WP_Error('extras_unlinked_or_private');
   $ids[$value]=$value;
  }
  return array_values($ids);
 }
 public static function validate($errors,$data,$form,$fields){
  if(!is_array($errors)||(int)($form->id??0)!==self::form_id())return $errors;
  [$tour,$raw]=self::submitted();
  if($raw===null)return $errors; // A Form 6 outside a Tour has no Extra preferences.
  if(!$tour||get_post_type($tour)!=='tours-and-activities'){
   $errors[self::FIELD]=['Invalid optional experience context.'];return $errors;
  }
  if(get_post_status($tour)==='draft'){
   $errors[self::FIELD]=['This is an editor-only draft preview. Selections can be reviewed, but requests cannot be submitted until the Tour is published and ready.'];return $errors;
  }
  $check=self::validate_selection($tour,$raw,false);
  if(is_wp_error($check))$errors[self::FIELD]=['Please review your optional experience choices.'];
  return $errors;
 }
 public static function persist($insert){
  if(!is_array($insert)||(int)($insert['form_id']??0)!==self::form_id())return $insert;
  [$tour,$raw]=self::submitted();
  if($raw===null||get_post_status($tour)!=='publish')return $insert;
  $ids=self::validate_selection($tour,$raw,false);
  if(is_wp_error($ids))return $insert; // Native validation rejects the invalid submission.
  $response=json_decode((string)($insert['response']??''),true);
  if(!is_array($response))return $insert;
  $response[self::FIELD]=wp_json_encode(['tour_id'=>$tour,'extra_ids'=>$ids],JSON_UNESCAPED_SLASHES);
  $response['_mad4b_extra_preferences_v1']=[
   'contract'=>'mad4b.extra-preferences.v1','tour_id'=>$tour,'extra_ids'=>$ids,
   'count'=>count($ids),'review_required'=>!empty($ids),
   'source'=>'verified_native_elementor_selection','pricing_verified'=>false,
   'booking_authorized'=>false,'commercial_action'=>false];
  $insert['response']=wp_json_encode($response,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  return $insert;
 }
 // The existing Elementor Shortcode widget owns this button's placement.
 // This bridge only supplies its localized label and safe, non-financial action.
 private static function bulk_label(string $key):string {
  $labels=[
   'en'=>['select'=>'Select All Activities','selected'=>'All Activities Selected'],
   'ar'=>['select'=>'اختيار كل الأنشطة','selected'=>'تم اختيار كل الأنشطة'],
   'es'=>['select'=>'Seleccionar todas las actividades','selected'=>'Todas las actividades seleccionadas'],
   'fr'=>['select'=>'Sélectionner toutes les activités','selected'=>'Toutes les activités sélectionnées'],
   'de'=>['select'=>'Alle Aktivitäten auswählen','selected'=>'Alle Aktivitäten ausgewählt'],
   'it'=>['select'=>'Seleziona tutte le attività','selected'=>'Tutte le attività selezionate']
  ];
  $lang=(string)apply_filters('wpml_current_language','en');
  $fallback=$labels[$lang][$key]??$labels['en'][$key];
  $translated=apply_filters('wpml_translate_single_string',$labels['en'][$key],
    'MAD4B Extra Selection UI',$labels['en'][$key]);
  return is_string($translated)&&$translated!==''&&$translated!==$labels['en'][$key]
    ?$translated:$fallback;
 }
 public static function bulk_shortcode():string {
  [$tour,$preview]=self::context();
  if(!$tour||!self::allowed($tour,$preview))return '';
  $select=self::bulk_label('select');
  $selected=self::bulk_label('selected');
  $id=wp_unique_id('mad4b-extra-select-all-status-');
  return '<div class="mad4b-extra-select-all-wrap">'
    .'<button type="button" class="elementor-button mad4b-extra-select-all-button"'
    .' data-mad4b-extra-select-all="1"'
    .' data-selected-label="'.esc_attr($selected).'"'
    .' data-default-label="'.esc_attr($select).'"'
    .' aria-describedby="'.esc_attr($id).'">'
    .esc_html($select).'</button>'
    .'<output class="mad4b-extra-select-all-status" id="'.esc_attr($id).'" aria-live="polite"></output>'
    .'</div>';
 }
 public static function assets():void {
  [$tour,$preview]=self::context();if(!$tour)return;
  $allowed=self::allowed($tour,$preview);if(!$allowed)return;
  $f=is_readable(__DIR__.'/mad4b-extra-form6/bridge.js')?__DIR__.'/mad4b-extra-form6/bridge.js':(defined('WPMU_PLUGIN_DIR')&&is_readable(WPMU_PLUGIN_DIR.'/mad4b-extra-form6/bridge.js')?WPMU_PLUGIN_DIR.'/mad4b-extra-form6/bridge.js':dirname(__DIR__,3).'/assets/bundled-mu/mad4b-extra-form6/bridge.js');$css=is_readable(__DIR__.'/mad4b-extra-form6/style.css')?__DIR__.'/mad4b-extra-form6/style.css':(defined('WPMU_PLUGIN_DIR')&&is_readable(WPMU_PLUGIN_DIR.'/mad4b-extra-form6/style.css')?WPMU_PLUGIN_DIR.'/mad4b-extra-form6/style.css':dirname(__DIR__,3).'/assets/bundled-mu/mad4b-extra-form6/style.css');
  if(!is_readable($f)||!is_readable($css))return;
  $deps=[];
  foreach(['mad4b-extra-selection-ui','native-component-selection'] as $h)
    if(wp_script_is($h,'enqueued'))$deps[]=$h;
  wp_register_script('mad4b-extra-form6-bridge',content_url('mu-plugins/mad4b-extra-form6/bridge.js'),$deps,(string)filemtime($f),true);
  wp_add_inline_script('mad4b-extra-form6-bridge','window.MAD4BExtraForm6ConfigV1='.
    wp_json_encode(['tourId'=>$tour,'formId'=>self::form_id(),'field'=>self::FIELD,
     'previewOnly'=>$preview,'allowed'=>array_values($allowed)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG).';','before');
  wp_enqueue_script('mad4b-extra-form6-bridge');
  wp_enqueue_style('mad4b-extra-form6-style',content_url('mu-plugins/mad4b-extra-form6/style.css'),[],(string)filemtime($css));
 }
 public static function boot():void {
  add_filter('fluentform/rendering_form',[__CLASS__,'field'],9998,1);
  add_filter('fluentform/validation_errors',[__CLASS__,'validate'],75,4);
  add_filter('fluentform/filter_insert_data',[__CLASS__,'persist'],31,1);
  add_action('wp_enqueue_scripts',[__CLASS__,'assets'],130);
  add_shortcode('mad4b_extra_select_all_button',[__CLASS__,'bulk_shortcode']);
  add_action('init',static function():void {
   foreach(['Select All Activities','All Activities Selected'] as $label)
    do_action('wpml_register_single_string','MAD4B Extra Selection UI',$label,$label);
  },61);
 }
}}
MAD4B_Extra_Form6_Preferences_V1::boot();
