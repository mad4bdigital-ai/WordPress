<?php
/**
 * Native Elementor Template Integrity & Cross-Language Drift Audit/Reconcile Operation.
 *
 * Exposes read-only audit and CAS-gated reconcile via REST, WordPress 6.9 Abilities, and WP-CLI.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Elementor_Template_Integrity_V1', false)) {
    final class MAD4B_Elementor_Template_Integrity_V1 {
        public const REST_NAMESPACE = 'mad4b/v1';

        public static function boot(): void {
            add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);
            add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities']);
            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
                \WP_CLI::add_command('mad4b elementor-integrity', [__CLASS__, 'cli_dispatch']);
            }
        }

        public static function register_rest_routes(): void {
            register_rest_route(self::REST_NAMESPACE, '/elementor-templates/audit', [
                'methods'             => 'GET',
                'callback'            => [__CLASS__, 'rest_audit'],
                'permission_callback' => static fn(): bool => current_user_can('manage_options'),
            ]);
            register_rest_route(self::REST_NAMESPACE, '/elementor-templates/reconcile', [
                'methods'             => 'POST',
                'callback'            => [__CLASS__, 'rest_reconcile'],
                'permission_callback' => static fn(): bool => current_user_can('manage_options'),
            ]);
        }

        public static function register_abilities(): void {
            if (!function_exists('wp_register_ability')) {
                return;
            }
            wp_register_ability('mad4b/elementor-template-integrity-audit', [
                'label'               => 'Audit Elementor Template Integrity & WPML Drift',
                'description'         => 'Scans published Elementor templates and pages for broken template/shortcode references and reviews-section layout/JEDV drift across languages.',
                'category'            => 'mad4b-admin',
                'execute_callback'    => static fn(array $input = []): array => self::audit($input),
                'permission_callback' => static fn(): bool => current_user_can('manage_options'),
                'meta'                => ['show_in_rest' => true, 'annotations' => ['readonly' => true]],
            ]);
            wp_register_ability('mad4b/elementor-template-integrity-reconcile', [
                'label'               => 'Reconcile Elementor Template References (CAS-Gated)',
                'description'         => 'Remaps template_id, shortcode [elementor-template id], and query_id references with SHA-256 CAS verification and clears Elementor CSS cache.',
                'category'            => 'mad4b-admin',
                'execute_callback'    => static fn(array $input = []): array => self::reconcile($input),
                'permission_callback' => static fn(): bool => current_user_can('manage_options'),
                'meta'                => ['show_in_rest' => true, 'annotations' => ['readonly' => false]],
            ]);
        }

        /**
         * Pure-function tree inspector for hermetic testing and runtime audits.
         *
         * @param array<int,mixed> $tree
         * @param callable         $status_lookup fn(int $id): string|false
         * @return array{broken_refs:array<int,array<string,mixed>>,reviews_errors:array<int,string>}
         */
        public static function inspect_tree(array $tree, callable $status_lookup): array {
            $broken = [];
            $walk = static function ($nodes) use (&$walk, $status_lookup, &$broken): void {
                if (!is_array($nodes)) {
                    return;
                }
                foreach ($nodes as $n) {
                    if (!is_array($n)) {
                        continue;
                    }
                    $wt = (string) ($n['widgetType'] ?? '');
                    $s  = is_array($n['settings'] ?? null) ? $n['settings'] : [];
                    if ($wt === 'template' && isset($s['template_id']) && ctype_digit((string) $s['template_id'])) {
                        $ref = (int) $s['template_id'];
                        $st  = $status_lookup($ref);
                        if ($st !== 'publish') {
                            $broken[] = ['widget' => 'template', 'widget_id' => (string) ($n['id'] ?? ''), 'target_id' => $ref, 'status' => $st ?: 'missing'];
                        }
                    }
                    if ($wt === 'shortcode' && !empty($s['shortcode']) && is_string($s['shortcode'])) {
                        if (preg_match_all('/\[elementor-template\s+id=["\']?(\d+)["\']?\]/', $s['shortcode'], $mm)) {
                            foreach ($mm[1] as $raw_id) {
                                $ref = (int) $raw_id;
                                $st  = $status_lookup($ref);
                                if ($st !== 'publish') {
                                    $broken[] = ['widget' => 'shortcode', 'widget_id' => (string) ($n['id'] ?? ''), 'target_id' => $ref, 'status' => $st ?: 'missing'];
                                }
                            }
                        }
                    }
                    if (!empty($n['elements']) && is_array($n['elements'])) {
                        $walk($n['elements']);
                    }
                }
            };
            $walk($tree);

            $reviews_errors = [];
            $raw = json_encode($tree);
            if (is_string($raw) && strpos($raw, 'mad4b-role-reviews-section') !== false) {
                $top1 = is_array($tree[1]['settings'] ?? null) ? $tree[1]['settings'] : [];
                $c0   = is_array($tree[1]['elements'][0]['settings'] ?? null) ? $tree[1]['elements'][0]['settings'] : [];
                $c1   = is_array($tree[1]['elements'][1]['settings'] ?? null) ? $tree[1]['elements'][1]['settings'] : [];
                if (($top1['flex_direction'] ?? '') !== 'column') {
                    $reviews_errors[] = 'flex_direction_not_column';
                }
                if (($c0['css_classes'] ?? '') !== 'mad4b-role-reviews-gallery-container') {
                    $reviews_errors[] = 'missing_gallery_container_class';
                }
                if (($c0['jedv_enabled'] ?? '') !== 'yes') {
                    $reviews_errors[] = 'gallery_jedv_disabled';
                }
                if (($c1['jedv_enabled'] ?? '') !== 'yes') {
                    $reviews_errors[] = 'tabs_jedv_disabled';
                }
                if (($c1['jedv_relation'] ?? '') !== 'OR') {
                    $reviews_errors[] = 'tabs_jedv_relation_not_OR';
                }
                $has_qid = false;
                foreach ((array) ($c1['jedv_conditions'] ?? []) as $cond) {
                    if (is_array($cond) && ($cond['jedv_condition'] ?? '') === 'query-has-items' && !empty($cond['query_id'])) {
                        $has_qid = true;
                    }
                }
                if (!$has_qid) {
                    $reviews_errors[] = 'tabs_missing_query_id';
                }
            }

            return ['broken_refs' => $broken, 'reviews_errors' => $reviews_errors];
        }

        /**
         * Pure-function tree remapper for template_id, shortcode [elementor-template id], and query_id.
         *
         * @param array<int,mixed>             $tree
         * @param array<string,array<string,string>> $map
         * @return array{tree:array<int,mixed>,changes:array<int,array<string,string>>}
         */
        public static function remap_tree(array $tree, array $map): array {
            $allowed = ['query_id', 'custom_query_id', 'listing_id', 'filter_id', 'template_id', 'popup_id'];
            $sc_map  = is_array($map['shortcode_template_id'] ?? null) ? $map['shortcode_template_id'] : [];
            $changes = [];

            $walk = static function (&$node) use (&$walk, $allowed, $map, $sc_map, &$changes): void {
                if (!is_array($node)) {
                    return;
                }
                foreach ($node as $k => &$v) {
                    if (in_array($k, $allowed, true) && is_scalar($v) && isset($map[$k][(string) $v])) {
                        $to = (string) $map[$k][(string) $v];
                        if ($to !== (string) $v) {
                            $changes[] = ['field' => $k, 'from' => (string) $v, 'to' => $to];
                            $v = is_int($v) ? (int) $to : $to;
                        }
                    } elseif ($k === 'shortcode' && is_string($v) && !empty($sc_map)) {
                        $next = preg_replace_callback(
                            '/(\[elementor-template\s+id=["\']?)(\d+)(["\']?\])/',
                            static function (array $m) use ($sc_map, &$changes): string {
                                $old = $m[2];
                                if (isset($sc_map[$old]) && (string) $sc_map[$old] !== $old) {
                                    $to = (string) $sc_map[$old];
                                    $changes[] = ['field' => 'shortcode_template_id', 'from' => $old, 'to' => $to];
                                    return $m[1] . $to . $m[3];
                                }
                                return $m[0];
                            },
                            $v
                        );
                        if (is_string($next) && $next !== $v) {
                            $v = $next;
                        }
                    } elseif (is_array($v)) {
                        $walk($v);
                    }
                }
                unset($v);
            };
            $walk($tree);

            return ['tree' => $tree, 'changes' => $changes];
        }

        public static function audit(array $args = []): array {
            global $wpdb;
            $post_types = is_array($args['post_types'] ?? null) ? $args['post_types'] : ['elementor_library', 'page'];
            $safe_types = array_values(array_filter(array_map('sanitize_key', $post_types)));
            if (empty($safe_types)) {
                $safe_types = ['elementor_library', 'page'];
            }
            $in_sql = "'" . implode("','", array_map('esc_sql', $safe_types)) . "'";
            $rows = $wpdb->get_results("
                SELECT p.ID, p.post_type, p.post_title, pm.meta_value AS edata
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_elementor_data'
                WHERE p.post_type IN ({$in_sql}) AND p.post_status = 'publish'
                ORDER BY p.post_type, p.ID
            ");

            $broken_refs = [];
            $reviews_drifts = [];
            $status_lookup = static fn(int $id) => get_post_status($id);

            foreach ((array) $rows as $r) {
                $tree = json_decode((string) $r->edata, true);
                if (!is_array($tree)) {
                    continue;
                }
                $res = self::inspect_tree($tree, $status_lookup);
                foreach ($res['broken_refs'] as $b) {
                    $broken_refs[] = array_merge(['post_id' => (int) $r->ID, 'post_type' => $r->post_type, 'post_title' => $r->post_title], $b);
                }
                if (!empty($res['reviews_errors'])) {
                    $reviews_drifts[] = [
                        'post_id' => (int) $r->ID,
                        'post_title' => $r->post_title,
                        'sha256' => hash('sha256', (string) $r->edata),
                        'errors' => $res['reviews_errors'],
                    ];
                }
            }

            return [
                'scanned_posts'        => count((array) $rows),
                'broken_refs_count'    => count($broken_refs),
                'broken_refs'          => $broken_refs,
                'reviews_drifts_count' => count($reviews_drifts),
                'reviews_drifts'       => $reviews_drifts,
            ];
        }

        public static function reconcile(array $args = []): array {
            global $wpdb;
            $post_id = (int) ($args['post_id'] ?? 0);
            $map = is_array($args['map'] ?? null) ? $args['map'] : [];
            $expected_sha256 = (string) ($args['expected_sha256'] ?? '');
            $apply = !empty($args['apply']);

            if ($post_id <= 0 || empty($map)) {
                return ['ok' => false, 'error' => 'post_id_and_map_required'];
            }
            $meta = $wpdb->get_row($wpdb->prepare(
                "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_elementor_data' ORDER BY meta_id LIMIT 1",
                $post_id
            ), ARRAY_A);
            if (!$meta) {
                return ['ok' => false, 'error' => 'missing_elementor_data'];
            }
            $current_sha = hash('sha256', (string) $meta['meta_value']);
            if ($apply && ($expected_sha256 === '' || !hash_equals($expected_sha256, $current_sha))) {
                return ['ok' => false, 'error' => 'cas_sha256_mismatch', 'current_sha256' => $current_sha];
            }
            $tree = json_decode((string) $meta['meta_value'], true);
            if (!is_array($tree)) {
                return ['ok' => false, 'error' => 'invalid_elementor_json'];
            }

            $remapped = self::remap_tree($tree, $map);
            $result = [
                'ok'             => true,
                'mode'           => $apply ? 'apply' : 'dry-run',
                'post_id'        => $post_id,
                'original_sha256'=> $current_sha,
                'changes'        => $remapped['changes'],
                'changed'        => false,
            ];

            if ($apply && !empty($remapped['changes'])) {
                $new_json = wp_json_encode($remapped['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $updated = $wpdb->query($wpdb->prepare(
                    "UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d AND BINARY meta_value=BINARY %s",
                    $new_json, (int) $meta['meta_id'], (string) $meta['meta_value']
                ));
                if ($updated !== 1) {
                    return ['ok' => false, 'error' => 'cas_update_conflict'];
                }
                delete_post_meta($post_id, '_elementor_css');
                wp_cache_delete($post_id, 'post_meta');
                $result['changed'] = true;
                $result['new_sha256'] = hash('sha256', (string) $new_json);
            }

            return $result;
        }

        public static function rest_audit(\WP_REST_Request $req): \WP_REST_Response {
            return new \WP_REST_Response(self::audit([]), 200);
        }

        public static function rest_reconcile(\WP_REST_Request $req): \WP_REST_Response {
            $params = $req->get_json_params();
            $res = self::reconcile(is_array($params) ? $params : []);
            return new \WP_REST_Response($res, !empty($res['ok']) ? 200 : 400);
        }

        public static function cli_dispatch(array $args, array $assoc_args): void {
            $sub = $args[0] ?? 'audit';
            if ($sub === 'audit') {
                \WP_CLI::line(wp_json_encode(self::audit([]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                return;
            }
            \WP_CLI::error('Unsupported subcommand. Use: wp mad4b elementor-integrity audit');
        }
    }
}
