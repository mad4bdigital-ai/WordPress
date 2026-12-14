<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/../integrations/class-mad4b-scp-elementor-bridge-compatibility.php';
require_once __DIR__ . '/../class-mad4b-scp-elementor-native-template-parity.php';
require_once __DIR__ . '/../class-mad4b-scp-dynamic-expression-intelligence.php';
require_once __DIR__ . '/../class-mad4b-scp-resource-dependency-identity.php';
require_once __DIR__ . '/../class-mad4b-scp-language-authority.php';
require_once __DIR__ . '/../class-mad4b-scp-elementor-control-discovery.php';

final class MAD4B_SCP_Elementor_Adapter extends MAD4B_SCP_Adapter_Base {
	const ROOT_PARENT = '__root__';
	const MAX_STRUCTURAL_ROLLBACK_BYTES = 196608;
	public function id() { return 'elementor'; }
	public function label() { return 'Elementor'; }
	public function is_available() { return defined( 'ELEMENTOR_VERSION' ) || class_exists( '\\Elementor\\Plugin' ); }
	public function ability_names() {
		$names = array(
			'read' => array( 'elementor/status', 'elementor/get-document', 'elementor/list-widgets', 'elementor/get-dynamic-tags', 'elementor/validate-document', 'elementor/compare-documents', 'elementor/reconciliation-snapshot', 'elementor/plan-cross-site-reconciliation', 'elementor/font-css-origin-audit', 'elementor/inspect-page-layer-stack', 'elementor/plan-widget-settings', 'elementor/plan-dynamic-tag' ),
			'content' => array( 'elementor/update-widget-settings', 'elementor/clone-subtree', 'elementor/move-element', 'elementor/delete-element', 'elementor/set-dynamic-tag', 'elementor/set-etg-dynamic-tag' ),
			'admin' => array(),
		);
		if ( ! MAD4B_SCP_Elementor_Bridge_Compatibility::available() ) $names['content'] = array_values( array_diff( $names['content'], array( 'elementor/set-etg-dynamic-tag' ) ) );
		return $names;
	}
	public function reversible_contracts() {
		$contracts = array(
			'elementor/update-widget-settings' => 'mad4b.rollback.elementor-widget-settings.v1',
			'elementor/clone-subtree' => 'mad4b.rollback.elementor-clone-subtree.v1',
			'elementor/move-element' => 'mad4b.rollback.elementor-move-element.v1',
			'elementor/delete-element' => 'mad4b.rollback.elementor-delete-element.v1',
			'elementor/set-dynamic-tag' => 'mad4b.rollback.elementor-dynamic-tag.v1',
			'elementor/set-etg-dynamic-tag' => 'mad4b.rollback.elementor-etg-dynamic-tag.v1',
		);
		// Rollback declarations must match abilities actually exposed by this adapter.
		if ( ! MAD4B_SCP_Elementor_Bridge_Compatibility::available() ) unset( $contracts['elementor/set-etg-dynamic-tag'] );
		return $contracts;
	}
	protected function detect_plugin_version() { return defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : ''; }

