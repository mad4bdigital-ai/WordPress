<?php
/** Historical research adapter; Site Control Plane owns this implementation. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Firecrawl_Provider_Connection', false)) return;
$mad4b_research_owner = WP_PLUGIN_DIR . '/mad4b-site-control-plane/includes/research-compat/mad4b-research-provider-connection.php';
if (is_readable($mad4b_research_owner)) require_once $mad4b_research_owner;
else do_action('mad4b/research/provider_missing', ['capability'=>'MAD4B_Firecrawl_Provider_Connection','site_data_mutated'=>false]);
unset($mad4b_research_owner);
