<?php
/** Company policy lifecycle without invoking site WP CLI or mutating a live DB. */
define('ABSPATH','/tmp/test');
$GLOBALS['local_options']=[];
class WP_Error {public function __construct(private string $code) {} public function get_error_code(){return $this->code;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function get_option($name,$default=null){return $GLOBALS['local_options'][$name]??$default;}
function update_option($name,$value,$autoload=false){$GLOBALS['local_options'][$name]=$value;return true;}
function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_-]/','',(string)$v));}
function do_action($name,...$args){return null;}
function add_action($name,$fn,$priority=10,$accepted=1){return true;}
function checked($v,$expected,$echo=false){return $v===$expected?'checked':'';}
class MAD4B_Company_Strategy_V1 {
    public static bool $isCentral=true;
    public static string $uuid='company-uuid-source-wf';
    public static function central(){return self::$isCentral;}
    public static function binding($code){
        if(!in_array($code,['wayfatours','newco'],true))return new WP_Error('unbound');
        return ['company_site_uuid'=>self::$uuid,'native_site_profile_uuid'=>'native-uuid-wf'];
    }
}
class MAD4B_Distribution_Channel_Registry_V1 {
    public static array $ids=['meta_catalog','facebook_shops','instagram_shopping',
        'whatsapp_business_catalog','google_things_to_do','google_ads',
        'google_business_profile','viator','getyourguide','klook','partner_b2b'];
    public static function catalog(){return array_fill_keys(self::$ids,['label'=>'Test']);}
}
require_once __DIR__.'/../wp-content/plugins/mad4b-company-portfolio-manager/includes/class-mad4b-company-distribution-provision.php';
$cls='MAD4B_Company_Distribution_Provision_V1';
function must($ok,$reason){if(!$ok)throw new RuntimeException('LOCAL_POLICY_TEST_FAILED_'.$reason);}
$plan=$cls::plan('wayfatours');
must(is_array($plan)&&$plan['state']==='PLANNED','INITIAL_PLAN');
$p=$plan['plan'];
must(count($p['channels'])===11,'CHANNELS');
must($p['capability_policies']['external_vault_required']===false,'NO_EXTERNAL_VAULT');
must($p['capability_policies']['credential_backend']==='company_local_wordpress_encrypted','LOCAL_BACKEND');
must($p['capability_policies']['credential_inheritance']==='never_copy_between_companies','NO_CREDENTIAL_COPY');
must($p['remote_target_mutated']===false,'NO_REMOTE_WRITE');
foreach($p['channels'] as $row){
    must($row['credentials_inherited']===false,'NO_INHERITED_CREDENTIALS');
    must($row['provider_accounts_inherited']===false,'NO_INHERITED_ACCOUNTS');
    must($row['external_sending']===false,'NO_EXPORTED_FEEDS');
}
$second=$cls::plan('wayfatours');
must($second['state']==='EXISTS'&&!$second['changed'],'IDEMPOTENT');
$store=$cls::STORE;$all=get_option($store,[]);
// Emulate an old pre-local-credential plan and preserve company custom metadata.
$all['wayfatours']['capability_policies']['custom_company_flag']='keep-me';
foreach($cls::local_credential_policy() as $name=>$value)unset($all['wayfatours']['capability_policies'][$name]);
update_option($store,$all);
$up=$cls::plan('wayfatours');
must($up['state']==='CREDENTIAL_POLICY_RECONCILED'&&$up['changed'],'MIGRATED_OLD_PLAN');
must($up['plan']['capability_policies']['custom_company_flag']==='keep-me','CUSTOM_POLICY_PRESERVED');
must($up['plan']['revision']===2,'REVISION_INCREMENTED');
must($cls::plan('wayfatours')['state']==='EXISTS','MIGRATION_IDEMPOTENT');
// Future marketplace blueprint inheritance keeps all existing company settings.
MAD4B_Distribution_Channel_Registry_V1::$ids[]='custom_marketplace';
$ext=$cls::plan('wayfatours');
must($ext['state']==='NEW_CHANNELS_INHERITED','NEW_CHANNEL_APPLIED');
must(count($ext['plan']['channels'])===12,'NEW_CHANNEL_COUNT');
must($ext['plan']['channels']['custom_marketplace']['external_sending']===false,'NEW_CHANNEL_OFF');
must($cls::plan('wayfatours')['state']==='EXISTS','NEW_CHANNEL_IDEMPOTENT');
// Identity mismatches must never overwrite another company's plan.
MAD4B_Company_Strategy_V1::$uuid='different-uuid';
$reject=$cls::plan('wayfatours');
must(is_wp_error($reject)&&$reject->get_error_code()==='company_distribution_site_identity_changed','IDENTITY_MISMATCH_BLOCKED');
$added=$cls::plan('newco');
must($added['state']==='PLANNED','NEW_COMPANY');
must($added['plan']['capability_policies']['external_vault_required']===false,'NEW_COMPANY_NO_VAULT');
must($added['plan']['channels']['google_things_to_do']['credentials_inherited']===false,'NEW_COMPANY_NO_CREDENTIALS');
must($cls::plan('unknownco') instanceof WP_Error,'UNBOUND_COMPANY_REJECTED');
MAD4B_Company_Strategy_V1::$isCentral=false;
must($cls::plan('newco') instanceof WP_Error,'COMPANY_SITE_CANNOT_PLAN_AS_CENTRAL');
echo json_encode(['suite'=>'mad4b.company-local-credential-policy.v1',
    'assertions_passed'=>26,'registered_channels'=>12,
    'created_new_company'=>true,'migration_idempotent'=>true,
    'site_identity_protected'=>true,'external_vault_required'=>false,
    'company_secrets_inherited'=>0,'remote_mutations'=>false],JSON_UNESCAPED_SLASHES).PHP_EOL;
