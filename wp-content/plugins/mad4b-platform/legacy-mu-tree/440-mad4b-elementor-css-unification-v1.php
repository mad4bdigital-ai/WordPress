<?php
/**
 * Plugin Name: MAD4B Elementor CSS Unification V1
 * Description: DB-driven brand CSS unification layer (Settings > MAD4B CSS Unification). Prevents stale/duplicate Elementor widget & font CSS and deduplicates exact repeated JetEngine dynamic inline <style> blocks.
 * Version: 1.2.0
 */
defined('ABSPATH') || exit;

if (!function_exists('mad4b_get_css_unification_policy_v1')) {
    function mad4b_get_css_unification_policy_v1(): array {
        $defaults = [
            'schema' => 'mad4b.css-unification-policy.v1',
            'enabled' => true,
            'dequeue_stale_hfe_elementor_overrides' => true,
            'dedupe_known_duplicate_handles' => true,
            'dedupe_jetengine_inline_dynamic_styles' => true,
            'require_elementor_4x_owner' => true,
        ];
        $raw = get_option('mad4b_css_unification_policy_v1', []);
        if (!is_array($raw)) {
            return $defaults;
        }
        return array_merge($defaults, $raw);
    }
}

if (!function_exists('mad4b_unify_elementor_css_handles_v1')) {
    function mad4b_unify_elementor_css_handles_v1(): void {
        if (is_admin() || wp_doing_ajax() || is_customize_preview()) {
            return;
        }
        $policy = mad4b_get_css_unification_policy_v1();
        if (empty($policy['enabled'])) {
            return;
        }
        if (!empty($policy['require_elementor_4x_owner']) && !class_exists('\Elementor\Plugin')) {
            return;
        }

        if (!empty($policy['dequeue_stale_hfe_elementor_overrides'])) {
            $hfe_stale_overrides = [
                'hfe-icons-list',
                'hfe-social-icons',
                'hfe-social-share-icons-brands',
                'hfe-social-share-icons-fontawesome',
                'hfe-nav-menu-icons',
            ];
            if (class_exists('\ElementorPro\Plugin')) {
                $hfe_stale_overrides[] = 'hfe-mega-menu';
                $hfe_stale_overrides[] = 'hfe-nav-menu-widget';
            }
            foreach ($hfe_stale_overrides as $handle) {
                if (wp_style_is($handle, 'enqueued') || wp_style_is($handle, 'registered')) {
                    wp_dequeue_style($handle);
                }
            }
        }

        if (!empty($policy['dedupe_known_duplicate_handles'])) {
            if (wp_style_is('mad4b-jetengine-field-recipe', 'enqueued') && wp_style_is('mad4b-jetengine-frontend-form-recipe', 'enqueued')) {
                wp_dequeue_style('mad4b-jetengine-frontend-form-recipe');
            }
            if (wp_style_is('elementor-gf-local-cairo', 'enqueued') && wp_style_is('mad4b-local-cairo', 'enqueued')) {
                wp_dequeue_style('mad4b-local-cairo');
            }
        }
    }
    add_action('wp_enqueue_scripts', 'mad4b_unify_elementor_css_handles_v1', 999);
    add_action('wp_print_styles', 'mad4b_unify_elementor_css_handles_v1', 1);
}

