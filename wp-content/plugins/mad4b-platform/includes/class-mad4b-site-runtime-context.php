<?php
/**
 * Site-neutral runtime context helper for shared MAD4B modules.
 * Resolves tenant host, brand label, and site-scoped selectors/CSS from
 * WordPress options without hardcoding tenant domains, names, or Elementor IDs.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Site_Runtime_Context', false)) {
    final class MAD4B_Site_Runtime_Context {
        public static function host(bool $use_home_option = true): string {
            $url = $use_home_option && function_exists('get_option')
                ? (string) get_option('home', '')
                : (function_exists('home_url') ? (string) home_url('/') : '');
            $host = function_exists('wp_parse_url')
                ? (string) wp_parse_url($url, PHP_URL_HOST)
                : (string) parse_url($url, PHP_URL_HOST);
            return strtolower(trim($host));
        }

        public static function brand_name(): string {
            return function_exists('get_bloginfo') ? trim((string) get_bloginfo('name')) : '';
        }

        public static function brand_slug(): string {
            $name = self::brand_name();
            if ($name === '') {
                $name = preg_replace('/^www\./', '', self::host()) ?? '';
            }
            $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $name));
            return trim($slug, '-');
        }

        public static function matches_option_host(string $option_key, bool $use_home_option = true): bool {
            if (!function_exists('get_option')) {
                return false;
            }
            $configured = get_option($option_key, []);
            if (is_string($configured)) {
                $configured = array_filter(array_map('trim', explode(',', $configured)));
            }
            if (!is_array($configured) || !$configured) {
                return false;
            }
            $current = self::host($use_home_option);
            if ($current === '') {
                return false;
            }
            foreach ($configured as $entry) {
                if (is_string($entry) && strtolower(trim($entry)) === $current) {
                    return true;
                }
            }
            return false;
        }

        public static function selector_map(string $option_key, array $defaults): array {
            if (!function_exists('get_option')) {
                return $defaults;
            }
            $opt = get_option($option_key, []);
            if (!is_array($opt)) {
                return $defaults;
            }
            $raw = isset($opt['selectors']) && is_array($opt['selectors']) ? $opt['selectors'] : $opt;
            $out = $defaults;
            foreach ($defaults as $role => $fallback) {
                if (isset($raw[$role]) && is_string($raw[$role])) {
                    $candidate = trim($raw[$role]);
                    if ($candidate !== '' && preg_match('/^[a-zA-Z0-9\s._#>\-\:\(\)\[\]=,"\'*+~]+$/', $candidate)) {
                        $out[$role] = $candidate;
                    }
                }
            }
            return $out;
        }

        public static function inline_css_option(string $option_key): string {
            if (!function_exists('get_option')) {
                return '';
            }
            $css = get_option($option_key, '');
            return is_string($css) ? trim($css) : '';
        }
    }
}
