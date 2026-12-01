<?php
/** Historical include path. The original Core implementation owns this service. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_SCP_Company_Sender_Policy', false)) return;
// Preserve the original call order and mail guards.
require_once dirname(__DIR__, 2) . '/mad4b-site-control-plane/includes/class-mad4b-scp-company-sender-policy.php';
