<?php
/**
 * Read-only CLI audit of the public emergency appearance contract.
 * php audit-appearance.php --wp-content=/path/to/wp-content --expected-origin=https://site.example
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$options = getopt('', ['wp-content:', 'expected-origin:']);
$root = isset($options['wp-content']) && is_string($options['wp-content'])
    ? realpath($options['wp-content']) : false;
$expected = $options['expected-origin'] ?? '';
if (!$root || !is_string($expected) || !filter_var($expected, FILTER_VALIDATE_URL)
    || strtolower((string) parse_url($expected, PHP_URL_SCHEME)) !== 'https') {
    fwrite(STDERR, "Usage: php audit-appearance.php --wp-content=/path --expected-origin=https://site.example\n");
    exit(2);
}
$path = $root . '/mad4b-company-appearance-public.json';
if (!is_file($path) || !is_readable($path) || filesize($path) > 8192) {
    fwrite(STDERR, "FAIL: appearance contract unavailable or oversized\n");
    exit(3);
}
$data = json_decode((string) file_get_contents($path), true);
if (!is_array($data) || ($data['contract'] ?? '') !== 'mad4b.company-appearance-public.v1') {
    fwrite(STDERR, "FAIL: appearance contract invalid\n");
    exit(4);
}
$actual = rtrim(strtolower((string) ($data['site_origin'] ?? '')), '/');
if ($actual !== rtrim(strtolower($expected), '/')) {
    fwrite(STDERR, "FAIL: site_origin does not match expected deployment origin\n");
    exit(5);
}
foreach (['site_name', 'primary', 'secondary', 'accent', 'warm'] as $key) {
    $value = $data[$key] ?? null;
    if (!is_string($value) || $value === '' || ($key !== 'site_name' && !preg_match('/^#[0-9a-fA-F]{6}$/', $value))) {
        fwrite(STDERR, "FAIL: invalid appearance field $key\n");
        exit(6);
    }
}
echo "PASS: site-owned emergency appearance matches deployment origin\n";
