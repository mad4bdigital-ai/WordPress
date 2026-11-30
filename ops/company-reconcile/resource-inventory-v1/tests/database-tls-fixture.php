<?php
/** Actual mysqlnd peer validation using ephemeral fixture credentials only. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-client'||!is_file(__DIR__.'/ca.pem'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
require __DIR__.'/class-mad4b-original313-database-tls-endpoint-review.php';
mysqli_report(MYSQLI_REPORT_OFF);
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function connect_fixture($host,$ca,$tls){
    $db=mysqli_init();
    if(!$db->options(MYSQLI_OPT_CONNECT_TIMEOUT,3))throw new RuntimeException('CONNECT_TIMEOUT_UNAVAILABLE');
    $flags=$tls?MAD4B_Original313_Database_TLS_Policy_V1::configure($db,$ca):0;
    $ok=@$db->real_connect($host,'fixture_reader','fixture-only','resource_fixture',3307,null,$flags);
    if(!$ok){$db->close();return null;}
    return $db;
}
$db=connect_fixture('127.0.0.1',__DIR__.'/ca.pem',true);
ck($db instanceof mysqli,'trusted TLS certificate connection');
$status=MAD4B_Original313_Database_TLS_Policy_V1::observe($db);
ck($status['tls_negotiated']&&in_array($status['tls_version'],['TLSv1.2','TLSv1.3'],true),'TLS actually negotiated');
ck(!$status['peer_trust_enrollment_verified']&&!$status['authorizing']&&!$status['mutation_performed'],'TLS mechanics not enrollment');
ck($db->query('SELECT DATABASE()')->fetch_row()[0]==='resource_fixture','fixture database identity');
$review=MAD4B_Original313_Database_TLS_Endpoint_Review_V1::class;
$host='127.0.0.1:3307';$ca=__DIR__.'/ca.pem';
$declared=['native_host_sha256'=>hash('sha256',$host),'endpoint_sha256'=>trim(file_get_contents(__DIR__.'/endpoint.txt')),'ca_sha256'=>hash_file('sha256',$ca)];
$bound=$review::observe($db,$declared,$host,$ca);
ck($bound['state']==='DECLARED_ENDPOINT_AND_TLS_OBSERVED'&&$bound['endpoint_sha256']===$declared['endpoint_sha256']&&$bound['native_host_sha256']===$declared['native_host_sha256'],'independent native endpoint digest matches TLS connection');
ck(!$bound['original_trust_enrollment_verified']&&!$bound['peer_binding_independently_verified']&&!$bound['operational_transaction_ready']&&!$bound['authorizing'],'declared TLS binding cannot enroll trust');
foreach([
 [$declared,'127.0.0.2:3307',$ca,'OPTION_TLS_DECLARED_BINDING_MISMATCH'],
 [$declared,$host,__DIR__.'/other.pem','OPTION_TLS_DECLARED_BINDING_MISMATCH'],
 [array_replace($declared,['endpoint_sha256'=>str_repeat('a',64)]),$host,$ca,'OPTION_TLS_WORDPRESS_ENDPOINT_MISMATCH']
] as [$binding,$address,$certificate,$reason]){
 try{$review::observe($db,$binding,$address,$certificate);throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
 catch(RuntimeException $e){ck($e->getMessage()===$reason,'changed binding rejected '.$reason);}
}

$db->close();
ck(connect_fixture('127.0.0.1',__DIR__.'/other.pem',true)===null,'untrusted CA rejected');
ck(connect_fixture('127.0.0.2',__DIR__.'/ca.pem',true)===null,'peer name mismatch rejected');
ck(connect_fixture('127.0.0.1',null,false)===null,'plaintext denied by server');
$invalid=mysqli_init();
try{MAD4B_Original313_Database_TLS_Policy_V1::configure($invalid,__DIR__.'/missing.pem');throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
catch(RuntimeException $e){ck($e->getMessage()==='OPTION_TLS_TRUST_INPUT_UNAVAILABLE','missing trusted CA denied');}
$invalid->close();
echo "RESULT=ISOLATED_TLS_PEER_VALIDATION_VERIFIED\n";
