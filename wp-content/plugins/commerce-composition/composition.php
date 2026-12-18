<?php
/**
 * Plugin Name: Commerce Composition
 * Description: Channel-aware, policy-driven product and package composition. No product or order replacement.
 * Version: 0.16.15
 * Requires PHP: 8.1
 */
defined('ABSPATH') || exit;
// Native accommodation owner: retain the historical MU dependency order.
// Load only after plugins_loaded so shared-product adapters are available.
add_action('plugins_loaded', static function (): void {
    if (class_exists('MAD4B_Accommodation_Policy_Component', false)) return;
    $root = WPMU_PLUGIN_DIR . '/shared-product-core/';
    foreach ([
        'shared_product_tour_context' => 'pricing/strategy-registry.php',
        'shared_product_rate_related_options' => 'adapters/tour-rate-related-options.php',
    ] as $symbol => $relative) {
        if (function_exists($symbol)) continue;
        $path = $root . $relative;
        if (!is_file($path) || !is_readable($path)) return;
        require_once $path;
    }
    $component = __DIR__ . '/includes/AccommodationPolicyComponent.php';
    if (is_file($component) && is_readable($component)) require_once $component;
}, 25);
require_once __DIR__ . '/includes/Channels.php';
require_once __DIR__ . '/includes/Classification.php';
require_once __DIR__ . '/includes/SourceClassifier.php';
require_once __DIR__ . '/includes/RateProvenance.php';
require_once __DIR__ . '/includes/RelationProvenance.php';
require_once __DIR__ . '/includes/FormRouter.php';
require_once __DIR__ . '/includes/FormIntent.php';
require_once __DIR__ . '/includes/SubmissionProvenance.php';
require_once __DIR__ . '/includes/PolicyStore.php';
require_once __DIR__ . '/includes/Admin.php';
require_once __DIR__ . '/includes/Api.php';
require_once __DIR__ . '/includes/FluentBinding.php';
require_once __DIR__ . '/includes/BindingStore.php';
require_once __DIR__ . '/includes/RequestBasket.php';
require_once __DIR__ . '/includes/ClaimLedger.php';
require_once __DIR__ . '/includes/RequestCheckout.php';
require_once __DIR__ . '/includes/RequestReview.php';
require_once __DIR__ . '/includes/RequestSharingProjection.php';
require_once __DIR__ . '/includes/IntakeModePolicy.php';
require_once __DIR__ . '/includes/IntakeCaseRegistry.php';
require_once __DIR__ . '/includes/IntakeCaseApi.php';
require_once __DIR__ . '/includes/IntakeOrderDraft.php';
require_once __DIR__ . '/includes/ServiceProductIdentity.php';
require_once __DIR__ . '/includes/TourRateEligibility.php';
require_once __DIR__ . '/includes/TourRateResolution.php';
require_once __DIR__ . '/includes/RequestReviewApi.php';
require_once __DIR__ . '/includes/RequestContactEvidence.php';
require_once __DIR__ . '/includes/RequestSupplierReadiness.php';
require_once __DIR__ . '/includes/RequestReviewAdmin.php';
require_once __DIR__ . '/includes/InquiryQualification.php';
require_once __DIR__ . '/includes/LifecycleReadiness.php';
require_once __DIR__ . '/includes/CompanyManagementRest.php';
require_once __DIR__ . '/includes/CommerceEngineInspector.php';
require_once __DIR__ . '/includes/CommerceEngineDashboard.php';
require_once __DIR__ . '/includes/CompanyCommercePolicy.php';
require_once __DIR__ . '/includes/CompanyCommercePolicyRest.php';
require_once __DIR__ . '/includes/CompanyPolicyLibraryRest.php';
require_once __DIR__ . '/includes/CommercialExecutionPreflight.php';
require_once __DIR__ . '/includes/CommercialQuotePlan.php';
require_once __DIR__ . '/includes/CommercialQuoteReadiness.php';
require_once __DIR__ . '/includes/CommercialQuoteEvidenceProbe.php';
require_once __DIR__ . '/includes/CommercialFinalQuoteLifecycle.php';
require_once __DIR__ . '/includes/NativeCptOrderItemIdentity.php';
require_once __DIR__ . '/includes/NativeOrderItemIdentityResolver.php';
require_once __DIR__ . '/includes/PropertyUnitSourceCertification.php';
require_once __DIR__ . '/includes/CommercialExternalChargeGate.php';
require_once __DIR__ . '/includes/CommerceTenantBindingAudit.php';
require_once __DIR__ . '/includes/FluentBoardsTaskBridge.php';
require_once __DIR__ . '/includes/RequestIntake.php';
require_once __DIR__ . '/includes/SubmissionContext.php';
require_once __DIR__ . '/includes/FluentCrmFeedBridge.php';
require_once __DIR__ . '/includes/MarketingConsentField.php';
require_once __DIR__ . '/includes/ConsentPolicySource.php';
require_once __DIR__ . '/includes/MarketingConsentTranslations.php';
require_once __DIR__ . '/includes/GuestConsentProof.php';
require_once __DIR__ . '/includes/WordPressMailTransport.php';
require_once __DIR__ . '/includes/GuestConsentConfirmPage.php';
require_once __DIR__ . '/includes/RequestCheckoutController.php';
require_once __DIR__ . '/includes/FluentSubmissionAdapter.php';
require_once __DIR__ . '/includes/RequestBasketView.php';
require_once __DIR__ . '/includes/ContactBridge.php';
require_once __DIR__ . '/includes/ContactBridgeUi.php';
require_once __DIR__ . '/includes/WorkflowActions.php';
require_once __DIR__ . '/includes/WorkflowApi.php';
require_once __DIR__ . '/includes/WorkflowJobs.php';
require_once __DIR__ . '/includes/WorkflowJobsApi.php';
require_once __DIR__ . '/includes/AutomationEvents.php';
require_once __DIR__ . '/includes/ContactBridgeAdmin.php';
require_once __DIR__ . '/includes/Composer.php';
require_once __DIR__ . '/includes/FormSchema.php';
require_once __DIR__ . '/includes/Integration.php';
register_activation_hook(__FILE__, [Commerce\Composition\ClaimLedger::class, 'install']);
register_activation_hook(__FILE__, [Commerce\Composition\RequestCheckout::class, 'install']);
register_activation_hook(__FILE__, [Commerce\Composition\RequestReview::class, 'install']);
register_activation_hook(__FILE__, [Commerce\Composition\InquiryQualification::class, 'install']);
register_activation_hook(__FILE__, [Commerce\Composition\IntakeCaseRegistry::class, 'install']);
register_activation_hook(__FILE__, [Commerce\Composition\FluentBoardsTaskBridge::class, 'install']);
register_activation_hook(__FILE__, [Commerce\Composition\ContactBridge::class, 'install']);
register_activation_hook(__FILE__, [Commerce\Composition\WorkflowJobs::class, 'install']);
register_activation_hook(__FILE__, [Commerce\Composition\SubmissionContext::class, 'install']);
register_activation_hook(__FILE__, [Commerce\Composition\GuestConsentProof::class, 'install']);
add_action('plugins_loaded', [Commerce\Composition\RequestCheckoutController::class, 'bootstrap'], 46);
add_action('plugins_loaded', [Commerce\Composition\Integration::class, 'bootstrap'], 40);
add_action('plugins_loaded', [Commerce\Composition\Api::class, 'bootstrap'], 42);
add_action('plugins_loaded', [Commerce\Composition\FluentBinding::class, 'bootstrap'], 43);
add_action('plugins_loaded', [Commerce\Composition\FluentSubmissionAdapter::class, 'bootstrap'], 44);
add_action('plugins_loaded', [Commerce\Composition\RequestBasketView::class, 'bootstrap'], 45);
add_action('plugins_loaded', [Commerce\Composition\ContactBridgeUi::class, 'bootstrap'], 47);
add_action('plugins_loaded', [Commerce\Composition\WorkflowApi::class, 'bootstrap'], 48);
add_action('plugins_loaded', [Commerce\Composition\WorkflowJobs::class, 'bootstrap'], 49);
add_action('plugins_loaded', [Commerce\Composition\WorkflowJobsApi::class, 'bootstrap'], 50);
add_action('plugins_loaded', [Commerce\Composition\RequestReviewApi::class, 'bootstrap'], 50);
add_action('plugins_loaded', [Commerce\Composition\LifecycleReadiness::class, 'bootstrap'], 51);
add_action('plugins_loaded', [Commerce\Composition\CompanyManagementRest::class, 'bootstrap'], 52);
add_action('plugins_loaded', [Commerce\Composition\CommerceEngineInspector::class, 'bootstrap'], 53);
add_action('plugins_loaded', [Commerce\Composition\CommerceEngineDashboard::class, 'bootstrap'], 54);
add_action('plugins_loaded', [Commerce\Composition\CompanyCommercePolicyRest::class, 'bootstrap'], 55);
add_action('plugins_loaded', [Commerce\Composition\CompanyPolicyLibraryRest::class, 'bootstrap'], 56);
add_action('plugins_loaded', [Commerce\Composition\CommercialExecutionPreflight::class, 'bootstrap'], 56);
add_action('plugins_loaded', [Commerce\Composition\CommercialQuotePlan::class, 'bootstrap'], 58);
add_action('plugins_loaded', [Commerce\Composition\CommercialQuoteReadiness::class, 'bootstrap'], 59);
add_action('plugins_loaded', [Commerce\Composition\CommercialQuoteEvidenceProbe::class, 'bootstrap'], 60);
add_action('plugins_loaded', [Commerce\Composition\CommercialFinalQuoteLifecycle::class, 'bootstrap'], 61);
add_action('plugins_loaded', [Commerce\Composition\NativeOrderItemIdentityResolver::class, 'bootstrap'], 62);
add_action('plugins_loaded', [Commerce\Composition\CommercialExternalChargeGate::class, 'bootstrap'], 63);
add_action('plugins_loaded', [Commerce\Composition\CommerceTenantBindingAudit::class, 'bootstrap'], 57);
add_action('plugins_loaded', [Commerce\Composition\IntakeCaseApi::class, 'bootstrap'], 50);
add_action('plugins_loaded', [Commerce\Composition\FluentBoardsTaskBridge::class, 'bootstrap'], 51);
add_action('plugins_loaded', [Commerce\Composition\AutomationEvents::class, 'bootstrap'], 51);
add_action('fluentform/submission_inserted', [Commerce\Composition\SubmissionContext::class, 'capture'], 80, 3);
add_action('plugins_loaded', [Commerce\Composition\FluentCrmFeedBridge::class, 'bootstrap'], 52);
add_action('plugins_loaded', [Commerce\Composition\MarketingConsentTranslations::class, 'bootstrap'], 53);
add_action('plugins_loaded', [Commerce\Composition\GuestConsentProof::class, 'bootstrap'], 54);
add_action('plugins_loaded', [Commerce\Composition\WordPressMailTransport::class, 'bootstrap'], 55);
add_action('plugins_loaded', [Commerce\Composition\GuestConsentConfirmPage::class, 'bootstrap'], 56);
if (is_admin()) add_action('plugins_loaded', [Commerce\Composition\Admin::class, 'bootstrap'], 45);
if (is_admin()) add_action('plugins_loaded', [Commerce\Composition\ContactBridgeAdmin::class, 'bootstrap'], 49);
if (is_admin()) add_action('plugins_loaded', [Commerce\Composition\RequestReviewAdmin::class, 'bootstrap'], 50);
// Restore existing source-owned request providers without replacing certified execution providers.
require_once __DIR__ . '/includes/CompanyPolicyLibrary.php';
require_once __DIR__ . '/includes/RequestAdvancePayments.php';
add_action('plugins_loaded', [Commerce\Composition\RequestAdvancePayments::class, 'bootstrap'], 58);
require_once __DIR__ . '/includes/RequestAdvanceAccounting.php';
require_once __DIR__ . '/includes/RequestLifecycle.php';
add_action('plugins_loaded', [Commerce\Composition\RequestLifecycle::class, 'bootstrap'], 59);
require_once __DIR__ . '/includes/SingleFluentPaymentRouter.php';
add_action('plugins_loaded', [Commerce\Composition\SingleFluentPaymentRouter::class, 'boot'], 60);
