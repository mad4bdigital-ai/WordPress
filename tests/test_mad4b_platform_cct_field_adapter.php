<?php
namespace Jet_Engine\Modules\Custom_Content_Types {
    final class DB { public static array $rows=[]; public function query($args,$limit=1,$offset=0,$order=[]){return array_slice(self::$rows,0,$limit);} }
    final class Factory {
        public array $args; public int $type_id; public DB $db; private array $fields;
        public function __construct(array $args,int $id,array $fields){$this->args=$args;$this->type_id=$id;$this->db=new DB();$this->fields=$fields;}
        public function get_arg($key){return $this->args[$key]??null;}
        public function get_fields_list($scope,$format){if($scope!=='all'||$format!=='blocks')return null;return $this->fields;}
    }
    final class Manager {
        private array $types=[];
        public function __construct(array $types){$this->types=$types;}
        public function get_content_types($slug=null){return $slug===null?$this->types:($this->types[$slug]??null);}
    }
    final class Module {
        public $manager; private static $instance;
        private function __construct(){$this->manager=new Manager([
            'supplier-costs'=>new Factory(['slug'=>'supplier-costs','name'=>'Supplier Costs'],901,[
                ['name'=>'supplier_amount','type'=>'number'],
                ['name'=>'supplier_currency','type'=>'select'],
                ['name'=>'supplier_document','type'=>'text'],
                ['name'=>'supplier_document_sha256','type'=>'text'],
                ['name'=>'supplier_document_signature','type'=>'text'],
                ['name'=>'supplier_document_key_id','type'=>'text'],
                ['name'=>'supplier_identity','type'=>'text'],
                ['name'=>'evidence_valid_from','type'=>'date'],
                ['name'=>'evidence_valid_to','type'=>'date'],
                ['name'=>'service_date','type'=>'date'],
                ['name'=>'cost_schedule','type'=>'repeater','fields'=>[
                    ['name'=>'day','type'=>'number'],['name'=>'amount','type'=>'number']
                ]],
            ]),
        ]);}
        public static function instance(){if(!self::$instance)self::$instance=new self();return self::$instance;}
    }
}
namespace {
    define('ABSPATH',__DIR__.'/');
    class WP_Error {private string $code;public function __construct($code){$this->code=$code;}public function get_error_code(){return $this->code;}}
    function is_wp_error($value){return $value instanceof WP_Error;}
    function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
    function absint($value){return abs((int)$value);}
    function get_post_types($args=[],$output='objects'){return [];}
    function get_taxonomies($args=[],$output='objects'){return [];}
    function get_registered_meta_keys($type,$slug){return [];}
    function apply_filters($hook,$value,...$args){if($hook==='mad4b/cost-source-evidence/verify-assigned-supplier')return MAD4B_Cost_Source_Qualification_V1::verifyAssignedSupplier($value,...$args);if($hook==='mad4b/cost-source-evidence/resolve-document-signing-key')return MAD4B_Supplier_Document_Trust_Registry_V1::resolve($value,...$args);if($hook==='mad4b/cost-source-evidence/verify-private-storage')return MAD4B_Private_Supplier_Evidence_Vault_V1::verifyPrivateStorage($value,...$args);return $hook==='mad4b/field_mapping_discovery/contexts'?MAD4B_JetEngine_CCT_Field_Discovery_Adapter_V1::contexts($value,...$args):($hook==='mad4b/field_mapping_discovery/schema_adapters'?MAD4B_JetEngine_CCT_Field_Discovery_Adapter_V1::schemas($value,...$args):$value);}
    function current_user_can($cap,$id=null){return in_array($cap,['commerce_manage_pricing','edit_post','manage_options'],true);}
    function get_post_type_object($slug){return $slug==='tours-and-activities'?(object)['show_ui'=>true,'labels'=>(object)['singular_name'=>'Tour']]:null;}
    function get_taxonomy($slug){return null;}
    function get_post_type($id){return (int)$id===100?'tours-and-activities':((int)$id===201?'supplier-services':null);}
    function get_post_meta($id,$key,$single=false){if((int)$id===201){if($key==='supplier_mode')return 'external';if($key==='supplier_id')return $GLOBALS['fixture_source_assigned_supplier']??'';return '';}if((int)$id!==100)return '';if($key==='supplier_mode')return 'external';if($key==='supplier_id')return $GLOBALS['fixture_assigned_supplier']??'';return '';}
    function sanitize_key($value){return strtolower(preg_replace('/[^a-z0-9_-]/','',(string)$value));}
    function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
    function wp_get_object_terms($id,$taxonomy,$args=[]){return [];}
    function get_post_status($id){return (int)$id===201?'inherit':null;}
    function home_url($path='/'){return 'https://fixture.example'.$path;}
    function wp_salt($scheme='auth'){return str_repeat('fixture-salt-',4);}
    function get_current_user_id(){return 7;}
    function get_current_blog_id(){return 1;}
    $wpdb=new class {public function prepare($q,$v){return [$q,$v];}public function get_var($q){return 1;}};
    function register_rest_route(...$args){return true;}
    function get_option($key,$default=[]){if($key==='mad4b_cost_source_registry_v1')return $GLOBALS['cost_mappings']??[];if($key==='mad4b_supplier_document_signing_trust_v1')return $GLOBALS['supplier_trust_registry']??[];return $default;}
    function update_option($key,$value,$autoload=null){$GLOBALS['supplier_trust_registry']=$value;return true;}
    function set_transient($key,$value,$expiration){$GLOBALS['test_transients'][$key]=$value;return true;}
    function get_transient($key){return $GLOBALS['test_transients'][$key]??false;}
    function delete_transient($key){unset($GLOBALS['test_transients'][$key]);return true;}
    function wp_strip_all_tags($value){return strip_tags((string)$value);}
    function sanitize_text_field($value){return trim(strip_tags((string)$value));}
    function term_exists($id,$taxonomy){return false;}
    class FixtureRelation {public function get_args(){return ['parent_object'=>'posts::tours-and-activities','child_object'=>'cct::supplier-costs'];}public function get_children($id,$format='ids'){return (int)$id===100?[14]:[];}public function get_parents($id,$format='ids'){return [];} }
    class FixtureRelationManager {public function get_active_relations(){return [44=>new FixtureRelation()];}}
    class FixtureJetEngine {public $relations;public function __construct(){$this->relations=new FixtureRelationManager();}}
    function jet_engine(){return new FixtureJetEngine();}
    require dirname(__DIR__).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-package-company-self-supplier-v1.php';
    function add_action($hook,$callback,$priority=10,$args=1){return true;}
    function add_filter($hook,$callback,$priority=10,$args=1){return true;}
    require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-field-mapping-discovery-v1.php';
    require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-jetengine-cct-field-discovery-adapter-v1.php';
    MAD4B_JetEngine_CCT_Field_Discovery_Adapter_V1::boot();
    $contexts=MAD4B_Field_Mapping_Discovery_V1::contexts();
    if(!isset($contexts['cct:supplier-costs'])||($contexts['cct:supplier-costs']['provider']??'')!=='jetengine_cct')throw new RuntimeException('CCT_CONTEXT_NOT_DISCOVERED');
    $schema=MAD4B_Field_Mapping_Discovery_V1::discover('cct','supplier-costs');
    if(!is_array($schema)||!$schema['enumeration_complete']||$schema['context_provider']!=='jetengine_cct')throw new RuntimeException('CCT_SCHEMA_NOT_COMPLETE');
    $amount=MAD4B_Field_Mapping_Discovery_V1::field($schema,'supplier_amount');
    if(!$amount||$amount['kind']!=='number'||$amount['storage']!=='jetengine_cct_row'||empty($amount['selectable'])||empty($amount['independent_storage']))throw new RuntimeException('CCT_TOP_LEVEL_FIELD_SHAPE_INVALID');
    $child=MAD4B_Field_Mapping_Discovery_V1::field($schema,'cost_schedule.day');
    if(!$child||$child['kind']!=='number'||$child['storage']!=='jetengine_cct_nested'||$child['selectable']||$child['independent_storage'])throw new RuntimeException('CCT_NESTED_FIELD_SCOPE_INVALID');
    if($schema['read_only']!==true||$schema['values_read']!==false||$schema['mutations_performed']!==false)throw new RuntimeException('CCT_DISCOVERY_NOT_READ_ONLY');
    require dirname(__DIR__).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-cost-component-rules-v1.php';
    require dirname(__DIR__).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-cost-source-registry-v1.php';
    require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-cost-source-qualification-v1.php';
    $privateRoot=sys_get_temp_dir().'/mad4b-test-private-evidence-'.bin2hex(random_bytes(5));
    mkdir($privateRoot,0700);
    define('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_ROOT',$privateRoot);
    define('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_KEY',str_repeat('fixture-private-evidence-key-',4));
    require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-private-supplier-evidence-vault-v1.php';
    require dirname(__DIR__).'/wp-content/plugins/mad4b-platform/includes/class-mad4b-supplier-document-trust-registry-v1.php';
    $fieldMap=['amount'=>'supplier_amount','currency'=>'supplier_currency','document_ref'=>'supplier_document','document_sha256'=>'supplier_document_sha256','document_signature'=>'supplier_document_signature','document_key_id'=>'supplier_document_key_id','supplier_ref'=>'supplier_identity','valid_from'=>'evidence_valid_from','valid_to'=>'evidence_valid_to','service_date'=>'service_date'];
    $mapping=MAD4B_Cost_Source_Registry_V1::validate([
      'kind'=>'cct','slug'=>'supplier-costs','amount_field'=>'supplier_amount','relation_field'=>'',
      'currency'=>'USD','basis'=>'per_guide_day','currency_field'=>'supplier_currency','basis_field'=>'',
      'relation_id'=>'44','relation_direction'=>'children','schema_fingerprint'=>$schema['schema_fingerprint'],
      'field_map'=>$fieldMap,'component_key'=>'guide-source','component_role'=>'required'
    ]);
    if(is_wp_error($mapping))throw new RuntimeException('CCT_COST_MAPPING_REJECTED: '.$mapping->get_error_code());
    $mapping['mapping_key']=MAD4B_Cost_Source_Registry_V1::mappingKey($mapping);
    $supplierBytes="%PDF-1.4\nMAD4B supplier cost evidence fixture\n%%EOF\n";
    $vaultRecord=MAD4B_Private_Supplier_Evidence_Vault_V1::storeBytes($supplierBytes,'application/pdf','supplier-verified-id','2026-01-01','2027-12-31',100);
    if(is_wp_error($vaultRecord))throw new RuntimeException('PRIVATE_SUPPLIER_EVIDENCE_STORE_FAILED: '.$vaultRecord->get_error_code());
    $vaultStatus=MAD4B_Private_Supplier_Evidence_Vault_V1::status();
    if(($vaultStatus['ready']??false)!==true||($vaultStatus['public_media_fallback']??true)!==false)throw new RuntimeException('PRIVATE_SUPPLIER_EVIDENCE_VAULT_NOT_READY');
    $documentRef=$vaultRecord['evidence_ref'];$documentHash=$vaultRecord['sha256'];
    $valueCandidate=['entity_id'=>14,'owner_id'=>100,'owner_type'=>'tours-and-activities','row_key'=>null,'amount'=>'125.50','currency'=>'USD','basis'=>'per_guide_day','cost_role'=>'supplier_actual'];
    $valueProof=MAD4B_Cost_Source_Qualification_V1::evaluate($mapping,$valueCandidate);
    $supplierSigningKey=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
    if(!$supplierSigningKey||!openssl_pkey_export($supplierSigningKey,$supplierSigningPrivate))throw new RuntimeException('SUPPLIER_SIGNING_KEY_FIXTURE_FAILED');
    $supplierSigningDetails=openssl_pkey_get_details($supplierSigningKey);$supplierSigningPublic=$supplierSigningDetails['key']??'';
    $enrollment=MAD4B_Supplier_Document_Trust_Registry_V1::issueChallenge([
      'supplier_ref'=>'supplier-verified-id','key_id'=>'supplier-key-01','issuer_ref'=>'fixture-issuer',
      'credential_ref'=>'fixture-supplier-credential-01','algorithm'=>'rsa-sha256','public_key_pem'=>$supplierSigningPublic,
      'valid_from'=>'2026-01-01','valid_to'=>'2027-12-31'],7);
    if(is_wp_error($enrollment))throw new RuntimeException('SUPPLIER_KEY_ENROLLMENT_CHALLENGE_FAILED: '.$enrollment->get_error_code());
    $wrongEnrollment=MAD4B_Supplier_Document_Trust_Registry_V1::completeEnrollment($enrollment['nonce'],base64_encode(random_bytes(256)),MAD4B_Supplier_Document_Trust_Registry_V1::CONFIRMATION,7);
    if(!is_wp_error($wrongEnrollment)||$wrongEnrollment->get_error_code()!=='supplier_key_proof_of_possession_failed')throw new RuntimeException('SUPPLIER_KEY_PROOF_OF_POSSESSION_NOT_ENFORCED');
    // The failed PoP does not consume the challenge; issuer review is still separately mandatory.
    openssl_sign($enrollment['message'],$enrollmentSignature,$supplierSigningPrivate,OPENSSL_ALGO_SHA256);
    $missingHumanReview=MAD4B_Supplier_Document_Trust_Registry_V1::completeEnrollment($enrollment['nonce'],base64_encode($enrollmentSignature),'',7);
    if(!is_wp_error($missingHumanReview)||$missingHumanReview->get_error_code()!=='supplier_key_enrollment_confirmation_required')throw new RuntimeException('OUT_OF_BAND_ISSUER_REVIEW_CONFIRMATION_NOT_REQUIRED');
    $enrolled=MAD4B_Supplier_Document_Trust_Registry_V1::completeEnrollment($enrollment['nonce'],base64_encode($enrollmentSignature),MAD4B_Supplier_Document_Trust_Registry_V1::CONFIRMATION,7);
    if(is_wp_error($enrolled)||($enrolled['proof_of_possession_verified']??false)!==true||($enrolled['status']??'')!=='active')throw new RuntimeException('SUPPLIER_KEY_ENROLLMENT_FAILED: '.(is_wp_error($enrolled)?$enrolled->get_error_code():'invalid_result'));
    $replayEnrollment=MAD4B_Supplier_Document_Trust_Registry_V1::completeEnrollment($enrollment['nonce'],base64_encode($enrollmentSignature),MAD4B_Supplier_Document_Trust_Registry_V1::CONFIRMATION,7);
    if(!is_wp_error($replayEnrollment)||$replayEnrollment->get_error_code()!=='supplier_key_enrollment_challenge_expired')throw new RuntimeException('SUPPLIER_KEY_ENROLLMENT_CHALLENGE_REPLAYED');
    if((MAD4B_Supplier_Document_Trust_Registry_V1::status()['active_keys']??0)!==1)throw new RuntimeException('SUPPLIER_KEY_REGISTRY_STATUS_INVALID');
    $publicRegistry=wp_json_encode(get_option(MAD4B_Supplier_Document_Trust_Registry_V1::OPTION,[]));
    if(!is_string($publicRegistry)||strpos($publicRegistry,'PRIVATE KEY')!==false)throw new RuntimeException('SUPPLIER_PRIVATE_KEY_WAS_STORED_IN_WORDPRESS');
    $signingEvidence=['evidence_ref'=>$documentRef,'document_sha256'=>$documentHash,'supplier_ref'=>'supplier-verified-id','document_key_id'=>'supplier-key-01','valid_from'=>'2026-01-01','valid_to'=>'2027-12-31','amount'=>'125.50','currency'=>'USD','basis'=>'per_guide_day','service_date'=>'2027-06-15'];
    $signingMessage=MAD4B_Cost_Source_Qualification_V1::supplierDocumentSignatureMessage($valueProof['source_identity'],$signingEvidence);
    if(!is_string($signingMessage)||!openssl_sign($signingMessage,$supplierSignature,$supplierSigningPrivate,OPENSSL_ALGO_SHA256))throw new RuntimeException('SUPPLIER_DOCUMENT_DETACHED_SIGNATURE_FIXTURE_FAILED');
    $documentSignature=base64_encode($supplierSignature);
    $evidenceCandidate=['entity_id'=>14,'owner_id'=>100,'owner_type'=>'tours-and-activities','row_key'=>null,'amount'=>'125.50','currency'=>'USD','basis'=>'per_guide_day','cost_role'=>'supplier_actual',
      'document_ref'=>$documentRef,'document_sha256'=>$documentHash,'document_signature'=>$documentSignature,'document_key_id'=>'supplier-key-01','supplier_ref'=>'supplier-verified-id',
      'valid_from'=>'2026-01-01','valid_to'=>'2027-12-31','service_date'=>'2027-06-15'];
    $untrustedEvidence=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,$evidenceCandidate,$valueProof);
    if(($untrustedEvidence['evidence_bound']??false)!==true||($untrustedEvidence['evidence_verified']??true)!==false
      ||($untrustedEvidence['privacy_verified']??false)!==true||($untrustedEvidence['supplier_assignment_verified']??true)!==false||($untrustedEvidence['commercially_authorized']??true)!==false)
      throw new RuntimeException('UNASSIGNED_SUPPLIER_EVIDENCE_WAS_ACCEPTED');
    $unassignedKey=MAD4B_Supplier_Document_Trust_Registry_V1::resolve(null,'supplier-verified-id','supplier-key-01',100,'tours-and-activities',$mapping,$valueProof['source_identity'],['supplier_ref'=>'supplier-verified-id','document_key_id'=>'supplier-key-01']);
    if($unassignedKey!==null)throw new RuntimeException('REGISTERED_KEY_BYPASSED_LIVE_SUPPLIER_ASSIGNMENT');
    $GLOBALS['fixture_assigned_supplier']='supplier-verified-id';
    $assignedKey=MAD4B_Supplier_Document_Trust_Registry_V1::resolve(null,'supplier-verified-id','supplier-key-01',100,'tours-and-activities',$mapping,$valueProof['source_identity'],['supplier_ref'=>'supplier-verified-id','document_key_id'=>'supplier-key-01']);
    if(!is_array($assignedKey)||($assignedKey['key_id']??null)!=='supplier-key-01')throw new RuntimeException('ASSIGNED_SUPPLIER_KEY_NOT_RESOLVED');
    $GLOBALS['fixture_assigned_supplier']='another-supplier-id';
    $wrongAssignmentKey=MAD4B_Supplier_Document_Trust_Registry_V1::resolve(null,'supplier-verified-id','supplier-key-01',100,'tours-and-activities',$mapping,$valueProof['source_identity'],['supplier_ref'=>'supplier-verified-id','document_key_id'=>'supplier-key-01']);
    if($wrongAssignmentKey!==null)throw new RuntimeException('DOCUMENT_KEY_RESOLVED_FOR_DIFFERENT_LIVE_SUPPLIER');
    $GLOBALS['fixture_assigned_supplier']='supplier-verified-id';
    $GLOBALS['fixture_source_assigned_supplier']='source-specific-supplier';
    $sourceAssignmentIdentity=array_replace($valueProof['source_identity'],['kind'=>'post_type','slug'=>'supplier-services','entity_id'=>201,'supplier_stage_key'=>'guide-day-1']);
    if(MAD4B_Cost_Source_Qualification_V1::verifyAssignedSupplier(false,$mapping,$sourceAssignmentIdentity,['supplier_ref'=>'source-specific-supplier'],[])!==true)
      throw new RuntimeException('SELECTED_SOURCE_SUPPLIER_ASSIGNMENT_NOT_RESOLVED');
    if(MAD4B_Cost_Source_Qualification_V1::verifyAssignedSupplier(false,$mapping,$sourceAssignmentIdentity,['supplier_ref'=>'supplier-verified-id'],[])!==false)
      throw new RuntimeException('TOUR_SUPPLIER_OVERRRODE_SELECTED_SOURCE_ASSIGNMENT');
    $stageA=array_replace($valueProof['source_identity'],['supplier_stage_key'=>'guide-day-1']);
    $stageB=array_replace($valueProof['source_identity'],['supplier_stage_key'=>'guide-day-2']);
    if(MAD4B_Cost_Source_Qualification_V1::supplierDocumentSignatureMessage($stageA,$signingEvidence)
      ===MAD4B_Cost_Source_Qualification_V1::supplierDocumentSignatureMessage($stageB,$signingEvidence))
      throw new RuntimeException('SUPPLIER_SIGNATURE_DID_NOT_BIND_STAGE_IDENTITY');
    $trustedEvidence=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,$evidenceCandidate,$valueProof);
    if(($trustedEvidence['evidence_verified']??false)!==true||($trustedEvidence['validity_scope_verified']??false)!==true
      ||($trustedEvidence['qualified']??true)!==false||($trustedEvidence['cost_receipt_qualified']??true)!==false
      ||($trustedEvidence['commercially_authorized']??true)!==false||($trustedEvidence['included_in_commercial_total']??true)!==false
      ||($trustedEvidence['document_integrity_verified']??false)!==true||($trustedEvidence['supplier_document_authenticity_verified']??false)!==true)
      throw new RuntimeException('VERIFIED_DOCUMENT_CROSSED_SIGNED_RECEIPT_BOUNDARY');
    $changedAmountCandidate=array_replace($evidenceCandidate,['amount'=>'126.50']);
    $changedAmountProof=MAD4B_Cost_Source_Qualification_V1::evaluate($mapping,['entity_id'=>14,'owner_id'=>100,'owner_type'=>'tours-and-activities','row_key'=>null,'amount'=>'126.50','currency'=>'USD','basis'=>'per_guide_day','cost_role'=>'supplier_actual']);
    $changedAmountEvidence=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,$changedAmountCandidate,$changedAmountProof);
    if(($changedAmountEvidence['reason']??'')!=='supplier_document_authenticity_unverified')throw new RuntimeException('SUPPLIER_SIGNATURE_DID_NOT_BIND_COST_AMOUNT');
    $datePending=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,array_diff_key($evidenceCandidate,['service_date'=>true]),$valueProof);
    if(($datePending['evidence_verified']??true)!==false||($datePending['validity_scope_verified']??true)!==false
      ||($datePending['reason']??'')!=='supplier_document_authenticity_unverified')throw new RuntimeException('SIGNED_SERVICE_DATE_BINDING_NOT_ENFORCED');
    $wrongKey=MAD4B_Supplier_Document_Trust_Registry_V1::resolve(null,'supplier-verified-id','unknown-key',100,'tours-and-activities',$mapping,$valueProof['source_identity'],['supplier_ref'=>'supplier-verified-id','document_key_id'=>'unknown-key']);
    if($wrongKey!==null)throw new RuntimeException('UNKNOWN_SUPPLIER_KEY_ID_RESOLVED');
    $wrongSupplierKey=MAD4B_Supplier_Document_Trust_Registry_V1::resolve(null,'different-supplier','supplier-key-01',100,'tours-and-activities',$mapping,$valueProof['source_identity'],['supplier_ref'=>'different-supplier','document_key_id'=>'supplier-key-01']);
    if($wrongSupplierKey!==null)throw new RuntimeException('CROSS_SUPPLIER_KEY_RESOLVED');
    $registrySlot=hash('sha256',home_url('/').'|supplier-verified-id|supplier-key-01');
    $originalRegistry=$GLOBALS['supplier_trust_registry'];
    $GLOBALS['supplier_trust_registry'][$registrySlot]['tenant']='https://another-tenant.example/';
    if(MAD4B_Supplier_Document_Trust_Registry_V1::resolve(null,'supplier-verified-id','supplier-key-01',100,'tours-and-activities',$mapping,$valueProof['source_identity'],['supplier_ref'=>'supplier-verified-id','document_key_id'=>'supplier-key-01'])!==null)throw new RuntimeException('CROSS_TENANT_REGISTRY_RECORD_RESOLVED');
    $GLOBALS['supplier_trust_registry']=$originalRegistry;
    $GLOBALS['supplier_trust_registry'][$registrySlot]['valid_to']='2020-01-01';
    if(MAD4B_Supplier_Document_Trust_Registry_V1::resolve(null,'supplier-verified-id','supplier-key-01',100,'tours-and-activities',$mapping,$valueProof['source_identity'],['supplier_ref'=>'supplier-verified-id','document_key_id'=>'supplier-key-01'])!==null)throw new RuntimeException('EXPIRED_REGISTRY_KEY_RESOLVED');
    $GLOBALS['supplier_trust_registry']=$originalRegistry;
    $badSignature=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,array_replace($evidenceCandidate,['document_signature'=>base64_encode(random_bytes(64))]),$valueProof);
    if(($badSignature['reason']??'')!=='supplier_document_authenticity_unverified')throw new RuntimeException('INVALID_SUPPLIER_DOCUMENT_SIGNATURE_ACCEPTED');
    $commercialReceipt=['tour_id'=>100,'stage_key'=>'guide-source','kind'=>'daily_service','source_document_ref'=>$documentRef,
      'source_document_sha256'=>$documentHash,'supplier_ref'=>'supplier-verified-id','currency'=>'USD','basis'=>'per_guide_day','cost_minor'=>12550];
    $commercialContext=['tour_id'=>100,'stage_key'=>'guide-source','kind'=>'daily_service','currency'=>'USD','source_evidence_sha256'=>str_repeat('a',64)];
    $commercialBinding=MAD4B_Cost_Source_Qualification_V1::bindCommercialReceipt($commercialReceipt,$commercialContext,$mapping,$evidenceCandidate,$trustedEvidence);
    if(is_wp_error($commercialBinding)||($commercialBinding['context']['requires_generic_cost_source_evidence']??false)!==true
      ||!MAD4B_Cost_Source_Qualification_V1::verifyCommercialReceiptBinding($commercialReceipt,$commercialBinding['context']))throw new RuntimeException('GENERIC_COST_SIGNED_RECEIPT_BINDING_FAILED');
    $forgedEvidence=['contract'=>'mad4b.cost-source-evidence-binding.v1','evidence_verified'=>true,'qualified'=>false,
      'source_evidence'=>$trustedEvidence['source_evidence'],'source_identity'=>$trustedEvidence['source_identity'],
      'normalized_value'=>$trustedEvidence['normalized_value'],'value_binding_sha256'=>str_repeat('0',64)];
    $forgedBinding=MAD4B_Cost_Source_Qualification_V1::bindCommercialReceipt($commercialReceipt,$commercialContext,$mapping,$evidenceCandidate,$forgedEvidence);
    if(!is_wp_error($forgedBinding)||$forgedBinding->get_error_code()!=='generic_cost_evidence_not_verified')throw new RuntimeException('FORGED_SOURCE_EVIDENCE_WAS_BOUND_TO_COMMERCIAL_RECEIPT');
    $tamperedReceipt=array_replace($commercialReceipt,['source_document_sha256'=>str_repeat('0',64)]);
    if(MAD4B_Cost_Source_Qualification_V1::verifyCommercialReceiptBinding($tamperedReceipt,$commercialBinding['context']))throw new RuntimeException('GENERIC_COST_RECEIPT_DOCUMENT_TAMPER_NOT_REJECTED');
    $tamperedContext=$commercialBinding['context'];$tamperedContext['generic_cost_source_evidence']['evidence_binding_sha256']=str_repeat('0',64);
    if(MAD4B_Cost_Source_Qualification_V1::verifyCommercialReceiptBinding($commercialReceipt,$tamperedContext))throw new RuntimeException('GENERIC_COST_RECEIPT_CONTEXT_TAMPER_NOT_REJECTED');
    require dirname(__DIR__).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-package-cost-receipt-gate-v1.php';
    $signingKeys=sodium_crypto_sign_keypair();$signingPublic=sodium_crypto_sign_publickey($signingKeys);$signingSecret=sodium_crypto_sign_secretkey($signingKeys);
    define('MAD4B_COMMERCIAL_RECEIPT_TRUST_V1',['contract'=>'mad4b.commercial-receipt-trust.v1','tenant'=>home_url('/'),'key_id'=>'fixture-commercial-key','public_key_b64'=>base64_encode($signingPublic)]);
    $signingReceipt=$commercialBinding['receipt'];$signingReceipt['availability']=['expires_at'=>gmdate('c',time()+3600)];
    $signingEnvelope=MAD4B_Package_Cost_Receipt_Gate_V1::unsignedApprovalEnvelope($signingReceipt,$commercialBinding['context']);
    if(is_wp_error($signingEnvelope))throw new RuntimeException('GENERIC_COST_COMMERCIAL_SIGNING_ENVELOPE_FAILED: '.$signingEnvelope->get_error_code());
    $approval=$signingEnvelope['proof'];$approval['signature_b64']=base64_encode(sodium_crypto_sign_detached($signingEnvelope['message'],$signingSecret));
    $signingReceipt['commercial_approval']=$approval;
    if(!MAD4B_Package_Cost_Receipt_Gate_V1::verifyCommercialApproval(false,$signingReceipt,$commercialBinding['context']))throw new RuntimeException('GENERIC_COST_COMMERCIAL_SIGNATURE_DID_NOT_VERIFY');
    $signedContextTamper=$commercialBinding['context'];$signedContextTamper['generic_cost_source_evidence']['mapping_key'].='-tampered';
    if(MAD4B_Package_Cost_Receipt_Gate_V1::verifyCommercialApproval(false,$signingReceipt,$signedContextTamper))throw new RuntimeException('GENERIC_COST_VAULT_BINDING_CHANGE_DID_NOT_INVALIDATE_SIGNATURE');
    $unrelatedCandidate=array_replace($evidenceCandidate,['entity_id'=>15]);
    $unrelatedProof=MAD4B_Cost_Source_Qualification_V1::evaluate($mapping,['entity_id'=>15,'owner_id'=>100,'owner_type'=>'tours-and-activities','row_key'=>null,'amount'=>'125.50','currency'=>'USD','basis'=>'per_guide_day','cost_role'=>'supplier_actual']);
    $unrelatedSource=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,$unrelatedCandidate,$unrelatedProof);
    if(($unrelatedSource['reason']??'')!=='supplier_source_not_bound_to_owner')throw new RuntimeException('UNRELATED_SOURCE_RECORD_ACCEPTED');
    $badEvidence=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,array_replace($evidenceCandidate,['document_sha256'=>str_repeat('0',64)]),$valueProof);
    if(($badEvidence['reason']??'')!=='supplier_evidence_manifest_fields_invalid')throw new RuntimeException('SUPPLIER_DOCUMENT_DIGEST_MISMATCH_NOT_REJECTED');
    $wrongOwner=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,array_replace($evidenceCandidate,['owner_id'=>101]),$valueProof);
    if(($wrongOwner['reason']??'')!=='cost_value_not_validated')throw new RuntimeException('PRIVATE_EVIDENCE_OWNER_REBINDING_NOT_REJECTED');
    $outOfRange=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,array_replace($evidenceCandidate,['service_date'=>'2025-12-31']),$valueProof);
    if(($outOfRange['reason']??'')!=='supplier_evidence_outside_validity')throw new RuntimeException('SUPPLIER_DOCUMENT_VALIDITY_RANGE_NOT_ENFORCED');
    $stale=MAD4B_Cost_Source_Registry_V1::validate_field_map('cct','supplier-costs',$fieldMap,str_repeat('0',64));
    if(!is_wp_error($stale)||$stale->get_error_code()!=='cost_schema_changed_refresh_mapping')throw new RuntimeException('CCT_STALE_SCHEMA_MAPPING_NOT_REJECTED');
    $nested=MAD4B_Cost_Source_Registry_V1::validate_field_map('cct','supplier-costs',['amount'=>'cost_schedule.day'],$schema['schema_fingerprint']);
    if(!is_wp_error($nested)||$nested->get_error_code()!=='cost_field_not_selectable')throw new RuntimeException('CCT_REPEATER_CHILD_MAPPED_AS_COLUMN');
    $GLOBALS['cost_mappings']=[MAD4B_Cost_Source_Registry_V1::mappingKey($mapping)=>$mapping];
    $factory=\Jet_Engine\Modules\Custom_Content_Types\Module::instance()->manager->get_content_types('supplier-costs');
    $factory->db::$rows=[(object)['_ID'=>14,'supplier_amount'=>'125.50','supplier_currency'=>'USD','supplier_document'=>$documentRef,'supplier_document_sha256'=>$documentHash,'supplier_document_signature'=>$documentSignature,'supplier_document_key_id'=>'supplier-key-01','supplier_identity'=>'supplier-verified-id','evidence_valid_from'=>'2026-01-01','evidence_valid_to'=>'2027-12-31','service_date'=>'2027-06-15']];
    $rows=MAD4B_Cost_Source_Registry_V1::rows(100,'tours-and-activities');
    if(count($rows)!==1||($rows[0]['status']??'')!=='reverify'||($rows[0]['value']['amount']??null)!=='125.50'||($rows[0]['value']['currency']??null)!=='USD'
      ||($rows[0]['value']['evidence']['evidence_verified']??false)!==true
      ||($rows[0]['value']['evidence']['qualified']??true)!==false
      ||($rows[0]['value']['cost_receipt_qualified']??true)!==false||($rows[0]['value']['commercially_authorized']??true)!==false
      ||($rows[0]['value']['included_in_commercial_total']??true)!==false||($rows[0]['value']['cost_role_classification']??'')!=='unverified')
      throw new RuntimeException('CCT_COST_ROW_READBACK_OR_AUTHORITY_BOUNDARY_FAILED: '.json_encode($rows));
    $revoked=MAD4B_Supplier_Document_Trust_Registry_V1::revoke('supplier-verified-id','supplier-key-01','supplier credential withdrawn',7);
    if(is_wp_error($revoked)||($revoked['revoked']??false)!==true||MAD4B_Supplier_Document_Trust_Registry_V1::resolve(null,'supplier-verified-id','supplier-key-01',100,'tours-and-activities',$mapping,[],[])!==null)
      throw new RuntimeException('SUPPLIER_KEY_REVOCATION_FAILED');
    $revokedEvidence=MAD4B_Cost_Source_Qualification_V1::verifyEvidence($mapping,$evidenceCandidate,$valueProof);
    if(($revokedEvidence['reason']??'')!=='supplier_document_authenticity_unverified')throw new RuntimeException('REVOKED_KEY_DOCUMENT_SIGNATURE_STILL_ACCEPTED');
    $factory->db::$rows=[];
    $missingRows=MAD4B_Cost_Source_Registry_V1::rows(100,'tours-and-activities');
    if(count($missingRows)!==1||($missingRows[0]['status']??'')!=='missing'||($missingRows[0]['value']['issue']??'')!=='cct_row_unavailable')
      throw new RuntimeException('CCT_UNREADABLE_LINKED_ROW_WAS_SILENTLY_OMITTED');
    $factory->db::$rows=[(object)['_ID'=>14,'supplier_amount'=>'125.50','supplier_currency'=>'USD']];
    require dirname(__DIR__).(($argv[1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-daily-cost-components-v1.php';
    $component=MAD4B_Daily_Cost_Components_V1::normalize([
      'day_key'=>'day-1','component_key'=>'guide-source','component_type'=>'registry:'.MAD4B_Cost_Source_Registry_V1::mappingKey($mapping),
      'label'=>'Guide supplier cost','source_ref'=>14,'source_type'=>'native','quantity_source'=>'basis'
    ],['tour_id'=>100,'days'=>['day-1'=>['key'=>'day-1','title'=>'Day 1']]]);
    if(is_wp_error($component)||($component['source_ref']??0)!==14)throw new RuntimeException('DAILY_COMPONENT_CCT_RELATION_BINDING_FAILED: '.(is_wp_error($component)?$component->get_error_code():json_encode($component)));
    $unrelated=MAD4B_Daily_Cost_Components_V1::normalize([
      'day_key'=>'day-1','component_key'=>'unrelated','component_type'=>'registry:'.MAD4B_Cost_Source_Registry_V1::mappingKey($mapping),
      'label'=>'Unrelated CCT row','source_ref'=>15,'source_type'=>'native'
    ],['tour_id'=>100,'days'=>['day-1'=>['key'=>'day-1','title'=>'Day 1']]]);
    if(!is_wp_error($unrelated)||$unrelated->get_error_code()!=='daily_cost_cct_relation_source_reference_invalid')throw new RuntimeException('UNRELATED_CCT_ROW_WAS_NOT_REJECTED');
    if(!MAD4B_Private_Supplier_Evidence_Vault_V1::delete($documentRef))throw new RuntimeException('PRIVATE_SUPPLIER_EVIDENCE_CLEANUP_FAILED');
    rmdir($privateRoot.'/'.hash('sha256',home_url('/')));rmdir($privateRoot);
    echo "MAD4B_PLATFORM_CCT_FIELD_ADAPTER: PASS\n";
}
