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
echo "Emergency renderer smoke PASS\n";
