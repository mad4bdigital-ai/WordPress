<?php
/** Portable site-owned homepage copy. */
defined('ABSPATH') || exit;
if (class_exists('MAD4B_Home_First_Screen', false)) return;
if (!class_exists('MAD4B_Presentation_Experience', false)
    || !MAD4B_Presentation_Experience::enabled('home-hero-copy')) return;
if (!class_exists('MAD4B_Experience_Home_Hero_V1', false)) {
final class MAD4B_Experience_Home_Hero_V1 {
    private const FIELDS = ['headline','subtitle'];
    private const DOMAIN = 'mad4b-home-first-screen';
    private static ?\WeakMap $managers = null;

    public static function copy(string $field): string {
        if (!in_array($field, self::FIELDS, true)) return '';
        if (is_callable(['MAD4B_Page_Dependency_Cache','depend'])) {
            MAD4B_Page_Dependency_Cache::depend('home_hero:'.$field);
        }
        $key = 'mad4b_hero_'.$field;
        $options = get_option('look-and-feel', []);
        $raw = is_array($options) ? ($options[$key] ?? '') : '';
        if (!is_string($raw)) return '';
        $raw = trim(wp_strip_all_tags($raw));
        if ($raw === '') return '';
        $default = apply_filters('wpml_default_language', null);
        $current = apply_filters('wpml_current_language', $default);
        if (!defined('ICL_SITEPRESS_VERSION') && !$default && !$current) return $raw;
        if (!is_string($default) || $default === '' || !is_string($current) || $current === '' || $current === 'all') return '';
        if ($current === $default) return $raw;
        $translated = apply_filters('wpml_translate_single_string', $raw, self::DOMAIN, $key, $current);
        return is_string($translated) && trim($translated) !== '' && trim($translated) !== $raw
            ? trim(wp_strip_all_tags($translated)) : '';
    }

    public static function register_strings(): void {
        if (!defined('ICL_SITEPRESS_VERSION')) return;
        $options = get_option('look-and-feel', []);
        foreach (self::FIELDS as $field) {
            $key = 'mad4b_hero_'.$field;
            $value = is_array($options) ? ($options[$key] ?? '') : '';
            if (is_string($value) && trim($value) !== '') {
                do_action('wpml_register_single_string', self::DOMAIN, $key, $value);
            }
        }
    }

    public static function shortcode($atts): string {
        $atts = shortcode_atts(['field'=>'headline'], (array)$atts, 'mad4b_home_hero_copy');
        return esc_html(self::copy((string)$atts['field']));
    }

    public static function register_tag($manager): void {
        if (!class_exists('Elementor\Core\DynamicTags\Tag') || !is_object($manager) || !is_callable([$manager,'register'])) return;
        if (self::$managers === null) self::$managers = new \WeakMap();
        if (isset(self::$managers[$manager])) return;
        if (!class_exists('MAD4B_Experience_Home_Hero_Tag', false)) {
            require_once __DIR__.'/home-hero-copy/elementor-tag.php';
        }
        $manager->register(new MAD4B_Experience_Home_Hero_Tag());
        self::$managers[$manager] = true;
    }

    public static function invalidate($old, $new, $option = null): void {
        $old = is_array($old) ? $old : [];
        $new = is_array($new) ? $new : [];
        $changed = [];
        foreach (self::FIELDS as $field) {
            $key = 'mad4b_hero_'.$field;
            if (($old[$key] ?? null) !== ($new[$key] ?? null)) $changed[] = $field;
        }
        if (!$changed) return;
        $deps = array_map(static fn($field) => 'home_hero:'.$field, $changed);
        $receipt = is_callable(['MAD4B_Page_Dependency_Cache','invalidate'])
            ? MAD4B_Page_Dependency_Cache::invalidate($deps, 'home_hero_copy_changed')
            : ['status'=>'dependency_provider_unavailable','fallback'=>true];
        do_action('mad4b/experience/home_hero_invalidation', [
            'fields'=>$changed,'dependency_receipt'=>$receipt,'full_elementor_closure_verified'=>false
        ]);
    }
}
}
add_action('init', ['MAD4B_Experience_Home_Hero_V1','register_strings'], 40);
add_action('init', static function () {
    add_shortcode('mad4b_home_hero_copy', ['MAD4B_Experience_Home_Hero_V1','shortcode']);
});
add_action('elementor/dynamic_tags/register', ['MAD4B_Experience_Home_Hero_V1','register_tag'], 25);
add_action('update_option_look-and-feel', ['MAD4B_Experience_Home_Hero_V1','invalidate'], 90, 3);
