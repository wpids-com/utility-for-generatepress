<?php
/**
 * Settings Class.
 * Handles WP-Admin options page (`Appearance > Utility`) and dedicated
 * `Appearance > Relay` page (shown whenever Relay Bridge or Relay MCP is active).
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
		if ( ! in_array( $hook, array( 'appearance_page_utilfoge-utility', 'appearance_page_utilfoge-parcel', 'appearance_page_utilfoge-relay' ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'utilfoge-admin-common',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-admin-common.css',
			array(),
			UTILFOGE_Core::asset_version( 'assets/css/utilfoge-admin-common.css' )
		);
	}

	/**
	 * Whether Relay Bridge is enabled.
	 *
	 * @return bool
	 */
	public static function is_bridge_enabled() {
		$options = get_option( 'utilfoge_utility_options', array() );
		return isset( $options['enable_wpids_bridge'] ) ? (bool) $options['enable_wpids_bridge'] : true;
	}

	/**
	 * Whether Relay MCP is enabled.
	 *
	 * @return bool
	 */
	public static function is_mcp_enabled() {
		$options = get_option( 'utilfoge_utility_options', array() );
		return isset( $options['enable_mcp_server'] ) ? (bool) $options['enable_mcp_server'] : true;
	}

	/**
	 * Whether the dedicated Parcel menu should be visible.
	 *
	 * @return bool
	 */
	public static function is_parcel_menu_visible() {
		$options = get_option( 'utilfoge_utility_options', array() );
		return isset( $options['enable_export_import'] ) ? (bool) $options['enable_export_import'] : true;
	}

	/**
	 * Whether the dedicated Relay menu should be visible (at least one Relay module active).
	 *
	 * @return bool
	 */
	public static function is_relay_menu_visible() {
		return self::is_bridge_enabled() || self::is_mcp_enabled();
	}

	/**
	 * Get all module definitions in a single unified Utilities list.
	 * All 1.1.x option keys are strictly preserved for backward compatibility.
	 */
	public function get_modules() {
		$modules = array(
			'enable_color_manager' => array(
				'name'        => __( 'Chroma', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Color Management, Shades & Harmonies', 'utility-for-generatepress' ),
				'desc'        => __( 'Import :root colors, generate shades/tints (10-90), and build harmony variants.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'customize.php' ),
			),
			'enable_gradient_palette' => array(
				'name'        => __( 'Luster', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Gradient Palette & Native Presets', 'utility-for-generatepress' ),
				'desc'        => __( 'Linear/radial gradient builder with native WordPress presets (--wp--preset--gradient--*) and utility classes.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'customize.php' ),
			),
			'enable_typography' => array(
				'name'        => __( 'Cadence', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Fluid Typography (clamp())', 'utility-for-generatepress' ),
				'desc'        => __( 'Responsive typography scale using CSS clamp() with modular ratios and live preview.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'customize.php' ),
			),
			'enable_dark_mode' => array(
				'name'        => __( 'Dusk', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Native Dark / Light Mode', 'utility-for-generatepress' ),
				'desc'        => __( 'Native Dark/Light Mode toggle with HSL contrast boosting, .dark overrides, and dark mode logos.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'customize.php' ),
			),
			// Option key enable_editor_sync is kept for backward compatibility with 1.1.x.
			'enable_editor_sync' => array(
				'name'     => __( 'Align', 'utility-for-generatepress' ),
				'subtitle' => __( 'Customizer & GB Pro Token Sync', 'utility-for-generatepress' ),
				'desc'     => UTILFOGE_Customizer_Sync::is_gb_pro_available()
					? __( 'Two-way sync between GeneratePress Global Colors and GenerateBlocks Pro Design Tokens (2.8.0+) plus Gutenberg Editor CSS.', 'utility-for-generatepress' )
					: __( 'Syncs Child Theme & Customizer CSS to the block editor. Automatically upgrades to Design Token Sync when GB Pro 2.8.0+ is active.', 'utility-for-generatepress' ),
				'sync_now' => true,
			),
			'enable_export_import' => array(
				'name'        => __( 'Parcel', 'utility-for-generatepress' ),
				'subtitle'    => __( 'GP & GenerateBlocks Export / Import', 'utility-for-generatepress' ),
				'desc'        => __( 'Backup and migrate GeneratePress settings, GP Elements, GB Global Styles, Design Tokens, Patterns, and SVGs.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'themes.php?page=utilfoge-parcel' ),
			),
			'enable_foundry' => array(
				'name'        => __( 'Foundry', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Class-First Framework for GeneratePress & GenerateBlocks', 'utility-for-generatepress' ),
				'desc'        => __( 'Adds the top-level Foundry menu in WP Admin with Nuance, Lexicon, Inlay, Archetype, Facet, and Settings.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'admin.php?page=utilfoge-calibrate' ),
			),
			'enable_wpids_bridge' => array(
				'name'        => __( 'Relay Bridge', 'utility-for-generatepress' ),
				'subtitle'    => __( 'REST API v2, Safety Snapshots & CORS', 'utility-for-generatepress' ),
				'desc'        => __( 'Exposes /wp-json/utilfoge/v1/* REST Bridge with fail-closed pre-write snapshots and strict CORS. Works independently of Foundry.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'themes.php?page=utilfoge-relay' ),
			),
			'enable_mcp_server' => array(
				'name'        => __( 'Relay MCP', 'utility-for-generatepress' ),
				'subtitle'    => __( 'Dual-Mode MCP Server & WordPress Abilities', 'utility-for-generatepress' ),
				'desc'        => __( 'Exposes wp_register_ability() and Streamable HTTP JSON-RPC /mcp with read/write separation and Pending Publish Approvals.', 'utility-for-generatepress' ),
				'action_link' => admin_url( 'themes.php?page=utilfoge-relay' ),
			),
		);

		return apply_filters( 'utilfoge_modules', $modules );
	}

	public function add_admin_menu() {
		add_submenu_page(
			'themes.php',
			esc_html__( 'Utilfoge Settings', 'utility-for-generatepress' ),
			esc_html__( 'Utility', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-utility',
			array( $this, 'render_settings_page' )
		);

		if ( self::is_parcel_menu_visible() ) {
			add_submenu_page(
				'themes.php',
				esc_html__( 'Parcel', 'utility-for-generatepress' ),
				esc_html__( 'Parcel', 'utility-for-generatepress' ),
				'manage_options',
				'utilfoge-parcel',
				array( $this, 'render_parcel_page' )
			);
		}

		if ( self::is_relay_menu_visible() ) {
			add_submenu_page(
				'themes.php',
				esc_html__( 'Relay', 'utility-for-generatepress' ),
				esc_html__( 'Relay', 'utility-for-generatepress' ),
				'manage_options',
				'utilfoge-relay',
				array( $this, 'render_relay_page' )
			);
		}

		$this->reposition_menu();
	}

	/**
	 * Place "Utility" (and "Relay" when active) above "Theme Editor", after all GeneratePress and GP Premium items.
	 */
	private function reposition_menu() {
		global $submenu;

		if ( empty( $submenu['themes.php'] ) || ! is_array( $submenu['themes.php'] ) ) {
			return;
		}

		$ours   = array();
		$others = array();

		foreach ( $submenu['themes.php'] as $item ) {
			if ( isset( $item[2] ) && in_array( $item[2], array( 'utilfoge-utility', 'utilfoge-parcel', 'utilfoge-relay' ), true ) ) {
				$ours[] = $item;
			} else {
				$others[] = $item;
			}
		}

		if ( empty( $ours ) ) {
			return;
		}

		// Ensure Utility -> Parcel -> Relay ordering.
		usort(
			$ours,
			static function ( $a, $b ) {
				$order = array(
					'utilfoge-utility' => 1,
					'utilfoge-parcel'  => 2,
					'utilfoge-relay'   => 3,
				);
				return ( $order[ $a[2] ] ?? 9 ) <=> ( $order[ $b[2] ] ?? 9 );
			}
		);

		$result   = array();
		$inserted = false;

		foreach ( $others as $item ) {
			if ( ! $inserted && isset( $item[2] ) && in_array( $item[2], array( 'theme-editor.php', 'plugin-editor.php' ), true ) ) {
				foreach ( $ours as $our_item ) {
					$result[] = $our_item;
				}
				$inserted = true;
			}
			$result[] = $item;
		}

		if ( ! $inserted ) {
			foreach ( $ours as $our_item ) {
				$result[] = $our_item;
			}
		}

		$submenu['themes.php'] = $result; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering our own submenu entries.
	}

	public function register_settings() {
		// No custom CSS registration anymore.
	}

	/**
	 * Rotate the Relay Bridge & MCP bearer token.
	 */
	public function handle_rotate_token() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_rotate_bridge_token' );
		if ( class_exists( 'UTILFOGE_Bridge' ) ) {
			UTILFOGE_Bridge::rotate_token();
		}
		wp_safe_redirect( add_query_arg( 'token_rotated', '1', admin_url( 'themes.php?page=utilfoge-relay' ) ) );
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
		wp_safe_redirect( add_query_arg( 'rollback_status', $status, admin_url( 'themes.php?page=utilfoge-relay' ) ) );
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
				$modules   = $this->get_modules();

				if ( ! isset( $modules[ $module_id ] ) ) {
					return;
				}

				$options       = get_option( 'utilfoge_utility_options', array() );
				$default_state = isset( $modules[ $module_id ]['default'] ) ? $modules[ $module_id ]['default'] : true;
				$current_state = isset( $options[ $module_id ] ) ? $options[ $module_id ] : $default_state;
				$next_state    = ! $current_state;

				// Exclusive Foundry guard: block activation when GP Premium or GB Pro is detected.
				if ( 'enable_foundry' === $module_id && $next_state && class_exists( 'UTILFOGE_Foundry' ) && UTILFOGE_Foundry::is_pro_detected() ) {
					$redirect_url = add_query_arg(
						array(
							'message'   => 'foundry_blocked_pro',
							'module_id' => $module_id,
							'msg_nonce' => wp_create_nonce( 'utilfoge_show_message' ),
						),
						admin_url( 'themes.php?page=utilfoge-utility' )
					);
					wp_safe_redirect( $redirect_url );
					exit;
				}

				$options[ $module_id ] = $next_state;
				update_option( 'utilfoge_utility_options', $options );

				$message      = $options[ $module_id ] ? 'activated' : 'deactivated';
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

	/**
	 * Render shared Utilfoge top navigation header for Utility & Relay screens.
	 *
	 * @param string $active_tab Active tab slug: 'utilities' or 'relay'.
	 * @param string $title      Optional heading text.
	 */
	private function render_header( $active_tab = 'utilities', $title = '' ) {
		$heading = '' !== $title ? $title : __( 'Utilfoge - Utility for GeneratePress', 'utility-for-generatepress' );
		?>
		<div class="utilfoge-dashboard-header">
			<div class="utilfoge-dashboard-header__title">
				<h1>
					<?php echo UTILFOGE_Core::get_brand_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?>
					<?php echo esc_html( $heading ); ?>
					<span class="utilfoge-beta-badge"><?php echo esc_html( UTILFOGE_VERSION ); ?></span>
				</h1>
			</div>
			<div class="utilfoge-dashboard-header__nav">
				<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-utility' ) ); ?>" class="<?php echo 'utilities' === $active_tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Utilities', 'utility-for-generatepress' ); ?></a>
				<?php if ( self::is_parcel_menu_visible() ) : ?>
					<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-parcel' ) ); ?>" class="<?php echo 'parcel' === $active_tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Parcel', 'utility-for-generatepress' ); ?></a>
				<?php endif; ?>
				<?php if ( self::is_relay_menu_visible() ) : ?>
					<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-relay' ) ); ?>" class="<?php echo 'relay' === $active_tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Relay', 'utility-for-generatepress' ); ?></a>
				<?php endif; ?>
				<a href="https://wpids.com/documentation" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'utility-for-generatepress' ); ?></a>
				<a href="https://wpids.com/help-support" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>
		<?php
	}

	public function render_settings_page() {
		$options = get_option( 'utilfoge_utility_options', array() );
		$modules = $this->get_modules();
		$this->render_header( 'utilities' );
		?>
		<div class="wrap" style="margin-top: 0;">
			<div class="utilfoge-dashboard-content">
				<?php
				/**
				 * Hook to render extra content above the module list.
				 */
				do_action( 'utilfoge_dashboard_before_modules' );
				?>

				<div class="utilfoge-section-title">
					<h2><?php esc_html_e( 'Utilities', 'utility-for-generatepress' ); ?></h2>
				</div>

				<div class="utilfoge-module-list">
					<?php
					$pro_detected = class_exists( 'UTILFOGE_Foundry' ) && UTILFOGE_Foundry::is_pro_detected();
					foreach ( $modules as $id => $module ) :
						$default_state = isset( $module['default'] ) ? $module['default'] : true;
						$is_enabled    = isset( $options[ $id ] ) ? (bool) $options[ $id ] : (bool) $default_state;
						$is_foundry    = ( 'enable_foundry' === $id );
						$is_halted     = ( $is_foundry && $is_enabled && $pro_detected );
						$is_active     = $is_enabled && ! $is_halted;
						$toggle_url    = wp_nonce_url( admin_url( 'themes.php?page=utilfoge-utility&action=toggle_module&module=' . $id ), 'utilfoge_toggle_module' );

						$shadow_color = $is_active
							? 'var(--wp-components-color-accent, var(--wp-admin-theme-color, #007cba))'
							: ( $is_halted ? '#dba617' : 'rgb(221, 221, 221)' );
						$row_style    = "box-shadow: {$shadow_color} -5px 0px 0px;";
					?>
					<div class="utilfoge-module-row <?php echo esc_attr( $is_active ? 'utilfoge-active' : 'utilfoge-inactive' ); ?>" style="<?php echo esc_attr( $row_style ); ?>">
						<div class="utilfoge-module-info">
							<h3>
								<?php echo esc_html( $module['name'] ); ?>
								<?php if ( ! empty( $module['subtitle'] ) ) : ?>
									<span class="utilfoge-module-subtitle"><?php echo esc_html( $module['subtitle'] ); ?></span>
								<?php endif; ?>
								<?php if ( $is_halted ) : ?>
									<span class="utilfoge-pill utilfoge-pill--muted" style="margin-left:8px;"><?php esc_html_e( 'Paused (Pro Active)', 'utility-for-generatepress' ); ?></span>
								<?php endif; ?>
							</h3>
							<p><?php echo esc_html( $module['desc'] ); ?></p>
							<?php if ( $is_foundry && $pro_detected ) : ?>
								<p style="color:#9a6700;margin-top:6px;">
									<?php echo esc_html( UTILFOGE_Foundry::get_friendly_notice_text() ); ?>
								</p>
							<?php endif; ?>
							<?php
							if ( $is_active && ! empty( $module['sync_now'] ) && UTILFOGE_Customizer_Sync::is_gb_pro_available() ) :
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
								if ( 'foundry_blocked_pro' === $msg_type ) {
									$msg_text = __( 'Foundry stays paused while GP Premium or GenerateBlocks Pro is active.', 'utility-for-generatepress' );
								} else {
									$msg_text = ( 'activated' === $msg_type ) ? __( 'Module activated.', 'utility-for-generatepress' ) : __( 'Module deactivated.', 'utility-for-generatepress' );
								}
							?>
								<span class="utilfoge-module-message utilfoge-module-message__show"><?php echo esc_html( $msg_text ); ?></span>
							<?php endif; ?>

							<?php if ( $is_active && ! empty( $module['action_link'] ) ) : ?>
								<div class="utilfoge-module-settings">
									<a href="<?php echo esc_url( $module['action_link'] ); ?>" class="components-button is-tertiary has-icon" title="<?php esc_attr_e( 'Open Settings', 'utility-for-generatepress' ); ?>">
										<svg xmlns="http://www.w3.org/2000/svg" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"></path></svg>
									</a>
								</div>
							<?php endif; ?>

							<?php if ( $is_active && ! empty( $module['sync_now'] ) && UTILFOGE_Customizer_Sync::is_gb_pro_available() ) : ?>
								<div class="utilfoge-module-settings">
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_customizer_sync_now' ), 'utilfoge_customizer_sync_now' ) ); ?>" class="components-button is-tertiary utilfoge-sync-now-button"><?php esc_html_e( 'Sync Now', 'utility-for-generatepress' ); ?></a>
								</div>
							<?php endif; ?>
							<?php if ( $is_enabled ) : ?>
								<a href="<?php echo esc_url( $toggle_url ); ?>" class="components-button is-secondary"><?php esc_html_e( 'Deactivate', 'utility-for-generatepress' ); ?></a>
							<?php elseif ( $is_foundry && $pro_detected ) : ?>
								<button type="button" class="components-button is-secondary" disabled="disabled" aria-disabled="true"><?php esc_html_e( 'Unavailable (Pro Active)', 'utility-for-generatepress' ); ?></button>
							<?php elseif ( $is_foundry ) : ?>
								<a href="<?php echo esc_url( $toggle_url ); ?>" class="components-button is-primary" id="uf-foundry-activate-btn" data-toggle-url="<?php echo esc_url( $toggle_url ); ?>"><?php esc_html_e( 'Activate', 'utility-for-generatepress' ); ?></a>
							<?php else : ?>
								<a href="<?php echo esc_url( $toggle_url ); ?>" class="components-button is-primary"><?php esc_html_e( 'Activate', 'utility-for-generatepress' ); ?></a>
							<?php endif; ?>
						</div>
					</div>
					<?php endforeach; ?>
				</div>

			</div>
		</div>

		<!-- Foundry Activation Confirmation Modal -->
		<div id="uf-foundry-enable-modal" class="utilfoge-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="uf-foundry-modal-title" hidden>
			<div class="utilfoge-modal">
				<div class="utilfoge-modal__header">
					<h2 id="uf-foundry-modal-title"><?php esc_html_e( 'Enable Foundry', 'utility-for-generatepress' ); ?></h2>
					<button type="button" class="utilfoge-modal__close" id="uf-foundry-modal-close" aria-label="<?php esc_attr_e( 'Close dialog', 'utility-for-generatepress' ); ?>">&times;</button>
				</div>
				<div class="utilfoge-modal__body">
					<p><?php echo esc_html( class_exists( 'UTILFOGE_Foundry' ) ? UTILFOGE_Foundry::get_friendly_notice_text() : __( 'Foundry is crafted specifically for users building with free plugins from the WordPress.org repository (GeneratePress & GenerateBlocks). It is not recommended if you are already using GeneratePress Premium, GenerateBlocks Pro, or GeneratePress One.', 'utility-for-generatepress' ) ); ?></p>
				</div>
				<div class="utilfoge-modal__footer">
					<button type="button" class="components-button is-secondary" id="uf-foundry-modal-cancel"><?php esc_html_e( 'Cancel', 'utility-for-generatepress' ); ?></button>
					<a href="#" class="components-button is-primary" id="uf-foundry-modal-confirm"><?php esc_html_e( 'Enable Foundry', 'utility-for-generatepress' ); ?></a>
				</div>
			</div>
		</div>

		<script>
		(function() {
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

			var activateBtn = document.getElementById('uf-foundry-activate-btn');
			var modal = document.getElementById('uf-foundry-enable-modal');
			var confirmLink = document.getElementById('uf-foundry-modal-confirm');
			var cancelBtn = document.getElementById('uf-foundry-modal-cancel');
			var closeBtn = document.getElementById('uf-foundry-modal-close');
			if (activateBtn && modal && confirmLink) {
				function closeModal() { modal.hidden = true; }
				activateBtn.addEventListener('click', function(e) {
					e.preventDefault();
					confirmLink.setAttribute('href', activateBtn.getAttribute('data-toggle-url') || activateBtn.getAttribute('href'));
					modal.hidden = false;
				});
				if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
				if (closeBtn) closeBtn.addEventListener('click', closeModal);
				modal.addEventListener('click', function(e) {
					if (e.target === modal) closeModal();
				});
				document.addEventListener('keydown', function(e) {
					if (e.key === 'Escape' && !modal.hidden) closeModal();
				});
			}
		})();
		</script>
		<?php
	}

	/**
	 * Render dedicated `Appearance > Parcel` screen inheriting GeneratePress Utilities layout.
	 */
	public function render_parcel_page() {
		$this->render_header( 'parcel', __( 'Parcel', 'utility-for-generatepress' ) );
		?>
		<div class="wrap" style="margin-top: 0;">
			<div class="utilfoge-dashboard-content">
				<?php
				if ( class_exists( 'UTILFOGE_Export_Import' ) ) {
					settings_errors( 'utilfoge_import' );
					UTILFOGE_Export_Import::render_dashboard_section();
				} else {
					echo '<p>' . esc_html__( 'Parcel module is currently inactive. Activate it under Appearance > Utility.', 'utility-for-generatepress' ) . '</p>';
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render dedicated `Appearance > Relay` screen inheriting the exact GeneratePress-rooted
	 * Utilities row layout (`.utilfoge-section-title` + `.utilfoge-module-list` / `.utilfoge-module-row`).
	 */
	public function render_relay_page() {
		$bridge_enabled = self::is_bridge_enabled();
		$mcp_enabled    = self::is_mcp_enabled();
		$token          = UTILFOGE_Bridge::get_token();
		$masked_token   = substr( $token, 0, 6 ) . str_repeat( '*', max( 8, strlen( $token ) - 10 ) ) . substr( $token, -4 );
		$adapter_mode   = UTILFOGE_Bridge::get_adapter_mode();
		$rest_base_url  = rest_url( UTILFOGE_Bridge::REST_NAMESPACE );
		$mcp_url        = rest_url( UTILFOGE_Bridge::REST_NAMESPACE . '/mcp' );
		$snapshots      = class_exists( 'UTILFOGE_Snapshot' ) ? UTILFOGE_Snapshot::list_recent( 10 ) : array();
		$approvals      = class_exists( 'UTILFOGE_Abilities_MCP' ) ? get_option( UTILFOGE_Abilities_MCP::APPROVALS_OPTION, array() ) : array();
		$pending        = is_array( $approvals ) ? array_filter( $approvals, static function ( $a ) { return 'pending' === ( $a['status'] ?? '' ); } ) : array();
		$rotated        = isset( $_GET['token_rotated'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['token_rotated'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rollback_st    = isset( $_GET['rollback_status'] ) ? sanitize_key( wp_unslash( $_GET['rollback_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$accent_bar     = 'box-shadow: var(--wp-components-color-accent, var(--wp-admin-theme-color, #007cba)) -5px 0px 0px;';
		$muted_bar      = 'box-shadow: rgb(221, 221, 221) -5px 0px 0px;';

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
		$claude_cmd   = sprintf( 'claude mcp add --transport http utilfoge %s --header "Authorization: Bearer %s"', $mcp_url, $placeholder_token );
		$codex_toml   = "[mcp_servers.utilfoge]\nurl = \"" . $mcp_url . "\"\nhttp_headers = { Authorization = \"Bearer " . $placeholder_token . "\" }";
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

		$this->render_header( 'relay', __( 'Relay', 'utility-for-generatepress' ) );
		?>
		<div class="wrap" style="margin-top: 0;">
			<div class="utilfoge-dashboard-content">
				<?php if ( $rotated ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Relay token rotated. Update connected Bridge and MCP clients with the new token.', 'utility-for-generatepress' ); ?></p></div>
				<?php endif; ?>
				<?php if ( 'restored' === $rollback_st ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Snapshot rolled back successfully.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'failed' === $rollback_st ) : ?>
					<div class="utilfoge-notice-warning"><p><?php esc_html_e( 'Snapshot rollback failed. Verify the snapshot ID still exists.', 'utility-for-generatepress' ); ?></p></div>
				<?php endif; ?>

				<div class="utilfoge-section-title" style="margin-top: 0;">
					<h2><?php esc_html_e( 'Relay', 'utility-for-generatepress' ); ?></h2>
				</div>

				<div class="utilfoge-module-list">
					<!-- Row 1: Shared Auth Token -->
					<div class="utilfoge-module-row utilfoge-active" style="<?php echo esc_attr( $accent_bar ); ?>">
						<div class="utilfoge-module-info" style="flex: 1; min-width: 0;">
							<h3>
								<?php esc_html_e( 'Authentication Token', 'utility-for-generatepress' ); ?>
								<span class="utilfoge-module-subtitle"><?php echo esc_html( sprintf( 'Mode: %s', $adapter_mode ) ); ?></span>
							</h3>
							<p><?php esc_html_e( 'Shared bearer token for Relay Bridge and Relay MCP endpoints.', 'utility-for-generatepress' ); ?></p>
							<p style="margin-top: 8px;">
								<code id="uf-bridge-token-display" class="utilfoge-code-box" data-masked="<?php echo esc_attr( $masked_token ); ?>" data-token="<?php echo esc_attr( $token ); ?>" data-visible="0"><?php echo esc_html( $masked_token ); ?></code>
							</p>
						</div>
						<div class="utilfoge-module-actions">
							<button type="button" class="components-button is-secondary" id="uf-toggle-token-btn"><?php esc_html_e( 'Show Token', 'utility-for-generatepress' ); ?></button>
							<button type="button" class="components-button is-secondary" id="uf-copy-token-btn"><?php esc_html_e( 'Copy Token', 'utility-for-generatepress' ); ?></button>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return window.confirm('<?php echo esc_js( __( 'Rotate Relay token? All connected clients will need the new token immediately.', 'utility-for-generatepress' ) ); ?>');">
								<input type="hidden" name="action" value="utilfoge_rotate_bridge_token" />
								<?php wp_nonce_field( 'utilfoge_rotate_bridge_token' ); ?>
								<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Rotate Token', 'utility-for-generatepress' ); ?></button>
							</form>
						</div>
					</div>

					<!-- Row 2: Relay Bridge -->
					<div class="utilfoge-module-row <?php echo esc_attr( $bridge_enabled ? 'utilfoge-active' : 'utilfoge-inactive' ); ?>" style="<?php echo esc_attr( $bridge_enabled ? $accent_bar : $muted_bar ); ?>">
						<div class="utilfoge-module-info" style="flex: 1; min-width: 0;">
							<h3>
								<?php esc_html_e( 'Relay Bridge', 'utility-for-generatepress' ); ?>
								<span class="utilfoge-module-subtitle"><?php echo $bridge_enabled ? esc_html__( 'Active', 'utility-for-generatepress' ) : esc_html__( 'Disabled', 'utility-for-generatepress' ); ?></span>
							</h3>
							<?php if ( ! $bridge_enabled ) : ?>
								<p><?php esc_html_e( 'Relay Bridge is currently disabled. Activate it under Appearance > Utility to expose REST API v2 endpoints.', 'utility-for-generatepress' ); ?></p>
							<?php else : ?>
								<p><?php esc_html_e( 'REST API v2 for My WPIDS, strict CORS, safety snapshots, and publish approvals.', 'utility-for-generatepress' ); ?></p>
								<p style="margin-top: 8px;"><code class="utilfoge-code-box"><?php echo esc_html( $rest_base_url ); ?></code></p>
							<?php endif; ?>
						</div>
						<div class="utilfoge-module-actions">
							<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-utility' ) ); ?>" class="components-button is-secondary"><?php esc_html_e( 'Manage', 'utility-for-generatepress' ); ?></a>
						</div>
					</div>

					<!-- Row 3: Relay MCP -->
					<div class="utilfoge-module-row <?php echo esc_attr( $mcp_enabled ? 'utilfoge-active' : 'utilfoge-inactive' ); ?>" style="<?php echo esc_attr( $mcp_enabled ? $accent_bar : $muted_bar ); ?>">
						<div class="utilfoge-module-info" style="flex: 1; min-width: 0;">
							<h3>
								<?php esc_html_e( 'Relay MCP', 'utility-for-generatepress' ); ?>
								<span class="utilfoge-module-subtitle"><?php echo $mcp_enabled ? esc_html__( 'Active', 'utility-for-generatepress' ) : esc_html__( 'Disabled', 'utility-for-generatepress' ); ?></span>
							</h3>
							<?php if ( ! $mcp_enabled ) : ?>
								<p><?php esc_html_e( 'Relay MCP is currently disabled. Activate it under Appearance > Utility to expose /wp-json/utilfoge/v1/mcp and wp_register_ability().', 'utility-for-generatepress' ); ?></p>
							<?php else : ?>
								<p><?php esc_html_e( 'Connect Antigravity, Claude Code, Codex, or OpenCode via Streamable HTTP MCP and WordPress Abilities API.', 'utility-for-generatepress' ); ?></p>
								<p style="margin-top: 8px;"><code class="utilfoge-code-box"><?php echo esc_html( $mcp_url ); ?></code></p>
							<?php endif; ?>
						</div>
						<div class="utilfoge-module-actions">
							<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-utility' ) ); ?>" class="components-button is-secondary"><?php esc_html_e( 'Manage', 'utility-for-generatepress' ); ?></a>
						</div>
					</div>
				</div>

				<?php if ( $mcp_enabled ) : ?>
					<div class="utilfoge-section-title">
						<h2><?php esc_html_e( 'MCP Client Configuration', 'utility-for-generatepress' ); ?></h2>
					</div>
					<div class="utilfoge-advanced-section">
						<div class="utilfoge-snippet-tabs" style="margin-bottom: 12px;">
							<button type="button" class="components-button is-primary uf-mcp-tab" data-target="uf-snip-antigravity">Antigravity</button>
							<button type="button" class="components-button is-secondary uf-mcp-tab" data-target="uf-snip-claude">Claude Code</button>
							<button type="button" class="components-button is-secondary uf-mcp-tab" data-target="uf-snip-codex">Codex</button>
							<button type="button" class="components-button is-secondary uf-mcp-tab" data-target="uf-snip-opencode">OpenCode</button>
						</div>

						<div id="uf-snip-antigravity" class="uf-mcp-pane">
							<p><?php esc_html_e( 'Paste into your Antigravity MCP config JSON (click Show Token above to populate live token):', 'utility-for-generatepress' ); ?></p>
							<textarea readonly rows="7" class="uf-mcp-snippet" style="min-height: 160px; margin-top: 8px;" data-template="<?php echo esc_attr( (string) $antigravity_cfg ); ?>"><?php echo esc_textarea( (string) $antigravity_cfg ); ?></textarea>
						</div>

						<div id="uf-snip-claude" class="uf-mcp-pane" style="display:none;">
							<p><?php esc_html_e( 'Run in your terminal to register Utilfoge MCP in Claude Code:', 'utility-for-generatepress' ); ?></p>
							<input type="text" readonly class="utilfoge-snippet-input uf-mcp-snippet" style="margin-top: 8px;" data-template="<?php echo esc_attr( $claude_cmd ); ?>" value="<?php echo esc_attr( $claude_cmd ); ?>" />
						</div>

						<div id="uf-snip-codex" class="uf-mcp-pane" style="display:none;">
							<p><?php esc_html_e( 'Add to ~/.codex/config.toml:', 'utility-for-generatepress' ); ?></p>
							<textarea readonly rows="4" class="uf-mcp-snippet" style="min-height: 100px; margin-top: 8px;" data-template="<?php echo esc_attr( $codex_toml ); ?>"><?php echo esc_textarea( $codex_toml ); ?></textarea>
						</div>

						<div id="uf-snip-opencode" class="uf-mcp-pane" style="display:none;">
							<p><?php esc_html_e( 'Add to opencode.json in your workspace or home config:', 'utility-for-generatepress' ); ?></p>
							<textarea readonly rows="9" class="uf-mcp-snippet" style="min-height: 200px; margin-top: 8px;" data-template="<?php echo esc_attr( (string) $opencode_cfg ); ?>"><?php echo esc_textarea( (string) $opencode_cfg ); ?></textarea>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $pending ) ) : ?>
					<div class="utilfoge-section-title">
						<h2><?php esc_html_e( 'Pending Publish Approvals', 'utility-for-generatepress' ); ?></h2>
					</div>
					<div class="utilfoge-module-list">
						<?php foreach ( $pending as $item ) : ?>
							<div class="utilfoge-module-row utilfoge-active" style="box-shadow: #dba617 -5px 0px 0px;">
								<div class="utilfoge-module-info">
									<h3>
										<?php echo esc_html( $item['args']['title'] ?? '(untitled)' ); ?>
										<span class="utilfoge-module-subtitle"><?php echo esc_html( $item['tool'] ?? '' ); ?></span>
									</h3>
								</div>
								<div class="utilfoge-module-actions">
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-flex;gap:8px;">
										<input type="hidden" name="action" value="utilfoge_approve_pending" />
										<input type="hidden" name="approval_id" value="<?php echo esc_attr( $item['id'] ); ?>" />
										<?php wp_nonce_field( 'utilfoge_approve_pending' ); ?>
										<button type="submit" name="decision" value="approve" class="components-button is-primary"><?php esc_html_e( 'Approve & Publish', 'utility-for-generatepress' ); ?></button>
										<button type="submit" name="decision" value="reject" class="components-button is-secondary"><?php esc_html_e( 'Reject', 'utility-for-generatepress' ); ?></button>
									</form>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<div class="utilfoge-section-title">
					<h2><?php esc_html_e( 'Recent Safety Snapshots', 'utility-for-generatepress' ); ?></h2>
				</div>
				<div class="utilfoge-module-list">
					<?php if ( empty( $snapshots ) ) : ?>
						<div class="utilfoge-module-row utilfoge-inactive" style="<?php echo esc_attr( $muted_bar ); ?>">
							<div class="utilfoge-module-info">
								<p><?php esc_html_e( 'No snapshots recorded yet. A snapshot is created automatically before every mutating Relay call.', 'utility-for-generatepress' ); ?></p>
							</div>
						</div>
					<?php else : ?>
						<?php foreach ( $snapshots as $snap ) : ?>
							<div class="utilfoge-module-row utilfoge-active" style="<?php echo esc_attr( $accent_bar ); ?>">
								<div class="utilfoge-module-info">
									<h3>
										<?php echo esc_html( $snap['reason'] ); ?>
										<span class="utilfoge-module-subtitle"><?php echo esc_html( $snap['created_at'] ); ?></span>
									</h3>
									<p><code><?php echo esc_html( $snap['snapshotId'] ); ?></code></p>
								</div>
								<div class="utilfoge-module-actions">
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
										<input type="hidden" name="action" value="utilfoge_admin_rollback" />
										<input type="hidden" name="snapshot_id" value="<?php echo esc_attr( $snap['snapshotId'] ); ?>" />
										<?php wp_nonce_field( 'utilfoge_admin_rollback' ); ?>
										<button type="submit" class="components-button is-secondary"><?php esc_html_e( 'Rollback', 'utility-for-generatepress' ); ?></button>
									</form>
								</div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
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
					copyBtn.textContent = '<?php echo esc_js( __( 'Copied', 'utility-for-generatepress' ) ); ?>';
					setTimeout(function() {
						copyBtn.textContent = '<?php echo esc_js( __( 'Copy Token', 'utility-for-generatepress' ) ); ?>';
					}, 1500);
				});
			}

			document.querySelectorAll('.uf-mcp-tab').forEach(function(btn) {
				btn.addEventListener('click', function() {
					document.querySelectorAll('.uf-mcp-tab').forEach(function(b) {
						b.classList.remove('is-primary');
						b.classList.add('is-secondary');
					});
					document.querySelectorAll('.uf-mcp-pane').forEach(function(p) { p.style.display = 'none'; });
					btn.classList.remove('is-secondary');
					btn.classList.add('is-primary');
					var pane = document.getElementById(btn.getAttribute('data-target'));
					if (pane) pane.style.display = 'block';
				});
			});
		})();
		</script>
		<?php
	}
}
