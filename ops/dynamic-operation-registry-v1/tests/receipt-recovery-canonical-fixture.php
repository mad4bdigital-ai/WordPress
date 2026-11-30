<?php
// Isolated codec interoperability only. No WP boot, DB, live keys or certificate.
define('ABSPATH',__DIR__.'/');
function wp_json_encode($v,$f=0){return json_encode($v,$f);}
require dirname(__DIR__,3).'/wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-receipt-only-finalizer.php';
$fixture=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$codec=new ReflectionMethod(MAD4B_Original_313_Receipt_Recovery_Finalizer_V1::class,'encode');
$payload=$fixture['payload'];
$encoded=$codec->invoke(null,$payload);
$key=base64_decode($fixture['fixture_public_key'],true);
$sig=base64_decode($fixture['fixture_signature'],true);
$result=['canonical_sha256'=>hash('sha256',$encoded),
 'fixture_signature_matches'=>sodium_crypto_sign_verify_detached($sig,$encoded,$key),
 'changed_payload_rejected'=>!sodium_crypto_sign_verify_detached($sig,$codec->invoke(null,array_replace($payload,['transport_id'=>'changed-fixture'])),$key),
 'authorizing'=>false,'original_313_certified'=>false];
echo json_encode($result,JSON_THROW_ON_ERROR);
