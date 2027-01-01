<?php
/**
 * Plugin Name: Tour Rates Dynamic Function
 * Description: Adds Tour Rates label builder to JetEngine Dynamic Functions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'jet-engine/dynamic-functions/functions-list', function( $functions ) {

	$functions['tk_tour_rates_label'] = array(
		'label' => __( 'Tour Rates Label', 'textdomain' ),
		'type'  => 'raw',
		'cb'    => 'tk_tour_rates_dynamic_function_cb',
		'custom_settings' => array(
			'separator' => array(
				'label'   => __( 'Separator', 'textdomain' ),
				'type'    => 'text',
				'default' => ' | ',
			),
			'date_format' => array(
				'label'   => __( 'Date Format', 'textdomain' ),
				'type'    => 'text',
				'default' => 'd M Y',
			),
			'show_program' => array(
				'label'   => __( 'Show Program', 'textdomain' ),
				'type'    => 'switcher',
				'default' => true,
			),
			'show_package' => array(
				'label'   => __( 'Show Package', 'textdomain' ),
				'type'    => 'switcher',
				'default' => true,
			),
			'show_route' => array(
				'label'   => __( 'Show Route', 'textdomain' ),
				'type'    => 'switcher',
				'default' => true,
			),
			'show_day' => array(
				'label'   => __( 'Show Day of Week', 'textdomain' ),
				'type'    => 'switcher',
				'default' => false,
			),
			'show_time' => array(
				'label'   => __( 'Show Day Time', 'textdomain' ),
				'type'    => 'switcher',
				'default' => true,
			),
			'show_dates' => array(
				'label'   => __( 'Show Date Range', 'textdomain' ),
				'type'    => 'switcher',
				'default' => true,
			),
			'show_price' => array(
				'label'   => __( 'Show Lowest Price', 'textdomain' ),
				'type'    => 'switcher',
				'default' => true,
			),
			'show_rate_reference' => array(
				'label' => __( 'Show Rate reference', 'mad4b-commerce' ),
				'type' => 'switcher',
				'default' => true,
			),
			'price_prefix' => array(
				'label'   => __( 'Price Prefix', 'textdomain' ),
				'type'    => 'text',
				'default' => 'From ',
			),
		),
	);

	return $functions;
} );

/** Identifiers and interface strings are distinct from rate pricing authority.
 * Read WPML translations at request time, never duplicate rate financial data. */
if (!function_exists('tk_trdf_rate_ui_label')) {
 function tk_trdf_rate_ui_label(string $kind): string {
  $base=['reference'=>'Rate','from'=>'From '][$kind]??'';
  if($base==='')return '';
  $language=strtolower(substr((string)apply_filters('wpml_current_language','en'),0,2));
  $translated=apply_filters('wpml_translate_single_string',$base,'MAD4B Rate Presentation','rate_'.$kind,$language);
  if(is_string($translated)&&trim($translated)!==''&&$translated!==$base)return $translated;
  $fallback=[
   'ar'=>['reference'=>'رمز السعر','from'=>'يبدأ من '],
   'fr'=>['reference'=>'Tarif','from'=>'À partir de '],
   'de'=>['reference'=>'Tarif','from'=>'Ab '],
   'es'=>['reference'=>'Tarifa','from'=>'Desde '],
   'it'=>['reference'=>'Tariffa','from'=>'Da ']
  ];
  return $fallback[$language][$kind]??$base;
 }
}
if (!function_exists('tk_trdf_rate_public_reference')) {
 function tk_trdf_rate_public_reference(int $rate_id):string {
  if($rate_id<1 || get_post_type($rate_id)!=='tour-rates')return '';
  $explicit=trim((string)get_post_meta($rate_id,'rate_code',true));
  if($explicit!=='')return sanitize_text_field($explicit);
  // In this tenant the published Rate title is its visible numeric identifier.
  // Never claim a generated value is an authored rate_code meta field.
  $title=trim((string)get_the_title($rate_id));
  return preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,39}$/D',$title)?$title:(string)$rate_id;
 }
}
add_action('init',static function(){
 foreach(['reference'=>'Rate','from'=>'From '] as $name=>$value)
  do_action('wpml_register_single_string','MAD4B Rate Presentation','rate_'.$name,$value);
},25);

if ( ! function_exists( 'tk_trdf_get_term_name' ) ) {
function tk_trdf_get_term_name( $term_id ) {
	$term_id = (int) $term_id;

	if ( ! $term_id ) {
		return '';
	}

	$term = get_term( $term_id );

	if ( ! $term || is_wp_error( $term ) ) {
		return '';
	}

	// Display the translated label when WPML is active, without changing stored IDs.
	if ( has_filter( 'wpml_object_id' ) && ! empty( $term->taxonomy ) ) {
		$lang = apply_filters( 'wpml_current_language', null );

		if ( $lang ) {
			$translated_id = apply_filters( 'wpml_object_id', $term_id, $term->taxonomy, true, $lang );

			if ( $translated_id && (int) $translated_id !== $term_id ) {
				$translated_term = get_term( (int) $translated_id, $term->taxonomy );

				if ( $translated_term && ! is_wp_error( $translated_term ) && ! empty( $translated_term->name ) ) {
					return $translated_term->name;
				}
			}
		}
	}

	return $term->name;
}
}

