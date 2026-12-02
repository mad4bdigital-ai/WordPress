<?php
/** Historical router entrypoint; Commerce owns offer campaign management. */
defined('ABSPATH') || exit;
if (!defined('MAD4B_COMMERCE_RUNTIME_ENABLED') || !MAD4B_COMMERCE_RUNTIME_ENABLED || function_exists('global_offer_resolved')) return;
$mad4b_offer_owner=WP_PLUGIN_DIR.'/mad4b-commerce/modules/commerce/100-global-offers-lab.php';
if (is_readable($mad4b_offer_owner)) require_once $mad4b_offer_owner;
else do_action('mad4b/global_offer/hold',['missing_dependency'=>'commerce-campaign-owner','site_data_mutated'=>false]);
unset($mad4b_offer_owner);
