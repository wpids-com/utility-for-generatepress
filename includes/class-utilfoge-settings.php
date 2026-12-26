<?php
/**
 * Settings Class.
 * Handles WP-Admin options page for modular toggles.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Settings {

	public function init() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ), 999 );
		add_action( 'admin_init', array( $this, 'handle_toggles' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_utilfoge_rotate_bridge_token', array( $this, 'handle_rotate_token' ) );
		add_action( 'admin_post_utilfoge_admin_rollback', array( $this, 'handle_admin_rollback' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_dashboard_assets' ) );
	}

	public function enqueue_dashboard_assets( $hook ) {
		if ( 'appearance_page_utilfoge-utility' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'utilfoge-admin-common',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-admin-common.css',
			array(),
			UTILFOGE_VERSION
		);
	}

	/**
	 * Get all module definitions grouped into:
	 * - Utilities (lightweight GeneratePress / Customizer helpers)
	 * - Framework (Foundry top-level menu)
	 * - Connectivity & AI (Relay Bridge & Relay MCP — independent of Foundry)
	 *
	 * All 1.1.x option keys are strictly preserved for backward compatibility.
	 */
	public function get_modules() {
		$modules = array(
			// Group: Utilities
			'enable_color_manager' => array(
				'group'       => 'utilities',
				'name'        => __( 'Chroma', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Color Management, Shades & Harmonies', 'utility-for-generatepress' ),
				'desc'        => __( 'Import :root colors, generate shades/tints (10–90), and build harmony variants.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'customize.php' ),
			),
			'enable_gradient_palette' => array(
				'group'       => 'utilities',
				'name'        => __( 'Luster', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Gradient Palette & Native Presets', 'utility-for-generatepress' ),
				'desc'        => __( 'Linear/radial gradient builder with native WordPress presets (--wp--preset--gradient--*) and utility classes.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'customize.php' ),
			),
			'enable_typography' => array(
				'group'       => 'utilities',
				'name'        => __( 'Cadence', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Fluid Typography (clamp())', 'utility-for-generatepress' ),
				'desc'        => __( 'Responsive typography scale using CSS clamp() with modular ratios and live preview.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'customize.php' ),
			),
			'enable_dark_mode' => array(
				'group'       => 'utilities',
				'name'        => __( 'Dusk', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Native Dark / Light Mode', 'utility-for-generatepress' ),
				'desc'        => __( 'Native Dark/Light Mode toggle with HSL contrast boosting, .dark overrides, and dark mode logos.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'customize.php' ),
			),
			// Option key enable_editor_sync is kept for backward compatibility with 1.1.x.
			'enable_editor_sync' => array(
				'group'    => 'utilities',
				'name'     => __( 'Align', 'utility-for-generatepress' ),
				'subtitle' => __( 'Customizer ↔ GB Pro Tokens & Editor Sync', 'utility-for-generatepress' ),
				'desc'     => UTILFOGE_Customizer_Sync::is_gb_pro_available()
					? __( 'Two-way sync between GeneratePress Global Colors and GenerateBlocks Pro Design Tokens (2.8.0+) plus Gutenberg Editor CSS.', 'utility-for-generatepress' )
					: __( 'Syncs Child Theme & Customizer CSS to the block editor. Automatically upgrades to Design Token Sync when GB Pro 2.8.0+ is active.', 'utility-for-generatepress' ),
				'sync_now' => true,
			),
			'enable_export_import' => array(
				'group'    => 'utilities',
				'name'     => __( 'Parcel', 'utility-for-generatepress' ),
				'subtitle' => __( 'GP & GenerateBlocks Export / Import', 'utility-for-generatepress' ),
				'desc'     => __( 'Backup and migrate GeneratePress settings, GP Elements, GB Global Styles, Design Tokens, Patterns, and SVGs.', 'utility-for-generatepress' ),
			),
			// Group: Framework
			'enable_foundry' => array(
				'group'       => 'framework',
				'name'        => __( 'Foundry', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Class-First Framework for GeneratePress & GenerateBlocks', 'utility-for-generatepress' ),
				'desc'        => __( 'Adds the top-level Foundry menu in WP Admin with Nuance, Lexicon (GB Custom Attributes & Class Autocomplete), Inlay, Archetype, Facet, and Settings.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'admin.php?page=utilfoge-foundry' ),
				'is_page'     => true,
			),
			// Group: Connectivity & AI (independent of Foundry)
			'enable_wpids_bridge' => array(
				'group'    => 'connectivity',
				'name'     => __( 'Relay Bridge', 'utility-for-generatepress' ),
				'subtitle' => __( 'REST API v2, Safety Snapshots & CORS', 'utility-for-generatepress' ),
				'desc'     => __( 'Exposes /wp-json/utilfoge/v1/* REST Bridge with fail-closed pre-write snapshots and strict CORS. Works independently of Foundry.', 'utility-for-generatepress' ),
			),
			'enable_mcp_server' => array(
				'group'    => 'connectivity',
				'name'     => __( 'Relay MCP', 'utility-for-generatepress' ),
				'subtitle' => __( 'Dual-Mode MCP Server & WordPress Abilities', 'utility-for-generatepress' ),
				'desc'     => __( 'Exposes wp_register_ability() and Streamable HTTP JSON-RPC /mcp with read/write separation and Pending Publish Approvals.', 'utility-for-generatepress' ),
			),
		);

		return apply_filters( 'utilfoge_modules', $modules );
	}

	public function add_admin_menu() {
		add_submenu_page(
			'themes.php',
			esc_html__( 'Utility for GeneratePress Settings', 'utility-for-generatepress' ),
			esc_html__( 'Utility', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-utility',
			array( $this, 'render_settings_page' )
		);

		$this->reposition_menu();
	}

	/**
	 * Place "Utility" above "Theme Editor", after all GeneratePress and GP Premium items.
	 */
	private function reposition_menu() {
		global $submenu;

		if ( empty( $submenu['themes.php'] ) || ! is_array( $submenu['themes.php'] ) ) {
			return;
		}

		$ours   = null;
		$others = array();

		foreach ( $submenu['themes.php'] as $item ) {
			if ( isset( $item[2] ) && 'utilfoge-utility' === $item[2] ) {
				$ours = $item;
			} else {
				$others[] = $item;
			}
		}

		if ( null === $ours ) {
			return;
		}

		$result   = array();
		$inserted = false;

		foreach ( $others as $item ) {
			if ( ! $inserted && isset( $item[2] ) && in_array( $item[2], array( 'theme-editor.php', 'plugin-editor.php' ), true ) ) {
				$result[] = $ours;
				$inserted = true;
			}
			$result[] = $item;
		}

		if ( ! $inserted ) {
			$result[] = $ours;
		}

		$submenu['themes.php'] = $result; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering our own submenu entry.
	}

	public function register_settings() {
		// No custom CSS registration anymore
	}

	/**
	 * Rotate the WPIDS Bridge & MCP bearer token.
	 */
	public function handle_rotate_token() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_rotate_bridge_token' );
		if ( class_exists( 'UTILFOGE_Bridge' ) ) {
			UTILFOGE_Bridge::rotate_token();
		}
		wp_safe_redirect( add_query_arg( 'token_rotated', '1', admin_url( 'themes.php?page=utilfoge-utility#utilfoge-bridge-panel' ) ) );
		exit;
	}

	/**
	 * Admin-triggered snapshot rollback.
	 */
	public function handle_admin_rollback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_admin_rollback' );
		$snapshot_id = isset( $_POST['snapshot_id'] ) ? sanitize_text_field( wp_unslash( $_POST['snapshot_id'] ) ) : '';
		$status      = 'failed';
		if ( class_exists( 'UTILFOGE_Snapshot' ) && '' !== $snapshot_id ) {
			$res    = UTILFOGE_Snapshot::rollback( $snapshot_id );
			$status = is_wp_error( $res ) ? 'failed' : 'restored';
		}
		wp_safe_redirect( add_query_arg( 'rollback_status', $status, admin_url( 'themes.php?page=utilfoge-utility#utilfoge-bridge-panel' ) ) );
		exit;
	}

	public function handle_toggles() {
		if ( isset( $_GET['page'] ) && $_GET['page'] === 'utilfoge-utility' && isset( $_GET['action'] ) && $_GET['action'] === 'toggle_module' && isset( $_GET['module'] ) && isset( $_GET['_wpnonce'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Unauthorized action.', 'utility-for-generatepress' ) );
			}

			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			
			if ( wp_verify_nonce( $nonce, 'utilfoge_toggle_module' ) ) {
				$module_id = sanitize_text_field( wp_unslash( $_GET['module'] ) );
				$modules = $this->get_modules();
				
				if ( ! isset( $modules[ $module_id ] ) ) {
					return;
				}

				$options = get_option( 'utilfoge_utility_options', array() );
				$default_state = isset( $modules[ $module_id ]['default'] ) ? $modules[ $module_id ]['default'] : true;
				$current_state = isset( $options[ $module_id ] ) ? $options[ $module_id ] : $default_state;
				
				$options[ $module_id ] = ! $current_state;
				update_option( 'utilfoge_utility_options', $options );
				
				$message = $options[ $module_id ] ? 'activated' : 'deactivated';
				$redirect_url = add_query_arg(
					array(
						'message'   => $message,
						'module_id' => $module_id,
						'msg_nonce' => wp_create_nonce( 'utilfoge_show_message' ),
					),
					admin_url( 'themes.php?page=utilfoge-utility' )
				);
				wp_safe_redirect( $redirect_url );
				exit;
			}
		}
	}

	public function render_settings_page() {
		$options = get_option( 'utilfoge_utility_options', array() );
		$modules = $this->get_modules();
		?>
		<div class="utilfoge-dashboard-header">
			<div class="utilfoge-dashboard-header__title">
				<h1>
					<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 600"><path d="M485.2 427.8l-99.1-46.2 15.8-34c5.6-11.9 8.8-24.3 10-36.7 3.3-33.7-9-67.3-33.2-91.1-8.9-8.7-19.3-16.1-31.3-21.7-11.9-5.6-24.3-8.8-36.7-10-33.7-3.3-67.4 9-91.1 33.2-8.7 8.9-16.1 19.3-21.7 31.3l-15.8 34-30.4 65.2c-.7 1.5-.1 3.3 1.5 4l65.2 30.4 34 15.8 34 15.8 68 31.7 74.7 34.8c-65 45.4-152.1 55.2-228.7 17.4C90.2 447.4 44.1 313.3 97.3 202.6c53.3-110.8 186-158.5 297.8-106.3 88.1 41.1 137.1 131.9 129.1 223.4-.1 1.3.6 2.4 1.7 3l65.6 30.6c1.8.8 3.9-.3 4.2-2.2 22.6-130.7-44-265.4-170.5-323.5-150.3-69-327-4.1-396.9 145.8-70 150.1-5.1 328.5 145.1 398.5 114.1 53.2 244.5 28.4 331.3-52.3 17.9-16.6 33.9-35.6 47.5-56.8 1-1.5.4-3.6-1.3-4.3l-65.7-30.7zm-235-109.6l15.8-34c8.8-18.8 31.1-26.9 49.8-18.1s26.9 31 18.1 49.8l-15.8 34-34-15.8-33.9-15.9z" fill="currentColor" /></svg>
					<?php esc_html_e( 'Utilfoge - Utility for GeneratePress', 'utility-for-generatepress' ); ?>
					<span class="utilfoge-beta-badge"><?php echo esc_html( UTILFOGE_VERSION ); ?></span>
				</h1>
			</div>
			<div class="utilfoge-dashboard-header__nav">
				<a href="#" class="utilfoge-active"><?php esc_html_e( 'Utilities', 'utility-for-generatepress' ); ?></a>
				<a href="https://wpids.com/documentation" target="_blank"><?php esc_html_e( 'Documentation', 'utility-for-generatepress' ); ?></a>
				<a href="https://wpids.com/help-support" target="_blank"><?php esc_html_e( 'Support', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>

		<div class="wrap" style="margin-top: 0;">
			<div class="utilfoge-dashboard-content">
				
				<?php 
				/**
				 * Hook to render extra content above the module list.
				 */
				do_action( 'utilfoge_dashboard_before_modules' ); 
				?>


				<?php
				$groups = array(
					'utilities'    => __( 'Utilities', 'utility-for-generatepress' ),
					'framework'    => __( 'Framework', 'utility-for-generatepress' ),
					'connectivity' => __( 'Connectivity & AI', 'utility-for-generatepress' ),
				);
				foreach ( $groups as $group_key => $group_label ) :
					$group_modules = array_filter(
						$modules,
						static function ( $m ) use ( $group_key ) {
							return ( $m['group'] ?? 'utilities' ) === $group_key;
						}
					);
					if ( empty( $group_modules ) ) {
						continue;
					}
				?>
				<div class="utilfoge-section-title">
					<h2><?php echo esc_html( $group_label ); ?></h2>
				</div>

				<div class="utilfoge-module-list">
					<?php
					foreach ( $group_modules as $id => $module ) :
						$default_state = isset( $module['default'] ) ? $module['default'] : true;
						$is_active = isset( $options[ $id ] ) ? $options[ $id ] : $default_state;
						$toggle_url = wp_nonce_url( admin_url( 'themes.php?page=utilfoge-utility&action=toggle_module&module=' . $id ), 'utilfoge_toggle_module' );

						$shadow_color = $is_active ? 'var(--wp-components-color-accent, var(--wp-admin-theme-color, #007cba))' : 'rgb(221, 221, 221)';
						$row_style = "box-shadow: {$shadow_color} -5px 0px 0px;";
					?>
					<div class="utilfoge-module-row <?php echo esc_attr( $is_active ? 'utilfoge-active' : 'utilfoge-inactive' ); ?>" style="<?php echo esc_attr( $row_style ); ?>">
						<div class="utilfoge-module-info">
							<h3>
								<?php echo esc_html( $module['name'] ); ?>
								<?php if ( ! empty( $module['subtitle'] ) ) : ?>
									<span style="font-weight:400;font-size:13px;color:#646970;margin-left:6px;">— <?php echo esc_html( $module['subtitle'] ); ?></span>
								<?php endif; ?>
								<?php if ( $is_active && ! empty( $module['is_page'] ) && ! empty( $module['action_link'] ) ) : ?>
									<a class="utilfoge-module-action" href="<?php echo esc_url( $module['action_link'] ); ?>">
										<?php esc_html_e( 'Open Foundry →', 'utility-for-generatepress' ); ?>
									</a>
								<?php endif; ?>
							</h3>
							<p><?php echo esc_html( $module['desc'] ); ?></p>
							<?php
							if ( $is_active && ! empty( $module['sync_now'] ) ) :
								$sync_status = UTILFOGE_Customizer_Sync::get_status();
								if ( ! empty( $sync_status['message'] ) ) :
									$sync_note = $sync_status['message'];
									if ( ! empty( $sync_status['skipped'] ) ) {
										$sync_note .= ' ' . sprintf(
											/* translators: %d: number of tokens */
											_n( '%d existing token was left untouched.', '%d existing tokens were left untouched.', (int) $sync_status['skipped'], 'utility-for-generatepress' ),
											(int) $sync_status['skipped']
										);
									}
									?>
									<p><?php echo esc_html( $sync_note ); ?></p>
								<?php endif; ?>
							<?php endif; ?>
						</div>
						<div class="utilfoge-module-actions">
							<?php
							$msg_nonce = isset( $_GET['msg_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['msg_nonce'] ) ) : '';
							$msg_type  = isset( $_GET['message'] ) ? sanitize_text_field( wp_unslash( $_GET['message'] ) ) : '';
							$msg_id    = isset( $_GET['module_id'] ) ? sanitize_text_field( wp_unslash( $_GET['module_id'] ) ) : '';

							$show_message = ( wp_verify_nonce( $msg_nonce, 'utilfoge_show_message' ) && $msg_id === $id );
							if ( $show_message ) :
								$msg_text = ( $msg_type === 'activated' ) ? __( 'Module activated.', 'utility-for-generatepress' ) : __( 'Module deactivated.', 'utility-for-generatepress' );
							?>
								<span class="utilfoge-module-message utilfoge-module-message__show"><?php echo esc_html( $msg_text ); ?></span>
							<?php endif; ?>

							<?php if ( $is_active && ! empty( $module['action_link'] ) && empty( $module['is_page'] ) ) : ?>
								<div class="utilfoge-module-settings">
									<a href="<?php echo esc_url( $module['action_link'] ); ?>" class="components-button is-tertiary has-icon" title="<?php esc_attr_e( 'Settings', 'utility-for-generatepress' ); ?>">
										<svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"></path></svg>
									</a>
								</div>
							<?php endif; ?>

							<?php if ( $is_active && ! empty( $module['sync_now'] ) && UTILFOGE_Customizer_Sync::is_gb_pro_available() ) : ?>
								<div class="utilfoge-module-settings">
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_customizer_sync_now' ), 'utilfoge_customizer_sync_now' ) ); ?>" class="components-button is-tertiary utilfoge-sync-now-button"><?php esc_html_e( 'Sync Now', 'utility-for-generatepress' ); ?></a>
								</div>
							<?php endif; ?>
							<?php if ( $is_active ) : ?>
								<a href="<?php echo esc_url( $toggle_url ); ?>" class="components-button is-secondary"><?php esc_html_e( 'Deactivate', 'utility-for-generatepress' ); ?></a>
							<?php else : ?>
								<a href="<?php echo esc_url( $toggle_url ); ?>" class="components-button is-primary"><?php esc_html_e( 'Activate', 'utility-for-generatepress' ); ?></a>
							<?php endif; ?>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
				<?php endforeach; ?>

				<?php
				// Render Import / Export section if module is active.
				$ei_active = isset( $options['enable_export_import'] ) ? $options['enable_export_import'] : true;
				if ( $ei_active && class_exists( 'UTILFOGE_Export_Import' ) ) {
					settings_errors( 'utilfoge_import' );
					UTILFOGE_Export_Import::render_dashboard_section();
				}

				$bridge_active = isset( $options['enable_wpids_bridge'] ) ? (bool) $options['enable_wpids_bridge'] : true;
				if ( $bridge_active && class_exists( 'UTILFOGE_Bridge' ) ) {
					$this->render_bridge_panel();
				}
				?>

			</div> <!-- .utilfoge-dashboard-content -->
		</div> <!-- .wrap -->
		
		<script>
		(function() {
			// Hide flash messages after 3 seconds
			var flashMessages = document.querySelectorAll('.utilfoge-module-message__show');
			if ( flashMessages.length > 0 ) {
				setTimeout(function() {
					flashMessages.forEach(function(msg) {
						msg.style.opacity = '0';
						msg.style.transition = 'opacity 0.5s ease';
						setTimeout(function() { msg.style.display = 'none'; }, 500);
					});
					var url = new URL(window.location.href);
					url.searchParams.delete('message');
					url.searchParams.delete('module_id');
					window.history.replaceState({}, '', url);
				}, 3000);
			}
		})();
		</script>
		<?php
	}

	/**
	 * Render WPIDS Bridge v2, MCP configuration snippets, Snapshots, and Pending Approvals.
	 */
	private function render_bridge_panel() {
		$options      = get_option( 'utilfoge_utility_options', array() );
		$mcp_enabled  = isset( $options['enable_mcp_server'] ) ? (bool) $options['enable_mcp_server'] : true;
		$token        = UTILFOGE_Bridge::get_token();
		$masked_token = substr( $token, 0, 6 ) . str_repeat( '*', max( 8, strlen( $token ) - 10 ) ) . substr( $token, -4 );
		$adapter_mode = UTILFOGE_Bridge::get_adapter_mode();
		$mcp_url      = rest_url( UTILFOGE_Bridge::REST_NAMESPACE . '/mcp' );
		$snapshots    = class_exists( 'UTILFOGE_Snapshot' ) ? UTILFOGE_Snapshot::list_recent( 10 ) : array();
		$approvals    = class_exists( 'UTILFOGE_Abilities_MCP' ) ? get_option( UTILFOGE_Abilities_MCP::APPROVALS_OPTION, array() ) : array();
		$pending      = is_array( $approvals ) ? array_filter( $approvals, static function ( $a ) { return 'pending' === ( $a['status'] ?? '' ); } ) : array();

		$placeholder_token = '<YOUR_UTILFOGE_TOKEN>';

		$antigravity_cfg = wp_json_encode(
			array(
				'mcpServers' => array(
					'utilfoge' => array(
						'serverUrl' => $mcp_url,
						'headers'   => array( 'Authorization' => 'Bearer ' . $placeholder_token ),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		$claude_cmd = sprintf( 'claude mcp add --transport http utilfoge %s --header "Authorization: Bearer %s"', $mcp_url, $placeholder_token );
		$codex_toml = "[mcp_servers.utilfoge]\nurl = \"" . $mcp_url . "\"\nhttp_headers = { Authorization = \"Bearer " . $placeholder_token . "\" }";
		$opencode_cfg = wp_json_encode(
			array(
				'$schema' => 'https://opencode.ai/config.json',
				'mcp'     => array(
					'utilfoge' => array(
						'type'    => 'remote',
						'url'     => $mcp_url,
						'enabled' => true,
						'headers' => array( 'Authorization' => 'Bearer ' . $placeholder_token ),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		?>
		<div id="utilfoge-bridge-panel" style="margin-top:32px;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:24px;">
			<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
				<div>
					<h2 style="margin:0;"><?php esc_html_e( 'WPIDS Bridge v2 & Local MCP Server', 'utility-for-generatepress' ); ?></h2>
					<p class="description" style="margin:4px 0 0;">
						<?php esc_html_e( 'Connect Antigravity, Claude Code, Codex, OpenCode, or https://my.wpids.com directly to this WordPress site.', 'utility-for-generatepress' ); ?>
					</p>
				</div>
				<div style="display:flex;gap:8px;align-items:center;">
					<span style="background:#f0f6fc;border:1px solid #c3dafe;color:#1d4ed8;padding:4px 10px;border-radius:999px;font-size:12px;font-family:monospace;">
						adapter_mode: <?php echo esc_html( $adapter_mode ); ?>
					</span>
					<span style="background:<?php echo $mcp_enabled ? '#ecfdf5' : '#fef2f2'; ?>;border:1px solid <?php echo $mcp_enabled ? '#a7f3d0' : '#fecaca'; ?>;color:<?php echo $mcp_enabled ? '#047857' : '#b91c1c'; ?>;padding:4px 10px;border-radius:999px;font-size:12px;font-family:monospace;">
						mcp: <?php echo $mcp_enabled ? 'enabled' : 'disabled'; ?>
					</span>
				</div>
			</div>

			<div style="margin-top:16px;">
				<p><strong><?php esc_html_e( 'MCP Endpoint:', 'utility-for-generatepress' ); ?></strong> <code><?php echo esc_html( $mcp_url ); ?></code></p>
				<p style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
					<strong><?php esc_html_e( 'Bridge / MCP Token:', 'utility-for-generatepress' ); ?></strong>
					<code id="uf-bridge-token-display" data-masked="<?php echo esc_attr( $masked_token ); ?>" data-token="<?php echo esc_attr( $token ); ?>" data-visible="0"><?php echo esc_html( $masked_token ); ?></code>
					<button type="button" class="button button-small" id="uf-toggle-token-btn"><?php esc_html_e( 'Show Token', 'utility-for-generatepress' ); ?></button>
					<button type="button" class="button button-small" id="uf-copy-token-btn"><?php esc_html_e( 'Copy Token', 'utility-for-generatepress' ); ?></button>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;" onsubmit="return window.confirm('<?php echo esc_js( __( 'Rotate Bridge/MCP token? All existing connected clients will need the new token immediately.', 'utility-for-generatepress' ) ); ?>');">
					<input type="hidden" name="action" value="utilfoge_rotate_bridge_token" />
					<?php wp_nonce_field( 'utilfoge_rotate_bridge_token' ); ?>
					<button type="submit" class="button button-secondary"><?php esc_html_e( 'Rotate Token', 'utility-for-generatepress' ); ?></button>
				</form>
			</div>

			<?php if ( $mcp_enabled ) : ?>
			<div style="margin-top:20px;">
				<div style="display:flex;gap:8px;border-bottom:1px solid #dcdcde;padding-bottom:8px;margin-bottom:12px;flex-wrap:wrap;">
					<button type="button" class="button button-primary uf-mcp-tab" data-target="uf-snip-antigravity">Antigravity</button>
					<button type="button" class="button uf-mcp-tab" data-target="uf-snip-claude">Claude Code</button>
					<button type="button" class="button uf-mcp-tab" data-target="uf-snip-codex">Codex (config.toml)</button>
					<button type="button" class="button uf-mcp-tab" data-target="uf-snip-opencode">OpenCode (opencode.json)</button>
				</div>

				<div id="uf-snip-antigravity" class="uf-mcp-pane">
					<p class="description"><?php esc_html_e( 'Paste into your Antigravity MCP config JSON (click Show Token above to populate live token):', 'utility-for-generatepress' ); ?></p>
					<textarea readonly rows="8" class="uf-mcp-snippet" data-template="<?php echo esc_attr( (string) $antigravity_cfg ); ?>" style="width:100%;font-family:monospace;font-size:12px;"><?php echo esc_textarea( (string) $antigravity_cfg ); ?></textarea>
				</div>

				<div id="uf-snip-claude" class="uf-mcp-pane" style="display:none;">
					<p class="description"><?php esc_html_e( 'Run in your terminal to register Utilfoge MCP in Claude Code:', 'utility-for-generatepress' ); ?></p>
					<input type="text" readonly class="uf-mcp-snippet" data-template="<?php echo esc_attr( $claude_cmd ); ?>" value="<?php echo esc_attr( $claude_cmd ); ?>" style="width:100%;font-family:monospace;font-size:12px;" />
				</div>

				<div id="uf-snip-codex" class="uf-mcp-pane" style="display:none;">
					<p class="description"><?php esc_html_e( 'Add to ~/.codex/config.toml:', 'utility-for-generatepress' ); ?></p>
					<textarea readonly rows="4" class="uf-mcp-snippet" data-template="<?php echo esc_attr( $codex_toml ); ?>" style="width:100%;font-family:monospace;font-size:12px;"><?php echo esc_textarea( $codex_toml ); ?></textarea>
				</div>

				<div id="uf-snip-opencode" class="uf-mcp-pane" style="display:none;">
					<p class="description"><?php esc_html_e( 'Add to opencode.json in your workspace or home config:', 'utility-for-generatepress' ); ?></p>
					<textarea readonly rows="10" class="uf-mcp-snippet" data-template="<?php echo esc_attr( (string) $opencode_cfg ); ?>" style="width:100%;font-family:monospace;font-size:12px;"><?php echo esc_textarea( (string) $opencode_cfg ); ?></textarea>
				</div>
			</div>
			<?php else : ?>
				<div class="utilfoge-notice-warning" style="margin-top:16px;">
					<p><?php esc_html_e( 'Local MCP Server is currently disabled. Activate "Local MCP Server & WordPress Abilities" above to expose /wp-json/utilfoge/v1/mcp.', 'utility-for-generatepress' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $pending ) ) : ?>
				<div style="margin-top:24px;">
					<h3><?php esc_html_e( 'Pending Publish Approvals', 'utility-for-generatepress' ); ?></h3>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Tool', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Target', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Actions', 'utility-for-generatepress' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $pending as $item ) : ?>
								<tr>
									<td><code><?php echo esc_html( $item['tool'] ?? '' ); ?></code></td>
									<td><?php echo esc_html( $item['args']['title'] ?? '(untitled)' ); ?></td>
									<td>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
											<input type="hidden" name="action" value="utilfoge_approve_pending" />
											<input type="hidden" name="approval_id" value="<?php echo esc_attr( $item['id'] ); ?>" />
											<?php wp_nonce_field( 'utilfoge_approve_pending' ); ?>
											<button type="submit" name="decision" value="approve" class="button button-primary button-small"><?php esc_html_e( 'Approve & Publish', 'utility-for-generatepress' ); ?></button>
											<button type="submit" name="decision" value="reject" class="button button-small"><?php esc_html_e( 'Reject', 'utility-for-generatepress' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<div style="margin-top:24px;">
				<h3><?php esc_html_e( 'Recent Safety Snapshots', 'utility-for-generatepress' ); ?></h3>
				<?php if ( empty( $snapshots ) ) : ?>
					<p class="description"><?php esc_html_e( 'No snapshots recorded yet. A snapshot is created automatically before every mutating Bridge/MCP call.', 'utility-for-generatepress' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Snapshot ID', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Reason', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Created', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Action', 'utility-for-generatepress' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $snapshots as $snap ) : ?>
								<tr>
									<td><code><?php echo esc_html( $snap['snapshotId'] ); ?></code></td>
									<td><?php echo esc_html( $snap['reason'] ); ?></td>
									<td><?php echo esc_html( $snap['created_at'] ); ?></td>
									<td>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
											<input type="hidden" name="action" value="utilfoge_admin_rollback" />
											<input type="hidden" name="snapshot_id" value="<?php echo esc_attr( $snap['snapshotId'] ); ?>" />
											<?php wp_nonce_field( 'utilfoge_admin_rollback' ); ?>
											<button type="submit" class="button button-small"><?php esc_html_e( 'Rollback', 'utility-for-generatepress' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<script>
		(function() {
			var display = document.getElementById('uf-bridge-token-display');
			var toggleBtn = document.getElementById('uf-toggle-token-btn');
			var copyBtn = document.getElementById('uf-copy-token-btn');
			var snippets = document.querySelectorAll('.uf-mcp-snippet');

			function syncSnippets(showLive) {
				if (!display) return;
				var liveToken = display.getAttribute('data-token') || '';
				snippets.forEach(function(el) {
					var tpl = el.getAttribute('data-template') || '';
					el.value = showLive ? tpl.replace(/<YOUR_UTILFOGE_TOKEN>/g, liveToken) : tpl;
				});
			}

			if (toggleBtn && display) {
				toggleBtn.addEventListener('click', function() {
					var visible = display.getAttribute('data-visible') === '1';
					if (visible) {
						display.textContent = display.getAttribute('data-masked');
						display.setAttribute('data-visible', '0');
						toggleBtn.textContent = '<?php echo esc_js( __( 'Show Token', 'utility-for-generatepress' ) ); ?>';
						syncSnippets(false);
					} else {
						display.textContent = display.getAttribute('data-token');
						display.setAttribute('data-visible', '1');
						toggleBtn.textContent = '<?php echo esc_js( __( 'Hide Token', 'utility-for-generatepress' ) ); ?>';
						syncSnippets(true);
					}
				});
			}

			if (copyBtn && display && navigator.clipboard) {
				copyBtn.addEventListener('click', function() {
					navigator.clipboard.writeText(display.getAttribute('data-token') || '');
					copyBtn.textContent = '<?php echo esc_js( __( 'Copied!', 'utility-for-generatepress' ) ); ?>';
					setTimeout(function() {
						copyBtn.textContent = '<?php echo esc_js( __( 'Copy Token', 'utility-for-generatepress' ) ); ?>';
					}, 1500);
				});
			}

			document.querySelectorAll('.uf-mcp-tab').forEach(function(btn) {
				btn.addEventListener('click', function() {
					document.querySelectorAll('.uf-mcp-tab').forEach(function(b) { b.classList.remove('button-primary'); });
					document.querySelectorAll('.uf-mcp-pane').forEach(function(p) { p.style.display = 'none'; });
					btn.classList.add('button-primary');
					var pane = document.getElementById(btn.getAttribute('data-target'));
					if (pane) pane.style.display = 'block';
				});
			});
		})();
		</script>
		<?php
	}
}
