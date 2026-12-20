<?php
define('MAD4B_TERMMETA_SYNC_HERMETIC', true);
require_once dirname(__DIR__) . '/wp-content/plugins/mad4b-tenant-sync/includes/class-mad4b-fleet-termmeta-sync-v1.php';
$n = 0;
function ok($a, $e, string $l): void { global $n; if ($a !== $e) { fwrite(STDERR, "FAIL $l\n"); exit(1); } $n++; }
ok(Mad4b_Fleet_Termmeta_Sync_V1::classify_meta_key('mad4b_term_faq_items'), 'faq', 'faq');
ok(Mad4b_Fleet_Termmeta_Sync_V1::classify_meta_key('mad4b_geo_city_source_v1'), 'geo', 'geo');
ok(Mad4b_Fleet_Termmeta_Sync_V1::classify_meta_key('mad4b_vehicle_dispatch_mode'), 'vehicle', 'veh-disp');
ok(Mad4b_Fleet_Termmeta_Sync_V1::classify_meta_key('mad4b_vehicle_cost_base_usd'), 'vehicle', 'veh-cost');
ok(Mad4b_Fleet_Termmeta_Sync_V1::classify_meta_key('tour_types_image'), 'media', 'media-tour-types');
ok(Mad4b_Fleet_Termmeta_Sync_V1::classify_meta_key('featured_image'), 'media', 'media-featured');
ok(Mad4b_Fleet_Termmeta_Sync_V1::classify_meta_key('thumbnail_id'), 'media', 'media-thumb');
ok(Mad4b_Fleet_Termmeta_Sync_V1::extract_media_descriptor('https://tours.dev.mad4b.com/wp-content/uploads/2026/01/Assouan-Dahabiya-Nile-Cruise.webp'), ['rel' => '2026/01/Assouan-Dahabiya-Nile-Cruise.webp', 'basename' => 'Assouan-Dahabiya-Nile-Cruise.webp'], 'media-desc');
ok(Mad4b_Fleet_Termmeta_Sync_V1::classify_meta_key('mad4b_pricing_policy_ids'), null, 'skip-pol');
ok(Mad4b_Fleet_Termmeta_Sync_V1::is_excluded_qa_slug('qa-hybrid-policy-scope-40df43db'), true, 'qa-excl');
ok(Mad4b_Fleet_Termmeta_Sync_V1::is_excluded_qa_slug('cairo-city'), false, 'cairo-ok');
ok(Mad4b_Fleet_Termmeta_Sync_V1::normalize_groups(['faq', 'bad', 'GEO', 'MEDIA', 'faq']), ['faq', 'geo', 'media'], 'norm');
$map = [
    'wp-content/plugins/mad4b-experience/includes/class-mad4b-smart-tour-recommendations-v1.php' => ['WP_CLI::add_command', 'register_rest_route', 'wp_register_ability', 'mad4b/tour-recommendations-preview'],
    'wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-critical-plugin-health-guard-v1.php' => ['WP_CLI::add_command', 'register_rest_route', 'wp_register_ability', 'mad4b/plugin-health-audit'],
    'wp-content/plugins/mad4b-tenant-sync/includes/class-mad4b-fleet-termmeta-sync-v1.php' => ['WP_CLI::add_command', 'register_rest_route', 'wp_register_ability', 'mad4b/termmeta-sync-audit', 'mad4b/termmeta-sync-export', 'mad4b/termmeta-sync-apply'],
];
foreach ($map as $f => $toks) {
    $src = (string) file_get_contents(dirname(__DIR__) . '/' . $f);
    foreach ($toks as $t) ok(strpos($src, $t) !== false, true, "$f:$t");
}
echo "PASS: mad4b-fleet-termmeta-sync-hermetic ({$n}/{$n} assertions passed)\n";
