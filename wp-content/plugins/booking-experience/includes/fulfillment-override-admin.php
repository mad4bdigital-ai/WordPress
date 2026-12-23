<?php
/**
 * Admin edit-screen metabox UI & save handler for Booking Fulfillment overrides.
 * Split from legacy mu-plugin 490:
 * - Service-family authority & `service-activation` fields -> mad4b-platform
 * - Product/Unit/Rate policy resolution & intent auth      -> mad4b-commerce
 * - Edit-screen metabox UI & save handler                  -> booking-experience (this file)
 */
namespace BookingExperience;

defined('ABSPATH') || exit;

if (!class_exists(__NAMESPACE__ . '\\Fulfillment_Override_Admin')) {
    final class Fulfillment_Override_Admin {
        public const META = '_mad4b_booking_fulfillment_override_v1';
        public const BOX_ID = 'mad4b_unified_fulfillment_v2';
        public const MODES = ['inherit', 'inquiry_only', 'request_to_book', 'instant_booking'];
        public const TYPES = [
            'tours-and-activities',
            'tour-rates',
            'properties',
            'units',
            'property-rates',
            'transportations',
            'transport-rates',
        ];
        public const FALLBACK_LABELS = [
            'inherit' => 'Inherit',
            'inquiry_only' => 'Inquiry Only',
            'request_to_book' => 'Request to Book',
            'instant_booking' => 'Instant Booking',
        ];
        public const FALLBACK_FAMILIES = [
            'tours' => 'Tours & Activities',
            'properties' => 'Properties & Accommodation',
            'transportations' => 'Transportation',
            'visas' => 'Visa Services',
        ];

        public static function legacy_mu_owns_metabox(): bool {
            return class_exists('MAD4B_Unified_Booking_Fulfillment_V2', false)
                && method_exists('MAD4B_Unified_Booking_Fulfillment_V2', 'editor_boxes');
        }

        public static function register_boxes(): void {
            if (self::legacy_mu_owns_metabox()) {
                return;
            }
            foreach (self::TYPES as $type) {
                if (post_type_exists($type)) {
                    add_meta_box(
                        self::BOX_ID,
                        'Booking Fulfillment · Inheritance',
                        [__CLASS__, 'render_box'],
                        $type,
                        'side',
                        'default'
                    );
                }
            }
        }

        public static function render_box(\WP_Post $post): void {
            $type = get_post_type($post);
            $family = class_exists('MAD4B_Unified_Booking_Fulfillment_V2')
                ? \MAD4B_Unified_Booking_Fulfillment_V2::family((string) $type)
                : null;
            if (!$family) {
                return;
            }
            $serviceMode = class_exists('MAD4B_Service_Fulfillment_Authority_V1')
                ? \MAD4B_Service_Fulfillment_Authority_V1::service_mode($family)
                : \MAD4B_Unified_Booking_Fulfillment_V2::service_mode($family);
            $familyLabel = self::FALLBACK_FAMILIES[$family] ?? $family;
            $value = (string) get_post_meta($post->ID, self::META, true);
            if ($value === '') {
                $value = 'inherit';
            }
            wp_nonce_field('mad4b_unified_fulfillment_' . $post->ID, 'mad4b_unified_fulfillment_nonce');
            echo '<p><strong>' . esc_html($familyLabel) . '</strong> · <span>' . esc_html($serviceMode) . '</span></p>';
            echo '<label for="mad4b_unified_fulfillment_mode">Booking fulfillment override</label>';
            echo '<select name="mad4b_unified_fulfillment_mode" id="mad4b_unified_fulfillment_mode" style="width:100%">';
            $labels = class_exists('MAD4B_Booking_Fulfillment_Policy_V1')
                ? \MAD4B_Booking_Fulfillment_Policy_V1::labels()
                : self::FALLBACK_LABELS;
            foreach ($labels as $mode => $label) {
                echo '<option value="' . esc_attr($mode) . '"' . selected($value, $mode, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select><p><small>Inherit Global → Service Activation → Product → Unit (where applicable) → Rate. Activation and native readiness always gate execution.</small></p>';
            if ($post->post_status === 'publish' && class_exists('MAD4B_Unified_Booking_Fulfillment_V2')) {
                $decision = \MAD4B_Unified_Booking_Fulfillment_V2::resolved((int) $post->ID);
                if (is_wp_error($decision)) {
                    echo '<p><small>Policy preview blocked: ' . esc_html($decision->get_error_code()) . '</small></p>';
                } else {
                    echo '<div style="padding:9px;background:#f4faf6;border-left:3px solid #398669;border-radius:4px">';
                    echo '<strong>Effective: ' . esc_html(str_replace('_', ' ', (string) $decision['effective_mode'])) . '</strong>';
                    if ($decision['requested_mode'] !== $decision['effective_mode']) {
                        echo '<p style="margin:4px 0">Requested: ' . esc_html(str_replace('_', ' ', (string) $decision['requested_mode'])) . '</p>';
                    }
                    echo '<p style="margin:4px 0">Source: ' . esc_html((string) $decision['source'])
                        . ' · Service: ' . esc_html((string) $decision['service_activation_mode']) . '</p>';
                    if ($decision['blocker']) {
                        echo '<small>Gate: ' . esc_html((string) $decision['blocker']) . '</small>';
                    }
                    echo '</div>';
                }
            }
        }

        public static function save(int $id, \WP_Post $post): void {
            if (self::legacy_mu_owns_metabox()) {
                return;
            }
            if (!isset($_POST['mad4b_unified_fulfillment_nonce'])
                || !is_string($_POST['mad4b_unified_fulfillment_nonce'])) {
                return;
            }
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mad4b_unified_fulfillment_nonce'])), 'mad4b_unified_fulfillment_' . $id)
                || wp_is_post_revision($id)
                || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
                || !current_user_can('edit_post', $id)
                || !class_exists('MAD4B_Booking_Fulfillment_Policy_V1')
                || !\MAD4B_Booking_Fulfillment_Policy_V1::permitted()) {
                return;
            }
            $value = sanitize_key(wp_unslash($_POST['mad4b_unified_fulfillment_mode'] ?? ''));
            if ($value === 'inherit') {
                delete_post_meta($id, self::META);
            } elseif (in_array($value, self::MODES, true)) {
                update_post_meta($id, self::META, $value);
            }
        }

        public static function boot(): void {
            if (!is_admin()) {
                return;
            }
            add_action('add_meta_boxes', [__CLASS__, 'register_boxes'], 30);
            foreach (self::TYPES as $type) {
                add_action('save_post_' . $type, [__CLASS__, 'save'], 25, 2);
            }
        }
    }
    Fulfillment_Override_Admin::boot();
}
