<?php
declare(strict_types=1);
define('ABSPATH','/tmp/');
function add_filter(...$args){return true;}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$s));}
require (getenv('MAD4B_PROFILE_FILE') ?: dirname(__DIR__).'/wp-content/plugins/dynamic-filter-seo-bridge/includes/Config/ArchiveRuntimeProfileFallback.php');
function expect($b,$m){if(!$b)throw new RuntimeException($m);}
$empty=mad4b_archive_runtime_profiles_v1([],null);
expect(count($empty)===1 && isset($empty['tours']),'missing default profile');
$p=$empty['tours'];
expect($p['enabled']===false && !array_filter(array_intersect_key($p['publication'],array_flip(['metadata','sitemap','hreflang','schema','social']))),'publishing must stay off');
expect($p['publication']['elementor_render_when_global_off']===true,'preview not active');
expect($p['archive_paths']===['/tours-and-activities/'],'scope bleed');
$custom=['my-company'=>['id'=>'custom','enabled'=>true,'publication'=>['metadata'=>true]]];
$a=mad4b_archive_runtime_profiles_v1($custom,null);
expect($a['my-company']===$custom['my-company'] && isset($a['tours']),'company profile overwritten');
$s=['tours'=>['id'=>'tours','enabled'=>false,'routes'=>[['provider'=>'jet-engine','query_id'=>'custom_q']],'publication'=>['metadata'=>false,'sitemap'=>false],'required_capabilities'=>['filter.url_state']]];
$b=mad4b_archive_runtime_profiles_v1($s,null);
expect($b['tours']['routes']===$s['tours']['routes'],'route override');
expect($b['tours']['publication']['metadata']===false && $b['tours']['publication']['sitemap']===false,'publication modified');
expect($b['tours']['publication']['elementor_render_when_global_off']===true,'existing profile presentation off');
expect(in_array('presentation.dynamic_content',$b['tours']['required_capabilities'],true),'missing capability');
expect(mad4b_archive_runtime_profiles_v1($b,null)===$b,'non-idempotent');
print(json_encode(['contract'=>'archive-runtime-profile.v1','assertions'=>10,'status'=>'PASS','seo_publication'=>'OFF']).PHP_EOL);
