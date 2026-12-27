<?php
/**
 * Clause Module: Reusable Display Conditions (Foundry > Build > Clause).
 *
 * Schema-aligned with GenerateBlocks Pro `gblocks_condition`:
 * - Reusable condition sets stored as CPT `utilfoge_condition` (`show_in_menu => false`).
 * - Shared evaluator `UTILFOGE_Clause_Module::evaluate( $condition_id )` used by
 *   Inlay, Aperture (Overlay Panels), and GenerateBlocks Block Visibility (`render_block`).
 * - `.gp-admin-page` list UI matching GB Pro Conditions (`NAME · CATEGORY · RULES · UPDATED · ⋮`).
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Clause_Module {

	const POST_TYPE = 'utilfoge_condition';
	const TAXONOMY  = 'utilfoge_clause_cat';
	const META_RULES = '_utilfoge_clause_rules';
	const META_LOGIC = '_utilfoge_clause_logic';

	/**
	 * Whether Clause should run.
	 *
	 * @return bool
	 */
	public static function should_activate() {
		return class_exists( 'UTILFOGE_Foundry' )
			? UTILFOGE_Foundry::is_active()
			: ( ! defined( 'GP_PREMIUM_VERSION' ) && ! defined( 'GENERATEBLOCKS_PRO_VERSION' ) );
	}

	/**
	 * Supported rule types grouped cleanly for select menus.
	 *
	 * @return array<string, string>
	 */
	public static function get_rule_types() {
		$types = array(
			'entire_site'  => __( 'Entire site', 'utility-for-generatepress' ),
			'front_page'   => __( 'Front page', 'utility-for-generatepress' ),
			'blog_home'    => __( 'Blog posts index', 'utility-for-generatepress' ),
			'all_pages'    => __( 'All pages', 'utility-for-generatepress' ),
			'all_posts'    => __( 'All single posts', 'utility-for-generatepress' ),
			'archive'      => __( 'All archives', 'utility-for-generatepress' ),
			'search'       => __( 'Search results', 'utility-for-generatepress' ),
			'not_found'    => __( '404 page', 'utility-for-generatepress' ),
			'specific_ids' => __( 'Specific post IDs', 'utility-for-generatepress' ),
			'logged_in'    => __( 'User is logged in', 'utility-for-generatepress' ),
			'logged_out'   => __( 'User is logged out', 'utility-for-generatepress' ),
			'user_role'    => __( 'User has role', 'utility-for-generatepress' ),
			'url_contains' => __( 'Request URL contains', 'utility-for-generatepress' ),
			'language'     => __( 'Language code', 'utility-for-generatepress' ),
		);

		$cpts = get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' );
		foreach ( $cpts as $slug => $obj ) {
			$types[ 'singular_' . $slug ] = sprintf(
				/* translators: %s: CPT singular label */
				__( 'Single: %s', 'utility-for-generatepress' ),
				$obj->labels->singular_name
			);
			$types[ 'archive_' . $slug ] = sprintf(
				/* translators: %s: CPT plural label */
				__( 'Archive: %s', 'utility-for-generatepress' ),
				$obj->labels->name
			);
		}

		return $types;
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
		add_action( 'load-post.php', array( $this, 'redirect_to_custom_editor' ) );
		add_action( 'load-post-new.php', array( $this, 'redirect_to_custom_editor' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta_box' ) );
		add_action( 'admin_post_utilfoge_clause_create_preset', array( $this, 'handle_create_preset' ) );
		add_action( 'admin_post_utilfoge_clause_save_editor', array( $this, 'handle_save_editor' ) );
		add_action( 'admin_post_utilfoge_clause_row_action', array( $this, 'handle_row_action' ) );
		add_action( 'admin_post_utilfoge_clause_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_utilfoge_clause_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_utilfoge_clause_save_cat', array( $this, 'handle_save_category' ) );

		// Shared Block Visibility integration for GenerateBlocks blocks.
		add_filter( 'register_block_type_args', array( $this, 'register_block_condition_attr' ), 20, 2 );
		add_filter( 'render_block', array( $this, 'filter_block_visibility' ), 15, 2 );
	}

	/**
	 * Register `utilfoge_condition` CPT & category taxonomy.
	 */
	public function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Clause', 'utility-for-generatepress' ),
					'singular_name' => __( 'Condition Set', 'utility-for-generatepress' ),
					'add_new_item'  => __( 'Add Condition Set', 'utility-for-generatepress' ),
					'edit_item'     => __( 'Edit Condition Set', 'utility-for-generatepress' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => false,
				'show_in_rest'    => true,
				'supports'        => array( 'title' ),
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
	 * Register `utilfogeConditionId` attribute on GenerateBlocks blocks.
	 *
	 * @param array  $args Block args.
	 * @param string $name Block name.
	 * @return array
	 */
	public function register_block_condition_attr( $args, $name ) {
		if ( 0 !== strpos( (string) $name, 'generateblocks/' ) ) {
			return $args;
		}
		if ( ! isset( $args['attributes'] ) || ! is_array( $args['attributes'] ) ) {
			$args['attributes'] = array();
		}
		$args['attributes']['utilfogeConditionId'] = array(
			'type'    => 'number',
			'default' => 0,
		);
		$args['attributes']['utilfogeConditionInvert'] = array(
			'type'    => 'boolean',
			'default' => false,
		);
		return $args;
	}

	/**
	 * Hide/show GenerateBlocks blocks according to assigned Clause condition set.
	 *
	 * @param string $html  Rendered block HTML.
	 * @param array  $block Parsed block.
	 * @return string
	 */
	public function filter_block_visibility( $html, $block ) {
		if ( is_admin() || empty( $html ) || empty( $block['blockName'] ) || 0 !== strpos( (string) $block['blockName'], 'generateblocks/' ) ) {
			return $html;
		}
		$cond_id = isset( $block['attrs']['utilfogeConditionId'] ) ? absint( $block['attrs']['utilfogeConditionId'] ) : 0;
		if ( ! $cond_id ) {
			return $html;
		}
		$invert  = ! empty( $block['attrs']['utilfogeConditionInvert'] );
		$matched = self::evaluate( $cond_id );
		if ( $invert ) {
			$matched = ! $matched;
		}
		return $matched ? $html : '';
	}

	/**
	 * Return list of published/draft Clause condition sets for dropdown pickers.
	 *
	 * @return array<int, array{id: int, title: string, status: string}>
	 */
	public static function get_condition_choices() {
		if ( ! post_type_exists( self::POST_TYPE ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$out = array();
		foreach ( $posts as $p ) {
			$out[] = array(
				'id'     => (int) $p->ID,
				'title'  => $p->post_title ?: ( 'Condition #' . $p->ID ),
				'status' => $p->post_status,
			);
		}
		return $out;
	}

	/**
	 * Return stored rules array for a condition set.
	 *
	 * @param int $condition_id Condition post ID.
	 * @return array<int, array{type: string, value: string}>
	 */
	public static function get_rules( $condition_id ) {
		$rules = get_post_meta( absint( $condition_id ), self::META_RULES, true );
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Evaluate a Clause condition set against the current WordPress request.
	 *
	 * @param int $condition_id Condition post ID.
	 * @return bool
	 */
	public static function evaluate( $condition_id ) {
		$cid  = absint( $condition_id );
		$post = get_post( $cid );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return true;
		}

		$rules = self::get_rules( $cid );
		if ( empty( $rules ) ) {
			return true;
		}

		$logic = 'all' === get_post_meta( $cid, self::META_LOGIC, true ) ? 'all' : 'any';

		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$matched = self::evaluate_single_rule(
				sanitize_key( (string) ( $rule['type'] ?? '' ) ),
				(string) ( $rule['value'] ?? '' )
			);

			if ( 'any' === $logic && $matched ) {
				return true;
			}
			if ( 'all' === $logic && ! $matched ) {
				return false;
			}
		}

		return 'all' === $logic;
	}

	/**
	 * Evaluate one rule tuple.
	 *
	 * @param string $type  Rule type key.
	 * @param string $value Optional value (IDs, role, URL substring, lang).
	 * @return bool
	 */
	private static function evaluate_single_rule( $type, $value = '' ) {
		switch ( $type ) {
			case 'entire_site':
				return true;
			case 'front_page':
				return is_front_page();
			case 'blog_home':
				return is_home();
			case 'all_pages':
				return is_page();
			case 'all_posts':
				return is_singular( 'post' );
			case 'archive':
				return is_archive();
			case 'search':
				return is_search();
			case 'not_found':
				return is_404();
			case 'specific_ids':
				$ids = array_filter( array_map( 'absint', explode( ',', $value ) ) );
				return ! empty( $ids ) && is_singular() && in_array( get_queried_object_id(), $ids, true );
			case 'logged_in':
				return is_user_logged_in();
			case 'logged_out':
				return ! is_user_logged_in();
			case 'user_role':
				if ( ! is_user_logged_in() ) {
					return false;
				}
				$user = wp_get_current_user();
				return in_array( sanitize_key( $value ), (array) $user->roles, true );
			case 'url_contains':
				$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
				return '' !== $value && false !== stripos( $uri, $value );
			case 'language':
				$target = strtolower( trim( $value ) );
				if ( '' === $target ) {
					return true;
				}
				if ( function_exists( 'pll_current_language' ) ) {
					return strtolower( (string) pll_current_language( 'slug' ) ) === $target;
				}
				if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
					return strtolower( (string) ICL_LANGUAGE_CODE ) === $target;
				}
				return 0 === strpos( strtolower( (string) get_locale() ), $target );
			default:
				if ( 0 === strpos( $type, 'singular_' ) ) {
					$cpt = sanitize_key( substr( $type, 9 ) );
					return '' !== $cpt && post_type_exists( $cpt ) && is_singular( $cpt );
				}
				if ( 0 === strpos( $type, 'archive_' ) ) {
					$cpt = sanitize_key( substr( $type, 8 ) );
					return '' !== $cpt && post_type_exists( $cpt ) && is_post_type_archive( $cpt );
				}
				return false;
		}
	}

	/**
	 * Register Clause Rule Builder meta box.
	 */
	public function register_meta_box() {
		add_meta_box(
			'utilfoge_clause_builder',
			__( 'Condition Rules', 'utility-for-generatepress' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render Clause Rule Builder UI inside post editor.
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'utilfoge_clause_save', 'utilfoge_clause_nonce' );
		$logic = 'all' === get_post_meta( $post->ID, self::META_LOGIC, true ) ? 'all' : 'any';
		$rules = self::get_rules( $post->ID );
		if ( empty( $rules ) ) {
			$rules = array( array( 'type' => 'entire_site', 'value' => '' ) );
		}
		$types     = self::get_rule_types();
		$terms     = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) );
		$cur_terms = wp_get_post_terms( $post->ID, self::TAXONOMY, array( 'fields' => 'ids' ) );
		$cur_cat   = ( ! is_wp_error( $cur_terms ) && ! empty( $cur_terms ) ) ? (int) $cur_terms[0] : 0;
		?>
		<div style="display:grid;gap:16px;padding:8px 0;">
			<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:center;">
				<label>
					<strong><?php esc_html_e( 'Match', 'utility-for-generatepress' ); ?></strong>
					<select name="utilfoge_clause_logic" style="margin-left:8px;">
						<option value="any" <?php selected( $logic, 'any' ); ?>><?php esc_html_e( 'Any rule (OR)', 'utility-for-generatepress' ); ?></option>
						<option value="all" <?php selected( $logic, 'all' ); ?>><?php esc_html_e( 'All rules (AND)', 'utility-for-generatepress' ); ?></option>
					</select>
				</label>
				<label>
					<strong><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></strong>
					<select name="utilfoge_clause_cat" style="margin-left:8px;">
						<option value="0"><?php esc_html_e( 'None', 'utility-for-generatepress' ); ?></option>
						<?php if ( ! is_wp_error( $terms ) ) : ?>
							<?php foreach ( $terms as $term ) : ?>
								<option value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php selected( $cur_cat, (int) $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
				</label>
			</div>

			<div id="uf-clause-rules" style="display:flex;flex-direction:column;gap:8px;">
				<?php foreach ( $rules as $rule ) : ?>
					<div class="uf-clause-rule-row" style="display:grid;grid-template-columns:220px 1fr auto;gap:8px;align-items:center;">
						<select name="utilfoge_rule_type[]">
							<?php foreach ( $types as $tk => $tl ) : ?>
								<option value="<?php echo esc_attr( $tk ); ?>" <?php selected( $rule['type'] ?? '', $tk ); ?>><?php echo esc_html( $tl ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" name="utilfoge_rule_value[]" value="<?php echo esc_attr( (string) ( $rule['value'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Value (for IDs, role, URL, language)', 'utility-for-generatepress' ); ?>" />
						<button type="button" class="button" onclick="if(document.querySelectorAll('.uf-clause-rule-row').length>1){this.closest('.uf-clause-rule-row').remove();}"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>

			<div>
				<button type="button" class="button" onclick="var c=document.getElementById('uf-clause-rules'),r=c.querySelector('.uf-clause-rule-row').cloneNode(true);r.querySelector('input').value='';c.appendChild(r);"><?php esc_html_e( '+ Add rule', 'utility-for-generatepress' ); ?></button>
			</div>
			<p class="description">
				<?php esc_html_e( 'Reuse this condition set across Inlay elements, Aperture overlays, and GenerateBlocks block visibility.', 'utility-for-generatepress' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Persist Clause rule metadata.
	 *
	 * @param int $post_id Post ID.
	 */
	public function save_meta_box( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST['utilfoge_clause_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['utilfoge_clause_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'utilfoge_clause_save' ) ) {
			return;
		}

		$logic = isset( $_POST['utilfoge_clause_logic'] ) && 'all' === sanitize_key( wp_unslash( $_POST['utilfoge_clause_logic'] ) ) ? 'all' : 'any';
		update_post_meta( $post_id, self::META_LOGIC, $logic );

		$raw_types = isset( $_POST['utilfoge_rule_type'] ) && is_array( $_POST['utilfoge_rule_type'] ) ? wp_unslash( $_POST['utilfoge_rule_type'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_vals  = isset( $_POST['utilfoge_rule_value'] ) && is_array( $_POST['utilfoge_rule_value'] ) ? wp_unslash( $_POST['utilfoge_rule_value'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$rules = array();
		foreach ( $raw_types as $i => $rt ) {
			$type = sanitize_key( (string) $rt );
			if ( '' === $type ) {
				continue;
			}
			$rules[] = array(
				'type'  => $type,
				'value' => isset( $raw_vals[ $i ] ) ? sanitize_text_field( (string) $raw_vals[ $i ] ) : '',
			);
		}
		update_post_meta( $post_id, self::META_RULES, $rules );

		if ( isset( $_POST['utilfoge_clause_cat'] ) ) {
			$cat_id = absint( wp_unslash( $_POST['utilfoge_clause_cat'] ) );
			wp_set_post_terms( $post_id, $cat_id ? array( $cat_id ) : array(), self::TAXONOMY );
		}
	}

	/**
	 * Quick-create a preset condition set from the `Add new ▾` split button.
	 */
	public function handle_create_preset() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_clause_preset' );

		$preset = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : 'blank';
		$map    = array(
			'front_page' => array( 'title' => 'Front page only', 'logic' => 'any', 'rules' => array( array( 'type' => 'front_page', 'value' => '' ) ) ),
			'logged_in'  => array( 'title' => 'Logged-in users', 'logic' => 'any', 'rules' => array( array( 'type' => 'logged_in', 'value' => '' ) ) ),
			'blank'      => array( 'title' => 'New condition set', 'logic' => 'any', 'rules' => array( array( 'type' => 'entire_site', 'value' => '' ) ) ),
		);
		$cfg = isset( $map[ $preset ] ) ? $map[ $preset ] : $map['blank'];

		$pid = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_title'  => $cfg['title'],
				'post_status' => 'draft',
			)
		);
		if ( $pid && ! is_wp_error( $pid ) ) {
			update_post_meta( $pid, self::META_LOGIC, $cfg['logic'] );
			update_post_meta( $pid, self::META_RULES, $cfg['rules'] );
			wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-clause&action=edit&id=' . $pid ) );
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-clause' ) );
		exit;
	}

	/**
	 * Handle duplicate / toggle status / trash row actions.
	 */
	public function handle_row_action() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_clause_row_action' );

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
						'post_type'   => self::POST_TYPE,
						'post_title'  => $p->post_title . ' (Copy)',
						'post_status' => 'draft',
					)
				);
				if ( $new_id && ! is_wp_error( $new_id ) ) {
					update_post_meta( $new_id, self::META_LOGIC, get_post_meta( $pid, self::META_LOGIC, true ) ?: 'any' );
					update_post_meta( $new_id, self::META_RULES, self::get_rules( $pid ) );
				}
			}
		}

		wp_safe_redirect( add_query_arg( 'clause_status', 'updated', admin_url( 'admin.php?page=utilfoge-clause' ) ) );
		exit;
	}

	/**
	 * Export all Clause condition sets as JSON download.
	 */
	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_clause_export' );

		$posts = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1 ) );
		$items = array();
		foreach ( $posts as $p ) {
			$items[] = array(
				'title'  => $p->post_title,
				'slug'   => $p->post_name,
				'status' => $p->post_status,
				'logic'  => get_post_meta( $p->ID, self::META_LOGIC, true ) ?: 'any',
				'rules'  => self::get_rules( $p->ID ),
			);
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="utilfoge-clause-conditions.json"' );
		echo wp_json_encode( array( 'schema' => 'utilfoge-clause/v1', 'items' => $items ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Import Clause condition sets from JSON file or pasted JSON.
	 */
	public function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_clause_import' );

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
					'post_type'   => self::POST_TYPE,
					'post_title'  => sanitize_text_field( (string) $item['title'] ),
					'post_name'   => sanitize_title( (string) ( $item['slug'] ?? $item['title'] ) ),
					'post_status' => in_array( (string) ( $item['status'] ?? 'draft' ), array( 'publish', 'draft' ), true ) ? (string) $item['status'] : 'draft',
				);
				if ( $existing ) {
					$data['ID'] = $existing->ID;
					$pid        = wp_update_post( $data );
				} else {
					$pid = wp_insert_post( $data );
				}
				if ( $pid && ! is_wp_error( $pid ) ) {
					update_post_meta( $pid, self::META_LOGIC, ( isset( $item['logic'] ) && 'all' === $item['logic'] ) ? 'all' : 'any' );
					update_post_meta( $pid, self::META_RULES, isset( $item['rules'] ) && is_array( $item['rules'] ) ? $item['rules'] : array() );
				}
			}
			$status = 'imported';
		}

		wp_safe_redirect( add_query_arg( 'clause_status', $status, admin_url( 'admin.php?page=utilfoge-clause' ) ) );
		exit;
	}

	/**
	 * Handle creating or deleting a Clause category.
	 */
	public function handle_save_category() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_clause_cat' );

		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'add';
		if ( 'delete' === $op && ! empty( $_POST['term_id'] ) ) {
			wp_delete_term( absint( wp_unslash( $_POST['term_id'] ) ), self::TAXONOMY );
		} elseif ( 'add' === $op && ! empty( $_POST['term_name'] ) ) {
			wp_insert_term( sanitize_text_field( wp_unslash( $_POST['term_name'] ) ), self::TAXONOMY );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-clause&tab=categories' ) );
		exit;
	}

	/**
	 * Redirect raw `edit.php?post_type=utilfoge_condition` back to Foundry > Clause `.gp-admin-page`.
	 */
	public function redirect_raw_edit_screen() {
		$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::POST_TYPE !== $pt ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-clause' ) );
		exit;
	}

	/**
	 * Redirect `post.php` / `post-new.php` for Clause directly to custom `.gp-admin-page` editor.
	 */
	public function redirect_to_custom_editor() {
		global $pagenow;
		if ( 'post-new.php' === $pagenow ) {
			$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( self::POST_TYPE === $pt ) {
				wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-clause&action=new' ) );
				exit;
			}
			return;
		}
		if ( 'post.php' === $pagenow ) {
			$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'edit' !== $action ) {
				return;
			}
			$pid  = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post = $pid ? get_post( $pid ) : null;
			if ( $post && self::POST_TYPE === $post->post_type ) {
				wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-clause&action=edit&id=' . $pid ) );
				exit;
			}
		}
	}

	/**
	 * Save handler for custom `.gp-admin-page` Clause editor.
	 */
	public function handle_save_editor() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_clause_save_editor' );

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$title   = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
		if ( '' === $title ) {
			$title = __( 'Untitled condition set', 'utility-for-generatepress' );
		}
		$status = 'publish';
		if ( isset( $_POST['save_mode'] ) && 'draft' === sanitize_key( wp_unslash( $_POST['save_mode'] ) ) ) {
			$status = 'draft';
		}

		if ( $post_id ) {
			$existing = get_post( $post_id );
			if ( ! $existing || self::POST_TYPE !== $existing->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
				wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
			}
			wp_update_post( array( 'ID' => $post_id, 'post_title' => $title, 'post_status' => $status ) );
		} else {
			$post_id = wp_insert_post( array( 'post_type' => self::POST_TYPE, 'post_title' => $title, 'post_status' => $status ) );
		}

		if ( ! $post_id || is_wp_error( $post_id ) ) {
			wp_safe_redirect( add_query_arg( 'clause_status', 'invalid', admin_url( 'admin.php?page=utilfoge-clause' ) ) );
			exit;
		}

		$logic = isset( $_POST['utilfoge_clause_logic'] ) && 'all' === sanitize_key( wp_unslash( $_POST['utilfoge_clause_logic'] ) ) ? 'all' : 'any';
		update_post_meta( $post_id, self::META_LOGIC, $logic );

		$raw_types = isset( $_POST['utilfoge_rule_type'] ) && is_array( $_POST['utilfoge_rule_type'] ) ? wp_unslash( $_POST['utilfoge_rule_type'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_vals  = isset( $_POST['utilfoge_rule_value'] ) && is_array( $_POST['utilfoge_rule_value'] ) ? wp_unslash( $_POST['utilfoge_rule_value'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$rules     = array();
		foreach ( $raw_types as $i => $rt ) {
			$type = sanitize_key( (string) $rt );
			if ( '' === $type ) {
				continue;
			}
			$rules[] = array(
				'type'  => $type,
				'value' => isset( $raw_vals[ $i ] ) ? sanitize_text_field( (string) $raw_vals[ $i ] ) : '',
			);
		}
		update_post_meta( $post_id, self::META_RULES, $rules );

		if ( isset( $_POST['utilfoge_clause_cat'] ) ) {
			$cat_id = absint( wp_unslash( $_POST['utilfoge_clause_cat'] ) );
			wp_set_post_terms( $post_id, $cat_id ? array( $cat_id ) : array(), self::TAXONOMY );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-clause&action=edit&id=' . $post_id . '&clause_status=saved' ) );
		exit;
	}

	/**
	 * Render custom `.gp-admin-page` Clause rule builder editor.
	 */
	public function render_custom_editor_page() {
		$post_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( $post_id && ( ! $post || self::POST_TYPE !== $post->post_type ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-clause' ) );
			exit;
		}
		$saved_notice = isset( $_GET['clause_status'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['clause_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$title        = $post ? $post->post_title : '';
		$post_status  = $post ? $post->post_status : 'publish';
		$logic        = $post && 'all' === get_post_meta( $post->ID, self::META_LOGIC, true ) ? 'all' : 'any';
		$rules        = $post ? self::get_rules( $post->ID ) : array();
		if ( empty( $rules ) ) {
			$rules = array( array( 'type' => 'entire_site', 'value' => '' ) );
		}
		$types     = self::get_rule_types();
		$terms     = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) );
		$terms     = is_wp_error( $terms ) ? array() : $terms;
		$cur_terms = $post ? wp_get_post_terms( $post->ID, self::TAXONOMY, array( 'fields' => 'ids' ) ) : array();
		$cur_cat   = ( ! is_wp_error( $cur_terms ) && ! empty( $cur_terms ) ) ? (int) $cur_terms[0] : 0;
		$back_url  = admin_url( 'admin.php?page=utilfoge-clause' );
		?>
		<div class="gp-admin-page">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="utilfoge_clause_save_editor" />
				<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $post_id ); ?>" />
				<?php wp_nonce_field( 'utilfoge_clause_save_editor' ); ?>

				<header class="gp-page-header">
					<div class="gp-page-header__inner">
						<div class="gp-page-header__brand">
							<a href="<?php echo esc_url( $back_url ); ?>" class="uf-editor-back">
								&larr; <?php esc_html_e( 'Clause', 'utility-for-generatepress' ); ?>
							</a>
							<span class="gp-section-label"><?php esc_html_e( 'Condition set', 'utility-for-generatepress' ); ?></span>
							<span class="uf-status-pill <?php echo 'publish' === $post_status ? 'uf-status-pill--publish' : ''; ?>">
								<?php echo 'publish' === $post_status ? esc_html__( 'Published', 'utility-for-generatepress' ) : esc_html__( 'Draft', 'utility-for-generatepress' ); ?>
							</span>
						</div>
						<div class="uf-editor-header-actions">
							<button type="submit" name="save_mode" value="draft" class="uf-btn-ghost"><?php esc_html_e( 'Save draft', 'utility-for-generatepress' ); ?></button>
							<button type="submit" name="save_mode" value="publish" class="gp-button gp-button--primary"><?php echo $post ? esc_html__( 'Update', 'utility-for-generatepress' ) : esc_html__( 'Publish', 'utility-for-generatepress' ); ?></button>
						</div>
					</div>
				</header>

				<main class="gp-admin-page__main">
					<?php if ( $saved_notice ) : ?>
						<div class="uf-notice-bar"><?php esc_html_e( 'Condition set saved', 'utility-for-generatepress' ); ?></div>
					<?php endif; ?>

					<div class="uf-editor-grid">
						<div class="uf-editor-main">
							<div class="gp-surface uf-editor-card">
								<input type="text" name="post_title" class="uf-editor-title-input" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'Condition name (e.g. Display on Home Only)', 'utility-for-generatepress' ); ?>" required />
							</div>

							<div class="gp-surface uf-editor-card">
								<div class="uf-editor-card__header">
									<h2 class="uf-editor-card__title"><?php esc_html_e( 'Rules', 'utility-for-generatepress' ); ?></h2>
									<select name="utilfoge_clause_logic" class="uf-editor-select" style="width:auto;">
										<option value="any" <?php selected( $logic, 'any' ); ?>><?php esc_html_e( 'Match any rule (OR)', 'utility-for-generatepress' ); ?></option>
										<option value="all" <?php selected( $logic, 'all' ); ?>><?php esc_html_e( 'Match all rules (AND)', 'utility-for-generatepress' ); ?></option>
									</select>
								</div>

								<div id="uf-clause-rules" class="uf-editor-rule-list">
									<?php foreach ( $rules as $rule ) : ?>
										<div class="uf-editor-rule-row">
											<select name="utilfoge_rule_type[]" class="uf-editor-select">
												<?php foreach ( $types as $tk => $tl ) : ?>
													<option value="<?php echo esc_attr( $tk ); ?>" <?php selected( $rule['type'] ?? '', $tk ); ?>><?php echo esc_html( $tl ); ?></option>
												<?php endforeach; ?>
											</select>
											<input type="text" name="utilfoge_rule_value[]" class="uf-editor-input" value="<?php echo esc_attr( (string) ( $rule['value'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Value (for IDs, role, URL, language)', 'utility-for-generatepress' ); ?>" />
											<button type="button" class="uf-btn-danger-text" onclick="if(document.querySelectorAll('#uf-clause-rules .uf-editor-rule-row').length>1){this.closest('.uf-editor-rule-row').remove();}"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button>
										</div>
									<?php endforeach; ?>
								</div>

								<div style="margin-top:12px;">
									<button type="button" class="uf-btn-ghost" onclick="var c=document.getElementById('uf-clause-rules'),r=c.querySelector('.uf-editor-rule-row').cloneNode(true);r.querySelector('input').value='';c.appendChild(r);"><?php esc_html_e( '+ Add rule', 'utility-for-generatepress' ); ?></button>
								</div>
							</div>
						</div>

						<aside class="uf-editor-aside">
							<div class="gp-surface uf-editor-card">
								<div class="uf-editor-card__header">
									<h2 class="uf-editor-card__title"><?php esc_html_e( 'Organization', 'utility-for-generatepress' ); ?></h2>
								</div>
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_clause_cat"><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></label>
									<select id="uf_clause_cat" name="utilfoge_clause_cat" class="uf-editor-select">
										<option value="0"><?php esc_html_e( 'None', 'utility-for-generatepress' ); ?></option>
										<?php foreach ( $terms as $term ) : ?>
											<option value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php selected( $cur_cat, (int) $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<p class="uf-editor-hint" style="margin-top:8px;">
									<?php esc_html_e( 'Reuse this condition set across Inlay elements, Aperture overlays, and GenerateBlocks block visibility.', 'utility-for-generatepress' ); ?>
								</p>
							</div>
						</aside>
					</div>
				</main>
			</form>
		</div>
		<?php
	}

	/**
	 * Render Foundry > Clause `.gp-admin-page` screen (or custom editor view).
	 */
	public function render_admin_page() {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $action, array( 'new', 'edit' ), true ) ) {
			$this->render_custom_editor_page();
			return;
		}
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'conditions'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['clause_status'] ) ? sanitize_key( wp_unslash( $_GET['clause_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$posts  = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 200, 'orderby' => 'modified', 'order' => 'DESC' ) );
		$terms  = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) );
		$terms  = is_wp_error( $terms ) ? array() : $terms;

		$pub_count   = 0;
		$draft_count = 0;
		foreach ( $posts as $p ) {
			if ( 'publish' === $p->post_status ) {
				++$pub_count;
			} else {
				++$draft_count;
			}
		}
		?>
		<div class="gp-admin-page">
			<?php
			UTILFOGE_Admin_UI::render_page_header(
				__( 'Clause', 'utility-for-generatepress' ),
				array(
					array( 'key' => 'conditions', 'label' => __( 'Conditions', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-clause&tab=conditions' ) ),
					array( 'key' => 'categories', 'label' => __( 'Categories', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-clause&tab=categories' ) ),
				),
				$tab
			);
			?>
			<main class="gp-admin-page__main">
				<?php if ( 'imported' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Condition sets imported', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Invalid JSON payload', 'utility-for-generatepress' ); ?></div>
				<?php endif; ?>

				<?php if ( 'categories' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Clause', 'utility-for-generatepress' ),
							'headline' => __( 'Organize condition sets by category', 'utility-for-generatepress' ),
							'lede'     => __( 'Group display rules for faster selection across Inlay, Aperture, and blocks.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface gp-surface--padded">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:12px;margin-bottom:24px;">
								<input type="hidden" name="action" value="utilfoge_clause_save_cat" />
								<input type="hidden" name="op" value="add" />
								<?php wp_nonce_field( 'utilfoge_clause_cat' ); ?>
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
														array(
															'label'         => __( 'Delete', 'utility-for-generatepress' ),
															'destructive'   => true,
															'form_action'   => 'utilfoge_clause_save_cat',
															'nonce_action'  => 'utilfoge_clause_cat',
															'hidden_fields' => array( 'op' => 'delete', 'term_id' => $term->term_id ),
														),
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
							'eyebrow'        => __( 'Clause', 'utility-for-generatepress' ),
							'headline'       => __( 'Condition sets control content across your site', 'utility-for-generatepress' ),
							'lede'           => __( 'Build reusable rules and apply them to Inlay, Aperture overlays, and GenerateBlocks blocks.', 'utility-for-generatepress' ),
							'overflow_items' => array(
								array( 'label' => __( 'Import from file...', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-open-modal' => 'uf-clause-import-modal' ) ),
								array( 'label' => __( 'Export all', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_clause_export' ), 'utilfoge_clause_export' ) ),
							),
							'primary'        => array( 'label' => __( 'Add new', 'utility-for-generatepress' ), 'href' => admin_url( 'admin.php?page=utilfoge-clause&action=new' ) ),
							'split_items'    => array(
								array( 'label' => __( 'Front page only', 'utility-for-generatepress' ), 'description' => __( 'Show only on the static front page or home.', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_clause_create_preset&preset=front_page' ), 'utilfoge_clause_preset' ) ),
								array( 'label' => __( 'Logged-in users', 'utility-for-generatepress' ), 'description' => __( 'Restrict content to authenticated visitors.', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_clause_create_preset&preset=logged_in' ), 'utilfoge_clause_preset' ) ),
								array( 'label' => __( 'Blank condition set', 'utility-for-generatepress' ), 'description' => __( 'Start with an empty rule group.', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_clause_create_preset&preset=blank' ), 'utilfoge_clause_preset' ) ),
							),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface" data-uf-filter-table>
							<div class="gp-table__toolbar">
								<div class="gp-filter-tabs">
									<button type="button" class="gp-filter-tabs__tab is-active" data-uf-filter-tab="all"><?php esc_html_e( 'All', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) count( $posts ) ); ?></span></button>
									<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="publish"><?php esc_html_e( 'Published', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $pub_count ); ?></span></button>
									<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="draft"><?php esc_html_e( 'Draft', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $draft_count ); ?></span></button>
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

							<div class="gp-table" style="--gp-table-columns: 1.6fr 1fr 1.2fr 150px 48px; --gp-table-align: left;">
								<div class="gp-table__header">
									<span class="gp-section-label"><?php esc_html_e( 'Name', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Rules', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Updated', 'utility-for-generatepress' ); ?></span>
									<span></span>
								</div>
								<?php foreach ( $posts as $idx => $p ) :
									$rules     = self::get_rules( $p->ID );
									$logic     = 'all' === get_post_meta( $p->ID, self::META_LOGIC, true ) ? __( 'Match all', 'utility-for-generatepress' ) : __( 'Match any', 'utility-for-generatepress' );
									$p_terms   = wp_get_post_terms( $p->ID, self::TAXONOMY );
									$cat_name  = ( ! is_wp_error( $p_terms ) && ! empty( $p_terms ) ) ? $p_terms[0]->name : '';
									$cat_slug  = ( ! is_wp_error( $p_terms ) && ! empty( $p_terms ) ) ? $p_terms[0]->slug : '';
									$edit_url  = admin_url( 'admin.php?page=utilfoge-clause&action=edit&id=' . $p->ID );
									$rule_text = sprintf(
										/* translators: 1: rule count, 2: match mode */
										_n( '%1$d rule · %2$s', '%1$d rules · %2$s', count( $rules ), 'utility-for-generatepress' ),
										count( $rules ),
										$logic
									);
									?>
									<div class="gp-table-row <?php echo 0 === $idx ? 'gp-table-row--first' : ''; ?>" data-uf-row data-uf-tabs="<?php echo esc_attr( $p->post_status ); ?>" data-uf-category="<?php echo esc_attr( $cat_slug ); ?>" data-uf-search-text="<?php echo esc_attr( strtolower( $p->post_title . ' ' . $cat_name ) ); ?>">
										<div>
											<div class="gp-table-row__title">
												<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $p->post_title ?: __( '(untitled)', 'utility-for-generatepress' ) ); ?></a>
												<?php if ( 'draft' === $p->post_status ) : ?>
													<span class="gp-status-line"><span class="gp-status-dot gp-status-dot--idle"></span><?php esc_html_e( 'Draft', 'utility-for-generatepress' ); ?></span>
												<?php endif; ?>
											</div>
										</div>
										<div class="gp-table-row__cell <?php echo '' === $cat_name ? 'is-empty' : ''; ?>"><?php echo '' !== $cat_name ? esc_html( $cat_name ) : '–'; ?></div>
										<div class="gp-table-row__cell uf-mono"><?php echo esc_html( $rule_text ); ?></div>
										<div class="gp-table-row__cell uf-mono"><?php echo esc_html( get_the_modified_date( 'M j, Y', $p ) ); ?></div>
										<div class="gp-table-row__action">
											<?php
											UTILFOGE_Admin_UI::render_overflow_menu(
												array(
													array( 'label' => __( 'Edit', 'utility-for-generatepress' ), 'href' => $edit_url ),
													array( 'label' => __( 'Duplicate', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_clause_row_action', 'nonce_action' => 'utilfoge_clause_row_action', 'hidden_fields' => array( 'post_id' => $p->ID, 'op' => 'duplicate' ) ),
													array( 'label' => 'publish' === $p->post_status ? __( 'Move to draft', 'utility-for-generatepress' ) : __( 'Publish', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_clause_row_action', 'nonce_action' => 'utilfoge_clause_row_action', 'hidden_fields' => array( 'post_id' => $p->ID, 'op' => 'toggle' ) ),
													array( 'label' => __( 'Trash', 'utility-for-generatepress' ), 'destructive' => true, 'form_action' => 'utilfoge_clause_row_action', 'nonce_action' => 'utilfoge_clause_row_action', 'hidden_fields' => array( 'post_id' => $p->ID, 'op' => 'trash' ) ),
												)
											);
											?>
										</div>
									</div>
								<?php endforeach; ?>
								<div class="gp-table-empty" data-uf-empty <?php echo ! empty( $posts ) ? 'hidden' : ''; ?>>
									<strong><?php esc_html_e( 'No condition sets match', 'utility-for-generatepress' ); ?></strong>
									<span><?php esc_html_e( 'Create a condition set to reuse display logic across your site.', 'utility-for-generatepress' ); ?></span>
								</div>
							</div>
						</div>
					</div>
					<?php
					UTILFOGE_Admin_UI::render_import_modal(
						'uf-clause-import-modal',
						__( 'Import Clause conditions', 'utility-for-generatepress' ),
						'utilfoge_clause_import',
						'utilfoge_clause_import',
						__( 'Upload or paste a JSON file exported from Clause.', 'utility-for-generatepress' )
					);
					?>
				<?php endif; ?>
			</main>
		</div>
		<?php
	}
}
