<?php
require dirname(__DIR__).'/architecture_runtime_channels.php';
$c=new MAD4B_Architecture_Runtime_Channels();
$c->httpPre('GET',false);
$c->begin(new stdClass());
$c->httpPre('GET',false);$c->httpOutcome('GET','API_BLOCKED');
$c->httpPre('GET',true);$c->httpOutcome('POST','RESPONSE_2XX');
$r=$c->finish(new stdClass());
if($r['object_cache']['state']!=='UNRESOLVED'||$r['object_cache']['counts']!==null||$r['http']['total']!==4||count($r['http']['groups'])!==4||
    $r['http']['certifies_network_transmission']||$r['object_cache']['certifies_backend_mutations'])throw new RuntimeException('channel accounting');
for($i=0;$i<1000;$i++)$c->httpOutcome('UNRECOGNIZED','secret unrecognized outcome');
$r=$c->finish(null);
if($r['http']['total']!==1000||!$r['http']['truncated']||str_contains(json_encode($r),'secret')||str_contains(json_encode($r),'UNRECOGNIZED'))throw new RuntimeException('channel bounded privacy');
echo "RUNTIME_CHANNELS: PASS unsupported cache, HTTP event accounting and bounded privacy\n";
