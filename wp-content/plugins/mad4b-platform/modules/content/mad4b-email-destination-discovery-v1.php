<?php
/**
 * MAD4B Email & CRM Destination Discovery + Native Elementor Widget & Dynamic Tags.
 */
if (!defined('ABSPATH')) exit;

if (!class_exists('MAD4B_Email_Destination_Discovery_V1', false)) {
final class MAD4B_Email_Destination_Discovery_V1 {
    const OPTION_KEY = 'mad4b_email_discovery_settings_v1';
    const REST_NS    = 'mad4b-platform/v1';
    private static $runtime_context = [];

    public static function defaults(): array {
        return [
            'hide_from_tour_rates' => true,
            'wc_email_enabled'     => false,
            'wc_email_template_id' => 0,
            'wc_email_ids'         => ['customer_processing_order', 'customer_completed_order'],
            'crm_template_id'      => 0,
            'default_max_items'    => 4,
            'default_heading'      => 'Explore the destination after your tour',
            'default_subtext'      => 'Suggestions are based on your destination. Dates, prices and availability require confirmation.',
            'default_groups'       => ['properties', 'tours', 'transportations'],
        ];
    }

    public static function settings(): array {
        $saved = get_option(self::OPTION_KEY, []);
        return wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
    }

    public static function set_context(array $ctx): void { self::$runtime_context = $ctx; }
    public static function clear_context(): void { self::$runtime_context = []; }

    public static function init(): void {
        add_filter('do_shortcode_tag', [self::class, 'filter_rate_discovery_shortcode'], 20, 3);
        add_shortcode('mad4b_email_discovery', [self::class, 'shortcode']);
        add_action('elementor/widgets/register', [self::class, 'register_elementor_widgets'], 30);
        add_action('elementor/dynamic_tags/register', [self::class, 'register_dynamic_tags'], 30);
        add_filter('fluent_crm/extended_smart_codes', [self::class, 'register_fluentcrm_smartcodes']);
        add_filter('fluent_crm/smartcode_group_callback_mad4b', [self::class, 'resolve_fluentcrm_smartcode'], 10, 4);
        add_action('woocommerce_email_after_order_table', [self::class, 'render_wc_order_email_block'], 25, 4);
        add_action('rest_api_init', [self::class, 'register_rest_routes']);
    }

    public static function filter_rate_discovery_shortcode($output, $tag, $attr) {
        if ($tag !== 'booking_tour_stay_options' || !is_string($output) || $output === '') return $output;
        if (empty(self::settings()['hide_from_tour_rates'])) return $output;
        $scope = is_array($attr) ? (string) ($attr['context'] ?? 'tour') : 'tour';
        $display = is_array($attr) ? (string) ($attr['display'] ?? 'full') : 'full';
        if ($scope === 'rate' && $display === 'discovery') return '';
        if ($scope === 'rate' && strpos($output, 'booking-follow-on-discovery') !== false) {
            return preg_replace('#<div class="booking-follow-on-discovery".*?</div>\s*(?=(?:</section>|$))#is', '', $output) ?: $output;
        }
        return $output;
    }

    public static function resolve_tour_id(array $args = []): int {
        if (!empty($args['tour_id'])) return absint($args['tour_id']);
        if (!empty(self::$runtime_context['tour_id'])) return absint(self::$runtime_context['tour_id']);
        $oid = absint($args['order_id'] ?? (self::$runtime_context['order_id'] ?? 0));
        if ($oid && function_exists('wc_get_order')) {
            $order = wc_get_order($oid);
            if ($order) {
                $mt = absint($order->get_meta('_mad4b_tour_id', true));
                if ($mt) return $mt;
                foreach ($order->get_items() as $item) {
                    $pid = absint($item->get_meta('_mad4b_tour_id', true) ?: $item->get_product_id());
                    if ($pid && get_post_type($pid) === 'tours-and-activities') return $pid;
                }
            }
        }
        $cur = absint(get_the_ID());
        return ($cur && get_post_type($cur) === 'tours-and-activities') ? $cur : 0;
    }

    public static function resolve_destination_id(int $tour_id, array $args = []): int {
        if (!empty($args['destination_id'])) return absint($args['destination_id']);
        if (!empty(self::$runtime_context['destination_id'])) return absint(self::$runtime_context['destination_id']);
        if ($tour_id && function_exists('\\BookingExperience\\destination_source_terms')) {
            $terms = \BookingExperience\destination_source_terms($tour_id);
            if (!empty($terms[0]['id'])) return absint($terms[0]['id']);
        }
        if ($tour_id) {
            $tids = wp_get_object_terms($tour_id, 'destinations', ['fields' => 'ids']);
            if (!is_wp_error($tids) && !empty($tids)) return absint($tids[count($tids) - 1]);
        }
        return 0;
    }

    public static function fetch_suggestions(int $tour_id, int $dest_id, int $limit = 4): array {
        if (!$dest_id || !function_exists('\\BookingExperience\\destination_discovery')) return [];
        $res = \BookingExperience\destination_discovery([
            'source_type' => $tour_id ? 'tour' : '',
            'source_id' => $tour_id,
            'destination_id' => $dest_id,
            'limit' => $limit,
        ]);
        return (is_array($res) && !is_wp_error($res)) ? $res : [];
    }

    public static function render_block(array $args = []): string {
        $s = self::settings();
        $tour_id = self::resolve_tour_id($args);
        $dest_id = self::resolve_destination_id($tour_id, $args);
        $limit = max(1, min(10, absint($args['max_items'] ?? $s['default_max_items'])));
        $mode = (($args['render_mode'] ?? 'email_table') === 'web_card') ? 'web_card' : 'email_table';
        $heading = (string) ($args['heading'] ?? $s['default_heading']);
        $subtext = (string) ($args['subtext'] ?? $s['default_subtext']);
        $accent = sanitize_hex_color((string) ($args['accent_color'] ?? '#164a53')) ?: '#164a53';
        $bg = sanitize_hex_color((string) ($args['bg_color'] ?? '#f8fafc')) ?: '#f8fafc';
        $cta = (string) ($args['cta_label'] ?? 'View details');
        $groups = is_array($args['include_groups'] ?? null) ? $args['include_groups'] : $s['default_groups'];

        $payload = self::fetch_suggestions($tour_id, $dest_id, $limit);
        $labels = ['properties' => 'Stay options', 'tours' => 'Tours to explore next', 'transportations' => 'Transport options'];
        $sections = [];
        foreach ($labels as $field => $title) {
            if (!in_array($field, $groups, true)) continue;
            $rows = isset($payload[$field]) && is_array($payload[$field]) ? array_slice($payload[$field], 0, $limit) : [];
            if ($rows) $sections[$title] = $rows;
        }
        if (!$sections) return '';

        if ($mode === 'email_table') {
            $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;border-collapse:collapse;background:' . esc_attr($bg) . ';border:1px solid #e2e8f0;border-radius:8px;margin:16px 0;font-family:Arial,Helvetica,sans-serif;"><tr><td style="padding:18px 20px;">';
            $h .= '<h3 style="margin:0 0 6px;font-size:18px;line-height:1.35;color:' . esc_attr($accent) . ';">' . esc_html($heading) . '</h3>';
            if ($subtext !== '') $h .= '<p style="margin:0 0 14px;font-size:13px;line-height:1.5;color:#475569;">' . esc_html($subtext) . '</p>';
            foreach ($sections as $title => $rows) {
                $h .= '<p style="margin:12px 0 6px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:' . esc_attr($accent) . ';">' . esc_html($title) . '</p>';
                $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;width:100%;">';
                foreach ($rows as $row) {
                    $rt = (string) ($row['title'] ?? '');
                    $ru = !empty($row['url']) ? esc_url($row['url']) : '';
                    $h .= '<tr><td style="padding:7px 0;border-bottom:1px solid #e2e8f0;font-size:14px;color:#0f172a;">' . esc_html($rt) . '</td>';
                    if ($ru !== '') $h .= '<td align="right" style="padding:7px 0;border-bottom:1px solid #e2e8f0;white-space:nowrap;"><a href="' . $ru . '" style="font-size:12px;font-weight:700;color:' . esc_attr($accent) . ';text-decoration:none;">' . esc_html($cta) . ' &rarr;</a></td>';
                    $h .= '</tr>';
                }
                $h .= '</table>';
            }
            return $h . '</td></tr></table>';
        }

        $h = '<div class="mad4b-email-discovery-web" style="background:' . esc_attr($bg) . ';border:1px solid #e2e8f0;border-radius:10px;padding:18px 20px;margin:16px 0;"><h3 style="margin:0 0 6px;color:' . esc_attr($accent) . ';">' . esc_html($heading) . '</h3>';
        if ($subtext !== '') $h .= '<p style="margin:0 0 12px;font-size:13px;color:#475569;">' . esc_html($subtext) . '</p>';
        foreach ($sections as $title => $rows) {
            $h .= '<h4 style="margin:12px 0 6px;font-size:13px;color:' . esc_attr($accent) . ';">' . esc_html($title) . '</h4><ul style="margin:0;padding-inline-start:18px;">';
            foreach ($rows as $row) {
                $rt = (string) ($row['title'] ?? '');
                $ru = !empty($row['url']) ? esc_url($row['url']) : '';
                $h .= '<li style="margin:4px 0;">' . ($ru !== '' ? '<a href="' . $ru . '" style="color:' . esc_attr($accent) . ';">' . esc_html($rt) . '</a>' : esc_html($rt)) . '</li>';
            }
            $h .= '</ul>';
        }
        return $h . '</div>';
    }

    public static function render_elementor_template(int $template_id, array $ctx = []): string {
        if ($template_id <= 0 || !class_exists('\\Elementor\\Plugin')) return self::render_block($ctx);
        self::set_context($ctx);
        try { $out = \Elementor\Plugin::instance()->frontend->get_builder_content_for_display($template_id, false); }
        finally { self::clear_context(); }
        return is_string($out) && trim($out) !== '' ? $out : self::render_block($ctx);
    }

    public static function shortcode($atts): string {
        $atts = shortcode_atts(['template_id'=>0,'tour_id'=>0,'destination_id'=>0,'order_id'=>0,'max_items'=>4,'mode'=>'email_table'], $atts, 'mad4b_email_discovery');
        $ctx = ['tour_id'=>absint($atts['tour_id']),'destination_id'=>absint($atts['destination_id']),'order_id'=>absint($atts['order_id']),'max_items'=>absint($atts['max_items']),'render_mode'=>(string)$atts['mode']];
        return !empty($atts['template_id']) ? self::render_elementor_template(absint($atts['template_id']), $ctx) : self::render_block($ctx);
    }

    public static function register_elementor_widgets($manager): void {
        if (!class_exists('\\Elementor\\Widget_Base')) return;
        mad4b_define_email_discovery_widget_classes_v1();
        if (class_exists('MAD4B_Email_Destination_Discovery_Widget', false)) {
            $manager->register(new \MAD4B_Email_Destination_Discovery_Widget());
        }
    }

    public static function register_dynamic_tags($dtm): void {
        if (!class_exists('\\Elementor\\Core\\DynamicTags\\Tag')) return;
        $dtm->register_group('mad4b-email-crm', ['title' => 'MAD4B Email & CRM']);
        mad4b_define_email_discovery_tag_classes_v1();
        foreach (['MAD4B_Tag_Discovery_Tour_ID', 'MAD4B_Tag_Discovery_Destination_Name', 'MAD4B_Tag_Discovery_Email_Block'] as $cls) {
            if (class_exists($cls, false)) $dtm->register(new $cls());
        }
    }

    public static function register_fluentcrm_smartcodes($sc): array {
        if (!is_array($sc)) $sc = [];
        $sc[] = ['key'=>'mad4b','title'=>'MAD4B Discovery','shortcodes'=>['{{mad4b.destination_discovery}}'=>'Destination Discovery block (Elementor template or email-safe table)']];
        return $sc;
    }

    public static function resolve_fluentcrm_smartcode($code, $valueKey, $defaultValue, $subscriber) {
        if ($valueKey !== 'destination_discovery') return $defaultValue;
        $s = self::settings(); $ctx = [];
        if (is_object($subscriber) && method_exists($subscriber, 'getMeta')) {
            $ctx['tour_id'] = absint($subscriber->getMeta('last_tour_id'));
            $ctx['destination_id'] = absint($subscriber->getMeta('last_destination_id'));
        }
        $tpl = absint($s['crm_template_id']);
        $html = $tpl ? self::render_elementor_template($tpl, $ctx) : self::render_block($ctx);
        return $html !== '' ? $html : $defaultValue;
    }

    public static function render_wc_order_email_block($order, $sent_to_admin, $plain_text, $email): void {
        if ($sent_to_admin || $plain_text || !is_object($order) || !method_exists($order, 'get_id')) return;
        $s = self::settings();
        if (empty($s['wc_email_enabled'])) return;
        $eid = (is_object($email) && isset($email->id)) ? (string) $email->id : '';
        if (!empty($s['wc_email_ids']) && is_array($s['wc_email_ids']) && $eid !== '' && !in_array($eid, $s['wc_email_ids'], true)) return;
        $ctx = ['order_id'=>(int)$order->get_id(),'render_mode'=>'email_table'];
        $tpl = absint($s['wc_email_template_id']);
        $html = $tpl ? self::render_elementor_template($tpl, $ctx) : self::render_block($ctx);
        if ($html !== '') echo $html;
    }

    public static function register_rest_routes(): void {
        register_rest_route(self::REST_NS, '/email-discovery/settings', [
            ['methods'=>'GET','permission_callback'=>static fn()=>current_user_can('manage_options'),'callback'=>static fn()=>new WP_REST_Response(self::settings(),200)],
            ['methods'=>'POST','permission_callback'=>static fn()=>current_user_can('manage_options'),'callback'=>static function(WP_REST_Request $req){
                $cur = self::settings(); $b = $req->get_json_params() ?: [];
                $next = [
                    'hide_from_tour_rates'=>isset($b['hide_from_tour_rates'])?(bool)$b['hide_from_tour_rates']:$cur['hide_from_tour_rates'],
                    'wc_email_enabled'=>isset($b['wc_email_enabled'])?(bool)$b['wc_email_enabled']:$cur['wc_email_enabled'],
                    'wc_email_template_id'=>isset($b['wc_email_template_id'])?absint($b['wc_email_template_id']):$cur['wc_email_template_id'],
                    'crm_template_id'=>isset($b['crm_template_id'])?absint($b['crm_template_id']):$cur['crm_template_id'],
                    'default_max_items'=>isset($b['default_max_items'])?max(1,min(10,absint($b['default_max_items']))):$cur['default_max_items'],
                    'default_heading'=>isset($b['default_heading'])?sanitize_text_field((string)$b['default_heading']):$cur['default_heading'],
                    'default_subtext'=>isset($b['default_subtext'])?sanitize_textarea_field((string)$b['default_subtext']):$cur['default_subtext'],
                    'wc_email_ids'=>isset($b['wc_email_ids'])&&is_array($b['wc_email_ids'])?array_values(array_map('sanitize_key',$b['wc_email_ids'])):$cur['wc_email_ids'],
                    'default_groups'=>isset($b['default_groups'])&&is_array($b['default_groups'])?array_values(array_map('sanitize_key',$b['default_groups'])):$cur['default_groups'],
                ];
                update_option(self::OPTION_KEY, $next, false);
                return new WP_REST_Response(['status'=>'updated','settings'=>$next],200);
            }],
        ]);
    }
}
MAD4B_Email_Destination_Discovery_V1::init();
}

function mad4b_define_email_discovery_widget_classes_v1(): void {
    if (!class_exists('\\Elementor\\Widget_Base') || class_exists('MAD4B_Email_Destination_Discovery_Widget', false)) return;
    $f = __DIR__ . '/mad4b-email-destination-discovery-elementor.php';
    if (is_readable($f)) require_once $f;
}

function mad4b_define_email_discovery_tag_classes_v1(): void {
    if (!class_exists('\\Elementor\\Core\\DynamicTags\\Tag') || class_exists('MAD4B_Tag_Discovery_Tour_ID', false)) return;
    $f = __DIR__ . '/mad4b-email-destination-discovery-tags.php';
    if (is_readable($f)) require_once $f;
}
