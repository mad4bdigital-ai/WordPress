<?php
/** Historical include path. The original Core implementation owns this service. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_SCP_Staging_Fixture_Drafts', false)) return;
// Preserve the caller's original activation boundary and self-registration.
// Core is the declared required plugin; missing implementation is a dependency error.
require_once dirname(__DIR__, 2) . '/mad4b-site-control-plane/includes/class-mad4b-scp-staging-fixture-drafts.php';
