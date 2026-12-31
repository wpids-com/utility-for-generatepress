<?php
/**
 * Dual-Mode WordPress Abilities API & MCP Server (`utilfoge/v1/mcp`).
 *
 * Exposes atomic read/write WordPress, GeneratePress, GenerateBlocks, and
 * selective Content Model abilities to any coding agent (Antigravity, Claude Code,
 * Codex, OpenCode):
 * 1. Registers native WordPress abilities via `wp_register_ability()` when available.
 * 2. Exposes a built-in Streamable HTTP JSON-RPC 2.0 MCP endpoint at
 *    `/wp-json/utilfoge/v1/mcp` for full compatibility on WordPress 6.7+.
 * 3. Enforces plugin-level Snapshot, Draft-First, and Pending Approval Queue
 *    so external agents cannot push unreviewed `publish` mutations live.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Abilities_MCP {

	const MCP_PROTOCOL_VERSION = '2025-03-26';
	const APPROVALS_OPTION     = 'utilfoge_pending_approvals';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_mcp_route' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_native_abilities' ) );
		add_action( 'admin_post_utilfoge_approve_pending', array( $this, 'handle_admin_approval' ) );
	}

	/**
	 * Tool definitions shared by native Abilities API and built-in MCP endpoint.
	 *
	 * @return array
	 */
	public static function get_tool_definitions() {
		return array(
			array(
				'name'        => 'utilfoge/site-info',
				'description' => 'Read WordPress, GeneratePress, GenerateBlocks capabilities, active Utilfoge modules, and adapter mode.',
				'permission'  => 'read',
				'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass() ),
			),
			array(
				'name'        => 'utilfoge/probe-drift',
				'description' => 'Run strict Blueprint & Drift Check comparing stored vs live Nuance hash and tokens.',
				'permission'  => 'read',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'expected_tokens' => array( 'type' => 'object' ),
					),
				),
			),
			array(
				'name'        => 'utilfoge/get-site-tree',
				'description' => 'List pages, posts, registered CPT items, GP Elements or Utilfoge Hooks, menus, and global styles.',
				'permission'  => 'read',
				'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass() ),
			),
			array(
				'name'        => 'utilfoge/get-nuance',
				'description' => 'Read current Nuance Design Tokens (:root), clamp() typography, spacing, and global styles JSON.',
				'permission'  => 'read',
				'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass() ),
			),
			array(
				'name'        => 'utilfoge/get-nuance-manifest',
				'description' => 'Read the concise anti-slop Design System manifest (rules, :root tokens, class registry, UI component catalog, utility_bridge, and classic theme templates) for token-efficient AI generation.',
				'permission'  => 'read',
				'inputSchema' => array( 'type' => 'object', 'properties' => new stdClass() ),
			),
			array(
				'name'        => 'utilfoge/compute-color-palette',
				'description' => 'Deterministically compute lightness shades (10-90), complementary, triadic, analogous, split-complementary harmonies, and dark counterpart via UTILFOGE_Color_Math.',
				'permission'  => 'read',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'slug'  => array( 'type' => 'string' ),
						'hex'   => array( 'type' => 'string' ),
						'modes' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					),
					'required'   => array( 'hex' ),
				),
			),
			array(
				'name'        => 'utilfoge/read-fields',
				'description' => 'Read custom fields on a post ID via ACF/SCF, Meta Box, or native post_meta.',
				'permission'  => 'read',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'keys'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
					),
					'required'   => array( 'post_id' ),
				),
			),
			array(
				'name'        => 'utilfoge/list-snapshots',
				'description' => 'List recent pre-write safety snapshots stored in WordPress.',
				'permission'  => 'read',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array( 'limit' => array( 'type' => 'integer' ) ),
				),
			),
			array(
				'name'        => 'utilfoge/upsert-content',
				'description' => 'Create or update a page, post, unsynced wp_block pattern, or CPT item. Defaults to draft and creates a pre-write snapshot automatically.',
				'permission'  => 'write',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'        => array( 'type' => 'integer' ),
						'post_type' => array( 'type' => 'string' ),
						'title'     => array( 'type' => 'string' ),
						'slug'      => array( 'type' => 'string' ),
						'status'    => array( 'type' => 'string', 'enum' => array( 'draft', 'publish', 'pending' ) ),
						'content'   => array( 'type' => 'string' ),
						'meta'      => array( 'type' => 'object' ),
					),
					'required'   => array( 'title' ),
				),
			),
			array(
				'name'        => 'utilfoge/upsert-hook-or-element',
				'description' => 'Create or update a GP Block Element (when GP Premium active) or Utilfoge Hook (when GP Free).',
				'permission'  => 'write',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'id'               => array( 'type' => 'integer' ),
						'title'            => array( 'type' => 'string' ),
						'content'          => array( 'type' => 'string' ),
						'hook_name'        => array( 'type' => 'string' ),
						'display_location' => array( 'type' => 'string' ),
						'priority'         => array( 'type' => 'integer' ),
						'status'           => array( 'type' => 'string' ),
					),
					'required'   => array( 'title', 'content' ),
				),
			),
			array(
				'name'        => 'utilfoge/sync-nuance',
				'description' => 'Sync Config-as-Code Nuance design tokens and global styles (with automatic pre-write snapshot).',
				'permission'  => 'write',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'colors'        => array( 'type' => 'object' ),
						'typography'    => array( 'type' => 'object' ),
						'spacing'       => array( 'type' => 'object' ),
						'global_styles' => array( 'type' => 'object' ),
					),
				),
			),
			array(
				'name'        => 'utilfoge/register-cpt',
				'description' => 'Register a CPT & Taxonomies via Config-as-Code JSON.',
				'permission'  => 'write',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_type'  => array( 'type' => 'string' ),
						'label'      => array( 'type' => 'string' ),
						'taxonomies' => array( 'type' => 'array' ),
					),
					'required'   => array( 'post_type', 'label' ),
				),
			),
			array(
				'name'        => 'utilfoge/write-fields',
				'description' => 'Write custom fields on a post ID via ACF/SCF or native post_meta (with automatic snapshot).',
				'permission'  => 'write',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_id' => array( 'type' => 'integer' ),
						'fields'  => array( 'type' => 'object' ),
					),
					'required'   => array( 'post_id', 'fields' ),
				),
			),
			array(
				'name'        => 'utilfoge/update-seo-meta',
				'description' => 'Update SEO title, description, canonical, focus keyword, and JSON-LD schema meta on a post ID.',
				'permission'  => 'write',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'         => array( 'type' => 'integer' ),
						'seo_title'       => array( 'type' => 'string' ),
						'seo_description' => array( 'type' => 'string' ),
						'focus_keyword'   => array( 'type' => 'string' ),
						'canonical'       => array( 'type' => 'string' ),
						'json_ld'         => array( 'type' => 'string' ),
					),
					'required'   => array( 'post_id' ),
				),
			),
			array(
				'name'        => 'utilfoge/update-menu',
				'description' => 'Create or update a WordPress navigation menu and its items using explicit semantic CSS classes (no :nth-child assumptions).',
				'permission'  => 'write',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'menu_id'       => array( 'type' => 'integer' ),
						'name'          => array( 'type' => 'string' ),
						'location'      => array( 'type' => 'string' ),
						'replace_items' => array( 'type' => 'boolean' ),
						'items'         => array( 'type' => 'array' ),
					),
				),
			),
			array(
				'name'        => 'utilfoge/rollback-snapshot',
				'description' => 'Restore WordPress content, metadata, and Nuance configuration from a stored snapshot ID.',
				'permission'  => 'write',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array( 'snapshot_id' => array( 'type' => 'string' ) ),
					'required'   => array( 'snapshot_id' ),
				),
			),
		);
	}

	/**
	 * Register native WordPress Abilities API entries when running on WP 6.9+ / Abilities plugin.
	 */
	public function register_native_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		foreach ( self::get_tool_definitions() as $tool ) {
			$name = $tool['name'];
			wp_register_ability(
				$name,
				array(
					'label'               => $name,
					'description'         => $tool['description'],
					'input_schema'        => $tool['inputSchema'],
					'execute_callback'    => static function ( $args ) use ( $name ) {
						return self::execute_tool( $name, is_array( $args ) ? $args : array(), 'abilities_api' );
					},
					'permission_callback' => static function () use ( $tool ) {
						return current_user_can( 'write' === $tool['permission'] ? 'edit_pages' : 'read' );
					},
				)
			);
		}
	}

	/**
	 * Register Streamable HTTP MCP route `/wp-json/utilfoge/v1/mcp`.
	 */
	public function register_mcp_route() {
		register_rest_route(
			UTILFOGE_Bridge::REST_NAMESPACE,
			'/mcp',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_mcp_request' ),
					'permission_callback' => array( 'UTILFOGE_Bridge', 'authorize_request' ),
				),
			)
		);
	}

	/**
	 * Handle JSON-RPC 2.0 MCP requests.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function handle_mcp_request( $request ) {
		$rpc    = $request->get_json_params();
		$rpc    = is_array( $rpc ) ? $rpc : array();
		$id     = array_key_exists( 'id', $rpc ) ? $rpc['id'] : null;
		$method = isset( $rpc['method'] ) ? (string) $rpc['method'] : '';

		if ( 'initialize' === $method ) {
			return rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array(
						'protocolVersion' => self::MCP_PROTOCOL_VERSION,
						'capabilities'    => array( 'tools' => new stdClass() ),
						'serverInfo'      => array(
							'name'    => 'utilfoge-mcp',
							'version' => UTILFOGE_VERSION,
						),
					),
				)
			);
		}

		if ( 'notifications/initialized' === $method ) {
			return new WP_REST_Response( null, 204 );
		}

		if ( 'tools/list' === $method ) {
			$tools = array_map(
				static function ( $t ) {
					return array(
						'name'        => $t['name'],
						'description' => $t['description'],
						'inputSchema' => $t['inputSchema'],
					);
				},
				self::get_tool_definitions()
			);
			return rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array( 'tools' => $tools ),
				)
			);
		}

		if ( 'tools/call' === $method ) {
			$params    = isset( $rpc['params'] ) && is_array( $rpc['params'] ) ? $rpc['params'] : array();
			$tool_name = isset( $params['name'] ) ? (string) $params['name'] : '';
			$tool_args = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
			$output    = self::execute_tool( $tool_name, $tool_args, 'mcp' );
			$is_error  = is_wp_error( $output );
			$payload   = $is_error ? array( 'error' => $output->get_error_message() ) : $output;

			return rest_ensure_response(
				array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array(
						'content' => array(
							array(
								'type' => 'text',
								'text' => (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
							),
						),
						'isError' => $is_error,
					),
				)
			);
		}

		return rest_ensure_response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => -32601,
					'message' => 'Method not found: ' . $method,
				),
			)
		);
	}

	/**
	 * Execute a named tool with plugin-level approval & snapshot enforcement.
	 *
	 * @param string $name  Tool name.
	 * @param array  $args  Arguments.
	 * @param string $actor Caller identifier.
	 * @return array|WP_Error
	 */
	public static function execute_tool( $name, $args = array(), $actor = 'mcp' ) {
		switch ( $name ) {
			case 'utilfoge/site-info':
				return UTILFOGE_Bridge::build_verify_payload();

			case 'utilfoge/probe-drift':
				return UTILFOGE_Bridge::build_probe_payload( $args['expected_tokens'] ?? array() );

			case 'utilfoge/get-site-tree':
				return UTILFOGE_Bridge::build_site_tree();

			case 'utilfoge/get-nuance':
				return UTILFOGE_Nuance_Module::get_config();

			case 'utilfoge/get-nuance-manifest':
				return UTILFOGE_Nuance_Module::get_manifest();

			case 'utilfoge/compute-color-palette':
				return UTILFOGE_Nuance_Module::compute_color_palette(
					$args['slug'] ?? 'accent',
					$args['hex'] ?? '',
					$args['modes'] ?? array()
				);

			case 'utilfoge/read-fields':
				return UTILFOGE_Content_Model::read_fields( absint( $args['post_id'] ?? 0 ), $args['keys'] ?? array() );

			case 'utilfoge/list-snapshots':
				return array( 'snapshots' => UTILFOGE_Snapshot::list_recent( absint( $args['limit'] ?? 15 ) ) );

			case 'utilfoge/upsert-content':
			case 'utilfoge/upsert-hook-or-element':
				// Plugin-level Approval Gate: queue live publish requests whenever the caller
				// is not an authenticated WP administrator (including Bearer token MCP sessions).
				$requested_status = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'draft';
				$is_admin_session = is_user_logged_in() && current_user_can( 'manage_options' );
				if ( 'publish' === $requested_status && ! $is_admin_session ) {
					$pending_id     = self::queue_pending_approval( $name, $args, $actor );
					$args['status'] = 'draft';
					$draft_res      = UTILFOGE_Bridge::execute_intervention(
						'utilfoge/upsert-content' === $name ? 'upsert_page' : 'upsert_hook_or_element',
						$args,
						false,
						true,
						$actor
					);
					return array(
						'staged_for_approval' => true,
						'pending_approval_id' => $pending_id,
						'message'             => 'Saved as draft and queued in WP Admin -> Appearance -> Relay for publish approval.',
						'draft_result'        => is_wp_error( $draft_res ) ? null : $draft_res,
					);
				}
				return UTILFOGE_Bridge::execute_intervention(
					'utilfoge/upsert-content' === $name ? 'upsert_page' : 'upsert_hook_or_element',
					$args,
					false,
					true,
					$actor
				);

			case 'utilfoge/sync-nuance':
				return UTILFOGE_Bridge::execute_intervention( 'sync_nuance', $args, false, true, $actor );

			case 'utilfoge/register-cpt':
				return UTILFOGE_Bridge::execute_intervention( 'register_cpt_schema', $args, false, true, $actor );

			case 'utilfoge/write-fields':
				return UTILFOGE_Bridge::execute_intervention( 'update_fields', $args, false, true, $actor );

			case 'utilfoge/update-seo-meta':
				return UTILFOGE_Bridge::execute_intervention( 'update_seo_meta', $args, false, true, $actor );

			case 'utilfoge/update-menu':
				return UTILFOGE_Bridge::execute_intervention( 'update_menu', $args, false, true, $actor );

			case 'utilfoge/rollback-snapshot':
				return UTILFOGE_Snapshot::rollback( (string) ( $args['snapshot_id'] ?? $args['snapshotId'] ?? '' ) );

			default:
				return new WP_Error( 'unknown_ability', 'Unknown Utilfoge ability: ' . $name, array( 'status' => 404 ) );
		}
	}

	/**
	 * Queue a publish request inside WordPress options for admin approval.
	 *
	 * @param string $tool  Tool name.
	 * @param array  $args  Arguments.
	 * @param string $actor Caller identifier.
	 * @return string Pending approval ID.
	 */
	public static function queue_pending_approval( $tool, $args, $actor ) {
		$items = get_option( self::APPROVALS_OPTION, array() );
		$items = is_array( $items ) ? $items : array();
		$id    = 'apr_' . time() . '_' . wp_generate_password( 6, false, false );

		array_unshift(
			$items,
			array(
				'id'         => $id,
				'tool'       => sanitize_text_field( $tool ),
				'args'       => $args,
				'actor'      => sanitize_key( $actor ),
				'status'     => 'pending',
				'created_at' => gmdate( 'c' ),
			)
		);

		update_option( self::APPROVALS_OPTION, array_slice( $items, 0, 25 ), false );
		return $id;
	}

	/**
	 * Admin handler to approve/publish or reject a queued MCP mutation.
	 */
	public function handle_admin_approval() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_approve_pending' );

		$id     = isset( $_POST['approval_id'] ) ? sanitize_text_field( wp_unslash( $_POST['approval_id'] ) ) : '';
		$action = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : 'reject';
		$items  = get_option( self::APPROVALS_OPTION, array() );
		$items  = is_array( $items ) ? $items : array();

		foreach ( $items as &$item ) {
			if ( isset( $item['id'] ) && $item['id'] === $id && 'pending' === ( $item['status'] ?? '' ) ) {
				if ( 'approve' === $action ) {
					self::execute_tool( $item['tool'], is_array( $item['args'] ) ? $item['args'] : array(), 'admin_approved' );
					$item['status'] = 'approved';
				} else {
					$item['status'] = 'rejected';
				}
				$item['decided_at'] = gmdate( 'c' );
				break;
			}
		}
		unset( $item );

		update_option( self::APPROVALS_OPTION, $items, false );
		wp_safe_redirect( admin_url( 'themes.php?page=utilfoge-relay' ) );
		exit;
	}
}
