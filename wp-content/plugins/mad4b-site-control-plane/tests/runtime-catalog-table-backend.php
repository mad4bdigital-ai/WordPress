<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
global $wpdb;

$fail = static function ( $message, $context = null ) {
	fwrite( STDERR, 'FAIL runtime-catalog-table-backend: ' . $message . ( null === $context ? '' : ' ' . wp_json_encode( $context ) ) . PHP_EOL );
	exit( 1 );
};
$check = static function ( $condition, $message, $context = null ) use ( $fail ) {
	if ( ! $condition ) $fail( $message, $context );
};

$check( class_exists( 'MAD4B_SCP_Catalog_Table_Backend' ) && class_exists( 'MAD4B_SCP_Catalog_Backend_Controller' ), 'Catalog table backend runtime is unavailable.' );
$check( MAD4B_SCP_Catalog_Table_Backend::ready(), 'Catalog table backend schema is not ready.', MAD4B_SCP_Schema::status( true ) );

$scope_a = MAD4B_SCP_Catalog_Backend_Controller::storage_scope();
$scope_b = MAD4B_SCP_Catalog_Backend_Controller::storage_scope();
$check( 64 === strlen( $scope_a ) && hash_equals( $scope_a, $scope_b ), 'Catalog storage scope is not stable within the site runtime.' );

$t = MAD4B_SCP_Schema::tables();
$projection_before = array(
	'binding' => MAD4B_SCP_ChatGPT_Tool_Projection::current_binding(),
	'abilities' => MAD4B_SCP_ChatGPT_Tool_Projection::projected_ability_names(),
);
sort( $projection_before['abilities'], SORT_STRING );
$protected_before = array(
	'projection' => $projection_before,
	'grants' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['grants']}" ),
	'approvals' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['approvals']}" ),
	'audit_events' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['audit_events']}" ),
	'site_profile' => get_option( MAD4B_SCP_Site_Profile::OPTION, null ),
);

$status_before = MAD4B_SCP_Catalog_Backend_Controller::status( $scope_a );
$check( 'options' === $status_before['authority_backend'], 'Disposable runtime must start with options catalog authority.', $status_before );

$key = 'ci.catalog-table.' . strtolower( wp_generate_uuid4() );
$value = array( 'contract' => 'ci.catalog-table-payload.v1', 'nonce' => hash( 'sha256', $key ) );
$store = new MAD4B_SCP_Catalog_Object_Store();
$store->put( $key, $value, 900 );
$store->flush();

$status = MAD4B_SCP_Catalog_Backend_Controller::status( $scope_a );
$shadow = isset( $status['shadow'] ) && is_array( $status['shadow'] ) ? $status['shadow'] : array();
$check( 'options' === $status['authority_backend'] && empty( $status['dual_authority'] ), 'Shadow publication created dual catalog authority.', $status );
$check( ! empty( $shadow['parity'] ) && ! empty( $shadow['options_logical_sha256'] ) && ! empty( $shadow['table_directory_sha256'] ) && ! empty( $shadow['table_fencing_token'] ), 'Options/table shadow parity evidence is incomplete.', $shadow );

$cutover = MAD4B_SCP_Catalog_Backend_Controller::cutover(
	$scope_a,
	$shadow['options_logical_sha256'],
	$shadow['table_directory_sha256'],
	(int) $shadow['table_fencing_token']
);
$check( ! is_wp_error( $cutover ) && 'table' === $cutover['authority_backend'] && empty( $cutover['dual_authority'] ), 'Bounded catalog cutover failed.', $cutover );

// Poison the legacy options object cache. Table-authoritative reads must ignore it.
wp_cache_set( MAD4B_SCP_Catalog_Object_Store::DIRECTORY, array( 'poisoned' => array( 'option'=>'missing', 'expires'=>time()+9999, 'bytes'=>1 ) ), 'options' );
wp_cache_set( 'notoptions', array( MAD4B_SCP_Catalog_Object_Store::DIRECTORY => true ), 'options' );
$table_reader = new MAD4B_SCP_Catalog_Object_Store();
$readback = $table_reader->get( $key );
$check( $value === $readback, 'Stale options/object cache hid or replaced the table-authoritative catalog object.', array( 'readback'=>$readback ) );

