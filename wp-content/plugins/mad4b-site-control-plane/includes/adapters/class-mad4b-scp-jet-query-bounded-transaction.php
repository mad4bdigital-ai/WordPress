<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * PRE-DEPLOYMENT SOURCE QUALIFICATION ONLY: not registered as a WordPress ability.
 * Explicitly bounded query-term CAS/rollback for an existing native JetEngine
 * Query Builder row. No provider write authority is granted by this file.
 *
 * Supports only one native posts query clause, target path
 * args.posts.tax_query[0].terms, with native query/term identities proved by
 * independently verified lookup. All operations require an injected storage
 * interface. The caller remains responsible for authorization and provider
 * behavioral certification before any production integration.
 */
final class MAD4B_SCP_Jet_Query_Bounded_Transaction {
	private static function error( $code ) { return new WP_Error( $code, $code ); }
	private static function uncertain( $code, $commit_attempted, $commit_acknowledged, $rollback_acknowledged ) {
		return new WP_Error( $code, $code, array(
			'reconciliation_required' => true,
			'blind_retry_allowed' => false,
			'commit_attempted' => $commit_attempted,
			'commit_acknowledged' => $commit_acknowledged,
			'rollback_acknowledged' => $rollback_acknowledged,
		) );
	}
	private static function raw_args( $row ) {
		if ( ! is_array( $row ) || ! isset( $row['args'] ) || ! is_string( $row['args'] ) ) return null;
		$data = @unserialize( $row['args'], array( 'allowed_classes' => false ) );
		return is_array( $data ) ? $data : null;
	}
	private static function sha( $text ) { return hash( 'sha256', $text ); }
	private static function row_sha( $row ) { ksort( $row ); return hash( 'sha256', serialize( $row ) ); }
	private static function term_proof( $decision, $resolver ) {
		if ( ! is_callable( $resolver ) || ! is_array( $decision['term_identity'] ?? null ) ) return false;
		$identity = $decision['term_identity'];
		if ( ! is_string( $identity['taxonomy'] ?? null ) || ! is_string( $identity['slug'] ?? null ) || ! is_string( $identity['language_code'] ?? null ) ) return false;
		$resolved = call_user_func( $resolver, (int) $decision['local_term_id'], $identity['taxonomy'] );
		return is_array( $resolved ) &&
			(string) ( $resolved['id'] ?? '' ) === (string) $decision['local_term_id'] &&
			( $resolved['slug'] ?? null ) === $identity['slug'] &&
			( $resolved['taxonomy'] ?? null ) === $identity['taxonomy'] &&
			( $resolved['language_code'] ?? null ) === $identity['language_code'];
	}
	public static function prepare( $row, $decision, $resolver ) {
		if ( ! is_array( $decision ) || ! is_array( $row ) ||
			! ctype_digit( (string) ( $row['id'] ?? '' ) ) || (int) $row['id'] < 1 ||
			( $row['status'] ?? null ) !== 'query' ||
			(string) $row['id'] !== (string) ( $decision['target_query_id'] ?? '' ) ) return self::error( 'query_exact_identity_mismatch' );
		$raw = $row['args'] ?? null;
		if ( ! is_string( $raw ) || ! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $decision['target_raw_args_sha256'] ?? '' ) ) ||
			! hash_equals( $decision['target_raw_args_sha256'], self::sha( $raw ) ) ) return self::error( 'query_exact_preimage_stale' );
		if ( ( $decision['field_path'] ?? null ) !== 'args.posts.tax_query[0].terms' ||
			! preg_match( '/^[1-9][0-9]*$/D', (string) ( $decision['local_term_id'] ?? '' ) ) ||
			! self::term_proof( $decision, $resolver ) ) return self::error( 'query_native_local_term_unverified' );
		$args = self::raw_args( $row );
		if ( ! is_array( $args ) || ( $args['query_type'] ?? null ) !== 'posts' ||
			! isset( $args['posts']['post_type'] ) || ! is_array( $args['posts']['post_type'] ) ||
			! isset( $args['posts']['tax_query'] ) || ! is_array( $args['posts']['tax_query'] ) ||
			count( $args['posts']['tax_query'] ) !== 1 || ! is_array( $args['posts']['tax_query'][0] ?? null ) ) return self::error( 'query_native_shape_unqualified' );
		$clause = $args['posts']['tax_query'][0];
		if ( ( $clause['taxonomy'] ?? null ) !== $decision['term_identity']['taxonomy'] ||
			( $clause['field'] ?? null ) !== 'term_id' || ( $clause['operator'] ?? null ) !== 'IN' ||
			! isset( $clause['_id'] ) || (string) $clause['_id'] !== (string) ( $decision['target_tax_clause_id'] ?? '' ) ) return self::error( 'query_native_clause_drift' );
		$dynamic_tax = $args['__dynamic_posts']['tax_query'] ?? array();
		if ( ! is_array( $dynamic_tax ) ) return self::error( 'query_dynamic_term_unqualified' );
		foreach ( $dynamic_tax as $entry ) {
			if ( ! is_array( $entry ) || ! empty( $entry ) ) return self::error( 'query_dynamic_term_unqualified' );
		}
		$old = $clause['terms'] ?? null;
		if ( ! is_string( $old ) && ! is_int( $old ) ) return self::error( 'query_native_term_not_scalar' );
		if ( ! preg_match( '/^(?:0|[1-9][0-9]*)$/D', (string) $old ) ||
			! in_array( (string) $old, array( '0', (string) $decision['local_term_id'] ), true ) ||
			( string ) $old !== (string) ( $decision['before'] ?? '' ) ) return self::error( 'query_native_value_drift' );
		$replacement = is_int( $old ) ? (int) $decision['local_term_id'] : (string) $decision['local_term_id'];
		$args['posts']['tax_query'][0]['terms'] = $replacement;
		if ( isset( $decision['candidate_args'] ) && $decision['candidate_args'] !== $args ) return self::error( 'query_candidate_plan_drift' );
		$after_raw = serialize( $args );
		$control = $decision['source_tax_clause_id'] ?? null;
		if ( ! is_string( $control ) || $control === '' ||
			! ( $decision['target_local_settings_preserved'] ?? false ) ||
			( $decision['write_admitted'] ?? true ) !== false ) return self::error( 'query_source_binding_unverified' );
		return array(
			'contract' => 'mad4b.jet-query.bounded-transaction.v1',
			'query_id' => (int) $row['id'],
			'expected_row_sha256' => self::row_sha( $row ),
			'expected_args_sha256' => self::sha( $raw ),
			'expected_raw_args' => $raw,
			'candidate_raw_args' => $after_raw,
			'candidate_args_sha256' => self::sha( $after_raw ),
			'changed' => ( $after_raw !== $raw ),
			'write_admitted' => false,
			'mutation_performed' => false,
			'term_identity' => $decision['term_identity'],
		);
	}
	private static function validate_exact_delta( $old_raw, $new_raw, $term_identity, $reverse ) {
		// Re-derive the sole authorized data change at the executor boundary:
		// planner arrays and rollback receipts must NEVER be trusted as write scope.
		if ( ! is_string( $old_raw ) || ! is_string( $new_raw ) ||
			! is_array( $term_identity ) || ! is_string( $term_identity['taxonomy'] ?? null ) ||
			! is_string( $term_identity['slug'] ?? null ) || ! is_string( $term_identity['language_code'] ?? null ) ||
			$term_identity['taxonomy'] === '' || $term_identity['slug'] === '' ||
			$term_identity['language_code'] === '' ) return false;
		$old = @unserialize( $old_raw, array( 'allowed_classes' => false ) );
		$new = @unserialize( $new_raw, array( 'allowed_classes' => false ) );
		if ( ! is_array( $old ) || ! is_array( $new ) ||
			serialize( $old ) !== $old_raw || serialize( $new ) !== $new_raw ||
			( $old['query_type'] ?? null ) !== 'posts' ||
			! is_array( $old['posts']['post_type'] ?? null ) ||
			count( $old['posts']['post_type'] ) !== 1 ||
			! is_array( $old['posts']['tax_query'] ?? null ) ||
			count( $old['posts']['tax_query'] ) !== 1 ||
			! is_array( $old['posts']['tax_query'][0] ?? null ) ) return false;
		$clause = $old['posts']['tax_query'][0];
		if ( ( $clause['taxonomy'] ?? null ) !== $term_identity['taxonomy'] ||
			( $clause['field'] ?? null ) !== 'term_id' ||
			( $clause['operator'] ?? null ) !== 'IN' ||
			! isset( $clause['_id'] ) ) return false;
		$dynamic = $old['__dynamic_posts']['tax_query'] ?? array();
		if ( ! is_array( $dynamic ) ) return false;
		foreach ( $dynamic as $entry ) {
			if ( ! is_array( $entry ) || ! empty( $entry ) ) return false;
		}
		$before_term = $clause['terms'] ?? null;
		$after_term = $new['posts']['tax_query'][0]['terms'] ?? null;
		if ( ( ! is_string( $before_term ) && ! is_int( $before_term ) ) ||
			( ! is_string( $after_term ) && ! is_int( $after_term ) ) ||
			gettype( $before_term ) !== gettype( $after_term ) ) return false;
		if ( $reverse ) {
			if ( ! preg_match( '/^[1-9][0-9]*$/D', (string) $before_term ) || (string) $after_term !== '0' ) return false;
		} elseif ( (string) $before_term !== '0' ||
			! preg_match( '/^[1-9][0-9]*$/D', (string) $after_term ) ) return false;
		$old['posts']['tax_query'][0]['terms'] = $after_term;
		return $old === $new;
	}
	private static function native_local_term_proof( $before_raw, $after_raw, $identity, $reverse ) {
		$cls = 'MAD4B_SCP_Jet_Query_Native_Term_Resolver';
		if ( ! class_exists( $cls, false ) || ! method_exists( $cls, 'resolve' ) ||
			! is_array( $identity ) ) return false;
		$data = @unserialize( $reverse ? $before_raw : $after_raw, array( 'allowed_classes' => false ) );
		$numeric = is_array( $data ) ? ( $data['posts']['tax_query'][0]['terms'] ?? null ) : null;
		if ( ( ! is_string( $numeric ) && ! is_int( $numeric ) ) ||
			! preg_match( '/^[1-9][0-9]*$/D', (string) $numeric ) ||
			! is_string( $identity['taxonomy'] ?? null ) ) return false;
		$resolved = $cls::resolve( (int) $numeric, $identity['taxonomy'] );
		return is_array( $resolved ) &&
			(string) ( $resolved['id'] ?? '' ) === (string) $numeric &&
			( $resolved['taxonomy'] ?? null ) === $identity['taxonomy'] &&
			( $resolved['slug'] ?? null ) === ( $identity['slug'] ?? null ) &&
			( $resolved['language_code'] ?? null ) === ( $identity['language_code'] ?? null );
	}
	private static function write_once( $store, $id, $expected_row_sha, $expected_raw, $replacement_raw, $identity, $reverse = false ) {
		if ( ! self::validate_exact_delta( $expected_raw, $replacement_raw, $identity, $reverse ) )
			return self::error( 'query_transaction_unbounded_candidate' );
		if ( ! self::native_local_term_proof( $expected_raw, $replacement_raw, $identity, $reverse ) )
			return self::error( 'query_transaction_native_term_unverified' );
		if ( ! $store->begin() ) return self::error( 'query_transaction_unavailable' );
		$committed = false;
		$commit_attempted = false;
		try {
			$row = $store->read_for_update( $id );
			if ( ! is_array( $row ) || (string) ( $row['id'] ?? '' ) !== (string) $id ||
				( $row['status'] ?? null ) !== 'query' || self::row_sha( $row ) !== $expected_row_sha ||
				! hash_equals( self::sha( $expected_raw ), self::sha( $row['args'] ?? '' ) ) ) throw new RuntimeException( 'query_transaction_preimage_changed' );
			if ( $expected_raw !== ( $row['args'] ?? null ) ) throw new RuntimeException( 'query_transaction_exact_bytes_changed' );
			if ( ! self::native_local_term_proof( $expected_raw, $replacement_raw, $identity, $reverse ) )
				throw new RuntimeException( 'query_transaction_native_term_unverified' );
			if ( ! $store->cas_args( $id, $expected_raw, $replacement_raw ) ) throw new RuntimeException( 'query_transaction_cas_failed' );
			$after = $store->read_for_update( $id );
			$wanted = $row;
			$wanted['args'] = $replacement_raw;
			if ( ! is_array( $after ) || self::row_sha( $after ) !== self::row_sha( $wanted ) ||
				$after !== $wanted ) throw new RuntimeException( 'query_transaction_readback_mismatch' );
			$commit_attempted = true;
			if ( true !== $store->commit() ) throw new RuntimeException( 'query_transaction_commit_failed' );
			$committed = true;
			// A lock-scoped readback is not a committed-state observation.
			// Do not compensate or repeat a committed write if a later author
			// changed the row, or the independent readback is unavailable.
			$durable = $store->read_current( $id );
			if ( ! is_array( $durable ) || $durable !== $wanted )
				return self::uncertain( 'query_transaction_committed_readback_unavailable', true, true, null );
			return array( 'changed' => true, 'query_id' => $id,
				'cache_reset_ok' => ! method_exists( $store, 'cache_reset_ok' ) || $store->cache_reset_ok(),
				'before_sha256' => self::sha( $expected_raw ), 'after_sha256' => self::sha( $replacement_raw ),
				'rollback' => array( 'query_id' => $id, 'expected_row_sha256' => self::row_sha( $wanted ),
					'expected_raw_args' => $replacement_raw, 'restore_raw_args' => $expected_raw,
					'term_identity' => $identity ) );
		} catch ( Throwable $e ) {
			$known = array( 'query_transaction_preimage_changed',
				'query_transaction_exact_bytes_changed', 'query_transaction_cas_failed',
				'query_transaction_readback_mismatch', 'query_transaction_commit_failed',
				'query_transaction_native_term_unverified' );
			$code = in_array( $e->getMessage(), $known, true )
				? $e->getMessage() : 'query_transaction_internal_failure';
			// A failed or throwing rollback is not a confirmed restoration.
			// Preserve the uncertain outcome; callers must reconcile before retry.
			if ( ! $committed ) {
				try {
					$restored = $store->rollback();
				} catch ( Throwable $rollback_error ) {
					$restored = false;
				}
				if ( true !== $restored )
					return self::uncertain( 'query_transaction_rollback_unconfirmed', $commit_attempted, false, false );
				// A successful ROLLBACK after a failed COMMIT acknowledgement
				// does not prove that the server never committed.
				if ( $commit_attempted )
					return self::uncertain( 'query_transaction_commit_unconfirmed', true, false, true );
			} else {
				return self::uncertain( 'query_transaction_committed_readback_unavailable', true, true, null );
			}
			return self::error( $code );
		}
	}
	/**
	 * Internal candidate state for the existing reversible-adapter journal.
	 * This is not a registered ability, a stored receipt, or a write grant.
	 * Encode the serialized preimage losslessly for the journal's JSON envelope.
	 */
	public static function journal_state( $row ) {
		if ( ! is_array( $row ) || ! isset( $row['id'], $row['args'] ) ||
			! preg_match( '/^[1-9][0-9]*$/D', (string) $row['id'] ) ||
			(int) $row['id'] < 1 || (string) (int) $row['id'] !== (string) $row['id'] ||
			( $row['status'] ?? null ) !== 'query' || ! is_string( $row['args'] ) ||
			strlen( $row['args'] ) > 131072 ) return self::error( 'query_journal_state_invalid' );
		return array(
			'contract' => 'mad4b.jet-query.journal-state.v1',
			'query_id' => (string) $row['id'],
			'row_sha256' => self::row_sha( $row ),
			'args_base64' => base64_encode( $row['args'] ),
		);
	}
	private static function journal_state_hash( array $state ) {
		return hash( 'sha256', wp_json_encode( $state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
	/**
	 * Derive the existing bounded reverse-CAS receipt from the original
	 * journal's before/after hashes. This only plans; the central undo path
	 * must still verify ownership, provider admission, expiry and claim intent.
	 */
	public static function journal_restore_plan( $row, array $target, array $before, array $record ) {
		$current = self::journal_state( $row );
		if ( is_wp_error( $current ) ) return $current;
		$id = $current['query_id'];
		$identity = $target['term_identity'] ?? null;
		if ( ( $target['query_id'] ?? null ) !== $id ||
			( $record['target_type'] ?? null ) !== 'jetengine-query' ||
			( $record['target_id'] ?? null ) !== $id ||
			( $record['ability_name'] ?? null ) !== 'jetengine/update-existing-query' ||
			( $before['contract'] ?? null ) !== 'mad4b.jet-query.journal-state.v1' ||
			( $before['query_id'] ?? null ) !== $id ||
			! is_array( $identity ) || ! is_string( $before['args_base64'] ?? null ) ||
			! is_string( $before['row_sha256'] ?? null ) ||
			! is_string( $record['before_sha256'] ?? null ) ||
			! is_string( $record['after_sha256'] ?? null ) ||
			! hash_equals( $record['before_sha256'], self::journal_state_hash( $before ) ) ||
			! hash_equals( $record['after_sha256'], self::journal_state_hash( $current ) ) )
			return self::error( 'query_journal_binding_mismatch' );
		if ( strlen( $before['args_base64'] ) > 174764 )
			return self::error( 'query_journal_preimage_invalid' );
		$raw = base64_decode( $before['args_base64'], true );
		if ( ! is_string( $raw ) || base64_encode( $raw ) !== $before['args_base64'] )
			return self::error( 'query_journal_preimage_invalid' );
		$restored = $row;
		$restored['args'] = $raw;
		$reconstructed = self::journal_state( $restored );
		if ( is_wp_error( $reconstructed ) || $reconstructed !== $before )
			return self::error( 'query_journal_preimage_invalid' );
		if ( ! self::native_local_term_proof( $row['args'], $raw, $identity, true ) )
			return self::error( 'query_journal_term_unverified' );
		// A genuine journaled no-op requires no reverse transaction.
		if ( $current === $before )
			return array( 'changed' => false, 'authorizing' => false, 'mutation_performed' => false );
		if ( ! self::validate_exact_delta( $row['args'], $raw, $identity, true ) )
			return self::error( 'query_journal_restore_unbounded' );
		return array(
			'changed' => true, 'authorizing' => false, 'mutation_performed' => false,
			'receipt' => array(
				'query_id' => (int) $id,
				'expected_row_sha256' => $current['row_sha256'],
				'expected_raw_args' => $row['args'],
				'restore_raw_args' => $raw,
				'term_identity' => $identity,
			),
		);
	}
	private static function require_native_write_authority( $input = null, $record = null ) {
		// Never treat a planner's non-authorizing receipt as a write grant.
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) )
			return self::error( 'query_write_administrator_required' );
		$catalog = 'MAD4B_SCP_Provider_Compatibility_Certification';
		if ( ! class_exists( $catalog, false ) || ! method_exists( $catalog, 'mutation_guard' ) )
			return self::error( 'query_write_capability_not_registered' );
		$allowed = $catalog::mutation_guard( 'jetengine', 'jetengine/update-existing-query' );
		if ( true === $allowed ) return true;
		$probe = 'MAD4B_SCP_Provider_Behavioral_Recertification';
		if ( class_exists( $probe, false ) &&
			( ( is_array( $input ) && $probe::probe_context_allows( 'jetengine', 'jetengine/update-existing-query', $input ) ) ||
			  ( is_array( $record ) && ( $record['status'] ?? null ) === 'undo_pending' &&
			    ( $record['verification_code'] ?? null ) === 'undo_intent_claimed' && $probe::probe_query_undo_allows( $record ) ) ) ) return true;
		return self::error( 'query_write_capability_not_certified' );
	}
	public static function apply_isolated( $store, $prepared, $input = null ) {
		// An approved probe is bound to the exact input and prepared candidate.
		if ( is_array( $input ) && ( (string) ( $prepared['query_id'] ?? '' ) !== ( $input['query_id'] ?? null ) ||
			( $prepared['expected_args_sha256'] ?? null ) !== ( $input['expected_args_sha256'] ?? null ) ||
			( $prepared['term_identity'] ?? null ) !== array( 'taxonomy' => $input['taxonomy'] ?? null,
				'slug' => $input['term_slug'] ?? null, 'language_code' => $input['language_code'] ?? null ) ) )
			return self::error( 'query_transaction_input_binding_mismatch' );
		$authority = self::require_native_write_authority( $input );
		if ( true !== $authority ) return $authority;
		if ( ! is_array( $prepared ) || ( $prepared['contract'] ?? null ) !== 'mad4b.jet-query.bounded-transaction.v1' ||
			( $prepared['write_admitted'] ?? true ) !== false ) return self::error( 'query_transaction_contract_invalid' );
		if ( ! is_string( $prepared['expected_raw_args'] ?? null ) ||
			! is_string( $prepared['candidate_raw_args'] ?? null ) ||
			! hash_equals( (string) ( $prepared['expected_args_sha256'] ?? '' ), self::sha( $prepared['expected_raw_args'] ) ) ||
			! hash_equals( (string) ( $prepared['candidate_args_sha256'] ?? '' ), self::sha( $prepared['candidate_raw_args'] ) ) )
			return self::error( 'query_transaction_candidate_checksum_invalid' );
		if ( $prepared['changed'] === false && $prepared['candidate_raw_args'] === $prepared['expected_raw_args'] ) {
			// NO_OP is observable current state, not a stale planner assertion.
			// Re-read the row without a transaction; never claim already-correct
			// if another writer has since changed labels, args or the term identity.
			$id = $prepared['query_id'] ?? null;
			if ( ! is_int( $id ) || $id < 1 || ! is_object( $store ) ||
				! method_exists( $store, 'read_current' ) ||
				! is_string( $prepared['expected_row_sha256'] ?? null ) ||
				! preg_match( '/^[a-f0-9]{64}$/D', $prepared['expected_row_sha256'] ) ||
				! self::native_local_term_proof( $prepared['expected_raw_args'],
					$prepared['candidate_raw_args'], $prepared['term_identity'] ?? null, false ) )
				return self::error( 'query_transaction_noop_unverified' );
			$current = $store->read_current( $id );
			if ( ! is_array( $current ) || (string) ( $current['id'] ?? '' ) !== (string) $id ||
				( $current['status'] ?? null ) !== 'query' ||
				! hash_equals( $prepared['expected_row_sha256'], self::row_sha( $current ) ) ||
				( $current['args'] ?? null ) !== $prepared['expected_raw_args'] )
				return self::error( 'query_transaction_preimage_changed' );
			return array( 'changed' => false, 'query_id' => $id );
		}
		if ( $prepared['changed'] !== true )
			return self::error( 'query_transaction_contract_invalid' );
		return self::write_once( $store, $prepared['query_id'], $prepared['expected_row_sha256'],
			$prepared['expected_raw_args'], $prepared['candidate_raw_args'], $prepared['term_identity'] ?? null );
	}
	public static function restore_isolated( $store, $receipt, $record = null ) {
		if ( is_array( $record ) && (string) ( $receipt['query_id'] ?? '' ) !== ( $record['target_id'] ?? null ) )
			return self::error( 'query_restore_receipt_binding_mismatch' );
		$authority = self::require_native_write_authority( null, $record );
		if ( true !== $authority ) return $authority;
		if ( ! is_array( $receipt ) || ! ctype_digit( (string) ( $receipt['query_id'] ?? '' ) ) ||
			! is_string( $receipt['expected_raw_args'] ?? null ) || ! is_string( $receipt['restore_raw_args'] ?? null ) ||
			! preg_match( '/^[a-f0-9]{64}$/D', (string) ( $receipt['expected_row_sha256'] ?? '' ) ) ) return self::error( 'query_restore_receipt_invalid' );
		return self::write_once( $store, (int) $receipt['query_id'], $receipt['expected_row_sha256'],
			$receipt['expected_raw_args'], $receipt['restore_raw_args'], $receipt['term_identity'] ?? null, true );
	}
}
