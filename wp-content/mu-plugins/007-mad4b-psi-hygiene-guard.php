<?php
/**
 * Plugin Name: MAD4B Adaptive PSI Hygiene & Best-Practices Guard
 * Description: Self-discovering, dynamic, server-agnostic (Nginx, LiteSpeed, Apache) PageSpeed/Best-Practices guard (v1.0.0): emits safe baseline security headers (X-Content-Type-Options, Referrer-Policy, X-Frame-Options) only when absent, adds decoding="async" to <img> tags missing it, adds loading="lazy" to below-the-fold non-LCP <iframe>/<img> tags, adds font-display:swap to inline @font-face rules missing it, and ensures <meta name="theme-color"> exists in <head>.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;

if (PHP_SAPI === 'cli' || is_admin() || wp_doing_ajax() || wp_doing_cron()) {
    return;
}
if (get_option('mad4b_psi_hygiene_guard_v1', 'on') !== 'on') {
    return;
}

add_action('send_headers', static function (): void {
    if (headers_sent()) return;
    $existing = [];
    foreach (headers_list() as $h) {
        $p = strpos($h, ':');
        if ($p !== false) $existing[strtolower(trim(substr($h, 0, $p)))] = true;
    }
    if (!isset($existing['x-content-type-options'])) {
        header('X-Content-Type-Options: nosniff', true);
    }
    if (!isset($existing['referrer-policy'])) {
        header('Referrer-Policy: strict-origin-when-cross-origin', true);
    }
    if (!isset($existing['x-frame-options'])) {
        header('X-Frame-Options: SAMEORIGIN', true);
    }
}, 20);

add_action('template_redirect', static function (): void {
    if (defined('REST_REQUEST') && REST_REQUEST) return;
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') return;

    ob_start(static function (string $html): string {
        if ($html === '' || stripos($html, '<body') === false) return $html;

        $hpos = stripos($html, '<body');
        $head = substr($html, 0, $hpos);
        $body = substr($html, $hpos);

        $theme_added = 0;
        if (stripos($head, 'name="theme-color"') === false && stripos($head, "name='theme-color'") === false) {
            $primary = '#102D40';
            if (preg_match('/--e-global-color-primary\s*:\s*(#[0-9a-fA-F]{3,6})/', $head, $cm)) {
                $primary = $cm[1];
            }
            $head_pos = stripos($head, '</head>');
            if ($head_pos !== false) {
                $meta = '<meta name="theme-color" content="' . esc_attr($primary) . '">' . "\n";
                $head = substr_replace($head, $meta, $head_pos, 0);
                $theme_added = 1;
            }
        }

        // Mask <script>, <template>, <noscript> in body
        $masks = [];
        $masked = preg_replace_callback(
            '#<(script|template|noscript)\b[^>]*>.*?</\1>#is',
            static function (array $m) use (&$masks): string {
                $k = '<!--MAD4B_PSI_' . count($masks) . '-->';
                $masks[$k] = $m[0];
                return $k;
            },
            $body
        );
        if (!is_string($masked)) return $html;

        // 1. Add decoding="async" on <img> missing decoding, and loading="lazy" on clearly below-the-fold images (idx >= 3)
        $img_idx = 0;
        $dec_added = 0;
        $lazy_added = 0;
        $res_img = preg_replace_callback(
            '#<img\b([^>]*)>#i',
            static function (array $m) use (&$img_idx, &$dec_added, &$lazy_added): string {
                $attrs = $m[1];
                $img_idx++;
                $changed = false;
                $is_high = (bool) preg_match('#\bfetchpriority=[\'"]high[\'"]#i', $attrs);

                if (!preg_match('#\bdecoding=#i', $attrs)) {
                    $attrs .= ' decoding="async"';
                    $dec_added++;
                    $changed = true;
                }
                if ($img_idx >= 3 && !$is_high && !preg_match('#\bloading=#i', $attrs) && !str_contains(strtolower($attrs), 'no-lazy') && !str_contains(strtolower($attrs), 'custom-logo') && !str_contains(strtolower($attrs), 'wpml-ls-flag') && !(str_contains(strtolower($attrs), 'cropped-') && !str_contains(strtolower($attrs), 'footer'))) {
                    $attrs .= ' loading="lazy"';
                    $lazy_added++;
                    $changed = true;
                }
                return $changed ? ('<img' . $attrs . '>') : $m[0];
            },
            $masked
        );
        if (is_string($res_img)) $masked = $res_img;

        // 2. Add loading="lazy" to <iframe> missing loading
        $if_lazy = 0;
        $res_if = preg_replace_callback(
            '#<iframe\b([^>]*)>#i',
            static function (array $m) use (&$if_lazy): string {
                if (preg_match('#\bloading=#i', $m[1])) return $m[0];
                $if_lazy++;
                return '<iframe' . $m[1] . ' loading="lazy">';
            },
            $masked
        );
        if (is_string($res_if)) $masked = $res_if;

        // 3. Ensure inline <style> @font-face rules declare font-display:swap
        $ff_fixed = 0;
        $fix_ff = static function (string $chunk) use (&$ff_fixed): string {
            if (stripos($chunk, '@font-face') === false) return $chunk;
            $r = preg_replace_callback(
                '#(@font-face\s*\{)([^}]+)(\})#i',
                static function (array $m) use (&$ff_fixed): string {
                    if (stripos($m[2], 'font-display') !== false) return $m[0];
                    $ff_fixed++;
                    return $m[1] . rtrim($m[2], "; \t\n\r") . ';font-display:swap;' . $m[3];
                },
                $chunk
            );
            return is_string($r) ? $r : $chunk;
        };
        $head = $fix_ff($head);
        $masked = $fix_ff($masked);

        if ($masks) $masked = strtr($masked, $masks);

        if (!headers_sent()) {
            header('X-MAD4B-PSI-Guard: v1.0;dec=' . $dec_added . ';lazy=' . $lazy_added . ';if_lazy=' . $if_lazy . ';ff=' . $ff_fixed . ';theme=' . $theme_added, true);
        }
        return $head . $masked;
    });
}, 0);
