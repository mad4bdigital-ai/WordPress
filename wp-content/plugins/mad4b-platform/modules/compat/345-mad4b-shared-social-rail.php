<?php
/**
 * Plugin Name: MAD4B Shared Social Rail
 * Description: Unified JetElements Dropbar + UAEL Social Share interaction across frontend pages and Elementor templates.
 * Version: 0.2.0
 */
defined('ABSPATH') || exit;
final class MAD4B_Shared_Social_Rail {
    /** Asset readiness is local presentation state, not a company credential. */
    private static function asset_source(): array {
        $sources = [
            [WP_CONTENT_DIR . '/mu-plugins/assets/', 'mu'],
            [dirname(__DIR__, 2) . '/legacy-mu-tree/assets/', 'plugin'],
        ];
        foreach ($sources as [$base, $kind]) {
            if (is_readable($base . 'mad4b-shared-social-rail.css')
                && is_readable($base . 'mad4b-shared-social-rail.js')) {
                return ['base' => $base, 'kind' => $kind];
            }
        }
        return [];
    }
    public static function scope(): bool {
        return self::asset_source() !== [];
    }
    public static function frontend(): bool {
        return self::scope() && !is_admin() && !is_preview();
    }
    public static function assets(): void {
        if (!self::frontend()) return;
        $source = self::asset_source();
        if (!$source) return;
        $base = $source['base'];
        foreach (['css', 'js'] as $extension) {
            $file = $base . 'mad4b-shared-social-rail.' . $extension;
            if (!is_readable($file)) continue;
            $url = $source['kind'] === 'mu'
                ? content_url('mu-plugins/assets/mad4b-shared-social-rail.' . $extension)
                : plugins_url('legacy-mu-tree/assets/mad4b-shared-social-rail.' . $extension, dirname(__DIR__, 2) . '/mad4b-platform.php');
            if ($extension === 'css') {
                wp_enqueue_style('mad4b-shared-social-rail', $url, [], (string) filemtime($file));
            } else {
                wp_enqueue_script('mad4b-shared-social-rail', $url, [], (string) filemtime($file), ['in_footer' => true, 'strategy' => 'defer']);
                wp_add_inline_script('mad4b-shared-social-rail',
                    'window.MAD4BShareRailIsFrontPage=' . (is_front_page() ? 'true' : 'false') . ';', 'before');
            }
        }
    }
    public static function no_optimize(string $tag, string $handle, string $src): string {
        if (!self::frontend() || $handle !== 'mad4b-shared-social-rail') return $tag;
        return str_replace('id="mad4b-shared-social-rail-js"',
            'data-no-optimize="1" data-no-defer="1" data-cfasync="false" id="mad4b-shared-social-rail-js"',
            $tag);
    }
    public static function exclude($list) {
        if (!self::scope() || !is_array($list)) return $list;
        $list[] = 'mad4b-shared-social-rail.js';
        return array_values(array_unique($list));
    }
    public static function boot(): void {
        if (!self::scope()) return;
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets'], 120);
        add_filter('script_loader_tag', [__CLASS__, 'no_optimize'], 560, 3);
        add_filter('litespeed_optimize_js_excludes', [__CLASS__, 'exclude'], 115);
    }
}
add_action('init', ['MAD4B_Shared_Social_Rail', 'boot'], 25);
