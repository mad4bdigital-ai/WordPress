<?php
/** Historical early entrypoint for the original local lifecycle authority. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Lifecycle_Access',false)) return;
$mad4b_lifecycle_owner=WP_PLUGIN_DIR.'/mad4b-platform/modules/authority/003-mad4b-lifecycle-access.php';
// Never continue with silently missing financial and lifecycle guards.
if (!is_readable($mad4b_lifecycle_owner)) {
    throw new RuntimeException('MAD4B lifecycle authority provider unavailable');
}
require_once $mad4b_lifecycle_owner;
unset($mad4b_lifecycle_owner);
if (!class_exists('MAD4B_Lifecycle_Access',false)) {
    throw new RuntimeException('MAD4B lifecycle authority symbol unavailable');
}
