<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once dirname( __DIR__ ) . '/class-mad4b-scp-resource-registry.php';
require_once dirname( __DIR__ ) . '/class-mad4b-scp-resource-portable-identity.php';
require_once dirname( __DIR__ ) . '/class-mad4b-scp-resource-semantic-identity.php';
require_once dirname( __DIR__ ) . '/class-mad4b-scp-resource-dependency-identity.php';
require_once dirname( __DIR__ ) . '/class-mad4b-scp-dynamic-expression-intelligence.php';
require_once dirname( __DIR__ ) . '/class-mad4b-scp-query-context-qualification.php';
require_once dirname( __DIR__ ) . '/class-mad4b-scp-resource-dependencies.php';
require_once dirname( __DIR__ ) . '/class-mad4b-scp-resource-reference-review.php';
require_once __DIR__ . '/class-mad4b-scp-query-intelligence.php';
require_once __DIR__ . '/class-mad4b-scp-jet-query-native-term-resolver.php';
require_once __DIR__ . '/class-mad4b-scp-jet-query-bounded-transaction.php';
require_once __DIR__ . '/class-mad4b-scp-jet-query-wpdb-transaction-store.php';
require_once __DIR__ . '/class-mad4b-scp-query-executor.php';
require_once __DIR__ . '/class-mad4b-scp-listing-intelligence.php';
require_once __DIR__ . '/class-mad4b-scp-glossary-store-intelligence.php';
require_once __DIR__ . '/class-mad4b-scp-jetengine-settings-intelligence.php';
require_once __DIR__ . '/class-mad4b-scp-jetengine-definition-schema.php';
require_once __DIR__ . '/class-mad4b-scp-jetengine-definition-plan.php';

