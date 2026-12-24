<?php
declare(strict_types=1);

function sanitize_key($key): string { return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)); }
function has_filter($tag): bool { return in_array($tag, array('wpml_default_language', 'wpml_active_languages', 'wpml_permalink', 'wpml_current_language'), true); }
function apply_filters($tag, $value = null, ...$args) {
    if ($tag === 'wpml_default_language') { return 'en'; }
    if ($tag === 'wpml_current_language') { return 'en'; }
    if ($tag === 'wpml_active_languages') { return $GLOBALS['test_langs']; }
    if ($tag === 'wpml_permalink') { return ($GLOBALS['test_permalink'])($value, $args[0] ?? '', $args[1] ?? false); }
    return $value;
}
function check($cond, string $msg): void { if (!$cond) { throw new RuntimeException('FAIL: ' . $msg); } }

require_once dirname(__DIR__) . '/includes/WPML/LanguageResolver.php';
$resolver = new \DynamicFilterSEOBridge\WPML\LanguageResolver();

// Case 1: full_resolution=true drops /es/ on CPT archive, full_resolution=false restores /es/
$GLOBALS['test_langs'] = array('en' => array('url' => 'https://example.com/'), 'es' => array('url' => 'https://example.com/es/'));
$GLOBALS['test_permalink'] = static function (string $url, string $lang, bool $full): string {
    return $full ? $url : 'https://example.com/' . $lang . '/tours-and-activities/';
};
$res = $resolver->localizeUrl('https://example.com/tours-and-activities/', 'es');
check(!empty($res['available']) && $res['url'] === 'https://example.com/es/tours-and-activities/', 'fallback to full_resolution=false localizes CPT archive');

// Case 2: Both modes return default-language URL -> fail closed with language_permalink_mismatch
$GLOBALS['test_permalink'] = static function (string $url, string $lang, bool $full): string { return $url; };
$res2 = $resolver->localizeUrl('https://example.com/tours-and-activities/', 'es');
check(empty($res2['available']) && $res2['reason'] === 'language_permalink_mismatch', 'unlocalized non-default URL fails closed');

// Case 3: Query-param language negotiation (?lang=es) passes
$GLOBALS['test_permalink'] = static function (string $url, string $lang, bool $full): string { return $url . '?lang=' . $lang; };
$res3 = $resolver->localizeUrl('https://example.com/tours-and-activities/', 'es');
check(!empty($res3['available']) && $res3['url'] === 'https://example.com/tours-and-activities/?lang=es', 'query-param WPML mode accepted');

// Case 4: Separate domain per language (es.example.com) passes
$GLOBALS['test_langs'] = array('en' => array('url' => 'https://example.com/'), 'es' => array('url' => 'https://es.example.com/'));
$GLOBALS['test_permalink'] = static function (string $url, string $lang, bool $full): string { return 'https://es.example.com/tours-and-activities/'; };
$res4 = $resolver->localizeUrl('https://example.com/tours-and-activities/', 'es');
check(!empty($res4['available']) && $res4['url'] === 'https://es.example.com/tours-and-activities/', 'domain-per-language WPML mode accepted');

echo "PASS: wpml-localize-url-parity-smoke\n";
