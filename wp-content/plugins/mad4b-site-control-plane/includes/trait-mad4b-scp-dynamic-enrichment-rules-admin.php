<?php
/**
 * Admin navigation and page renderer for MAD4B_SCP_Dynamic_Enrichment_Rules.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait MAD4B_SCP_Dynamic_Enrichment_Rules_Admin_Trait {
	public static function suite_nav_groups() {
		$enrichment_url = add_query_arg( 'page', self::MENU_SLUG, admin_url( 'admin.php' ) );
		return array(
			'enrichment' => array(
				'label' => __( 'Enrichment & Quality', 'mad4b-scp' ),
				'items' => array(
					'rules'                            => array( 'label' => __( 'Rules & Queue', 'mad4b-scp' ), 'url' => add_query_arg( 'tab', 'rules', $enrichment_url ) ),
					'gate-policies'                    => array( 'label' => __( 'Gate Policies', 'mad4b-scp' ), 'url' => add_query_arg( 'tab', 'gate-policies', $enrichment_url ) ),
					'quality-tracks'                   => array( 'label' => __( 'Quality Tracks', 'mad4b-scp' ), 'url' => add_query_arg( 'tab', 'quality-tracks', $enrichment_url ) ),
					'field-aliases'                    => array( 'label' => __( 'Field Aliases', 'mad4b-scp' ), 'url' => add_query_arg( 'tab', 'field-aliases', $enrichment_url ) ),
					'mad4b-content-completeness'       => array( 'label' => __( 'Completeness & SEO', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-content-completeness' ) ),
					'mad4b-content-readiness-alerts'   => array( 'label' => __( 'Readiness Alerts', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-content-readiness-alerts' ) ),
					'mad4b-content-readiness-workflow' => array( 'label' => __( 'Follow-up & Notifications', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-content-readiness-workflow' ) ),
					'mad4b-frontend-impact-priority'   => array( 'label' => __( 'Impact Priority', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-frontend-impact-priority' ) ),
				),
			),
			'seo' => array(
				'label' => __( 'SEO & Search', 'mad4b-scp' ),
				'items' => array(
					'mad4b-search-intelligence'   => array( 'label' => __( 'Search Intelligence', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-search-intelligence' ) ),
					'mad4b-native-search-console' => array( 'label' => __( 'Search Console', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-native-search-console' ) ),
					'mad4b-dfsb-environments'     => array( 'label' => __( 'Dynamic SEO Envs', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-dfsb-environments' ) ),
					'mad4b-market-profiles'       => array( 'label' => __( 'Market Profiles', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-market-profiles' ) ),
					'mad4b-season-calendar'       => array( 'label' => __( 'Season Calendar', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-season-calendar' ) ),
					'mad4b-seo-opportunities'     => array( 'label' => __( 'SEO Opportunities', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-seo-opportunities' ) ),
					'mad4b-company-market-portfolio' => array( 'label' => __( 'Market Portfolio', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-company-market-portfolio' ) ),
				),
			),
			'research' => array(
				'label' => __( 'Research & AI', 'mad4b-scp' ),
				'items' => array(
					'mad4b-source-hub'             => array( 'label' => __( 'Source Hub', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-source-hub' ) ),
					'mad4b-firecrawl-provider'     => array( 'label' => __( 'Research Providers', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-firecrawl-provider' ) ),
					'mad4b-firecrawl-crawl-pages'  => array( 'label' => __( 'Crawl Pages', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-firecrawl-crawl-pages' ) ),
					'mad4b-growth-providers'       => array( 'label' => __( 'Growth Providers', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-growth-providers' ) ),
					'mad4b-ai-knowledge-workspace' => array( 'label' => __( 'AI & Knowledge', 'mad4b-scp' ), 'url' => admin_url( 'admin.php?page=mad4b-ai-knowledge-workspace' ) ),
				),
			),
		);
	}

	public static function render_suite_nav( $active = 'rules' ) {
		$groups = self::suite_nav_groups();
		echo '<div class="mad4b-suite-nav" role="navigation" aria-label="' . esc_attr__( 'Control Plane suite sections', 'mad4b-scp' ) . '" style="margin:12px 0 16px;padding:8px 10px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;display:flex;flex-direction:column;gap:6px;">';
		foreach ( $groups as $group_key => $group ) {
			$group_active = isset( $group['items'][ $active ] );
			echo '<div class="mad4b-suite-nav-group" data-group="' . esc_attr( $group_key ) . '" style="display:flex;flex-wrap:wrap;align-items:center;gap:4px;">';
			echo '<span style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:' . ( $group_active ? '#1d2327' : '#646970' ) . ';min-width:142px;">' . esc_html( $group['label'] ) . '</span>';
			foreach ( $group['items'] as $key => $item ) {
				$is_active = ( $active === $key );
				$style     = $is_active
					? 'padding:3px 8px;border-radius:3px;font-size:12px;font-weight:600;text-decoration:none;background:#2271b1;color:#fff;'
					: 'padding:3px 8px;border-radius:3px;font-size:12px;text-decoration:none;background:#f6f7f7;color:#2c3338;border:1px solid #dcdcde;';
				$current   = $is_active ? ' aria-current="page"' : '';
				echo '<a class="mad4b-suite-link' . ( $is_active ? ' nav-tab-active' : '' ) . '"' . $current . ' style="' . esc_attr( $style ) . '" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rules      = self::get_rules();
		$post_types = get_post_types( array(), 'objects' );
		$taxonomies = get_taxonomies( array(), 'objects' );
		$edit_id    = isset( $_GET['edit'] ) ? self::sanitize_rule_id( wp_unslash( $_GET['edit'] ) ) : '';
		$editing    = $edit_id && isset( $rules[ $edit_id ] ) ? $rules[ $edit_id ] : array();
		$notice     = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
		$detail     = isset( $_GET['detail'] ) ? sanitize_text_field( wp_unslash( $_GET['detail'] ) ) : '';
		$allowed_tabs = array( 'rules', 'gate-policies', 'quality-tracks', 'field-aliases' );
		$req_tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'rules';
		$active_tab   = in_array( $req_tab, $allowed_tabs, true ) ? $req_tab : 'rules';
		$base_url   = add_query_arg( 'page', self::MENU_SLUG, admin_url( 'admin.php' ) );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Dynamic Enrichment', 'mad4b-scp' ); ?></h1>
			<?php self::render_suite_nav( $active_tab ); ?>
			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo $notice === 'error' ? 'error' : 'success'; ?> is-dismissible">
					<p><?php echo esc_html( strtoupper( $notice ) . ( $detail ? ': ' . $detail : '' ) ); ?></p>
				</div>
			<?php endif; ?>
			<?php
			if ( in_array( $active_tab, array( 'gate-policies', 'quality-tracks', 'field-aliases' ), true ) ) {
				if ( class_exists( 'MAD4B_SCP_Dynamic_Enrichment_Gate_Policies' ) ) {
					MAD4B_SCP_Dynamic_Enrichment_Gate_Policies::render_admin_tab( self::MENU_SLUG, $active_tab );
				} else {
					echo '<div class="notice notice-error inline"><p>Gate Policies module not loaded.</p></div>';
				}
				echo '</div>';
				return;
			}
			?>
			<div class="notice notice-warning inline">
				<p><strong><?php echo esc_html__( 'Commercial Guardrail:', 'mad4b-scp' ); ?></strong>
				<?php echo esc_html__( 'Rules stage missing-data gaps as evidence-only records inside wp_mad4b_research_groups / wp_mad4b_research_records. Supplier costs, FX rates, markups, and unverified package_levels are never fabricated or auto-assigned.', 'mad4b-scp' ); ?></p>
			</div>

			<?php self::render_ai_connector_panel(); ?>
			<table class="widefat striped" style="margin-top:16px;">
				<thead>
					<tr>
						<th>ID / Label</th>
						<th>Post Type & Scope</th>
						<th>Check / Target</th>
						<th>Provider</th>
						<th>Coverage (Scope / Gaps / Staged)</th>
						<th>Status</th>
						<th>Actions</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $rules as $rule ) :
					$scan = self::scan_rule( $rule, 10 );
					$scope_n  = is_wp_error( $scan ) ? 0 : (int) $scan['total_scope'];
					$gaps_n   = is_wp_error( $scan ) ? 0 : (int) $scan['total_gaps'];
					$staged_n = is_wp_error( $scan ) ? 0 : (int) $scan['staged_count'];
					?>
					<tr>
						<td><strong><?php echo esc_html( $rule['id'] ); ?></strong><br><small><?php echo esc_html( $rule['label'] ); ?></small></td>
						<td><?php echo esc_html( $rule['post_type'] ); ?><?php if ( $rule['scope_taxonomy'] ) echo '<br><small>' . esc_html( $rule['scope_taxonomy'] . '=' . $rule['scope_term'] ) . '</small>'; ?></td>
						<td><?php echo esc_html( $rule['check_mode'] ); ?><br><code><?php echo esc_html( $rule['check_mode'] === 'missing_taxonomy' ? $rule['target_taxonomy'] : $rule['target_meta'] ); ?></code></td>
						<td><?php echo esc_html( $rule['provider_hint'] ); ?><br><small>AI: <?php echo esc_html( self::effective_ai_provider( $rule ) ); ?></small></td>
						<td><?php echo esc_html( $scope_n . ' / ' . $gaps_n . ' / ' . $staged_n ); ?></td>
						<td><?php echo $rule['enabled'] ? 'Enabled' : 'Paused'; ?></td>
						<td>
							<a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => self::MENU_SLUG, 'edit' => $rule['id'] ), admin_url( 'admin.php' ) ) ); ?>">Edit</a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
								<?php wp_nonce_field( self::NONCE_ACTION ); ?>
								<input type="hidden" name="action" value="mad4b_scp_dyn_enrich_toggle">
								<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>">
								<button class="button button-small" type="submit"><?php echo $rule['enabled'] ? 'Pause' : 'Enable'; ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
								<?php wp_nonce_field( self::NONCE_ACTION ); ?>
								<input type="hidden" name="action" value="mad4b_scp_dyn_enrich_stage">
								<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>">
								<input type="hidden" name="max_items" value="25">
								<button class="button button-small button-primary" type="submit">Stage (25)</button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('Delete rule?');">
								<?php wp_nonce_field( self::NONCE_ACTION ); ?>
								<input type="hidden" name="action" value="mad4b_scp_dyn_enrich_delete">
								<input type="hidden" name="rule_id" value="<?php echo esc_attr( $rule['id'] ); ?>">
								<button class="button button-small" type="submit">Delete</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php self::render_staged_queue_panel(); ?>
			<h2 style="margin-top:24px;"><?php echo $editing ? 'Edit Rule: ' . esc_html( $editing['id'] ) : 'Add Dynamic Enrichment Rule'; ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="mad4b_scp_dyn_enrich_save">
				<table class="form-table">
					<tr><th>Rule ID</th><td><input name="rule_id" type="text" class="regular-text" required value="<?php echo esc_attr( $editing['id'] ?? '' ); ?>"></td></tr>
					<tr><th>Label</th><td><input name="label" type="text" class="regular-text" required value="<?php echo esc_attr( $editing['label'] ?? '' ); ?>"></td></tr>
					<tr><th>Post Type</th><td><select name="post_type">
						<?php foreach ( $post_types as $pt => $obj ) : ?>
							<option value="<?php echo esc_attr( $pt ); ?>" <?php selected( $editing['post_type'] ?? 'properties', $pt ); ?>><?php echo esc_html( $pt . ' — ' . $obj->label ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>Scope Taxonomy / Term</th><td>
						<select name="scope_taxonomy"><option value="">(none)</option>
						<?php foreach ( $taxonomies as $tx => $obj ) : ?>
							<option value="<?php echo esc_attr( $tx ); ?>" <?php selected( $editing['scope_taxonomy'] ?? '', $tx ); ?>><?php echo esc_html( $tx ); ?></option>
						<?php endforeach; ?>
						</select>
						<input name="scope_term" type="text" placeholder="term slug" value="<?php echo esc_attr( $editing['scope_term'] ?? '' ); ?>">
					</td></tr>
					<tr><th>Exclude Taxonomy / Term</th><td>
						<select name="exclude_taxonomy"><option value="">(none)</option>
						<?php foreach ( $taxonomies as $tx => $obj ) : ?>
							<option value="<?php echo esc_attr( $tx ); ?>" <?php selected( $editing['exclude_taxonomy'] ?? '', $tx ); ?>><?php echo esc_html( $tx ); ?></option>
						<?php endforeach; ?>
						</select>
						<input name="exclude_term" type="text" placeholder="term slug" value="<?php echo esc_attr( $editing['exclude_term'] ?? '' ); ?>">
					</td></tr>
					<tr><th>Check Mode</th><td><select name="check_mode">
						<option value="missing_taxonomy" <?php selected( $editing['check_mode'] ?? 'missing_taxonomy', 'missing_taxonomy' ); ?>>missing_taxonomy</option>
						<option value="missing_meta" <?php selected( $editing['check_mode'] ?? '', 'missing_meta' ); ?>>missing_meta</option>
					</select></td></tr>
					<tr><th>Target Taxonomy</th><td><select name="target_taxonomy"><option value="">(none)</option>
						<?php foreach ( $taxonomies as $tx => $obj ) : ?>
							<option value="<?php echo esc_attr( $tx ); ?>" <?php selected( $editing['target_taxonomy'] ?? '', $tx ); ?>><?php echo esc_html( $tx ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>Target Meta Key</th><td><input name="target_meta" type="text" class="regular-text" value="<?php echo esc_attr( $editing['target_meta'] ?? '' ); ?>"></td></tr>
					<tr><th>Provider Hint</th><td><select name="provider_hint">
						<?php foreach ( array( 'native_wp_source', 'firecrawl', 'serph_api', 'manual_research' ) as $pv ) : ?>
							<option value="<?php echo esc_attr( $pv ); ?>" <?php selected( $editing['provider_hint'] ?? 'native_wp_source', $pv ); ?>><?php echo esc_html( $pv ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>AI Execution Engine</th><td><select name="ai_provider">
						<?php foreach ( array( 'inherit' => 'Inherit Global Default (mcp_chat_session)', 'mcp_chat_session' => 'MCP / Active Chat Session', 'wp_core' => 'WordPress AI Client (Connectors)', 'google_dedicated' => 'Gemini API Connector', 'openrouter' => 'OpenRouter Connector', 'custom' => 'Custom HTTPS Endpoint', 'local_ollama' => 'Local Lab Ollama' ) as $ap => $al ) : ?>
							<option value="<?php echo esc_attr( $ap ); ?>" <?php selected( $editing['ai_provider'] ?? 'inherit', $ap ); ?>><?php echo esc_html( $al ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>Enabled</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked( ! isset( $editing['enabled'] ) || ! empty( $editing['enabled'] ) ); ?>> Active</label></td></tr>
					<tr><th>Notes</th><td><textarea name="notes" rows="2" class="large-text"><?php echo esc_textarea( $editing['notes'] ?? '' ); ?></textarea></td></tr>
				</table>
				<?php submit_button( $editing ? 'Update Rule' : 'Add Rule' ); ?>
			</form>
		</div>
		<?php
	}
}
