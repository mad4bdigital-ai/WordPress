<?php
/** Native destination ranking owner; legacy MU installations retain their early owner. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Destination_Demand_Rank_V1', false)) return;
$source = defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR . '/mad4b-destination-demand-rank-v1.php' : '';
if ($source !== '' && is_file($source) && is_readable($source)) require_once $source;
if (!class_exists('MAD4B_Destination_Demand_Rank_V1', false)) require_once __DIR__ . '/destination-demand-rank-engine.php';
