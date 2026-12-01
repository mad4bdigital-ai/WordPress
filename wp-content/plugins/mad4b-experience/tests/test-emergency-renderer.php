<?php
// Standalone: php wp-content/plugins/mad4b-experience/tests/test-emergency-renderer.php
require __DIR__ . '/../system-pages/render.php';
foreach (['maintenance', 'db-error', 'php-error'] as $type) {
    ob_start();
    mad4b_experience_emergency_render($type);
    $html = ob_get_clean();
    if (!str_contains($html, '<!doctype html>') || !str_contains($html, 'no')) {
        throw new RuntimeException('Missing standalone emergency document for ' . $type);
    }
    if (str_contains($html, '<script') || str_contains($html, 'wp-content')) {
        throw new RuntimeException('Emergency output must not depend on runtime assets');
    }
}
echo "Emergency renderer smoke PASS\n";
