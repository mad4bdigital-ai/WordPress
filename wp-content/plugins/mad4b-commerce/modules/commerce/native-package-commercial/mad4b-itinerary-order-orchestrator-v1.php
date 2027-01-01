<?php
/**
 * Unified native orchestrator for Fluent Form #6 itinerary extensions,
 * FluentCRM contact/tag sync, FluentBoards operational pipeline tasks,
 * and WooCommerce order lifecycle sync (HPOS & Legacy CPT compatible).
 */
defined('ABSPATH') || exit;

final class MAD4B_Itinerary_Order_Orchestrator_V1 {
    public const OPTION_KEY = 'mad4b_itinerary_order_orchestrator_v1';
    public const VERSION    = '1.2.0';
    private const METABOX_ID = 'mad4b_itinerary_extensions_ops_v1';

    private static bool $booted = false;
    /** @var array<string,bool> */
    private static array $processed_submissions = [];

    public static function boot(): void {
        if (self::$booted) return;
        self::$booted = true;

        add_action('fluentform/submission_inserted', [self::class, 'on_ff_submission_inserted'], 25, 3);
        add_action('fluentform_submission_inserted', [self::class, 'on_ff_submission_inserted'], 25, 3);
        add_action('woocommerce_order_status_changed', [self::class, 'on_wc_order_status_changed'], 25, 4);
        add_action('rest_api_init', [self::class, 'register_rest_routes']);
        add_action('add_meta_boxes_shop_order', [self::class, 'register_order_metabox'], 92);
        add_action('add_meta_boxes_woocommerce_page_wc-orders', [self::class, 'register_order_metabox'], 92);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_frontend_bridge'], 40);
        add_action('save_post_tour_orders', [self::class, 'on_tour_order_saved'], 25, 3);
        add_action('admin_post_mad4b_orch_sync_order', [self::class, 'handle_admin_order_sync']);
    }

    public static function get_config(): array {
        $defaults = [
            'enabled'               => true,
            'booking_form_id'       => (int)get_option('mad4b_booking_form_id', 6) ?: 6,
            'sync_fluentcrm'        => true,
            'sync_fluentboards'     => true,
            'sync_woocommerce'      => true,
            'preferred_board_title' => 'Tour Orders & Custom Itineraries',
            'fallback_board_title'  => 'Travel requests',
        ];
        $saved = get_option(self::OPTION_KEY, []);
        return array_merge($defaults, is_array($saved) ? $saved : []);
    }

