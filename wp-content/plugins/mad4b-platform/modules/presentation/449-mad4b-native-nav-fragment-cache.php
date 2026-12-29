<?php
/**
 * Canonical forwarding shim for 449-mad4b-native-nav-fragment-cache.php.
 * Single source of truth lives in migrated-mu/449-mad4b-native-nav-fragment-cache.php (v2.0.0).
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Self_Classifying_Fragment_Cache_V3', false)) {
    $canonical = __DIR__ . '/migrated-mu/449-mad4b-native-nav-fragment-cache.php';
    if (is_readable($canonical)) {
        require_once $canonical;
    }
}
