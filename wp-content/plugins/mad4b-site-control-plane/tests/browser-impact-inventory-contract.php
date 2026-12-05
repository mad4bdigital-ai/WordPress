<?php
/** Source contract for the bounded, non-authorizing browser impact inventory. */
$root=dirname(__DIR__);
$trait=file_get_contents($root.'/includes/trait-mad4b-scp-content-readiness-browser-impact.php');
$facade=file_get_contents($root.'/includes/class-mad4b-scp-content-readiness-alerts.php');
$receipts=file_get_contents($root.'/includes/trait-mad4b-scp-content-readiness-cache-receipts.php');
$coverage=file_get_contents($root.'/includes/class-mad4b-scp-browser-context-coverage.php');
if(!is_string($trait)||!is_string($facade)||!is_string($coverage)||!is_string($receipts))throw new RuntimeException('browser impact source unavailable');
$required=[
    'public static function browser_impact_candidates($id, $cursor=0, $limit=100):array',
    "if(!current_user_can('manage_options'))",
    'static $request_snapshots=[]',
    "array_slice(\$snapshot['all_pages'],\$cursor,\$limit)",
    "'elementor_display_conditions_not_verified'",
    "'blockers'=>\$blockers",
    'discover_rendered_template_consumers',
];
$receipt_required=[
    'for($offset=0;$offset<$impact[\'total\'];$offset+=250)',
    'MAD4B_SCP_Browser_Context_Coverage::record(',
    'MAD4B_SCP_Browser_Context_Coverage::page_covered(',
    "if(\$batch['scope_digest']!==\$impact['scope_digest']",
];
foreach($receipt_required as $token)if(strpos($receipts,$token)===false)throw new RuntimeException('missing browser receipt invariant: '.$token);
foreach($required as $token)if(strpos($trait,$token)===false)throw new RuntimeException('missing browser impact invariant: '.$token);
foreach(["require_once __DIR__.'/trait-mad4b-scp-content-readiness-browser-impact.php';",'use MAD4B_SCP_Content_Readiness_Browser_Impact_Trait;',"require_once __DIR__.'/trait-mad4b-scp-content-readiness-cache-receipts.php';",'use MAD4B_SCP_Content_Readiness_Cache_Receipts_Trait;'] as $token)if(strpos($facade,$token)===false)throw new RuntimeException('facade composition invariant missing');
foreach(["(\$item['scope_digest']??null)!==\$scope"] as $token)if(strpos($coverage,$token)===false)throw new RuntimeException('coverage binding invariant missing');
echo "browser-impact-inventory-contract: PASS (".(count($required)+count($receipt_required))." source invariants)".PHP_EOL;
