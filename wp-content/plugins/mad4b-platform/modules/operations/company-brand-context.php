<?php
/** Historical MU path adapter. MAD4B Experience owns brand context. */
defined('ABSPATH') || exit;
if (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED) return;
if (function_exists('company_brand_context')) return;
$mad4b_brand_owner = WP_PLUGIN_DIR . '/mad4b-experience/src/presentation/modules/company-brand-context.php';
if (is_readable($mad4b_brand_owner)) {
    require_once $mad4b_brand_owner;
} else {
    do_action('mad4b/company_brand_context/hold', [
        'contract' => 'mad4b.company-brand-context.missing-dependency.v1',
        'missing_dependencies' => ['mad4b-experience:company-brand-context'],
        'site_data_mutated' => false,
    ]);
}
unset($mad4b_brand_owner);
