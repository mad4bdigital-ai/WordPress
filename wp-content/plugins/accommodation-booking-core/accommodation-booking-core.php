<?php
/**
 * Plugin Name: Accommodation Booking Core
 * Description: Brand-neutral booking, inventory and WooCommerce adapters. Commercial mutation disabled pending certified authority.
 * Version: 0.1.44
 * Requires PHP: 8.0
 */
if (!defined('ABSPATH')) exit;
if (!defined('ABK_CORE_VERSION')) define('ABK_CORE_VERSION', '0.1.44');
require_once __DIR__ . '/includes/099-entity-map.php';
require_once __DIR__ . '/includes/098-price-unit-margin.php';
require_once __DIR__ . '/includes/093-selling-basis-policy.php';
require_once __DIR__ . '/includes/097-price-display-tag.php';
require_once __DIR__ . '/includes/094-date-formats.php';
require_once __DIR__ . '/includes/096-unit-rate-listings.php';
require_once __DIR__ . '/includes/095-jet-query-guard.php';
require_once __DIR__ . '/includes/114-tour-context-resolver.php';
require_once __DIR__ . '/includes/115-context-registry.php';
require_once __DIR__ . '/includes/116-context-api.php';
require_once __DIR__ . '/includes/117-filter-contracts.php';
require_once __DIR__ . '/includes/118-context-browser.php';
require_once __DIR__ . '/includes/119-tour-stay-adapter.php';
require_once __DIR__ . '/includes/104-accommodation-shadow-quote.php';
require_once __DIR__ . '/includes/120-accommodation-sharing.php';
require_once __DIR__ . '/includes/122-sharing-compatibility-preview.php';
require_once __DIR__ . '/includes/147-native-abilities.php';
if (is_admin()) require_once __DIR__ . '/includes/124-sharing-simulator-admin.php';
require_once __DIR__ . '/includes/105-accommodation-inventory.php';
require_once __DIR__ . '/includes/106-accommodation-policy-registry.php';
require_once __DIR__ . '/includes/107-accommodation-services.php';
require_once __DIR__ . '/includes/108-accommodation-addons.php';
require_once __DIR__ . '/includes/109-sailing-availability.php';
require_once __DIR__ . '/includes/110-inventory-ledger.php';
require_once __DIR__ . '/includes/111-inventory-expiry-worker.php';
require_once __DIR__ . '/includes/112-woocommerce-inventory-readiness.php';
require_once __DIR__ . '/includes/113-woocommerce-booking-binding.php';

// Explicit migration entrypoint only. Never create or alter tables during page loads.
function abk_install_schema(){
  $a=abk_inventory_install();if(is_wp_error($a))return $a;
  global $wpdb;
  $holds_table=$wpdb->prefix.'abk_inventory_holds';
  $expiry_column=$wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `$holds_table` LIKE %s",'expires_at'));
  if(!$expiry_column && $wpdb->query("ALTER TABLE `$holds_table` ADD COLUMN expires_at DATETIME NULL AFTER created_at")===false)return new WP_Error('inventory_expiry_migration_failed',$wpdb->last_error);
  $b=abk_woo_booking_binding_install();if(is_wp_error($b))return $b;
  global $wpdb;
  $table=$wpdb->prefix.'abk_inventory_groups';$collate=$wpdb->get_charset_collate();
  $sql="CREATE TABLE IF NOT EXISTS `$table` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, group_token VARCHAR(60) NOT NULL, resource_key VARCHAR(150) NOT NULL, checkin DATE NOT NULL, checkout DATE NOT NULL, quantity INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, UNIQUE KEY unique_group (group_token), KEY expiry_index (expires_at)) ENGINE=InnoDB $collate";
  if($wpdb->query($sql)===false)return new WP_Error('inventory_group_schema_failure',$wpdb->last_error);
  return true;
}
