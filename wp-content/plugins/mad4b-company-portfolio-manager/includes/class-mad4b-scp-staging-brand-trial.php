<?php
/** Historical include path. The original Core implementation owns this service. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_SCP_Staging_Brand_Trial', false)) return;
// Preserve the existing caller's boot boundary, test isolation and Core-owned fixture data.
require_once dirname(__DIR__, 2) . '/mad4b-site-control-plane/includes/class-mad4b-scp-staging-brand-trial.php';
