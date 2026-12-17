<?php
/**
 * Plugin Name: MAD4B Feature 009 Portable Mobile Archive Filters
 * Description: Scope-limited mobile disclosure of the existing JetSmartFilters archive panel.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
/**
 * Only suppress the legacy disclosure when the selected archive has a
 * native, published Elementor popup attached to the legacy trigger.
 * Unknown documents and legacy-only archives continue to use the fallback.
 */
function mad4b_feature009_has_native_popup( array $elements ): bool {
    foreach ( $elements as $element ) {
        if ( ! is_array( $element ) ) { continue; }
        if ( ( $element['id'] ?? '' ) === '697ba59f' && ( $element['widgetType'] ?? '' ) === 'button' ) {
            $tag = $element['settings']['__dynamic__']['link'] ?? '';
            if ( is_string( $tag ) && preg_match( '/^\[elementor-tag\s+[^\]]*\bname="popup"[^\]]*\bsettings="([^"]+)"/', $tag, $matches ) ) {
                $settings = json_decode( rawurldecode( $matches[1] ), true );
                $popup = $settings['popup'] ?? null;
                if ( ( is_string( $popup ) || is_int( $popup ) ) && ctype_digit( (string) $popup ) && (int) $popup > 0
                    && in_array( $settings['action'] ?? 'open', [ '', 'open' ], true )
                    && 'publish' === get_post_status( (int) $popup )
                    && 'elementor_library' === get_post_type( (int) $popup )
                    && 'popup' === get_post_meta( (int) $popup, '_elementor_template_type', true ) ) {
                    return true;
                }
            }
        }
        if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) && mad4b_feature009_has_native_popup( $element['elements'] ) ) {
            return true;
        }
    }
    return false;
}

function mad4b_feature009_archive_uses_native_popup(): bool {
    if ( ! class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ) ) { return false; }
    $module = \ElementorPro\Modules\ThemeBuilder\Module::instance();
    $documents = $module->get_conditions_manager()->get_documents_for_location( 'archive' );
    if ( ! is_array( $documents ) || count( $documents ) !== 1 ) { return false; }
    $document = reset( $documents );
    if ( ! is_object( $document ) || ! is_callable( [ $document, 'get_elements_data' ] ) ) { return false; }
    $elements = $document->get_elements_data();
    return is_array( $elements ) && mad4b_feature009_has_native_popup( $elements );
}

add_action('wp_enqueue_scripts', static function (): void {
    // Company-neutral: the archive and its native Elementor widgets own this UI.
    // A missing DFSB SEO profile must never disable the mobile filter disclosure.
    if (!is_post_type_archive('tours-and-activities')) { return; }
    if ( mad4b_feature009_archive_uses_native_popup() ) { return; }
    $base = WP_CONTENT_DIR . '/mu-plugins/assets/feature009-mobile-filters/';
    $url = content_url('/mu-plugins/assets/feature009-mobile-filters/');
    $css = $base . 'mad4b-feature009-mobile-filters.css';
    $js = $base . 'mad4b-feature009-mobile-filters.js';
    if (is_readable($css)) {
        wp_enqueue_style('mad4b-feature009-mobile-archive-filters', $url . basename($css), [], (string)filemtime($css));
    }
    if (is_readable($js)) {
        wp_enqueue_script('mad4b-feature009-mobile-archive-filters', $url . basename($js), [], (string)filemtime($js), ['in_footer'=>true, 'strategy'=>'defer']);
    }
}, 110);
