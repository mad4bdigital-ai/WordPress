$company=(string)getenv("MAD4B_NATIVE_AUTOCERT_COMPANY");
$env=(string)getenv("MAD4B_NATIVE_AUTOCERT_ENV");
if (!preg_match('/^[a-z][a-z0-9-]{2,47}$/D',$company)
    || !in_array($env,['production','staging'],true)
    || !defined('DB_NAME') || DB_NAME!=='etg_commerce_staging'
    || wp_get_environment_type()!=='staging'
    || untrailingslashit(home_url('/'))!=='https://tours.dev.mad4b.com')
  WP_CLI::error('EXACT_CENTRAL_SITE_REQUIRED');
$target=MAD4B_Company_Environment_Registry_V2::target($company,$env);
if (!is_array($target)||!wp_is_uuid((string)($target['site_uuid']??'')))
  WP_CLI::error('ORIGINAL_COMPANY_TARGET_NOT_BOUND');
$slot=get_option('mad4b_company_native_wpcli_slot_v1_'.$company.'_'.$env,false);
$intake='MAD4B_Central_SSH_Command_Intake_V1';
$grant=is_array($slot)?get_option($intake::PREFIX.($slot['grant_id']??''),false):false;
$transport=is_array($slot)?get_option($intake::TRANSPORT_PREFIX.($slot['transport_id']??''),false):false;
$active=is_array($grant)&&is_array($transport)
    &&MAD4B_Original_Verified_WPCLI_Transport_V1::active($transport,$grant);
global $wpdb;
$prefix=MAD4B_Central_VPS_Broker_V1::JOB;
$rows=$wpdb->get_results($wpdb->prepare(
  "SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 240",
  $wpdb->esc_like($prefix).'%'),ARRAY_A);
