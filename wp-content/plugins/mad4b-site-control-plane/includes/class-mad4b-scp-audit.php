<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-audit-integrity.php';
if ( ! class_exists( 'MAD4B_SCP_Execution_Evidence_Policy' ) ) require_once MAD4B_SCP_DIR . 'includes/class-mad4b-scp-execution-evidence-policy.php';

final class MAD4B_SCP_Audit {
	const LEGACY_OPTION = 'mad4b_scp_audit_log';
	const CHAIN = 'primary';
	const CONTRACT = 'mad4b.audit.v2';
	const SUMMARY_MAX_DEPTH = 3;
	const SUMMARY_MAX_ITEMS = 50;
	const SUMMARY_MAX_BYTES = 65536;
	const VERIFY_BATCH = 500;
	const SCALE_CONTRACT = 'mad4b.audit-scale.v1';
	const HIGH_VOLUME_THRESHOLD_EVENTS = 100000;

	private static $request_id = '';
	private static $pending_dispatch = array();

	public static function record( $ability, array $summary, $status = 'ok', $join_transaction = false ) {
		global $wpdb;
		// Never implicitly commit an unrecognized caller transaction.
		$join_transaction = (bool) $join_transaction || self::database_transaction_open();
		if ( ! $join_transaction ) {
			$safe = self::assert_standalone_transaction();
			if ( is_wp_error( $safe ) ) return $safe;
		}

		$storage = self::storage_status();
		if ( empty( $storage['ready'] ) ) {
			return new WP_Error(
				'mad4b_audit_storage_unavailable',
				'Append-only audit storage is unavailable or inconsistent.',
				array( 'audit' => $storage )
			);
		}

		$initialized = self::ensure_head_initialized();
		if ( is_wp_error( $initialized ) ) return $initialized;

		$summary_payload = self::summary_payload( $summary );
		if ( is_wp_error( $summary_payload ) ) return $summary_payload;

		$owns_transaction = ! $join_transaction;

		if ( $owns_transaction ) {
			$safe = self::assert_standalone_transaction();
			if ( is_wp_error( $safe ) ) return $safe;
			$started = $wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			if ( false === $started ) {
				return new WP_Error( 'mad4b_audit_transaction_start_failed', 'Unable to start append-only audit transaction.', array( 'db_error' => $wpdb->last_error ) );
			}
		}

		$entry = self::append_locked(
			sanitize_text_field( (string) $ability ),
			$summary_payload['summary'],
			$summary_payload['json'],
			sanitize_key( (string) $status )
		);
		if ( is_wp_error( $entry ) ) {
			if ( $owns_transaction ) $wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			return $entry;
		}

		if ( $owns_transaction ) {
			$committed = $wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			if ( false === $committed ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				return new WP_Error( 'mad4b_audit_commit_failed', 'Unable to commit append-only audit event.', array( 'db_error' => $wpdb->last_error ) );
			}
			self::dispatch_committed( $entry );
		} else {
			self::$pending_dispatch[] = $entry;
		}

		return $entry;
	}