if ( ! function_exists( 'tk_trdf_format_date' ) ) {
function tk_trdf_format_date( $timestamp, $format = 'd M Y' ) {
	$timestamp = (int) $timestamp;

	if ( ! $timestamp ) {
		return '';
	}

	// WPML changes get_locale(), but wp_date() may still use the English abbreviated month.
	// Translate the native d M Y presentation without touching rate timestamps.
	$lang = (string) apply_filters( 'wpml_current_language', 'en' );
	$locales = array(
		'ar' => 'ar_EG', 'fr' => 'fr_FR', 'de' => 'de_DE',
		'es' => 'es_ES', 'it' => 'it_IT'
	);
	if ( isset( $locales[$lang] ) && $format === 'd M Y' && class_exists( 'IntlDateFormatter' ) ) {
		$fmt = new IntlDateFormatter( $locales[$lang], IntlDateFormatter::NONE,
			IntlDateFormatter::NONE, 'UTC', IntlDateFormatter::GREGORIAN, 'dd MMM yyyy' );
		if ( $fmt ) {
			$localized = $fmt->format( $timestamp );
			if ( is_string( $localized ) && $localized !== '' ) return $localized;
		}
	}
	return wp_date( $format, $timestamp );
}
}

if (!function_exists('tk_trdf_get_lowest_price')) {
function tk_trdf_get_lowest_price($post_id) {
 $post_id=absint($post_id);
 if(!$post_id || get_post_type($post_id)!=='tour-rates'
  || !function_exists('pricing_audience_quote'))return '';
 $min=null;$currency='';
 $display_currency=function_exists('pricing_display_currency')?strtoupper((string)pricing_display_currency()):'';
 foreach(['single','double','triple'] as $occupancy){
  $quote=pricing_audience_quote($post_id,'general',$occupancy);
  if(!is_array($quote)||($quote['status']??'')!=='available')continue;
  $value=$quote['final']??null;
  $source=strtoupper((string)($quote['source_currency']??''));
  if(!is_numeric($value)||(float)$value<=0||!preg_match('/^[A-Z]{3}$/',$source))continue;
  $target=$display_currency?:$source;
  if($source!==$target){
   if(!function_exists('pricing_currency_convert'))continue;
   $value=pricing_currency_convert((float)$value,$source,$target);
  }
  if(!is_numeric($value)||(float)$value<=0)continue;
  if($min===null||(float)$value<$min){$min=(float)$value;$currency=$target;}
 }
 if($min===null || !$currency)return '';
 $decimals=(int)($min==floor($min)?0:2);
 return number_format_i18n($min,$decimals).' '.$currency;
}
}

/**
 * أهم جزء: التقاط current query object
 */
if ( ! function_exists( 'tk_trdf_get_current_tour_rate_id' ) ) {
function tk_trdf_get_current_tour_rate_id() {

	// 1) JetEngine current object ID
	if (
		function_exists( 'jet_engine' ) &&
		isset( jet_engine()->listings ) &&
		isset( jet_engine()->listings->data ) &&
		method_exists( jet_engine()->listings->data, 'get_current_object_id' )
	) {
		$current_id = (int) jet_engine()->listings->data->get_current_object_id();

		if ( $current_id && 'tour-rates' === get_post_type( $current_id ) ) {
			return $current_id;
		}
	}

	// 2) JetEngine current object
	if (
		function_exists( 'jet_engine' ) &&
		isset( jet_engine()->listings ) &&
		isset( jet_engine()->listings->data ) &&
		method_exists( jet_engine()->listings->data, 'get_current_object' )
	) {
		$current_object = jet_engine()->listings->data->get_current_object();

		if ( $current_object instanceof WP_Post ) {
			if ( 'tour-rates' === $current_object->post_type ) {
				return (int) $current_object->ID;
			}
		}

		if ( is_object( $current_object ) && ! empty( $current_object->ID ) ) {
			$current_id = (int) $current_object->ID;

			if ( $current_id && 'tour-rates' === get_post_type( $current_id ) ) {
				return $current_id;
			}
		}

		if ( is_array( $current_object ) && ! empty( $current_object['ID'] ) ) {
			$current_id = (int) $current_object['ID'];

			if ( $current_id && 'tour-rates' === get_post_type( $current_id ) ) {
				return $current_id;
			}
		}
	}

	// 3) Fallback
	$fallback_id = get_the_ID();

	if ( $fallback_id && 'tour-rates' === get_post_type( $fallback_id ) ) {
		return (int) $fallback_id;
	}

	return 0;
}
}

