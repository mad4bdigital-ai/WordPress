<?php
/** CLI-only synthetic source evidence, using the real schema, vault and crypto providers. */
if(PHP_SAPI!=='cli'||home_url()!=='https://fixture.invalid')throw new RuntimeException('isolated fixture only');
function get_post_types($a=[],$out='objects'){return ['operational-services'=>get_post_type_object('operational-services')];}
function get_taxonomies($a=[],$out='objects'){return [];}
function get_registered_meta_keys($type,$slug){
 if($type!=='post'||$slug!=='operational-services')return [];
 $fields=['supplier_cost'=>'number','supplier_document'=>'string','supplier_document_sha256'=>'string','supplier_document_signature'=>'string','supplier_document_key_id'=>'string','supplier_identity'=>'string','evidence_valid_from'=>'date','evidence_valid_to'=>'date','service_date'=>'date'];
 return array_map(static fn($t)=>['type'=>$t],$fields);
}
function update_option($k,$v,$autoload=null){
 if($k!=='mad4b_supplier_document_signing_trust_v1')throw new RuntimeException('unexpected fixture option');
 $GLOBALS['dailyEvidenceOptions'][$k]=$v;return true;
}
function set_transient($k,$v,$ttl){$GLOBALS['dailyEvidenceTransients'][$k]=$v;return true;}
function get_transient($k){return $GLOBALS['dailyEvidenceTransients'][$k]??false;}
function delete_transient($k){unset($GLOBALS['dailyEvidenceTransients'][$k]);return true;}
function fixtureDailySignedEvidence(array $mapping):array {
 $root=dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/includes/';
 foreach(['class-mad4b-field-mapping-discovery-v1.php','class-mad4b-cost-source-qualification-v1.php','class-mad4b-private-supplier-evidence-vault-v1.php','class-mad4b-supplier-document-trust-registry-v1.php'] as $file)require_once $root.$file;
 require_once dirname(__DIR__,3).(($GLOBALS['argv'][1]??'')==='native'?'/wp-content/plugins/mad4b-commerce/modules/commerce/native-package-commercial/':'/wp-content/mu-plugins/').'mad4b-cost-component-rules-v1.php';
 $GLOBALS['dailyEvidenceFilters']=[
  'mad4b/cost-source-evidence/verify-assigned-supplier'=>[MAD4B_Cost_Source_Qualification_V1::class,'verifyAssignedSupplier'],
  'mad4b/cost-source-evidence/verify-private-storage'=>[MAD4B_Private_Supplier_Evidence_Vault_V1::class,'verifyPrivateStorage'],
  'mad4b/cost-source-evidence/resolve-document-signing-key'=>[MAD4B_Supplier_Document_Trust_Registry_V1::class,'resolve'],
 ];
 $schema=MAD4B_Field_Mapping_Discovery_V1::discover('post_type','operational-services');
 ck(is_array($schema)&&$schema['enumeration_complete'],'daily service native field definitions available');
 $fields=['amount'=>'supplier_cost','document_ref'=>'supplier_document','document_sha256'=>'supplier_document_sha256','document_signature'=>'supplier_document_signature','document_key_id'=>'supplier_document_key_id','supplier_ref'=>'supplier_identity','valid_from'=>'evidence_valid_from','valid_to'=>'evidence_valid_to','service_date'=>'service_date'];
 $mapping['field_map']=array_map(static fn($f)=>['path'=>$f],$fields);
 $mapping['schema_fingerprint']=$schema['schema_fingerprint'];
 $mapping['mapping_key']='service';$mapping['relation_field']='fixture_daily_service_ids';
 $GLOBALS['meta'][70]['fixture_daily_service_ids']=[84];
 $privateRoot=sys_get_temp_dir().'/mad4b-daily-evidence-fixture-'.bin2hex(random_bytes(8));
 define('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_ROOT',$privateRoot);
 define('MAD4B_PRIVATE_SUPPLIER_EVIDENCE_HMAC_KEY',bin2hex(random_bytes(48)));
 $vault=MAD4B_Private_Supplier_Evidence_Vault_V1::class;
 $doc=$vault::storeBytes("%PDF-1.4\nSynthetic daily service evidence\n%%EOF\n",'application/pdf','self','2026-12-12','2026-12-12',70);
 ck(is_array($doc),'synthetic document stored in isolated private vault');
 register_shutdown_function(static function()use($vault,$doc,$privateRoot){$vault::delete($doc['evidence_ref']);@rmdir($privateRoot.'/'.hash('sha256',home_url('/')));@rmdir($privateRoot);});
 $qualification=MAD4B_Cost_Source_Qualification_V1::class;
 $trust=MAD4B_Supplier_Document_Trust_Registry_V1::class;
 $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
 ck($key!==false,'ephemeral supplier signing key generated');
 $public=openssl_pkey_get_details($key)['key'];
 $challenge=$trust::issueChallenge(['supplier_ref'=>'self','key_id'=>'fixture-daily-document','issuer_ref'=>'fixture-issuer','credential_ref'=>'fixture-only','algorithm'=>'rsa-sha256','public_key_pem'=>$public,'valid_from'=>gmdate('Y-m-d',time()-86400),'valid_to'=>gmdate('Y-m-d',time()+86400)],get_current_user_id());
 ck(is_array($challenge),'isolated supplier key enrollment challenge');
 openssl_sign($challenge['message'],$sig,$key,OPENSSL_ALGO_SHA256);
 $enrolled=$trust::completeEnrollment($challenge['nonce'],base64_encode($sig),$trust::CONFIRMATION,get_current_user_id());
 ck(is_array($enrolled)&&$enrolled['proof_of_possession_verified'],'isolated supplier key possession verified');
 $candidate=['entity_id'=>84,'owner_id'=>70,'owner_type'=>'tours-and-activities','row_key'=>null,'supplier_stage_key'=>'meet','amount'=>'200','currency'=>'EGP','basis'=>'per_item','cost_role'=>'supplier_actual'];
 $proof=$qualification::evaluate($mapping,$candidate);
 ck($proof['value_validated']===true,'daily native cost value qualified for evidence review');
 $claim=['evidence_ref'=>$doc['evidence_ref'],'document_sha256'=>$doc['sha256'],'supplier_ref'=>'self','document_key_id'=>'fixture-daily-document','valid_from'=>'2026-12-12','valid_to'=>'2026-12-12','service_date'=>'2026-12-12','amount'=>'200','currency'=>'EGP','basis'=>'per_item'];
 $message=$qualification::supplierDocumentSignatureMessage($proof['source_identity'],$claim);
 ck(is_string($message)&&openssl_sign($message,$sig,$key,OPENSSL_ALGO_SHA256),'synthetic document signature binds native source and amount');
 $candidate+=['document_ref'=>$doc['evidence_ref'],'document_sha256'=>$doc['sha256'],'document_signature'=>base64_encode($sig),'document_key_id'=>'fixture-daily-document','supplier_ref'=>'self','valid_from'=>'2026-12-12','valid_to'=>'2026-12-12','service_date'=>'2026-12-12'];
 $evidence=$qualification::verifyEvidence($mapping,$candidate,$proof);
 ck(($evidence['evidence_verified']??false)===true&&!$evidence['qualified'],'signed supplier document verified without granting commercial approval: '.($evidence['reason']??''));
 return ['mapping'=>$mapping,'evidence'=>$evidence,'document_ref'=>$doc['evidence_ref'],'document_sha256'=>$doc['sha256']];
}
