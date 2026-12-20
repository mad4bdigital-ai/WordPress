<?php
/**
 * Plugin Name: MAD4B Smart Tour Recommendations V1
 * Description: Smart dynamic recommendation engine for JetEngine query `single_tour_upsell` (id=58). Prioritizes manually selected post/relation items, then ranks published tours by weighted shared taxonomies and price proximity.
 * Version: 1.0.0
 */

if (!defined('ABSPATH')) {
    return;
}

if (!class_exists('Mad4b_Smart_Tour_Recommendations_V1')) {
    final class Mad4b_Smart_Tour_Recommendations_V1
    {
        public const VERSION = '1.1.0';
        public const TARGET_QUERY_SLUG = 'single_tour_upsell';
        public const TARGET_QUERY_ID = 58;
        public const RELATION_ID = 57;
        public const DEFAULT_LIMIT = 6;

        /**
         * Weighted taxonomy factors used to score similarity between tours.
         *
         * @return array<string,float>
         */
        public static function taxonomy_weights(): array
        {
            $defaults = [
                'destinations'     => 4.0,
                'tour-types'       => 3.0,
                'tour-styles'      => 2.0,
                'duration-options' => 1.5,
                'good-for'         => 1.0,
            ];
            if (function_exists('apply_filters')) {
                $filtered = apply_filters('mad4b_smart_recommendations_taxonomy_weights', $defaults);
                if (is_array($filtered)) {
                    return $filtered;
                }
            }
            return $defaults;
        }

        /**
         * Pure ranking algorithm (safe for hermetic testing with zero WP bootstrap).
         *
         * @param int                                          $current_id
         * @param array<int,int>                               $manual_ids
         * @param array<string,array<int,string>>              $current_terms  taxonomy => list of slugs
         * @param float|null                                   $current_price
         * @param array<int,array{id:int,terms?:array<string,array<int,string>>,price?:float|null,status?:string}> $candidates
         * @param int                                          $limit
         * @param array<string,float>|null                     $weights
         * @return array<int,array{id:int,manual:bool,score:float,shared_terms:int,price_diff:float|null}>
         */
        public static function rank_candidates(
            int $current_id,
            array $manual_ids,
            array $current_terms,
            ?float $current_price,
            array $candidates,
            int $limit = self::DEFAULT_LIMIT,
            ?array $weights = null
        ): array {
            $weights = $weights ?? self::taxonomy_weights();
            $limit = max(1, $limit);

            $manual_rank = [];
            $idx = 0;
            foreach ($manual_ids as $mid) {
                $mid = (int) $mid;
                if ($mid <= 0 || $mid === $current_id || isset($manual_rank[$mid])) {
                    continue;
                }
                $manual_rank[$mid] = $idx++;
            }

            $cur_sets = [];
            foreach ($current_terms as $tax => $slugs) {
                if (!is_array($slugs)) {
                    continue;
                }
                $cur_sets[$tax] = [];
                foreach ($slugs as $slug) {
                    if (is_string($slug) && $slug !== '') {
                        $cur_sets[$tax][$slug] = true;
                    }
                }
            }

            $seen = [];
            $scored = [];

            foreach ($candidates as $cand) {
                $cid = (int) ($cand['id'] ?? 0);
                if ($cid <= 0 || $cid === $current_id || isset($seen[$cid])) {
                    continue;
                }
                $status = (string) ($cand['status'] ?? 'publish');
                if ($status !== 'publish') {
                    continue;
                }
                $seen[$cid] = true;

                $is_manual = isset($manual_rank[$cid]);
                $tax_score = 0.0;
                $shared_count = 0;
                $cand_terms = is_array($cand['terms'] ?? null) ? $cand['terms'] : [];

                foreach ($weights as $tax => $weight) {
                    if (empty($cur_sets[$tax]) || empty($cand_terms[$tax]) || !is_array($cand_terms[$tax])) {
                        continue;
                    }
                    $unique_cand = [];
                    foreach ($cand_terms[$tax] as $slug) {
                        if (is_string($slug) && $slug !== '' && isset($cur_sets[$tax][$slug])) {
                            $unique_cand[$slug] = true;
                        }
                    }
                    $hit = count($unique_cand);
                    if ($hit > 0) {
                        $shared_count += $hit;
                        $tax_score += $hit * (float) $weight;
                    }
                }

                $price_score = 0.0;
                $price_diff = null;
                $cand_price = isset($cand['price']) && is_numeric($cand['price']) ? (float) $cand['price'] : null;
                if ($current_price !== null && $current_price > 0.0 && $cand_price !== null && $cand_price > 0.0) {
                    $price_diff = abs($cand_price - $current_price);
                    $ratio = $price_diff / max($current_price, 1.0);
                    $price_score = max(0.0, 4.0 * (1.0 - $ratio));
                }

                $total = $tax_score + $price_score;
                $scored[] = [
                    'id'           => $cid,
                    'manual'       => $is_manual,
                    'manual_order' => $is_manual ? $manual_rank[$cid] : PHP_INT_MAX,
                    'score'        => round($total, 4),
                    'shared_terms' => $shared_count,
                    'price_diff'   => $price_diff !== null ? round($price_diff, 2) : null,
                ];
            }

            usort($scored, static function (array $a, array $b): int {
                if ($a['manual'] !== $b['manual']) {
                    return $a['manual'] ? -1 : 1;
                }
                if ($a['manual'] && $b['manual'] && $a['manual_order'] !== $b['manual_order']) {
                    return $a['manual_order'] <=> $b['manual_order'];
                }
                if ($a['score'] !== $b['score']) {
                    return $b['score'] <=> $a['score'];
                }
                if ($a['shared_terms'] !== $b['shared_terms']) {
                    return $b['shared_terms'] <=> $a['shared_terms'];
                }
                if ($a['price_diff'] !== null && $b['price_diff'] !== null && $a['price_diff'] !== $b['price_diff']) {
                    return $a['price_diff'] <=> $b['price_diff'];
                }
                return $b['id'] <=> $a['id'];
            });

            $out = [];
            foreach (array_slice($scored, 0, $limit) as $row) {
                unset($row['manual_order']);
                $out[] = $row;
            }
            return $out;
        }

        public static function read_tour_price(int $post_id): ?float
        {
            foreach (['start_price', 'tour_start_price', '_price', 'egyptians_start_price'] as $key) {
                $val = get_post_meta($post_id, $key, true);
                if (is_numeric($val) && (float) $val > 0.0) {
                    return (float) $val;
                }
            }
            return null;
        }

        /**
         * @return array<int,int>
         */
        public static function read_manual_ids(int $post_id): array
        {
            $ids = [];

            // 1. Existing JetEngine relation 57 (parent_object -> child_object)
            if (function_exists('jet_engine') && isset(jet_engine()->relations)) {
                $rel = jet_engine()->relations->get_active_relations(self::RELATION_ID);
                if (is_object($rel) && method_exists($rel, 'get_children')) {
                    $children = $rel->get_children($post_id, 'ids');
                    if (is_array($children)) {
                        foreach ($children as $cid) {
                            $ids[] = (int) $cid;
                        }
                    }
                }
            }

            // 2. Optional explicit post meta override/additions
            foreach (['mad4b_manual_recommended_tours', 'related_tours'] as $meta_key) {
                $raw = get_post_meta($post_id, $meta_key, true);
                if (is_array($raw)) {
                    foreach ($raw as $cid) {
                        if (is_numeric($cid)) {
                            $ids[] = (int) $cid;
                        }
                    }
                } elseif (is_string($raw) && trim($raw) !== '') {
                    foreach (preg_split('/[\s,;]+/', trim($raw)) as $part) {
                        if (is_numeric($part)) {
                            $ids[] = (int) $part;
                        }
                    }
                }
            }

            return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0 && $id !== $post_id)));
        }

        /**
         * @return array<int,array{id:int,manual:bool,score:float,shared_terms:int,price_diff:float|null}>
         */
        public static function resolve_for_tour(int $current_id, int $limit = self::DEFAULT_LIMIT): array
        {
            if ($current_id <= 0 || get_post_type($current_id) !== 'tours-and-activities') {
                return [];
            }

            $weights = self::taxonomy_weights();
            $current_terms = [];
            foreach (array_keys($weights) as $tax) {
                $t = wp_get_post_terms($current_id, $tax, ['fields' => 'slugs']);
                if (!is_wp_error($t) && is_array($t)) {
                    $current_terms[$tax] = $t;
                }
            }
            $current_price = self::read_tour_price($current_id);
            $manual_ids = self::read_manual_ids($current_id);

            $pool_ids = get_posts([
                'post_type'              => 'tours-and-activities',
                'post_status'            => 'publish',
                'posts_per_page'         => 120,
                'fields'                 => 'ids',
                'post__not_in'           => [$current_id],
                'no_found_rows'          => true,
                'update_post_term_cache' => false,
                'update_post_meta_cache' => false,
            ]);

            $all_ids = array_values(array_unique(array_merge($manual_ids, array_map('intval', (array) $pool_ids))));
            if (!$all_ids) {
                return [];
            }

            $candidates = [];
            foreach ($all_ids as $cid) {
                if ($cid <= 0 || $cid === $current_id) {
                    continue;
                }
                $c_terms = [];
                foreach (array_keys($weights) as $tax) {
                    $t = wp_get_post_terms($cid, $tax, ['fields' => 'slugs']);
                    if (!is_wp_error($t) && is_array($t)) {
                        $c_terms[$tax] = $t;
                    }
                }
                $candidates[] = [
                    'id'     => $cid,
                    'status' => (string) get_post_status($cid),
                    'terms'  => $c_terms,
                    'price'  => self::read_tour_price($cid),
                ];
            }

            return self::rank_candidates($current_id, $manual_ids, $current_terms, $current_price, $candidates, $limit, $weights);
        }

        /**
         * Inject ranked recommendations into JetEngine `single_tour_upsell` (id=58).
         *
         * @param array<string,mixed> $args
         * @param object|null         $query
         * @return array<string,mixed>
         */
        public static function filter_jet_query_args(array $args, $query = null): array
        {
            if (!is_object($query)) {
                return $args;
            }
            $qid = isset($query->query_id) ? (string) $query->query_id : '';
            $id = isset($query->id) ? (int) $query->id : 0;
            if ($qid !== self::TARGET_QUERY_SLUG && $id !== self::TARGET_QUERY_ID) {
                return $args;
            }

            $current_id = get_queried_object_id();
            if (!$current_id) {
                $current_id = (int) get_the_ID();
            }
            if ($current_id <= 0 || get_post_type($current_id) !== 'tours-and-activities') {
                return $args;
            }

            $limit = isset($args['posts_per_page']) && (int) $args['posts_per_page'] > 0
                ? (int) $args['posts_per_page']
                : self::DEFAULT_LIMIT;

            $ranked = self::resolve_for_tour($current_id, $limit);
            if (!$ranked) {
                return $args;
            }

            $ids = array_map(static fn(array $r): int => (int) $r['id'], $ranked);
            $args['post_type'] = ['tours-and-activities'];
            $args['post_status'] = 'publish';
            $args['post__in'] = $ids;
            $args['orderby'] = 'post__in';
            $args['posts_per_page'] = count($ids);
            unset($args['post__not_in']);

            return $args;
        }

        public static function can_manage(): bool
        {
            return function_exists('current_user_can') && current_user_can('manage_options');
        }

        public static function preview_payload(int $tour_id, int $limit = self::DEFAULT_LIMIT): array
        {
            $safe = max(1, min(24, $limit > 0 ? $limit : self::DEFAULT_LIMIT));
            $rows = $tour_id > 0 ? self::resolve_for_tour($tour_id, $safe) : [];
            return ['ok' => true, 'version' => self::VERSION, 'tour_id' => $tour_id, 'limit' => $safe, 'count' => count($rows), 'items' => $rows];
        }

        public static function register_rest_routes(): void
        {
            if (!function_exists('register_rest_route')) { return; }
            register_rest_route('mad4b/v1', '/recommendations/preview', [
                'methods' => 'GET',
                'permission_callback' => [self::class, 'can_manage'],
                'callback' => static fn($req): array => self::preview_payload((int) $req->get_param('post_id'), (int) ($req->get_param('limit') ?: self::DEFAULT_LIMIT)),
                'args' => ['post_id' => ['required' => true, 'type' => 'integer'], 'limit' => ['required' => false, 'type' => 'integer']],
            ]);
        }

        public static function register_abilities(): void
        {
            if (!function_exists('wp_register_ability') || (function_exists('wp_has_ability') && wp_has_ability('mad4b/tour-recommendations-preview'))) { return; }
            wp_register_ability('mad4b/tour-recommendations-preview', [
                'label' => 'Preview Smart Tour Recommendations',
                'description' => 'Read-only ranked tour recommendations using shared taxonomies, price proximity, and manual overrides.',
                'category' => 'mad4b-read',
                'permission_callback' => [self::class, 'can_manage'],
                'execute_callback' => static fn(array $in = []): array => self::preview_payload((int) ($in['post_id'] ?? 0), (int) ($in['limit'] ?? self::DEFAULT_LIMIT)),
                'input_schema' => ['type' => 'object', 'properties' => ['post_id' => ['type' => 'integer', 'minimum' => 1], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 24]], 'required' => ['post_id'], 'additionalProperties' => false],
                'output_schema' => ['type' => 'object', 'additionalProperties' => true],
                'meta' => ['public' => false, 'show_in_rest' => true, 'mcp' => ['public' => false, 'type' => 'tool', 'surface' => 'read', 'production_mutation_allowed' => false], 'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
            ]);
        }

        public static function boot(): void
        {
            if (function_exists('add_action')) {
                add_action('rest_api_init', [self::class, 'register_rest_routes']);
                add_action('wp_abilities_api_init', [self::class, 'register_abilities']);
            }
            if (function_exists('add_filter')) {
                add_filter('jet-engine/query-builder/query/args', [self::class, 'filter_jet_query_args'], 20, 2);
            }
            if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
                WP_CLI::add_command('mad4b recommendations preview', static function (array $args, array $assoc): void {
                    $tour_id = isset($args[0]) ? (int) $args[0] : 0;
                    $limit = isset($assoc['limit']) ? (int) $assoc['limit'] : self::DEFAULT_LIMIT;
                    $rows = self::resolve_for_tour($tour_id, $limit);
                    WP_CLI::line(json_encode(['tour_id' => $tour_id, 'count' => count($rows), 'items' => $rows], JSON_PRETTY_PRINT));
                });
            }
        }
    }

    Mad4b_Smart_Tour_Recommendations_V1::boot();
}
