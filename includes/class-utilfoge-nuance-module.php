<?php
/**
 * Utilfoge Nuance Module (Auto-Fallback when GenerateBlocks Pro is inactive).
 *
 * Hosts Config-as-Code `nuance.json` (:root Design Tokens, clamp() fluid typography,
 * spacing, global classes) and provides a real WP Admin UI (Style Book, Design Tokens,
 * Global Styles). Immediately yields/hides whenever `GENERATEBLOCKS_PRO_VERSION` is defined.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Nuance_Module {

	const OPTION_KEY = 'wpids_nuance_config';

	/**
	 * Whether this Nuance module should run.
	 * Respects `enable_foundry` and `Foundry Override` mode.
	 *
	 * @return bool
	 */
	public static function should_activate() {
		if ( class_exists( 'UTILFOGE_Foundry' ) ) {
			if ( ! UTILFOGE_Foundry::is_enabled() ) {
				return false;
			}
			if ( UTILFOGE_Foundry::is_override_mode() ) {
				return true;
			}
		}
		return ! defined( 'GENERATEBLOCKS_PRO_VERSION' );
	}

	/**
	 * Default starter Nuance constitution.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'colors'        => array(
				'--accent'   => '#2563eb',
				'--contrast' => '#111827',
				'--contrast-2' => '#374151',
				'--base'     => '#f9fafb',
				'--base-2'   => '#f3f4f6',
				'--base-3'   => '#ffffff',
			),
			'typography'    => array(
				'--font-sans' => 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
				'--fs-h1'     => 'clamp(2.25rem, 1.8rem + 2.2vw, 3.75rem)',
				'--fs-h2'     => 'clamp(1.75rem, 1.4rem + 1.5vw, 2.75rem)',
				'--fs-h3'     => 'clamp(1.25rem, 1.1rem + 0.8vw, 1.75rem)',
				'--fs-body'   => 'clamp(1rem, 0.96rem + 0.2vw, 1.0625rem)',
			),
			'spacing'       => array(
				'--section-pad-y' => 'clamp(3.5rem, 2.5rem + 4vw, 6.5rem)',
				'--container-max' => '1200px',
				'--container-pad' => '1.5rem',
				'--radius-md'     => '12px',
			),
			'global_styles' => array(
				'.section'           => 'padding-block: var(--section-pad-y);',
				'.container'         => 'width: min(100% - (var(--container-pad) * 2), var(--container-max)); margin-inline: auto;',
				'.wpids-btn-primary' => 'display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.85rem 1.5rem; border-radius: var(--radius-md); background: var(--accent); color: #ffffff; font-weight: 600; text-decoration: none;',
				'.wpids-card'        => 'background: var(--base-3); border: 1px solid #e5e7eb; border-radius: var(--radius-md); padding: 1.5rem;',
			),
			'nuance_hash'   => '',
			'updated_at'    => '',
		);
	}

	/**
	 * Load current Nuance config merged with defaults.
	 *
	 * @return array
	 */
	public static function get_config() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::get_defaults(), $saved );
	}

	/**
	 * Compute deterministic SHA-256 hash of a Nuance config payload.
	 *
	 * @param array $config Config array.
	 * @return string
	 */
	public static function compute_hash( $config ) {
		$normalized = array(
			'colors'        => isset( $config['colors'] ) && is_array( $config['colors'] ) ? $config['colors'] : array(),
			'typography'    => isset( $config['typography'] ) && is_array( $config['typography'] ) ? $config['typography'] : array(),
			'spacing'       => isset( $config['spacing'] ) && is_array( $config['spacing'] ) ? $config['spacing'] : array(),
			'global_styles' => isset( $config['global_styles'] ) && is_array( $config['global_styles'] ) ? $config['global_styles'] : array(),
		);
		ksort( $normalized['colors'] );
		ksort( $normalized['typography'] );
		ksort( $normalized['spacing'] );
		ksort( $normalized['global_styles'] );

		return 'sha256:' . hash( 'sha256', (string) wp_json_encode( $normalized ) );
	}

	/**
	 * Persist Nuance config and update its hash.
	 *
	 * @param array $incoming Incoming partial or full config.
	 * @return array Saved config.
	 */
	public static function save_config( $incoming ) {
		$current = self::get_config();
		$next    = array(
			'colors'        => self::sanitize_kv_map( $incoming['colors'] ?? $current['colors'], true ),
			'typography'    => self::sanitize_kv_map( $incoming['typography'] ?? $current['typography'], true ),
			'spacing'       => self::sanitize_kv_map( $incoming['spacing'] ?? $current['spacing'], true ),
			'global_styles' => self::sanitize_kv_map( $incoming['global_styles'] ?? $current['global_styles'], false ),
			'updated_at'    => gmdate( 'c' ),
		);
		$next['nuance_hash'] = self::compute_hash( $next );
		update_option( self::OPTION_KEY, $next, false );
		return $next;
	}

	/**
	 * Compile runtime CSS from saved Nuance config.
	 *
	 * @return string
	 */
	public static function build_css() {
		$cfg   = self::get_config();
		$lines = array();

		foreach ( array( 'colors', 'typography', 'spacing' ) as $group ) {
			if ( empty( $cfg[ $group ] ) || ! is_array( $cfg[ $group ] ) ) {
				continue;
			}
			foreach ( $cfg[ $group ] as $token => $val ) {
				$clean_token = 0 === strpos( $token, '--' ) ? $token : '--' . $token;
				$lines[]     = "\t" . $clean_token . ': ' . $val . ';';
			}
		}

		$css = '';
		if ( ! empty( $lines ) ) {
			$css .= ":root {\n" . implode( "\n", $lines ) . "\n}\n";
		}

		if ( ! empty( $cfg['global_styles'] ) && is_array( $cfg['global_styles'] ) ) {
			foreach ( $cfg['global_styles'] as $selector => $rules ) {
				$clean_selector = wp_strip_all_tags( $selector );
				$clean_rules    = wp_strip_all_tags( $rules );
				if ( '' !== $clean_selector && '' !== $clean_rules ) {
					$css .= $clean_selector . " { " . $clean_rules . " }\n";
				}
			}
		}

		return $css;
	}

	/**
	 * Register hooks.
	 */
	public function init() {
		if ( ! self::should_activate() ) {
			return;
		}

		// Admin submenu is registered under the top-level Foundry menu by UTILFOGE_Foundry.
		add_action( 'admin_post_utilfoge_save_nuance', array( $this, 'handle_admin_save' ) );
		add_action( 'wp_head', array( $this, 'output_inline_css' ), 25 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_css' ), 25 );
	}

	/**
	 * Enqueue common dashboard styles on the Style Book (Nuance) admin page.
	 *
	 * @param string $hook Current admin screen hook.
	 */
	public function enqueue_admin_styles( $hook ) {
		if ( 'appearance_page_utilfoge-nuance' !== $hook ) {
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
	 * Register Style Book (Nuance) submenu under Appearance.
	 */
	public function add_admin_page() {
		add_submenu_page(
			'themes.php',
			__( 'Style Book (Nuance)', 'utility-for-generatepress' ),
			__( 'Style Book (Nuance)', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-nuance',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Output inline CSS on frontend.
	 */
	public function output_inline_css() {
		$css = self::build_css();
		if ( '' !== $css ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized CSS declarations stored by admin.
			echo "<style id=\"utilfoge-nuance-css\">\n" . $css . "</style>\n";
		}
	}

	/**
	 * Enqueue Nuance CSS in Block Editor.
	 */
	public function enqueue_editor_css() {
		$css = self::build_css();
		if ( '' !== $css ) {
			wp_register_style( 'utilfoge-nuance-editor', false, array(), UTILFOGE_VERSION );
			wp_enqueue_style( 'utilfoge-nuance-editor' );
			wp_add_inline_style( 'utilfoge-nuance-editor', $css );
		}
	}

	/**
	 * Handle form POST from WP Admin Nuance page (supports visual Design Tokens,
	 * Global Styles row editors, and raw JSON tab).
	 */
	public function handle_admin_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_save_nuance_nonce' );

		$mode   = isset( $_POST['save_mode'] ) ? sanitize_key( wp_unslash( $_POST['save_mode'] ) ) : 'json';
		$tab    = isset( $_POST['return_tab'] ) ? sanitize_key( wp_unslash( $_POST['return_tab'] ) ) : 'stylebook';
		$status = 'invalid';

		if ( 'tokens' === $mode ) {
			$current = self::get_config();
			$colors  = self::parse_key_value_rows(
				isset( $_POST['color_keys'] ) ? wp_unslash( $_POST['color_keys'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				isset( $_POST['color_vals'] ) ? wp_unslash( $_POST['color_vals'] ) : array()  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			);
			$typo = self::parse_key_value_rows(
				isset( $_POST['typo_keys'] ) ? wp_unslash( $_POST['typo_keys'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				isset( $_POST['typo_vals'] ) ? wp_unslash( $_POST['typo_vals'] ) : array()  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			);
			$spacing = self::parse_key_value_rows(
				isset( $_POST['spacing_keys'] ) ? wp_unslash( $_POST['spacing_keys'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				isset( $_POST['spacing_vals'] ) ? wp_unslash( $_POST['spacing_vals'] ) : array()  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			);
			self::save_config(
				array(
					'colors'        => ! empty( $colors ) ? $colors : $current['colors'],
					'typography'    => ! empty( $typo ) ? $typo : $current['typography'],
					'spacing'       => ! empty( $spacing ) ? $spacing : $current['spacing'],
					'global_styles' => $current['global_styles'],
				)
			);
			$status = 'saved';
		} elseif ( 'global_styles' === $mode ) {
			$current = self::get_config();
			$styles  = self::parse_key_value_rows(
				isset( $_POST['gs_selectors'] ) ? wp_unslash( $_POST['gs_selectors'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				isset( $_POST['gs_rules'] ) ? wp_unslash( $_POST['gs_rules'] ) : array()          // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			);
			self::save_config(
				array(
					'colors'        => $current['colors'],
					'typography'    => $current['typography'],
					'spacing'       => $current['spacing'],
					'global_styles' => $styles,
				)
			);
			$status = 'saved';
		} else {
			$raw_json = isset( $_POST['nuance_json'] ) ? wp_unslash( $_POST['nuance_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$decoded  = json_decode( (string) $raw_json, true );
			if ( is_array( $decoded ) ) {
				self::save_config( $decoded );
				$status = 'saved';
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'           => $tab,
					'nuance_status' => $status,
				),
				admin_url( 'admin.php?page=utilfoge-nuance' )
			)
		);
		exit;
	}

	/**
	 * Pair parallel key/value arrays submitted from visual row editors.
	 *
	 * @param mixed $keys Key array.
	 * @param mixed $vals Value array.
	 * @return array
	 */
	private static function parse_key_value_rows( $keys, $vals ) {
		if ( ! is_array( $keys ) || ! is_array( $vals ) ) {
			return array();
		}
		$out = array();
		foreach ( $keys as $idx => $raw_k ) {
			$k = trim( sanitize_text_field( (string) $raw_k ) );
			$v = isset( $vals[ $idx ] ) ? trim( wp_strip_all_tags( (string) $vals[ $idx ] ) ) : '';
			if ( '' !== $k && '' !== $v ) {
				$out[ $k ] = $v;
			}
		}
		return $out;
	}

	/**
	 * Render WP Admin Style Book, Design Tokens, Global Styles, and JSON UI.
	 */
	public function render_admin_page() {
		$config      = self::get_config();
		$tab         = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'stylebook'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status      = isset( $_GET['nuance_status'] ) ? sanitize_key( wp_unslash( $_GET['nuance_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nuance_hash = $config['nuance_hash'] ?: self::compute_hash( $config );
		?>
		<div class="utilfoge-dashboard-header">
			<div class="utilfoge-dashboard-header__title">
				<h1>
					<?php echo UTILFOGE_Core::get_brand_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?>
					<?php esc_html_e( 'Nuance', 'utility-for-generatepress' ); ?>
				</h1>
			</div>
			<div class="utilfoge-dashboard-header__nav">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=stylebook' ) ); ?>" class="<?php echo 'stylebook' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Style Book', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=tokens' ) ); ?>" class="<?php echo 'tokens' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Design Tokens', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=global_styles' ) ); ?>" class="<?php echo 'global_styles' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Global Styles', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=json' ) ); ?>" class="<?php echo 'json' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'JSON', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-foundry' ) ); ?>"><?php esc_html_e( '← Foundry', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>

		<div class="wrap" style="margin-top:0;">
			<div class="utilfoge-dashboard-content">
				<div class="utilfoge-notice-warning">
					<p>
						<?php esc_html_e( 'Active automatically because GenerateBlocks Pro is not detected. Activating GB Pro will yield this module seamlessly without conflicts.', 'utility-for-generatepress' ); ?>
						<strong><?php esc_html_e( 'Hash:', 'utility-for-generatepress' ); ?></strong> <code><?php echo esc_html( $nuance_hash ); ?></code>
					</p>
				</div>

				<?php if ( 'saved' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Nuance configuration saved and compiled.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Invalid payload. Nothing was changed.', 'utility-for-generatepress' ); ?></p></div>
				<?php endif; ?>

				<?php if ( 'tokens' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
						<input type="hidden" name="action" value="utilfoge_save_nuance" />
						<input type="hidden" name="save_mode" value="tokens" />
						<input type="hidden" name="return_tab" value="tokens" />
						<?php wp_nonce_field( 'utilfoge_save_nuance_nonce' ); ?>

						<h2><?php esc_html_e( 'Color Tokens (:root)', 'utility-for-generatepress' ); ?></h2>
						<table class="widefat striped" id="uf-colors-table" style="margin-bottom:16px;">
							<thead><tr><th><?php esc_html_e( 'Token Name', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Value', 'utility-for-generatepress' ); ?></th><th style="width:90px;"><?php esc_html_e( 'Preview', 'utility-for-generatepress' ); ?></th><th style="width:80px;"></th></tr></thead>
							<tbody>
								<?php foreach ( $config['colors'] as $var => $val ) : ?>
									<tr>
										<td><input type="text" name="color_keys[]" value="<?php echo esc_attr( $var ); ?>" class="regular-text" style="font-family:monospace;" /></td>
										<td><input type="text" name="color_vals[]" value="<?php echo esc_attr( $val ); ?>" class="regular-text uf-color-text" style="font-family:monospace;" /></td>
										<td><input type="color" value="<?php echo esc_attr( preg_match( '/^#[0-9a-fA-F]{6}$/', $val ) ? $val : '#2563eb' ); ?>" oninput="this.closest('tr').querySelector('.uf-color-text').value=this.value;" /></td>
										<td><button type="button" class="components-button is-secondary" onclick="this.closest('tr').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p><button type="button" class="components-button is-secondary" onclick="ufAddRow('uf-colors-table','color_keys[]','color_vals[]','--brand-new','#2563eb',true)"><?php esc_html_e( '+ Add Color Token', 'utility-for-generatepress' ); ?></button></p>

						<h2 style="margin-top:24px;"><?php esc_html_e( 'Typography Tokens (Fluid clamp() & Font Families)', 'utility-for-generatepress' ); ?></h2>
						<table class="widefat striped" id="uf-typo-table" style="margin-bottom:16px;">
							<thead><tr><th><?php esc_html_e( 'Token Name', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Value', 'utility-for-generatepress' ); ?></th><th style="width:80px;"></th></tr></thead>
							<tbody>
								<?php foreach ( $config['typography'] as $var => $val ) : ?>
									<tr>
										<td><input type="text" name="typo_keys[]" value="<?php echo esc_attr( $var ); ?>" class="regular-text" style="font-family:monospace;" /></td>
										<td><input type="text" name="typo_vals[]" value="<?php echo esc_attr( $val ); ?>" class="large-text" style="font-family:monospace;" /></td>
										<td><button type="button" class="components-button is-secondary" onclick="this.closest('tr').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p><button type="button" class="components-button is-secondary" onclick="ufAddRow('uf-typo-table','typo_keys[]','typo_vals[]','--fs-h4','clamp(1.125rem, 1rem + 0.5vw, 1.375rem)',false)"><?php esc_html_e( '+ Add Typography Token', 'utility-for-generatepress' ); ?></button></p>

						<h2 style="margin-top:24px;"><?php esc_html_e( 'Spacing & Radius Tokens', 'utility-for-generatepress' ); ?></h2>
						<table class="widefat striped" id="uf-spacing-table" style="margin-bottom:16px;">
							<thead><tr><th><?php esc_html_e( 'Token Name', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Value', 'utility-for-generatepress' ); ?></th><th style="width:80px;"></th></tr></thead>
							<tbody>
								<?php foreach ( $config['spacing'] as $var => $val ) : ?>
									<tr>
										<td><input type="text" name="spacing_keys[]" value="<?php echo esc_attr( $var ); ?>" class="regular-text" style="font-family:monospace;" /></td>
										<td><input type="text" name="spacing_vals[]" value="<?php echo esc_attr( $val ); ?>" class="large-text" style="font-family:monospace;" /></td>
										<td><button type="button" class="components-button is-secondary" onclick="this.closest('tr').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p><button type="button" class="components-button is-secondary" onclick="ufAddRow('uf-spacing-table','spacing_keys[]','spacing_vals[]','--radius-lg','16px',false)"><?php esc_html_e( '+ Add Spacing Token', 'utility-for-generatepress' ); ?></button></p>

						<div class="utilfoge-form-footer">
							<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Design Tokens', 'utility-for-generatepress' ); ?></button>
						</div>
					</form>

				<?php elseif ( 'global_styles' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
						<input type="hidden" name="action" value="utilfoge_save_nuance" />
						<input type="hidden" name="save_mode" value="global_styles" />
						<input type="hidden" name="return_tab" value="global_styles" />
						<?php wp_nonce_field( 'utilfoge_save_nuance_nonce' ); ?>

						<h2><?php esc_html_e( 'Global Styles (Frontend & Block Editor)', 'utility-for-generatepress' ); ?></h2>
						<table class="widefat striped" id="uf-gs-table" style="margin-bottom:16px;">
							<thead><tr><th style="width:240px;"><?php esc_html_e( 'Selector', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'CSS Declarations', 'utility-for-generatepress' ); ?></th><th style="width:80px;"></th></tr></thead>
							<tbody>
								<?php foreach ( $config['global_styles'] as $selector => $rules ) : ?>
									<tr>
										<td><input type="text" name="gs_selectors[]" value="<?php echo esc_attr( $selector ); ?>" style="width:100%;font-family:monospace;" /></td>
										<td><input type="text" name="gs_rules[]" value="<?php echo esc_attr( $rules ); ?>" style="width:100%;font-family:monospace;" /></td>
										<td><button type="button" class="components-button is-secondary" onclick="this.closest('tr').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p><button type="button" class="components-button is-secondary" onclick="ufAddRow('uf-gs-table','gs_selectors[]','gs_rules[]','.wpids-badge','display:inline-block;padding:0.25rem 0.75rem;border-radius:999px;background:var(--base-2);',false)"><?php esc_html_e( '+ Add Global Class', 'utility-for-generatepress' ); ?></button></p>

						<div class="utilfoge-form-footer">
							<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Global Styles', 'utility-for-generatepress' ); ?></button>
						</div>
					</form>

				<?php elseif ( 'json' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
						<input type="hidden" name="action" value="utilfoge_save_nuance" />
						<input type="hidden" name="save_mode" value="json" />
						<input type="hidden" name="return_tab" value="json" />
						<?php wp_nonce_field( 'utilfoge_save_nuance_nonce' ); ?>
						<h2><?php esc_html_e( 'Config-as-Code JSON (nuance.json)', 'utility-for-generatepress' ); ?></h2>
						<textarea name="nuance_json" rows="20"><?php echo esc_textarea( (string) wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						<div class="utilfoge-form-footer">
							<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Nuance JSON', 'utility-for-generatepress' ); ?></button>
						</div>
					</form>

				<?php else : ?>
					<style><?php echo self::build_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></style>
					<div style="display:grid;gap:20px;">
						<div class="wpids-card">
							<h3 style="margin-top:0;"><?php esc_html_e( 'Color Tokens', 'utility-for-generatepress' ); ?></h3>
							<div style="display:flex;flex-wrap:wrap;gap:12px;">
								<?php foreach ( $config['colors'] as $var => $hex ) : ?>
									<div style="min-width:120px;">
										<div style="height:48px;border-radius:8px;border:1px solid #d1d5db;background:<?php echo esc_attr( $hex ); ?>;"></div>
										<div style="font-family:monospace;font-size:12px;margin-top:4px;"><?php echo esc_html( $var ); ?></div>
										<div style="font-size:11px;color:#6b7280;"><?php echo esc_html( $hex ); ?></div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="wpids-card">
							<h3 style="margin-top:0;"><?php esc_html_e( 'Fluid Typography & Components', 'utility-for-generatepress' ); ?></h3>
							<div style="font-size:var(--fs-h1);font-weight:700;line-height:1.1;color:var(--contrast);">Heading H1 Preview</div>
							<div style="font-size:var(--fs-h2);font-weight:600;line-height:1.2;margin-top:8px;color:var(--contrast);">Heading H2 Preview</div>
							<div style="font-size:var(--fs-h3);font-weight:600;line-height:1.3;margin-top:6px;color:var(--contrast);">Heading H3 Preview</div>
							<p style="font-size:var(--fs-body);color:var(--contrast-2);max-width:60ch;">Body text preview using fluid clamp() tokens served directly by UTILFOGE_Nuance_Module.</p>
							<a href="#preview" class="wpids-btn-primary" onclick="return false;">Primary Action Button</a>
						</div>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<script>
		function ufAddRow(tableId, keyName, valName, keyPh, valPh, withColor) {
			var tbody = document.querySelector('#' + tableId + ' tbody');
			if (!tbody) return;
			var tr = document.createElement('tr');
			var colorCol = withColor ? '<td><input type="color" value="' + valPh + '" oninput="this.closest(\'tr\').querySelector(\'.uf-color-text\').value=this.value;" /></td>' : '';
			var valClass = withColor ? 'regular-text uf-color-text' : 'large-text';
			tr.innerHTML = '<td><input type="text" name="' + keyName + '" placeholder="' + keyPh + '" style="width:100%;font-family:monospace;" /></td>'
				+ '<td><input type="text" name="' + valName + '" placeholder="' + valPh + '" class="' + valClass + '" style="width:100%;font-family:monospace;" /></td>'
				+ colorCol
				+ '<td><button type="button" class="components-button is-secondary" onclick="this.closest(\'tr\').remove();">Remove</button></td>';
			tbody.appendChild(tr);
		}
		</script>
		<?php
	}

	/**
	 * Sanitize key-value CSS map.
	 *
	 * @param mixed $map    Raw associative array.
	 * @param bool  $is_var Whether keys must be CSS custom properties.
	 * @return array
	 */
	private static function sanitize_kv_map( $map, $is_var = false ) {
		if ( ! is_array( $map ) ) {
			return array();
		}
		$clean = array();
		foreach ( $map as $k => $v ) {
			$key = sanitize_text_field( (string) $k );
			$val = trim( wp_strip_all_tags( (string) $v ) );
			if ( '' === $key || '' === $val ) {
				continue;
			}
			if ( $is_var && 0 !== strpos( $key, '--' ) ) {
				$key = '--' . sanitize_key( $key );
			}
			$clean[ $key ] = $val;
		}
		return $clean;
	}
}
