<?php
/** Legacy path adapter. MAD4B Commerce owns the Rate display implementation. */
defined('ABSPATH') || exit;
if (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) return;
$mad4b_rate_provider = dirname(__DIR__, 3) . '/mad4b-commerce/modules/compat/assets/tour-rate-original-price-svg.inc.php';
if (!is_file($mad4b_rate_provider) || !is_readable($mad4b_rate_provider)) {
    do_action('mad4b/native_rate_display/hold', [
        'contract' => 'mad4b.rate-display.missing-dependency.v1',
        'missing_dependencies' => ['tour-rate-original-price-svg.inc.php'],
        'site_data_mutated' => false,
    ]);
    return;
}
require_once dirname(__DIR__, 3) . '/mad4b-commerce/modules/compat/assets/tour-rate-original-price-svg.inc.php';
unset($mad4b_rate_provider);
