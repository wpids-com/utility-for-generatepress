<?php
/**
 * Aperture Module: Lightweight Overlay Panels (Foundry > Build > Aperture).
 *
 * Parity with GenerateBlocks Pro Overlay Panels:
 * - 3 types: `standard` (Modal), `anchored` (Popover), `mega-menu` (Off-Canvas / Mega Menu).
 * - Powered by native HTML `<dialog>` + minimal CSS/JS (<3 KB, loaded only when matched).
 * - Integrated directly with Clause reusable display conditions.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Aperture_Module {

	const POST_TYPE      = 'utilfoge_overlay';
	const TAXONOMY       = 'utilfoge_aperture_cat';
	const META_TYPE      = '_utilfoge_aperture_type';
	const META_TRIGGER   = '_utilfoge_aperture_trigger';
	const META_SELECTOR  = '_utilfoge_aperture_selector';
	const META_DELAY     = '_utilfoge_aperture_delay';
	const META_CONDITION = '_utilfoge_aperture_condition';
	const META_BACKDROP  = '_utilfoge_aperture_backdrop';

	/**
	 * Whether Aperture should run.
	 *
	 * @return bool
	 */
	public static function should_activate() {
		return class_exists( 'UTILFOGE_Foundry' )
			? UTILFOGE_Foundry::is_active()
			: ( ! defined( 'GP_PREMIUM_VERSION' ) && ! defined( 'GENERATEBLOCKS_PRO_VERSION' ) );
	}

	/**
	 * Supported overlay types.
	 *
	 * @return array<string, string>
	 */
	public static function get_types() {
		return array(
			'standard'  => __( 'Standard', 'utility-for-generatepress' ),
			'anchored'  => __( 'Anchored', 'utility-for-generatepress' ),
			'mega-menu' => __( 'Mega menu', 'utility-for-generatepress' ),
		);
	}

	/**
	 * Register WordPress hooks.
	 */
	public function init() {
		if ( ! self::should_activate() ) {
			return;
		}

		add_action( 'init', array( $this, 'register_post_type' ), 11 );
		add_action( 'load-edit.php', array( $this, 'redirect_raw_edit_screen' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_block_editor_assets' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta_box' ) );
		add_action( 'wp_footer', array( $this, 'render_frontend_overlays' ), 30 );
		add_action( 'admin_post_utilfoge_aperture_row_action', array( $this, 'handle_row_action' ) );
		add_action( 'admin_post_utilfoge_aperture_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_utilfoge_aperture_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_utilfoge_aperture_save_cat', array( $this, 'handle_save_category' ) );
	}

	/**
	 * Register `utilfoge_overlay` CPT and category taxonomy.
	 */
	public function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Aperture', 'utility-for-generatepress' ),
					'singular_name' => __( 'Overlay Panel', 'utility-for-generatepress' ),
					'add_new_item'  => __( 'Add Overlay Panel', 'utility-for-generatepress' ),
					'edit_item'     => __( 'Edit Overlay Panel', 'utility-for-generatepress' ),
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

		register_taxonomy(
			self::TAXONOMY,
			array( self::POST_TYPE ),
			array(
				'label'        => __( 'Categories', 'utility-for-generatepress' ),
				'hierarchical' => false,
				'public'       => false,
				'show_ui'      => false,
				'show_in_rest' => false,
			)
		);
	}

	/**
	 * Redirect raw `edit.php?post_type=utilfoge_overlay` back to Foundry > Aperture `.gp-admin-page`.
	 */
	public function redirect_raw_edit_screen() {
		$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::POST_TYPE !== $pt ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-aperture' ) );
		exit;
	}

	/**
	 * Enqueue `--gp-*` tokens and scoped metabox styles on Aperture Gutenberg editor.
	 */
	public function enqueue_block_editor_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}
		if ( defined( 'GENERATEBLOCKS_DIR' ) && defined( 'GENERATEBLOCKS_DIR_URL' ) && file_exists( GENERATEBLOCKS_DIR . 'dist/settings.css' ) ) {
			wp_enqueue_style(
				'utilfoge-gp-design-system',
				GENERATEBLOCKS_DIR_URL . 'dist/settings.css',
				array(),
				defined( 'GENERATEBLOCKS_VERSION' ) ? GENERATEBLOCKS_VERSION : UTILFOGE_VERSION
			);
		}
		wp_enqueue_style(
			'utilfoge-admin-common',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-admin-common.css',
			array(),
			UTILFOGE_Core::asset_version( 'assets/css/utilfoge-admin-common.css' )
		);
	}

	/**
	 * Register Overlay settings meta box.
	 */
	public function register_meta_box() {
		add_meta_box(
			'utilfoge_aperture_settings',
			__( 'Aperture Settings', 'utility-for-generatepress' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * Render side meta box inside Block Editor.
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'utilfoge_aperture_save', 'utilfoge_aperture_nonce' );
		$type = (string) get_post_meta( $post->ID, self::META_TYPE, true );
		if ( '' === $type && isset( $_GET['aperture_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$type = sanitize_key( wp_unslash( $_GET['aperture_type'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( ! array_key_exists( $type, self::get_types() ) ) {
			$type = 'standard';
		}

		$trigger   = (string) ( get_post_meta( $post->ID, self::META_TRIGGER, true ) ?: 'click' );
		$selector  = (string) get_post_meta( $post->ID, self::META_SELECTOR, true );
		$delay     = (int) get_post_meta( $post->ID, self::META_DELAY, true );
		$cond_id   = (int) get_post_meta( $post->ID, self::META_CONDITION, true );
		$backdrop  = '0' !== get_post_meta( $post->ID, self::META_BACKDROP, true );
		$clauses   = class_exists( 'UTILFOGE_Clause_Module' ) ? UTILFOGE_Clause_Module::get_condition_choices() : array();
		$terms     = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) );
		$cur_terms = wp_get_post_terms( $post->ID, self::TAXONOMY, array( 'fields' => 'ids' ) );
		$cur_cat   = ( ! is_wp_error( $cur_terms ) && ! empty( $cur_terms ) ) ? (int) $cur_terms[0] : 0;
		?>
		<div class="uf-gb-metabox">
			<div class="uf-editor-field">
				<label class="uf-editor-label" for="uf_ap_type"><?php esc_html_e( 'Overlay type', 'utility-for-generatepress' ); ?></label>
				<select id="uf_ap_type" name="utilfoge_aperture_type" class="uf-editor-select">
					<?php foreach ( self::get_types() as $tk => $tl ) : ?>
						<option value="<?php echo esc_attr( $tk ); ?>" <?php selected( $type, $tk ); ?>><?php echo esc_html( $tl ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="uf-editor-field">
				<label class="uf-editor-label" for="uf_ap_trigger"><?php esc_html_e( 'Trigger', 'utility-for-generatepress' ); ?></label>
				<select id="uf_ap_trigger" name="utilfoge_aperture_trigger" class="uf-editor-select">
					<option value="click" <?php selected( $trigger, 'click' ); ?>><?php esc_html_e( 'Click selector / data attribute', 'utility-for-generatepress' ); ?></option>
					<option value="load" <?php selected( $trigger, 'load' ); ?>><?php esc_html_e( 'On page load (delay)', 'utility-for-generatepress' ); ?></option>
					<option value="exit" <?php selected( $trigger, 'exit' ); ?>><?php esc_html_e( 'Exit intent (desktop)', 'utility-for-generatepress' ); ?></option>
				</select>
			</div>
			<div class="uf-editor-field">
				<label class="uf-editor-label" for="uf_ap_selector"><?php esc_html_e( 'Trigger CSS selector', 'utility-for-generatepress' ); ?></label>
				<input id="uf_ap_selector" type="text" name="utilfoge_aperture_selector" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $selector ); ?>" placeholder=".open-contact" />
				<span class="uf-editor-hint">
					<?php echo esc_html( 'Or add data-aperture="' . $post->ID . '" to any button/link.' ); ?>
				</span>
			</div>
			<div class="uf-editor-field">
				<label class="uf-editor-label" for="uf_ap_delay"><?php esc_html_e( 'Delay (ms)', 'utility-for-generatepress' ); ?></label>
				<input id="uf_ap_delay" type="number" min="0" step="100" name="utilfoge_aperture_delay" class="uf-editor-input" value="<?php echo esc_attr( (string) $delay ); ?>" />
			</div>
			<div class="uf-editor-field">
				<label class="uf-editor-label" for="uf_ap_cond"><?php esc_html_e( 'Display condition (Clause)', 'utility-for-generatepress' ); ?></label>
				<select id="uf_ap_cond" name="utilfoge_aperture_condition" class="uf-editor-select">
					<option value="0"><?php esc_html_e( 'Entire site', 'utility-for-generatepress' ); ?></option>
					<?php foreach ( $clauses as $c ) : ?>
						<option value="<?php echo esc_attr( (string) $c['id'] ); ?>" <?php selected( $cond_id, (int) $c['id'] ); ?>><?php echo esc_html( $c['title'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="uf-editor-field">
				<label class="uf-editor-label" for="uf_ap_cat"><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></label>
				<select id="uf_ap_cat" name="utilfoge_aperture_cat" class="uf-editor-select">
					<option value="0"><?php esc_html_e( 'None', 'utility-for-generatepress' ); ?></option>
					<?php if ( ! is_wp_error( $terms ) ) : ?>
						<?php foreach ( $terms as $term ) : ?>
							<option value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php selected( $cur_cat, (int) $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
			</div>
			<label class="uf-gb-metabox__check">
				<input type="checkbox" name="utilfoge_aperture_backdrop" value="1" <?php checked( $backdrop ); ?> />
				<span><?php esc_html_e( 'Close on backdrop click', 'utility-for-generatepress' ); ?></span>
			</label>
			<div class="uf-editor-divider" style="margin:4px 0;"></div>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-aperture' ) ); ?>" class="uf-btn-ghost" style="width:100%;box-sizing:border-box;">
				&larr; <?php esc_html_e( 'All overlay panels', 'utility-for-generatepress' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * Persist Aperture metadata.
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_meta_box( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST['utilfoge_aperture_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['utilfoge_aperture_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'utilfoge_aperture_save' ) ) {
			return;
		}

		$type = isset( $_POST['utilfoge_aperture_type'] ) ? sanitize_key( wp_unslash( $_POST['utilfoge_aperture_type'] ) ) : 'standard';
		update_post_meta( $post_id, self::META_TYPE, array_key_exists( $type, self::get_types() ) ? $type : 'standard' );

		$trigger = isset( $_POST['utilfoge_aperture_trigger'] ) ? sanitize_key( wp_unslash( $_POST['utilfoge_aperture_trigger'] ) ) : 'click';
		update_post_meta( $post_id, self::META_TRIGGER, in_array( $trigger, array( 'click', 'load', 'exit' ), true ) ? $trigger : 'click' );

		update_post_meta( $post_id, self::META_SELECTOR, isset( $_POST['utilfoge_aperture_selector'] ) ? sanitize_text_field( wp_unslash( $_POST['utilfoge_aperture_selector'] ) ) : '' );
		update_post_meta( $post_id, self::META_DELAY, isset( $_POST['utilfoge_aperture_delay'] ) ? absint( wp_unslash( $_POST['utilfoge_aperture_delay'] ) ) : 0 );
		update_post_meta( $post_id, self::META_CONDITION, isset( $_POST['utilfoge_aperture_condition'] ) ? absint( wp_unslash( $_POST['utilfoge_aperture_condition'] ) ) : 0 );
		update_post_meta( $post_id, self::META_BACKDROP, ! empty( $_POST['utilfoge_aperture_backdrop'] ) ? '1' : '0' );

		if ( isset( $_POST['utilfoge_aperture_cat'] ) ) {
			$cat_id = absint( wp_unslash( $_POST['utilfoge_aperture_cat'] ) );
			wp_set_post_terms( $post_id, $cat_id ? array( $cat_id ) : array(), self::TAXONOMY );
		}
	}

	/**
	 * Render matching published overlays in `wp_footer` using native `<dialog>`.
	 * Assets are only enqueued when at least one overlay matches the current page.
	 */
	public function render_frontend_overlays() {
		if ( is_admin() ) {
			return;
		}
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
			)
		);
		if ( empty( $posts ) ) {
			return;
		}

		$matched = array();
		foreach ( $posts as $p ) {
			$cond_id = (int) get_post_meta( $p->ID, self::META_CONDITION, true );
			if ( $cond_id && class_exists( 'UTILFOGE_Clause_Module' ) && ! UTILFOGE_Clause_Module::evaluate( $cond_id ) ) {
				continue;
			}
			$matched[] = $p;
		}

		if ( empty( $matched ) ) {
			return;
		}

		wp_enqueue_style(
			'utilfoge-aperture',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-aperture-frontend.css',
			array(),
			UTILFOGE_Core::asset_version( 'assets/css/utilfoge-aperture-frontend.css' )
		);
		wp_enqueue_script(
			'utilfoge-aperture',
			UTILFOGE_PLUGIN_URL . 'assets/js/utilfoge-aperture-frontend.js',
			array(),
			UTILFOGE_Core::asset_version( 'assets/js/utilfoge-aperture-frontend.js' ),
			true
		);

		foreach ( $matched as $p ) {
			$type     = (string) ( get_post_meta( $p->ID, self::META_TYPE, true ) ?: 'standard' );
			$trigger  = (string) ( get_post_meta( $p->ID, self::META_TRIGGER, true ) ?: 'click' );
			$selector = (string) get_post_meta( $p->ID, self::META_SELECTOR, true );
			$delay    = (int) get_post_meta( $p->ID, self::META_DELAY, true );
			$backdrop = '0' !== get_post_meta( $p->ID, self::META_BACKDROP, true );
			?>
			<dialog
				id="utilfoge-aperture-<?php echo esc_attr( (string) $p->ID ); ?>"
				class="uf-aperture uf-aperture--<?php echo esc_attr( $type ); ?>"
				data-uf-aperture="<?php echo esc_attr( (string) $p->ID ); ?>"
				data-uf-trigger="<?php echo esc_attr( $trigger ); ?>"
				data-uf-selector="<?php echo esc_attr( $selector ); ?>"
				data-uf-delay="<?php echo esc_attr( (string) $delay ); ?>"
				data-uf-backdrop="<?php echo $backdrop ? '1' : '0'; ?>"
				aria-label="<?php echo esc_attr( $p->post_title ); ?>"
			>
				<button type="button" class="uf-aperture__close" data-uf-aperture-close aria-label="<?php esc_attr_e( 'Close', 'utility-for-generatepress' ); ?>">
					<?php echo UTILFOGE_Admin_UI::icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</button>
				<div class="uf-aperture__content">
					<?php echo do_blocks( $p->post_content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Privileged block markup. ?>
				</div>
			</dialog>
			<?php
		}
	}

	/**
	 * Handle duplicate / toggle / trash actions.
	 */
	public function handle_row_action() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_aperture_row_action' );

		$pid = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$op  = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$p   = get_post( $pid );

		if ( $p && self::POST_TYPE === $p->post_type ) {
			if ( 'trash' === $op ) {
				wp_trash_post( $pid );
			} elseif ( 'toggle' === $op ) {
				wp_update_post( array( 'ID' => $pid, 'post_status' => 'publish' === $p->post_status ? 'draft' : 'publish' ) );
			} elseif ( 'duplicate' === $op ) {
				$new_id = wp_insert_post(
					array(
						'post_type'    => self::POST_TYPE,
						'post_title'   => $p->post_title . ' (Copy)',
						'post_content' => wp_slash( $p->post_content ),
						'post_status'  => 'draft',
					)
				);
				if ( $new_id && ! is_wp_error( $new_id ) ) {
					foreach ( array( self::META_TYPE, self::META_TRIGGER, self::META_SELECTOR, self::META_DELAY, self::META_CONDITION, self::META_BACKDROP ) as $mk ) {
						update_post_meta( $new_id, $mk, get_post_meta( $pid, $mk, true ) );
					}
				}
			}
		}

		wp_safe_redirect( add_query_arg( 'aperture_status', 'updated', admin_url( 'admin.php?page=utilfoge-aperture' ) ) );
		exit;
	}

	/**
	 * Export all Aperture overlays as JSON download.
	 */
	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_aperture_export' );

		$posts = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1 ) );
		$items = array();
		foreach ( $posts as $p ) {
			$items[] = array(
				'title'    => $p->post_title,
				'slug'     => $p->post_name,
				'status'   => $p->post_status,
				'content'  => $p->post_content,
				'type'     => get_post_meta( $p->ID, self::META_TYPE, true ) ?: 'standard',
				'trigger'  => get_post_meta( $p->ID, self::META_TRIGGER, true ) ?: 'click',
				'selector' => get_post_meta( $p->ID, self::META_SELECTOR, true ),
				'delay'    => (int) get_post_meta( $p->ID, self::META_DELAY, true ),
				'backdrop' => get_post_meta( $p->ID, self::META_BACKDROP, true ),
			);
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="utilfoge-aperture-overlays.json"' );
		echo wp_json_encode( array( 'schema' => 'utilfoge-aperture/v1', 'items' => $items ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Import Aperture overlays from JSON file or textarea.
	 */
	public function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_aperture_import' );

		$raw = '';
		if ( ! empty( $_FILES['import_file']['tmp_name'] ) && is_uploaded_file( $_FILES['import_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw = (string) file_get_contents( $_FILES['import_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		} elseif ( isset( $_POST['import_json'] ) ) {
			$raw = (string) wp_unslash( $_POST['import_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		$decoded = json_decode( $raw, true );
		$items   = ( is_array( $decoded ) && isset( $decoded['items'] ) && is_array( $decoded['items'] ) ) ? $decoded['items'] : ( is_array( $decoded ) ? $decoded : array() );
		$mode    = isset( $_POST['conflict_mode'] ) ? sanitize_key( wp_unslash( $_POST['conflict_mode'] ) ) : 'skip';
		$status  = 'invalid';

		if ( ! empty( $items ) ) {
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) || empty( $item['title'] ) ) {
					continue;
				}
				$existing = get_page_by_path( sanitize_title( (string) ( $item['slug'] ?? $item['title'] ) ), OBJECT, self::POST_TYPE );
				if ( $existing && 'skip' === $mode ) {
					continue;
				}
				$data = array(
					'post_type'    => self::POST_TYPE,
					'post_title'   => sanitize_text_field( (string) $item['title'] ),
					'post_name'    => sanitize_title( (string) ( $item['slug'] ?? $item['title'] ) ),
					'post_content' => wp_slash( (string) ( $item['content'] ?? '' ) ),
					'post_status'  => in_array( (string) ( $item['status'] ?? 'draft' ), array( 'publish', 'draft' ), true ) ? (string) $item['status'] : 'draft',
				);
				if ( $existing ) {
					$data['ID'] = $existing->ID;
					$pid        = wp_update_post( $data );
				} else {
					$pid = wp_insert_post( $data );
				}
				if ( $pid && ! is_wp_error( $pid ) ) {
					update_post_meta( $pid, self::META_TYPE, sanitize_key( (string) ( $item['type'] ?? 'standard' ) ) );
					update_post_meta( $pid, self::META_TRIGGER, sanitize_key( (string) ( $item['trigger'] ?? 'click' ) ) );
					update_post_meta( $pid, self::META_SELECTOR, sanitize_text_field( (string) ( $item['selector'] ?? '' ) ) );
					update_post_meta( $pid, self::META_DELAY, absint( $item['delay'] ?? 0 ) );
					update_post_meta( $pid, self::META_BACKDROP, ( isset( $item['backdrop'] ) && '0' === (string) $item['backdrop'] ) ? '0' : '1' );
				}
			}
			$status = 'imported';
		}

		wp_safe_redirect( add_query_arg( 'aperture_status', $status, admin_url( 'admin.php?page=utilfoge-aperture' ) ) );
		exit;
	}

	/**
	 * Handle Aperture category create / delete.
	 */
	public function handle_save_category() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_aperture_cat' );

		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'add';
		if ( 'delete' === $op && ! empty( $_POST['term_id'] ) ) {
			wp_delete_term( absint( wp_unslash( $_POST['term_id'] ) ), self::TAXONOMY );
		} elseif ( 'add' === $op && ! empty( $_POST['term_name'] ) ) {
			wp_insert_term( sanitize_text_field( wp_unslash( $_POST['term_name'] ) ), self::TAXONOMY );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-aperture&tab=categories' ) );
		exit;
	}

	/**
	 * Render Foundry > Aperture `.gp-admin-page` screen matching GB Pro Overlay Panels.
	 */
	public function render_admin_page() {
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overlays'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['aperture_status'] ) ? sanitize_key( wp_unslash( $_GET['aperture_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$posts  = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 200, 'orderby' => 'modified', 'order' => 'DESC' ) );
		$terms  = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) );
		$terms  = is_wp_error( $terms ) ? array() : $terms;
		$types  = self::get_types();
		$counts = array( 'standard' => 0, 'anchored' => 0, 'mega-menu' => 0 );
		foreach ( $posts as $p ) {
			$t = (string) ( get_post_meta( $p->ID, self::META_TYPE, true ) ?: 'standard' );
			if ( isset( $counts[ $t ] ) ) {
				++$counts[ $t ];
			}
		}
		?>
		<div class="gp-admin-page">
			<?php
			UTILFOGE_Admin_UI::render_page_header(
				__( 'Aperture', 'utility-for-generatepress' ),
				array(
					array( 'key' => 'overlays', 'label' => __( 'Overlay panels', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-aperture&tab=overlays' ) ),
					array( 'key' => 'categories', 'label' => __( 'Categories', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-aperture&tab=categories' ) ),
				),
				$tab
			);
			?>
			<main class="gp-admin-page__main">
				<?php if ( 'imported' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Overlay panels imported', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Invalid JSON payload', 'utility-for-generatepress' ); ?></div>
				<?php endif; ?>

				<?php if ( 'categories' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Aperture', 'utility-for-generatepress' ),
							'headline' => __( 'Organize overlay panels by category', 'utility-for-generatepress' ),
							'lede'     => __( 'Keep modals, popovers, and mega menus tidy across larger sites.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface gp-surface--padded">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:12px;margin-bottom:24px;">
								<input type="hidden" name="action" value="utilfoge_aperture_save_cat" />
								<input type="hidden" name="op" value="add" />
								<?php wp_nonce_field( 'utilfoge_aperture_cat' ); ?>
								<input type="text" name="term_name" class="gp-text-input gp-text-input--medium" placeholder="<?php esc_attr_e( 'Category name', 'utility-for-generatepress' ); ?>" style="max-width:320px;" required />
								<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Add category', 'utility-for-generatepress' ); ?></button>
							</form>
							<div class="gp-table" style="--gp-table-columns: 1fr 120px 64px; --gp-table-align: left;">
								<div class="gp-table__header">
									<span class="gp-section-label"><?php esc_html_e( 'Name', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Items', 'utility-for-generatepress' ); ?></span>
									<span></span>
								</div>
								<?php if ( empty( $terms ) ) : ?>
									<div class="gp-table-empty"><?php esc_html_e( 'No categories yet', 'utility-for-generatepress' ); ?></div>
								<?php else : ?>
									<?php foreach ( $terms as $idx => $term ) : ?>
										<div class="gp-table-row <?php echo 0 === $idx ? 'gp-table-row--first' : ''; ?>">
											<div class="gp-table-row__title"><?php echo esc_html( $term->name ); ?></div>
											<div class="gp-table-row__cell uf-mono"><?php echo esc_html( (string) $term->count ); ?></div>
											<div class="gp-table-row__action">
												<?php
												UTILFOGE_Admin_UI::render_overflow_menu(
													array(
														array( 'label' => __( 'Delete', 'utility-for-generatepress' ), 'destructive' => true, 'form_action' => 'utilfoge_aperture_save_cat', 'nonce_action' => 'utilfoge_aperture_cat', 'hidden_fields' => array( 'op' => 'delete', 'term_id' => $term->term_id ) ),
													)
												);
												?>
											</div>
										</div>
									<?php endforeach; ?>
								<?php endif; ?>
							</div>
						</div>
					</div>
				<?php else : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'        => __( 'Aperture', 'utility-for-generatepress' ),
							'headline'       => __( 'Create popups, popovers, and mega menus with blocks', 'utility-for-generatepress' ),
							'lede'           => __( 'Choose how each panel opens, where it appears, and the Clause condition that displays it.', 'utility-for-generatepress' ),
							'overflow_items' => array(
								array( 'label' => __( 'Import from file...', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-open-modal' => 'uf-aperture-import-modal' ) ),
								array( 'label' => __( 'Export all', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_aperture_export' ), 'utilfoge_aperture_export' ) ),
							),
							'primary'        => array( 'label' => __( 'Add new', 'utility-for-generatepress' ), 'href' => admin_url( 'post-new.php?post_type=' . self::POST_TYPE . '&aperture_type=standard' ) ),
							'split_items'    => array(
								array( 'label' => __( 'Standard', 'utility-for-generatepress' ), 'description' => __( 'Centered modal built on native HTML dialog.', 'utility-for-generatepress' ), 'href' => admin_url( 'post-new.php?post_type=' . self::POST_TYPE . '&aperture_type=standard' ) ),
								array( 'label' => __( 'Anchored', 'utility-for-generatepress' ), 'description' => __( 'Lightweight popover attached to a trigger.', 'utility-for-generatepress' ), 'href' => admin_url( 'post-new.php?post_type=' . self::POST_TYPE . '&aperture_type=anchored' ) ),
								array( 'label' => __( 'Mega menu', 'utility-for-generatepress' ), 'description' => __( 'Wide dropdown or off-canvas navigation panel.', 'utility-for-generatepress' ), 'href' => admin_url( 'post-new.php?post_type=' . self::POST_TYPE . '&aperture_type=mega-menu' ) ),
							),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface" data-uf-filter-table>
							<div class="gp-table__toolbar">
								<div class="gp-filter-tabs">
									<button type="button" class="gp-filter-tabs__tab is-active" data-uf-filter-tab="all"><?php esc_html_e( 'All', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) count( $posts ) ); ?></span></button>
									<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="standard"><?php esc_html_e( 'Standard', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $counts['standard'] ); ?></span></button>
									<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="anchored"><?php esc_html_e( 'Anchored', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $counts['anchored'] ); ?></span></button>
									<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="mega-menu"><?php esc_html_e( 'Mega menu', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $counts['mega-menu'] ); ?></span></button>
								</div>
								<div class="gp-table-toolbar__controls">
									<?php if ( ! empty( $terms ) ) : ?>
										<div class="gp-select gp-select--small">
											<select class="gp-select__control" data-uf-filter-select="category" aria-label="<?php esc_attr_e( 'Filter by category', 'utility-for-generatepress' ); ?>">
												<option value=""><?php esc_html_e( 'All categories', 'utility-for-generatepress' ); ?></option>
												<?php foreach ( $terms as $term ) : ?>
													<option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?></option>
												<?php endforeach; ?>
											</select>
											<span class="gp-select__chevron" aria-hidden="true"></span>
										</div>
									<?php endif; ?>
									<input type="search" class="gp-search-field" placeholder="<?php esc_attr_e( 'Search', 'utility-for-generatepress' ); ?>" data-uf-search />
								</div>
							</div>

							<div class="gp-table" style="--gp-table-columns: 1.6fr 120px 1fr 1.2fr 48px; --gp-table-align: left;">
								<div class="gp-table__header">
									<span class="gp-section-label"><?php esc_html_e( 'Name', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Type', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Display condition', 'utility-for-generatepress' ); ?></span>
									<span></span>
								</div>
								<?php foreach ( $posts as $idx => $p ) :
									$type     = (string) ( get_post_meta( $p->ID, self::META_TYPE, true ) ?: 'standard' );
									$cond_id  = (int) get_post_meta( $p->ID, self::META_CONDITION, true );
									$cond_p   = $cond_id ? get_post( $cond_id ) : null;
									$p_terms  = wp_get_post_terms( $p->ID, self::TAXONOMY );
									$cat_name = ( ! is_wp_error( $p_terms ) && ! empty( $p_terms ) ) ? $p_terms[0]->name : '';
									$cat_slug = ( ! is_wp_error( $p_terms ) && ! empty( $p_terms ) ) ? $p_terms[0]->slug : '';
									$edit_url = admin_url( 'post.php?post=' . $p->ID . '&action=edit' );
									?>
									<div class="gp-table-row <?php echo 0 === $idx ? 'gp-table-row--first' : ''; ?>" data-uf-row data-uf-tabs="<?php echo esc_attr( $type . ' ' . $p->post_status ); ?>" data-uf-category="<?php echo esc_attr( $cat_slug ); ?>" data-uf-search-text="<?php echo esc_attr( strtolower( $p->post_title . ' ' . $type . ' ' . $cat_name ) ); ?>">
										<div>
											<div class="gp-table-row__title">
												<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $p->post_title ?: __( '(untitled)', 'utility-for-generatepress' ) ); ?></a>
												<?php if ( 'draft' === $p->post_status ) : ?>
													<span class="gp-status-line"><span class="gp-status-dot gp-status-dot--idle"></span><?php esc_html_e( 'Draft', 'utility-for-generatepress' ); ?></span>
												<?php endif; ?>
											</div>
											<div class="gp-table-row__meta uf-mono"><?php echo esc_html( 'data-aperture="' . $p->ID . '"' ); ?></div>
										</div>
										<div class="gp-table-row__cell"><?php echo esc_html( $types[ $type ] ?? ucfirst( $type ) ); ?></div>
										<div class="gp-table-row__cell <?php echo '' === $cat_name ? 'is-empty' : ''; ?>"><?php echo '' !== $cat_name ? esc_html( $cat_name ) : '–'; ?></div>
										<div class="gp-table-row__cell <?php echo ! $cond_p ? 'is-empty' : ''; ?>">
											<?php if ( $cond_p ) : ?>
												<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $cond_p->ID . '&action=edit' ) ); ?>" style="color:var(--gp-accent);text-decoration:none;"><?php echo esc_html( $cond_p->post_title ); ?></a>
											<?php else : ?>
												–
											<?php endif; ?>
										</div>
										<div class="gp-table-row__action">
											<?php
											UTILFOGE_Admin_UI::render_overflow_menu(
												array(
													array( 'label' => __( 'Edit', 'utility-for-generatepress' ), 'href' => $edit_url ),
													array( 'label' => __( 'Copy trigger attribute', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-copy' => 'data-aperture="' . $p->ID . '"' ) ),
													array( 'label' => __( 'Duplicate', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_aperture_row_action', 'nonce_action' => 'utilfoge_aperture_row_action', 'hidden_fields' => array( 'post_id' => $p->ID, 'op' => 'duplicate' ) ),
													array( 'label' => 'publish' === $p->post_status ? __( 'Move to draft', 'utility-for-generatepress' ) : __( 'Publish', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_aperture_row_action', 'nonce_action' => 'utilfoge_aperture_row_action', 'hidden_fields' => array( 'post_id' => $p->ID, 'op' => 'toggle' ) ),
													array( 'label' => __( 'Trash', 'utility-for-generatepress' ), 'destructive' => true, 'form_action' => 'utilfoge_aperture_row_action', 'nonce_action' => 'utilfoge_aperture_row_action', 'hidden_fields' => array( 'post_id' => $p->ID, 'op' => 'trash' ) ),
												)
											);
											?>
										</div>
									</div>
								<?php endforeach; ?>
								<div class="gp-table-empty" data-uf-empty <?php echo ! empty( $posts ) ? 'hidden' : ''; ?>>
									<strong><?php esc_html_e( 'No overlay panels yet', 'utility-for-generatepress' ); ?></strong>
									<span><?php esc_html_e( 'Create a Standard modal, Anchored popover, or Mega menu panel.', 'utility-for-generatepress' ); ?></span>
								</div>
							</div>
						</div>
					</div>
					<?php
					UTILFOGE_Admin_UI::render_import_modal(
						'uf-aperture-import-modal',
						__( 'Import Aperture overlays', 'utility-for-generatepress' ),
						'utilfoge_aperture_import',
						'utilfoge_aperture_import',
						__( 'Upload or paste a JSON file exported from Aperture.', 'utility-for-generatepress' )
					);
					?>
				<?php endif; ?>
			</main>
		</div>
		<?php
	}
}
