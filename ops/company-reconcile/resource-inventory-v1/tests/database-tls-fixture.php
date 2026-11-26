<?php
/** Actual mysqlnd peer validation using ephemeral fixture credentials only. */
if(PHP_SAPI!=='cli'||__DIR__!=='/fixture-client'||!is_file(__DIR__.'/ca.pem'))throw new RuntimeException('ISOLATED_FIXTURE_REQUIRED');
define('ABSPATH',__DIR__.'/');
require __DIR__.'/tls-policy.php';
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
$db->close();
ck(connect_fixture('127.0.0.1',__DIR__.'/other.pem',true)===null,'untrusted CA rejected');
ck(connect_fixture('127.0.0.2',__DIR__.'/ca.pem',true)===null,'peer name mismatch rejected');
ck(connect_fixture('127.0.0.1',null,false)===null,'plaintext denied by server');
$invalid=mysqli_init();
try{MAD4B_Original313_Database_TLS_Policy_V1::configure($invalid,__DIR__.'/missing.pem');throw new RuntimeException('EXPECTED_FAILURE_MISSING');}
catch(RuntimeException $e){ck($e->getMessage()==='OPTION_TLS_TRUST_INPUT_UNAVAILABLE','missing trusted CA denied');}
$invalid->close();
echo "RESULT=ISOLATED_TLS_PEER_VALIDATION_VERIFIED\n";
