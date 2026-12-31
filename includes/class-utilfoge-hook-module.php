<?php
/**
 * Utilfoge Inlay Module (Exclusive Free-Stack Companion for GeneratePress Free).
 *
 * Implements GP Elements-grade functionality with 3 clean types:
 * - `block`:  Block Editor (Headers, Footers, Page Heroes, Reusable Sections)
 * - `hook`:   CodeMirror editor (HTML/CSS/JS/JSON-LD/Shortcode) + File-Based PHP Hook Binding (zero eval())
 * - `layout`: Non-Block Editor screen with tabbed native GP Layout & Disable Elements controls
 *
 * Also adds per-page Disable Elements controls inside GeneratePress Free's Layout meta box
 * via the native `generate_layout_disable_elements_section` hook (zero CSS `display:none` hacks).
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Hook_Module {

	const POST_TYPE = 'utilfoge_hook';

	/**
	 * Primary Inlay types exposed in the chooser modal and filters.
	 *
	 * @var array<string>
	 */
	const PRIMARY_TYPES = array( 'block', 'hook', 'layout' );

	/**
	 * Whether Inlay should run (strictly governed by exclusive Foundry runtime).
	 *
	 * @return bool
	 */
	public static function should_activate() {
		if ( class_exists( 'UTILFOGE_Foundry' ) ) {
			return UTILFOGE_Foundry::is_active();
		}
		return ! defined( 'GP_PREMIUM_VERSION' ) && ! defined( 'GENERATEBLOCKS_PRO_VERSION' );
	}

	/**
	 * Normalize raw/legacy Inlay type into one of the 3 primary types: block, hook, or layout.
	 *
	 * @param string $raw Raw meta/query value.
	 * @return string
	 */
	public static function normalize_type( $raw ) {
		$type = sanitize_key( (string) $raw );
		if ( 'layout' === $type ) {
			return 'layout';
		}
		if ( in_array( $type, array( 'hook', 'html', 'css', 'js' ), true ) ) {
			return 'hook';
		}
		return 'block';
	}

	/**
	 * Determine effective Inlay type for a post or new-post screen.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_post_type_mode( $post_id ) {
		if ( $post_id > 0 ) {
			$saved = (string) get_post_meta( $post_id, '_utilfoge_inlay_type', true );
			if ( '' !== $saved ) {
				return self::normalize_type( $saved );
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['inlay_type'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return self::normalize_type( sanitize_key( wp_unslash( $_GET['inlay_type'] ) ) );
		}
		return 'block';
	}

	/**
	 * Complete official GeneratePress (+ WooCommerce when active) hook registry.
	 *
	 * @return array<string, array{group: string, hooks: array<int, string>}>
	 */
	public static function get_available_hooks() {
		$hooks = array(
			'scripts'    => array(
				'group' => __( 'Scripts / Styles', 'utility-for-generatepress' ),
				'hooks' => array(
					'wp_head',
					'wp_body_open',
					'wp_footer',
				),
			),
			'header'     => array(
				'group' => __( 'Header', 'utility-for-generatepress' ),
				'hooks' => array(
					'generate_before_header',
					'generate_after_header',
					'generate_before_header_content',
					'generate_after_header_content',
					'generate_before_logo',
					'generate_after_logo',
					'generate_header',
				),
			),
			'navigation' => array(
				'group' => __( 'Navigation', 'utility-for-generatepress' ),
				'hooks' => array(
					'generate_before_navigation',
					'generate_after_navigation',
					'generate_inside_navigation',
					'generate_after_primary_menu',
					'generate_inside_secondary_navigation',
					'generate_menu_bar_items',
					'generate_inside_mobile_menu',
					'generate_inside_mobile_menu_bar',
					'generate_inside_mobile_header',
					'generate_after_mobile_menu_button',
					'generate_inside_mobile_menu_control_wrapper',
					'generate_inside_slideout_navigation',
					'generate_after_slideout_navigation',
				),
			),
			'content'    => array(
				'group' => __( 'Content', 'utility-for-generatepress' ),
				'hooks' => array(
					'generate_inside_site_container',
					'generate_inside_container',
					'generate_before_main_content',
					'generate_after_main_content',
					'generate_before_content',
					'generate_after_content',
					'generate_after_entry_content',
					'generate_after_primary_content_area',
					'generate_before_entry_title',
					'generate_after_entry_title',
					'generate_after_entry_header',
					'generate_before_archive_title',
					'generate_after_archive_title',
					'generate_after_archive_description',
					'generate_after_loop',
					'generate_before_do_template_part',
					'generate_after_do_template_part',
				),
			),
			'comments'   => array(
				'group' => __( 'Comments', 'utility-for-generatepress' ),
				'hooks' => array(
					'generate_before_comments_container',
					'generate_before_comments',
					'generate_inside_comments',
					'generate_below_comments_title',
				),
			),
			'sidebars'   => array(
				'group' => __( 'Sidebars', 'utility-for-generatepress' ),
				'hooks' => array(
					'generate_before_right_sidebar_content',
					'generate_after_right_sidebar_content',
					'generate_before_left_sidebar_content',
					'generate_after_left_sidebar_content',
				),
			),
			'footer'     => array(
				'group' => __( 'Footer', 'utility-for-generatepress' ),
				'hooks' => array(
					'generate_before_footer',
					'generate_after_footer',
					'generate_after_footer_widgets',
					'generate_before_footer_content',
					'generate_after_footer_content',
					'generate_footer',
				),
			),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$hooks['navigation']['hooks'][] = 'generate_mobile_cart_items';

			$hooks['woocommerce-global'] = array(
				'group' => __( 'WooCommerce - Global', 'utility-for-generatepress' ),
				'hooks' => array(
					'woocommerce_before_main_content',
					'woocommerce_after_main_content',
					'woocommerce_sidebar',
					'woocommerce_breadcrumb',
				),
			);

			$hooks['woocommerce-shop'] = array(
				'group' => __( 'WooCommerce - Shop', 'utility-for-generatepress' ),
				'hooks' => array(
					'woocommerce_archive_description',
					'woocommerce_before_shop_loop',
					'woocommerce_after_shop_loop',
					'woocommerce_before_shop_loop_item_title',
					'woocommerce_after_shop_loop_item_title',
				),
			);

			$hooks['woocommerce-product'] = array(
				'group' => __( 'WooCommerce - Product', 'utility-for-generatepress' ),
				'hooks' => array(
					'woocommerce_before_single_product',
					'woocommerce_before_single_product_summary',
					'woocommerce_after_single_product_summary',
					'woocommerce_single_product_summary',
					'woocommerce_share',
					'woocommerce_simple_add_to_cart',
					'woocommerce_before_add_to_cart_form',
					'woocommerce_after_add_to_cart_form',
					'woocommerce_before_add_to_cart_button',
					'woocommerce_after_add_to_cart_button',
					'woocommerce_before_add_to_cart_quantity',
					'woocommerce_after_add_to_cart_quantity',
					'woocommerce_product_meta_start',
					'woocommerce_product_meta_end',
					'woocommerce_after_single_product',
				),
			);

			$hooks['woocommerce-cart'] = array(
				'group' => __( 'WooCommerce - Cart', 'utility-for-generatepress' ),
				'hooks' => array(
					'woocommerce_before_calculate_totals',
					'woocommerce_after_calculate_totals',
					'woocommerce_before_cart',
					'woocommerce_after_cart_table',
					'woocommerce_before_cart_table',
					'woocommerce_before_cart_contents',
					'woocommerce_cart_contents',
					'woocommerce_after_cart_contents',
					'woocommerce_cart_coupon',
					'woocommerce_cart_actions',
					'woocommerce_before_cart_totals',
					'woocommerce_cart_totals_before_order_total',
					'woocommerce_cart_totals_after_order_total',
					'woocommerce_proceed_to_checkout',
					'woocommerce_after_cart_totals',
					'woocommerce_after_cart',
				),
			);

			$hooks['woocommerce-checkout'] = array(
				'group' => __( 'WooCommerce - Checkout', 'utility-for-generatepress' ),
				'hooks' => array(
					'woocommerce_before_checkout_form',
					'woocommerce_checkout_before_customer_details',
					'woocommerce_checkout_after_customer_details',
					'woocommerce_checkout_billing',
					'woocommerce_before_checkout_billing_form',
					'woocommerce_after_checkout_billing_form',
					'woocommerce_before_order_notes',
					'woocommerce_after_order_notes',
					'woocommerce_checkout_shipping',
					'woocommerce_checkout_before_order_review',
					'woocommerce_checkout_order_review',
					'woocommerce_review_order_before_cart_contents',
					'woocommerce_review_order_after_cart_contents',
					'woocommerce_review_order_before_order_total',
					'woocommerce_review_order_after_order_total',
					'woocommerce_review_order_before_payment',
					'woocommerce_review_order_before_submit',
					'woocommerce_review_order_after_submit',
					'woocommerce_review_order_after_payment',
					'woocommerce_checkout_after_order_review',
					'woocommerce_after_checkout_form',
				),
			);

			$hooks['woocommerce-account'] = array(
				'group' => __( 'WooCommerce - Account', 'utility-for-generatepress' ),
				'hooks' => array(
					'woocommerce_before_account_navigation',
					'woocommerce_account_navigation',
					'woocommerce_after_account_navigation',
				),
			);
		}

		return apply_filters( 'utilfoge_inlay_available_hooks', $hooks );
	}

	/**
	 * Flat hook map for legacy callers.
	 *
	 * @return array<string, string>
	 */
	public static function get_supported_hooks() {
		$flat = array();
		foreach ( self::get_available_hooks() as $group ) {
			foreach ( $group['hooks'] as $hook ) {
				$flat[ $hook ] = $hook;
			}
		}
		return $flat;
	}

	/**
	 * Build available Display Rule location options including public CPTs.
	 *
	 * @return array<string, string>
	 */
	public static function get_location_choices() {
		$choices = array(
			'entire_site'  => __( 'Entire Site', 'utility-for-generatepress' ),
			'front_page'   => __( 'Front Page', 'utility-for-generatepress' ),
			'pages'        => __( 'All Pages', 'utility-for-generatepress' ),
			'posts'        => __( 'Single Posts', 'utility-for-generatepress' ),
			'archive'      => __( 'Archives / Blog', 'utility-for-generatepress' ),
			'search'       => __( 'Search Results', 'utility-for-generatepress' ),
			'404'          => __( '404 Page', 'utility-for-generatepress' ),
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
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Official WPML filter hook.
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
	 * Get active frontend language code (Polylang / WPML / WP locale prefix).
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
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Official WPML filter hook.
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
		add_filter( 'use_block_editor_for_post', array( $this, 'filter_block_editor_for_inlay' ), 20, 2 );
		add_action( 'load-edit.php', array( $this, 'redirect_raw_edit_screen' ) );
		add_action( 'load-post.php', array( $this, 'redirect_non_block_editor_screen' ), 5 );
		add_action( 'load-post-new.php', array( $this, 'redirect_non_block_editor_screen' ), 5 );
		add_action( 'load-post.php', array( $this, 'configure_editor_supports' ) );
		add_action( 'load-post-new.php', array( $this, 'configure_editor_supports' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_footer', array( $this, 'render_type_picker_modal' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta_boxes' ) );
		add_action( 'admin_post_utilfoge_inlay_row_action', array( $this, 'handle_row_action' ) );
		add_action( 'admin_post_utilfoge_inlay_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_utilfoge_inlay_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_utilfoge_inlay_save_editor', array( $this, 'handle_save_editor' ) );

		// Admin list table columns & filter dropdown.
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'register_list_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'render_list_column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'render_type_filter_dropdown' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_type_filter_query' ) );

		// Per-page Disable Elements injected natively inside GP Free's Layout meta box.
		add_action( 'generate_layout_disable_elements_section', array( $this, 'render_page_disable_elements' ) );
		add_action( 'save_post', array( $this, 'save_page_disable_elements' ), 10, 2 );

		// Frontend runtime (Inlay Blocks, Hooks, Layouts & Per-Page Disable Elements).
		add_action( 'wp', array( $this, 'attach_frontend_runtime' ), 20 );
	}

	/**
	 * Handle Inlay row actions (duplicate / toggle status / trash) from `.gp-admin-page` list view.
	 */
	public function handle_row_action() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_inlay_row_action' );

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
					foreach ( array( '_utilfoge_inlay_type', '_utilfoge_hook_name', '_utilfoge_hook_priority', '_utilfoge_display_location', '_utilfoge_display_rules', '_utilfoge_exclude_rules', '_utilfoge_user_rule', '_utilfoge_language_rule' ) as $mk ) {
						$val = get_post_meta( $pid, $mk, true );
						if ( '' !== $val ) {
							update_post_meta( $new_id, $mk, $val );
						}
					}
				}
			}
		}

		wp_safe_redirect( add_query_arg( 'inlay_status', 'updated', admin_url( 'admin.php?page=utilfoge-inlay' ) ) );
		exit;
	}

	/**
	 * Export all Inlay items as JSON download.
	 */
	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_inlay_export' );

		$posts = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1 ) );
		$items = array();
		foreach ( $posts as $p ) {
			$items[] = array(
				'title'    => $p->post_title,
				'slug'     => $p->post_name,
				'status'   => $p->post_status,
				'content'  => $p->post_content,
				'type'     => self::get_post_type_mode( $p->ID ),
				'hook'     => (string) get_post_meta( $p->ID, '_utilfoge_hook_name', true ),
				'priority' => (int) ( get_post_meta( $p->ID, '_utilfoge_hook_priority', true ) ?: 10 ),
				'location' => (string) get_post_meta( $p->ID, '_utilfoge_display_location', true ),
			);
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="utilfoge-inlay-items.json"' );
		echo wp_json_encode( array( 'schema' => 'utilfoge-inlay/v1', 'items' => $items ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Import Inlay items from JSON file or pasted JSON.
	 */
	public function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_inlay_import' );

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
				$pid = $existing ? wp_update_post( array_merge( $data, array( 'ID' => $existing->ID ) ) ) : wp_insert_post( $data );
				if ( $pid && ! is_wp_error( $pid ) ) {
					update_post_meta( $pid, '_utilfoge_inlay_type', self::normalize_type( (string) ( $item['type'] ?? 'block' ) ) );
					if ( ! empty( $item['hook'] ) ) {
						update_post_meta( $pid, '_utilfoge_hook_name', sanitize_key( (string) $item['hook'] ) );
					}
					update_post_meta( $pid, '_utilfoge_hook_priority', max( 1, absint( $item['priority'] ?? 10 ) ) );
					if ( ! empty( $item['location'] ) ) {
						update_post_meta( $pid, '_utilfoge_display_location', sanitize_key( (string) $item['location'] ) );
					}
				}
			}
			$status = 'imported';
		}

		wp_safe_redirect( add_query_arg( 'inlay_status', $status, admin_url( 'admin.php?page=utilfoge-inlay' ) ) );
		exit;
	}

	/**
	 * Redirect raw `edit.php?post_type=utilfoge_hook` back to Foundry > Inlay `.gp-admin-page`.
	 */
	public function redirect_raw_edit_screen() {
		$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::POST_TYPE !== $pt ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-inlay' ) );
		exit;
	}

	/**
	 * Redirect non-Gutenberg Inlay types (`hook` and `layout`) to the custom `.gp-admin-page` editor.
	 */
	public function redirect_non_block_editor_screen() {
		global $pagenow;
		if ( 'post-new.php' === $pagenow ) {
			$pt = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( self::POST_TYPE !== $pt ) {
				return;
			}
			$type = isset( $_GET['inlay_type'] ) ? sanitize_key( wp_unslash( $_GET['inlay_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $type, array( 'hook', 'layout' ), true ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-inlay&action=new&inlay_type=' . $type ) );
				exit;
			}
			return;
		}
		if ( 'post.php' === $pagenow ) {
			$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'edit' !== $action ) {
				return;
			}
			$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( ! $post_id ) {
				return;
			}
			$post = get_post( $post_id );
			if ( ! $post || self::POST_TYPE !== $post->post_type ) {
				return;
			}
			$mode = self::get_post_type_mode( $post_id );
			if ( in_array( $mode, array( 'hook', 'layout' ), true ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-inlay&action=edit&id=' . $post_id ) );
				exit;
			}
		}
	}

	/**
	 * Save handler for custom `.gp-admin-page` Inlay Hook / Layout editor.
	 */
	public function handle_save_editor() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_inlay_save_editor' );

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$type    = isset( $_POST['utilfoge_inlay_type'] ) ? self::normalize_type( sanitize_key( wp_unslash( $_POST['utilfoge_inlay_type'] ) ) ) : 'hook';
		if ( ! in_array( $type, array( 'hook', 'layout' ), true ) ) {
			$type = 'hook';
		}

		$title = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
		if ( '' === $title ) {
			$title = sprintf( /* translators: %s: inlay type */ __( 'Untitled %s', 'utility-for-generatepress' ), $type );
		}
		$status = ( isset( $_POST['post_status'] ) && 'publish' === sanitize_key( wp_unslash( $_POST['post_status'] ) ) ) ? 'publish' : 'draft';
		if ( isset( $_POST['save_mode'] ) ) {
			$save_mode = sanitize_key( wp_unslash( $_POST['save_mode'] ) );
			if ( 'publish' === $save_mode ) {
				$status = 'publish';
			} elseif ( 'draft' === $save_mode ) {
				$status = 'draft';
			}
		}

		if ( $post_id ) {
			$existing = get_post( $post_id );
			if ( ! $existing || self::POST_TYPE !== $existing->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
				wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
			}
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_title'  => $title,
					'post_status' => $status,
				)
			);
		} else {
			$post_id = wp_insert_post(
				array(
					'post_type'   => self::POST_TYPE,
					'post_title'  => $title,
					'post_status' => $status,
				)
			);
		}

		if ( ! $post_id || is_wp_error( $post_id ) ) {
			wp_safe_redirect( add_query_arg( 'inlay_status', 'invalid', admin_url( 'admin.php?page=utilfoge-inlay' ) ) );
			exit;
		}

		update_post_meta( $post_id, '_utilfoge_inlay_type', $type );

		if ( isset( $_POST['utilfoge_hook_name'] ) ) {
			update_post_meta( $post_id, '_utilfoge_hook_name', sanitize_key( wp_unslash( $_POST['utilfoge_hook_name'] ) ) );
		}
		if ( isset( $_POST['utilfoge_custom_hook'] ) ) {
			update_post_meta( $post_id, '_utilfoge_custom_hook', sanitize_key( wp_unslash( $_POST['utilfoge_custom_hook'] ) ) );
		}
		if ( isset( $_POST['utilfoge_hook_priority'] ) ) {
			update_post_meta( $post_id, '_utilfoge_hook_priority', max( 1, min( 999, absint( wp_unslash( $_POST['utilfoge_hook_priority'] ) ) ) ) );
		}
		update_post_meta( $post_id, '_utilfoge_execute_shortcodes', ! empty( $_POST['utilfoge_execute_shortcodes'] ) ? '1' : '0' );

		if ( isset( $_POST['utilfoge_hook_code'] ) ) {
			$raw_code = (string) wp_unslash( $_POST['utilfoge_hook_code'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( current_user_can( 'unfiltered_html' ) ) {
				update_post_meta( $post_id, '_utilfoge_hook_code', $raw_code );
			} else {
				update_post_meta( $post_id, '_utilfoge_hook_code', wp_kses_post( $raw_code ) );
			}
		}

		if ( isset( $_POST['utilfoge_php_hook_file'] ) ) {
			$raw_file = sanitize_file_name( (string) wp_unslash( $_POST['utilfoge_php_hook_file'] ) );
			if ( '' !== $raw_file && '.php' !== strtolower( substr( $raw_file, -4 ) ) ) {
				$raw_file = '';
			}
			update_post_meta( $post_id, '_utilfoge_php_hook_file', $raw_file );
		}

		if ( isset( $_POST['utilfoge_internal_notes'] ) ) {
			update_post_meta( $post_id, '_utilfoge_internal_notes', sanitize_textarea_field( wp_unslash( $_POST['utilfoge_internal_notes'] ) ) );
		}

		$allowed_sidebars = array( '', 'right-sidebar', 'left-sidebar', 'no-sidebar', 'both-sidebars', 'both-left', 'both-right' );
		if ( isset( $_POST['utilfoge_layout_sidebar'] ) ) {
			$sb = sanitize_key( wp_unslash( $_POST['utilfoge_layout_sidebar'] ) );
			update_post_meta( $post_id, '_utilfoge_layout_sidebar', in_array( $sb, $allowed_sidebars, true ) ? $sb : '' );
		}
		if ( isset( $_POST['utilfoge_layout_footer_widgets'] ) ) {
			$fw = sanitize_text_field( wp_unslash( $_POST['utilfoge_layout_footer_widgets'] ) );
			update_post_meta( $post_id, '_utilfoge_layout_footer_widgets', in_array( $fw, array( '', '0', '1', '2', '3', '4', '5' ), true ) ? $fw : '' );
		}
		if ( isset( $_POST['utilfoge_layout_content_area'] ) ) {
			$ca = sanitize_key( wp_unslash( $_POST['utilfoge_layout_content_area'] ) );
			update_post_meta( $post_id, '_utilfoge_layout_content_area', in_array( $ca, array( '', 'full-width', 'contained' ), true ) ? $ca : '' );
		}
		if ( isset( $_POST['utilfoge_layout_content_width'] ) ) {
			$cw_raw = sanitize_text_field( wp_unslash( $_POST['utilfoge_layout_content_width'] ) );
			update_post_meta( $post_id, '_utilfoge_layout_content_width', '' !== $cw_raw ? (string) max( 300, min( 2560, absint( $cw_raw ) ) ) : '' );
		}
		$valid_disable = array_keys( self::get_disable_element_options() );
		$raw_disable   = isset( $_POST['utilfoge_layout_disable_elements'] ) && is_array( $_POST['utilfoge_layout_disable_elements'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['utilfoge_layout_disable_elements'] ) )
			: array();
		update_post_meta( $post_id, '_utilfoge_layout_disable_elements', array_values( array_intersect( $raw_disable, $valid_disable ) ) );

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
				'include'  => ! empty( $include_rules ) ? $include_rules : array( array( 'rule' => 'entire_site', 'ids' => '' ) ),
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Display rule meta array key, not get_posts().
				'exclude'  => $exclude_rules,
				'user'     => $user_rule,
				'language' => $lang_rule,
			)
		);
		$primary_loc = ! empty( $include_rules[0]['rule'] ) ? $include_rules[0]['rule'] : 'entire_site';
		update_post_meta( $post_id, '_utilfoge_display_location', $primary_loc );

		wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-inlay&action=edit&id=' . $post_id . '&inlay_status=saved' ) );
		exit;
	}

	/**
	 * Render Foundry > Inlay `.gp-admin-page` list view (or custom editor for Hook/Layout).
	 */
	public function render_admin_list_page() {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $action, array( 'new', 'edit' ), true ) ) {
			$this->render_custom_editor_page();
			return;
		}
		$status = isset( $_GET['inlay_status'] ) ? sanitize_key( wp_unslash( $_GET['inlay_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$posts  = get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 200, 'orderby' => 'modified', 'order' => 'DESC' ) );
		$counts = array( 'block' => 0, 'hook' => 0, 'layout' => 0 );
		foreach ( $posts as $p ) {
			$t = self::get_post_type_mode( $p->ID );
			if ( isset( $counts[ $t ] ) ) {
				++$counts[ $t ];
			}
		}
		?>
		<div class="gp-admin-page">
			<?php
			UTILFOGE_Admin_UI::render_page_header(
				__( 'Inlay', 'utility-for-generatepress' ),
				array(
					array( 'key' => 'inlay', 'label' => __( 'Inlays', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-inlay' ) ),
					array( 'key' => 'clause', 'label' => __( 'Clause conditions', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-clause' ) ),
				),
				'inlay'
			);
			?>
			<main class="gp-admin-page__main">
				<?php if ( 'imported' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Inlay elements imported', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Invalid JSON payload', 'utility-for-generatepress' ); ?></div>
				<?php endif; ?>

				<?php
				UTILFOGE_Admin_UI::render_hero(
					array(
						'eyebrow'        => __( 'Inlay', 'utility-for-generatepress' ),
						'headline'       => __( 'Inject blocks, hooks, and layouts anywhere', 'utility-for-generatepress' ),
						'lede'           => __( 'Attach GenerateBlocks sections, code snippets, or GeneratePress layout overrides with display rules.', 'utility-for-generatepress' ),
						'overflow_items' => array(
							array( 'label' => __( 'Import from file...', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-open-modal' => 'uf-inlay-import-modal' ) ),
							array( 'label' => __( 'Export all', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_inlay_export' ), 'utilfoge_inlay_export' ) ),
						),
						'primary'        => array( 'label' => __( 'Add new', 'utility-for-generatepress' ), 'href' => admin_url( 'post-new.php?post_type=' . self::POST_TYPE . '&inlay_type=block' ) ),
						'split_items'    => array(
							array( 'label' => __( 'Block', 'utility-for-generatepress' ), 'description' => __( 'Visual headers, footers, heroes, and reusable sections.', 'utility-for-generatepress' ), 'href' => admin_url( 'post-new.php?post_type=' . self::POST_TYPE . '&inlay_type=block' ) ),
							array( 'label' => __( 'Hook', 'utility-for-generatepress' ), 'description' => __( 'HTML, CSS, JS, or file-based PHP hook (no eval()).', 'utility-for-generatepress' ), 'href' => admin_url( 'admin.php?page=utilfoge-inlay&action=new&inlay_type=hook' ) ),
							array( 'label' => __( 'Layout', 'utility-for-generatepress' ), 'description' => __( 'Sidebar, content width, and Disable Elements overrides.', 'utility-for-generatepress' ), 'href' => admin_url( 'admin.php?page=utilfoge-inlay&action=new&inlay_type=layout' ) ),
						),
					)
				);
				?>

				<div class="gp-admin-page__sections">
					<div class="gp-surface" data-uf-filter-table>
						<div class="gp-table__toolbar">
							<div class="gp-filter-tabs">
								<button type="button" class="gp-filter-tabs__tab is-active" data-uf-filter-tab="all"><?php esc_html_e( 'All', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) count( $posts ) ); ?></span></button>
								<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="block"><?php esc_html_e( 'Block', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $counts['block'] ); ?></span></button>
								<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="hook"><?php esc_html_e( 'Hook', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $counts['hook'] ); ?></span></button>
								<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="layout"><?php esc_html_e( 'Layout', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $counts['layout'] ); ?></span></button>
							</div>
							<div class="gp-table-toolbar__controls">
								<div class="gp-select gp-select--small">
									<select class="gp-select__control" data-uf-filter-select="status" aria-label="<?php esc_attr_e( 'Filter by status', 'utility-for-generatepress' ); ?>">
										<option value=""><?php esc_html_e( 'All statuses', 'utility-for-generatepress' ); ?></option>
										<option value="publish"><?php esc_html_e( 'Published', 'utility-for-generatepress' ); ?></option>
										<option value="draft"><?php esc_html_e( 'Draft', 'utility-for-generatepress' ); ?></option>
									</select>
									<span class="gp-select__chevron" aria-hidden="true"></span>
								</div>
								<input type="search" class="gp-search-field" placeholder="<?php esc_attr_e( 'Search', 'utility-for-generatepress' ); ?>" data-uf-search />
							</div>
						</div>

						<div class="gp-table" style="--gp-table-columns: 1.6fr 100px 1.2fr 1fr 48px; --gp-table-align: left;">
							<div class="gp-table__header">
								<span class="gp-section-label"><?php esc_html_e( 'Name', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-label"><?php esc_html_e( 'Type', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-label"><?php esc_html_e( 'Hook', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-label"><?php esc_html_e( 'Location', 'utility-for-generatepress' ); ?></span>
								<span></span>
							</div>
							<?php foreach ( $posts as $idx => $p ) :
								$type     = self::get_post_type_mode( $p->ID );
								$hook     = (string) get_post_meta( $p->ID, '_utilfoge_hook_name', true );
								$loc      = (string) ( get_post_meta( $p->ID, '_utilfoge_display_location', true ) ?: 'entire_site' );
								$edit_url = in_array( $type, array( 'hook', 'layout' ), true )
									? admin_url( 'admin.php?page=utilfoge-inlay&action=edit&id=' . $p->ID )
									: admin_url( 'post.php?post=' . $p->ID . '&action=edit' );
								?>
								<div class="gp-table-row <?php echo 0 === $idx ? 'gp-table-row--first' : ''; ?>" data-uf-row data-uf-tabs="<?php echo esc_attr( $type ); ?>" data-uf-status="<?php echo esc_attr( $p->post_status ); ?>" data-uf-search-text="<?php echo esc_attr( strtolower( $p->post_title . ' ' . $type . ' ' . $hook . ' ' . $loc ) ); ?>">
									<div class="gp-table-row__title">
										<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $p->post_title ?: __( '(untitled)', 'utility-for-generatepress' ) ); ?></a>
										<?php if ( 'draft' === $p->post_status ) : ?>
											<span class="gp-status-line"><span class="gp-status-dot gp-status-dot--idle"></span><?php esc_html_e( 'Draft', 'utility-for-generatepress' ); ?></span>
										<?php endif; ?>
									</div>
									<div class="gp-table-row__cell"><?php echo esc_html( ucfirst( $type ) ); ?></div>
									<div class="gp-table-row__cell uf-mono <?php echo '' === $hook ? 'is-empty' : ''; ?>"><?php echo 'layout' === $type ? '–' : esc_html( $hook ?: 'generate_before_footer' ); ?></div>
									<div class="gp-table-row__cell"><?php echo esc_html( str_replace( '_', ' ', $loc ) ); ?></div>
									<div class="gp-table-row__action">
										<?php
										UTILFOGE_Admin_UI::render_overflow_menu(
											array(
												array( 'label' => __( 'Edit', 'utility-for-generatepress' ), 'href' => $edit_url ),
												array( 'label' => __( 'Duplicate', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_inlay_row_action', 'nonce_action' => 'utilfoge_inlay_row_action', 'hidden_fields' => array( 'post_id' => $p->ID, 'op' => 'duplicate' ) ),
												array( 'label' => 'publish' === $p->post_status ? __( 'Move to draft', 'utility-for-generatepress' ) : __( 'Publish', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_inlay_row_action', 'nonce_action' => 'utilfoge_inlay_row_action', 'hidden_fields' => array( 'post_id' => $p->ID, 'op' => 'toggle' ) ),
												array( 'label' => __( 'Trash', 'utility-for-generatepress' ), 'destructive' => true, 'form_action' => 'utilfoge_inlay_row_action', 'nonce_action' => 'utilfoge_inlay_row_action', 'hidden_fields' => array( 'post_id' => $p->ID, 'op' => 'trash' ) ),
											)
										);
										?>
									</div>
								</div>
							<?php endforeach; ?>
							<div class="gp-table-empty" data-uf-empty <?php echo ! empty( $posts ) ? 'hidden' : ''; ?>>
								<strong><?php esc_html_e( 'No inlay elements yet', 'utility-for-generatepress' ); ?></strong>
								<span><?php esc_html_e( 'Create a Block, Hook, or Layout element to inject across your site.', 'utility-for-generatepress' ); ?></span>
							</div>
						</div>
					</div>
				</div>
			</main>
		</div>
		<?php
		UTILFOGE_Admin_UI::render_import_modal(
			'uf-inlay-import-modal',
			__( 'Import Inlay elements', 'utility-for-generatepress' ),
			'utilfoge_inlay_import',
			'utilfoge_inlay_import',
			__( 'Upload or paste a JSON file exported from Inlay.', 'utility-for-generatepress' )
		);
	}

	/**
	 * Render custom `.gp-admin-page` editor for Inlay Hook and Layout types.
	 */
	public function render_custom_editor_page() {
		$post_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( $post_id && ( ! $post || self::POST_TYPE !== $post->post_type ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-inlay' ) );
			exit;
		}

		$mode = $post ? self::get_post_type_mode( $post->ID ) : ( isset( $_GET['inlay_type'] ) ? sanitize_key( wp_unslash( $_GET['inlay_type'] ) ) : 'hook' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'block' === $mode && $post ) {
			wp_safe_redirect( admin_url( 'post.php?post=' . $post->ID . '&action=edit' ) );
			exit;
		}
		if ( ! in_array( $mode, array( 'hook', 'layout' ), true ) ) {
			$mode = 'hook';
		}

		$saved_notice = isset( $_GET['inlay_status'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['inlay_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$title        = $post ? $post->post_title : '';
		$post_status  = $post ? $post->post_status : 'draft';
		$hook         = $post ? (string) get_post_meta( $post->ID, '_utilfoge_hook_name', true ) : 'generate_before_footer';
		$custom_hook  = $post ? (string) get_post_meta( $post->ID, '_utilfoge_custom_hook', true ) : '';
		$priority     = $post ? get_post_meta( $post->ID, '_utilfoge_hook_priority', true ) : 10;
		if ( '' === $hook ) {
			$hook = 'generate_before_footer';
		}
		if ( '' === $priority ) {
			$priority = 10;
		}
		$exec_sc         = $post && '1' === (string) get_post_meta( $post->ID, '_utilfoge_execute_shortcodes', true );
		$code            = $post ? (string) get_post_meta( $post->ID, '_utilfoge_hook_code', true ) : '';
		$php_file        = $post ? (string) get_post_meta( $post->ID, '_utilfoge_php_hook_file', true ) : '';
		$notes           = $post ? (string) get_post_meta( $post->ID, '_utilfoge_internal_notes', true ) : '';
		$sidebar_layout  = $post ? (string) get_post_meta( $post->ID, '_utilfoge_layout_sidebar', true ) : '';
		$footer_widgets  = $post ? (string) get_post_meta( $post->ID, '_utilfoge_layout_footer_widgets', true ) : '';
		$content_area    = $post ? (string) get_post_meta( $post->ID, '_utilfoge_layout_content_area', true ) : '';
		$content_width   = $post ? (string) get_post_meta( $post->ID, '_utilfoge_layout_content_width', true ) : '';
		$disabled_els    = $post ? get_post_meta( $post->ID, '_utilfoge_layout_disable_elements', true ) : array();
		$disabled_els    = is_array( $disabled_els ) ? $disabled_els : array();
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Display rule meta array key, not get_posts().
		$rules           = $post ? self::get_display_rules( $post->ID ) : array( 'include' => array( array( 'rule' => 'entire_site', 'ids' => '' ) ), 'exclude' => array(), 'user' => 'all', 'language' => '' );
		$choices         = self::get_location_choices();
		$langs           = self::get_detected_languages();
		$roles           = wp_roles()->get_names();
		$groups          = self::get_available_hooks();
		$child_theme_dir = get_stylesheet_directory();
		$file_slug       = ( $post && $post->post_name ) ? sanitize_file_name( $post->post_name ) : 'inlay-' . ( $post ? (int) $post->ID : 'new' );
		$php_exists      = '' !== $php_file && self::resolve_safe_php_hook_path( $php_file );
		$back_url        = admin_url( 'admin.php?page=utilfoge-inlay' );
		?>
		<div class="gp-admin-page">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="uf-inlay-custom-editor-form">
				<input type="hidden" name="action" value="utilfoge_inlay_save_editor" />
				<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $post_id ); ?>" />
				<input type="hidden" name="utilfoge_inlay_type" value="<?php echo esc_attr( $mode ); ?>" />
				<?php wp_nonce_field( 'utilfoge_inlay_save_editor' ); ?>

				<header class="gp-page-header">
					<div class="gp-page-header__identity">
						<a href="<?php echo esc_url( $back_url ); ?>" class="uf-editor-back">
							&larr; <?php esc_html_e( 'Inlay', 'utility-for-generatepress' ); ?>
						</a>
						<span class="gp-section-label"><?php echo esc_html( ucfirst( $mode ) ); ?></span>
						<span class="uf-status-pill <?php echo 'publish' === $post_status ? 'uf-status-pill--publish' : 'uf-status-pill--warn'; ?>">
							<?php echo 'publish' === $post_status ? esc_html__( 'Published', 'utility-for-generatepress' ) : esc_html__( 'Draft', 'utility-for-generatepress' ); ?>
						</span>
						<?php if ( $saved_notice ) : ?>
							<span class="uf-header-status uf-header-status--ok"><?php esc_html_e( 'Saved', 'utility-for-generatepress' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="uf-editor-header-actions">
						<button type="submit" name="save_mode" value="draft" class="uf-btn-ghost"><?php esc_html_e( 'Save draft', 'utility-for-generatepress' ); ?></button>
						<button type="submit" name="save_mode" value="publish" class="gp-button gp-button--medium gp-button--primary"><?php echo 'publish' === $post_status ? esc_html__( 'Update', 'utility-for-generatepress' ) : esc_html__( 'Publish', 'utility-for-generatepress' ); ?></button>
					</div>
				</header>

				<main class="gp-admin-page__main">
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => 'hook' === $mode ? __( 'Inlay hook', 'utility-for-generatepress' ) : __( 'Inlay layout', 'utility-for-generatepress' ),
							'headline' => 'hook' === $mode ? __( 'Inject custom markup at any GeneratePress hook', 'utility-for-generatepress' ) : __( 'Override GeneratePress layout and elements per page rule', 'utility-for-generatepress' ),
						)
					);
					?>

					<div class="uf-editor-grid">
						<div class="uf-editor-main">
							<div class="gp-surface uf-editor-card">
								<input type="text" name="post_title" class="uf-editor-title-input" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php echo 'hook' === $mode ? esc_attr__( 'Hook name (e.g. Global Analytics Script)', 'utility-for-generatepress' ) : esc_attr__( 'Layout name (e.g. Full-width landing pages)', 'utility-for-generatepress' ); ?>" required />
							</div>

							<?php if ( 'hook' === $mode ) : ?>
								<div class="gp-surface uf-editor-card">
									<div class="uf-editor-card__header">
										<h2 class="uf-editor-card__title"><?php esc_html_e( 'Hook code', 'utility-for-generatepress' ); ?></h2>
										<span class="uf-editor-hint"><?php esc_html_e( 'HTML, CSS, JS, JSON-LD, or shortcodes (no eval())', 'utility-for-generatepress' ); ?></span>
									</div>
									<div class="uf-editor-code-wrap">
										<textarea id="uf_inlay_code_editor" name="utilfoge_hook_code" class="uf-editor-code-textarea" rows="14" placeholder="<!-- Wrap CSS in <style>...</style> and JS in <script>...</script> -->"><?php echo esc_textarea( $code ); ?></textarea>
									</div>
								</div>

								<div class="gp-surface uf-editor-card">
									<div class="uf-editor-card__header">
										<h2 class="uf-editor-card__title"><?php esc_html_e( 'PHP hook file (optional)', 'utility-for-generatepress' ); ?></h2>
										<?php if ( '' !== $php_file ) : ?>
											<span class="uf-status-pill <?php echo $php_exists ? 'uf-status-pill--publish' : ''; ?>">
												<?php echo $php_exists ? esc_html__( 'File found', 'utility-for-generatepress' ) : esc_html__( 'File missing', 'utility-for-generatepress' ); ?>
											</span>
										<?php endif; ?>
									</div>
									<div class="uf-editor-field">
										<input type="text" name="utilfoge_php_hook_file" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $php_file ); ?>" placeholder="<?php echo esc_attr( $file_slug . '.php' ); ?>" />
										<p class="uf-editor-hint">
											<?php
											printf(
												/* translators: %s: directory path */
												esc_html__( 'Loaded strictly from version-controlled files inside %s (never executed from the database).', 'utility-for-generatepress' ),
												'<code>' . esc_html( basename( $child_theme_dir ) . '/utilfoge-hooks/' ) . '</code>'
											);
											?>
										</p>
									</div>
								</div>
							<?php else : ?>
								<div class="gp-surface uf-editor-card">
									<div class="uf-editor-card__header">
										<h2 class="uf-editor-card__title"><?php esc_html_e( 'Layout overrides', 'utility-for-generatepress' ); ?></h2>
									</div>
									<div class="uf-editor-row-2">
										<div class="uf-editor-field">
											<label class="uf-editor-label" for="uf_layout_sidebar"><?php esc_html_e( 'Sidebar layout', 'utility-for-generatepress' ); ?></label>
											<select id="uf_layout_sidebar" name="utilfoge_layout_sidebar" class="uf-editor-select">
												<option value="" <?php selected( $sidebar_layout, '' ); ?>><?php esc_html_e( 'Default', 'utility-for-generatepress' ); ?></option>
												<option value="right-sidebar" <?php selected( $sidebar_layout, 'right-sidebar' ); ?>><?php esc_html_e( 'Right sidebar', 'utility-for-generatepress' ); ?></option>
												<option value="left-sidebar" <?php selected( $sidebar_layout, 'left-sidebar' ); ?>><?php esc_html_e( 'Left sidebar', 'utility-for-generatepress' ); ?></option>
												<option value="no-sidebar" <?php selected( $sidebar_layout, 'no-sidebar' ); ?>><?php esc_html_e( 'No sidebars', 'utility-for-generatepress' ); ?></option>
												<option value="both-sidebars" <?php selected( $sidebar_layout, 'both-sidebars' ); ?>><?php esc_html_e( 'Both sidebars', 'utility-for-generatepress' ); ?></option>
												<option value="both-left" <?php selected( $sidebar_layout, 'both-left' ); ?>><?php esc_html_e( 'Both sidebars on left', 'utility-for-generatepress' ); ?></option>
												<option value="both-right" <?php selected( $sidebar_layout, 'both-right' ); ?>><?php esc_html_e( 'Both sidebars on right', 'utility-for-generatepress' ); ?></option>
											</select>
										</div>
										<div class="uf-editor-field">
											<label class="uf-editor-label" for="uf_layout_footer"><?php esc_html_e( 'Footer widgets', 'utility-for-generatepress' ); ?></label>
											<select id="uf_layout_footer" name="utilfoge_layout_footer_widgets" class="uf-editor-select">
												<option value="" <?php selected( $footer_widgets, '' ); ?>><?php esc_html_e( 'Default', 'utility-for-generatepress' ); ?></option>
												<option value="0" <?php selected( $footer_widgets, '0' ); ?>><?php esc_html_e( '0 widgets', 'utility-for-generatepress' ); ?></option>
												<option value="1" <?php selected( $footer_widgets, '1' ); ?>><?php esc_html_e( '1 widget', 'utility-for-generatepress' ); ?></option>
												<option value="2" <?php selected( $footer_widgets, '2' ); ?>><?php esc_html_e( '2 widgets', 'utility-for-generatepress' ); ?></option>
												<option value="3" <?php selected( $footer_widgets, '3' ); ?>><?php esc_html_e( '3 widgets', 'utility-for-generatepress' ); ?></option>
												<option value="4" <?php selected( $footer_widgets, '4' ); ?>><?php esc_html_e( '4 widgets', 'utility-for-generatepress' ); ?></option>
												<option value="5" <?php selected( $footer_widgets, '5' ); ?>><?php esc_html_e( '5 widgets', 'utility-for-generatepress' ); ?></option>
											</select>
										</div>
									</div>
									<div class="uf-editor-divider"></div>
									<div class="uf-editor-row-2">
										<div class="uf-editor-field">
											<label class="uf-editor-label" for="uf_layout_content_area"><?php esc_html_e( 'Content area', 'utility-for-generatepress' ); ?></label>
											<select id="uf_layout_content_area" name="utilfoge_layout_content_area" class="uf-editor-select">
												<option value="" <?php selected( $content_area, '' ); ?>><?php esc_html_e( 'Default', 'utility-for-generatepress' ); ?></option>
												<option value="full-width" <?php selected( $content_area, 'full-width' ); ?>><?php esc_html_e( 'Full width (no padding)', 'utility-for-generatepress' ); ?></option>
												<option value="contained" <?php selected( $content_area, 'contained' ); ?>><?php esc_html_e( 'Contained (no padding)', 'utility-for-generatepress' ); ?></option>
											</select>
										</div>
										<div class="uf-editor-field">
											<label class="uf-editor-label" for="uf_layout_content_width"><?php esc_html_e( 'Content width (px)', 'utility-for-generatepress' ); ?></label>
											<input id="uf_layout_content_width" type="number" min="300" max="2560" name="utilfoge_layout_content_width" class="uf-editor-input" value="<?php echo esc_attr( $content_width ); ?>" placeholder="1200" />
										</div>
									</div>
								</div>

								<div class="gp-surface" style="padding:0 28px 20px;">
									<div style="padding:20px 0 12px;border-bottom:1px solid var(--gp-hairline,#ebebea);">
										<h2 class="uf-editor-card__title"><?php esc_html_e( 'Disable elements', 'utility-for-generatepress' ); ?></h2>
									</div>
									<?php $de_idx = 0; foreach ( self::get_disable_element_options() as $el_key => $el_label ) :
										$de_on = in_array( $el_key, $disabled_els, true );
										$de_id = 'uf_de_' . sanitize_key( $el_key );
										?>
										<div class="uf-toggle-row" <?php echo 0 === $de_idx ? 'style="border-top:0;"' : ''; ?>>
											<span class="uf-toggle-row__label"><?php echo esc_html( $el_label ); ?></span>
											<input type="checkbox" id="<?php echo esc_attr( $de_id ); ?>" name="utilfoge_layout_disable_elements[]" value="<?php echo esc_attr( $el_key ); ?>" <?php checked( $de_on ); ?> hidden style="display:none !important;" />
											<button type="button" class="gp-switch <?php echo $de_on ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $de_on ? 'true' : 'false'; ?>" data-uf-switch="<?php echo esc_attr( $de_id ); ?>"><span class="gp-switch__knob"></span></button>
										</div>
										<?php ++$de_idx; endforeach; ?>
									<p class="uf-editor-hint" style="margin-top:12px;"><?php esc_html_e( 'Uses native GeneratePress Free hooks and filters to remove selected markup cleanly.', 'utility-for-generatepress' ); ?></p>
								</div>
							<?php endif; ?>

							<div class="gp-surface uf-editor-card">
								<div class="uf-editor-card__header">
									<h2 class="uf-editor-card__title"><?php esc_html_e( 'Display rules', 'utility-for-generatepress' ); ?></h2>
								</div>
								<div class="uf-editor-field">
									<span class="uf-editor-label"><?php esc_html_e( 'Location', 'utility-for-generatepress' ); ?></span>
									<div class="uf-editor-rule-list" id="uf-dr-include-list">
										<?php foreach ( $rules['include'] as $inc ) :
											$sel_rule = isset( $inc['rule'] ) ? (string) $inc['rule'] : 'entire_site';
											$sel_ids  = isset( $inc['ids'] ) ? (string) $inc['ids'] : '';
											?>
											<div class="uf-editor-rule-row">
												<select name="utilfoge_dr_include_rule[]" class="uf-editor-select" onchange="var inp=this.nextElementSibling;if(inp){inp.style.visibility=(this.value==='specific_ids'?'visible':'hidden');}">
													<?php foreach ( $choices as $ck => $cl ) : ?>
														<option value="<?php echo esc_attr( $ck ); ?>" <?php selected( $sel_rule, $ck ); ?>><?php echo esc_html( $cl ); ?></option>
													<?php endforeach; ?>
												</select>
												<input type="text" name="utilfoge_dr_include_ids[]" class="uf-editor-input" value="<?php echo esc_attr( $sel_ids ); ?>" placeholder="<?php esc_attr_e( 'IDs: 12, 45', 'utility-for-generatepress' ); ?>" style="visibility:<?php echo 'specific_ids' === $sel_rule ? 'visible' : 'hidden'; ?>;" />
												<button type="button" class="uf-btn-danger-text" onclick="var list=document.getElementById('uf-dr-include-list');if(list.querySelectorAll('.uf-editor-rule-row').length>1){this.closest('.uf-editor-rule-row').remove();}"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button>
											</div>
										<?php endforeach; ?>
									</div>
									<div style="margin-top:6px;">
										<button type="button" class="uf-btn-ghost" onclick="ufCloneRuleRow('uf-dr-include-list');"><?php esc_html_e( '+ Add location rule', 'utility-for-generatepress' ); ?></button>
									</div>
								</div>

								<div class="uf-editor-divider"></div>

								<div class="uf-editor-field">
									<span class="uf-editor-label"><?php esc_html_e( 'Exclude', 'utility-for-generatepress' ); ?></span>
									<div class="uf-editor-rule-list" id="uf-dr-exclude-list">
										<?php foreach ( $rules['exclude'] as $exc ) :
											$sel_rule = isset( $exc['rule'] ) ? (string) $exc['rule'] : '';
											$sel_ids  = isset( $exc['ids'] ) ? (string) $exc['ids'] : '';
											?>
											<div class="uf-editor-rule-row">
												<select name="utilfoge_dr_exclude_rule[]" class="uf-editor-select" onchange="var inp=this.nextElementSibling;if(inp){inp.style.visibility=(this.value==='specific_ids'?'visible':'hidden');}">
													<?php foreach ( $choices as $ck => $cl ) : ?>
														<option value="<?php echo esc_attr( $ck ); ?>" <?php selected( $sel_rule, $ck ); ?>><?php echo esc_html( $cl ); ?></option>
													<?php endforeach; ?>
												</select>
												<input type="text" name="utilfoge_dr_exclude_ids[]" class="uf-editor-input" value="<?php echo esc_attr( $sel_ids ); ?>" placeholder="<?php esc_attr_e( 'IDs: 12, 45', 'utility-for-generatepress' ); ?>" style="visibility:<?php echo 'specific_ids' === $sel_rule ? 'visible' : 'hidden'; ?>;" />
												<button type="button" class="uf-btn-danger-text" onclick="this.closest('.uf-editor-rule-row').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button>
											</div>
										<?php endforeach; ?>
									</div>
									<div style="margin-top:6px;">
										<button type="button" class="uf-btn-ghost" onclick="ufCloneExcludeRow();"><?php esc_html_e( '+ Add exclusion rule', 'utility-for-generatepress' ); ?></button>
									</div>
								</div>
							</div>
						</div>

						<aside class="uf-editor-aside">
							<?php if ( 'hook' === $mode ) : ?>
								<div class="gp-surface uf-editor-card">
									<div class="uf-editor-card__header">
										<h2 class="uf-editor-card__title"><?php esc_html_e( 'Hook settings', 'utility-for-generatepress' ); ?></h2>
									</div>
									<div class="uf-editor-field">
										<label class="uf-editor-label" for="uf_editor_hook_name"><?php esc_html_e( 'Target hook', 'utility-for-generatepress' ); ?></label>
										<select id="uf_editor_hook_name" name="utilfoge_hook_name" class="uf-editor-select" onchange="document.getElementById('uf-editor-custom-hook-wrap').style.display=(this.value==='custom'?'flex':'none');">
											<?php foreach ( $groups as $group_data ) : ?>
												<optgroup label="<?php echo esc_attr( $group_data['group'] ); ?>">
													<?php foreach ( $group_data['hooks'] as $hk ) : ?>
														<option value="<?php echo esc_attr( $hk ); ?>" <?php selected( $hook, $hk ); ?>><?php echo esc_html( $hk ); ?></option>
													<?php endforeach; ?>
												</optgroup>
											<?php endforeach; ?>
											<option value="custom" <?php selected( $hook, 'custom' ); ?>><?php esc_html_e( 'Custom hook...', 'utility-for-generatepress' ); ?></option>
										</select>
									</div>
									<div class="uf-editor-field" id="uf-editor-custom-hook-wrap" style="display:<?php echo 'custom' === $hook ? 'flex' : 'none'; ?>;">
										<label class="uf-editor-label" for="uf_editor_custom_hook"><?php esc_html_e( 'Custom hook name', 'utility-for-generatepress' ); ?></label>
										<input id="uf_editor_custom_hook" type="text" name="utilfoge_custom_hook" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $custom_hook ); ?>" placeholder="my_custom_action" />
									</div>
									<div class="uf-editor-field">
										<label class="uf-editor-label" for="uf_editor_priority"><?php esc_html_e( 'Priority', 'utility-for-generatepress' ); ?></label>
										<input id="uf_editor_priority" type="number" min="1" max="999" name="utilfoge_hook_priority" class="uf-editor-input" value="<?php echo esc_attr( (string) (int) $priority ); ?>" />
									</div>
									<div class="uf-toggle-row" style="border-top:0;padding:4px 0 0;">
										<span class="uf-toggle-row__label"><?php esc_html_e( 'Execute shortcodes', 'utility-for-generatepress' ); ?></span>
										<input type="checkbox" id="uf_editor_exec_sc" name="utilfoge_execute_shortcodes" value="1" <?php checked( $exec_sc ); ?> hidden style="display:none !important;" />
										<button type="button" class="gp-switch <?php echo $exec_sc ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $exec_sc ? 'true' : 'false'; ?>" data-uf-switch="uf_editor_exec_sc"><span class="gp-switch__knob"></span></button>
									</div>
								</div>
							<?php endif; ?>

							<div class="gp-surface uf-editor-card">
								<div class="uf-editor-card__header">
									<h2 class="uf-editor-card__title"><?php esc_html_e( 'Audience', 'utility-for-generatepress' ); ?></h2>
								</div>
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_editor_user"><?php esc_html_e( 'Users', 'utility-for-generatepress' ); ?></label>
									<select id="uf_editor_user" name="utilfoge_dr_user" class="uf-editor-select">
										<option value="all" <?php selected( $rules['user'], 'all' ); ?>><?php esc_html_e( 'All users', 'utility-for-generatepress' ); ?></option>
										<option value="logged_in" <?php selected( $rules['user'], 'logged_in' ); ?>><?php esc_html_e( 'Logged in', 'utility-for-generatepress' ); ?></option>
										<option value="logged_out" <?php selected( $rules['user'], 'logged_out' ); ?>><?php esc_html_e( 'Logged out', 'utility-for-generatepress' ); ?></option>
										<?php if ( is_array( $roles ) ) : ?>
											<optgroup label="<?php esc_attr_e( 'User roles', 'utility-for-generatepress' ); ?>">
												<?php foreach ( $roles as $role_slug => $role_label ) : ?>
													<option value="<?php echo esc_attr( 'role:' . $role_slug ); ?>" <?php selected( $rules['user'], 'role:' . $role_slug ); ?>><?php echo esc_html( translate_user_role( $role_label ) ); ?></option>
												<?php endforeach; ?>
											</optgroup>
										<?php endif; ?>
									</select>
								</div>
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_editor_lang"><?php esc_html_e( 'Language', 'utility-for-generatepress' ); ?></label>
									<?php if ( ! empty( $langs ) ) : ?>
										<select id="uf_editor_lang" name="utilfoge_dr_language" class="uf-editor-select">
											<option value="" <?php selected( $rules['language'], '' ); ?>><?php esc_html_e( 'All languages', 'utility-for-generatepress' ); ?></option>
											<?php foreach ( $langs as $code_key => $lang_label ) : ?>
												<option value="<?php echo esc_attr( $code_key ); ?>" <?php selected( $rules['language'], $code_key ); ?>><?php echo esc_html( $lang_label ); ?></option>
											<?php endforeach; ?>
										</select>
									<?php else : ?>
										<input id="uf_editor_lang" type="text" name="utilfoge_dr_language" class="uf-editor-input" value="<?php echo esc_attr( $rules['language'] ); ?>" placeholder="<?php esc_attr_e( 'All languages (e.g. en, id)', 'utility-for-generatepress' ); ?>" />
									<?php endif; ?>
								</div>
							</div>

							<div class="gp-surface uf-editor-card">
								<div class="uf-editor-card__header">
									<h2 class="uf-editor-card__title"><?php esc_html_e( 'Internal notes', 'utility-for-generatepress' ); ?></h2>
								</div>
								<textarea name="utilfoge_internal_notes" class="uf-editor-textarea" placeholder="<?php esc_attr_e( 'Optional developer or editor notes.', 'utility-for-generatepress' ); ?>"><?php echo esc_textarea( $notes ); ?></textarea>
							</div>
						</aside>
					</div>
				</main>
			</form>
		</div>
		<template id="uf-dr-options-tpl">
			<?php foreach ( $choices as $ck => $cl ) : ?>
				<option value="<?php echo esc_attr( $ck ); ?>"><?php echo esc_html( $cl ); ?></option>
			<?php endforeach; ?>
		</template>
		<script>
		function ufCloneRuleRow(listId){
			var list=document.getElementById(listId);
			var tpl=document.getElementById('uf-dr-options-tpl');
			if(!list||!tpl)return;
			var row=document.createElement('div');
			row.className='uf-editor-rule-row';
			row.innerHTML='<select name="utilfoge_dr_include_rule[]" class="uf-editor-select" onchange="var inp=this.nextElementSibling;if(inp){inp.style.visibility=(this.value===\'specific_ids\'?\'visible\':\'hidden\');}">'+tpl.innerHTML+'</select><input type="text" name="utilfoge_dr_include_ids[]" class="uf-editor-input" placeholder="IDs: 12, 45" style="visibility:hidden;" /><button type="button" class="uf-btn-danger-text" onclick="if(document.getElementById(\'uf-dr-include-list\').querySelectorAll(\'.uf-editor-rule-row\').length>1){this.closest(\'.uf-editor-rule-row\').remove();}">Remove</button>';
			list.appendChild(row);
		}
		function ufCloneExcludeRow(){
			var list=document.getElementById('uf-dr-exclude-list');
			var tpl=document.getElementById('uf-dr-options-tpl');
			if(!list||!tpl)return;
			var row=document.createElement('div');
			row.className='uf-editor-rule-row';
			row.innerHTML='<select name="utilfoge_dr_exclude_rule[]" class="uf-editor-select" onchange="var inp=this.nextElementSibling;if(inp){inp.style.visibility=(this.value===\'specific_ids\'?\'visible\':\'hidden\');}">'+tpl.innerHTML+'</select><input type="text" name="utilfoge_dr_exclude_ids[]" class="uf-editor-input" placeholder="IDs: 12, 45" style="visibility:hidden;" /><button type="button" class="uf-btn-danger-text" onclick="this.closest(\'.uf-editor-rule-row\').remove();">Remove</button>';
			list.appendChild(row);
		}
		</script>
		<?php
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
					'singular_name' => __( 'Inlay', 'utility-for-generatepress' ),
					'add_new'       => __( 'Add New Inlay', 'utility-for-generatepress' ),
					'add_new_item'  => __( 'Add New Inlay', 'utility-for-generatepress' ),
					'edit_item'     => __( 'Edit Inlay', 'utility-for-generatepress' ),
					'all_items'     => __( 'All Inlays', 'utility-for-generatepress' ),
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
	 * Restrict Block Editor strictly to `block` Inlay type.
	 * `hook` uses CodeMirror + PHP file binding; `layout` uses pure tabbed Meta Box.
	 *
	 * @param bool    $use_block_editor Current decision.
	 * @param WP_Post $post             Current post object.
	 * @return bool
	 */
	public function filter_block_editor_for_inlay( $use_block_editor, $post ) {
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return $use_block_editor;
		}
		return 'block' === self::get_post_type_mode( (int) $post->ID );
	}

	/**
	 * Strip the classic WP Editor for `hook` and `layout` Inlay screens so the UI stays crisp.
	 */
	public function configure_editor_supports() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ( $post_id ? get_post_type( $post_id ) : '' );
		if ( self::POST_TYPE !== $post_type ) {
			return;
		}

		$mode = self::get_post_type_mode( $post_id );
		if ( 'block' !== $mode ) {
			remove_post_type_support( self::POST_TYPE, 'editor' );
			remove_post_type_support( self::POST_TYPE, 'custom-fields' );
		}
	}

	/**
	 * Enqueue Inlay admin assets on Inlay list/edit screens.
	 *
	 * @param string $hook Current admin hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style(
			'utilfoge-admin-common',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-admin-common.css',
			array(),
			UTILFOGE_Core::asset_version( 'assets/css/utilfoge-admin-common.css' )
		);
		if ( defined( 'GENERATEBLOCKS_DIR' ) && defined( 'GENERATEBLOCKS_DIR_URL' ) && file_exists( GENERATEBLOCKS_DIR . 'dist/settings.css' ) ) {
			wp_enqueue_style(
				'utilfoge-gp-design-system',
				GENERATEBLOCKS_DIR_URL . 'dist/settings.css',
				array(),
				defined( 'GENERATEBLOCKS_VERSION' ) ? GENERATEBLOCKS_VERSION : UTILFOGE_VERSION
			);
		}

		wp_enqueue_style(
			'utilfoge-inlay-admin',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-inlay-admin.css',
			array( 'utilfoge-admin-common' ),
			UTILFOGE_Core::asset_version( 'assets/css/utilfoge-inlay-admin.css' )
		);

		wp_enqueue_script(
			'utilfoge-inlay-admin',
			UTILFOGE_PLUGIN_URL . 'assets/js/utilfoge-inlay-admin.js',
			array( 'jquery' ),
			UTILFOGE_Core::asset_version( 'assets/js/utilfoge-inlay-admin.js' ),
			true
		);

		// Enqueue WordPress CodeMirror when editing a Hook Inlay.
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
			if ( 'hook' === self::get_post_type_mode( $post_id ) ) {
				$cm_settings = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
				if ( false !== $cm_settings ) {
					wp_localize_script( 'utilfoge-inlay-admin', 'utilfogeCodeEditorSettings', $cm_settings );
				}
			}
		}
	}

	/**
	 * Render pre-editor "Choose Inlay Type" modal on Inlay list/new/edit screens.
	 */
	public function render_type_picker_modal() {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}

		// Auto-open chooser if user navigated to post-new.php without choosing an inlay_type.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$has_type_param = isset( $_GET['inlay_type'] ) && in_array( sanitize_key( wp_unslash( $_GET['inlay_type'] ) ), self::PRIMARY_TYPES, true );
		$auto_open      = ( 'post' === $screen->base && 'add' === $screen->action && ! $has_type_param );

		$base_url = admin_url( 'post-new.php?post_type=' . self::POST_TYPE );
		?>
		<div id="uf-inlay-type-modal" class="utilfoge-modal-backdrop" data-auto-open="<?php echo $auto_open ? '1' : '0'; ?>" role="dialog" aria-modal="true" aria-labelledby="uf-inlay-modal-title" hidden>
			<div class="utilfoge-modal" style="max-width:680px;">
				<div class="utilfoge-modal__header">
					<h2 id="uf-inlay-modal-title"><?php esc_html_e( 'Choose Inlay Type', 'utility-for-generatepress' ); ?></h2>
					<?php if ( ! $auto_open ) : ?>
						<button type="button" class="utilfoge-modal__close" id="uf-inlay-modal-close" aria-label="<?php esc_attr_e( 'Close dialog', 'utility-for-generatepress' ); ?>">&times;</button>
					<?php endif; ?>
				</div>
				<div class="utilfoge-modal__body">
					<p><?php esc_html_e( 'Select the Inlay type you want to create. You can change Display Rules at any time.', 'utility-for-generatepress' ); ?></p>
					<div class="uf-inlay-type-cards">
						<a class="uf-inlay-type-card" href="<?php echo esc_url( add_query_arg( 'inlay_type', 'block', $base_url ) ); ?>">
							<strong><?php esc_html_e( 'Block', 'utility-for-generatepress' ); ?></strong>
							<span><?php esc_html_e( 'Visual Block Editor for custom Site Headers, Footers, Page Heroes, CTAs, and theme sections.', 'utility-for-generatepress' ); ?></span>
						</a>
						<a class="uf-inlay-type-card" href="<?php echo esc_url( add_query_arg( 'inlay_type', 'hook', $base_url ) ); ?>">
							<strong><?php esc_html_e( 'Hook', 'utility-for-generatepress' ); ?></strong>
							<span><?php esc_html_e( 'Code editor for HTML, CSS, JS, JSON-LD, shortcodes, and file-based PHP hooks (zero eval()).', 'utility-for-generatepress' ); ?></span>
						</a>
						<a class="uf-inlay-type-card" href="<?php echo esc_url( add_query_arg( 'inlay_type', 'layout', $base_url ) ); ?>">
							<strong><?php esc_html_e( 'Layout', 'utility-for-generatepress' ); ?></strong>
							<span><?php esc_html_e( 'Control Sidebars, Footer Widgets, Disable Elements, and Content Container across Display Rules.', 'utility-for-generatepress' ); ?></span>
						</a>
					</div>
				</div>
				<div class="utilfoge-modal__footer">
					<?php if ( $auto_open ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-inlay' ) ); ?>" class="components-button is-secondary"><?php esc_html_e( 'Back to Inlay List', 'utility-for-generatepress' ); ?></a>
					<?php else : ?>
						<button type="button" class="components-button is-secondary" id="uf-inlay-modal-cancel"><?php esc_html_e( 'Cancel', 'utility-for-generatepress' ); ?></button>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Register single unified wide tabbed Meta Box (no cramped sidebar box).
	 */
	public function register_meta_boxes() {
		add_meta_box(
			'utilfoge_inlay_metabox',
			__( 'Inlay Configuration', 'utility-for-generatepress' ),
			array( $this, 'render_tabbed_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Read structured Display Rules with fallback to legacy meta.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_display_rules( $post_id ) {
		$saved = get_post_meta( $post_id, '_utilfoge_display_rules', true );
		if ( is_array( $saved ) ) {
			return array(
				'include'  => ! empty( $saved['include'] ) && is_array( $saved['include'] ) ? array_values( $saved['include'] ) : array( array( 'rule' => 'entire_site', 'ids' => '' ) ),
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Display rule meta array key, not get_posts().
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
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Display rule meta array key, not get_posts().
			'exclude'  => array(),
			'user'     => 'all',
			'language' => '',
		);
	}

	/**
	 * Render GP Elements-style horizontal tabbed Meta Box matching the active Inlay type.
	 *
	 * @param WP_Post $post Current post.
	 */
	public function render_tabbed_meta_box( $post ) {
		wp_nonce_field( 'utilfoge_hook_meta_save', 'utilfoge_hook_meta_nonce' );

		$raw_type = (string) get_post_meta( $post->ID, '_utilfoge_inlay_type', true );
		$mode     = self::get_post_type_mode( (int) $post->ID );
		$hook     = (string) get_post_meta( $post->ID, '_utilfoge_hook_name', true );
		$custom   = (string) get_post_meta( $post->ID, '_utilfoge_custom_hook', true );
		$priority = get_post_meta( $post->ID, '_utilfoge_hook_priority', true );
		$exec_sc  = '1' === (string) get_post_meta( $post->ID, '_utilfoge_execute_shortcodes', true );
		$code     = (string) get_post_meta( $post->ID, '_utilfoge_hook_code', true );
		$php_file = (string) get_post_meta( $post->ID, '_utilfoge_php_hook_file', true );
		$notes    = (string) get_post_meta( $post->ID, '_utilfoge_internal_notes', true );

		// Migrate legacy html/css/js display into code editor gracefully if empty.
		if ( '' === $code && in_array( $raw_type, array( 'html', 'css', 'js' ), true ) && '' !== $post->post_content ) {
			if ( 'css' === $raw_type ) {
				$code = "<style>\n" . $post->post_content . "\n</style>";
			} elseif ( 'js' === $raw_type ) {
				$code = "<script>\n" . $post->post_content . "\n</script>";
			} else {
				$code = $post->post_content;
			}
		}

		if ( '' === $hook ) {
			$hook = 'generate_before_footer';
		}
		if ( '' === $priority ) {
			$priority = 10;
		}

		$sidebar_layout  = (string) get_post_meta( $post->ID, '_utilfoge_layout_sidebar', true );
		$footer_widgets  = (string) get_post_meta( $post->ID, '_utilfoge_layout_footer_widgets', true );
		$content_area    = (string) get_post_meta( $post->ID, '_utilfoge_layout_content_area', true );
		$content_width   = (string) get_post_meta( $post->ID, '_utilfoge_layout_content_width', true );
		$disabled_els    = get_post_meta( $post->ID, '_utilfoge_layout_disable_elements', true );
		$disabled_els    = is_array( $disabled_els ) ? $disabled_els : array();
		$file_slug       = $post->post_name ? sanitize_file_name( $post->post_name ) : 'inlay-' . (int) $post->ID;
		$child_theme_dir = get_stylesheet_directory();
		$expected_php    = trailingslashit( $child_theme_dir ) . 'utilfoge-hooks/' . $file_slug . '.php';
		$php_exists      = '' !== $php_file && self::resolve_safe_php_hook_path( $php_file );

		$rules   = self::get_display_rules( $post->ID );
		$choices = self::get_location_choices();
		$langs   = self::get_detected_languages();
		$roles   = wp_roles()->get_names();
		$groups  = self::get_available_hooks();

		$default_tab = ( 'layout' === $mode ) ? 'sidebar' : 'settings';
		?>
		<input type="hidden" name="utilfoge_inlay_type" value="<?php echo esc_attr( $mode ); ?>" />
		<div class="uf-inlay-metabox-wrap uf-inlay-gb-wrap">
			<div class="uf-inlay-editor-banner" style="margin:0;border:0;border-bottom:1px solid var(--gp-border,#ebebea);border-radius:0;">
				<div>
					<span class="uf-inlay-badge uf-inlay-badge--<?php echo esc_attr( $mode ); ?>"><?php echo esc_html( ucfirst( $mode ) ); ?></span>
					<span style="margin-left:8px;color:var(--gp-ink-muted,#696863);">
						<?php
						if ( 'block' === $mode ) {
							esc_html_e( 'Design your layout using the Block Editor above, then choose a hook location and Display Rules below.', 'utility-for-generatepress' );
						} elseif ( 'hook' === $mode ) {
							esc_html_e( 'Author HTML, CSS, JS, JSON-LD, or shortcodes safely, or bind a version-controlled PHP file from your child theme.', 'utility-for-generatepress' );
						} else {
							esc_html_e( 'Override GeneratePress theme layout, footer widgets, content container, and disabled elements using native hooks.', 'utility-for-generatepress' );
						}
						?>
					</span>
				</div>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-inlay' ) ); ?>"><?php esc_html_e( 'All Inlays', 'utility-for-generatepress' ); ?></a>
			</div>

			<div class="uf-inlay-tabs" role="tablist">
				<?php if ( 'layout' === $mode ) : ?>
					<button type="button" class="uf-inlay-tab-btn is-active" data-tab="sidebar" role="tab" aria-selected="true"><?php esc_html_e( 'Sidebar', 'utility-for-generatepress' ); ?></button>
					<button type="button" class="uf-inlay-tab-btn" data-tab="footer" role="tab" aria-selected="false"><?php esc_html_e( 'Footer', 'utility-for-generatepress' ); ?></button>
					<button type="button" class="uf-inlay-tab-btn" data-tab="disable" role="tab" aria-selected="false"><?php esc_html_e( 'Disable Elements', 'utility-for-generatepress' ); ?></button>
					<button type="button" class="uf-inlay-tab-btn" data-tab="content" role="tab" aria-selected="false"><?php esc_html_e( 'Content', 'utility-for-generatepress' ); ?></button>
				<?php else : ?>
					<button type="button" class="uf-inlay-tab-btn is-active" data-tab="settings" role="tab" aria-selected="true"><?php echo 'hook' === $mode ? esc_html__( 'Hook Settings', 'utility-for-generatepress' ) : esc_html__( 'Block Settings', 'utility-for-generatepress' ); ?></button>
				<?php endif; ?>
				<button type="button" class="uf-inlay-tab-btn" data-tab="display" role="tab" aria-selected="false"><?php esc_html_e( 'Display Rules', 'utility-for-generatepress' ); ?></button>
				<button type="button" class="uf-inlay-tab-btn" data-tab="notes" role="tab" aria-selected="false"><?php esc_html_e( 'Internal Notes', 'utility-for-generatepress' ); ?></button>
			</div>

			<?php if ( 'layout' === $mode ) : ?>
				<!-- Tab: Sidebar -->
				<div class="uf-inlay-tab-pane is-active" data-pane="sidebar">
					<table class="uf-inlay-table">
						<tr>
							<th><label for="utilfoge_layout_sidebar"><?php esc_html_e( 'Sidebar Layout', 'utility-for-generatepress' ); ?></label></th>
							<td>
								<select id="utilfoge_layout_sidebar" name="utilfoge_layout_sidebar" class="uf-inlay-wide">
									<option value="" <?php selected( $sidebar_layout, '' ); ?>><?php esc_html_e( 'Default', 'utility-for-generatepress' ); ?></option>
									<option value="right-sidebar" <?php selected( $sidebar_layout, 'right-sidebar' ); ?>><?php esc_html_e( 'Right Sidebar', 'utility-for-generatepress' ); ?></option>
									<option value="left-sidebar" <?php selected( $sidebar_layout, 'left-sidebar' ); ?>><?php esc_html_e( 'Left Sidebar', 'utility-for-generatepress' ); ?></option>
									<option value="no-sidebar" <?php selected( $sidebar_layout, 'no-sidebar' ); ?>><?php esc_html_e( 'No Sidebars', 'utility-for-generatepress' ); ?></option>
									<option value="both-sidebars" <?php selected( $sidebar_layout, 'both-sidebars' ); ?>><?php esc_html_e( 'Both Sidebars', 'utility-for-generatepress' ); ?></option>
									<option value="both-left" <?php selected( $sidebar_layout, 'both-left' ); ?>><?php esc_html_e( 'Both Sidebars on Left', 'utility-for-generatepress' ); ?></option>
									<option value="both-right" <?php selected( $sidebar_layout, 'both-right' ); ?>><?php esc_html_e( 'Both Sidebars on Right', 'utility-for-generatepress' ); ?></option>
								</select>
							</td>
						</tr>
					</table>
				</div>

				<!-- Tab: Footer -->
				<div class="uf-inlay-tab-pane" data-pane="footer">
					<table class="uf-inlay-table">
						<tr>
							<th><label for="utilfoge_layout_footer_widgets"><?php esc_html_e( 'Footer Widgets', 'utility-for-generatepress' ); ?></label></th>
							<td>
								<select id="utilfoge_layout_footer_widgets" name="utilfoge_layout_footer_widgets" class="uf-inlay-wide">
									<option value="" <?php selected( $footer_widgets, '' ); ?>><?php esc_html_e( 'Default', 'utility-for-generatepress' ); ?></option>
									<option value="0" <?php selected( $footer_widgets, '0' ); ?>><?php esc_html_e( '0 Widgets', 'utility-for-generatepress' ); ?></option>
									<option value="1" <?php selected( $footer_widgets, '1' ); ?>><?php esc_html_e( '1 Widget', 'utility-for-generatepress' ); ?></option>
									<option value="2" <?php selected( $footer_widgets, '2' ); ?>><?php esc_html_e( '2 Widgets', 'utility-for-generatepress' ); ?></option>
									<option value="3" <?php selected( $footer_widgets, '3' ); ?>><?php esc_html_e( '3 Widgets', 'utility-for-generatepress' ); ?></option>
									<option value="4" <?php selected( $footer_widgets, '4' ); ?>><?php esc_html_e( '4 Widgets', 'utility-for-generatepress' ); ?></option>
									<option value="5" <?php selected( $footer_widgets, '5' ); ?>><?php esc_html_e( '5 Widgets', 'utility-for-generatepress' ); ?></option>
								</select>
							</td>
						</tr>
					</table>
				</div>

				<!-- Tab: Disable Elements -->
				<div class="uf-inlay-tab-pane" data-pane="disable">
					<table class="uf-inlay-table">
						<tr>
							<th><?php esc_html_e( 'Disable Elements', 'utility-for-generatepress' ); ?></th>
							<td>
								<div class="uf-inlay-check-grid">
									<?php foreach ( self::get_disable_element_options() as $el_key => $el_label ) : ?>
										<label>
											<input type="checkbox" name="utilfoge_layout_disable_elements[]" value="<?php echo esc_attr( $el_key ); ?>" <?php checked( in_array( $el_key, $disabled_els, true ) ); ?> />
											<?php echo esc_html( $el_label ); ?>
										</label>
									<?php endforeach; ?>
								</div>
								<p class="description" style="margin-top:10px;"><?php esc_html_e( 'Uses native GeneratePress Free hooks and filters to remove selected markup cleanly (no CSS display:none).', 'utility-for-generatepress' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- Tab: Content -->
				<div class="uf-inlay-tab-pane" data-pane="content">
					<table class="uf-inlay-table">
						<tr>
							<th><label for="utilfoge_layout_content_area"><?php esc_html_e( 'Content Area', 'utility-for-generatepress' ); ?></label></th>
							<td>
								<select id="utilfoge_layout_content_area" name="utilfoge_layout_content_area" class="uf-inlay-wide">
									<option value="" <?php selected( $content_area, '' ); ?>><?php esc_html_e( 'Default', 'utility-for-generatepress' ); ?></option>
									<option value="full-width" <?php selected( $content_area, 'full-width' ); ?>><?php esc_html_e( 'Full Width (no padding)', 'utility-for-generatepress' ); ?></option>
									<option value="contained" <?php selected( $content_area, 'contained' ); ?>><?php esc_html_e( 'Contained (no padding)', 'utility-for-generatepress' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="utilfoge_layout_content_width"><?php esc_html_e( 'Content Width (px)', 'utility-for-generatepress' ); ?></label></th>
							<td>
								<input type="number" id="utilfoge_layout_content_width" name="utilfoge_layout_content_width" value="<?php echo esc_attr( $content_width ); ?>" min="300" max="2560" placeholder="1200" style="width:140px;" />
								<span class="description"><?php esc_html_e( 'Optional max-width override for #content on matching pages.', 'utility-for-generatepress' ); ?></span>
							</td>
						</tr>
					</table>
				</div>
			<?php else : ?>
				<!-- Tab: Hook / Block Settings -->
				<div class="uf-inlay-tab-pane is-active" data-pane="settings">
					<table class="uf-inlay-table">
						<?php if ( 'hook' === $mode ) : ?>
							<tr>
								<th><label for="utilfoge_inlay_code_editor"><?php esc_html_e( 'Code (HTML / CSS / JS)', 'utility-for-generatepress' ); ?></label></th>
								<td class="uf-inlay-code-wrap">
									<textarea id="utilfoge_inlay_code_editor" name="utilfoge_hook_code" class="uf-inlay-code-fallback" rows="12" placeholder="<!-- HTML, <style>, <script>, JSON-LD, or [shortcode] -->"><?php echo esc_textarea( $code ); ?></textarea>
									<p class="description" style="margin-top:6px;"><?php esc_html_e( 'Wrap CSS in <style>...</style> and JavaScript in <script>...</script>. Saved safely without eval().', 'utility-for-generatepress' ); ?></p>
								</td>
							</tr>
						<?php endif; ?>
						<tr>
							<th><label for="utilfoge_hook_name"><?php esc_html_e( 'Hook', 'utility-for-generatepress' ); ?></label></th>
							<td>
								<select id="utilfoge_hook_name" name="utilfoge_hook_name" class="uf-inlay-wide">
									<?php foreach ( $groups as $group_data ) : ?>
										<optgroup label="<?php echo esc_attr( $group_data['group'] ); ?>">
											<?php foreach ( $group_data['hooks'] as $hk ) : ?>
												<option value="<?php echo esc_attr( $hk ); ?>" <?php selected( $hook, $hk ); ?>><?php echo esc_html( $hk ); ?></option>
											<?php endforeach; ?>
										</optgroup>
									<?php endforeach; ?>
									<option value="custom" <?php selected( $hook, 'custom' ); ?>><?php esc_html_e( 'Custom Hook...', 'utility-for-generatepress' ); ?></option>
								</select>
							</td>
						</tr>
						<tr id="uf-custom-hook-row" style="display:<?php echo 'custom' === $hook ? '' : 'none'; ?>;">
							<th><label for="utilfoge_custom_hook"><?php esc_html_e( 'Custom Hook Name', 'utility-for-generatepress' ); ?></label></th>
							<td>
								<input type="text" id="utilfoge_custom_hook" name="utilfoge_custom_hook" value="<?php echo esc_attr( $custom ); ?>" class="uf-inlay-wide" placeholder="my_custom_action_hook" />
							</td>
						</tr>
						<tr>
							<th><label for="utilfoge_hook_priority"><?php esc_html_e( 'Priority', 'utility-for-generatepress' ); ?></label></th>
							<td>
								<input type="number" id="utilfoge_hook_priority" name="utilfoge_hook_priority" value="<?php echo esc_attr( (int) $priority ); ?>" min="1" max="999" style="width:100px;" />
								<span class="description"><?php esc_html_e( 'Lower numbers run earlier. Default is 10.', 'utility-for-generatepress' ); ?></span>
							</td>
						</tr>
						<?php if ( 'hook' === $mode ) : ?>
							<tr>
								<th><label for="utilfoge_execute_shortcodes"><?php esc_html_e( 'Execute Shortcodes', 'utility-for-generatepress' ); ?></label></th>
								<td>
									<label><input type="checkbox" id="utilfoge_execute_shortcodes" name="utilfoge_execute_shortcodes" value="1" <?php checked( $exec_sc ); ?> /> <?php esc_html_e( 'Process shortcodes inside this hook output.', 'utility-for-generatepress' ); ?></label>
								</td>
							</tr>
							<tr>
								<th><label for="utilfoge_php_hook_file"><?php esc_html_e( 'PHP Hook File (No eval())', 'utility-for-generatepress' ); ?></label></th>
								<td>
									<input type="text" id="utilfoge_php_hook_file" name="utilfoge_php_hook_file" value="<?php echo esc_attr( $php_file ); ?>" class="uf-inlay-wide" placeholder="<?php echo esc_attr( $file_slug . '.php' ); ?>" style="font-family:monospace;" />
									<?php if ( '' !== $php_file ) : ?>
										<span class="utilfoge-pill <?php echo $php_exists ? 'utilfoge-pill--success' : 'utilfoge-pill--muted'; ?>" style="margin-left:8px;">
											<?php echo $php_exists ? esc_html__( 'file found', 'utility-for-generatepress' ) : esc_html__( 'file missing', 'utility-for-generatepress' ); ?>
										</span>
									<?php endif; ?>
									<p class="description" style="margin-top:6px;">
										<?php
										printf(
											/* translators: %s: directory path */
											esc_html__( 'For WordPress.org compliance and security, PHP is loaded strictly from version-controlled files inside %s (never executed from the database). Build a child theme in Foundry > Nuance > Child Theme to enable this folder automatically.', 'utility-for-generatepress' ),
											'<code>' . esc_html( basename( $child_theme_dir ) . '/utilfoge-hooks/' ) . '</code>'
										);
										?>
									</p>
								</td>
							</tr>
						<?php endif; ?>
					</table>
				</div>
			<?php endif; ?>

			<!-- Tab: Display Rules -->
			<div class="uf-inlay-tab-pane<?php echo '' === $default_tab ? ' is-active' : ''; ?>" data-pane="display">
				<table class="uf-inlay-table">
					<tr>
						<th><?php esc_html_e( 'Location', 'utility-for-generatepress' ); ?></th>
						<td>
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
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Exclude', 'utility-for-generatepress' ); ?></th>
						<td>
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
						</td>
					</tr>
					<tr>
						<th><label for="utilfoge_dr_user"><?php esc_html_e( 'Users', 'utility-for-generatepress' ); ?></label></th>
						<td>
							<select id="utilfoge_dr_user" name="utilfoge_dr_user" class="uf-inlay-wide">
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
						</td>
					</tr>
					<tr>
						<th><label for="utilfoge_dr_language"><?php esc_html_e( 'Language', 'utility-for-generatepress' ); ?></label></th>
						<td>
							<?php if ( ! empty( $langs ) ) : ?>
								<select id="utilfoge_dr_language" name="utilfoge_dr_language" class="uf-inlay-wide">
									<option value="" <?php selected( $rules['language'], '' ); ?>><?php esc_html_e( 'All Languages', 'utility-for-generatepress' ); ?></option>
									<?php foreach ( $langs as $code_key => $lang_label ) : ?>
										<option value="<?php echo esc_attr( $code_key ); ?>" <?php selected( $rules['language'], $code_key ); ?>><?php echo esc_html( $lang_label ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php else : ?>
								<input id="utilfoge_dr_language" type="text" name="utilfoge_dr_language" value="<?php echo esc_attr( $rules['language'] ); ?>" placeholder="<?php esc_attr_e( 'All languages (or e.g. en, id)', 'utility-for-generatepress' ); ?>" style="width:260px;" />
								<span class="description"><?php esc_html_e( 'Auto-detects Polylang and WPML when active.', 'utility-for-generatepress' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>

			<!-- Tab: Internal Notes -->
			<div class="uf-inlay-tab-pane" data-pane="notes">
				<table class="uf-inlay-table">
					<tr>
						<th><label for="utilfoge_internal_notes"><?php esc_html_e( 'Internal Notes', 'utility-for-generatepress' ); ?></label></th>
						<td>
							<textarea id="utilfoge_internal_notes" name="utilfoge_internal_notes" class="uf-inlay-notes" placeholder="<?php esc_attr_e( 'Optional developer or editor notes (never rendered on the frontend).', 'utility-for-generatepress' ); ?>"><?php echo esc_textarea( $notes ); ?></textarea>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<template id="uf-dr-options-tpl">
			<?php foreach ( $choices as $ck => $cl ) : ?>
				<option value="<?php echo esc_attr( $ck ); ?>"><?php echo esc_html( $cl ); ?></option>
			<?php endforeach; ?>
		</template>
		<?php
	}

	/**
	 * Official Disable Elements keys supported via native GP Free hooks.
	 *
	 * @return array<string, string>
	 */
	public static function get_disable_element_options() {
		return array(
			'top_bar'        => __( 'Top Bar', 'utility-for-generatepress' ),
			'header'         => __( 'Header', 'utility-for-generatepress' ),
			'primary_nav'    => __( 'Primary Navigation', 'utility-for-generatepress' ),
			'secondary_nav'  => __( 'Secondary Navigation', 'utility-for-generatepress' ),
			'featured_image' => __( 'Featured Image / Page Header', 'utility-for-generatepress' ),
			'title'          => __( 'Content Title', 'utility-for-generatepress' ),
			'footer'         => __( 'Footer', 'utility-for-generatepress' ),
		);
	}

	/**
	 * Persist Inlay meta box settings, Layout options, and Display Rules.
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

		$type = isset( $_POST['utilfoge_inlay_type'] ) ? self::normalize_type( sanitize_key( wp_unslash( $_POST['utilfoge_inlay_type'] ) ) ) : 'block';
		update_post_meta( $post_id, '_utilfoge_inlay_type', $type );

		if ( isset( $_POST['utilfoge_hook_name'] ) ) {
			update_post_meta( $post_id, '_utilfoge_hook_name', sanitize_key( wp_unslash( $_POST['utilfoge_hook_name'] ) ) );
		}
		if ( isset( $_POST['utilfoge_custom_hook'] ) ) {
			update_post_meta( $post_id, '_utilfoge_custom_hook', sanitize_key( wp_unslash( $_POST['utilfoge_custom_hook'] ) ) );
		}
		if ( isset( $_POST['utilfoge_hook_priority'] ) ) {
			update_post_meta( $post_id, '_utilfoge_hook_priority', max( 1, min( 999, absint( wp_unslash( $_POST['utilfoge_hook_priority'] ) ) ) ) );
		}

		update_post_meta( $post_id, '_utilfoge_execute_shortcodes', ! empty( $_POST['utilfoge_execute_shortcodes'] ) ? '1' : '0' );

		if ( isset( $_POST['utilfoge_hook_code'] ) ) {
			// Privileged admin/editor code storage (same trust level as GP Hooks; never eval'd).
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw_code = (string) wp_unslash( $_POST['utilfoge_hook_code'] );
			if ( current_user_can( 'unfiltered_html' ) ) {
				update_post_meta( $post_id, '_utilfoge_hook_code', $raw_code );
			} else {
				update_post_meta( $post_id, '_utilfoge_hook_code', wp_kses_post( $raw_code ) );
			}
		}

		if ( isset( $_POST['utilfoge_php_hook_file'] ) ) {
			$raw_file = sanitize_file_name( (string) wp_unslash( $_POST['utilfoge_php_hook_file'] ) );
			if ( '' !== $raw_file && '.php' !== strtolower( substr( $raw_file, -4 ) ) ) {
				$raw_file = '';
			}
			update_post_meta( $post_id, '_utilfoge_php_hook_file', $raw_file );
		}

		if ( isset( $_POST['utilfoge_internal_notes'] ) ) {
			update_post_meta( $post_id, '_utilfoge_internal_notes', sanitize_textarea_field( wp_unslash( $_POST['utilfoge_internal_notes'] ) ) );
		}

		// Layout fields.
		$allowed_sidebars = array( '', 'right-sidebar', 'left-sidebar', 'no-sidebar', 'both-sidebars', 'both-left', 'both-right' );
		if ( isset( $_POST['utilfoge_layout_sidebar'] ) ) {
			$sb = sanitize_key( wp_unslash( $_POST['utilfoge_layout_sidebar'] ) );
			update_post_meta( $post_id, '_utilfoge_layout_sidebar', in_array( $sb, $allowed_sidebars, true ) ? $sb : '' );
		}
		if ( isset( $_POST['utilfoge_layout_footer_widgets'] ) ) {
			$fw = sanitize_text_field( wp_unslash( $_POST['utilfoge_layout_footer_widgets'] ) );
			update_post_meta( $post_id, '_utilfoge_layout_footer_widgets', in_array( $fw, array( '', '0', '1', '2', '3', '4', '5' ), true ) ? $fw : '' );
		}
		if ( isset( $_POST['utilfoge_layout_content_area'] ) ) {
			$ca = sanitize_key( wp_unslash( $_POST['utilfoge_layout_content_area'] ) );
			update_post_meta( $post_id, '_utilfoge_layout_content_area', in_array( $ca, array( '', 'full-width', 'contained' ), true ) ? $ca : '' );
		}
		if ( isset( $_POST['utilfoge_layout_content_width'] ) ) {
			$cw_raw = sanitize_text_field( wp_unslash( $_POST['utilfoge_layout_content_width'] ) );
			update_post_meta( $post_id, '_utilfoge_layout_content_width', '' !== $cw_raw ? (string) max( 300, min( 2560, absint( $cw_raw ) ) ) : '' );
		}
		$valid_disable = array_keys( self::get_disable_element_options() );
		$raw_disable   = isset( $_POST['utilfoge_layout_disable_elements'] ) && is_array( $_POST['utilfoge_layout_disable_elements'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['utilfoge_layout_disable_elements'] ) )
			: array();
		update_post_meta( $post_id, '_utilfoge_layout_disable_elements', array_values( array_intersect( $raw_disable, $valid_disable ) ) );

		// Structured Display Rules.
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
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Display rule meta array key, not get_posts().
				'exclude'  => $exclude_rules,
				'user'     => $user_rule,
				'language' => $lang_rule,
			)
		);

		$primary_loc = ! empty( $include_rules[0]['rule'] ) ? $include_rules[0]['rule'] : 'entire_site';
		$primary_ids = ! empty( $include_rules[0]['ids'] ) ? $include_rules[0]['ids'] : '';
		update_post_meta( $post_id, '_utilfoge_display_location', $primary_loc );
		update_post_meta( $post_id, '_utilfoge_display_ids', $primary_ids );
	}

	/**
	 * Inject native Disable Elements checkboxes into GeneratePress Free's Layout meta box.
	 *
	 * @param array $stored_meta Post meta passed by GP Free.
	 */
	public function render_page_disable_elements( $stored_meta ) {
		global $post;
		if ( ! $post || self::POST_TYPE === $post->post_type ) {
			return;
		}
		wp_nonce_field( 'utilfoge_page_de_save', 'utilfoge_page_de_nonce' );
		echo '<style>#generate-layout-disable-elements .generate_disable_elements > span { display: none !important; }</style>';
		echo '<div class="utilfoge-gp-de-extra" style="margin-top:8px;">';
		foreach ( self::get_disable_element_options() as $key => $label ) {
			if ( 'title' === $key ) {
				// GP Free already renders Content Title (_generate-disable-headline).
				continue;
			}
			$meta_key = '_utilfoge_disable_' . $key;
			$checked  = 'true' === (string) get_post_meta( $post->ID, $meta_key, true );
			echo '<label style="display:block;margin:0 0 8px;" for="uf_de_' . esc_attr( $key ) . '">';
			echo '<input type="checkbox" id="uf_de_' . esc_attr( $key ) . '" name="' . esc_attr( $meta_key ) . '" value="true" ' . checked( $checked, true, false ) . ' /> ';
			echo esc_html( $label );
			echo '</label>';
		}
		echo '</div>';
	}

	/**
	 * Persist per-page Disable Elements meta values.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_page_disable_elements( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $post || self::POST_TYPE === $post->post_type ) {
			return;
		}
		$nonce = isset( $_POST['utilfoge_page_de_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['utilfoge_page_de_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'utilfoge_page_de_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( array_keys( self::get_disable_element_options() ) as $key ) {
			if ( 'title' === $key ) {
				continue;
			}
			$meta_key = '_utilfoge_disable_' . $key;
			if ( ! empty( $_POST[ $meta_key ] ) ) {
				update_post_meta( $post_id, $meta_key, 'true' );
			} else {
				delete_post_meta( $post_id, $meta_key );
			}
		}
	}

	/**
	 * Register custom admin list table columns (`Type`, `Location`, `Exclusions`, `Users`).
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function register_list_columns( $columns ) {
		$new = array();
		foreach ( $columns as $k => $v ) {
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['inlay_type']     = __( 'Type', 'utility-for-generatepress' );
				$new['inlay_location'] = __( 'Location', 'utility-for-generatepress' );
				$new['inlay_exclude']  = __( 'Exclusions', 'utility-for-generatepress' );
				$new['inlay_users']    = __( 'Users', 'utility-for-generatepress' );
			}
		}
		return $new;
	}

	/**
	 * Render custom admin list table column values.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Row post ID.
	 */
	public function render_list_column( $column, $post_id ) {
		$rules   = self::get_display_rules( $post_id );
		$choices = self::get_location_choices();

		if ( 'inlay_type' === $column ) {
			$type = self::get_post_type_mode( $post_id );
			echo '<span class="uf-inlay-badge uf-inlay-badge--' . esc_attr( $type ) . '">' . esc_html( ucfirst( $type ) ) . '</span>';
		} elseif ( 'inlay_location' === $column ) {
			$labels = array();
			foreach ( $rules['include'] as $inc ) {
				$r        = (string) ( $inc['rule'] ?? '' );
				$labels[] = $choices[ $r ] ?? $r;
			}
			echo esc_html( implode( ', ', array_filter( $labels ) ) ?: 'Entire Site' );
		} elseif ( 'inlay_exclude' === $column ) {
			$labels = array();
			foreach ( $rules['exclude'] as $exc ) {
				$r        = (string) ( $exc['rule'] ?? '' );
				$labels[] = $choices[ $r ] ?? $r;
			}
			echo esc_html( implode( ', ', array_filter( $labels ) ) ?: '-' );
		} elseif ( 'inlay_users' === $column ) {
			echo esc_html( ucwords( str_replace( array( 'role:', '_' ), array( 'Role: ', ' ' ), $rules['user'] ) ) );
		}
	}

	/**
	 * Render Type filter dropdown above the Inlay list table.
	 *
	 * @param string $post_type Current post type.
	 */
	public function render_type_filter_dropdown( $post_type ) {
		if ( self::POST_TYPE !== $post_type ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$selected = isset( $_GET['inlay_type_filter'] ) ? sanitize_key( wp_unslash( $_GET['inlay_type_filter'] ) ) : '';
		?>
		<select name="inlay_type_filter">
			<option value=""><?php esc_html_e( 'All Inlay Types', 'utility-for-generatepress' ); ?></option>
			<option value="block" <?php selected( $selected, 'block' ); ?>><?php esc_html_e( 'Block', 'utility-for-generatepress' ); ?></option>
			<option value="hook" <?php selected( $selected, 'hook' ); ?>><?php esc_html_e( 'Hook', 'utility-for-generatepress' ); ?></option>
			<option value="layout" <?php selected( $selected, 'layout' ); ?>><?php esc_html_e( 'Layout', 'utility-for-generatepress' ); ?></option>
		</select>
		<?php
	}

	/**
	 * Filter Inlay admin list query by selected Type.
	 *
	 * @param WP_Query $query Admin query.
	 */
	public function apply_type_filter_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter = isset( $_GET['inlay_type_filter'] ) ? sanitize_key( wp_unslash( $_GET['inlay_type_filter'] ) ) : '';
		if ( ! in_array( $filter, self::PRIMARY_TYPES, true ) ) {
			return;
		}
		$values = ( 'hook' === $filter ) ? array( 'hook', 'html', 'css', 'js' ) : array( $filter );
		$query->set(
			'meta_query',
			array(
				array(
					'key'     => '_utilfoge_inlay_type',
					'value'   => $values,
					'compare' => 'IN',
				),
			)
		);
	}

	/**
	 * Strictly resolve a child theme PHP hook file path (realpath jail check, zero traversal).
	 *
	 * @param string $filename Raw filename.
	 * @return string|false Resolved absolute path or false.
	 */
	public static function resolve_safe_php_hook_path( $filename ) {
		$clean = sanitize_file_name( (string) $filename );
		if ( '' === $clean || '.php' !== strtolower( substr( $clean, -4 ) ) ) {
			return false;
		}
		$hooks_dir = realpath( trailingslashit( get_stylesheet_directory() ) . 'utilfoge-hooks' );
		if ( ! $hooks_dir ) {
			return false;
		}
		$candidate = realpath( $hooks_dir . DIRECTORY_SEPARATOR . $clean );
		if ( ! $candidate || 0 !== strpos( $candidate, $hooks_dir . DIRECTORY_SEPARATOR ) || ! is_file( $candidate ) ) {
			return false;
		}
		return $candidate;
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
	 * Attach matching published Inlays and per-page Disable Elements to frontend hooks.
	 */
	public function attach_frontend_runtime() {
		if ( is_admin() ) {
			return;
		}

		// 1. Per-page Disable Elements (when viewing singular post/page).
		if ( is_singular() ) {
			$pid     = get_queried_object_id();
			$to_hide = array();
			foreach ( array_keys( self::get_disable_element_options() ) as $key ) {
				if ( 'title' === $key ) {
					continue;
				}
				if ( 'true' === (string) get_post_meta( $pid, '_utilfoge_disable_' . $key, true ) ) {
					$to_hide[] = $key;
				}
			}
			if ( ! empty( $to_hide ) ) {
				self::apply_disable_elements( $to_hide );
			}
		}

		// 2. Published Inlay Elements.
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

			$raw_type = (string) get_post_meta( $el->ID, '_utilfoge_inlay_type', true );
			$mode     = self::normalize_type( $raw_type );

			if ( 'layout' === $mode ) {
				$this->apply_layout_element( $el->ID );
				continue;
			}

			$hook_name = (string) get_post_meta( $el->ID, '_utilfoge_hook_name', true );
			if ( 'custom' === $hook_name ) {
				$hook_name = (string) get_post_meta( $el->ID, '_utilfoge_custom_hook', true );
			}
			$hook_name = sanitize_key( $hook_name );
			if ( '' === $hook_name ) {
				continue;
			}

			$priority = (int) get_post_meta( $el->ID, '_utilfoge_hook_priority', true );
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

			$content   = $el->post_content;
			$code      = (string) get_post_meta( $el->ID, '_utilfoge_hook_code', true );
			$php_file  = (string) get_post_meta( $el->ID, '_utilfoge_php_hook_file', true );
			$exec_sc   = '1' === (string) get_post_meta( $el->ID, '_utilfoge_execute_shortcodes', true );
			$safe_path = '' !== $php_file ? self::resolve_safe_php_hook_path( $php_file ) : false;

			add_action(
				$hook_name,
				static function () use ( $mode, $raw_type, $content, $code, $safe_path, $exec_sc ) {
					if ( 'hook' === $mode ) {
						$output = $code;
						if ( '' === $output && '' !== $content ) {
							if ( 'css' === $raw_type ) {
								$output = "<style class=\"utilfoge-inlay-css\">\n" . wp_strip_all_tags( $content ) . "\n</style>\n";
							} elseif ( 'js' === $raw_type ) {
								$output = "<script class=\"utilfoge-inlay-js\">\n" . str_ireplace( array( '<script>', '</script>' ), '', $content ) . "\n</script>\n";
							} else {
								$output = $content;
							}
						}
						if ( '' !== $output ) {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin-authored hook markup/code (zero eval()).
							echo $exec_sc ? do_shortcode( $output ) : $output;
						}
						if ( $safe_path ) {
							include $safe_path; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- Verified strictly inside child theme utilfoge-hooks/.
						}
					} else {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered Gutenberg block markup.
						echo do_blocks( $content );
					}
				},
				$priority
			);
		}
	}

	/**
	 * Apply a matching `layout` Inlay using official GeneratePress Free filters/hooks.
	 *
	 * @param int $el_id Layout Inlay post ID.
	 */
	public function apply_layout_element( $el_id ) {
		$sidebar = (string) get_post_meta( $el_id, '_utilfoge_layout_sidebar', true );
		if ( '' !== $sidebar ) {
			add_filter(
				'generate_sidebar_layout',
				static function () use ( $sidebar ) {
					return $sidebar;
				},
				20
			);
		}

		$fw = (string) get_post_meta( $el_id, '_utilfoge_layout_footer_widgets', true );
		if ( '' !== $fw ) {
			add_filter(
				'generate_footer_widgets',
				static function () use ( $fw ) {
					return (int) $fw;
				},
				20
			);
		}

		$content_area = (string) get_post_meta( $el_id, '_utilfoge_layout_content_area', true );
		if ( in_array( $content_area, array( 'full-width', 'contained' ), true ) ) {
			$cls = 'full-width' === $content_area ? 'full-width-content' : 'contained-content';
			add_filter(
				'body_class',
				static function ( $classes ) use ( $cls ) {
					$classes[] = $cls;
					return $classes;
				},
				20
			);
		}

		$width = (int) get_post_meta( $el_id, '_utilfoge_layout_content_width', true );
		if ( $width >= 300 ) {
			add_action(
				'wp_head',
				static function () use ( $width ) {
					echo '<style id="utilfoge-inlay-width">#content{max-width:' . (int) $width . "px;margin-left:auto;margin-right:auto;}</style>\n";
				},
				30
			);
		}

		$disabled = get_post_meta( $el_id, '_utilfoge_layout_disable_elements', true );
		if ( is_array( $disabled ) && ! empty( $disabled ) ) {
			self::apply_disable_elements( $disabled );
		}
	}

	/**
	 * Apply true markup removal via native GeneratePress Free hooks/filters (zero CSS display:none).
	 *
	 * @param array<int, string> $elements Keys to disable.
	 */
	public static function apply_disable_elements( $elements ) {
		foreach ( $elements as $key ) {
			switch ( $key ) {
				case 'top_bar':
					$pri = has_action( 'generate_before_header', 'generate_top_bar' );
					if ( false !== $pri ) {
						remove_action( 'generate_before_header', 'generate_top_bar', $pri );
					}
					remove_action( 'generate_inside_secondary_navigation', 'generate_secondary_nav_top_bar_widget', 10 );
					break;

				case 'header':
					$pri = has_action( 'generate_header', 'generate_construct_header' );
					if ( false !== $pri ) {
						remove_action( 'generate_header', 'generate_construct_header', $pri );
					}
					break;

				case 'primary_nav':
					add_filter( 'generate_navigation_location', '__return_false', 20 );
					add_filter( 'generate_disable_mobile_header_menu', '__return_true', 20 );
					break;

				case 'secondary_nav':
					add_filter(
						'has_nav_menu',
						static function ( $has, $location ) {
							return 'secondary' === $location ? false : $has;
						},
						20,
						2
					);
					break;

				case 'featured_image':
					remove_action( 'generate_after_entry_header', 'generate_post_image' );
					remove_action( 'generate_before_content', 'generate_featured_page_header_area', 10 );
					remove_action( 'generate_before_entry_title', 'generate_featured_page_header_inside_single', 10 );
					remove_action( 'generate_after_header', 'generate_featured_page_header', 10 );
					break;

				case 'title':
					add_filter( 'generate_show_title', '__return_false', 20 );
					break;

				case 'footer':
					$pri = has_action( 'generate_footer', 'generate_construct_footer' );
					if ( false !== $pri ) {
						remove_action( 'generate_footer', 'generate_construct_footer', $pri );
					}
					add_filter( 'generate_footer_widgets', '__return_zero', 25 );
					break;
			}
		}
	}

	/**
	 * Evaluate full Display Rules (Include, Exclude, User, Language).
	 *
	 * @param array $rules Structured display rules array.
	 * @return bool
	 */
	public function should_render_element( $rules ) {
		if ( ! empty( $rules['language'] ) && self::get_current_language() !== sanitize_key( (string) $rules['language'] ) ) {
			return false;
		}

		$user_rule = isset( $rules['user'] ) ? (string) $rules['user'] : 'all';
		if ( ! $this->matches_user( $user_rule ) ) {
			return false;
		}

		if ( ! empty( $rules['exclude'] ) && is_array( $rules['exclude'] ) ) {
			foreach ( $rules['exclude'] as $exc ) {
				if ( $this->matches_location( $exc['rule'] ?? '', $exc['ids'] ?? '' ) ) {
					return false;
				}
			}
		}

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
