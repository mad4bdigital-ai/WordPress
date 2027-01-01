<?php
/**
 * Admin tab renderer for MAD4B_SCP_Dynamic_Enrichment_Gate_Policies.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait MAD4B_SCP_Dynamic_Enrichment_Gate_Policies_Admin_Trait {
	public static function render_admin_tab( $menu_slug = 'mad4b-scp-dynamic-enrichment', $section = 'gate-policies' ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$policies   = self::get_policies();
		$post_types = get_post_types( array(), 'objects' );
		$edit_pt    = isset( $_GET['edit_policy'] ) ? sanitize_key( wp_unslash( $_GET['edit_policy'] ) ) : '';
		$editing    = ( $edit_pt && isset( $policies[ $edit_pt ] ) ) ? $policies[ $edit_pt ] : array();
		$rules      = class_exists( 'MAD4B_SCP_Dynamic_Enrichment_Rules' ) ? MAD4B_SCP_Dynamic_Enrichment_Rules::get_rules() : array();
		$audit_rule = isset( $_GET['audit_rule'] ) ? sanitize_title( wp_unslash( $_GET['audit_rule'] ) ) : '';
		$audit_res  = $audit_rule !== '' ? self::audit_existing_records( $audit_rule, 200 ) : null;
		$section       = in_array( $section, array( 'gate-policies', 'quality-tracks', 'field-aliases', 'all' ), true ) ? $section : 'gate-policies';
		$show_policies = ( $section === 'gate-policies' || $section === 'all' );
		$show_tracks   = ( $section === 'quality-tracks' || $section === 'all' );
		$show_aliases  = ( $section === 'field-aliases' || $section === 'all' );
		$edit_url_base = add_query_arg( array( 'page' => $menu_slug, 'tab' => $section === 'all' ? 'gate-policies' : $section ), admin_url( 'admin.php' ) );
		?>
		<?php if ( $show_policies ) : ?>
		<div class="notice notice-info inline" style="margin-top:12px;">
			<p><strong><?php echo esc_html__( 'Extraction Gate Guardrail:', 'mad4b-scp' ); ?></strong>
			<?php echo esc_html__( 'Every MCP / AI evidence submission is evaluated against its post-type Gate Policy. Core commercial keys', 'mad4b-scp' ); ?>
			<code><?php echo esc_html( implode( ', ', self::DEFAULT_BLOCKED ) ); ?></code>
			<?php echo esc_html__( 'are permanently protected and cannot be removed from blocked_fields.', 'mad4b-scp' ); ?></p>
		</div>

		<div style="display:flex;justify-content:space-between;align-items:center;margin:16px 0 8px;">
			<h2 style="margin:0;"><?php echo esc_html__( 'Configured Gate Policies', 'mad4b-scp' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Reset all Gate Policies to defaults?');">
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="mad4b_scp_gate_policy_reset">
				<button type="submit" class="button"><?php echo esc_html__( 'Reset to Defaults', 'mad4b-scp' ); ?></button>
			</form>
		</div>

		<table class="widefat striped">
			<thead>
				<tr>
					<th>Post Type</th>
					<th>Label</th>
					<th>Required Fields</th>
					<th>Recommended</th>
					<th>Threshold</th>
					<th>Mode</th>
					<th>Blocked Keys</th>
					<th>Actions</th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $policies as $pt => $p ) :
				$req = (array) ( $p['required_fields'] ?? array() );
				$rec = (array) ( $p['recommended_fields'] ?? array() );
				$blk = (array) ( $p['blocked_fields'] ?? self::DEFAULT_BLOCKED );
				?>
				<tr>
					<td><code><?php echo esc_html( $pt ); ?></code></td>
					<td><?php echo esc_html( (string) ( $p['label'] ?? $pt ) ); ?></td>
					<td><strong><?php echo count( $req ); ?></strong><br><small><?php echo esc_html( implode( ', ', $req ) ); ?></small></td>
					<td><?php echo count( $rec ); ?></td>
					<td>&ge; <?php echo (int) ( $p['min_completeness_pct'] ?? 70 ); ?>% / <?php echo (int) ( $p['min_sources'] ?? 1 ); ?> src</td>
					<td><?php echo ! empty( $p['strict_mode'] ) ? '<strong style="color:#b32d2e;">Strict</strong>' : 'Advisory'; ?></td>
					<td><?php echo count( $blk ); ?></td>
					<td>
						<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'edit_policy', $pt, $edit_url_base ) ); ?>">Edit</a>
						<?php if ( $pt !== 'default' ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('Delete gate policy for <?php echo esc_js( $pt ); ?>?');">
								<?php wp_nonce_field( self::NONCE_ACTION ); ?>
								<input type="hidden" name="action" value="mad4b_scp_gate_policy_delete">
								<input type="hidden" name="post_type" value="<?php echo esc_attr( $pt ); ?>">
								<button type="submit" class="button button-small">Delete</button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2 style="margin-top:24px;"><?php echo $editing ? esc_html( 'Edit Gate Policy: ' . $editing['post_type'] ) : esc_html__( 'Add / Override Gate Policy', 'mad4b-scp' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( self::NONCE_ACTION ); ?>
			<input type="hidden" name="action" value="mad4b_scp_gate_policy_save">
			<table class="form-table">
				<tr>
					<th><label for="gp_post_type">Post Type</label></th>
					<td>
						<select id="gp_post_type" name="post_type">
							<option value="default" <?php selected( $editing['post_type'] ?? '', 'default' ); ?>>default — Fallback for all other post types</option>
							<?php foreach ( $post_types as $pt_key => $pt_obj ) : ?>
								<option value="<?php echo esc_attr( $pt_key ); ?>" <?php selected( $editing['post_type'] ?? 'properties', $pt_key ); ?>><?php echo esc_html( $pt_key . ' — ' . $pt_obj->label ); ?></option>
							<?php endforeach; ?>
						</select>
						<input name="custom_post_type" type="text" placeholder="or custom key" class="regular-text" style="max-width:180px;">
					</td>
				</tr>
				<tr><th><label for="gp_label">Label</label></th><td><input id="gp_label" name="label" type="text" class="regular-text" required value="<?php echo esc_attr( $editing['label'] ?? '' ); ?>"></td></tr>
				<tr><th><label for="gp_req">Required Fields</label></th><td><textarea id="gp_req" name="required_fields" rows="3" class="large-text" required placeholder="comma or newline separated"><?php echo esc_textarea( implode( ', ', (array) ( $editing['required_fields'] ?? array() ) ) ); ?></textarea><p class="description">Comma or newline separated field keys required for <code>PASS</code>.</p></td></tr>
				<tr><th><label for="gp_rec">Recommended Fields</label></th><td><textarea id="gp_rec" name="recommended_fields" rows="3" class="large-text" placeholder="comma or newline separated"><?php echo esc_textarea( implode( ', ', (array) ( $editing['recommended_fields'] ?? array() ) ) ); ?></textarea></td></tr>
				<tr><th><label for="gp_blk">Blocked Commercial Fields</label></th><td><textarea id="gp_blk" name="blocked_fields" rows="2" class="large-text"><?php echo esc_textarea( implode( ', ', (array) ( $editing['blocked_fields'] ?? self::DEFAULT_BLOCKED ) ) ); ?></textarea><p class="description">Default protected keys are always enforced automatically.</p></td></tr>
				<tr><th><label for="gp_pct">Min Completeness (%)</label></th><td><input id="gp_pct" name="min_completeness_pct" type="number" min="0" max="100" value="<?php echo esc_attr( (string) ( $editing['min_completeness_pct'] ?? 75 ) ); ?>"></td></tr>
				<tr><th><label for="gp_src">Min Valid Sources</label></th><td><input id="gp_src" name="min_sources" type="number" min="1" max="5" value="<?php echo esc_attr( (string) ( $editing['min_sources'] ?? 1 ) ); ?>"></td></tr>
				<tr><th>Strict Mode</th><td><label><input type="checkbox" name="strict_mode" value="1" <?php checked( ! empty( $editing['strict_mode'] ) ); ?>> Reject incomplete submissions instead of storing as <code>PARTIAL</code></label></td></tr>
			</table>
			<?php submit_button( $editing ? 'Update Gate Policy' : 'Save Gate Policy' ); ?>
		</form>

		<div style="background:#fff;border:1px solid #c3c4c7;padding:14px 16px;margin-top:24px;">
			<h2 style="margin-top:0;"><?php echo esc_html__( 'Live Gate Audit (Existing Research Records)', 'mad4b-scp' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
				<input type="hidden" name="page" value="<?php echo esc_attr( $menu_slug ); ?>">
				<input type="hidden" name="tab" value="gate-policies">
				<select name="audit_rule">
					<?php foreach ( $rules as $rid => $r ) : ?>
						<option value="<?php echo esc_attr( $rid ); ?>" <?php selected( $audit_rule, $rid ); ?>><?php echo esc_html( $rid . ' — ' . ( $r['label'] ?? '' ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button button-primary">Run Live Gate Audit</button>
			</form>
			<?php if ( is_array( $audit_res ) ) : ?>
				<p style="margin:12px 0 6px;">
					Audited: <strong><?php echo (int) $audit_res['total_audited']; ?></strong> |
					PASS: <strong style="color:#00a32a;"><?php echo (int) $audit_res['counts']['PASS']; ?></strong> |
					PARTIAL: <strong style="color:#dba617;"><?php echo (int) $audit_res['counts']['PARTIAL']; ?></strong> |
					BLOCKED: <strong style="color:#b32d2e;"><?php echo (int) $audit_res['counts']['BLOCKED']; ?></strong> |
					Avg Completeness: <strong><?php echo esc_html( (string) $audit_res['avg_completeness_pct'] ); ?>%</strong>
				</p>
				<?php if ( ! empty( $audit_res['top_missing_required'] ) ) : ?>
					<p style="margin:0;"><strong>Top Missing Required Fields:</strong>
					<?php
					$miss_parts = array();
					foreach ( $audit_res['top_missing_required'] as $mk => $mv ) {
						$miss_parts[] = $mk . ' (' . (int) $mv . ')';
					}
					echo esc_html( implode( ', ', $miss_parts ) );
					?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
			<?php
			$tracks        = self::get_quality_tracks();
			$edit_track_id = isset( $_GET['edit_track'] ) ? sanitize_key( wp_unslash( $_GET['edit_track'] ) ) : '';
			$edit_track    = ( $edit_track_id && isset( $tracks[ $edit_track_id ] ) ) ? $tracks[ $edit_track_id ] : array();
			$field_aliases = self::get_field_aliases();
			$edit_alias_k  = isset( $_GET['edit_alias'] ) ? sanitize_key( wp_unslash( $_GET['edit_alias'] ) ) : '';
			$edit_alias_v  = ( $edit_alias_k && isset( $field_aliases[ $edit_alias_k ] ) ) ? $field_aliases[ $edit_alias_k ] : array();
			?>
		<?php endif; ?>
		<?php if ( $show_tracks ) : ?>
			<div style="background:#fff;border:1px solid #c3c4c7;padding:14px 16px;margin-top:24px;">
				<h2 style="margin-top:0;"><?php echo esc_html__( 'Quality Tracks (DB Registry)', 'mad4b-scp' ); ?></h2>
				<table class="widefat striped">
					<thead><tr><th>ID</th><th>Label</th><th>Mode</th><th>Status</th><th>Fields</th><th>Score / Policy Keys</th><th>Excluded Types</th><th>Actions</th></tr></thead>
					<tbody>
					<?php foreach ( $tracks as $tid => $tr ) : ?>
						<tr>
							<td><code><?php echo esc_html( $tid ); ?></code></td>
							<td><?php echo esc_html( (string) ( $tr['label'] ?? $tid ) ); ?></td>
							<td><?php echo esc_html( (string) ( $tr['mode'] ?? 'fields' ) ); ?></td>
							<td><?php echo ! empty( $tr['enabled'] ) ? '<strong style="color:#00a32a;">Enabled</strong>' : 'Disabled'; ?></td>
							<td><small><?php echo esc_html( implode( ', ', (array) ( $tr['fields'] ?? array() ) ) ); ?></small></td>
							<td><small><?php echo esc_html( (string) ( $tr['score_field'] ?? '' ) . ' >= ' . (int) ( $tr['min_score'] ?? 0 ) . ' | ' . (string) ( $tr['policy_fields_key'] ?? '' ) . ' / ' . (string) ( $tr['policy_min_score_key'] ?? '' ) ); ?></small></td>
							<td><small><?php echo esc_html( implode( ', ', (array) ( $tr['excluded_post_types'] ?? array() ) ) ); ?></small></td>
							<td>
								<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'edit_track', $tid, $edit_url_base ) ); ?>">Edit</a>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('Delete track <?php echo esc_js( $tid ); ?>?');">
									<?php wp_nonce_field( self::NONCE_ACTION ); ?>
									<input type="hidden" name="action" value="mad4b_scp_quality_track_delete">
									<input type="hidden" name="track_id" value="<?php echo esc_attr( $tid ); ?>">
									<button type="submit" class="button button-small">Delete</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<h3><?php echo $edit_track ? esc_html( 'Edit Quality Track: ' . $edit_track_id ) : esc_html__( 'Add / Update Quality Track', 'mad4b-scp' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( self::NONCE_ACTION ); ?>
					<input type="hidden" name="action" value="mad4b_scp_quality_track_save">
					<table class="form-table">
						<tr><th><label for="qt_id">Track ID</label></th><td><input id="qt_id" name="track_id" type="text" class="regular-text" required value="<?php echo esc_attr( (string) ( $edit_track['id'] ?? '' ) ); ?>"></td></tr>
						<tr><th><label for="qt_label">Label</label></th><td><input id="qt_label" name="track_label" type="text" class="regular-text" value="<?php echo esc_attr( (string) ( $edit_track['label'] ?? '' ) ); ?>"></td></tr>
						<tr><th><label for="qt_mode">Mode</label></th><td><select id="qt_mode" name="track_mode"><option value="fields" <?php selected( (string) ( $edit_track['mode'] ?? 'fields' ), 'fields' ); ?>>fields</option><option value="languages" <?php selected( (string) ( $edit_track['mode'] ?? 'fields' ), 'languages' ); ?>>languages</option></select> &nbsp; <label><input type="checkbox" name="track_enabled" value="1" <?php checked( ! $edit_track || ! empty( $edit_track['enabled'] ) ); ?>> Enabled</label></td></tr>
						<tr><th><label for="qt_fields">Fields / Languages</label></th><td><textarea id="qt_fields" name="track_fields" rows="2" class="large-text"><?php echo esc_textarea( implode( ', ', (array) ( $edit_track['fields'] ?? array() ) ) ); ?></textarea></td></tr>
						<tr><th><label for="qt_score">Score Field / Min Score</label></th><td><input id="qt_score" name="track_score_field" type="text" placeholder="e.g. rank_math_seo_score" value="<?php echo esc_attr( (string) ( $edit_track['score_field'] ?? '' ) ); ?>"> <input name="track_min_score" type="number" min="0" max="100" value="<?php echo esc_attr( (string) ( $edit_track['min_score'] ?? 0 ) ); ?>" style="width:80px;"></td></tr>
						<tr><th><label for="qt_pfk">Policy Override Keys</label></th><td><input id="qt_pfk" name="track_policy_fields_key" type="text" placeholder="policy_fields_key" value="<?php echo esc_attr( (string) ( $edit_track['policy_fields_key'] ?? '' ) ); ?>"> <input name="track_policy_min_score_key" type="text" placeholder="policy_min_score_key" value="<?php echo esc_attr( (string) ( $edit_track['policy_min_score_key'] ?? '' ) ); ?>"></td></tr>
						<tr><th><label for="qt_excl">Excluded Post Types</label></th><td><input id="qt_excl" name="track_excluded_post_types" type="text" class="large-text" placeholder="comma separated" value="<?php echo esc_attr( implode( ', ', (array) ( $edit_track['excluded_post_types'] ?? array() ) ) ); ?>"></td></tr>
						<tr><th><label for="qt_aliases">Aliases (JSON)</label></th><td><textarea id="qt_aliases" name="track_aliases_json" rows="2" class="large-text code"><?php echo esc_textarea( ! empty( $edit_track['aliases'] ) ? wp_json_encode( $edit_track['aliases'] ) : '' ); ?></textarea></td></tr>
						<tr><th><label for="qt_ls">Language Sources (JSON)</label></th><td><textarea id="qt_ls" name="track_language_sources_json" rows="2" class="large-text code"><?php echo esc_textarea( ! empty( $edit_track['language_sources'] ) ? wp_json_encode( $edit_track['language_sources'] ) : '' ); ?></textarea></td></tr>
					</table>
					<?php submit_button( $edit_track ? 'Update Quality Track' : 'Save Quality Track' ); ?>
				</form>
			</div>

		<?php endif; ?>
		<?php if ( $show_aliases ) : ?>
			<div style="background:#fff;border:1px solid #c3c4c7;padding:14px 16px;margin-top:24px;">
				<h2 style="margin-top:0;"><?php echo esc_html__( 'Field Aliases (DB Registry)', 'mad4b-scp' ); ?></h2>
				<table class="widefat striped">
					<thead><tr><th>Canonical Field</th><th>Aliases</th><th>Actions</th></tr></thead>
					<tbody>
					<?php foreach ( $field_aliases as $cf => $al ) : ?>
						<tr>
							<td><code><?php echo esc_html( $cf ); ?></code></td>
							<td><small><?php echo esc_html( implode( ', ', (array) $al ) ); ?></small></td>
							<td>
								<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'edit_alias', $cf, $edit_url_base ) ); ?>">Edit</a>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('Delete alias for <?php echo esc_js( $cf ); ?>?');">
									<?php wp_nonce_field( self::NONCE_ACTION ); ?>
									<input type="hidden" name="action" value="mad4b_scp_field_alias_delete">
									<input type="hidden" name="canonical_field" value="<?php echo esc_attr( $cf ); ?>">
									<button type="submit" class="button button-small">Delete</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<h3><?php echo $edit_alias_k ? esc_html( 'Edit Field Alias: ' . $edit_alias_k ) : esc_html__( 'Add / Update Field Alias', 'mad4b-scp' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( self::NONCE_ACTION ); ?>
					<input type="hidden" name="action" value="mad4b_scp_field_alias_save">
					<table class="form-table">
						<tr><th><label for="fa_field">Canonical Field</label></th><td><input id="fa_field" name="canonical_field" type="text" class="regular-text" required value="<?php echo esc_attr( $edit_alias_k ); ?>"></td></tr>
						<tr><th><label for="fa_list">Aliases</label></th><td><textarea id="fa_list" name="field_aliases" rows="2" class="large-text" placeholder="comma or newline separated"><?php echo esc_textarea( implode( ', ', (array) $edit_alias_v ) ); ?></textarea></td></tr>
					</table>
					<?php submit_button( $edit_alias_k ? 'Update Field Alias' : 'Save Field Alias' ); ?>
				</form>
			</div>

		<?php endif; ?>
			<p style="margin:10px 0 0;color:#555;">
				MCP Abilities: <code>mad4b/enrichment-gate-policy-get</code>, <code>mad4b/enrichment-gate-audit-existing</code>
			</p>
		</div>
		<?php
	}
}
