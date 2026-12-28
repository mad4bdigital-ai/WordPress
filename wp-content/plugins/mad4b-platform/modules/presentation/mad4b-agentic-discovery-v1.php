<?php
if (!defined('ABSPATH')) exit;

function mad4b_agentic_channel_public(string $svc): bool {
    $opt = get_option('service-activation', []);
    if (!is_array($opt)) return false;
    $active = array_map('strval', (array) ($opt['active_services'] ?? []));
    $mode = (string) ($opt[$svc . '_channel_mode'] ?? 'disabled');
    return in_array($svc, $active, true) && in_array($mode, ['standalone', 'standalone_and_tour'], true);
}

function mad4b_agentic_default_lang(): string {
    return (string) apply_filters('wpml_default_language', '');
}

function mad4b_agentic_is_default_lang_post(int $post_id): bool {
    $def = mad4b_agentic_default_lang();
    if ($def === '') return true;
    $lang = apply_filters('wpml_post_language_details', null, $post_id);
    if (!is_array($lang) || empty($lang['language_code'])) return true;
    return (string) $lang['language_code'] === $def;
}

add_action('wp_head', static function(): void {
    if (is_admin()) return;
    echo '<link rel="ard" href="' . esc_url(home_url('/.well-known/ard.json')) . '">' . "\n";
}, 5);

