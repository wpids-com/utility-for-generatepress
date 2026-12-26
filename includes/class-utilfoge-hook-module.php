<?php
/**
 * Utilfoge Inlay Module (Auto-Fallback when GP Premium is inactive).
 *
 * Provides Gutenberg-powered Header, Footer, Top Bar, After Content,
 * HTML/CSS/JS hooks (zero eval()) with GeneratePress Elements-style
 * Display Rules inside the wide bottom Meta Box:
 * - Location (Include rules, repeatable)
 * - Exclude rules (repeatable)
 * - Users (All, Logged In, Logged Out, specific WP roles)
 * - Language (Polylang / WPML auto-detected or manual locale code)
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Hook_Module {

	const POST_TYPE = 'utilfoge_hook';

	/**
	 * Whether this Inlay module should run.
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
		return ! defined( 'GP_PREMIUM_VERSION' );
	}

	/**
	 * Supported official GeneratePress hooks.
	 *
	 * @return array
	 */
	public static function get_supported_hooks() {
		return array(
			'wp_head'                 => __( 'Head (wp_head)', 'utility-for-generatepress' ),
			'generate_before_header'  => __( 'Before Header', 'utility-for-generatepress' ),
			'generate_header'         => __( 'Site Header (replaces default)', 'utility-for-generatepress' ),
			'generate_after_header'   => __( 'After Header / Top Bar', 'utility-for-generatepress' ),
			'generate_before_content' => __( 'Before Content', 'utility-for-generatepress' ),
			'generate_after_content'  => __( 'After Content', 'utility-for-generatepress' ),
			'generate_before_footer'  => __( 'Before Footer', 'utility-for-generatepress' ),
			'generate_footer'         => __( 'Site Footer (replaces default)', 'utility-for-generatepress' ),
			'generate_after_footer'   => __( 'After Footer', 'utility-for-generatepress' ),
		);
	}

	/**
	 * Build available Display Rule location options including public CPTs.
	 *
	 * @return array<string, string>
	 */
	public static function get_location_choices() {
		$choices = array(
			'entire_site' => __( 'Entire Site', 'utility-for-generatepress' ),
			'front_page'  => __( 'Front Page', 'utility-for-generatepress' ),
			'pages'       => __( 'All Pages', 'utility-for-generatepress' ),
			'posts'       => __( 'Single Posts', 'utility-for-generatepress' ),
			'archive'     => __( 'Archives / Blog', 'utility-for-generatepress' ),
			'search'      => __( 'Search Results', 'utility-for-generatepress' ),
			'404'         => __( '404 Page', 'utility-for-generatepress' ),
			'specific_ids' => __( 'Specific Post/Page IDs', 'utility-for-generatepress' ),
		);

		$public_cpts = get_post_types(
			array(
				'public'   => true,
				'_builtin' => false,
			),
			'objects'
		);

		foreach ( $public_cpts as $cpt_slug => $cpt_obj ) {
			$choices[ 'singular_' . $cpt_slug ] = sprintf(
				/* translators: %s: post type singular label */
				__( 'Single: %s', 'utility-for-generatepress' ),
				$cpt_obj->labels->singular_name
			);
			$choices[ 'archive_' . $cpt_slug ] = sprintf(
				/* translators: %s: post type plural label */
				__( 'Archive: %s', 'utility-for-generatepress' ),
				$cpt_obj->labels->name
			);
		}

		return $choices;
	}

	/**
	 * Detect active languages from Polylang or WPML if installed.
	 *
	 * @return array<string, string>
	 */
	public static function get_detected_languages() {
		$langs = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $slugs ) ) {
				foreach ( $slugs as $slug ) {
					$langs[ sanitize_key( (string) $slug ) ] = strtoupper( (string) $slug ) . ' (Polylang)';
				}
			}
		} elseif ( has_filter( 'wpml_active_languages' ) ) {
			$wpml = apply_filters( 'wpml_active_languages', null );
			if ( is_array( $wpml ) ) {
				foreach ( $wpml as $code => $info ) {
					$label = isset( $info['native_name'] ) ? (string) $info['native_name'] : strtoupper( (string) $code );
					$langs[ sanitize_key( (string) $code ) ] = $label . ' (WPML)';
				}
			}
		}
		return $langs;
	}

	/**
	 * Get the active frontend language code (Polylang / WPML / WordPress locale prefix).
	 *
	 * @return string
	 */
	public static function get_current_language() {
		if ( function_exists( 'pll_current_language' ) ) {
			$lang = pll_current_language( 'slug' );
			if ( is_string( $lang ) && '' !== $lang ) {
				return sanitize_key( $lang );
			}
		}
		if ( has_filter( 'wpml_current_language' ) ) {
			$lang = apply_filters( 'wpml_current_language', null );
			if ( is_string( $lang ) && '' !== $lang ) {
				return sanitize_key( $lang );
			}
		}
		$locale = determine_locale();
		return sanitize_key( substr( (string) $locale, 0, 2 ) );
	}

	/**
	 * Register hooks.
	 */
	public function init() {
		if ( ! self::should_activate() ) {
			return;
		}

		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta_boxes' ) );
		add_action( 'wp', array( $this, 'attach_frontend_hooks' ) );
	}

	/**
	 * Register utilfoge_hook custom post type.
	 */
	public function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Inlay', 'utility-for-generatepress' ),
					'singular_name' => __( 'Inlay Hook', 'utility-for-generatepress' ),
					'add_new_item'  => __( 'Add New Inlay', 'utility-for-generatepress' ),
					'edit_item'     => __( 'Edit Inlay', 'utility-for-generatepress' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => false,
				'show_in_rest'    => true,
				'supports'        => array( 'title', 'editor', 'custom-fields' ),
				'capability_type' => 'page',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Register compact sidebar settings meta box and wide bottom Display Rules meta box.
	 */
	public function register_meta_boxes() {
		add_meta_box(
			'utilfoge_inlay_settings',
			__( 'Inlay Settings', 'utility-for-generatepress' ),
			array( $this, 'render_sidebar_meta_box' ),
			self::POST_TYPE,
			'side',
			'high'
		);

		add_meta_box(
			'utilfoge_inlay_display_rules',
			__( 'Display Rules', 'utility-for-generatepress' ),
			array( $this, 'render_display_rules_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Read structured Display Rules with automatic fallback to legacy single-location meta.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_display_rules( $post_id ) {
		$saved = get_post_meta( $post_id, '_utilfoge_display_rules', true );
		if ( is_array( $saved ) ) {
			return array(
				'include'  => ! empty( $saved['include'] ) && is_array( $saved['include'] ) ? array_values( $saved['include'] ) : array( array( 'rule' => 'entire_site', 'ids' => '' ) ),
				'exclude'  => ! empty( $saved['exclude'] ) && is_array( $saved['exclude'] ) ? array_values( $saved['exclude'] ) : array(),
				'user'     => isset( $saved['user'] ) ? sanitize_text_field( (string) $saved['user'] ) : 'all',
				'language' => isset( $saved['language'] ) ? sanitize_key( (string) $saved['language'] ) : '',
			);
		}

		$legacy_loc = (string) get_post_meta( $post_id, '_utilfoge_display_location', true );
		$legacy_ids = (string) get_post_meta( $post_id, '_utilfoge_display_ids', true );
		return array(
			'include'  => array(
				array(
					'rule' => '' !== $legacy_loc ? $legacy_loc : 'entire_site',
					'ids'  => $legacy_ids,
				),
			),
			'exclude'  => array(),
			'user'     => 'all',
			'language' => '',
		);
	}

	/**
	 * Render compact right sidebar meta box (Type, Hook, Priority).
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_sidebar_meta_box( $post ) {
		wp_nonce_field( 'utilfoge_hook_meta_save', 'utilfoge_hook_meta_nonce' );

		$hook_type = (string) get_post_meta( $post->ID, '_utilfoge_inlay_type', true );
		$hook_name = (string) get_post_meta( $post->ID, '_utilfoge_hook_name', true );
		$priority  = get_post_meta( $post->ID, '_utilfoge_hook_priority', true );

		if ( '' === $hook_type ) {
			$hook_type = 'block';
		}
		if ( '' === $hook_name ) {
			$hook_name = 'generate_before_footer';
		}
		if ( '' === $priority ) {
			$priority = 10;
		}
		$file_slug = $post->post_name ? sanitize_file_name( $post->post_name ) : 'my-hook-' . (int) $post->ID;
		?>
		<style>
			.uf-inlay-side-field { margin: 0 0 12px; }
			.uf-inlay-side-field label { display: block; font-weight: 600; font-size: 12px; margin-bottom: 4px; }
			.uf-inlay-side-field select,
			.uf-inlay-side-field input { box-sizing: border-box; width: 100%; max-width: 100%; }
			.uf-inlay-side-note { font-size: 11px; color: #646970; line-height: 1.45; margin: 8px 0 0; }
			.uf-inlay-side-note code { word-break: break-all; font-size: 10px; }
		</style>
		<div class="uf-inlay-side-field">
			<label for="utilfoge_inlay_type"><?php esc_html_e( 'Inlay Type', 'utility-for-generatepress' ); ?></label>
			<select id="utilfoge_inlay_type" name="utilfoge_inlay_type">
				<option value="block" <?php selected( $hook_type, 'block' ); ?>><?php esc_html_e( 'Gutenberg Blocks', 'utility-for-generatepress' ); ?></option>
				<option value="html" <?php selected( $hook_type, 'html' ); ?>><?php esc_html_e( 'HTML Snippet', 'utility-for-generatepress' ); ?></option>
				<option value="css" <?php selected( $hook_type, 'css' ); ?>><?php esc_html_e( 'Inline CSS', 'utility-for-generatepress' ); ?></option>
				<option value="js" <?php selected( $hook_type, 'js' ); ?>><?php esc_html_e( 'Inline JS', 'utility-for-generatepress' ); ?></option>
			</select>
		</div>
		<div class="uf-inlay-side-field">
			<label for="utilfoge_hook_name"><?php esc_html_e( 'Hook', 'utility-for-generatepress' ); ?></label>
			<select id="utilfoge_hook_name" name="utilfoge_hook_name">
				<?php foreach ( self::get_supported_hooks() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $hook_name, $key ); ?>>
						<?php echo esc_html( $label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="uf-inlay-side-field">
			<label for="utilfoge_hook_priority"><?php esc_html_e( 'Priority', 'utility-for-generatepress' ); ?></label>
			<input type="number" id="utilfoge_hook_priority" name="utilfoge_hook_priority" value="<?php echo esc_attr( (int) $priority ); ?>" min="1" max="999" />
		</div>
		<details class="uf-inlay-side-note">
			<summary style="cursor:pointer;font-weight:600;"><?php esc_html_e( 'Custom PHP hook guide', 'utility-for-generatepress' ); ?></summary>
			<p style="margin:6px 0 0;">
				<?php
				printf(
					/* translators: %s: template file path */
					esc_html__( 'For security, Inlay never runs eval() from the database. Place PHP hooks in %s and require them from your child theme.', 'utility-for-generatepress' ),
					'<code>utilfoge-hooks/' . esc_html( $file_slug ) . '.php</code>'
				);
				?>
			</p>
		</details>
		<?php
	}

	/**
	 * Render wide bottom Display Rules meta box (Include, Exclude, Users, Language).
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_display_rules_meta_box( $post ) {
		$rules   = self::get_display_rules( $post->ID );
		$choices = self::get_location_choices();
		$langs   = self::get_detected_languages();
		$roles   = wp_roles()->get_names();
		?>
		<style>
			.uf-dr-grid { display: grid; gap: 16px; }
			.uf-dr-row { display: grid; grid-template-columns: 150px 1fr; gap: 12px; align-items: start; padding-bottom: 16px; border-bottom: 1px solid #f0f0f1; }
			.uf-dr-row:last-child { border-bottom: 0; padding-bottom: 0; }
			.uf-dr-label { font-weight: 600; font-size: 13px; padding-top: 6px; color: #1d2327; }
			.uf-dr-list { display: grid; gap: 8px; }
			.uf-dr-item { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
			.uf-dr-item select { min-width: 240px; }
			.uf-dr-item input[type="text"] { width: 180px; }
			@media (max-width: 782px) { .uf-dr-row { grid-template-columns: 1fr; } }
		</style>
		<div class="uf-dr-grid">
			<!-- Include Location Rules -->
			<div class="uf-dr-row">
				<div class="uf-dr-label"><?php esc_html_e( 'Location', 'utility-for-generatepress' ); ?></div>
				<div>
					<div class="uf-dr-list" id="uf-dr-include-list">
						<?php foreach ( $rules['include'] as $inc ) :
							$sel_rule = isset( $inc['rule'] ) ? (string) $inc['rule'] : 'entire_site';
							$sel_ids  = isset( $inc['ids'] ) ? (string) $inc['ids'] : '';
							?>
							<div class="uf-dr-item">
								<select name="utilfoge_dr_include_rule[]" onchange="ufToggleIdsInput(this);">
									<?php foreach ( $choices as $ck => $cl ) : ?>
										<option value="<?php echo esc_attr( $ck ); ?>" <?php selected( $sel_rule, $ck ); ?>><?php echo esc_html( $cl ); ?></option>
									<?php endforeach; ?>
								</select>
								<input type="text" name="utilfoge_dr_include_ids[]" value="<?php echo esc_attr( $sel_ids ); ?>" placeholder="<?php esc_attr_e( 'IDs: 12, 45', 'utility-for-generatepress' ); ?>" style="display:<?php echo 'specific_ids' === $sel_rule ? 'inline-block' : 'none'; ?>;" />
								<button type="button" class="button button-small" onclick="this.closest('.uf-dr-item').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button>
							</div>
						<?php endforeach; ?>
					</div>
					<p style="margin:8px 0 0;">
						<button type="button" class="button button-secondary" onclick="ufAddDrRow('uf-dr-include-list','utilfoge_dr_include_rule[]','utilfoge_dr_include_ids[]');"><?php esc_html_e( '+ Add Location Rule', 'utility-for-generatepress' ); ?></button>
					</p>
				</div>
			</div>

			<!-- Exclude Location Rules -->
			<div class="uf-dr-row">
				<div class="uf-dr-label"><?php esc_html_e( 'Exclude', 'utility-for-generatepress' ); ?></div>
				<div>
					<div class="uf-dr-list" id="uf-dr-exclude-list">
						<?php foreach ( $rules['exclude'] as $exc ) :
							$sel_rule = isset( $exc['rule'] ) ? (string) $exc['rule'] : '';
							$sel_ids  = isset( $exc['ids'] ) ? (string) $exc['ids'] : '';
							?>
							<div class="uf-dr-item">
								<select name="utilfoge_dr_exclude_rule[]" onchange="ufToggleIdsInput(this);">
									<?php foreach ( $choices as $ck => $cl ) : ?>
										<option value="<?php echo esc_attr( $ck ); ?>" <?php selected( $sel_rule, $ck ); ?>><?php echo esc_html( $cl ); ?></option>
									<?php endforeach; ?>
								</select>
								<input type="text" name="utilfoge_dr_exclude_ids[]" value="<?php echo esc_attr( $sel_ids ); ?>" placeholder="<?php esc_attr_e( 'IDs: 12, 45', 'utility-for-generatepress' ); ?>" style="display:<?php echo 'specific_ids' === $sel_rule ? 'inline-block' : 'none'; ?>;" />
								<button type="button" class="button button-small" onclick="this.closest('.uf-dr-item').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button>
							</div>
						<?php endforeach; ?>
					</div>
					<p style="margin:8px 0 0;">
						<button type="button" class="button button-secondary" onclick="ufAddDrRow('uf-dr-exclude-list','utilfoge_dr_exclude_rule[]','utilfoge_dr_exclude_ids[]');"><?php esc_html_e( '+ Add Exclusion Rule', 'utility-for-generatepress' ); ?></button>
					</p>
				</div>
			</div>

			<!-- User Conditions -->
			<div class="uf-dr-row">
				<div class="uf-dr-label"><label for="utilfoge_dr_user"><?php esc_html_e( 'Users', 'utility-for-generatepress' ); ?></label></div>
				<div class="uf-dr-item">
					<select id="utilfoge_dr_user" name="utilfoge_dr_user">
						<option value="all" <?php selected( $rules['user'], 'all' ); ?>><?php esc_html_e( 'All Users', 'utility-for-generatepress' ); ?></option>
						<option value="logged_in" <?php selected( $rules['user'], 'logged_in' ); ?>><?php esc_html_e( 'Logged In', 'utility-for-generatepress' ); ?></option>
						<option value="logged_out" <?php selected( $rules['user'], 'logged_out' ); ?>><?php esc_html_e( 'Logged Out', 'utility-for-generatepress' ); ?></option>
						<?php if ( is_array( $roles ) ) : ?>
							<optgroup label="<?php esc_attr_e( 'User Roles', 'utility-for-generatepress' ); ?>">
								<?php foreach ( $roles as $role_slug => $role_label ) : ?>
									<option value="<?php echo esc_attr( 'role:' . $role_slug ); ?>" <?php selected( $rules['user'], 'role:' . $role_slug ); ?>>
										<?php echo esc_html( translate_user_role( $role_label ) ); ?>
									</option>
								<?php endforeach; ?>
							</optgroup>
						<?php endif; ?>
					</select>
				</div>
			</div>

			<!-- Multilanguage Filter (Polylang / WPML / Locale Code) -->
			<div class="uf-dr-row">
				<div class="uf-dr-label"><label for="utilfoge_dr_language"><?php esc_html_e( 'Language', 'utility-for-generatepress' ); ?></label></div>
				<div class="uf-dr-item">
					<?php if ( ! empty( $langs ) ) : ?>
						<select id="utilfoge_dr_language" name="utilfoge_dr_language">
							<option value="" <?php selected( $rules['language'], '' ); ?>><?php esc_html_e( 'All Languages', 'utility-for-generatepress' ); ?></option>
							<?php foreach ( $langs as $code => $lang_label ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $rules['language'], $code ); ?>><?php echo esc_html( $lang_label ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<input id="utilfoge_dr_language" type="text" name="utilfoge_dr_language" value="<?php echo esc_attr( $rules['language'] ); ?>" placeholder="<?php esc_attr_e( 'All languages (or e.g. en, id)', 'utility-for-generatepress' ); ?>" />
						<span class="description"><?php esc_html_e( 'Auto-detects Polylang and WPML when active.', 'utility-for-generatepress' ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<template id="uf-dr-options-tpl">
			<?php foreach ( $choices as $ck => $cl ) : ?>
				<option value="<?php echo esc_attr( $ck ); ?>"><?php echo esc_html( $cl ); ?></option>
			<?php endforeach; ?>
		</template>
		<script>
		function ufToggleIdsInput(sel) {
			var input = sel.parentNode.querySelector('input[type="text"]');
			if (input) {
				input.style.display = sel.value === 'specific_ids' ? 'inline-block' : 'none';
			}
		}
		function ufAddDrRow(listId, ruleName, idsName) {
			var list = document.getElementById(listId);
			var tpl = document.getElementById('uf-dr-options-tpl');
			if (!list || !tpl) return;
			var row = document.createElement('div');
			row.className = 'uf-dr-item';
			var sel = document.createElement('select');
			sel.name = ruleName;
			sel.innerHTML = tpl.innerHTML;
			sel.onchange = function() { ufToggleIdsInput(sel); };
			var input = document.createElement('input');
			input.type = 'text';
			input.name = idsName;
			input.placeholder = 'IDs: 12, 45';
			input.style.display = 'none';
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'button button-small';
			btn.textContent = 'Remove';
			btn.onclick = function() { row.remove(); };
			row.appendChild(sel);
			row.appendChild(input);
			row.appendChild(btn);
			list.appendChild(row);
		}
		</script>
		<?php
	}

	/**
	 * Persist Inlay Settings and structured Display Rules.
	 *
	 * @param int $post_id Saved post ID.
	 */
	public function save_meta_boxes( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		$nonce = isset( $_POST['utilfoge_hook_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['utilfoge_hook_meta_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'utilfoge_hook_meta_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['utilfoge_inlay_type'] ) ) {
			$allowed_types = array( 'block', 'html', 'css', 'js' );
			$raw_type      = sanitize_key( wp_unslash( $_POST['utilfoge_inlay_type'] ) );
			update_post_meta( $post_id, '_utilfoge_inlay_type', in_array( $raw_type, $allowed_types, true ) ? $raw_type : 'block' );
		}
		if ( isset( $_POST['utilfoge_hook_name'] ) ) {
			update_post_meta( $post_id, '_utilfoge_hook_name', sanitize_key( wp_unslash( $_POST['utilfoge_hook_name'] ) ) );
		}
		if ( isset( $_POST['utilfoge_hook_priority'] ) ) {
			update_post_meta( $post_id, '_utilfoge_hook_priority', max( 1, min( 999, absint( wp_unslash( $_POST['utilfoge_hook_priority'] ) ) ) ) );
		}

		$include_rules = self::sanitize_rule_rows(
			isset( $_POST['utilfoge_dr_include_rule'] ) ? wp_unslash( $_POST['utilfoge_dr_include_rule'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			isset( $_POST['utilfoge_dr_include_ids'] ) ? wp_unslash( $_POST['utilfoge_dr_include_ids'] ) : array()    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		);
		$exclude_rules = self::sanitize_rule_rows(
			isset( $_POST['utilfoge_dr_exclude_rule'] ) ? wp_unslash( $_POST['utilfoge_dr_exclude_rule'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			isset( $_POST['utilfoge_dr_exclude_ids'] ) ? wp_unslash( $_POST['utilfoge_dr_exclude_ids'] ) : array()    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		);
		$user_rule = isset( $_POST['utilfoge_dr_user'] ) ? sanitize_text_field( wp_unslash( $_POST['utilfoge_dr_user'] ) ) : 'all';
		$lang_rule = isset( $_POST['utilfoge_dr_language'] ) ? sanitize_key( wp_unslash( $_POST['utilfoge_dr_language'] ) ) : '';

		update_post_meta(
			$post_id,
			'_utilfoge_display_rules',
			array(
				'include'  => $include_rules,
				'exclude'  => $exclude_rules,
				'user'     => $user_rule,
				'language' => $lang_rule,
			)
		);

		// Keep legacy single-location meta updated for `/site-tree` compatibility.
		$primary_loc = ! empty( $include_rules[0]['rule'] ) ? $include_rules[0]['rule'] : 'entire_site';
		$primary_ids = ! empty( $include_rules[0]['ids'] ) ? $include_rules[0]['ids'] : '';
		update_post_meta( $post_id, '_utilfoge_display_location', $primary_loc );
		update_post_meta( $post_id, '_utilfoge_display_ids', $primary_ids );
	}

	/**
	 * Sanitize parallel arrays of rule/IDs rows.
	 *
	 * @param mixed $rules Rule keys array.
	 * @param mixed $ids   IDs strings array.
	 * @return array
	 */
	private static function sanitize_rule_rows( $rules, $ids ) {
		if ( ! is_array( $rules ) ) {
			return array();
		}
		$out = array();
		foreach ( $rules as $i => $raw_rule ) {
			$rule = sanitize_key( (string) $raw_rule );
			if ( '' === $rule ) {
				continue;
			}
			$id_str = ( is_array( $ids ) && isset( $ids[ $i ] ) ) ? sanitize_text_field( (string) $ids[ $i ] ) : '';
			$out[]  = array(
				'rule' => $rule,
				'ids'  => $id_str,
			);
		}
		return $out;
	}

	/**
	 * Attach matching published utilfoge_hook elements to frontend hooks.
	 */
	public function attach_frontend_hooks() {
		if ( is_admin() ) {
			return;
		}

		$elements = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
			)
		);

		foreach ( $elements as $el ) {
			$rules = self::get_display_rules( $el->ID );
			if ( ! $this->should_render_element( $rules ) ) {
				continue;
			}

			$hook_name = (string) get_post_meta( $el->ID, '_utilfoge_hook_name', true );
			$priority  = (int) get_post_meta( $el->ID, '_utilfoge_hook_priority', true );
			if ( '' === $hook_name ) {
				continue;
			}
			if ( $priority <= 0 ) {
				$priority = 10;
			}

			if ( 'generate_header' === $hook_name ) {
				$header_priority = has_action( 'generate_header', 'generate_construct_header' );
				if ( false !== $header_priority ) {
					remove_action( 'generate_header', 'generate_construct_header', $header_priority );
				}
			} elseif ( 'generate_footer' === $hook_name ) {
				$footer_priority = has_action( 'generate_footer', 'generate_construct_footer' );
				if ( false !== $footer_priority ) {
					remove_action( 'generate_footer', 'generate_construct_footer', $footer_priority );
				}
			}

			$hook_type = (string) get_post_meta( $el->ID, '_utilfoge_inlay_type', true );
			$content   = $el->post_content;
			add_action(
				$hook_name,
				static function () use ( $content, $hook_type ) {
					if ( 'css' === $hook_type ) {
						$css = trim( wp_strip_all_tags( $content ) );
						if ( '' !== $css ) {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin-authored inline CSS stripped of HTML tags.
							echo "<style class=\"utilfoge-inlay-css\">\n" . $css . "\n</style>\n";
						}
					} elseif ( 'js' === $hook_type ) {
						$js = trim( str_ireplace( array( '<script>', '</script>' ), '', $content ) );
						if ( '' !== $js ) {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin-authored JS snippet (zero eval()).
							echo "<script class=\"utilfoge-inlay-js\">\n" . $js . "\n</script>\n";
						}
					} elseif ( 'html' === $hook_type ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin-authored HTML snippet.
						echo $content;
					} else {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered Gutenberg block HTML authored by privileged users.
						echo do_blocks( $content );
					}
				},
				$priority
			);
		}
	}

	/**
	 * Evaluate full Display Rules (Include, Exclude, User, Language).
	 *
	 * @param array $rules Structured display rules array.
	 * @return bool
	 */
	public function should_render_element( $rules ) {
		// 1. Language check.
		if ( ! empty( $rules['language'] ) && self::get_current_language() !== sanitize_key( (string) $rules['language'] ) ) {
			return false;
		}

		// 2. User check.
		$user_rule = isset( $rules['user'] ) ? (string) $rules['user'] : 'all';
		if ( ! $this->matches_user( $user_rule ) ) {
			return false;
		}

		// 3. Exclude rules take precedence over Include rules.
		if ( ! empty( $rules['exclude'] ) && is_array( $rules['exclude'] ) ) {
			foreach ( $rules['exclude'] as $exc ) {
				if ( $this->matches_location( $exc['rule'] ?? '', $exc['ids'] ?? '' ) ) {
					return false;
				}
			}
		}

		// 4. At least one Include rule must match.
		if ( empty( $rules['include'] ) || ! is_array( $rules['include'] ) ) {
			return true;
		}
		foreach ( $rules['include'] as $inc ) {
			if ( $this->matches_location( $inc['rule'] ?? '', $inc['ids'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Evaluate User Display Rule.
	 *
	 * @param string $user_rule User condition key.
	 * @return bool
	 */
	private function matches_user( $user_rule ) {
		if ( '' === $user_rule || 'all' === $user_rule ) {
			return true;
		}
		if ( 'logged_in' === $user_rule ) {
			return is_user_logged_in();
		}
		if ( 'logged_out' === $user_rule ) {
			return ! is_user_logged_in();
		}
		if ( 0 === strpos( $user_rule, 'role:' ) ) {
			$role = sanitize_key( substr( $user_rule, 5 ) );
			if ( ! is_user_logged_in() ) {
				return false;
			}
			$user = wp_get_current_user();
			return in_array( $role, (array) $user->roles, true );
		}
		return true;
	}

	/**
	 * Evaluate single Display Location rule against current WP query.
	 *
	 * @param string $location   Condition key.
	 * @param string $target_ids Optional comma-separated post IDs.
	 * @return bool
	 */
	private function matches_location( $location, $target_ids = '' ) {
		switch ( $location ) {
			case '':
			case 'entire_site':
				return true;
			case 'front_page':
				return is_front_page();
			case 'pages':
				return is_page();
			case 'posts':
				return is_singular( 'post' );
			case 'archive':
				return is_archive() || is_home();
			case 'search':
				return is_search();
			case '404':
				return is_404();
			case 'specific_ids':
				$ids = array_filter( array_map( 'absint', explode( ',', $target_ids ) ) );
				return ! empty( $ids ) && is_singular() && in_array( get_queried_object_id(), $ids, true );
			default:
				if ( 0 === strpos( $location, 'singular_' ) ) {
					$cpt = sanitize_key( substr( $location, 9 ) );
					return '' !== $cpt && post_type_exists( $cpt ) && is_singular( $cpt );
				}
				if ( 0 === strpos( $location, 'archive_' ) ) {
					$cpt = sanitize_key( substr( $location, 8 ) );
					return '' !== $cpt && post_type_exists( $cpt ) && is_post_type_archive( $cpt );
				}
				return false;
		}
	}
}
