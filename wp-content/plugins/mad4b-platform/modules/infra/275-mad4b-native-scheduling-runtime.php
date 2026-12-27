<?php
/**
 * Plugin Name: MAD4B Original Program Scheduling (scoped runtime)
 * Description: Load the original Shared Product Scheduling provider without enabling the broad Commerce Lab runtime.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

// Only the scheduling subset receives this capability. Never define or
// alter MAD4B_COMMERCE_RUNTIME_ENABLED from this file.
if (!defined('MAD4B_SCHEDULING_RUNTIME_ENABLED'))
    define('MAD4B_SCHEDULING_RUNTIME_ENABLED',true);
add_action('plugins_loaded',static function():void {
    if(!defined('MAD4B_SCHEDULING_RUNTIME_ENABLED') || !MAD4B_SCHEDULING_RUNTIME_ENABLED)return;
    $root=WPMU_PLUGIN_DIR.'/shared-product-core/scheduling/';
    foreach([
       'policy-settings.php'=>'Shared_Product_Schedule_Policy',
       'advance-notice.php'=>'Shared_Product_Advance_Notice',
       'program-calendar.php'=>'Shared_Product_Program_Schedule',
       'eligibility.php'=>'Shared_Product_Scheduling_Eligibility',
    ] as $file=>$owner) {
       if(class_exists($owner,false))continue;
       if(!is_file($root.$file))return;
       require_once $root.$file;
    }
},14);