function mad4b_agentic_build_llms_txt(): string {
    $name = html_entity_decode((string) get_bloginfo('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $desc = trim(html_entity_decode((string) get_bloginfo('description'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($desc === '') $desc = 'Curated tours, excursions, and travel experiences.';
    $lines = ["# {$name}", '', "> {$desc}", '', '## Key Pages & Archives', ''];
    $lines[] = '- [Home](' . home_url('/') . '): Main landing page and search.';
    $svc_map = ['tours' => ['tours-and-activities', 'Tours & Activities'], 'properties' => ['properties', 'Properties & Stays'], 'transportations' => ['transportations', 'Transportations']];
    foreach ($svc_map as $svc => [$cpt, $lbl]) {
        if (!mad4b_agentic_channel_public($svc)) continue;
        $u = get_post_type_archive_link($cpt);
        if ($u) $lines[] = "- [{$lbl}]({$u}): Active {$svc} catalog.";
    }
    foreach (['post' => 'Blog', 'help-center' => 'Help Center'] as $cpt => $lbl) {
        $u = get_post_type_archive_link($cpt);
        if ($u) $lines[] = "- [{$lbl}]({$u}): Latest articles and guides.";
    }
    $skip = ['cart', 'checkout', 'my-account', 'shop', 'erp-subscription', 'image-attribution', 'privacy-policy', 'terms-and-conditions', 'home'];
    $pages = get_posts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 40, 'orderby' => 'menu_order title', 'order' => 'ASC']);
    $p_lines = []; $seen = [];
    foreach ($pages as $pg) {
        if (in_array($pg->post_name, $skip, true) || !mad4b_agentic_is_default_lang_post((int) $pg->ID)) continue;
        $u = get_permalink($pg->ID);
        if (!$u || isset($seen[$u])) continue;
        $seen[$u] = true;
        $p_lines[] = '- [' . html_entity_decode($pg->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8') . "]({$u})";
    }
    if ($p_lines) { $lines[] = ''; $lines[] = '## Pages'; $lines[] = ''; $lines = array_merge($lines, array_slice($p_lines, 0, 12)); }
    $opt = get_option('destination-activation', []);
    $active = is_array($opt) ? array_map('intval', (array) ($opt['active_countries'] ?? [])) : [];
    $d_terms = get_terms(['taxonomy' => 'destinations', 'hide_empty' => true, 'include' => $active ?: [0]]);
    if (is_array($d_terms) && !is_wp_error($d_terms) && $d_terms) {
        $lines[] = ''; $lines[] = '## Active Destinations'; $lines[] = '';
        foreach ($d_terms as $t) {
            if ((string) get_term_meta($t->term_id, 'destination_public_status', true) !== '1') continue;
            $u = get_term_link($t);
            if (!is_wp_error($u)) $lines[] = "- [{$t->name}]({$u})";
        }
    }
    if (mad4b_agentic_channel_public('tours')) {
        $tt = get_terms(['taxonomy' => 'tour-types', 'hide_empty' => true, 'number' => 15]);
        if (is_array($tt) && !is_wp_error($tt) && $tt) {
            $lines[] = ''; $lines[] = '## Tour Categories'; $lines[] = '';
            foreach ($tt as $t) {
                $u = get_term_link($t);
                if (!is_wp_error($u)) $lines[] = "- [{$t->name}]({$u})";
            }
        }
    }
    $lines[] = ''; $lines[] = '## Optional'; $lines[] = '';
    $lines[] = '- [ARD Manifest](' . home_url('/.well-known/ard.json') . '): Agentic Resource Discovery manifest.';
    $lines[] = '- [XML Sitemap](' . home_url('/sitemap_index.xml') . '): Full crawlable sitemap.';
    return implode("\n", $lines) . "\n";
}

function mad4b_agentic_build_ard_json(): string {
    $host = (string) parse_url(home_url('/'), PHP_URL_HOST);
    $name = html_entity_decode((string) get_bloginfo('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $entries = [[
        'identifier' => "urn:air:{$host}:docs:llms-txt",
        'displayName' => "{$name} — LLM Site Guide",
        'type' => 'text/markdown',
        'url' => home_url('/llms.txt'),
        'representativeQueries' => ["{$name} overview and travel guide", 'Active tours and destinations', 'Site navigation and articles'],
    ]];
    if (mad4b_agentic_channel_public('tours')) {
        $u = get_post_type_archive_link('tours-and-activities') ?: home_url('/');
        $entries[] = ['identifier' => "urn:air:{$host}:catalog:tours", 'displayName' => "{$name} — Tours Catalog", 'type' => 'text/html', 'url' => $u, 'representativeQueries' => ['Search and book tours and activities', 'Filter tours by destination and dates', 'Day tours and multi-day packages']];
    }
    if (mad4b_agentic_channel_public('properties')) {
        $u = get_post_type_archive_link('properties');
        if ($u) $entries[] = ['identifier' => "urn:air:{$host}:catalog:properties", 'displayName' => "{$name} — Properties", 'type' => 'text/html', 'url' => $u, 'representativeQueries' => ['Hotels and stays catalog', 'Compare accommodations']];
    }
    if (mad4b_agentic_channel_public('transportations')) {
        $u = get_post_type_archive_link('transportations');
        if ($u) $entries[] = ['identifier' => "urn:air:{$host}:catalog:transportations", 'displayName' => "{$name} — Transportations", 'type' => 'text/html', 'url' => $u, 'representativeQueries' => ['Private transfers and transportation', 'Airport pickup options']];
    }
    $opt = get_option('destination-activation', []);
    $active = is_array($opt) ? array_map('intval', (array) ($opt['active_countries'] ?? [])) : [];
    $d_terms = get_terms(['taxonomy' => 'destinations', 'hide_empty' => true, 'include' => $active ?: [0]]);
    if (is_array($d_terms) && !is_wp_error($d_terms)) {
        foreach ($d_terms as $t) {
            if ((string) get_term_meta($t->term_id, 'destination_public_status', true) !== '1') continue;
            $u = get_term_link($t);
            if (!is_wp_error($u)) {
                $entries[] = ['identifier' => "urn:air:{$host}:destinations:" . sanitize_title($t->slug), 'displayName' => "{$name} — {$t->name}", 'type' => 'text/html', 'url' => $u, 'representativeQueries' => ["Tours in {$t->name}", "Best things to do in {$t->name}"]];
            }
        }
    }
    return (string) wp_json_encode(['$schema' => 'https://agenticresourcediscovery.org/schemas/v0.91/ard-manifest.schema.json', 'entries' => $entries], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
}

function mad4b_agentic_purge_cache(): void {
    delete_transient('mad4b_llms_txt_v1');
    delete_transient('mad4b_ard_json_v1');
}
add_action('update_option_destination-activation', 'mad4b_agentic_purge_cache');
add_action('update_option_service-activation', 'mad4b_agentic_purge_cache');

add_action('parse_request', static function(): void {
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if ($path === '/llms.txt' || $path === '/.well-known/ard.json') {
        $is_ard = ($path === '/.well-known/ard.json');
        $key = $is_ard ? 'mad4b_ard_json_v1' : 'mad4b_llms_txt_v1';
        $body = get_transient($key);
        if (!is_string($body) || $body === '') {
            $body = $is_ard ? mad4b_agentic_build_ard_json() : mad4b_agentic_build_llms_txt();
            set_transient($key, $body, HOUR_IN_SECONDS);
        }
        status_header(200);
        header('Content-Type: ' . ($is_ard ? 'application/json' : 'text/plain') . '; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        echo $body; exit;
    }
}, 1);

add_action('wp_footer', static function(): void {
    if (is_admin()) return;
    $archive = wp_json_encode(get_post_type_archive_link('tours-and-activities') ?: home_url('/'));
    $ctx = is_front_page() ? 'home' : (is_post_type_archive('tours-and-activities') ? 'tours_archive' : (is_tax('destinations') ? 'destination_archive' : (is_singular('tours-and-activities') ? 'tour_single' : (is_singular('post') ? 'post_single' : (is_singular('help-center') ? 'help_single' : (is_page() ? 'page' : 'archive'))))));
    echo '<script id="mad4b-webmcp-v1" data-context="' . esc_attr($ctx) . '">(function(){var a=' . $archive . ';'
        . 'document.querySelectorAll("form").forEach(function(f){if(f.hasAttribute("toolname"))return;'
        . 'if(f.classList.contains("jet-ajax-search__form")){f.setAttribute("toolname","search_tours");f.setAttribute("tooldescription","Search tours and activities by keyword, dates, destination, and tour type.");}'
        . 'else if(f.classList.contains("frm-fluent-form")||f.id.indexOf("fluentform")!==-1){f.setAttribute("toolname","submit_tour_inquiry");f.setAttribute("tooldescription","Submit a tour inquiry or booking request.");}'
        . '});'
        . 'if(document.modelContext&&typeof document.modelContext.registerTool==="function"){'
        . 'try{document.modelContext.registerTool({name:"search_tours",description:"Navigate to the tours catalog filtered by keyword or destination.",inputSchema:{type:"object",properties:{query:{type:"string"},destination:{type:"string"}},additionalProperties:false},execute:function(args){var u=new URL(a,window.location.origin);if(args&&args.query)u.searchParams.set("s",String(args.query));if(args&&args.destination)u.searchParams.set("destination",String(args.destination));window.location.href=u.toString();return{navigatingTo:u.toString()};}});}catch(e){}'
        . '}})();</script>' . "\n";
}, 98);

// 5. ARD §5.1 robots.txt Agentmap directive
add_filter('robots_txt', static function(string $output): string {
    $line = 'Agentmap: ' . home_url('/.well-known/ard.json');
    if (stripos($output, 'Agentmap:') !== false) return $output;
    return rtrim($output) . "\n\n" . $line . "\n";
}, 20);

function mad4b_agentic_discover_login_urls(): array {
    $urls = []; $seen = []; $sources = [];
    $wc_id = (int) get_option('woocommerce_myaccount_page_id', 0);
    $add = static function(string $u, string $src) use (&$urls, &$seen, &$sources): void {
        $u = trim($u);
        if ($u === '' || isset($seen[$u])) return;
        $seen[$u] = true;
        $urls[] = ['url' => $u, 'source' => $src];
        if (!in_array($src, $sources, true)) $sources[] = $src;
    };
    $menus = wp_get_nav_menus();
    if (is_array($menus)) {
        foreach ($menus as $m) {
            $items = wp_get_nav_menu_items($m->term_id);
            if (!is_array($items)) continue;
            foreach ($items as $it) {
                $u = (string) ($it->url ?? '');
                $p = strtolower((string) parse_url($u, PHP_URL_PATH));
                $is_wc = ($wc_id > 0 && (int) ($it->object_id ?? 0) === $wc_id);
                $is_acc = preg_match("#/(my-account|account|login|sign-in|signin)(/|$)#", $p) === 1;
                if ($is_wc || $is_acc) $add($u, 'nav_menu');
            }
        }
    }
    if ($wc_id > 0 && get_post_status($wc_id) === 'publish') {
        $pu = get_permalink($wc_id);
        if (is_string($pu) && $pu !== '') $add($pu, 'wc_option');
    }
    $add(wp_login_url(), 'wp_core');
    return ['urls' => $urls, 'sources' => $sources, 'in_nav_menu' => in_array('nav_menu', $sources, true)];
}
add_action('wp_update_nav_menu', 'mad4b_agentic_purge_cache');
add_action('update_option_woocommerce_myaccount_page_id', 'mad4b_agentic_purge_cache');

// 6. Standards-based read-only MCP handshake (uses real WP auth, never bypasses auth or leaks secrets)
add_action('rest_api_init', static function(): void {
    register_rest_route('mad4b/v1', '/mcp-handshake', [
        'methods' => 'GET',
        'permission_callback' => '__return_true',
        'callback' => static function(): array {
            $logged_in = is_user_logged_in();
            $res = [
                'protocol' => 'mad4b-mcp-handshake.v1',
                'site' => home_url('/'),
                'authenticated' => $logged_in,
                'auth_methods' => ['wordpress_application_password', 'wp_rest_nonce', 'oauth2_bearer'],
                'login_url' => wp_login_url(),
                'login_routes' => mad4b_agentic_discover_login_urls()['urls'],
                'discovery' => [
                    'llms_txt' => home_url('/llms.txt'),
                    'ard_manifest' => home_url('/.well-known/ard.json'),
                    'agentic_health' => rest_url('mad4b/v1/agentic-discovery'),
                ],
                'public_tools' => ['search_tours'],
            ];
            if ($logged_in) {
                $u = wp_get_current_user();
                $safe_caps = array_values(array_filter(
                    ['read', 'edit_posts', 'publish_posts', 'upload_files', 'edit_pages', 'manage_woocommerce', 'manage_options'],
                    static fn(string $c): bool => current_user_can($c)
                ));
                $res['user'] = [
                    'id' => (int) $u->ID,
                    'display_name' => (string) $u->display_name,
                    'roles' => array_values((array) $u->roles),
                    'capabilities' => $safe_caps,
                ];
                $res['mcp_endpoints'] = [
                    'jet_engine' => rest_url('jet-engine/v1/mcp'),
                    'woocommerce' => rest_url('woocommerce/mcp'),
                    'elementor_proxy' => rest_url('elementor/v1/mcp-proxy'),
                    'agentic_health' => rest_url('mad4b/v1/agentic-discovery'),
                ];
            }
            return $res;
        },
    ]);
});

// 7. Enforce service-activation & destination-activation across sitemaps & public search
function mad4b_policy_non_public_cpts(): array {
    $hide = ['tour-rates', 'units', 'stations', 'train_line', 'shared-vehicle-lines', 'dmcs', 'drivers', 'guides'];
    if (!mad4b_agentic_channel_public('properties')) $hide[] = 'properties';
    if (!mad4b_agentic_channel_public('transportations')) $hide[] = 'transportations';
    if (!mad4b_agentic_channel_public('tours')) $hide[] = 'tours-and-activities';
    return $hide;
}
add_filter('rank_math/sitemap/exclude_post_type', static function($exclude, string $post_type) {
    return in_array($post_type, mad4b_policy_non_public_cpts(), true) ? true : $exclude;
}, 20, 2);
add_filter('rank_math/sitemap/exclude_taxonomy', static function($exclude, string $tax) {
    if ($tax === 'tour-types' && !mad4b_agentic_channel_public('tours')) return true;
    return $exclude;
}, 20, 2);
add_filter('rank_math/sitemap/exclude_term', static function($exclude, int $term_id, string $tax) {
    if ($tax !== 'destinations') return $exclude;
    if (get_term_meta($term_id, 'destination_type', true) !== 'country') return $exclude;
    $opt = get_option('destination-activation', []);
    $active = is_array($opt) ? array_map('intval', (array) ($opt['active_countries'] ?? [])) : [];
    return ($active && !in_array($term_id, $active, true)) ? true : $exclude;
}, 20, 3);
function mad4b_policy_allowed_search_cpts(): array {
    $allow = ['post', 'page'];
    if (mad4b_agentic_channel_public('tours')) $allow[] = 'tours-and-activities';
    if (mad4b_agentic_channel_public('properties')) $allow[] = 'properties';
    if (mad4b_agentic_channel_public('transportations')) $allow[] = 'transportations';
    return $allow;
}
function mad4b_policy_search_guard($q): void {
    if (is_admin() || !$q->is_main_query() || !$q->is_search()) return;
    $pt = $q->get('post_type');
    if (empty($pt) || $pt === 'any') $q->set('post_type', mad4b_policy_allowed_search_cpts());
}
add_action('pre_get_posts', 'mad4b_policy_search_guard', 20);