	/**
	 * Initializes the singleton chain head outside an operational transaction.
	 * INSERT IGNORE is intentionally autocommit-safe so concurrent first requests
	 * converge on one row before any SELECT ... FOR UPDATE serialization begins.
	 */
	public static function ensure_head_initialized() {
		global $wpdb;

		if ( ! class_exists( 'MAD4B_SCP_Schema' ) ) {
			return new WP_Error( 'mad4b_audit_schema_unavailable', 'Audit schema is unavailable.' );
		}
		$t = MAD4B_SCP_Schema::tables();
		if ( empty( $t['audit_events'] ) || empty( $t['audit_heads'] ) ) {
			return new WP_Error( 'mad4b_audit_schema_unavailable', 'Audit tables are unavailable.' );
		}
		if ( ! MAD4B_SCP_Audit_Integrity::table_exists( $t['audit_events'] ) || ! MAD4B_SCP_Audit_Integrity::table_exists( $t['audit_heads'] ) ) {
			return new WP_Error( 'mad4b_audit_storage_unavailable', 'Append-only audit tables are missing.' );
		}
		if ( ! MAD4B_SCP_Audit_Integrity::transactional_table( $t['audit_events'] ) || ! MAD4B_SCP_Audit_Integrity::transactional_table( $t['audit_heads'] ) ) {
			return new WP_Error( 'mad4b_audit_transaction_required', 'Append-only audit storage requires transactional tables.' );
		}

		$legacy = MAD4B_SCP_Audit_Integrity::legacy_snapshot();
		if ( empty( $legacy['chain_valid'] ) ) {
			return new WP_Error( 'mad4b_audit_legacy_chain_invalid', 'Legacy audit history failed integrity verification.' );
		}

		$head = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t['audit_heads']} WHERE chain_name = %s LIMIT 1", self::CHAIN ),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		if ( ! $head ) {
			if ( self::database_transaction_open() ) {
				return new WP_Error( 'mad4b_audit_head_initialization_transaction_denied', 'Audit chain head must be initialized before joining an operational transaction.' );
			}
			$now = gmdate( 'Y-m-d H:i:s' );
			$inserted = $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$t['audit_heads']} (chain_name,sequence,entry_hash,legacy_anchor_sha256,legacy_chain_valid,legacy_entry_count,created_at,updated_at) VALUES (%s,0,%s,%s,%d,%d,%s,%s)",
					self::CHAIN,
					$legacy['anchor_sha256'],
					$legacy['anchor_sha256'],
					1,
					(int) $legacy['entry_count'],
					$now,
					$now
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			if ( false === $inserted ) {
				return new WP_Error( 'mad4b_audit_head_create_failed', 'Unable to initialize audit chain head.', array( 'db_error' => $wpdb->last_error ) );
			}
			$head = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$t['audit_heads']} WHERE chain_name = %s LIMIT 1", self::CHAIN ),
				ARRAY_A
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		}

		if ( ! $head ) {
			return new WP_Error( 'mad4b_audit_head_missing', 'Audit chain head could not be initialized.', array( 'db_error' => $wpdb->last_error ) );
		}
		return self::validate_head_legacy_anchor( $head, $legacy );
	}

	public static function transaction_committed() {
		$entries = self::$pending_dispatch;
		self::$pending_dispatch = array();
		foreach ( $entries as $entry ) self::dispatch_committed( $entry );
	}

	public static function transaction_rolled_back() {
		self::$pending_dispatch = array();
	}

	/** Standalone append must not terminate another transaction. Joined
	 * callers retain their original explicit dispatch responsibilities. */
	private static function assert_standalone_transaction() {
		if ( ! class_exists( 'MAD4B_SCP_Database_Transaction_Guard' ) )
			require_once __DIR__ . '/class-mad4b-scp-database-transaction-guard.php';
		$state = MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction();
		if ( is_wp_error( $state ) ) return new WP_Error(
			'mad4b_audit_unrecognized_transaction',
			'Audit append requires a standalone transaction or an explicit joined transaction owner.'
		);
		return true;
	}

	private static function database_transaction_open() {
		$known_open = class_exists( 'MAD4B_SCP_Budgets' )
			&& method_exists( 'MAD4B_SCP_Budgets', 'transaction_is_open' )
			&& MAD4B_SCP_Budgets::transaction_is_open();
		return (bool) apply_filters( 'mad4b_scp_database_transaction_open', $known_open );
	}

	public static function storage_status() {
		$status = MAD4B_SCP_Audit_Integrity::storage_status();
		if ( ! is_array( $status ) ) $status = array( 'ready' => false );
		$event_count = isset( $status['event_count'] ) ? (int) $status['event_count'] : 0;
		$status['retention_contract'] = 'mad4b.audit-retention.v1';
		$status['retention_mode'] = 'append_only_no_automatic_deletion';
		$status['automatic_deletion_enabled'] = false;
		$status['retention_review_threshold_events'] = self::HIGH_VOLUME_THRESHOLD_EVENTS;
		$status['retention_review_recommended'] = $event_count >= self::HIGH_VOLUME_THRESHOLD_EVENTS;
		$status['scale_contract'] = self::SCALE_CONTRACT;
		$status['append_integrity_mode'] = 'committed_count_head_tail_consistency';
		$status['append_integrity_event_count_guard'] = true;
		$status['append_count_index'] = 'chain_sequence';
		$status['full_chain_verification_mode'] = 'explicit_batched';
		$status['full_chain_verification_batch_events'] = self::VERIFY_BATCH;
		$status['full_chain_verification_on_append'] = false;
		$status['high_volume_threshold_events'] = self::HIGH_VOLUME_THRESHOLD_EVENTS;
		$status['high_volume_threshold_reached'] = $event_count >= self::HIGH_VOLUME_THRESHOLD_EVENTS;
		$status['high_volume_load_test_certified'] = false;
		$status['high_volume_load_test_required'] = $event_count >= self::HIGH_VOLUME_THRESHOLD_EVENTS;
		$status['redaction_contract'] = 'mad4b.audit-redaction.v1';
		$status['sensitive_key_redaction_enabled'] = true;
		$status['summary_max_depth'] = self::SUMMARY_MAX_DEPTH;
		$status['summary_max_items'] = self::SUMMARY_MAX_ITEMS;
		$status['summary_max_bytes'] = self::SUMMARY_MAX_BYTES;
		return $status;
	}

	public static function verify_chain() {
		return MAD4B_SCP_Audit_Integrity::verify_chain();
	}

	/** Bounded local checkpoint material for future independent attestation.
	 * The original chain already commits all preceding entries; this read does
	 * not timestamp, sign, publish or establish an independent trust anchor. */
	public static function observe_verified_chain_head():array {
		$out=['contract'=>'mad4b.audit-head-checkpoint-review.v1','state'=>'AUDIT_CHECKPOINT_UNAVAILABLE','authorizing'=>false,'independent_timestamp_verified'=>false,'external_anchor_verified'=>false,'historical_signature_verified'=>false];
		if(!current_user_can('manage_options')||!class_exists('MAD4B_SCP_Database_Transaction_Guard')||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)return $out;
		$head=self::storage_status();
		if(empty($head['ready'])||empty($head['head_initialized'])||$head['head_sequence']<1)return $out;
		// Use the existing audit scale boundary; high-volume verification is a separate qualification.
		if($head['event_count']>=self::HIGH_VOLUME_THRESHOLD_EVENTS){$out['state']='AUDIT_CHECKPOINT_SCALE_REVIEW_REQUIRED';return $out;}
		if(!self::verify_chain()){$out['state']='AUDIT_CHECKPOINT_CHAIN_INVALID';return $out;}
		if($head!==self::storage_status()){$out['state']='AUDIT_CHECKPOINT_HEAD_CHANGED';return $out;}
		$out['state']='LOCAL_AUDIT_CHAIN_HEAD_VERIFIED';$out['chain']=self::CHAIN;
		$out['sequence']=$head['head_sequence'];$out['entry_sha256']=$head['head_entry_hash'];
		$out['legacy_anchor_sha256']=$head['legacy_anchor_sha256'];$out['event_count']=$head['event_count'];
		$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}


	/** Compare a supplied checkpoint identity with the current verified local chain.
	 * Matching a prefix is not proof of when or by whom it was observed. */
	public static function observe_checkpoint_continuity(int $sequence,string $entryHash,string $legacyHash):array {
		global $wpdb;
		$out=['contract'=>'mad4b.audit-checkpoint-continuity-review.v1','state'=>'AUDIT_CHECKPOINT_IDENTITY_INVALID','authorizing'=>false,'external_anchor_verified'=>false,'independent_timestamp_verified'=>false,'historical_signature_verified'=>false];
		if($sequence<1||!preg_match('/^[a-f0-9]{64}$/D',$entryHash)||!preg_match('/^[a-f0-9]{64}$/D',$legacyHash))return $out;
		$head=self::observe_verified_chain_head();
		if($head['state']!=='LOCAL_AUDIT_CHAIN_HEAD_VERIFIED'){$out['state']=$head['state'];return $out;}
		if($sequence>$head['sequence']||$legacyHash!==$head['legacy_anchor_sha256']){$out['state']='AUDIT_CHECKPOINT_PREFIX_MISMATCH';return $out;}
		$t=MAD4B_SCP_Schema::tables();
		$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['audit_events']} WHERE chain_name=%s AND sequence=%d LIMIT 2",self::CHAIN,$sequence),ARRAY_A);
		if($wpdb->last_error||!is_array($rows)||count($rows)!==1){$out['state']='AUDIT_CHECKPOINT_PREFIX_UNAVAILABLE';return $out;}
		$entry=MAD4B_SCP_Audit_Integrity::row_to_entry($rows[0]);
		if(!is_array($entry)||$entry['sequence']!==$sequence||$entry['entry_hash']!==$entryHash||MAD4B_SCP_Audit_Integrity::entry_hash($entry)!==$entryHash){$out['state']='AUDIT_CHECKPOINT_PREFIX_MISMATCH';return $out;}
		if($head!==self::observe_verified_chain_head()){$out['state']='AUDIT_CHECKPOINT_CONTINUITY_CHANGED';return $out;}
		$out['state']='LOCAL_AUDIT_PREFIX_MATCH';$out['checkpoint_sequence']=$sequence;$out['checkpoint_sha256']=$entryHash;
		$out['legacy_anchor_sha256']=$legacyHash;$out['current_head_sequence']=$head['sequence'];$out['current_head_sha256']=$head['entry_sha256'];
		$out['subsequent_event_count']=$head['sequence']-$sequence;$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	/** Exact bounded lookup of the original verified adapter event. */
	public static function observe_reversible_mutation_receipt(string $mutation,string $ability,string $adapter,string $provider,string $targetType,string $targetId,string $before,string $after,string $envelope):array {
		global $wpdb;
		$out=['state'=>'AUDIT_RECEIPT_UNAVAILABLE','authorizing'=>false,'external_anchor_verified'=>false];
		if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9-]{36}$/D',$mutation)||
			!class_exists('MAD4B_SCP_Database_Transaction_Guard')||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)return $out;
		foreach([$before,$after,$envelope] as $sha)if(!preg_match('/^[a-f0-9]{64}$/D',$sha))return $out;
		$head=self::storage_status();if(empty($head['ready'])||empty($head['head_initialized'])||$head['event_count']>=self::HIGH_VOLUME_THRESHOLD_EVENTS)return $out;
		$t=MAD4B_SCP_Schema::tables();
		$read=static fn()=> $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['audit_events']} WHERE chain_name=%s AND ability=%s AND summary_json LIKE %s ORDER BY sequence DESC LIMIT 2",self::CHAIN,'mad4b/reversible-adapter-verified','%'.$wpdb->esc_like('"mutation_id":"'.$mutation.'"').'%'),ARRAY_A);
		$rows=$read();if($wpdb->last_error||!is_array($rows)||count($rows)!==1)return $out;
		$entry=MAD4B_SCP_Audit_Integrity::row_to_entry($rows[0]);
		$expected=['mutation_id'=>$mutation,'ability'=>$ability,'adapter'=>$adapter,'provider'=>$provider,'target_type'=>$targetType,'target_id'=>$targetId,'before_sha256'=>$before,'after_sha256'=>$after,'journal_envelope_sha256'=>$envelope];
		if(!is_array($entry)||$entry['status']!=='ok'||array_intersect_key($entry['summary'],$expected)!==$expected){$out['state']='AUDIT_RECEIPT_MISMATCH';return $out;}
		if(!self::verify_chain()){$out['state']='AUDIT_CHAIN_INVALID';return $out;}
		if($rows!==$read()||$wpdb->last_error||$head!==self::storage_status()){$out['state']='AUDIT_REVIEW_CHANGED';return $out;}
		$sequence=$entry['sequence'];$end=$head['head_sequence'];
		if(!is_int($sequence)||!is_int($end)||$sequence<1||$sequence>$end){$out['state']='AUDIT_REVIEW_CHANGED';return $out;}
		$out['state']='LOCAL_AUDIT_RECEIPT_MATCH';$out['receipt_sha256']=$entry['entry_hash'];$out['audit_head_sha256']=$head['head_entry_hash'];
		$out['receipt_sequence']=$sequence;$out['audit_head_sequence']=$end;$out['later_audit_event_count']=$end-$sequence;
		$out['later_audit_review_required']=$end>$sequence;
		// Audit order describes recorded events, not execution order or full coverage.
		$out['later_mutation_conflicts_excluded']=false;
		$out['suffix_review']=self::observe_receipt_suffix($entry,$head,$mutation,$targetId);
		if($head!==self::storage_status())return ['state'=>'AUDIT_REVIEW_CHANGED','authorizing'=>false,'external_anchor_verified'=>false];
		return $out;
	}

	/** Review recorded identifier hints only, within the already verified head.
	 * Neither a matching identifier nor an absent identifier proves an effect. */
	private static function observe_receipt_suffix(array $entry,array $head,string $mutation,string $targetId):array {
		global $wpdb;
		$out=['state'=>'AUDIT_SUFFIX_UNAVAILABLE','complete'=>false,'effect_scope_verified'=>false,'authorizing'=>false];
		$start=$entry['sequence'];$end=$head['head_sequence'];
		if($end-$start>256){$out['state']='AUDIT_SUFFIX_REVIEW_BOUND_EXCEEDED';return $out;}
		$t=MAD4B_SCP_Schema::tables();
		$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['audit_events']} WHERE chain_name=%s AND sequence>%d AND sequence<=%d ORDER BY sequence ASC LIMIT 256",self::CHAIN,$start,$end),ARRAY_A);
		if($wpdb->last_error||!is_array($rows)||count($rows)!==$end-$start)return $out;
		$resource=preg_match('/^([1-9][0-9]*):.+$/D',$targetId,$m)?$m[1]:null;
		$counts=['same_mutation_reference'=>0,'exact_target_identifier'=>0,'related_resource_identifier'=>0,'other_identifier'=>0,'unscoped_event'=>0];
		$previous=$entry['entry_hash'];$seq=$start;
		$scopes=['exact_declared_target'=>0,'same_declared_resource'=>0,'other_declared_resource'=>0,'unresolved'=>0];
		$dependencyReviews=[];$dependencyCache=[];$referenceScope=null;$referenceRead=false;
		foreach($rows as $row){
			$e=MAD4B_SCP_Audit_Integrity::row_to_entry($row);
			if(!is_array($e)||$e['sequence']!==++$seq||$e['previous_hash']!==$previous||$e['entry_hash']!==MAD4B_SCP_Audit_Integrity::entry_hash($e))return $out;
			$previous=$e['entry_hash'];$s=$e['summary'];$id=$s['target_id']??null;$post=$s['post_id']??null;
			if(($s['mutation_id']??null)===$mutation||($s['parent_mutation_id']??null)===$mutation||($s['recovery_mutation_id']??null)===$mutation)$kind='same_mutation_reference';
			elseif(is_string($id)&&$id===$targetId)$kind='exact_target_identifier';
			elseif($resource!==null&&($post===$resource||$id===$resource||(is_string($id)&&str_starts_with($id,$resource.':'))))$kind='related_resource_identifier';
			elseif((is_string($id)&&$id!=='')||(is_string($post)&&$post!==''))$kind='other_identifier';
			else $kind='unscoped_event';
			$counts[$kind]++;
			$scope=null;
			if($e['ability']==='mad4b/reversible-adapter-verified'&&$e['status']==='ok'&&is_callable(['MAD4B_SCP_Reversible_Adapter_Mutations','observe_journal_target_scope']))
				$scope=MAD4B_SCP_Reversible_Adapter_Mutations::observe_journal_target_scope($s);
			$scopeKind='unresolved';
			if(is_array($scope)&&$resource!==null){
				$scopeKind=(string)$scope['post_id']!==$resource?'other_declared_resource':(($scope['post_id'].':'.$scope['field'])===$targetId?'exact_declared_target':'same_declared_resource');
			}
			$scopes[$scopeKind]++;
			if(is_array($scope)){
				if(!$referenceRead){$referenceScope=MAD4B_SCP_Reversible_Adapter_Mutations::observe_journal_target_scope($entry['summary']);$referenceRead=true;}
				$cacheKey=hash('sha256',serialize($scope));
				if(!isset($dependencyCache[$cacheKey])&&count($dependencyCache)<8){
					$review=['state'=>'DEPENDENCY_OVERLAP_UNAVAILABLE'];
					if(is_array($referenceScope)&&is_callable(['MAD4B_SCP_Resource_Dependencies','observe_registered_meta_dependency_overlap']))
						$review=MAD4B_SCP_Resource_Dependencies::observe_registered_meta_dependency_overlap($referenceScope['ability'],$referenceScope['identity_selectors'],$scope['ability'],$scope['identity_selectors']);
					$dependencyCache[$cacheKey]=$review;
				}
				$review=$dependencyCache[$cacheKey]??['state'=>'DEPENDENCY_REVIEW_BOUND_EXCEEDED'];
				$dependencyReviews[]=['event_sequence'=>$e['sequence'],'event_sha256'=>$e['entry_hash'],'target_relation'=>$scopeKind,'current_overlap'=>$review];
			}
		}
		if($seq!==$end||$previous!==$head['head_entry_hash'])return $out;
		$out['state']='AUDIT_SUFFIX_IDENTIFIERS_OBSERVED';$out['complete']=true;$out['counts']=$counts;
		$out['declared_target_counts']=$scopes;$out['dependency_reviews']=$dependencyReviews;
		$out['suffix_sha256']=hash('sha256',serialize([$entry['entry_hash'],$previous,$counts,$scopes,$dependencyReviews]));return $out;
	}

	public static function tail( $limit = 50 ) {
		global $wpdb;
		$limit = max( 1, min( 200, absint( $limit ) ) );
		$status = self::storage_status();
		if ( empty( $status['tables_ready'] ) ) return array();
		$t = MAD4B_SCP_Schema::tables();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t['audit_events']} WHERE chain_name = %s ORDER BY sequence DESC LIMIT %d",
				self::CHAIN,
				$limit
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! is_array( $rows ) ) return array();
		$rows = array_reverse( $rows );
		$out = array();
		foreach ( $rows as $row ) {
			$entry = MAD4B_SCP_Audit_Integrity::row_to_entry( $row );
			if ( is_array( $entry ) ) $out[] = $entry;
		}
		return $out;
	}

	/**
	 * Bounded read-only lookup for candidate-binding evidence.
	 *
	 * This intentionally filters the append-only chain in PHP instead of exposing
	 * generic SQL/audit search. Selectors are exact and limited to binding events.
	 */
	public static function candidate_binding_events( array $selectors = array() ) {
		global $wpdb;
		$limit = isset( $selectors['limit'] ) ? max( 1, min( 200, absint( $selectors['limit'] ) ) ) : 50;
		$request_id = isset( $selectors['request_id'] ) ? substr( sanitize_text_field( (string) $selectors['request_id'] ), 0, 100 ) : '';
		$operation_id = isset( $selectors['operation_id'] ) ? strtolower( trim( (string) $selectors['operation_id'] ) ) : '';
		$event_id = isset( $selectors['event_id'] ) ? strtolower( trim( (string) $selectors['event_id'] ) ) : '';
		if ( '' !== $request_id && 1 !== preg_match( '/^[A-Za-z0-9._:-]{8,100}$/', $request_id ) ) return new WP_Error( 'mad4b_binding_audit_request_id_invalid', 'Binding audit request_id is invalid.' );
		if ( '' !== $operation_id && 1 !== preg_match( '/^[a-f0-9-]{36}$/', $operation_id ) ) return new WP_Error( 'mad4b_binding_audit_operation_id_invalid', 'Binding audit operation_id is invalid.' );
		if ( '' !== $event_id && 1 !== preg_match( '/^[a-f0-9-]{36}$/', $event_id ) ) return new WP_Error( 'mad4b_binding_audit_event_id_invalid', 'Binding audit event_id is invalid.' );

		$status = self::storage_status();
		if ( empty( $status['ready'] ) ) return new WP_Error( 'mad4b_binding_audit_storage_unavailable', 'Append-only audit storage is not ready.' );
		$t = MAD4B_SCP_Schema::tables();
		$allowed = array(
			'mad4b/staging-write-candidate-binding-authorized',
			'mad4b/staging-write-candidate-binding-complete',
			'mad4b/staging-write-candidate-binding-noop',
			'mad4b/staging-write-candidate-binding-rollback',
		);
		$where = array( 'chain_name = %s', 'ability IN (%s,%s,%s,%s)' );
		$args = array_merge( array( self::CHAIN ), $allowed );
		if ( '' !== $request_id ) {
			$where[] = 'request_id = %s';
			$args[] = $request_id;
		}
		if ( '' !== $event_id ) {
			$where[] = 'event_id = %s';
			$args[] = $event_id;
		}
		if ( '' !== $operation_id ) {
			$where[] = 'summary_json LIKE %s';
			$args[] = '%' . $wpdb->esc_like( '"operation_id":"' . $operation_id . '"' ) . '%';
		}
		$args[] = $limit;
		$sql = "SELECT * FROM {$t['audit_events']} WHERE " . implode( ' AND ', $where ) . ' ORDER BY sequence DESC LIMIT %d';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! is_array( $rows ) ) return new WP_Error( 'mad4b_binding_audit_lookup_failed', 'Binding audit lookup failed.', array( 'db_error' => $wpdb->last_error ) );
		$rows = array_reverse( $rows );
		$events = array();
		foreach ( $rows as $row ) {
			$entry = MAD4B_SCP_Audit_Integrity::row_to_entry( $row );
			if ( is_array( $entry ) ) $events[] = $entry;
		}
		return array(
			'contract' => 'mad4b.staging-write-candidate-binding-audit.v1',
			'read_only' => true,
			'mutation_performed' => false,
			'bounded_event_types' => $allowed,
			'chain' => self::CHAIN,
			'chain_valid' => self::verify_chain(),
			'head_consistent' => ! empty( $status['head_consistent'] ),
			'count' => count( $events ),
			'events' => $events,
		);
	}


	/**
	 * Bounded read-only recovery lookup for one governed execution attempt.
	 *
	 * This never searches arbitrary audit data. It exposes only execution
	 * checkpoint/terminal-receipt events correlated by a 64-hex attempt digest.
	 */
	public static function execution_checkpoint_events( $execution_attempt_sha256, $limit = 20 ) {
		global $wpdb;
		$attempt = strtolower( trim( (string) $execution_attempt_sha256 ) );
		$limit = max( 1, min( 50, absint( $limit ) ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $attempt ) ) {
			return new WP_Error( 'mad4b_execution_attempt_audit_identity_invalid', 'Execution attempt audit identity is invalid.' );
		}
		$status = self::storage_status();
		if ( empty( $status['ready'] ) ) return new WP_Error( 'mad4b_execution_attempt_audit_storage_unavailable', 'Append-only audit storage is not ready.' );
		$t = MAD4B_SCP_Schema::tables();
		$needle = '%' . $wpdb->esc_like( '"execution_attempt_sha256":"' . $attempt . '"' ) . '%';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t['audit_events']} WHERE chain_name = %s AND ability LIKE %s AND summary_json LIKE %s ORDER BY sequence DESC LIMIT %d",
				self::CHAIN,
				'mad4b/authorization:%',
				$needle,
				$limit
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( $wpdb->last_error || ! is_array( $rows ) ) return new WP_Error( 'mad4b_execution_attempt_audit_lookup_failed', 'Execution attempt audit lookup failed.', array( 'db_error' => $wpdb->last_error ) );
		$rows = array_reverse( $rows );
		$events = array();
		foreach ( $rows as $row ) {
			$entry = MAD4B_SCP_Audit_Integrity::row_to_entry( $row );
			if ( ! is_array( $entry ) ) continue;
			$summary = isset( $entry['summary'] ) && is_array( $entry['summary'] ) ? $entry['summary'] : array();
			if ( ! isset( $summary['execution_attempt_sha256'] ) || ! hash_equals( $attempt, strtolower( (string) $summary['execution_attempt_sha256'] ) ) ) continue;
			$reason = isset( $summary['reason_code'] ) ? sanitize_key( (string) $summary['reason_code'] ) : '';
			if ( ! in_array( $reason, array( 'execution_checkpoint', 'unified_execution_receipt_committed' ), true ) ) continue;
			$events[] = $entry;
		}
		// A verified newer chain cannot certify a lookup from an older head.
		$chain_valid = self::verify_chain();
		$head_consistent = ! empty( $status['head_consistent'] ) && $status === self::storage_status();
		return array(
			'contract' => 'mad4b.execution-attempt-audit.v1',
			'execution_attempt_sha256' => $attempt,
			'chain' => self::CHAIN,
			'chain_valid' => $chain_valid,
			'head_consistent' => $head_consistent,
			'count' => count( $events ),
			'scan_bound_reached' => count( $rows ) >= $limit,
			'events' => $events,
			'read_only' => true,
			'mutation_performed' => false,
		);
	}


	/** Observe the durable audit projection, not a reconstructed signed receipt.
	 * Audit normalization is intentionally lossy and must remain intact. */
	public static function observe_execution_receipt_projection(string $attempt):array {
		$out=['contract'=>'mad4b.execution-receipt-audit-projection.v1','state'=>'RECEIPT_PROJECTION_UNAVAILABLE','authorizing'=>false,
			'cryptographic_signature_verified'=>false,'operation_provenance_independently_verified'=>false,'external_anchor_verified'=>false];
		if(!current_user_can('manage_options')||!preg_match('/^[a-f0-9]{64}$/D',$attempt)||
			!class_exists('MAD4B_SCP_Database_Transaction_Guard')||MAD4B_SCP_Database_Transaction_Guard::assert_no_external_transaction()!==true)return $out;
		$head=self::storage_status();if(empty($head['ready'])||empty($head['head_initialized'])||$head['event_count']>=self::HIGH_VOLUME_THRESHOLD_EVENTS)return $out;
		$lookup=self::execution_checkpoint_events($attempt,50);
		if(is_wp_error($lookup)||empty($lookup['chain_valid'])||empty($lookup['head_consistent']))return $out;
		if(($lookup['scan_bound_reached']??true)||$lookup['count']>=50){$out['state']='RECEIPT_PROJECTION_BOUND_REACHED';return $out;}
		$events=array_values(array_filter($lookup['events'],static fn($e)=>($e['summary']['reason_code']??null)==='unified_execution_receipt_committed'));
		if(count($events)!==1){$out['state']=$events?'RECEIPT_PROJECTION_AMBIGUOUS':'RECEIPT_PROJECTION_NOT_FOUND';return $out;}
		$e=$events[0];$s=$e['summary'];$r=$s['execution_receipt']??null;$sha=$s['execution_receipt_sha256']??null;
		if(!is_array($r)||!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||($r['receipt_sha256']??null)!==$sha||
			($r['receipt_id']??null)!=='execution-receipt:v1:'.$sha||($r['contract']??null)!=='mad4b.execution-receipt.v1'||
			$e['status']!=='completed'||($s['crash_point']??null)!=='durable_receipt_committed'||
			($s['execution_receipt_signature_state']??null)!=='signed'||!is_string($r['ability']??null)||$e['ability']!=='mad4b/authorization:'.$r['ability']||
			!is_string($r['provider_id']??null)||!is_string($r['target_fingerprint']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['target_fingerprint'])){$out['state']='RECEIPT_PROJECTION_INCONSISTENT';return $out;}
		if($lookup!==self::execution_checkpoint_events($attempt,50)||$head!==self::storage_status()){$out['state']='RECEIPT_PROJECTION_CHANGED';return $out;}
		$out['state']='LOCAL_RECEIPT_PROJECTION_OBSERVED';$out['execution_attempt_sha256']=$attempt;$out['recorded_receipt_sha256']=$sha;
		$out['recorded_ability']=$r['ability'];$out['recorded_provider_id']=$r['provider_id'];$out['recorded_operation_target_fingerprint']=$r['target_fingerprint'];
		$out['audit_event_sha256']=$e['entry_hash'];$out['audit_head_sha256']=$head['head_entry_hash'];
		$out['audit_projection_is_lossy']=true;$out['review_sha256']=hash('sha256',serialize($out));return $out;
	}

	/**
	 * Exact bounded revocation lookup for idempotent outbox replay.
	 */
	public static function site_profile_revocation_events( $revocation_id, $profile_digest, $limit = 5 ) {
		global $wpdb;
		$revocation_id = strtolower( trim( (string) $revocation_id ) );
		$profile_digest = strtolower( trim( (string) $profile_digest ) );
		$limit = max( 1, min( 10, absint( $limit ) ) );
		if ( 1 !== preg_match( '/^(?:[a-f0-9]{32}|[a-f0-9-]{36})$/D', $revocation_id ) ) return new WP_Error( 'mad4b_site_profile_revocation_audit_id_invalid', 'Site Profile revocation_id is invalid.' );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $profile_digest ) ) return new WP_Error( 'mad4b_site_profile_revocation_audit_digest_invalid', 'Site Profile revocation digest is invalid.' );
		$status = self::storage_status();
		if ( empty( $status['ready'] ) ) return new WP_Error( 'mad4b_site_profile_revocation_audit_storage_unavailable', 'Append-only audit storage is not ready.' );
		$t = MAD4B_SCP_Schema::tables();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t['audit_events']} WHERE chain_name = %s AND ability = %s AND summary_json LIKE %s ORDER BY sequence DESC LIMIT %d",
				self::CHAIN,
				'mad4b/site-profile-write-disabled',
				'%' . $wpdb->esc_like( '"revocation_id":"' . $revocation_id . '"' ) . '%',
				$limit
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! is_array( $rows ) ) return new WP_Error( 'mad4b_site_profile_revocation_audit_lookup_failed', 'Site Profile revocation audit lookup failed.', array( 'db_error' => $wpdb->last_error ) );
		$events = array();
		foreach ( $rows as $row ) {
			$entry = MAD4B_SCP_Audit_Integrity::row_to_entry( $row );
			if ( ! is_array( $entry ) ) continue;
			$summary = isset( $entry['summary'] ) && is_array( $entry['summary'] ) ? $entry['summary'] : array();
			if ( ! isset( $summary['revocation_id'], $summary['profile_digest'] ) ) continue;
			if ( ! hash_equals( $revocation_id, strtolower( (string) $summary['revocation_id'] ) ) ) continue;
			if ( ! hash_equals( $profile_digest, strtolower( (string) $summary['profile_digest'] ) ) ) continue;
			$events[] = $entry;
		}
		return array(
			'contract' => 'mad4b.site-profile-revocation-audit.v1',
			'read_only' => true,
			'mutation_performed' => false,
			'revocation_id' => $revocation_id,
			'profile_digest' => $profile_digest,
			'count' => count( $events ),
			'events' => $events,
		);
	}


	/**
	 * Exact, bounded Site Profile mutation lookup used only by the deterministic
	 * pending-mutation reconciler. It never exposes a generic audit search surface.
	 */
	public static function site_profile_mutation_events( $ability, $mutation_id, $profile_digest, $limit = 5 ) {
		global $wpdb;
		$ability = trim( (string) $ability );
		$mutation_id = strtolower( trim( (string) $mutation_id ) );
		$profile_digest = strtolower( trim( (string) $profile_digest ) );
		$limit = max( 1, min( 10, absint( $limit ) ) );
		if ( '' === $ability || 1 !== preg_match( '#^[a-z0-9_/-]{1,191}$#D', $ability ) ) return new WP_Error( 'mad4b_site_profile_mutation_audit_action_invalid', 'Site Profile mutation audit action is invalid.' );
		if ( 1 !== preg_match( '/^(?:[a-f0-9]{32}|[a-f0-9-]{36})$/D', $mutation_id ) ) return new WP_Error( 'mad4b_site_profile_mutation_audit_id_invalid', 'Site Profile mutation_id is invalid.' );
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $profile_digest ) ) return new WP_Error( 'mad4b_site_profile_mutation_audit_digest_invalid', 'Site Profile mutation digest is invalid.' );
		$status = self::storage_status();
		if ( empty( $status['ready'] ) ) return new WP_Error( 'mad4b_site_profile_mutation_audit_storage_unavailable', 'Append-only audit storage is not ready.' );
		$t = MAD4B_SCP_Schema::tables();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$t['audit_events']} WHERE chain_name = %s AND ability = %s AND summary_json LIKE %s ORDER BY sequence DESC LIMIT %d",
				self::CHAIN,
				$ability,
				'%' . $wpdb->esc_like( '"mutation_id":"' . $mutation_id . '"' ) . '%',
				$limit
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! is_array( $rows ) ) return new WP_Error( 'mad4b_site_profile_mutation_audit_lookup_failed', 'Site Profile mutation audit lookup failed.', array( 'db_error' => $wpdb->last_error ) );
		$events = array();
		foreach ( $rows as $row ) {
			$entry = MAD4B_SCP_Audit_Integrity::row_to_entry( $row );
			if ( ! is_array( $entry ) ) continue;
			$summary = isset( $entry['summary'] ) && is_array( $entry['summary'] ) ? $entry['summary'] : array();
			if ( ! isset( $summary['mutation_id'], $summary['profile_digest'] ) ) continue;
			if ( ! hash_equals( $mutation_id, strtolower( (string) $summary['mutation_id'] ) ) ) continue;
			if ( ! hash_equals( $profile_digest, strtolower( (string) $summary['profile_digest'] ) ) ) continue;
			$events[] = $entry;
		}
		return array(
			'contract' => 'mad4b.site-profile-mutation-audit.v1',
			'read_only' => true,
			'mutation_performed' => false,
			'ability' => $ability,
			'mutation_id' => $mutation_id,
			'profile_digest' => $profile_digest,
			'count' => count( $events ),
			'events' => $events,
		);
	}


	/**
	 * Bounded read-only lookup for Context Review evidence.
	 *
	 * Only the exact Human and delegated AI review event types are queryable. Review-note text is not
	 * returned through this MCP-facing diagnostic; presence and SHA-256 are enough
	 * to prove rationale existed without widening the read surface.
	 */
    /** Exact original-owner AI content-QA receipt lookup. Never authorizes
     * publishing or privileged mutation. No caller-controlled SQL identifiers.
     */
    public static function native_owner_review_events(array $selector=array()) {
        global $wpdb;
        $domains=array('content_job','product_catalog','seo_metadata',
            'localization','design_template');
        $domain=(string)($selector['domain']??'');
        $event=(string)($selector['event_id']??'');
        $item=(string)($selector['item_id']??'');
        if(!in_array($domain,$domains,true) ||
           !preg_match('/^[a-f0-9-]{36}$/D',$event) ||
           !preg_match('/^[a-z0-9._:-]{1,128}$/D',$item))
            return new WP_Error('mad4b_ai_native_owner_receipt_selector_denied',
                'Exact original-owner review event selector required.');
        $ready=self::storage_status();
        if(empty($ready['ready']))return new WP_Error(
            'mad4b_ai_native_owner_audit_unavailable','Original audit unavailable.');
        $t=MAD4B_SCP_Schema::tables();
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$t['audit_events']} WHERE chain_name=%s AND ability=%s AND event_id=%s LIMIT 1",
            self::CHAIN,'mad4b/ai-native-owner-review-'.$domain,$event),ARRAY_A);
        if(!is_array($rows))return new WP_Error('mad4b_ai_native_owner_audit_read_failed',
            'Original review event query failed.');
        $out=array();
        foreach($rows as $row) {
            $entry=MAD4B_SCP_Audit_Integrity::row_to_entry($row);
            if(!is_array($entry)||($entry['summary']['item_id']??'')!==$item)continue;
            $out[]=$entry;
        }
        return array('contract'=>'mad4b.ai-native-owner-audit-readback.v1',
          'chain_valid'=>self::verify_chain(),
          'head_consistent'=>!empty($ready['head_consistent']),
          'events'=>$out,'count'=>count($out),'read_only'=>true,
          'mutation_performed'=>false,'publication_authorized'=>false);
    }

	public static function context_review_events( array $selectors = array() ) {
		global $wpdb;
		$limit = isset( $selectors['limit'] ) ? max( 1, min( 100, absint( $selectors['limit'] ) ) ) : 25;
		$request_id = isset( $selectors['request_id'] ) ? substr( sanitize_text_field( (string) $selectors['request_id'] ), 0, 100 ) : '';
		$event_id = isset( $selectors['event_id'] ) ? strtolower( trim( (string) $selectors['event_id'] ) ) : '';
		$asset_id = isset( $selectors['asset_id'] ) ? strtolower( trim( (string) $selectors['asset_id'] ) ) : '';
		$decision = isset( $selectors['decision'] ) ? sanitize_key( (string) $selectors['decision'] ) : '';
		$actor_type = isset( $selectors['actor_type'] ) ? sanitize_key( (string) $selectors['actor_type'] ) : '';
		if ( '' !== $request_id && 1 !== preg_match( '/^[A-Za-z0-9._:-]{8,100}$/', $request_id ) ) return new WP_Error( 'mad4b_context_review_audit_request_id_invalid', 'Context review audit request_id is invalid.' );
		if ( '' !== $event_id && 1 !== preg_match( '/^[a-f0-9-]{36}$/', $event_id ) ) return new WP_Error( 'mad4b_context_review_audit_event_id_invalid', 'Context review audit event_id is invalid.' );
		if ( '' !== $asset_id && 1 !== preg_match( '/^[a-f0-9]{64}$/', $asset_id ) ) return new WP_Error( 'mad4b_context_review_audit_asset_id_invalid', 'Context review audit asset_id is invalid.' );
		if ( '' !== $decision && ! in_array( $decision, array( 'approve', 'needs_changes', 'reject' ), true ) ) return new WP_Error( 'mad4b_context_review_audit_decision_invalid', 'Context review audit decision is invalid.' );
		if ( '' !== $actor_type && ! in_array( $actor_type, array( 'wp_admin', 'ai_agent' ), true ) ) return new WP_Error( 'mad4b_context_review_audit_actor_type_invalid', 'Context review audit actor_type is invalid.' );

		$status = self::storage_status();
		if ( empty( $status['ready'] ) ) return new WP_Error( 'mad4b_context_review_audit_storage_unavailable', 'Append-only audit storage is not ready.' );
		$t = MAD4B_SCP_Schema::tables();
		$where = array( 'chain_name = %s', '( ability = %s OR ability = %s )' );
		$args = array( self::CHAIN, 'mad4b/context-asset-review', 'mad4b/context-asset-ai-review' );
		if ( '' !== $request_id ) {
			$where[] = 'request_id = %s';
			$args[] = $request_id;
		}
		if ( '' !== $event_id ) {
			$where[] = 'event_id = %s';
			$args[] = $event_id;
		}
		if ( '' !== $asset_id ) {
			$where[] = 'summary_json LIKE %s';
			$args[] = '%' . $wpdb->esc_like( '"asset_id":"' . $asset_id . '"' ) . '%';
		}
		if ( '' !== $decision ) {
			$where[] = 'summary_json LIKE %s';
			$args[] = '%' . $wpdb->esc_like( '"decision":"' . $decision . '"' ) . '%';
		}
		if ( '' !== $actor_type ) {
			$where[] = 'summary_json LIKE %s';
			$args[] = '%' . $wpdb->esc_like( '"actor_type":"' . $actor_type . '"' ) . '%';
		}
		$args[] = $limit;
		$sql = "SELECT * FROM {$t['audit_events']} WHERE " . implode( ' AND ', $where ) . ' ORDER BY sequence DESC LIMIT %d';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! is_array( $rows ) ) return new WP_Error( 'mad4b_context_review_audit_lookup_failed', 'Context review audit lookup failed.', array( 'db_error' => $wpdb->last_error ) );
		$rows = array_reverse( $rows );
		$events = array();
		foreach ( $rows as $row ) {
			$entry = MAD4B_SCP_Audit_Integrity::row_to_entry( $row );
			if ( ! is_array( $entry ) ) continue;
			$summary = isset( $entry['summary'] ) && is_array( $entry['summary'] ) ? $entry['summary'] : array();
			$review_note = isset( $summary['review_note'] ) ? (string) $summary['review_note'] : '';
			unset( $summary['review_note'] );
			$summary['review_note_present'] = '' !== $review_note;
			$summary['review_note_sha256'] = '' !== $review_note ? hash( 'sha256', $review_note ) : '';
			$entry['summary'] = $summary;
			$events[] = $entry;
		}
		return array(
			'contract' => 'mad4b.context-review-audit.v2',
			'read_only' => true,
			'mutation_performed' => false,
			'bounded_event_types' => array( 'mad4b/context-asset-review', 'mad4b/context-asset-ai-review' ),
			'chain' => self::CHAIN,
			'chain_valid' => self::verify_chain(),
			'head_consistent' => ! empty( $status['head_consistent'] ),
			'count' => count( $events ),
			'events' => $events,
		);
	}

	private static function append_locked( $ability, array $summary, $summary_json, $status ) {
		global $wpdb;
		$t = MAD4B_SCP_Schema::tables();
		$head = self::lock_head();
		if ( is_wp_error( $head ) ) return $head;

		$sequence = (int) $head['sequence'] + 1;
		$previous_hash = (string) $head['entry_hash'];
		$event_id = wp_generate_uuid4();
		$occurred_at = gmdate( 'c' );
		$created_at = gmdate( 'Y-m-d H:i:s' );
		$entry = array(
			'contract' => self::CONTRACT,
			'chain' => self::CHAIN,
			'sequence' => $sequence,
			'event_id' => $event_id,
			'time' => $occurred_at,
			'request_id' => self::request_id(),
			'user_id' => get_current_user_id(),
			'ability' => $ability,
			'status' => $status,
			'summary' => $summary,
			'previous_hash' => $previous_hash,
		);
		$entry['entry_hash'] = MAD4B_SCP_Audit_Integrity::entry_hash( $entry );

		$inserted = $wpdb->insert(
			$t['audit_events'],
			array(
				'chain_name' => self::CHAIN,
				'sequence' => $sequence,
				'event_id' => $event_id,
				'occurred_at' => $occurred_at,
				'request_id' => $entry['request_id'],
				'user_id' => $entry['user_id'],
				'ability' => $ability,
				'status' => $status,
				'summary_json' => $summary_json,
				'previous_hash' => $previous_hash,
				'entry_hash' => $entry['entry_hash'],
				'created_at' => $created_at,
			),
			array( '%s','%d','%s','%s','%s','%d','%s','%s','%s','%s','%s','%s' )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( false === $inserted ) {
			return new WP_Error( 'mad4b_audit_append_failed', 'Unable to append audit event.', array( 'db_error' => $wpdb->last_error ) );
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$t['audit_heads']} SET sequence = %d, entry_hash = %s, updated_at = %s WHERE chain_name = %s AND sequence = %d AND entry_hash = %s",
				$sequence,
				$entry['entry_hash'],
				$created_at,
				self::CHAIN,
				(int) $head['sequence'],
				$previous_hash
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( 1 !== (int) $updated ) {
			return new WP_Error( 'mad4b_audit_head_conflict', 'Audit chain head changed unexpectedly during append.', array( 'db_error' => $wpdb->last_error ) );
		}

		return $entry;
	}

	private static function lock_head() {
		global $wpdb;
		$t = MAD4B_SCP_Schema::tables();
		$legacy = MAD4B_SCP_Audit_Integrity::legacy_snapshot();
		if ( empty( $legacy['chain_valid'] ) ) {
			return new WP_Error( 'mad4b_audit_legacy_chain_invalid', 'Legacy audit history failed integrity verification.' );
		}

		$head = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t['audit_heads']} WHERE chain_name = %s LIMIT 1 FOR UPDATE",
				self::CHAIN
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! $head ) {
			return new WP_Error( 'mad4b_audit_head_lock_failed', 'Unable to lock audit chain head.', array( 'db_error' => $wpdb->last_error ) );
		}
		return self::validate_head_legacy_anchor( $head, $legacy );
	}

	private static function validate_head_legacy_anchor( array $head, array $legacy ) {
		if ( empty( $head['legacy_chain_valid'] ) ) {
			return new WP_Error( 'mad4b_audit_legacy_chain_invalid', 'Stored legacy audit anchor is marked invalid.' );
		}
		if ( ! hash_equals( (string) $head['legacy_anchor_sha256'], (string) $legacy['anchor_sha256'] ) ) {
			return new WP_Error( 'mad4b_audit_legacy_anchor_drift', 'Legacy audit history changed after append-only migration.' );
		}
		return $head;
	}

	private static function summary_payload( array $summary ) {
		if ( class_exists( 'MAD4B_SCP_Structural_Redaction' ) ) $summary = MAD4B_SCP_Structural_Redaction::redact( $summary, 'audit_summary' );
		$clean = self::sanitize_summary_array( is_array( $summary ) ? $summary : array(), 0 );
		$json = wp_json_encode( $clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) return new WP_Error( 'mad4b_audit_summary_invalid', 'Audit summary could not be encoded.' );
		if ( strlen( $json ) > self::SUMMARY_MAX_BYTES ) {
			if ( ! class_exists( 'MAD4B_SCP_Execution_Evidence_Policy' ) ) {
				return new WP_Error( 'mad4b_audit_evidence_policy_unavailable', 'Oversized audit evidence cannot be compacted safely.' );
			}
			$compacted = MAD4B_SCP_Execution_Evidence_Policy::compact_audit_summary( $clean, self::SUMMARY_MAX_BYTES );
			if ( is_wp_error( $compacted ) ) return $compacted;
			$clean = $compacted['summary'];
			$json = $compacted['json'];
		}
		return array( 'summary' => $clean, 'json' => $json );
	}

	private static function request_id() {
		if ( '' !== self::$request_id ) return self::$request_id;
		$header = isset( $_SERVER['HTTP_X_REQUEST_ID'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REQUEST_ID'] ) ) : '';
		self::$request_id = $header && preg_match( '/^[A-Za-z0-9._:-]{8,100}$/', $header ) ? $header : wp_generate_uuid4();
		return self::$request_id;
	}

	private static function sanitize_summary_array( array $summary, $depth ) {
		if ( $depth > self::SUMMARY_MAX_DEPTH ) return array( '_truncated' => true );
		$clean = array();
		$count = 0;
		foreach ( $summary as $key => $value ) {
			if ( $count >= self::SUMMARY_MAX_ITEMS ) {
				$clean['_truncated'] = true;
				break;
			}
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) continue;
			if ( self::is_sensitive_summary_key( $key ) ) {
				$clean[ $key ] = '[REDACTED]';
				++$count;
				continue;
			}
			if ( is_array( $value ) ) {
				$clean[ $key ] = self::sanitize_summary_array( $value, $depth + 1 );
				++$count;
				continue;
			}
			if ( is_scalar( $value ) || null === $value ) {
				$string = is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value;
				$clean[ $key ] = substr( sanitize_text_field( $string ), 0, 500 );
				++$count;
			}
		}
		return $clean;
	}

	private static function is_sensitive_summary_key( $key ) {
		return 1 === preg_match( '/(?:pass(?:word)?|secret|token|api[_-]?key|consumer[_-]?key|access[_-]?key|client[_-]?key|auth|credential|private[_-]?key|cookie|refresh[_-]?token|jwt|authorization)/i', (string) $key );
	}

	private static function dispatch_committed( array $entry ) {
		try {
			do_action( 'mad4b_scp_audit_recorded', $entry );
			do_action( 'mad4b_scp_audit_committed', $entry );
		} catch ( Throwable $e ) {
			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( '[MAD4B SCP] Audit sink error: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}

		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[MAD4B SCP] ' . wp_json_encode( $entry ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}

// Register the native storage provider from its owning plugin.
add_filter('mad4b/platform/event_storage_providers',static function($entries){
 if(!is_array($entries)||!class_exists('MAD4B_SCP_Audit',false))return $entries;
 $status=MAD4B_SCP_Audit::storage_status();
 $entries[]=['id'=>'scp_audit','owner'=>'mad4b-site-control-plane',
  'append_only'=>true,'join_transaction'=>true,
  'ready'=>is_array($status)&&!empty($status['ready'])&&!empty($status['head_initialized'])];
 return $entries;
});
