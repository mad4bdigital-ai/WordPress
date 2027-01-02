<?php
/**
 * MAD4B Site Control Plane — Generalized Content, Media & Parity Self-Audit / Safe Remediation Tool.
 *
 * Read-only audit:
 *   GET  /wp-json/mad4b-scp/v1/unit-media-parity-audit
 * Guarded dry-run / apply remediation (reversible JSON backup):
 *   POST /wp-json/mad4b-scp/v1/unit-media-parity-remediate  { mode: "dry_run"|"apply", actions: [...] }
 * WP-CLI:
 *   wp mad4b-scp audit [--format=json] [--remediate] [--apply] [--actions=decode_titles,clean_galleries,draft_unreferenced_dups]
 */
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'MAD4B_SCP_Unit_Media_Parity_Audit', false ) ) {
	final class MAD4B_SCP_Unit_Media_Parity_Audit {
		const ENTITY_REGEX = '/(&#8211;|&#8212;|&#8216;|&#8217;|&#038;|&amp;|&nbsp;)/i';
		const ICON_NAME_REGEX = '/(^|[_-])(logo|star\d*|icon|badge|tripadvisor|en|fr|el)([_.-]|$)/';
		const DEFAULT_ACTIONS = array( 'decode_titles', 'clean_galleries', 'draft_unreferenced_dups' );
		const PUBLIC_TITLE_TYPES = array( 'tour-rates', 'tours-and-activities', 'properties', 'units' );
		const MEDIA_TYPES = array( 'properties', 'units', 'tours-and-activities' );

		public static function register(): void {
			add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
			if ( defined( 'WP_CLI' ) && WP_CLI && method_exists( 'WP_CLI', 'add_command' ) ) {
				\WP_CLI::add_command( 'mad4b-scp audit', array( __CLASS__, 'cli_command' ) );
			}
		}

		public static function register_routes(): void {
			$perm = static function () {
				return current_user_can( 'manage_options' );
			};
			register_rest_route( 'mad4b-scp/v1', '/unit-media-parity-audit', array(
				'methods'             => 'GET',
				'permission_callback' => $perm,
				'callback'            => static function () {
					return rest_ensure_response( self::run_audit() );
				},
			) );
			register_rest_route( 'mad4b-scp/v1', '/unit-media-parity-remediate', array(
				'methods'             => 'POST',
				'permission_callback' => $perm,
				'callback'            => static function ( \WP_REST_Request $req ) {
					$mode = (string) $req->get_param( 'mode' );
					$actions = $req->get_param( 'actions' );
					return rest_ensure_response( self::remediate( array(
						'mode'    => $mode === 'apply' ? 'apply' : 'dry_run',
						'actions' => is_array( $actions ) ? $actions : self::DEFAULT_ACTIONS,
					) ) );
				},
			) );
		}

		public static function is_bad_attachment( int $att_id ): ?array {
			$url = wp_get_attachment_url( $att_id );
			if ( ! $url ) {
				return array( 'att_id' => $att_id, 'file' => 'MISSING_ATTACHMENT', 'width' => 0, 'reason' => 'missing_url' );
			}
			$bn = strtolower( basename( (string) parse_url( $url, PHP_URL_PATH ) ) );
			$meta = wp_get_attachment_metadata( $att_id );
			$w = (int) ( $meta['width'] ?? 0 );
			if ( $w > 0 && $w < 300 ) {
				return array( 'att_id' => $att_id, 'file' => $bn, 'width' => $w, 'reason' => 'low_res_lt_300' );
			}
			if ( ( $w === 0 || $w < 600 ) && preg_match( self::ICON_NAME_REGEX, $bn ) ) {
				return array( 'att_id' => $att_id, 'file' => $bn, 'width' => $w, 'reason' => 'icon_or_flag_filename' );
			}
			return null;
		}

		private static function build_reference_index(): array {
			global $wpdb;
			$rel_ids = array();
			$rel_rows = $wpdb->get_results( "SELECT parent_object_id, child_object_id FROM {$wpdb->prefix}jet_rel_default" );
			foreach ( $rel_rows as $rr ) {
				$rel_ids[ (int) $rr->parent_object_id ] = true;
				$rel_ids[ (int) $rr->child_object_id ]  = true;
			}
			$rate_metas = $wpdb->get_col(
				"SELECT pm.meta_value FROM {$wpdb->postmeta} pm
				 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE p.post_type = 'tour-rates' AND p.post_status = 'publish'
				   AND pm.meta_value REGEXP '[0-9]{5}'"
			);
			return array(
				'rel_ids'   => $rel_ids,
				'rate_blob' => implode( "\n", $rate_metas ),
			);
		}

		private static function check_enqueue_parity(): array {
			$issues = array();
			$bridge = WP_PLUGIN_DIR . '/mad4b-commerce/modules/commerce/native-pricing-admin/mad4b-property-unit-quickview-bridge-v1.php';
			if ( is_readable( $bridge ) ) {
				$src = (string) file_get_contents( $bridge );
				if ( preg_match( "/wp_enqueue_script\('mad4b-property-unit-native-actions',\s*content_url\('mu-plugins/", $src ) ) {
					$issues[] = 'quickview_bridge_enqueues_stale_mu_native_unit_actions';
				}
			}
			return $issues;
		}

		public static function run_audit(): array {
			global $wpdb;
			$refs = self::build_reference_index();

			$inspect_dups = static function ( string $post_type ) use ( $wpdb, $refs ): array {
				$groups = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT post_title, COUNT(*) AS cnt, GROUP_CONCAT(ID ORDER BY ID) AS ids
						 FROM {$wpdb->posts}
						 WHERE post_type = %s AND post_status = 'publish'
						 GROUP BY post_title HAVING cnt > 1",
						$post_type
					),
					ARRAY_A
				);
				$safe_to_draft = 0;
				$protected     = 0;
				foreach ( $groups as &$g ) {
					$ids = array_map( 'intval', explode( ',', (string) $g['ids'] ) );
					$canonical = array_shift( $ids );
					$g['canonical'] = $canonical;
					$g['safe']      = array();
					$g['protected'] = array();
					foreach ( $ids as $cid ) {
						$has_rel  = isset( $refs['rel_ids'][ $cid ] );
						$has_rate = (bool) preg_match( '/(?<!\d)' . $cid . '(?!\d)/', $refs['rate_blob'] );
						if ( $has_rel || $has_rate ) {
							$g['protected'][] = $cid;
							$protected++;
						} else {
							$g['safe'][] = $cid;
							$safe_to_draft++;
						}
					}
				}
				return array( 'groups' => $groups, 'safe_to_draft' => $safe_to_draft, 'protected' => $protected );
			};

			$dp = $inspect_dups( 'properties' );
			$du = $inspect_dups( 'units' );

			$orphan_units = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->posts}
				 WHERE post_type = 'units' AND post_status = 'publish' AND post_parent = 0"
			);

			$bad_media = array();
			$media_in = "'" . implode( "','", self::MEDIA_TYPES ) . "'";
			$media_rows = $wpdb->get_results(
				"SELECT p.ID, p.post_type, p.post_title, pm.meta_key, pm.meta_value
				 FROM {$wpdb->posts} p
				 JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
				 WHERE p.post_status = 'publish'
				   AND p.post_type IN ({$media_in})
				   AND pm.meta_key IN ('_thumbnail_id','property_gallery','gallery','unit_gellery')"
			);
			foreach ( $media_rows as $r ) {
				$raw = trim( (string) $r->meta_value );
				if ( $raw === '' || strpos( $raw, 'a:' ) === 0 || strpos( $raw, '[' ) === 0 ) continue;
				$ids = array_values( array_filter( array_map( 'intval', explode( ',', $raw ) ) ) );
				foreach ( $ids as $aid ) {
					$bad = self::is_bad_attachment( $aid );
					if ( $bad ) {
						$bad_media[] = array_merge( array(
							'post_id'    => (int) $r->ID,
							'post_type'  => $r->post_type,
							'post_title' => $r->post_title,
							'meta_key'   => $r->meta_key,
						), $bad );
					}
				}
			}

			$raw_rt = $wpdb->get_results(
				"SELECT pm.meta_value AS room_type, COUNT(*) AS cnt
				 FROM {$wpdb->postmeta} pm
				 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE p.post_type = 'units' AND p.post_status = 'publish'
				   AND pm.meta_key = 'room_type' AND pm.meta_value LIKE '%\\_%' ESCAPE '\\\\'
				 GROUP BY pm.meta_value
				 ORDER BY cnt DESC",
				ARRAY_A
			);

			$type_in = "'" . implode( "','", self::PUBLIC_TITLE_TYPES ) . "'";
			$all_titles = $wpdb->get_results(
				"SELECT ID, post_type, post_title FROM {$wpdb->posts}
				 WHERE post_status = 'publish' AND post_type IN ({$type_in})"
			);
			$entity_counts = array();
			$entity_samples = array();
			foreach ( $all_titles as $t ) {
				if ( preg_match( self::ENTITY_REGEX, (string) $t->post_title ) ) {
					$entity_counts[ $t->post_type ] = ( $entity_counts[ $t->post_type ] ?? 0 ) + 1;
					if ( count( $entity_samples ) < 15 ) {
						$entity_samples[] = array( 'ID' => (int) $t->ID, 'post_type' => $t->post_type, 'post_title' => $t->post_title );
					}
				}
			}

			$enqueue_issues = self::check_enqueue_parity();
			$entity_total = array_sum( $entity_counts );
			$actionable = $dp['safe_to_draft'] + $du['safe_to_draft'] + $entity_total + count( $enqueue_issues );

			return array(
				'version'          => '2.0.0',
				'checked_at'       => gmdate( 'c' ),
				'overall_status'   => count( $enqueue_issues ) > 0 ? 'critical' : ( $actionable > 0 ? 'attention' : 'clean' ),
				'actionable_count' => $actionable,
				'counts'           => array(
					'duplicate_property_groups'    => count( $dp['groups'] ),
					'duplicate_properties_safe'    => $dp['safe_to_draft'],
					'duplicate_properties_protect' => $dp['protected'],
					'duplicate_unit_groups'        => count( $du['groups'] ),
					'duplicate_units_safe'         => $du['safe_to_draft'],
					'duplicate_units_protect'      => $du['protected'],
					'orphan_published_units'       => $orphan_units,
					'bad_media_references'         => count( $bad_media ),
					'raw_snake_case_room_types'    => count( $raw_rt ),
					'entity_titles_total'          => $entity_total,
					'entity_titles_by_type'        => $entity_counts,
					'enqueue_parity_issues'        => count( $enqueue_issues ),
				),
				'samples'          => array(
					'duplicate_properties' => array_slice( $dp['groups'], 0, 10 ),
					'duplicate_units'      => array_slice( $du['groups'], 0, 10 ),
					'bad_media'            => array_slice( $bad_media, 0, 20 ),
					'raw_room_types'       => $raw_rt,
					'entity_titles'        => $entity_samples,
					'enqueue_issues'       => $enqueue_issues,
				),
			);
		}

		public static function remediate( array $args = array() ): array {
			global $wpdb;
			$apply   = ( ( $args['mode'] ?? 'dry_run' ) === 'apply' );
			$actions = array_intersect( (array) ( $args['actions'] ?? self::DEFAULT_ACTIONS ), self::DEFAULT_ACTIONS );
			$report  = array(
				'mode'            => $apply ? 'apply' : 'dry_run',
				'actions_run'     => array_values( $actions ),
				'decode_titles'   => array( 'count' => 0, 'items' => array() ),
				'clean_galleries' => array( 'count' => 0, 'skipped_sole' => 0, 'items' => array() ),
				'draft_dups'      => array( 'properties_drafted' => 0, 'units_drafted' => 0, 'protected_skipped' => 0, 'items' => array() ),
				'backup_file'     => null,
			);

			if ( in_array( 'decode_titles', $actions, true ) ) {
				$type_in = "'" . implode( "','", self::PUBLIC_TITLE_TYPES ) . "'";
				$rows = $wpdb->get_results( "SELECT ID, post_type, post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$type_in})" );
				foreach ( $rows as $r ) {
					if ( ! preg_match( self::ENTITY_REGEX, (string) $r->post_title ) ) continue;
					$decoded = html_entity_decode( (string) $r->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$decoded = preg_replace_callback( '/&amp;/i', static function () { return '&'; }, $decoded );
					if ( $decoded !== $r->post_title ) {
						$report['decode_titles']['items'][] = array( 'ID' => (int) $r->ID, 'post_type' => $r->post_type, 'old' => $r->post_title, 'new' => $decoded );
						$report['decode_titles']['count']++;
						if ( $apply ) {
							$wpdb->update( $wpdb->posts, array( 'post_title' => $decoded ), array( 'ID' => (int) $r->ID ) );
							clean_post_cache( (int) $r->ID );
						}
					}
				}
			}

			if ( in_array( 'clean_galleries', $actions, true ) ) {
				$media_in = "'" . implode( "','", self::MEDIA_TYPES ) . "'";
				$rows = $wpdb->get_results(
					"SELECT p.ID, p.post_type, pm.meta_id, pm.meta_key, pm.meta_value
					 FROM {$wpdb->posts} p
					 JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
					 WHERE p.post_status = 'publish' AND p.post_type IN ({$media_in})
					   AND pm.meta_key IN ('property_gallery','gallery','unit_gellery')"
				);
				foreach ( $rows as $r ) {
					$raw = trim( (string) $r->meta_value );
					if ( $raw === '' || strpos( $raw, 'a:' ) === 0 || strpos( $raw, '[' ) === 0 ) continue;
					$ids = array_values( array_filter( array_map( 'intval', explode( ',', $raw ) ) ) );
					if ( empty( $ids ) ) continue;
					$keep = array();
					$removed = array();
					foreach ( $ids as $aid ) {
						if ( self::is_bad_attachment( $aid ) ) $removed[] = $aid;
						else $keep[] = $aid;
					}
					if ( ! empty( $removed ) ) {
						if ( empty( $keep ) ) {
							$report['clean_galleries']['skipped_sole']++;
							continue;
						}
						$new_val = implode( ',', $keep );
						$report['clean_galleries']['items'][] = array( 'post_id' => (int) $r->ID, 'meta_key' => $r->meta_key, 'old' => $raw, 'new' => $new_val, 'removed' => $removed );
						$report['clean_galleries']['count']++;
						if ( $apply ) {
							$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new_val ), array( 'meta_id' => (int) $r->meta_id ) );
							clean_post_cache( (int) $r->ID );
						}
					}
				}
			}

			if ( in_array( 'draft_unreferenced_dups', $actions, true ) ) {
				$audit = self::run_audit();
				foreach ( array( 'duplicate_properties' => 'properties', 'duplicate_units' => 'units' ) as $key => $pt ) {
					foreach ( $audit['samples'][ $key ] as $g ) {
						$report['draft_dups']['protected_skipped'] += count( $g['protected'] ?? array() );
						foreach ( ( $g['safe'] ?? array() ) as $cid ) {
							$report['draft_dups']['items'][] = array( 'id' => (int) $cid, 'canonical' => (int) $g['canonical'], 'type' => $pt, 'title' => $g['post_title'] );
							if ( $pt === 'properties' ) $report['draft_dups']['properties_drafted']++;
							else $report['draft_dups']['units_drafted']++;
							if ( $apply ) {
								$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => (int) $cid ) );
								clean_post_cache( (int) $cid );
							}
						}
					}
				}
			}

			if ( $apply ) {
				$file = '/tmp/mad4b_scp_audit_backup_' . gmdate( 'Ymd_His' ) . '.json';
				file_put_contents( $file, wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
				$report['backup_file'] = $file;
				do_action('mad4b/public_html/safe_purge_all', 'unit_media_parity_audit');
			}
			return $report;
		}

		public static function cli_command( array $args, array $assoc_args ): void {
			$remediate = isset( $assoc_args['remediate'] );
			if ( $remediate ) {
				$mode = isset( $assoc_args['apply'] ) ? 'apply' : 'dry_run';
				$actions = isset( $assoc_args['actions'] ) ? array_map( 'trim', explode( ',', (string) $assoc_args['actions'] ) ) : self::DEFAULT_ACTIONS;
				$out = self::remediate( array( 'mode' => $mode, 'actions' => $actions ) );
			} else {
				$out = self::run_audit();
			}
			\WP_CLI::line( wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
		}
	}
}
