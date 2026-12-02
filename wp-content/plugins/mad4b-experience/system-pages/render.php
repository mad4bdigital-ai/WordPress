<?php
/**
 * Standalone emergency renderer. No WordPress bootstrap, database, theme,
 * plugin hooks, remote requests, or writable runtime dependencies.
 */
if (!function_exists('mad4b_experience_emergency_render')) {
    function mad4b_experience_emergency_render(string $type): void {
        $allowed = ['maintenance', 'db-error', 'php-error'];
        if (!in_array($type, $allowed, true)) $type = 'php-error';
        $site = defined('MAD4B_EMERGENCY_SITE_NAME') && is_string(MAD4B_EMERGENCY_SITE_NAME)
            ? MAD4B_EMERGENCY_SITE_NAME : 'Website';
        $accent = defined('MAD4B_EMERGENCY_ACCENT') && is_string(MAD4B_EMERGENCY_ACCENT)
            ? MAD4B_EMERGENCY_ACCENT : '#2563eb';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) $accent = '#2563eb';
        // Reuse the existing source-owned public appearance contract.
        // The emergency renderer never bootstraps WordPress or reads private settings.
        $appearanceFile = dirname(__DIR__, 3) . '/mad4b-company-appearance-public.json';
        if (is_file($appearanceFile) && is_readable($appearanceFile)
            && filesize($appearanceFile) > 0 && filesize($appearanceFile) < 8192) {
            $appearance = json_decode((string) file_get_contents($appearanceFile), true);
            $expectedOrigin = defined('MAD4B_EMERGENCY_SITE_ORIGIN')
                && is_string(MAD4B_EMERGENCY_SITE_ORIGIN)
                ? rtrim(strtolower(MAD4B_EMERGENCY_SITE_ORIGIN), '/') : '';
            $actualOrigin = is_array($appearance) && is_string($appearance['site_origin'] ?? null)
                ? rtrim(strtolower($appearance['site_origin']), '/') : '';
            if (is_array($appearance)
                && ($appearance['contract'] ?? '') === 'mad4b.company-appearance-public.v1'
                && $actualOrigin !== ''
                && ($expectedOrigin === '' || $actualOrigin === $expectedOrigin)) {
                $candidate = $appearance['site_name'] ?? null;
                if (is_string($candidate) && $candidate !== '' && strlen($candidate) <= 160) {
                    $site = $candidate;
                }
                $candidate = $appearance['accent'] ?? ($appearance['primary'] ?? null);
                if (is_string($candidate) && preg_match('/^#[0-9a-fA-F]{6}$/', $candidate)) {
                    $accent = $candidate;
                }
            }
        }
        $logo = '';
        if (isset($appearance) && is_array($appearance)
            && ($appearance['contract'] ?? '') === 'mad4b.company-appearance-public.v1'
            && isset($actualOrigin) && $actualOrigin !== ''
            && ($expectedOrigin === '' || $actualOrigin === $expectedOrigin)) {
            $candidateLogo = $appearance['logo_url'] ?? null;
            if (is_string($candidateLogo) && strlen($candidateLogo) <= 1200
                && filter_var($candidateLogo, FILTER_VALIDATE_URL)
                && strtolower((string) parse_url($candidateLogo, PHP_URL_SCHEME)) === 'https') {
                $logo = $candidateLogo;
            }
        }
        $lang = defined('MAD4B_EMERGENCY_LANG') && MAD4B_EMERGENCY_LANG === 'ar' ? 'ar' : 'en';
        $messages = [
            'en' => [
                'maintenance' => ['We are making improvements', 'The site is temporarily unavailable. Please try again shortly.'],
                'db-error' => ['Service temporarily unavailable', 'We are working to restore access. Please try again later.'],
                'php-error' => ['Something went wrong', 'The site is temporarily unavailable. Please try again later.'],
            ],
            'ar' => [
                'maintenance' => ['نجري بعض التحسينات', 'الموقع غير متاح مؤقتًا. يرجى المحاولة بعد قليل.'],
                'db-error' => ['الخدمة غير متاحة مؤقتًا', 'نعمل على استعادة الخدمة. يرجى المحاولة لاحقًا.'],
                'php-error' => ['حدث خطأ غير متوقع', 'الموقع غير متاح مؤقتًا. يرجى المحاولة لاحقًا.'],
            ],
        ];
        [$heading, $description] = $messages[$lang][$type];
        $escape = static function (string $value): string {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Retry-After: 300');
            header('X-Robots-Tag: noindex, nofollow');
        }
        $direction = $lang === 'ar' ? 'rtl' : 'ltr';
        echo '<!doctype html><html lang="' . $lang . '" dir="' . $direction . '"><head>';
        echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . $escape($heading) . ' | ' . $escape($site) . '</title>';
        echo '<style>:root{color-scheme:light;--accent:' . $accent . '}*{box-sizing:border-box}';
        echo 'body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f5f7fb;color:#17243b;font-family:system-ui,-apple-system,Segoe UI,Arial,sans-serif}';
        echo 'main{width:min(100%,600px);padding:clamp(28px,6vw,64px);background:white;border:1px solid #e4e9f1;border-radius:24px;box-shadow:0 20px 70px rgba(18,34,59,.07)}';
        echo '.brand-logo{display:block;max-width:180px;max-height:84px;object-fit:contain;margin-bottom:20px}.brand{font-weight:750;letter-spacing:.02em;overflow-wrap:anywhere}.line{width:52px;height:5px;background:var(--accent);border-radius:9px;margin:28px 0}';
        echo 'h1{font-size:clamp(28px,5vw,42px);line-height:1.2;margin:0 0 18px}p{color:#526176;line-height:1.75;font-size:17px;margin:0}';
        echo '</style></head><body><main role="main">';
        if ($logo !== '') echo '<img class="brand-logo" src="' . $escape($logo) . '" alt="' . $escape($site) . '">';
        echo '<div class="brand">' . $escape($site) . '</div>';
        echo '<div class="line" aria-hidden="true"></div><h1>' . $escape($heading) . '</h1><p>' . $escape($description) . '</p>';
        echo '</main></body></html>';
    }
}
