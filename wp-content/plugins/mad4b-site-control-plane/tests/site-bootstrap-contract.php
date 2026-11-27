<?php

define( 'ABSPATH', __DIR__ . '/' );

function add_action( $hook, $callback, $priority = 10 ) {}
function sanitize_key( $value ) {
	$value = strtolower( (string) $value );
	return preg_replace( '/[^a-z0-9_\-]/', '', $value );
}
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function esc_url_raw( $value, $protocols = null ) { return (string) $value; }
function wp_parse_url( $value, $component = -1 ) { return parse_url( $value, $component ); }

require dirname( __DIR__ ) . '/includes/class-mad4b-scp-site-bootstrap.php';

$fail = static function ( $message ) {
	fwrite( STDERR, 'FAIL site-bootstrap-contract: ' . $message . PHP_EOL );
	exit( 1 );
};
$check = static function ( $condition, $message ) use ( $fail ) { if ( ! $condition ) $fail( $message ); };

$base = array(
	'contract' => 'mad4b.site-content-bootstrap.v1',
	'site_uuid' => '11111111-2222-4333-8444-555555555555',
	'identity' => array( 'source_commit_sha' => str_repeat( 'a', 40 ) ),
	'wordpress_version' => '7.1.2',
	'active_languages' => array( 'en', 'fr' ),
	'content_types' => array( array( 'post_type' => 'post', 'public' => true, 'hierarchical' => false ) ),
	'taxonomies' => array(),
	'redirect_observations' => array(),
	'inventory_scope' => array( 'post_types' => array( 'post' ), 'post_statuses' => array( 'publish' ), 'max_items' => 10 ),
	'observed_at' => '2026-09-25T00:00:00Z',
	'historical_source_attribution' => 'observed_existing_content',
	'backfill_performed' => false,
	'intent_claims_created' => false,
	'artifacts_created' => false,
	'mutation_performed' => false,
	'authorizing' => false,
	'item_errors' => array(),
	'item_error_count' => 0,
	'item_errors_truncated' => false,
);

$items = array(
	array(
		'content_id' => 'site:post:2',
		'locale' => 'en',
		'object_type' => 'post',
		'object_id' => 2,
		'public_url' => 'https://example.test/a-2',
		'canonical_url' => 'https://example.test/a',
	),
	array(
		'content_id' => 'site:post:1',
		'locale' => 'en',
		'object_type' => 'post',
		'object_id' => 1,
		'public_url' => 'https://example.test/a-1',
		'canonical_url' => 'https://example.test/a',
	),
	array(
		'content_id' => 'site:post:3',
		'locale' => 'fr',
		'object_type' => 'post',
		'object_id' => 3,
		'public_url' => 'https://example.test/fr/a',
		'canonical_url' => 'https://example.test/a',
	),
	array(
		'content_id' => 'site:post:4',
		'locale' => 'en',
		'object_type' => 'post',
		'object_id' => 4,
		'public_url' => 'https://example.test/a-1',
		'canonical_url' => 'https://example.test/b',
	),
);

$snapshot = MAD4B_SCP_Site_Bootstrap::finalize_snapshot( $base, $items, 4, 10 );
$check( true === $snapshot['complete'], 'bounded complete inventory was not complete' );
$check( true === $snapshot['bounded'], 'snapshot lost bounded marker' );
$check( 4 === $snapshot['total_item_count'] && 4 === $snapshot['returned_item_count'], 'item counts mismatch' );
$check( false === $snapshot['mutation_performed'] && false === $snapshot['authorizing'], 'bootstrap became mutating/authorizing' );
$check( false === $snapshot['backfill_performed'], 'bootstrap silently backfilled artifacts' );
$check( false === $snapshot['intent_claims_created'], 'bootstrap silently created intents' );
$check( 1 === preg_match( '/^[a-f0-9]{64}$/', $snapshot['snapshot_sha256'] ), 'snapshot digest invalid' );

