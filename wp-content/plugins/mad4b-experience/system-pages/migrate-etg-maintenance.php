<?php
/**
 * One-time ETG legacy maintenance migration; dry-run by default.
 * Usage: php migrate-etg-maintenance.php --wp-content=/absolute/wp-content [--apply]
 * Requires a verified, site-scoped appearance contract and exact legacy source hash.
 */
if (PHP_SAPI !== 'cli') exit(2);
$args = getopt('', ['wp-content:', 'apply']);
$root = isset($args['wp-content']) ? realpath((string)$args['wp-content']) : false;
if (!$root || !is_dir($root)) { fwrite(STDERR, "Missing wp-content\n"); exit(2); }
$target = $root . '/maintenance.php';
$appearancePath = $root . '/mad4b-company-appearance-public.json';
// Do not follow links outside the selected wp-content directory.
if (is_link($target) || is_link($appearancePath) || !is_file($target)) {
    fwrite(STDERR, "Refusing linked or missing migration inputs\\n"); exit(3);
}
$expectedHash = '4d1589f2762e5ce833d7895174feb5dc7bfeac066e3ef4c41a7264c3fa64782f';
if (!is_file($target) || hash_file('sha256', $target) !== $expectedHash) {
    fwrite(STDERR, "Legacy template hash mismatch: refusing migration\n"); exit(3);
}
$appearance = is_file($appearancePath) && filesize($appearancePath) < 8192
    ? json_decode((string)file_get_contents($appearancePath), true) : null;
if (!is_array($appearance)
    || ($appearance['contract'] ?? '') !== 'mad4b.company-appearance-public.v1'
    || ($appearance['site_origin'] ?? '') !== 'https://staging.egypttourgates.com'
    || ($appearance['site_name'] ?? '') !== 'Egypt Tour Gates') {
    fwrite(STDERR, "ETG staging identity contract required\n"); exit(4);
}
$source = (string)file_get_contents($target);
$styleStart = strpos($source, '<style>');
$styleEnd = strpos($source, '</style>');
if ($styleStart === false || $styleEnd === false || $styleEnd <= $styleStart) exit(5);
$css = substr($source, $styleStart, $styleEnd + 8 - $styleStart);
$logo = $appearance['logo_url'] ?? '';
if (!is_string($logo) || !filter_var($logo, FILTER_VALIDATE_URL)
    || parse_url($logo, PHP_URL_SCHEME) !== 'https') $logo = '';
$email = $appearance['contact_email'] ?? '';
if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = '';
$esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$logoHtml = $logo !== '' ? '<img class="brand-logo" src="' . $esc($logo) . '" alt="Egypt Tour Gates">' : '<strong>Egypt Tour Gates</strong>';
$contactHtml = $email !== '' ? '<a class="button button-secondary" href="mailto:' . $esc($email) . '">Contact us</a>' : '';
$document = <<<'PHP'
<?php
/** Emergency-safe ETG legacy design. Does not bootstrap WordPress. */
if (!headers_sent()) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Retry-After: 600');
    header('X-Robots-Tag: noindex, nofollow');
}
?>
PHP;
$document .= "\n<!doctype html><html lang=\"en\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><title>Egypt Tour Gates is updating</title>";
$document .= $css . '</head><body><main class="maintenance-shell" aria-label="Website maintenance"><section class="maintenance-card"><div class="content">';
$document .= '<div class="brand-mark">' . $logoHtml . '</div><p class="eyebrow">Sorry,</p><h1>We are updating the website</h1>';
$document .= '<p class="message">We are making a quick improvement to keep your travel experience smooth. The website will be back online shortly.</p>';
$document .= '<div class="actions"><a class="button button-primary" href="/">Try again</a>' . $contactHtml . '</div>';
$document .= '<div class="status">Update in progress <span class="dots" aria-hidden="true"><span></span><span></span><span></span></span><p>Please refresh shortly.</p></div>';
$document .= '</div></section></main></body></html>';
if (!isset($args['apply'])) {
    echo "DRY_RUN: verified legacy hash and ETG identity; output bytes=" . strlen($document) . "\n";
    exit(0);
}
$backup = $target . '.pre-mad4b-' . substr($expectedHash, 0, 12) . '.bak';
// Exclusive creation prevents replacing a previous backup. Recheck the live
// source immediately before writing; a concurrent edit must fail closed.
if (hash_file('sha256', $target) !== $expectedHash) {
    fwrite(STDERR, "Source changed during preparation\n"); exit(6);
}
$backupHandle = @fopen($backup, 'x');
if ($backupHandle === false) {
    fwrite(STDERR, "Cannot create exclusive backup\n"); exit(6);
}
$backupBytes = fwrite($backupHandle, $source);
$backupSynced = fflush($backupHandle);
fclose($backupHandle);
if ($backupBytes !== strlen($source) || !$backupSynced) {
    fwrite(STDERR, "Backup incomplete; refusing replacement\n"); exit(7);
}
$tmp = tempnam($root, '.etg-maintenance-');
if (!$tmp || file_put_contents($tmp, $document) !== strlen($document)
    || hash_file('sha256', $target) !== $expectedHash
    || !rename($tmp, $target)) {
    if ($tmp) @unlink($tmp);
    fwrite(STDERR, "Migration write failed or source changed; backup preserved\n"); exit(7);
}
echo "APPLIED: original preserved at " . $backup . "\n";