$table_status = MAD4B_SCP_Catalog_Table_Backend::status( $scope_a );
$check(
	! empty( $table_status['ready'] )
		&& (int)$table_status['object_count'] > 0
		&& (int)$table_status['physical_bytes'] > 0
		&& (int)$table_status['capacity_bytes'] >= (int)$table_status['physical_bytes']
		&& (int)$table_status['capacity_remaining_bytes'] === max( 0, (int)$table_status['capacity_bytes'] - (int)$table_status['physical_bytes'] ),
	'Table catalog bytes/capacity are not explicitly accounted.',
	$table_status
);

$allocation = $table_status['allocated_storage'] ?? array();
$check( 'object_payload_bytes_only' === $table_status['capacity_basis'] && ! empty( $allocation['estimated'] ) && 'available' === $allocation['state'], 'Physical allocation evidence is missing or misclassified.', $allocation );
$check( 3 === count( $allocation['tables'] ) && isset( $allocation['tables']['catalog_generations'] ), 'Generation allocation was not measured.', $allocation );
$check( $allocation['allocated_bytes'] === $allocation['data_bytes'] + $allocation['index_bytes'] && $allocation['allocated_bytes'] === array_sum( array_column( $allocation['tables'], 'allocated_bytes' ) ), 'Physical allocation totals do not reconcile.', $allocation );
$check( false === $allocation['maintenance']['automatic_rebuild'] && false === $allocation['maintenance']['free_bytes_are_reclaimable'], 'Storage evidence must never authorize a rebuild or claim reclaimable bytes.', $allocation );
foreach ( $allocation['tables'] as $role => $row ) {
	$check( array_key_exists( 'reported_free_bytes', $row ) && isset( $row['engine'] ), 'Table free-space evidence missing.', $role );
	$expected = null !== $row['reported_free_bytes'] && $row['reported_free_bytes'] >= 67108864 && $row['reported_free_bytes'] >= $row['allocated_bytes'] / 3;
	$check( $expected === in_array( $role, $allocation['maintenance']['candidate_roles'], true ), 'Maintenance candidate classification differs from evidence.', $role );
}

$rollback = MAD4B_SCP_Catalog_Backend_Controller::rollback( $scope_a );
$check( ! is_wp_error( $rollback ) && 'options' === $rollback['authority_backend'] && empty( $rollback['dual_authority'] ), 'Bounded catalog rollback failed.', $rollback );
$cutover_receipt = isset( $rollback['cutover'] ) && is_array( $rollback['cutover'] ) ? $rollback['cutover'] : array();
$retired = MAD4B_SCP_Catalog_Backend_Controller::retire_after_rollback(
	$scope_a,
	isset( $cutover_receipt['table_generation_id'] ) ? $cutover_receipt['table_generation_id'] : '',
	isset( $cutover_receipt['table_fencing_token'] ) ? (int)$cutover_receipt['table_fencing_token'] : 0,
	true
);
$check( ! is_wp_error( $retired ) && 'retired' === ( isset( $retired['retirement']['status'] ) ? $retired['retirement']['status'] : '' ), 'Catalog table retirement after rollback failed.', $retired );
$table_after_retirement = isset( $retired['table'] ) && is_array( $retired['table'] ) ? $retired['table'] : array();
$check(
	0 === (int)( isset( $table_after_retirement['generation_count'] ) ? $table_after_retirement['generation_count'] : -1 )
		&& 0 === (int)( isset( $table_after_retirement['orphan_bytes'] ) ? $table_after_retirement['orphan_bytes'] : -1 )
		&& 0 === (int)( isset( $table_after_retirement['referenced_bytes'] ) ? $table_after_retirement['referenced_bytes'] : -1 ),
	'Catalog retirement left scope generations or unaccounted/orphan capacity.',
	$table_after_retirement
);
wp_cache_delete( MAD4B_SCP_Catalog_Object_Store::DIRECTORY, 'options' );
wp_cache_delete( 'notoptions', 'options' );

