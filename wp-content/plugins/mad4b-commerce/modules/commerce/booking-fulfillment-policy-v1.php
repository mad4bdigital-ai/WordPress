<?php
/**
 * Commerce-owned Booking Fulfillment Policy & Unified Inheritance Resolver.
 * Split from legacy mu-plugins 489 + 490:
 * - Service-family authority & `service-activation` fields -> mad4b-platform
 * - Product/Unit/Rate policy resolution & intent auth      -> mad4b-commerce (this file)
 * - Edit-screen metabox UI & save handler                  -> booking-experience
 */
defined('ABSPATH') || exit;

if (!class_exists('MAD4B_Booking_Fulfillment_Policy_V1')) {
    final class MAD4B_Booking_Fulfillment_Policy_V1 {
        public const OPTION = 'etg-dynamic-pricing-controls_booking_fulfillment_mode';
        public const META = '_mad4b_booking_fulfillment_override_v1';
        public const SLUG = 'mad4b-booking-fulfillment';
        public const SAVE = 'mad4b_booking_fulfillment_save_v1';
        public const VALUES = ['inquiry_only', 'request_to_book', 'instant_booking'];

        public static function option_name(): string {
            if (class_exists('MAD4B_Pricing_Page_Context_V1', false)
                && defined('MAD4B_Pricing_Page_Context_V1::BOOKING_FULFILLMENT_OPTION')) {
                return (string) MAD4B_Pricing_Page_Context_V1::BOOKING_FULFILLMENT_OPTION;
            }
            return self::OPTION;
        }

        public static function permitted(): bool {
            return current_user_can('commerce_manage_pricing') && current_user_can('manage_woocommerce');
        }

        public static function mode($mode): bool {
            return is_string($mode) && in_array($mode, self::VALUES, true);
        }

        public static function global_mode(): string {
            return self::global_observation()['mode'];
        }

        public static function global_observation(): array {
            $option = self::option_name();
            $r = function_exists('shared_product_pricing_policy_observation_v1')
                ? shared_product_pricing_policy_observation_v1('booking_fulfillment_mode', 'inquiry_only')
                : ['state' => 'legacy_compatibility', 'source' => $option, 'value' => get_option($option, 'inquiry_only')];
            return [
                'mode' => self::mode($r['value']) ? $r['value'] : 'inquiry_only',
                'source' => $r['source'],
                'state' => $r['state'],
            ];
        }

        public static function resolve(int $tour, int $rate = 0): array|WP_Error {
            if (!class_exists('MAD4B_Unified_Booking_Fulfillment_V2')) {
                return new WP_Error('unified_fulfillment_runtime_unavailable');
            }
            if (get_post_type($tour) !== 'tours-and-activities') {
                return new WP_Error('fulfillment_tour_invalid');
            }
            if ($rate && get_post_type($rate) !== 'tour-rates') {
                return new WP_Error('fulfillment_rate_invalid');
            }
            $decision = MAD4B_Unified_Booking_Fulfillment_V2::resolved($rate ?: $tour);
            if (is_wp_error($decision)) {
                return $decision;
            }
            if ((int) $decision['product_id'] !== $tour) {
                return new WP_Error('fulfillment_rate_invalid');
            }
            return [
                'contract' => 'mad4b.booking-fulfillment-policy.v2',
                'mode' => $decision['effective_mode'],
                'source' => $decision['blocker'] === 'tour_booking_globally_disabled'
                    ? 'booking_disabled'
                    : ($decision['blocker'] ?: $decision['source']),
                'tour_id' => $tour,
                'rate_id' => $rate ?: null,
                'family' => 'tours',
                'service_activation_mode' => $decision['service_activation_mode'],
                'pricing_engine_independent' => true,
                'checkout_authority' => false,
            ];
        }

        public static function authorize_intent(int $tour, int $rate, string $intent): array|WP_Error {
            if (!class_exists('MAD4B_Unified_Booking_Fulfillment_V2')) {
                return new WP_Error('unified_fulfillment_runtime_unavailable');
            }
            if (get_post_type($tour) !== 'tours-and-activities') {
                return new WP_Error('fulfillment_tour_invalid');
            }
            if ($rate && get_post_type($rate) !== 'tour-rates') {
                return new WP_Error('fulfillment_rate_invalid');
            }
            $decision = MAD4B_Unified_Booking_Fulfillment_V2::authorize($rate ?: $tour, $intent);
            if (is_wp_error($decision)) {
                return $decision;
            }
            if ((int) $decision['product_id'] !== $tour) {
                return new WP_Error('fulfillment_rate_invalid');
            }
            return [
                'contract' => 'mad4b.booking-fulfillment-policy.v2',
                'mode' => $decision['effective_mode'],
                'source' => $decision['blocker'] ?: $decision['source'],
                'tour_id' => $tour,
                'rate_id' => $rate ?: null,
                'intent' => $intent,
                'allowed' => true,
                'booking_authority' => false,
                'checkout_authority' => false,
            ];
        }

        public static function labels(): array {
            return [
                'inherit' => 'Inherit',
                'inquiry_only' => 'Inquiry only',
                'request_to_book' => 'Request to Book',
                'instant_booking' => 'Instant Booking (subject to readiness)',
            ];
        }

        public static function boot(): void {
            if (!is_admin()) {
                return;
            }
            add_action('admin_init', [__CLASS__, 'redirect_legacy_page'], 2);
        }

        public static function redirect_legacy_page(): void {
            if (!self::permitted()
                || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET'
                || sanitize_key((string) ($_GET['page'] ?? '')) !== self::SLUG) {
                return;
            }
            wp_safe_redirect(admin_url('admin.php?page=dynamic-pricing-controls'), 302, 'MAD4B Unified Pricing Controls');
            exit;
        }
    }
    MAD4B_Booking_Fulfillment_Policy_V1::boot();
}

