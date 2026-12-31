<?php
/**
 * Core Class of the UTILFOGE Utility Plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Core {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->load_dependencies();
	}

	/**
	 * Load the required dependencies for this plugin.
	 */
	private function load_dependencies() {
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-color-math.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-color-module.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-gradient-module.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-typography.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-dark-mode.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-export-import.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-customizer-sync.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-snapshot.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-admin-ui.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-foundry.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-lexicon-module.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-font-library.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-mandate-module.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-clause-module.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-aperture-module.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-hook-module.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-gb-compiler.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-nuance-module.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-content-model.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-bridge.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-abilities-mcp.php';
		require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-settings.php';
	}

	/**
	 * Return the clean inline Utilfoge brand SVG icon.
	 * Uses `currentColor` by default so it inherits surrounding header/menu text color.
	 *
	 * @param string $fill Fill color ('currentColor' or hex/named color).
	 * @param string $class Optional CSS class.
	 * @return string SVG markup.
	 */
	public static function get_brand_icon_svg( $fill = 'currentColor', $class = 'utilfoge-brand-icon' ) {
		$safe_fill  = esc_attr( $fill );
		$safe_class = esc_attr( $class );
		return '<svg class="' . $safe_class . '" aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 3334 3334" xmlns="http://www.w3.org/2000/svg" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2;">'
			. '<g fill="' . $safe_fill . '">'
			. '<path d="M2021.839,1345.509c-48.783,48.783 -127.994,48.783 -176.777,-0c-48.783,-48.783 -48.783,-127.994 -0,-176.777l446.639,-446.639c48.783,-48.783 127.994,-48.783 176.777,-0c48.783,48.783 48.783,127.994 0,176.777l-446.639,446.639Z"/>'
			. '<path d="M905.242,2462.105c-48.783,48.783 -127.994,48.783 -176.777,-0c-48.783,-48.783 -48.783,-127.994 0,-176.777l446.639,-446.639c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 -0,176.777l-446.639,446.639Z"/>'
			. '<path d="M1463.54,3020.404c-48.783,48.783 -127.994,48.783 -176.777,-0c-48.783,-48.783 -48.783,-127.994 0,-176.777l669.958,-669.958c48.783,-48.783 127.994,-48.783 176.777,-0c48.783,48.783 48.783,127.994 -0,176.777l-669.958,669.958Z"/>'
			. '<path d="M2580.137,1903.807c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777l446.639,-446.639c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 -0,176.777l-446.639,446.639Z"/>'
			. '<path d="M1956.722,1727.031c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 -0,176.777c-79.548,79.548 -69.074,199.013 -1.589,268.248c90.784,82.468 202.507,70.558 271.451,1.614c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 0,176.777c-157.444,157.444 -413.294,194.652 -621.713,1.703l-1.703,-1.703c-159.161,-159.161 -185.265,-438.15 0,-623.415Z"/>'
			. '<path d="M1743.648,174.041c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 -0,176.777l-669.958,669.958c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777l669.958,-669.958Z"/>'
			. '<path d="M180.413,1467.414c-48.783,-48.783 -48.783,-127.994 0,-176.777c48.783,-48.783 127.994,-48.783 176.777,0l446.639,446.639c48.783,48.783 48.783,127.994 -0,176.777c-48.783,48.783 -127.994,48.783 -176.777,-0l-446.639,-446.639Z"/>'
			. '<path d="M627.051,1290.637c48.783,-48.783 127.994,-48.783 176.777,-0c48.783,48.783 48.783,127.994 0,176.777l-446.639,446.639c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777l446.639,-446.639Z"/>'
			. '<path d="M803.828,1020.775c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777c185.265,-185.265 464.254,-159.161 625.118,1.703l1.636,1.767c191.314,206.652 154.105,462.502 -3.338,619.946c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777c68.953,-68.953 80.857,-180.696 -1.674,-271.515c-69.165,-67.42 -188.636,-77.898 -268.188,1.653Z"/>'
			. '<path d="M1454.253,1624.658c-48.783,-48.783 -48.783,-127.994 -0,-176.777c48.783,-48.783 127.994,-48.783 176.777,0l111.66,111.66c48.783,48.783 48.783,127.994 -0,176.777c-48.783,48.783 -127.994,48.783 -176.777,-0l-111.66,-111.66Z"/>'
			. '</g>'
			. '</svg>';
	}

	/**
	 * Return a monochrome base64 SVG data URI for WP Admin top-level menu icon.
	 * WordPress automatically tints `fill="black"` SVG icons to match default menu states.
	 *
	 * @return string
	 */
	public static function get_menu_icon_data_uri() {
		$svg = self::get_brand_icon_svg( '#000000', '' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Used as CSS mask-image data URI so WP Admin tints icon natively with zero black flash.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * Run the plugin logic.
	 */
	public function run() {
		$settings = new UTILFOGE_Settings();
		$settings->init();

		$options = get_option( 'utilfoge_utility_options', array() );
		// 1. Color Management (import, expansion, harmony variants)
		$is_color_management = isset( $options['enable_color_manager'] ) ? $options['enable_color_manager'] : true;
		if ( $is_color_management ) {
			$color_module = new UTILFOGE_Color_Module();
			$color_module->init();
		}

		// 2. Gradient Palette (independent: theme.json native + utility classes)
		$is_gradient_palette = isset( $options['enable_gradient_palette'] ) ? $options['enable_gradient_palette'] : true;
		if ( $is_gradient_palette ) {
			$gradient_module = new UTILFOGE_Gradient_Module();
			$gradient_module->init();
		}

		// 2. Fluid Typography
		$is_typography = isset( $options['enable_typography'] ) ? $options['enable_typography'] : true;
		if ( $is_typography ) {
			$typography = new UTILFOGE_Typography();
			$typography->init();
		}

		// 3. Dark Mode
		$is_dark_mode = isset( $options['enable_dark_mode'] ) ? $options['enable_dark_mode'] : true;
		if ( $is_dark_mode ) {
			$dark_mode = new UTILFOGE_Dark_Mode();
			$dark_mode->init();
		}

		// 4. Customizer Sync: legacy Editor CSS sync is handled via enqueue_editor_assets() below;
		// Design Tokens sync (GenerateBlocks Pro) is handled by UTILFOGE_Customizer_Sync.
		$is_customizer_sync = isset( $options['enable_editor_sync'] ) ? $options['enable_editor_sync'] : true;
		if ( $is_customizer_sync ) {
			$customizer_sync = new UTILFOGE_Customizer_Sync();
			$customizer_sync->init();
		}

		// 5. Export Import
		$is_export_import = isset( $options['enable_export_import'] ) ? $options['enable_export_import'] : true;
		if ( $is_export_import ) {
			$export_import = new UTILFOGE_Export_Import();
			$export_import->init();
		}

		// 6. Foundry Framework (Design: Nuance, Lexicon | Build: Inlay, Aperture, Clause | Data: Archetype, Facet | Settings)
		$admin_ui = new UTILFOGE_Admin_UI();
		$admin_ui->init();

		$foundry = new UTILFOGE_Foundry();
		$foundry->init();

		$lexicon_module = new UTILFOGE_Lexicon_Module();
		$lexicon_module->init();

		$font_library = new UTILFOGE_Font_Library();
		$font_library->init();

		$mandate_module = new UTILFOGE_Mandate_Module();
		$mandate_module->init();

		$clause_module = new UTILFOGE_Clause_Module();
		$clause_module->init();

		$aperture_module = new UTILFOGE_Aperture_Module();
		$aperture_module->init();

		// Foundry Framework (exclusive free-stack mode: halts cleanly if GP Premium or GB Pro is active).
		$hook_module = new UTILFOGE_Hook_Module();
		$hook_module->init();

		$nuance_module = new UTILFOGE_Nuance_Module();
		$nuance_module->init();

		// 7. Selective Content Model (Archetype CPT/Taxonomy JSON, Facet Fields, Option Pages, Field Bridge)
		$content_model = new UTILFOGE_Content_Model();
		$content_model->init();

		// 8. Connectivity & AI: Relay Bridge & Relay MCP (independent of Foundry and of each other)
		$is_bridge = isset( $options['enable_wpids_bridge'] ) ? (bool) $options['enable_wpids_bridge'] : true;
		if ( $is_bridge ) {
			$bridge = new UTILFOGE_Bridge();
			$bridge->init();
		}

		$is_mcp = isset( $options['enable_mcp_server'] ) ? (bool) $options['enable_mcp_server'] : true;
		if ( $is_mcp ) {
			$mcp = new UTILFOGE_Abilities_MCP();
			$mcp->init();
		}

		// Enqueue global assets
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'customize_controls_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_editor_assets' ) );

		// Always register the Utility panel in Customizer (independent of modules)
		add_action( 'customize_register', array( $this, 'register_customizer_panel' ), 990 );

		// Add Settings link in Plugins list
		add_filter( 'plugin_action_links_' . plugin_basename( UTILFOGE_FILE ), array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Build a cache-busting asset version string using filemtime() so Cloudflare/browser
	 * caches automatically invalidate on every deploy without bumping UTILFOGE_VERSION.
	 *
	 * @param string $rel_path Relative path inside plugin directory (e.g. 'assets/js/foo.js').
	 * @return string
	 */
	public static function asset_version( $rel_path ) {
		$abs = UTILFOGE_PLUGIN_DIR . ltrim( (string) $rel_path, '/' );
		return file_exists( $abs ) ? UTILFOGE_VERSION . '.' . filemtime( $abs ) : UTILFOGE_VERSION;
	}

	/**
	 * Enqueue Admin & Customizer Assets.
	 */
	public function enqueue_admin_assets( $hook = '' ) {
		$is_customizer = is_customize_preview() || did_action( 'customize_controls_enqueue_scripts' ) || ( function_exists( 'is_customize_preview' ) && is_customize_preview() );

		$our_hooks = array(
			'appearance_page_utilfoge-utility',
			'appearance_page_utilfoge-parcel',
			'appearance_page_utilfoge-relay',
		);

		// Only load on our settings pages or inside Customizer panel to prevent breaking other GP dashboards
		if ( ! in_array( $hook, $our_hooks, true ) && ! $is_customizer ) {
			return;
		}

		wp_enqueue_style(
			'utilfoge-admin-common',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-admin-common.css',
			array(),
			self::asset_version( 'assets/css/utilfoge-admin-common.css' )
		);
	}

	/**
	 * Always register the Utilfoge Panel in Customizer.
	 * This ensures the panel appears regardless of which modules are active.
	 */
	public function register_customizer_panel( $wp_customize ) {
		$wp_customize->add_panel(
			'utilfoge_utility_panel',
			array(
				'title'    => __( 'Utilfoge', 'utility-for-generatepress' ),
				'priority' => 30,
			)
		);
	}

	/**
	 * Add Configure link to the Plugins list page.
	 */
	public function add_plugin_action_links( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'themes.php?page=utilfoge-utility' ) ) . '">' . esc_html__( 'Configure', 'utility-for-generatepress' ) . '</a>';
		$links[] = $settings_link; // Append to the right of Deactivate
		return $links;
	}

	/**
	 * Enqueue Frontend Assets.
	 */
	public function enqueue_frontend_assets() {
		wp_enqueue_style(
			'utilfoge-utility-frontend',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-frontend.css',
			array(),
			self::asset_version( 'assets/css/utilfoge-frontend.css' ),
			'all'
		);

		wp_enqueue_script(
			'utilfoge-utility-frontend-js',
			UTILFOGE_PLUGIN_URL . 'assets/js/utilfoge-frontend.js',
			array(),
			self::asset_version( 'assets/js/utilfoge-frontend.js' ),
			true // in footer
		);
	}

	/**
	 * Enqueue Editor Assets inside WP 6.7+/7.2+ Block Editor `editor-canvas` iframe.
	 */
	public function enqueue_editor_assets() {
		if ( ! is_admin() ) {
			return;
		}
		wp_enqueue_style(
			'utilfoge-utility-editor',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-editor.css',
			array(),
			self::asset_version( 'assets/css/utilfoge-editor.css' ),
			'all'
		);

		$options = get_option( 'utilfoge_utility_options', array() );
		$is_editor_sync = isset( $options['enable_editor_sync'] ) ? $options['enable_editor_sync'] : true;

		if ( $is_editor_sync ) {
			// 1. Sync Child Theme / Active Theme Stylesheet to Editor
			$theme = wp_get_theme();
			wp_enqueue_style(
				'utilfoge-theme-style-sync',
				get_stylesheet_uri(),
				array(),
				$theme->get('Version')
			);

			// 2. Sync Customizer "Additional CSS" to Editor
			$custom_css = wp_get_custom_css();
			if ( ! empty( $custom_css ) ) {
				wp_add_inline_style( 'utilfoge-utility-editor', $custom_css );
			}
		}

		// 3. Always inject CSS variables to editor (regardless of editor-sync toggle)
		// This makes var(--slug) work in GenerateBlocks for gradients and variant colors
		$css_vars = $this->build_css_variables_string();
		if ( ! empty( $css_vars ) ) {
			wp_add_inline_style( 'utilfoge-utility-editor', $css_vars );
		}

		// 4. Inject gradient utility classes to editor (enables .has-[slug]-gradient-text live preview)
		$gradient_utils = UTILFOGE_Gradient_Module::build_utility_css( 'editor' );
		if ( ! empty( $gradient_utils ) ) {
			wp_add_inline_style( 'utilfoge-utility-editor', $gradient_utils );
		}
	}

	/**
	 * Build the full :root CSS variable string for expanded colors and gradients.
	 * Used by both the block editor and frontend head injection.
	 */
	public function build_css_variables_string() {
		$lines = array();

		// Expanded color variants (--slug-10, --slug-50, etc.)
		$expanded = get_option( 'utilfoge_expanded_colors', array() );
		if ( is_array( $expanded ) ) {
			foreach ( $expanded as $set ) {
				if ( empty( $set['variables'] ) ) continue;
				foreach ( $set['variables'] as $var => $hex ) {
					$lines[] = "\t" . esc_html( $var ) . ': ' . esc_attr( $hex ) . ';';
				}
			}
		}

		// Gradient variables
		$gradients = get_option( 'utilfoge_gradient_variables', array() );
		if ( is_array( $gradients ) ) {
			foreach ( $gradients as $g ) {
				$slug = $g['slug'] ?? '';
				if ( empty( $slug ) || empty( $g['stops'] ) ) continue;
				$css_val = UTILFOGE_Gradient_Module::build_gradient_css( $g );
				if ( $css_val ) {
					$lines[] = "\t--" . esc_html( $slug ) . ": " . esc_attr( $css_val ) . ';';
				}
			}
		}

		if ( empty( $lines ) ) return '';

		return ":root {\n" . implode( "\n", $lines ) . "\n}";
	}
}
