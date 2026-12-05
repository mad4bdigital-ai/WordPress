<?php
/** Source contract for the bounded, non-authorizing browser impact inventory. */
$root=dirname(__DIR__);
$trait=file_get_contents($root.'/includes/trait-mad4b-scp-content-readiness-browser-impact.php');
$cacheReceipts=file_get_contents($root.'/includes/trait-mad4b-scp-content-readiness-cache-receipts.php');
$facade=file_get_contents($root.'/includes/class-mad4b-scp-content-readiness-alerts.php');
$coverage=file_get_contents($root.'/includes/class-mad4b-scp-browser-context-coverage.php');
if(!is_string($trait)||!is_string($facade)||!is_string($coverage))throw new RuntimeException('browser impact source unavailable');
$required=[
    'public static function browser_impact_candidates($id, $cursor=0, $limit=100):array',
    "if(!current_user_can('manage_options'))",
    'static $request_snapshots=[]',
    "array_slice(\$snapshot['all_pages'],\$cursor,\$limit)",
    "'elementor_display_conditions_not_verified'",
    "'blockers'=>\$blockers",
    'discover_rendered_template_consumers',
];
if(!is_string($cacheReceipts)||strpos($cacheReceipts,"for(\$offset=0;\$offset<\$impact['total'];\$offset+=250)")===false)throw new RuntimeException('cache receipt pagination invariant missing');
foreach(['MAD4B_SCP_Browser_Context_Coverage::record(',"if(\$batch['scope_digest']!==\$impact['scope_digest']"] as $token)if(strpos($cacheReceipts,$token)===false)throw new RuntimeException('cache receipt invariant missing: '.$token);
foreach($required as $token)if(strpos($trait,$token)===false)throw new RuntimeException('missing browser impact invariant: '.$token);
foreach(["require_once __DIR__.'/trait-mad4b-scp-content-readiness-browser-impact.php';",'use MAD4B_SCP_Content_Readiness_Browser_Impact_Trait;'] as $token)if(strpos($facade,$token)===false)throw new RuntimeException('facade composition invariant missing');
foreach(["(\$item['scope_digest']??null)!==\$scope"] as $token)if(strpos($coverage,$token)===false)throw new RuntimeException('coverage binding invariant missing');
if(strpos($cacheReceipts,'MAD4B_SCP_Browser_Context_Coverage::page_covered(')===false)throw new RuntimeException('cache receipt coverage call missing');
echo "browser-impact-inventory-contract: PASS (".count($required)." source invariants)".PHP_EOL;
