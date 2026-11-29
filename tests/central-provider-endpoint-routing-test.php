<?php
// Hermetic test: no external requests and no WordPress mutations.
define('ABSPATH', __DIR__);
function wp_parse_url($url) { return parse_url($url); }
function add_action(...$args) {}
$source = file_get_contents(getenv('MAD4B_TEST_FIRECRAWL_SOURCE') ?: __DIR__ . '/../wp-content/plugins/mad4b-platform/modules/integrations/mad4b-research-firecrawl.php');
$cases = [
 'default'=>[null,'http://gateway:8080'],
 'https'=>['https://providers.example.com','https://providers.example.com'],
 'trailing_slash'=>['https://providers.example.com/','https://providers.example.com'],
 'reject_http'=>['http://providers.example.com',''],
 'reject_userinfo'=>['https://user:pass@providers.example.com',''],
 'reject_query'=>['https://providers.example.com/?token=abc',''],
 'reject_path'=>['https://providers.example.com/api',''],
 'reject_port'=>['https://providers.example.com:443',''],
 'reject_whitespace'=>[' https://providers.example.com',''],
];
foreach ($cases as $name=>[$value,$expected]) {
 $code=$source;
 if ($value!==null) {
  $code=str_replace("if ( ! defined( 'MAD4B_FIRECRAWL_PROVIDER_ENDPOINT' ) ) { return self::TARGET; }", "if ( false ) { return self::TARGET; }",$code);
  $code=str_replace("constant( 'MAD4B_FIRECRAWL_PROVIDER_ENDPOINT' )",var_export($value,true),$code);
 }
 $code=preg_replace('/^<\?php\s*/','',$code);
 $code=str_replace('MAD4B_Research_Firecrawl_Bridge::boot();','',$code);
 $code=str_replace('final class MAD4B_Research_Firecrawl_Bridge','final class MAD4B_Research_Firecrawl_Bridge_'.$name,$code);
 eval($code);
 $method=new ReflectionMethod('MAD4B_Research_Firecrawl_Bridge_'.$name,'target');
 $actual=$method->invoke(null);
 if($actual!==$expected){fwrite(STDERR,"$name FAIL\n");exit(1);}
 echo "$name PASS\n";
}
