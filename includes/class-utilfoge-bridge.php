<?php
/**
 * Utilfoge Bridge v2 REST API (`/wp-json/utilfoge/v1`).
 *
 * Implements the single-source-of-truth contract between MY-WPIDS and
 * Utility for GeneratePress:
 * - GET/POST /verify
 * - GET/POST /probe (--strict Drift Check)
 * - GET      /site-tree
 * - POST     /intervene (atomic execution with auto-snapshot & draft-first)
 * - POST     /snapshot & POST /rollback
 * - GET/POST /site-profile
 * - Safe CORS for https://my.wpids.com and http://localhost:*
 * - ?studio_mode=1 clean frame embedding
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Bridge {

	const REST_NAMESPACE   = 'utilfoge/v1';
	const PROTOCOL_VERSION = '2.0.0';
	const TOKEN_OPTION     = 'utilfoge_bridge_token';
	const PROFILE_OPTION   = 'wpids_site_profile';

	/**
	 * Register WordPress hooks.
	 */
	public function init() {
		add_action( 'init', array( $this, 'handle_cors_preflight' ), 1 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'rest_pre_serve_request', array( $this, 'send_cors_headers' ), 10, 4 );
		add_action( 'admin_head', array( $this, 'maybe_render_studio_mode' ) );
		add_action( 'send_headers', array( $this, 'maybe_send_studio_csp' ) );
	}

	/**
	 * Handle CORS OPTIONS preflight requests for `/wp-json/utilfoge/v1/*` cleanly
	 * before REST authentication runs (browsers omit auth headers on preflight).
	 */
	public function handle_cors_preflight() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'OPTIONS' !== $method ) {
			return;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( false === strpos( $uri, '/' . self::REST_NAMESPACE ) ) {
			return;
		}
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( self::is_allowed_origin( $origin ) ) {
			header( 'Access-Control-Allow-Origin: ' . $origin );
			header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
			header( 'Access-Control-Allow-Headers: Content-Type, Authorization, X-WPIDS-Token' );
			header( 'Access-Control-Allow-Credentials: true' );
			header( 'Access-Control-Max-Age: 600' );
			header( 'Vary: Origin' );
			status_header( 204 );
			exit;
		}
	}

	/**
	 * Compute active adapter mode from detected Pro plugins.
	 *
	 * @return string
	 */
	public static function get_adapter_mode() {
		$has_gp_pro = defined( 'GP_PREMIUM_VERSION' );
		$has_gb_pro = defined( 'GENERATEBLOCKS_PRO_VERSION' );

		if ( $has_gp_pro && $has_gb_pro ) {
			return 'pro_native';
		}
		if ( $has_gp_pro ) {
			return 'hybrid_gp_pro';
		}
		if ( $has_gb_pro ) {
			return 'hybrid_gb_pro';
		}
		return 'free_utilfoge';
	}

	/**
	 * Retrieve or lazily generate the bridge token.
	 *
	 * @return string
	 */
	public static function get_token() {
		$token = get_option( self::TOKEN_OPTION, '' );
		if ( ! is_string( $token ) || strlen( $token ) < 24 ) {
			$token = 'uf_' . wp_generate_password( 40, false, false );
			update_option( self::TOKEN_OPTION, $token, false );
		}
		return $token;
	}

	/**
	 * Rotate the bridge token and return the new plaintext token.
	 *
	 * @return string
	 */
	public static function rotate_token() {
		$token = 'uf_' . wp_generate_password( 40, false, false );
		update_option( self::TOKEN_OPTION, $token, false );
		return $token;
	}

	/**
	 * Strict origin check for CORS and frame-ancestors.
	 *
	 * @param string $origin Incoming Origin header.
	 * @return bool
	 */
	public static function is_allowed_origin( $origin ) {
		$origin = trim( (string) $origin );
		if ( 'https://my.wpids.com' === $origin ) {
			return true;
		}
		return (bool) preg_match( '#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $origin );
	}

	/**
	 * Emit CORS headers for approved Studio / local origins.
	 */
	public function send_cors_headers( $served, $result, $request, $server ) {
		$route = method_exists( $request, 'get_route' ) ? $request->get_route() : '';
		if ( 0 !== strpos( $route, '/' . self::REST_NAMESPACE ) ) {
			return $served;
		}

		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( self::is_allowed_origin( $origin ) ) {
			header( 'Access-Control-Allow-Origin: ' . $origin );
			header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
			header( 'Access-Control-Allow-Headers: Content-Type, Authorization, X-WPIDS-Token' );
			header( 'Access-Control-Allow-Credentials: true' );
		}
		return $served;
	}

	/**
	 * Allow embedding wp-admin when ?studio_mode=1 is active.
	 */
	public function maybe_send_studio_csp() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['studio_mode'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['studio_mode'] ) ) ) {
			header( "Content-Security-Policy: frame-ancestors 'self' https://my.wpids.com http://localhost:* http://127.0.0.1:*" );
		}
	}

	/**
	 * Hide WP Admin chrome in ?studio_mode=1 preview iframe.
	 */
	public function maybe_render_studio_mode() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['studio_mode'] ) || '1' !== sanitize_text_field( wp_unslash( $_GET['studio_mode'] ) ) ) {
			return;
		}
		echo '<style>#adminmenumain,#wpadminbar,#wpfooter{display:none!important;}#wpcontent,#wpbody-content{margin-left:0!important;padding-top:0!important;}</style>';
	}

	/**
	 * Authenticate incoming REST requests using constant-time bridge token or WP capability,
	 * with lightweight brute-force rate limiting on failed token attempts.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return bool|WP_Error
	 */
	public static function authorize_request( $request ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		$remote_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$rate_key  = 'utilfoge_auth_fail_' . md5( $remote_ip );
		$failures  = (int) get_transient( $rate_key );
		if ( $failures >= 20 ) {
			return new WP_Error(
				'utilfoge_rate_limited',
				__( 'Too many failed authentication attempts. Please try again later.', 'utility-for-generatepress' ),
				array( 'status' => 429 )
			);
		}

		$provided = (string) $request->get_header( 'X-WPIDS-Token' );
		if ( '' === $provided ) {
			$auth = (string) $request->get_header( 'Authorization' );
			if ( 0 === stripos( $auth, 'Bearer ' ) ) {
				$provided = trim( substr( $auth, 7 ) );
			}
		}

		$expected = self::get_token();
		if ( '' !== $provided && hash_equals( $expected, $provided ) ) {
			if ( $failures > 0 ) {
				delete_transient( $rate_key );
			}
			return true;
		}

		set_transient( $rate_key, $failures + 1, 15 * MINUTE_IN_SECONDS );

		return new WP_Error(
			'utilfoge_unauthorized',
			__( 'Unauthorized: Provide a valid X-WPIDS-Token / Bearer token or WP Application Password.', 'utility-for-generatepress' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Register Bridge v2 REST routes.
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/verify',
			array(
				array(
					'methods'             => array( 'GET', 'POST' ),
					'callback'            => array( $this, 'handle_verify' ),
					'permission_callback' => array( __CLASS__, 'authorize_request' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/probe',
			array(
				array(
					'methods'             => array( 'GET', 'POST' ),
					'callback'            => array( $this, 'handle_probe' ),
					'permission_callback' => array( __CLASS__, 'authorize_request' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/site-tree',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'handle_site_tree' ),
					'permission_callback' => array( __CLASS__, 'authorize_request' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/intervene',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_intervene' ),
					'permission_callback' => array( __CLASS__, 'authorize_request' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/snapshot',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_snapshot' ),
					'permission_callback' => array( __CLASS__, 'authorize_request' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/rollback',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_rollback' ),
					'permission_callback' => array( __CLASS__, 'authorize_request' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/site-profile',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'handle_get_site_profile' ),
					'permission_callback' => array( __CLASS__, 'authorize_request' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_save_site_profile' ),
					'permission_callback' => array( __CLASS__, 'authorize_request' ),
				),
			)
		);
	}

	/**
	 * Build site verification payload.
	 *
	 * @return array
	 */
	public static function build_verify_payload() {
		$theme       = wp_get_theme();
		$options     = get_option( 'utilfoge_utility_options', array() );
		$nuance_cfg  = UTILFOGE_Nuance_Module::get_config();
		$nuance_hash = ! empty( $nuance_cfg['nuance_hash'] ) ? $nuance_cfg['nuance_hash'] : UTILFOGE_Nuance_Module::compute_hash( $nuance_cfg );

		return array(
			'success'          => true,
			'protocol_version' => self::PROTOCOL_VERSION,
			'site_url'         => home_url(),
			'site_name'        => get_bloginfo( 'name' ),
			'wp_version'       => get_bloginfo( 'version' ),
			'php_version'      => PHP_VERSION,
			'theme'            => array(
				'slug'           => $theme->get_stylesheet(),
				'name'           => $theme->get( 'Name' ),
				'version'        => $theme->get( 'Version' ),
				'is_block_theme' => function_exists( 'wp_is_block_theme' ) ? wp_is_block_theme() : false,
			),
			'capabilities'     => array(
				'has_gp_premium'     => defined( 'GP_PREMIUM_VERSION' ),
				'gp_premium_version' => defined( 'GP_PREMIUM_VERSION' ) ? GP_PREMIUM_VERSION : null,
				'has_gb_free'        => defined( 'GENERATEBLOCKS_VERSION' ),
				'gb_version'         => defined( 'GENERATEBLOCKS_VERSION' ) ? GENERATEBLOCKS_VERSION : null,
				'has_gb_pro'         => defined( 'GENERATEBLOCKS_PRO_VERSION' ),
				'gb_pro_version'     => defined( 'GENERATEBLOCKS_PRO_VERSION' ) ? GENERATEBLOCKS_PRO_VERSION : null,
				'utilfoge_version'   => UTILFOGE_VERSION,
				'has_acf'            => function_exists( 'get_field' ),
				'has_metabox'        => function_exists( 'rwmb_meta' ),
				'active_modules'     => array(
					'bridge'          => true,
					'foundry'         => class_exists( 'UTILFOGE_Foundry' ) ? UTILFOGE_Foundry::is_active() : false,
					'foundry_state'   => class_exists( 'UTILFOGE_Foundry' ) ? UTILFOGE_Foundry::get_runtime_state() : 'disabled',
					'hook'            => UTILFOGE_Hook_Module::should_activate(),
					'aperture'        => class_exists( 'UTILFOGE_Aperture_Module' ) ? UTILFOGE_Aperture_Module::should_activate() : false,
					'clause'          => class_exists( 'UTILFOGE_Clause_Module' ) ? UTILFOGE_Clause_Module::should_activate() : false,
					'nuance'          => UTILFOGE_Nuance_Module::should_activate(),
					'lexicon'         => class_exists( 'UTILFOGE_Foundry' ) ? UTILFOGE_Foundry::is_active() : false,
					'font_library'    => class_exists( 'UTILFOGE_Font_Library' ) ? UTILFOGE_Font_Library::should_activate() : false,
					'mandate'         => class_exists( 'UTILFOGE_Mandate_Module' ) ? UTILFOGE_Mandate_Module::should_activate() : false,
					'customizer_sync' => ! empty( $options['enable_editor_sync'] ),
					'dark_mode'       => ! empty( $options['enable_dark_mode'] ),
					'mcp'             => isset( $options['enable_mcp_server'] ) ? (bool) $options['enable_mcp_server'] : true,
				),
			),
			'adapter_mode'     => self::get_adapter_mode(),
			'nuance_hash'      => $nuance_hash,
		);
	}

	/**
	 * Perform strict Drift Check comparing stored Nuance config against live
	 * GeneratePress Customizer (`generate_settings`), GenerateBlocks Pro Design Tokens,
	 * and optional caller-supplied expected tokens.
	 *
	 * @param array $expected_tokens Optional expected token map from caller.
	 * @return array
	 */
	public static function build_probe_payload( $expected_tokens = array() ) {
		$cfg         = UTILFOGE_Nuance_Module::get_config();
		$stored_hash = ! empty( $cfg['nuance_hash'] ) ? $cfg['nuance_hash'] : UTILFOGE_Nuance_Module::compute_hash( $cfg );
		$drift_items = array();

		// Build live snapshot of tokens from active sources.
		$live_cfg = $cfg;

		// 1. Live GeneratePress Customizer global colors (`generate_settings`).
		$gp_settings = get_option( 'generate_settings', array() );
		$gp_colors   = array();
		if ( is_array( $gp_settings ) && ! empty( $gp_settings['global_colors'] ) && is_array( $gp_settings['global_colors'] ) ) {
			foreach ( $gp_settings['global_colors'] as $c ) {
				if ( ! empty( $c['slug'] ) && isset( $c['color'] ) ) {
					$gp_colors[ '--' . sanitize_key( (string) $c['slug'] ) ] = trim( (string) $c['color'] );
				}
			}
		}

		// Compare stored Nuance colors with live GP Customizer colors when overlapping slugs exist.
		if ( ! empty( $cfg['colors'] ) && is_array( $cfg['colors'] ) ) {
			foreach ( $cfg['colors'] as $token => $expected_val ) {
				if ( isset( $gp_colors[ $token ] ) && strtolower( $gp_colors[ $token ] ) !== strtolower( trim( (string) $expected_val ) ) ) {
					$live_cfg['colors'][ $token ] = $gp_colors[ $token ];
					$drift_items[]                = array(
						'area'     => 'color_token',
						'key'      => $token,
						'expected' => (string) $expected_val,
						'actual'   => $gp_colors[ $token ],
					);
				}
			}
		}

		// 2. Live GenerateBlocks Pro Design Tokens (`gb_style_tokens` / :root style) when GB Pro is active.
		$gb_live_tokens = class_exists( 'UTILFOGE_Customizer_Sync' ) ? UTILFOGE_Customizer_Sync::get_live_gb_pro_tokens() : array();
		if ( ! empty( $gb_live_tokens ) ) {
			foreach ( array( 'colors', 'typography', 'spacing' ) as $group ) {
				if ( empty( $cfg[ $group ] ) || ! is_array( $cfg[ $group ] ) ) {
					continue;
				}
				foreach ( $cfg[ $group ] as $token => $expected_val ) {
					if ( isset( $gb_live_tokens[ $token ] ) && trim( (string) $gb_live_tokens[ $token ] ) !== trim( (string) $expected_val ) ) {
						$live_cfg[ $group ][ $token ] = $gb_live_tokens[ $token ];
						$drift_items[]                = array(
							'area'     => 'gb_pro_token',
							'key'      => $token,
							'expected' => (string) $expected_val,
							'actual'   => $gb_live_tokens[ $token ],
						);
					}
				}
			}
		}

		// 3. Recompute hash on live merged config and compare against stored nuance_hash.
		$live_hash = UTILFOGE_Nuance_Module::compute_hash( $live_cfg );
		if ( $stored_hash !== $live_hash ) {
			$drift_items[] = array(
				'area'     => 'nuance_hash',
				'key'      => 'wpids_nuance_config',
				'expected' => $stored_hash,
				'actual'   => $live_hash,
			);
		}

		// 4. Optional caller-provided expected_tokens map checked against live values.
		if ( is_array( $expected_tokens ) ) {
			foreach ( $expected_tokens as $key => $expected_val ) {
				$clean_key  = 0 === strpos( (string) $key, '--' ) ? (string) $key : '--' . sanitize_key( (string) $key );
				$actual_val = $gb_live_tokens[ $clean_key ]
					?? $gp_colors[ $clean_key ]
					?? $live_cfg['colors'][ $clean_key ]
					?? $live_cfg['typography'][ $clean_key ]
					?? $live_cfg['spacing'][ $clean_key ]
					?? null;

				if ( null !== $actual_val && trim( (string) $actual_val ) !== trim( (string) $expected_val ) ) {
					$drift_items[] = array(
						'area'     => 'design_token',
						'key'      => $clean_key,
						'expected' => (string) $expected_val,
						'actual'   => (string) $actual_val,
					);
				}
			}
		}

		return array(
			'success'                  => true,
			'site_url'                 => home_url(),
			'site_name'                => get_bloginfo( 'name' ),
			'adapter_mode'             => self::get_adapter_mode(),
			'in_sync'                  => empty( $drift_items ),
			'nuance_hash'              => $stored_hash,
			'live_hash'                => $live_hash,
			'drift_items'              => $drift_items,
			'wp_version'               => get_bloginfo( 'version' ),
			'php_version'              => PHP_VERSION,
			'permalink_structure'      => get_option( 'permalink_structure', '' ),
			'is_ready_for_agentic_ops' => true,
			'checked_at'               => gmdate( 'c' ),
		);
	}

	/**
	 * Build structural site tree payload.
	 *
	 * @return array
	 */
	public static function build_site_tree() {
		$format_post = static function ( $p ) {
			return array(
				'id'       => (int) $p->ID,
				'title'    => $p->post_title,
				'slug'     => $p->post_name,
				'status'   => $p->post_status,
				'url'      => get_permalink( $p->ID ),
				'edit_url' => admin_url( 'post.php?post=' . $p->ID . '&action=edit&studio_mode=1' ),
			);
		};

		$pages = array_map(
			$format_post,
			get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'pending' ), 'posts_per_page' => 50 ) )
		);
		$posts = array_map(
			$format_post,
			get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'draft', 'pending' ), 'posts_per_page' => 30 ) )
		);

		$cpts    = array();
		$schemas = get_option( UTILFOGE_Content_Model::CPT_OPTION, array() );
		if ( is_array( $schemas ) ) {
			foreach ( $schemas as $slug => $cfg ) {
				$items  = get_posts( array( 'post_type' => sanitize_key( $slug ), 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 20 ) );
				$cpts[] = array(
					'post_type'  => sanitize_key( $slug ),
					'label'      => $cfg['label'] ?? ucfirst( $slug ),
					'taxonomies' => isset( $cfg['taxonomies'] ) ? $cfg['taxonomies'] : array(),
					'count'      => count( $items ),
					'items'      => array_map( $format_post, $items ),
				);
			}
		}

		$element_source = defined( 'GP_PREMIUM_VERSION' ) ? 'gp_elements' : UTILFOGE_Hook_Module::POST_TYPE;
		$el_posts       = get_posts( array( 'post_type' => $element_source, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 50 ) );
		$elements       = array_map(
			static function ( $el ) use ( $element_source ) {
				return array(
					'id'               => (int) $el->ID,
					'source'           => $element_source,
					'title'            => $el->post_title,
					'hook_name'        => (string) get_post_meta( $el->ID, 'gp_elements' === $element_source ? '_generate_hook' : '_utilfoge_hook_name', true ),
					'display_location' => (string) get_post_meta( $el->ID, 'gp_elements' === $element_source ? '_generate_element_display_conditions' : '_utilfoge_display_location', true ),
					'status'           => $el->post_status,
				);
			},
			$el_posts
		);

		$menus          = array();
		$menu_locations = get_nav_menu_locations();
		$id_to_location = array();
		if ( is_array( $menu_locations ) ) {
			foreach ( $menu_locations as $loc_key => $loc_menu_id ) {
				if ( $loc_menu_id ) {
					$id_to_location[ (int) $loc_menu_id ] = (string) $loc_key;
				}
			}
		}
		foreach ( wp_get_nav_menus() as $m ) {
			$menus[] = array(
				'id'         => (int) $m->term_id,
				'name'       => $m->name,
				'location'   => $id_to_location[ (int) $m->term_id ] ?? '',
				'item_count' => (int) $m->count,
			);
		}

		$nuance_cfg    = UTILFOGE_Nuance_Module::get_config();
		$global_styles = array();
		if ( ! empty( $nuance_cfg['global_styles'] ) && is_array( $nuance_cfg['global_styles'] ) ) {
			foreach ( array_keys( $nuance_cfg['global_styles'] ) as $selector ) {
				$global_styles[] = array(
					'selector' => $selector,
					'source'   => defined( 'GENERATEBLOCKS_PRO_VERSION' ) ? 'gb_pro_styles' : 'utilfoge_nuance',
				);
			}
		}

		return array(
			'success'       => true,
			'adapter_mode'  => self::get_adapter_mode(),
			'pages'         => $pages,
			'posts'         => $posts,
			'cpts'          => $cpts,
			'elements'      => $elements,
			'menus'         => $menus,
			'global_styles' => $global_styles,
		);
	}

	/**
	 * Execute an atomic intervention with mandatory pre-write snapshot.
	 *
	 * @param string $action          Intervention action name.
	 * @param array  $payload         Action payload.
	 * @param bool   $dry_run         If true, validates without mutating DB.
	 * @param bool   $create_snapshot Whether to snapshot before write.
	 * @param string $actor           Audit actor ('bridge', 'mcp', 'admin').
	 * @return array|WP_Error
	 */
	public static function execute_intervention( $action, $payload = array(), $dry_run = false, $create_snapshot = true, $actor = 'bridge' ) {
		$action  = sanitize_key( (string) $action );
		$payload = is_array( $payload ) ? $payload : array();

		$allowed = array(
			'upsert_page',
			'upsert_pattern',
			'upsert_hook_or_element',
			'sync_nuance',
			'register_cpt_schema',
			'update_seo_meta',
			'update_fields',
			'update_menu',
		);

		if ( ! in_array( $action, $allowed, true ) ) {
			return new WP_Error( 'utilfoge_unknown_action', __( 'Unsupported intervention action.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
		}

		if ( $dry_run ) {
			return array(
				'success'      => true,
				'dry_run'      => true,
				'action'       => $action,
				'adapter_used' => self::get_adapter_mode(),
				'diff_summary' => sprintf( 'Dry-run validated %s without mutating WordPress.', $action ),
			);
		}

		$snapshot_id = null;
		if ( $create_snapshot ) {
			$target_ids  = ! empty( $payload['id'] ) ? array( absint( $payload['id'] ) ) : array();
			$target_slug = ! empty( $payload['slug'] ) ? array( sanitize_title( $payload['slug'] ) ) : array( '*' );
			$snap        = UTILFOGE_Snapshot::create( $target_slug, 'Pre-' . $action, $actor, $target_ids );
			if ( is_wp_error( $snap ) ) {
				return $snap;
			}
			$snapshot_id = $snap['snapshotId'];
		}

		switch ( $action ) {
			case 'upsert_page':
			case 'upsert_pattern':
				$post_type = ( 'upsert_pattern' === $action ) ? 'wp_block' : sanitize_key( $payload['post_type'] ?? 'page' );
				$status    = sanitize_key( $payload['status'] ?? 'draft' );
				$post_data = array(
					'post_type'    => $post_type,
					'post_title'   => sanitize_text_field( $payload['title'] ?? 'Untitled' ),
					'post_name'    => ! empty( $payload['slug'] ) ? sanitize_title( $payload['slug'] ) : '',
					'post_content' => wp_slash( (string) ( $payload['content'] ?? '' ) ),
					'post_status'  => in_array( $status, array( 'draft', 'publish', 'pending', 'private' ), true ) ? $status : 'draft',
				);

				$is_new = true;
				if ( ! empty( $payload['id'] ) && get_post( absint( $payload['id'] ) ) ) {
					$is_new          = false;
					$post_data['ID'] = absint( $payload['id'] );
					$post_id         = wp_update_post( $post_data, true );
				} else {
					$post_id = wp_insert_post( $post_data, true );
				}

				if ( is_wp_error( $post_id ) ) {
					return $post_id;
				}

				if ( $is_new && $snapshot_id ) {
					UTILFOGE_Snapshot::attach_created_post( $snapshot_id, $post_id );
				}

				if ( 'upsert_pattern' === $action ) {
					update_post_meta( $post_id, 'wp_pattern_sync_status', 'unsynced' );
				}

				if ( ! empty( $payload['meta'] ) && is_array( $payload['meta'] ) ) {
					foreach ( $payload['meta'] as $mk => $mv ) {
						update_post_meta( $post_id, sanitize_key( (string) $mk ), is_scalar( $mv ) ? sanitize_textarea_field( (string) $mv ) : wp_json_encode( $mv ) );
					}
				}

				return array(
					'success'      => true,
					'action'       => $action,
					'adapter_used' => self::get_adapter_mode(),
					'snapshot_id'  => $snapshot_id,
					'target'       => array(
						'id'          => (int) $post_id,
						'post_type'   => $post_type,
						'status'      => get_post_status( $post_id ),
						'preview_url' => get_preview_post_link( $post_id ) ?: get_permalink( $post_id ),
						'edit_url'    => admin_url( 'post.php?post=' . $post_id . '&action=edit&studio_mode=1' ),
					),
					'diff_summary' => sprintf( 'Upserted %s #%d (%s).', $post_type, $post_id, get_post_status( $post_id ) ),
				);

			case 'upsert_hook_or_element':
				$post_type = defined( 'GP_PREMIUM_VERSION' ) ? 'gp_elements' : UTILFOGE_Hook_Module::POST_TYPE;
				$status    = sanitize_key( $payload['status'] ?? 'draft' );
				$data      = array(
					'post_type'    => $post_type,
					'post_title'   => sanitize_text_field( $payload['title'] ?? 'Hook Element' ),
					'post_content' => wp_slash( (string) ( $payload['content'] ?? '' ) ),
					'post_status'  => in_array( $status, array( 'draft', 'publish', 'pending' ), true ) ? $status : 'draft',
				);
				$is_new_el = empty( $payload['id'] ) || ! get_post( absint( $payload['id'] ) );
				$el_id     = ! $is_new_el ? wp_update_post( array_merge( $data, array( 'ID' => absint( $payload['id'] ) ) ), true ) : wp_insert_post( $data, true );
				if ( is_wp_error( $el_id ) ) {
					return $el_id;
				}
				if ( $is_new_el && $snapshot_id ) {
					UTILFOGE_Snapshot::attach_created_post( $snapshot_id, $el_id );
				}
				$hook_name = sanitize_key( $payload['hook_name'] ?? 'generate_before_footer' );
				$location  = sanitize_key( $payload['display_location'] ?? 'entire_site' );
				if ( 'gp_elements' === $post_type ) {
					update_post_meta( $el_id, '_generate_element_type', 'block' );
					update_post_meta( $el_id, '_generate_hook', $hook_name );
				} else {
					update_post_meta( $el_id, '_utilfoge_hook_name', $hook_name );
					update_post_meta( $el_id, '_utilfoge_display_location', $location );
					update_post_meta( $el_id, '_utilfoge_hook_priority', max( 1, absint( $payload['priority'] ?? 10 ) ) );
				}
				return array(
					'success'      => true,
					'action'       => $action,
					'adapter_used' => self::get_adapter_mode(),
					'snapshot_id'  => $snapshot_id,
					'target'       => array( 'id' => (int) $el_id, 'post_type' => $post_type, 'status' => get_post_status( $el_id ) ),
					'diff_summary' => sprintf( 'Upserted %s #%d on hook %s.', $post_type, $el_id, $hook_name ),
				);

			case 'sync_nuance':
				// Always update reference hash & config; when GB Pro is active, Nuance module
				// yields its frontend CSS and we route tokens directly to GB Pro Design Tokens.
				$saved        = UTILFOGE_Nuance_Module::save_config( $payload );
				$sync_target  = 'wpids_nuance_config';
				$gb_sync_info = null;

				if ( defined( 'GENERATEBLOCKS_PRO_VERSION' ) && class_exists( 'UTILFOGE_Customizer_Sync' ) ) {
					if ( UTILFOGE_Customizer_Sync::is_gb_pro_available() ) {
						$syncer = new UTILFOGE_Customizer_Sync();
						$res    = $syncer->sync_nuance_tokens( $saved );
						if ( is_wp_error( $res ) ) {
							return $res;
						}
						$sync_target  = 'gb_style_tokens';
						$gb_sync_info = $res;
					} else {
						// GB Pro is defined (e.g. older version or stubbed environment); record intent cleanly.
						$sync_target = 'gb_pro_compat';
					}
				}

				return array(
					'success'      => true,
					'action'       => $action,
					'adapter_used' => self::get_adapter_mode(),
					'snapshot_id'  => $snapshot_id,
					'nuance_hash'  => $saved['nuance_hash'],
					'sync_target'  => $sync_target,
					'gb_pro_sync'  => $gb_sync_info,
					'diff_summary' => sprintf( 'Synced Nuance design tokens and global styles via %s.', $sync_target ),
				);

			case 'register_cpt_schema':
				$res = UTILFOGE_Content_Model::upsert_cpt_schema( $payload );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				return array(
					'success'      => true,
					'action'       => $action,
					'adapter_used' => self::get_adapter_mode(),
					'snapshot_id'  => $snapshot_id,
					'target'       => $res,
					'diff_summary' => sprintf( 'Registered CPT schema %s.', $res['post_type'] ),
				);

			case 'update_seo_meta':
				$pid = absint( $payload['id'] ?? $payload['post_id'] ?? 0 );
				if ( ! $pid || ! get_post( $pid ) ) {
					return new WP_Error( 'missing_post_id', __( 'Valid post id is required.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
				}
				$keys = array( 'seo_title', 'seo_description', 'focus_keyword', 'canonical', 'json_ld' );
				foreach ( $keys as $k ) {
					if ( isset( $payload[ $k ] ) ) {
						$val = is_scalar( $payload[ $k ] ) ? (string) $payload[ $k ] : wp_json_encode( $payload[ $k ] );
						update_post_meta( $pid, '_wpids_' . $k, wp_kses_post( $val ) );
					}
				}
				return array(
					'success'      => true,
					'action'       => $action,
					'adapter_used' => self::get_adapter_mode(),
					'snapshot_id'  => $snapshot_id,
					'target'       => array( 'id' => $pid ),
					'diff_summary' => sprintf( 'Updated SEO metadata on post #%d.', $pid ),
				);

			case 'update_fields':
				$pid = absint( $payload['id'] ?? $payload['post_id'] ?? 0 );
				if ( ! $pid || ! get_post( $pid ) ) {
					return new WP_Error( 'missing_post_id', __( 'Valid post id is required.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
				}
				$written = UTILFOGE_Content_Model::write_fields( $pid, $payload['fields'] ?? array() );
				return array(
					'success'      => true,
					'action'       => $action,
					'adapter_used' => self::get_adapter_mode(),
					'snapshot_id'  => $snapshot_id,
					'target'       => $written,
					'diff_summary' => sprintf( 'Updated %d custom fields on post #%d via %s.', count( $written['updated'] ), $pid, $written['source'] ),
				);

			case 'update_menu':
				return self::handle_update_menu_intervention( $payload, $snapshot_id );
		}

		return new WP_Error( 'utilfoge_unhandled_action', __( 'Action not handled.', 'utility-for-generatepress' ), array( 'status' => 500 ) );
	}

	/**
	 * Execute `update_menu` intervention cleanly with explicit semantic CSS classes
	 * (no positional `:nth-child()` assumptions) and root-relative internal URLs.
	 *
	 * @param array       $payload     Menu update payload.
	 * @param string|null $snapshot_id Pre-write snapshot ID.
	 * @return array|WP_Error
	 */
	private static function handle_update_menu_intervention( $payload, $snapshot_id ) {
		$menu_id   = absint( $payload['menu_id'] ?? $payload['id'] ?? 0 );
		$menu_name = sanitize_text_field( (string) ( $payload['name'] ?? '' ) );
		$location  = sanitize_key( (string) ( $payload['location'] ?? '' ) );
		$items     = isset( $payload['items'] ) && is_array( $payload['items'] ) ? $payload['items'] : array();
		$replace   = ! empty( $payload['replace_items'] );

		$menu_obj = $menu_id ? wp_get_nav_menu_object( $menu_id ) : ( '' !== $menu_name ? wp_get_nav_menu_object( $menu_name ) : false );

		if ( ! $menu_obj ) {
			if ( '' === $menu_name ) {
				return new WP_Error( 'missing_menu_name', __( 'Provide an existing menu_id or a menu name to create.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
			}
			$created = wp_create_nav_menu( $menu_name );
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			$menu_id  = (int) $created;
			$menu_obj = wp_get_nav_menu_object( $menu_id );
		} else {
			$menu_id = (int) $menu_obj->term_id;
		}

		if ( '' !== $location ) {
			$locations              = get_nav_menu_locations();
			$locations              = is_array( $locations ) ? $locations : array();
			$locations[ $location ] = $menu_id;
			set_theme_mod( 'nav_menu_locations', $locations );
		}

		if ( $replace ) {
			$existing_items = wp_get_nav_menu_items( $menu_id );
			if ( is_array( $existing_items ) ) {
				foreach ( $existing_items as $old_item ) {
					wp_delete_post( (int) $old_item->ID, true );
				}
			}
		}

		$site_origin   = rtrim( home_url(), '/' );
		$updated_items = array();
		$position      = 1;

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title = sanitize_text_field( (string) ( $item['title'] ?? '' ) );
			if ( '' === $title ) {
				continue;
			}

			$raw_url = trim( (string) ( $item['url'] ?? '#' ) );
			if ( 0 === strpos( $raw_url, $site_origin . '/' ) ) {
				// Enforce root-relative URL for internal links.
				$raw_url = substr( $raw_url, strlen( $site_origin ) );
			}
			$clean_url = ( 0 === strpos( $raw_url, '/' ) || 0 === strpos( $raw_url, '#' ) )
				? sanitize_text_field( $raw_url )
				: esc_url_raw( $raw_url );

			$classes_raw = $item['classes'] ?? array();
			if ( is_array( $classes_raw ) ) {
				$classes_str = implode( ' ', array_filter( array_map( 'sanitize_html_class', $classes_raw ) ) );
			} else {
				$classes_str = implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $classes_raw ) ) ) );
			}

			$item_args = array(
				'menu-item-title'     => $title,
				'menu-item-url'       => $clean_url,
				'menu-item-status'    => 'publish',
				'menu-item-type'      => sanitize_key( (string) ( $item['type'] ?? 'custom' ) ),
				'menu-item-classes'   => $classes_str,
				'menu-item-target'    => in_array( (string) ( $item['target'] ?? '' ), array( '_blank', '_self' ), true ) ? (string) $item['target'] : '',
				'menu-item-parent-id' => absint( $item['parent_id'] ?? 0 ),
				'menu-item-position'  => isset( $item['position'] ) ? absint( $item['position'] ) : $position,
			);

			if ( ! empty( $item['object'] ) && ! empty( $item['object_id'] ) ) {
				$item_args['menu-item-object']    = sanitize_key( (string) $item['object'] );
				$item_args['menu-item-object-id'] = absint( $item['object_id'] );
			}

			$item_db_id = absint( $item['id'] ?? 0 );
			$res_id     = wp_update_nav_menu_item( $menu_id, $item_db_id, $item_args );
			if ( ! is_wp_error( $res_id ) ) {
				$updated_items[] = array(
					'id'      => (int) $res_id,
					'title'   => $title,
					'url'     => $clean_url,
					'classes' => $classes_str,
				);
			}
			++$position;
		}

		return array(
			'success'      => true,
			'action'       => 'update_menu',
			'adapter_used' => self::get_adapter_mode(),
			'snapshot_id'  => $snapshot_id,
			'target'       => array(
				'id'       => $menu_id,
				'name'     => $menu_obj ? $menu_obj->name : $menu_name,
				'location' => $location,
				'items'    => $updated_items,
			),
			'diff_summary' => sprintf( 'Updated menu #%d (%d items).', $menu_id, count( $updated_items ) ),
		);
	}

	// ── REST Callbacks ──────────────────────────────────────────────────

	public function handle_verify() {
		return rest_ensure_response( self::build_verify_payload() );
	}

	public function handle_probe( $request ) {
		$expected = $request->get_param( 'expected_tokens' );
		return rest_ensure_response( self::build_probe_payload( is_array( $expected ) ? $expected : array() ) );
	}

	public function handle_site_tree() {
		return rest_ensure_response( self::build_site_tree() );
	}

	public function handle_intervene( $request ) {
		$action          = (string) $request->get_param( 'action' );
		$payload         = $request->get_param( 'payload' );
		$dry_run         = (bool) $request->get_param( 'dry_run' );
		$create_snapshot = $request->get_param( 'create_snapshot' );
		$result          = self::execute_intervention(
			$action,
			is_array( $payload ) ? $payload : array(),
			$dry_run,
			null === $create_snapshot ? true : (bool) $create_snapshot,
			'bridge'
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	public function handle_snapshot( $request ) {
		$slugs  = $request->get_param( 'targetSlugs' );
		$reason = (string) ( $request->get_param( 'reason' ) ?: 'Manual Bridge snapshot' );
		$res    = UTILFOGE_Snapshot::create( is_array( $slugs ) ? $slugs : array( '*' ), $reason, 'bridge' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( array_merge( array( 'success' => true ), $res ) );
	}

	public function handle_rollback( $request ) {
		$snapshot_id = (string) $request->get_param( 'snapshotId' );
		$res         = UTILFOGE_Snapshot::rollback( $snapshot_id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return rest_ensure_response( $res );
	}

	public function handle_get_site_profile() {
		$profile = get_option( self::PROFILE_OPTION, array() );
		return rest_ensure_response(
			array(
				'success' => true,
				'profile' => is_array( $profile ) ? $profile : array(),
			)
		);
	}

	public function handle_save_site_profile( $request ) {
		$incoming = $request->get_param( 'profile' );
		if ( ! is_array( $incoming ) ) {
			$incoming = $request->get_json_params();
		}
		$clean = array();
		if ( is_array( $incoming ) ) {
			foreach ( $incoming as $k => $v ) {
				$clean[ sanitize_key( (string) $k ) ] = sanitize_textarea_field( (string) $v );
			}
		}
		update_option( self::PROFILE_OPTION, $clean, false );
		return rest_ensure_response(
			array(
				'success' => true,
				'profile' => $clean,
			)
		);
	}
}
