<?php
/** Historical compatibility path. MAD4B Experience owns tour navigation. */
defined('ABSPATH') || exit;
$mad4b_navigation_provider = WP_PLUGIN_DIR . '/mad4b-experience/src/presentation/modules/tour-navigation/assets/class-mad4b-tour-contents-widget.php';
if (is_readable($mad4b_navigation_provider)) require_once $mad4b_navigation_provider;
else do_action('mad4b/tour_navigation/hold', ['missing_dependency'=>'mad4b-experience:assets/class-mad4b-tour-contents-widget.php','site_data_mutated'=>false]);
unset($mad4b_navigation_provider);