// Reusing a valid identical lease must keep immutable generation and fence.
$lease_scope = hash( 'sha256', wp_generate_uuid4() );
$lease_store = new MAD4B_SCP_Catalog_Table_Backend( $lease_scope );
$lease_value = array( 'fixture'=>'lease-reuse' );
try {
	$lease_store->put( 'lease', $lease_value, 3600 );
	$first = $lease_store->flush();
	$check( ! is_wp_error( $first ), 'Initial lease publication failed.', $first );
	$expiry = $lease_store->expires( 'lease' );
	$lease_store->put( 'lease', $lease_value, 5400 );
	$second = $lease_store->flush();
	$check( ! is_wp_error( $second ) && $first['generation_id'] === $second['generation_id'] && (int)$first['fencing_token'] === (int)$second['fencing_token'] && $expiry === $lease_store->expires( 'lease' ), 'Identical valid lease created a new generation.', $second );
	$minimum = $expiry + 7200;
	$lease_store->put( 'lease', $lease_value, 3600, $minimum );
	$third = $lease_store->flush();
	$check( ! is_wp_error( $third ) && $third['generation_id'] !== $second['generation_id'] && $lease_store->expires( 'lease' ) >= $minimum, 'Explicit minimum expiry was not honored.', $third );
	$lease_store->put( 'lease', array( 'fixture'=>'changed' ), 3600 );
	$fourth = $lease_store->flush();
	$check( ! is_wp_error( $fourth ) && $fourth['generation_id'] !== $third['generation_id'], 'Changed payload failed to advance generation.', $fourth );
	$exact_expiry = time() + 1234;
	$lease_store->replace_directory( array( 'lease'=>array( 'value'=>array( 'fixture'=>'changed' ), 'expires'=>$exact_expiry ) ) );
	$shadow = $lease_store->flush();
	$check( ! is_wp_error( $shadow ) && $lease_store->expires( 'lease' ) === $exact_expiry, 'Shadow replacement did not preserve exact expiry.', $shadow );
} finally {
	// Retire this isolated fixture via its exact head, including its payloads.
	// Raw generation deletion would strand unexpired objects for the next Redis test.
	$fixture_head = $lease_store->head();
	if ( ! is_wp_error( $fixture_head ) && ! empty( $fixture_head['generation_id'] ) ) {
		$fixture_retired = $lease_store->retire_scope( $fixture_head['generation_id'], (int) $fixture_head['fencing_token'], true );
		$check( ! is_wp_error( $fixture_retired ) && 0 === (int) $fixture_retired['generation_count'], 'Exact fixture retirement failed.', $fixture_retired );
	}
}

// Verify publication over more than two insert batches and the final short batch.
$batch_scope = hash( 'sha256', wp_generate_uuid4() );
$batch_store = new MAD4B_SCP_Catalog_Table_Backend( $batch_scope );
try {
	for ( $i = 0; $i < 205; ++$i ) $batch_store->put( 'batch-' . $i, array( 'fixture'=>'batch-publication' ), 3600 );
	$batch_head = $batch_store->flush();
	$check( ! is_wp_error( $batch_head ), 'Batched generation publication failed.', $batch_head );
	$batch_rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['catalog_generations']} WHERE storage_scope_sha256=%s AND generation_id=%s", $batch_scope, $batch_head['generation_id'] ) );
	$check( 205 === $batch_rows && array( 'fixture'=>'batch-publication' ) === $batch_store->get( 'batch-204' ), 'Batched generation publication omitted rows.', $batch_rows );
} finally {
	// Retire this isolated fixture via its exact head, including its payloads.
	// Raw generation deletion would strand unexpired objects for the next Redis test.
	$fixture_head = $batch_store->head();
	if ( ! is_wp_error( $fixture_head ) && ! empty( $fixture_head['generation_id'] ) ) {
		$fixture_retired = $batch_store->retire_scope( $fixture_head['generation_id'], (int) $fixture_head['fencing_token'], true );
		$check( ! is_wp_error( $fixture_retired ) && 0 === (int) $fixture_retired['generation_count'], 'Exact fixture retirement failed.', $fixture_retired );
	}
}