	public function register_abilities() {
		$this->add_ability( 'elementor/status', 'Get Elementor Status', 'status', array( 'MAD4B_SCP_Policy', 'can_read' ) );
		$this->add_ability(
			'elementor/font-css-origin-audit', 'Audit Generated Elementor Font CSS Origins',
			'font_css_origin_audit', array( $this, 'can_font_css_origin_audit' ),
			$this->schema( array(
				'production_host' => array( 'type' => 'string', 'minLength' => 4, 'maxLength' => 253 ),
			), array( 'production_host' ) )
		);
        $this->add_ability('elementor/inspect-page-layer-stack','Inspect Exact Page Layer Baseline','inspect_page_layer_stack',array($this,'can_edit_post'),$this->schema(array(
            'post_id'=>array('type'=>'integer','minimum'=>1),
            'page_url'=>array('type'=>'string','minLength'=>8,'maxLength'=>2048),
            'page_language'=>array('type'=>'string','minLength'=>2,'maxLength'=>32),
            'viewport_width'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
            'viewport_height'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
        ),array('post_id','page_url','page_language','viewport_width','viewport_height')));
		$this->add_ability( 'elementor/plan-widget-settings', 'Preview Exact Widget Control Patch', 'plan_widget_settings', array( $this, 'can_edit_post' ), $this->schema( array(
			'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'widget_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ), 'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'settings' => array( 'type' => 'object' ), 'remove_settings' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'maxItems' => 20 ),
            'page_url'=>array('type'=>'string','minLength'=>8,'maxLength'=>2048),
            'page_language'=>array('type'=>'string','minLength'=>2,'maxLength'=>32),
            'viewport_width'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
            'viewport_height'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
            'expected_layer_stack_sha256'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
            'expected_scope_digest'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
		), array( 'post_id', 'widget_id', 'expected_sha256', 'settings' ) ) );
		$post_schema = $this->schema( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ) ), array( 'post_id' ) );
        $this->add_ability('elementor/reconciliation-snapshot','Capture Native Reconciliation Snapshot','reconciliation_snapshot',array($this,'can_reconciliation_snapshot'),$post_schema);
        $this->add_ability('elementor/plan-cross-site-reconciliation','Plan Cross-site Elementor Reconciliation','plan_cross_site_reconciliation',array($this,'can_reconciliation_snapshot'),$this->schema(array(
            'post_id'=>array('type'=>'integer','minimum'=>1),
            'source_snapshot'=>array('type'=>'object','additionalProperties'=>true),
        ),array('post_id','source_snapshot')));
		$this->add_ability( 'elementor/get-document', 'Get Elementor Document', 'get_document', array( $this, 'can_read_post' ), $post_schema );
		$this->add_ability( 'elementor/list-widgets', 'List Elementor Widgets', 'list_widgets', array( $this, 'can_read_post' ), $post_schema );
		$this->add_ability( 'elementor/get-dynamic-tags', 'Get Elementor Dynamic Tags', 'get_dynamic_tags', array( $this, 'can_read_post' ), $post_schema );
		$this->add_ability( 'elementor/validate-document', 'Validate Elementor Document', 'validate_document', array( $this, 'can_read_post' ), $post_schema );
		$this->add_ability(
			'elementor/compare-documents',
			'Compare Elementor Documents',
			'compare_documents',
			array( $this, 'can_compare_documents' ),
			$this->schema(
				array(
					'source_post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'target_post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
				),
				array( 'source_post_id', 'target_post_id' )
			)
		);
		$this->add_ability(
			'elementor/update-widget-settings',
			'Update Elementor Widget Settings',
			'update_widget_settings',
			array( $this, 'can_edit_post' ),
			$this->schema(
				array(
					'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'widget_id' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ),
					'settings' => array( 'type' => 'object' ),
					'remove_settings' => array(
						'type' => 'array',
						'maxItems' => 20,
						'uniqueItems' => true,
						'items' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ),
						'default' => array(),
					),
					'expected_sha256' => array( 'type' => 'string', 'minLength' => 64, 'maxLength' => 64 ),
                    'page_url'=>array('type'=>'string','minLength'=>8,'maxLength'=>2048),
                    'page_language'=>array('type'=>'string','minLength'=>2,'maxLength'=>32),
                    'viewport_width'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
                    'viewport_height'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
                    'expected_layer_stack_sha256'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
            'expected_scope_digest'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
				),
				array( 'post_id', 'widget_id', 'settings', 'expected_sha256' )
			),
			'content',
			false,
			true,
			true
		);

		$sha_schema = array( 'type' => 'string', 'minLength' => 64, 'maxLength' => 64, 'pattern' => '^[A-Fa-f0-9]{64}$' );
		$element_id_schema = array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 );
		$parent_schema = array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 );
		$index_schema = array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 5000 );

		$this->add_ability(
			'elementor/clone-subtree',
			'Clone Elementor Subtree',
			'clone_subtree',
			array( $this, 'can_clone_subtree' ),
			$this->schema(
				array(
					'source_post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'source_element_id' => $element_id_schema,
					'target_post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'target_parent_id' => $parent_schema,
					'target_index' => $index_schema,
					'expected_source_sha256' => $sha_schema,
					'expected_target_sha256' => $sha_schema,
					'page_url'=>array('type'=>'string','minLength'=>8,'maxLength'=>2048),
					'page_language'=>array('type'=>'string','minLength'=>2,'maxLength'=>32),
					'viewport_width'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
					'viewport_height'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
					'expected_layer_stack_sha256'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
            'expected_scope_digest'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
				),
				array( 'source_post_id', 'source_element_id', 'target_post_id', 'target_parent_id', 'target_index', 'expected_source_sha256', 'expected_target_sha256' )
			),
			'content', false, true, true
		);

		$this->add_ability(
			'elementor/move-element',
			'Move Elementor Element',
			'move_element',
			array( $this, 'can_edit_post' ),
			$this->schema(
				array(
					'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'element_id' => $element_id_schema,
					'target_parent_id' => $parent_schema,
					'target_index' => $index_schema,
					'expected_sha256' => $sha_schema,
					'page_url'=>array('type'=>'string','minLength'=>8,'maxLength'=>2048),
					'page_language'=>array('type'=>'string','minLength'=>2,'maxLength'=>32),
					'viewport_width'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
					'viewport_height'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
					'expected_layer_stack_sha256'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
            'expected_scope_digest'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
				),
				array( 'post_id', 'element_id', 'target_parent_id', 'target_index', 'expected_sha256' )
			),
			'content', false, true, true
		);

		$this->add_ability(
			'elementor/delete-element',
			'Delete Elementor Element',
			'delete_element',
			array( $this, 'can_edit_post' ),
			$this->schema(
				array(
					'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'element_id' => $element_id_schema,
					'expected_sha256' => $sha_schema,
					'page_url'=>array('type'=>'string','minLength'=>8,'maxLength'=>2048),
					'page_language'=>array('type'=>'string','minLength'=>2,'maxLength'=>32),
					'viewport_width'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
					'viewport_height'=>array('type'=>'integer','minimum'=>1,'maximum'=>16384),
					'expected_layer_stack_sha256'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
            'expected_scope_digest'=>array('type'=>'string','pattern'=>'^[a-f0-9]{64}$'),
				),
				array( 'post_id', 'element_id', 'expected_sha256' )
			),
			'content', false, true, true
		);

		$this->add_ability( 'elementor/plan-dynamic-tag', 'Preview Dynamic Tag Copy', 'plan_dynamic_tag', array( $this, 'can_set_dynamic_tag' ), $this->schema( array(
			'source_post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'target_post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'source_element_id' => $element_id_schema, 'target_element_id' => $element_id_schema, 'source_setting' => $element_id_schema, 'target_setting' => $element_id_schema, 'expected_source_sha256' => $sha_schema, 'expected_target_sha256' => $sha_schema,
		), array( 'source_post_id', 'target_post_id', 'source_element_id', 'target_element_id', 'source_setting', 'target_setting', 'expected_source_sha256', 'expected_target_sha256' ) ) );
		$this->add_ability(
			'elementor/set-dynamic-tag',
			'Set Elementor Dynamic Tag From Exact Source',
			'set_dynamic_tag',
			array( $this, 'can_set_dynamic_tag' ),
			$this->schema(
				array(
					'source_post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'source_element_id' => $element_id_schema,
					'source_setting' => $element_id_schema,
					'target_post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'target_element_id' => $element_id_schema,
					'target_setting' => $element_id_schema,
					'expected_source_sha256' => $sha_schema,
					'expected_target_sha256' => $sha_schema,
				),
				array( 'source_post_id', 'source_element_id', 'source_setting', 'target_post_id', 'target_element_id', 'target_setting', 'expected_source_sha256', 'expected_target_sha256' )
			),
			'content', false, true, true
		);

		if ( MAD4B_SCP_Elementor_Bridge_Compatibility::available() ) {
		$this->add_ability(
			'elementor/set-etg-dynamic-tag',
			'Set Optional Bridge Elementor Dynamic Tag',
			'set_etg_dynamic_tag',
			array( $this, 'can_edit_post' ),
			$this->schema(
				array(
					'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'element_id' => $element_id_schema,
					'target_setting' => $element_id_schema,
					'tag_name' => array(
						'type' => 'string',
						'enum' => MAD4B_SCP_Elementor_Bridge_Compatibility::tag_names(),
					),
					'mode' => array(
						'type' => 'string',
						'enum' => array( 'priority', 'combined', 'all_terms', 'galleries_only', 'primary_images', 'balanced', 'role_priority' ),
					),
					'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 30 ),
					'expected_sha256' => $sha_schema,
				),
				array( 'post_id', 'element_id', 'target_setting', 'tag_name', 'expected_sha256' )
			),
			'content', false, true, true
		);
		}
	}

	/**
	 * Bounded Staging-only read. Scans existing generated CSS; never edits URLs,
	 * downloads fonts, clears caches, triggers Elementor regeneration or writes.
	 * A positive result is a remediation PRECONDITION, not a certified fix.
	 */
	public function can_font_css_origin_audit( $input ) {
		return is_array( $input ) && current_user_can( 'manage_options' )
			&& class_exists( 'MAD4B_SCP_Staging_Write_Owner_Intent', false )
			&& MAD4B_SCP_Staging_Write_Owner_Intent::owner()
			&& class_exists( 'MAD4B_SCP_Site_Profile' )
			&& MAD4B_SCP_Site_Profile::configured()
			&& 'staging' === sanitize_key( (string) MAD4B_SCP_Site_Profile::current_environment() )
			&& MAD4B_SCP_Site_Profile::origin_enrolled()
			&& MAD4B_SCP_Site_Profile::site_urls_match_enrollment();
	}

	public function font_css_origin_audit( $input ) {
		if ( ! $this->can_font_css_origin_audit( $input ) )
			return new WP_Error( 'mad4b_elementor_font_css_owner_staging_required', 'Exact Staging owner read required.' );
		$production_host = strtolower( trim( (string) ( $input['production_host'] ?? '' ) ) );
		$staging_host = strtolower( (string) wp_parse_url( MAD4B_SCP_Site_Profile::current_origin(), PHP_URL_HOST ) );
		if ( strlen( $production_host ) > 253
			|| ! preg_match( '/^(?=.{4,253}$)[a-z0-9](?:[a-z0-9.-]*[a-z0-9])$/D', $production_host )
			|| false === strpos( $production_host, '.' ) || '' === $staging_host
			|| $production_host === $staging_host )
			return new WP_Error( 'mad4b_elementor_font_css_origin_invalid', 'Distinct explicit production hostname required; no URL or path accepted.' );
		// WordPress read-only upload-dir discovery: never create a directory.
		$uploads = function_exists( 'wp_get_upload_dir' ) ? wp_get_upload_dir() : wp_upload_dir( null, false );
		$basedir = is_array( $uploads ) ? (string) ( $uploads['basedir'] ?? '' ) : '';
		// Inspect the dedicated generated Google Fonts CSS first; it contains
		// the absolute production font URLs seen on a migrated installation. Stay read-only.
		$elementor_root = '' !== $basedir ? realpath( $basedir . '/elementor' ) : false;
		$directories = array();
		if ( false !== $elementor_root && is_dir( $elementor_root ) ) {
			foreach ( array( 'google-fonts/css', 'css' ) as $relative ) {
				$directory = realpath( $elementor_root . '/' . $relative );
				if ( false === $directory || ! is_dir( $directory )
					|| 0 !== strpos( $directory, $elementor_root . DIRECTORY_SEPARATOR ) ) continue;
				$directories[ $relative ] = $directory;
			}
		}
		if ( empty( $directories ) )
			return array( 'state' => 'CSS_DIRECTORY_UNAVAILABLE', 'read_only' => true,
				'production_font_references' => null, 'scan_complete' => false, 'mutation_performed' => false );
		$paths = array();
		$complete = true;
		foreach ( $directories as $relative => $directory ) {
			$found = glob( $directory . '/*.css' );
			if ( ! is_array( $found ) ) { $complete = false; continue; }
			sort( $found, SORT_STRING );
			foreach ( $found as $path )
				$paths[] = array( 'path' => $path, 'directory' => $directory,
					'source_directory' => $relative );
		}
		$complete = $complete && count( $paths ) <= 48;
		$files = array();
		$total = 0;
		$font_total = 0;
		foreach ( array_slice( $paths, 0, 48 ) as $entry ) {
			$real = realpath( $entry['path'] );
			if ( false === $real || 0 !== strpos( $real, $entry['directory'] . DIRECTORY_SEPARATOR )
				|| ! is_file( $real ) || ! is_readable( $real )
				|| filesize( $real ) > 262144 ) { $complete = false; continue; }
			$css = file_get_contents( $real );
			if ( ! is_string( $css ) ) { $complete = false; continue; }
			$matches = array();
			$count = preg_match_all( '/url\\(\\s*([^)]{1,2048})\\s*\\)/i', $css, $matches );
			if ( false === $count ) { $complete = false; continue; }
			$leaks = 0;
			$fonts = 0;
			foreach ( $matches[1] as $raw ) {
				$url = trim( trim( $raw ), "'\"" );
				$parts = wp_parse_url( $url );
				if ( ! is_array( $parts ) || empty( $parts['path'] )
					|| ! preg_match( '/\\.(woff2?|ttf|otf|eot)$/i', (string) $parts['path'] ) ) continue;
				++$fonts;
				if ( isset( $parts['host'] ) && strtolower( (string) $parts['host'] ) === $production_host ) ++$leaks;
			}
			$font_total += $fonts;
			$total += $leaks;
			$files[] = array( 'file' => basename( $real ),
				'source_directory' => $entry['source_directory'], 'font_urls' => $fonts,
				'production_font_urls' => $leaks, 'css_sha256' => hash( 'sha256', $css ) );
		}
		return array(
			'contract' => 'mad4b.elementor-font-css-origin-audit.v1',
			'state' => ! $complete ? 'INCOMPLETE_SCAN' : ( $total ? 'PRODUCTION_FONT_ORIGIN_REFERENCES' : 'NO_PRODUCTION_FONT_ORIGINS_IN_SCANNED_CSS' ),
			'production_host' => $production_host,
			'staging_host' => $staging_host,
			'files_scanned' => count( $files ),
			'directories_scanned' => array_keys( $directories ),
			'font_references' => $font_total,
			'production_font_references' => $total,
			'files' => $files,
			'scan_complete' => $complete,
			'read_only' => true, 'mutation_performed' => false,
			'cache_invalidated' => false, 'fonts_network_verified' => false,
			'regeneration_authorized' => false,
		);
	}

	public function can_read_post( $input ) { $id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; return $id > 0 && current_user_can( 'read_post', $id ); }
	public function can_edit_post( $input ) { $id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; return $id > 0 && current_user_can( 'edit_post', $id ); }
	public function can_clone_subtree( $input ) {
		$source = is_array( $input ) && isset( $input['source_post_id'] ) ? absint( $input['source_post_id'] ) : 0;
		$target = is_array( $input ) && isset( $input['target_post_id'] ) ? absint( $input['target_post_id'] ) : 0;
		return $source > 0 && $target > 0 && current_user_can( 'read_post', $source ) && current_user_can( 'edit_post', $target );
	}
	public function can_set_dynamic_tag( $input ) { return $this->can_clone_subtree( $input ); }
	public function can_compare_documents( $input ) {
		$source = is_array( $input ) && isset( $input['source_post_id'] ) ? absint( $input['source_post_id'] ) : 0;
		$target = is_array( $input ) && isset( $input['target_post_id'] ) ? absint( $input['target_post_id'] ) : 0;
		return $source > 0 && $target > 0 && current_user_can( 'read_post', $source ) && current_user_can( 'read_post', $target );
	}

    public function can_reconciliation_snapshot($input) {
        $id=absint($input['post_id']??0);
        return $id>0 && current_user_can('manage_options') && current_user_can('read_post',$id);
    }

    public function inspect_page_layer_stack($input) {
        if(!$this->can_edit_post($input))return new WP_Error('elementor_layer_inspection_denied');
        return MAD4B_SCP_Presentation_Browser_Evidence_V1::find_page_layer_stack_baseline(
            absint($input['post_id']),(string)($input['page_url']??''),(string)($input['page_language']??''),
            (int)($input['viewport_width']??0),(int)($input['viewport_height']??0),null,
            isset($input['expected_scope_digest'])?(string)$input['expected_scope_digest']:null);
    }

	public function status() {
		$status = parent::status();
		$status['native_abilities'] = array(
			'manage_elements' => function_exists( 'wp_has_ability' ) && wp_has_ability( 'elementor/manage-elements' ),
			'get_page_structure' => function_exists( 'wp_has_ability' ) && wp_has_ability( 'elementor/get-page-structure' ),
			'list_widget_schemas' => function_exists( 'wp_has_ability' ) && wp_has_ability( 'elementor/list-widget-schemas' ),
		);
		$certified = isset( $status['provider_certification']['runtime_contract_ok'] ) && true === $status['provider_certification']['runtime_contract_ok'];
		$status['legacy_write_enabled'] = defined( 'MAD4B_MCP_ELEMENTOR_LEGACY_WRITE_ENABLED' ) && true === MAD4B_MCP_ELEMENTOR_LEGACY_WRITE_ENABLED;
		$status['mutation_mode'] = $certified ? 'certified_governed_bounded_fallback' : 'read_only_until_exact_provider_certified';
		$status['bounded_widget_settings_policy'] = array(
			'jet-smart-filters-sorting' => array( 'query_id' ),
			'jet-listing-grid' => array( 'custom_post_types', 'posts_query' ),
		);
		$status['bounded_structural_mutations'] = array( 'elementor/clone-subtree', 'elementor/move-element', 'elementor/delete-element', 'elementor/set-dynamic-tag', 'elementor/set-etg-dynamic-tag' );
		if ( ! MAD4B_SCP_Elementor_Bridge_Compatibility::available() ) $status['bounded_structural_mutations'] = array_values( array_diff( $status['bounded_structural_mutations'], array( 'elementor/set-etg-dynamic-tag' ) ) );
		$status['structural_root_parent'] = self::ROOT_PARENT;
		$status['structural_rollback_limit_bytes'] = self::MAX_STRUCTURAL_ROLLBACK_BYTES;
		$status['dynamic_tag_policy'] = array( 'source_copy_only' => true, 'registered_runtime_tag_required' => true, 'exact_source_binding_required' => true, 'site_policy_filter' => 'mad4b_scp_elementor_source_tag_allowed', 'optional_bridge_builder' => MAD4B_SCP_Elementor_Bridge_Compatibility::available() );
		$status['raw_elementor_meta_exposed'] = false;
		$status['legacy_generic_writer_used_by_governed_fallback'] = false;
		return $status;
	}

	public function get_document( $input ) {
		$document = $this->load_document( absint( $input['post_id'] ) ); if ( is_wp_error( $document ) ) return $document;
		return array( 'post_id' => absint( $input['post_id'] ), 'edit_mode' => get_post_meta( absint( $input['post_id'] ), '_elementor_edit_mode', true ), 'template_type' => get_post_meta( absint( $input['post_id'] ), '_elementor_template_type', true ), 'version' => get_post_meta( absint( $input['post_id'] ), '_elementor_version', true ), 'page_settings' => get_post_meta( absint( $input['post_id'] ), '_elementor_page_settings', true ), 'sha256' => $document['sha256'], 'elements' => $document['elements'] );
	}

    /**
     * Optional internal provider for derived-content preview. The caller owns
     * request setup, write authority and persistence. This is not browser evidence.
     */
    public static function native_plain_projection(int $id,string $expected_sha256,string $expected_language): array {
        $base=['contract'=>'mad4b.elementor.native-plain-projection.v1','post_id'=>$id,
            'mutation_performed'=>false,'authorizing'=>false,'browser_verified'=>false];
        $fail=static function($reason)use($base){return $base+['state'=>'unresolved','reason'=>$reason];};
        if($id<1||!preg_match('/^[a-f0-9]{64}$/D',$expected_sha256)||!class_exists('Elementor\\Plugin',false))
            return $fail('provider_unavailable_or_invalid_input');
        try {
            $post=get_post($id);$raw=get_post_meta($id,'_elementor_data',true);
            if(!$post||get_post_meta($id,'_elementor_edit_mode',true)!=='builder'||!is_string($raw)||
                !hash_equals($expected_sha256,hash('sha256',$raw))||!is_array(json_decode($raw,true)))
                return $fail('document_preimage_changed');
            $authority=MAD4B_SCP_Language_Authority::resolve_default_language();
            $language=MAD4B_SCP_Language_Authority::document_context($id,$authority);
            $key=MAD4B_SCP_Language_Authority::language_key($expected_language);
            if($key===null||($language['state']??'')!=='resolved'||
                MAD4B_SCP_Language_Authority::language_key($language['language'])!==$key)
                return $fail('document_language_unresolved');
            $active_language=static function()use($authority){
                return $authority['provider']==='wpml'?apply_filters('wpml_current_language',null):
                    ($authority['provider']==='polylang'&&function_exists('pll_current_language')?
                        pll_current_language('slug'):$authority['language']);
            };
            if(MAD4B_SCP_Language_Authority::language_key($active_language())!==$key)
                return $fail('active_language_mismatch');
            $plugin=\Elementor\Plugin::$instance;$db=$plugin->db??null;$tags=$plugin->dynamic_tags??null;
            if(!is_callable([$db,'get_plain_text'])||!is_callable([$tags,'get_parsing_mode'])||
                !is_callable([$tags,'set_parsing_mode'])||!defined('Elementor\\Core\\DynamicTags\\Manager::MODE_REMOVE'))
                return $fail('native_plain_renderer_unavailable');
            $content=(string)$post->post_content;$mode=$tags->get_parsing_mode();$level=ob_get_level();
            ob_start();
            try{
                $tags->set_parsing_mode(\Elementor\Core\DynamicTags\Manager::MODE_REMOVE);
                $html=$db->get_plain_text($id);
            }finally{
                try{$tags->set_parsing_mode($mode);}
                finally{while(ob_get_level()>$level)ob_end_clean();}
            }
            $after=get_post($id);
            if(!$after||(string)$after->post_content!==$content||get_post_meta($id,'_elementor_data',true)!==$raw||
                MAD4B_SCP_Language_Authority::resolve_default_language()!==$authority||
                MAD4B_SCP_Language_Authority::document_context($id,$authority)!==$language||
                MAD4B_SCP_Language_Authority::language_key($active_language())!==$key)
                return $fail('projection_preimage_changed');
            if(!is_string($html)||trim($html)==='')return $fail('empty_native_projection');
            $context=class_exists('MAD4B_SCP_Presentation_Runtime_Behavior',false)?
                MAD4B_SCP_Presentation_Runtime_Behavior::current_server_context($id):['complete'=>false,'reason'=>'runtime_context_unavailable'];
            return $base+['state'=>'preview','html'=>$html,'document_sha256'=>$expected_sha256,
                'projection_sha256'=>hash('sha256',$html),'language'=>$language,'render_context'=>$context,
                'certifies_document_coverage'=>false];
        }catch(Throwable $e){return $fail('native_projection_failed');}
    }

    /** Capture on the owning site. No remote URLs, enrollment or credentials are consumed. */
    public function reconciliation_snapshot($input) {
        if (!$this->can_reconciliation_snapshot($input)) return new WP_Error('mad4b_reconcile_snapshot_denied','Document read and native inventory permission required.');
        $id=absint($input['post_id']);
        $document=$this->load_document($id);
        if (is_wp_error($document)) return $document;
        $ids=array();$errors=array();
        $this->validate_elements($document['elements'],$ids,$errors,0);
        if ($errors) return new WP_Error('mad4b_reconcile_snapshot_invalid','Invalid document tree.');
        $authority=MAD4B_SCP_Language_Authority::resolve_default_language();
        $language=MAD4B_SCP_Language_Authority::document_context($id,$authority);
        $resources=MAD4B_SCP_Resource_Dependency_Identity::collect_native_projection();
        $inventory_error=is_wp_error($resources)?$resources->get_error_code():null;
        $resources=$inventory_error===null?$resources:array();
        try {
            $registry=MAD4B_SCP_Dynamic_Expression_Intelligence::registry();
            $policies=$this->snapshot_control_policies($document['elements'],$language,$registry);
        } catch (Throwable $e) {
            return new WP_Error('mad4b_reconcile_registry_unavailable','Native control registry capture failed.');
        }
        $resource_readback=MAD4B_SCP_Resource_Dependency_Identity::collect_native_projection();
        $readback_error=is_wp_error($resource_readback)?$resource_readback->get_error_code():null;
        if($inventory_error!==$readback_error||($inventory_error===null&&self::reconciliation_digest($resources)!==self::reconciliation_digest($resource_readback)))
            return new WP_Error('mad4b_reconcile_snapshot_stale','Native resource inventory changed during capture.');
        $observed=$this->load_document($id);
        if (is_wp_error($observed)||$observed['sha256']!==$document['sha256']
            || MAD4B_SCP_Language_Authority::resolve_default_language()!==$authority
            || MAD4B_SCP_Language_Authority::document_context($id,$authority)!==$language)
            return new WP_Error('mad4b_reconcile_snapshot_stale','Document or language changed during capture.');
        $payload=array('contract'=>'mad4b.elementor-reconciliation-snapshot.v1','origin'=>untrailingslashit((string)get_option('home')),
            'post_id'=>$id,'document_sha256'=>$document['sha256'],'elements'=>$document['elements'],
            'language_authority'=>$authority,'document_language'=>$language,'registry'=>$registry,'resources'=>$resources,
            'inventory_error'=>$inventory_error,'inventory_readback_verified'=>$inventory_error===null,'control_policies'=>$policies,'complete_dependency_coverage'=>false,'authorizing'=>false);
        $payload['snapshot_sha256']=self::reconciliation_digest($payload);
        return $payload;
    }

    private function snapshot_control_policies(array $elements,array $language,array $registry): array {
        $out=array();$cached=array();
        $manager=class_exists('\\Elementor\\Plugin',false)?(\Elementor\Plugin::$instance->dynamic_tags??null):null;
        $this->walk_elements($elements,function($e) use (&$out,&$cached,$language,$registry,$manager) {
            $widget=(string)($e['widgetType']??'');$type=(string)($e['elType']??'');
            $key=$type.':'.$widget;
            if(!array_key_exists($key,$cached)) $cached[$key]=$this->native_control_definitions($widget,$type);
            $settings=is_array($e['settings']??null)?$e['settings']:array();
            $controls=MAD4B_SCP_Elementor_Control_Discovery::with_observed_storage($cached[$key],array_keys($settings));
            foreach(array_keys($settings) as $name) {
                $meta=self::describe_native_control($name,$controls,$settings,array());
                $refs=self::describe_setting_references($name,$settings,array(),$registry,$manager);
                $out[$e['id']][$name]=self::classify_reconciliation_control($name,$controls,$meta,$refs,$language,$language,$widget?:$type);
                $out[$e['id']][$name]['reference_observation']=$refs['source'];
            }
        });
        return $out;
    }

    public function plan_cross_site_reconciliation($input) {
        if (!$this->can_reconciliation_snapshot($input)) return new WP_Error('mad4b_reconcile_snapshot_denied','Document read and native inventory permission required.');
        $target=$this->reconciliation_snapshot($input);
        if (is_wp_error($target)) return $target;
        if(!is_array($input['source_snapshot']??null)) return new WP_Error('mad4b_reconcile_snapshot_invalid','Source snapshot required.');
        try {
            $source=$input['source_snapshot'];
            $plan=self::plan_snapshot_pair($source,$target);
            if(is_wp_error($plan)) return $plan;
            $ids=array();$errors=array();
            $this->validate_elements($source['elements'],$ids,$errors,0);
            if($errors) return new WP_Error('mad4b_reconcile_snapshot_invalid','Invalid source document structure.');
            $plan['native_previews']=$this->preview_cross_site_candidates($plan,$source,$target);
            $plan['execution_handoff']=self::next_native_handoff($plan['native_previews'],$source,$target);
            $plan['native_execution_performed']=false;
            unset($plan['plan_sha256']);
            $plan['plan_sha256']=self::reconciliation_digest($plan);
            return $plan;
        } catch(Throwable $e) { return new WP_Error('mad4b_reconcile_snapshot_invalid','Invalid source snapshot evidence.'); }
    }

    /** Reuse the existing bounded native preview; never dispatch an imported write. */
    private function preview_cross_site_candidates(array $plan,array $source,array $target): array {
        $groups=array();$previews=array();
        foreach($plan['items'] as $item) {
            if(($item['action']??null)!=='update_candidate') continue;
            $source_widget=$this->widget_target($source['elements'],$item['source_element_id']);
            if(is_wp_error($source_widget)||!array_key_exists($item['setting'],$source_widget['settings'])) continue;
            $groups[$item['target_element_id']][$item['setting']]=$source_widget['settings'][$item['setting']];
        }
        foreach($groups as $widget_id=>$settings) {
            $input=array('post_id'=>$target['post_id'],'widget_id'=>(string)$widget_id,
                'expected_sha256'=>$target['document_sha256'],'settings'=>$settings);
            $native=$this->plan_widget_settings($input);
            if(is_wp_error($native)) {
                $previews[]=array('widget_id'=>$widget_id,'state'=>'review','reason'=>$native->get_error_code(),'write_qualified'=>false);
            } else {
                $previews[]=array('widget_id'=>$widget_id,
                    'state'=>!empty($native['bounded_policy_allows'])?'native_preview_available':'review',
                    'native_plan'=>$native,'native_input'=>$input,'write_qualified'=>false);
            }
        }
        return $previews;
    }

    /**
     * Return at most one original Ability candidate for the observed revision.
     * The caller must use its original execution lane, then re-capture both
     * sites. A digest is an integrity key, not an approval or execution permit.
     */
    private static function next_native_handoff(array $previews,array $source,array $target): array {
        $out=array('contract'=>'mad4b.elementor-reconciliation-handoff.v1',
            'state'=>'no_qualified_candidate','next'=>null,'remaining_previews'=>count($previews),
            'authorizing'=>false,'mutation_performed'=>false,'requires_fresh_source_and_target'=>true,
            'browser_verification_required'=>true);
        if(($source['inventory_readback_verified']??false)!==true||($target['inventory_readback_verified']??false)!==true){
            $out['state']='inventory_unverified';return $out;
        }
        foreach($previews as $preview){
            $native=$preview['native_plan']??null;$input=$preview['native_input']??null;
            if(!is_array($native)||!is_array($input)||($preview['state']??null)!=='native_preview_available'
                ||($native['bounded_policy_allows']??false)!==true||($native['provider_certified']??false)!==true
                ||($native['changed']??false)!==true||($native['definition_sha256']??null)!==$target['document_sha256']
                ||($input['expected_sha256']??null)!==$target['document_sha256'])continue;
            $ability='elementor/update-widget-settings';
            $step=array('ability_name'=>$ability,'input'=>$input,
                'source_origin'=>$source['origin'],'source_post_id'=>$source['post_id'],
                'source_snapshot_sha256'=>$source['snapshot_sha256'],'source_document_sha256'=>$source['document_sha256'],
                'target_origin'=>$target['origin'],'target_post_id'=>$target['post_id'],
                'target_snapshot_sha256'=>$target['snapshot_sha256'],'target_document_sha256'=>$target['document_sha256'],
                'native_plan_sha256'=>$native['plan_sha256'],
                'expected_candidate_sha256'=>$native['candidate_sha256'],
                'execution_authority'=>'original_registered_ability',
                'write_qualified'=>false,'authorizing'=>false);
            $step['step_sha256']=self::reconciliation_digest($step);
            $out['state']='candidate_requires_original_execution_authority';
            $out['next']=$step;
            break;
        }
        return $out;
    }

    private static function reconciliation_digest(array $payload) {
        $encoded=json_encode(self::canonical_setting($payload),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        return is_string($encoded)?hash('sha256',$encoded):'';
    }

    /** Supplied snapshots are evidence only, never trusted authorization or a write payload. */
    public static function plan_snapshot_pair(array $source,array $target) {
        foreach (array($source,$target) as $snapshot) {
            $digest=$snapshot['snapshot_sha256']??null;
            unset($snapshot['snapshot_sha256']);
            if (($snapshot['contract']??null)!=='mad4b.elementor-reconciliation-snapshot.v1'
                || !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest)
                || !hash_equals($digest,self::reconciliation_digest($snapshot))
                || !is_array($snapshot['elements']??null)||!is_array($snapshot['resources']??null)||!is_array($snapshot['registry']??null)
                || !is_array($snapshot['document_language']??null)||!is_array($snapshot['language_authority']??null)
                || !is_string($snapshot['document_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$snapshot['document_sha256'])
                || !is_string($snapshot['origin']??null)||$snapshot['origin']===''
                || ($snapshot['authorizing']??null)!==false)
                return new WP_Error('mad4b_reconcile_snapshot_invalid','Snapshot integrity or shape invalid.');
            foreach ($snapshot['resources'] as $key=>$resource) {
                if (!is_array($resource)||!is_string($resource['family']??null)||!is_string($resource['local_id']??null)
                    || $key!==$resource['family'].':'.$resource['local_id']
                    || (!empty($resource['candidate_key'])&&!is_string($resource['candidate_key'])))
                    return new WP_Error('mad4b_reconcile_snapshot_invalid','Resource projection shape invalid.');
            }
        }
        $items=array();$matched=0;$review=0;
        $matches=MAD4B_SCP_Resource_Dependency_Identity::match_candidates($source['resources'],$target['resources']);
        $walk=static function(array $left,array $right,array $path,$depth=0) use (&$walk,&$items,&$matched,&$review,$source,$target,$matches) {
            if ($depth>50) { $items[]=array('action'=>'review','reason'=>'depth_unresolved','path'=>$path);++$review;return; }
            $groups=static function(array $elements) {
                $out=array();
                foreach ($elements as $element) {
                    if (!is_array($element)||!is_string($element['id']??null)||!is_string($element['elType']??null)) {
                        $out['__invalid__'][]=array();continue;
                    }
                    $type=$element['elType'].':'.(is_string($element['widgetType']??null)?$element['widgetType']:'');
                    $out[$type][]=$element;
                }
                return $out;
            };
            $l=$groups($left);$r=$groups($right);
            $types=array_unique(array_merge(array_keys($l),array_keys($r)));sort($types,SORT_STRING);
            foreach ($types as $type) {
                $a=$l[$type]??array();$b=$r[$type]??array();$branch=array_merge($path,array($type));
                if ($type==='__invalid__'||count($a)!==1||count($b)!==1) {
                    $items[]=array('action'=>'review','reason'=>!$a?'target_only':(!$b?'source_only':'ambiguous_structure'),
                        'path'=>$branch,'source_count'=>count($a),'target_count'=>count($b));++$review;continue;
                }
                $s=$a[0];$t=$b[0];++$matched;
                $ss=is_array($s['settings']??null)?$s['settings']:array();
                $ts=is_array($t['settings']??null)?$t['settings']:array();
                $comparison=self::compare_cross_site_settings($ss,$ts,$source['resources'],$target['resources'],$source['registry'],null,$target['registry'],null,$matches);
                // Preserve structural ordering as an independent review signal.
                if (array_search($s,$left,true)!==array_search($t,$right,true)) {
                    $items[]=array('path'=>$branch,'action'=>'review','reason'=>'sibling_order_drift','write_qualified'=>false);
                    ++$review;
                }
                foreach ($comparison['items'] as $row) {
                    $action='review';
                    $reason='native_control_policy_required';
                    $key=$row['setting'];
                    $sp=$source['control_policies'][$s['id']][$key]??array();
                    $tp=$target['control_policies'][$t['id']][$key]??array();
                    // Prefer the provider's own reference parsing captured at each origin.
                    // Imported evidence remains advisory even when its digest matches.
                    foreach(array('source'=>$sp,'target'=>$tp) as $side=>$policy) {
                        $obs=$policy['reference_observation']??null;
                        if(is_array($obs)&&is_array($obs['references']??null)) {
                            // Only replace evidence produced by the same registered contract.
                            $valid=true;
                            foreach($obs['references'] as $ref) {
                                if(!is_array($ref)||!is_string($ref['family']??null)||!is_string($ref['local_id']??null)||!is_array($ref['path']??null)) {$valid=false;break;}
                            }
                            if($valid) $row['reference_evidence'][$side]=$obs;
                        }
                    }
                    $row['reference_correlation']=self::correlate_reference_candidates($row['reference_evidence'],$matches);
                    $correlations=$row['reference_correlation']['items']??array();
                    $unsafe=false;
                    if(!empty($ss['__dynamic__'][$key])||!empty($ts['__dynamic__'][$key])||$key==='__dynamic__') $unsafe=true;
                    foreach(array('source','target') as $side) {
                        $e=$row['reference_evidence'][$side];
                        if(($e['opaque_count']??0)>0||($e['unresolved_reference_count']??0)>0||($e['reference_count']??0)>0) $unsafe=true;
                    }
                    if ($correlations||$unsafe) $reason='semantic_mapping_review';
                    if (in_array($tp['classification']??null,array('translatable_content','site_specific_configuration','brand_specific_configuration'),true)
                        || in_array($sp['classification']??null,array('translatable_content','site_specific_configuration','brand_specific_configuration'),true)) {
                        $action='preserve';$reason='provider_content_or_local_configuration';
                    } elseif (!$unsafe && ($sp['recommended_action']??null)==='compare_presentation'
                        && ($tp['classification']??null)==='shared_presentation'
                        && ($source['document_language']['is_default_language']??null)===true
                        && ($target['document_language']['state']??null)==='resolved'
                        && $row['kind']!=='target_only') {
                        $action='update_candidate';$reason='shared_presentation_requires_native_plan';
                    }
                    if ($key==='__globals__'||isset($ts['__globals__'][$key])) {$action='preserve';$reason='target_global_binding';}
                    $items[]=array('path'=>$branch,'source_element_id'=>$s['id'],'target_element_id'=>$t['id'],
                        'setting'=>$row['setting'],'action'=>$action,'reason'=>$reason,'comparison'=>$row,'write_qualified'=>false);
                    if($action!=='preserve')++$review;
                }
                $walk(is_array($s['elements']??null)?$s['elements']:array(),is_array($t['elements']??null)?$t['elements']:array(),$branch,$depth+1);
            }
        };
        $walk($source['elements'],$target['elements'],array());
        $plan=array('contract'=>'mad4b.elementor-cross-site-reconciliation-plan.v1',
            'source_snapshot_sha256'=>$source['snapshot_sha256'],'target_snapshot_sha256'=>$target['snapshot_sha256'],
            'source_document_sha256'=>$source['document_sha256'],'target_document_sha256'=>$target['document_sha256'],
            'source_language_authority'=>$source['language_authority'],'source_document_language'=>$source['document_language'],
            'target_document_language'=>$target['document_language'],'matched_structure_candidates'=>$matched,'review_count'=>$review,
            'inventory_errors'=>array('source'=>$source['inventory_error']??null,'target'=>$target['inventory_error']??null),
            'items'=>$items,'complete_coverage'=>false,'write_qualified'=>false,'authorizing'=>false,
            'next_action'=>'resolve_provider_policy_and_verify_dependencies_before_native_plan');
        $plan['plan_sha256']=self::reconciliation_digest($plan);
        return $plan;
    }

	public function list_widgets( $input ) {
		$document = $this->load_document( absint( $input['post_id'] ) ); if ( is_wp_error( $document ) ) return $document; $widgets = array();
		$this->walk_elements( $document['elements'], function ( $element ) use ( &$widgets ) { if ( count( $widgets ) >= 500 ) return; if ( isset( $element['widgetType'] ) && '' !== (string) $element['widgetType'] ) $widgets[] = array( 'id' => isset( $element['id'] ) ? $element['id'] : '', 'widget_type' => $element['widgetType'], 'el_type' => isset( $element['elType'] ) ? $element['elType'] : '', 'settings_keys' => isset( $element['settings'] ) && is_array( $element['settings'] ) ? array_keys( $element['settings'] ) : array() ); } );
		return array( 'post_id' => absint( $input['post_id'] ), 'sha256' => $document['sha256'], 'widgets' => $widgets, 'count' => count( $widgets ) );
	}

	public function get_dynamic_tags( $input ) {
		$document = $this->load_document( absint( $input['post_id'] ) ); if ( is_wp_error( $document ) ) return $document; $tags = array();
		$this->walk_elements( $document['elements'], function ( $element ) use ( &$tags ) { if ( count( $tags ) >= 1000 || empty( $element['settings'] ) || ! is_array( $element['settings'] ) ) return; foreach ( $element['settings'] as $key => $value ) if ( '__dynamic__' === $key && is_array( $value ) ) foreach ( $value as $setting => $tag ) { if ( count( $tags ) >= 1000 ) break; $tags[] = array( 'element_id' => isset( $element['id'] ) ? $element['id'] : '', 'setting' => $setting, 'tag' => $tag ); } } );
		return array( 'post_id' => absint( $input['post_id'] ), 'sha256' => $document['sha256'], 'dynamic_tags' => $tags, 'count' => count( $tags ) );
	}

	public function validate_document( $input ) {
		$document = $this->load_document( absint( $input['post_id'] ) ); if ( is_wp_error( $document ) ) return $document;
		$ids = array(); $errors = array(); $this->validate_elements( $document['elements'], $ids, $errors, 0 );
		return array( 'post_id' => absint( $input['post_id'] ), 'valid' => empty( $errors ), 'sha256' => $document['sha256'], 'element_count' => count( $ids ), 'errors' => array_slice( $errors, 0, 100 ) );
	}

	public function compare_documents( $input ) {
		$source_id = absint( $input['source_post_id'] );
		$target_id = absint( $input['target_post_id'] );
		$source = $this->load_document( $source_id ); if ( is_wp_error( $source ) ) return $source;
		$target = $this->load_document( $target_id ); if ( is_wp_error( $target ) ) return $target;
		foreach ( array( $source, $target ) as $document ) {
			$ids = array(); $errors = array();
			$this->validate_elements( $document['elements'], $ids, $errors, 0 );
			if ( $errors ) return new WP_Error( 'mad4b_elementor_compare_invalid_document', 'Cannot compare an invalid element tree.' );
		}
		$authority = MAD4B_SCP_Language_Authority::resolve_default_language();
		$source_language = MAD4B_SCP_Language_Authority::document_context( $source_id, $authority );
		$target_language = MAD4B_SCP_Language_Authority::document_context( $target_id, $authority );
		$source_index = array(); $target_index = array();
		$this->index_document_elements( $source['elements'], self::ROOT_PARENT, 0, $source_index );
		$this->index_document_elements( $target['elements'], self::ROOT_PARENT, 0, $target_index );
		if ( count( $source_index ) > 1000 || count( $target_index ) > 1000 ) return new WP_Error( 'mad4b_elementor_compare_element_limit', 'Elementor document comparison exceeds the bounded 1000-element limit.' );
		$source_ids = array_keys( $source_index ); $target_ids = array_keys( $target_index );
		$missing = array_values( array_diff( $source_ids, $target_ids ) );
		$extra = array_values( array_diff( $target_ids, $source_ids ) );
		sort( $missing, SORT_STRING ); sort( $extra, SORT_STRING );
		$shared = array_values( array_intersect( $source_ids, $target_ids ) );
		$location_drift = array(); $dynamic_drift = array(); $type_drift = array(); $settings_drift = array();
		foreach ( $shared as $element_id ) {
			$s = $source_index[ $element_id ]; $t = $target_index[ $element_id ];
			if ( (string) $s['parent_id'] !== (string) $t['parent_id'] || (int) $s['index'] !== (int) $t['index'] ) {
				$location_drift[] = array( 'element_id' => $element_id, 'source_parent_id' => $s['parent_id'], 'source_index' => $s['index'], 'target_parent_id' => $t['parent_id'], 'target_index' => $t['index'] );
			}
			if ( (string) $s['el_type'] !== (string) $t['el_type'] || (string) $s['widget_type'] !== (string) $t['widget_type'] ) {
				$type_drift[] = array( 'element_id' => $element_id, 'source_el_type' => $s['el_type'], 'source_widget_type' => $s['widget_type'], 'target_el_type' => $t['el_type'], 'target_widget_type' => $t['widget_type'] );
			}
			$changes = self::compare_native_settings( $s['settings'], $t['settings'] );
			if ( $changes ) $changes = $this->describe_native_changes( $changes, $s, $t, $source_language, $target_language );
			if ( $changes ) $settings_drift[] = array( 'element_id' => $element_id, 'widget_type' => $s['widget_type'], 'changes' => array_slice( $changes, 0, 100 ), 'change_count' => count( $changes ) );
			if ( ! hash_equals( (string) $s['dynamic_tag_sha256'], (string) $t['dynamic_tag_sha256'] ) ) {
				$dynamic_drift[] = array( 'element_id' => $element_id, 'source_settings' => $s['dynamic_settings'], 'target_settings' => $t['dynamic_settings'], 'source_dynamic_tag_sha256' => $s['dynamic_tag_sha256'], 'target_dynamic_tag_sha256' => $t['dynamic_tag_sha256'] );
			}
		}
		return array(
			'contract' => 'mad4b.elementor-document-comparison.v1',
			'source_post_id' => $source_id,
			'target_post_id' => $target_id,
			'source_sha256' => $source['sha256'],
			'target_sha256' => $target['sha256'],
			'language_authority' => $authority,
			'source_document_language' => $source_language,
			'target_document_language' => $target_language,
			'source_element_count' => count( $source_index ),
			'target_element_count' => count( $target_index ),
			'shared_element_count' => count( $shared ),
			'missing_in_target' => array_slice( $missing, 0, 500 ),
			'extra_in_target' => array_slice( $extra, 0, 500 ),
			'location_drift' => array_slice( $location_drift, 0, 500 ),
			'type_drift' => array_slice( $type_drift, 0, 500 ),
			'dynamic_tag_drift' => array_slice( $dynamic_drift, 0, 500 ),
			'settings_drift' => array_slice( $settings_drift, 0, 500 ),
			'settings_drift_element_count' => count( $settings_drift ),
			'parity' => empty( $missing ) && empty( $extra ) && empty( $location_drift ) && empty( $type_drift ) && empty( $dynamic_drift ) && empty( $settings_drift ),
			'read_only' => true,
		);
	}

	/** Read-only plan: native control discovery is evidence, never write authorization. */
    private function layer_sensitive_changes($before,$after):array {
        $collect=function($node,array $ancestry,array $path,array &$out)use(&$collect){
            if(!is_array($node))return;
            $id=is_string($node['id']??null)?$node['id']:'';
            $scope=$id!==''?array_merge($ancestry,[$id]):$ancestry;
            foreach($node as $key=>$value){
                if(!is_string($key)&&!is_int($key))continue;
                $name=(string)$key;
                if(is_string($key)&&preg_match('/(?:^|[_-])(?:z[_-]?index|_?position|sticky|motion[_-]?fx|transform|opacity|blend[_-]?mode|isolation|contain|will[_-]?change|css[_-]?filters|custom[_-]?css|css[_-]?classes|css[_-]?id|overflow)(?:[_-]|$)/i',$name))
                    $out[implode('>',array_merge($scope,$path,[$name]))]=$this->hash_value($value);
                if(is_array($value))$collect($value,$scope,array_merge($path,[$name]),$out);
            }
        };
        $left=[];$right=[];$collect($before,[],[],$left);$collect($after,[],[],$right);$changes=[];
        foreach(array_unique(array_merge(array_keys($left),array_keys($right))) as $key)
            if(($left[$key]??null)!==($right[$key]??null)){$changes[]=$key;if(count($changes)>=40)break;}
        sort($changes,SORT_STRING);return $changes;
    }

    private function layer_stack_write_preflight(int $document_id,array $input,array $before,array $after,bool $force=false) {
        $changes=$this->layer_sensitive_changes($before,$after);
        if(!$changes&&!$force)return ['required'=>false,'state'=>'not_layer_sensitive','changed_controls'=>[],'authorizing'=>false];
        foreach(['page_url','page_language','viewport_width','viewport_height','expected_layer_stack_sha256','expected_scope_digest'] as $key)
            if(!array_key_exists($key,$input))return new WP_Error('mad4b_elementor_layer_context_required','A full-page route, language, viewport and exact baseline SHA-256 are required for this layer-sensitive change.',array('changed_controls'=>$changes,'required_fields'=>['page_url','page_language','viewport_width','viewport_height','expected_layer_stack_sha256','expected_scope_digest']));
        $baseline=MAD4B_SCP_Presentation_Browser_Evidence_V1::find_page_layer_stack_baseline(
            $document_id,(string)$input['page_url'],(string)$input['page_language'],
            (int)$input['viewport_width'],(int)$input['viewport_height'],(string)$input['expected_layer_stack_sha256'],(string)$input['expected_scope_digest']);
        if(is_wp_error($baseline))return new WP_Error('mad4b_elementor_layer_stack_hold',$baseline->get_error_message(),array('cause'=>$baseline->get_error_code(),'changed_controls'=>$changes));
        return ['required'=>true,'state'=>'fresh_exact_full_page_baseline_matched','changed_controls'=>$changes,
            'baseline'=>$baseline,'authorizing'=>false,'requires_post_write_browser_recheck'=>true];
    }

	public function plan_widget_settings( $input ) {
		if ( ! $this->can_edit_post( $input ) ) return new WP_Error( 'mad4b_elementor_plan_denied', 'Editable document required.' );
		if ( ! is_string( $input['widget_id'] ?? null ) || ! is_string( $input['expected_sha256'] ?? null ) || ! is_array( $input['settings'] ?? null ) ) return new WP_Error( 'mad4b_elementor_plan_invalid', 'Exact widget and settings required.' );
		$id = absint( $input['post_id'] );
		$document = $this->document_with_expected_sha( $id, $input['expected_sha256'] ); if ( is_wp_error( $document ) ) return $document;
		$target = $this->widget_target( $document['elements'], $input['widget_id'], true ); if ( is_wp_error( $target ) ) return $target;
		$settings = $input['settings'];
		if ( ! class_exists( '\\Elementor\\Plugin', false ) ) return new WP_Error( 'mad4b_elementor_plan_widget_unregistered', 'Native registry unavailable.' );
		$remove = $input['remove_settings'] ?? array();
		if ( ! is_array( $remove ) || array_values( $remove ) !== $remove || count( $remove ) > 20 ) return new WP_Error( 'mad4b_elementor_plan_invalid', 'Removal list required.' );
		// The read planner uses the same complete native registry as reconciliation.
		// Structural controls and responsive storage evidence do not open a write lane.
		$definitions = $this->native_control_definitions( $target['widget_type'], $target['el_type'] );
		if ( ! $definitions ) return new WP_Error( 'mad4b_elementor_plan_widget_unregistered', 'Registered native element controls required.' );
		$definitions = MAD4B_SCP_Elementor_Control_Discovery::with_observed_storage( $definitions, array_merge( array_keys( $settings ), $remove ) );
		$observations = array();
		foreach ( array_merge( array_keys( $settings ), $remove ) as $key ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $key ) || in_array( $key, array( '__dynamic__', '__globals__' ), true ) || preg_match( '/password|secret|token|credential|api.key|private.key|nonce|authorization/i', $key ) ) return new WP_Error( 'mad4b_elementor_plan_control_invalid', 'Exact non-sensitive control required.' );
			$control = $definitions[$key] ?? null;
			if ( ! is_array( $control ) ) return new WP_Error( 'mad4b_elementor_plan_control_unregistered', 'Control not registered by native element.' );
			if ( array_key_exists( $key, $settings ) && ( in_array( $key, $remove, true ) || ! $this->safe_setting_value( $settings[$key] ) ) ) return new WP_Error( 'mad4b_elementor_plan_value_invalid', 'Conflicting or unsupported control value.' );
			$observations[$key] = array( 'type' => $control['type'] ?? '', 'observed_responsive_storage' => isset( $control['mad4b_observed_storage_base'] ), 'conditional' => isset( $control['condition'] ) || isset( $control['conditions'] ), 'responsive' => MAD4B_SCP_Elementor_Control_Discovery::responsive($control), 'dynamic_bound' => isset( $target['settings']['__dynamic__'][$key] ), 'global_bound' => isset( $target['settings']['__globals__'][$key] ) );
		}
		$payload = wp_json_encode( array( 'settings' => $settings, 'remove_settings' => $remove ) );
		if ( false === $payload || strlen( $payload ) > 65536 ) return new WP_Error( 'mad4b_elementor_plan_payload', 'Patch exceeds bounded settings contract.' );
		ksort( $observations, SORT_STRING );
		$elements = $document['elements'];
		if ( 1 !== $this->apply_widget_settings( $elements, $input['widget_id'], $settings, $remove, 0 ) ) return new WP_Error( 'mad4b_elementor_plan_cardinality', 'Target must exist exactly once.' );
		$guard = MAD4B_SCP_Elementor_Native_Template_Parity::verify( $document['elements'], $elements ); if ( is_wp_error( $guard ) ) return $guard;
        $layer_preflight=$this->layer_stack_write_preflight($id,$input,$document['elements'],$elements);
        if(is_wp_error($layer_preflight))return $layer_preflight;
		$encoded = wp_json_encode( $elements ); if ( false === $encoded || strlen( $encoded ) > 4194304 ) return new WP_Error( 'mad4b_elementor_plan_encode', 'Candidate exceeds document contract.' );
		$policy = $target['widget_type'] === '' ? new WP_Error( 'mad4b_elementor_structural_plan_read_only', 'Container and structural element plans require native editor-owned persistence.' ) : $this->validate_settings_policy( $target['widget_type'], $settings, $remove );
		$plan = array( 'post_id' => $id, 'widget_id' => $input['widget_id'], 'widget_type' => $target['widget_type'], 'el_type' => $target['el_type'], 'definition_sha256' => $document['sha256'], 'candidate_sha256' => hash( 'sha256', $encoded ), 'changed' => $elements !== $document['elements'], 'controls' => $observations, 'bounded_policy_allows' => true === $policy, 'policy_blocker' => is_wp_error( $policy ) ? $policy->get_error_code() : null, 'provider_certified' => $this->exact_provider_certified(), 'layer_stack_preflight'=>$layer_preflight, 'write_qualified' => false, 'native_execution_performed' => false );
		$plan['plan_sha256'] = hash( 'sha256', wp_json_encode( $plan ) );
		return $plan;
	}

	public function update_widget_settings( $input ) {
		if ( ! $this->exact_provider_certified( 'elementor/update-widget-settings', $input ) ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for governed document mutation.' );
		$id = absint( $input['post_id'] );
		$document = $this->load_document( $id ); if ( is_wp_error( $document ) ) return $document;
		$expected = strtolower( trim( (string) $input['expected_sha256'] ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $document['sha256'], $expected ) ) return new WP_Error( 'mad4b_elementor_stale_document', 'Elementor document SHA-256 no longer matches.', array( 'current_sha256' => $document['sha256'] ) );

		$settings = isset( $input['settings'] ) && is_array( $input['settings'] ) ? $input['settings'] : array();
		$remove = isset( $input['remove_settings'] ) && is_array( $input['remove_settings'] ) ? array_values( array_unique( array_map( 'strval', $input['remove_settings'] ) ) ) : array();
		$target = $this->widget_target( $document['elements'], (string) $input['widget_id'] );
		if ( is_wp_error( $target ) ) return $target;
		$policy = $this->validate_settings_policy( $target['widget_type'], $settings, $remove, $input );
		if ( is_wp_error( $policy ) ) return $policy;

		$ids = array(); $errors = array(); $this->validate_elements( $document['elements'], $ids, $errors, 0 );
		if ( ! empty( $errors ) ) return new WP_Error( 'mad4b_elementor_document_invalid_before_write', 'Elementor document is structurally invalid before mutation.', array( 'errors' => array_slice( $errors, 0, 20 ) ) );

		$elements = $document['elements'];
		$mutated = $this->apply_widget_settings( $elements, (string) $input['widget_id'], $settings, $remove, 0 );
		if ( 1 !== $mutated ) return new WP_Error( 'mad4b_elementor_widget_cardinality_changed', 'Target widget must exist exactly once.' );
        $layer_preflight=$this->layer_stack_write_preflight($id,$input,$document['elements'],$elements);
        if(is_wp_error($layer_preflight))return $layer_preflight;
		$after = $this->persist_elements( $id, $elements, $document['sha256'] );
		if ( is_wp_error( $after ) ) return $after;
		$read_target = $this->widget_target( $after['elements'], (string) $input['widget_id'] );
		if ( is_wp_error( $read_target ) ) return $read_target;
		foreach ( $settings as $key => $value ) {
			if ( ! array_key_exists( $key, $read_target['settings'] ) || $this->hash_value( $read_target['settings'][ $key ] ) !== $this->hash_value( $value ) ) return new WP_Error( 'mad4b_elementor_readback_mismatch', 'Elementor setting readback does not match requested state.' );
		}
		foreach ( $remove as $key ) if ( array_key_exists( $key, $read_target['settings'] ) ) return new WP_Error( 'mad4b_elementor_delete_readback_mismatch', 'Elementor setting removal did not persist.' );
		MAD4B_SCP_Audit::record( 'elementor/update-widget-settings', array( 'post_id' => $id, 'widget_id' => (string) $input['widget_id'], 'before_sha256' => $document['sha256'], 'after_sha256' => $after['sha256'], 'set_keys' => array_keys( $settings ), 'removed_keys' => $remove, 'layer_stack_preflight'=>$layer_preflight, 'mode' => 'certified_governed_bounded_fallback' ) );
		return array( 'post_id' => $id, 'widget_id' => (string) $input['widget_id'], 'updated' => true, 'sha256' => $after['sha256'], 'cache_invalidation' => $after['cache_invalidation'], 'mode' => 'certified_governed_bounded_fallback', 'removed_settings' => $remove, 'layer_stack_preflight'=>$layer_preflight );
	}


	public function clone_subtree( $input ) {
		if ( ! $this->exact_provider_certified() ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for governed structural mutation.' );
		$source_id = absint( $input['source_post_id'] );
		$target_id = absint( $input['target_post_id'] );
		$source = $this->document_with_expected_sha( $source_id, $input['expected_source_sha256'] ); if ( is_wp_error( $source ) ) return $source;
		$target = $this->document_with_expected_sha( $target_id, $input['expected_target_sha256'] ); if ( is_wp_error( $target ) ) return $target;
		$source_element = $this->element_target( $source['elements'], (string) $input['source_element_id'] ); if ( is_wp_error( $source_element ) ) return $source_element;
		$bounded = $this->bounded_element_snapshot( $source_element['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
		$source_ids = $this->subtree_ids( $source_element['element'] );
		$target_ids = $this->document_ids( $target['elements'] );
		$collisions = array_values( array_intersect( $source_ids, $target_ids ) );
		if ( ! empty( $collisions ) ) return new WP_Error( 'mad4b_elementor_clone_id_collision', 'Source subtree element IDs already exist in the target document.', array( 'collision_ids' => array_slice( $collisions, 0, 20 ) ) );
		$parent_id = (string) $input['target_parent_id'];
		$index = (int) $input['target_index'];
		$insert_guard = $this->validate_insert_target( $target['elements'], $parent_id, $index ); if ( is_wp_error( $insert_guard ) ) return $insert_guard;
		$elements = $target['elements'];
		$inserted = $this->insert_element( $elements, $parent_id, $index, $source_element['element'] );
		if ( 1 !== $inserted ) return new WP_Error( 'mad4b_elementor_clone_parent_cardinality', 'Target parent must exist exactly once.' );
        $layer_preflight=$this->layer_stack_write_preflight($target_id,$input,$target['elements'],$elements,true);
        if(is_wp_error($layer_preflight))return $layer_preflight;
		$after = $this->persist_elements( $target_id, $elements, $target['sha256'] ); if ( is_wp_error( $after ) ) return $after;
		$read = $this->element_target( $after['elements'], (string) $input['source_element_id'] ); if ( is_wp_error( $read ) ) return $read;
		if ( $parent_id !== $read['parent_id'] || $index !== (int) $read['index'] || $this->hash_value( $source_element['element'] ) !== $this->hash_value( $read['element'] ) ) return new WP_Error( 'mad4b_elementor_clone_readback_mismatch', 'Cloned subtree readback does not match the exact source and requested location.' );
		MAD4B_SCP_Audit::record( 'elementor/clone-subtree', array( 'source_post_id' => $source_id, 'target_post_id' => $target_id, 'source_element_id' => (string) $input['source_element_id'], 'target_parent_id' => $parent_id, 'target_index' => $index, 'before_sha256' => $target['sha256'], 'after_sha256' => $after['sha256'], 'subtree_sha256' => $this->hash_value( $source_element['element'] ), 'layer_stack_preflight'=>$layer_preflight, 'mode' => 'certified_governed_structural_fallback' ) );
		return array( 'source_post_id' => $source_id, 'target_post_id' => $target_id, 'element_id' => (string) $input['source_element_id'], 'target_parent_id' => $parent_id, 'target_index' => $index, 'updated' => true, 'sha256' => $after['sha256'], 'cache_invalidation' => $after['cache_invalidation'], 'mode' => 'certified_governed_structural_fallback', 'layer_stack_preflight'=>$layer_preflight );
	}

	public function move_element( $input ) {
		if ( ! $this->exact_provider_certified() ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for governed structural mutation.' );
		$id = absint( $input['post_id'] );
		$document = $this->document_with_expected_sha( $id, $input['expected_sha256'] ); if ( is_wp_error( $document ) ) return $document;
		$target = $this->element_target( $document['elements'], (string) $input['element_id'] ); if ( is_wp_error( $target ) ) return $target;
		$bounded = $this->bounded_element_snapshot( $target['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
		$parent_id = (string) $input['target_parent_id'];
		$index = (int) $input['target_index'];
		if ( in_array( $parent_id, $this->subtree_ids( $target['element'] ), true ) ) return new WP_Error( 'mad4b_elementor_move_cycle_denied', 'An element cannot be moved into itself or one of its descendants.' );
		$elements = $document['elements']; $removed = null; $old = array();
		$count = $this->remove_element( $elements, (string) $input['element_id'], self::ROOT_PARENT, 0, $removed, $old );
		if ( 1 !== $count || ! is_array( $removed ) ) return new WP_Error( 'mad4b_elementor_move_cardinality', 'Element to move must exist exactly once.' );
		$insert_guard = $this->validate_insert_target( $elements, $parent_id, $index ); if ( is_wp_error( $insert_guard ) ) return $insert_guard;
		if ( 1 !== $this->insert_element( $elements, $parent_id, $index, $removed ) ) return new WP_Error( 'mad4b_elementor_move_parent_cardinality', 'Target parent must exist exactly once after removal.' );
        $layer_preflight=$this->layer_stack_write_preflight($id,$input,$document['elements'],$elements,true);
        if(is_wp_error($layer_preflight))return $layer_preflight;
		$after = $this->persist_elements( $id, $elements, $document['sha256'] ); if ( is_wp_error( $after ) ) return $after;
		$read = $this->element_target( $after['elements'], (string) $input['element_id'] ); if ( is_wp_error( $read ) ) return $read;
		if ( $parent_id !== $read['parent_id'] || $index !== (int) $read['index'] || $this->hash_value( $removed ) !== $this->hash_value( $read['element'] ) ) return new WP_Error( 'mad4b_elementor_move_readback_mismatch', 'Moved element readback does not match the requested final location.' );
		MAD4B_SCP_Audit::record( 'elementor/move-element', array( 'post_id' => $id, 'element_id' => (string) $input['element_id'], 'from_parent_id' => $old['parent_id'], 'from_index' => $old['index'], 'target_parent_id' => $parent_id, 'target_index' => $index, 'before_sha256' => $document['sha256'], 'after_sha256' => $after['sha256'], 'layer_stack_preflight'=>$layer_preflight, 'mode' => 'certified_governed_structural_fallback' ) );
		return array( 'post_id' => $id, 'element_id' => (string) $input['element_id'], 'from_parent_id' => $old['parent_id'], 'from_index' => $old['index'], 'target_parent_id' => $parent_id, 'target_index' => $index, 'updated' => true, 'sha256' => $after['sha256'], 'cache_invalidation' => $after['cache_invalidation'], 'mode' => 'certified_governed_structural_fallback', 'layer_stack_preflight'=>$layer_preflight );
	}

	public function delete_element( $input ) {
		if ( ! $this->exact_provider_certified() ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for governed structural mutation.' );
		$id = absint( $input['post_id'] );
		$document = $this->document_with_expected_sha( $id, $input['expected_sha256'] ); if ( is_wp_error( $document ) ) return $document;
		$target = $this->element_target( $document['elements'], (string) $input['element_id'] ); if ( is_wp_error( $target ) ) return $target;
		$bounded = $this->bounded_element_snapshot( $target['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
		$elements = $document['elements']; $removed = null; $old = array();
		$count = $this->remove_element( $elements, (string) $input['element_id'], self::ROOT_PARENT, 0, $removed, $old );
		if ( 1 !== $count ) return new WP_Error( 'mad4b_elementor_delete_cardinality', 'Element to delete must exist exactly once.' );
        $layer_preflight=$this->layer_stack_write_preflight($id,$input,$document['elements'],$elements,true);
        if(is_wp_error($layer_preflight))return $layer_preflight;
		$after = $this->persist_elements( $id, $elements, $document['sha256'] ); if ( is_wp_error( $after ) ) return $after;
		$read = $this->element_target( $after['elements'], (string) $input['element_id'] );
		if ( ! is_wp_error( $read ) || 'mad4b_elementor_element_missing' !== $read->get_error_code() ) return new WP_Error( 'mad4b_elementor_delete_readback_mismatch', 'Deleted element is still present after mutation.' );
		MAD4B_SCP_Audit::record( 'elementor/delete-element', array( 'post_id' => $id, 'element_id' => (string) $input['element_id'], 'from_parent_id' => $old['parent_id'], 'from_index' => $old['index'], 'before_sha256' => $document['sha256'], 'after_sha256' => $after['sha256'], 'deleted_subtree_sha256' => $this->hash_value( $removed ), 'layer_stack_preflight'=>$layer_preflight, 'mode' => 'certified_governed_structural_fallback' ) );
		return array( 'post_id' => $id, 'element_id' => (string) $input['element_id'], 'deleted' => true, 'sha256' => $after['sha256'], 'cache_invalidation' => $after['cache_invalidation'], 'mode' => 'certified_governed_structural_fallback', 'layer_stack_preflight'=>$layer_preflight );
	}

	/** Preview the exact existing source-copy operation without admitting a write. */
	public function plan_dynamic_tag( $input ) {
		if ( ! $this->can_set_dynamic_tag( $input ) ) return new WP_Error( 'mad4b_elementor_plan_denied', 'Readable source and editable target required.' );
		foreach ( array( 'source_element_id', 'source_setting', 'target_element_id', 'target_setting', 'expected_source_sha256', 'expected_target_sha256' ) as $key ) if ( ! is_string( $input[$key] ?? null ) ) return new WP_Error( 'mad4b_elementor_plan_invalid', 'Exact source and target required.' );
		$source = $this->document_with_expected_sha( $input['source_post_id'], $input['expected_source_sha256'] ); if ( is_wp_error( $source ) ) return $source;
		$target = $this->document_with_expected_sha( $input['target_post_id'], $input['expected_target_sha256'] ); if ( is_wp_error( $target ) ) return $target;
		$from = $this->element_target( $source['elements'], $input['source_element_id'] ); if ( is_wp_error( $from ) ) return $from;
		$to = $this->element_target( $target['elements'], $input['target_element_id'] ); if ( is_wp_error( $to ) ) return $to;
		$bounded = $this->bounded_element_snapshot( $to['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
		$tag = $this->dynamic_tag_from_source( $from['element'], $input['source_setting'] ); if ( is_wp_error( $tag ) ) return $tag;
		$name = $this->allowed_dynamic_tag_name( $tag );
		if ( '' === $name ) return new WP_Error( 'mad4b_elementor_dynamic_tag_not_allowlisted', 'Exact canonical source binding and site policy required.' );
		$key = $input['target_setting'];
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $key ) ) return new WP_Error( 'mad4b_elementor_dynamic_setting_invalid', 'Exact target control required.' );
		$manager = \Elementor\Plugin::$instance->widgets_manager ?? null;
		$widget_type = $to['element']['widgetType'] ?? '';
		$widget = $manager && is_string( $widget_type ) ? $manager->get_widget_types( $widget_type ) : null;
		$control = is_object( $widget ) ? $widget->get_controls( $key ) : null;
		if ( ! is_array( $control ) || empty( $control['dynamic']['active'] ) ) return new WP_Error( 'mad4b_elementor_dynamic_control_unqualified', 'Target widget does not declare a dynamic control.' );
		$elements = $target['elements'];
		if ( 1 !== $this->apply_dynamic_tag( $elements, $input['target_element_id'], $key, $tag, 0 ) ) return new WP_Error( 'mad4b_elementor_dynamic_target_cardinality', 'Target must exist exactly once.' );
		$guard = MAD4B_SCP_Elementor_Native_Template_Parity::verify( $target['elements'], $elements ); if ( is_wp_error( $guard ) ) return $guard;
		$encoded = wp_json_encode( $elements ); if ( false === $encoded || strlen( $encoded ) > 4194304 ) return new WP_Error( 'mad4b_elementor_plan_encode', 'Candidate exceeds document contract.' );
		return array( 'source_sha256' => $source['sha256'], 'target_sha256' => $target['sha256'], 'candidate_sha256' => hash( 'sha256', $encoded ), 'tag_name' => $name, 'binding_sha256' => hash( 'sha256', $tag ), 'changed' => $elements !== $target['elements'], 'dependency_review_required' => true, 'write_qualified' => false, 'native_execution_performed' => false );
	}

	public function set_dynamic_tag( $input ) {
		if ( ! $this->exact_provider_certified() ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for governed dynamic-tag mutation.' );
		$source_id = absint( $input['source_post_id'] ); $target_id = absint( $input['target_post_id'] );
		$source = $this->document_with_expected_sha( $source_id, $input['expected_source_sha256'] ); if ( is_wp_error( $source ) ) return $source;
		$target_doc = $this->document_with_expected_sha( $target_id, $input['expected_target_sha256'] ); if ( is_wp_error( $target_doc ) ) return $target_doc;
		$source_element = $this->element_target( $source['elements'], (string) $input['source_element_id'] ); if ( is_wp_error( $source_element ) ) return $source_element;
		$target_element = $this->element_target( $target_doc['elements'], (string) $input['target_element_id'] ); if ( is_wp_error( $target_element ) ) return $target_element;
		$bounded = $this->bounded_element_snapshot( $target_element['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
		$tag = $this->dynamic_tag_from_source( $source_element['element'], (string) $input['source_setting'] ); if ( is_wp_error( $tag ) ) return $tag;
		$tag_name = $this->allowed_dynamic_tag_name( $tag );
		if ( '' === $tag_name ) return new WP_Error( 'mad4b_elementor_dynamic_tag_not_allowlisted', 'Source dynamic tag must be an exact registered binding permitted by this site policy.' );
		$setting = (string) $input['target_setting'];
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/', $setting ) ) return new WP_Error( 'mad4b_elementor_dynamic_setting_invalid', 'Target dynamic setting name is invalid.' );
		$elements = $target_doc['elements'];
		if ( 1 !== $this->apply_dynamic_tag( $elements, (string) $input['target_element_id'], $setting, $tag, 0 ) ) return new WP_Error( 'mad4b_elementor_dynamic_target_cardinality', 'Target dynamic-tag element must exist exactly once.' );
		$after = $this->persist_elements( $target_id, $elements, $target_doc['sha256'] ); if ( is_wp_error( $after ) ) return $after;
		$read = $this->element_target( $after['elements'], (string) $input['target_element_id'] ); if ( is_wp_error( $read ) ) return $read;
		$read_tag = $this->dynamic_tag_from_source( $read['element'], $setting );
		if ( is_wp_error( $read_tag ) || ! hash_equals( $tag, (string) $read_tag ) ) return new WP_Error( 'mad4b_elementor_dynamic_tag_readback_mismatch', 'Dynamic tag readback does not match the exact allowlisted source binding.' );
		MAD4B_SCP_Audit::record( 'elementor/set-dynamic-tag', array( 'source_post_id' => $source_id, 'source_element_id' => (string) $input['source_element_id'], 'source_setting' => (string) $input['source_setting'], 'target_post_id' => $target_id, 'target_element_id' => (string) $input['target_element_id'], 'target_setting' => $setting, 'dynamic_tag_name' => $tag_name, 'before_sha256' => $target_doc['sha256'], 'after_sha256' => $after['sha256'], 'mode' => 'certified_governed_dynamic_tag_fallback' ) );
		return array( 'source_post_id' => $source_id, 'target_post_id' => $target_id, 'target_element_id' => (string) $input['target_element_id'], 'target_setting' => $setting, 'dynamic_tag_name' => $tag_name, 'updated' => true, 'sha256' => $after['sha256'], 'cache_invalidation' => $after['cache_invalidation'], 'mode' => 'certified_governed_dynamic_tag_fallback' );
	}


	public function set_etg_dynamic_tag( $input ) {
		if ( ! $this->exact_provider_certified() ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for governed Bridge dynamic-tag mutation.' );
		$id = absint( $input['post_id'] );
		$document = $this->document_with_expected_sha( $id, $input['expected_sha256'] ); if ( is_wp_error( $document ) ) return $document;
		$target = $this->element_target( $document['elements'], (string) $input['element_id'] ); if ( is_wp_error( $target ) ) return $target;
		$bounded = $this->bounded_element_snapshot( $target['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
		$setting = (string) $input['target_setting'];
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/', $setting ) ) return new WP_Error( 'mad4b_elementor_dynamic_setting_invalid', 'Target dynamic setting name is invalid.' );
		$tag_name = sanitize_key( (string) $input['tag_name'] );
		$settings = $this->canonical_etg_dynamic_settings( $tag_name, $input ); if ( is_wp_error( $settings ) ) return $settings;
		$tag = $this->build_elementor_dynamic_tag( $id, (string) $input['element_id'], $setting, $tag_name, $settings ); if ( is_wp_error( $tag ) ) return $tag;
		$elements = $document['elements'];
		if ( 1 !== $this->apply_dynamic_tag( $elements, (string) $input['element_id'], $setting, $tag, 0 ) ) return new WP_Error( 'mad4b_elementor_dynamic_target_cardinality', 'Target dynamic-tag element must exist exactly once.' );
		$after = $this->persist_elements( $id, $elements, $document['sha256'] ); if ( is_wp_error( $after ) ) return $after;
		$read = $this->element_target( $after['elements'], (string) $input['element_id'] ); if ( is_wp_error( $read ) ) return $read;
		$read_tag = $this->dynamic_tag_from_source( $read['element'], $setting );
		if ( is_wp_error( $read_tag ) || ! hash_equals( $tag, (string) $read_tag ) ) return new WP_Error( 'mad4b_elementor_dynamic_tag_readback_mismatch', 'Optional Bridge dynamic tag readback does not match the generated Elementor binding.' );
		$parsed = $this->parse_elementor_dynamic_tag( $read_tag ); if ( is_wp_error( $parsed ) ) return $parsed;
		if ( $tag_name !== (string) $parsed['name'] ) return new WP_Error( 'mad4b_elementor_dynamic_tag_name_readback_mismatch', 'Optional Bridge dynamic tag name changed during readback.' );
		MAD4B_SCP_Audit::record( 'elementor/set-etg-dynamic-tag', array(
			'post_id' => $id,
			'element_id' => (string) $input['element_id'],
			'target_setting' => $setting,
			'dynamic_tag_name' => $tag_name,
			'dynamic_tag_settings' => $settings,
			'before_sha256' => $document['sha256'],
			'after_sha256' => $after['sha256'],
			'mode' => 'certified_governed_canonical_etg_tag',
		) );
		return array( 'post_id' => $id, 'element_id' => (string) $input['element_id'], 'target_setting' => $setting, 'dynamic_tag_name' => $tag_name, 'dynamic_tag_settings' => $settings, 'updated' => true, 'sha256' => $after['sha256'], 'cache_invalidation' => $after['cache_invalidation'], 'mode' => 'certified_governed_canonical_etg_tag' );
	}


	public function capture_reversible_state( $ability_name, array $input ) {
		if ( in_array( $ability_name, array( 'elementor/clone-subtree', 'elementor/move-element', 'elementor/delete-element', 'elementor/set-dynamic-tag', 'elementor/set-etg-dynamic-tag' ), true ) ) return $this->capture_structural_state( $ability_name, $input );
		if ( 'elementor/update-widget-settings' !== $ability_name ) return parent::capture_reversible_state( $ability_name, $input );
		if ( ! $this->exact_provider_certified( 'elementor/update-widget-settings', $input ) ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for reversible mutation.' );
		$id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		$document = $this->load_document( $id ); if ( is_wp_error( $document ) ) return $document;
		$expected = isset( $input['expected_sha256'] ) ? strtolower( trim( (string) $input['expected_sha256'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $document['sha256'], $expected ) ) return new WP_Error( 'mad4b_elementor_stale_document', 'Current Elementor document SHA-256 is required.', array( 'current_sha256' => $document['sha256'] ) );
		$target = $this->widget_target( $document['elements'], isset( $input['widget_id'] ) ? (string) $input['widget_id'] : '' );
		if ( is_wp_error( $target ) ) return $target;
		$settings = isset( $input['settings'] ) && is_array( $input['settings'] ) ? $input['settings'] : array();
		$remove = isset( $input['remove_settings'] ) && is_array( $input['remove_settings'] ) ? $input['remove_settings'] : array();
		$policy = $this->validate_settings_policy( $target['widget_type'], $settings, $remove, $input );
		if ( is_wp_error( $policy ) ) return $policy;
		return array(
			'target_type' => 'elementor-widget-settings',
			'target_id' => $id . ':' . (string) $input['widget_id'],
			'target' => array( 'post_id' => $id, 'widget_id' => (string) $input['widget_id'], 'widget_type' => $target['widget_type'] ),
			'state' => array( 'document_sha256' => $document['sha256'], 'widget_type' => $target['widget_type'], 'settings' => $target['settings'] ),
		);
	}

	public function read_reversible_state( $ability_name, array $target ) {
		if ( in_array( $ability_name, array( 'elementor/clone-subtree', 'elementor/move-element', 'elementor/delete-element', 'elementor/set-dynamic-tag', 'elementor/set-etg-dynamic-tag' ), true ) ) {
			$post_id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0;
			$element_id = isset( $target['element_id'] ) ? (string) $target['element_id'] : '';
			return $this->structural_observation( $post_id, $element_id );
		}
		if ( 'elementor/update-widget-settings' !== $ability_name ) return parent::read_reversible_state( $ability_name, $target );
		$id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0;
		$widget_id = isset( $target['widget_id'] ) ? (string) $target['widget_id'] : '';
		$document = $this->load_document( $id ); if ( is_wp_error( $document ) ) return $document;
		$widget = $this->widget_target( $document['elements'], $widget_id ); if ( is_wp_error( $widget ) ) return $widget;
		return array( 'document_sha256' => $document['sha256'], 'widget_type' => $widget['widget_type'], 'settings' => $widget['settings'] );
	}

	public function restore_reversible_state( $ability_name, array $target, array $state, array $record ) {
		if ( in_array( $ability_name, array( 'elementor/clone-subtree', 'elementor/move-element', 'elementor/delete-element', 'elementor/set-dynamic-tag', 'elementor/set-etg-dynamic-tag' ), true ) ) return $this->restore_structural_state( $ability_name, $target, $state );
		if ( 'elementor/update-widget-settings' !== $ability_name ) return parent::restore_reversible_state( $ability_name, $target, $state, $record );
		if ( ! $this->exact_provider_certified( 'elementor/update-widget-settings', null, $record ) ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for restore.' );
		$id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0;
		$widget_id = isset( $target['widget_id'] ) ? (string) $target['widget_id'] : '';
		if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! isset( $state['settings'] ) || ! is_array( $state['settings'] ) ) return new WP_Error( 'mad4b_elementor_restore_payload_invalid', 'Elementor rollback target/state is invalid.' );
		$document = $this->load_document( $id ); if ( is_wp_error( $document ) ) return $document;
		$widget = $this->widget_target( $document['elements'], $widget_id ); if ( is_wp_error( $widget ) ) return $widget;
		if ( isset( $target['widget_type'] ) && (string) $target['widget_type'] !== $widget['widget_type'] ) return new WP_Error( 'mad4b_elementor_restore_widget_type_drift', 'Widget type changed after mutation.' );
		$elements = $document['elements'];
		$replaced = $this->replace_widget_settings( $elements, $widget_id, $state['settings'], 0 );
		if ( 1 !== $replaced ) return new WP_Error( 'mad4b_elementor_restore_cardinality', 'Target widget must exist exactly once during restore.' );
		$after = $this->persist_elements( $id, $elements, $document['sha256'] );
		return is_wp_error( $after ) ? $after : true;
	}


	private function capture_structural_state( $ability_name, array $input ) {
		if ( ! $this->exact_provider_certified() ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for reversible structural mutation.' );
		$post_id = 0; $element_id = ''; $operation = '';
		if ( 'elementor/clone-subtree' === $ability_name ) {
			$source = $this->document_with_expected_sha( absint( $input['source_post_id'] ), $input['expected_source_sha256'] ); if ( is_wp_error( $source ) ) return $source;
			$source_element = $this->element_target( $source['elements'], (string) $input['source_element_id'] ); if ( is_wp_error( $source_element ) ) return $source_element;
			$bounded = $this->bounded_element_snapshot( $source_element['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
			$target = $this->document_with_expected_sha( absint( $input['target_post_id'] ), $input['expected_target_sha256'] ); if ( is_wp_error( $target ) ) return $target;
			$collisions = array_values( array_intersect( $this->subtree_ids( $source_element['element'] ), $this->document_ids( $target['elements'] ) ) );
			if ( ! empty( $collisions ) ) return new WP_Error( 'mad4b_elementor_clone_id_collision', 'Source subtree element IDs already exist in the target document.' );
			$guard = $this->validate_insert_target( $target['elements'], (string) $input['target_parent_id'], (int) $input['target_index'] ); if ( is_wp_error( $guard ) ) return $guard;
			$post_id = absint( $input['target_post_id'] ); $element_id = (string) $input['source_element_id']; $operation = 'clone-subtree';
		} elseif ( 'elementor/set-etg-dynamic-tag' === $ability_name ) {
			$post_id = absint( $input['post_id'] ); $element_id = (string) $input['element_id']; $operation = 'set-etg-dynamic-tag';
			$target = $this->document_with_expected_sha( $post_id, $input['expected_sha256'] ); if ( is_wp_error( $target ) ) return $target;
			$target_element = $this->element_target( $target['elements'], $element_id ); if ( is_wp_error( $target_element ) ) return $target_element;
			$bounded = $this->bounded_element_snapshot( $target_element['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
			$settings = $this->canonical_etg_dynamic_settings( sanitize_key( (string) $input['tag_name'] ), $input ); if ( is_wp_error( $settings ) ) return $settings;
		} elseif ( 'elementor/set-dynamic-tag' === $ability_name ) {
			$source = $this->document_with_expected_sha( absint( $input['source_post_id'] ), $input['expected_source_sha256'] ); if ( is_wp_error( $source ) ) return $source;
			$source_element = $this->element_target( $source['elements'], (string) $input['source_element_id'] ); if ( is_wp_error( $source_element ) ) return $source_element;
			$tag = $this->dynamic_tag_from_source( $source_element['element'], (string) $input['source_setting'] ); if ( is_wp_error( $tag ) ) return $tag;
			if ( '' === $this->allowed_dynamic_tag_name( $tag ) ) return new WP_Error( 'mad4b_elementor_dynamic_tag_not_allowlisted', 'Source dynamic tag must be an exact registered binding permitted by this site policy.' );
			$target = $this->document_with_expected_sha( absint( $input['target_post_id'] ), $input['expected_target_sha256'] ); if ( is_wp_error( $target ) ) return $target;
			$target_element = $this->element_target( $target['elements'], (string) $input['target_element_id'] ); if ( is_wp_error( $target_element ) ) return $target_element;
			$bounded = $this->bounded_element_snapshot( $target_element['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
			$post_id = absint( $input['target_post_id'] ); $element_id = (string) $input['target_element_id']; $operation = 'set-dynamic-tag';
		} else {
			$post_id = absint( $input['post_id'] ); $element_id = (string) $input['element_id']; $operation = 'elementor/move-element' === $ability_name ? 'move-element' : 'delete-element';
			$document = $this->document_with_expected_sha( $post_id, $input['expected_sha256'] ); if ( is_wp_error( $document ) ) return $document;
			$element = $this->element_target( $document['elements'], $element_id ); if ( is_wp_error( $element ) ) return $element;
			$bounded = $this->bounded_element_snapshot( $element['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
			if ( 'move-element' === $operation ) {
				if ( in_array( (string) $input['target_parent_id'], $this->subtree_ids( $element['element'] ), true ) ) return new WP_Error( 'mad4b_elementor_move_cycle_denied', 'An element cannot be moved into itself or one of its descendants.' );
				$copy = $document['elements']; $removed = null; $location = array();
				if ( 1 !== $this->remove_element( $copy, $element_id, self::ROOT_PARENT, 0, $removed, $location ) ) return new WP_Error( 'mad4b_elementor_move_cardinality', 'Element to move must exist exactly once.' );
				$guard = $this->validate_insert_target( $copy, (string) $input['target_parent_id'], (int) $input['target_index'] ); if ( is_wp_error( $guard ) ) return $guard;
			}
		}
		$state = $this->structural_observation( $post_id, $element_id ); if ( is_wp_error( $state ) ) return $state;
		return array( 'target_type' => 'elementor-structural-element', 'target_id' => $post_id . ':' . $element_id, 'target' => array( 'post_id' => $post_id, 'element_id' => $element_id, 'operation' => $operation ), 'state' => $state );
	}

	private function restore_structural_state( $ability_name, array $target, array $state ) {
		if ( ! $this->exact_provider_certified() ) return new WP_Error( 'mad4b_elementor_provider_not_certified', 'The exact installed Elementor package is not certified for structural restore.' );
		$post_id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0;
		$element_id = isset( $target['element_id'] ) ? (string) $target['element_id'] : '';
		$operation = isset( $target['operation'] ) ? (string) $target['operation'] : '';
		if ( $post_id < 1 || '' === $element_id || ! current_user_can( 'edit_post', $post_id ) ) return new WP_Error( 'mad4b_elementor_restore_payload_invalid', 'Elementor structural rollback target is invalid.' );
		$document = $this->load_document( $post_id ); if ( is_wp_error( $document ) ) return $document;
		$elements = $document['elements'];
		if ( 'clone-subtree' === $operation ) {
			$removed = null; $location = array();
			if ( 1 !== $this->remove_element( $elements, $element_id, self::ROOT_PARENT, 0, $removed, $location ) ) return new WP_Error( 'mad4b_elementor_restore_clone_cardinality', 'Cloned subtree must exist exactly once during restore.' );
		} elseif ( 'delete-element' === $operation ) {
			if ( empty( $state['present'] ) || ! isset( $state['element'] ) || ! is_array( $state['element'] ) ) return new WP_Error( 'mad4b_elementor_restore_deleted_state_missing', 'Deleted subtree rollback state is incomplete.' );
			$existing = $this->element_target( $elements, $element_id );
			if ( ! is_wp_error( $existing ) || 'mad4b_elementor_element_missing' !== $existing->get_error_code() ) return new WP_Error( 'mad4b_elementor_restore_delete_target_present', 'Deleted element ID is no longer absent.' );
			$collisions = array_values( array_intersect( $this->subtree_ids( $state['element'] ), $this->document_ids( $elements ) ) );
			if ( ! empty( $collisions ) ) return new WP_Error( 'mad4b_elementor_restore_id_collision', 'Rollback subtree IDs collide with newer document state.' );
			$guard = $this->validate_insert_target( $elements, (string) $state['parent_id'], (int) $state['index'] ); if ( is_wp_error( $guard ) ) return $guard;
			if ( 1 !== $this->insert_element( $elements, (string) $state['parent_id'], (int) $state['index'], $state['element'] ) ) return new WP_Error( 'mad4b_elementor_restore_parent_cardinality', 'Rollback parent must exist exactly once.' );
		} elseif ( 'move-element' === $operation ) {
			if ( empty( $state['present'] ) || ! isset( $state['element'] ) || ! is_array( $state['element'] ) ) return new WP_Error( 'mad4b_elementor_restore_move_state_missing', 'Move rollback state is incomplete.' );
			$removed = null; $location = array();
			if ( 1 !== $this->remove_element( $elements, $element_id, self::ROOT_PARENT, 0, $removed, $location ) ) return new WP_Error( 'mad4b_elementor_restore_move_cardinality', 'Moved element must exist exactly once during restore.' );
			$guard = $this->validate_insert_target( $elements, (string) $state['parent_id'], (int) $state['index'] ); if ( is_wp_error( $guard ) ) return $guard;
			if ( 1 !== $this->insert_element( $elements, (string) $state['parent_id'], (int) $state['index'], $state['element'] ) ) return new WP_Error( 'mad4b_elementor_restore_parent_cardinality', 'Rollback parent must exist exactly once.' );
		} elseif ( in_array( $operation, array( 'set-dynamic-tag', 'set-etg-dynamic-tag' ), true ) ) {
			if ( empty( $state['present'] ) || ! isset( $state['element'] ) || ! is_array( $state['element'] ) ) return new WP_Error( 'mad4b_elementor_restore_dynamic_state_missing', 'Dynamic-tag rollback state is incomplete.' );
			if ( 1 !== $this->replace_element( $elements, $element_id, $state['element'], 0 ) ) return new WP_Error( 'mad4b_elementor_restore_dynamic_cardinality', 'Dynamic-tag target must exist exactly once during restore.' );
		} else {
			return new WP_Error( 'mad4b_elementor_restore_operation_invalid', 'Unknown Elementor structural rollback operation.' );
		}
		$after = $this->persist_elements( $post_id, $elements, $document['sha256'] );
		return is_wp_error( $after ) ? $after : true;
	}

	private function document_with_expected_sha( $post_id, $expected ) {
		$document = $this->load_document( absint( $post_id ) ); if ( is_wp_error( $document ) ) return $document;
		$expected = strtolower( trim( (string) $expected ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $document['sha256'], $expected ) ) return new WP_Error( 'mad4b_elementor_stale_document', 'Elementor document SHA-256 no longer matches.', array( 'current_sha256' => $document['sha256'] ) );
		$ids = array(); $errors = array(); $this->validate_elements( $document['elements'], $ids, $errors, 0 );
		if ( ! empty( $errors ) ) return new WP_Error( 'mad4b_elementor_document_invalid_before_write', 'Elementor document is structurally invalid before mutation.', array( 'errors' => array_slice( $errors, 0, 20 ) ) );
		return $document;
	}

	private function persist_elements( $post_id, array $elements, $expected_sha256 ) {
		// Re-read immediately before persistence. Do not silently replace a
		// concurrently changed original Elementor template.
		$before = $this->load_document( absint( $post_id ) );
		if ( is_wp_error( $before ) ) return $before;
		$expected = strtolower( trim( (string) $expected_sha256 ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $before['sha256'], $expected ) )
			return new WP_Error( 'mad4b_elementor_stale_document', 'Original Elementor document changed before persistence.', array( 'current_sha256' => $before['sha256'] ) );
		$guard = MAD4B_SCP_Elementor_Native_Template_Parity::verify( $before['elements'], $elements );
		if ( is_wp_error( $guard ) ) return $guard;
		$ids = array(); $errors = array(); $this->validate_elements( $elements, $ids, $errors, 0 );
		if ( ! empty( $errors ) ) return new WP_Error( 'mad4b_elementor_document_invalid_after_write', 'Bounded structural mutation would make the Elementor document invalid.', array( 'errors' => array_slice( $errors, 0, 20 ) ) );
		$encoded = wp_json_encode( $elements );
		if ( false === $encoded || strlen( $encoded ) > 4194304 ) return new WP_Error( 'mad4b_elementor_encode_failed', 'Unable to encode a bounded Elementor document.' );
        if ($elements === $before['elements']) {
            $before['cache_invalidation']=array('state'=>'not_needed','scope'=>'document','global_clear'=>false);
            return $before;
        }
        // WordPress metadata comparison protects the exact preimage at write time.
        $result = update_post_meta( absint( $post_id ), '_elementor_data', wp_slash( $encoded ), $before['raw'] );
		if ( false === $result && (string) get_post_meta( absint( $post_id ), '_elementor_data', true ) !== $encoded ) return new WP_Error( 'mad4b_elementor_update_failed', 'Unable to update Elementor document.' );
        $after=$this->load_document(absint($post_id));
        if(is_wp_error($after)) return $after;
        if(!hash_equals(hash('sha256',$encoded),$after['sha256']))
            return new WP_Error('mad4b_elementor_update_readback_mismatch','Document changed during persistence.');
        $after['cache_invalidation']=$this->invalidate_document_css(absint($post_id));
        return $after;
	}

	private function structural_observation( $post_id, $element_id ) {
		$document = $this->load_document( absint( $post_id ) ); if ( is_wp_error( $document ) ) return $document;
		$canonical = wp_json_encode( $document['elements'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $canonical ) return new WP_Error( 'mad4b_elementor_structural_hash_failed', 'Unable to hash Elementor structural state.' );
		$observation = array( 'document_structural_sha256' => hash( 'sha256', $canonical ), 'present' => false, 'parent_id' => '', 'index' => -1, 'element_sha256' => '', 'element' => null );
		$target = $this->element_target( $document['elements'], (string) $element_id );
		if ( is_wp_error( $target ) ) {
			if ( 'mad4b_elementor_element_missing' === $target->get_error_code() ) return $observation;
			return $target;
		}
		$bounded = $this->bounded_element_snapshot( $target['element'] ); if ( is_wp_error( $bounded ) ) return $bounded;
		$observation['present'] = true;
		$observation['parent_id'] = $target['parent_id'];
		$observation['index'] = (int) $target['index'];
		$observation['element_sha256'] = $this->hash_value( $target['element'] );
		$observation['element'] = $target['element'];
		return $observation;
	}

	private function bounded_element_snapshot( array $element ) {
		$json = wp_json_encode( $element, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json || strlen( $json ) > self::MAX_STRUCTURAL_ROLLBACK_BYTES ) return new WP_Error( 'mad4b_elementor_structural_snapshot_too_large', 'Elementor subtree exceeds the bounded rollback payload limit.' );
		return true;
	}

	private function element_target( array $elements, $element_id ) {
		if ( '' === (string) $element_id || strlen( (string) $element_id ) > 100 ) return new WP_Error( 'mad4b_elementor_element_id_invalid', 'Element ID is invalid.' );
		$matches = array();
		$this->collect_element_targets( $elements, (string) $element_id, self::ROOT_PARENT, 0, $matches );
		if ( 1 !== count( $matches ) ) return new WP_Error( 0 === count( $matches ) ? 'mad4b_elementor_element_missing' : 'mad4b_elementor_element_not_unique', 'Target element must exist exactly once within the bounded element tree.' );
		return $matches[0];
	}

	private function collect_element_targets( array $elements, $element_id, $parent_id, $depth, array &$matches ) {
		if ( $depth > 50 ) return;
		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) continue;
			$id = isset( $element['id'] ) ? (string) $element['id'] : '';
			if ( $id === $element_id ) $matches[] = array( 'element' => $element, 'parent_id' => (string) $parent_id, 'index' => (int) $index );
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) $this->collect_element_targets( $element['elements'], $element_id, $id, $depth + 1, $matches );
		}
	}

	/** Compare stored definitions without exposing their values or authorizing writes. */
	public static function compare_native_settings( array $source, array $target ) {
		$keys = array_unique( array_merge( array_keys( $source ), array_keys( $target ) ) );
		sort( $keys, SORT_STRING );
		$changes = array();
		foreach ( $keys as $key ) {
			$has_source = array_key_exists( $key, $source );
			$has_target = array_key_exists( $key, $target );
			if ( $has_source && $has_target && self::canonical_setting( $source[$key] ) === self::canonical_setting( $target[$key] ) ) continue;
			$changes[] = array( 'setting' => $key, 'kind' => ! $has_source ? 'target_only' : ( ! $has_target ? 'source_only' : 'value_drift' ) );
		}
		return $changes;
	}

    private function native_control_definitions(string $widget,string $element): array {
        if (!class_exists('\\Elementor\\Plugin',false)) return array();
        $plugin=\Elementor\Plugin::$instance;
        $manager=$widget!==''?($plugin->widgets_manager??null):($plugin->elements_manager??null);
        $method=$widget!==''?'get_widget_types':'get_element_types';
        if (!is_object($manager)||!is_callable(array($manager,$method))) return array();
        $provider=$manager->$method($widget!==''?$widget:$element);
        if (!is_object($provider)||!is_callable(array($provider,'get_controls'))) return array();
        return MAD4B_SCP_Elementor_Control_Discovery::definitions($provider);
    }

	/** Provider metadata is advisory; it never establishes mutation or locale authority. */
	private function describe_native_changes( array $changes, array $source, array $target, array $source_language, array $target_language ) {
        $controls = ($source['widget_type']===$target['widget_type'] && $source['el_type']===$target['el_type'])
            ? $this->native_control_definitions($target['widget_type'],$target['el_type']) : array();
        $controls=MAD4B_SCP_Elementor_Control_Discovery::with_observed_storage($controls,array_column($changes,'setting'));
        $plugin=class_exists('\\Elementor\\Plugin',false)?\Elementor\Plugin::$instance:null;
		$registry = MAD4B_SCP_Dynamic_Expression_Intelligence::registry();
		$tag_manager = $plugin->dynamic_tags ?? null;
		foreach ( $changes as &$change ) {
			$key = $change['setting'];
			$change['native_control'] = self::describe_native_control( $key, $controls, $source['settings'], $target['settings'] );
			$change['reference_evidence'] = self::describe_setting_references( $key, $source['settings'], $target['settings'], $registry, $tag_manager );
            $change['translation_policy'] = self::classify_reconciliation_control(
                $key, $controls, $change['native_control'], $change['reference_evidence'],
                $source_language, $target_language, $target['widget_type'] ?: $target['el_type']
            );
		}
		unset( $change );
		return $changes;
	}

	/** Retain typed reference evidence separately for each document, without assuming ID equivalence. */
	public static function describe_setting_references( $key, array $source, array $target, array $registry, $manager = null, ?array $target_registry = null, $target_manager = null ) {
		$result = array( 'identity_state' => 'unresolved', 'complete_coverage' => false, 'write_qualified' => false );
		foreach ( array( 'source' => $source, 'target' => $target ) as $side => $settings ) {
			$values = array();
			if ( array_key_exists( $key, $settings ) ) $values[$key] = $settings[$key];
			if ( '__dynamic__' !== $key && is_array( $settings['__dynamic__'] ?? null ) && array_key_exists( $key, $settings['__dynamic__'] ) ) $values['__dynamic__'][$key] = $settings['__dynamic__'][$key];
			$scan = MAD4B_SCP_Dynamic_Expression_Intelligence::scan( $values, $side === 'target' && $target_registry !== null ? $target_registry : $registry, $side === 'target' && $target_registry !== null ? $target_manager : $manager );
			$result[$side] = array(
				'references' => array_slice( $scan['references'], 0, 50 ),
				'reference_count' => count( $scan['references'] ),
				'opaque_count' => $scan['opaque_count'],
				'unresolved_reference_count' => $scan['unresolved_reference_count'],
			);
		}
		return $result;
	}

    /** Field definition comparison is advisory and cannot prove storage or values. */
    private static function compare_option_field_reference(array $source,array $target):array {
        $state='unresolved';
        if(($source['field_state']??null)==='definition_matched'&&($target['field_state']??null)==='definition_matched'
            &&is_string($source['field_name']??null)&&$source['field_name']!==''
            &&is_string($target['field_name']??null)&&$target['field_name']!==''
            &&is_string($source['field_type']??null)&&$source['field_type']!==''
            &&is_string($target['field_type']??null)&&$target['field_type']!==''){
            $state=$source['field_name']!==$target['field_name']?'name_differs':
                ($source['field_type']!==$target['field_type']?'type_differs':'definition_candidate_aligned');
        }
        $modes=['options_default','options_separate_prefixed','options_separate_unprefixed'];
        $left=$source['storage_mode_candidate']??null;
        $right=$target['storage_mode_candidate']??null;
        $left=in_array($left,$modes,true)?$left:null;
        $right=in_array($right,$modes,true)?$right:null;
        $storageState='unresolved';
        if($state==='definition_candidate_aligned'&&$left!==null&&$right!==null)
            $storageState=$left===$right?'configuration_candidate_aligned':'configuration_differs';
        return ['state'=>$state,'storage_comparison'=>['state'=>$storageState,
            'source_mode'=>$left,'target_mode'=>$right],
            'storage_verified'=>false,'value_verified'=>false,'write_qualified'=>false];
    }

	/** Join independently observed reference paths to semantic candidates. No mutation. */
	public static function correlate_reference_candidates( array $evidence, array $matches ) {
		$targets = array();
		foreach ( $evidence['target']['references'] ?? array() as $ref ) {
			$path = serialize( array( $ref['family'], $ref['path'] ) );
			$targets[$path][] = $ref;
		}
        $source_paths=array();
        foreach($evidence['source']['references']??array() as $ref) {
            $path=serialize(array($ref['family'],$ref['path']));
            $source_paths[$path]=($source_paths[$path]??0)+1;
        }
        $rows=array();
        foreach ( $evidence['source']['references'] ?? array() as $ref ) {
			$key = $ref['family'] . ':' . $ref['local_id'];
			$path = serialize( array( $ref['family'], $ref['path'] ) );
			$observed = $targets[$path] ?? array();
			$match = $matches[$key] ?? array();
			$candidate = null;
			$state = $match['state'] ?? 'identity_evidence_missing';
			if ( 'unique_semantic_candidate' === $state ) {
				$candidate = $match['target_candidate_id'] ?? null;
				if ( count( $observed ) > 1 || ($source_paths[$path]??0)>1 ) $state = 'ambiguous_reference_path';
				elseif ( ! $observed ) $state = 'target_reference_missing';
				elseif ( (string) $candidate === (string) $observed[0]['local_id'] ) $state = 'semantic_candidate_aligned';
				else $state = 'semantic_candidate_differs';
			}
            $fieldComparison=null;
            if($ref['family']==='options_page'&&$state==='semantic_candidate_aligned'){
                $fieldComparison=self::compare_option_field_reference($ref,$observed[0]);
                $state=['unresolved'=>'option_field_identity_unresolved','name_differs'=>'option_field_name_differs',
                    'type_differs'=>'option_field_type_differs','definition_candidate_aligned'=>'semantic_candidate_aligned'][$fieldComparison['state']];
                if($state==='semantic_candidate_aligned'){
                    $storageState=$fieldComparison['storage_comparison']['state'];
                    if($storageState==='configuration_differs')$state='option_storage_configuration_differs';
                    elseif($storageState==='unresolved')$state='option_storage_configuration_unresolved';
                }
            }
			$rows[] = array( 'family' => $ref['family'], 'path' => $ref['path'], 'source_local_id' => $ref['local_id'], 'target_candidate_id' => $candidate, 'observed_target_ids' => array_column( $observed, 'local_id' ), 'state' => $state, 'write_qualified' => false );
            if($fieldComparison!==null)$rows[count($rows)-1]['field_comparison']=$fieldComparison;
		}
        foreach($targets as $path=>$refs) if(!isset($source_paths[$path])) {
            $ref=$refs[0];
            $rows[]=array('family'=>$ref['family'],'path'=>$ref['path'],'source_local_id'=>null,'target_candidate_id'=>null,
                'observed_target_ids'=>array_column($refs,'local_id'),'state'=>'target_only_reference','write_qualified'=>false);
        }
		return array( 'items' => $rows, 'complete_coverage' => false, 'cross_site_identity_verified' => false, 'write_qualified' => false );
	}

	/** Compare independently collected settings and resource projections without local-ID assumptions. */
	public static function compare_cross_site_settings( array $source, array $target, array $source_resources, array $target_resources, array $registry, $manager = null, ?array $target_registry = null, $target_manager = null, ?array $candidate_matches = null ) {
		$matches = $candidate_matches ?? MAD4B_SCP_Resource_Dependency_Identity::match_candidates( $source_resources, $target_resources );
		$changes = self::compare_native_settings( $source, $target );
		$by_key = array_column( $changes, null, 'setting' );
		$keys = array_unique( array_merge( array_keys( $source ), array_keys( $target ) ) );
		sort( $keys, SORT_STRING );
		$rows = array();
		foreach ( $keys as $key ) {
			$evidence = self::describe_setting_references( $key, $source, $target, $registry, $manager, $target_registry, $target_manager );
			$correlation = self::correlate_reference_candidates( $evidence, $matches );
			$has_evidence = false;
			foreach ( array( 'source', 'target' ) as $side ) {
				foreach ( array( 'reference_count', 'opaque_count', 'unresolved_reference_count' ) as $count ) if ( $evidence[$side][$count] > 0 ) $has_evidence = true;
			}
			if ( ! isset( $by_key[$key] ) && ! $has_evidence ) continue;
			$rows[] = array( 'setting' => $key, 'kind' => $by_key[$key]['kind'] ?? 'reference_review', 'reference_evidence' => $evidence, 'reference_correlation' => $correlation );
		}
		return array( 'contract' => 'mad4b.elementor-cross-site-settings-comparison.v1', 'items' => $rows, 'raw_settings_equal' => ! $changes, 'complete_coverage' => false, 'cross_site_identity_verified' => false, 'write_qualified' => false );
	}

	public static function describe_native_control( $key, array $controls, array $source, array $target ) {
		$definition = $controls[$key] ?? null;
		$registered = is_array( $definition );
		return array(
			'registered' => $registered,
            'observed_storage_base' => $definition['mad4b_observed_storage_base'] ?? null,
            'observed_storage_device' => $definition['mad4b_observed_storage_device'] ?? null,
			'type' => $registered && is_string( $definition['type'] ?? null ) ? $definition['type'] : null,
			'responsive' => $registered ? MAD4B_SCP_Elementor_Control_Discovery::responsive($definition) : null,
			'conditional' => $registered ? isset( $definition['condition'] ) || isset( $definition['conditions'] ) : null,
			'dynamic_bound' => '__dynamic__' === $key || isset( $source['__dynamic__'][$key] ) || isset( $target['__dynamic__'][$key] ),
			'global_bound' => '__globals__' === $key || isset( $source['__globals__'][$key] ) || isset( $target['__globals__'][$key] ),
			'authority' => 'unresolved',
			'write_qualified' => false,
		);
	}

    /**
     * Advisory classification of a registered provider control. Unknown or
     * contradictory evidence remains review-only; no mutation is authorized.
     * Providers may publish explicit per-control policy through metadata or
     * the integration hook. Control names and text/number types are not policy.
     */
    public static function classify_reconciliation_control( $key, array $controls, array $meta, array $references, array $source_language, array $target_language, $element_type = '' ): array {
        $definition = $controls[$key] ?? null;
        $allowed = array(
            'shared_presentation', 'translatable_content', 'language_specific_reference',
            'site_specific_configuration', 'brand_specific_configuration', 'dynamic_resource_reference',
        );
        $declared = is_array($definition) ? ($definition['mad4b_reconciliation_policy'] ?? null) : null;
        $policy = $declared;
        if (is_array($definition) && function_exists('apply_filters')) {
            $policy = apply_filters('mad4b_scp_elementor_control_translation_policy', $declared, $key, $definition, $element_type);
        }
        $classification = in_array($policy, $allowed, true) ? $policy : 'unknown_control';
        $basis = $classification === 'unknown_control' ? 'unresolved' : 'registered_provider_policy';
        if (empty($meta['registered']) || (in_array($declared, $allowed, true) && $policy !== $declared)) {
            $classification = 'unknown_control';
            $basis = 'unresolved';
        }
        $reference_count = 0;
        $unresolved_count = 0;
        foreach (array('source', 'target') as $side) {
            $reference_count += (int)($references[$side]['reference_count'] ?? 0);
            $unresolved_count += (int)($references[$side]['opaque_count'] ?? 0) + (int)($references[$side]['unresolved_reference_count'] ?? 0);
        }
        if (in_array($classification, array('translatable_content', 'site_specific_configuration', 'brand_specific_configuration'), true)) {
            $action = 'preserve';
        } elseif (!empty($meta['global_bound'])) {
            $action = 'preserve'; // never replace a destination kit binding
            if ($classification === 'unknown_control') {
                $classification = 'brand_specific_configuration';
                $basis = 'global_binding';
            }
        } elseif ($unresolved_count > 0 || empty($meta['registered'])) {
            $action = 'review';
        } elseif ($reference_count > 0 || !empty($meta['dynamic_bound']) || in_array($classification, array('language_specific_reference', 'dynamic_resource_reference'), true)) {
            if ($classification === 'unknown_control' && $reference_count > 0) {
                $classification = 'dynamic_resource_reference';
                $basis = 'typed_reference_evidence';
            }
            $action = 'review_mapping';
        } elseif ($classification === 'shared_presentation' && ($source_language['is_default_language'] ?? null) === true && ($target_language['state'] ?? '') === 'resolved') {
            $action = 'compare_presentation';
        } else {
            $action = 'review';
        }
        return array('classification'=>$classification, 'basis'=>$basis, 'recommended_action'=>$action, 'write_qualified'=>false);
    }

	private static function canonical_setting( $value ) {
		if ( ! is_array( $value ) ) return $value;
		if ( array_values( $value ) !== $value ) ksort( $value, SORT_STRING );
		foreach ( $value as &$item ) $item = self::canonical_setting( $item );
		unset( $item );
		return $value;
	}

	private function index_document_elements( array $elements, $parent_id, $depth, array &$index ) {
		if ( $depth > 50 ) return;
		foreach ( $elements as $position => $element ) {
			if ( ! is_array( $element ) ) continue;
			$id = isset( $element['id'] ) ? (string) $element['id'] : '';
			if ( '' === $id || strlen( $id ) > 100 ) continue;
			$dynamic = isset( $element['settings']['__dynamic__'] ) && is_array( $element['settings']['__dynamic__'] ) ? $element['settings']['__dynamic__'] : array();
			$dynamic_settings = array_keys( $dynamic ); sort( $dynamic_settings, SORT_STRING );
			$index[ $id ] = array(
				'parent_id' => (string) $parent_id,
				'index' => (int) $position,
				'el_type' => isset( $element['elType'] ) ? (string) $element['elType'] : '',
				'widget_type' => isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '',
				'settings' => isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array(),
				'dynamic_settings' => array_slice( $dynamic_settings, 0, 50 ),
				'dynamic_tag_sha256' => $this->hash_value( $dynamic ),
			);
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) $this->index_document_elements( $element['elements'], $id, $depth + 1, $index );
		}
	}

	private function subtree_ids( array $element ) {
		$ids = array();
		$this->walk_elements( array( $element ), function ( $item ) use ( &$ids ) { if ( isset( $item['id'] ) && '' !== (string) $item['id'] ) $ids[] = (string) $item['id']; } );
		return array_values( array_unique( $ids ) );
	}

	private function document_ids( array $elements ) {
		$ids = array();
		$this->walk_elements( $elements, function ( $item ) use ( &$ids ) { if ( isset( $item['id'] ) && '' !== (string) $item['id'] ) $ids[] = (string) $item['id']; } );
		return array_values( array_unique( $ids ) );
	}

	private function validate_insert_target( array $elements, $parent_id, $index ) {
		$index = (int) $index;
		if ( $index < 0 ) return new WP_Error( 'mad4b_elementor_target_index_invalid', 'Target index is invalid.' );
		if ( self::ROOT_PARENT === (string) $parent_id ) return $index <= count( $elements ) ? true : new WP_Error( 'mad4b_elementor_target_index_out_of_range', 'Target root index exceeds current element count.' );
		$parent = $this->element_target( $elements, (string) $parent_id ); if ( is_wp_error( $parent ) ) return new WP_Error( 'mad4b_elementor_target_parent_invalid', 'Target parent does not exist exactly once.' );
		if ( ! array_key_exists( 'elements', $parent['element'] ) || ! is_array( $parent['element']['elements'] ) ) return new WP_Error( 'mad4b_elementor_target_parent_not_container', 'Target parent does not expose a child elements array.' );
		return $index <= count( $parent['element']['elements'] ) ? true : new WP_Error( 'mad4b_elementor_target_index_out_of_range', 'Target index exceeds current child count.' );
	}

	private function insert_element( array &$elements, $parent_id, $index, array $element ) {
		if ( self::ROOT_PARENT === (string) $parent_id ) { array_splice( $elements, (int) $index, 0, array( $element ) ); return 1; }
		return $this->insert_into_parent( $elements, (string) $parent_id, (int) $index, $element, 0 );
	}

	private function insert_into_parent( array &$elements, $parent_id, $index, array $insert, $depth ) {
		if ( $depth > 50 ) return 0;
		$matches = 0;
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) continue;
			if ( isset( $element['id'] ) && (string) $element['id'] === $parent_id ) {
				++$matches;
				if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) array_splice( $element['elements'], $index, 0, array( $insert ) );
			}
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) $matches += $this->insert_into_parent( $element['elements'], $parent_id, $index, $insert, $depth + 1 );
		}
		unset( $element );
		return $matches;
	}

	private function remove_element( array &$elements, $element_id, $parent_id, $depth, &$removed, array &$location ) {
		if ( $depth > 50 ) return 0;
		$matches = 0;
		for ( $i = 0; $i < count( $elements ); ++$i ) {
			if ( ! is_array( $elements[ $i ] ) ) continue;
			$id = isset( $elements[ $i ]['id'] ) ? (string) $elements[ $i ]['id'] : '';
			if ( $id === $element_id ) {
				++$matches; $removed = $elements[ $i ]; $location = array( 'parent_id' => (string) $parent_id, 'index' => $i );
				array_splice( $elements, $i, 1 ); --$i; continue;
			}
			if ( isset( $elements[ $i ]['elements'] ) && is_array( $elements[ $i ]['elements'] ) ) $matches += $this->remove_element( $elements[ $i ]['elements'], $element_id, $id, $depth + 1, $removed, $location );
		}
		return $matches;
	}

	private function replace_element( array &$elements, $element_id, array $replacement, $depth ) {
		if ( $depth > 50 ) return 0;
		$matches = 0;
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) continue;
			if ( isset( $element['id'] ) && (string) $element['id'] === $element_id ) { ++$matches; $element = $replacement; continue; }
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) $matches += $this->replace_element( $element['elements'], $element_id, $replacement, $depth + 1 );
		}
		unset( $element );
		return $matches;
	}


	private function canonical_etg_dynamic_settings( $tag_name, array $input ) {
		return MAD4B_SCP_Elementor_Bridge_Compatibility::settings( $tag_name, $input );
	}

	private function build_elementor_dynamic_tag( $post_id, $element_id, $setting, $tag_name, array $settings ) {
		if ( ! class_exists( '\\Elementor\\Plugin' ) || ! isset( \Elementor\Plugin::$instance ) || ! isset( \Elementor\Plugin::$instance->dynamic_tags ) ) return new WP_Error( 'mad4b_elementor_dynamic_manager_unavailable', 'Elementor Dynamic Tags manager is unavailable.' );
		$manager = \Elementor\Plugin::$instance->dynamic_tags;
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'tag_data_to_tag_text' ) || ! method_exists( $manager, 'tag_text_to_tag_data' ) || ! method_exists( $manager, 'create_tag' ) ) return new WP_Error( 'mad4b_elementor_dynamic_manager_contract_missing', 'Exact Elementor Dynamic Tags serialization contract is unavailable.' );
		$tag_id = substr( hash( 'sha256', absint( $post_id ) . '|' . (string) $element_id . '|' . (string) $setting . '|' . (string) $tag_name ), 0, 8 );
		$instance = $manager->create_tag( $tag_id, (string) $tag_name, $settings );
		if ( ! is_object( $instance ) || ! method_exists( $instance, 'get_name' ) || (string) $instance->get_name() !== (string) $tag_name ) return new WP_Error( 'mad4b_elementor_etg_dynamic_tag_unregistered', 'Exact Bridge dynamic tag is not registered in the installed Elementor runtime.' );
		$tag = $manager->tag_data_to_tag_text( $tag_id, (string) $tag_name, $settings );
		if ( ! is_string( $tag ) || '' === trim( $tag ) || strlen( $tag ) > 4096 ) return new WP_Error( 'mad4b_elementor_dynamic_tag_serialize_failed', 'Elementor failed to serialize the bounded Bridge dynamic tag.' );
		$parsed = $manager->tag_text_to_tag_data( $tag );
		if ( ! is_array( $parsed ) || (string) ( $parsed['name'] ?? '' ) !== (string) $tag_name || ! isset( $parsed['settings'] ) || ! is_array( $parsed['settings'] ) ) return new WP_Error( 'mad4b_elementor_dynamic_tag_roundtrip_failed', 'Elementor Dynamic Tags serialization did not round-trip.' );
		return $tag;
	}

	private function parse_elementor_dynamic_tag( $tag ) {
		if ( ! class_exists( '\\Elementor\\Plugin' ) || ! isset( \Elementor\Plugin::$instance ) || ! isset( \Elementor\Plugin::$instance->dynamic_tags ) ) return new WP_Error( 'mad4b_elementor_dynamic_manager_unavailable', 'Elementor Dynamic Tags manager is unavailable.' );
		$manager = \Elementor\Plugin::$instance->dynamic_tags;
		if ( ! is_object( $manager ) || ! method_exists( $manager, 'tag_text_to_tag_data' ) ) return new WP_Error( 'mad4b_elementor_dynamic_manager_contract_missing', 'Exact Elementor Dynamic Tags parser is unavailable.' );
		$parsed = $manager->tag_text_to_tag_data( (string) $tag );
		return is_array( $parsed ) ? $parsed : new WP_Error( 'mad4b_elementor_dynamic_tag_parse_failed', 'Elementor failed to parse the dynamic tag during readback.' );
	}

	private function dynamic_tag_from_source( array $element, $setting ) {
		$setting = (string) $setting;
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/', $setting ) ) return new WP_Error( 'mad4b_elementor_dynamic_setting_invalid', 'Dynamic setting name is invalid.' );
		$dynamic = isset( $element['settings']['__dynamic__'] ) && is_array( $element['settings']['__dynamic__'] ) ? $element['settings']['__dynamic__'] : array();
		if ( ! isset( $dynamic[ $setting ] ) || ! is_string( $dynamic[ $setting ] ) || '' === trim( $dynamic[ $setting ] ) ) return new WP_Error( 'mad4b_elementor_dynamic_source_missing', 'Exact source element has no dynamic tag for the requested setting.' );
		if ( strlen( $dynamic[ $setting ] ) > 4096 ) return new WP_Error( 'mad4b_elementor_dynamic_tag_too_large', 'Dynamic tag binding exceeds the bounded adapter limit.' );
		return (string) $dynamic[ $setting ];
	}

	private function allowed_dynamic_tag_name( $tag ) {
		if ( ! is_string( $tag ) || '' === $tag || strlen( $tag ) > 4096 ) return '';
		try {
			$parsed = $this->parse_elementor_dynamic_tag( $tag );
			if ( is_wp_error( $parsed ) || ! is_array( $parsed ) ) return '';
			foreach ( array( 'id', 'name' ) as $key ) if ( ! isset( $parsed[ $key ] ) || ! is_string( $parsed[ $key ] ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,128}$/D', $parsed[ $key ] ) ) return '';
			if ( ! isset( $parsed['settings'] ) || ! is_array( $parsed['settings'] ) ) return '';
			$manager = \Elementor\Plugin::$instance->dynamic_tags;
			if ( ! method_exists( $manager, 'create_tag' ) || ! method_exists( $manager, 'tag_data_to_tag_text' ) ) return '';
			$instance = $manager->create_tag( $parsed['id'], $parsed['name'], $parsed['settings'] );
			if ( ! is_object( $instance ) || ! method_exists( $instance, 'get_name' ) || $instance->get_name() !== $parsed['name'] ) return '';
			$canonical = $manager->tag_data_to_tag_text( $parsed['id'], $parsed['name'], $parsed['settings'] );
			if ( ! is_string( $canonical ) || ! hash_equals( $tag, $canonical ) ) return '';
			if ( true !== apply_filters( 'mad4b_scp_elementor_source_tag_allowed', true, $parsed['name'], $parsed ) ) return '';
			return $parsed['name'];
		} catch ( \Throwable $error ) { return ''; }
	}

	private function apply_dynamic_tag( array &$elements, $element_id, $setting, $tag, $depth ) {
		if ( $depth > 50 ) return 0;
		$matches = 0;
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) continue;
			if ( isset( $element['id'] ) && (string) $element['id'] === $element_id ) {
				++$matches;
				if ( ! isset( $element['settings'] ) || ! is_array( $element['settings'] ) ) $element['settings'] = array();
				if ( ! isset( $element['settings']['__dynamic__'] ) || ! is_array( $element['settings']['__dynamic__'] ) ) $element['settings']['__dynamic__'] = array();
				$element['settings']['__dynamic__'][ $setting ] = $tag;
			}
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) $matches += $this->apply_dynamic_tag( $element['elements'], $element_id, $setting, $tag, $depth + 1 );
		}
		unset( $element );
		return $matches;
	}

	private function exact_provider_certified( $ability_name = '', $target_input = null, array $record = array() ) {
		if ( class_exists( 'MAD4B_SCP_Provider_Contracts' ) ) {
			$guard = MAD4B_SCP_Provider_Contracts::mutation_guard( 'elementor', (bool) $this->is_available() );
			if ( true === $guard ) return true;
		}

		// Drifted Elementor may participate in one exact reversible behavioral
		// probe without opening its normal write surface. The recertification
		// runner owns the one-time approval, candidate/artifact/contract binding,
		// before/after readback and rollback verification. Only the bounded widget
		// settings writer is opted in; structural/high-risk writers remain denied.
		if ( 'elementor/update-widget-settings' !== (string) $ability_name
			|| ! class_exists( 'MAD4B_SCP_Provider_Behavioral_Recertification', false )
			|| ! method_exists( 'MAD4B_SCP_Provider_Behavioral_Recertification', 'probe_context_allows' ) ) return false;
		if ( is_array( $target_input ) ) {
			return MAD4B_SCP_Provider_Behavioral_Recertification::probe_context_allows( 'elementor', $ability_name, $target_input );
		}
		$restore_context = ! empty( $record['recertification'] ) || ! empty( $record['recertification_recovery'] );
		if ( ! $restore_context || ( ! empty( $record['ability_name'] ) && ! hash_equals( $ability_name, (string) $record['ability_name'] ) ) ) return false;
		return MAD4B_SCP_Provider_Behavioral_Recertification::probe_context_allows( 'elementor', $ability_name );
	}

	private function allowed_settings_for_widget( $widget_type ) {
		$policy = array(
			'jet-smart-filters-sorting' => array( 'query_id' ),
			'jet-listing-grid' => array( 'custom_post_types', 'posts_query' ),
		);
		return isset( $policy[ $widget_type ] ) ? $policy[ $widget_type ] : array();
	}

	/**
	 * A JetEngine Listing is a published post_jet-engine document, not a Jet Query.
	 * Elementor may expose the legacy spelling `lisitng_id` as a `jet-query`
	 * control. That UI control type must never be taken as provider identity.
	 * Fail closed unless the exact registered control, target language and
	 * native Listing record are all independently established.
	 */
	private function validate_native_listing_reference( $value, $probe_input ) {
		if ( ! is_array( $probe_input ) || ! isset( $probe_input['post_id'] ) ||
			( ! is_string( $value ) && ! is_int( $value ) ) ||
			! preg_match( '/^[1-9][0-9]{0,9}$/D', (string) $value ) )
			return new WP_Error( 'mad4b_elementor_listing_reference_invalid', 'One positive numeric native Listing ID is required.' );
		$document_id = absint( $probe_input['post_id'] );
		$listing_id = (int) $value;
		if ( $document_id < 1 || $listing_id < 1 || ! function_exists( 'get_post' ) )
			return new WP_Error( 'mad4b_elementor_listing_reference_invalid', 'Native document and Listing IDs are required.' );
		$document = get_post( $document_id );
		$listing = get_post( $listing_id );
		if ( ! $document || ! $listing || 'elementor_library' !== (string) $document->post_type ||
			'jet-engine' !== (string) $listing->post_type || 'publish' !== (string) $listing->post_status )
			return new WP_Error( 'mad4b_elementor_listing_reference_type_mismatch', 'Reference must resolve to a published native JetEngine Listing.' );
		if ( ! class_exists( '\Elementor\Plugin', false ) ||
			! isset( \Elementor\Plugin::$instance->widgets_manager ) )
			return new WP_Error( 'mad4b_elementor_listing_native_control_missing', 'Native Elementor widget controls are not available.' );
		$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( 'jet-listing-grid' );
		if ( ! is_object( $widget ) || ! is_callable( array( $widget, 'get_controls' ) ) ||
			! is_array( $widget->get_controls( 'lisitng_id' ) ) )
			return new WP_Error( 'mad4b_elementor_listing_native_control_missing', 'The exact JetEngine Listing control is not registered.' );
		if ( ! function_exists( 'apply_filters' ) )
			return new WP_Error( 'mad4b_elementor_listing_language_unverified', 'Cannot establish the source and Listing languages.' );
		$document_lang = apply_filters( 'wpml_post_language_details', null, $document_id );
		$listing_lang = apply_filters( 'wpml_post_language_details', null, $listing_id );
		if ( ! is_array( $document_lang ) || ! is_array( $listing_lang ) ||
			empty( $document_lang['language_code'] ) ||
			! hash_equals( (string) $document_lang['language_code'], (string) ( $listing_lang['language_code'] ?? '' ) ) )
			return new WP_Error( 'mad4b_elementor_listing_language_unverified', 'Native Listing must belong to the same verified WPML language as its Elementor template.' );
		return true;
	}

	private function validate_settings_policy( $widget_type, array $settings, array $remove, $probe_input = null ) {
		$allowed = $this->allowed_settings_for_widget( (string) $widget_type );
		if ( 'jet-listing-grid' === (string) $widget_type && array_key_exists( 'lisitng_id', $settings ) ) {
			// No combined setting changes or removal under this typed reference path.
			if ( count( $settings ) !== 1 || $remove )
				return new WP_Error( 'mad4b_elementor_listing_reference_scope_denied', 'Native Listing remapping accepts exactly one set-only control.' );
			$identity = $this->validate_native_listing_reference( $settings['lisitng_id'], $probe_input );
			if ( is_wp_error( $identity ) ) return $identity;
			$allowed[] = 'lisitng_id';
		}
		// The native Heading widget is permitted ONLY within the exact
		// one-use behavioral probe. This does not allow ordinary content
		// mutation after certification, even if the provider becomes ready.
		if ( 'heading' === (string) $widget_type
			&& is_array( $probe_input )
			&& class_exists( 'MAD4B_SCP_Provider_Behavioral_Recertification', false )
			&& MAD4B_SCP_Provider_Behavioral_Recertification::probe_context_allows(
				'elementor', 'elementor/update-widget-settings', $probe_input ) ) {
			$allowed = array( 'title' );
			if ( $remove || count( $settings ) !== 1
				|| ! isset( $settings['title'] ) || ! is_string( $settings['title'] )
				|| strlen( $settings['title'] ) > 256
				|| $settings['title'] !== strip_tags( $settings['title'] ) )
				return new WP_Error( 'mad4b_elementor_heading_probe_policy_denied',
					'Only one bounded plain-text Heading title is eligible during the exact behavioral probe.' );
		}
		if ( empty( $allowed ) ) return new WP_Error( 'mad4b_elementor_widget_policy_denied', 'This widget type is not allowlisted for bounded governed fallback mutation.' );
		$remove = array_values( array_unique( array_map( 'strval', $remove ) ) );
		foreach ( array_keys( $settings ) as $key ) {
			if ( ! is_string( $key ) || ! in_array( $key, $allowed, true ) ) return new WP_Error( 'mad4b_elementor_setting_policy_denied', 'Requested Elementor setting key is not allowlisted for this widget type.' );
			if ( in_array( $key, $remove, true ) ) return new WP_Error( 'mad4b_elementor_setting_conflict', 'The same setting cannot be set and removed in one mutation.' );
			if ( ! $this->safe_setting_value( $settings[ $key ] ) ) return new WP_Error( 'mad4b_elementor_setting_value_denied', 'Elementor setting value exceeds the bounded scalar/list policy.' );
		}
		foreach ( $remove as $key ) if ( ! in_array( $key, $allowed, true ) ) return new WP_Error( 'mad4b_elementor_remove_setting_policy_denied', 'Requested Elementor setting removal is not allowlisted for this widget type.' );
		$json = wp_json_encode( array( 'settings' => $settings, 'remove_settings' => $remove ) );
		if ( false === $json || strlen( $json ) > 65536 ) return new WP_Error( 'mad4b_elementor_settings_payload_too_large', 'Bounded Elementor settings payload exceeds 64 KiB.' );
		return true;
	}

	private function safe_setting_value( $value, $depth = 0 ) {
		if ( $depth > 4 || is_object( $value ) || is_resource( $value ) ) return false;
		if ( is_array( $value ) ) {
			if ( count( $value ) > 100 ) return false;
			foreach ( $value as $item ) if ( ! $this->safe_setting_value( $item, $depth + 1 ) ) return false;
			return true;
		}
		return is_null( $value ) || is_scalar( $value );
	}

	private function widget_target( array $elements, $widget_id, bool $allow_structural_plan = false ) {
		if ( '' === $widget_id || strlen( $widget_id ) > 100 ) return new WP_Error( 'mad4b_elementor_widget_id_invalid', 'Widget ID is invalid.' );
		$matches = array();
		$this->walk_elements( $elements, function ( $element ) use ( &$matches, $widget_id ) {
			if ( isset( $element['id'] ) && (string) $element['id'] === $widget_id ) {
				$matches[] = array(
					'widget_type' => isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '',
                    'el_type' => isset( $element['elType'] ) ? (string) $element['elType'] : '',
					'settings' => isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array(),
				);
			}
		} );
		if ( 1 !== count( $matches ) ) return new WP_Error( 0 === count( $matches ) ? 'mad4b_elementor_widget_missing' : 'mad4b_elementor_widget_not_unique', 'Target widget must exist exactly once within the bounded element tree.' );
		if ( '' === $matches[0]['widget_type'] && ( !$allow_structural_plan || !in_array($matches[0]['el_type'], array('container','section','column'), true) ) ) return new WP_Error( 'mad4b_elementor_widget_type_missing', 'Target element is not a typed Elementor widget.' );
		return $matches[0];
	}

	private function apply_widget_settings( array &$elements, $widget_id, array $settings, array $remove, $depth ) {
		if ( $depth > 50 ) return 0;
		$matches = 0;
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) continue;
			if ( isset( $element['id'] ) && (string) $element['id'] === $widget_id ) {
				++$matches;
				if ( ! isset( $element['settings'] ) || ! is_array( $element['settings'] ) ) $element['settings'] = array();
				foreach ( $settings as $key => $value ) $element['settings'][ $key ] = $value;
				foreach ( $remove as $key ) unset( $element['settings'][ $key ] );
			}
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) $matches += $this->apply_widget_settings( $element['elements'], $widget_id, $settings, $remove, $depth + 1 );
		}
		unset( $element );
		return $matches;
	}

	private function replace_widget_settings( array &$elements, $widget_id, array $settings, $depth ) {
		if ( $depth > 50 ) return 0;
		$matches = 0;
		foreach ( $elements as &$element ) {
			if ( ! is_array( $element ) ) continue;
			if ( isset( $element['id'] ) && (string) $element['id'] === $widget_id ) { ++$matches; $element['settings'] = $settings; }
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) $matches += $this->replace_widget_settings( $element['elements'], $widget_id, $settings, $depth + 1 );
		}
		unset( $element );
		return $matches;
	}

    /** Use the original per-document Elementor CSS owner, never clear another site's Kit or all CSS. */
    private function invalidate_document_css(int $post_id): array {
        $receipt=array('post_id'=>$post_id,'scope'=>'document','state'=>'provider_unavailable',
            'global_clear'=>false,'regeneration_verified'=>false,'browser_verification_required'=>true);
        $class='Elementor\\Core\\Files\\CSS\\Post';
        if(!class_exists($class)) return $receipt;
        try {
            $css=is_callable(array($class,'create'))?$class::create($post_id):new $class($post_id);
            if(!is_object($css)||!is_callable(array($css,'delete'))) return $receipt;
            $path=is_callable(array($css,'get_path'))?$css->get_path():null;
            $deleted=$css->delete();
            $receipt['state']=$deleted===false?'invalidation_failed':'invalidation_requested';
            if(is_string($path)&&$path!=='') {
                clearstatcache(true,$path);
                if($deleted!==false&&!is_file($path)&&!get_post_meta($post_id,'_elementor_css',true))
                    $receipt['state']='invalidated_pending_regeneration';
            }
        } catch(Throwable $e) {$receipt['state']='invalidation_failed';}
        return $receipt;
    }

	private function load_document( $post_id ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		if ( ! get_post( $post_id ) ) return new WP_Error( 'mad4b_elementor_post_missing', 'Post not found.' );
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( ! is_string( $raw ) || '' === $raw ) return new WP_Error( 'mad4b_elementor_data_missing', 'Elementor data is not present for this post.' );
		if ( strlen( $raw ) > 4194304 ) return new WP_Error( 'mad4b_elementor_document_too_large', 'Elementor document exceeds the 4 MiB adapter limit.' );
		$elements = json_decode( $raw, true );
		if ( ! is_array( $elements ) ) return new WP_Error( 'mad4b_elementor_invalid_json', 'Elementor document JSON is invalid.' );
		return array( 'raw' => $raw, 'sha256' => hash( 'sha256', $raw ), 'elements' => $elements );
	}

	private function walk_elements( array $elements, $callback, $depth = 0 ) {
		if ( $depth > 50 ) return;
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) continue;
			call_user_func( $callback, $element );
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) $this->walk_elements( $element['elements'], $callback, $depth + 1 );
		}
	}

	private function validate_elements( array $elements, array &$ids, array &$errors, $depth ) {
		if ( $depth > 50 ) { $errors[] = 'Element tree exceeds maximum depth.'; return; }
		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) { $errors[] = 'Element at index ' . $index . ' is not an object.'; continue; }
			$id = isset( $element['id'] ) ? (string) $element['id'] : '';
			if ( '' === $id ) $errors[] = 'Element is missing an id.';
			elseif ( isset( $ids[ $id ] ) ) $errors[] = 'Duplicate element id: ' . $id;
			else $ids[ $id ] = true;
			if ( count( $ids ) > 5000 ) { $errors[] = 'Element tree exceeds maximum element count.'; return; }
			if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) $this->validate_elements( $element['elements'], $ids, $errors, $depth + 1 );
		}
	}
}
