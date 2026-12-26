<?php
defined('ABSPATH')||exit;
foreach(['registry-extra-trip-visibility.php'=>'registry_extra_trip_child_active','registry-destination-activity.php'=>'registry_destination_activity_ids','registry-destination-card-style.php'=>'registry_destination_card_style','registry-destination-facets.php'=>'registry_destination_activity_visible_count','company-destination-ajax-bridge.php'=>'company_ajax_destination_term'] as $file=>$symbol){if(!function_exists($symbol))require_once (defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins').'/mad4b-destination-cards/'.$file;}
