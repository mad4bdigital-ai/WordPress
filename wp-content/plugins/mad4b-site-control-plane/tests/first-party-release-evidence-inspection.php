<?php
/** Read-only signature validation with an ephemeral test key, no issuance. */
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/includes/class-mad4b-scp-central-release-registry.php';
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$class='MAD4B_SCP_Central_Release_Registry';
$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
check($key!==false,'test key unavailable');
$pub=openssl_pkey_get_details($key)['key'];
$canon=new ReflectionMethod($class,'canonicalize');
$verify=new ReflectionMethod($class,'inspect_signed_release_binding');
$binding=[
 'contract'=>'mad4b.first-party-repository-verdict-binding.v1','repository'=>'mad4bdigital-ai/WordPress',
 'plugin'=>'dynamic-filter-seo-bridge','version'=>'0.4.20','source_sha'=>str_repeat('a',40),
 'tree_sha'=>str_repeat('b',40),'archive_sha256'=>str_repeat('c',64),
 'embedded_identity_sha256'=>str_repeat('d',64),'installed_manifest_sha256'=>str_repeat('e',64),
 'repository_verdict_sha256'=>str_repeat('f',64),'repository_verdict_run_id'=>1,
 'critical_check_count'=>5,'installed_file_count'=>10,'review_only'=>true,'authorizing'=>false
];
$envelope=['contract'=>'mad4b.first-party-release-binding-envelope.v1','binding'=>$binding];
$encoded=json_encode($canon->invoke(null,$envelope),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
check(openssl_sign($encoded,$sig,$key,OPENSSL_ALGO_SHA256),'fixture signing failed');
$envelope['signature_b64']=base64_encode($sig);
$good=$verify->invoke(null,$envelope,$pub);
check($good['signature_verified'] && $good['binding']===$binding && !$good['authorizing'] && !$good['deployment_authorized'],'synthetic positive validation failed');
check(!$class::inspect_first_party_release_evidence($envelope)['signature_verified'],'ephemeral key accepted by pinned production verifier');
foreach(['source_sha','tree_sha','archive_sha256','installed_manifest_sha256','version','plugin','repository_verdict_run_id'] as $f){
 $bad=$envelope;$bad['binding'][$f]=is_int($binding[$f])?2:'changed';
 check(!$verify->invoke(null,$bad,$pub)['signature_verified'],'tampered '.$f.' accepted');
}
$bad=$envelope;$bad['contract']='mad4b.central-release-evidence-envelope.v1';
check(!$verify->invoke(null,$bad,$pub)['signature_verified'],'cross-contract signature accepted');
$bad=$envelope;unset($bad['signature_b64']);
check(!$verify->invoke(null,$bad,$pub)['signature_verified'],'unsigned evidence accepted');
// Even a correctly signed payload must satisfy the binding contract.
foreach (['repository'=>'foreign/repo','review_only'=>false,'authorizing'=>true,
          'version'=>'not-numeric','source_sha'=>str_repeat('x',40),
          'repository_verdict_run_id'=>0,'critical_check_count'=>'5','installed_file_count'=>0] as $field=>$value) {
 $bad=$envelope;
 $bad['binding'][$field]=$value;
 unset($bad['signature_b64']);
 $bytes=json_encode($canon->invoke(null,$bad),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
 check(openssl_sign($bytes,$invalidSig,$key,OPENSSL_ALGO_SHA256),'negative fixture signing failed');
 $bad['signature_b64']=base64_encode($invalidSig);
 check(!$verify->invoke(null,$bad,$pub)['signature_verified'],'signed invalid binding accepted: '.$field);
}
echo "FIRST_PARTY_RELEASE_EVIDENCE_INSPECTION: PASS\n";
