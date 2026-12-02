<?php
// Standalone: php wp-content/plugins/mad4b-experience/tests/test-emergency-renderer.php
require __DIR__ . '/../system-pages/render.php';
$headings = [
    'maintenance' => 'We are making improvements',
    'db-error' => 'Service temporarily unavailable',
    'php-error' => 'Something went wrong',
];
foreach ($headings as $type => $heading) {
    ob_start();
    mad4b_experience_emergency_render($type);
    $html = ob_get_clean();
    if (!str_contains($html, '<!doctype html>')
        || !str_contains($html, '<h1>' . $heading . '</h1>')
        || !str_contains($html, 'dir="ltr"')
        || !str_contains($html, '<style>')) {
        throw new RuntimeException('Invalid standalone emergency document for ' . $type);
    }
    if (str_contains($html, '<script') || str_contains($html, 'wp-content')) {
        throw new RuntimeException('Emergency output must not depend on runtime assets');
    }
}
// Contract guard: the emergency renderer must never bootstrap WordPress.
$source = file_get_contents(__DIR__ . '/../system-pages/render.php');
if ($source === false || str_contains($source, 'require_once $wp_load')
    || str_contains($source, 'get_option(') || str_contains($source, 'wp_get_attachment_image_url(')) {
    throw new RuntimeException('Emergency renderer must remain independent of WordPress bootstrap');
}
if (!str_contains($source, 'FILTER_VALIDATE_URL')
    || !str_contains($source, "'logo_url'")
    || !str_contains($source, 'MAD4B_EMERGENCY_SITE_ORIGIN')) {
    throw new RuntimeException('Emergency renderer must validate site-scoped logo and origin');
}
echo "Emergency renderer smoke PASS\\n";
