<?php
/**
 * Remote-executable surface (REST, WP-CLI, WP Abilities) for governed Google
 * Sheets write and live connection-health operations inside Mad4b Site Control
 * Plane. Reuses MAD4B_SCP_Google_Drive_Context's existing encrypted OAuth grant.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class MAD4B_SCP_Google_Sheets_Remote {
	const CONTRACT = 'mad4b.google-sheets-remote.v1';
	const REST_NAMESPACE = 'mad4b/v1';
	const ABILITY_STATUS = 'mad4b/google-sheets-status';
	const ABILITY_CREATE = 'mad4b/google-sheets-create';
	const ABILITY_BATCH_UPDATE = 'mad4b/google-sheets-batch-update';

	public static function boot() {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ), 40 );
			add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ), 40 );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'mad4b sheets status', array( __CLASS__, 'cli_status' ) );
			WP_CLI::add_command( 'mad4b sheets create', array( __CLASS__, 'cli_create' ) );
			WP_CLI::add_command( 'mad4b sheets batch-update', array( __CLASS__, 'cli_batch_update' ) );
		}
	}

	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	public static function rest_permission() {
		if ( self::can_manage() ) {
			return true;
		}
		return new WP_Error(
			'mad4b_sheets_remote_denied',
			'Administrator capability (manage_options) is required for Google Sheets remote operations.',
			array( 'status' => 403 )
		);
	}

	public static function register_rest_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/google-sheets/status',
			array(
				'methods' => 'GET',
				'callback' => array( __CLASS__, 'rest_status' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
				'args' => array(
					'live' => array(
						'type' => 'boolean',
						'required' => false,
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/google-sheets/spreadsheets',
			array(
				'methods' => 'POST',
				'callback' => array( __CLASS__, 'rest_create' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/google-sheets/spreadsheets/(?P<spreadsheet_id>[a-zA-Z0-9_-]{10,128})/values-batch-update',
			array(
				'methods' => 'POST',
				'callback' => array( __CLASS__, 'rest_batch_update' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
	}

	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		wp_register_ability(
			self::ABILITY_STATUS,
			array(
				'label' => 'Google Sheets Write Status',
				'description' => 'Check Google Sheets write scope and live OAuth refresh readiness.',
				'category' => 'mad4b-control-plane',
				'execute_callback' => array( __CLASS__, 'ability_status' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'input_schema' => array(
					'type' => 'object',
					'properties' => array(
						'live' => array( 'type' => 'boolean', 'default' => false ),
					),
					'additionalProperties' => false,
				),
			)
		);
		wp_register_ability(
			self::ABILITY_CREATE,
			array(
				'label' => 'Create Google Spreadsheet',
				'description' => 'Create a Google Spreadsheet with explicit worksheet tabs using the existing encrypted Google OAuth grant.',
				'category' => 'mad4b-control-plane',
				'execute_callback' => array( __CLASS__, 'ability_create' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'input_schema' => array(
					'type' => 'object',
					'required' => array( 'title' ),
					'properties' => array(
						'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ),
						'tab_names' => array(
							'type' => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
					'additionalProperties' => false,
				),
			)
		);
		wp_register_ability(
			self::ABILITY_BATCH_UPDATE,
			array(
				'label' => 'Batch Update Google Spreadsheet Values',
				'description' => 'Write rows across worksheet ranges in a Google Spreadsheet using the existing encrypted Google OAuth grant.',
				'category' => 'mad4b-control-plane',
				'execute_callback' => array( __CLASS__, 'ability_batch_update' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'input_schema' => array(
					'type' => 'object',
					'required' => array( 'spreadsheet_id', 'data' ),
					'properties' => array(
						'spreadsheet_id' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{10,128}$' ),
						'value_input_option' => array( 'type' => 'string', 'enum' => array( 'RAW', 'USER_ENTERED' ), 'default' => 'RAW' ),
						'data' => array( 'type' => 'array' ),
					),
					'additionalProperties' => false,
				),
			)
		);
	}

	public static function ability_status( $input = array() ) {
		$live = ! empty( $input['live'] );
		if ( ! class_exists( 'MAD4B_SCP_Google_Drive_Context' ) ) {
			return new WP_Error( 'mad4b_sheets_context_missing', 'Google Drive context class is unavailable.' );
		}
		return MAD4B_SCP_Google_Drive_Context::sheets_write_status( $live );
	}

	public static function ability_create( $input = array() ) {
		if ( ! class_exists( 'MAD4B_SCP_Google_Drive_Context' ) ) {
			return new WP_Error( 'mad4b_sheets_context_missing', 'Google Drive context class is unavailable.' );
		}
		$title = isset( $input['title'] ) ? (string) $input['title'] : '';
		$tabs = isset( $input['tab_names'] ) && is_array( $input['tab_names'] ) ? $input['tab_names'] : array();
		return MAD4B_SCP_Google_Drive_Context::sheets_create_spreadsheet( $title, $tabs );
	}

	public static function ability_batch_update( $input = array() ) {
		if ( ! class_exists( 'MAD4B_SCP_Google_Drive_Context' ) ) {
			return new WP_Error( 'mad4b_sheets_context_missing', 'Google Drive context class is unavailable.' );
		}
		$id = isset( $input['spreadsheet_id'] ) ? (string) $input['spreadsheet_id'] : '';
		$data = isset( $input['data'] ) && is_array( $input['data'] ) ? $input['data'] : array();
		$opt = isset( $input['value_input_option'] ) ? (string) $input['value_input_option'] : 'RAW';
		return MAD4B_SCP_Google_Drive_Context::sheets_batch_update_values( $id, $data, $opt );
	}

	private static function format_rest( $result, $ok_status = 200 ) {
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			if ( in_array( $result->get_error_code(), array( 'mad4b_google_drive_reconnect_required', 'mad4b_sheets_write_scope_missing', 'mad4b_sheets_google_connection_unavailable' ), true ) ) {
				$status = 409;
			}
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array( 'status' => $status >= 400 ? $status : 400, 'details' => is_array( $data ) ? $data : array() )
			);
		}
		return new WP_REST_Response( $result, $ok_status );
	}

	public static function rest_status( $request ) {
		$live = is_object( $request ) && method_exists( $request, 'get_param' ) ? (bool) $request->get_param( 'live' ) : false;
		return self::format_rest( self::ability_status( array( 'live' => $live ) ) );
	}

	public static function rest_create( $request ) {
		$body = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : array();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		return self::format_rest( self::ability_create( $body ), 201 );
	}

	public static function rest_batch_update( $request ) {
		$id = is_object( $request ) && method_exists( $request, 'get_param' ) ? (string) $request->get_param( 'spreadsheet_id' ) : '';
		$body = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : array();
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$body['spreadsheet_id'] = $id;
		return self::format_rest( self::ability_batch_update( $body ) );
	}

	public static function cli_status( $args, $assoc ) {
		$live = isset( $assoc['live'] );
		$res = self::ability_status( array( 'live' => $live ) );
		if ( is_wp_error( $res ) ) {
			WP_CLI::error( $res->get_error_code() . ': ' . $res->get_error_message() );
		}
		WP_CLI::line( wp_json_encode( $res, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) );
	}

	public static function cli_create( $args, $assoc ) {
		$title = isset( $assoc['title'] ) ? (string) $assoc['title'] : '';
		$tabs = array();
		if ( isset( $assoc['tabs'] ) && '' !== trim( (string) $assoc['tabs'] ) ) {
			$tabs = array_values( array_filter( array_map( 'trim', explode( ',', (string) $assoc['tabs'] ) ) ) );
		}
		$res = self::ability_create( array( 'title' => $title, 'tab_names' => $tabs ) );
		if ( is_wp_error( $res ) ) {
			WP_CLI::error( $res->get_error_code() . ': ' . $res->get_error_message() );
		}
		WP_CLI::line( wp_json_encode( $res, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) );
	}

	public static function cli_batch_update( $args, $assoc ) {
		$id = isset( $args[0] ) ? (string) $args[0] : '';
		$file = isset( $assoc['file'] ) ? (string) $assoc['file'] : '';
		if ( '' === $file || ! is_readable( $file ) ) {
			WP_CLI::error( 'Readable --file=<json_path> is required.' );
		}
		$raw = file_get_contents( $file );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $decoded ) ) {
			WP_CLI::error( 'Invalid JSON payload in ' . $file );
		}
		$data = isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : $decoded;
		$opt = isset( $assoc['input-option'] ) ? (string) $assoc['input-option'] : 'RAW';
		$res = self::ability_batch_update(
			array(
				'spreadsheet_id' => $id,
				'data' => $data,
				'value_input_option' => $opt,
			)
		);
		if ( is_wp_error( $res ) ) {
			WP_CLI::error( $res->get_error_code() . ': ' . $res->get_error_message() );
		}
		WP_CLI::line( wp_json_encode( $res, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) );
	}
}

MAD4B_SCP_Google_Sheets_Remote::boot();