$collisions = $snapshot['collision_analysis'];
$check( 1 === count( $collisions['duplicate_canonicals_same_locale'] ), 'same-locale canonical duplicate not detected exactly once' );
$duplicate = $collisions['duplicate_canonicals_same_locale'][0];
$check( 'en' === $duplicate['locale'], 'same-locale canonical collision collapsed locale identity' );
$check( array( 'site:post:1', 'site:post:2' ) === $duplicate['content_ids'], 'canonical owner ordering drifted' );
$check( 1 === count( $collisions['cross_locale_shared_canonicals'] ), 'cross-locale shared canonical not observed' );
$check( array( 'en', 'fr' ) === $collisions['cross_locale_shared_canonicals'][0]['locales'], 'cross-locale languages collapsed' );
$check( false === $collisions['cross_locale_shared_canonical_is_automatic_conflict'], 'multilingual shared canonical was auto-labeled conflict' );
$check( false === $collisions['cannibalization_automatic_from_topic_overlap'], 'topic overlap became automatic cannibalization' );
$check( 1 === count( $collisions['duplicate_public_urls'] ), 'duplicate public URL not detected' );

# Item order and observation timestamp must not change state identity.
$base2 = $base;
$base2['observed_at'] = '2026-09-25T01:00:00Z';
$items2 = array_reverse( $items );
$snapshot2 = MAD4B_SCP_Site_Bootstrap::finalize_snapshot( $base2, $items2, 4, 10 );
$check( hash_equals( $snapshot['snapshot_sha256'], $snapshot2['snapshot_sha256'] ), 'snapshot identity depends on row order or observation clock' );

# A bounded partial inventory is truthfully blocked, never silently accepted as complete.
$partial = MAD4B_SCP_Site_Bootstrap::finalize_snapshot( $base, array_slice( $items, 0, 2 ), 4, 2 );
$check( false === $partial['complete'], 'partial bounded inventory became complete' );
$check( in_array( 'inventory_bound_exceeded_or_incomplete', $partial['blocking_reasons'], true ), 'partial inventory omitted blocker reason' );

# Per-item discovery failures are bounded partial evidence, not total snapshot failure.
$base_with_error = $base;
$base_with_error['item_errors'] = array( array( 'object_id' => 4, 'code' => 'synthetic_unreadable_item' ) );
$base_with_error['item_error_count'] = 1;
$partial_error = MAD4B_SCP_Site_Bootstrap::finalize_snapshot( $base_with_error, array_slice( $items, 0, 3 ), 4, 10 );
$check( false === $partial_error['complete'], 'item-level read failure was hidden as complete' );
$check( in_array( 'inventory_items_partially_unreadable', $partial_error['blocking_reasons'], true ), 'item-level read failure omitted bounded blocker' );
$check( 1 === $partial_error['item_error_count'], 'item error count drifted' );

# Remote ChatGPT transport must never receive an unbounded bootstrap payload.
$transport_base = $base;
$transport_base['pagination'] = array(
	'after_id' => 0,
	'requested_max_items' => 1000,
	'effective_page_items' => 5,
	'last_scanned_id' => 5,
	'query_has_more' => true,
);
$transport_base['transport'] = array(
	'contract' => 'mad4b.site-bootstrap-transport.v1',
	'response_byte_budget' => MAD4B_SCP_Site_Bootstrap::MAX_TRANSPORT_RESPONSE_BYTES,
	'page_item_cap' => MAD4B_SCP_Site_Bootstrap::MAX_TRANSPORT_PAGE_ITEMS,
	'compact_projection' => true,
);
$transport_base['snapshot_errors'] = array();
$transport_base['snapshot_error_count'] = 0;

