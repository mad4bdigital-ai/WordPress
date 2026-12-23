<?php
/**
 * Plugin Name: Booking Experience
 * Description: Cross-environment Inquiry/Booking form presentation and configurable advance-payment previews. Never creates payment, booking or cart mutation.
 * Version: 0.7.17
 * Requires PHP: 8.1
 * License: Proprietary
 */
if (!defined('ABSPATH')) exit;
if (version_compare(PHP_VERSION,'8.1','<')) return;
require_once __DIR__.'/includes/policy.php';
require_once __DIR__.'/includes/admin.php';
require_once __DIR__.'/includes/panel.php';
require_once __DIR__.'/includes/cpt-products.php';
require_once __DIR__.'/includes/product-coverage.php';
require_once __DIR__.'/includes/woocommerce.php';
require_once __DIR__.'/includes/pricing-sources-status.php';
require_once __DIR__.'/includes/market-pricing.php';
require_once __DIR__.'/includes/market-product-preview.php';
require_once __DIR__.'/includes/strategy-presets.php';
require_once __DIR__.'/includes/commercial-tier-presets.php';
require_once __DIR__.'/includes/commercial-tier-preset-admin.php';
require_once __DIR__.'/includes/strategy-preset-admin.php';
require_once __DIR__.'/includes/unified-domain-pricing.php';
require_once __DIR__.'/includes/transport-rate-cpt.php';
require_once __DIR__.'/includes/transport-itinerary.php';
require_once __DIR__.'/includes/transport-fare-sources.php';
require_once __DIR__.'/includes/supplier-product-adapter.php';
require_once __DIR__.'/includes/external-supplier-catalog.php';
require_once __DIR__.'/includes/discovery-settings.php';
require_once __DIR__.'/includes/destination-discovery.php';
require_once __DIR__.'/includes/guide-language-tier-editor.php';
// Legacy parent-price approval UI is superseded by Transport Rate CPT approval.
require_once __DIR__.'/includes/unified-quote-rest.php';
require_once __DIR__.'/includes/local-qa-visibility.php';
require_once __DIR__.'/includes/unified-quote-shortcodes.php';
require_once __DIR__.'/includes/tour-stay-stages.php';
require_once __DIR__.'/includes/tour-stay-fields.php';
require_once __DIR__.'/includes/tour-stay-catalog.php';
require_once __DIR__.'/includes/tour-stay-quote.php';
require_once __DIR__.'/includes/tour-stay-rest.php';
require_once __DIR__.'/includes/tour-stay-admin.php';
require_once __DIR__.'/includes/tour-stay-shortcode.php';
require_once __DIR__.'/includes/elementor-rate-template-context.php';
require_once __DIR__.'/includes/fulfillment-override-admin.php';

register_activation_hook(__FILE__, 'BookingExperience\\booking_experience_migrate_settings');