// Disposable fixture: more than one GC batch; preserve current, previous and future rows.
$gc_scope = hash( 'sha256', wp_generate_uuid4() );
$gc_current = hash( 'sha256', $gc_scope . '|current' );
$gc_previous = hash( 'sha256', $gc_scope . '|previous' );
$gc_old = hash( 'sha256', $gc_scope . '|old' );
$gc_object = hash( 'sha256', $gc_scope . '|object' );
try {
	$check( 1 === $wpdb->query( $wpdb->prepare( "INSERT INTO {$t['catalog_heads']} (storage_scope_sha256,generation_id,directory_sha256,fencing_token,previous_generation_id,published_at,expires_at,updated_at) VALUES (%s,%s,%s,2,%s,UTC_TIMESTAMP(),UTC_TIMESTAMP(),UTC_TIMESTAMP())", $gc_scope, $gc_current, $gc_current, $gc_previous ) ), 'GC fixture head insert failed.' );
	$values = array();
	for ( $i = 0; $i < 501; ++$i ) $values[] = $wpdb->prepare( "(%s,%s,%s,%s,UTC_TIMESTAMP()-INTERVAL 1 DAY,UTC_TIMESTAMP())", $gc_old, $gc_scope, hash( 'sha256', $gc_scope . $i ), $gc_object );
	foreach ( array( $gc_current, $gc_previous ) as $generation ) $values[] = $wpdb->prepare( "(%s,%s,%s,%s,UTC_TIMESTAMP()-INTERVAL 1 DAY,UTC_TIMESTAMP())", $generation, $gc_scope, hash( 'sha256', $generation ), $gc_object );
	$values[] = $wpdb->prepare( "(%s,%s,%s,%s,UTC_TIMESTAMP()+INTERVAL 1 DAY,UTC_TIMESTAMP())", $gc_old, $gc_scope, hash( 'sha256', $gc_scope . '|future' ), $gc_object );
	$check( 504 === $wpdb->query( "INSERT INTO {$t['catalog_generations']} (generation_id,storage_scope_sha256,object_key_sha256,object_sha256,object_expires_at,created_at) VALUES " . implode( ',', $values ) ), 'GC fixture generation insert failed.' );
	$gc = MAD4B_SCP_Catalog_Table_Backend::collect_expired();
	$check( ! is_wp_error( $gc ) && $gc['generation_rows_deleted'] >= 501, 'GC did not drain more than one batch.', $gc );
	$remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['catalog_generations']} WHERE storage_scope_sha256=%s", $gc_scope ) );
	$check( 3 === $remaining, 'GC failed to retain current, previous and unexpired rows.', $remaining );
} finally {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$t['catalog_generations']} WHERE storage_scope_sha256=%s", $gc_scope ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$t['catalog_heads']} WHERE storage_scope_sha256=%s", $gc_scope ) );
}


$fixture_cleanup = MAD4B_SCP_Catalog_Table_Backend::status( $scope_a );
$check( 0 === (int) $fixture_cleanup['orphan_bytes'] && 0 === (int) $fixture_cleanup['generation_count'], 'Disposable table fixtures must leave no orphan bytes for the subsequent Redis test.', $fixture_cleanup );

$projection_after = array(
	'binding' => MAD4B_SCP_ChatGPT_Tool_Projection::current_binding(),
	'abilities' => MAD4B_SCP_ChatGPT_Tool_Projection::projected_ability_names(),
);
sort( $projection_after['abilities'], SORT_STRING );
$protected_after = array(
	'projection' => $projection_after,
	'grants' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['grants']}" ),
	'approvals' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['approvals']}" ),
	'audit_events' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['audit_events']}" ),
	'site_profile' => get_option( MAD4B_SCP_Site_Profile::OPTION, null ),
);
$check( $protected_before === $protected_after, 'Catalog backend cutover/rollback mutated governance authority or Site Profile state.', array( 'before'=>$protected_before, 'after'=>$protected_after ) );

echo "mad4b.catalog-table-backend.runtime.v1: PASS\n";
