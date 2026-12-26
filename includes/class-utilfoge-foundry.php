<?php
/**
 * Foundry Framework Controller & Top-Level WP Admin Menu.
 *
 * Exclusive Free-Stack Framework for GeneratePress + GenerateBlocks Free:
 * - Nuance    (Anti-Slop Design System, Component Library & Child Theme Builder)
 * - Lexicon   (Global Styles, Design Tokens & Block Editor DX)
 * - Inlay     (Block / Hook / Layout & Native Disable Elements, zero eval())
 * - Archetype (Visual CPT & Taxonomy Builder + JSON)
 * - Facet     (Visual 10-Type Custom Fields, Option Pages & Field Bridge)
 * - Settings  (Environment Status & Combined Config-as-Code JSON)
 *
 * Automatically halts (without deleting data) whenever GP Premium or
 * GenerateBlocks Pro is active. Relay Bridge & Relay MCP remain 100% independent.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Foundry {

	const MENU_SLUG       = 'utilfoge-foundry';
	const SETTINGS_OPTION = 'utilfoge_foundry_settings';

	/**
	 * Whether GeneratePress Premium or GenerateBlocks Pro is active.
	 *
	 * @return bool
	 */
	public static function is_pro_detected() {
		return defined( 'GP_PREMIUM_VERSION' ) || defined( 'GENERATEBLOCKS_PRO_VERSION' );
	}

	/**
	 * Whether Foundry is toggled ON in Utility settings.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$options = get_option( 'utilfoge_utility_options', array() );
		return isset( $options['enable_foundry'] ) ? (bool) $options['enable_foundry'] : true;
	}

	/**
	 * Whether Foundry runtime is allowed to run (enabled AND strictly no Pro plugin active).
	 *
	 * @return bool
	 */
	public static function is_active() {
		return self::is_enabled() && ! self::is_pro_detected();
	}

	/**
	 * Return human-readable runtime state key for diagnostics & Relay verify.
	 *
	 * @return string
	 */
	public static function get_runtime_state() {
		if ( ! self::is_enabled() ) {
			return 'disabled';
		}
		if ( self::is_pro_detected() ) {
			return 'halted_pro';
		}
		return 'exclusive_free';
	}

	/**
	 * Friendly repository-safe notice text explaining Foundry's free-stack purpose.
	 *
	 * @return string
	 */
	public static function get_friendly_notice_text() {
		return __( 'Foundry is crafted specifically for users building with free plugins from the WordPress.org repository (GeneratePress & GenerateBlocks). It is not recommended if you are already using GeneratePress Premium, GenerateBlocks Pro, or GeneratePress One.', 'utility-for-generatepress' );
	}

	/**
	 * Return list of active Pro plugins detected in the current environment.
	 *
	 * @return array<int, string>
	 */
	public static function get_detected_pro_plugins() {
		$found = array();
		if ( defined( 'GP_PREMIUM_VERSION' ) ) {
			$found[] = 'GeneratePress Premium ' . GP_PREMIUM_VERSION;
		}
		if ( defined( 'GENERATEBLOCKS_PRO_VERSION' ) ) {
			$found[] = 'GenerateBlocks Pro ' . GENERATEBLOCKS_PRO_VERSION;
		}
		return $found;
	}

	/**
	 * Register WP Admin hooks.
	 */
	public function init() {
		if ( self::is_enabled() && self::is_pro_detected() ) {
			add_action( 'admin_notices', array( $this, 'render_pro_halted_notice' ) );
			return;
		}

		if ( ! self::is_active() ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'register_admin_menu' ), 55 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ) );
		add_action( 'admin_post_utilfoge_import_foundry_bundle', array( $this, 'handle_import_bundle' ) );
	}

	/**
	 * Show a friendly, non-destructive admin notice when Pro is detected alongside Foundry.
	 */
	public function render_pro_halted_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$detected = implode( ' and ', self::get_detected_pro_plugins() );
		?>
		<div class="notice notice-info is-dismissible">
			<p>
				<strong><?php esc_html_e( 'Foundry is paused:', 'utility-for-generatepress' ); ?></strong>
				<?php
				printf(
					/* translators: %s: detected Pro plugin names */
					esc_html__( '%s is active on this site. Foundry has paused automatically so your Pro plugins stay in full control, and none of your Foundry data has been deleted. Relay Bridge and Relay MCP continue working normally.', 'utility-for-generatepress' ),
					esc_html( $detected )
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-utility' ) ); ?>"><?php esc_html_e( 'Manage Utilities', 'utility-for-generatepress' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Enqueue common admin styling on Foundry screens.
	 *
	 * @param string $hook Current screen hook.
	 */
	public function enqueue_admin_styles( $hook ) {
		$foundry_hooks = array(
			'toplevel_page_utilfoge-foundry',
			'foundry_page_utilfoge-nuance',
			'foundry_page_utilfoge-lexicon',
			'foundry_page_utilfoge-archetype',
			'foundry_page_utilfoge-facet',
		);
		if ( ! in_array( $hook, $foundry_hooks, true ) ) {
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
	 * Register Foundry top-level menu and all 6 unique sub-menus (no duplicate "Foundry" child).
	 */
	public function register_admin_menu() {
		add_menu_page(
			__( 'Foundry', 'utility-for-generatepress' ),
			__( 'Foundry', 'utility-for-generatepress' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_settings_page' ),
			UTILFOGE_Core::get_menu_icon_data_uri(),
			58
		);

		// 1. Nuance
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Nuance', 'utility-for-generatepress' ),
			__( 'Nuance', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-nuance',
			array( $this, 'render_nuance_submenu' )
		);

		// 2. Lexicon
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Lexicon', 'utility-for-generatepress' ),
			__( 'Lexicon', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-lexicon',
			array( $this, 'render_lexicon_submenu' )
		);

		// 3. Inlay (CPT edit list)
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Inlay', 'utility-for-generatepress' ),
			__( 'Inlay', 'utility-for-generatepress' ),
			'edit_pages',
			'edit.php?post_type=' . UTILFOGE_Hook_Module::POST_TYPE
		);

		// 4. Archetype
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Archetype', 'utility-for-generatepress' ),
			__( 'Archetype', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-archetype',
			array( $this, 'render_archetype_submenu' )
		);

		// 5. Facet
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Facet', 'utility-for-generatepress' ),
			__( 'Facet', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-facet',
			array( $this, 'render_facet_submenu' )
		);

		// 6. Settings
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'utility-for-generatepress' ),
			__( 'Settings', 'utility-for-generatepress' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_settings_page' )
		);

		// Remove the auto-generated duplicate "Foundry" submenu entry so only Settings points here.
		global $submenu;
		if ( isset( $submenu[ self::MENU_SLUG ] ) && is_array( $submenu[ self::MENU_SLUG ] ) ) {
			$cleaned = array();
			foreach ( $submenu[ self::MENU_SLUG ] as $item ) {
				if ( isset( $item[0], $item[2] ) && 'Foundry' === $item[0] && self::MENU_SLUG === $item[2] ) {
					continue;
				}
				$cleaned[] = $item;
			}
			$submenu[ self::MENU_SLUG ] = $cleaned; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Removing our own duplicate submenu row.
		}
	}

	/**
	 * Delegate Nuance submenu page.
	 */
	public function render_nuance_submenu() {
		$nuance = new UTILFOGE_Nuance_Module();
		$nuance->render_admin_page();
	}

	/**
	 * Delegate Lexicon submenu page.
	 */
	public function render_lexicon_submenu() {
		$lexicon = new UTILFOGE_Lexicon_Module();
		$lexicon->render_admin_page();
	}

	/**
	 * Delegate Archetype (CPTs & Taxonomies) submenu page.
	 */
	public function render_archetype_submenu() {
		$cm = new UTILFOGE_Content_Model();
		$cm->render_archetype_page();
	}

	/**
	 * Delegate Facet (Fields, Option Pages & Field Bridge) submenu page.
	 */
	public function render_facet_submenu() {
		$cm = new UTILFOGE_Content_Model();
		$cm->render_facet_page();
	}

	/**
	 * Import a combined Foundry Config-as-Code JSON bundle.
	 */
	public function handle_import_bundle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_import_foundry_bundle' );

		$raw     = isset( $_POST['foundry_bundle_json'] ) ? wp_unslash( $_POST['foundry_bundle_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$decoded = json_decode( (string) $raw, true );
		$status  = 'invalid';

		if ( is_array( $decoded ) ) {
			if ( isset( $decoded['nuance'] ) && is_array( $decoded['nuance'] ) && class_exists( 'UTILFOGE_Nuance_Module' ) ) {
				UTILFOGE_Nuance_Module::save_config( $decoded['nuance'] );
			}
			if ( isset( $decoded['nuance_components'] ) && is_array( $decoded['nuance_components'] ) && class_exists( 'UTILFOGE_Nuance_Module' ) ) {
				UTILFOGE_Nuance_Module::save_components( $decoded['nuance_components'] );
			}
			if ( isset( $decoded['lexicon'] ) && is_array( $decoded['lexicon'] ) && class_exists( 'UTILFOGE_Lexicon_Module' ) ) {
				UTILFOGE_Lexicon_Module::save_config( $decoded['lexicon'] );
			}
			if ( isset( $decoded['archetypes'] ) && is_array( $decoded['archetypes'] ) ) {
				update_option( UTILFOGE_Content_Model::CPT_OPTION, $decoded['archetypes'], false );
				$cm = new UTILFOGE_Content_Model();
				$cm->register_dynamic_cpts();
				flush_rewrite_rules( false );
			}
			if ( isset( $decoded['facet_groups'] ) && is_array( $decoded['facet_groups'] ) ) {
				update_option( UTILFOGE_Content_Model::FACET_OPTION, UTILFOGE_Content_Model::sanitize_facet_groups( $decoded['facet_groups'] ), false );
			}
			if ( isset( $decoded['option_pages'] ) && is_array( $decoded['option_pages'] ) ) {
				update_option( UTILFOGE_Content_Model::PAGES_OPTION, $decoded['option_pages'], false );
			}
			if ( isset( $decoded['site_profile'] ) && is_array( $decoded['site_profile'] ) ) {
				update_option( UTILFOGE_Bridge::PROFILE_OPTION, $decoded['site_profile'], false );
			}
			$status = 'imported';
		}

		wp_safe_redirect( add_query_arg( 'foundry_status', $status, admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) );
		exit;
	}

	/**
	 * Build combined Config-as-Code JSON bundle for export/version control.
	 *
	 * @return array
	 */
	public static function get_bundle() {
		return array(
			'schema'            => 'utilfoge-foundry/v1',
			'version'           => UTILFOGE_VERSION,
			'runtime_state'     => self::get_runtime_state(),
			'nuance'            => class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_config() : array(),
			'nuance_components' => class_exists( 'UTILFOGE_Nuance_Module' ) && method_exists( 'UTILFOGE_Nuance_Module', 'get_components' ) ? UTILFOGE_Nuance_Module::get_components() : array(),
			'lexicon'           => class_exists( 'UTILFOGE_Lexicon_Module' ) ? UTILFOGE_Lexicon_Module::get_config() : array(),
			'archetypes'        => get_option( UTILFOGE_Content_Model::CPT_OPTION, array() ),
			'facet_groups'      => get_option( UTILFOGE_Content_Model::FACET_OPTION, array() ),
			'option_pages'      => get_option( UTILFOGE_Content_Model::PAGES_OPTION, array() ),
			'site_profile'      => get_option( UTILFOGE_Bridge::PROFILE_OPTION, array() ),
		);
	}

	/**
	 * Render Foundry > Settings page (Environment status + Combined Config-as-Code JSON).
	 */
	public function render_settings_page() {
		$has_gp_pro = defined( 'GP_PREMIUM_VERSION' );
		$has_gb_pro = defined( 'GENERATEBLOCKS_PRO_VERSION' );
		$has_gb     = defined( 'GENERATEBLOCKS_VERSION' );
		$status     = isset( $_GET['foundry_status'] ) ? sanitize_key( wp_unslash( $_GET['foundry_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bundle     = self::get_bundle();
		$theme      = wp_get_theme();
		$is_child   = is_child_theme();
		?>
		<div class="utilfoge-dashboard-header">
			<div class="utilfoge-dashboard-header__title">
				<h1>
					<?php echo UTILFOGE_Core::get_brand_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?>
					<?php esc_html_e( 'Settings', 'utility-for-generatepress' ); ?>
				</h1>
			</div>
			<div class="utilfoge-dashboard-header__nav">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance' ) ); ?>"><?php esc_html_e( 'Nuance', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-lexicon' ) ); ?>"><?php esc_html_e( 'Lexicon', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-archetype' ) ); ?>"><?php esc_html_e( 'Archetype', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-facet' ) ); ?>"><?php esc_html_e( 'Facet', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-foundry' ) ); ?>" class="utilfoge-active"><?php esc_html_e( 'Settings', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-utility' ) ); ?>"><?php esc_html_e( '← Utilities', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>

		<div class="wrap" style="margin-top:0;">
			<div class="utilfoge-dashboard-content">
				<?php if ( 'imported' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Foundry Config-as-Code bundle imported successfully.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Invalid JSON bundle. Nothing was changed.', 'utility-for-generatepress' ); ?></p></div>
				<?php endif; ?>

				<div class="utilfoge-notice-info" style="background:#f0f6fc;border-left:4px solid var(--wp-admin-theme-color,#007cba);padding:12px 16px;margin-bottom:20px;">
					<p style="margin:0;font-size:13px;color:#1d2327;"><?php echo esc_html( self::get_friendly_notice_text() ); ?></p>
				</div>

				<div class="utilfoge-card">
					<div class="utilfoge-card__header">
						<div>
							<h2><?php esc_html_e( 'Environment & Sub-Module Status', 'utility-for-generatepress' ); ?></h2>
							<p>
								<?php
								printf(
									/* translators: 1: Theme name, 2: GB Free version, 3: GP Premium status, 4: GB Pro status */
									esc_html__( 'Theme: %1$s | GenerateBlocks: %2$s | GP Premium: %3$s | GenerateBlocks Pro: %4$s', 'utility-for-generatepress' ),
									esc_html( $theme->get( 'Name' ) . ( $is_child ? ' (Child Theme)' : ' (Parent)' ) ),
									$has_gb ? esc_html( GENERATEBLOCKS_VERSION ) : 'inactive',
									$has_gp_pro ? esc_html( GP_PREMIUM_VERSION ) : 'inactive',
									$has_gb_pro ? esc_html( GENERATEBLOCKS_PRO_VERSION ) : 'inactive'
								);
								?>
							</p>
						</div>
						<span class="utilfoge-pill <?php echo self::is_active() ? 'utilfoge-pill--success' : 'utilfoge-pill--muted'; ?>">
							<?php echo esc_html( self::get_runtime_state() ); ?>
						</span>
					</div>
					<div class="utilfoge-card__body">
						<div class="utilfoge-table-wrap">
							<table class="widefat striped">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Module', 'utility-for-generatepress' ); ?></th>
										<th><?php esc_html_e( 'Role', 'utility-for-generatepress' ); ?></th>
										<th><?php esc_html_e( 'Status', 'utility-for-generatepress' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<td><strong>Nuance</strong></td>
										<td><?php esc_html_e( 'Anti-Slop Design System Engine, Component Library & Child Theme Builder', 'utility-for-generatepress' ); ?></td>
										<td><span class="utilfoge-status-active"><?php esc_html_e( 'Active', 'utility-for-generatepress' ); ?></span></td>
									</tr>
									<tr>
										<td><strong>Lexicon</strong></td>
										<td><?php esc_html_e( 'Global Styles, Design Tokens, Class Pill Picker, Custom Attributes & Style Editor', 'utility-for-generatepress' ); ?></td>
										<td><span class="utilfoge-status-active"><?php esc_html_e( 'Active', 'utility-for-generatepress' ); ?></span></td>
									</tr>
									<tr>
										<td><strong>Inlay</strong></td>
										<td><?php esc_html_e( 'Block, Hook (file-based PHP, zero eval()) & Layout Elements + Disable Elements', 'utility-for-generatepress' ); ?></td>
										<td><span class="utilfoge-status-active"><?php esc_html_e( 'Active', 'utility-for-generatepress' ); ?></span></td>
									</tr>
									<tr>
										<td><strong>Archetype</strong></td>
										<td><?php esc_html_e( 'Visual CPT & Taxonomy Builder + Config-as-Code JSON', 'utility-for-generatepress' ); ?></td>
										<td><span class="utilfoge-status-active"><?php esc_html_e( 'Active', 'utility-for-generatepress' ); ?></span></td>
									</tr>
									<tr>
										<td><strong>Facet</strong></td>
										<td><?php esc_html_e( 'Visual 10-Type Custom Fields, Option Pages & ACF/SCF/Meta Box Field Bridge', 'utility-for-generatepress' ); ?></td>
										<td><span class="utilfoge-status-active"><?php esc_html_e( 'Active', 'utility-for-generatepress' ); ?></span></td>
									</tr>
								</tbody>
							</table>
						</div>
						<p class="description" style="margin-top:12px;">
							<?php esc_html_e( 'Need to switch to GeneratePress Premium or GenerateBlocks Pro? Foundry pauses automatically without deleting your data, and Relay Bridge and Relay MCP continue working seamlessly on Pro sites.', 'utility-for-generatepress' ); ?>
						</p>
					</div>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-card">
					<input type="hidden" name="action" value="utilfoge_import_foundry_bundle" />
					<?php wp_nonce_field( 'utilfoge_import_foundry_bundle' ); ?>
					<div class="utilfoge-card__header">
						<div>
							<h2><?php esc_html_e( 'Combined Config-as-Code JSON (Export / Import)', 'utility-for-generatepress' ); ?></h2>
							<p><?php esc_html_e( 'Version-control your entire Foundry setup (Nuance, Components, Lexicon, Archetype, Facet groups, Option Pages, and Site Profile) in one JSON bundle.', 'utility-for-generatepress' ); ?></p>
						</div>
					</div>
					<div class="utilfoge-card__body">
						<textarea name="foundry_bundle_json" rows="16" class="utilfoge-snippet-area"><?php echo esc_textarea( (string) wp_json_encode( $bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						<div class="utilfoge-form-footer">
							<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Import Foundry JSON Bundle', 'utility-for-generatepress' ); ?></button>
						</div>
					</div>
				</form>
			</div>
		</div>
		<?php
	}
}
