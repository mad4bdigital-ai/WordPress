<?php
/** Historical include path. The original Core implementation owns this service. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_SCP_Company_Release_Status', false)) return;
$core = dirname(__DIR__, 2) . '/mad4b-site-control-plane/includes/class-mad4b-scp-company-release-status.php';
if (is_file($core) && is_readable($core)) require_once $core;
