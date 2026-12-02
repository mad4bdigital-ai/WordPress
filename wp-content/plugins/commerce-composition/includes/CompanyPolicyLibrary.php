<?php
/** Full Commerce Composition bootstrap. Legacy narrative consumers load the core only. */
defined('ABSPATH') || exit;
require_once __DIR__.'/CompanyPolicyLibraryCore.php';
MAD4B_Customer_Policy_Control::boot();