$huge = $items[0];
$huge['title'] = str_repeat( 'Long title ', 100 );
$huge['internal_links'] = array();
$huge['outbound_links'] = array();
for ( $i = 0; $i < 80; $i++ ) {
	$huge['internal_links'][] = 'https://example.test/internal/' . $i . '?' . str_repeat( 'x', 300 );
	$huge['outbound_links'][] = 'https://external.example/path/' . $i . '?' . str_repeat( 'y', 300 );
}
$huge['internal_link_count'] = count( $huge['internal_links'] );
$huge['outbound_link_count'] = count( $huge['outbound_links'] );
$huge['taxonomy_assignments'] = array();
for ( $i = 0; $i < 80; $i++ ) {
	$huge['taxonomy_assignments'][] = array(
		'taxonomy' => 'category',
		'term_id' => $i + 1,
		'slug' => 'term-' . $i,
		'name' => str_repeat( 'Term ', 30 ) . $i,
	);
}
$huge['provider_observations'] = array( 'payload' => str_repeat( 'provider-data-', 1000 ) );
$huge['structured_data'] = array( 'payload' => str_repeat( 'structured-data-', 1000 ) );
$huge['seo'] = array(
	'source' => 'synthetic',
	'indexability' => 'unknown',
	'provider_observations' => array( 'payload' => str_repeat( 'seo-data-', 1000 ) ),
);

