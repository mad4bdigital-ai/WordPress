<?php
/**
 * Export the effective frontend Kit and its enabled Elementor breakpoints.
 * This entry point is read only and runs through WP-CLI.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    return;
}

$elementor = class_exists( 'Elementor\Plugin', false ) ? \Elementor\Plugin::$instance : null;
if ( ! is_callable( [ $elementor->breakpoints ?? null, 'get_active_breakpoints' ] )
    || ! is_callable( [ $elementor->kits_manager ?? null, 'get_active_kit_for_frontend' ] ) ) {
    \WP_CLI::error( 'Active Elementor Breakpoints Manager or Kit is unavailable.' );
}

$kit = $elementor->kits_manager->get_active_kit_for_frontend();
if ( ! is_callable( [ $kit, 'get_id' ] ) || (int) $kit->get_id() < 1 ) {
    \WP_CLI::error( 'Active frontend Kit is unavailable.' );
}

$breakpoints = [];
foreach ( $elementor->breakpoints->get_active_breakpoints() as $name => $breakpoint ) {
    $value = $breakpoint->get_value();
    $direction = $breakpoint->get_direction();
    if ( ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $name )
        || ! ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) )
        || ! in_array( $direction, [ 'min', 'max' ], true ) ) {
        \WP_CLI::error( 'Elementor returned an unsupported active breakpoint.' );
    }
    $breakpoints[] = [ 'name' => $name, 'value' => (int) $value, 'direction' => $direction ];
}

echo wp_json_encode( [
    'contract' => 'mad4b.elementor-active-breakpoints.v1',
    'site_host' => strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ),
    'kit_id' => (int) $kit->get_id(),
    'breakpoints' => $breakpoints,
], JSON_UNESCAPED_SLASHES ), "\n";
