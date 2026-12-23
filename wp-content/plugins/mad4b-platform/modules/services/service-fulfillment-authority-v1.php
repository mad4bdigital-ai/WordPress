<?php
/**
 * Service-family booking fulfillment authority & `service-activation` JetEngine fields.
 * Owns service-level configuration and option-page UI injection; delegates product/rate
 * resolution to mad4b-commerce and edit-screen metabox UI to booking-experience.
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Service_Fulfillment_Authority_V1')) {
    final class MAD4B_Service_Fulfillment_Authority_V1 {
        public const SERVICE_OPTION = 'service-activation';
        public const FAMILIES = [
            'tours' => 'Tours & Activities',
            'properties' => 'Properties & Accommodation',
            'transportations' => 'Transportation',
            'visas' => 'Visa Services',
        ];
        public const MODES = ['inherit', 'inquiry_only', 'request_to_book', 'instant_booking'];

        public static function service_mode(string $family): string {
            if (!isset(self::FAMILIES[$family])) {
                return 'disabled';
            }
            if (!function_exists('service_channel_mode')) {
                return 'disabled';
            }
            return service_channel_mode($family);
        }

        public static function configured(string $family): string|WP_Error {
            if (!isset(self::FAMILIES[$family])) {
                return new WP_Error('unified_fulfillment_service_unknown');
            }
            $options = get_option(self::SERVICE_OPTION, []);
            if (!is_array($options)) {
                return new WP_Error('unified_fulfillment_service_settings_invalid');
            }
            $mode = $options[$family . '_booking_fulfillment_mode'] ?? 'inherit';
            if ($mode === null || $mode === '') {
                $mode = 'inherit';
            }
            if (!in_array($mode, self::MODES, true)) {
                return new WP_Error('unified_fulfillment_service_mode_invalid');
            }
            return $mode;
        }

        public static function fields(array $fields, $page): array {
            if (($page->slug ?? '') !== self::SERVICE_OPTION) {
                return $fields;
            }
            $present = array_column($fields, 'name');
            foreach (self::FAMILIES as $family => $label) {
                $name = $family . '_booking_fulfillment_mode';
                if (in_array($name, $present, true)) {
                    continue;
                }
                $fields[] = [
                    'name' => $name,
                    'title' => 'Booking Fulfillment — ' . $label,
                    'type' => 'select',
                    'object_type' => 'field',
                    'options_source' => 'manual',
                    'width' => '100%',
                    'description' => 'Inherit the global Booking Fulfillment mode, or set a separate default for this Service. Service Activation channel mode remains a hard gate. Product/Unit/Rate can override the mode but cannot bypass activation, availability or checkout readiness.',
                    'options' => [
                        ['key' => 'inherit', 'value' => 'Inherit global setting'],
                        ['key' => 'inquiry_only', 'value' => 'Inquiry Only'],
                        ['key' => 'request_to_book', 'value' => 'Request to Book'],
                        ['key' => 'instant_booking', 'value' => 'Instant Booking — subject to native readiness'],
                    ],
                ];
            }
            return $fields;
        }

        public static function boot(): void {
            add_filter('jet-engine/options-pages/raw-fields', [__CLASS__, 'fields'], 55, 2);
        }
    }
    MAD4B_Service_Fulfillment_Authority_V1::boot();
}
