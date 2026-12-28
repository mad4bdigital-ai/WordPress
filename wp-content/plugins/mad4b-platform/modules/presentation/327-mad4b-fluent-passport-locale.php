<?php
/**
 * Plugin Name: MAD4B Fluent Passport Nationality Localization (Staging)
 * Description: Localized country names in Fluent Forms; preserves existing saved values.
 * Version: 1.1.0
 */
defined('ABSPATH') || exit;
require_once dirname(__DIR__,2).'/includes/class-mad4b-portable-module-scope.php';
final class MAD4B_Fluent_Passport_Locale_V1 {
 private static bool $has_nationality_field=false;
 private const LEGACY_VALUES_SHA='b245925f0bb1c3ee0aa5ac9d9a70c6703c97da9f2aa13f798f9738249610d5b7';
 private const LEGACY_CODES='AF AL DZ US AD AO AG AR AM AU AT AZ BS BH BD BB BY BE BZ BJ BT BO BA BW BR BN BG BF MM BI CV KH CM CA CF TD CL CN CO KM CG CD CR HR CU CY CZ DK DJ DO DM NL TL EC EG AE GQ ER EE SZ ET FJ FI FR GA GM GE DE GH GR GD GT GN GW GY HT HN HU IS IN ID IR IQ IE IL IT CI JM JP JO KZ KE KI KW KG LA LV LB LS LR LY LI LT LU MG MW MY MV ML MT MH MR MU MX FM MD MC MN ME MA MZ NA NR NP NZ NI NE NG KP MK NO OM PK PW PS PA PG PY PE PH PL PT QA RO RU RW LC VC SV WS SM ST SA SN RS SC SL SG SK SI SB SO ZA KR SS ES LK SD SR SZ SE CH SY TW TJ TZ TH TG TO TT TN TR TM TV UG UA UY UZ VU VA VE VN YE ZM ZW';
 public static function language():string {
  $lang=(string)apply_filters('wpml_current_language',null);
  if($lang==='')$lang=(string)apply_filters('wpml_default_language',null);
  if($lang===''&&function_exists('determine_locale'))$lang=(string)determine_locale();
  $lang=str_replace('_','-',$lang);
  return preg_match('/^[a-z]{2,3}(?:-[a-zA-Z0-9]{2,8})*$/D',$lang)?$lang:'';
 }
 public static function site_active():bool {
  return MAD4B_Portable_Module_Scope_V1::local_available() && class_exists('Locale') && self::language()!=='';
 }
 public static function active():bool {
  return self::site_active() && function_exists('getFluentFormCountryList');
 }
 public static function localize_woo_countries($countries){
  if(!self::site_active()||!is_array($countries)||count($countries)<190)return $countries;
  $lang=self::language();
  foreach($countries as $iso=>$original){
   if(!is_string($iso)||!preg_match('/^[A-Z]{2}$/D',$iso))continue;
   $localized=self::label($iso,$lang);
   if($localized!=='')$countries[$iso]=$localized;
  }
  return $countries;
 }
 public static function manual_country():string {
  if(!class_exists('Travel_Booking_Traveller_Nationality_Switcher'))return '';
  $code=Travel_Booking_Traveller_Nationality_Switcher::selected_manual();
  return is_string($code)&&preg_match('/^[A-Z]{2}$/D',$code)?$code:'';
 }
 public static function label(string $code,string $lang):string {
  if(!preg_match('/^[A-Z]{2}$/D',$code)||!preg_match('/^[a-z]{2,3}(?:-[a-zA-Z0-9]{2,8})*$/D',$lang))return '';
  $name=Locale::getDisplayRegion('und_'.$code,$lang);
  if(!is_string($name)||$name===''||$name===$code)return '';
  return $name;
 }
 public static function captions(string $lang):array {
  $names=[
   'en'=>['Passport issuing country','Select passport country'],
   'ar'=>['دولة إصدار جواز السفر','اختر دولة إصدار جواز السفر'],
   'fr'=>['Pays de délivrance du passeport','Sélectionnez le pays du passeport'],
   'de'=>['Ausstellungsland des Reisepasses','Reisepassland auswählen'],
   'es'=>['País emisor del pasaporte','Selecciona el país del pasaporte'],
   'it'=>['Paese di rilascio del passaporto','Seleziona il paese del passaporto'],
  ];
  if(isset($names[$lang]))return $names[$lang];
  return [
    (string)apply_filters('wpml_translate_single_string',$names['en'][0],'MAD4B Passport','label',$lang),
    (string)apply_filters('wpml_translate_single_string',$names['en'][1],'MAD4B Passport','placeholder',$lang)
  ];
 }
 private static function is_nationality_field(array $data):bool {
  $name=strtolower((string)($data['attributes']['name']??''));
  $label=strtolower((string)($data['settings']['label']??''));
  // WPML may translate the field label before this hook. The legacy select is
  // accepted only by the separately verified 195-option SHA256 contract.
  if($name==='dropdown_1')return true;
  return in_array($name,['country-list','travel_booking_passport_country','nationality','passport_country'],true);
 }
 public static function localize_legacy_select($data,$form) {
  if(!self::active()||!is_array($data)||($data['element']??'')!=='select'
   ||!self::is_nationality_field($data))return $data;
  $opts=$data['settings']['advanced_options']??[];
  if(!is_array($opts)||count($opts)!==195)return $data;
  $values=array_map(static fn($row)=>(string)($row['value']??''),$opts);
  if(!hash_equals(self::LEGACY_VALUES_SHA,hash('sha256',wp_json_encode($values))))return $data;
  $codes=explode(' ',self::LEGACY_CODES);
  if(count($codes)!==count($opts))return $data;
  $language=self::language();
  foreach($opts as $i=>$option){
   if(!is_array($option))return $data;
   $localized=self::label($codes[$i],$language);
   if($localized==='')return $data;
   $opts[$i]['label']=$localized;
   // The original 'Afghan'/'Egyptian'/etc. values MUST stay untouched for legacy submissions.
  }
  $data['settings']['advanced_options']=$opts;
  self::$has_nationality_field=true;
  $manual=self::manual_country();
  $index=array_search($manual,$codes,true);
  if($manual!==''&&$index!==false&&empty($data['attributes']['value']))
   $data['attributes']['value']=(string)$opts[$index]['value'];
  [$title,$placeholder]=self::captions($language);
  $data['settings']['label']=$title;
  $data['settings']['placeholder']=$placeholder;
  return $data;
 }
 public static function tag_legacy_country_options($html,$data,$form){
  if(!self::active()||!is_string($html)||!is_array($data)
   ||($data['element']??'')!=='select'||!self::is_nationality_field($data))return $html;
  $opts=$data['settings']['advanced_options']??[];
  if(!is_array($opts)||count($opts)!==195)return $html;
  $values=array_map(static fn($row)=>(string)($row['value']??''),$opts);
  if(!hash_equals(self::LEGACY_VALUES_SHA,hash('sha256',wp_json_encode($values))))return $html;
  $map=array_combine($values,explode(' ',self::LEGACY_CODES));
  if(!is_array($map))return $html;
  return preg_replace_callback('/<option\\b([^>]*\\bvalue=(["\\x27])([^"\\x27]*)\\2[^>]*)>/i',
   static function($m)use($map){
    $iso=$map[html_entity_decode($m[3],ENT_QUOTES,'UTF-8')]??'';
    return preg_match('/^[A-Z]{2}$/D',$iso)
     ? '<option'.$m[1].' data-passport-iso="'.esc_attr($iso).'">'
     : $m[0];
   },$html);
 }
 public static function print_sync_script():void {
  if(!self::active()||!self::$has_nationality_field)return;
  echo <<<'JS'
<script>
(function(){
 'use strict';
 var syncing=false;
 var names=['country-list','travel_booking_passport_country','dropdown_1'];
 document.addEventListener('change',function(event){
  var el=event.target;
  if(syncing||!(el instanceof HTMLSelectElement)||!names.includes(el.name)||!el.closest('form.frm-fluent-form'))return;
  el.dataset.mad4bNationalityEdited='1';
 },true);
 document.addEventListener('visitor-preferences:saved',function(event){
  var iso=String(event.detail&&event.detail.passport||'').toUpperCase();
  if(!/^[A-Z]{2}$/.test(iso))return;
  document.querySelectorAll('form.frm-fluent-form select').forEach(function(el){
   if(!names.includes(el.name)||el.dataset.mad4bNationalityEdited==='1')return;
   var found=Array.from(el.options).find(function(o){
    return el.name==='dropdown_1'?o.dataset.passportIso===iso:o.value===iso;
   });
   if(!found||found.value===el.value)return;
   syncing=true;
   var widget=window.jQuery && el.classList.contains('ff_has_multi_select')
     ? window.jQuery(el).data('choicesjs') : null;
   if(widget&&typeof widget.removeActiveItems==='function'
     &&typeof widget.setChoiceByValue==='function'){
    widget.removeActiveItems(found.value);
    widget.setChoiceByValue(found.value);
   }
   el.value=found.value;
   el.dispatchEvent(new Event('change',{bubbles:true}));
   syncing=false;
  });
 });
})();
</script>
JS;
 }
 public static function localize_country_field($data,$form){
  if(!self::active()||!is_array($data)||($data['element']??'')!=='select_country'
   ||!self::is_nationality_field($data))return $data;
  self::$has_nationality_field=true;
  [$title,$placeholder]=self::captions(self::language());
  $data['settings']['label']=$title;
  $data['attributes']['placeholder']=$placeholder;
  $manual=self::manual_country();
  if($manual!==''&&empty($data['attributes']['value']))
   $data['attributes']['value']=$manual;
  return $data;
 }
 public static function localize_country_markup($html,$data,$form) {
  if(!self::active()||!is_string($html)||!is_array($data)||!self::is_nationality_field($data))return $html;
  $language=self::language();
  return preg_replace_callback(
   '/(<option\b[^>]*\bvalue=(["\x27])([A-Z]{2})\2[^>]*>)(.*?)(<\/option>)/is',
   static function($m)use($language){
    $label=self::label(strtoupper($m[3]),$language);
    return $label!==''?$m[1].esc_html($label).$m[5]:$m[0];
   },$html);
 }
 private static function fields_include_passport(array $fields):bool {
  foreach($fields as $field){
   if(!is_array($field))continue;
   $name=strtolower((string)($field['attributes']['name']??''));
   $label=strtolower((string)($field['settings']['label']??''));
   if($name==='dropdown_1'){
    $opts=$field['settings']['advanced_options']??[];
    if(is_array($opts)&&count($opts)===195){
     $values=array_map(static fn($row)=>(string)($row['value']??''),$opts);
     if(hash_equals(self::LEGACY_VALUES_SHA,hash('sha256',wp_json_encode($values))))return true;
    }
   }
   // These canonical field names remain stable even when WPML translates labels.
   if(in_array($name,['country-list','travel_booking_passport_country','nationality','passport_country'],true))return true;
   foreach(($field['columns']??[]) as $column)
    if(is_array($column)&&self::fields_include_passport((array)($column['fields']??[])))return true;
   if(!empty($field['fields'])&&self::fields_include_passport((array)$field['fields']))return true;
  }
  return false;
 }
 public static function ensure_booking_field($form){
  if(!self::active()||!is_object($form)||!isset($form->id,$form->fields['fields'])||!is_array($form->fields['fields']))return $form;
  $id=(int)$form->id;
  $title=strtolower((string)($form->title??''));
  // Allow listed legacy booking/inquiry forms, plus new tour or booking forms that are created later.
  $configured=(array)get_option('mad4b_passport_booking_form_ids_v1',[]);
  $allowed=in_array($id,array_map('intval',$configured),true);
  if(!$allowed&&MAD4B_Portable_Module_Scope_V1::enabled('327-mad4b-fluent-passport-locale'))
   $allowed=in_array($id,[3,5,6,7,8,11],true)||preg_match('/tour|booking|reservation/i',$title);
  if(!$allowed)return $form;
  if(self::fields_include_passport($form->fields['fields']))return $form;
  [$label,$placeholder]=self::captions(self::language());
  $manual=self::manual_country();
  $field=[
   'element'=>'select_country',
   'attributes'=>['name'=>'travel_booking_passport_country','id'=>'','class'=>'',
    'value'=>$manual,'placeholder'=>$placeholder],
   'settings'=>['label'=>$label,'label_placement'=>'','help_message'=>'',
    'country_list'=>['active_list'=>'all','visible_list'=>[],'hidden_list'=>[]],
    'enable_select_2'=>'yes',
    'validation_rules'=>['required'=>['value'=>false,'message'=>'','global'=>true]]],
  ];
  $fields=$form->fields['fields'];
  $index=count($fields);
  foreach($fields as $i=>$entry)if(($entry['element']??'')==='custom_submit_button'){$index=$i;break;}
  array_splice($fields,$index,0,[$field]);
  $form->fields['fields']=$fields;
  self::$has_nationality_field=true;
  return $form;
 }
 /**
  * Read-only AJAX search over the exact immutable legacy Fluent Form #6
  * passport choices. Never change option values or stored submissions.
  */
 private static function legacy_rows():array {
  $id=(int)get_option('mad4b_passport_legacy_form_id_v1',0);
  if(!$id&&MAD4B_Portable_Module_Scope_V1::enabled('327-mad4b-fluent-passport-locale'))$id=6;
  if(!$id)return [];
  global $wpdb;
  $table=$wpdb->prefix.'fluentform_forms';
  $json=$wpdb->get_var($wpdb->prepare("SELECT form_fields FROM {$table} WHERE id=%d LIMIT 1",$id));
  if(!is_string($json))return [];
  $cacheKey='mad4b_passport_legacy_'.hash('sha256',$id.'|'.$json);
  $rows=wp_cache_get($cacheKey,'mad4b_passport');
  if(is_array($rows))return $rows;
  $tree=is_string($json)?json_decode($json,true):null;
  if(!is_array($tree))return [];
  $opts=null;
  $walk=static function($node)use(&$walk,&$opts){
   if(!is_array($node)||$opts!==null)return;
   if(($node['element']??null)==='select' &&
      ($node['attributes']['name']??null)==='dropdown_1'){
    $opts=$node['settings']['advanced_options']??null;return;
   }
   foreach($node as $child)if(is_array($child))$walk($child);
  };
  $walk($tree);
  if(!is_array($opts)||count($opts)!==195)return [];
  $values=array_map(static fn($x)=>(string)($x['value']??''),$opts);
  if(!hash_equals(self::LEGACY_VALUES_SHA,hash('sha256',wp_json_encode($values))))return [];
  $codes=explode(' ',self::LEGACY_CODES);
  if(count($codes)!==count($values))return [];
  $rows=[];
  foreach($codes as $i=>$code){
   if(!preg_match('/^[A-Z]{2}$/D',$code)||!is_array($opts[$i]))return [];
   $value=(string)($opts[$i]['value']??'');
   if($value===''||strlen($value)>80)return [];
   $rows[]=['iso'=>$code,'value'=>$value];
  }
  wp_cache_set($cacheKey,$rows,'mad4b_passport',3600);
  return $rows;
 }
 private static function normalized(string $value):string {
  $value=remove_accents($value);
  return function_exists('mb_strtolower')?mb_strtolower($value,'UTF-8'):strtolower($value);
 }
 public static function search_passport($request) {
  if(!self::active())return new \WP_Error('passport_search_not_ready','Country search unavailable',['status'=>503]);
  $q=(string)$request->get_param('q');
  $lang=(string)$request->get_param('lang');
  if($lang==='')$lang=self::language();
  if(!preg_match('/^[a-z]{2,3}(?:-[a-zA-Z0-9]{2,8})*$/D',$lang))return new \WP_Error('passport_search_locale_invalid','Unsupported language',['status'=>400]);
  if(strlen($q)>64)return new \WP_Error('passport_search_query_too_long','Search too long',['status'=>400]);
  $q=self::normalized(trim(sanitize_text_field($q)));
  $rows=self::legacy_rows();
  if(count($rows)!==195)return new \WP_Error('passport_search_contract_unavailable','Country choices unavailable',['status'=>503]);
  $matches=[];
  $priorities=['EG','US','GB','AE','FR','DE','ES','IT'];
  $favorites=[];
  foreach($rows as $r){
   $label=self::label($r['iso'],$lang);
   if($label==='')return new \WP_Error('passport_search_label_unavailable','Country label unavailable',['status'=>503]);
   $needle=self::normalized($label.' '.$r['value'].' '.$r['iso']);
   if($q!==''&&strpos($needle,$q)===false)continue;
   $row=['value'=>$r['value'],'label'=>$label,'iso'=>$r['iso']];
   if($q===''&&in_array($r['iso'],$priorities,true))$favorites[$r['iso']]=$row;
   else $matches[]=$row;
  }
  if($q===''){
   $ordered=[];
   foreach($priorities as $iso)if(isset($favorites[$iso]))$ordered[]=$favorites[$iso];
   $matches=array_merge($ordered,$matches);
  }
  $response=rest_ensure_response(['results'=>array_slice($matches,0,14),
    'has_more'=>count($matches)>14,'query'=>$q,'total'=>count($rows)]);
  $response->header('Cache-Control','public, max-age=120');
  return $response;
 }
 public static function public_country_route():void {
  register_rest_route('mad4b/v1','/passport-countries',[
   'methods'=>'GET','permission_callback'=>'__return_true',
   'callback'=>[self::class,'search_passport'],
   'args'=>[
    'q'=>['type'=>'string','required'=>false,'default'=>''],
    'lang'=>['type'=>'string','required'=>false,'default'=>'']
   ]
  ]);
 }
 public static function enqueue_passport_search():void {
  if(!self::active()||!is_singular('tours-and-activities')||
     count(self::legacy_rows())!==195)return;
  $root='plugins/mad4b-platform/legacy-mu-tree/assets/';
  if(!is_readable(WP_CONTENT_DIR.'/'.$root.'mad4b-passport-country-ajax-v1.js'))$root='mu-plugins/assets/';
  $script=WP_CONTENT_DIR.'/'.$root.'mad4b-passport-country-ajax-v1.js';
  $css=WP_CONTENT_DIR.'/'.$root.'mad4b-passport-country-ajax-v1.css';
  if(!is_readable($script)||!is_readable($css))return;
  $handle='mad4b-passport-country-ajax-v1';
  wp_enqueue_script($handle,content_url($root.'mad4b-passport-country-ajax-v1.js'),
    [],(string)filemtime($script),true);
  wp_add_inline_script($handle,'window.MAD4BPassportSearchV1='.wp_json_encode([
   'endpoint'=>rest_url('mad4b/v1/passport-countries'),
   'lang'=>self::language(),
  ],JSON_UNESCAPED_SLASHES).';','before');
  wp_enqueue_style($handle,content_url($root.'mad4b-passport-country-ajax-v1.css'),
    [],(string)filemtime($css));
 }
 public static function print_single_control_guard():void {
  if(!self::active())return;
  echo '<style id="mad4b-passport-single-control-css" data-no-optimize="1">'
   .'form.fluent_form_6 select[name="dropdown_1"].mad4b-passport-native-hidden,'
   .'form.fluent_form_6 [data-mad4b-passport-mode="modern"] > select[name="dropdown_1"],'
   .'form.fluent_form_6 .ff-el-input--content:has(> .mad4b-passport-inline:not([hidden])) > select[name="dropdown_1"]'
   .'{position:fixed!important;left:-9999px!important;top:-9999px!important;width:1px!important;height:1px!important;'
   .'min-width:0!important;min-height:0!important;max-width:1px!important;max-height:1px!important;'
   .'padding:0!important;margin:0!important;border:0!important;overflow:hidden!important;opacity:0!important;'
   .'pointer-events:none!important;clip:rect(0,0,0,0)!important;clip-path:inset(50%)!important;'
   .'appearance:none!important;-webkit-appearance:none!important;}'
   .'</style>'."\n";
 }
 public static function boot():void {
  add_action('rest_api_init',[__CLASS__,'public_country_route']);
  add_action('wp_enqueue_scripts',[__CLASS__,'enqueue_passport_search'],40);
  add_action('wp_head',[__CLASS__,'print_single_control_guard'],6);
  add_filter('fluentform/rendering_form',[__CLASS__,'ensure_booking_field'],9999,1);
  add_filter('fluentform/rendering_field_data_select',[__CLASS__,'localize_legacy_select'],9999,2);
  add_filter('fluentform/rendering_field_html_select',[__CLASS__,'tag_legacy_country_options'],9999,3);
  add_action('wp_footer',[__CLASS__,'print_sync_script'],55);
  add_filter('fluentform/rendering_field_data_select_country',[__CLASS__,'localize_country_field'],9999,2);
  add_filter('fluentform/rendering_field_html_select_country',[__CLASS__,'localize_country_markup'],9999,3);
 }
}
add_filter('woocommerce_countries',['MAD4B_Fluent_Passport_Locale_V1','localize_woo_countries'],900,1);
if(did_action('plugins_loaded')){MAD4B_Fluent_Passport_Locale_V1::boot();}else{add_action('plugins_loaded',['MAD4B_Fluent_Passport_Locale_V1','boot'],100);}
