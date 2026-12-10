<?php
/** Legacy include path. Platform owns destination presentation routing. */
defined('ABSPATH') || exit;
$mad4b_destination_owner = dirname(__DIR__, 2) . '/mad4b-platform/modules/presentation/mu-batch/mad4b-localized-destination-route.php';
if (is_readable($mad4b_destination_owner)) require_once $mad4b_destination_owner;
unset($mad4b_destination_owner);