final class MAD4B_SCP_JetEngine_Adapter extends MAD4B_SCP_Adapter_Base {
	public function id() { return 'jetengine'; }
	public function label() { return 'JetEngine'; }
	public function is_available() { return function_exists( 'jet_engine' ) || class_exists( 'Jet_Engine' ); }
	public function ability_names() { return array( 'read' => array( 'jetengine/status', 'jetengine/get-post-meta', 'jetengine/list-post-meta', 'jetengine/get-cpt-definition', 'jetengine/get-taxonomy-field-state', 'jetengine/get-post-type-field-state', 'jetengine/definition-schema', 'jetengine/definition-validate', 'jetengine/definition-inventory', 'jetengine/definition-read', 'jetengine/definition-plan', 'jetengine/resource-discover', 'jetengine/resource-inventory', 'jetengine/resource-dependencies', 'jetengine/resource-reference-review', 'jetengine/resource-portable-identity', 'jetengine/resource-semantic-identity', 'jetengine/resource-dependency-identity', 'jetengine/dynamic-expression-census', 'jetengine/query-schema', 'jetengine/query-context-qualification', 'jetengine/query-definition-shape', 'jetengine/query-plan', 'jetengine/query-batch-plan', 'jetengine/listing-schema', 'jetengine/listing-definition-shape', 'jetengine/listing-widget-schema', 'jetengine/listing-plan', 'jetengine/glossary-store-schema', 'jetengine/glossary-store-read', 'jetengine/glossary-store-plan', 'jetengine/settings-schema', 'jetengine/settings-plan' ), 'content' => array( 'jetengine/update-post-meta' ), 'admin' => array( 'jetengine/add-taxonomy-text-field', 'jetengine/add-post-type-text-field', 'jetengine/update-existing-query' ) ); }
	public function reversible_contracts() { return array( 'jetengine/update-post-meta' => 'mad4b.rollback.jetengine-post-meta.v1', 'jetengine/update-existing-query' => 'mad4b.rollback.jetengine-query.v1' ); }
	protected function detect_plugin_version() { return defined( 'JET_ENGINE_VERSION' ) ? JET_ENGINE_VERSION : ''; }
	protected function resource_catalog_binding( $method ) {
		// Declare actual handler scope; enum families come from the registered
		// schema, not a duplicate list in the discovery catalog.
		$roles = array(
			'resource_inventory'=>array('inventory','registry'),
			'resource_portable_identity'=>array('portable_identity','registry'),
			'resource_semantic_identity'=>array('semantic_identity','schema_enum'),
			'resource_dependency_identity'=>array('dependency_identity','schema_enum'),
			'glossary_store_read'=>array('definition_read','schema_enum'),
			'glossary_store_plan'=>array('definition_preview','schema_enum'),
		);
		if ( ! is_string( $method ) || ! isset( $roles[$method] ) ) return null;
		return array('contract'=>'mad4b.resource-ability-binding.v1','role'=>$roles[$method][0],
			'family_scope'=>$roles[$method][1],'family_parameter'=>'family');
	}
	public function register_abilities() {
		$this->add_ability( 'jetengine/settings-schema', 'Discover Native Global Settings and Module States', 'settings_schema', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/settings-plan', 'Preview Native Settings or Module State Patch', 'settings_plan', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string', 'enum' => array( 'settings', 'modules' ) ), 'key' => array( 'type' => 'string' ), 'value' => $this->json_value_schema(),
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'schema_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family', 'key', 'value', 'expected_sha256', 'schema_sha256' ) ) );
		$gs_id = array( 'family' => array( 'type' => 'string', 'enum' => array( 'glossary', 'data_store' ) ), 'id' => array( 'type' => 'string', 'pattern' => '^[0-9]+$' ) );
		$this->add_ability( 'jetengine/glossary-store-schema', 'Discover Glossary and Store Definitions', 'glossary_store_schema', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/glossary-store-read', 'Read Glossary or Store Definition Shape', 'glossary_store_read', array( $this, 'can_read_taxonomy_definition' ), $this->schema( $gs_id, array_keys( $gs_id ) ) );
		$this->add_ability( 'jetengine/glossary-store-plan', 'Preview Glossary or Store Definition Patch', 'glossary_store_plan', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array_merge( $gs_id, array(
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'mode' => array( 'type' => 'string', 'enum' => array( 'name', 'option_label', 'option_checked' ) ), 'option_value' => array( 'type' => 'string' ), 'value' => $this->json_value_schema(),
		) ), array( 'family', 'id', 'expected_sha256', 'mode', 'value' ) ) );
		$listing_id = array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$this->add_ability( 'jetengine/listing-schema', 'Discover Native Listing and Component Registries', 'listing_schema', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/listing-definition-shape', 'Inspect Listing and Component Definition Shape', 'listing_definition_shape', array( $this, 'can_read_taxonomy_definition' ), $this->schema( $listing_id, array_keys( $listing_id ) ) );
		$this->add_ability( 'jetengine/listing-widget-schema', 'Discover Registered Listing Widget Controls', 'listing_widget_schema', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array( 'widget_type' => array( 'type' => 'string' ) ), array( 'widget_type' ) ) );
		$this->add_ability( 'jetengine/listing-plan', 'Preview Exact Listing Setting Patch', 'listing_plan', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array_merge( $listing_id, array(
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'scope' => array( 'type' => 'string', 'enum' => array( 'listing', 'page' ) ), 'key' => array( 'type' => 'string' ), 'value' => $this->json_value_schema(),
		) ), array( 'post_id', 'expected_sha256', 'scope', 'key', 'value' ) ) );
		$qid = array( 'query_id' => array( 'type' => 'string', 'pattern' => '^[0-9]+$' ) );
		$this->add_ability( 'jetengine/query-context-qualification', 'Discover Native Query Context Qualification Candidates', 'query_context_qualification', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array() ) );
		$this->add_ability( 'jetengine/query-schema', 'Discover Native Query Editor Controls', 'query_schema', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/query-definition-shape', 'Read Query Definition Shape', 'query_definition_shape', array( $this, 'can_read_taxonomy_definition' ), $this->schema( $qid, array_keys( $qid ) ) );
		$this->add_ability( 'jetengine/query-plan', 'Preview Native Query Control Patch', 'query_plan', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array_merge( $qid, array(
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'schema_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'path' => array( 'type' => 'array', 'minItems' => 2, 'items' => array( 'type' => array( 'string', 'integer' ) ) ), 'value' => $this->json_value_schema(),
		) ), array( 'query_id', 'expected_sha256', 'schema_sha256', 'path', 'value' ) ) );
		$patch = $this->schema( array(
			'path' => array( 'type' => 'array', 'minItems' => 2, 'items' => array( 'type' => array( 'string', 'integer' ) ) ),
			'value' => array( 'type' => array( 'string', 'number', 'integer', 'boolean', 'null' ) ),
		), array( 'path', 'value' ) );
		$this->add_ability( 'jetengine/query-batch-plan', 'Preview Native Query Control Batch', 'query_batch_plan', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array_merge( $qid, array(
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64} 'Update Existing Native Query Local Term', 'update_existing_query',
			array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'query_id' => array( 'type' => 'string', 'pattern' => '^[1-9][0-9]*$' ),
			'expected_args_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,90}$' ),
			'term_slug' => array( 'type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9-]*$' ),
			'language_code' => array( 'type' => 'string', 'pattern' => '^[a-z]{2,3}$' ),
		), array( 'query_id', 'expected_args_sha256', 'taxonomy', 'term_slug', 'language_code' ) ),
		'admin', false, true, true );
		$this->add_ability( 'jetengine/resource-reference-review', 'Review Unresolved Native Resource References', 'resource_reference_review', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'review_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ),
		), array() ) );
		$this->add_ability( 'jetengine/resource-dependencies', 'Inspect Native Resource Dependencies', 'resource_dependencies', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'root' => array( 'type' => 'string' ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'include_diagnostics' => array( 'type' => 'boolean', 'default' => false ),
		), array() ) );
		$this->add_ability( 'jetengine/resource-discover', 'Discover Native Resource Families', 'resource_discover', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/dynamic-expression-census', 'Observe Registered Dynamic Expressions', 'dynamic_expression_census', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/resource-dependency-identity', 'Read Recursive Dependency Identity Candidates', 'resource_dependency_identity', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string', 'enum' => array( 'query', 'glossary', 'relation', 'meta_box' ) ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$this->add_ability( 'jetengine/resource-semantic-identity', 'Read Native Structural Identity Candidates', 'resource_semantic_identity', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string', 'enum' => array( 'query', 'glossary', 'relation', 'meta_box' ) ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$this->add_ability( 'jetengine/resource-portable-identity', 'Read Portable Resource Identity Candidates', 'resource_portable_identity', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string' ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$this->add_ability( 'jetengine/resource-inventory', 'Inventory Native Resource Family', 'resource_inventory', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string' ), 'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
			'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50 ),
			'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$resource = array( 'resource_kind' => array( 'type' => 'string' ), 'resource_id' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,191}$' ) );
		$this->add_ability( 'jetengine/definition-inventory', 'Inventory Native JetEngine Definitions', 'definition_inventory', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/definition-read', 'Read Exact JetEngine Definition', 'definition_read', array( $this, 'can_read_taxonomy_definition' ), $this->schema( $resource, array_keys( $resource ) ) );
		$this->add_ability( 'jetengine/definition-plan', 'Plan JetEngine Field Patch', 'definition_plan', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array_merge( $resource, array(
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'schema_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'field_path' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'minItems' => 1, 'maxItems' => 2 ),
			'settings' => array( 'type' => 'object', 'additionalProperties' => true ),
			'include_preflight' => array( 'type' => 'boolean', 'default' => false ),
		) ), array( 'resource_kind', 'resource_id', 'expected_sha256', 'schema_sha256', 'field_path', 'settings' ) ) );
		$this->add_ability( 'jetengine/definition-schema', 'Discover JetEngine Runtime Definition Schema', 'definition_schema', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/definition-validate', 'Preview JetEngine Field Definition Validation', 'definition_validate', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'schema_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'fields' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'additionalProperties' => true ) ),
		), array( 'schema_sha256', 'fields' ) ) );
		$this->add_ability( 'jetengine/status', 'Get JetEngine Status', 'status', array( 'MAD4B_SCP_Policy', 'can_read' ) );
		$this->add_ability( 'jetengine/get-post-meta', 'Get JetEngine Post Meta', 'get_post_meta_value', array( $this, 'can_read_post' ), $this->schema( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'field' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 191 ) ), array( 'post_id', 'field' ) ) );
		$this->add_ability( 'jetengine/list-post-meta', 'List JetEngine Post Meta', 'list_post_meta', array( $this, 'can_read_post' ), $this->schema( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'prefix' => array( 'type' => 'string', 'maxLength' => 100, 'default' => '' ) ), array( 'post_id' ) ) );
		$this->add_ability( 'jetengine/get-cpt-definition', 'Get JetEngine CPT Definition', 'get_cpt_definition', array( 'MAD4B_SCP_Policy', 'can_read' ), $this->schema( array( 'post_type' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 20 ) ), array( 'post_type' ) ) );
		$this->add_ability( 'jetengine/get-taxonomy-field-state', 'Read JetEngine Taxonomy Field State', 'get_taxonomy_field_state', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,32}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,191}$' ),
		), array( 'taxonomy', 'field' ) ) );
		$this->add_ability( 'jetengine/add-taxonomy-text-field', 'Add Plain Text Field to Existing Taxonomy', 'add_taxonomy_text_field', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,32}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,190}$' ),
			'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 120 ),
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'taxonomy', 'field', 'title', 'expected_sha256' ) ), 'admin', false, true, true );
		$this->add_ability( 'jetengine/get-post-type-field-state', 'Read JetEngine Post Type Field State', 'get_post_type_field_state', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'post_type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,20}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,191}$' ),
		), array( 'post_type', 'field' ) ) );
		$this->add_ability( 'jetengine/add-post-type-text-field', 'Add Plain Text Field to Existing Post Type', 'add_post_type_text_field', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'post_type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,20}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,190}$' ),
			'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 120 ),
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'post_type', 'field', 'title', 'expected_sha256' ) ), 'admin', false, true, true );
		$this->add_ability( 'jetengine/update-post-meta', 'Update JetEngine Post Meta', 'update_post_meta_value', array( $this, 'can_edit_post' ), $this->schema( array(
			'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'field' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 191 ), 'value' => $this->json_value_schema(), 'expected_sha256' => array( 'type' => 'string', 'minLength' => 64, 'maxLength' => 64 ), 'allow_create' => array( 'type' => 'boolean', 'default' => false )
		), array( 'post_id', 'field', 'value' ) ), 'content', false, true, true, 'single_key', array('id_parameter'=>'post_id','key_parameter'=>'field'), array('effect'=>'set','value_parameter'=>'value','expected_value_sha256_parameter'=>'expected_sha256','existence_parameter'=>null,'create_parameter'=>'allow_create','hash_contract'=>'sha256_wp_json_encode_value') );
	}
	public function settings_schema() { return MAD4B_SCP_JetEngine_Settings_Intelligence::discover(); }
	public function settings_plan( $input ) { return MAD4B_SCP_JetEngine_Settings_Intelligence::plan( $input ); }
	public function glossary_store_schema() { return MAD4B_SCP_Glossary_Store_Intelligence::discover(); }
	public function glossary_store_read( $input ) { return MAD4B_SCP_Glossary_Store_Intelligence::read( $input ); }
	public function glossary_store_plan( $input ) { return MAD4B_SCP_Glossary_Store_Intelligence::plan( $input ); }
	public function listing_schema() { return MAD4B_SCP_Listing_Intelligence::discover(); }
	public function listing_definition_shape( $input ) { return MAD4B_SCP_Listing_Intelligence::read( $input ); }
	public function listing_widget_schema( $input ) { return MAD4B_SCP_Listing_Intelligence::widget_schema( $input ); }
	public function listing_plan( $input ) { return MAD4B_SCP_Listing_Intelligence::plan( $input ); }
	public function query_schema() { return MAD4B_SCP_Query_Intelligence::discover(); }
	public function query_definition_shape( $input ) { return MAD4B_SCP_Query_Intelligence::read( $input ); }
	public function query_plan( $input ) { return MAD4B_SCP_Query_Intelligence::plan( $input ); }
	public function query_batch_plan( $input ) { return MAD4B_SCP_Query_Intelligence::plan_batch( $input ); }
	public function update_existing_query( $input ) { return MAD4B_SCP_Query_Executor::update_existing_query( $input ); }
	public function resource_reference_review( $input ) { return MAD4B_SCP_Resource_Reference_Review::inspect( $input ); }
	public function resource_dependencies( $input ) { return MAD4B_SCP_Resource_Dependencies::inspect( $input ); }
	public function resource_discover() { return MAD4B_SCP_Resource_Registry::discover(); }
	public function dynamic_expression_census() { return MAD4B_SCP_Dynamic_Expression_Intelligence::census(); }
	public function query_context_qualification( $input ) { return MAD4B_SCP_Query_Context_Qualification::inventory( $input ); }
	public function resource_dependency_identity( $input ) { return MAD4B_SCP_Resource_Dependency_Identity::inventory( $input ); }
	public function resource_semantic_identity( $input ) { return MAD4B_SCP_Resource_Semantic_Identity::inventory( $input ); }
	public function resource_portable_identity( $input ) { return MAD4B_SCP_Resource_Portable_Identity::inventory( $input ); }
	public function resource_inventory( $input ) { return MAD4B_SCP_Resource_Registry::inventory( $input ); }
	public function definition_inventory() { return MAD4B_SCP_JetEngine_Definition_Plan::inventory(); }
	public function definition_read( $input ) { return MAD4B_SCP_JetEngine_Definition_Plan::read( $input ); }
	public function definition_plan( $input ) { return MAD4B_SCP_JetEngine_Definition_Plan::plan( $input ); }
	public function definition_schema() { return MAD4B_SCP_JetEngine_Definition_Schema::discover(); }
	public function definition_validate( $input ) { return MAD4B_SCP_JetEngine_Definition_Schema::validate( $input ); }
	public function can_read_taxonomy_definition() { return current_user_can( 'manage_options' ); }

	public function get_taxonomy_field_state( $input ) { return $this->definition_field_state( $input, 'taxonomy' ); }
	public function get_post_type_field_state( $input ) { return $this->definition_field_state( $input, 'post_type' ); }
	private function definition_field_state( $input, $kind ) {
		global $wpdb;
		$taxonomy = $input[$kind] ?? '';
		$name = $input['field'] ?? '';
		if ( ! is_string( $taxonomy ) || ! preg_match( '/^[a-z0-9_-]{1,32}$/D', $taxonomy )
			|| ! is_string( $name ) || ! preg_match( '/^[a-z0-9_-]{1,191}$/D', $name ) ) {
			return new WP_Error( 'mad4b_invalid_field_identity', 'An exact taxonomy and field name are required.' );
		}
		if ( ! $this->is_available() || ( 'taxonomy' === $kind ? ! taxonomy_exists( $taxonomy ) : strlen( $taxonomy ) > 20 || ! post_type_exists( $taxonomy ) ) ) return $this->unavailable_error();
		$table = $wpdb->prefix . ( 'taxonomy' === $kind ? 'jet_taxonomies' : 'jet_post_types' );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE slug = %s LIMIT 2", $taxonomy
		), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) !== 1 || $rows[0]['slug'] !== $taxonomy ) {
			return new WP_Error( 'mad4b_taxonomy_identity_unresolved', 'Expected one exact JetEngine taxonomy definition.' );
		}
		$row = $rows[0];
		$fields = maybe_unserialize( $row['meta_fields'] );
		if ( is_string( $fields ) ) $fields = json_decode( $fields, true );
		if ( ! is_array( $fields ) ) return new WP_Error( 'mad4b_invalid_taxonomy_fields', 'Field storage could not be decoded.' );
		$matching = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['name'] ) ) return new WP_Error( 'mad4b_invalid_taxonomy_fields', 'Invalid field definition.' );
			if ( $field['name'] === $name ) $matching[] = $field;
		}
		if ( count( $matching ) > 1 ) return new WP_Error( 'mad4b_ambiguous_taxonomy_field', 'Duplicate field name.' );
		ksort( $row );
		return array( $kind => $taxonomy, 'field' => $name, 'exists' => ! empty( $matching ),
			'definition_sha256' => hash( 'sha256', serialize( $row ) ),
			'field_sha256' => $matching ? hash( 'sha256', serialize( $matching[0] ) ) : null );
	}

	public function add_taxonomy_text_field( $input ) { return $this->add_definition_text_field( $input, 'taxonomy' ); }
	public function add_post_type_text_field( $input ) { return $this->add_definition_text_field( $input, 'post_type' ); }
	private function add_definition_text_field( $input, $kind ) {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_taxonomy_edit_denied', 'Administrator permission required.' );
		$state = $this->definition_field_state( $input, $kind );
		if ( is_wp_error( $state ) ) return $state;
		$name = $state['field'];
		$title = $input['title'] ?? '';
		$expected = $input['expected_sha256'] ?? '';
		if ( ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected )
			|| ! preg_match( '/^[a-z]/', $name ) || $this->is_sensitive_meta_key( $name )
			|| ! is_string( $title ) || trim( $title ) === '' || strlen( $title ) > 120 || sanitize_text_field( $title ) !== $title ) {
			return new WP_Error( 'mad4b_taxonomy_field_input_invalid', 'Invalid plain text field request.' );
		}
		$table = $wpdb->prefix . ( 'taxonomy' === $kind ? 'jet_taxonomies' : 'jet_post_types' );
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
		if ( 'InnoDB' !== $engine || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' )
			|| false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'mad4b_taxonomy_transaction_unavailable', 'Transactional storage required.' );
		$committed = false;
		try {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug=%s LIMIT 2 FOR UPDATE", $state[$kind] ), ARRAY_A );
			if ( count( (array) $rows ) !== 1 || $rows[0]['slug'] !== $state[$kind] ) throw new RuntimeException( 'taxonomy_changed' );
			$row = $rows[0];
			ksort( $row );
			$data = 'taxonomy' === $kind ? jet_engine()->taxonomies->data : jet_engine()->cpt->data;
			$params = $data->get_item_for_edit( (int) $row['id'] );
			if ( ( $params['general_settings']['slug'] ?? null ) !== $row['slug'] || ! is_array( $params['meta_fields'] ?? null ) ) throw new RuntimeException( 'editor_state_invalid' );
			$stored = maybe_unserialize( $row['meta_fields'] );
			if ( is_string( $stored ) ) $stored = json_decode( $stored, true );
			if ( $stored !== $params['meta_fields'] ) throw new RuntimeException( 'editor_fields_outdated' );
			if ( 'post_type' === $kind && ! empty( $params['general_settings']['custom_storage'] ) ) {
				throw new RuntimeException( 'custom_storage_requires_schema_provider' );
			}
			$descriptor = array( 'title'=>$title, 'name'=>$name, 'object_type'=>'field', 'width'=>'100%', 'options'=>array(),
				'repeater-fields'=>array(), 'type'=>'text', 'collapsed'=>false, 'id'=>1, 'isNested'=>false, 'options_source'=>'manual' );
			$ids = array();
			$exists = false;
			foreach ( $params['meta_fields'] as $field ) {
				if ( ! isset( $field['id'], $field['name'] ) || ! ctype_digit( (string) $field['id'] ) || isset( $ids[(int) $field['id']] ) ) throw new RuntimeException( 'ambiguous_editor_identity' );
				$ids[(int) $field['id']] = true;
				if ( $field['name'] !== $name ) continue;
				$shared = $descriptor;
				unset( $shared['id'], $shared['title'], $field['id'], $field['title'] );
				ksort( $field );
				ksort( $shared );
				if ( $exists || $shared !== $field ) throw new RuntimeException( 'field_conflict' );
				$exists = true;
			}
			if ( $exists ) return array( 'changed'=>false, 'state'=>'already_present' );
			if ( ! hash_equals( $expected, hash( 'sha256', serialize( $row ) ) ) ) throw new RuntimeException( 'stale_definition' );
			while ( isset( $ids[$descriptor['id']] ) ) ++$descriptor['id'];
			$params['meta_fields'][] = $descriptor;
			$params['id'] = (int) $row['id'];
			$request = new WP_REST_Request( 'POST', ( 'taxonomy' === $kind ? '/jet-engine/v2/edit-taxonomy/' : '/jet-engine/v2/edit-post-type/' ) . $params['id'] );
			$request->set_body_params( $params );
			$response = rest_do_request( $request );
			if ( $response->is_error() || empty( $response->get_data()['success'] ) ) throw new RuntimeException( 'provider_save_failed' );
			$after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id=%d", $params['id'] ), ARRAY_A );
			if ( ! is_array( $after ) || maybe_unserialize( $after['meta_fields'] ) !== $params['meta_fields'] ) throw new RuntimeException( 'field_readback_mismatch' );
			unset( $after['meta_fields'], $row['meta_fields'] );
			ksort( $after );
			if ( $after !== $row ) throw new RuntimeException( 'taxonomy_settings_changed' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'commit_failed' );
			$committed = true;
			return array( 'changed'=>true, $kind=>$state[$kind], 'field'=>$name );
		} catch ( Throwable $error ) {
			return new WP_Error( 'mad4b_taxonomy_field_save_failed', $error->getMessage() );
		} finally {
			if ( ! $committed ) $wpdb->query( 'ROLLBACK' );
		}
	}

	public function can_read_post( $input ) { $id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; return $id > 0 && current_user_can( 'read_post', $id ); }
	public function can_edit_post( $input ) { $id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; return $id > 0 && current_user_can( 'edit_post', $id ); }
	public function status() {
		$status = parent::status();
		$status['contracts'] = array( 'jet_engine_function' => function_exists( 'jet_engine' ), 'jet_engine_class' => class_exists( 'Jet_Engine' ) );
		$status['write_mode'] = 'explicit_field_policy_plus_sha_lock_plus_reversible_envelope';
		$status['unknown_field_write_default'] = 'deny';
		$status['sensitive_meta_default'] = 'deny_read_write';
		$status['protected_meta_reversible_default'] = 'deny';
		$status['listing_data_bounded_exception'] = array(
			'field' => '_listing_data',
			'existing_only' => true,
			'allowed_change' => 'post_type_only',
			'requires_exact_sha256' => true,
			'reversible' => true,
		);
		$status['meta_create_mode'] = 'admin_plus_explicit_create_policy_plus_field_policy';
		return $status;
	}

	public function content_experience_media_field_candidates( $post_type ) {
		$post_type = sanitize_key( (string) $post_type );
		if ( '' === $post_type || ! post_type_exists( $post_type ) || ! function_exists( 'jet_engine' ) ) return array();
		$engine = jet_engine();
		if ( ! is_object( $engine ) || ! isset( $engine->meta_boxes ) || ! is_object( $engine->meta_boxes ) || ! method_exists( $engine->meta_boxes, 'get_fields_for_context' ) ) return array();
		$fields = $engine->meta_boxes->get_fields_for_context( 'post_type', $post_type );
		if ( ! is_array( $fields ) ) return array();

		$out = array();
		foreach ( array_slice( $fields, 0, 256 ) as $field ) {
			if ( ! is_array( $field ) ) continue;
			$key = isset( $field['name'] ) ? (string) $field['name'] : '';
			$type = isset( $field['type'] ) ? sanitize_key( (string) $field['type'] ) : '';
			$format = isset( $field['value_format'] ) ? sanitize_key( (string) $field['value_format'] ) : '';
			if ( '' === $key || strlen( $key ) > 191 || ! preg_match( '/^[A-Za-z0-9_-]+$/', $key ) || ! in_array( $type, array( 'media', 'gallery' ), true ) ) continue;
			if ( ! in_array( $format, array( 'id', 'url', 'both' ), true ) ) {
				$out[] = array(
					'key' => $key, 'schema_type' => '', 'protected' => 0 === strpos( $key, '_' ),
					'suggested_spec' => array(),
					'evidence' => array(
						'provider_api' => 'jet_engine.meta_boxes.get_fields_for_context',
						'provider_field_type' => $type, 'provider_value_format' => $format,
						'mapping_state' => 'unsupported_or_unknown_value_format',
					),
				);
				continue;
			}
			$is_gallery = 'gallery' === $type;
			$storage = $is_gallery
				? array( 'id' => 'ids', 'url' => 'urls', 'both' => 'id_url_items' )[ $format ]
				: array( 'id' => 'id', 'url' => 'url', 'both' => 'id_url' )[ $format ];
			$out[] = array(
				'key' => $key,
				'schema_type' => $is_gallery ? 'array' : ( 'id' === $format ? 'integer' : ( 'url' === $format ? 'string' : 'array' ) ),
				'protected' => 0 === strpos( $key, '_' ),
				'suggested_spec' => array(
					'kind' => $is_gallery ? 'image_gallery' : 'image_id',
					'storage' => $storage,
					'max_items' => $is_gallery ? MAD4B_SCP_Content_Experience_Profiles::MAX_MEDIA_GALLERY_ITEMS : 1,
				),
				'evidence' => array(
					'provider_api' => 'jet_engine.meta_boxes.get_fields_for_context',
					'provider_field_type' => $type,
					'provider_value_format' => $format,
					'mapping_state' => 'provider_declared',
				),
			);
		}
		return $out;
	}
	private function exact_field_name( $value ) {
		$field = (string) $value;
		if ( '' === $field || strlen( $field ) > 191 || $field !== sanitize_key( $field ) ) return new WP_Error( 'mad4b_jetengine_invalid_field', 'Meta field must already be a canonical WordPress meta key; silent key canonicalization is not allowed.' );
		return $field;
	}
	private function is_sensitive_meta_key( $field ) {
		$sensitive = MAD4B_SCP_Policy::is_sensitive_database_column( (string) $field );
		return (bool) apply_filters( 'mad4b_scp_sensitive_meta_key', $sensitive, 'jetengine', (string) $field );
	}
	private function can_read_sensitive_meta( $field, $post_id ) { return (bool) apply_filters( 'mad4b_scp_allow_sensitive_meta_read', false, 'jetengine', (string) $field, absint( $post_id ), get_current_user_id() ); }
	private function can_write_sensitive_meta( $field, $post_id, $value ) { return (bool) apply_filters( 'mad4b_scp_allow_sensitive_meta_write', false, 'jetengine', (string) $field, absint( $post_id ), $value, get_current_user_id() ); }
	public function get_post_meta_value( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$field = $this->exact_field_name( $input['field'] ); if ( is_wp_error( $field ) ) return $field;
		$id = absint( $input['post_id'] );
		if ( $this->is_sensitive_meta_key( $field ) && ! $this->can_read_sensitive_meta( $field, $id ) ) return new WP_Error( 'mad4b_jetengine_sensitive_meta_read', 'Secret/authentication-like meta is denied by default and requires an explicit site policy override.' );
		if ( 0 === strpos( $field, '_' ) && ! current_user_can( 'manage_options' ) && ! apply_filters( 'mad4b_scp_allow_protected_meta_read', false, 'jetengine', $field, $id ) ) return new WP_Error( 'mad4b_jetengine_protected_meta_read', 'Protected meta reads require administrator permission by default.' );
		$value = get_post_meta( $id, $field, true );
		return array( 'post_id' => $id, 'field' => $field, 'value' => $value, 'sha256' => $this->hash_value( $value ), 'exists' => metadata_exists( 'post', $id, $field ) );
	}
	public function list_post_meta( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$id = absint( $input['post_id'] ); $all = get_post_meta( $id ); $prefix = isset( $input['prefix'] ) ? (string) $input['prefix'] : ''; $items = array(); $omitted_sensitive = 0;
		foreach ( $all as $key => $values ) {
			if ( 0 === strpos( $key, '_' ) ) continue;
			if ( '' !== $prefix && 0 !== strpos( $key, $prefix ) ) continue;
			if ( $this->is_sensitive_meta_key( $key ) && ! $this->can_read_sensitive_meta( $key, $id ) ) { ++$omitted_sensitive; continue; }
			$value = count( $values ) === 1 ? maybe_unserialize( $values[0] ) : array_map( 'maybe_unserialize', $values );
			$items[] = array( 'field' => $key, 'value' => $value, 'sha256' => $this->hash_value( $value ) );
			if ( count( $items ) >= 300 ) break;
		}
		return array( 'post_id' => $id, 'meta' => $items, 'count' => count( $items ), 'omitted_sensitive' => $omitted_sensitive );
	}
	public function get_cpt_definition( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$post_type = sanitize_key( $input['post_type'] ); $object = get_post_type_object( $post_type );
		if ( ! $object ) return new WP_Error( 'mad4b_jetengine_cpt_missing', 'Post type is not registered.' );
		return array( 'post_type' => $post_type, 'label' => $object->label, 'public' => (bool) $object->public, 'hierarchical' => (bool) $object->hierarchical, 'show_in_rest' => (bool) $object->show_in_rest, 'taxonomies' => get_object_taxonomies( $post_type ), 'supports' => get_all_post_type_supports( $post_type ) );
	}
	public function update_post_meta_value( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$id = absint( $input['post_id'] ); $field = $this->validate_write_target( $id, $input );
		if ( is_wp_error( $field ) ) return $field;
		$exists = metadata_exists( 'post', $id, $field ); $current = get_post_meta( $id, $field, true ); $hash = $this->hash_value( $current );
        $context = class_exists('MAD4B_SCP_Reversible_Adapter_Mutations') ? MAD4B_SCP_Reversible_Adapter_Mutations::current_mutation_context() : [];
        $preimage = $context['storage_preimage'] ?? null;
        if (is_array($preimage) && ($preimage['storage']??null)==='jetengine_custom_post_meta') {
            // Keep the original reversible dispatch and field policy boundary.
            if (($context['ability']??null)!=='jetengine/update-post-meta'||($context['adapter_id']??null)!==$this->id()||
                ($context['target_type']??null)!=='jetengine-post-meta'||($context['target_id']??null)!==$id.':'.$field||
                ($context['before_sha256']??null)!==hash('sha256',wp_json_encode(['exists'=>$exists,'value'=>$current],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)))
                return new WP_Error('mad4b_jetengine_native_context_mismatch','Journaled scalar target changed before native write.');
            $result = $this->write_locked_custom_scalar($id,$field,$current,$input,$preimage);
            if(is_wp_error($result))return $result;
        } else {
            $result = update_post_meta( $id, $field, $input['value'] );
        }
		if ( false === $result && $current !== $input['value'] ) return new WP_Error( 'mad4b_jetengine_update_failed', 'Unable to update meta.' );
		$after = $this->single_post_meta_state( $id, $field ); if ( is_wp_error( $after ) ) return $after;
		if ( ! $after['exists'] ) return new WP_Error( 'mad4b_jetengine_update_failed', 'Updated meta is missing in readback.' );
		$new = $after['value']; $new_hash = $this->hash_value( $new );
        if(is_array($preimage)&&($preimage['storage']??null)==='jetengine_custom_post_meta'&&$new!==$input['value'])
            return new WP_Error('mad4b_jetengine_native_postcommit_changed','Committed native scalar changed before final provider readback.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
		MAD4B_SCP_Audit::record( 'jetengine/update-post-meta', array( 'post_id' => $id, 'field' => $field, 'before_sha256' => $hash, 'after_sha256' => $new_hash, 'created' => ! $exists ) );
		return array( 'post_id' => $id, 'field' => $field, 'updated' => true, 'value' => $new, 'sha256' => $new_hash );
	}

    /** Existing journaled text field only. No create, generic SQL or fallback.
     * The caller retains the existing reversible authorization and audit path. */
    private function write_locked_custom_scalar(int $id,string $field,$current,array $input,array $preimage) {
        global $wpdb;
        $value=$input['value']??null;
        if(!current_user_can('manage_options')||!$this->can_edit_post($input)||wp_is_post_revision($id)||
            !is_string($current)||!is_string($value)||strlen($value)>262144||strlen($current)>262144||is_serialized($value)||is_serialized($current)||
            !preg_match('/^[A-Za-z0-9_]{1,64}$/D',$field)||($preimage['storage']??null)!=='jetengine_custom_post_meta')
            return new WP_Error('mad4b_jetengine_native_scalar_unsupported','Journaled native writer requires an existing bounded text field.');
        $validated=$this->validate_write_target($id,$input);
        if(is_wp_error($validated))return $validated;
        if($validated!==$field||$this->hash_value($current)!==strtolower(trim((string)($input['expected_sha256']??'')))||
            wp_unslash($value)!==$value||sanitize_meta($field,$value,'post',get_post_type($id))!==$value)
            return new WP_Error('mad4b_jetengine_native_scalar_normalization','Native scalar write requires exact value and unchanged metadata normalization.');
        require_once dirname(__DIR__).'/class-mad4b-scp-database-transaction-guard.php';
        require_once dirname(__DIR__).'/class-mad4b-scp-resource-registry.php';
        $guard='MAD4B_SCP_Database_Transaction_Guard';$registry='MAD4B_SCP_Resource_Registry';
        $externalCacheBefore=wp_using_ext_object_cache();
        $lifecycle='MAD4B_Cache_Lifecycle_V1';$durable=class_exists($lifecycle,false);$intent=null;
        if($durable&&(!is_callable([$lifecycle,'capture_owned_resource_generation'])||!is_callable([$lifecycle,'persist_owned_custom_object_intent'])||!is_callable([$lifecycle,'recover_object_intents'])))
            return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Active cache lifecycle does not support native transactional delivery.');
        $journaled=!empty(MAD4B_SCP_Reversible_Adapter_Mutations::current_mutation_context());
        $checkpoint=static fn($stage,$lease=null)=>!$journaled||MAD4B_SCP_Reversible_Adapter_Mutations::checkpoint_native_effect($id,$field,$preimage,$stage,$lease);
        $lease=$guard::begin('jetengine_native_scalar',$journaled?['outbox','mutations']:['outbox'],true,'REPEATABLE READ');
        if(is_wp_error($lease))return $lease;
        $closed=false;$target=null;
        $snapshot=['target'=>['post_id'=>$id,'field'=>$field],'state'=>['exists'=>true,'value'=>$current]];
        try {
            $review=MAD4B_SCP_Reversible_Adapter_Mutations::observe_locked_custom_preimage('jetengine/update-post-meta',$snapshot,$preimage,$lease,$target);
            if(($review['state']??null)!=='LOCKED_CUSTOM_PREIMAGE_MATCH'||!is_array($target))
                return new WP_Error('mad4b_jetengine_native_preimage_changed','Journaled native row did not qualify under lock.');
            if($durable){
                $generation=$lifecycle::capture_owned_resource_generation($lease,$id);
                if(!is_array($generation))return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Native resource generation could not be captured.');
            }
            if($current!==$value){
                $table=$target['table'];$mid=$target['meta_id'];
                $affected=$wpdb->query($wpdb->prepare("UPDATE `{$table}` SET `{$field}`=%s WHERE meta_ID=%d AND object_ID=%d AND BINARY `{$field}`=BINARY %s LIMIT 1",$value,$mid,$id,$current));
                if($affected!==1||$wpdb->last_error)return new WP_Error('mad4b_jetengine_native_cas_failed','Native scalar CAS did not update the exact row.');
            }
            $after=$registry::inspect_owned_custom_post_meta(get_post_type($id).':'.$id,$lease,$field,true,['key'=>$field,'value'=>$value],true,$afterTarget);
            $lock=$after['range_lock_observation']??[];
            if(($after['scalar_parity']??null)!==true||($lock['storage_row_identity_sha256']??null)!==$preimage['storage_row_identity_sha256']||
                ($lock['resource_identity_sha256']??null)!==$preimage['resource_identity_sha256']||!is_array($afterTarget)||
                $afterTarget['other_columns_sha256']!==$target['other_columns_sha256']||$afterTarget['owner']!==$target['owner']||
                is_wp_error($guard::observe_owned_transaction($lease)))return new WP_Error('mad4b_jetengine_native_locked_readback_failed','Native scalar readback changed before commit.');
            if($durable&&(!$lifecycle::persist_owned_custom_object_intent($lease,$id,$field,$value,$preimage,$generation,$intent)||!is_array($intent)))
                return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Native cache intent could not be persisted; source transaction must roll back.');
            if(!$checkpoint('native_source_persisted',$lease))return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Native journal checkpoint could not be persisted; source transaction must roll back.');
            $commit=$guard::commit($lease);$closed=true;
            if($commit!==true)return new WP_Error('mad4b_jetengine_native_commit_uncertain','Native transaction commit requires reconciliation.',['database_commit_confirmed'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
        } finally {
            if(!$closed&&$guard::rollback($lease)!==true)return new WP_Error('mad4b_jetengine_native_rollback_uncertain','Native transaction rollback requires reconciliation.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
        }
        // Never publish cache or hook effects before the database commit.
        $postcommitStage='cache';
        try {
            if($durable){
                require_once dirname(__DIR__).'/class-mad4b-scp-object-cache-diagnostics.php';
                $delivery=$externalCacheBefore===wp_using_ext_object_cache()?$lifecycle::recover_object_intents(1,$intent):[];
                if(($delivery['observed_absent']??0)!==1||($delivery['failed']??1)!==0||$externalCacheBefore!==wp_using_ext_object_cache())
                    return new WP_Error('mad4b_jetengine_native_cache_delivery_uncertain','Committed native cache intent requires reconciliation.',['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>false,'native_hooks_delivered'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            }else{
            $target['db']->reset_found_items_cache();
            $customDeleted=wp_cache_delete($target['owner']->get_cache_key($id),'jet_engine_custom_tables');
            $coreDeleted=wp_cache_delete($id,'post_meta');
            $externalCacheAfter=wp_using_ext_object_cache();
            // A local fallback read must never turn an unacknowledged persistent
            // invalidation into a successful mutation. For core cache absence,
            // reuse the reviewed native provider observation (false is ambiguous).
            $customConfirmed=$customDeleted===true;
            if($externalCacheAfter&&!$customConfirmed){
                require_once dirname(__DIR__).'/class-mad4b-scp-object-cache-diagnostics.php';
                $absence=MAD4B_SCP_Object_Cache_Diagnostics::observe_native_custom_post_meta_absence($id,$target['owner']);
                $customConfirmed=($absence['backend_absence_observed']??null)===true;
            }
            $coreConfirmed=$coreDeleted===true;
            if($externalCacheAfter&&!$coreConfirmed){
                require_once dirname(__DIR__).'/class-mad4b-scp-object-cache-diagnostics.php';
                $absence=MAD4B_SCP_Object_Cache_Diagnostics::observe_native_post_meta_absence($id);
                $coreConfirmed=($absence['backend_absence_observed']??null)===true;
            }
            if($externalCacheBefore!==$externalCacheAfter||($externalCacheAfter&&(!$customConfirmed||!$coreConfirmed)))
                return new WP_Error('mad4b_jetengine_native_cache_delivery_uncertain','Database commit succeeded but persistent cache invalidation was not confirmed. Reconcile cache delivery before retry.',[
                    'database_commit_confirmed'=>true,'cache_delivery_confirmed'=>false,'native_hooks_delivered'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            }
            $postcommitStage='hooks';
            if(!$checkpoint('native_cache_confirmed')||!$checkpoint($current!==$value?'native_hooks_entered':'native_hooks_not_required'))
                return new WP_Error('mad4b_jetengine_native_effect_checkpoint_uncertain','Committed native effect checkpoint requires reconciliation.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            if($current!==$value){
                do_action('updated_post_meta',0,$id,$field,$value);
                do_action('updated_postmeta',0,$id,$field,$value);
                if(!$checkpoint('native_hooks_returned'))return new WP_Error('mad4b_jetengine_native_effect_checkpoint_uncertain','Native hooks returned but checkpoint could not be persisted.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            }
            $postcommitStage='readback';
            $read=$registry::observe_native_field_parity($id,$field);
            if(($read['state']??null)==='SCALAR_VALUE_MATCH'&&($read['storage']??null)==='jetengine_custom_post_meta'&&
                ($read['resource_identity_sha256']??null)===$preimage['resource_identity_sha256']&&
                ($read['storage_row_identity_sha256']??null)===$preimage['storage_row_identity_sha256']&&
                ($read['native_state_sha256']??null)===hash('sha256',wp_json_encode(['exists'=>true,'value'=>$value],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)))return true;
        }catch(Throwable $e){
            if($postcommitStage==='cache')return new WP_Error('mad4b_jetengine_native_cache_delivery_uncertain','Committed native cache delivery is unconfirmed.',['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>false,'native_hooks_delivered'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            if($postcommitStage==='hooks')return new WP_Error('mad4b_jetengine_native_hooks_uncertain','Committed native scalar hook delivery is incomplete or uncertain.',['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>true,'native_hooks_delivery_state'=>'entered_unconfirmed','reconciliation_required'=>true,'blind_retry_allowed'=>false]);
        }
        return new WP_Error('mad4b_jetengine_native_postcommit_uncertain','Committed native scalar requires reconciliation after cache/hook readback.', ['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>true,'native_hooks_delivery_state'=>$current===$value?'not_required':'returned','reconciliation_required'=>true,'blind_retry_allowed'=>false]);
    }

	/**
	 * Internal exact-name bounded writer for behavioral recertification.
	 *
	 * The recertification wrapper resolves the method name from the target ability
	 * slug (`jetengine/update-post-meta` -> `update_post_meta`) and calls the
	 * adapter directly only after its own exact approval/candidate/capability
	 * preflight. Keep the public Ability callback above bound to
	 * update_post_meta_value so this method does not create a second MCP surface.
	 */
	public function update_post_meta( $input ) {
		return $this->update_post_meta_value( $input );
	}

	public function capture_reversible_state( $ability_name, array $input ) {
		if ( 'jetengine/update-existing-query' === $ability_name ) {
			if ( ! $this->is_available() ) return $this->unavailable_error();
			return MAD4B_SCP_Query_Executor::capture_query_state( $input );
		}
		if ( 'jetengine/update-post-meta' !== $ability_name ) return parent::capture_reversible_state( $ability_name, $input );
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; $field = $this->validate_write_target( $id, $input );
		if ( is_wp_error( $field ) ) return $field;
		if ( 0 === strpos( $field, '_' ) && '_listing_data' !== $field ) return new WP_Error( 'mad4b_jetengine_protected_meta_not_reversible', 'Protected meta is excluded from the normal reversible JetEngine writer except for the bounded _listing_data contract.' );
		$observed = $this->single_post_meta_state( $id, $field ); if ( is_wp_error( $observed ) ) return $observed;
		$exists = $observed['exists']; $current = $observed['value'];
		if ( '_listing_data' === $field && ! $this->is_known_listing_data_target( $id, $current ) ) return new WP_Error( 'mad4b_jetengine_listing_data_target_invalid', 'The bounded _listing_data contract is limited to known JetEngine Listing posts.' );
		return array( 'target_type' => 'jetengine-post-meta', 'target_id' => $id . ':' . $field, 'target' => array( 'post_id' => $id, 'field' => $field ), 'state' => array( 'exists' => $exists, 'value' => $current ) );
	}
	public function read_reversible_state( $ability_name, array $target ) {
		if ( 'jetengine/update-existing-query' === $ability_name ) {
			if ( ! $this->is_available() ) return $this->unavailable_error();
			return MAD4B_SCP_Query_Executor::read_query_state( $target );
		}
		if ( 'jetengine/update-post-meta' !== $ability_name ) return parent::read_reversible_state( $ability_name, $target );
		$id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0; $field = isset( $target['field'] ) ? $this->exact_field_name( $target['field'] ) : new WP_Error( 'mad4b_jetengine_invalid_field', 'Missing field.' );
		if ( is_wp_error( $field ) ) return $field;
		if ( ! $id || ! get_post( $id ) ) return new WP_Error( 'mad4b_post_missing', 'Post not found for JetEngine readback.' );
		if ( $this->is_sensitive_meta_key( $field ) ) return new WP_Error( 'mad4b_jetengine_reversible_meta_read_denied', 'Sensitive meta cannot participate in reversible JetEngine readback.' );
		$current = get_post_meta( $id, $field, true );
		if ( 0 === strpos( $field, '_' ) && ( '_listing_data' !== $field || ! $this->is_known_listing_data_target( $id, $current ) ) ) return new WP_Error( 'mad4b_jetengine_reversible_meta_read_denied', 'Protected meta is not eligible for reversible readback outside the bounded _listing_data contract.' );
		return $this->single_post_meta_state( $id, $field );
	}
	public function restore_reversible_state( $ability_name, array $target, array $state, array $record ) {
		if ( 'jetengine/update-existing-query' === $ability_name ) {
			if ( ! $this->is_available() ) return $this->unavailable_error();
			return MAD4B_SCP_Query_Executor::restore_query_state( $target, $state, $record );
		}
		if ( 'jetengine/update-post-meta' !== $ability_name ) return parent::restore_reversible_state( $ability_name, $target, $state, $record );
		$id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0; $field = isset( $target['field'] ) ? $this->exact_field_name( $target['field'] ) : new WP_Error( 'mad4b_jetengine_invalid_field', 'Missing field.' );
		if ( is_wp_error( $field ) ) return $field;
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) return new WP_Error( 'mad4b_jetengine_restore_denied', 'Current user cannot restore this post meta.' );
		if ( $this->is_sensitive_meta_key( $field ) ) return new WP_Error( 'mad4b_jetengine_restore_field_denied', 'Sensitive meta is not restorable through the JetEngine adapter contract.' );
		if ( ! array_key_exists( 'exists', $state ) || ! array_key_exists( 'value', $state ) ) return new WP_Error( 'mad4b_jetengine_restore_payload_invalid', 'JetEngine rollback state is incomplete.' );
		if ( 0 === strpos( $field, '_' ) ) {
			if ( '_listing_data' !== $field || empty( $state['exists'] ) || ! $this->is_known_listing_data_target( $id, $state['value'] ) || ! $this->is_safe_listing_data_value( $state['value'] ) ) {
				return new WP_Error( 'mad4b_jetengine_restore_field_denied', 'Protected meta restore is limited to a previously existing, bounded _listing_data state.' );
			}
		}
		return $this->restore_single_post_meta_state( $id, $field, $state );
	}
	private function validate_write_target( $id, array $input ) {
		$field = isset( $input['field'] ) ? $this->exact_field_name( $input['field'] ) : new WP_Error( 'mad4b_jetengine_invalid_field', 'Meta field is required.' );
		if ( is_wp_error( $field ) ) return $field;
		$post = get_post( $id );
		if ( ! $post ) return new WP_Error( 'mad4b_post_missing', 'Post not found.' );
		$value = array_key_exists( 'value', $input ) ? $input['value'] : null;
		if ( $this->is_sensitive_meta_key( $field ) && ! $this->can_write_sensitive_meta( $field, $id, $value ) ) return new WP_Error( 'mad4b_jetengine_sensitive_meta_write', 'Secret/authentication-like meta mutation is denied by default and requires an explicit site policy override.' );

		$observed = $this->single_post_meta_state( $id, $field ); if ( is_wp_error( $observed ) ) return $observed;
		$exists = $observed['exists']; $current = $observed['value'];
		$bounded_listing_data = false;
		if ( '_listing_data' === $field ) {
			$bounded_listing_data = $this->validate_listing_data_write( $id, $input, $exists, $current );
			if ( is_wp_error( $bounded_listing_data ) ) return $bounded_listing_data;
		}

		if ( 0 === strpos( $field, '_' ) && true !== $bounded_listing_data && ! apply_filters( 'mad4b_scp_allow_protected_meta_write', false, 'jetengine', $field, $id ) ) return new WP_Error( 'mad4b_jetengine_protected_meta', 'Protected meta writes are denied by default.' );
		$hash = $this->hash_value( $current );
		if ( $exists ) {
			$expected = isset( $input['expected_sha256'] ) ? strtolower( trim( (string) $input['expected_sha256'] ) ) : '';
			if ( '' === $expected || ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $hash, $expected ) ) return new WP_Error( 'mad4b_jetengine_stale_meta', 'Current meta SHA-256 is required.', array( 'current_sha256' => $hash ) );
		} else {
			if ( empty( $input['allow_create'] ) ) return new WP_Error( 'mad4b_jetengine_create_denied', 'This ability does not create undeclared meta unless explicitly requested.' );
			if ( ! current_user_can( 'manage_options' ) || ! apply_filters( 'mad4b_scp_allow_jetengine_meta_create', false, $field, $id, $value, get_current_user_id() ) ) return new WP_Error( 'mad4b_jetengine_create_policy_denied', 'Creating a new JetEngine/meta field requires administrator permission and an explicit site policy filter.' );
		}
		if ( true !== $bounded_listing_data && ! (bool) apply_filters( 'mad4b_scp_jetengine_field_write_allowed', false, $field, $id, $exists, $value, get_current_user_id() ) ) return new WP_Error( 'mad4b_jetengine_field_policy_denied', 'JetEngine field mutation is denied unless the exact field is explicitly allowlisted by site policy.' );
		return $field;
	}

	private function validate_listing_data_write( $id, array $input, $exists, $current ) {
		if ( ! $exists || ! empty( $input['allow_create'] ) ) return new WP_Error( 'mad4b_jetengine_listing_data_existing_only', 'The bounded _listing_data contract may update an existing value only; create is forbidden.' );
		if ( ! $this->is_known_listing_data_target( $id, $current ) ) return new WP_Error( 'mad4b_jetengine_listing_data_target_invalid', 'The bounded _listing_data contract is limited to known JetEngine Listing posts.' );
		$proposed = isset( $input['value'] ) ? $input['value'] : null;
		if ( ! is_array( $proposed ) || ! $this->is_safe_listing_data_value( $proposed ) ) return new WP_Error( 'mad4b_jetengine_listing_data_value_invalid', '_listing_data must remain a bounded, non-executable array.' );
		if ( ! array_key_exists( 'post_type', $current ) || ! array_key_exists( 'post_type', $proposed ) ) return new WP_Error( 'mad4b_jetengine_listing_data_post_type_missing', 'The bounded _listing_data contract requires an existing post_type field.' );
		$new_post_type = (string) $proposed['post_type'];
		if ( '' === $new_post_type || strlen( $new_post_type ) > 20 || sanitize_key( $new_post_type ) !== $new_post_type || ! post_type_exists( $new_post_type ) ) return new WP_Error( 'mad4b_jetengine_listing_data_post_type_invalid', 'The requested listing post_type must be an already registered canonical post type.' );
		$expected = $current;
		$expected['post_type'] = $new_post_type;
		if ( $expected != $proposed ) return new WP_Error( 'mad4b_jetengine_listing_data_scope_denied', 'The bounded _listing_data contract may change post_type only and must preserve every other field.' );
		return true;
	}

	private function is_known_listing_data_target( $id, $value ) {
		$post = get_post( absint( $id ) );
		if ( ! $post || 'jet-engine' !== (string) $post->post_type ) return false;
		if ( ! metadata_exists( 'post', absint( $id ), '_listing_data' ) || ! is_array( $value ) ) return false;
		return array_key_exists( 'post_type', $value );
	}

	private function is_safe_listing_data_value( $value, $depth = 0, &$count = 0 ) {
		if ( $depth > 8 || $count > 256 ) return false;
		++$count;
		if ( is_object( $value ) || is_resource( $value ) ) return false;
		if ( is_string( $value ) ) {
			if ( strlen( $value ) > 4096 ) return false;
			if ( false !== stripos( $value, '<?php' ) || preg_match( '/(?:^|;)O:\\d+:"/i', $value ) ) return false;
			return true;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( is_string( $key ) && strlen( $key ) > 191 ) return false;
				if ( ! $this->is_safe_listing_data_value( $item, $depth + 1, $count ) ) return false;
			}
			return true;
		}
		return is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_float( $value );
	}
}
 ), 'schema_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64} 'Update Existing Native Query Local Term', 'update_existing_query',
			array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'query_id' => array( 'type' => 'string', 'pattern' => '^[1-9][0-9]*$' ),
			'expected_args_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,90}$' ),
			'term_slug' => array( 'type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9-]*$' ),
			'language_code' => array( 'type' => 'string', 'pattern' => '^[a-z]{2,3}$' ),
		), array( 'query_id', 'expected_args_sha256', 'taxonomy', 'term_slug', 'language_code' ) ),
		'admin', false, true, true );
		$this->add_ability( 'jetengine/resource-reference-review', 'Review Unresolved Native Resource References', 'resource_reference_review', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'review_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ),
		), array() ) );
		$this->add_ability( 'jetengine/resource-dependencies', 'Inspect Native Resource Dependencies', 'resource_dependencies', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'root' => array( 'type' => 'string' ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'include_diagnostics' => array( 'type' => 'boolean', 'default' => false ),
		), array() ) );
		$this->add_ability( 'jetengine/resource-discover', 'Discover Native Resource Families', 'resource_discover', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/dynamic-expression-census', 'Observe Registered Dynamic Expressions', 'dynamic_expression_census', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/resource-dependency-identity', 'Read Recursive Dependency Identity Candidates', 'resource_dependency_identity', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string', 'enum' => array( 'query', 'glossary', 'relation', 'meta_box' ) ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$this->add_ability( 'jetengine/resource-semantic-identity', 'Read Native Structural Identity Candidates', 'resource_semantic_identity', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string', 'enum' => array( 'query', 'glossary', 'relation', 'meta_box' ) ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$this->add_ability( 'jetengine/resource-portable-identity', 'Read Portable Resource Identity Candidates', 'resource_portable_identity', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string' ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$this->add_ability( 'jetengine/resource-inventory', 'Inventory Native Resource Family', 'resource_inventory', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string' ), 'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
			'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50 ),
			'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$resource = array( 'resource_kind' => array( 'type' => 'string' ), 'resource_id' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,191}$' ) );
		$this->add_ability( 'jetengine/definition-inventory', 'Inventory Native JetEngine Definitions', 'definition_inventory', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/definition-read', 'Read Exact JetEngine Definition', 'definition_read', array( $this, 'can_read_taxonomy_definition' ), $this->schema( $resource, array_keys( $resource ) ) );
		$this->add_ability( 'jetengine/definition-plan', 'Plan JetEngine Field Patch', 'definition_plan', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array_merge( $resource, array(
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'schema_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'field_path' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'minItems' => 1, 'maxItems' => 2 ),
			'settings' => array( 'type' => 'object', 'additionalProperties' => true ),
			'include_preflight' => array( 'type' => 'boolean', 'default' => false ),
		) ), array( 'resource_kind', 'resource_id', 'expected_sha256', 'schema_sha256', 'field_path', 'settings' ) ) );
		$this->add_ability( 'jetengine/definition-schema', 'Discover JetEngine Runtime Definition Schema', 'definition_schema', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/definition-validate', 'Preview JetEngine Field Definition Validation', 'definition_validate', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'schema_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'fields' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'additionalProperties' => true ) ),
		), array( 'schema_sha256', 'fields' ) ) );
		$this->add_ability( 'jetengine/status', 'Get JetEngine Status', 'status', array( 'MAD4B_SCP_Policy', 'can_read' ) );
		$this->add_ability( 'jetengine/get-post-meta', 'Get JetEngine Post Meta', 'get_post_meta_value', array( $this, 'can_read_post' ), $this->schema( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'field' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 191 ) ), array( 'post_id', 'field' ) ) );
		$this->add_ability( 'jetengine/list-post-meta', 'List JetEngine Post Meta', 'list_post_meta', array( $this, 'can_read_post' ), $this->schema( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'prefix' => array( 'type' => 'string', 'maxLength' => 100, 'default' => '' ) ), array( 'post_id' ) ) );
		$this->add_ability( 'jetengine/get-cpt-definition', 'Get JetEngine CPT Definition', 'get_cpt_definition', array( 'MAD4B_SCP_Policy', 'can_read' ), $this->schema( array( 'post_type' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 20 ) ), array( 'post_type' ) ) );
		$this->add_ability( 'jetengine/get-taxonomy-field-state', 'Read JetEngine Taxonomy Field State', 'get_taxonomy_field_state', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,32}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,191}$' ),
		), array( 'taxonomy', 'field' ) ) );
		$this->add_ability( 'jetengine/add-taxonomy-text-field', 'Add Plain Text Field to Existing Taxonomy', 'add_taxonomy_text_field', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,32}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,190}$' ),
			'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 120 ),
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'taxonomy', 'field', 'title', 'expected_sha256' ) ), 'admin', false, true, true );
		$this->add_ability( 'jetengine/get-post-type-field-state', 'Read JetEngine Post Type Field State', 'get_post_type_field_state', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'post_type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,20}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,191}$' ),
		), array( 'post_type', 'field' ) ) );
		$this->add_ability( 'jetengine/add-post-type-text-field', 'Add Plain Text Field to Existing Post Type', 'add_post_type_text_field', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'post_type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,20}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,190}$' ),
			'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 120 ),
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'post_type', 'field', 'title', 'expected_sha256' ) ), 'admin', false, true, true );
		$this->add_ability( 'jetengine/update-post-meta', 'Update JetEngine Post Meta', 'update_post_meta_value', array( $this, 'can_edit_post' ), $this->schema( array(
			'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'field' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 191 ), 'value' => $this->json_value_schema(), 'expected_sha256' => array( 'type' => 'string', 'minLength' => 64, 'maxLength' => 64 ), 'allow_create' => array( 'type' => 'boolean', 'default' => false )
		), array( 'post_id', 'field', 'value' ) ), 'content', false, true, true, 'single_key', array('id_parameter'=>'post_id','key_parameter'=>'field'), array('effect'=>'set','value_parameter'=>'value','expected_value_sha256_parameter'=>'expected_sha256','existence_parameter'=>null,'create_parameter'=>'allow_create','hash_contract'=>'sha256_wp_json_encode_value') );
	}
	public function settings_schema() { return MAD4B_SCP_JetEngine_Settings_Intelligence::discover(); }
	public function settings_plan( $input ) { return MAD4B_SCP_JetEngine_Settings_Intelligence::plan( $input ); }
	public function glossary_store_schema() { return MAD4B_SCP_Glossary_Store_Intelligence::discover(); }
	public function glossary_store_read( $input ) { return MAD4B_SCP_Glossary_Store_Intelligence::read( $input ); }
	public function glossary_store_plan( $input ) { return MAD4B_SCP_Glossary_Store_Intelligence::plan( $input ); }
	public function listing_schema() { return MAD4B_SCP_Listing_Intelligence::discover(); }
	public function listing_definition_shape( $input ) { return MAD4B_SCP_Listing_Intelligence::read( $input ); }
	public function listing_widget_schema( $input ) { return MAD4B_SCP_Listing_Intelligence::widget_schema( $input ); }
	public function listing_plan( $input ) { return MAD4B_SCP_Listing_Intelligence::plan( $input ); }
	public function query_schema() { return MAD4B_SCP_Query_Intelligence::discover(); }
	public function query_definition_shape( $input ) { return MAD4B_SCP_Query_Intelligence::read( $input ); }
	public function query_plan( $input ) { return MAD4B_SCP_Query_Intelligence::plan( $input ); }
	public function update_existing_query( $input ) { return MAD4B_SCP_Query_Executor::update_existing_query( $input ); }
	public function resource_reference_review( $input ) { return MAD4B_SCP_Resource_Reference_Review::inspect( $input ); }
	public function resource_dependencies( $input ) { return MAD4B_SCP_Resource_Dependencies::inspect( $input ); }
	public function resource_discover() { return MAD4B_SCP_Resource_Registry::discover(); }
	public function dynamic_expression_census() { return MAD4B_SCP_Dynamic_Expression_Intelligence::census(); }
	public function query_context_qualification( $input ) { return MAD4B_SCP_Query_Context_Qualification::inventory( $input ); }
	public function resource_dependency_identity( $input ) { return MAD4B_SCP_Resource_Dependency_Identity::inventory( $input ); }
	public function resource_semantic_identity( $input ) { return MAD4B_SCP_Resource_Semantic_Identity::inventory( $input ); }
	public function resource_portable_identity( $input ) { return MAD4B_SCP_Resource_Portable_Identity::inventory( $input ); }
	public function resource_inventory( $input ) { return MAD4B_SCP_Resource_Registry::inventory( $input ); }
	public function definition_inventory() { return MAD4B_SCP_JetEngine_Definition_Plan::inventory(); }
	public function definition_read( $input ) { return MAD4B_SCP_JetEngine_Definition_Plan::read( $input ); }
	public function definition_plan( $input ) { return MAD4B_SCP_JetEngine_Definition_Plan::plan( $input ); }
	public function definition_schema() { return MAD4B_SCP_JetEngine_Definition_Schema::discover(); }
	public function definition_validate( $input ) { return MAD4B_SCP_JetEngine_Definition_Schema::validate( $input ); }
	public function can_read_taxonomy_definition() { return current_user_can( 'manage_options' ); }

	public function get_taxonomy_field_state( $input ) { return $this->definition_field_state( $input, 'taxonomy' ); }
	public function get_post_type_field_state( $input ) { return $this->definition_field_state( $input, 'post_type' ); }
	private function definition_field_state( $input, $kind ) {
		global $wpdb;
		$taxonomy = $input[$kind] ?? '';
		$name = $input['field'] ?? '';
		if ( ! is_string( $taxonomy ) || ! preg_match( '/^[a-z0-9_-]{1,32}$/D', $taxonomy )
			|| ! is_string( $name ) || ! preg_match( '/^[a-z0-9_-]{1,191}$/D', $name ) ) {
			return new WP_Error( 'mad4b_invalid_field_identity', 'An exact taxonomy and field name are required.' );
		}
		if ( ! $this->is_available() || ( 'taxonomy' === $kind ? ! taxonomy_exists( $taxonomy ) : strlen( $taxonomy ) > 20 || ! post_type_exists( $taxonomy ) ) ) return $this->unavailable_error();
		$table = $wpdb->prefix . ( 'taxonomy' === $kind ? 'jet_taxonomies' : 'jet_post_types' );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE slug = %s LIMIT 2", $taxonomy
		), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) !== 1 || $rows[0]['slug'] !== $taxonomy ) {
			return new WP_Error( 'mad4b_taxonomy_identity_unresolved', 'Expected one exact JetEngine taxonomy definition.' );
		}
		$row = $rows[0];
		$fields = maybe_unserialize( $row['meta_fields'] );
		if ( is_string( $fields ) ) $fields = json_decode( $fields, true );
		if ( ! is_array( $fields ) ) return new WP_Error( 'mad4b_invalid_taxonomy_fields', 'Field storage could not be decoded.' );
		$matching = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['name'] ) ) return new WP_Error( 'mad4b_invalid_taxonomy_fields', 'Invalid field definition.' );
			if ( $field['name'] === $name ) $matching[] = $field;
		}
		if ( count( $matching ) > 1 ) return new WP_Error( 'mad4b_ambiguous_taxonomy_field', 'Duplicate field name.' );
		ksort( $row );
		return array( $kind => $taxonomy, 'field' => $name, 'exists' => ! empty( $matching ),
			'definition_sha256' => hash( 'sha256', serialize( $row ) ),
			'field_sha256' => $matching ? hash( 'sha256', serialize( $matching[0] ) ) : null );
	}

	public function add_taxonomy_text_field( $input ) { return $this->add_definition_text_field( $input, 'taxonomy' ); }
	public function add_post_type_text_field( $input ) { return $this->add_definition_text_field( $input, 'post_type' ); }
	private function add_definition_text_field( $input, $kind ) {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_taxonomy_edit_denied', 'Administrator permission required.' );
		$state = $this->definition_field_state( $input, $kind );
		if ( is_wp_error( $state ) ) return $state;
		$name = $state['field'];
		$title = $input['title'] ?? '';
		$expected = $input['expected_sha256'] ?? '';
		if ( ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected )
			|| ! preg_match( '/^[a-z]/', $name ) || $this->is_sensitive_meta_key( $name )
			|| ! is_string( $title ) || trim( $title ) === '' || strlen( $title ) > 120 || sanitize_text_field( $title ) !== $title ) {
			return new WP_Error( 'mad4b_taxonomy_field_input_invalid', 'Invalid plain text field request.' );
		}
		$table = $wpdb->prefix . ( 'taxonomy' === $kind ? 'jet_taxonomies' : 'jet_post_types' );
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
		if ( 'InnoDB' !== $engine || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' )
			|| false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'mad4b_taxonomy_transaction_unavailable', 'Transactional storage required.' );
		$committed = false;
		try {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug=%s LIMIT 2 FOR UPDATE", $state[$kind] ), ARRAY_A );
			if ( count( (array) $rows ) !== 1 || $rows[0]['slug'] !== $state[$kind] ) throw new RuntimeException( 'taxonomy_changed' );
			$row = $rows[0];
			ksort( $row );
			$data = 'taxonomy' === $kind ? jet_engine()->taxonomies->data : jet_engine()->cpt->data;
			$params = $data->get_item_for_edit( (int) $row['id'] );
			if ( ( $params['general_settings']['slug'] ?? null ) !== $row['slug'] || ! is_array( $params['meta_fields'] ?? null ) ) throw new RuntimeException( 'editor_state_invalid' );
			$stored = maybe_unserialize( $row['meta_fields'] );
			if ( is_string( $stored ) ) $stored = json_decode( $stored, true );
			if ( $stored !== $params['meta_fields'] ) throw new RuntimeException( 'editor_fields_outdated' );
			if ( 'post_type' === $kind && ! empty( $params['general_settings']['custom_storage'] ) ) {
				throw new RuntimeException( 'custom_storage_requires_schema_provider' );
			}
			$descriptor = array( 'title'=>$title, 'name'=>$name, 'object_type'=>'field', 'width'=>'100%', 'options'=>array(),
				'repeater-fields'=>array(), 'type'=>'text', 'collapsed'=>false, 'id'=>1, 'isNested'=>false, 'options_source'=>'manual' );
			$ids = array();
			$exists = false;
			foreach ( $params['meta_fields'] as $field ) {
				if ( ! isset( $field['id'], $field['name'] ) || ! ctype_digit( (string) $field['id'] ) || isset( $ids[(int) $field['id']] ) ) throw new RuntimeException( 'ambiguous_editor_identity' );
				$ids[(int) $field['id']] = true;
				if ( $field['name'] !== $name ) continue;
				$shared = $descriptor;
				unset( $shared['id'], $shared['title'], $field['id'], $field['title'] );
				ksort( $field );
				ksort( $shared );
				if ( $exists || $shared !== $field ) throw new RuntimeException( 'field_conflict' );
				$exists = true;
			}
			if ( $exists ) return array( 'changed'=>false, 'state'=>'already_present' );
			if ( ! hash_equals( $expected, hash( 'sha256', serialize( $row ) ) ) ) throw new RuntimeException( 'stale_definition' );
			while ( isset( $ids[$descriptor['id']] ) ) ++$descriptor['id'];
			$params['meta_fields'][] = $descriptor;
			$params['id'] = (int) $row['id'];
			$request = new WP_REST_Request( 'POST', ( 'taxonomy' === $kind ? '/jet-engine/v2/edit-taxonomy/' : '/jet-engine/v2/edit-post-type/' ) . $params['id'] );
			$request->set_body_params( $params );
			$response = rest_do_request( $request );
			if ( $response->is_error() || empty( $response->get_data()['success'] ) ) throw new RuntimeException( 'provider_save_failed' );
			$after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id=%d", $params['id'] ), ARRAY_A );
			if ( ! is_array( $after ) || maybe_unserialize( $after['meta_fields'] ) !== $params['meta_fields'] ) throw new RuntimeException( 'field_readback_mismatch' );
			unset( $after['meta_fields'], $row['meta_fields'] );
			ksort( $after );
			if ( $after !== $row ) throw new RuntimeException( 'taxonomy_settings_changed' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'commit_failed' );
			$committed = true;
			return array( 'changed'=>true, $kind=>$state[$kind], 'field'=>$name );
		} catch ( Throwable $error ) {
			return new WP_Error( 'mad4b_taxonomy_field_save_failed', $error->getMessage() );
		} finally {
			if ( ! $committed ) $wpdb->query( 'ROLLBACK' );
		}
	}

	public function can_read_post( $input ) { $id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; return $id > 0 && current_user_can( 'read_post', $id ); }
	public function can_edit_post( $input ) { $id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; return $id > 0 && current_user_can( 'edit_post', $id ); }
	public function status() {
		$status = parent::status();
		$status['contracts'] = array( 'jet_engine_function' => function_exists( 'jet_engine' ), 'jet_engine_class' => class_exists( 'Jet_Engine' ) );
		$status['write_mode'] = 'explicit_field_policy_plus_sha_lock_plus_reversible_envelope';
		$status['unknown_field_write_default'] = 'deny';
		$status['sensitive_meta_default'] = 'deny_read_write';
		$status['protected_meta_reversible_default'] = 'deny';
		$status['listing_data_bounded_exception'] = array(
			'field' => '_listing_data',
			'existing_only' => true,
			'allowed_change' => 'post_type_only',
			'requires_exact_sha256' => true,
			'reversible' => true,
		);
		$status['meta_create_mode'] = 'admin_plus_explicit_create_policy_plus_field_policy';
		return $status;
	}

	public function content_experience_media_field_candidates( $post_type ) {
		$post_type = sanitize_key( (string) $post_type );
		if ( '' === $post_type || ! post_type_exists( $post_type ) || ! function_exists( 'jet_engine' ) ) return array();
		$engine = jet_engine();
		if ( ! is_object( $engine ) || ! isset( $engine->meta_boxes ) || ! is_object( $engine->meta_boxes ) || ! method_exists( $engine->meta_boxes, 'get_fields_for_context' ) ) return array();
		$fields = $engine->meta_boxes->get_fields_for_context( 'post_type', $post_type );
		if ( ! is_array( $fields ) ) return array();

		$out = array();
		foreach ( array_slice( $fields, 0, 256 ) as $field ) {
			if ( ! is_array( $field ) ) continue;
			$key = isset( $field['name'] ) ? (string) $field['name'] : '';
			$type = isset( $field['type'] ) ? sanitize_key( (string) $field['type'] ) : '';
			$format = isset( $field['value_format'] ) ? sanitize_key( (string) $field['value_format'] ) : '';
			if ( '' === $key || strlen( $key ) > 191 || ! preg_match( '/^[A-Za-z0-9_-]+$/', $key ) || ! in_array( $type, array( 'media', 'gallery' ), true ) ) continue;
			if ( ! in_array( $format, array( 'id', 'url', 'both' ), true ) ) {
				$out[] = array(
					'key' => $key, 'schema_type' => '', 'protected' => 0 === strpos( $key, '_' ),
					'suggested_spec' => array(),
					'evidence' => array(
						'provider_api' => 'jet_engine.meta_boxes.get_fields_for_context',
						'provider_field_type' => $type, 'provider_value_format' => $format,
						'mapping_state' => 'unsupported_or_unknown_value_format',
					),
				);
				continue;
			}
			$is_gallery = 'gallery' === $type;
			$storage = $is_gallery
				? array( 'id' => 'ids', 'url' => 'urls', 'both' => 'id_url_items' )[ $format ]
				: array( 'id' => 'id', 'url' => 'url', 'both' => 'id_url' )[ $format ];
			$out[] = array(
				'key' => $key,
				'schema_type' => $is_gallery ? 'array' : ( 'id' === $format ? 'integer' : ( 'url' === $format ? 'string' : 'array' ) ),
				'protected' => 0 === strpos( $key, '_' ),
				'suggested_spec' => array(
					'kind' => $is_gallery ? 'image_gallery' : 'image_id',
					'storage' => $storage,
					'max_items' => $is_gallery ? MAD4B_SCP_Content_Experience_Profiles::MAX_MEDIA_GALLERY_ITEMS : 1,
				),
				'evidence' => array(
					'provider_api' => 'jet_engine.meta_boxes.get_fields_for_context',
					'provider_field_type' => $type,
					'provider_value_format' => $format,
					'mapping_state' => 'provider_declared',
				),
			);
		}
		return $out;
	}
	private function exact_field_name( $value ) {
		$field = (string) $value;
		if ( '' === $field || strlen( $field ) > 191 || $field !== sanitize_key( $field ) ) return new WP_Error( 'mad4b_jetengine_invalid_field', 'Meta field must already be a canonical WordPress meta key; silent key canonicalization is not allowed.' );
		return $field;
	}
	private function is_sensitive_meta_key( $field ) {
		$sensitive = MAD4B_SCP_Policy::is_sensitive_database_column( (string) $field );
		return (bool) apply_filters( 'mad4b_scp_sensitive_meta_key', $sensitive, 'jetengine', (string) $field );
	}
	private function can_read_sensitive_meta( $field, $post_id ) { return (bool) apply_filters( 'mad4b_scp_allow_sensitive_meta_read', false, 'jetengine', (string) $field, absint( $post_id ), get_current_user_id() ); }
	private function can_write_sensitive_meta( $field, $post_id, $value ) { return (bool) apply_filters( 'mad4b_scp_allow_sensitive_meta_write', false, 'jetengine', (string) $field, absint( $post_id ), $value, get_current_user_id() ); }
	public function get_post_meta_value( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$field = $this->exact_field_name( $input['field'] ); if ( is_wp_error( $field ) ) return $field;
		$id = absint( $input['post_id'] );
		if ( $this->is_sensitive_meta_key( $field ) && ! $this->can_read_sensitive_meta( $field, $id ) ) return new WP_Error( 'mad4b_jetengine_sensitive_meta_read', 'Secret/authentication-like meta is denied by default and requires an explicit site policy override.' );
		if ( 0 === strpos( $field, '_' ) && ! current_user_can( 'manage_options' ) && ! apply_filters( 'mad4b_scp_allow_protected_meta_read', false, 'jetengine', $field, $id ) ) return new WP_Error( 'mad4b_jetengine_protected_meta_read', 'Protected meta reads require administrator permission by default.' );
		$value = get_post_meta( $id, $field, true );
		return array( 'post_id' => $id, 'field' => $field, 'value' => $value, 'sha256' => $this->hash_value( $value ), 'exists' => metadata_exists( 'post', $id, $field ) );
	}
	public function list_post_meta( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$id = absint( $input['post_id'] ); $all = get_post_meta( $id ); $prefix = isset( $input['prefix'] ) ? (string) $input['prefix'] : ''; $items = array(); $omitted_sensitive = 0;
		foreach ( $all as $key => $values ) {
			if ( 0 === strpos( $key, '_' ) ) continue;
			if ( '' !== $prefix && 0 !== strpos( $key, $prefix ) ) continue;
			if ( $this->is_sensitive_meta_key( $key ) && ! $this->can_read_sensitive_meta( $key, $id ) ) { ++$omitted_sensitive; continue; }
			$value = count( $values ) === 1 ? maybe_unserialize( $values[0] ) : array_map( 'maybe_unserialize', $values );
			$items[] = array( 'field' => $key, 'value' => $value, 'sha256' => $this->hash_value( $value ) );
			if ( count( $items ) >= 300 ) break;
		}
		return array( 'post_id' => $id, 'meta' => $items, 'count' => count( $items ), 'omitted_sensitive' => $omitted_sensitive );
	}
	public function get_cpt_definition( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$post_type = sanitize_key( $input['post_type'] ); $object = get_post_type_object( $post_type );
		if ( ! $object ) return new WP_Error( 'mad4b_jetengine_cpt_missing', 'Post type is not registered.' );
		return array( 'post_type' => $post_type, 'label' => $object->label, 'public' => (bool) $object->public, 'hierarchical' => (bool) $object->hierarchical, 'show_in_rest' => (bool) $object->show_in_rest, 'taxonomies' => get_object_taxonomies( $post_type ), 'supports' => get_all_post_type_supports( $post_type ) );
	}
	public function update_post_meta_value( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$id = absint( $input['post_id'] ); $field = $this->validate_write_target( $id, $input );
		if ( is_wp_error( $field ) ) return $field;
		$exists = metadata_exists( 'post', $id, $field ); $current = get_post_meta( $id, $field, true ); $hash = $this->hash_value( $current );
        $context = class_exists('MAD4B_SCP_Reversible_Adapter_Mutations') ? MAD4B_SCP_Reversible_Adapter_Mutations::current_mutation_context() : [];
        $preimage = $context['storage_preimage'] ?? null;
        if (is_array($preimage) && ($preimage['storage']??null)==='jetengine_custom_post_meta') {
            // Keep the original reversible dispatch and field policy boundary.
            if (($context['ability']??null)!=='jetengine/update-post-meta'||($context['adapter_id']??null)!==$this->id()||
                ($context['target_type']??null)!=='jetengine-post-meta'||($context['target_id']??null)!==$id.':'.$field||
                ($context['before_sha256']??null)!==hash('sha256',wp_json_encode(['exists'=>$exists,'value'=>$current],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)))
                return new WP_Error('mad4b_jetengine_native_context_mismatch','Journaled scalar target changed before native write.');
            $result = $this->write_locked_custom_scalar($id,$field,$current,$input,$preimage);
            if(is_wp_error($result))return $result;
        } else {
            $result = update_post_meta( $id, $field, $input['value'] );
        }
		if ( false === $result && $current !== $input['value'] ) return new WP_Error( 'mad4b_jetengine_update_failed', 'Unable to update meta.' );
		$after = $this->single_post_meta_state( $id, $field ); if ( is_wp_error( $after ) ) return $after;
		if ( ! $after['exists'] ) return new WP_Error( 'mad4b_jetengine_update_failed', 'Updated meta is missing in readback.' );
		$new = $after['value']; $new_hash = $this->hash_value( $new );
        if(is_array($preimage)&&($preimage['storage']??null)==='jetengine_custom_post_meta'&&$new!==$input['value'])
            return new WP_Error('mad4b_jetengine_native_postcommit_changed','Committed native scalar changed before final provider readback.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
		MAD4B_SCP_Audit::record( 'jetengine/update-post-meta', array( 'post_id' => $id, 'field' => $field, 'before_sha256' => $hash, 'after_sha256' => $new_hash, 'created' => ! $exists ) );
		return array( 'post_id' => $id, 'field' => $field, 'updated' => true, 'value' => $new, 'sha256' => $new_hash );
	}

    /** Existing journaled text field only. No create, generic SQL or fallback.
     * The caller retains the existing reversible authorization and audit path. */
    private function write_locked_custom_scalar(int $id,string $field,$current,array $input,array $preimage) {
        global $wpdb;
        $value=$input['value']??null;
        if(!current_user_can('manage_options')||!$this->can_edit_post($input)||wp_is_post_revision($id)||
            !is_string($current)||!is_string($value)||strlen($value)>262144||strlen($current)>262144||is_serialized($value)||is_serialized($current)||
            !preg_match('/^[A-Za-z0-9_]{1,64}$/D',$field)||($preimage['storage']??null)!=='jetengine_custom_post_meta')
            return new WP_Error('mad4b_jetengine_native_scalar_unsupported','Journaled native writer requires an existing bounded text field.');
        $validated=$this->validate_write_target($id,$input);
        if(is_wp_error($validated))return $validated;
        if($validated!==$field||$this->hash_value($current)!==strtolower(trim((string)($input['expected_sha256']??'')))||
            wp_unslash($value)!==$value||sanitize_meta($field,$value,'post',get_post_type($id))!==$value)
            return new WP_Error('mad4b_jetengine_native_scalar_normalization','Native scalar write requires exact value and unchanged metadata normalization.');
        require_once dirname(__DIR__).'/class-mad4b-scp-database-transaction-guard.php';
        require_once dirname(__DIR__).'/class-mad4b-scp-resource-registry.php';
        $guard='MAD4B_SCP_Database_Transaction_Guard';$registry='MAD4B_SCP_Resource_Registry';
        $externalCacheBefore=wp_using_ext_object_cache();
        $lifecycle='MAD4B_Cache_Lifecycle_V1';$durable=class_exists($lifecycle,false);$intent=null;
        if($durable&&(!is_callable([$lifecycle,'capture_owned_resource_generation'])||!is_callable([$lifecycle,'persist_owned_custom_object_intent'])||!is_callable([$lifecycle,'recover_object_intents'])))
            return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Active cache lifecycle does not support native transactional delivery.');
        $journaled=!empty(MAD4B_SCP_Reversible_Adapter_Mutations::current_mutation_context());
        $checkpoint=static fn($stage,$lease=null)=>!$journaled||MAD4B_SCP_Reversible_Adapter_Mutations::checkpoint_native_effect($id,$field,$preimage,$stage,$lease);
        $lease=$guard::begin('jetengine_native_scalar',$journaled?['outbox','mutations']:['outbox'],true,'REPEATABLE READ');
        if(is_wp_error($lease))return $lease;
        $closed=false;$target=null;
        $snapshot=['target'=>['post_id'=>$id,'field'=>$field],'state'=>['exists'=>true,'value'=>$current]];
        try {
            $review=MAD4B_SCP_Reversible_Adapter_Mutations::observe_locked_custom_preimage('jetengine/update-post-meta',$snapshot,$preimage,$lease,$target);
            if(($review['state']??null)!=='LOCKED_CUSTOM_PREIMAGE_MATCH'||!is_array($target))
                return new WP_Error('mad4b_jetengine_native_preimage_changed','Journaled native row did not qualify under lock.');
            if($durable){
                $generation=$lifecycle::capture_owned_resource_generation($lease,$id);
                if(!is_array($generation))return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Native resource generation could not be captured.');
            }
            if($current!==$value){
                $table=$target['table'];$mid=$target['meta_id'];
                $affected=$wpdb->query($wpdb->prepare("UPDATE `{$table}` SET `{$field}`=%s WHERE meta_ID=%d AND object_ID=%d AND BINARY `{$field}`=BINARY %s LIMIT 1",$value,$mid,$id,$current));
                if($affected!==1||$wpdb->last_error)return new WP_Error('mad4b_jetengine_native_cas_failed','Native scalar CAS did not update the exact row.');
            }
            $after=$registry::inspect_owned_custom_post_meta(get_post_type($id).':'.$id,$lease,$field,true,['key'=>$field,'value'=>$value],true,$afterTarget);
            $lock=$after['range_lock_observation']??[];
            if(($after['scalar_parity']??null)!==true||($lock['storage_row_identity_sha256']??null)!==$preimage['storage_row_identity_sha256']||
                ($lock['resource_identity_sha256']??null)!==$preimage['resource_identity_sha256']||!is_array($afterTarget)||
                $afterTarget['other_columns_sha256']!==$target['other_columns_sha256']||$afterTarget['owner']!==$target['owner']||
                is_wp_error($guard::observe_owned_transaction($lease)))return new WP_Error('mad4b_jetengine_native_locked_readback_failed','Native scalar readback changed before commit.');
            if($durable&&(!$lifecycle::persist_owned_custom_object_intent($lease,$id,$field,$value,$preimage,$generation,$intent)||!is_array($intent)))
                return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Native cache intent could not be persisted; source transaction must roll back.');
            if(!$checkpoint('native_source_persisted',$lease))return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Native journal checkpoint could not be persisted; source transaction must roll back.');
            $commit=$guard::commit($lease);$closed=true;
            if($commit!==true)return new WP_Error('mad4b_jetengine_native_commit_uncertain','Native transaction commit requires reconciliation.',['database_commit_confirmed'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
        } finally {
            if(!$closed&&$guard::rollback($lease)!==true)return new WP_Error('mad4b_jetengine_native_rollback_uncertain','Native transaction rollback requires reconciliation.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
        }
        // Never publish cache or hook effects before the database commit.
        $postcommitStage='cache';
        try {
            if($durable){
                require_once dirname(__DIR__).'/class-mad4b-scp-object-cache-diagnostics.php';
                $delivery=$externalCacheBefore===wp_using_ext_object_cache()?$lifecycle::recover_object_intents(1,$intent):[];
                if(($delivery['observed_absent']??0)!==1||($delivery['failed']??1)!==0||$externalCacheBefore!==wp_using_ext_object_cache())
                    return new WP_Error('mad4b_jetengine_native_cache_delivery_uncertain','Committed native cache intent requires reconciliation.',['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>false,'native_hooks_delivered'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            }else{
            $target['db']->reset_found_items_cache();
            $customDeleted=wp_cache_delete($target['owner']->get_cache_key($id),'jet_engine_custom_tables');
            $coreDeleted=wp_cache_delete($id,'post_meta');
            $externalCacheAfter=wp_using_ext_object_cache();
            // A local fallback read must never turn an unacknowledged persistent
            // invalidation into a successful mutation. For core cache absence,
            // reuse the reviewed native provider observation (false is ambiguous).
            $customConfirmed=$customDeleted===true;
            if($externalCacheAfter&&!$customConfirmed){
                require_once dirname(__DIR__).'/class-mad4b-scp-object-cache-diagnostics.php';
                $absence=MAD4B_SCP_Object_Cache_Diagnostics::observe_native_custom_post_meta_absence($id,$target['owner']);
                $customConfirmed=($absence['backend_absence_observed']??null)===true;
            }
            $coreConfirmed=$coreDeleted===true;
            if($externalCacheAfter&&!$coreConfirmed){
                require_once dirname(__DIR__).'/class-mad4b-scp-object-cache-diagnostics.php';
                $absence=MAD4B_SCP_Object_Cache_Diagnostics::observe_native_post_meta_absence($id);
                $coreConfirmed=($absence['backend_absence_observed']??null)===true;
            }
            if($externalCacheBefore!==$externalCacheAfter||($externalCacheAfter&&(!$customConfirmed||!$coreConfirmed)))
                return new WP_Error('mad4b_jetengine_native_cache_delivery_uncertain','Database commit succeeded but persistent cache invalidation was not confirmed. Reconcile cache delivery before retry.',[
                    'database_commit_confirmed'=>true,'cache_delivery_confirmed'=>false,'native_hooks_delivered'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            }
            $postcommitStage='hooks';
            if(!$checkpoint('native_cache_confirmed')||!$checkpoint($current!==$value?'native_hooks_entered':'native_hooks_not_required'))
                return new WP_Error('mad4b_jetengine_native_effect_checkpoint_uncertain','Committed native effect checkpoint requires reconciliation.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            if($current!==$value){
                do_action('updated_post_meta',0,$id,$field,$value);
                do_action('updated_postmeta',0,$id,$field,$value);
                if(!$checkpoint('native_hooks_returned'))return new WP_Error('mad4b_jetengine_native_effect_checkpoint_uncertain','Native hooks returned but checkpoint could not be persisted.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            }
            $postcommitStage='readback';
            $read=$registry::observe_native_field_parity($id,$field);
            if(($read['state']??null)==='SCALAR_VALUE_MATCH'&&($read['storage']??null)==='jetengine_custom_post_meta'&&
                ($read['resource_identity_sha256']??null)===$preimage['resource_identity_sha256']&&
                ($read['storage_row_identity_sha256']??null)===$preimage['storage_row_identity_sha256']&&
                ($read['native_state_sha256']??null)===hash('sha256',wp_json_encode(['exists'=>true,'value'=>$value],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)))return true;
        }catch(Throwable $e){
            if($postcommitStage==='cache')return new WP_Error('mad4b_jetengine_native_cache_delivery_uncertain','Committed native cache delivery is unconfirmed.',['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>false,'native_hooks_delivered'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            if($postcommitStage==='hooks')return new WP_Error('mad4b_jetengine_native_hooks_uncertain','Committed native scalar hook delivery is incomplete or uncertain.',['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>true,'native_hooks_delivery_state'=>'entered_unconfirmed','reconciliation_required'=>true,'blind_retry_allowed'=>false]);
        }
        return new WP_Error('mad4b_jetengine_native_postcommit_uncertain','Committed native scalar requires reconciliation after cache/hook readback.', ['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>true,'native_hooks_delivery_state'=>$current===$value?'not_required':'returned','reconciliation_required'=>true,'blind_retry_allowed'=>false]);
    }

	/**
	 * Internal exact-name bounded writer for behavioral recertification.
	 *
	 * The recertification wrapper resolves the method name from the target ability
	 * slug (`jetengine/update-post-meta` -> `update_post_meta`) and calls the
	 * adapter directly only after its own exact approval/candidate/capability
	 * preflight. Keep the public Ability callback above bound to
	 * update_post_meta_value so this method does not create a second MCP surface.
	 */
	public function update_post_meta( $input ) {
		return $this->update_post_meta_value( $input );
	}

	public function capture_reversible_state( $ability_name, array $input ) {
		if ( 'jetengine/update-existing-query' === $ability_name ) {
			if ( ! $this->is_available() ) return $this->unavailable_error();
			return MAD4B_SCP_Query_Executor::capture_query_state( $input );
		}
		if ( 'jetengine/update-post-meta' !== $ability_name ) return parent::capture_reversible_state( $ability_name, $input );
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; $field = $this->validate_write_target( $id, $input );
		if ( is_wp_error( $field ) ) return $field;
		if ( 0 === strpos( $field, '_' ) && '_listing_data' !== $field ) return new WP_Error( 'mad4b_jetengine_protected_meta_not_reversible', 'Protected meta is excluded from the normal reversible JetEngine writer except for the bounded _listing_data contract.' );
		$observed = $this->single_post_meta_state( $id, $field ); if ( is_wp_error( $observed ) ) return $observed;
		$exists = $observed['exists']; $current = $observed['value'];
		if ( '_listing_data' === $field && ! $this->is_known_listing_data_target( $id, $current ) ) return new WP_Error( 'mad4b_jetengine_listing_data_target_invalid', 'The bounded _listing_data contract is limited to known JetEngine Listing posts.' );
		return array( 'target_type' => 'jetengine-post-meta', 'target_id' => $id . ':' . $field, 'target' => array( 'post_id' => $id, 'field' => $field ), 'state' => array( 'exists' => $exists, 'value' => $current ) );
	}
	public function read_reversible_state( $ability_name, array $target ) {
		if ( 'jetengine/update-existing-query' === $ability_name ) {
			if ( ! $this->is_available() ) return $this->unavailable_error();
			return MAD4B_SCP_Query_Executor::read_query_state( $target );
		}
		if ( 'jetengine/update-post-meta' !== $ability_name ) return parent::read_reversible_state( $ability_name, $target );
		$id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0; $field = isset( $target['field'] ) ? $this->exact_field_name( $target['field'] ) : new WP_Error( 'mad4b_jetengine_invalid_field', 'Missing field.' );
		if ( is_wp_error( $field ) ) return $field;
		if ( ! $id || ! get_post( $id ) ) return new WP_Error( 'mad4b_post_missing', 'Post not found for JetEngine readback.' );
		if ( $this->is_sensitive_meta_key( $field ) ) return new WP_Error( 'mad4b_jetengine_reversible_meta_read_denied', 'Sensitive meta cannot participate in reversible JetEngine readback.' );
		$current = get_post_meta( $id, $field, true );
		if ( 0 === strpos( $field, '_' ) && ( '_listing_data' !== $field || ! $this->is_known_listing_data_target( $id, $current ) ) ) return new WP_Error( 'mad4b_jetengine_reversible_meta_read_denied', 'Protected meta is not eligible for reversible readback outside the bounded _listing_data contract.' );
		return $this->single_post_meta_state( $id, $field );
	}
	public function restore_reversible_state( $ability_name, array $target, array $state, array $record ) {
		if ( 'jetengine/update-existing-query' === $ability_name ) {
			if ( ! $this->is_available() ) return $this->unavailable_error();
			return MAD4B_SCP_Query_Executor::restore_query_state( $target, $state, $record );
		}
		if ( 'jetengine/update-post-meta' !== $ability_name ) return parent::restore_reversible_state( $ability_name, $target, $state, $record );
		$id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0; $field = isset( $target['field'] ) ? $this->exact_field_name( $target['field'] ) : new WP_Error( 'mad4b_jetengine_invalid_field', 'Missing field.' );
		if ( is_wp_error( $field ) ) return $field;
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) return new WP_Error( 'mad4b_jetengine_restore_denied', 'Current user cannot restore this post meta.' );
		if ( $this->is_sensitive_meta_key( $field ) ) return new WP_Error( 'mad4b_jetengine_restore_field_denied', 'Sensitive meta is not restorable through the JetEngine adapter contract.' );
		if ( ! array_key_exists( 'exists', $state ) || ! array_key_exists( 'value', $state ) ) return new WP_Error( 'mad4b_jetengine_restore_payload_invalid', 'JetEngine rollback state is incomplete.' );
		if ( 0 === strpos( $field, '_' ) ) {
			if ( '_listing_data' !== $field || empty( $state['exists'] ) || ! $this->is_known_listing_data_target( $id, $state['value'] ) || ! $this->is_safe_listing_data_value( $state['value'] ) ) {
				return new WP_Error( 'mad4b_jetengine_restore_field_denied', 'Protected meta restore is limited to a previously existing, bounded _listing_data state.' );
			}
		}
		return $this->restore_single_post_meta_state( $id, $field, $state );
	}
	private function validate_write_target( $id, array $input ) {
		$field = isset( $input['field'] ) ? $this->exact_field_name( $input['field'] ) : new WP_Error( 'mad4b_jetengine_invalid_field', 'Meta field is required.' );
		if ( is_wp_error( $field ) ) return $field;
		$post = get_post( $id );
		if ( ! $post ) return new WP_Error( 'mad4b_post_missing', 'Post not found.' );
		$value = array_key_exists( 'value', $input ) ? $input['value'] : null;
		if ( $this->is_sensitive_meta_key( $field ) && ! $this->can_write_sensitive_meta( $field, $id, $value ) ) return new WP_Error( 'mad4b_jetengine_sensitive_meta_write', 'Secret/authentication-like meta mutation is denied by default and requires an explicit site policy override.' );

		$observed = $this->single_post_meta_state( $id, $field ); if ( is_wp_error( $observed ) ) return $observed;
		$exists = $observed['exists']; $current = $observed['value'];
		$bounded_listing_data = false;
		if ( '_listing_data' === $field ) {
			$bounded_listing_data = $this->validate_listing_data_write( $id, $input, $exists, $current );
			if ( is_wp_error( $bounded_listing_data ) ) return $bounded_listing_data;
		}

		if ( 0 === strpos( $field, '_' ) && true !== $bounded_listing_data && ! apply_filters( 'mad4b_scp_allow_protected_meta_write', false, 'jetengine', $field, $id ) ) return new WP_Error( 'mad4b_jetengine_protected_meta', 'Protected meta writes are denied by default.' );
		$hash = $this->hash_value( $current );
		if ( $exists ) {
			$expected = isset( $input['expected_sha256'] ) ? strtolower( trim( (string) $input['expected_sha256'] ) ) : '';
			if ( '' === $expected || ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $hash, $expected ) ) return new WP_Error( 'mad4b_jetengine_stale_meta', 'Current meta SHA-256 is required.', array( 'current_sha256' => $hash ) );
		} else {
			if ( empty( $input['allow_create'] ) ) return new WP_Error( 'mad4b_jetengine_create_denied', 'This ability does not create undeclared meta unless explicitly requested.' );
			if ( ! current_user_can( 'manage_options' ) || ! apply_filters( 'mad4b_scp_allow_jetengine_meta_create', false, $field, $id, $value, get_current_user_id() ) ) return new WP_Error( 'mad4b_jetengine_create_policy_denied', 'Creating a new JetEngine/meta field requires administrator permission and an explicit site policy filter.' );
		}
		if ( true !== $bounded_listing_data && ! (bool) apply_filters( 'mad4b_scp_jetengine_field_write_allowed', false, $field, $id, $exists, $value, get_current_user_id() ) ) return new WP_Error( 'mad4b_jetengine_field_policy_denied', 'JetEngine field mutation is denied unless the exact field is explicitly allowlisted by site policy.' );
		return $field;
	}

	private function validate_listing_data_write( $id, array $input, $exists, $current ) {
		if ( ! $exists || ! empty( $input['allow_create'] ) ) return new WP_Error( 'mad4b_jetengine_listing_data_existing_only', 'The bounded _listing_data contract may update an existing value only; create is forbidden.' );
		if ( ! $this->is_known_listing_data_target( $id, $current ) ) return new WP_Error( 'mad4b_jetengine_listing_data_target_invalid', 'The bounded _listing_data contract is limited to known JetEngine Listing posts.' );
		$proposed = isset( $input['value'] ) ? $input['value'] : null;
		if ( ! is_array( $proposed ) || ! $this->is_safe_listing_data_value( $proposed ) ) return new WP_Error( 'mad4b_jetengine_listing_data_value_invalid', '_listing_data must remain a bounded, non-executable array.' );
		if ( ! array_key_exists( 'post_type', $current ) || ! array_key_exists( 'post_type', $proposed ) ) return new WP_Error( 'mad4b_jetengine_listing_data_post_type_missing', 'The bounded _listing_data contract requires an existing post_type field.' );
		$new_post_type = (string) $proposed['post_type'];
		if ( '' === $new_post_type || strlen( $new_post_type ) > 20 || sanitize_key( $new_post_type ) !== $new_post_type || ! post_type_exists( $new_post_type ) ) return new WP_Error( 'mad4b_jetengine_listing_data_post_type_invalid', 'The requested listing post_type must be an already registered canonical post type.' );
		$expected = $current;
		$expected['post_type'] = $new_post_type;
		if ( $expected != $proposed ) return new WP_Error( 'mad4b_jetengine_listing_data_scope_denied', 'The bounded _listing_data contract may change post_type only and must preserve every other field.' );
		return true;
	}

	private function is_known_listing_data_target( $id, $value ) {
		$post = get_post( absint( $id ) );
		if ( ! $post || 'jet-engine' !== (string) $post->post_type ) return false;
		if ( ! metadata_exists( 'post', absint( $id ), '_listing_data' ) || ! is_array( $value ) ) return false;
		return array_key_exists( 'post_type', $value );
	}

	private function is_safe_listing_data_value( $value, $depth = 0, &$count = 0 ) {
		if ( $depth > 8 || $count > 256 ) return false;
		++$count;
		if ( is_object( $value ) || is_resource( $value ) ) return false;
		if ( is_string( $value ) ) {
			if ( strlen( $value ) > 4096 ) return false;
			if ( false !== stripos( $value, '<?php' ) || preg_match( '/(?:^|;)O:\\d+:"/i', $value ) ) return false;
			return true;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( is_string( $key ) && strlen( $key ) > 191 ) return false;
				if ( ! $this->is_safe_listing_data_value( $item, $depth + 1, $count ) ) return false;
			}
			return true;
		}
		return is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_float( $value );
	}
}
 ),
			'patches' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 32, 'items' => $patch ),
		) ), array( 'query_id', 'expected_sha256', 'schema_sha256', 'patches' ) ) );
		$this->add_ability( 'jetengine/update-existing-query', 'Update Existing Native Query Local Term', 'update_existing_query',
			array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'query_id' => array( 'type' => 'string', 'pattern' => '^[1-9][0-9]*$' ),
			'expected_args_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,90}$' ),
			'term_slug' => array( 'type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9-]*$' ),
			'language_code' => array( 'type' => 'string', 'pattern' => '^[a-z]{2,3}$' ),
		), array( 'query_id', 'expected_args_sha256', 'taxonomy', 'term_slug', 'language_code' ) ),
		'admin', false, true, true );
		$this->add_ability( 'jetengine/resource-reference-review', 'Review Unresolved Native Resource References', 'resource_reference_review', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'review_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ),
		), array() ) );
		$this->add_ability( 'jetengine/resource-dependencies', 'Inspect Native Resource Dependencies', 'resource_dependencies', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'root' => array( 'type' => 'string' ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'include_diagnostics' => array( 'type' => 'boolean', 'default' => false ),
		), array() ) );
		$this->add_ability( 'jetengine/resource-discover', 'Discover Native Resource Families', 'resource_discover', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/dynamic-expression-census', 'Observe Registered Dynamic Expressions', 'dynamic_expression_census', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/resource-dependency-identity', 'Read Recursive Dependency Identity Candidates', 'resource_dependency_identity', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string', 'enum' => array( 'query', 'glossary', 'relation', 'meta_box' ) ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$this->add_ability( 'jetengine/resource-semantic-identity', 'Read Native Structural Identity Candidates', 'resource_semantic_identity', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string', 'enum' => array( 'query', 'glossary', 'relation', 'meta_box' ) ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$this->add_ability( 'jetengine/resource-portable-identity', 'Read Portable Resource Identity Candidates', 'resource_portable_identity', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string' ), 'offset' => array( 'type' => 'integer', 'minimum' => 0 ), 'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200 ), 'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$this->add_ability( 'jetengine/resource-inventory', 'Inventory Native Resource Family', 'resource_inventory', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'family' => array( 'type' => 'string' ), 'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
			'limit' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50 ),
			'snapshot_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'family' ) ) );
		$resource = array( 'resource_kind' => array( 'type' => 'string' ), 'resource_id' => array( 'type' => 'string', 'pattern' => '^[a-zA-Z0-9_-]{1,191}$' ) );
		$this->add_ability( 'jetengine/definition-inventory', 'Inventory Native JetEngine Definitions', 'definition_inventory', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/definition-read', 'Read Exact JetEngine Definition', 'definition_read', array( $this, 'can_read_taxonomy_definition' ), $this->schema( $resource, array_keys( $resource ) ) );
		$this->add_ability( 'jetengine/definition-plan', 'Plan JetEngine Field Patch', 'definition_plan', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array_merge( $resource, array(
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'schema_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'field_path' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'minItems' => 1, 'maxItems' => 2 ),
			'settings' => array( 'type' => 'object', 'additionalProperties' => true ),
			'include_preflight' => array( 'type' => 'boolean', 'default' => false ),
		) ), array( 'resource_kind', 'resource_id', 'expected_sha256', 'schema_sha256', 'field_path', 'settings' ) ) );
		$this->add_ability( 'jetengine/definition-schema', 'Discover JetEngine Runtime Definition Schema', 'definition_schema', array( $this, 'can_read_taxonomy_definition' ) );
		$this->add_ability( 'jetengine/definition-validate', 'Preview JetEngine Field Definition Validation', 'definition_validate', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'schema_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'fields' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'additionalProperties' => true ) ),
		), array( 'schema_sha256', 'fields' ) ) );
		$this->add_ability( 'jetengine/status', 'Get JetEngine Status', 'status', array( 'MAD4B_SCP_Policy', 'can_read' ) );
		$this->add_ability( 'jetengine/get-post-meta', 'Get JetEngine Post Meta', 'get_post_meta_value', array( $this, 'can_read_post' ), $this->schema( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'field' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 191 ) ), array( 'post_id', 'field' ) ) );
		$this->add_ability( 'jetengine/list-post-meta', 'List JetEngine Post Meta', 'list_post_meta', array( $this, 'can_read_post' ), $this->schema( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'prefix' => array( 'type' => 'string', 'maxLength' => 100, 'default' => '' ) ), array( 'post_id' ) ) );
		$this->add_ability( 'jetengine/get-cpt-definition', 'Get JetEngine CPT Definition', 'get_cpt_definition', array( 'MAD4B_SCP_Policy', 'can_read' ), $this->schema( array( 'post_type' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 20 ) ), array( 'post_type' ) ) );
		$this->add_ability( 'jetengine/get-taxonomy-field-state', 'Read JetEngine Taxonomy Field State', 'get_taxonomy_field_state', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,32}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,191}$' ),
		), array( 'taxonomy', 'field' ) ) );
		$this->add_ability( 'jetengine/add-taxonomy-text-field', 'Add Plain Text Field to Existing Taxonomy', 'add_taxonomy_text_field', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'taxonomy' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,32}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,190}$' ),
			'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 120 ),
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'taxonomy', 'field', 'title', 'expected_sha256' ) ), 'admin', false, true, true );
		$this->add_ability( 'jetengine/get-post-type-field-state', 'Read JetEngine Post Type Field State', 'get_post_type_field_state', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'post_type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,20}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,191}$' ),
		), array( 'post_type', 'field' ) ) );
		$this->add_ability( 'jetengine/add-post-type-text-field', 'Add Plain Text Field to Existing Post Type', 'add_post_type_text_field', array( $this, 'can_read_taxonomy_definition' ), $this->schema( array(
			'post_type' => array( 'type' => 'string', 'pattern' => '^[a-z0-9_-]{1,20}$' ),
			'field' => array( 'type' => 'string', 'pattern' => '^[a-z][a-z0-9_-]{0,190}$' ),
			'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 120 ),
			'expected_sha256' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
		), array( 'post_type', 'field', 'title', 'expected_sha256' ) ), 'admin', false, true, true );
		$this->add_ability( 'jetengine/update-post-meta', 'Update JetEngine Post Meta', 'update_post_meta_value', array( $this, 'can_edit_post' ), $this->schema( array(
			'post_id' => array( 'type' => 'integer', 'minimum' => 1 ), 'field' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 191 ), 'value' => $this->json_value_schema(), 'expected_sha256' => array( 'type' => 'string', 'minLength' => 64, 'maxLength' => 64 ), 'allow_create' => array( 'type' => 'boolean', 'default' => false )
		), array( 'post_id', 'field', 'value' ) ), 'content', false, true, true, 'single_key', array('id_parameter'=>'post_id','key_parameter'=>'field'), array('effect'=>'set','value_parameter'=>'value','expected_value_sha256_parameter'=>'expected_sha256','existence_parameter'=>null,'create_parameter'=>'allow_create','hash_contract'=>'sha256_wp_json_encode_value') );
	}
	public function settings_schema() { return MAD4B_SCP_JetEngine_Settings_Intelligence::discover(); }
	public function settings_plan( $input ) { return MAD4B_SCP_JetEngine_Settings_Intelligence::plan( $input ); }
	public function glossary_store_schema() { return MAD4B_SCP_Glossary_Store_Intelligence::discover(); }
	public function glossary_store_read( $input ) { return MAD4B_SCP_Glossary_Store_Intelligence::read( $input ); }
	public function glossary_store_plan( $input ) { return MAD4B_SCP_Glossary_Store_Intelligence::plan( $input ); }
	public function listing_schema() { return MAD4B_SCP_Listing_Intelligence::discover(); }
	public function listing_definition_shape( $input ) { return MAD4B_SCP_Listing_Intelligence::read( $input ); }
	public function listing_widget_schema( $input ) { return MAD4B_SCP_Listing_Intelligence::widget_schema( $input ); }
	public function listing_plan( $input ) { return MAD4B_SCP_Listing_Intelligence::plan( $input ); }
	public function query_schema() { return MAD4B_SCP_Query_Intelligence::discover(); }
	public function query_definition_shape( $input ) { return MAD4B_SCP_Query_Intelligence::read( $input ); }
	public function query_plan( $input ) { return MAD4B_SCP_Query_Intelligence::plan( $input ); }
	public function update_existing_query( $input ) { return MAD4B_SCP_Query_Executor::update_existing_query( $input ); }
	public function resource_reference_review( $input ) { return MAD4B_SCP_Resource_Reference_Review::inspect( $input ); }
	public function resource_dependencies( $input ) { return MAD4B_SCP_Resource_Dependencies::inspect( $input ); }
	public function resource_discover() { return MAD4B_SCP_Resource_Registry::discover(); }
	public function dynamic_expression_census() { return MAD4B_SCP_Dynamic_Expression_Intelligence::census(); }
	public function query_context_qualification( $input ) { return MAD4B_SCP_Query_Context_Qualification::inventory( $input ); }
	public function resource_dependency_identity( $input ) { return MAD4B_SCP_Resource_Dependency_Identity::inventory( $input ); }
	public function resource_semantic_identity( $input ) { return MAD4B_SCP_Resource_Semantic_Identity::inventory( $input ); }
	public function resource_portable_identity( $input ) { return MAD4B_SCP_Resource_Portable_Identity::inventory( $input ); }
	public function resource_inventory( $input ) { return MAD4B_SCP_Resource_Registry::inventory( $input ); }
	public function definition_inventory() { return MAD4B_SCP_JetEngine_Definition_Plan::inventory(); }
	public function definition_read( $input ) { return MAD4B_SCP_JetEngine_Definition_Plan::read( $input ); }
	public function definition_plan( $input ) { return MAD4B_SCP_JetEngine_Definition_Plan::plan( $input ); }
	public function definition_schema() { return MAD4B_SCP_JetEngine_Definition_Schema::discover(); }
	public function definition_validate( $input ) { return MAD4B_SCP_JetEngine_Definition_Schema::validate( $input ); }
	public function can_read_taxonomy_definition() { return current_user_can( 'manage_options' ); }

	public function get_taxonomy_field_state( $input ) { return $this->definition_field_state( $input, 'taxonomy' ); }
	public function get_post_type_field_state( $input ) { return $this->definition_field_state( $input, 'post_type' ); }
	private function definition_field_state( $input, $kind ) {
		global $wpdb;
		$taxonomy = $input[$kind] ?? '';
		$name = $input['field'] ?? '';
		if ( ! is_string( $taxonomy ) || ! preg_match( '/^[a-z0-9_-]{1,32}$/D', $taxonomy )
			|| ! is_string( $name ) || ! preg_match( '/^[a-z0-9_-]{1,191}$/D', $name ) ) {
			return new WP_Error( 'mad4b_invalid_field_identity', 'An exact taxonomy and field name are required.' );
		}
		if ( ! $this->is_available() || ( 'taxonomy' === $kind ? ! taxonomy_exists( $taxonomy ) : strlen( $taxonomy ) > 20 || ! post_type_exists( $taxonomy ) ) ) return $this->unavailable_error();
		$table = $wpdb->prefix . ( 'taxonomy' === $kind ? 'jet_taxonomies' : 'jet_post_types' );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE slug = %s LIMIT 2", $taxonomy
		), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) !== 1 || $rows[0]['slug'] !== $taxonomy ) {
			return new WP_Error( 'mad4b_taxonomy_identity_unresolved', 'Expected one exact JetEngine taxonomy definition.' );
		}
		$row = $rows[0];
		$fields = maybe_unserialize( $row['meta_fields'] );
		if ( is_string( $fields ) ) $fields = json_decode( $fields, true );
		if ( ! is_array( $fields ) ) return new WP_Error( 'mad4b_invalid_taxonomy_fields', 'Field storage could not be decoded.' );
		$matching = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['name'] ) ) return new WP_Error( 'mad4b_invalid_taxonomy_fields', 'Invalid field definition.' );
			if ( $field['name'] === $name ) $matching[] = $field;
		}
		if ( count( $matching ) > 1 ) return new WP_Error( 'mad4b_ambiguous_taxonomy_field', 'Duplicate field name.' );
		ksort( $row );
		return array( $kind => $taxonomy, 'field' => $name, 'exists' => ! empty( $matching ),
			'definition_sha256' => hash( 'sha256', serialize( $row ) ),
			'field_sha256' => $matching ? hash( 'sha256', serialize( $matching[0] ) ) : null );
	}

	public function add_taxonomy_text_field( $input ) { return $this->add_definition_text_field( $input, 'taxonomy' ); }
	public function add_post_type_text_field( $input ) { return $this->add_definition_text_field( $input, 'post_type' ); }
	private function add_definition_text_field( $input, $kind ) {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) return new WP_Error( 'mad4b_taxonomy_edit_denied', 'Administrator permission required.' );
		$state = $this->definition_field_state( $input, $kind );
		if ( is_wp_error( $state ) ) return $state;
		$name = $state['field'];
		$title = $input['title'] ?? '';
		$expected = $input['expected_sha256'] ?? '';
		if ( ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected )
			|| ! preg_match( '/^[a-z]/', $name ) || $this->is_sensitive_meta_key( $name )
			|| ! is_string( $title ) || trim( $title ) === '' || strlen( $title ) > 120 || sanitize_text_field( $title ) !== $title ) {
			return new WP_Error( 'mad4b_taxonomy_field_input_invalid', 'Invalid plain text field request.' );
		}
		$table = $wpdb->prefix . ( 'taxonomy' === $kind ? 'jet_taxonomies' : 'jet_post_types' );
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
		if ( 'InnoDB' !== $engine || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' )
			|| false === $wpdb->query( 'START TRANSACTION' ) ) return new WP_Error( 'mad4b_taxonomy_transaction_unavailable', 'Transactional storage required.' );
		$committed = false;
		try {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug=%s LIMIT 2 FOR UPDATE", $state[$kind] ), ARRAY_A );
			if ( count( (array) $rows ) !== 1 || $rows[0]['slug'] !== $state[$kind] ) throw new RuntimeException( 'taxonomy_changed' );
			$row = $rows[0];
			ksort( $row );
			$data = 'taxonomy' === $kind ? jet_engine()->taxonomies->data : jet_engine()->cpt->data;
			$params = $data->get_item_for_edit( (int) $row['id'] );
			if ( ( $params['general_settings']['slug'] ?? null ) !== $row['slug'] || ! is_array( $params['meta_fields'] ?? null ) ) throw new RuntimeException( 'editor_state_invalid' );
			$stored = maybe_unserialize( $row['meta_fields'] );
			if ( is_string( $stored ) ) $stored = json_decode( $stored, true );
			if ( $stored !== $params['meta_fields'] ) throw new RuntimeException( 'editor_fields_outdated' );
			if ( 'post_type' === $kind && ! empty( $params['general_settings']['custom_storage'] ) ) {
				throw new RuntimeException( 'custom_storage_requires_schema_provider' );
			}
			$descriptor = array( 'title'=>$title, 'name'=>$name, 'object_type'=>'field', 'width'=>'100%', 'options'=>array(),
				'repeater-fields'=>array(), 'type'=>'text', 'collapsed'=>false, 'id'=>1, 'isNested'=>false, 'options_source'=>'manual' );
			$ids = array();
			$exists = false;
			foreach ( $params['meta_fields'] as $field ) {
				if ( ! isset( $field['id'], $field['name'] ) || ! ctype_digit( (string) $field['id'] ) || isset( $ids[(int) $field['id']] ) ) throw new RuntimeException( 'ambiguous_editor_identity' );
				$ids[(int) $field['id']] = true;
				if ( $field['name'] !== $name ) continue;
				$shared = $descriptor;
				unset( $shared['id'], $shared['title'], $field['id'], $field['title'] );
				ksort( $field );
				ksort( $shared );
				if ( $exists || $shared !== $field ) throw new RuntimeException( 'field_conflict' );
				$exists = true;
			}
			if ( $exists ) return array( 'changed'=>false, 'state'=>'already_present' );
			if ( ! hash_equals( $expected, hash( 'sha256', serialize( $row ) ) ) ) throw new RuntimeException( 'stale_definition' );
			while ( isset( $ids[$descriptor['id']] ) ) ++$descriptor['id'];
			$params['meta_fields'][] = $descriptor;
			$params['id'] = (int) $row['id'];
			$request = new WP_REST_Request( 'POST', ( 'taxonomy' === $kind ? '/jet-engine/v2/edit-taxonomy/' : '/jet-engine/v2/edit-post-type/' ) . $params['id'] );
			$request->set_body_params( $params );
			$response = rest_do_request( $request );
			if ( $response->is_error() || empty( $response->get_data()['success'] ) ) throw new RuntimeException( 'provider_save_failed' );
			$after = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id=%d", $params['id'] ), ARRAY_A );
			if ( ! is_array( $after ) || maybe_unserialize( $after['meta_fields'] ) !== $params['meta_fields'] ) throw new RuntimeException( 'field_readback_mismatch' );
			unset( $after['meta_fields'], $row['meta_fields'] );
			ksort( $after );
			if ( $after !== $row ) throw new RuntimeException( 'taxonomy_settings_changed' );
			if ( false === $wpdb->query( 'COMMIT' ) ) throw new RuntimeException( 'commit_failed' );
			$committed = true;
			return array( 'changed'=>true, $kind=>$state[$kind], 'field'=>$name );
		} catch ( Throwable $error ) {
			return new WP_Error( 'mad4b_taxonomy_field_save_failed', $error->getMessage() );
		} finally {
			if ( ! $committed ) $wpdb->query( 'ROLLBACK' );
		}
	}

	public function can_read_post( $input ) { $id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; return $id > 0 && current_user_can( 'read_post', $id ); }
	public function can_edit_post( $input ) { $id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; return $id > 0 && current_user_can( 'edit_post', $id ); }
	public function status() {
		$status = parent::status();
		$status['contracts'] = array( 'jet_engine_function' => function_exists( 'jet_engine' ), 'jet_engine_class' => class_exists( 'Jet_Engine' ) );
		$status['write_mode'] = 'explicit_field_policy_plus_sha_lock_plus_reversible_envelope';
		$status['unknown_field_write_default'] = 'deny';
		$status['sensitive_meta_default'] = 'deny_read_write';
		$status['protected_meta_reversible_default'] = 'deny';
		$status['listing_data_bounded_exception'] = array(
			'field' => '_listing_data',
			'existing_only' => true,
			'allowed_change' => 'post_type_only',
			'requires_exact_sha256' => true,
			'reversible' => true,
		);
		$status['meta_create_mode'] = 'admin_plus_explicit_create_policy_plus_field_policy';
		return $status;
	}

	public function content_experience_media_field_candidates( $post_type ) {
		$post_type = sanitize_key( (string) $post_type );
		if ( '' === $post_type || ! post_type_exists( $post_type ) || ! function_exists( 'jet_engine' ) ) return array();
		$engine = jet_engine();
		if ( ! is_object( $engine ) || ! isset( $engine->meta_boxes ) || ! is_object( $engine->meta_boxes ) || ! method_exists( $engine->meta_boxes, 'get_fields_for_context' ) ) return array();
		$fields = $engine->meta_boxes->get_fields_for_context( 'post_type', $post_type );
		if ( ! is_array( $fields ) ) return array();

		$out = array();
		foreach ( array_slice( $fields, 0, 256 ) as $field ) {
			if ( ! is_array( $field ) ) continue;
			$key = isset( $field['name'] ) ? (string) $field['name'] : '';
			$type = isset( $field['type'] ) ? sanitize_key( (string) $field['type'] ) : '';
			$format = isset( $field['value_format'] ) ? sanitize_key( (string) $field['value_format'] ) : '';
			if ( '' === $key || strlen( $key ) > 191 || ! preg_match( '/^[A-Za-z0-9_-]+$/', $key ) || ! in_array( $type, array( 'media', 'gallery' ), true ) ) continue;
			if ( ! in_array( $format, array( 'id', 'url', 'both' ), true ) ) {
				$out[] = array(
					'key' => $key, 'schema_type' => '', 'protected' => 0 === strpos( $key, '_' ),
					'suggested_spec' => array(),
					'evidence' => array(
						'provider_api' => 'jet_engine.meta_boxes.get_fields_for_context',
						'provider_field_type' => $type, 'provider_value_format' => $format,
						'mapping_state' => 'unsupported_or_unknown_value_format',
					),
				);
				continue;
			}
			$is_gallery = 'gallery' === $type;
			$storage = $is_gallery
				? array( 'id' => 'ids', 'url' => 'urls', 'both' => 'id_url_items' )[ $format ]
				: array( 'id' => 'id', 'url' => 'url', 'both' => 'id_url' )[ $format ];
			$out[] = array(
				'key' => $key,
				'schema_type' => $is_gallery ? 'array' : ( 'id' === $format ? 'integer' : ( 'url' === $format ? 'string' : 'array' ) ),
				'protected' => 0 === strpos( $key, '_' ),
				'suggested_spec' => array(
					'kind' => $is_gallery ? 'image_gallery' : 'image_id',
					'storage' => $storage,
					'max_items' => $is_gallery ? MAD4B_SCP_Content_Experience_Profiles::MAX_MEDIA_GALLERY_ITEMS : 1,
				),
				'evidence' => array(
					'provider_api' => 'jet_engine.meta_boxes.get_fields_for_context',
					'provider_field_type' => $type,
					'provider_value_format' => $format,
					'mapping_state' => 'provider_declared',
				),
			);
		}
		return $out;
	}
	private function exact_field_name( $value ) {
		$field = (string) $value;
		if ( '' === $field || strlen( $field ) > 191 || $field !== sanitize_key( $field ) ) return new WP_Error( 'mad4b_jetengine_invalid_field', 'Meta field must already be a canonical WordPress meta key; silent key canonicalization is not allowed.' );
		return $field;
	}
	private function is_sensitive_meta_key( $field ) {
		$sensitive = MAD4B_SCP_Policy::is_sensitive_database_column( (string) $field );
		return (bool) apply_filters( 'mad4b_scp_sensitive_meta_key', $sensitive, 'jetengine', (string) $field );
	}
	private function can_read_sensitive_meta( $field, $post_id ) { return (bool) apply_filters( 'mad4b_scp_allow_sensitive_meta_read', false, 'jetengine', (string) $field, absint( $post_id ), get_current_user_id() ); }
	private function can_write_sensitive_meta( $field, $post_id, $value ) { return (bool) apply_filters( 'mad4b_scp_allow_sensitive_meta_write', false, 'jetengine', (string) $field, absint( $post_id ), $value, get_current_user_id() ); }
	public function get_post_meta_value( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$field = $this->exact_field_name( $input['field'] ); if ( is_wp_error( $field ) ) return $field;
		$id = absint( $input['post_id'] );
		if ( $this->is_sensitive_meta_key( $field ) && ! $this->can_read_sensitive_meta( $field, $id ) ) return new WP_Error( 'mad4b_jetengine_sensitive_meta_read', 'Secret/authentication-like meta is denied by default and requires an explicit site policy override.' );
		if ( 0 === strpos( $field, '_' ) && ! current_user_can( 'manage_options' ) && ! apply_filters( 'mad4b_scp_allow_protected_meta_read', false, 'jetengine', $field, $id ) ) return new WP_Error( 'mad4b_jetengine_protected_meta_read', 'Protected meta reads require administrator permission by default.' );
		$value = get_post_meta( $id, $field, true );
		return array( 'post_id' => $id, 'field' => $field, 'value' => $value, 'sha256' => $this->hash_value( $value ), 'exists' => metadata_exists( 'post', $id, $field ) );
	}
	public function list_post_meta( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$id = absint( $input['post_id'] ); $all = get_post_meta( $id ); $prefix = isset( $input['prefix'] ) ? (string) $input['prefix'] : ''; $items = array(); $omitted_sensitive = 0;
		foreach ( $all as $key => $values ) {
			if ( 0 === strpos( $key, '_' ) ) continue;
			if ( '' !== $prefix && 0 !== strpos( $key, $prefix ) ) continue;
			if ( $this->is_sensitive_meta_key( $key ) && ! $this->can_read_sensitive_meta( $key, $id ) ) { ++$omitted_sensitive; continue; }
			$value = count( $values ) === 1 ? maybe_unserialize( $values[0] ) : array_map( 'maybe_unserialize', $values );
			$items[] = array( 'field' => $key, 'value' => $value, 'sha256' => $this->hash_value( $value ) );
			if ( count( $items ) >= 300 ) break;
		}
		return array( 'post_id' => $id, 'meta' => $items, 'count' => count( $items ), 'omitted_sensitive' => $omitted_sensitive );
	}
	public function get_cpt_definition( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$post_type = sanitize_key( $input['post_type'] ); $object = get_post_type_object( $post_type );
		if ( ! $object ) return new WP_Error( 'mad4b_jetengine_cpt_missing', 'Post type is not registered.' );
		return array( 'post_type' => $post_type, 'label' => $object->label, 'public' => (bool) $object->public, 'hierarchical' => (bool) $object->hierarchical, 'show_in_rest' => (bool) $object->show_in_rest, 'taxonomies' => get_object_taxonomies( $post_type ), 'supports' => get_all_post_type_supports( $post_type ) );
	}
	public function update_post_meta_value( $input ) {
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$id = absint( $input['post_id'] ); $field = $this->validate_write_target( $id, $input );
		if ( is_wp_error( $field ) ) return $field;
		$exists = metadata_exists( 'post', $id, $field ); $current = get_post_meta( $id, $field, true ); $hash = $this->hash_value( $current );
        $context = class_exists('MAD4B_SCP_Reversible_Adapter_Mutations') ? MAD4B_SCP_Reversible_Adapter_Mutations::current_mutation_context() : [];
        $preimage = $context['storage_preimage'] ?? null;
        if (is_array($preimage) && ($preimage['storage']??null)==='jetengine_custom_post_meta') {
            // Keep the original reversible dispatch and field policy boundary.
            if (($context['ability']??null)!=='jetengine/update-post-meta'||($context['adapter_id']??null)!==$this->id()||
                ($context['target_type']??null)!=='jetengine-post-meta'||($context['target_id']??null)!==$id.':'.$field||
                ($context['before_sha256']??null)!==hash('sha256',wp_json_encode(['exists'=>$exists,'value'=>$current],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)))
                return new WP_Error('mad4b_jetengine_native_context_mismatch','Journaled scalar target changed before native write.');
            $result = $this->write_locked_custom_scalar($id,$field,$current,$input,$preimage);
            if(is_wp_error($result))return $result;
        } else {
            $result = update_post_meta( $id, $field, $input['value'] );
        }
		if ( false === $result && $current !== $input['value'] ) return new WP_Error( 'mad4b_jetengine_update_failed', 'Unable to update meta.' );
		$after = $this->single_post_meta_state( $id, $field ); if ( is_wp_error( $after ) ) return $after;
		if ( ! $after['exists'] ) return new WP_Error( 'mad4b_jetengine_update_failed', 'Updated meta is missing in readback.' );
		$new = $after['value']; $new_hash = $this->hash_value( $new );
        if(is_array($preimage)&&($preimage['storage']??null)==='jetengine_custom_post_meta'&&$new!==$input['value'])
            return new WP_Error('mad4b_jetengine_native_postcommit_changed','Committed native scalar changed before final provider readback.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
		MAD4B_SCP_Audit::record( 'jetengine/update-post-meta', array( 'post_id' => $id, 'field' => $field, 'before_sha256' => $hash, 'after_sha256' => $new_hash, 'created' => ! $exists ) );
		return array( 'post_id' => $id, 'field' => $field, 'updated' => true, 'value' => $new, 'sha256' => $new_hash );
	}

    /** Existing journaled text field only. No create, generic SQL or fallback.
     * The caller retains the existing reversible authorization and audit path. */
    private function write_locked_custom_scalar(int $id,string $field,$current,array $input,array $preimage) {
        global $wpdb;
        $value=$input['value']??null;
        if(!current_user_can('manage_options')||!$this->can_edit_post($input)||wp_is_post_revision($id)||
            !is_string($current)||!is_string($value)||strlen($value)>262144||strlen($current)>262144||is_serialized($value)||is_serialized($current)||
            !preg_match('/^[A-Za-z0-9_]{1,64}$/D',$field)||($preimage['storage']??null)!=='jetengine_custom_post_meta')
            return new WP_Error('mad4b_jetengine_native_scalar_unsupported','Journaled native writer requires an existing bounded text field.');
        $validated=$this->validate_write_target($id,$input);
        if(is_wp_error($validated))return $validated;
        if($validated!==$field||$this->hash_value($current)!==strtolower(trim((string)($input['expected_sha256']??'')))||
            wp_unslash($value)!==$value||sanitize_meta($field,$value,'post',get_post_type($id))!==$value)
            return new WP_Error('mad4b_jetengine_native_scalar_normalization','Native scalar write requires exact value and unchanged metadata normalization.');
        require_once dirname(__DIR__).'/class-mad4b-scp-database-transaction-guard.php';
        require_once dirname(__DIR__).'/class-mad4b-scp-resource-registry.php';
        $guard='MAD4B_SCP_Database_Transaction_Guard';$registry='MAD4B_SCP_Resource_Registry';
        $externalCacheBefore=wp_using_ext_object_cache();
        $lifecycle='MAD4B_Cache_Lifecycle_V1';$durable=class_exists($lifecycle,false);$intent=null;
        if($durable&&(!is_callable([$lifecycle,'capture_owned_resource_generation'])||!is_callable([$lifecycle,'persist_owned_custom_object_intent'])||!is_callable([$lifecycle,'recover_object_intents'])))
            return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Active cache lifecycle does not support native transactional delivery.');
        $journaled=!empty(MAD4B_SCP_Reversible_Adapter_Mutations::current_mutation_context());
        $checkpoint=static fn($stage,$lease=null)=>!$journaled||MAD4B_SCP_Reversible_Adapter_Mutations::checkpoint_native_effect($id,$field,$preimage,$stage,$lease);
        $lease=$guard::begin('jetengine_native_scalar',$journaled?['outbox','mutations']:['outbox'],true,'REPEATABLE READ');
        if(is_wp_error($lease))return $lease;
        $closed=false;$target=null;
        $snapshot=['target'=>['post_id'=>$id,'field'=>$field],'state'=>['exists'=>true,'value'=>$current]];
        try {
            $review=MAD4B_SCP_Reversible_Adapter_Mutations::observe_locked_custom_preimage('jetengine/update-post-meta',$snapshot,$preimage,$lease,$target);
            if(($review['state']??null)!=='LOCKED_CUSTOM_PREIMAGE_MATCH'||!is_array($target))
                return new WP_Error('mad4b_jetengine_native_preimage_changed','Journaled native row did not qualify under lock.');
            if($durable){
                $generation=$lifecycle::capture_owned_resource_generation($lease,$id);
                if(!is_array($generation))return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Native resource generation could not be captured.');
            }
            if($current!==$value){
                $table=$target['table'];$mid=$target['meta_id'];
                $affected=$wpdb->query($wpdb->prepare("UPDATE `{$table}` SET `{$field}`=%s WHERE meta_ID=%d AND object_ID=%d AND BINARY `{$field}`=BINARY %s LIMIT 1",$value,$mid,$id,$current));
                if($affected!==1||$wpdb->last_error)return new WP_Error('mad4b_jetengine_native_cas_failed','Native scalar CAS did not update the exact row.');
            }
            $after=$registry::inspect_owned_custom_post_meta(get_post_type($id).':'.$id,$lease,$field,true,['key'=>$field,'value'=>$value],true,$afterTarget);
            $lock=$after['range_lock_observation']??[];
            if(($after['scalar_parity']??null)!==true||($lock['storage_row_identity_sha256']??null)!==$preimage['storage_row_identity_sha256']||
                ($lock['resource_identity_sha256']??null)!==$preimage['resource_identity_sha256']||!is_array($afterTarget)||
                $afterTarget['other_columns_sha256']!==$target['other_columns_sha256']||$afterTarget['owner']!==$target['owner']||
                is_wp_error($guard::observe_owned_transaction($lease)))return new WP_Error('mad4b_jetengine_native_locked_readback_failed','Native scalar readback changed before commit.');
            if($durable&&(!$lifecycle::persist_owned_custom_object_intent($lease,$id,$field,$value,$preimage,$generation,$intent)||!is_array($intent)))
                return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Native cache intent could not be persisted; source transaction must roll back.');
            if(!$checkpoint('native_source_persisted',$lease))return new WP_Error('mad4b_jetengine_native_outbox_unavailable','Native journal checkpoint could not be persisted; source transaction must roll back.');
            $commit=$guard::commit($lease);$closed=true;
            if($commit!==true)return new WP_Error('mad4b_jetengine_native_commit_uncertain','Native transaction commit requires reconciliation.',['database_commit_confirmed'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
        } finally {
            if(!$closed&&$guard::rollback($lease)!==true)return new WP_Error('mad4b_jetengine_native_rollback_uncertain','Native transaction rollback requires reconciliation.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
        }
        // Never publish cache or hook effects before the database commit.
        $postcommitStage='cache';
        try {
            if($durable){
                require_once dirname(__DIR__).'/class-mad4b-scp-object-cache-diagnostics.php';
                $delivery=$externalCacheBefore===wp_using_ext_object_cache()?$lifecycle::recover_object_intents(1,$intent):[];
                if(($delivery['observed_absent']??0)!==1||($delivery['failed']??1)!==0||$externalCacheBefore!==wp_using_ext_object_cache())
                    return new WP_Error('mad4b_jetengine_native_cache_delivery_uncertain','Committed native cache intent requires reconciliation.',['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>false,'native_hooks_delivered'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            }else{
            $target['db']->reset_found_items_cache();
            $customDeleted=wp_cache_delete($target['owner']->get_cache_key($id),'jet_engine_custom_tables');
            $coreDeleted=wp_cache_delete($id,'post_meta');
            $externalCacheAfter=wp_using_ext_object_cache();
            // A local fallback read must never turn an unacknowledged persistent
            // invalidation into a successful mutation. For core cache absence,
            // reuse the reviewed native provider observation (false is ambiguous).
            $customConfirmed=$customDeleted===true;
            if($externalCacheAfter&&!$customConfirmed){
                require_once dirname(__DIR__).'/class-mad4b-scp-object-cache-diagnostics.php';
                $absence=MAD4B_SCP_Object_Cache_Diagnostics::observe_native_custom_post_meta_absence($id,$target['owner']);
                $customConfirmed=($absence['backend_absence_observed']??null)===true;
            }
            $coreConfirmed=$coreDeleted===true;
            if($externalCacheAfter&&!$coreConfirmed){
                require_once dirname(__DIR__).'/class-mad4b-scp-object-cache-diagnostics.php';
                $absence=MAD4B_SCP_Object_Cache_Diagnostics::observe_native_post_meta_absence($id);
                $coreConfirmed=($absence['backend_absence_observed']??null)===true;
            }
            if($externalCacheBefore!==$externalCacheAfter||($externalCacheAfter&&(!$customConfirmed||!$coreConfirmed)))
                return new WP_Error('mad4b_jetengine_native_cache_delivery_uncertain','Database commit succeeded but persistent cache invalidation was not confirmed. Reconcile cache delivery before retry.',[
                    'database_commit_confirmed'=>true,'cache_delivery_confirmed'=>false,'native_hooks_delivered'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            }
            $postcommitStage='hooks';
            if(!$checkpoint('native_cache_confirmed')||!$checkpoint($current!==$value?'native_hooks_entered':'native_hooks_not_required'))
                return new WP_Error('mad4b_jetengine_native_effect_checkpoint_uncertain','Committed native effect checkpoint requires reconciliation.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            if($current!==$value){
                do_action('updated_post_meta',0,$id,$field,$value);
                do_action('updated_postmeta',0,$id,$field,$value);
                if(!$checkpoint('native_hooks_returned'))return new WP_Error('mad4b_jetengine_native_effect_checkpoint_uncertain','Native hooks returned but checkpoint could not be persisted.',['reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            }
            $postcommitStage='readback';
            $read=$registry::observe_native_field_parity($id,$field);
            if(($read['state']??null)==='SCALAR_VALUE_MATCH'&&($read['storage']??null)==='jetengine_custom_post_meta'&&
                ($read['resource_identity_sha256']??null)===$preimage['resource_identity_sha256']&&
                ($read['storage_row_identity_sha256']??null)===$preimage['storage_row_identity_sha256']&&
                ($read['native_state_sha256']??null)===hash('sha256',wp_json_encode(['exists'=>true,'value'=>$value],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)))return true;
        }catch(Throwable $e){
            if($postcommitStage==='cache')return new WP_Error('mad4b_jetengine_native_cache_delivery_uncertain','Committed native cache delivery is unconfirmed.',['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>false,'native_hooks_delivered'=>false,'reconciliation_required'=>true,'blind_retry_allowed'=>false]);
            if($postcommitStage==='hooks')return new WP_Error('mad4b_jetengine_native_hooks_uncertain','Committed native scalar hook delivery is incomplete or uncertain.',['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>true,'native_hooks_delivery_state'=>'entered_unconfirmed','reconciliation_required'=>true,'blind_retry_allowed'=>false]);
        }
        return new WP_Error('mad4b_jetengine_native_postcommit_uncertain','Committed native scalar requires reconciliation after cache/hook readback.', ['database_commit_confirmed'=>true,'cache_delivery_confirmed'=>true,'native_hooks_delivery_state'=>$current===$value?'not_required':'returned','reconciliation_required'=>true,'blind_retry_allowed'=>false]);
    }

	/**
	 * Internal exact-name bounded writer for behavioral recertification.
	 *
	 * The recertification wrapper resolves the method name from the target ability
	 * slug (`jetengine/update-post-meta` -> `update_post_meta`) and calls the
	 * adapter directly only after its own exact approval/candidate/capability
	 * preflight. Keep the public Ability callback above bound to
	 * update_post_meta_value so this method does not create a second MCP surface.
	 */
	public function update_post_meta( $input ) {
		return $this->update_post_meta_value( $input );
	}

	public function capture_reversible_state( $ability_name, array $input ) {
		if ( 'jetengine/update-existing-query' === $ability_name ) {
			if ( ! $this->is_available() ) return $this->unavailable_error();
			return MAD4B_SCP_Query_Executor::capture_query_state( $input );
		}
		if ( 'jetengine/update-post-meta' !== $ability_name ) return parent::capture_reversible_state( $ability_name, $input );
		if ( ! $this->is_available() ) return $this->unavailable_error();
		$id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0; $field = $this->validate_write_target( $id, $input );
		if ( is_wp_error( $field ) ) return $field;
		if ( 0 === strpos( $field, '_' ) && '_listing_data' !== $field ) return new WP_Error( 'mad4b_jetengine_protected_meta_not_reversible', 'Protected meta is excluded from the normal reversible JetEngine writer except for the bounded _listing_data contract.' );
		$observed = $this->single_post_meta_state( $id, $field ); if ( is_wp_error( $observed ) ) return $observed;
		$exists = $observed['exists']; $current = $observed['value'];
		if ( '_listing_data' === $field && ! $this->is_known_listing_data_target( $id, $current ) ) return new WP_Error( 'mad4b_jetengine_listing_data_target_invalid', 'The bounded _listing_data contract is limited to known JetEngine Listing posts.' );
		return array( 'target_type' => 'jetengine-post-meta', 'target_id' => $id . ':' . $field, 'target' => array( 'post_id' => $id, 'field' => $field ), 'state' => array( 'exists' => $exists, 'value' => $current ) );
	}
	public function read_reversible_state( $ability_name, array $target ) {
		if ( 'jetengine/update-existing-query' === $ability_name ) {
			if ( ! $this->is_available() ) return $this->unavailable_error();
			return MAD4B_SCP_Query_Executor::read_query_state( $target );
		}
		if ( 'jetengine/update-post-meta' !== $ability_name ) return parent::read_reversible_state( $ability_name, $target );
		$id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0; $field = isset( $target['field'] ) ? $this->exact_field_name( $target['field'] ) : new WP_Error( 'mad4b_jetengine_invalid_field', 'Missing field.' );
		if ( is_wp_error( $field ) ) return $field;
		if ( ! $id || ! get_post( $id ) ) return new WP_Error( 'mad4b_post_missing', 'Post not found for JetEngine readback.' );
		if ( $this->is_sensitive_meta_key( $field ) ) return new WP_Error( 'mad4b_jetengine_reversible_meta_read_denied', 'Sensitive meta cannot participate in reversible JetEngine readback.' );
		$current = get_post_meta( $id, $field, true );
		if ( 0 === strpos( $field, '_' ) && ( '_listing_data' !== $field || ! $this->is_known_listing_data_target( $id, $current ) ) ) return new WP_Error( 'mad4b_jetengine_reversible_meta_read_denied', 'Protected meta is not eligible for reversible readback outside the bounded _listing_data contract.' );
		return $this->single_post_meta_state( $id, $field );
	}
	public function restore_reversible_state( $ability_name, array $target, array $state, array $record ) {
		if ( 'jetengine/update-existing-query' === $ability_name ) {
			if ( ! $this->is_available() ) return $this->unavailable_error();
			return MAD4B_SCP_Query_Executor::restore_query_state( $target, $state, $record );
		}
		if ( 'jetengine/update-post-meta' !== $ability_name ) return parent::restore_reversible_state( $ability_name, $target, $state, $record );
		$id = isset( $target['post_id'] ) ? absint( $target['post_id'] ) : 0; $field = isset( $target['field'] ) ? $this->exact_field_name( $target['field'] ) : new WP_Error( 'mad4b_jetengine_invalid_field', 'Missing field.' );
		if ( is_wp_error( $field ) ) return $field;
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) return new WP_Error( 'mad4b_jetengine_restore_denied', 'Current user cannot restore this post meta.' );
		if ( $this->is_sensitive_meta_key( $field ) ) return new WP_Error( 'mad4b_jetengine_restore_field_denied', 'Sensitive meta is not restorable through the JetEngine adapter contract.' );
		if ( ! array_key_exists( 'exists', $state ) || ! array_key_exists( 'value', $state ) ) return new WP_Error( 'mad4b_jetengine_restore_payload_invalid', 'JetEngine rollback state is incomplete.' );
		if ( 0 === strpos( $field, '_' ) ) {
			if ( '_listing_data' !== $field || empty( $state['exists'] ) || ! $this->is_known_listing_data_target( $id, $state['value'] ) || ! $this->is_safe_listing_data_value( $state['value'] ) ) {
				return new WP_Error( 'mad4b_jetengine_restore_field_denied', 'Protected meta restore is limited to a previously existing, bounded _listing_data state.' );
			}
		}
		return $this->restore_single_post_meta_state( $id, $field, $state );
	}
	private function validate_write_target( $id, array $input ) {
		$field = isset( $input['field'] ) ? $this->exact_field_name( $input['field'] ) : new WP_Error( 'mad4b_jetengine_invalid_field', 'Meta field is required.' );
		if ( is_wp_error( $field ) ) return $field;
		$post = get_post( $id );
		if ( ! $post ) return new WP_Error( 'mad4b_post_missing', 'Post not found.' );
		$value = array_key_exists( 'value', $input ) ? $input['value'] : null;
		if ( $this->is_sensitive_meta_key( $field ) && ! $this->can_write_sensitive_meta( $field, $id, $value ) ) return new WP_Error( 'mad4b_jetengine_sensitive_meta_write', 'Secret/authentication-like meta mutation is denied by default and requires an explicit site policy override.' );

		$observed = $this->single_post_meta_state( $id, $field ); if ( is_wp_error( $observed ) ) return $observed;
		$exists = $observed['exists']; $current = $observed['value'];
		$bounded_listing_data = false;
		if ( '_listing_data' === $field ) {
			$bounded_listing_data = $this->validate_listing_data_write( $id, $input, $exists, $current );
			if ( is_wp_error( $bounded_listing_data ) ) return $bounded_listing_data;
		}

		if ( 0 === strpos( $field, '_' ) && true !== $bounded_listing_data && ! apply_filters( 'mad4b_scp_allow_protected_meta_write', false, 'jetengine', $field, $id ) ) return new WP_Error( 'mad4b_jetengine_protected_meta', 'Protected meta writes are denied by default.' );
		$hash = $this->hash_value( $current );
		if ( $exists ) {
			$expected = isset( $input['expected_sha256'] ) ? strtolower( trim( (string) $input['expected_sha256'] ) ) : '';
			if ( '' === $expected || ! preg_match( '/^[a-f0-9]{64}$/', $expected ) || ! hash_equals( $hash, $expected ) ) return new WP_Error( 'mad4b_jetengine_stale_meta', 'Current meta SHA-256 is required.', array( 'current_sha256' => $hash ) );
		} else {
			if ( empty( $input['allow_create'] ) ) return new WP_Error( 'mad4b_jetengine_create_denied', 'This ability does not create undeclared meta unless explicitly requested.' );
			if ( ! current_user_can( 'manage_options' ) || ! apply_filters( 'mad4b_scp_allow_jetengine_meta_create', false, $field, $id, $value, get_current_user_id() ) ) return new WP_Error( 'mad4b_jetengine_create_policy_denied', 'Creating a new JetEngine/meta field requires administrator permission and an explicit site policy filter.' );
		}
		if ( true !== $bounded_listing_data && ! (bool) apply_filters( 'mad4b_scp_jetengine_field_write_allowed', false, $field, $id, $exists, $value, get_current_user_id() ) ) return new WP_Error( 'mad4b_jetengine_field_policy_denied', 'JetEngine field mutation is denied unless the exact field is explicitly allowlisted by site policy.' );
		return $field;
	}

	private function validate_listing_data_write( $id, array $input, $exists, $current ) {
		if ( ! $exists || ! empty( $input['allow_create'] ) ) return new WP_Error( 'mad4b_jetengine_listing_data_existing_only', 'The bounded _listing_data contract may update an existing value only; create is forbidden.' );
		if ( ! $this->is_known_listing_data_target( $id, $current ) ) return new WP_Error( 'mad4b_jetengine_listing_data_target_invalid', 'The bounded _listing_data contract is limited to known JetEngine Listing posts.' );
		$proposed = isset( $input['value'] ) ? $input['value'] : null;
		if ( ! is_array( $proposed ) || ! $this->is_safe_listing_data_value( $proposed ) ) return new WP_Error( 'mad4b_jetengine_listing_data_value_invalid', '_listing_data must remain a bounded, non-executable array.' );
		if ( ! array_key_exists( 'post_type', $current ) || ! array_key_exists( 'post_type', $proposed ) ) return new WP_Error( 'mad4b_jetengine_listing_data_post_type_missing', 'The bounded _listing_data contract requires an existing post_type field.' );
		$new_post_type = (string) $proposed['post_type'];
		if ( '' === $new_post_type || strlen( $new_post_type ) > 20 || sanitize_key( $new_post_type ) !== $new_post_type || ! post_type_exists( $new_post_type ) ) return new WP_Error( 'mad4b_jetengine_listing_data_post_type_invalid', 'The requested listing post_type must be an already registered canonical post type.' );
		$expected = $current;
		$expected['post_type'] = $new_post_type;
		if ( $expected != $proposed ) return new WP_Error( 'mad4b_jetengine_listing_data_scope_denied', 'The bounded _listing_data contract may change post_type only and must preserve every other field.' );
		return true;
	}

	private function is_known_listing_data_target( $id, $value ) {
		$post = get_post( absint( $id ) );
		if ( ! $post || 'jet-engine' !== (string) $post->post_type ) return false;
		if ( ! metadata_exists( 'post', absint( $id ), '_listing_data' ) || ! is_array( $value ) ) return false;
		return array_key_exists( 'post_type', $value );
	}

	private function is_safe_listing_data_value( $value, $depth = 0, &$count = 0 ) {
		if ( $depth > 8 || $count > 256 ) return false;
		++$count;
		if ( is_object( $value ) || is_resource( $value ) ) return false;
		if ( is_string( $value ) ) {
			if ( strlen( $value ) > 4096 ) return false;
			if ( false !== stripos( $value, '<?php' ) || preg_match( '/(?:^|;)O:\\d+:"/i', $value ) ) return false;
			return true;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( is_string( $key ) && strlen( $key ) > 191 ) return false;
				if ( ! $this->is_safe_listing_data_value( $item, $depth + 1, $count ) ) return false;
			}
			return true;
		}
		return is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_float( $value );
	}
}
