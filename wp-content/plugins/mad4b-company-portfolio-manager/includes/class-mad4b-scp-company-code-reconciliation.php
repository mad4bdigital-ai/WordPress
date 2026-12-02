<?php
/**
 * Historical include path for the Core-owned read-only reconciliation service.
 * Never register abilities, grant authority or boot a second implementation here.
 */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_SCP_Company_Code_Reconciliation', false)) return;
$core = dirname(__DIR__, 2) . '/mad4b-site-control-plane/includes/class-mad4b-scp-company-code-reconciliation.php';
if (is_file($core) && is_readable($core)) require_once $core;
