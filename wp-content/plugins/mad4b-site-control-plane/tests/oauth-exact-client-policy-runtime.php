<?php
define('ABSPATH',__DIR__.'/');
function wp_parse_url($v,$component=-1){return parse_url($v,$component);}
require dirname(__DIR__).'/includes/class-mad4b-scp-local-oauth-server.php';
function check($ok,$why){if(!$ok){fwrite(STDERR,"FAIL: ".$why.PHP_EOL);exit(1);}}
$c=MAD4B_SCP_Local_OAuth_Server::class;
$legacy='https://chatgpt.com/oauth/client.json';
$a='https://chatgpt.com/oauth/fixture_client_A/client.json';
$b='https://chatgpt.com/oauth/fixture_client_B/client.json';
foreach(array($legacy,$a,$b) as $id)check($c::trusted_chatgpt_client_id($id),'exact metadata client');
foreach(array('',null,[], 'http://chatgpt.com/oauth/client.json','https://evil.example/oauth/client.json','https://chatgpt.com.evil.example/oauth/client.json','https://chatgpt.com:443/oauth/client.json',$a.'?x=1',$a.'#x','https://chatgpt.com/oauth/abc/client.json','https://chatgpt.com/oauth/fixture_client_A/extra/client.json') as $id)check(!$c::trusted_chatgpt_client_id($id),'invalid client rejected');
check($c::trusted_chatgpt_client_ids_match($a,$a),'exact same client');
check(!$c::trusted_chatgpt_client_ids_match($a,$b),'cross-connector mismatch');
check(!$c::trusted_chatgpt_client_ids_match($legacy,$a),'legacy mismatch');
echo "PASS: actual original OAuth client identity policy, malformed and cross-client rejection".PHP_EOL;
