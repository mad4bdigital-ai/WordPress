<?php
/** Recovered historical post-verification identity contract; no token issuance or cryptographic verification simulated. */
define('ABSPATH',__DIR__.'/');
define('MAD4B_MCP_OAUTH_MODE','external');
define('MAD4B_MCP_OAUTH_ISSUER','https://issuer.example.test');
function wp_parse_url($value,$component=-1){return parse_url($value,$component);}
function sanitize_key($value){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$value));}
function wp_set_current_user($uid){$GLOBALS['cimd_user_clear']=(int)$uid;}
function ck($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label.PHP_EOL;}
require dirname(__DIR__).'/includes/class-mad4b-scp-local-oauth-server.php';
require dirname(__DIR__).'/includes/class-mad4b-scp-oauth-resource-bridge.php';
$c=MAD4B_SCP_OAuth_Resource_Bridge::class;
$legacy=MAD4B_SCP_Local_OAuth_Server::CHATGPT_CIMD_CLIENT_ID;
$scoped='https://chatgpt.com/oauth/connector_example_123456/client.json';
$issuer=MAD4B_MCP_OAUTH_ISSUER;
$context=new ReflectionProperty($c,'verified_context');
if(PHP_VERSION_ID<80100)$context->setAccessible(true);
$identity=static function($actual,$fingerprint_client,$authenticated=true,$method='oauth2_bearer',$fingerprint_issuer=null)use($context,$issuer){
    $context->setValue(null,[
        'authenticated'=>$authenticated,'auth_method'=>$method,'client_id'=>$actual,
        'client_fingerprint'=>hash('sha256','oauth-client'."\0".($fingerprint_issuer??$issuer)."\0".$fingerprint_client),
        'token_scopes'=>['mad4b:read'],
    ]);
};
ck($c::trusted_issuers()===[$issuer],'only configured external issuer');
$identity($scoped,$scoped);
ck($c::verified_bearer_trusted_chatgpt_client_id()===$scoped,'verified scoped identity retained');
ck(!$c::verified_bearer_client_is($legacy),'scoped client does not impersonate legacy');
$identity($legacy,$legacy);
ck($c::verified_bearer_trusted_chatgpt_client_id()===$legacy,'verified legacy identity retained');
$identity($scoped,$legacy);
ck($c::verified_bearer_trusted_chatgpt_client_id()==='','mismatched client fingerprint denied');
foreach(['https://evil.example/client.json','https://chatgpt.com/oauth/connector_example_123456/client.json?x=1','https://chatgpt.com:443/oauth/connector_example_123456/client.json'] as $foreign){
    $identity($foreign,$foreign);
    ck($c::verified_bearer_trusted_chatgpt_client_id()==='','untrusted client shape denied');
}
$identity($scoped,$scoped,false);
ck($c::verified_bearer_trusted_chatgpt_client_id()==='','unauthenticated context denied');
$identity($scoped,$scoped,true,'cookie');
ck($c::verified_bearer_trusted_chatgpt_client_id()==='','cookie context denied');
$identity($scoped,$scoped,true,'oauth2_bearer','https://wrong-issuer.test');
ck($c::verified_bearer_trusted_chatgpt_client_id()==='','issuer fingerprint substitution denied');
$identity('',$scoped);
ck($c::verified_bearer_trusted_chatgpt_client_id()==='','missing verified client claim denied');
$identity($scoped,$scoped);
ck($c::verified_bearer_has_scope('mad4b:read')&&!$c::verified_bearer_has_scope('mad4b:write'),'scope not expanded');
$c::reset_verified_bearer_context(true);
ck($c::verified_bearer_trusted_chatgpt_client_id()===''&&$context->getValue()===null&&($GLOBALS['cimd_user_clear']??-1)===0,'verified context and WP user reset together');
