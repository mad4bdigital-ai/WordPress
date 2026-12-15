<?php
/** Static bootstrap source-contract for market services; does not boot WordPress. */
$root = dirname(__DIR__);
$bootstrap = file_get_contents($root . '/mad4b-site-control-plane.php');
if (!is_string($bootstrap)) { fwrite(STDERR, 'BOOTSTRAP_MISSING' . PHP_EOL); exit(1); }
$services = [
    'market-profiles' => 'MAD4B_SCP_Market_Profiles',
    'switcher-sources' => null,
    'market-context' => 'MAD4B_SCP_Market_Context',
    'market-preferences' => 'MAD4B_SCP_Market_Preferences',
    'season-calendar' => 'MAD4B_SCP_Season_Calendar',
    'source-hub' => 'MAD4B_SCP_Source_Hub',
    'public-holidays' => 'MAD4B_SCP_Public_Holidays',
];
$failures = 0;
$checks = 0;
$check = static function ($label, $condition) use (&$failures, &$checks) {
    $checks++;
    echo $label . '=' . ($condition ? 'PASS' : 'FAIL') . PHP_EOL;
    if (!$condition) $failures++;
};
// Full boot and the exact foreign WCML AJAX consumer are disjoint.
$start = strpos($bootstrap, "if ( '' !== \$mad4b_scp_early_zero_touch_reason ) {");
$end = $start === false ? false : strpos($bootstrap, '// Shared read-only viewport planner', $start);
if ($start === false || $end === false) { fwrite(STDERR, 'FASTPATH_BOUNDARY_MISSING' . PHP_EOL); exit(1); }
$before = substr($bootstrap, 0, $start);
$kernel = substr($bootstrap, $start, $end - $start);
$normal = substr($bootstrap, $end);
$guard = "if ( 'foreign_admin_ajax' === \$mad4b_scp_early_zero_touch_reason\n\t\t&& 'wcml_switch_currency' === \$mad4b_scp_early_action ) {";
$guard_start = strpos($kernel, $guard);
$guard_end = $guard_start === false ? false : strpos($kernel, "\n\t}", $guard_start);
if ($guard_start === false || $guard_end === false) { fwrite(STDERR, 'WCML_GUARD_MISSING' . PHP_EOL); exit(1); }
$consumer = substr($kernel, $guard_start, $guard_end - $guard_start);
$check('WCML_EXACT_ACTION_AND_EARLY_RETURN',
    substr_count($kernel, $guard) === 1
    && strpos(substr($kernel, $guard_end), 'return;') !== false
    && strpos($kernel, 'MAD4B_SCP_MCP_Request_Scope::bootstrap();') < $guard_start
    && strpos($kernel, 'MAD4B_SCP_MCP_Request_Scope::bootstrap();') !== false
    && substr_count($kernel, 'add_action(') === 1
    && strpos($consumer, "add_action( 'wcml_switch_currency', array( 'MAD4B_SCP_Market_Preferences', 'native_wcml_manual' ), 10, 1 );") !== false);
preg_match_all("~require_once MAD4B_SCP_DIR \\. 'includes/(class-mad4b-scp-[^']+\\.php)';~", $kernel, $loads);
$check('WCML_FASTPATH_EXACT_DEPENDENCIES', $loads[1] === [
    'class-mad4b-scp-site-profile.php', 'class-mad4b-scp-mcp-request-scope.php',
    'class-mad4b-scp-market-profiles.php', 'class-mad4b-scp-market-context.php',
    'class-mad4b-scp-market-preferences.php',
]);
foreach ($services as $slug => $class) {
    $include = "require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-" . $slug . ".php';";
    $early = in_array($slug, ['market-profiles', 'market-context', 'market-preferences'], true) ? 1 : 0;
    $check('SCOPED_INCLUDE_' . strtoupper(str_replace('-', '_', $slug)),
        substr_count($before, $include) === 0
        && substr_count($consumer, $include) === $early
        && substr_count($kernel, $include) === $early
        && substr_count($normal, $include) === 1
        && substr_count($bootstrap, $include) === 1 + $early
        && is_file($root . '/includes/class-mad4b-scp-' . $slug . '.php'));
    if ($class === null) continue;
    $boot = $class . '::boot();';
    $check('UNIQUE_BOOT_' . strtoupper(str_replace('-', '_', $slug)),
        substr_count($bootstrap, $boot) === 1 && substr_count($normal, $boot) === 1 && strpos($kernel, $boot) === false);
}
$sequence = [
    'MAD4B_SCP_Authorization::boot();',
    'MAD4B_SCP_Market_Profiles::boot();',
    'MAD4B_SCP_Market_Context::boot();',
    'MAD4B_SCP_Market_Preferences::boot();',
];
$positions = array_map(static function ($call) use ($bootstrap) {
    return strpos($bootstrap, $call);
}, $sequence);
$check('CENTRAL_AUTHORIZATION_BOOT_PRECEDES_MARKET',
    !in_array(false, $positions, true) && $positions === array_values($positions)
    && $positions[0] < $positions[1] && $positions[1] < $positions[2] && $positions[2] < $positions[3]);
$check('GENERIC_EXECUTION_FENCE_NOT_REMOVED',
    strpos($bootstrap, "require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-execution-fence.php';") !== false);
$check('NO_DIRECT_MARKET_PRICE_ASSIGNMENT',
    strpos($bootstrap, "MAD4B_SCP_Market_Context::set_price(") === false);
echo 'SUMMARY checks=' . $checks . ' failures=' . $failures . PHP_EOL;
exit($failures ? 1 : 0);
