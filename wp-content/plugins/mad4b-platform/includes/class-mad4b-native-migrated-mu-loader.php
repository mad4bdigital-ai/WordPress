<?php
/**
 * MAD4B Explicit Single-Owner Module Registry (mad4b-platform).
 * Loads all 205 canonical domain modules directly (no migrated-mu/, no glob()).
 */
defined('ABSPATH') || exit;

if (!function_exists('mad4b_boot_native_modules_platform')) {
    function mad4b_boot_native_modules_platform(string $plugin_dir): array {
        if (!defined('WP_CONTENT_DIR') || !function_exists('add_filter') || !function_exists('add_action')) {
            return [];
        }
        $modules = [
        'modules/content/001-wayfa-wpml-language-policy.php',
        'modules/content/015-mad4b-company-content-hub-overview-v1.php',
        'modules/content/016-mad4b-company-content-job-draft-v1.php',
        'modules/content/126-primary-tour-query-context.php',
        'modules/content/357-wayfa-options-source-bridge.php',
        'modules/content/358-wayfa-rankmath-wpml-blog-fields.php',
        'modules/content/403-wayfa-tour-first-paint.php',
        'modules/content/420-mad4b-wpml-first-paint-auto-coverage.php',
        'modules/content/424-mad4b-translation-campaign-hold.php',
        'modules/content/453-mad4b-compiled-tour-family-v1.php',
        'modules/content/532-mad4b-release-source-admission.php',
        'modules/content/992-mad4b-source-tour-materialize-v1.php',
        'modules/content/993-mad4b-scraping-source-profiles-v1.php',
        'modules/content/994-mad4b-tour-archetype-property-v1.php',
        'modules/content/995-mad4b-tour-archetype-registry-v1.php',
        'modules/content/mad4b-email-destination-discovery-v1.php',
        'modules/content/mad4b-central-help-center-import-route-guard.php',
        'modules/content/mad4b-company-exact-resource-evidence-v1.php',
        'modules/content/mad4b-destination-contents-widget.php',
        'modules/content/mad4b-tour-cruise-property-field-v1.php',
        'modules/content/mad4b-tour-destination-structured-data.php',
        'modules/content/mad4b-tour-share-dropbar-first-paint.php',
        'modules/content/mad4b-tour-viewpoint-discovery-loop-v1.php',
        'modules/content/mad4b-wpml-attachment-family-readback.php',
        'modules/infra/00-0-mad4b-runtime-router.php',
        'modules/infra/000-mad4b-dfsb-edge-attested.php',
        'modules/infra/000-mad4b-native-mail.php',
        'modules/infra/000-mad4b-redis-flush-provenance.php',
        'modules/infra/000-mad4b-visitor-state-fast-bootstrap.php',
        'modules/infra/000-mad4b-wayfa-disable-document-speculation.php',
        'modules/infra/001-mad4b-service-tenant-boundary-v1.php',
        'modules/infra/002-wayfa-dynamic-page-options.php',
        'modules/infra/003-wayfa-service-channel-policy.php',
        'modules/infra/005-wayfa-destination-activation.php',
        'modules/infra/009-mad4b-company-workspaces-v1.php',
        'modules/infra/010-mad4b-company-scoped-staff-v1.php',
        'modules/infra/012-mad4b-admin-surface-registry-v1.php',
        'modules/infra/014-mad4b-fluent-forms-scoped-menus-v1.php',
        'modules/infra/020-mad4b-company-country-operating-scope-v1.php',
        'modules/infra/041-mad4b-company-home-sections-v1.php',
        'modules/infra/090-wayfa-presentation-service-policy.php',
        'modules/infra/091-mad4b-shortcode-presentation-compat.php',
        'modules/infra/091-wayfa-shortcode-presentation.php',
        'modules/infra/092-wayfa-home-destinations-fallback.php',
        'modules/infra/146-mad4b-settings-alignment.php',
        'modules/infra/179-wayfa-program-select-scope.php',
        'modules/infra/275-mad4b-native-scheduling-runtime.php',
        'modules/infra/276-mad4b-native-signed-schedule-bridge.php',
        'modules/infra/316-mad4b-company-hostinger-cdn-operations.php',
        'modules/infra/318-mad4b-central-remote-adaptive-intake.php',
        'modules/infra/319-mad4b-fleet-adaptive-intake.php',
        'modules/infra/321-mad4b-central-preferred-route.php',
        'modules/infra/354-company-location-term-tools.php',
        'modules/infra/356-mad4b-brand-pattern-library.php',
        'modules/infra/359-wayfa-about-design.php',
        'modules/infra/388-mad4b-live-semantic-discovery.php',
        'modules/infra/391-jetengine-carousel-unique-slides.php',
        'modules/infra/392-wayfa-mobile-language-destinations.php',
        'modules/infra/393-wayfa-dynamic-visibility.php',
        'modules/infra/394-wayfa-brand-why-us-svg.php',
        'modules/infra/398-wayfa-no-quic-runtime.php',
        'modules/infra/399-wayfa-local-webp-batch.php',
        'modules/infra/407-mad4b-lsc-asset-coherence.php',
        'modules/infra/410-mad4b-original318-v3-readback.php',
        'modules/infra/410-mad4b-recovery-brand-export.php',
        'modules/infra/417-mad4b-public-cookie-contract.php',
        'modules/infra/418-mad4b-backup-option-autoload.php',
        'modules/infra/419-mad4b-wayfa-destination-unified-presentation.php',
        'modules/infra/426-mad4b-contact-form-delivery.php',
        'modules/infra/427-mad4b-admin-notification-recipients.php',
        'modules/infra/429-mad4b-company-mail-readiness.php',
        'modules/infra/431-mad4b-contact-premium-fields.php',
        'modules/infra/431-mad4b-wayfa-private-signed-home-fastcgi.php',
        'modules/infra/433-mad4b-cart-island-v1.php',
        'modules/infra/446-mad4b-dropdown-ux-parity.php',
        'modules/infra/447-mad4b-navigation-native-ssr-guard.php',
        'modules/infra/454-mad4b-mixed-family-public-islands.php',
        'modules/infra/455-mad4b-auto-public-family-certifier.php',
        'modules/infra/456-mad4b-auto-family-recertification.php',
        'modules/infra/480-mad4b-shared-last-minute.php',
        'modules/infra/481-mad4b-travel-date-presentation.php',
        'modules/infra/502-mad4b-production-identity-quickstart.php',
        'modules/infra/505-mad4b-central-native-host-identity.php',
        'modules/infra/529-mad4b-unified-execution-plan.php',
        'modules/infra/530-mad4b-scoped-build-verification.php',
        'modules/infra/class-mad4b-original318-host-v3-reader.php',
        'modules/infra/company-settings-navigator.php',
        'modules/infra/mad4b-ai-grant-rest-review.php',
        'modules/infra/mad4b-browser-journey-v1.php',
        'modules/infra/mad4b-checkout-wp-deps-exclusions.php',
        'modules/infra/mad4b-company-browser-html-policy.php',
        'modules/infra/mad4b-company-email-experience-bridge-v1.php',
        'modules/infra/mad4b-company-legal-documents.php',
        'modules/infra/mad4b-company-policy-intelligence-v2.php',
        'modules/infra/mad4b-company-reconcile-target-evidence-v1.php',
        'modules/infra/mad4b-configuration-fleet.php',
        'modules/infra/mad4b-configuration-notice-revalidation.php',
        'modules/infra/mad4b-cruise-program-composer-v1.php',
        'modules/infra/mad4b-cruise-program-resolver-v1.php',
        'modules/infra/mad4b-destination-term-alerts.php',
        'modules/infra/mad4b-destination-term-save-preflight.php',
        'modules/infra/mad4b-extra-quick-preview-v1.php',
        'modules/infra/mad4b-fluent-smtp-sandbox-validator.php',
        'modules/infra/mad4b-google-things-to-do-readiness.php',
        'modules/infra/mad4b-guide-bulk-classification-v1.php',
        'modules/infra/mad4b-guide-governed-automation-v1.php',
        'modules/infra/mad4b-guide-jetengine-inner-v1.php',
        'modules/infra/mad4b-home-reviews-native-visibility.php',
        'modules/infra/mad4b-jet-editor-draft-selector-v1.php',
        'modules/infra/mad4b-jetengine-workspace-shell-v1.php',
        'modules/infra/mad4b-jetsearch-chosen-semantics.php',
        'modules/infra/mad4b-legacy-attachment-lookup-memo.php',
        'modules/infra/mad4b-meta-catalog-adapter.php',
        'modules/infra/mad4b-network-dependency-policy.php',
        'modules/infra/mad4b-nile-program-first-editor-v1.php',
        'modules/infra/mad4b-operational-services-v1.php',
        'modules/infra/mad4b-options-live-readback-v1.php',
        'modules/infra/mad4b-pdf-vehicle-capacity-policy-v1.php',
        'modules/infra/mad4b-property-cruise-runs-v1.php',
        'modules/infra/mad4b-safe-public-html-purge-v1.php',
        'modules/infra/mad4b-service-activation-live-readback-v1.php',
        'modules/infra/mad4b-service-public-entry-guard-v1.php',
        'modules/infra/mad4b-site-local-cron-runtime-v1.php',
        'modules/infra/mad4b-small-static-home-styles.php',
        'modules/infra/mad4b-structural-first-paint.php',
        'modules/infra/mad4b-taxonomy-ancestor-closure-v1.php',
        'modules/infra/mad4b-tenant-presentation-adapter-loader-v1.php',
        'modules/infra/mad4b-tour60623-operations-board-v1.php',
        'modules/infra/mad4b-wayfa-public-cookie-vary.php',
        'modules/infra/mad4b-wp-all-data-exchange-addon-v1.php',
        'modules/infra/mad4b-wp-cron-callback-observer-v1.php',
        'modules/media/400-wayfa-above-fold-images.php',
        'modules/media/425-mad4b-uael-gallery-viewport-init.php',
        'modules/media/mad4b-adaptive-media.php',
        'modules/media/mad4b-composite-media-adapter.php',
        'modules/media/mad4b-composite-media-patch.php',
        'modules/media/mad4b-home-image-eligibility.php',
        'modules/media/mad4b-media-association-v1.php',
        'modules/media/mad4b-media-attribution-registry.php',
        'modules/media/mad4b-media-incident-bridge.php',
        'modules/media/mad4b-media-library-discovery-v1.php',
        'modules/media/mad4b-media-origin-integrity.php',
        'modules/media/mad4b-media-review-hierarchy.php',
        'modules/media/mad4b-media-rights-extraction-intake.php',
        'modules/media/mad4b-responsive-media-on-demand-v1.php',
        'modules/media/mad4b-tour-gallery-source-repair.php',
        'modules/media/mad4b-tour-media-governed-apply.php',
        'modules/media/mad4b-tour-media-portrait-derivative.php',
        'modules/media/mad4b-tour-media-reconcile.php',
        'modules/media/mad4b-tour-media-resolution-engine-v1.php',
        'modules/media/mad4b-tour-watermark-catalog.php',
        'modules/media/mad4b-unified-media-apply.php',
        'modules/media/mad4b-universal-media-readiness.php',
        'modules/media/mad4b-watermark-visual-fingerprint-v1.php',
        'modules/presentation/004-wayfa-service-visibility-elementor.php',
        'modules/presentation/215-mad4b-wpml-native-term-filter-lifecycle.php',
        'modules/presentation/356-wayfa-presentation-css.php',
        'modules/presentation/360-wayfa-rankmath-primary-archives.php',
        'modules/presentation/387-mad4b-archive-filter-reconciler.php',
        'modules/presentation/391-wayfa-seo-hubs.php',
        'modules/presentation/401-wayfa-elementor-css-fingerprint.php',
        'modules/presentation/402-wayfa-header-logo-delivery.php',
        'modules/presentation/404-wayfa-astra-scroll-raf.php',
        'modules/presentation/407-mad4b-elementor-sticky-lifecycle-guard.php',
        'modules/presentation/416-mad4b-destination-cards.php',
        'modules/presentation/417-mad4b-native-navigation-compat.php',
        'modules/presentation/419-mad4b-city-card-shape-policy.php',
        'modules/presentation/423-mad4b-private-mobile-css-family.php',
        'modules/presentation/424-mad4b-private-html-css-bundler-v1.php',
        'modules/presentation/427-mad4b-public-archive-css-source-v1.php',
        'modules/presentation/428-mad4b-public-destination-css-source-v1.php',
        'modules/presentation/429-mad4b-css-wpcron-dispatch-v1.php',
        'modules/presentation/429-mad4b-signed-home-destination-card-cache-v1.php',
        'modules/presentation/434-mad4b-jet-query-market-cache-v1.php',
        'modules/presentation/435-mad4b-source-verified-home-term-cards-v1.php',
        'modules/presentation/435-mad4b-wayfa-public-jet-term-response-cache.php',
        'modules/presentation/436-mad4b-private-session-critical-css-v1.php',
        'modules/presentation/436-mad4b-scoped-layout-epoch-renewal-v1.php',
        'modules/presentation/438-mad4b-adaptive-css-rum-v1.php',
        'modules/presentation/440-mad4b-elementor-css-unification-v1.php',
        'modules/presentation/445-mad4b-below-fold-lazy-grids-skeleton.php',
        'modules/presentation/migrated-mu/449-mad4b-native-nav-fragment-cache.php',
        'modules/presentation/migrated-mu/mad4b-single-tour-government-order.php',
        'modules/presentation/452-mad4b-jetengine-term-css-isolation.php',
        'modules/presentation/mad4b-css-demand-gate.php',
        'modules/presentation/mad4b-destination-card-readiness.php',
        'modules/presentation/mad4b-elementor-display-conditions-gate.php',
        'modules/presentation/mad4b-elementor-widget-css-integrity-v1.php',
        'modules/presentation/mad4b-extra-feature-carousel-contract-v1.php',
        'modules/presentation/mad4b-general-public-page-origin-cache.php',
        'modules/presentation/mad4b-home-first-screen.php',
        'modules/presentation/mad4b-home-seo-translation-priority.php',
        'modules/presentation/mad4b-home-tours-only-filter.php',
        'modules/presentation/mad4b-host-performance-readback.php',
        'modules/presentation/mad4b-jetblog-mobile-lazy-canary.php',
        'modules/presentation/mad4b-mobile-css-async-inline.php',
        'modules/presentation/mad4b-mobile-css-combine-canary.php',
        'modules/presentation/mad4b-mobile-external-css-async.php',
        'modules/presentation/mad4b-native-page-modes.php',
        'modules/presentation/mad4b-navigation-lazy-listings.php',
        'modules/presentation/mad4b-page-dependency-cache.php',
        'modules/presentation/mad4b-render-query-governor.php',
        'modules/presentation/mad4b-scenic-card-modes-v1.php',
        'modules/presentation/mad4b-secondary-listing-lazy.php',
        'modules/presentation/mad4b-tour-optional-sections-lazy.php',
        'modules/presentation/mad4b-wayfa-public-html-cache.php',
        'modules/presentation/wayfa-home-attraction-card-cache.php'
        ];
        $active = [];
        foreach (get_included_files() as $included) {
            $active[basename($included)] = $included;
        }
        $loaded = [];
        foreach ($modules as $rel) {
            $file = rtrim($plugin_dir, '/') . '/' . $rel;
            if (!is_file($file) || !is_readable($file)) {
                $GLOBALS['mad4b_native_module_missing'][] = 'mad4b-platform/' . $rel;
                continue;
            }
            $real = realpath($file) ?: $file;
            if (isset($active[basename($file)]) && $active[basename($file)] !== $real
                && (strpos($active[basename($file)], '/mu-plugins/') !== false
                    || strpos($active[basename($file)], '/migrated-mu/') !== false)) {
                $GLOBALS['mad4b_native_module_shadowed'][] = 'mad4b-platform/' . $rel;
                continue;
            }
            if (isset($GLOBALS['mad4b_native_module_paths'][$real])) {
                continue;
            }
            $src = @file_get_contents($file);
            if (is_string($src)) {
                if (preg_match_all('/^\s*(?:final\s+|abstract\s+)?class\s+([A-Za-z_][A-Za-z0-9_]*)\b/m', $src, $cm)) {
                    $dup = false;
                    foreach ($cm[1] as $cn) { if (class_exists($cn, false)) { $dup = true; break; } }
                    if ($dup) { $GLOBALS['mad4b_native_module_shadowed'][] = 'mad4b-platform/' . $rel; continue; }
                }
                if (preg_match_all('/^\s*function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/m', $src, $fm)) {
                    $dup = false;
                    foreach ($fm[1] as $fnm) { if (function_exists($fnm)) { $dup = true; break; } }
                    if ($dup) { $GLOBALS['mad4b_native_module_shadowed'][] = 'mad4b-platform/' . $rel; continue; }
                }
            }
            $GLOBALS['mad4b_native_module_paths'][$real] = 'mad4b-platform';
            require_once $file;
            $loaded[] = $rel;
        }
        $GLOBALS['mad4b_native_module_registry']['mad4b-platform'] = array_values(array_unique(array_merge(
            $GLOBALS['mad4b_native_module_registry']['mad4b-platform'] ?? [], $loaded
        )));
        return $loaded;
    }
}
mad4b_boot_native_modules_platform(dirname(__DIR__));
