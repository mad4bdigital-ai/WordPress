<?php
/**
 * Plugin Name: MAD4B Property-Scoped Cruise Runs v1
 * Description: Native JetEngine vessel Run fields and read-only Package-to-Property sailing matching, without Rate or order mutation.
 * Version: 1.2.1
 */
defined('ABSPATH')||exit;
if(!class_exists('MAD4B_Property_Cruise_Runs_V1',false)){
final class MAD4B_Property_Cruise_Runs_V1 {
 const CONTRACT='mad4b.property-cruise-runs.v1';
 const RUNS='mad4b_property_cruise_runs_v1';
 const EXCEPTIONS='mad4b_property_cruise_run_exceptions_v1';
 const PROPERTY_TYPES=['cruise','nile-cruise','dahabiya-nile-cruise','lake-nasser-cruises','felucca-nile-cruise','boat'];
 public static function isCruise(int $property):bool {
   if(get_post_type($property)!=='properties')return false;
   $terms=wp_get_object_terms($property,'property-types',['fields'=>'slugs']);
   return !is_wp_error($terms)&&is_array($terms)&&
      (bool)array_intersect(self::PROPERTY_TYPES,$terms);
 }
 private static function field(string $name,string $title,string $type='text',
    array $options=[],string $description=''):array{
   static $id=97220010;
   $result=['name'=>$name,'title'=>$title,'object_type'=>'field','type'=>$type,
      'id'=>++$id,'is_required'=>false,'isNested'=>true,
      'width'=>'50%','description'=>$description,'options_source'=>'manual'];
   if($options)$result['options']=array_map(
      static fn($v,$k)=>['key'=>(string)$k,'value'=>(string)$v],
      array_values($options),array_keys($options)); // replaced explicitly below if desired
   return $result;
 }
 private static function select(string $name,string $title,array $choices,string $description=''):array{
   $f=self::field($name,$title,'select',[],$description);
   $f['options']=[];foreach($choices as $k=>$v)$f['options'][]=['key'=>(string)$k,'value'=>$v];
   return $f;
 }
 public static function schemaFields():array {
   $program=self::select('program_term_id','Program',[],
      'Programs taxonomy is the itinerary authority. Property Run only records when this vessel operates it.');
   $port=self::select('origin_term_id','Departure port / city',[],
      'Choose the exact Destinations taxonomy term; required for package route matching.');
   $end=self::select('destination_term_id','Arrival port / city',[],
      'Use a real destination term, not a free-text tour city.');
   $runs=[
      self::field('run_key','Run Code','text',[],
        'Unique within this vessel (e.g. LUX-ASW-4N-MON); keeps exceptions stable.'),
      $program,
      self::select('route_variant','Sailing Direction / Route',[
          'luxor_to_aswan'=>'Luxor → Aswan',
          'aswan_to_luxor'=>'Aswan → Luxor',
          'luxor_roundtrip'=>'Luxor round-trip / 7-night combination',
          'aswan_roundtrip'=>'Aswan round-trip / 7-night combination',
          'luxor_to_aswan_leisure'=>'Luxor → Aswan plus leisure',
          'aswan_to_luxor_leisure'=>'Aswan → Luxor plus leisure',
          'custom_verified'=>'Custom route with separately verified Program/Ports'
      ],'For 7-night Programs must match the native Rate route variant.'),
      $port,$end,
      self::select('recurrence','Departure Schedule',[
          'weekly'=>'Weekly repeating sailing','specific_date'=>'One specific departure date'
      ],'Never infer a sailing from itinerary day titles.'),
      self::select('weekday','Weekly Departure Day',[
          '1'=>'Monday','2'=>'Tuesday','3'=>'Wednesday','4'=>'Thursday',
          '5'=>'Friday','6'=>'Saturday','7'=>'Sunday'
      ],'ISO weekday, used only when recurrence is Weekly.'),
      self::field('fixed_date','Specific Departure Date','text',[],
        'YYYY-MM-DD; used only for a one-off departure.'),
      self::field('valid_from','Validity From','text',[],'YYYY-MM-DD; required for weekly schedule.'),
      self::field('valid_to','Validity Until','text',[],'YYYY-MM-DD; required for weekly schedule.'),
      self::field('departure_time','Local Embarkation Time','text',[],
        'HH:MM in Africa/Cairo, independently checked against operator timetable.'),
      self::select('status','Schedule Review',[
          'draft'=>'Draft — do not sell',
          'operator_confirmed'=>'Operator schedule confirmed — financial approval still required',
          'suspended'=>'Suspended / no new departures'
      ],'Status is editorial evidence only. It does not validate cabin inventory or costs.'),
      self::field('operator_reference','Operator Schedule Evidence','text',[],
        'Supplier reference/contract/receipt identifier; not an automatic cost approval.'),
      self::field('notes','Operations Notes','textarea',[],
        'Embarkation point, sailing exceptions, transport pickup, operational requirements.')
   ];
   $exceptions=[
      self::field('run_key','Run Code','text',[],'Must refer to an existing Property Run.'),
      self::field('date','Sailing Date','text',[],'YYYY-MM-DD, local Cairo date.'),
      self::select('action','Exception',[
        'cancel'=>'Cancel departure','time_change'=>'Departure time changed',
        'additional'=>'Additional departure (requires separate operator review)'
      ]),
      self::field('new_time','Revised Time','text',[],'HH:MM if departure time changes.'),
      self::field('source_ref','Operator Exception Evidence','text',[],'Required to confirm the exception.')
   ];
   $parent=static function(string $key,string $title,array $nested,int $id,string $text):array{
     return ['name'=>$key,'title'=>$title,'object_type'=>'field',
       'type'=>'repeater','id'=>$id,'options_source'=>'manual','options'=>[],
       'repeater-fields'=>$nested,'is_required'=>false,
       'repeater_collapsed'=>true,'repeater_title_field'=>'run_key',
       'repeater_save_separate'=>true,'show_in_rest'=>false,
       'revision_support'=>true,'width'=>'100%','description'=>$text];
   };
   return [
     $parent(self::RUNS,'Cruise Property — Sailing Runs / Weekly Operation',
       $runs,97220001,
       'Vessel-owned schedule available to many general Packages. Do NOT specify Package Level or selling price here. Unit allotments and Property/Unit Rates remain the financial source.'),
     $parent(self::EXCEPTIONS,'Cruise Property — Sailing Exceptions / Blackouts',
       $exceptions,97220002,
       'Overrides one run on one date. No automatic approval or priced availability; saved separately from Tour legacy cruise_runs.')
   ];
 }
 private static function termOptions(string $taxonomy):array{
   $all=get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>false,'number'=>0,'orderby'=>'name']);
   if(is_wp_error($all))return [];
   $options=[['key'=>'','value'=>'— Choose a verified term —']];
   foreach($all as $t)if($t instanceof WP_Term)$options[]=[
     'key'=>(string)$t->term_id,'value'=>$t->name.' (#'.$t->term_id.')'];
   return $options;
 }
 public static function dynamicFields($fields,$owner=null):array {
   if(!is_admin()||!is_array($fields))return $fields;
   $names=array_column($fields,'name');
   if(!in_array(self::RUNS,$names,true)||!in_array(self::EXCEPTIONS,$names,true))return $fields;
   // The Post Type is the native Properties CPT. Current Taxonomy controls
   // visibility; saved non-cruise fields are NEVER auto-deleted.
   $id=absint($_GET['post']??$_POST['post_ID']??0);
   if(!$id||get_post_type($id)!=='properties'||!self::isCruise($id))
     return array_values(array_filter($fields,static fn($f)=>
       !in_array($f['name']??'',[self::RUNS,self::EXCEPTIONS],true)));
   // The native Nile Program editor owns itinerary term eligibility.
   // Vessel schedules must not unexpectedly acquire unrelated Day Tour Terms.
   $kind=wp_get_object_terms($id,'property-types',['fields'=>'slugs']);
   $isNile=is_array($kind) && (bool)array_intersect($kind,
      ['nile-cruise','dahabiya-nile-cruise','cruise']);
   $isOtherVessel=is_array($kind) && (bool)array_intersect($kind,
      ['lake-nasser-cruises','felucca-nile-cruise','boat']);
   // Nile vessels get Nile-native Programs; Lake Nasser/other vessels may
   // use other structured Programs. No fixed three-Program catalogue.
   if($isNile && !$isOtherVessel && class_exists('MAD4B_Nile_Program_First_Editor_V1',false)){
     $options=MAD4B_Nile_Program_First_Editor_V1::program_options(0);
     $program=[['key'=>'','value'=>'— Choose a verified Cruise Program —']];
     foreach((array)$options as $entry)if(is_array($entry) && !empty($entry['key']))
        $program[]=['key'=>(string)$entry['key'],'value'=>(string)$entry['value']];
   }else{
     $options=self::termOptions('programs');
     $program=array_values(array_filter($options,static function(array $entry):bool{
       $tid=(int)($entry['key']??0);
       if(!$tid)return true;
       $itinerary=get_term_meta($tid,'program_itinerary',true);
       if(is_array($itinerary)&&count($itinerary)>=2)return true;
       return class_exists('MAD4B_Cruise_Program_Composer_V1',false)
         && (bool)MAD4B_Cruise_Program_Composer_V1::definition($tid);
     }));
   }
   // Preserve saved custom Programs even if a new Program Registry hides them.
   $known=array_column($program,'key');
   $saved=get_post_meta($id,self::RUNS,true);
   foreach((array)$saved as $row)if(is_array($row)){
      $term=(int)($row['program_term_id']??0);
      if(!$term||in_array((string)$term,$known,true))continue;
      $item=get_term($term,'programs');
      if($item instanceof WP_Term)$program[]=['key'=>(string)$term,
         'value'=>$item->name.' — existing link requires review'];
   }
   $ports=self::termOptions('destinations');
   foreach($fields as &$f)if(($f['name']??'')===self::RUNS){
      foreach($f['repeater-fields'] as &$nested){
        if(($nested['name']??'')==='program_term_id')$nested['options']=$program;
        if(in_array($nested['name']??'',['origin_term_id','destination_term_id'],true))
            $nested['options']=$ports;
      }unset($nested);
   }unset($f);
   return $fields;
 }
 private static function row():array|WP_Error{
   global $wpdb;$table=$wpdb->prefix.'jet_post_types';
   $row=$wpdb->get_row($wpdb->prepare(
     "SELECT id,meta_fields FROM {$table} WHERE slug=%s LIMIT 1",'properties'),ARRAY_A);
   if(!$row)return new WP_Error('property_schema_missing');
   $schema=maybe_unserialize($row['meta_fields']??'');
   if(!is_array($schema)||count($schema)<50)return new WP_Error('property_schema_corrupt');
   $row['fields']=$schema;return $row;
 }
 public static function schemaReview():array|WP_Error {
   $r=self::row();if(is_wp_error($r))return $r;
   $names=array_column($r['fields'],'name');
   $ours=[self::RUNS,self::EXCEPTIONS];
   $present=array_values(array_intersect($names,$ours));
   $other=array_values(array_diff($ours,$names));
   $valid=count($names)===count(array_unique($names));
   return ['contract'=>self::CONTRACT,'site'=>home_url(),'id'=>(int)$r['id'],
     'current_count'=>count($names),'present'=>$present,'missing'=>$other,
     'valid_unique_fields'=>$valid,'current_sha256'=>hash('sha256',$r['meta_fields']),
     'native_schema_ready'=>!$other&&$valid,'estimated_new_fields'=>count($other)];
 }
 public static function applySchema(string $expected,string $backup):array|WP_Error{
   if(!current_user_can('manage_options'))return new WP_Error('property_schema_write_denied');
   $r=self::row();if(is_wp_error($r))return $r;
   if(strlen($expected)!==64||!hash_equals(hash('sha256',$r['meta_fields']),$expected))
     return new WP_Error('property_schema_changed');
   $dir=realpath($backup);
   if(!$dir||!is_dir($dir)||!is_writable($dir))return new WP_Error('property_schema_backup_unavailable');
   foreach([ABSPATH,WP_CONTENT_DIR] as $web)if(str_starts_with($dir.'/',rtrim(realpath($web)?:$web,'/').'/'))
      return new WP_Error('property_schema_backup_in_web_root');
   $names=array_column($r['fields'],'name');$extra=self::schemaFields();
   foreach($extra as $field)if(in_array($field['name'],$names,true))return new WP_Error('property_schema_already_contains_field');
   $index=array_search('prop_accommodation_schedule_mode',$names,true);
   if($index===false)return new WP_Error('property_schema_anchor_missing');
   $target=$r['fields'];array_splice($target,$index+1,0,$extra);
   $after=serialize($target);$path=$dir.'/'.sanitize_file_name((string)wp_parse_url(home_url(),PHP_URL_HOST)).
      '-properties-before-'.hash('sha256',$r['meta_fields']).'.serialize';
   if(!is_file($path) && file_put_contents($path,$r['meta_fields'],LOCK_EX)===false)
      return new WP_Error('property_schema_backup_write_failed');
   if(hash_file('sha256',$path)!==hash('sha256',$r['meta_fields']))
      return new WP_Error('property_schema_backup_digest_mismatch');
   chmod($path,0600);
   global $wpdb;$table=$wpdb->prefix.'jet_post_types';
   if((int)$wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s,0)",'mad4b_cruise_property_schema_v1'))!==1)
      return new WP_Error('property_schema_busy');
   try {
      // Compare and swap. Never overwrite somebody else's schema edit.
      $changed=$wpdb->query($wpdb->prepare(
        "UPDATE {$table} SET meta_fields=%s WHERE id=%d AND meta_fields=%s",
         $after,(int)$r['id'],$r['meta_fields']));
      if($changed!==1)return new WP_Error('property_schema_cas_failed');
      $confirm=self::row();
      if(is_wp_error($confirm)||!hash_equals(hash('sha256',$after),
         hash('sha256',$confirm['meta_fields']??'')))return new WP_Error('property_schema_readback_failed');
      return ['status'=>'native_jetengine_fields_added','site'=>home_url(),
       'fields'=>[self::RUNS,self::EXCEPTIONS],
       'old_sha256'=>$expected,'new_sha256'=>hash('sha256',$after),
       'backup'=>$path,'postmeta_written'=>false,'rates_written'=>false];
   }finally{
      $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)",'mad4b_cruise_property_schema_v1'));
   }
 }
 private static function cleanDate($value):?string{
   if(!is_string($value)||!preg_match('/^20\d{2}-\d{2}-\d{2}$/D',$value))return null;
   $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Africa/Cairo'));
   return $d&&$d->format('Y-m-d')===$value?$value:null;
 }
 private static function monday(string $day):int{
   return (int)(new DateTimeImmutable($day,new DateTimeZone('Africa/Cairo')))->format('N');
 }
 private static function canonical(int $id,string $type):int{
   $base=(int)apply_filters('wpml_object_id',$id,$type,false,'en');
   return $base>0?$base:$id;
 }
 private static function locationGroup(int $term):string {
   if(!($t=get_term($term,'destinations')) instanceof WP_Term)return '';
   $slugs=[$t->slug];
   foreach((array)get_ancestors($term,'destinations','taxonomy') as $ancestor){
     $a=get_term((int)$ancestor,'destinations');
     if($a instanceof WP_Term)$slugs[]=$a->slug;
   }
   foreach($slugs as $slug){
     if(in_array($slug,['luxor','luxor-city','luxor-gov'],true))return 'luxor';
     if(in_array($slug,['aswan-city','aswan-gov','aswan'],true))return 'aswan';
   }
   return $t->slug;
 }
 private static function routeOK(array $run,array $context):bool{
    $from=strtolower(sanitize_key((string)($context['from']??'')));
    $to=strtolower(sanitize_key((string)($context['to']??'')));
    if($from && self::locationGroup((int)$run['origin_term_id'])!==$from)return false;
    if($to && self::locationGroup((int)$run['destination_term_id'])!==$to)return false;
    $variant=(string)($context['variant']??'');
    if($variant && $variant!==(string)($run['route_variant']??''))return false;
    return true;
 }
 private static function exclusions(int $property,string $code,string $date):array{
   $result=['cancelled'=>false,'new_time'=>null,'additional'=>false,'issues'=>[]];
   $rows=get_post_meta($property,self::EXCEPTIONS,true);
   foreach((array)$rows as $r){
     if(!is_array($r)||sanitize_key((string)($r['run_key']??''))!==$code||
        ($r['date']??'')!==$date)continue;
     $action=(string)($r['action']??'');
     if($action==='cancel')$result['cancelled']=true;
     elseif($action==='time_change' && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',(string)($r['new_time']??'')))
       $result['new_time']=$r['new_time'];
     elseif($action==='additional')$result['additional']=true;
     else $result['issues'][]='malformed_exception';
     if(empty($r['source_ref']))$result['issues'][]='operator_exception_reference_missing';
   }
   return $result;
 }
 public static function sailings(int $property,int $program,string $date,array $context=[]):array{
    $result=['contract'=>self::CONTRACT,'property_id'=>$property,
       'program_term_id'=>$program,'departure_date'=>$date,'status'=>'no_match',
       'matches'=>[],'reviews'=>[],'inventory_checked'=>false,
       'cost_approved'=>false,'bookable'=>false,'price_computed'=>false];
    $source=self::canonical($property,'properties');
    if(!self::isCruise($source)||get_post_status($source)!=='publish')
      return $result+['reason'=>'cruise_property_unavailable'];
    $date=self::cleanDate($date);
    if(!$date)return $result+['reason'=>'invalid_date'];
    $program=self::canonical($program,'programs');
    if(!($term=get_term($program,'programs')) instanceof WP_Term)
      return $result+['reason'=>'program_unknown'];
    $rows=get_post_meta($source,self::RUNS,true);
    $counts=[];
    foreach((array)$rows as $saved)if(is_array($saved)){
      $k=sanitize_key((string)($saved['run_key']??''));
      if($k!=='')$counts[$k]=($counts[$k]??0)+1;
    }
    foreach((array)$rows as $r){
      if(!is_array($r))continue;
      $key=sanitize_key((string)($r['run_key']??''));
      if(!$key || ($counts[$key]??0)!==1){
          $result['reviews'][]='empty_or_duplicate_run_code';continue;
      }
      if(self::canonical((int)($r['program_term_id']??0),'programs')!==$program)continue;
      if((string)($r['status']??'draft')==='suspended')continue;
      if(!self::routeOK($r,$context))continue;
      $fixed=self::cleanDate((string)($r['fixed_date']??''));
      $start=self::cleanDate((string)($r['valid_from']??''));
      $end=self::cleanDate((string)($r['valid_to']??''));
      $occurs=false;
      if(($r['recurrence']??'')==='specific_date')$occurs=$fixed===$date;
      elseif(($r['recurrence']??'')==='weekly')
        $occurs=$start!==null&&$end!==null&&$start<=$date&&$end>=$date&&
          (int)($r['weekday']??0)===self::monday($date);
      // A dated, source-backed Additional Sailing may supplement the weekly
      // rule, without creating or silently confirming sale inventory.
      $except=self::exclusions($source,$key,$date);
      if(!$occurs && $except['additional'] && !$except['issues'])$occurs=true;
      if(!$occurs)continue;
      $time=(string)($r['departure_time']??'');
      $ports=(int)($r['origin_term_id']??0)>0&&(int)($r['destination_term_id']??0)>0 &&
        get_term((int)$r['origin_term_id'],'destinations') instanceof WP_Term &&
        get_term((int)$r['destination_term_id'],'destinations') instanceof WP_Term;
      if(!$ports||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time)){
         $result['reviews'][]='run_port_or_time_missing_'.$key;continue;
      }
      if($except['cancelled'])continue;
      if($except['new_time']!==null)$time=$except['new_time'];
      $matched=[
        'run_key'=>$key,'property_id'=>$source,'program_term_id'=>$program,
        'departure_date'=>$date,'departure_time_local'=>$time,
        'origin_term_id'=>(int)$r['origin_term_id'],
        'destination_term_id'=>(int)$r['destination_term_id'],
        'route_variant'=>(string)($r['route_variant']??''),
        'operator_schedule_status'=>(string)($r['status']??'draft'),
        'operator_evidence_present'=>!empty($r['operator_reference']),
        'exceptions'=>$except,'inventory_verified'=>false,'price_authority'=>false,
        'status'=>($r['status']??'draft')==='operator_confirmed'
          ?(!empty($r['operator_reference'])
            ?'operator_schedule_proposal_needs_cabin_and_cost'
            :'operator_confirmation_reference_missing')
          :'draft_schedule_preview'
      ];
      $result['matches'][]=$matched;
    }
    if($result['matches'])$result['status']='matched_schedules_only';
    elseif(!$rows)$result['status']='vessel_has_no_property_runs';
    return $result;
 }
 public static function package(int $tour,string $startDate,int $tier=0,int $page=1):array {
    static $cache=[];
    $page=max(1,$page);
    $cacheKey=implode('|',[$tour,$startDate,$tier,$page]);
    if(isset($cache[$cacheKey]))return $cache[$cacheKey];
    $result=['contract'=>self::CONTRACT,'tour_id'=>$tour,'travel_date'=>$startDate,
       'package_term_id'=>$tier,'stages'=>[],'properties_compared'=>0,
       'source_priority'=>class_exists('MAD4B_Cruise_Price_Source_Fallback_V1',false)
         ?MAD4B_Cruise_Price_Source_Fallback_V1::ORDER:[],
       'phases'=>['candidate','schedule_matched','pricing_ready'],
       'cost_approved'=>false,'bookable'=>false,'rate_created'=>false,
       'status'=>'candidate_discovery'];
    $tour=self::canonical($tour,'tours-and-activities');
    if(!self::cleanDate($startDate))return array_replace($result,['status'=>'invalid_date']);
    if(!class_exists('MAD4B_Package_Stage_Rate_Guard_V1',false)||
      !MAD4B_Package_Stage_Rate_Guard_V1::applies($tour))
      return array_replace($result,['status'=>'not_package_tour']);
    $plan=get_post_meta($tour,MAD4B_Package_Stage_Rate_Guard_V1::SOURCE,true);
    $bind=get_post_meta($tour,MAD4B_Package_Stage_Rate_Guard_V1::BINDINGS,true);
    $by=[];
    foreach((array)($bind['bindings']??[]) as $b)
       if(is_array($b)&&isset($b['stage_key']))$by[$b['stage_key']]=$b;
    $vessels=get_posts(['post_type'=>'properties','post_status'=>'publish',
       'fields'=>'ids','posts_per_page'=>-1,'suppress_filters'=>true,
       'no_found_rows'=>true,'tax_query'=>[[
          'taxonomy'=>'property-types','field'=>'slug',
          'terms'=>self::PROPERTY_TYPES,'operator'=>'IN','include_children'=>false
       ]]]);
    foreach((array)($plan['stages']??[]) as $stage){
      if(!is_array($stage)||($stage['lodging_kind']??'')!=='cruise')continue;
      $key=(string)($stage['stage_key']??'');
      $program=(array)($by[$key]['cruise_program']??[]);
      $term=(int)($program['program_term_id_en']??0);
      $night=(int)($stage['nights']??0);
      $start=(int)($stage['source_day_start']??0);
      $date=$start>0?(new DateTimeImmutable($startDate,new DateTimeZone('Africa/Cairo')))
          ->modify('+'.($start-1).' days')->format('Y-m-d'):'';
      $context=['from'=>$program['route_from']??'','to'=>$program['route_to']??''];
      // Use the local taxonomy identity and the composer, never another site's term IDs.
      $programTerm=get_term($term,'programs');
      $programSlug=$programTerm instanceof WP_Term?$programTerm->slug:'';
      $definition=class_exists('MAD4B_Cruise_Program_Composer_V1',false)
         ? MAD4B_Cruise_Program_Composer_V1::definition($term):null;
      $combined=$programSlug==='7-nights-8-day-itinerary'||is_array($definition);
      if($combined && !empty($program['route_variant']))$context['variant']=$program['route_variant'];
      $classicNile=in_array($programSlug,['3-nights-4-day-itinerary',
         '4-nights-5-day-itinerary','7-nights-8-day-itinerary'],true)
         ||(in_array($context['from'],['luxor','aswan'],true)
         &&in_array($context['to'],['luxor','aswan'],true));
      $row=['stage_key'=>$key,'program_term_id'=>$term,
        'departure_date'=>$date,'nights'=>$night,
        'route_from'=>$context['from'],'route_to'=>$context['to'],
        'candidate_count'=>0,'discovery_count'=>0,
        'schedule_matched_count'=>0,'pricing_ready_count'=>0,
        'phase_counts'=>['candidate'=>0,'schedule_matched'=>0,'pricing_ready'=>0],
        'candidates'=>[],'runs'=>[],'review'=>[],
        'pricing_scope'=>'editorial_price_reference_not_booking_authority',
        'checkout_ready'=>false];
      if(!$term||!$date||$night<1){
        $row['status']='program_or_date_missing';$result['stages'][]=$row;continue;
      }
      $native=get_term_meta($term,'program_itinerary',true);
      $nativeNights=is_array($native)&&count($native)>=2?count($native)-1:0;
      if(class_exists('MAD4B_Cruise_Program_Composer_V1',false)){
         $definition=MAD4B_Cruise_Program_Composer_V1::definition($term);
         if(is_array($definition)&&!empty($definition['expected_nights']))
            $nativeNights=(int)$definition['expected_nights'];
      }
      if($nativeNights<1 || $night!==$nativeNights){
         $row['status']='native_program_duration_mismatch';
         $row['native_program_nights']=$nativeNights;
         $result['stages'][]=$row;continue;
      }
      $shortlist=[];$seen=[];
      foreach($vessels as $property){
        $property=(int)$property;
        $canonical=self::canonical($property,'properties');
        if(!$canonical||isset($seen[$canonical]))continue;
        $seen[$canonical]=true;
        if(!self::isCruise($canonical)||get_post_status($canonical)!=='publish')continue;
        // Lake Nasser runs cannot satisfy classic Luxor/Aswan Nile Programs.
        // Keep Lake Nasser vessels in their own programme candidate pool.
        $vesselTypes=wp_get_post_terms($canonical,'property-types',['fields'=>'slugs']);
        if($classicNile && is_array($vesselTypes) &&
           in_array('lake-nasser-cruises',$vesselTypes,true))continue;
        $levels=wp_get_object_terms($canonical,'package_levels',['fields'=>'ids']);
        if(is_wp_error($levels))continue;
        $levels=array_map('intval',(array)$levels);
        if($tier && $levels && !in_array($tier,$levels,true))continue;
        $tierState=!$tier?'not_selected':($levels?'explicit_tier_link':
          'company_tier_assignment_review_required');
        $result['properties_compared']++;
        // Candidate discovery happens BEFORE Run, cabin inventory or price
        // approval, so no missing-source field silently hides a vessel.
        $sailing=self::sailings($canonical,$term,$date,$context);
        $selectedVessel=(int)($by[$key]['selected_vessel_id']??0);
        $unit=$selectedVessel===$canonical
          ?(int)($by[$key]['selected_cabin_unit_id']??0):0;
        $price=class_exists('MAD4B_Cruise_Price_Source_Fallback_V1',false)
          ?MAD4B_Cruise_Price_Source_Fallback_V1::preview(
              $canonical,$date,$night,2,$unit)
          :['price_basis_ready'=>false,'source'=>null,'price_authority'=>'provider_unavailable'];
        $priced=!empty($price['price_basis_ready']);
        $matches=(array)($sailing['matches']??[]);
        $operatorConfirmed=false;
        foreach($matches as $match)if(
           ($match['operator_schedule_status']??'')==='operator_confirmed' &&
           !empty($match['operator_evidence_present']))$operatorConfirmed=true;
        $phase=$matches?'schedule_matched':'candidate';
        // Pricing Ready means a date-matched, operator-confirmed Run has an
        // independently typed price source. It does not imply a bookable
        // cabin, payment-ready Rate or approved profit policy.
        if($operatorConfirmed && $priced)$phase='pricing_ready';
        $row['phase_counts'][$phase]++;
        $row['discovery_count']++;
        if($matches)$row['schedule_matched_count']++;
        if($phase==='pricing_ready')$row['pricing_ready_count']++;
        $baseSource=is_array($price['source']??null)?$price['source']:null;
        $item=[
          'property_id'=>$canonical,'name'=>get_the_title($canonical),
          'phase'=>$phase,'schedule_status'=>$sailing['status'],
          'matched_run_count'=>count($matches),
          'package_level_status'=>$tierState,
          'price_basis_ready'=>$priced,
          'price_source'=>$baseSource?[
              'source'=>$baseSource['source'],'id'=>$baseSource['id'],
              'amount'=>(($baseSource['price_kind']??'')==='cost' &&
                 !current_user_can('commerce_manage_pricing'))?null:$baseSource['amount'],
              'currency'=>$baseSource['currency'],
              'price_unit'=>$baseSource['price_unit'],
              'price_kind'=>$baseSource['price_kind']
            ]:null,
          'price_priority'=>$price['priority']??self::PROPERTY_TYPES,
          'price_reference_status'=>$price['price_authority']??'no_eligible_source',
          'price_warnings'=>$price['warnings']??[],
          'needs'=>array_values(array_filter([
             !$matches?'sailing_schedule_not_verified':null,
             $matches&&!$operatorConfirmed?'operator_schedule_evidence_missing':null,
             !$priced?'source_price_missing_or_incomplete':null,
             $tierState==='company_tier_assignment_review_required'?'company_tier_assignment_review_required':null,
             'cabin_inventory_and_booking_unverified'
          ])),
          'checkout_ready'=>false,'commercial_release_ready'=>false,
          'runs'=>array_map(static function($match)use($tierState,$price,$phase){
              $match['package_level_status']=$tierState;
              $match['phase']=$phase;
              $match['price_basis_ready']=!empty($price['price_basis_ready']);
              return $match;
          },$matches)
        ];
        $shortlist[]=$item;
        foreach($item['runs'] as $run){
          $row['candidate_count']++;
          $row['runs'][]=$run;
        }
      }
      usort($shortlist,static function($a,$b){
        $rank=['pricing_ready'=>0,'schedule_matched'=>1,'candidate'=>2];
        $ra=$rank[$a['phase']]??3;
        $rb=$rank[$b['phase']]??3;
        if($ra!==$rb)return $ra<=>$rb;
        if($a['price_basis_ready']!==$b['price_basis_ready'])
          return $a['price_basis_ready']?-1:1;
        return strcasecmp($a['name'],$b['name']);
      });
      $size=20;$row['page']=$page;$row['page_size']=$size;
      $lastPage=(int)ceil(count($shortlist)/$size);
      $row['has_more']=$page<$lastPage;
      $row['candidates']=$page<=$lastPage?array_slice($shortlist,($page-1)*$size,$size):[];
      $row['status']=$row['pricing_ready_count']?'pricing_ready':
        ($row['schedule_matched_count']?'schedule_matched':
        ($row['discovery_count']?'candidate':'no_cruise_properties_eligible'));
      $result['stages'][]=$row;
    }
    $result['status']='package_sailing_options_scanned';
    return $cache[$cacheKey]=$result;
 }
 public static function adminBox(WP_Post $post):void{
   if(!self::isCruise((int)$post->ID)||!current_user_can('edit_post',$post->ID))return;
   $runs=get_post_meta($post->ID,self::RUNS,true);
   $exceptions=get_post_meta($post->ID,self::EXCEPTIONS,true);
   echo '<p><strong>Vessel Operations → Programs → Sailing Runs → Units/Cabins → Property Rates.</strong></p>';
   echo '<p>Runs: '.esc_html((string)count((array)$runs)).
        ' · Exceptions: '.esc_html((string)count((array)$exceptions)).
        '. No rates, availability, inventory or price are certified by this repeater.</p>';
   echo '<p>Existing Tour cruise_runs remain valid for a specifically assigned vessel and are not copied here automatically.</p>';
 }
 public static function boot():void{
   add_filter('jet-engine/meta-boxes/raw-fields',[self::class,'dynamicFields'],100,2);
   add_action('add_meta_boxes_properties',static function(){
      add_meta_box('mad4b-property-cruise-runs-explainer',
        'MAD4B · Cruise Property Operations',[self::class,'adminBox'],
        'properties','normal','high');
   },30);
   if(defined('WP_CLI')&&WP_CLI)WP_CLI::add_command('mad4b cruise-property-runs',
      static function($args,$assoc){
        $method=$args[0]??'schema';
        if($method==='schema')$v=self::schemaReview();
        elseif($method==='sailing')$v=self::sailings(
          absint($assoc['property']??0),absint($assoc['program']??0),
          (string)($assoc['date']??''),[]);
        elseif($method==='package')$v=self::package(
          absint($assoc['tour']??0),(string)($assoc['date']??''),
          absint($assoc['tier']??0));
        else WP_CLI::error('schema|sailing|package');
        if(is_wp_error($v))WP_CLI::error($v->get_error_code());
        WP_CLI::line(wp_json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
      });
 }
}
MAD4B_Property_Cruise_Runs_V1::boot();
}
