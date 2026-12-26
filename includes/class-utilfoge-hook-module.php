<?php
/**
 * Utilfoge Hook Module (Auto-Fallback when GP Premium is inactive).
 *
 * Provides Gutenberg-powered Header, Footer, Top Bar, After Content,
 * and custom GeneratePress hooks with Display Conditions. Immediately
 * yields/hides whenever `GP_PREMIUM_VERSION` is defined.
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
			'wp_head'                   => __( 'Head (wp_head)', 'utility-for-generatepress' ),
			'generate_before_header'    => __( 'Before Header', 'utility-for-generatepress' ),
			'generate_header'           => __( 'Site Header (replaces default)', 'utility-for-generatepress' ),
			'generate_after_header'     => __( 'After Header / Top Bar', 'utility-for-generatepress' ),
			'generate_before_content'   => __( 'Before Content', 'utility-for-generatepress' ),
			'generate_after_content'    => __( 'After Content', 'utility-for-generatepress' ),
			'generate_before_footer'    => __( 'Before Footer', 'utility-for-generatepress' ),
			'generate_footer'           => __( 'Site Footer (replaces default)', 'utility-for-generatepress' ),
			'generate_after_footer'     => __( 'After Footer', 'utility-for-generatepress' ),
		);
	}

	/**
	 * Register hooks.
	 */
	public function init() {
		if ( ! self::should_activate() ) {
			return;
		}

		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta_box' ) );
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
					'name'          => __( 'Inlay Hooks (Foundry)', 'utility-for-generatepress' ),
					'singular_name' => __( 'Inlay Hook', 'utility-for-generatepress' ),
					'add_new_item'  => __( 'Add New Inlay Hook', 'utility-for-generatepress' ),
					'edit_item'     => __( 'Edit Inlay Hook', 'utility-for-generatepress' ),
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
	 * Register hook configuration meta box.
	 */
	public function register_meta_box() {
		add_meta_box(
			'utilfoge_hook_config',
			__( 'Hook & Display Conditions', 'utility-for-generatepress' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * Render meta box controls.
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'utilfoge_hook_meta_save', 'utilfoge_hook_meta_nonce' );

		$hook_type = get_post_meta( $post->ID, '_utilfoge_inlay_type', true );
		$hook_name = get_post_meta( $post->ID, '_utilfoge_hook_name', true );
		$priority  = get_post_meta( $post->ID, '_utilfoge_hook_priority', true );
		$location  = get_post_meta( $post->ID, '_utilfoge_display_location', true );
		$target_id = get_post_meta( $post->ID, '_utilfoge_display_ids', true );

		if ( '' === $hook_type ) {
			$hook_type = 'block';
		}
		if ( '' === $hook_name ) {
			$hook_name = 'generate_before_footer';
		}
		if ( '' === $priority ) {
			$priority = 10;
		}
		if ( '' === $location ) {
			$location = 'entire_site';
		}
		$public_cpts = get_post_types(
			array(
				'public'   => true,
				'_builtin' => false,
			),
			'objects'
		);
		$file_slug = $post->post_name ? sanitize_file_name( $post->post_name ) : 'my-hook-' . (int) $post->ID;
		?>
		<p>
			<label for="utilfoge_inlay_type"><strong><?php esc_html_e( 'Inlay Type (No eval())', 'utility-for-generatepress' ); ?></strong></label><br/>
			<select id="utilfoge_inlay_type" name="utilfoge_inlay_type" style="width:100%;">
				<option value="block" <?php selected( $hook_type, 'block' ); ?>><?php esc_html_e( 'Gutenberg Blocks (default)', 'utility-for-generatepress' ); ?></option>
				<option value="html" <?php selected( $hook_type, 'html' ); ?>><?php esc_html_e( 'HTML Snippet', 'utility-for-generatepress' ); ?></option>
				<option value="css" <?php selected( $hook_type, 'css' ); ?>><?php esc_html_e( 'Inline CSS (<style>)', 'utility-for-generatepress' ); ?></option>
				<option value="js" <?php selected( $hook_type, 'js' ); ?>><?php esc_html_e( 'Inline JS (<script>)', 'utility-for-generatepress' ); ?></option>
			</select>
		</p>
		<p>
			<label for="utilfoge_hook_name"><strong><?php esc_html_e( 'GeneratePress Hook', 'utility-for-generatepress' ); ?></strong></label><br/>
			<select id="utilfoge_hook_name" name="utilfoge_hook_name" style="width:100%;">
				<?php foreach ( self::get_supported_hooks() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $hook_name, $key ); ?>>
						<?php echo esc_html( $label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="utilfoge_hook_priority"><strong><?php esc_html_e( 'Priority', 'utility-for-generatepress' ); ?></strong></label><br/>
			<input type="number" id="utilfoge_hook_priority" name="utilfoge_hook_priority" value="<?php echo esc_attr( (int) $priority ); ?>" min="1" max="999" style="width:100%;" />
		</p>
		<p>
			<label for="utilfoge_display_location"><strong><?php esc_html_e( 'Display Location', 'utility-for-generatepress' ); ?></strong></label><br/>
			<select id="utilfoge_display_location" name="utilfoge_display_location" style="width:100%;">
				<option value="entire_site" <?php selected( $location, 'entire_site' ); ?>><?php esc_html_e( 'Entire Site', 'utility-for-generatepress' ); ?></option>
				<option value="front_page" <?php selected( $location, 'front_page' ); ?>><?php esc_html_e( 'Front Page Only', 'utility-for-generatepress' ); ?></option>
				<option value="pages" <?php selected( $location, 'pages' ); ?>><?php esc_html_e( 'All Pages', 'utility-for-generatepress' ); ?></option>
				<option value="posts" <?php selected( $location, 'posts' ); ?>><?php esc_html_e( 'Single Posts', 'utility-for-generatepress' ); ?></option>
				<option value="archive" <?php selected( $location, 'archive' ); ?>><?php esc_html_e( 'Archives', 'utility-for-generatepress' ); ?></option>
				<option value="specific_ids" <?php selected( $location, 'specific_ids' ); ?>><?php esc_html_e( 'Specific Post/Page IDs', 'utility-for-generatepress' ); ?></option>
				<?php if ( ! empty( $public_cpts ) ) : ?>
					<optgroup label="<?php esc_attr_e( 'Custom Post Types', 'utility-for-generatepress' ); ?>">
						<?php foreach ( $public_cpts as $cpt_slug => $cpt_obj ) : ?>
							<option value="<?php echo esc_attr( 'singular_' . $cpt_slug ); ?>" <?php selected( $location, 'singular_' . $cpt_slug ); ?>>
								<?php echo esc_html( sprintf( /* translators: %s: post type label */ __( 'Single: %s', 'utility-for-generatepress' ), $cpt_obj->labels->singular_name ) ); ?>
							</option>
							<option value="<?php echo esc_attr( 'archive_' . $cpt_slug ); ?>" <?php selected( $location, 'archive_' . $cpt_slug ); ?>>
								<?php echo esc_html( sprintf( /* translators: %s: post type label */ __( 'Archive: %s', 'utility-for-generatepress' ), $cpt_obj->labels->name ) ); ?>
							</option>
						<?php endforeach; ?>
					</optgroup>
				<?php endif; ?>
			</select>
		</p>
		<p>
			<label for="utilfoge_display_ids"><strong><?php esc_html_e( 'Specific IDs (comma-separated)', 'utility-for-generatepress' ); ?></strong></label><br/>
			<input type="text" id="utilfoge_display_ids" name="utilfoge_display_ids" value="<?php echo esc_attr( (string) $target_id ); ?>" placeholder="12, 45" style="width:100%;" />
		</p>
		<hr/>
		<p class="description" style="font-size:11px;line-height:1.45;">
			<strong><?php esc_html_e( 'Need custom PHP?', 'utility-for-generatepress' ); ?></strong>
			<?php
			printf(
				/* translators: %s: template file path */
				esc_html__( 'For security and WordPress.org compliance, Inlay never runs eval() from the database. Place version-controlled PHP hooks at %s and require them from your child theme functions.php.', 'utility-for-generatepress' ),
				'<code>utilfoge-hooks/' . esc_html( $file_slug ) . '.php</code>'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Persist hook metadata.
	 *
	 * @param int $post_id Saved post ID.
	 */
	public function save_meta_box( $post_id ) {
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
		if ( isset( $_POST['utilfoge_display_location'] ) ) {
			update_post_meta( $post_id, '_utilfoge_display_location', sanitize_key( wp_unslash( $_POST['utilfoge_display_location'] ) ) );
		}
		if ( isset( $_POST['utilfoge_display_ids'] ) ) {
			update_post_meta( $post_id, '_utilfoge_display_ids', sanitize_text_field( wp_unslash( $_POST['utilfoge_display_ids'] ) ) );
		}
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
			$location   = (string) get_post_meta( $el->ID, '_utilfoge_display_location', true );
			$target_ids = (string) get_post_meta( $el->ID, '_utilfoge_display_ids', true );
			if ( ! $this->matches_location( $location, $target_ids ) ) {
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

			// Replace default GeneratePress header/footer cleanly using exact GP priorities
			// without touching `generate_navigation_position` or mobile header hooks.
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
	 * Evaluate Display Conditions against the current query.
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
