<?php
/** Native, source-owned read capabilities; no independent execution registry. */
defined('ABSPATH') || exit;
final class MAD4B_Pricing_Native_Read_Abilities_V1 {
 private const PLUGIN='mad4b-pricing-registry';
 private static array $registered=[];
 private static $draftApply=null;
 private const DRAFT_APPLY="mad4b/pricing-package-draft-assignment-apply";
 private static function definitions():array {
  $pricing=['MAD4B_Transport_Pricing_Readiness_V1','permitted'];
  $admin=static fn()=>current_user_can('manage_options');
  $id=['type'=>'integer','minimum'=>1];
  $date=['type'=>'string','pattern'=>'^[0-9]{4}-[0-9]{2}-[0-9]{2}$'];
  $self=['MAD4B_Transport_Self_Pricing_Controls_V1','permitted'];
  $locale=['city'=>['type'=>'string','enum'=>array_merge([''],class_exists('MAD4B_Transport_Self_Pricing_Controls_V1')?MAD4B_Transport_Self_Pricing_Controls_V1::CITIES:[])],'lang'=>['type'=>'string','pattern'=>'^[a-z][a-z0-9_-]{1,15}$']];
  // Declare only reviewed, read-only owner callbacks. Never infer semantics from PHP names.
  return [
   'policy-registry'=>['Read the original unified policy registry; configuration and preview evidence only.', ['MAD4B_Unified_Pricing_Policy_Registry_V1','snapshot'],static fn()=>current_user_can('commerce_manage_pricing')&&current_user_can('manage_woocommerce'),[],[],static fn($i)=>MAD4B_Unified_Pricing_Policy_Registry_V1::snapshot()],
   'rules-visibility'=>['Read original pricing rule visibility, activation evidence and policy bindings; no quote or sale authority.', ['MAD4B_Pricing_Rules_Visibility_V1','snapshot'],['MAD4B_Pricing_Rules_Visibility_V1','permitted'],[],[],static fn($i)=>MAD4B_Pricing_Rules_Visibility_V1::snapshot(),['MAD4B_Unified_Pricing_Policy_Registry_V1','snapshot']],
   'sources'=>['Discover existing pricing sources and runtime availability.',[ 'MAD4B_Pricing_Source_Registry','snapshot'],static fn()=>current_user_can('manage_woocommerce'),[],['domain'=>['type'=>'string','pattern'=>'^[a-z][a-z0-9_]{0,63}$']],static fn($i)=>MAD4B_Pricing_Source_Registry::snapshot($i['domain']??'')],
   'transport-readiness'=>['Read original bounded transport pricing readiness scan.', ['MAD4B_Transport_Pricing_Readiness_V1','scan'],$pricing,[],[],static fn($i)=>MAD4B_Transport_Pricing_Readiness_V1::scan()],
   'transport-source-candidates'=>['Read original transport source evidence and review flags; not approved prices.', ['MAD4B_Transport_Source_Candidates_V1','snapshot'],$pricing,[],[],static fn($i)=>MAD4B_Transport_Source_Candidates_V1::snapshot()],
   'transport-cpt-readiness'=>['Read bounded native Transport Rate CPT and WPML diagnostics.', ['MAD4B_Transport_CPT_Readiness_V1','snapshot'],$pricing,[],[],static fn($i)=>MAD4B_Transport_CPT_Readiness_V1::snapshot()],
   'transport-enrichment-audit'=>['Read bounded original transport media and schedule diagnostics.', ['MAD4B_Transport_Enrichment_Audit_V1','snapshot'],$pricing,[],[],static fn($i)=>MAD4B_Transport_Enrichment_Audit_V1::snapshot()],
   'transport-pdf-review'=>['Read localized supplier PDF evidence; no commercial approval.', ['MAD4B_Transport_PDF_Review_V1','snapshot'],['MAD4B_Transport_PDF_Review_V1','permitted'],[],$locale,static fn($i)=>MAD4B_Transport_PDF_Review_V1::snapshot($i['city']??'',$i['lang']??'en')],
   'transport-self-catalog'=>['Read current self-provider source policy and localized source catalog.', ['MAD4B_Transport_Self_Pricing_Controls_V1','catalog'],$self,[],$locale,static fn($i)=>MAD4B_Transport_Self_Pricing_Controls_V1::catalog($i['city']??'',$i['lang']??'en')],
   'transport-self-preview'=>['Preview original self-provider reference calculation only; no published price or checkout.', ['MAD4B_Transport_Self_Pricing_Controls_V1','preview'],$self,['key'=>['type'=>'string','pattern'=>'^(Cairo|Aswan|Luxor):[0-9]{1,2}$'],'vehicle'=>['type'=>'string','enum'=>class_exists('MAD4B_Transport_Self_Pricing_Controls_V1')?MAD4B_Transport_Self_Pricing_Controls_V1::VEHICLES:[]],'quantity'=>['type'=>'integer','minimum'=>1,'maximum'=>30]],[],static fn($i)=>MAD4B_Transport_Self_Pricing_Controls_V1::preview($i)],
   'package-seasonal-tours'=>['Read original seasonal assignment tour list; bounded by owner implementation.', ['MAD4B_Package_Seasonal_Assignment_V1','tours'],$admin,[],[],static fn($i)=>MAD4B_Package_Seasonal_Assignment_V1::tours(),['MAD4B_Package_Stage_Rate_Guard_V1','canonicalTour']],
   'transport-component-status'=>['Read eligibility of one editable transportation; no rate approval.', ['MAD4B_Transport_Tour_Component_Eligibility_V1','inspection'],['MAD4B_Transport_Self_Pricing_Controls_V1','permitted'],['post_id'=>$id],[],static function($i){
     if(get_post_type($i['post_id'])!=='transportations'||!current_user_can('edit_post',$i['post_id']))return new WP_Error('pricing_native_object_denied');
     return MAD4B_Transport_Tour_Component_Eligibility_V1::inspection($i['post_id']);
   }],
   'package-catalog'=>['Discover canonical package tours and tiers from original records.', ['MAD4B_Package_Component_Readiness_V1','catalog'],$admin,[],[],static fn($i)=>MAD4B_Package_Component_Readiness_V1::catalog(),['MAD4B_Package_Stage_Rate_Guard_V1','canonicalTour']],
   'package-readiness'=>['Read original package stage readiness for an explicit travel window.', ['MAD4B_Package_Component_Readiness_V1','report'],$admin,['from'=>$date,'to'=>$date],[],static fn($i)=>MAD4B_Package_Component_Readiness_V1::report($i['from'],$i['to']),['MAD4B_Package_Stage_Rate_Guard_V1','review']],
   'package-seasonal-catalog'=>['Read original seasonal assignment catalog for one authorized package.', ['MAD4B_Package_Seasonal_Assignment_V1','catalog'],$admin,['tour_id'=>$id],[],static fn($i)=>MAD4B_Package_Seasonal_Assignment_V1::catalog($i['tour_id']),['MAD4B_Package_Stage_Rate_Guard_V1','canonicalTour']],
   'package-draft-assignment-preview'=>['Preview source-derived stopped Tour Rate draft assignments; no price or publication change.', 'BookingExperience\\tour_stay_draft_source_assignment',static fn()=>current_user_can('manage_woocommerce')&&current_user_can('commerce_manage_pricing'),['rate_id'=>$id],[],static fn($i)=>\BookingExperience\tour_stay_draft_source_assignment($i['rate_id'])],
   'package-stage-inspection'=>['Read stored Tour Rate stage references using the Booking Experience owner; no assignment, cost or availability approval.', 'BookingExperience\\tour_stay_stage_inspection',static fn()=>current_user_can('manage_woocommerce'),['rate_id'=>$id],[],static fn($i)=>\BookingExperience\tour_stay_stage_inspection($i['rate_id'])],
   'transport-package-snapshot'=>['Read original editable Tour Rate transport composition and revision evidence.', ['MAD4B_Transport_Package_Workflow_V1','snapshot'],['MAD4B_Transport_Package_Workflow_V1','permitted'],['tour_rate_id'=>$id],[],static fn($i)=>MAD4B_Transport_Package_Workflow_V1::snapshot($i['tour_rate_id'])],
  ];
 }
 private static function available(array $d):bool {
  return is_callable($d[1])&&is_callable($d[2])&&(!isset($d[6])||is_callable($d[6]));
 }
 private static function schema(array $d):array {
  return ['type'=>'object','properties'=>$d[3]+$d[4],'required'=>array_keys($d[3]),'additionalProperties'=>false]+(!$d[3]?['default'=>[]]:[]);
 }
 private static function execute(string $op,$input){
  $d=self::definitions()[$op]??null;
  if(!$d||!self::available($d))return new WP_Error('pricing_native_provider_unavailable');
  if(!($d[2])())return new WP_Error('pricing_native_access_denied');
  if(!is_array($input)||array_diff(array_keys($input),array_keys($d[3]+$d[4]))||array_diff(array_keys($d[3]),array_keys($input)))return new WP_Error('pricing_native_invalid_input');
  foreach($input as $k=>$v){
   $s=($d[3]+$d[4])[$k];
   if($s['type']==='integer'&&(!is_int($v)||$v<$s['minimum']||(isset($s['maximum'])&&$v>$s['maximum'])))return new WP_Error('pricing_native_invalid_input');
   if($s['type']==='string'&&(!is_string($v)||strlen($v)>64||(isset($s['pattern'])&&!preg_match('/'.$s['pattern'].'/D',$v))||(isset($s['enum'])&&!in_array($v,$s['enum'],true))))return new WP_Error('pricing_native_invalid_input');
  }
  return ($d[5])($input);
 }
 public static function category():void {
  if(function_exists('wp_register_ability_category'))wp_register_ability_category('mad4b-pricing',['label'=>'Pricing','description'=>'Original pricing source reads and non-authorizing readiness']);
 }
 public static function register():void {
  if(!function_exists('wp_register_ability'))return;
  foreach(self::definitions() as $op=>$d){
   $name='mad4b/pricing-'.$op;
   if(!self::available($d)||(function_exists('wp_has_ability')&&wp_has_ability($name)))continue;
   $a=wp_register_ability($name,[
    'label'=>'Pricing '.str_replace('-',' ',$op),'description'=>$d[0],'category'=>'mad4b-pricing',
    'permission_callback'=>static fn()=>self::available($d)&&($d[2])(),
    'execute_callback'=>static fn($i=[])=>self::execute($op,$i),
    'input_schema'=>self::schema($d),'output_schema'=>['type'=>'object','additionalProperties'=>true],
    'meta'=>['show_in_rest'=>true,'pricing_native_operation'=>$op,'mcp'=>['public'=>false,'type'=>'tool','surface'=>'read'],'annotations'=>['readonly'=>true,'destructive'=>false,'idempotent'=>true]]
   ]);
   if(is_object($a)&&!is_wp_error($a))self::$registered[$name]=$a;
  }
 }
 /** Write descriptor is distinct from the read registry; discovery is not remote admission. */
 private static function draft_apply_available():bool {
  return is_callable('BookingExperience\\tour_stay_draft_source_assignment')&&is_callable('BookingExperience\\tour_stay_save_draft_source_assignment');
 }
 private static function draft_apply_schema():array {
  return ['type'=>'object','properties'=>['rate_id'=>['type'=>'integer','minimum'=>1],'expected_plan_sha256'=>['type'=>'string','pattern'=>'^[a-f0-9]{64}$']],'required'=>['rate_id','expected_plan_sha256'],'additionalProperties'=>false];
 }
 public static function draft_apply_permission():bool {
  return self::draft_apply_available()&&current_user_can('manage_woocommerce')&&current_user_can('commerce_manage_pricing');
 }
 public static function draft_apply($input){
  if(!self::draft_apply_permission())return new WP_Error('pricing_native_access_denied');
  if(!is_array($input)||count($input)!==2||!is_int($input['rate_id']??null)||$input['rate_id']<1||!is_string($input['expected_plan_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['expected_plan_sha256']))return new WP_Error('pricing_native_invalid_input');
  return \BookingExperience\tour_stay_save_draft_source_assignment($input['rate_id'],$input['expected_plan_sha256']);
 }
 public static function register_draft_apply():void {
  if(!function_exists('wp_register_ability')||!self::draft_apply_available()||(function_exists('wp_has_ability')&&wp_has_ability(self::DRAFT_APPLY)))return;
  $a=wp_register_ability(self::DRAFT_APPLY,['label'=>'Pricing package draft assignment apply','description'=>'Save reviewed source-derived stage references on an existing stopped draft only. No commercial approval, price, publication or checkout change.','category'=>'mad4b-pricing','permission_callback'=>[self::class,'draft_apply_permission'],'execute_callback'=>[self::class,'draft_apply'],'input_schema'=>self::draft_apply_schema(),'output_schema'=>['type'=>'object','additionalProperties'=>true],'meta'=>['show_in_rest'=>false,'pricing_native_operation'=>'package-draft-assignment-apply','mcp'=>['public'=>false,'type'=>'tool','surface'=>'write'],'annotations'=>['readonly'=>false,'destructive'=>true,'idempotent'=>false]]]);
  if(is_object($a)&&!is_wp_error($a))self::$draftApply=$a;
 }
 private static function draft_apply_registration(){
  if(!self::draft_apply_available()||!function_exists('wp_get_ability'))return null;
  $a=wp_get_ability(self::DRAFT_APPLY);if(!is_object($a)||$a!==self::$draftApply||!is_callable([$a,'get_meta'])||!is_callable([$a,'get_input_schema'])||!is_callable([$a,'execute']))return null;
  $m=$a->get_meta();if(($m['pricing_native_operation']??null)!=='package-draft-assignment-apply'||($m['show_in_rest']??null)!==false||($m['mcp']['public']??null)!==false||($m['mcp']['surface']??null)!=='write'||($m['annotations']['readonly']??null)!==false||($m['annotations']['destructive']??null)!==true||($m['annotations']['idempotent']??null)!==false||$a->get_input_schema()!==self::draft_apply_schema())return null;
  return $a;
 }
 public static function cli_draft_apply(array $args,array $assoc){
  if($args||count($assoc)!==2||!is_string($assoc['rate-id']??null)||!preg_match('/^[1-9][0-9]*$/D',$assoc['rate-id'])||!is_string($assoc['expected-plan']??null)||!preg_match('/^[a-f0-9]{64}$/D',$assoc['expected-plan']))return new WP_Error('pricing_native_invalid_input');
  $id=filter_var($assoc['rate-id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)return new WP_Error('pricing_native_invalid_input');
  if(!self::draft_apply_permission())return new WP_Error('pricing_native_access_denied');
  $a=self::draft_apply_registration();if(!$a)return new WP_Error('pricing_native_provider_unavailable');
  return $a->execute(['rate_id'=>$id,'expected_plan_sha256'=>$assoc['expected-plan']]);
 }
 /** Local read-only CLI for reviewed native views; dispatch the registered native ability. */
 public static function cli_read(string $op,array $args=[],array $assoc=[]){
  if(!in_array($op,['policy-registry','rules-visibility','package-stage-inspection','package-draft-assignment-preview'],true)||$args)return new WP_Error('pricing_native_invalid_input');
  $input=[];
  if(in_array($op,['package-stage-inspection','package-draft-assignment-preview'],true)){
   if(array_keys($assoc)!==['rate-id']||!is_string($assoc['rate-id'])||!preg_match('/^[1-9][0-9]*$/D',$assoc['rate-id']))return new WP_Error('pricing_native_invalid_input');
   $id=filter_var($assoc['rate-id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)return new WP_Error('pricing_native_invalid_input');$input=['rate_id'=>$id];
  }elseif($assoc)return new WP_Error('pricing_native_invalid_input');
  if(!function_exists('wp_get_ability'))return new WP_Error('pricing_native_provider_unavailable');
  $name='mad4b/pricing-'.$op;
  $a=wp_get_ability($name);$d=self::definitions()[$op];
  if(!is_object($a)||!isset(self::project([])['pricing-'.$op])||!is_callable([$a,'execute']))return new WP_Error('pricing_native_provider_unavailable');
  if(!($d[2])())return new WP_Error('pricing_native_access_denied');
  return $a->execute($input);
 }
 public static function register_cli():void {
  if(!defined('WP_CLI')||!WP_CLI||!class_exists('WP_CLI'))return;
  foreach(['policy-registry','rules-visibility','package-stage-inspection','package-draft-assignment-preview'] as $op){
   WP_CLI::add_command('mad4b pricing '.$op,static function($args,$assoc)use($op){
    $result=self::cli_read($op,$args,$assoc);
    if(is_wp_error($result)){WP_CLI::error($result->get_error_code());return;}
    $json=wp_json_encode($result,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    if(!is_string($json)){WP_CLI::error('pricing_native_output_invalid');return;}
    WP_CLI::line($json);
   },in_array($op,['package-stage-inspection','package-draft-assignment-preview'],true)?['synopsis'=>[['type'=>'assoc','name'=>'rate-id','optional'=>false,'description'=>'Tour Rate ID']]]:[]);
  }
  WP_CLI::add_command('mad4b pricing package-draft-assignment-apply',static function($args,$assoc){
   $v=self::cli_draft_apply($args,$assoc);if(is_wp_error($v)){WP_CLI::error($v->get_error_code());return;}$json=wp_json_encode($v,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);if(!is_string($json)){WP_CLI::error('pricing_native_output_invalid');return;}WP_CLI::line($json);
  },['synopsis'=>[['type'=>'assoc','name'=>'rate-id','optional'=>false,'description'=>'Tour Rate ID'],['type'=>'assoc','name'=>'expected-plan','optional'=>false,'description'=>'Reviewed plan SHA256']]]);

 }
 public static function project(array $rows):array {
  if(!function_exists('wp_get_ability')||!function_exists('wp_has_ability')||(function_exists('doing_action')&&doing_action('wp_abilities_api_init')))return $rows;
  // Ask the original registry, never manufacture a certification.
  $provider=self::PLUGIN;$trust='informational';
  if(is_callable(['MAD4B_SCP_Addon_Registry','execution_binding'])){
   $b=MAD4B_SCP_Addon_Registry::execution_binding(self::PLUGIN);
   if(is_array($b)&&is_string($b['provider_id']??null)&&preg_match('/^[a-z0-9_-]{1,96}$/D',$b['provider_id'])){$provider=$b['provider_id'];$trust='certified_addon';}
  }
  foreach(self::definitions() as $op=>$d){
   $key='pricing-'.$op;$name='mad4b/'.$key;
   if(isset($rows[$key])||!self::available($d)||!wp_has_ability($name))continue;
   $a=wp_get_ability($name);
   if(!is_object($a)||$a!==(self::$registered[$name]??null)||!method_exists($a,'get_meta')||!method_exists($a,'get_input_schema'))continue;
   $m=$a->get_meta();
   if(($m['pricing_native_operation']??null)!==$op||($m['annotations']['readonly']??null)!==true||($m['annotations']['destructive']??null)!==false||($m['mcp']['surface']??null)!=='read'||$a->get_input_schema()!==self::schema($d))continue;
   $rows[$key]=['feature_id'=>'pricing-management','capability_tags'=>array_merge(['pricing','native','read'],explode('-',$op)),
    'provider'=>$provider,'status_ability'=>$name,'local_surface'=>'wp-admin:Pricing Registry',
    'remote_ability'=>$name,'authority_surface'=>'mad4b-read','executor'=>'wordpress_native','remote_mode'=>'native_read_only',
    'remote_caller_role'=>'operator','production_policy'=>'deny','human_decision_required'=>false,
    'registrar_id'=>self::PLUGIN,'source_plugin'=>self::PLUGIN,'trust_class'=>$trust];
  }
  $key='pricing-package-draft-assignment-apply';
  if(!isset($rows[$key])&&self::draft_apply_registration())$rows[$key]=['feature_id'=>'pricing-management','capability_tags'=>['pricing','native','write','draft','assignment'],'provider'=>self::PLUGIN,'status_ability'=>'mad4b/pricing-package-draft-assignment-preview','local_surface'=>'wp-admin:Tour Rate; WP-CLI:mad4b pricing package-draft-assignment-apply','remote_ability'=>self::DRAFT_APPLY,'authority_surface'=>'mad4b-write','executor'=>'wordpress_native','remote_mode'=>'exact_stopped_draft_reviewed_assignment','remote_caller_role'=>'owner','production_policy'=>'deny','human_decision_required'=>true,'registrar_id'=>self::PLUGIN,'source_plugin'=>self::PLUGIN,'trust_class'=>'informational'];
  return $rows;
 }
}
add_action('wp_abilities_api_categories_init',[MAD4B_Pricing_Native_Read_Abilities_V1::class,'category']);
add_action('wp_abilities_api_init',[MAD4B_Pricing_Native_Read_Abilities_V1::class,'register'],30);
add_action('wp_abilities_api_init',[MAD4B_Pricing_Native_Read_Abilities_V1::class,'register_draft_apply'],31);
add_filter('mad4b_scp_remote_operation_catalog',[MAD4B_Pricing_Native_Read_Abilities_V1::class,'project'],30);

MAD4B_Pricing_Native_Read_Abilities_V1::register_cli();