    public static function register_rest_routes(): void {
        register_rest_route('mad4b-pricing/v1', '/order-orchestrator/status', [
            'methods'             => 'GET',
            'permission_callback' => static fn() => current_user_can('edit_posts'),
            'callback'            => [self::class, 'rest_status'],
        ]);
        register_rest_route('mad4b-pricing/v1', '/public/itinerary-extension-plan', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => [self::class, 'rest_public_extension_plan'],
            'args' => [
                'tour_id'   => ['required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint'],
                'extra_ids' => ['required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]);
        register_rest_route('mad4b-pricing/v1', '/order-orchestrator/audit', [
            'methods'             => 'GET',
            'permission_callback' => static fn() => current_user_can('edit_posts'),
            'callback'            => [self::class, 'rest_audit'],
        ]);
    }

    public static function rest_status(): \WP_REST_Response {
        global $wpdb;
        $p = $wpdb->prefix;
        $tables = $wpdb->get_col('SHOW TABLES');
        $has_fc = in_array("{$p}fc_subscribers", $tables, true);
        $has_fbs = in_array("{$p}fbs_boards", $tables, true);
        $has_wc = class_exists('WooCommerce');
        $hpos = $has_wc && class_exists('\Automattic\WooCommerce\Utilities\OrderUtil')
            ? \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
            : false;
        return new \WP_REST_Response([
            'ok'                 => true,
            'version'            => self::VERSION,
            'config'             => self::get_config(),
            'fluentcrm_active'   => $has_fc,
            'fluentboards_active'=> $has_fbs,
            'woocommerce_active' => $has_wc,
            'wc_hpos_enabled'    => $hpos,
            'target_board'       => $has_fbs ? self::resolve_board_and_stage('new-request') : null,
        ], 200);
    }

    /**
     * @param int|string $entry_id
     * @param array<string,mixed> $form_data
     * @param object|array<string,mixed> $form
     */
    public static function on_ff_submission_inserted($entry_id, $form_data, $form): void {
        $cfg = self::get_config();
        if (empty($cfg['enabled'])) return;

        $fid = is_object($form) ? (int)($form->id ?? 0) : (int)($form['id'] ?? 0);
        if ($fid !== (int)$cfg['booking_form_id']) return;

        $key = $fid . ':' . (string)$entry_id;
        if (isset(self::$processed_submissions[$key])) return;
        self::$processed_submissions[$key] = true;

        $data = is_array($form_data) ? $form_data : [];
        $parsed = self::parse_extension_payload($data);
        $email = sanitize_email((string)($data['email'] ?? ''));
        $names = is_array($data['names'] ?? null) ? $data['names'] : [];
        $tour_title = sanitize_text_field((string)($data['tour_title'] ?? ($parsed['plan']['tour_title'] ?? 'Tour Request')));

        $tour_order_id = self::find_latest_tour_order_for_entry($entry_id, $email);
        $crm_contact_id = 0;
        $fbs_task_id = 0;

        if (!empty($cfg['sync_fluentcrm']) && $email !== '') {
            $lists = ['travel-inquiries'];
            if ($parsed['has_extensions']) $lists[] = 'custom-itinerary-extensions';
            $tags = array_merge(['source-form6-tour-order', 'status-pending-review'], $parsed['addon_tags']);
            $crm_contact_id = self::sync_fluentcrm_contact($email, $names, $lists, $tags);
        }

        if (!empty($cfg['sync_fluentboards'])) {
            $stage_hint = $parsed['has_extensions'] ? 'pricing-extension-review' : 'new-request';
            $title = sprintf('[FF#%d #%s] %s', $fid, (string)$entry_id, $tour_title);
            $desc = self::format_task_description($entry_id, $email, $names, $parsed, $tour_order_id);
            $fbs_task_id = self::create_or_update_board_task($title, $desc, $stage_hint, 0);
        }

        if ($tour_order_id > 0) {
            update_post_meta($tour_order_id, '_mad4b_order_lifecycle_status', $parsed['has_extensions'] ? 'pricing_extension_review' : 'pending_review');
            if ($crm_contact_id > 0) update_post_meta($tour_order_id, '_mad4b_fc_contact_id', $crm_contact_id);
            if ($fbs_task_id > 0) update_post_meta($tour_order_id, '_mad4b_fbs_task_id', $fbs_task_id);
            update_post_meta($tour_order_id, '_mad4b_ff_entry_id', (int)$entry_id);
            update_post_meta($tour_order_id, '_mad4b_extension_summary_tags', wp_json_encode($parsed['addon_tags']));
        }
    }

    /**
     * HPOS & Legacy CPT safe WooCommerce status sync.
     */
    public static function on_wc_order_status_changed(int $order_id, string $old_status, string $new_status, $order = null): void {
        $cfg = self::get_config();
        if (empty($cfg['enabled']) || empty($cfg['sync_woocommerce'])) return;
        if (!function_exists('wc_get_order')) return;

        $wc_order = ($order instanceof \WC_Order) ? $order : wc_get_order($order_id);
        if (!$wc_order instanceof \WC_Order) return;

        $status_map = [
            'pending'    => ['crm_tag' => 'status-pending-review', 'stage' => 'new-request', 'lifecycle' => 'pending_review', 'confirmed_list' => false],
            'on-hold'    => ['crm_tag' => 'status-pending-review', 'stage' => 'pricing-extension-review', 'lifecycle' => 'on_hold', 'confirmed_list' => false],
            'processing' => ['crm_tag' => 'status-confirmed',      'stage' => 'confirmed-paid', 'lifecycle' => 'confirmed_paid', 'confirmed_list' => true],
            'completed'  => ['crm_tag' => 'status-confirmed',      'stage' => 'completed', 'lifecycle' => 'completed', 'confirmed_list' => true],
            'cancelled'  => ['crm_tag' => 'status-cancelled',      'stage' => 'cancelled', 'lifecycle' => 'cancelled', 'confirmed_list' => false],
            'failed'     => ['crm_tag' => 'status-cancelled',      'stage' => 'cancelled', 'lifecycle' => 'failed', 'confirmed_list' => false],
            'refunded'   => ['crm_tag' => 'status-cancelled',      'stage' => 'cancelled', 'lifecycle' => 'refunded', 'confirmed_list' => false],
        ];
        if (!isset($status_map[$new_status])) return;
        $map = $status_map[$new_status];

        $wc_order->update_meta_data('_mad4b_order_lifecycle_status', $map['lifecycle']);
        $wc_order->save();

        $tour_order_id = self::resolve_linked_tour_order_for_wc($wc_order);
        if ($tour_order_id > 0) {
            update_post_meta($tour_order_id, '_mad4b_order_lifecycle_status', $map['lifecycle']);
            update_post_meta($tour_order_id, '_mad4b_wc_order_id', $order_id);
        }

        if (!empty($cfg['sync_fluentcrm'])) {
            $email = sanitize_email((string)$wc_order->get_billing_email());
            if ($email !== '') {
                $lists = $map['confirmed_list'] ? ['confirmed-travelers'] : [];
                $names = [
                    'first_name' => (string)$wc_order->get_billing_first_name(),
                    'last_name'  => (string)$wc_order->get_billing_last_name(),
                ];
                self::sync_fluentcrm_contact($email, $names, $lists, [$map['crm_tag']], ['status-pending-review', 'status-quoted', 'status-confirmed', 'status-cancelled']);
            }
        }

        if (!empty($cfg['sync_fluentboards'])) {
            $task_id = (int)$wc_order->get_meta('_mad4b_fbs_task_id', true);
            if ($task_id <= 0 && $tour_order_id > 0) {
                $task_id = (int)get_post_meta($tour_order_id, '_mad4b_fbs_task_id', true);
            }
            if ($task_id > 0) {
                self::move_board_task_stage($task_id, $map['stage']);
            }
        }
    }

    /**
     * @param array<string,mixed> $data
     * @return array{has_extensions:bool,nights:int,placement:string,plan:array,extra_transfers:array,accom_change:array,overflow_extras:array,addon_tags:array<int,string>}
     */
    public static function parse_extension_payload(array $data): array {
        $decode = static function ($v): array {
            if (is_array($v)) return $v;
            if (!is_string($v) || trim($v) === '') return [];
            $d = json_decode(wp_unslash($v), true);
            return is_array($d) ? $d : [];
        };

        $plan = $decode($data['mad4b_itinerary_extension_plan_json'] ?? '');
        $extra_transfers = $decode($data['mad4b_extra_transfer_legs_json'] ?? '');
        $accom_change = $decode($data['mad4b_accommodation_change_json'] ?? '');
        $overflow_extras = $decode($data['mad4b_overflow_extras_json'] ?? '');
        $nights = max(0, (int)($data['mad4b_extension_nights_count'] ?? ($plan['required_extra_nights'] ?? 0)));
        $placement = sanitize_key((string)($data['mad4b_extension_placement'] ?? ($plan['placement'] ?? 'in_program')));

        $tags = [];
        if ($nights > 0 || ($placement !== '' && $placement !== 'in_program')) $tags[] = 'addon-stay-extension';
        if (!empty($accom_change)) $tags[] = 'addon-hotel-swap';
        if (!empty($extra_transfers)) $tags[] = 'addon-extra-transfer';
        if (!empty($overflow_extras)) $tags[] = 'addon-overflow-extras';
        if (!empty($plan['multi_country_border_check_required'])) $tags[] = 'addon-multi-country';

        return [
            'has_extensions'  => !empty($tags),
            'nights'          => $nights,
            'placement'       => $placement,
            'plan'            => $plan,
            'extra_transfers' => $extra_transfers,
            'accom_change'    => $accom_change,
            'overflow_extras' => $overflow_extras,
            'addon_tags'      => array_values(array_unique($tags)),
        ];
    }

    /**
     * @param array<string,mixed> $names
     * @param array<int,string> $list_slugs
     * @param array<int,string> $tag_slugs
     * @param array<int,string> $remove_tag_slugs
     */
    public static function sync_fluentcrm_contact(string $email, array $names = [], array $list_slugs = [], array $tag_slugs = [], array $remove_tag_slugs = []): int {
        if (!function_exists('FluentCrmApi') || $email === '') return 0;
        try {
            $contact_api = FluentCrmApi('contacts');
            $data = ['email' => $email, 'status' => 'subscribed'];
            if (!empty($names['first_name'])) $data['first_name'] = sanitize_text_field((string)$names['first_name']);
            if (!empty($names['last_name'])) $data['last_name'] = sanitize_text_field((string)$names['last_name']);
            $contact = $contact_api->createOrUpdate($data);
            if (!$contact || empty($contact->id)) return 0;

            if (!empty($remove_tag_slugs)) {
                $rm = array_diff($remove_tag_slugs, $tag_slugs);
                if (!empty($rm)) $contact->detachTags($rm);
            }
            if (!empty($list_slugs)) $contact->attachLists($list_slugs);
            if (!empty($tag_slugs)) $contact->attachTags($tag_slugs);
            return (int)$contact->id;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * @return array{board_id:int,stage_id:int,board_title:string,stage_title:string}
     */
    public static function resolve_board_and_stage(string $stage_hint): array {
        global $wpdb;
        $out = ['board_id' => 0, 'stage_id' => 0, 'board_title' => '', 'stage_title' => ''];
        $bt = $wpdb->prefix . 'fbs_boards';
        $st = $wpdb->prefix . 'fbs_board_terms';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $bt)) !== $bt) return $out;

        $cfg = self::get_config();
        $board = $wpdb->get_row($wpdb->prepare("SELECT id, title FROM {$bt} WHERE title = %s LIMIT 1", (string)$cfg['preferred_board_title']));
        if (!$board) {
            $board = $wpdb->get_row($wpdb->prepare("SELECT id, title FROM {$bt} WHERE title = %s LIMIT 1", (string)$cfg['fallback_board_title']));
        }
        if (!$board) {
            $board = $wpdb->get_row("SELECT id, title FROM {$bt} ORDER BY id ASC LIMIT 1");
        }
        if (!$board) return $out;

        $out['board_id'] = (int)$board->id;
        $out['board_title'] = (string)$board->title;

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $st)) === $st) {
            $stages = $wpdb->get_results($wpdb->prepare("SELECT id, title, slug FROM {$st} WHERE board_id = %d AND type = 'stage' ORDER BY position ASC", $out['board_id']));
            $hint = strtolower($stage_hint);
            $first = null;
            foreach ($stages as $s) {
                if ($first === null) $first = $s;
                $sl = strtolower((string)($s->slug ?? ''));
                $tl = strtolower((string)$s->title);
                if ($sl === $hint || ($hint !== '' && (str_contains($tl, $hint) || str_contains($sl, $hint)))) {
                    $out['stage_id'] = (int)$s->id;
                    $out['stage_title'] = (string)$s->title;
                    break;
                }
                if ($hint === 'pricing-extension-review' && (str_contains($tl, 'progress') || str_contains($tl, 'pricing') || str_contains($tl, 'review'))) {
                    $out['stage_id'] = (int)$s->id;
                    $out['stage_title'] = (string)$s->title;
                    break;
                }
                if ($hint === 'confirmed-paid' && (str_contains($tl, 'confirm') || str_contains($tl, 'paid') || str_contains($tl, 'progress'))) {
                    $out['stage_id'] = (int)$s->id;
                    $out['stage_title'] = (string)$s->title;
                    break;
                }
            }
            if ($out['stage_id'] <= 0 && $first) {
                $out['stage_id'] = (int)$first->id;
                $out['stage_title'] = (string)$first->title;
            }
        }
        return $out;
    }

    public static function create_or_update_board_task(string $title, string $description, string $stage_hint, int $existing_task_id = 0): int {
        if (!class_exists('\FluentBoards\App\Models\Task')) return 0;
        $target = self::resolve_board_and_stage($stage_hint);
        if ($target['board_id'] <= 0) return 0;
        try {
            if ($existing_task_id > 0) {
                $task = \FluentBoards\App\Models\Task::find($existing_task_id);
                if ($task) {
                    if ($target['stage_id'] > 0) $task->stage_id = $target['stage_id'];
                    $task->save();
                    return (int)$task->id;
                }
            }
            if (class_exists('\FluentBoards\App\Services\TaskService')) {
                $svc = new \FluentBoards\App\Services\TaskService();
                $task = $svc->createTask([
                    'title'       => mb_substr($title, 0, 190),
                    'description' => $description,
                    'board_id'    => $target['board_id'],
                    'stage_id'    => $target['stage_id'],
                    'priority'    => str_contains($stage_hint, 'pricing') ? 'high' : 'medium',
                ], (int)$target['board_id']);
                return is_object($task) ? (int)($task->id ?? 0) : 0;
            }
        } catch (\Throwable $e) {
            return 0;
        }
        return 0;
    }

    public static function move_board_task_stage(int $task_id, string $stage_hint): bool {
        if ($task_id <= 0 || !class_exists('\FluentBoards\App\Models\Task')) return false;
        try {
            $task = \FluentBoards\App\Models\Task::find($task_id);
            if (!$task) return false;
            $target = self::resolve_board_and_stage($stage_hint);
            if ($target['stage_id'] <= 0) return false;
            $task->stage_id = $target['stage_id'];
            $task->save();
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @param int|string $entry_id
     */
    private static function find_latest_tour_order_for_entry($entry_id, string $email): int {
        global $wpdb;
        if ($email === '') return 0;
        $pid = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'tour_email' AND pm.meta_value = %s
             WHERE p.post_type = 'tour_orders'
             ORDER BY p.ID DESC LIMIT 1",
            $email
        ));
        return $pid;
    }

    /**
     * @param int|string $entry_id
     * @param array<string,mixed> $names
     * @param array<string,mixed> $parsed
     */
    private static function format_task_description($entry_id, string $email, array $names, array $parsed, int $tour_order_id): string {
        $full_name = trim((string)($names['first_name'] ?? '') . ' ' . (string)($names['last_name'] ?? ''));
        $lines = [
            "Submission ID: #{$entry_id}",
            "Traveler: " . ($full_name !== '' ? $full_name : 'N/A') . " ({$email})",
            "Tour Order Post: " . ($tour_order_id > 0 ? "#{$tour_order_id}" : 'N/A'),
            "Extension Nights: " . (int)$parsed['nights'],
            "Placement: " . (string)$parsed['placement'],
            "Addon Tags: " . (!empty($parsed['addon_tags']) ? implode(', ', $parsed['addon_tags']) : 'None'),
            "Extra Transfers: " . count($parsed['extra_transfers']),
            "Hotel Swaps: " . count($parsed['accom_change']),
            "Overflow Extras: " . count($parsed['overflow_extras']),
        ];
        return implode("\n", $lines);
    }

    public static function rest_public_extension_plan(\WP_REST_Request $req): \WP_REST_Response {
        $tour_id = absint($req->get_param('tour_id'));
        $post = $tour_id > 0 ? get_post($tour_id) : null;
        if (!$post || $post->post_type !== 'tours-and-activities' || $post->post_status !== 'publish') {
            return new \WP_REST_Response(['ok' => false, 'error' => 'tour_not_available'], 404);
        }
        $extra_ids = array_slice(array_values(array_unique(array_filter(array_map('absint', explode(',', (string)$req->get_param('extra_ids')))))), 0, 40);
        $plan = null;
        if (class_exists('MAD4B_Itinerary_Extension_Planner_V1')) {
            try { $plan = MAD4B_Itinerary_Extension_Planner_V1::plan($tour_id, ['extra_ids' => $extra_ids]); } catch (\Throwable $e) { $plan = null; }
        }
        $nights = is_array($plan) ? max(0, (int)($plan['required_extra_nights'] ?? 0)) : 0;
        $placement = is_array($plan) ? sanitize_key((string)($plan['placement'] ?? 'in_program')) : 'in_program';
        return new \WP_REST_Response([
            'ok'                                  => true,
            'tour_id'                             => $tour_id,
            'selected_extra_ids'                  => $extra_ids,
            'mad4b_extension_nights_count'        => $nights,
            'mad4b_extension_placement'           => $placement,
            'mad4b_extra_transfer_legs_json'      => is_array($plan['extra_transfer_legs'] ?? null) ? $plan['extra_transfer_legs'] : [],
            'mad4b_accommodation_change_json'     => is_array($plan['accommodation_changes'] ?? null) ? $plan['accommodation_changes'] : [],
            'mad4b_overflow_extras_json'          => is_array($plan['overflow_extras'] ?? null) ? $plan['overflow_extras'] : [],
            'mad4b_itinerary_extension_plan_json' => [
                'tour_id' => $tour_id,
                'tour_title' => get_the_title($tour_id),
                'required_extra_nights' => $nights,
                'placement' => $placement,
                'multi_country_border_check_required' => !empty($plan['multi_country_border_check_required']),
                'counts' => $plan['counts'] ?? [],
            ],
        ], 200);
    }

    public static function enqueue_frontend_bridge(): void {
        if (is_admin() || !is_singular('tours-and-activities')) return;
        $cfg = self::get_config();
        if (empty($cfg['enabled']) || !is_readable(__DIR__ . '/assets/ff6-extension-bridge-v1.js')) return;
        wp_enqueue_script('mad4b-ff6-extension-bridge-v1', plugin_dir_url(__FILE__) . 'assets/ff6-extension-bridge-v1.js', [], self::VERSION, true);
        wp_localize_script('mad4b-ff6-extension-bridge-v1', 'mad4bFF6ExtBridge', [
            'restUrl' => esc_url_raw(rest_url('mad4b-pricing/v1/public/itinerary-extension-plan')),
            'tourId'  => (int)get_queried_object_id(),
            'formId'  => (int)$cfg['booking_form_id'],
        ]);
    }

    public static function register_order_metabox(): void {
        if (!current_user_can('manage_woocommerce')) return;
        $hpos = class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        add_meta_box(self::METABOX_ID, 'Itinerary Extensions, CRM & Boards', [self::class, 'render_order_metabox'], $hpos ? 'woocommerce_page_wc-orders' : 'shop_order', 'normal', 'default');
    }

    public static function render_order_metabox($post_or_order): void {
        $order = ($post_or_order instanceof \WC_Order) ? $post_or_order : (function_exists('wc_get_order') ? wc_get_order($post_or_order->ID ?? 0) : null);
        if (!$order instanceof \WC_Order) { echo '<p>Order context unavailable.</p>'; return; }
        $toid = (int)$order->get_meta('_mad4b_tour_order_id', true);
        $rd = static function (string $k) use ($order, $toid): string {
            $v = (string)$order->get_meta($k, true);
            return ($v === '' && $toid > 0) ? (string)get_post_meta($toid, $k, true) : $v;
        };
        $lifecycle = $rd('_mad4b_order_lifecycle_status') ?: 'pending_review';
        $fc_id = (int)$rd('_mad4b_fc_contact_id');
        $fbs_id = (int)$rd('_mad4b_fbs_task_id');
        $ext = self::parse_extension_payload([
            'mad4b_itinerary_extension_plan_json' => $rd('mad4b_itinerary_extension_plan_json'),
            'mad4b_extension_nights_count'        => $rd('mad4b_extension_nights_count'),
            'mad4b_extension_placement'           => $rd('mad4b_extension_placement'),
            'mad4b_extra_transfer_legs_json'      => $rd('mad4b_extra_transfer_legs_json'),
            'mad4b_accommodation_change_json'     => $rd('mad4b_accommodation_change_json'),
            'mad4b_overflow_extras_json'          => $rd('mad4b_overflow_extras_json'),
        ]);
        echo '<p><strong>Lifecycle:</strong> ' . esc_html($lifecycle)
            . ' &nbsp;|&nbsp; <strong>Extension Nights:</strong> ' . esc_html((string)$ext['nights']) . ' (' . esc_html($ext['placement']) . ')'
            . ' &nbsp;|&nbsp; <strong>Transfers:</strong> ' . esc_html((string)count($ext['extra_transfers']))
            . ' &nbsp;|&nbsp; <strong>Hotel Swaps:</strong> ' . esc_html((string)count($ext['accom_change']))
            . ' &nbsp;|&nbsp; <strong>Overflow:</strong> ' . esc_html((string)count($ext['overflow_extras'])) . '</p>';
        $links = [];
        if ($toid > 0 && ($u = get_edit_post_link($toid))) $links[] = '<a href="' . esc_url($u) . '">Tour Order #' . $toid . '</a>';
        if ($fc_id > 0) $links[] = '<a href="' . esc_url(admin_url('admin.php?page=fluentcrm-admin#/subscribers/' . $fc_id)) . '">FluentCRM #' . $fc_id . '</a>';
        if ($fbs_id > 0) {
            $t = self::resolve_board_and_stage('');
            $links[] = '<a href="' . esc_url(admin_url($t['board_id'] > 0 ? 'admin.php?page=fluent-boards#/boards/' . $t['board_id'] . '/tasks/' . $fbs_id : 'admin.php?page=fluent-boards')) . '">FluentBoards Task #' . $fbs_id . '</a>';
        }
        echo '<p><strong>Links:</strong> ' . ($links ? implode(' | ', $links) : 'No linked CRM / Board / Tour Order yet.') . '</p>';
        if (!empty($ext['addon_tags'])) echo '<p><strong>Tags:</strong> <code>' . esc_html(implode('</code> <code>', $ext['addon_tags'])) . '</code></p>';
        $oid = (int)$order->get_id();
        echo '<div style="margin-top:10px;padding-top:10px;border-top:1px solid #dcdcde;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">';
        $action_url = esc_url(admin_url('admin-post.php'));
        $nonce = wp_create_nonce('mad4b_orch_sync_' . $oid);
        echo '<a class="button button-secondary" href="' . esc_url(add_query_arg(['action'=>'mad4b_orch_sync_order','order_id'=>$oid,'_wpnonce'=>$nonce], $action_url)) . '">Sync CRM &amp; Boards</a>';
        foreach (['pricing_extension_review'=>'Review','quoted'=>'Quoted','confirmed_paid'=>'Confirmed','operating'=>'Operating','completed'=>'Completed','cancelled'=>'Cancelled'] as $st => $lbl) {
            $u = add_query_arg(['action'=>'mad4b_orch_sync_order','order_id'=>$oid,'target_lifecycle'=>$st,'_wpnonce'=>$nonce], $action_url);
            echo '<a class="button button-small" href="' . esc_url($u) . '">' . esc_html($lbl) . '</a>';
        }
        echo '</div>';
    }

    public static function lifecycle_map(): array {
        return [
            'pending_review'           => ['crm_tag' => 'status-pending-review', 'stage' => 'new-request',              'confirmed_list' => false],
            'pricing_extension_review' => ['crm_tag' => 'status-pending-review', 'stage' => 'pricing-extension-review', 'confirmed_list' => false],
            'on_hold'                  => ['crm_tag' => 'status-pending-review', 'stage' => 'pricing-extension-review', 'confirmed_list' => false],
            'quoted'                   => ['crm_tag' => 'status-quoted',         'stage' => 'quoted',                   'confirmed_list' => false],
            'confirmed_paid'           => ['crm_tag' => 'status-confirmed',      'stage' => 'confirmed-paid',           'confirmed_list' => true],
            'operating'                => ['crm_tag' => 'status-confirmed',      'stage' => 'operating',                'confirmed_list' => true],
            'completed'                => ['crm_tag' => 'status-confirmed',      'stage' => 'completed',                'confirmed_list' => true],
            'cancelled'                => ['crm_tag' => 'status-cancelled',      'stage' => 'cancelled',                'confirmed_list' => false],
            'failed'                   => ['crm_tag' => 'status-cancelled',      'stage' => 'cancelled',                'confirmed_list' => false],
            'refunded'                 => ['crm_tag' => 'status-cancelled',      'stage' => 'cancelled',                'confirmed_list' => false],
        ];
    }

    public static function resolve_linked_tour_order_for_wc(\WC_Order $wc_order): int {
        $toid = (int)$wc_order->get_meta('_mad4b_tour_order_id', true);
        if ($toid > 0) return $toid;
        $email = sanitize_email((string)$wc_order->get_billing_email());
        if ($email === '') return 0;
        $toid = self::find_latest_tour_order_for_entry(0, $email);
        if ($toid > 0) {
            $wc_order->update_meta_data('_mad4b_tour_order_id', $toid);
            $wc_order->save();
            update_post_meta($toid, '_mad4b_wc_order_id', (int)$wc_order->get_id());
        }
        return $toid;
    }

    public static function on_tour_order_saved(int $post_id, \WP_Post $post, bool $update): void {
        if (!$update || wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) return;
        $cfg = self::get_config();
        if (empty($cfg['enabled'])) return;
        static $busy = [];
        if (isset($busy[$post_id])) return;
        $busy[$post_id] = true;

        $email = sanitize_email((string)get_post_meta($post_id, 'tour_email', true));
        $lc = sanitize_key((string)get_post_meta($post_id, '_mad4b_order_lifecycle_status', true));
        if ($lc === '') {
            $lc = $post->post_status === 'publish' ? 'confirmed_paid' : ($post->post_status === 'trash' ? 'cancelled' : 'pending_review');
        }
        $map = self::lifecycle_map()[$lc] ?? self::lifecycle_map()['pending_review'];

        if (!empty($cfg['sync_fluentcrm']) && $email !== '') {
            $names = [
                'first_name' => (string)get_post_meta($post_id, 'tour_first_name', true),
                'last_name'  => (string)get_post_meta($post_id, 'tour_last_name', true),
            ];
            $cid = self::sync_fluentcrm_contact($email, $names, $map['confirmed_list'] ? ['confirmed-travelers'] : [], [$map['crm_tag']], ['status-pending-review', 'status-quoted', 'status-confirmed', 'status-cancelled']);
            if ($cid > 0) update_post_meta($post_id, '_mad4b_fc_contact_id', $cid);
        }
        if (!empty($cfg['sync_fluentboards'])) {
            $tid = (int)get_post_meta($post_id, '_mad4b_fbs_task_id', true);
            if ($tid > 0) self::move_board_task_stage($tid, $map['stage']);
        }
        unset($busy[$post_id]);
    }

    public static function handle_admin_order_sync(): void {
        if (!current_user_can('manage_woocommerce')) wp_die('Insufficient permission', 403);
        $oid = absint($_GET['order_id'] ?? 0);
        check_admin_referer('mad4b_orch_sync_' . $oid);
        $order = function_exists('wc_get_order') ? wc_get_order($oid) : null;
        if (!$order instanceof \WC_Order) wp_die('Order not found', 404);

        $toid = self::resolve_linked_tour_order_for_wc($order);
        $target = isset($_GET['target_lifecycle']) ? sanitize_key((string)$_GET['target_lifecycle']) : '';
        $lmap = self::lifecycle_map();
        if ($target !== '' && isset($lmap[$target])) {
            $m = $lmap[$target];
            $order->update_meta_data('_mad4b_order_lifecycle_status', $target);
            $order->save();
            if ($toid > 0) update_post_meta($toid, '_mad4b_order_lifecycle_status', $target);
            $email = sanitize_email((string)$order->get_billing_email());
            if ($email !== '') {
                $cid = self::sync_fluentcrm_contact($email, ['first_name' => (string)$order->get_billing_first_name(), 'last_name' => (string)$order->get_billing_last_name()], $m['confirmed_list'] ? ['confirmed-travelers'] : [], [$m['crm_tag']], ['status-pending-review', 'status-quoted', 'status-confirmed', 'status-cancelled']);
                if ($cid > 0) { $order->update_meta_data('_mad4b_fc_contact_id', $cid); $order->save(); if ($toid > 0) update_post_meta($toid, '_mad4b_fc_contact_id', $cid); }
            }
            $tid = (int)$order->get_meta('_mad4b_fbs_task_id', true);
            if ($tid <= 0 && $toid > 0) $tid = (int)get_post_meta($toid, '_mad4b_fbs_task_id', true);
            if ($tid > 0) self::move_board_task_stage($tid, $m['stage']);
        } else {
            self::on_wc_order_status_changed($oid, '', (string)$order->get_status(), $order);
        }
        $ref = wp_get_referer();
        wp_safe_redirect($ref ?: admin_url('admin.php?page=wc-orders&action=edit&id=' . $oid));
        exit;
    }

    public static function rest_audit(): \WP_REST_Response {
        global $wpdb;
        $p = $wpdb->prefix;
        $to_total = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='tour_orders' AND post_status NOT IN ('auto-draft','trash')");
        $to_no_crm = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_mad4b_fc_contact_id' WHERE p.post_type='tour_orders' AND p.post_status NOT IN ('auto-draft','trash') AND (m.meta_value IS NULL OR m.meta_value='' OR m.meta_value='0')");
        $to_no_fbs = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key='_mad4b_fbs_task_id' WHERE p.post_type='tour_orders' AND p.post_status NOT IN ('auto-draft','trash') AND (m.meta_value IS NULL OR m.meta_value='' OR m.meta_value='0')");
        $tables = $wpdb->get_col('SHOW TABLES');
        $wc_hpos_cnt = in_array("{$p}wc_orders", $tables, true) ? (int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}wc_orders") : 0;
        $wc_cpt_cnt = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='shop_order'");
        return new \WP_REST_Response([
            'ok'                       => true,
            'version'                  => self::VERSION,
            'tour_orders_total'        => $to_total,
            'tour_orders_missing_crm'  => $to_no_crm,
            'tour_orders_missing_fbs'  => $to_no_fbs,
            'wc_orders_hpos_count'     => $wc_hpos_cnt,
            'wc_orders_legacy_count'   => $wc_cpt_cnt,
            'fluentcrm_active'         => in_array("{$p}fc_subscribers", $tables, true),
            'fluentboards_active'      => in_array("{$p}fbs_boards", $tables, true),
            'target_board'             => self::resolve_board_and_stage('new-request'),
        ], 200);
    }
}