if (!function_exists('mad4b_dedupe_jetengine_inline_styles_buffer_v1')) {
    function mad4b_dedupe_jetengine_inline_styles_buffer_v1(string $html): string {
        if ($html === '' || strpos($html, 'jet-listing-dynamic-post-') === false) {
            return $html;
        }
        $seen = [];
        $collected = [];
        $removed = 0;
        $out = preg_replace_callback(
            '/<style\b(?:\s+type=["\']text\/css["\'])?\s*>(.*?)<\/style>/is',
            static function (array $m) use (&$seen, &$collected, &$removed): string {
                $body = trim($m[1]);
                if ($body === '' || strpos($body, 'jet-listing-dynamic-post-') === false) {
                    return $m[0];
                }
                $hash = hash('sha256', preg_replace('/\s+/', ' ', $body));
                if (isset($seen[$hash])) {
                    $removed++;
                    return '';
                }
                $seen[$hash] = true;
                $collected[] = $body;
                return '';
            },
            $html
        );
        if (!is_string($out)) {
            return $html;
        }
        if (!empty($collected)) {
            // 1) Collect live jet-listing-dynamic-post-<ID> present in final HTML so dead rules are dropped safely.
            $live_post_ids = [];
            if (preg_match_all('/\bjet-listing-dynamic-post-(\d+)\b/', $out, $pm)) {
                foreach ($pm[1] as $pid) {
                    $live_post_ids[$pid] = true;
                }
            }
            // 2) Minify, drop dead post-ID rules, and coalesce identical declaration blocks.
            $raw_css = implode("\n", $collected);
            $raw_css = (string) preg_replace('/\/\*.*?\*\//s', '', $raw_css);
            $grouped = [];
            $passthrough = [];
            if (strpos($raw_css, '@media') === false && strpos($raw_css, '@keyframes') === false) {
                if (preg_match_all('/([^{}]+)\{([^{}]*)\}/s', $raw_css, $rm, PREG_SET_ORDER)) {
                    foreach ($rm as $pair) {
                        $sel = trim((string) preg_replace('/\s+/', ' ', $pair[1]));
                        $decl = trim((string) preg_replace('/\s*([:;{},])\s*/', '$1', (string) preg_replace('/\s+/', ' ', $pair[2])));
                        $decl = rtrim($decl, ';');
                        if ($sel === '' || $decl === '') {
                            continue;
                        }
                        // Drop selectors referencing only dead jet-listing-dynamic-post-<ID> values
                        if (!empty($live_post_ids) && preg_match_all('/jet-listing-dynamic-post-(\d+)/', $sel, $spm)) {
                            $any_live = false;
                            foreach ($spm[1] as $spid) {
                                if (isset($live_post_ids[$spid])) {
                                    $any_live = true;
                                    break;
                                }
                            }
                            if (!$any_live) {
                                continue;
                            }
                        }
                        if (!isset($grouped[$decl])) {
                            $grouped[$decl] = [];
                        }
                        if (!in_array($sel, $grouped[$decl], true)) {
                            $grouped[$decl][] = $sel;
                        }
                    }
                    foreach ($grouped as $decl => $sels) {
                        $passthrough[] = implode(',', $sels) . '{' . $decl . '}';
                    }
                }
            }
            $final_css = !empty($passthrough)
                ? implode('', $passthrough)
                : trim((string) preg_replace('/\s*([:;{},])\s*/', '$1', (string) preg_replace('/\s+/', ' ', $raw_css)));
            $bundle = "<style id=\"mad4b-je-dcss-coalesced-v1\">" . $final_css . "</style>\n";
            $pos = stripos($out, "</head>");
            if ($pos !== false) {
                $out = substr($out, 0, $pos) . $bundle . substr($out, $pos);
            } else {
                $out = $bundle . $out;
            }
        }
        return $out;
    }

    add_action('template_redirect', static function (): void {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_customize_preview()) {
            return;
        }
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return;
        }
        $policy = mad4b_get_css_unification_policy_v1();
        if (empty($policy['enabled']) || empty($policy['dedupe_jetengine_inline_dynamic_styles'])) {
            return;
        }
        ob_start('mad4b_dedupe_jetengine_inline_styles_buffer_v1');
    }, 1);
}

// Native WordPress Settings page under Settings > MAD4B CSS Unification
add_action('admin_menu', static function (): void {
    add_options_page(
        'MAD4B CSS Unification',
        'MAD4B CSS Unification',
        'manage_options',
        'mad4b-css-unification',
        static function (): void {
            if (!current_user_can('manage_options')) {
                return;
            }
            if (isset($_POST['mad4b_css_unif_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_css_unif_nonce'])), 'mad4b_css_unif_save')) {
                $new_policy = [
                    'schema' => 'mad4b.css-unification-policy.v1',
                    'enabled' => !empty($_POST['enabled']),
                    'dequeue_stale_hfe_elementor_overrides' => !empty($_POST['dequeue_stale_hfe_elementor_overrides']),
                    'dedupe_known_duplicate_handles' => !empty($_POST['dedupe_known_duplicate_handles']),
                    'dedupe_jetengine_inline_dynamic_styles' => !empty($_POST['dedupe_jetengine_inline_dynamic_styles']),
                    'require_elementor_4x_owner' => !empty($_POST['require_elementor_4x_owner']),
                    'updated_at' => gmdate('c'),
                ];
                update_option('mad4b_css_unification_policy_v1', $new_policy, false);
                echo '<div class="notice notice-success is-dismissible"><p>CSS unification policy saved.</p></div>';
            }
            $policy = mad4b_get_css_unification_policy_v1();
            echo '<div class="wrap"><h1>MAD4B CSS Unification</h1><form method="post">';
            wp_nonce_field('mad4b_css_unif_save', 'mad4b_css_unif_nonce');
            echo '<table class="form-table">';
            $fields = [
                'enabled' => 'Enable CSS Unification Layer',
                'dequeue_stale_hfe_elementor_overrides' => 'Dequeue stale HFE Elementor 3.x overrides',
                'dedupe_known_duplicate_handles' => 'Deduplicate known duplicate stylesheet handles (Cairo, JetEngine recipe)',
                'dedupe_jetengine_inline_dynamic_styles' => 'Deduplicate exact repeated JetEngine dynamic inline <style> blocks',
                'require_elementor_4x_owner' => 'Require active Elementor owner before dequeueing overrides',
            ];
            foreach ($fields as $key => $label) {
                $checked = !empty($policy[$key]) ? 'checked="checked"' : '';
                echo '<tr><th scope="row">' . esc_html($label) . '</th><td><input type="checkbox" name="' . esc_attr($key) . '" value="1" ' . $checked . ' /></td></tr>';
            }
            echo '</table>';
            submit_button('Save Brand CSS Policy');
            echo '</form></div>';
        }
    );
});