$transport = MAD4B_SCP_Site_Bootstrap::finalize_snapshot( $transport_base, array( $huge, $items[1], $items[2], $items[3] ), 20, 1000 );
$encoded_transport = wp_json_encode( $transport, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$check( is_string( $encoded_transport ) && strlen( $encoded_transport ) <= MAD4B_SCP_Site_Bootstrap::MAX_TRANSPORT_RESPONSE_BYTES, 'transport-safe snapshot exceeded byte budget' );
$check( false === $transport['complete'], 'paged transport projection became complete inventory' );
$check( 'returned_page_only' === $transport['collision_analysis']['scope'], 'partial transport collision scope became global' );
$check( ! empty( $transport['pagination']['next_after_id'] ), 'paged transport projection omitted continuation cursor' );
$check( in_array( 'inventory_pagination_required_or_active', $transport['blocking_reasons'], true ), 'paged transport projection omitted pagination blocker' );
$check( true === $transport['transport']['compact_projection'], 'transport projection lost compact marker' );
$check( $transport['transport']['response_bytes'] <= MAD4B_SCP_Site_Bootstrap::MAX_TRANSPORT_RESPONSE_BYTES, 'reported response bytes exceeded transport budget' );

# Cursor order must remain globally monotonic even when object types would sort differently.
$cursor_items = array( $items[0], $items[1], $items[2] );
$cursor_items[0]['object_id'] = 30;
$cursor_items[0]['object_type'] = 'aaa-type';
$cursor_items[1]['object_id'] = 10;
$cursor_items[1]['object_type'] = 'zzz-type';
$cursor_items[2]['object_id'] = 20;
$cursor_items[2]['object_type'] = 'mmm-type';
$cursor_base = $transport_base;
$cursor_base['pagination']['after_id'] = 5;
$cursor_base['pagination']['last_scanned_id'] = 30;
$cursor_base['pagination']['query_has_more'] = true;
$cursor_page = MAD4B_SCP_Site_Bootstrap::finalize_snapshot( $cursor_base, $cursor_items, 20, 1000 );
$cursor_ids = array_values( array_map( static function ( $item ) { return (int) $item['object_id']; }, $cursor_page['items'] ) );
$check( array( 10, 20, 30 ) === $cursor_ids, 'transport page order drifted away from object-id cursor order' );
$check( 30 === (int) $cursor_page['pagination']['next_after_id'], 'continuation cursor did not advance to the greatest represented object ID' );
$check( (int) $cursor_page['pagination']['next_after_id'] > (int) $cursor_base['pagination']['after_id'], 'continuation cursor did not advance monotonically' );

$check( '' === MAD4B_SCP_Site_Bootstrap::normalize_url( 'javascript:alert(1)' ), 'unsafe non-http URL was retained' );
$check( 'https://example.test/path' === MAD4B_SCP_Site_Bootstrap::normalize_url( 'HTTPS://Example.Test/path' ), 'URL normalization drifted' );
$check( false === strpos( $source = file_get_contents( dirname( __DIR__ ) . '/includes/class-mad4b-scp-site-bootstrap.php' ), 'MAD4B_SCP_Site_Profile::canonical_origin()' ), 'bootstrap identity calls nonexistent Site Profile canonical_origin API' );
$check( false !== strpos( $source, 'MAD4B_SCP_Site_Profile::site_origin()' ), 'bootstrap identity does not use the canonical Site Profile origin API' );

$main = file_get_contents( dirname( __DIR__ ) . '/mad4b-site-control-plane.php' );
$servers = file_get_contents( dirname( __DIR__ ) . '/includes/class-mad4b-scp-servers.php' );
foreach ( array(
	"'mad4b/site-bootstrap-snapshot'",
	"'readonly' => true",
	"'destructive' => false",
	"'idempotent' => true",
	"'backfill_performed' => false",
	"'intent_claims_created' => false",
	"'artifacts_created' => false",
	"'cross_locale_shared_canonical_is_automatic_conflict' => false",
	"'inventory_items_partially_unreadable'",
	"'mad4b_bootstrap_item_exception'",
	"'site_identity_source'",
	"'portable_readonly_connection'",
	"'after_id'",
	"'mad4b.site-bootstrap-transport.v1'",
	"'transport_response_budget_applied'",
	"'inventory_pagination_required_or_active'",
	"'inventory_observations_partially_unreadable'",
	"MAX_TRANSPORT_RESPONSE_BYTES",
	"MAX_TRANSPORT_PAGE_ITEMS",
	"reset_db_error",
	"safe_snapshot_call",
	"compact_item_for_transport",
	"MAD4B_SCP_Portable_Readonly_Connection::bootstrap()",
	"MAD4B_SCP_Portable_Readonly_Connection::connection_uuid()",
) as $marker ) {
	$check( false !== strpos( $source, $marker ), 'bootstrap contract marker missing: ' . $marker );
}
$check( false !== strpos( $main, 'class-mad4b-scp-site-bootstrap.php' ), 'bootstrap runtime is not loaded' );
$check( false !== strpos( $servers, 'use MAD4B_SCP_Server_Core_Catalog;' ), 'original server catalog trait is not composed' );
require_once dirname( __DIR__ ) . '/includes/class-mad4b-scp-server-core-catalog.php';
class MAD4B_Site_Bootstrap_Catalog_Fixture {
    use MAD4B_SCP_Server_Core_Catalog;
    public static function catalog( $id ) { return self::declared_core_tools( $id ); }
    private static function write_tools() { return array(); }
}
class MAD4B_SCP_Admin_Remote_Parity { const ABILITY = 'fixture/parity'; }
$check( in_array( 'mad4b/site-bootstrap-snapshot', MAD4B_Site_Bootstrap_Catalog_Fixture::catalog( 'mad4b-read' ), true ), 'bootstrap snapshot is not declared on read plane' );
foreach ( array(
	'$wpdb->insert',
	'$wpdb->update',
	'$wpdb->delete',
	'wp_insert_post(',
	'wp_update_post(',
	'update_post_meta(',
	'delete_post_meta(',
	'wp_set_object_terms(',
	'update_option(',
	'delete_option(',
	'MAD4B_SCP_Site_Profile::save',
	'MAD4B_SCP_Site_Profile::update',
	'MAD4B_SCP_Site_Profile::enroll',
	'shell_exec(',
	'proc_open(',
) as $forbidden ) {
	$check( false === strpos( $source, $forbidden ), 'bootstrap contains forbidden mutation primitive: ' . $forbidden );
}

echo "mad4b.site-content-bootstrap.v1: PASS\n";
