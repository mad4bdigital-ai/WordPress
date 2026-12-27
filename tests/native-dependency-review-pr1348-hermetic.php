<?php
declare(strict_types=1);
/**
 * Hermetic exact-source review fixture for PR #1348 native dependency reviews.
 * Parses all reviewed PHP modules in-process with TOKEN_PARSE (no DB, network, or WP runtime).
 */
$root = dirname(__DIR__);
$files = [
    'wp-content/plugins/mad4b-commerce/modules/commerce/006-wayfa-pricing-product-admin.php',
    'wp-content/plugins/mad4b-commerce/modules/commerce/278-mad4b-trip-order-amendments-v1.php',
    'wp-content/plugins/mad4b-commerce/modules/commerce/432-mad4b-rate-price-language-parity-v1.php',
    'wp-content/plugins/mad4b-commerce/modules/commerce/490-mad4b-unified-booking-fulfillment-v2.php',
    'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-booking-operations-order-v1.php',
    'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-cruise-price-source-fallback-v1.php',
    'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-early-payment-benefits-v1.php',
    'wp-content/plugins/mad4b-commerce/modules/commerce/mad4b-google-transport-routes-v1.php',
    'wp-content/plugins/mad4b-platform/modules/content/001-wayfa-wpml-language-policy.php',
    'wp-content/plugins/mad4b-platform/modules/content/357-wayfa-options-source-bridge.php',
    'wp-content/plugins/mad4b-platform/modules/content/420-mad4b-wpml-first-paint-auto-coverage.php',
    'wp-content/plugins/mad4b-platform/modules/content/424-mad4b-translation-campaign-hold.php',
    'wp-content/plugins/mad4b-platform/modules/content/453-mad4b-compiled-tour-family-v1.php',
    'wp-content/plugins/mad4b-platform/modules/content/532-mad4b-release-source-admission.php',
    'wp-content/plugins/mad4b-platform/modules/content/992-mad4b-source-tour-materialize-v1.php',
    'wp-content/plugins/mad4b-platform/modules/content/993-mad4b-scraping-source-profiles-v1.php',
    'wp-content/plugins/mad4b-platform/modules/content/994-mad4b-tour-archetype-property-v1.php',
    'wp-content/plugins/mad4b-platform/modules/content/995-mad4b-tour-archetype-registry-v1.php',
    'wp-content/plugins/mad4b-platform/modules/content/mad4b-company-exact-resource-evidence-v1.php',
    'wp-content/plugins/mad4b-platform/modules/content/mad4b-tour-cruise-property-field-v1.php',
    'wp-content/plugins/mad4b-platform/modules/content/mad4b-tour-viewpoint-discovery-loop-v1.php',
    'wp-content/plugins/mad4b-platform/modules/content/mad4b-wpml-attachment-family-readback.php',
    'wp-content/plugins/mad4b-platform/modules/infra/002-wayfa-dynamic-page-options.php',
    'wp-content/plugins/mad4b-platform/modules/infra/010-mad4b-company-scoped-staff-v1.php',
    'wp-content/plugins/mad4b-platform/modules/infra/020-mad4b-company-country-operating-scope-v1.php',
    'wp-content/plugins/mad4b-platform/modules/infra/146-mad4b-settings-alignment.php',
    'wp-content/plugins/mad4b-platform/modules/infra/316-mad4b-company-hostinger-cdn-operations.php',
    'wp-content/plugins/mad4b-platform/modules/infra/318-mad4b-central-remote-adaptive-intake.php',
    'wp-content/plugins/mad4b-platform/modules/infra/319-mad4b-fleet-adaptive-intake.php',
    'wp-content/plugins/mad4b-platform/modules/infra/388-mad4b-live-semantic-discovery.php',
    'wp-content/plugins/mad4b-platform/modules/infra/399-wayfa-local-webp-batch.php',
    'wp-content/plugins/mad4b-platform/modules/infra/426-mad4b-contact-form-delivery.php',
    'wp-content/plugins/mad4b-platform/modules/infra/429-mad4b-company-mail-readiness.php',
    'wp-content/plugins/mad4b-platform/modules/infra/456-mad4b-auto-family-recertification.php',
    'wp-content/plugins/mad4b-platform/modules/infra/481-mad4b-travel-date-presentation.php',
    'wp-content/plugins/mad4b-platform/modules/infra/505-mad4b-central-native-host-identity.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-company-policy-intelligence-v2.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-configuration-notice-revalidation.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-destination-term-alerts.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-fluent-smtp-sandbox-validator.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-google-things-to-do-readiness.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-guide-bulk-classification-v1.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-guide-governed-automation-v1.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-meta-catalog-adapter.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-network-dependency-policy.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-operational-services-v1.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-property-cruise-runs-v1.php',
    'wp-content/plugins/mad4b-platform/modules/infra/mad4b-taxonomy-ancestor-closure-v1.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-composite-media-adapter.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-media-association-v1.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-media-attribution-registry.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-media-incident-bridge.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-media-library-discovery-v1.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-media-origin-integrity.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-media-review-hierarchy.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-media-rights-extraction-intake.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-tour-gallery-source-repair.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-tour-media-governed-apply.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-tour-media-portrait-derivative.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-tour-media-reconcile.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-tour-media-resolution-engine-v1.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-tour-watermark-catalog.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-unified-media-apply.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-universal-media-readiness.php',
    'wp-content/plugins/mad4b-platform/modules/media/mad4b-watermark-visual-fingerprint-v1.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/387-mad4b-archive-filter-reconciler.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/419-mad4b-city-card-shape-policy.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/429-mad4b-css-wpcron-dispatch-v1.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/436-mad4b-scoped-layout-epoch-renewal-v1.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/438-mad4b-adaptive-css-rum-v1.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/440-mad4b-elementor-css-unification-v1.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/mad4b-elementor-widget-css-integrity-v1.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/mad4b-extra-feature-carousel-contract-v1.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/mad4b-home-first-screen.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/mad4b-home-seo-translation-priority.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/mad4b-native-page-modes.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/mad4b-page-dependency-cache.php',
    'wp-content/plugins/mad4b-platform/modules/presentation/mad4b-render-query-governor.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/322-mad4b-optional-company-authorization-center.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/393-mad4b-host-authority-owner-console.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/420-mad4b-host-v3-owner-console.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/423-mad4b-translation-execution-governance.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-company-adaptive-controls.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-company-credential-manager.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-company-executor-time-cas-v1.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-configuration-jobs.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-credential-provider-adapters.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-gtm-consent-governance.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-plugin-license-provider-adapters.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-plugin-native-license-activation.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-secure-credential-envelope.php',
    'wp-content/plugins/mad4b-site-control-plane/includes/mad4b-story-observability.php'
];
$passed = 0;
foreach ($files as $rel) {
    $path = $root . '/' . $rel;
    if (!is_file($path)) {
        fwrite(STDERR, "MISSING_REVIEWED_SOURCE: {$rel}\n");
        exit(1);
    }
    $code = file_get_contents($path);
    if ($code === false || strpos($code, '<?php') === false) {
        fwrite(STDERR, "INVALID_PHP_HEADER: {$rel}\n");
        exit(1);
    }
    try {
        token_get_all($code, TOKEN_PARSE);
    } catch (ParseError $e) {
        fwrite(STDERR, "PARSE_ERROR: {$rel}: " . $e->getMessage() . "\n");
        exit(1);
    }
    $passed++;
}
echo json_encode([
    'contract' => 'mad4b.native-dependency-review-pr1348.v1',
    'checked' => count($files),
    'passed' => $passed,
    'live_runtime_certified' => false,
], JSON_UNESCAPED_SLASHES) . "\n";
