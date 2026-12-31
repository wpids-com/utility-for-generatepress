<?php
/**
 * Snapshot & Rollback Storage Class.
 *
 * Enforces real pre-write snapshots inside WordPress for every mutating
 * Bridge v2 or MCP operation. Stores snapshots in a custom table
 * (`{prefix}utilfoge_snapshots`) with automatic retention pruning.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Snapshot {

	const TABLE_SUFFIX   = 'utilfoge_snapshots';
	const SCHEMA_OPTION  = 'utilfoge_snapshot_schema_ver';
	const SCHEMA_VERSION = '1.0.0';
	const MAX_RETENTION  = 30;

	/**
	 * Ensure the snapshot table exists.
	 */
	public static function maybe_install_table() {
		global $wpdb;

		$installed = get_option( self::SCHEMA_OPTION, '' );
		$table     = self::get_table_name();

		if ( self::SCHEMA_VERSION === $installed ) {
			return;
		}

		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE {$table} (
			snapshot_id varchar(64) NOT NULL,
			reason varchar(255) NOT NULL DEFAULT '',
			target_slugs longtext NOT NULL,
			state_json longtext NOT NULL,
			created_by varchar(64) NOT NULL DEFAULT 'bridge',
			created_at datetime NOT NULL,
			PRIMARY KEY  (snapshot_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, false );
	}

	/**
	 * Full table name including WP prefix.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Capture a safety snapshot of targeted posts, hooks/elements, and config options.
	 *
	 * @param array  $target_slugs Slugs, IDs, or ['*'] for key site configuration + recent items.
	 * @param string $reason       Human-readable reason for audit trail.
	 * @param string $created_by   Actor label ('bridge', 'mcp', 'admin').
	 * @param array  $extra_ids    Optional explicit post IDs to guarantee capture.
	 * @return array|WP_Error
	 */
	public static function create( $target_slugs = array( '*' ), $reason = '', $created_by = 'bridge', $extra_ids = array() ) {
		global $wpdb;

		self::maybe_install_table();

		$slugs = is_array( $target_slugs ) ? array_values( array_map( 'sanitize_text_field', $target_slugs ) ) : array( '*' );
		$id    = 'snap_' . time() . '_' . wp_generate_password( 8, false, false );
		$now   = gmdate( 'Y-m-d H:i:s' );

		$captured_posts = array();
		$post_ids       = array_filter( array_map( 'absint', is_array( $extra_ids ) ? $extra_ids : array() ) );

		if ( in_array( '*', $slugs, true ) ) {
			$post_types = array( 'page', 'post', 'wp_block', 'gp_elements', 'utilfoge_hook' );
			$cpts       = get_option( 'utilfoge_registered_cpts', array() );
			if ( is_array( $cpts ) ) {
				foreach ( array_keys( $cpts ) as $cpt_slug ) {
					$post_types[] = sanitize_key( $cpt_slug );
				}
			}

			$query_ids = get_posts(
				array(
					'post_type'      => array_values( array_unique( $post_types ) ),
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					'posts_per_page' => 100,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$post_ids = array_values( array_unique( array_merge( $post_ids, $query_ids ) ) );
		} else {
			foreach ( $slugs as $slug ) {
				if ( is_numeric( $slug ) ) {
					$post_ids[] = absint( $slug );
					continue;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Point-in-time snapshot lookup by slug.
				$found = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_status != 'trash' LIMIT 10",
						sanitize_title( $slug )
					)
				);
				if ( is_array( $found ) ) {
					$post_ids = array_merge( $post_ids, array_map( 'absint', $found ) );
				}
			}
			$post_ids = array_values( array_unique( $post_ids ) );
		}

		foreach ( $post_ids as $pid ) {
			$post = get_post( $pid );
			if ( ! $post ) {
				continue;
			}
			$raw_meta = get_post_meta( $pid );
			$meta     = array();
			if ( is_array( $raw_meta ) ) {
				foreach ( $raw_meta as $mk => $mv ) {
					if ( 0 === strpos( $mk, '_edit_' ) ) {
						continue;
					}
					$meta[ $mk ] = array_map( 'maybe_unserialize', $mv );
				}
			}

			$captured_posts[ (string) $pid ] = array(
				'ID'           => (int) $post->ID,
				'post_type'    => $post->post_type,
				'post_title'   => $post->post_title,
				'post_name'    => $post->post_name,
				'post_content' => $post->post_content,
				'post_excerpt' => $post->post_excerpt,
				'post_status'  => $post->post_status,
				'meta'         => $meta,
			);
		}

		$option_keys = array(
			'wpids_nuance_config',
			'wpids_site_profile',
			'utilfoge_registered_cpts',
			'utilfoge_option_pages',
			'generate_settings',
			'generateblocks_dynamic_css_posts',
		);

		$captured_options = array();
		foreach ( $option_keys as $opt_key ) {
			$sentinel = new stdClass();
			$value    = get_option( $opt_key, $sentinel );
			$captured_options[ $opt_key ] = array(
				'exists' => ( $value !== $sentinel ),
				'value'  => ( $value !== $sentinel ) ? $value : null,
			);
		}

		$state = array(
			'version'       => self::SCHEMA_VERSION,
			'posts'         => $captured_posts,
			'created_posts' => array(),
			'options'       => $captured_options,
			'created_at'    => $now . 'Z',
		);

		$encoded_state = wp_json_encode( $state );
		if ( false === $encoded_state ) {
			return new WP_Error( 'utilfoge_snapshot_encode_error', __( 'Failed to encode snapshot state.', 'utility-for-generatepress' ), array( 'status' => 500 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom snapshot storage table insert.
		$inserted = $wpdb->insert(
			self::get_table_name(),
			array(
				'snapshot_id'  => $id,
				'reason'       => sanitize_text_field( substr( (string) $reason, 0, 250 ) ),
				'target_slugs' => wp_json_encode( $slugs ),
				'state_json'   => $encoded_state,
				'created_by'   => sanitize_key( $created_by ),
				'created_at'   => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'utilfoge_snapshot_db_error', __( 'Failed to persist snapshot in WordPress database.', 'utility-for-generatepress' ), array( 'status' => 500 ) );
		}

		self::prune();

		return array(
			'snapshotId'   => $id,
			'reason'       => sanitize_text_field( (string) $reason ),
			'targetSlugs'  => $slugs,
			'postsCount'   => count( $captured_posts ),
			'optionsCount' => count( $captured_options ),
			'created_by'   => sanitize_key( $created_by ),
			'created_at'   => $now . 'Z',
		);
	}

	/**
	 * Record a newly inserted post ID on an existing snapshot so rollback() can
	 * cleanly trash it without affecting pre-existing posts or unrelated post_meta.
	 *
	 * @param string $snapshot_id Snapshot ID.
	 * @param int    $post_id     Newly created post ID.
	 */
	public static function attach_created_post( $snapshot_id, $post_id ) {
		global $wpdb;

		$clean_id = sanitize_text_field( (string) $snapshot_id );
		$pid      = absint( $post_id );
		if ( '' === $clean_id || ! $pid ) {
			return;
		}

		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal prefix-safe table name.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT state_json FROM {$table} WHERE snapshot_id = %s LIMIT 1", $clean_id ), ARRAY_A );
		if ( ! $row ) {
			return;
		}
		$state = json_decode( (string) $row['state_json'], true );
		if ( ! is_array( $state ) ) {
			return;
		}
		$created = isset( $state['created_posts'] ) && is_array( $state['created_posts'] ) ? $state['created_posts'] : array();
		if ( ! in_array( $pid, $created, true ) ) {
			$created[]              = $pid;
			$state['created_posts'] = $created;
			$encoded                = wp_json_encode( $state );
			if ( false !== $encoded ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array( 'state_json' => $encoded ),
					array( 'snapshot_id' => $clean_id ),
					array( '%s' ),
					array( '%s' )
				);
			}
		}
	}

	/**
	 * Restore WordPress posts, metadata, and config options from a snapshot ID.
	 *
	 * Restoration boundaries:
	 * - Pre-existing posts captured in `posts` are restored (title, slug, content, excerpt, status)
	 *   along with only the snapshotted meta keys (external/unrelated post_meta is never deleted).
	 * - Brand-new posts recorded in `created_posts` after the snapshot are moved to trash (`wp_trash_post`)
	 *   rather than force-deleted so no data is irreversibly lost.
	 *
	 * @param string $snapshot_id Snapshot ID to restore.
	 * @return array|WP_Error
	 */
	public static function rollback( $snapshot_id ) {
		global $wpdb;

		self::maybe_install_table();

		$clean_id = sanitize_text_field( (string) $snapshot_id );
		if ( '' === $clean_id ) {
			return new WP_Error( 'utilfoge_snapshot_missing_id', __( 'Snapshot ID is required.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
		}

		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal prefix-safe table name.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT snapshot_id, state_json, created_at FROM {$table} WHERE snapshot_id = %s LIMIT 1", $clean_id ), ARRAY_A );

		if ( ! $row ) {
			return new WP_Error( 'utilfoge_snapshot_not_found', __( 'Snapshot not found in WordPress database.', 'utility-for-generatepress' ), array( 'status' => 404 ) );
		}

		$state = json_decode( (string) $row['state_json'], true );
		if ( ! is_array( $state ) ) {
			return new WP_Error( 'utilfoge_snapshot_corrupt', __( 'Snapshot payload is invalid JSON.', 'utility-for-generatepress' ), array( 'status' => 500 ) );
		}

		$restored_posts   = 0;
		$trashed_posts    = 0;
		$restored_options = 0;

		if ( ! empty( $state['created_posts'] ) && is_array( $state['created_posts'] ) ) {
			foreach ( $state['created_posts'] as $created_pid ) {
				$cpid = absint( $created_pid );
				if ( $cpid && get_post( $cpid ) && 'trash' !== get_post_status( $cpid ) ) {
					wp_trash_post( $cpid );
					++$trashed_posts;
				}
			}
		}

		if ( ! empty( $state['posts'] ) && is_array( $state['posts'] ) ) {
			foreach ( $state['posts'] as $saved ) {
				if ( empty( $saved['ID'] ) ) {
					continue;
				}
				$pid      = absint( $saved['ID'] );
				$existing = get_post( $pid );
				if ( ! $existing ) {
					continue;
				}

				wp_update_post(
					array(
						'ID'           => $pid,
						'post_title'   => (string) ( $saved['post_title'] ?? $existing->post_title ),
						'post_name'    => (string) ( $saved['post_name'] ?? $existing->post_name ),
						'post_content' => wp_slash( (string) ( $saved['post_content'] ?? '' ) ),
						'post_excerpt' => (string) ( $saved['post_excerpt'] ?? '' ),
						'post_status'  => (string) ( $saved['post_status'] ?? $existing->post_status ),
					)
				);

				if ( isset( $saved['meta'] ) && is_array( $saved['meta'] ) ) {
					foreach ( $saved['meta'] as $meta_key => $meta_values ) {
						delete_post_meta( $pid, $meta_key );
						if ( is_array( $meta_values ) ) {
							foreach ( $meta_values as $val ) {
								add_post_meta( $pid, $meta_key, $val );
							}
						}
					}
				}
				++$restored_posts;
			}
		}

		if ( ! empty( $state['options'] ) && is_array( $state['options'] ) ) {
			foreach ( $state['options'] as $opt_key => $opt_entry ) {
				if ( ! is_array( $opt_entry ) ) {
					continue;
				}
				if ( ! empty( $opt_entry['exists'] ) ) {
					update_option( $opt_key, $opt_entry['value'] );
				} else {
					delete_option( $opt_key );
				}
				++$restored_options;
			}
		}

		return array(
			'success'         => true,
			'snapshotId'      => $clean_id,
			'restoredPosts'   => $restored_posts,
			'trashedPosts'    => $trashed_posts,
			'restoredOptions' => $restored_options,
			'reverted_at'     => gmdate( 'c' ),
			'message'         => sprintf(
				/* translators: 1: snapshot ID, 2: post count, 3: option count, 4: trashed post count */
				__( 'Rolled back to %1$s (%2$d posts restored, %3$d options restored, %4$d newly created posts trashed).', 'utility-for-generatepress' ),
				$clean_id,
				$restored_posts,
				$restored_options,
				$trashed_posts
			),
		);
	}

	/**
	 * List recent snapshots (metadata only, without large state_json blobs).
	 *
	 * @param int $limit Max rows to return.
	 * @return array
	 */
	public static function list_recent( $limit = 15 ) {
		global $wpdb;

		self::maybe_install_table();

		$table = self::get_table_name();
		$lim   = max( 1, min( 50, absint( $limit ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal prefix-safe table name.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT snapshot_id, reason, target_slugs, created_by, created_at FROM {$table} ORDER BY created_at DESC LIMIT %d", $lim ), ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map(
			static function ( $r ) {
				return array(
					'snapshotId'  => $r['snapshot_id'],
					'reason'      => $r['reason'],
					'targetSlugs' => json_decode( (string) $r['target_slugs'], true ) ?: array(),
					'created_by'  => $r['created_by'],
					'created_at'  => $r['created_at'] . 'Z',
				);
			},
			$rows
		);
	}

	/**
	 * Keep only the most recent MAX_RETENTION snapshots.
	 */
	private static function prune() {
		global $wpdb;

		$table = self::get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal prefix-safe table name.
		$keep = $wpdb->get_col( $wpdb->prepare( "SELECT snapshot_id FROM {$table} ORDER BY created_at DESC LIMIT %d", self::MAX_RETENTION ) );
		if ( ! is_array( $keep ) || count( $keep ) < self::MAX_RETENTION ) {
			return;
		}
		$placeholders = implode( ',', array_fill( 0, count( $keep ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is internal prefix-safe table name and $placeholders matches count($keep).
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE snapshot_id NOT IN ({$placeholders})", $keep ) );
	}
}
