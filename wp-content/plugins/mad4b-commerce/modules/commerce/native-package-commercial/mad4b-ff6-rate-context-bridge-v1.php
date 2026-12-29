<?php
if (!defined('ABSPATH')) { exit; }

if (!class_exists('MAD4B_FF6_Rate_Context_Bridge_V1', false)) {
    final class MAD4B_FF6_Rate_Context_Bridge_V1 {
        const REST_NS = 'mad4b-pricing/v1';

        public static function boot(): void {
            add_action('rest_api_init', [self::class, 'register_routes']);
            add_action('wp_footer', [self::class, 'render_footer_bridge'], 95);
            add_filter('fluentform/insert_response_data', [self::class, 'enrich_ff6_submission'], 20, 3);
        }

        public static function build_rate_context(int $rate_id, array $extra = []): array {
            if ($rate_id <= 0 || get_post_type($rate_id) !== 'tour-rates') {
                return ['ok' => false, 'error' => 'invalid_tour_rate_id'];
            }
            $season_ids = wp_get_object_terms($rate_id, 'season', ['fields' => 'ids']);
            $season_id  = (!is_wp_error($season_ids) && !empty($season_ids)) ? (int) $season_ids[0] : 0;
            $prog_id    = (int) get_post_meta($rate_id, 'related_program_term_id', true);
            $pkg_id     = (int) get_post_meta($rate_id, 'related_package_term_id', true);
            $dow_id     = (int) get_post_meta($rate_id, 'related_day_of_week_term_id', true);
            $dtime_id   = (int) get_post_meta($rate_id, 'related_day_time_term_id', true);
            $orig_id    = (int) get_post_meta($rate_id, 'related_origin_destination_term_id', true);
            $tour_id    = (int) get_post_meta($rate_id, 'related_tour_id', true);
            $mkey       = (string) get_post_meta($rate_id, '_mad4b_rate_matrix_key', true);
            $ckey       = (string) get_post_meta($rate_id, '_mad4b_canonical_key', true);

            $rp = get_post_meta($rate_id, 'related_properties_id', true);
            $rp_arr = is_array($rp) ? array_values(array_map('intval', array_filter($rp))) : array_values(array_map('intval', array_filter((array) maybe_unserialize($rp))));

            $variants = [
                'tour_id'              => $tour_id,
                'tour_rate_id'         => $rate_id,
                'canonical_key'        => $ckey,
                'rate_matrix_key'      => $mkey,
                'season_term_id'       => $season_id,
                'tour_program_id'      => $prog_id,
                'selected_package_id'  => $pkg_id,
                'schedule_day_id'      => $dow_id,
                'schedule_time_id'     => $dtime_id,
                'origin_location_id'   => $orig_id,
                'related_properties'   => $rp_arr,
                'occupancy'            => isset($extra['occupancy']) ? sanitize_text_field((string) $extra['occupancy']) : '',
                'preferred_hotel'      => isset($extra['preferred_hotel']) ? sanitize_text_field((string) $extra['preferred_hotel']) : '',
                'hotel_delta'          => isset($extra['hotel_delta']) ? sanitize_text_field((string) $extra['hotel_delta']) : '',
                'stop_sale'            => (string) get_post_meta($rate_id, 'stop_sale', true),
                'currency'             => (string) get_post_meta($rate_id, 'base_currency', true),
                'single_price'         => (float) get_post_meta($rate_id, 'single_price', true),
                'double_price'         => (float) get_post_meta($rate_id, 'double_price', true),
                'triple_price'         => (float) get_post_meta($rate_id, 'triple_price', true),
            ];

            return [
                'ok'                      => true,
                'tour_rate_id'            => $rate_id,
                'season_term_id'          => $season_id,
                'tour_program_id'         => $prog_id,
                'selected_package_id'     => $pkg_id,
                'schedule_day_id'         => $dow_id,
                'schedule_time_id'        => $dtime_id,
                'origin_location_id'      => $orig_id,
                'rate_matrix_key'         => $mkey,
                'component_variants_json' => wp_json_encode($variants, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }

        public static function register_routes(): void {
            register_rest_route(self::REST_NS, '/public/rate-context', [
                'methods'             => 'GET',
                'permission_callback' => '__return_true',
                'callback'            => static function (WP_REST_Request $req): WP_REST_Response {
                    $rid = absint($req->get_param('tour_rate_id'));
                    $ctx = self::build_rate_context($rid, [
                        'occupancy'       => $req->get_param('occupancy'),
                        'preferred_hotel' => $req->get_param('preferred_hotel'),
                        'hotel_delta'     => $req->get_param('hotel_delta'),
                    ]);
                    return new WP_REST_Response($ctx, !empty($ctx['ok']) ? 200 : 400);
                },
            ]);
        }

        public static function enrich_ff6_submission(array $data, int $form_id, $form): array {
            if ($form_id !== 6) { return $data; }
            $rid = absint($data['tour_rate_id'] ?? 0);
            if ($rid <= 0) { return $data; }
            $ctx = self::build_rate_context($rid, [
                'occupancy'       => $data['occupancy'] ?? '',
                'preferred_hotel' => $data['preferred_hotel'] ?? '',
                'hotel_delta'     => $data['hotel_delta'] ?? '',
            ]);
            if (empty($ctx['ok'])) { return $data; }
            foreach (['season_term_id', 'tour_program_id', 'selected_package_id', 'schedule_day_id', 'schedule_time_id', 'origin_location_id', 'rate_matrix_key', 'component_variants_json'] as $k) {
                if (!isset($data[$k]) || $data[$k] === '' || $k === 'component_variants_json') {
                    $data[$k] = (string) ($ctx[$k] ?? '');
                }
            }
            return $data;
        }

        public static function render_footer_bridge(): void {
            if (is_admin() || !is_singular('tours-and-activities')) { return; }
            $endpoint = esc_url_raw(rest_url(self::REST_NS . '/public/rate-context'));
            echo '<script id="mad4b-ff6-rate-context-bridge">(function(){'
                . 'var EP=' . wp_json_encode($endpoint) . ';'
                . 'var FIELDS=["season_term_id","tour_program_id","selected_package_id","schedule_day_id","schedule_time_id","origin_location_id","rate_matrix_key","component_variants_json"];'
                . 'function val(f,n){var el=f.querySelector("[name=\""+n+"\"]");return el?el.value:"";}'
                . 'function set(f,n,v){var el=f.querySelector("[name=\""+n+"\"]");if(el){el.value=(v===null||v===undefined)?"":String(v);}}'
                . 'function syncForm(f){var rid=val(f,"tour_rate_id");if(!rid||rid===f.dataset.mad4bSyncedRid)return;f.dataset.mad4bSyncedRid=rid;'
                . 'var q="?tour_rate_id="+encodeURIComponent(rid)+"&occupancy="+encodeURIComponent(val(f,"occupancy"))+"&preferred_hotel="+encodeURIComponent(val(f,"preferred_hotel"))+"&hotel_delta="+encodeURIComponent(val(f,"hotel_delta"));'
                . 'fetch(EP+q,{credentials:"same-origin"}).then(function(r){return r.ok?r.json():null;}).then(function(d){if(!d||!d.ok)return;FIELDS.forEach(function(k){set(f,k,d[k]);});}).catch(function(){});}'
                . 'function bind(){var forms=document.querySelectorAll("form#fluentform_6, form[data-form_id=\"6\"]");forms.forEach(function(f){if(f.dataset.mad4bCtxBound)return;f.dataset.mad4bCtxBound="1";'
                . '["change","input"].forEach(function(ev){f.addEventListener(ev,function(e){if(e.target&&["tour_rate_id","occupancy","preferred_hotel","hotel_delta"].indexOf(e.target.name)!==-1){f.dataset.mad4bSyncedRid="";syncForm(f);}},true);});'
                . 'setInterval(function(){syncForm(f);},900);syncForm(f);});}'
                . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",bind);}else{bind();}'
                . 'document.addEventListener("click",function(){setTimeout(bind,200);},true);'
                . '})();</script>' . "\n";
        }
    }
    MAD4B_FF6_Rate_Context_Bridge_V1::boot();
}
