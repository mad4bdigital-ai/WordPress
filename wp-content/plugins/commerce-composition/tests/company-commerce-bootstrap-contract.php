<?php
class WP_Error {function __construct(public string $code,public string $message=''){}function get_error_code(){return $this->code;}}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function current_user_can($cap){return !in_array($cap,$GLOBALS['denied']??[],true);}
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
function add_option($k,$v,$deprecated='',$autoload=false){if(isset($GLOBALS['options'][$k])||($GLOBALS['conflict']??false))return false;$GLOBALS['options'][$k]=$v;$GLOBALS['writes']++;return true;}
function get_current_user_id(){return 7;}
function apply_filters($tag,$v){return $v;}
function post_type_exists($t){return in_array($t,['tour-rates','tours-and-activities','property-rates','properties','shop_order'],true);}
function get_post_type_object($t){return (object)['show_ui'=>true];}
class MAD4B_SCP_Site_Profile {
 static function profile(){return $GLOBALS['profile'];}
 static function status(){return $GLOBALS['profileStatus'];}
}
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
$conflict=true;ck(is_wp_error(P::replace($req,$intent))&&$writes===0,'concurrent creation refused');$conflict=false;
$v=P::replace($req,$intent);ck(is_array($v)&&$v['state']==='initialized_draft'&&$v['no_financial_execution']&&$writes===1,'original command initializes first draft only');
$doc=P::registry();ck(is_array($doc)&&$doc['revision']===1&&$doc['status']==='draft'&&$doc['rules']===$req['rules'],'native policy readback validates exact draft');
$v=P::replace($req,$intent);ck(is_array($v)&&$v['state']==='idempotent_replay'&&$writes===1,'first creation replay idempotent');
$bad=$req;$bad['rules'][0]['settings']['tax_mode']='manual_review';ck(P::replace($bad,$intent)->get_error_code()==='policy_idempotency_conflict'&&$writes===1,'changed input cannot reuse intent');
$profile['revision']=5;ck(is_wp_error(P::replace($req,$intent))&&$writes===1,'profile revision drift still blocks policy change');
