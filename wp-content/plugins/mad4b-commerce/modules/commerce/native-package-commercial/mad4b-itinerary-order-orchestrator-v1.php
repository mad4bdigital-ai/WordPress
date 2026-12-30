<?php
/**
 * Unified native orchestrator for Fluent Form #6 itinerary extensions,
 * FluentCRM contact/tag sync, FluentBoards operational pipeline tasks,
 * and WooCommerce order lifecycle sync (HPOS & Legacy CPT compatible).
 */
defined('ABSPATH') || exit;

final class MAD4B_Itinerary_Order_Orchestrator_V1 {
    public const OPTION_KEY = 'mad4b_itinerary_order_orchestrator_v1';
    public const VERSION    = '1.0.0';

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

        $tour_order_id = (int)$wc_order->get_meta('_mad4b_tour_order_id', true);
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
                ]);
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
}
