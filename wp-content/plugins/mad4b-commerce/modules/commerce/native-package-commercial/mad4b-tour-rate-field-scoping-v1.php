<?php
if (!defined("ABSPATH")) { exit; }

if (!class_exists("MAD4B_Tour_Rate_Field_Scoping_V1", false)) {
    final class MAD4B_Tour_Rate_Field_Scoping_V1 {
        const MAP_OPTION = "mad4b_tour_rate_field_scoping_map_v1";

        public static function default_map(): array {
            return [
                323 => "schudle-days-of-weak",
                324 => "destinations",
                325 => "day-times",
                347 => "package_levels",
                395 => "programs",
            ];
        }

        public static function get_scoped_query_map(): array {
            $opt = get_option(self::MAP_OPTION, null);
            if (!is_array($opt) || empty($opt)) {
                $def = self::default_map();
                update_option(self::MAP_OPTION, $def, false);
                return $def;
            }
            $clean = [];
            foreach ($opt as $qid => $tax) {
                $qid = (int) $qid;
                $tax = sanitize_key((string) $tax);
                if ($qid > 0 && $tax !== "") {
                    $clean[$qid] = $tax;
                }
            }
            return !empty($clean) ? $clean : self::default_map();
        }

        public static function boot(): void {
            add_filter("jet-engine/query-builder/query/parsed-query-args", [self::class, "scope_query_args"], 20, 2);
            add_action("add_meta_boxes_tour-rates", [self::class, "register_scope_notice_box"]);
            add_action("rest_api_init", [self::class, "register_routes"]);
        }

        public static function register_routes(): void {
            register_rest_route("mad4b-pricing/v1", "/ops/field-scoping/map", [
                [
                    "methods" => "GET",
                    "permission_callback" => function() { return current_user_can("manage_options"); },
                    "callback" => function() { return new WP_REST_Response(["map" => self::get_scoped_query_map()], 200); },
                ],
                [
                    "methods" => "POST",
                    "permission_callback" => function() { return current_user_can("manage_options"); },
                    "callback" => function(WP_REST_Request $req) {
                        $p = $req->get_json_params() ?: $req->get_params();
                        $map = is_array($p["map"] ?? null) ? $p["map"] : [];
                        if (empty($map)) {
                            return new WP_REST_Response(["error" => "map_required"], 400);
                        }
                        $clean = [];
                        foreach ($map as $q => $t) {
                            $q = (int) $q;
                            $t = sanitize_key((string) $t);
                            if ($q > 0 && $t !== "") $clean[$q] = $t;
                        }
                        update_option(self::MAP_OPTION, $clean, false);
                        return new WP_REST_Response(["map" => self::get_scoped_query_map()], 200);
                    },
                ],
            ]);
        }

        public static function resolve_current_tour_id(int $rate_post_id = 0): int {
            if ($rate_post_id <= 0) {
                $rate_post_id = isset($_GET["post"]) ? absint($_GET["post"]) : 0;
            }
            if ($rate_post_id <= 0) {
                $rate_post_id = isset($_POST["post_ID"]) ? absint($_POST["post_ID"]) : 0;
            }
            if ($rate_post_id <= 0) {
                $rate_post_id = (int) get_the_ID();
            }
            if ($rate_post_id > 0 && get_post_type($rate_post_id) === "tour-rates") {
                return (int) get_post_meta($rate_post_id, "related_tour_id", true);
            }
            if ($rate_post_id > 0 && get_post_type($rate_post_id) === "tours-and-activities") {
                return $rate_post_id;
            }
            return 0;
        }

        public static function scope_query_args(array $args, $query): array {
            $qid = 0;
            if (is_object($query) && isset($query->id)) {
                $qid = (int) $query->id;
            } elseif (is_object($query) && method_exists($query, "get_id")) {
                $qid = (int) $query->get_id();
            }
            $map = self::get_scoped_query_map();
            if (!array_key_exists($qid, $map)) {
                return $args;
            }
            $tour_id = self::resolve_current_tour_id();
            if ($tour_id <= 0) {
                return $args;
            }
            $args["object_ids"] = [$tour_id];
            return $args;
        }

        public static function get_scoped_terms_for_rate(int $rate_id): array {
            $tour_id = (int) get_post_meta($rate_id, "related_tour_id", true);
            if ($tour_id <= 0) { return []; }
            $map = self::get_scoped_query_map();
            $out = [];
            foreach ($map as $qid => $tax) {
                $terms = wp_get_object_terms($tour_id, $tax, ["fields" => "ids"]);
                $out[$qid] = [
                    "taxonomy" => $tax,
                    "term_ids" => is_wp_error($terms) ? [] : array_values(array_map("intval", $terms)),
                ];
            }
            return ["tour_id" => $tour_id, "queries" => $out];
        }

        public static function register_scope_notice_box(): void {
            add_meta_box("mad4b_rate_field_scope_box", "Linked Tour Scope (Dynamic Map)", [self::class, "render_scope_box"], "tour-rates", "side", "low");
        }

        public static function render_scope_box($post): void {
            $data = self::get_scoped_terms_for_rate((int) $post->ID);
            if (empty($data["tour_id"])) {
                echo "<p><em>Select and save <code>related_tour_id</code> to scope dropdown queries.</em></p>";
                return;
            }
            echo "<p><strong>Scoped to Tour #" . (int) $data["tour_id"] . "</strong></p><ul style=\"margin:0;padding-left:16px;\">";
            foreach ($data["queries"] as $qid => $q) {
                echo "<li><code>#" . (int) $qid . "</code> " . esc_html($q["taxonomy"]) . ": <strong>" . count($q["term_ids"]) . "</strong> terms</li>";
            }
            echo "</ul>";
        }
    }
    MAD4B_Tour_Rate_Field_Scoping_V1::boot();
}
