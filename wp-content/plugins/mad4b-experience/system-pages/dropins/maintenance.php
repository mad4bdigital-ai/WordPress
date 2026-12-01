<?php
/**
 * MAD4B Experience optional WordPress drop-in: maintenance.php
 * Deployment target: wp-content/maintenance.php
 * Install only after checking for an existing site-owned drop-in.
 */
$renderer = __DIR__ . '/plugins/mad4b-experience/system-pages/render.php';
if (is_readable($renderer)) {
    require_once $renderer;
    if (function_exists('mad4b_experience_emergency_render')) {
        mad4b_experience_emergency_render('maintenance');
        exit;
    }
}
if (!headers_sent()) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    header('Retry-After: 300');
}
echo 'Service temporarily unavailable.';
exit;
