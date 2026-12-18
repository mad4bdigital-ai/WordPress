<?php
/** Definitions only; no frontend hooks, quote calls, price writes or checkout changes. */
if (!defined('ABSPATH')) return;
$mad4b_spc_contracts = dirname(__DIR__, 3) . '/legacy-mu-tree/shared-product-core/contracts/';
foreach ([
    'commercial-component-shadow-v1.php',
    'unit-rate-contract-v1.php',
    'booking-v2-component-shadow-v1.php',
    'property-relation-shadow-v1.php',
    'package-readiness-shadow-v1.php',
    'intake-rate-handoff-v1.php',
    'property-rate-source-audit-v1.php',
    'accommodation-component-quote-v1.php',
    'native-package-quote-shadow-v1.php',
    'tour-stay-commercial-readiness-v1.php',
] as $mad4b_contract_file) {
    $mad4b_contract_path = $mad4b_spc_contracts . $mad4b_contract_file;
    if (is_readable($mad4b_contract_path)) {
        require_once $mad4b_contract_path;
    }
}
