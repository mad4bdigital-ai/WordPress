<?php
defined('ABSPATH') || exit;

final class MAD4B_SCP_Agentic_Discovery_Alerts {
    public const NS = 'mad4b/v1';

    public static function evaluate(): array {
        $checks = []; $alerts = [];
        $llms = ABSPATH . 'llms.txt';
        $llms_raw = is_file($llms) ? (string) file_get_contents($llms) : '';
        $llms_ok = ($llms_raw !== '' && str_starts_with(ltrim($llms_raw), '# ') && strpos($llms_raw, '&#039;') === false);
        $checks['llms_txt'] = ['ok' => $llms_ok, 'bytes' => strlen($llms_raw)];
        if (!$llms_ok) $alerts[] = 'llms_txt_missing_or_invalid';

        $ard = ABSPATH . '.well-known/ard.json';
        $ard_data = is_file($ard) ? json_decode((string) file_get_contents($ard), true) : null;
        $ard_ok = is_array($ard_data) && isset($ard_data['entries']) && is_array($ard_data['entries']) && count($ard_data['entries']) > 0;
        if ($ard_ok) {
            foreach ($ard_data['entries'] as $e) {
                if (!is_array($e) || !str_starts_with((string) ($e['identifier'] ?? ''), 'urn:air:') || empty($e['url']) || str_ends_with((string) $e['url'], '/destinations/')) {
                    $ard_ok = false; break;
                }
            }
        }
        $checks['ard_manifest'] = ['ok' => $ard_ok, 'entries' => is_array($ard_data['entries'] ?? null) ? count($ard_data['entries']) : 0];
        if (!$ard_ok) $alerts[] = 'ard_manifest_invalid_or_404_entry';

        $pol_ok = function_exists('mad4b_agentic_build_llms_txt') && function_exists('mad4b_agentic_channel_public') && is_array(get_option('service-activation', null)) && is_array(get_option('destination-activation', null));
        $checks['policy_alignment'] = ['ok' => $pol_ok];
        if (!$pol_ok) $alerts[] = 'agentic_policy_alignment_missing';

        // Sitemap policy guards (CPTs + out-of-policy countries)
        $leaked_cpts = []; $excluded_cpts = [];
        if (function_exists('mad4b_policy_non_public_cpts')) {
            foreach (mad4b_policy_non_public_cpts() as $cpt) {
                if (apply_filters('rank_math/sitemap/exclude_post_type', false, $cpt)) $excluded_cpts[] = $cpt;
                else $leaked_cpts[] = $cpt;
            }
        } else { $leaked_cpts[] = 'guard_missing'; }
        $leaked_countries = []; $excluded_countries = [];
        $dopt = get_option('destination-activation', []);
        $active_c = is_array($dopt) ? array_map('intval', (array) ($dopt['active_countries'] ?? [])) : [];
        if ($active_c) {
            $all_c = get_terms(['taxonomy' => 'destinations', 'hide_empty' => false, 'meta_key' => 'destination_type', 'meta_value' => 'country']);
            if (is_array($all_c)) {
                foreach ($all_c as $t) {
                    if (in_array((int) $t->term_id, $active_c, true)) continue;
                    if (apply_filters('rank_math/sitemap/exclude_term', false, (int) $t->term_id, 'destinations')) $excluded_countries[] = $t->name;
                    else $leaked_countries[] = $t->name;
                }
            }
        }
        $sm_ok = empty($leaked_cpts) && empty($leaked_countries);
        $checks['sitemap_policy_guards'] = ['ok' => $sm_ok, 'excluded_cpts' => count($excluded_cpts), 'excluded_countries' => $excluded_countries, 'leaked_cpts' => $leaked_cpts, 'leaked_countries' => $leaked_countries];
        if (!$sm_ok) $alerts[] = 'sitemap_policy_leak_detected';

        // Frontend search policy guard
        $srch_hook = has_action('pre_get_posts', 'mad4b_policy_search_guard') !== false;
        $srch_cpts = function_exists('mad4b_policy_allowed_search_cpts') ? mad4b_policy_allowed_search_cpts() : [];
        $srch_ok = $srch_hook && !empty($srch_cpts);
        $checks['search_policy_guard'] = ['ok' => $srch_ok, 'allowed_cpts' => $srch_cpts];
        if (!$srch_ok) $alerts[] = 'search_policy_guard_missing';

        // Dynamic account/login route discovery (nav menus + WC option + WP core)
        $login = function_exists('mad4b_agentic_discover_login_urls') ? mad4b_agentic_discover_login_urls() : ['urls' => [], 'sources' => [], 'in_nav_menu' => false];
        $checks['account_login_discovery'] = ['ok' => !empty($login['urls']), 'count' => count($login['urls']), 'sources' => $login['sources'], 'in_nav_menu' => $login['in_nav_menu']];
        if (empty($login['urls'])) $alerts[] = 'login_routes_empty';

        // MCP handshake REST route awareness
        $routes = function_exists('rest_get_server') ? rest_get_server()->get_routes() : [];
        $hs_ok = isset($routes['/mad4b/v1/mcp-handshake']);
        $checks['mcp_handshake'] = ['ok' => $hs_ok];
        if (!$hs_ok) $alerts[] = 'mcp_handshake_route_missing';

        return ['ok' => empty($alerts), 'checks' => $checks, 'alerts' => $alerts, 'checked_at' => gmdate('c')];
    }

    public static function register(): void {
        add_action('rest_api_init', static function(): void {
            register_rest_route(self::NS, '/agentic-discovery', [
                'methods' => 'GET',
                'permission_callback' => static fn(): bool => current_user_can('manage_options'),
                'callback' => static fn(): array => self::evaluate(),
            ]);
        });
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('mad4b agentic-discovery', static function(): void {
                \WP_CLI::line((string) wp_json_encode(self::evaluate(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            });
        }
    }
}
