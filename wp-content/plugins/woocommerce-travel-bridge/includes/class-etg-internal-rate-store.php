<?php
if (!defined('ABSPATH')) exit;
// Deprecated include path and class alias: no separate implementation or storage.
require_once __DIR__.'/class-travel-internal-rate-store.php';
if (!class_exists('ETG_Internal_Rate_Store',false)) {
    class_alias(Travel_Internal_Rate_Store::class,'ETG_Internal_Rate_Store');
}