if (!class_exists('MAD4B_Unified_Booking_Fulfillment_V2')) {
    final class MAD4B_Unified_Booking_Fulfillment_V2 {
        public const SCHEMA = 'mad4b.unified-booking-fulfillment.v2';
        public const SERVICE_OPTION = 'service-activation';
        public const FAMILIES = [
            'tours' => 'Tours & Activities',
            'properties' => 'Properties & Accommodation',
            'transportations' => 'Transportation',
            'visas' => 'Visa Services',
        ];
        public const TYPES = [
            'tours-and-activities' => ['tours', null],
            'tour-rates' => ['tours', 'related_tour_id'],
            'properties' => ['properties', null],
            'units' => ['properties', 'jet_relation_223'],
            'property-rates' => ['properties', 'prop_related_property_id'],
            'transportations' => ['transportations', null],
            'transport-rates' => ['transportations', 'related_transportation_id'],
        ];
        public const META = '_mad4b_booking_fulfillment_override_v1';
        public const MODES = ['inherit', 'inquiry_only', 'request_to_book', 'instant_booking'];

        public static function family(string $type): ?string {
            $value = self::TYPES[$type][0] ?? null;
            if (!$value && function_exists('service_channel_owner')) {
                $value = service_channel_owner($type);
            }
            return $value && isset(self::FAMILIES[$value]) ? $value : null;
        }

        public static function parents(int $id, string $type): array|WP_Error {
            $link = self::TYPES[$type][1] ?? null;
            if (!$link) {
                return ['product_id' => $id, 'rate_id' => 0];
            }
            if ($link === 'jet_relation_223') {
                global $wpdb;
                $table = $wpdb->prefix . 'jet_rel_default';
                $parents = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT parent_object_id FROM $table WHERE rel_id=%d AND child_object_id=%d LIMIT 2",
                    223,
                    $id
                ));
                if (count($parents) !== 1) {
                    return new WP_Error('unified_fulfillment_unit_relation_unverified');
                }
                $parent = (int) $parents[0];
            } else {
                $parent = (int) get_post_meta($id, $link, true);
            }
            $ownerType = match ($type) {
                'tour-rates' => 'tours-and-activities',
                'units', 'property-rates' => 'properties',
                'transport-rates' => 'transportations',
                default => null,
            };
            if (!$parent || !$ownerType || get_post_type($parent) !== $ownerType) {
                return new WP_Error('unified_fulfillment_parent_not_verified');
            }
            return ['product_id' => $parent, 'rate_id' => $type === 'units' ? 0 : $id];
        }

        public static function service_mode(string $family): string {
            if (class_exists('MAD4B_Service_Fulfillment_Authority_V1')) {
                return MAD4B_Service_Fulfillment_Authority_V1::service_mode($family);
            }
            if (!isset(self::FAMILIES[$family]) || !function_exists('service_channel_mode')) {
                return 'disabled';
            }
            return service_channel_mode($family);
        }

        public static function configured(string $family): string|WP_Error {
            if (class_exists('MAD4B_Service_Fulfillment_Authority_V1')) {
                return MAD4B_Service_Fulfillment_Authority_V1::configured($family);
            }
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

        public static function resolved(int $id, string $channel = 'standalone'): array|WP_Error {
            if ($id < 1 || !get_post($id)) {
                return new WP_Error('unified_fulfillment_product_not_found');
            }
            $type = get_post_type($id);
            $family = self::family($type);
            if (!$family) {
                return new WP_Error('unified_fulfillment_unsupported_product_type');
            }
            if (!in_array($channel, ['standalone', 'tour_component'], true)) {
                return new WP_Error('unified_fulfillment_channel_invalid');
            }
            if (get_post_status($id) !== 'publish') {
                return new WP_Error('unified_fulfillment_post_not_published');
            }
            $relation = self::parents($id, $type);
            if (is_wp_error($relation)) {
                return $relation;
            }
            $product = (int) $relation['product_id'];
            if (get_post_status($product) !== 'publish') {
                return new WP_Error('unified_fulfillment_parent_not_published');
            }
            $global = class_exists('MAD4B_Booking_Fulfillment_Policy_V1')
                ? MAD4B_Booking_Fulfillment_Policy_V1::global_mode()
                : 'inquiry_only';
            $desired = $global;
            $source = 'global';
            $familyMode = self::configured($family);
            if (is_wp_error($familyMode)) {
                return $familyMode;
            }
            if ($familyMode !== 'inherit') {
                $desired = $familyMode;
                $source = 'service_activation';
            }
            $productMode = get_post_meta($product, self::META, true);
            if ($productMode !== '' && $productMode !== null && $productMode !== 'inherit') {
                if (!in_array($productMode, self::MODES, true)) {
                    return new WP_Error('unified_fulfillment_product_override_invalid');
                }
                $desired = $productMode;
                $source = 'product';
            }
            if ($id !== $product && $type === 'units') {
                $unitMode = get_post_meta($id, self::META, true);
                if ($unitMode !== '' && $unitMode !== null && $unitMode !== 'inherit') {
                    if (!in_array($unitMode, self::MODES, true)) {
                        return new WP_Error('unified_fulfillment_unit_override_invalid');
                    }
                    $desired = $unitMode;
                    $source = 'unit';
                }
            }
            if ($type === 'property-rates') {
                $unit = (int) get_post_meta($id, 'prop_related_unit_id', true);
                if (!$unit || get_post_type($unit) !== 'units') {
                    return new WP_Error('unified_fulfillment_rate_unit_unverified');
                }
                $unitRelation = self::parents($unit, 'units');
                if (is_wp_error($unitRelation) || $unitRelation['product_id'] !== $product) {
                    return new WP_Error('unified_fulfillment_rate_unit_owner_mismatch');
                }
                $unitMode = get_post_meta($unit, self::META, true);
                if ($unitMode !== '' && $unitMode !== null && $unitMode !== 'inherit') {
                    if (!in_array($unitMode, self::MODES, true)) {
                        return new WP_Error('unified_fulfillment_unit_override_invalid');
                    }
                    $desired = $unitMode;
                    $source = 'unit';
                }
            }
            if ($relation['rate_id']) {
                $rateMode = get_post_meta($relation['rate_id'], self::META, true);
                if ($rateMode !== '' && $rateMode !== null && $rateMode !== 'inherit') {
                    if (!in_array($rateMode, self::MODES, true)) {
                        return new WP_Error('unified_fulfillment_rate_override_invalid');
                    }
                    $desired = $rateMode;
                    $source = 'rate';
                }
            }
            $service = self::service_mode($family);
            $active = $service === 'standalone_and_tour'
                || ($service === 'tour_only' && $channel === 'tour_component');
            $effective = $desired;
            $blocker = null;
            if (!$active) {
                $effective = 'inquiry_only';
                $blocker = 'service_activation_disallows_channel';
            }
            $booking = function_exists('shared_product_pricing_setting')
                ? shared_product_pricing_setting('booking_enabled')
                : new WP_Error('booking_setting_unavailable');
            if ($family === 'tours' && ($booking !== true)) {
                $effective = 'inquiry_only';
                $blocker = 'tour_booking_globally_disabled';
            }
            $nativeExecutor = $family === 'tours' ? 'booking_v2' : 'not_certified';
            $executionReady = $family === 'tours' && $active && $booking === true;
            if ($family !== 'tours' && $desired !== 'inquiry_only' && $active) {
                $effective = 'inquiry_only';
                $blocker = 'service_booking_executor_not_certified';
            }
            return [
                'contract' => self::SCHEMA,
                'post_type' => $type,
                'post_id' => $id,
                'family' => $family,
                'product_id' => $product,
                'rate_id' => $relation['rate_id'] ?: null,
                'channel' => $channel,
                'service_activation_mode' => $service,
                'global_mode' => $global,
                'service_override' => $familyMode,
                'requested_mode' => $desired,
                'effective_mode' => $effective,
                'source' => $source,
                'service_active' => $active,
                'executor' => $nativeExecutor,
                'intent_execution_ready' => $executionReady,
                'blocker' => $blocker,
                'checkout_authority' => false,
                'payment_authority' => false,
                'price_authority' => false,
            ];
        }

        public static function authorize(int $id, string $intent, string $channel = 'standalone'): array|WP_Error {
            if (!in_array($intent, ['inquiry', 'quote', 'request', 'instant'], true)) {
                return new WP_Error('unified_fulfillment_intent_invalid');
            }
            $decision = self::resolved($id, $channel);
            if (is_wp_error($decision)) {
                return $decision;
            }
            if (!$decision['service_active']) {
                return new WP_Error('unified_fulfillment_service_inactive');
            }
            if (in_array($intent, ['request', 'instant'], true)
                && $decision['blocker'] === 'service_booking_executor_not_certified') {
                return new WP_Error('unified_fulfillment_native_executor_not_ready');
            }
            if ($channel === 'tour_component') {
                $verified = function_exists('shared_product_verified_presentation_tour_id')
                    ? (int) shared_product_verified_presentation_tour_id()
                    : 0;
                if ($verified < 1
                    || get_post_type($verified) !== 'tours-and-activities'
                    || get_post_status($verified) !== 'publish') {
                    return new WP_Error('unified_fulfillment_tour_context_not_verified');
                }
            }
            $mode = $decision['effective_mode'];
            $allowed = match ($mode) {
                'inquiry_only' => in_array($intent, ['inquiry', 'quote'], true),
                'request_to_book' => in_array($intent, ['inquiry', 'quote', 'request'], true),
                'instant_booking' => true,
                default => false,
            };
            if (!$allowed) {
                return new WP_Error('fulfillment_intent_not_permitted');
            }
            if (in_array($intent, ['request', 'instant'], true) && !$decision['intent_execution_ready']) {
                return new WP_Error('unified_fulfillment_native_executor_not_ready');
            }
            return $decision + ['intent' => $intent, 'intent_allowed' => true, 'booking_authority' => false];
        }
    }
}