$jobs=[];
foreach((array)$rows as $row) {
 $job=maybe_unserialize($row['option_value']);
 if (!is_array($job) || ($job['company']??null)!==$company
     ||($job['environment']??null)!==$env
     ||($job['site_uuid']??null)!==$target['site_uuid'])
   continue;
 $intent=(string)($job['domain_intent']??'');
 if (!in_array($intent,['content.write','strategy.write',
                        'operations.write','commerce.write'],true))continue;
 $id=(string)($job['job_id']??'');
 if (!preg_match('/^[a-f0-9]{32}$/D',$id))continue;
 $request=get_option($intake::REQUEST_PREFIX.$id,false);
 $original=is_array($request)
   &&($request['request_id']??null)===$id
   &&($request['central_principal_id']??0)>0
   &&($request['central_principal_id']??null)===($job['central_principal_id']??null)
   &&($request['company']??null)===$company
   &&($request['environment']??null)===$env
   &&($request['site_uuid']??null)===$target['site_uuid']
   &&($request['grant_id']??null)===($job['grant_id']??null)
   &&($request['transport_id']??null)===($job['transport_id']??null)
   &&($request['command_sha256']??null)===($job['command_sha256']??null)
   &&($request['domain_intent']??null)===$intent
   &&($request['domain_witness_sha256']??null)===($job['domain_witness_sha256']??null)
   &&preg_match('/^[a-f0-9]{64}$/D',(string)($job['domain_witness_sha256']??''))
   &&($job['contract']??null)==='mad4b.central-vps-broker.v1'
   &&($job['operation']??null)==='company.remote.wpcli.full'
   &&($job['target_scope']??null)==='wordpress'
   &&($job['job_type']??null)==='signed_vps_wpcli'
   &&($job['command_format']??null)==='wpcli.argv.json.v1';
 // Private draft acceptance is a HISTORICAL, exact-job Original 313
 // receipt. Verify its pinned independent Ed25519 signature even though the
 // short-lived original signed claim has already been consumed. This only
 // reports the ONE verified draft Job; it does not grant generic writes.
 $private313=false;$privateReceipt=null;
 if(in_array($intent,['strategy.write','operations.write'],true)
   &&$original &&$active
   &&class_exists('MAD4B_Native_WPCLI_Receipt_Verifier_V1',false)
   &&class_exists('MAD4B_Broker_Remote_SSH_Receipt_V1',false)
   &&($job['state']??null)==='WPCLI_NATIVE_EXECUTION_READBACK_VERIFIED'
   &&($job['executed']??null)===true
   &&($job['independent_readback_verified']??null)===true
   &&($job['production_mutation']??null)===($env==='production')
   &&($job['receipt_contract']??null)===
     MAD4B_Broker_Remote_SSH_Receipt_V1::WPCLI_FINISH) {
   $vclass='MAD4B_Native_WPCLI_Receipt_Verifier_V1';
   $rclass='MAD4B_Broker_Remote_SSH_Receipt_V1';
   $proof=get_option($vclass::PREFIX.$id,false);
   $pending=get_option($rclass::WPCLI_PREFIX.$id,false);
   $finish=get_option($rclass::WPCLI_FINISH_PREFIX.$id,false);
   $signedFields=array_merge($vclass::FIELDS,[
     'observed_operation','production_mutation','postcondition_type',
     'postcondition_key','sealed_argv_sha256']);
   $resource=($intent==='strategy.write'?'mad4b_strategy_draft_':
     'mad4b_operations_draft_').$id;
   $receipt=is_array($pending)?($pending['native_receipt_sha256']??null):null;
   if(is_array($proof)&&is_array($pending)&&is_array($finish)
     &&array_keys($proof)===array_merge($signedFields,['signature'])
     &&($proof['contract']??null)===$vclass::CONTRACT_PRIVATE_DRAFT
     &&($proof['job_id']??null)===$id
     &&($proof['company']??null)===$company
     &&($proof['environment']??null)===$env
     &&($proof['site_uuid']??null)===$target['site_uuid']
     &&($proof['origin']??null)===$target['canonical_origin']
     &&($proof['observed_operation']??null)===$intent
     &&($proof['postcondition_key']??null)===$resource
     &&($proof['postcondition_type']??null)==='wordpress_private_draft_nonautoload_option'
     &&($proof['production_mutation']??null)===($env==='production'?'true':'false')
     &&($proof['command_sha256']??null)===($job['command_sha256']??null)
     &&($proof['sealed_argv_sha256']??null)===$job['command_sha256']
     &&($proof['output_sha256']??null)===$proof['readback_sha256']
     &&($proof['expected_readback_sha256']??null)===$proof['readback_sha256']
     &&($pending['state']??null)==='WPCLI_NATIVE_EXECUTION_READBACK_VERIFIED'
     &&($pending['native_executor_certified']??null)===true
     &&($pending['independent_host_readback_verified']??null)===true
     &&($pending['production_mutation']??null)===($env==='production')
     &&($pending['command_sha256']??null)===$proof['command_sha256']
     &&($pending['output_sha256']??null)===$proof['output_sha256']
     &&($finish['native_receipt_sha256']??null)===$receipt
     &&($proof['native_receipt_sha256']??null)===$receipt
     &&is_string($receipt) &&preg_match('/^[a-f0-9]{64}$/D',$receipt)
     &&is_int($proof['issued']??null)
     &&($proof['issued']??0)>=($job['created_epoch']??PHP_INT_MAX)
     &&is_string($proof['signature']??null)) {
      $pub=base64_decode($vclass::PUBLIC_KEY_B64,true);
      $sig=base64_decode($proof['signature'],true);
      $values=array_map(static fn($k)=>(string)$proof[$k],$signedFields);
      $private313=is_string($pub)
        &&strlen($pub)===SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
        &&is_string($sig)&&strlen($sig)===SODIUM_CRYPTO_SIGN_BYTES
        &&sodium_crypto_sign_verify_detached(
            $sig,implode(chr(10),$values),$pub);
      if($private313)$privateReceipt=$receipt;
   }
 }
 $jobs[$intent][]=[
   'company'=>$company,'environment'=>$env,
   'site_uuid'=>$target['site_uuid'],
   'canonical_origin'=>$target['canonical_origin'],
   'operation'=>'company.remote.wpcli.full',
   'domain_intent'=>$intent,
   'job_type'=>(string)($job['job_type']??''),
   'command_format'=>(string)($job['command_format']??''),
   'original_owner_authenticated'=>$original,
   'original_305_verified'=>$original,
   'original_grant_active'=>$active,
   'job_id'=>$id,
   'state'=>(string)($job['state']??''),
   'created_epoch'=>(int)($job['created_epoch']??0),
   'private_draft_original_313_job_certified'=>$private313,
   'private_draft_original_313_receipt_sha256'=>$privateReceipt,
   'private_draft_313_is_not_generic_write_authority'=>true
 ];
}
echo wp_json_encode([
 'contract'=>'mad4b.original-native-domain-job-observer.v1',
 'company'=>$company,'environment'=>$env,
 'site_uuid'=>$target['site_uuid'],
 'canonical_origin'=>$target['canonical_origin'],
 'jobs'=>$jobs?:new stdClass(),
 'new_grants_created'=>false,
 'execution_performed'=>false],JSON_UNESCAPED_SLASHES);
