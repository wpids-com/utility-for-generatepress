<?php
/**
 * Plugin Name:       Utilfoge - Utility for GeneratePress
 * Plugin URI:        https://wpids.com/utility-for-generatepress
 * Description:       Class-First Developer Framework & AI Companion for GeneratePress + GenerateBlocks: Chroma, Luster, Cadence, Dusk, Align, Parcel, Foundry (Nuance, Lexicon, Inlay, Archetype, Facet), and Relay Bridge/MCP.
 * Version:           1.2.0-beta.1
 * Author:            WPIDS
 * Author URI:        https://wpids.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       utility-for-generatepress
 * Domain Path:       /languages
 * Requires at least: 6.7
 * Requires PHP:      7.4
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UTILFOGE_VERSION', '1.2.0-beta.1' );
define( 'UTILFOGE_FILE', __FILE__ );
define( 'UTILFOGE_PLUGIN_DIR', plugin_dir_path( UTILFOGE_FILE ) );
define( 'UTILFOGE_PLUGIN_URL', plugin_dir_url( UTILFOGE_FILE ) );

/**
 * Load Core Class
 */
require_once UTILFOGE_PLUGIN_DIR . 'includes/class-utilfoge-core.php';

/**
 * Whether GeneratePress (parent or child theme) is currently active.
 *
 * @return bool
 */
function utilfoge_is_generatepress_active() {
	$theme = wp_get_theme();
	return ( 'GeneratePress' === $theme->get( 'Name' ) || 'generatepress' === $theme->get_template() );
}

/**
 * Prevent activation when GeneratePress theme is not active (Option B layered guard).
 */
function utilfoge_activate_plugin() {
	if ( utilfoge_is_generatepress_active() ) {
		return;
	}

	if ( ! function_exists( 'deactivate_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	deactivate_plugins( plugin_basename( UTILFOGE_FILE ) );

	wp_die(
		esc_html__( 'Utilfoge - Utility for GeneratePress requires the GeneratePress theme (parent or child) to be active before activation.', 'utility-for-generatepress' ),
		esc_html__( 'Plugin activation blocked', 'utility-for-generatepress' ),
		array( 'back_link' => true )
	);
}
register_activation_hook( UTILFOGE_FILE, 'utilfoge_activate_plugin' );

/**
 * Initialize the plugin.
 */
function utilfoge_init() {
	if ( ! utilfoge_is_generatepress_active() ) {
		add_action( 'admin_notices', 'utilfoge_gp_missing_notice' );
		return;
	}

	$plugin = new UTILFOGE_Core();
	$plugin->run();
}
add_action( 'plugins_loaded', 'utilfoge_init' );

/**
 * Show notice if GeneratePress is missing
 */
function utilfoge_gp_missing_notice() {
	$theme_slug = 'generatepress';
	$theme      = wp_get_theme( $theme_slug );

	if ( $theme->exists() ) {
		$url   = wp_nonce_url( admin_url( 'themes.php?action=activate&stylesheet=' . $theme_slug ), 'switch-theme_' . $theme_slug );
		$label = esc_html__( 'Activate now.', 'utility-for-generatepress' );
	} else {
		$url   = admin_url( 'theme-install.php?theme=' . $theme_slug );
		$label = esc_html__( 'Install now.', 'utility-for-generatepress' );
	}
	?>
	<div class="notice notice-warning is-dismissible">
		<p>
			<?php
			$message = sprintf(
				/* translators: 1: Activation URL, 2: Link Label */
				esc_html__( 'Utilfoge - Utility for GeneratePress requires GeneratePress to be your active theme. <a href="%1$s">%2$s</a>', 'utility-for-generatepress' ),
				esc_url( $url ),
				$label
			);
			echo wp_kses( $message, array( 'a' => array( 'href' => array() ) ) );
			?>
		</p>
	</div>
	<?php
}
