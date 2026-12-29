<?php
/**
 * MAD4B Cruise Runs Resolver V1
 * Primary source: linked property meta `mad4b_property_cruise_runs_v1`
 * Fallback source: tour meta `cruise_runs`
 */
if (!defined("ABSPATH")) {
    exit;
}

class MAD4B_Cruise_Runs_Resolver_V1 {
    const CONFIG_OPTION = "mad4b_cruise_runs_resolver_config_v1";
    public static function get_config() {
        $def = [
            "tour_property_meta_keys" => ["_mad4b_related_property_id", "related_properties_id", "related_property_id"],
            "rate_property_meta_key" => "related_properties_id",
            "property_runs_meta_key" => "mad4b_property_cruise_runs_v1",
        ];
        $opt = get_option(self::CONFIG_OPTION, null);
        if (!is_array($opt)) {
            update_option(self::CONFIG_OPTION, $def, false);
            return $def;
        }
        return array_merge($def, $opt);
    }

    private static $in_filter = false;
    private static $weekdays = [
        "1" => "Monday",
        "2" => "Tuesday",
        "3" => "Wednesday",
        "4" => "Thursday",
        "5" => "Friday",
        "6" => "Saturday",
        "7" => "Sunday",
    ];

    public static function boot() {
        add_filter("get_post_metadata", [__CLASS__, "filter_tour_cruise_runs"], 20, 4);
        add_action("rest_api_init", [__CLASS__, "register_routes"]);
    }

    public static function register_routes() {
        register_rest_route("mad4b-pricing/v1", "/public/cruise-runs", [
            "methods" => "GET",
            "permission_callback" => "__return_true",
            "callback" => [__CLASS__, "rest_get_cruise_runs"],
        ]);
        register_rest_route("mad4b-pricing/v1", "/ops/cruise-runs/config", [
            [
                "methods" => "GET",
                "permission_callback" => function() { return current_user_can("manage_options"); },
                "callback" => function() { return new WP_REST_Response(["config" => self::get_config()], 200); },
            ],
            [
                "methods" => "POST",
                "permission_callback" => function() { return current_user_can("manage_options"); },
                "callback" => function(WP_REST_Request $req) {
                    $p = $req->get_json_params() ?: $req->get_params();
                    $cur = self::get_config();
                    if (is_array($p["tour_property_meta_keys"] ?? null)) $cur["tour_property_meta_keys"] = array_values(array_filter(array_map("sanitize_key", $p["tour_property_meta_keys"])));
                    if (!empty($p["rate_property_meta_key"])) $cur["rate_property_meta_key"] = sanitize_key($p["rate_property_meta_key"]);
                    if (!empty($p["property_runs_meta_key"])) $cur["property_runs_meta_key"] = sanitize_key($p["property_runs_meta_key"]);
                    update_option(self::CONFIG_OPTION, $cur, false);
                    return new WP_REST_Response(["config" => self::get_config()], 200);
                },
            ],
        ]);

    }

    public static function rest_get_cruise_runs(WP_REST_Request $req) {
        $tour_id = absint($req->get_param("tour_id"));
        if (!$tour_id || get_post_type($tour_id) !== "tours-and-activities") {
            return new WP_REST_Response(["error" => "invalid_tour_id"], 400);
        }
        return new WP_REST_Response(self::resolve($tour_id), 200);
    }