if ( ! function_exists( 'tk_tour_rates_dynamic_function_cb' ) ) {
function tk_tour_rates_dynamic_function_cb( $func_data ) {

	$post_id = tk_trdf_get_current_tour_rate_id();

	if ( ! $post_id ) {
		return '';
	}

	$settings = isset( $func_data['custom_settings'] ) ? $func_data['custom_settings'] : array();

	$separator    = isset( $settings['separator'] ) ? $settings['separator'] : ' | ';
	$date_format  = isset( $settings['date_format'] ) ? $settings['date_format'] : 'd M Y';
		if ( ! array_key_exists( 'show_time', $settings ) ) {
			$settings['show_time'] = 'yes';
		}
	$price_prefix = isset( $settings['price_prefix'] ) ? (string)$settings['price_prefix'] : 'From ';
	if(trim($price_prefix)==='From')$price_prefix=tk_trdf_rate_ui_label('from');


	$program = tk_trdf_get_term_name( get_post_meta( $post_id, 'related_program_term_id', true ) );
	$package = tk_trdf_get_term_name( get_post_meta( $post_id, 'related_package_term_id', true ) );
	// Departure details must never be inferred from preselected taxonomy values.
	// The shared governance source verifies opt-in and resolves Tour origin.
	$trusted = class_exists('MAD4B_Rate_Departure_Details_V1')
		&& MAD4B_Rate_Departure_Details_V1::is_enabled( $post_id );
	$route = $trusted ? MAD4B_Rate_Departure_Details_V1::origin( $post_id ) : '';
		if ( $trusted && '' === $route ) {
			$route = tk_trdf_get_term_name( get_post_meta( $post_id, 'related_origin_destination_term_id', true ) );
		}
	$day   = $trusted ? MAD4B_Rate_Departure_Details_V1::actual_day_time( $post_id, 'day' ) : '';
	$time  = $trusted ? MAD4B_Rate_Departure_Details_V1::actual_day_time( $post_id, 'time' ) : '';

	$start = tk_trdf_format_date( get_post_meta( $post_id, 'tour_rate_start_date', true ), $date_format );
	$end   = tk_trdf_format_date( get_post_meta( $post_id, 'tour_rate_end_date', true ), $date_format );

	$date_range = '';
	if ( $start && $end ) {
		$date_range = $start . ' → ' . $end;
	} elseif ( $start ) {
		$date_range = $start;
	} elseif ( $end ) {
		$date_range = $end;
	}

	$lowest_price = tk_trdf_get_lowest_price( $post_id );

	$parts = array();
	$rate_ref=tk_trdf_rate_public_reference($post_id);
	if((!array_key_exists('show_rate_reference',$settings)||!empty($settings['show_rate_reference']))&&$rate_ref!==''){
		$parts[]=tk_trdf_rate_ui_label('reference').' '.$rate_ref;
	}


		$show_program_eff = ! empty( $settings['show_program'] ) || ( $trusted && ( $day || $time || $route ) );
		if ( $show_program_eff && $program ) {
		$parts[] = $program;
	}

	if ( ! empty( $settings['show_package'] ) && $package ) {
		$parts[] = $package;
	}

		$schedule_parts = array();
		if ( ! empty( $settings['show_day'] ) && $day ) {
			$schedule_parts[] = $day;
		}
		if ( ! empty( $settings['show_time'] ) && $time ) {
			$schedule_parts[] = $time;
		}
		if ( ! empty( $settings['show_route'] ) && $route ) {
			$lang = strtolower( substr( (string) apply_filters( 'wpml_current_language', 'en' ), 0, 2 ) );
			$origin_prefixes = array(
				'ar' => 'من ',
				'fr' => 'Depuis ',
				'de' => 'Ab ',
				'es' => 'Desde ',
				'it' => 'Da ',
			);
			$origin_prefix = isset( $origin_prefixes[ $lang ] ) ? $origin_prefixes[ $lang ] : 'From ';
			$schedule_parts[] = $origin_prefix . $route;
		}
		if ( ! empty( $schedule_parts ) ) {
			$parts[] = implode( ' · ', $schedule_parts );
		}

	if ( ! empty( $settings['show_dates'] ) && $date_range ) {
		$parts[] = $date_range;
	}

	if ( ! empty( $settings['show_price'] ) && $lowest_price ) {
		$parts[] = $price_prefix . $lowest_price;
	}

	$label = implode( $separator, array_filter( $parts ) );

	if ( '' === $label ) {
		return '';
	}

	$optin = $trusted ? '1' : '0';
	// Visible contract for monitoring across unrelated Tour Rates and WPML URLs.
	return '<span class="tk-tour-rate-label" data-mad4b-rate-id="' . esc_attr( $post_id ) . '" data-mad4b-rate-reference="' . esc_attr( $rate_ref ) . '" data-mad4b-departure-optin="' . esc_attr( $optin ) . '">' . esc_html( $label ) . '</span>';
}
}