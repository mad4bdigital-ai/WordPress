<?php
/**
 * Site-neutral, fail-closed legacy maintenance migrator.
 * php migrate-legacy-maintenance.php --wp-content=/path/wp-content
 *   --expected-origin=https://site.example --expected-sha256=<64 hex> [--apply]
 *
 * Preserve the existing inline CSS; replace only the unsafe PHP/HTML wrapper.
 * Requires a previously reviewed exact source hash. Dry-run is the default.
 */
if (PHP_SAPI !== 'cli') exit(2);
$args = getopt('', ['wp-content:', 'expected-origin:', 'expected-sha256:', 'apply']);
$root = isset($args['wp-content']) ? realpath((string)$args['wp-content']) : false;
$origin = rtrim((string)($args['expected-origin'] ?? ''), '/');
$expected = strtolower((string)($args['expected-sha256'] ?? ''));
if (!$root || !is_dir($root) || !preg_match('/^[a-f0-9]{64}$/', $expected)
    || !filter_var($origin, FILTER_VALIDATE_URL)
    || parse_url($origin, PHP_URL_SCHEME) !== 'https'
    || parse_url($origin, PHP_URL_PATH) !== null
    || parse_url($origin, PHP_URL_QUERY) !== null
    || parse_url($origin, PHP_URL_FRAGMENT) !== null) {
    fwrite(STDERR, "Invalid exact target inputs\n"); exit(2);
}
$target = $root . '/maintenance.php';
$identity = $root . '/mad4b-company-appearance-public.json';
if (is_link($target) || is_link($identity) || !is_file($target)
    || hash_file('sha256', $target) !== $expected) {
    fwrite(STDERR, "Unrecognized legacy source\n"); exit(3);
}
$brand = is_file($identity) && filesize($identity) < 8192
    ? json_decode((string)file_get_contents($identity), true) : null;
if (!is_array($brand) || ($brand['contract'] ?? '') !== 'mad4b.company-appearance-public.v1'
    || rtrim((string)($brand['site_origin'] ?? ''), '/') !== $origin
    || !is_string($brand['site_name'] ?? null)
    || trim($brand['site_name']) === '') {
    fwrite(STDERR, "Site-scoped appearance contract mismatch\n"); exit(4);
}
$source = (string)file_get_contents($target);
if (substr_count($source, '<style>') !== 1 || substr_count($source, '</style>') !== 1) {
    fwrite(STDERR, "Expected one inline stylesheet\n"); exit(5);
}
$start = strpos($source, '<style>');
$end = strpos($source, '</style>');
if ($start === false || $end <= $start) exit(5);
$css = substr($source, $start, $end + 8 - $start);
if (preg_match('~</?script|@import|url\\s*\\(|expression\\s*\\(|<\\?~i', $css)) {
    fwrite(STDERR, "Unsafe legacy stylesheet\n"); exit(5);
}
$esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$name = $esc(trim($brand['site_name']));
$logo = $brand['logo_url'] ?? '';
$logoHtml = $name;
if (is_string($logo) && filter_var($logo, FILTER_VALIDATE_URL)
    && parse_url($logo, PHP_URL_SCHEME) === 'https'
    && !parse_url($logo, PHP_URL_USER) && !parse_url($logo, PHP_URL_PASS)) {
    $logoHtml = '<img class="brand-logo" src="' . $esc($logo) . '" alt="' . $name . '">';
}
$email = $brand['contact_email'] ?? '';
$contact = is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)
    ? '<a class="button button-secondary" href="mailto:' . $esc($email) . '">Contact us</a>' : '';
$document = <<<'HEADER'
<?php
/** Standalone emergency page: no WordPress bootstrap. */
if (!headers_sent()) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Retry-After: 600');
    header('X-Robots-Tag: noindex, nofollow');
}
?>
HEADER;
$document .= "\n<!doctype html><html lang=\"en\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>" . $name . " is updating</title>" . $css . '</head><body>';
$document .= '<main class="maintenance-shell" aria-label="Website maintenance"><section class="maintenance-card"><div class="content"><div class="brand-mark">' . $logoHtml . '</div>';
$document .= '<p class="eyebrow">Sorry,</p><h1>We are updating the website</h1><p class="message">We are making improvements. Please check back shortly.</p>';
$document .= '<div class="actions"><a class="button button-primary" href="/">Try again</a>' . $contact . '</div>';
$document .= '<div class="status">Update in progress <span class="dots" aria-hidden="true"><span></span><span></span><span></span></span><p>Please refresh shortly.</p></div>';
$document .= '</div></section></main></body></html>';
if (!isset($args['apply'])) {
    echo "DRY_RUN: origin=" . $origin . " source_sha256=" . $expected . " bytes=" . strlen($document) . "\n";
    exit(0);
}
if (hash_file('sha256', $target) !== $expected) exit(6);
$backup = $target . '.pre-mad4b-' . substr($expected, 0, 12) . '.bak';
$handle = @fopen($backup, 'x');
if ($handle === false) { fwrite(STDERR, "Exclusive backup unavailable\n"); exit(6); }
$bytes = fwrite($handle, $source);
$flushed = fflush($handle);
fclose($handle);
if ($bytes !== strlen($source) || !$flushed) exit(7);
$tmp = tempnam($root, '.mad4b-maintenance-');
if (!$tmp || file_put_contents($tmp, $document) !== strlen($document)
    || hash_file('sha256', $target) !== $expected || !rename($tmp, $target)) {
    if ($tmp) @unlink($tmp);
    fwrite(STDERR, "Source changed or replacement failed; backup preserved\n"); exit(7);
}
echo "APPLIED: " . $origin . " backup=" . $backup . "\n";
