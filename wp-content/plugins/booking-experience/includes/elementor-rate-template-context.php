<?php
/**
 * Elementor-native Template Widget binding to a source Rate.
 *
 * Authoring: choose any reusable Elementor template with the native Template
 * widget, then enable "Use current Rate context". All product-specific
 * eligibility belongs to this adapter, never the reusable Elementor renderer.
 */
namespace BookingExperience;

if ( ! defined( 'ABSPATH' ) ) {
 return;
}

/** Resolve the listing's Rate before Elementor enters its nested template. */
function elementor_listing_rate() : ?\WP_Post {
 $rate = null;
 if ( function_exists( 'jet_engine' ) ) {
  $listings = jet_engine()->listings->data ?? null;
  if ( is_object( $listings ) && is_callable( [ $listings, 'get_current_object' ] ) ) {
   $candidate = $listings->get_current_object();
   if ( $candidate instanceof \WP_Post && $candidate->post_type === 'tour-rates' ) {
    $rate = $candidate;
   }
  }
 }
 if ( ! $rate ) {
  $current = get_post( get_the_ID() );
  if ( $current instanceof \WP_Post && $current->post_type === 'tour-rates' ) {
   $rate = $current;
  }
 }
 return $rate;
}

/**
 * Keep this eligibility independent of Elementor document/element IDs.
 * Use the existing Tour Stay adapter's data policy and QA visibility rules.
 */
function elementor_eligible_rate( ?\WP_Post $rate ) : ?array {
 if ( ! $rate || $rate->post_type !== 'tour-rates' || $rate->post_status !== 'publish' ) {
  return null;
 }
 $tour = absint( get_post_meta( $rate->ID, 'related_tour_id', true ) );
 if ( ! $tour || get_post_type( $tour ) !== 'tours-and-activities' ||
      get_post_status( $tour ) !== 'publish' ) {
  return null;
 }
 if ( function_exists( 'service_channel_allowed' ) &&
      ! \service_channel_allowed( 'properties', 'tour_component' ) ) {
  return null;
 }
 // The active canonical plan owns the alternatives. Stage-only rates need no
 // synthetic legacy OR assignment; invalid or disabled plans remain hidden.
 $plan = tour_stay_rate_plan( $rate->ID );
 if ( is_wp_error( $plan ) ) {
  return null;
 }
 $properties = $plan['mode'] === 'multi_stage'
  ? array_merge( [], ...array_column( $plan['stages'], 'properties' ) )
  : ( $plan['properties'] ?? [] );
 if ( ! $properties ) {
  return null;
 }
 if ( ! current_user_can( 'manage_woocommerce' ) &&
      ( get_post_meta( $tour, '_booking_experience_qa_pricing_fixture', true ) !== '' ||
        get_post_meta( $rate->ID, '_booking_experience_qa_pricing_fixture', true ) !== '' ) ) {
  return null;
 }
 return [ 'tour' => $tour, 'rate' => (int) $rate->ID ];
}

/** Track currently rendering native Elementor Template widgets per instance. */
function elementor_rate_scopes() : \WeakMap {
 static $scopes = null;
 if ( $scopes === null ) {
  $scopes = new \WeakMap();
 }
 return $scopes;
}

/** Editor-facing control, alongside the existing Service Visibility pattern. */
add_action( 'elementor/element/template/section_template/after_section_end',
 static function ( $element ) {
  if ( ! class_exists( '\Elementor\Controls_Manager' ) ||
       ! method_exists( $element, 'start_controls_section' ) ) {
   return;
  }
  $element->start_controls_section( 'booking_rate_context_section', [
   'label' => __( 'Booking context', 'booking-experience' ),
   'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
  ] );
  $element->add_control( 'booking_rate_context', [
   'label' => __( 'Use current Rate context', 'booking-experience' ),
   'type' => \Elementor\Controls_Manager::SWITCHER,
   'label_on' => __( 'Yes', 'booking-experience' ),
   'label_off' => __( 'No', 'booking-experience' ),
   'return_value' => 'yes',
   'default' => '',
   'description' => __( 'Use when this Template is inside a Rate listing. The selected Section remains editable as a normal Elementor template.', 'booking-experience' ),
  ] );
  $element->end_controls_section();
 }, 25, 1
);

add_action( 'elementor/frontend/widget/before_render', static function ( $widget ) {
 if ( ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ||
      $widget->get_name() !== 'template' ||
      $widget->get_settings( 'booking_rate_context' ) !== 'yes' ) {
  return;
 }
 $scopes = elementor_rate_scopes();
 $resolved = elementor_eligible_rate( elementor_listing_rate() );
 $record = [ 'eligible' => (bool) $resolved, 'callback' => null ];
 if ( $resolved ) {
  $inject = static function ( $attrs ) use ( $resolved ) {
   $attrs['context'] = 'rate';
   $attrs['rate_id'] = $resolved['rate'];
   $attrs['tour_id'] = $resolved['tour'];
   return $attrs;
  };
  add_filter( 'shortcode_atts_booking_tour_stay_options', $inject, 10, 1 );
  $record['callback'] = $inject;
 }
 $scopes[ $widget ] = $record;
}, 30, 1 );

add_filter( 'elementor/frontend/widget/should_render', static function ( $render, $widget ) {
 $scopes = elementor_rate_scopes();
 if ( isset( $scopes[ $widget ] ) && ! $scopes[ $widget ]['eligible'] ) {
  return false;
 }
 return $render;
}, 30, 2 );

add_action( 'elementor/frontend/widget/after_render', static function ( $widget ) {
 $scopes = elementor_rate_scopes();
 if ( ! isset( $scopes[ $widget ] ) ) {
  return;
 }
 $record = $scopes[ $widget ];
 if ( $record['callback'] ) {
  remove_filter( 'shortcode_atts_booking_tour_stay_options', $record['callback'], 10 );
 }
 unset( $scopes[ $widget ] );
}, 30, 1 );
