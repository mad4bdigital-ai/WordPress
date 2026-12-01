<?php
/**
 * Read-only readiness check for a site-specific emergency-page rollout.
 * php staging-readiness.php --wp-content=/path/wp-content --expected-origin=https://staging.example.com
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$options = getopt('', ['wp-content:', 'expected-origin:']);
$root = isset($options['wp-content']) ? realpath((string) $options['wp-content']) : false;
$origin = (string) ($options['expected-origin'] ?? '');
if (!$root || !is_dir($root) || !preg_match('~^https://[a-z0-9.-]+(?::[0-9]+)?$~i', $origin)) {
    fwrite(STDERR, "Specify existing --wp-content and HTTPS --expected-origin.\n");
    exit(2);
}
$names = ['maintenance.php', 'db-error.php', 'php-error.php'];
$files = [];
foreach ($names as $name) {
    $path = $root . DIRECTORY_SEPARATOR . $name;
    $files[$name] = ['exists' => is_file($path), 'sha256' => is_file($path) && is_readable($path) ? hash_file('sha256', $path) : null];
}
$renderer = $root . '/plugins/mad4b-experience/system-pages/render.php';
$appearance = $root . '/mad4b-company-appearance-public.json';
$contract = null;
if (is_file($appearance) && is_readable($appearance) && filesize($appearance) > 0 && filesize($appearance) < 8192) {
    $contract = json_decode((string) file_get_contents($appearance), true);
}
$originMatch = is_array($contract) && ($contract['contract'] ?? null) === 'mad4b.company-appearance-public.v1'
    && rtrim(strtolower((string) ($contract['site_origin'] ?? '')), '/') === strtolower($origin);
$report = [
    'contract' => 'mad4b.emergency-staging-readiness.v1',
    'expected_origin' => $origin,
    'renderer_present' => is_file($renderer) && is_readable($renderer),
    'appearance_origin_verified' => $originMatch,
    'existing_dropins' => $files,
    'write_performed' => false,
    'ready_for_manual_review' => is_file($renderer) && is_readable($renderer) && $originMatch,
];
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
exit($report['ready_for_manual_review'] ? 0 : 3);