    public static function get_raw_tour_meta($tour_id) {
        global $wpdb;
        $val = $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id DESC LIMIT 1",
            (int)$tour_id, "cruise_runs"
        ));
        return is_string($val) ? trim($val) : "";
    }

    public static function resolve_property_ids($tour_id) {
        global $wpdb;
        $tour_id = (int)$tour_id;
        $ids = [];

        $cfg = self::get_config();
        foreach ((array)$cfg["tour_property_meta_keys"] as $mk) {
            $raw = $wpdb->get_col($wpdb->prepare(
                "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s",
                $tour_id, $mk
            ));
            foreach ((array)$raw as $v) {
                if (is_numeric($v) && (int)$v > 0) {
                    $ids[] = (int)$v;
                }
            }
        }

        // Pull from linked tour-rates (related_properties_id)
        $tour_ids_to_check = [$tour_id];
        if (has_filter("wpml_object_id")) {
            $en_id = (int)apply_filters("wpml_object_id", $tour_id, "tours-and-activities", false, "en");
            if ($en_id && $en_id !== $tour_id) {
                $tour_ids_to_check[] = $en_id;
            }
        }
        $placeholders = implode(",", array_fill(0, count($tour_ids_to_check), "%d"));
        $from_rates = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT pm2.meta_value
             FROM {$wpdb->postmeta} pm1
             JOIN {$wpdb->postmeta} pm2 ON pm2.post_id = pm1.post_id AND pm2.meta_key = %s
             JOIN {$wpdb->posts} p ON p.ID = pm1.post_id AND p.post_type = %s AND p.post_status = %s
             WHERE pm1.meta_key = %s AND pm1.meta_value IN ($placeholders) AND pm2.meta_value != %s",
            array_merge(["related_properties_id", "tour-rates", "publish", "related_tour_id"], $tour_ids_to_check, [""])
        ));
        foreach ((array)$from_rates as $v) {
            if (is_numeric($v) && (int)$v > 0) {
                $ids[] = (int)$v;
            }
        }

        $ids = array_values(array_unique(array_filter($ids)));
        $ids = apply_filters("mad4b/cruise_runs/related_property_ids", $ids, $tour_id);
        return array_values(array_unique(array_filter(array_map("intval", (array)$ids))));
    }

    public static function format_property_runs($rows) {
        if (!is_array($rows) || empty($rows)) {
            return "";
        }
        $weekly_parts = [];
        $specific_groups = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = isset($row["status"]) ? (string)$row["status"] : "draft";
            if ($status === "suspended") {
                continue;
            }
            $origin_id = !empty($row["origin_term_id"]) ? (int)$row["origin_term_id"] : 0;
            $origin_term = $origin_id ? get_term($origin_id, "destinations") : null;
            $origin_name = ($origin_term && !is_wp_error($origin_term)) ? $origin_term->name : "";

            $prog_id = !empty($row["program_term_id"]) ? (int)$row["program_term_id"] : 0;
            $prog_term = $prog_id ? get_term($prog_id, "programs") : null;
            $prog_name = ($prog_term && !is_wp_error($prog_term)) ? $prog_term->name : "";

            $recurrence = isset($row["recurrence"]) ? (string)$row["recurrence"] : "weekly";
            $weekday_key = isset($row["weekday"]) ? (string)$row["weekday"] : "";
            $weekday_name = isset(self::$weekdays[$weekday_key]) ? self::$weekdays[$weekday_key] : "";

            if ($recurrence === "weekly" && $weekday_name) {
                $label = "Every " . $weekday_name;
                if ($origin_name) {
                    $label .= " from " . $origin_name;
                }
                if ($prog_name) {
                    $label .= " (" . $prog_name . ")";
                }
                if (!empty($row["departure_time"])) {
                    $label .= " at " . trim((string)$row["departure_time"]);
                }
                if (!in_array($label, $weekly_parts, true)) {
                    $weekly_parts[] = $label;
                }
            } elseif ($recurrence === "specific_date" && !empty($row["fixed_date"])) {
                $gkey = $weekday_name . "|" . $origin_name . "|" . $prog_name;
                if (!isset($specific_groups[$gkey])) {
                    $specific_groups[$gkey] = [
                        "weekday" => $weekday_name,
                        "origin" => $origin_name,
                        "program" => $prog_name,
                        "dates" => [],
                    ];
                }
                $specific_groups[$gkey]["dates"][] = trim((string)$row["fixed_date"]);
            }
        }

        $parts = $weekly_parts;
        foreach ($specific_groups as $g) {
            sort($g["dates"]);
            $cnt = count($g["dates"]);
            $preview = implode(", ", array_slice($g["dates"], 0, 2));
            if ($cnt > 2) {
                $preview .= " (+" . ($cnt - 2) . " more)";
            }
            $label = ($g["weekday"] ? ($g["weekday"] . " ") : "") . "dates: " . $preview;
            if ($g["origin"]) {
                $label = "From " . $g["origin"] . " — " . $label;
            }
            if ($g["program"]) {
                $label .= " (" . $g["program"] . ")";
            }
            $parts[] = $label;
        }

        return implode(" & ", $parts);
    }

    public static function resolve($tour_id) {
        $tour_id = (int)$tour_id;
        $prop_ids = self::resolve_property_ids($tour_id);
        $raw_fallback = self::get_raw_tour_meta($tour_id);

        foreach ($prop_ids as $pid) {
            $runs = get_post_meta($pid, self::get_config()["property_runs_meta_key"], true);
            $formatted = self::format_property_runs($runs);
            if ($formatted !== "") {
                return [
                    "tour_id" => $tour_id,
                    "value" => $formatted,
                    "source" => "property",
                    "used_property_id" => $pid,
                    "property_ids" => $prop_ids,
                    "property_runs_count" => is_array($runs) ? count($runs) : 0,
                    "raw_tour_fallback" => $raw_fallback,
                ];
            }
        }

        return [
            "tour_id" => $tour_id,
            "value" => $raw_fallback,
            "source" => ($raw_fallback !== "" ? "tour_fallback" : "empty"),
            "used_property_id" => null,
            "property_ids" => $prop_ids,
            "property_runs_count" => 0,
            "raw_tour_fallback" => $raw_fallback,
        ];
    }

    public static function filter_tour_cruise_runs($value, $object_id, $meta_key, $single) {
        if ($meta_key !== "cruise_runs" || self::$in_filter) {
            return $value;
        }
        if (is_admin() && !wp_doing_ajax()) {
            return $value;
        }
        if (get_post_type($object_id) !== "tours-and-activities") {
            return $value;
        }
        self::$in_filter = true;
        $resolved = self::resolve((int)$object_id);
        self::$in_filter = false;

        if ($resolved["source"] === "property" && $resolved["value"] !== "") {
            return $single ? $resolved["value"] : [$resolved["value"]];
        }
        return $value;
    }
}

MAD4B_Cruise_Runs_Resolver_V1::boot();
