<?php
/**
 * Unified Tour & Property Pricing Breakdown and Policy Trace (admin workspace).
 * Exposes mapped cost components, non-CPT global policies (occupancy, age, meal,
 * guide, transport, profit), and direct Inherit/Override controls per post.
 * Never auto-grants capabilities; requires commerce_manage_pricing.
 */
defined('ABSPATH') || exit;

final class MAD4B_Tour_Pricing_Breakdown_V1 {
    public const PAGE = 'mad4b-tour-pricing-breakdown';
    public const CAP = 'commerce_manage_pricing';
    public const NONCE = 'mad4b_tour_pricing_breakdown_save';
    public const SUPPORTED_TYPES = ['tours-and-activities', 'properties'];

    public static function permitted(): bool { return current_user_can(self::CAP); }
    public static function menu(): void {
        add_submenu_page('mad4b-pricing-workspace', 'Pricing Breakdown & Policy Trace', 'Breakdown & Policies', self::CAP, self::PAGE, [self::class, 'page']);
    }
    private static function meta_keys_for_type(string $post_type): array {
        $p = $post_type === 'properties' ? 'property' : 'tour';
        return [
            'amount' => $p . '_start_cost', 'currency' => $p . '_cost_currency', 'basis' => $p . '_cost_basis',
            'profit_mode' => $p . '_profit_override_mode', 'profit_percent' => $p . '_profit_override_percent',
            'sheet_id' => $p . '_cost_source_sheet_id', 'sheet_gid' => $p . '_cost_source_gid',
            'sheet_row' => $p . '_cost_source_row_start', 'sync_status' => $p . '_cost_sync_status',
        ];
    }
    public static function global_policies(): array {
        $profit = [];
        if (class_exists('MAD4B_Tour_Pricing_Control_V1') && method_exists('MAD4B_Tour_Pricing_Control_V1', 'get_profit_policy')) {
            $gp = MAD4B_Tour_Pricing_Control_V1::get_profit_policy(0);
            if (is_array($gp) && !empty($gp['company']) && is_array($gp['company'])) {
                $profit = $gp['company'];
            }
        }
        if (empty($profit) && class_exists('MAD4B_Company_Global_Profit_V1') && method_exists('MAD4B_Company_Global_Profit_V1', 'current')) {
            $cur = MAD4B_Company_Global_Profit_V1::current();
            if (is_array($cur)) $profit = $cur;
        }
        if (empty($profit)) {
            $legacy = get_option('mad4b_company_global_profit_policy_v1', []);
            if (is_array($legacy)) $profit = $legacy;
        }
        return [
            'profit' => is_array($profit) ? $profit : [],
            'age_collection' => get_option('mad4b_age_collection_policy_v1', []),
            'age_occupancy' => get_option('mad4b_age_occupancy_policy_product_types_v1', []),
            'accommodation_weights' => get_option('mad4b_accommodation_weight_policy_global_v1', []),
            'hotel_meal' => get_option('mad4b_hotel_meal_base_policy_v1', []),
            'guide_daily' => get_option('mad4b_guide_daily_base_cost_v1', []),
            'transport_self' => get_option('mad4b_transport_self_pricing_controls_v1', []),
        ];
    }
    public static function effective_profit(int $post_id, string $post_type, array $global_profit): array {
        $keys = self::meta_keys_for_type($post_type);
        $mode = (string) get_post_meta($post_id, $keys['profit_mode'], true);
        $pct_raw = get_post_meta($post_id, $keys['profit_percent'], true);
        $gm = (string) ($global_profit['method'] ?? 'target_margin_percent');
        $gp = isset($global_profit['percent']) && is_numeric($global_profit['percent']) ? (float) $global_profit['percent'] : 0.0;
        if ($mode !== '' && $mode !== 'inherit' && is_numeric($pct_raw)) {
            return ['source' => 'override', 'method' => $mode, 'percent' => max(0.0, min(80.0, (float) $pct_raw)), 'global_method' => $gm, 'global_percent' => $gp];
        }
        return ['source' => 'inherit', 'method' => $gm, 'percent' => $gp, 'global_method' => $gm, 'global_percent' => $gp];
    }
    public static function compute_sell_preview(float $cost, string $method, float $percent): ?float {
        if ($cost <= 0) return null;
        $p = max(0.0, min(80.0, $percent));
        if ($method === 'markup_percent') return round($cost * (1.0 + ($p / 100.0)), 2);
        $denom = 1.0 - ($p / 100.0);
        return $denom > 0.0 ? round($cost / $denom, 2) : null;
    }
    public static function inspect_post(int $post_id, int $adults = 2, int $children = 0, int $infants = 0): array {
        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, self::SUPPORTED_TYPES, true)) return ['error' => 'invalid_post'];
        $keys = self::meta_keys_for_type($post->post_type);
        $policies = self::global_policies();
        $profit = self::effective_profit($post_id, $post->post_type, $policies['profit']);
        $base_cost_raw = get_post_meta($post_id, $keys['amount'], true);
        $base_cost = is_numeric($base_cost_raw) ? (float) $base_cost_raw : 0.0;
        $base_currency = (string) (get_post_meta($post_id, $keys['currency'], true) ?: 'USD');
        $base_basis = (string) (get_post_meta($post_id, $keys['basis'], true) ?: 'per_person');
        $components = [[
            'group' => 'Primary Post Cost', 'label' => $post->post_type . ' (' . $keys['amount'] . ')',
            'source' => 'post_meta', 'amount' => $base_cost > 0 ? $base_cost : null,
            'currency' => $base_currency, 'basis' => $base_basis, 'status' => $base_cost > 0 ? 'mapped' : 'missing',
            'sync_status' => (string) (get_post_meta($post_id, $keys['sync_status'], true) ?: '—'),
            'edit_url' => get_edit_post_link($post_id, ''),
        ]];
        if (class_exists('MAD4B_Cost_Source_Registry_V1') && method_exists('MAD4B_Cost_Source_Registry_V1', 'mappings')) {
            foreach (MAD4B_Cost_Source_Registry_V1::mappings() as $key => $m) {
                if (($m['kind'] ?? '') !== 'taxonomy') continue;
                $tax = (string) ($m['slug'] ?? '');
                if ($tax === '' || !taxonomy_exists($tax)) continue;
                $terms = wp_get_post_terms($post_id, $tax);
                if (is_wp_error($terms) || empty($terms)) continue;
                foreach ($terms as $term) {
                    $amt = get_term_meta($term->term_id, (string) ($m['amount_field'] ?? ''), true);
                    $cur = !empty($m['currency_field']) ? get_term_meta($term->term_id, $m['currency_field'], true) : ($m['currency'] ?? 'USD');
                    $bas = !empty($m['basis_field']) ? get_term_meta($term->term_id, $m['basis_field'], true) : ($m['basis'] ?? '');
                    $sync = !empty($m['sync_status_field']) ? get_term_meta($term->term_id, $m['sync_status_field'], true) : '';
                    $num = is_numeric($amt) ? (float) $amt : null;
                    $components[] = [
                        'group' => 'Taxonomy: ' . $tax, 'label' => $term->name . ' (' . ($m['amount_field'] ?? '') . ')',
                        'source' => 'registry:' . $key, 'amount' => ($num !== null && $num > 0) ? $num : null,
                        'currency' => (string) ($cur ?: ($m['currency'] ?? 'USD')), 'basis' => (string) ($bas ?: ($m['basis'] ?? '')),
                        'status' => ($num !== null && $num > 0) ? 'reverify' : 'missing',
                        'sync_status' => (string) ($sync ?: '—'), 'edit_url' => get_edit_term_link($term->term_id, $tax),
                    ];
                }
            }
        }
        $age_mode = (string) (get_post_meta($post_id, '_mad4b_age_occupancy_override_mode', true) ?: 'inherit');
        $age_data = get_post_meta($post_id, '_mad4b_age_occupancy_override_v1', true);
        if (!is_array($age_data)) $age_data = [];
        $unit_sell = self::compute_sell_preview($base_cost, $profit['method'], $profit['percent']);
        $cp = ($age_mode === 'custom' && isset($age_data['child_rate_percent']) && is_numeric($age_data['child_rate_percent'])) ? (float) $age_data['child_rate_percent'] : 100.0;
        $ip = ($age_mode === 'custom' && isset($age_data['infant_rate_percent']) && is_numeric($age_data['infant_rate_percent'])) ? (float) $age_data['infant_rate_percent'] : 0.0;
        $party_est = $unit_sell !== null ? round($unit_sell * ($adults + ($children * ($cp / 100.0)) + ($infants * ($ip / 100.0))), 2) : null;
        return compact('post_id', 'keys', 'base_cost', 'base_currency', 'base_basis', 'profit', 'policies', 'components') + [
            'post_type' => $post->post_type, 'title' => $post->post_title, 'unit_sell_preview' => $unit_sell,
            'party' => compact('adults', 'children', 'infants'), 'party_sell_estimate' => $party_est,
            'age_override_mode' => $age_mode, 'age_override_data' => $age_data,
        ];
    }
    public static function save(): void {
        if (!self::permitted()) wp_die('Forbidden', 'Forbidden', ['response' => 403]);
        check_admin_referer(self::NONCE);
        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, self::SUPPORTED_TYPES, true)) wp_die('Invalid post', 'Invalid', ['response' => 400]);
        $keys = self::meta_keys_for_type($post->post_type);
        $pm = isset($_POST['profit_override_mode']) ? sanitize_key((string) wp_unslash($_POST['profit_override_mode'])) : 'inherit';
        if (!in_array($pm, ['inherit', 'target_margin_percent', 'markup_percent'], true)) $pm = 'inherit';
        update_post_meta($post_id, $keys['profit_mode'], $pm);
        if ($pm === 'inherit') delete_post_meta($post_id, $keys['profit_percent']);
        else update_post_meta($post_id, $keys['profit_percent'], isset($_POST['profit_override_percent']) && is_numeric($_POST['profit_override_percent']) ? max(0.0, min(80.0, (float) $_POST['profit_override_percent'])) : 0.0);
        $am = isset($_POST['age_occupancy_override_mode']) ? sanitize_key((string) wp_unslash($_POST['age_occupancy_override_mode'])) : 'inherit';
        if (!in_array($am, ['inherit', 'custom'], true)) $am = 'inherit';
        update_post_meta($post_id, '_mad4b_age_occupancy_override_mode', $am);
        if ($am === 'inherit') delete_post_meta($post_id, '_mad4b_age_occupancy_override_v1');
        else update_post_meta($post_id, '_mad4b_age_occupancy_override_v1', [
            'infant_max_age' => isset($_POST['infant_max_age']) && is_numeric($_POST['infant_max_age']) ? max(0.0, min(5.0, (float) $_POST['infant_max_age'])) : 1.99,
            'child_max_age' => isset($_POST['child_max_age']) && is_numeric($_POST['child_max_age']) ? max(2.0, min(17.99, (float) $_POST['child_max_age'])) : 11.99,
            'child_rate_percent' => isset($_POST['child_rate_percent']) && is_numeric($_POST['child_rate_percent']) ? max(0.0, min(100.0, (float) $_POST['child_rate_percent'])) : 100.0,
            'infant_rate_percent' => isset($_POST['infant_rate_percent']) && is_numeric($_POST['infant_rate_percent']) ? max(0.0, min(100.0, (float) $_POST['infant_rate_percent'])) : 0.0,
            'updated_at' => gmdate('c'), 'updated_by' => get_current_user_id(),
        ]);
        $a = isset($_POST['adults']) ? max(1, (int) $_POST['adults']) : 2;
        $c = isset($_POST['children']) ? max(0, (int) $_POST['children']) : 0;
        $i = isset($_POST['infants']) ? max(0, (int) $_POST['infants']) : 0;
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE . '&post_id=' . $post_id . '&adults=' . $a . '&children=' . $c . '&infants=' . $i . '&updated=1'));
        exit;
    }
    public static function page(): void {
        if (!self::permitted()) wp_die('Forbidden', 'Forbidden', ['response' => 403]);
        $post_id = isset($_GET['post_id']) ? (int) $_GET['post_id'] : 0;
        $adults = isset($_GET['adults']) ? max(1, (int) $_GET['adults']) : 2;
        $children = isset($_GET['children']) ? max(0, (int) $_GET['children']) : 0;
        $infants = isset($_GET['infants']) ? max(0, (int) $_GET['infants']) : 0;
        $posts = get_posts(['post_type' => self::SUPPORTED_TYPES, 'post_status' => 'publish', 'numberposts' => 150, 'orderby' => 'title', 'order' => 'ASC']);
        echo '<div class="wrap"><h1>Pricing Breakdown &amp; Policy Trace</h1>';
        echo '<p>Inspect mapped cost components, active non-CPT policies (occupancy, ages, meals, guide, transport, profit), and switch between <strong>Inherit</strong> and <strong>Override</strong> per Tour or Property.</p>';
        if (!empty($_GET['updated'])) echo '<div class="notice notice-success is-dismissible"><p>Policy overrides saved for this item.</p></div>';
        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '" style="margin:12px 0;"><input type="hidden" name="page" value="' . esc_attr(self::PAGE) . '">';
        echo '<label>Item <select name="post_id"><option value="0">— Select Tour or Property —</option>';
        foreach ($posts as $p) echo '<option value="' . esc_attr((string) $p->ID) . '"' . selected($post_id, $p->ID, false) . '>' . esc_html('[' . $p->post_type . '] ' . $p->post_title . ' (#' . $p->ID . ')') . '</option>';
        echo '</select></label> <label>Adults <input type="number" name="adults" min="1" max="50" value="' . (int) $adults . '" style="width:65px;"></label> ';
        echo '<label>Children <input type="number" name="children" min="0" max="30" value="' . (int) $children . '" style="width:65px;"></label> ';
        echo '<label>Infants <input type="number" name="infants" min="0" max="20" value="' . (int) $infants . '" style="width:65px;"></label> <button type="submit" class="button button-primary">Analyze</button></form>';
        if ($post_id > 0) {
            $d = self::inspect_post($post_id, $adults, $children, $infants);
            if (!empty($d['error'])) { echo '<div class="notice notice-error inline"><p>Invalid post.</p></div></div>'; return; }
            $pr = $d['profit'];
            echo '<h2>' . esc_html($d['title']) . ' <code>' . esc_html($d['post_type']) . ' #' . (int) $d['post_id'] . '</code></h2>';
            echo '<p><a class="button" href="' . esc_url((string) get_edit_post_link($post_id, '')) . '">Edit Item</a> ';
            echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=mad4b-product-cost-review&post_id=' . $post_id)) . '">Cost Review Ledger</a> ';
            echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=mad4b-cost-source-registry')) . '">Cost Source Registry</a></p>';
            echo '<table class="widefat striped" style="max-width:960px;margin-bottom:16px;"><tbody>';
            echo '<tr><th>Base Cost</th><td>' . ($d['base_cost'] > 0 ? esc_html(number_format($d['base_cost'], 2) . ' ' . $d['base_currency'] . ' (' . $d['base_basis'] . ')') : '<em>Missing</em>') . '</td>';
            echo '<th>Effective Profit</th><td><strong>' . esc_html(strtoupper($pr['source'])) . '</strong> — ' . esc_html($pr['method'] . ' ' . number_format($pr['percent'], 2) . '%') . ' <small>(global: ' . esc_html($pr['global_method'] . ' ' . number_format($pr['global_percent'], 2) . '%') . ')</small></td></tr>';
            echo '<tr><th>Unit Sell Preview</th><td>' . ($d['unit_sell_preview'] !== null ? '<strong>' . esc_html(number_format($d['unit_sell_preview'], 2) . ' ' . $d['base_currency']) . '</strong>' : '—') . '</td>';
            echo '<th>Party Estimate (' . (int) $adults . 'A/' . (int) $children . 'C/' . (int) $infants . 'I)</th><td>' . ($d['party_sell_estimate'] !== null ? '<strong>' . esc_html(number_format($d['party_sell_estimate'], 2) . ' ' . $d['base_currency']) . '</strong> <small>(age: ' . esc_html($d['age_override_mode']) . ')</small>' : '—') . '</td></tr></tbody></table>';
            echo '<h3>1. Mapped Cost Components</h3><table class="widefat striped"><thead><tr><th>Group</th><th>Component</th><th>Source</th><th>Amount</th><th>Currency / Basis</th><th>Sync</th><th>Status</th><th>Action</th></tr></thead><tbody>';
            foreach ($d['components'] as $c) echo '<tr><td>' . esc_html($c['group']) . '</td><td>' . esc_html($c['label']) . '</td><td><code>' . esc_html($c['source']) . '</code></td><td>' . ($c['amount'] !== null ? esc_html(number_format($c['amount'], 2)) : '—') . '</td><td>' . esc_html($c['currency'] . ' / ' . $c['basis']) . '</td><td>' . esc_html($c['sync_status']) . '</td><td>' . esc_html($c['status']) . '</td><td>' . (!empty($c['edit_url']) ? '<a href="' . esc_url((string) $c['edit_url']) . '">Edit</a>' : '—') . '</td></tr>';
            echo '</tbody></table>';
            $pm = (string) (get_post_meta($post_id, $d['keys']['profit_mode'], true) ?: 'inherit');
            $pp = (string) get_post_meta($post_id, $d['keys']['profit_percent'], true);
            $am = $d['age_override_mode']; $ad = $d['age_override_data'];
            echo '<h3 style="margin-top:20px;">2. Inherit / Override Controls</h3><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="background:#fff;border:1px solid #c3c4c7;padding:14px;max-width:960px;">';
            wp_nonce_field(self::NONCE);
            echo '<input type="hidden" name="action" value="mad4b_tour_pricing_breakdown_save"><input type="hidden" name="post_id" value="' . (int) $post_id . '"><input type="hidden" name="adults" value="' . (int) $adults . '"><input type="hidden" name="children" value="' . (int) $children . '"><input type="hidden" name="infants" value="' . (int) $infants . '">';
            echo '<p><strong>Profit Policy:</strong> <select name="profit_override_mode">';
            foreach (['inherit' => 'Inherit Company Default', 'target_margin_percent' => 'Override: Target Margin %', 'markup_percent' => 'Override: Markup %'] as $k => $lbl) echo '<option value="' . esc_attr($k) . '"' . selected($pm, $k, false) . '>' . esc_html($lbl) . '</option>';
            echo '</select> <label>Percent (0–80) <input type="number" step="0.01" min="0" max="80" name="profit_override_percent" value="' . esc_attr($pp) . '" style="width:90px;"></label></p>';
            echo '<p><strong>Occupancy / Age Policy:</strong> <select name="age_occupancy_override_mode"><option value="inherit"' . selected($am, 'inherit', false) . '>Inherit Global</option><option value="custom"' . selected($am, 'custom', false) . '>Custom Override</option></select></p>';
            echo '<p><label>Infant max age <input type="number" step="0.01" min="0" max="5" name="infant_max_age" value="' . esc_attr((string) ($ad['infant_max_age'] ?? 1.99)) . '" style="width:80px;"></label> ';
            echo '<label>Child max age <input type="number" step="0.01" min="2" max="17.99" name="child_max_age" value="' . esc_attr((string) ($ad['child_max_age'] ?? 11.99)) . '" style="width:80px;"></label> ';
            echo '<label>Child rate % <input type="number" step="0.1" min="0" max="100" name="child_rate_percent" value="' . esc_attr((string) ($ad['child_rate_percent'] ?? 100)) . '" style="width:80px;"></label> ';
            echo '<label>Infant rate % <input type="number" step="0.1" min="0" max="100" name="infant_rate_percent" value="' . esc_attr((string) ($ad['infant_rate_percent'] ?? 0)) . '" style="width:80px;"></label></p>';
            echo '<button type="submit" class="button button-primary">Save Inherit / Override Settings</button></form>';
            echo '<h3 style="margin-top:20px;">3. Active Global Non-CPT Policies</h3><table class="widefat striped" style="max-width:960px;"><thead><tr><th>Policy</th><th>Option Key</th><th>Snapshot</th></tr></thead><tbody>';
            foreach ([['Company Profit','mad4b_company_policy_registry_v2 (pricing.company.profit)',$d['policies']['profit']],['Age Brackets','mad4b_age_collection_policy_v1',$d['policies']['age_collection']],['Age & Occupancy','mad4b_age_occupancy_policy_product_types_v1',$d['policies']['age_occupancy']],['Accommodation Weights','mad4b_accommodation_weight_policy_global_v1',$d['policies']['accommodation_weights']],['Hotel Meal Base','mad4b_hotel_meal_base_policy_v1',$d['policies']['hotel_meal']],['Guide Daily Base','mad4b_guide_daily_base_cost_v1',$d['policies']['guide_daily']],['Transport Self-Pricing','mad4b_transport_self_pricing_controls_v1',$d['policies']['transport_self']]] as [$lbl,$ok,$val]) echo '<tr><td><strong>'.esc_html($lbl).'</strong></td><td><code>'.esc_html($ok).'</code></td><td><code style="white-space:pre-wrap;">'.esc_html(wp_json_encode($val,JSON_UNESCAPED_UNICODE)).'</code></td></tr>';
            echo '</tbody></table>';
        }
        echo '</div>';
    }
    public static function apply_overrides(int $post_id, array $in): array {
        $post = get_post($post_id);
        if (!$post || !in_array($post->post_type, self::SUPPORTED_TYPES, true)) return ['error' => 'invalid_post'];
        $keys = self::meta_keys_for_type($post->post_type);
        if (isset($in['profit_override_mode'])) {
            $pm = sanitize_key((string) $in['profit_override_mode']);
            if (!in_array($pm, ['inherit', 'target_margin_percent', 'markup_percent'], true)) $pm = 'inherit';
            update_post_meta($post_id, $keys['profit_mode'], $pm);
            if ($pm === 'inherit') delete_post_meta($post_id, $keys['profit_percent']);
            elseif (isset($in['profit_override_percent']) && is_numeric($in['profit_override_percent'])) {
                update_post_meta($post_id, $keys['profit_percent'], max(0.0, min(80.0, (float) $in['profit_override_percent'])));
            }
        }
        if (isset($in['age_occupancy_override_mode'])) {
            $am = sanitize_key((string) $in['age_occupancy_override_mode']);
            if (!in_array($am, ['inherit', 'custom'], true)) $am = 'inherit';
            update_post_meta($post_id, '_mad4b_age_occupancy_override_mode', $am);
            if ($am === 'inherit') delete_post_meta($post_id, '_mad4b_age_occupancy_override_v1');
            else update_post_meta($post_id, '_mad4b_age_occupancy_override_v1', [
                'infant_max_age' => isset($in['infant_max_age']) && is_numeric($in['infant_max_age']) ? max(0.0, min(5.0, (float) $in['infant_max_age'])) : 1.99,
                'child_max_age' => isset($in['child_max_age']) && is_numeric($in['child_max_age']) ? max(2.0, min(17.99, (float) $in['child_max_age'])) : 11.99,
                'child_rate_percent' => isset($in['child_rate_percent']) && is_numeric($in['child_rate_percent']) ? max(0.0, min(100.0, (float) $in['child_rate_percent'])) : 100.0,
                'infant_rate_percent' => isset($in['infant_rate_percent']) && is_numeric($in['infant_rate_percent']) ? max(0.0, min(100.0, (float) $in['infant_rate_percent'])) : 0.0,
                'updated_at' => gmdate('c'), 'updated_by' => get_current_user_id(),
            ]);
        }
        return self::inspect_post($post_id);
    }
    public static function register_rest_routes(): void {
        register_rest_route('mad4b-pricing/v1', '/breakdown/(?P<id>\d+)', [
            'methods' => 'GET', 'permission_callback' => [self::class, 'permitted'],
            'callback' => static fn($req) => self::inspect_post((int) $req['id'], max(1, (int) ($req->get_param('adults') ?: 2)), max(0, (int) ($req->get_param('children') ?: 0)), max(0, (int) ($req->get_param('infants') ?: 0))),
        ]);
        register_rest_route('mad4b-pricing/v1', '/breakdown/(?P<id>\d+)/overrides', [
            'methods' => 'POST', 'permission_callback' => [self::class, 'permitted'],
            'callback' => static fn($req) => self::apply_overrides((int) $req['id'], (array) $req->get_json_params()),
        ]);
        register_rest_route('mad4b-pricing/v1', '/global-policies', [
            'methods' => 'GET', 'permission_callback' => [self::class, 'permitted'],
            'callback' => static fn() => self::global_policies(),
        ]);
    }
    public static function register_abilities(): void {
        if (!function_exists('wp_register_ability')) return;
        foreach ([
            'mad4b/pricing-breakdown-inspect' => ['Inspect Tour/Property Pricing Breakdown', 'Inspect mapped cost components, global policies, and price preview.', true, static fn($in = []) => self::inspect_post((int) ($in['post_id'] ?? 0), max(1, (int) ($in['adults'] ?? 2)), max(0, (int) ($in['children'] ?? 0)), max(0, (int) ($in['infants'] ?? 0)))],
            'mad4b/pricing-breakdown-set-overrides' => ['Set Profit or Occupancy Policy Override', 'Switch a Tour or Property between Inherit and Override for profit or age/occupancy policy.', false, static fn($in = []) => self::apply_overrides((int) ($in['post_id'] ?? 0), is_array($in) ? $in : [])],
        ] as $name => [$label, $desc, $ro, $cb]) {
            if (function_exists('wp_has_ability') && wp_has_ability($name)) continue;
            wp_register_ability($name, [
                'label' => $label, 'description' => $desc, 'category' => 'mad4b-pricing',
                'input_schema' => ['type' => 'object', 'additionalProperties' => true],
                'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                'permission_callback' => [self::class, 'permitted'], 'execute_callback' => $cb,
                'meta' => ['show_in_rest' => true, 'annotations' => ['readonly' => $ro]],
            ]);
        }
    }
    public static function cli_dispatch(array $args, array $assoc): void {
        $sub = $args[0] ?? 'policies';
        if ($sub === 'inspect') {
            $id = (int) ($args[1] ?? 0);
            WP_CLI::line(wp_json_encode(self::inspect_post($id, max(1, (int) ($assoc['adults'] ?? 2)), max(0, (int) ($assoc['children'] ?? 0)), max(0, (int) ($assoc['infants'] ?? 0))), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            return;
        }
        WP_CLI::line(wp_json_encode(self::global_policies(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
    public static function boot(): void {
        add_action('admin_menu', [self::class, 'menu'], 873);
        add_action('admin_post_mad4b_tour_pricing_breakdown_save', [self::class, 'save']);
        add_action('rest_api_init', [self::class, 'register_rest_routes']);
        add_action('wp_abilities_api_init', [self::class, 'register_abilities'], 47);
        if (defined('WP_CLI') && WP_CLI) WP_CLI::add_command('mad4b pricing-breakdown', [self::class, 'cli_dispatch']);
    }
}
MAD4B_Tour_Pricing_Breakdown_V1::boot();
