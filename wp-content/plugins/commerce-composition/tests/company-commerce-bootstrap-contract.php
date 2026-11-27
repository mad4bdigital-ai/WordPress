<?php
class WP_Error {function __construct(public string $code,public string $message=''){}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function current_user_can($cap){return !in_array($cap,$GLOBALS['denied']??[],true);}
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
function maybe_serialize($v){return serialize($v);}
function wp_cache_delete($k,$group){$GLOBALS['cacheDeletes'][]=[$k,$group];}
class FixtureBootstrapDb {
 public string $options='wp_options';public string $last_error='';
 function prepare($sql,...$args){return [$sql,$args];}
 function query($q){
  [$sql,$args]=$q;
  if(!str_starts_with($sql,'INSERT IGNORE INTO wp_options'))throw new RuntimeException('unexpected query');
  [$key,$value,$autoload]=$args;
  if($autoload!=='no')throw new RuntimeException('unexpected autoload');
  if($GLOBALS['conflict']??false){
   $GLOBALS['options'][$key]=['race_winner'=>true];return 0;
  }
  if(isset($GLOBALS['options'][$key]))return 0;
  $GLOBALS['options'][$key]=unserialize($value);$GLOBALS['writes']++;return 1;
 }
}
$wpdb=new FixtureBootstrapDb;
function wp_has_ability($name){return isset($GLOBALS['abilities'][$name]);}
function wp_register_ability($name,$definition){$GLOBALS['abilities'][$name]=$definition;return (object)$definition;}

function get_current_user_id(){return 7;}
function apply_filters($tag,$v){return $v;}
function post_type_exists($t){return in_array($t,['tour-rates','tours-and-activities','property-rates','properties','shop_order'],true);}
function get_post_type_object($t){return (object)['show_ui'=>true];}
class MAD4B_SCP_Site_Profile {
 static function profile(){return $GLOBALS['profile'];}
 static function status(){return $GLOBALS['profileStatus'];}
 static function user_is_enrolled($id){return $id===7&&!($GLOBALS['unenrolled']??false);}
}
class MAD4B_SCP_Policy {
 static function can_mutate(){return !($GLOBALS['gateDenied']??false);}
 static function can_approve_mutations(){return !($GLOBALS['approvalDenied']??false);}
}
class MAD4B_SCP_Identity_Context {static function current(){return $GLOBALS['identity']??['authenticated'=>false,'origin'=>'wordpress'];}}
class MAD4B_SCP_Delegation_Mode {static function verified_wordpress_user($ctx){return (object)['ID'=>7];}}
require dirname(__DIR__).'/includes/RateProvenance.php';
require dirname(__DIR__).'/includes/CompanyManagementRest.php';
require dirname(__DIR__).'/includes/CompanyCommercePolicy.php';
use Commerce\Composition\CompanyManagementRest as M;
use Commerce\Composition\CompanyCommercePolicy as P;
function ck($v,$label){if(!$v){fwrite(STDERR,"FAIL ".$label.PHP_EOL);exit(1);}echo "PASS ".$label.PHP_EOL;}
$profile=['contract'=>'mad4b.site-profile.v2','site_uuid'=>'fixture-site-001','revision'=>4,'environment'=>'production'];
$profileStatus=['profile_digest'=>str_repeat('a',64),'authority_ready'=>true,'write_enabled'=>true,'origin_match'=>true,'environment_match'=>true,'deployment_binding_match'=>true,'profile_authority_quarantined'=>false];
$options=['commerce_composition_rate_relations'=>['schema'=>1,'definitions'=>[['rate_post_type'=>'tour-rates','parent_post_type'=>'tours-and-activities','parent_meta'=>'related_tour_id']]]];$writes=0;$denied=[];
$defKey='commerce_management_company_definitions_v1';$key=P::OPTION;
M::registerAbilities();$ability=$abilities['mad4b/commerce-onboarding-preview'];
ck($ability['meta']['annotations']===['readonly'=>true,'destructive'=>false,'idempotent'=>true]&&$ability['meta']['mcp']['public']===false,'native onboarding read ability registered with governed metadata');
ck(($ability['permission_callback'])()&&is_array(($ability['execute_callback'])([]))&&$writes===0,'native registered callback previews without writes');
ck(is_wp_error(($ability['execute_callback'])(['apply'=>true])),'native read callback rejects mutation input');
$denied=['manage_options'];ck(!($ability['permission_callback'])()&&is_wp_error(($ability['execute_callback'])([])),'direct invocation still checks original administrator authority');$denied=[];
M::registerAbilities();ck(count($abilities)===2,'ability registration idempotent');
$preview=M::onboardingPreview();
$init=$abilities['mad4b/commerce-onboarding-initialize'];
$cmd=['expected_candidate_sha256'=>$preview['candidate_sha256']];
ck(!isset($init['meta']['mcp'])&&!$init['meta']['show_in_rest']&&$init['meta']['annotations']['readonly']===false,'typed initializer registered local only, not remote write');
ck(is_wp_error(($init['execute_callback'])($cmd+['option_name'=>'arbitrary']))&&$writes===0,'initializer cannot accept arbitrary option names or values');
$gateDenied=true;ck(!($init['permission_callback'])()&&is_wp_error(M::initializeOnboardingDefinition($cmd))&&$writes===0,'native mutation gate preserved');$gateDenied=false;
$approvalDenied=true;ck(is_wp_error(M::initializeOnboardingDefinition($cmd))&&$writes===0,'native approval authority required');$approvalDenied=false;
$unenrolled=true;ck(is_wp_error(M::initializeOnboardingDefinition($cmd))&&$writes===0,'unenrolled local actor denied');$unenrolled=false;
$identity=['authenticated'=>true,'origin'=>'mcp','subject_type'=>'oauth'];ck(is_wp_error(M::initializeOnboardingDefinition($cmd))&&$writes===0,'remote authenticated transport cannot use local initializer');unset($identity);
$profileStatus['write_enabled']=false;ck(is_wp_error(M::initializeOnboardingDefinition($cmd))&&$writes===0,'site write state retained');$profileStatus['write_enabled']=true;
$options['commerce_composition_rate_relations']['definitions'][0]['parent_meta']='different_parent';ck(is_wp_error(M::initializeOnboardingDefinition($cmd))&&$writes===0,'review digest includes native parent relation, not just type names');$options['commerce_composition_rate_relations']['definitions'][0]['parent_meta']='related_tour_id';
$conflict=true;ck(is_wp_error(M::initializeOnboardingDefinition($cmd))&&$options[$defKey]===['race_winner'=>true]&&$writes===0,'concurrent definition preserved by insert only');$conflict=false;unset($options[$defKey]);
$v=($init['execute_callback'])($cmd);ck(is_array($v)&&$v['state']==='initialized'&&$options[$defKey]===$preview['definition_candidate']&&$writes===1&&!isset($options[$key])&&!$v['financial_execution_authorized'],'typed initializer stores only exact reviewed definition, no policy activation');
ck(is_array(P::context())&&P::context()['company_revision']===1,'native company policy now resolves site binding');
$v=M::initializeOnboardingDefinition($cmd);ck(is_array($v)&&$v['state']==='unchanged'&&$writes===1,'identical definition replay is read-only');
$options[$defKey]['domains']['payments']=true;ck(is_wp_error(M::initializeOnboardingDefinition($cmd))&&$options[$defKey]['domains']['payments']&&$writes===1,'existing definition not overwritten');
unset($options[$defKey]);$writes=0;
$preview=M::onboardingPreview();
ck(is_array($preview)&&$preview['definition_candidate']['site_uuid']===$profile['site_uuid']&&$preview['definition_candidate']['site_profile_revision']===4,'initial definition uses current site profile');
ck($preview['definition_candidate']['source_types']===['services'=>['tours-and-activities'],'rates'=>['tour-rates']]&&$preview['native_rate_relations']['tour-rates']['parent_meta']==='related_tour_id','native registry supplies source relations');
ck($preview['definition_candidate']['domains']['services']&&$preview['definition_candidate']['domains']['rates']&&!$preview['definition_candidate']['domains']['payments']&&!$preview['definition_candidate']['domains']['orders']&&!$preview['financial_execution_authorized']&&$writes===0,'initial definition does not authorize financial operations or save');
ck($preview===M::onboardingPreview(),'stable preview');
$denied=['manage_woocommerce'];ck(is_wp_error(M::onboardingPreview()),'non-admin preview rejected');$denied=[];
$original=$options['commerce_composition_rate_relations'];
$options['commerce_composition_rate_relations']['definitions'][]=$original['definitions'][0];ck(is_wp_error(M::onboardingPreview()),'duplicate rate mapping rejected');
$options['commerce_composition_rate_relations']['definitions']=[['rate_post_type'=>'shop_order','parent_post_type'=>'tours-and-activities','parent_meta'=>'related_tour_id']];ck(is_wp_error(M::onboardingPreview()),'financial post type cannot become rate source');
$options['commerce_composition_rate_relations']=$original;
$options[$defKey]=[];ck(is_wp_error(M::onboardingPreview()),'existing empty definition requires review rather than overwrite');unset($options[$defKey]);
$settings=['pricing_source'=>'rate_engine','supplier_cost_source'=>'manual_review','margin_mode'=>'manual_review','tax_mode'=>'woocommerce','availability_mode'=>'manual_confirmation','manager_approval'=>'required','traveler_acceptance'=>'required','order_timing'=>'manual','supplier_booking_timing'=>'manual','deposit_mode'=>'manual_review','currency_source'=>'rate','rate_sale_mode'=>'disabled'];
$req=['site_uuid'=>$profile['site_uuid'],'profile_revision'=>4,'company_revision'=>1,'expected_revision'=>0,'status'=>'draft','rules'=>[['id'=>'company_defaults','scope'=>'company','selectors'=>[],'settings'=>$settings]]];$intent='fixture-bootstrap-0001';
ck(is_wp_error(P::replace($req,$intent))&&$writes===0,'missing company definition still blocks policy initialization');
$options[$defKey]=$preview['definition_candidate'];
ck(is_wp_error(M::onboardingPreview()),'bound definition not silently replaced');
$profileStatus['write_enabled']=false;ck(is_wp_error(P::replace($req,$intent))&&$writes===0,'existing site write authority still required');$profileStatus['write_enabled']=true;
$denied=['manage_options'];ck(is_wp_error(P::replace($req,$intent))&&$writes===0,'initial policy requires existing admin capability');$denied=[];
ck(is_wp_error(P::replace(array_replace($req,['status'=>'active']),$intent))&&$writes===0,'initial policy cannot activate immediately');
ck(is_wp_error(P::replace(array_replace($req,['expected_revision'=>1]),$intent))&&$writes===0,'initial revision must be zero');
ck(is_wp_error(P::replace(array_replace($req,['site_uuid'=>'other-site']),$intent))&&$writes===0,'foreign tenant rejected');
$bad=$req;unset($bad['rules'][0]['settings']['tax_mode']);ck(is_wp_error(P::replace($bad,$intent))&&$writes===0,'native policy validator still required');
$options[$key]=[];ck(is_wp_error(P::replace($req,$intent))&&$writes===0,'existing empty policy not overwritten');unset($options[$key]);
$conflict=true;ck(is_wp_error(P::replace($req,$intent))&&$writes===0&&$options[$key]===['race_winner'=>true],'concurrent creator preserved by insert-only CAS');$conflict=false;unset($options[$key]);
$v=P::replace($req,$intent);ck(is_array($v)&&$v['state']==='initialized_draft'&&$v['no_financial_execution']&&$writes===1,'original command initializes first draft only');
ck(in_array(['notoptions','options'],$cacheDeletes,true)&&in_array([$key,'options'],$cacheDeletes,true),'native insert clears negative option cache before readback');
$doc=P::registry();ck(is_array($doc)&&$doc['revision']===1&&$doc['status']==='draft'&&$doc['rules']===$req['rules'],'native policy readback validates exact draft');
$v=P::replace($req,$intent);ck(is_array($v)&&$v['state']==='idempotent_replay'&&$writes===1,'first creation replay idempotent');
$bad=$req;$bad['rules'][0]['settings']['tax_mode']='manual_review';ck(P::replace($bad,$intent)->get_error_code()==='policy_idempotency_conflict'&&$writes===1,'changed input cannot reuse intent');
$profile['revision']=5;ck(is_wp_error(P::replace($req,$intent))&&$writes===1,'profile revision drift still blocks policy change');
