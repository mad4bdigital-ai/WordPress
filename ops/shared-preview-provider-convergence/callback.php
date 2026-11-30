<?php
add_action('plugins_loaded', static function (): void {
    $presentation = defined('MAD4B_PRESENTATION_RUNTIME_ENABLED') && MAD4B_PRESENTATION_RUNTIME_ENABLED === true;
    $commerce = defined('MAD4B_COMMERCE_RUNTIME_ENABLED') && MAD4B_COMMERCE_RUNTIME_ENABLED === true;
    if (!$presentation && !$commerce) return;
    $root = WPMU_PLUGIN_DIR . '/shared-product-core/pricing/';
    if (!function_exists('shared_product_resolve_price_unit') && is_readable($root . 'unit-resolver.php')) {
        require_once $root . 'unit-resolver.php';
    }
    // Pure quote arithmetic is shared with Presentation-only companies.
    // No cart, order, payment or supplier mutation is registered by this provider.
    if (!class_exists('Shared_Extra_Unit_V1', false) && is_readable($root . 'shared-extra-unit-v1.php')) {
        require_once $root . 'shared-extra-unit-v1.php';
    }
}, 10);
