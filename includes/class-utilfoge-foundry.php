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
	 * Whether GenerateBlocks Free is active (required for Foundry; Utilities and Relay remain independent).
	 *
	 * @return bool
	 */
	public static function is_gb_free_active() {
		return defined( 'GENERATEBLOCKS_VERSION' );
	}

	/**
	 * Whether Foundry runtime is allowed to run (enabled, GenerateBlocks active, AND strictly no Pro plugin active).
	 *
	 * @return bool
	 */
	public static function is_active() {
		return self::is_enabled() && self::is_gb_free_active() && ! self::is_pro_detected();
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
		if ( ! self::is_gb_free_active() ) {
			return 'missing_gb';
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

		if ( self::is_enabled() && ! self::is_gb_free_active() ) {
			add_action( 'admin_notices', array( $this, 'render_gb_missing_notice' ) );
			return;
		}

		if ( ! self::is_active() ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'register_admin_menu' ), 55 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ) );
		add_action( 'admin_head', array( $this, 'render_sidebar_group_styles' ) );
		add_filter( 'parent_file', array( $this, 'filter_parent_menu_file' ) );
		add_filter( 'submenu_file', array( $this, 'filter_submenu_menu_file' ) );
		add_action( 'admin_post_utilfoge_import_foundry_bundle', array( $this, 'handle_import_bundle' ) );
		add_action( 'admin_post_utilfoge_export_foundry_bundle', array( $this, 'handle_export_bundle' ) );
	}

	/**
	 * Keep Foundry top-level menu active when editing CPTs inside Gutenberg.
	 *
	 * @param string $parent_file Current parent file.
	 * @return string
	 */
	public function filter_parent_menu_file( $parent_file ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && in_array( $screen->post_type, array( 'utilfoge_hook', 'utilfoge_overlay', 'utilfoge_condition' ), true ) ) {
			return self::MENU_SLUG;
		}
		return $parent_file;
	}

	/**
	 * Keep the corresponding Foundry submenu item highlighted when editing CPTs.
	 *
	 * @param string|null $submenu_file Current submenu file.
	 * @return string|null
	 */
	public function filter_submenu_menu_file( $submenu_file ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return $submenu_file;
		}
		$map = array(
			'utilfoge_hook'      => 'utilfoge-inlay',
			'utilfoge_overlay'   => 'utilfoge-aperture',
			'utilfoge_condition' => 'utilfoge-clause',
		);
		if ( isset( $map[ $screen->post_type ] ) ) {
			return $map[ $screen->post_type ];
		}
		return $submenu_file;
	}

	/**
	 * Inject crisp group labels (Design / Build / Data) on `<li>::before` inside Foundry sidebar submenu,
	 * matching GenerateBlocks Pro so the active left indicator bar stays aligned with the link row only.
	 */
	public function render_sidebar_group_styles() {
		?>
		<style id="utilfoge-foundry-menu-groups">
			#adminmenu #toplevel_page_utilfoge-foundry .wp-menu-image::before {
				content: "" !important;
				display: inline-block;
				width: 20px;
				height: 20px;
				padding: 7px 0;
				background-color: currentColor;
				-webkit-mask: url("<?php echo esc_attr( UTILFOGE_Core::get_menu_icon_data_uri() ); ?>") no-repeat center / 18px 18px;
				mask: url("<?php echo esc_attr( UTILFOGE_Core::get_menu_icon_data_uri() ); ?>") no-repeat center / 18px 18px;
				opacity: 0.9;
			}
			#adminmenu #toplevel_page_utilfoge-foundry:hover .wp-menu-image::before,
			#adminmenu #toplevel_page_utilfoge-foundry.wp-has-current-submenu .wp-menu-image::before,
			#adminmenu #toplevel_page_utilfoge-foundry.current .wp-menu-image::before {
				opacity: 1;
			}
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-nuance"]),
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-inlay"]),
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-archetype"]),
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-calibrate"]) {
				margin-top: 8px;
			}
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li.wp-first-item:has(a[href*="page=utilfoge-nuance"]) {
				margin-top: 0;
			}
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-nuance"])::before,
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-inlay"])::before,
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-archetype"])::before,
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-calibrate"])::before {
				display: block;
				padding: 8px 12px 4px;
				color: rgba(240, 246, 252, 0.58);
				font-size: 11px;
				font-weight: 600;
				line-height: 1.4;
				letter-spacing: 0.04em;
				text-transform: uppercase;
				pointer-events: none;
			}
			body.admin-color-light #adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-nuance"])::before,
			body.admin-color-light #adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-inlay"])::before,
			body.admin-color-light #adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-archetype"])::before,
			body.admin-color-light #adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-calibrate"])::before {
				color: rgba(30, 30, 30, 0.58);
			}
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-nuance"])::before {
				content: <?php echo wp_json_encode( __( 'Design', 'utility-for-generatepress' ) ); ?>;
			}
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-inlay"])::before {
				content: <?php echo wp_json_encode( __( 'Build', 'utility-for-generatepress' ) ); ?>;
			}
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-archetype"])::before {
				content: <?php echo wp_json_encode( __( 'Data', 'utility-for-generatepress' ) ); ?>;
			}
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-calibrate"])::before {
				content: <?php echo wp_json_encode( __( 'Settings', 'utility-for-generatepress' ) ); ?>;
			}
			#adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-calibrate"]) {
				border-top: 1px solid rgba(240, 246, 252, 0.1);
				margin-top: 8px;
				padding-top: 6px;
			}
			body.admin-color-light #adminmenu #toplevel_page_utilfoge-foundry .wp-submenu li:has(a[href*="page=utilfoge-calibrate"]) {
				border-top-color: rgba(30, 30, 30, 0.12);
			}
		</style>
		<?php
	}

	/**
	 * Show a non-destructive notice when GenerateBlocks Free is missing while Foundry is enabled.
	 * Utilities and Relay continue operating normally.
	 */
	public function render_gb_missing_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$plugin_file = 'generateblocks/plugin.php';
		$installed   = file_exists( WP_PLUGIN_DIR . '/' . $plugin_file );
		$action_url  = $installed
			? wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $plugin_file ) ), 'activate-plugin_' . $plugin_file )
			: admin_url( 'plugin-install.php?s=generateblocks&tab=search&type=term' );
		$action_text = $installed
			? __( 'Activate GenerateBlocks', 'utility-for-generatepress' )
			: __( 'Install GenerateBlocks', 'utility-for-generatepress' );
		?>
		<div class="notice notice-warning is-dismissible">
			<p>
				<strong><?php esc_html_e( 'Foundry is paused:', 'utility-for-generatepress' ); ?></strong>
				<?php esc_html_e( 'GenerateBlocks is required for Foundry modules (Nuance, Lexicon, Inlay, Aperture, Clause, Archetype, Facet). Utilities and Relay remain active.', 'utility-for-generatepress' ); ?>
				<a href="<?php echo esc_url( $action_url ); ?>"><?php echo esc_html( $action_text ); ?></a>
			</p>
		</div>
		<?php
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
	 * Enqueue GB-native design system & common styling on all Foundry screens.
	 *
	 * @param string $hook Current screen hook.
	 */
	public function enqueue_admin_styles( $hook ) {
		$foundry_hooks = array(
			'toplevel_page_utilfoge-foundry',
			'foundry_page_utilfoge-calibrate',
			'foundry_page_utilfoge-nuance',
			'foundry_page_utilfoge-lexicon',
			'foundry_page_utilfoge-glyph',
			'foundry_page_utilfoge-inlay',
			'foundry_page_utilfoge-aperture',
			'foundry_page_utilfoge-clause',
			'foundry_page_utilfoge-archetype',
			'foundry_page_utilfoge-facet',
			'foundry_page_utilfoge-mandate',
		);
		if ( ! in_array( $hook, $foundry_hooks, true ) ) {
			return;
		}
		UTILFOGE_Admin_UI::enqueue_assets();

		// Enqueue CodeMirror for custom Inlay Hook editor screen.
		if ( 'foundry_page_utilfoge-inlay' === $hook ) {
			$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $action, array( 'edit', 'new' ), true ) ) {
				$cm = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
				if ( false !== $cm ) {
					wp_add_inline_script(
						'code-editor',
						'jQuery(function(){var el=document.getElementById("uf_inlay_code_editor");if(el&&window.wp&&wp.codeEditor){wp.codeEditor.initialize(el,' . wp_json_encode( $cm ) . ');}});'
					);
				}
			}
		}
	}

	/**
	 * Register Foundry top-level menu and all 8 unique sub-menus (grouped Design / Build / Data / Settings).
	 */
	public function register_admin_menu() {
		add_menu_page(
			__( 'Foundry', 'utility-for-generatepress' ),
			__( 'Foundry', 'utility-for-generatepress' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_settings_page' ),
			'none',
			58
		);

		// DESIGN
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Nuance', 'utility-for-generatepress' ),
			__( 'Nuance', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-nuance',
			array( $this, 'render_nuance_submenu' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Lexicon', 'utility-for-generatepress' ),
			__( 'Lexicon', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-lexicon',
			array( $this, 'render_lexicon_submenu' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Glyph', 'utility-for-generatepress' ),
			__( 'Glyph', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-glyph',
			array( $this, 'render_fonts_submenu' )
		);

		// BUILD
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Inlay', 'utility-for-generatepress' ),
			__( 'Inlay', 'utility-for-generatepress' ),
			'edit_pages',
			'utilfoge-inlay',
			array( $this, 'render_inlay_submenu' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Aperture', 'utility-for-generatepress' ),
			__( 'Aperture', 'utility-for-generatepress' ),
			'edit_pages',
			'utilfoge-aperture',
			array( $this, 'render_aperture_submenu' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Clause', 'utility-for-generatepress' ),
			__( 'Clause', 'utility-for-generatepress' ),
			'edit_pages',
			'utilfoge-clause',
			array( $this, 'render_clause_submenu' )
		);

		// DATA
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Archetype', 'utility-for-generatepress' ),
			__( 'Archetype', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-archetype',
			array( $this, 'render_archetype_submenu' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Facet', 'utility-for-generatepress' ),
			__( 'Facet', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-facet',
			array( $this, 'render_facet_submenu' )
		);

		// SETTINGS
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Calibrate', 'utility-for-generatepress' ),
			__( 'Calibrate', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-calibrate',
			array( $this, 'render_settings_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Mandate', 'utility-for-generatepress' ),
			__( 'Mandate', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-mandate',
			array( $this, 'render_mandate_submenu' )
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
	 * Delegate Inlay submenu page (`.gp-admin-page` list view).
	 */
	public function render_inlay_submenu() {
		$hook = new UTILFOGE_Hook_Module();
		$hook->render_admin_list_page();
	}

	/**
	 * Delegate Aperture (Overlay Panels) submenu page.
	 */
	public function render_aperture_submenu() {
		$aperture = new UTILFOGE_Aperture_Module();
		$aperture->render_admin_page();
	}

	/**
	 * Delegate Clause (Conditions) submenu page.
	 */
	public function render_clause_submenu() {
		$clause = new UTILFOGE_Clause_Module();
		$clause->render_admin_page();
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
	 * Render Foundry > Font Library screen (part of Foundry Design group).
	 */
	public function render_fonts_submenu() {
		$fonts = new UTILFOGE_Font_Library();
		$fonts->render_admin_page();
	}

	/**
	 * Render Foundry > Mandate (Editor Access profiles) screen.
	 */
	public function render_mandate_submenu() {
		$mandate = new UTILFOGE_Mandate_Module();
		$mandate->render_admin_page();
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
	 * Export combined Foundry Config-as-Code JSON bundle.
	 */
	public function handle_export_bundle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_export_foundry_bundle' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="utilfoge-foundry-bundle.json"' );
		echo wp_json_encode( self::get_bundle(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Import a combined Foundry Config-as-Code JSON bundle (file or textarea).
	 */
	public function handle_import_bundle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_import_foundry_bundle' );

		$raw = '';
		if ( ! empty( $_FILES['import_file']['tmp_name'] ) && is_uploaded_file( $_FILES['import_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw = (string) file_get_contents( $_FILES['import_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		} elseif ( isset( $_POST['import_json'] ) ) {
			$raw = (string) wp_unslash( $_POST['import_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		} elseif ( isset( $_POST['foundry_bundle_json'] ) ) {
			$raw = (string) wp_unslash( $_POST['foundry_bundle_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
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
	 * Render Foundry > Settings page using `.gp-admin-page` shell.
	 */
	public function render_settings_page() {
		$has_gp_pro = defined( 'GP_PREMIUM_VERSION' );
		$has_gb_pro = defined( 'GENERATEBLOCKS_PRO_VERSION' );
		$has_gb     = defined( 'GENERATEBLOCKS_VERSION' );
		$status     = isset( $_GET['foundry_status'] ) ? sanitize_key( wp_unslash( $_GET['foundry_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$bundle     = self::get_bundle();
		$theme      = wp_get_theme();
		$is_child   = is_child_theme();
		$modules    = array(
			array( 'name' => 'Nuance', 'group' => 'Design', 'role' => __( 'Design system engine, components, and child theme builder', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-nuance' ) ),
			array( 'name' => 'Lexicon', 'group' => 'Design', 'role' => __( 'Global styles, design tokens, class picker, and custom attributes', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-lexicon' ) ),
			array( 'name' => 'Inlay', 'group' => 'Build', 'role' => __( 'Block, hook (no eval()), and layout elements with Disable Elements', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-inlay' ) ),
			array( 'name' => 'Aperture', 'group' => 'Build', 'role' => __( 'Modal, anchored popover, and mega menu overlays on native dialog', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-aperture' ) ),
			array( 'name' => 'Clause', 'group' => 'Build', 'role' => __( 'Reusable display conditions for Inlay, Aperture, and blocks', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-clause' ) ),
			array( 'name' => 'Archetype', 'group' => 'Data', 'role' => __( 'Custom post types and taxonomies via visual builder or JSON', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-archetype' ) ),
			array( 'name' => 'Facet', 'group' => 'Data', 'role' => __( '10-type custom fields, option pages, and ACF/SCF/Meta Box bridge', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-facet' ) ),
		);
		?>
		<div class="gp-admin-page">
			<?php
			UTILFOGE_Admin_UI::render_page_header(
				__( 'Calibrate', 'utility-for-generatepress' ),
				array(
					array( 'key' => 'settings', 'label' => __( 'Calibrate', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-calibrate' ) ),
					array( 'key' => 'utilities', 'label' => __( 'Utilities', 'utility-for-generatepress' ), 'url' => admin_url( 'themes.php?page=utilfoge-utility' ) ),
				),
				'settings'
			);
			?>
			<main class="gp-admin-page__main">
				<?php if ( 'imported' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Foundry bundle imported', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Invalid JSON bundle', 'utility-for-generatepress' ); ?></div>
				<?php endif; ?>

				<?php
				UTILFOGE_Admin_UI::render_hero(
					array(
						'eyebrow'        => __( 'Foundry', 'utility-for-generatepress' ),
						'headline'       => __( 'Environment status and configuration bundle', 'utility-for-generatepress' ),
						'lede'           => self::get_friendly_notice_text(),
						'overflow_items' => array(
							array( 'label' => __( 'Import bundle...', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-open-modal' => 'uf-foundry-import-modal' ) ),
							array( 'label' => __( 'Export bundle', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_export_foundry_bundle' ), 'utilfoge_export_foundry_bundle' ) ),
						),
					)
				);
				?>

				<div class="gp-admin-page__sections">
					<div class="gp-surface">
						<div class="gp-stat-grid" style="--gp-stat-count: 4; border-top: 0;">
							<div class="gp-stat-grid__item">
								<div class="gp-stat-grid__label"><?php esc_html_e( 'Theme', 'utility-for-generatepress' ); ?></div>
								<div class="gp-stat-grid__value"><?php echo esc_html( $theme->get( 'Name' ) . ( $is_child ? ' (Child)' : '' ) ); ?></div>
							</div>
							<div class="gp-stat-grid__item">
								<div class="gp-stat-grid__label"><?php esc_html_e( 'GenerateBlocks', 'utility-for-generatepress' ); ?></div>
								<div class="gp-stat-grid__value uf-mono"><?php echo $has_gb ? esc_html( GENERATEBLOCKS_VERSION ) : '–'; ?></div>
							</div>
							<div class="gp-stat-grid__item">
								<div class="gp-stat-grid__label"><?php esc_html_e( 'Runtime state', 'utility-for-generatepress' ); ?></div>
								<?php
								$rt_key    = self::get_runtime_state();
								$rt_labels = array(
									'exclusive_free' => __( 'Active (Free stack)', 'utility-for-generatepress' ),
									'halted_pro'     => __( 'Paused (Pro detected)', 'utility-for-generatepress' ),
									'missing_gb'     => __( 'Paused (GenerateBlocks missing)', 'utility-for-generatepress' ),
									'disabled'       => __( 'Disabled', 'utility-for-generatepress' ),
								);
								$rt_text   = isset( $rt_labels[ $rt_key ] ) ? $rt_labels[ $rt_key ] : $rt_key;
								?>
								<div class="gp-stat-grid__value"><span class="gp-status-line"><span class="gp-status-dot <?php echo self::is_active() ? '' : 'gp-status-dot--idle'; ?>"></span><?php echo esc_html( $rt_text ); ?></span></div>
							</div>
							<div class="gp-stat-grid__item">
								<div class="gp-stat-grid__label"><?php esc_html_e( 'Pro plugins', 'utility-for-generatepress' ); ?></div>
								<div class="gp-stat-grid__value <?php echo ( ! $has_gp_pro && ! $has_gb_pro ) ? 'is-muted' : ''; ?>"><?php echo ( $has_gp_pro || $has_gb_pro ) ? esc_html( implode( ', ', self::get_detected_pro_plugins() ) ) : esc_html__( 'None active', 'utility-for-generatepress' ); ?></div>
							</div>
						</div>
					</div>

					<div class="gp-surface">
						<div class="gp-table" style="--gp-table-columns: 140px 100px 1fr 120px; --gp-table-align: left;">
							<div class="gp-table__header">
								<span class="gp-section-label"><?php esc_html_e( 'Module', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-label"><?php esc_html_e( 'Group', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-label"><?php esc_html_e( 'Role', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-label"><?php esc_html_e( 'Status', 'utility-for-generatepress' ); ?></span>
							</div>
							<?php foreach ( $modules as $idx => $m ) : ?>
								<div class="gp-table-row <?php echo 0 === $idx ? 'gp-table-row--first' : ''; ?>">
									<div class="gp-table-row__title"><a href="<?php echo esc_url( $m['url'] ); ?>"><?php echo esc_html( $m['name'] ); ?></a></div>
									<div class="gp-table-row__cell"><?php echo esc_html( $m['group'] ); ?></div>
									<div class="gp-table-row__cell" style="white-space:normal;"><?php echo esc_html( $m['role'] ); ?></div>
									<div class="gp-table-row__cell"><span class="gp-status-line"><span class="gp-status-dot"></span><?php esc_html_e( 'Active', 'utility-for-generatepress' ); ?></span></div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface gp-surface--padded">
						<input type="hidden" name="action" value="utilfoge_import_foundry_bundle" />
						<?php wp_nonce_field( 'utilfoge_import_foundry_bundle' ); ?>
						<div class="gp-section-header gp-section-header--described">
							<div class="gp-section-header__text">
								<div class="gp-section-header__label"><span class="gp-section-label"><?php esc_html_e( 'Config-as-code bundle', 'utility-for-generatepress' ); ?></span></div>
								<p class="gp-section-header__description"><?php esc_html_e( 'Export or paste the complete Foundry JSON (Nuance, Lexicon, Archetype, Facet, Option Pages, Site Profile).', 'utility-for-generatepress' ); ?></p>
							</div>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_export_foundry_bundle' ), 'utilfoge_export_foundry_bundle' ) ); ?>" class="gp-button gp-button--small gp-button--quiet"><?php esc_html_e( 'Download JSON', 'utility-for-generatepress' ); ?></a>
						</div>
						<textarea name="foundry_bundle_json" rows="12" class="gp-text-area uf-mono" style="font-size:12px;"><?php echo esc_textarea( (string) wp_json_encode( $bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						<div style="margin-top:16px;">
							<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Import bundle', 'utility-for-generatepress' ); ?></button>
						</div>
					</form>
				</div>
			</main>
		</div>
		<?php
		UTILFOGE_Admin_UI::render_import_modal(
			'uf-foundry-import-modal',
			__( 'Import Foundry bundle', 'utility-for-generatepress' ),
			'utilfoge_import_foundry_bundle',
			'utilfoge_import_foundry_bundle',
			__( 'Upload or paste a Foundry Config-as-Code JSON bundle.', 'utility-for-generatepress' )
		);
	}
}
