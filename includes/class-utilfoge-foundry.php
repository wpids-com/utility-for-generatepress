<?php
/**
 * Foundry Framework Controller & Top-Level WP Admin Menu.
 *
 * Registers the top-level `Foundry` menu in WP Admin when `enable_foundry` is active,
 * grouping its 6 sub-modules:
 * - Nuance    (Global Styles & Design Tokens)
 * - Lexicon   (GenerateBlocks Developer Experience: Custom Attributes, Class Autocomplete, CSS Mode Sync)
 * - Inlay     (Block / HTML / CSS / JS Hooks & Display Conditions, zero eval())
 * - Archetype (Config-as-Code CPTs & Taxonomies)
 * - Facet     (Lightweight Typed Custom Fields + Field Bridge)
 * - Settings  (Pro-First Auto-Yield vs Foundry Override + Combined Config JSON)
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
	 * Whether Foundry module is enabled in Utility settings.
	 * Defaults to true for 1.2.0 so existing upgrades stay seamless.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$options = get_option( 'utilfoge_utility_options', array() );
		return isset( $options['enable_foundry'] ) ? (bool) $options['enable_foundry'] : true;
	}

	/**
	 * Return Foundry runtime mode: 'pro_first' (default) or 'override'.
	 *
	 * @return string
	 */
	public static function get_mode() {
		$settings = get_option( self::SETTINGS_OPTION, array() );
		$mode     = ( is_array( $settings ) && isset( $settings['mode'] ) ) ? sanitize_key( (string) $settings['mode'] ) : 'pro_first';
		return 'override' === $mode ? 'override' : 'pro_first';
	}

	/**
	 * Whether Foundry Override mode is explicitly enabled by the user.
	 *
	 * @return bool
	 */
	public static function is_override_mode() {
		return self::is_enabled() && 'override' === self::get_mode();
	}

	/**
	 * Register WP Admin hooks.
	 */
	public function init() {
		if ( ! self::is_enabled() ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'register_admin_menu' ), 55 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ) );
		add_action( 'admin_post_utilfoge_save_foundry_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_utilfoge_import_foundry_bundle', array( $this, 'handle_import_bundle' ) );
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
			UTILFOGE_VERSION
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

		// 3. Inlay (CPT edit list when active)
		if ( UTILFOGE_Hook_Module::should_activate() ) {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Inlay', 'utility-for-generatepress' ),
				__( 'Inlay', 'utility-for-generatepress' ),
				'edit_pages',
				'edit.php?post_type=' . UTILFOGE_Hook_Module::POST_TYPE
			);
		} else {
			add_submenu_page(
				self::MENU_SLUG,
				__( 'Inlay', 'utility-for-generatepress' ),
				__( 'Inlay', 'utility-for-generatepress' ),
				'manage_options',
				'utilfoge-inlay-status',
				array( $this, 'render_inlay_yield_notice' )
			);
		}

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
		if ( ! UTILFOGE_Nuance_Module::should_activate() ) {
			$this->render_yield_banner(
				__( 'Nuance (Global Styles & Design Tokens)', 'utility-for-generatepress' ),
				__( 'GenerateBlocks Pro is active, so Nuance is currently yielded under Pro-First (Auto-Yield) mode. Switch to Foundry Override in Foundry → Settings if you want Nuance CSS active alongside GB Pro.', 'utility-for-generatepress' )
			);
		}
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
	 * Render status page when Inlay yields to GP Premium.
	 */
	public function render_inlay_yield_notice() {
		$this->render_yield_banner(
			__( 'Inlay (Hooks & Display Conditions)', 'utility-for-generatepress' ),
			__( 'GP Premium is active, so Inlay is currently yielded under Pro-First (Auto-Yield) mode and Relay writes to GP Elements (gp_elements). Switch to Foundry Override in Foundry → Settings to activate Inlay alongside GP Premium.', 'utility-for-generatepress' )
		);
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
	 * Render reusable Pro-First yield banner.
	 *
	 * @param string $title   Module heading.
	 * @param string $message Explanation text.
	 */
	private function render_yield_banner( $title, $message ) {
		?>
		<div class="wrap">
			<div class="utilfoge-notice-warning" style="margin-top:20px;">
				<p><strong><?php echo esc_html( $title ); ?>:</strong> <?php echo esc_html( $message ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Persist Foundry runtime mode toggle.
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_save_foundry_settings' );

		$raw_mode = isset( $_POST['foundry_mode'] ) ? sanitize_key( wp_unslash( $_POST['foundry_mode'] ) ) : 'pro_first';
		$mode     = ( 'override' === $raw_mode ) ? 'override' : 'pro_first';

		update_option(
			self::SETTINGS_OPTION,
			array(
				'mode'       => $mode,
				'updated_at' => gmdate( 'c' ),
			),
			false
		);

		wp_safe_redirect( add_query_arg( 'foundry_status', 'saved', admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) );
		exit;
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
				update_option( UTILFOGE_Content_Model::FACET_OPTION, $decoded['facet_groups'], false );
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
			'schema'       => 'utilfoge-foundry/v1',
			'version'      => UTILFOGE_VERSION,
			'mode'         => self::get_mode(),
			'nuance'       => class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_config() : array(),
			'lexicon'      => class_exists( 'UTILFOGE_Lexicon_Module' ) ? UTILFOGE_Lexicon_Module::get_config() : array(),
			'archetypes'   => get_option( UTILFOGE_Content_Model::CPT_OPTION, array() ),
			'facet_groups' => get_option( UTILFOGE_Content_Model::FACET_OPTION, array() ),
			'option_pages' => get_option( UTILFOGE_Content_Model::PAGES_OPTION, array() ),
			'site_profile' => get_option( UTILFOGE_Bridge::PROFILE_OPTION, array() ),
		);
	}

	/**
	 * Render Foundry → Settings page.
	 */
	public function render_settings_page() {
		$mode       = self::get_mode();
		$has_gp_pro = defined( 'GP_PREMIUM_VERSION' );
		$has_gb_pro = defined( 'GENERATEBLOCKS_PRO_VERSION' );
		$status     = isset( $_GET['foundry_status'] ) ? sanitize_key( wp_unslash( $_GET['foundry_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bundle     = self::get_bundle();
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
				<?php if ( 'saved' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Foundry runtime mode saved.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'imported' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Foundry Config-as-Code bundle imported successfully.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Invalid JSON bundle. Nothing was changed.', 'utility-for-generatepress' ); ?></p></div>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-card">
					<input type="hidden" name="action" value="utilfoge_save_foundry_settings" />
					<?php wp_nonce_field( 'utilfoge_save_foundry_settings' ); ?>
					<div class="utilfoge-card__header">
						<div>
							<h2><?php esc_html_e( 'Runtime Compatibility Mode', 'utility-for-generatepress' ); ?></h2>
							<p><?php esc_html_e( 'Choose how Foundry interacts with GP Premium and GenerateBlocks Pro. Relay Bridge and Relay MCP remain independent of Foundry.', 'utility-for-generatepress' ); ?></p>
						</div>
					</div>
					<div class="utilfoge-card__body">
						<fieldset style="display:grid;gap:12px;">
							<label class="utilfoge-radio-card <?php echo 'pro_first' === $mode ? 'is-selected' : ''; ?>">
								<input type="radio" name="foundry_mode" value="pro_first" <?php checked( $mode, 'pro_first' ); ?> style="margin-top:3px;" />
								<span>
									<strong><?php esc_html_e( 'Pro-First (Auto-Yield) (Recommended)', 'utility-for-generatepress' ); ?></strong><br/>
									<span class="description"><?php esc_html_e( 'Automatically yields Inlay when GP Premium is active and yields Nuance when GenerateBlocks Pro is active. Lexicon, Archetype, and Facet stay active.', 'utility-for-generatepress' ); ?></span>
								</span>
							</label>

							<label class="utilfoge-radio-card <?php echo 'override' === $mode ? 'is-selected' : ''; ?>">
								<input type="radio" name="foundry_mode" value="override" <?php checked( $mode, 'override' ); ?> style="margin-top:3px;" />
								<span>
									<strong><?php esc_html_e( 'Foundry Override', 'utility-for-generatepress' ); ?></strong><br/>
									<span class="description"><?php esc_html_e( 'Keeps both Nuance and Inlay active even if GP Premium or GenerateBlocks Pro are installed. Useful for unified Config-as-Code migrations and staging audits.', 'utility-for-generatepress' ); ?></span>
								</span>
							</label>
						</fieldset>

						<div class="utilfoge-form-footer">
							<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Foundry Mode', 'utility-for-generatepress' ); ?></button>
						</div>
					</div>
				</form>

				<div class="utilfoge-card">
					<div class="utilfoge-card__header">
						<div>
							<h2><?php esc_html_e( 'Sub-Module Runtime Status', 'utility-for-generatepress' ); ?></h2>
							<p>
								<?php
								printf(
									/* translators: 1: GP status, 2: GB Pro status */
									esc_html__( 'Detected environment: GP Premium %1$s | GenerateBlocks Pro %2$s', 'utility-for-generatepress' ),
									$has_gp_pro ? esc_html( GP_PREMIUM_VERSION ) : 'inactive',
									$has_gb_pro ? esc_html( GENERATEBLOCKS_PRO_VERSION ) : 'inactive'
								);
								?>
							</p>
						</div>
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
										<td><?php esc_html_e( 'Global Styles & Design Tokens', 'utility-for-generatepress' ); ?></td>
										<td><?php echo UTILFOGE_Nuance_Module::should_activate() ? '<span class="utilfoge-status-active">Active</span>' : '<span class="utilfoge-status-yielded">Yielded (GB Pro active)</span>'; ?></td>
									</tr>
									<tr>
										<td><strong>Lexicon</strong></td>
										<td><?php esc_html_e( 'GenerateBlocks Custom Attributes, Class Autocomplete & CSS Mode Sync', 'utility-for-generatepress' ); ?></td>
										<td><span class="utilfoge-status-active"><?php esc_html_e( 'Active (Free & Pro)', 'utility-for-generatepress' ); ?></span></td>
									</tr>
									<tr>
										<td><strong>Inlay</strong></td>
										<td><?php esc_html_e( 'Block / HTML / CSS / JS Hooks & Display Rules', 'utility-for-generatepress' ); ?></td>
										<td><?php echo UTILFOGE_Hook_Module::should_activate() ? '<span class="utilfoge-status-active">Active</span>' : '<span class="utilfoge-status-yielded">Yielded (GP Premium active)</span>'; ?></td>
									</tr>
									<tr>
										<td><strong>Archetype</strong></td>
										<td><?php esc_html_e( 'Config-as-Code CPTs & Taxonomies', 'utility-for-generatepress' ); ?></td>
										<td><span class="utilfoge-status-active"><?php esc_html_e( 'Active', 'utility-for-generatepress' ); ?></span></td>
									</tr>
									<tr>
										<td><strong>Facet</strong></td>
										<td><?php esc_html_e( '10-Type Lightweight Custom Fields & ACF/SCF/Meta Box Field Bridge', 'utility-for-generatepress' ); ?></td>
										<td><span class="utilfoge-status-active"><?php esc_html_e( 'Active', 'utility-for-generatepress' ); ?></span></td>
									</tr>
								</tbody>
							</table>
						</div>
					</div>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-card">
					<input type="hidden" name="action" value="utilfoge_import_foundry_bundle" />
					<?php wp_nonce_field( 'utilfoge_import_foundry_bundle' ); ?>
					<div class="utilfoge-card__header">
						<div>
							<h2><?php esc_html_e( 'Combined Config-as-Code JSON (Export / Import)', 'utility-for-generatepress' ); ?></h2>
							<p><?php esc_html_e( 'Version-control your entire Foundry setup (Nuance, Lexicon, Archetype, Facet groups, Option Pages, and Site Profile) in one JSON bundle.', 'utility-for-generatepress' ); ?></p>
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
