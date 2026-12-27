<?php
/**
 * Lexicon Module: Global Styles, Design Tokens & Block Editor DX.
 *
 * Single source of truth for classes & tokens in Foundry:
 * 1. Canonical entry schema aligned 1:1 with GenerateBlocks Pro `gblocks_styles`:
 *    `selector`, `name`, `label`, `category`, `source`, `data`, `css`, `targets`, `description`.
 * 2. Design Tokens consolidated inside Foundry > Lexicon > Design Tokens (keeping
 *    `wpids_nuance_config` synced for Relay `/probe` & `sync_nuance`).
 * 3. REST API (`/wp-json/utilfoge/v1/lexicon/save-style` and `/save-tokens`) for
 *    live editing inside the Block Editor dual-tab sidebar.
 * 4. Enqueues compiled Nuance + Lexicon CSS via `enqueue_block_assets` so classes
 *    preview accurately inside WP 6.7+/7.2's `iframe[name="editor-canvas"]`.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Lexicon_Module {

	const OPTION_KEY = 'utilfoge_lexicon_config';

	/**
	 * Safe HTML attribute names permitted for Custom Attributes rendering.
	 * Inline event handlers (`on*`) are strictly forbidden.
	 *
	 * @var array<string>
	 */
	const ALLOWED_ATTRS = array(
		'id',
		'role',
		'title',
		'tabindex',
		'target',
		'rel',
		'loading',
		'decoding',
		'fetchpriority',
		'itemscope',
		'itemtype',
		'itemprop',
		'dir',
		'lang',
		'autocomplete',
		'inputmode',
	);

	/**
	 * Default Lexicon config.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'enable_custom_attrs'       => true,
			'enable_class_autocomplete' => true,
			'enable_css_mode_sync'      => true,
			'classes'                   => array(),
			'last_synced_at'            => '',
		);
	}

	/**
	 * Safe HTML base element selectors allowed for Style Book BASE editing.
	 *
	 * @var array<string>
	 */
	const BASE_SELECTORS = array(
		'body',
		'a',
		'a:hover',
		'p',
		'h1',
		'h2',
		'h3',
		'h4',
		'h5',
		'h6',
		'h1, h2, h3, h4, h5, h6',
	);

	/**
	 * Normalize a Lexicon/GlobalStyle entry into the canonical GB Pro-compatible format.
	 *
	 * @param array $entry Raw entry.
	 * @return array|null Canonical entry or null if invalid.
	 */
	public static function normalize_entry( $entry ) {
		if ( ! is_array( $entry ) ) {
			return null;
		}

		$raw_selector = isset( $entry['selector'] ) ? trim( (string) $entry['selector'] ) : '';
		$lower_sel    = strtolower( preg_replace( '/\s+/', ' ', $raw_selector ) );
		$is_base_sel  = in_array( $lower_sel, self::BASE_SELECTORS, true );

		if ( $is_base_sel ) {
			$name     = 'base-' . sanitize_key( str_replace( array( ', ', ',', ':', ' ' ), '-', $lower_sel ) );
			$selector = $lower_sel;
		} else {
			$raw_name = isset( $entry['name'] ) ? (string) $entry['name'] : $raw_selector;
			$name     = self::sanitize_class_name( $raw_name );
			if ( '' === $name ) {
				return null;
			}
			$selector = '' !== $raw_selector ? wp_strip_all_tags( $raw_selector ) : '.' . $name;
			if ( 0 !== strpos( $selector, '.' ) && 0 !== strpos( $selector, '#' ) && 0 !== strpos( $selector, ':' ) ) {
				$selector = '.' . $name;
			}
		}

		$data    = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();
		$targets = isset( $entry['targets'] ) && is_array( $entry['targets'] ) ? array_values( $entry['targets'] ) : array();

		return array(
			'selector'    => $selector,
			'name'        => $name,
			'label'       => sanitize_text_field( (string) ( $entry['label'] ?? $name ) ),
			'category'    => sanitize_text_field( (string) ( $entry['category'] ?? ( $is_base_sel ? 'Base' : 'General' ) ) ),
			'source'      => sanitize_key( (string) ( $entry['source'] ?? 'lexicon' ) ),
			'data'        => $data,
			'css'         => trim( wp_strip_all_tags( (string) ( $entry['css'] ?? '' ) ) ),
			'targets'     => $targets,
			'description' => sanitize_text_field( (string) ( $entry['description'] ?? '' ) ),
		);
	}

	/**
	 * Load Lexicon config merged with defaults and normalized to canonical schema.
	 *
	 * @return array
	 */
	public static function get_config() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged     = array_merge( self::get_defaults(), $saved );
		$normalized = array();
		if ( is_array( $merged['classes'] ) ) {
			foreach ( $merged['classes'] as $raw_entry ) {
				$clean = self::normalize_entry( $raw_entry );
				if ( $clean ) {
					$normalized[ $clean['name'] ] = $clean;
				}
			}
		}
		$merged['classes'] = $normalized;
		return $merged;
	}

	/**
	 * Persist sanitized Lexicon config using canonical GB Pro-compatible entries.
	 *
	 * @param array $incoming Incoming config.
	 * @return array Saved config.
	 */
	public static function save_config( $incoming ) {
		$current = self::get_config();
		$classes = array();

		if ( isset( $incoming['classes'] ) && is_array( $incoming['classes'] ) ) {
			foreach ( $incoming['classes'] as $entry ) {
				$clean = self::normalize_entry( $entry );
				if ( $clean ) {
					$classes[ $clean['name'] ] = $clean;
				}
			}
		} else {
			$classes = $current['classes'];
		}

		$next = array(
			'enable_custom_attrs'       => isset( $incoming['enable_custom_attrs'] ) ? (bool) $incoming['enable_custom_attrs'] : $current['enable_custom_attrs'],
			'enable_class_autocomplete' => isset( $incoming['enable_class_autocomplete'] ) ? (bool) $incoming['enable_class_autocomplete'] : $current['enable_class_autocomplete'],
			'enable_css_mode_sync'      => isset( $incoming['enable_css_mode_sync'] ) ? (bool) $incoming['enable_css_mode_sync'] : $current['enable_css_mode_sync'],
			'classes'                   => $classes,
			'last_synced_at'            => isset( $incoming['last_synced_at'] ) ? sanitize_text_field( (string) $incoming['last_synced_at'] ) : $current['last_synced_at'],
		);

		update_option( self::OPTION_KEY, $next, false );
		return $next;
	}

	/**
	 * Compile CSS string for all Lexicon-authored classes.
	 *
	 * @return string
	 */
	public static function build_lexicon_css() {
		$cfg   = self::get_config();
		$rules = array();
		foreach ( $cfg['classes'] as $entry ) {
			if ( empty( $entry['css'] ) || empty( $entry['selector'] ) ) {
				continue;
			}
			// Avoid duplicating Nuance CSS when rendered together.
			if ( 'nuance' === ( $entry['source'] ?? '' ) ) {
				continue;
			}
			$css = trim( (string) $entry['css'] );
			if ( false !== strpos( $css, '{' ) ) {
				$rules[] = $css;
			} else {
				$rules[] = $entry['selector'] . ' { ' . $css . ' }';
			}
		}
		return implode( "\n", $rules );
	}

	/**
	 * Compile combined Nuance + Lexicon CSS for live editor iframe preview.
	 *
	 * @return string
	 */
	public static function build_combined_preview_css() {
		$parts = array();
		if ( class_exists( 'UTILFOGE_Nuance_Module' ) ) {
			$nuance_css = UTILFOGE_Nuance_Module::build_css();
			if ( '' !== $nuance_css ) {
				$parts[] = $nuance_css;
			}
		}
		$lex_css = self::build_lexicon_css();
		if ( '' !== $lex_css ) {
			$parts[] = $lex_css;
		}
		return implode( "\n", $parts );
	}

	/**
	 * Register WordPress hooks.
	 */
	public function init() {
		if ( ! UTILFOGE_Foundry::is_active() ) {
			return;
		}

		$cfg = self::get_config();

		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_canvas_css' ), 26 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ), 30 );
		add_action( 'wp_head', array( $this, 'output_lexicon_css' ), 26 );
		add_action( 'admin_post_utilfoge_save_lexicon', array( $this, 'handle_admin_save' ) );
		add_action( 'admin_post_utilfoge_sync_lexicon', array( $this, 'handle_admin_sync' ) );
		add_action( 'admin_post_utilfoge_lexicon_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_utilfoge_lexicon_import', array( $this, 'handle_import' ) );

		if ( ! empty( $cfg['enable_custom_attrs'] ) ) {
			add_filter( 'register_block_type_args', array( $this, 'register_custom_attrs_schema' ), 20, 2 );
			add_filter( 'render_block', array( $this, 'apply_custom_attrs' ), 20, 2 );
		}

		if ( ! empty( $cfg['enable_css_mode_sync'] ) ) {
			add_action( 'rest_after_insert_gblocks_styles', array( $this, 'on_gb_style_saved' ), 30 );
			add_action( 'save_post_gblocks_styles', array( $this, 'on_gb_style_saved' ), 30 );
		}
	}

	/**
	 * Register authenticated REST endpoints for Block Editor live style/token saving.
	 */
	public function register_rest_routes() {
		register_rest_route(
			UTILFOGE_Bridge::REST_NAMESPACE,
			'/lexicon/save-style',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_save_style' ),
					'permission_callback' => array( __CLASS__, 'rest_can_edit' ),
				),
			)
		);

		register_rest_route(
			UTILFOGE_Bridge::REST_NAMESPACE,
			'/lexicon/save-tokens',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_save_tokens' ),
					'permission_callback' => array( __CLASS__, 'rest_can_edit' ),
				),
			)
		);

		register_rest_route(
			UTILFOGE_Bridge::REST_NAMESPACE,
			'/lexicon/gb-styles-entities',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'rest_get_gb_style_entities' ),
					'permission_callback' => static function () {
						return current_user_can( 'edit_posts' );
					},
				),
			)
		);
	}

	/**
	 * REST handler: Return Lexicon Global Styles formatted as virtual `gblocks_styles`
	 * entities so GenerateBlocks v2's StylesBuilder resolves inherited global values
	 * and displays native purple Global indicator dots without registering an extra CPT.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_get_gb_style_entities() {
		$classes = self::get_autocomplete_classes();
		$out     = array();
		$idx     = 1;
		foreach ( $classes as $entry ) {
			$out[] = array(
				'id'                => $idx++,
				'gb_style_selector' => $entry['selector'] ?? ( '.' . $entry['name'] ),
				'gb_style_data'     => isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : new stdClass(),
				'gb_style_css'      => $entry['css'] ?? '',
				'gb_style_targets'  => isset( $entry['targets'] ) && is_array( $entry['targets'] ) ? $entry['targets'] : array(),
			);
		}
		return rest_ensure_response( $out );
	}

	/**
	 * Permission callback for Lexicon REST routes.
	 *
	 * @return bool
	 */
	public static function rest_can_edit() {
		return current_user_can( 'edit_theme_options' ) || current_user_can( 'manage_options' );
	}

	/**
	 * REST handler: Create, update, or delete a single canonical Global Style entry.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_save_style( $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$cfg    = self::get_config();
		$action = isset( $params['action'] ) ? sanitize_key( (string) $params['action'] ) : 'upsert';

		if ( 'delete' === $action ) {
			$raw_del = (string) ( $params['name'] ?? $params['selector'] ?? '' );
			$name    = isset( $cfg['classes'][ $raw_del ] ) ? $raw_del : self::sanitize_class_name( $raw_del );
			if ( '' !== $name && isset( $cfg['classes'][ $name ] ) ) {
				$del_selector = $cfg['classes'][ $name ]['selector'] ?? '';
				unset( $cfg['classes'][ $name ] );
				self::save_config( $cfg );
				// Also remove matching selector from shared Nuance global_styles so deleted items do not reappear.
				if ( '' !== $del_selector && class_exists( 'UTILFOGE_Nuance_Module' ) ) {
					$nuance = UTILFOGE_Nuance_Module::get_config();
					if ( isset( $nuance['global_styles'][ $del_selector ] ) ) {
						unset( $nuance['global_styles'][ $del_selector ] );
						UTILFOGE_Nuance_Module::save_config( $nuance );
					}
				}
			}
		} else {
			$clean = self::normalize_entry(
				array(
					'selector'    => $params['selector'] ?? '',
					'name'        => $params['name'] ?? ( $params['selector'] ?? '' ),
					'label'       => $params['label'] ?? '',
					'category'    => $params['category'] ?? 'General',
					'source'      => 'lexicon',
					'data'        => isset( $params['data'] ) && is_array( $params['data'] ) ? $params['data'] : array(),
					'css'         => $params['css'] ?? '',
					'targets'     => isset( $params['targets'] ) && is_array( $params['targets'] ) ? $params['targets'] : array(),
					'description' => $params['description'] ?? '',
				)
			);
			if ( ! $clean ) {
				return new WP_Error( 'invalid_style', __( 'A valid CSS class or base selector is required.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
			}
			$cfg['classes'][ $clean['name'] ] = $clean;
			self::save_config( $cfg );

			// Keep shared Nuance global_styles synchronized if selector already lives there.
			if ( class_exists( 'UTILFOGE_Nuance_Module' ) ) {
				$nuance = UTILFOGE_Nuance_Module::get_config();
				if ( isset( $nuance['global_styles'][ $clean['selector'] ] ) ) {
					$nuance['global_styles'][ $clean['selector'] ] = $clean['css'];
					UTILFOGE_Nuance_Module::save_config( $nuance );
				}
			}
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'classes' => self::get_autocomplete_classes(),
				'css'     => self::build_combined_preview_css(),
			)
		);
	}

	/**
	 * REST handler: Save Design Tokens into shared `wpids_nuance_config`.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function rest_save_tokens( $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();

		$current = class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_config() : array();
		$saved   = UTILFOGE_Nuance_Module::save_config(
			array(
				'colors'        => isset( $params['colors'] ) && is_array( $params['colors'] ) ? $params['colors'] : ( $current['colors'] ?? array() ),
				'typography'    => isset( $params['typography'] ) && is_array( $params['typography'] ) ? $params['typography'] : ( $current['typography'] ?? array() ),
				'spacing'       => isset( $params['spacing'] ) && is_array( $params['spacing'] ) ? $params['spacing'] : ( $current['spacing'] ?? array() ),
				'global_styles' => $current['global_styles'] ?? array(),
			)
		);

		return rest_ensure_response(
			array(
				'success'     => true,
				'nuance_hash' => $saved['nuance_hash'],
				'tokens'      => array(
					'colors'     => $saved['colors'],
					'typography' => $saved['typography'],
					'spacing'    => $saved['spacing'],
				),
				'css'         => self::build_combined_preview_css(),
			)
		);
	}

	/**
	 * Output CSS authored in Lexicon entries on the frontend.
	 */
	public function output_lexicon_css() {
		$css = self::build_lexicon_css();
		if ( '' !== $css ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized CSS stored by admin.
			echo "<style id=\"utilfoge-lexicon-css\">\n" . $css . "\n</style>\n";
		}
	}

	/**
	 * Enqueue Lexicon CSS via `enqueue_block_assets` so classes render inside
	 * WordPress's `<iframe name="editor-canvas">`!
	 */
	public function enqueue_canvas_css() {
		if ( ! is_admin() ) {
			return;
		}
		$css = self::build_lexicon_css();
		if ( '' !== $css ) {
			wp_register_style( 'utilfoge-lexicon-canvas', false, array(), UTILFOGE_VERSION );
			wp_enqueue_style( 'utilfoge-lexicon-canvas' );
			wp_add_inline_style( 'utilfoge-lexicon-canvas', $css );
		}
	}

	/**
	 * Register `utilfogeCustomAttrs` attribute server-side so REST/block serialization preserves it.
	 *
	 * @param array  $args Block type args.
	 * @param string $name Block name.
	 * @return array
	 */
	public function register_custom_attrs_schema( $args, $name ) {
		if ( 0 !== strpos( (string) $name, 'generateblocks/' ) ) {
			return $args;
		}
		if ( ! isset( $args['attributes'] ) || ! is_array( $args['attributes'] ) ) {
			$args['attributes'] = array();
		}
		$args['attributes']['utilfogeCustomAttrs'] = array(
			'type'    => 'array',
			'default' => array(),
		);
		return $args;
	}

	/**
	 * Check whether an HTML attribute name is allowed (blocks `on*` event handlers).
	 *
	 * @param string $attr Raw attribute name.
	 * @return bool
	 */
	public static function is_allowed_attr_name( $attr ) {
		$name = strtolower( trim( (string) $attr ) );
		if ( '' === $name || 0 === strpos( $name, 'on' ) ) {
			return false;
		}
		if ( 0 === strpos( $name, 'data-' ) || 0 === strpos( $name, 'aria-' ) ) {
			return (bool) preg_match( '/^(data|aria)-[a-z0-9\-_]+$/', $name );
		}
		return in_array( $name, self::ALLOWED_ATTRS, true );
	}

	/**
	 * Safely inject Custom Attributes onto rendered GenerateBlocks root tag.
	 *
	 * @param string $block_content Rendered HTML.
	 * @param array  $block         Parsed block array.
	 * @return string
	 */
	public function apply_custom_attrs( $block_content, $block ) {
		if ( empty( $block_content ) || empty( $block['blockName'] ) || 0 !== strpos( (string) $block['blockName'], 'generateblocks/' ) ) {
			return $block_content;
		}
		$attrs = isset( $block['attrs']['utilfogeCustomAttrs'] ) && is_array( $block['attrs']['utilfogeCustomAttrs'] )
			? $block['attrs']['utilfogeCustomAttrs']
			: array();
		if ( empty( $attrs ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $block_content;
		}

		$processor = new WP_HTML_Tag_Processor( $block_content );
		if ( $processor->next_tag() ) {
			foreach ( $attrs as $pair ) {
				if ( ! is_array( $pair ) ) {
					continue;
				}
				$k = strtolower( trim( (string) ( $pair['name'] ?? '' ) ) );
				$v = isset( $pair['value'] ) ? wp_strip_all_tags( (string) $pair['value'] ) : '';
				if ( ! self::is_allowed_attr_name( $k ) ) {
					continue;
				}
				if ( 'href' === $k || 'src' === $k ) {
					$v = esc_url_raw( $v );
				}
				$processor->set_attribute( $k, $v );
			}
			return $processor->get_updated_html();
		}

		return $block_content;
	}

	/**
	 * Collect all autocomplete classes merged from Lexicon, Nuance, and GB Global Styles.
	 *
	 * @return array<int, array>
	 */
	public static function get_autocomplete_classes() {
		$cfg    = self::get_config();
		$merged = array();

		foreach ( $cfg['classes'] as $entry ) {
			if ( empty( $entry['name'] ) ) {
				continue;
			}
			$merged[ $entry['name'] ] = $entry;
		}

		if ( class_exists( 'UTILFOGE_Nuance_Module' ) ) {
			$nuance = UTILFOGE_Nuance_Module::get_config();
			if ( ! empty( $nuance['global_styles'] ) && is_array( $nuance['global_styles'] ) ) {
				foreach ( $nuance['global_styles'] as $selector => $rules ) {
					if ( preg_match_all( '/\.([a-zA-Z_-][a-zA-Z0-9_-]*)/', (string) $selector, $matches ) ) {
						foreach ( $matches[1] as $cls ) {
							if ( ! isset( $merged[ $cls ] ) ) {
								$merged[ $cls ] = self::normalize_entry(
									array(
										'selector'    => (string) $selector,
										'name'        => $cls,
										'label'       => $cls,
										'category'    => 'Nuance',
										'source'      => 'nuance',
										'css'         => trim( wp_strip_all_tags( (string) $rules ) ),
										'description' => __( 'Nuance Global Style', 'utility-for-generatepress' ),
									)
								);
							}
						}
					}
				}
			}
		}

		ksort( $merged );
		return array_values( array_filter( $merged ) );
	}

	/**
	 * Sync classes from GenerateBlocks Global Styles CPT (if present) and Nuance.
	 *
	 * @return array Sync summary (`synced`, `total`).
	 */
	public static function sync_css_mode_classes() {
		$cfg     = self::get_config();
		$classes = $cfg['classes'];
		$synced  = 0;

		if ( post_type_exists( 'gblocks_styles' ) ) {
			$gb_posts = get_posts(
				array(
					'post_type'      => 'gblocks_styles',
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => 200,
					'no_found_rows'  => true,
				)
			);
			foreach ( $gb_posts as $post ) {
				$raw_selector = (string) get_post_meta( $post->ID, 'gb_style_selector', true );
				$raw_css      = (string) get_post_meta( $post->ID, 'gb_style_css', true );
				$raw_data     = get_post_meta( $post->ID, 'gb_style_data', true );
				$raw_targets  = get_post_meta( $post->ID, 'gb_style_targets', true );

				if ( '' === $raw_selector && 0 === strpos( $post->post_title, '.' ) ) {
					$raw_selector = $post->post_title;
				}
				if ( '' === $raw_selector || ':root' === trim( $raw_selector ) ) {
					continue;
				}

				$terms    = wp_get_post_terms( $post->ID, 'gb_style_category', array( 'fields' => 'names' ) );
				$category = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? (string) $terms[0] : 'Global Styles';

				if ( preg_match_all( '/\.([a-zA-Z_-][a-zA-Z0-9_-]*)/', $raw_selector, $matches ) ) {
					foreach ( $matches[1] as $cls ) {
						$clean = self::normalize_entry(
							array(
								'selector'    => $raw_selector,
								'name'        => $cls,
								'label'       => $post->post_title ?: $cls,
								'category'    => $category,
								'source'      => 'gb_pro',
								'data'        => is_array( $raw_data ) ? $raw_data : array(),
								'css'         => $raw_css,
								'targets'     => is_array( $raw_targets ) ? $raw_targets : array(),
								'description' => __( 'Synced from GenerateBlocks Global Styles', 'utility-for-generatepress' ),
							)
						);
						if ( $clean ) {
							$classes[ $clean['name'] ] = $clean;
							++$synced;
						}
					}
				}
			}
		}

		if ( class_exists( 'UTILFOGE_Nuance_Module' ) ) {
			$nuance = UTILFOGE_Nuance_Module::get_config();
			if ( ! empty( $nuance['global_styles'] ) && is_array( $nuance['global_styles'] ) ) {
				foreach ( $nuance['global_styles'] as $selector => $rules ) {
					if ( preg_match_all( '/\.([a-zA-Z_-][a-zA-Z0-9_-]*)/', (string) $selector, $matches ) ) {
						foreach ( $matches[1] as $cls ) {
							$name = self::sanitize_class_name( $cls );
							if ( '' === $name || isset( $classes[ $name ] ) ) {
								continue;
							}
							$clean = self::normalize_entry(
								array(
									'selector'    => (string) $selector,
									'name'        => $name,
									'label'       => $name,
									'category'    => 'Nuance',
									'source'      => 'nuance',
									'css'         => (string) $rules,
									'description' => __( 'Synced from Nuance Global Styles', 'utility-for-generatepress' ),
								)
							);
							if ( $clean ) {
								$classes[ $clean['name'] ] = $clean;
								++$synced;
							}
						}
					}
				}
			}
		}

		$cfg['classes']        = $classes;
		$cfg['last_synced_at'] = gmdate( 'c' );
		self::save_config( $cfg );

		return array(
			'synced' => $synced,
			'total'  => count( $classes ),
		);
	}

	/**
	 * Hook callback when a GenerateBlocks Global Style post is saved.
	 */
	public function on_gb_style_saved() {
		self::sync_css_mode_classes();
	}

	/**
	 * Enqueue Block Editor script & sidebar CSS for Pill Picker, Custom Attributes,
	 * and dual-tab Nuance/Lexicon PluginSidebar.
	 */
	public function enqueue_editor_assets() {
		$cfg = self::get_config();

		$style_deps = array( 'wp-components' );
		if ( wp_style_is( 'generateblocks-packages', 'registered' ) || wp_style_is( 'generateblocks-packages', 'enqueued' ) ) {
			wp_enqueue_style( 'generateblocks-packages' );
			$style_deps[] = 'generateblocks-packages';
		}

		wp_enqueue_style(
			'utilfoge-lexicon-editor',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-lexicon-editor.css',
			$style_deps,
			UTILFOGE_Core::asset_version( 'assets/css/utilfoge-lexicon-editor.css' )
		);

		$script_deps = array( 'wp-hooks', 'wp-element', 'wp-compose', 'wp-components', 'wp-block-editor', 'wp-blocks', 'wp-data', 'wp-core-data', 'wp-api-fetch', 'wp-i18n', 'wp-plugins' );
		foreach ( array( 'generateblocks-components', 'generateblocks-block-styles', 'generateblocks-styles-builder' ) as $gb_handle ) {
			if ( wp_script_is( $gb_handle, 'registered' ) || wp_script_is( $gb_handle, 'enqueued' ) ) {
				wp_enqueue_script( $gb_handle );
				$script_deps[] = $gb_handle;
			}
		}

		wp_enqueue_script(
			'utilfoge-lexicon-editor',
			UTILFOGE_PLUGIN_URL . 'assets/js/utilfoge-lexicon-editor.js',
			$script_deps,
			UTILFOGE_Core::asset_version( 'assets/js/utilfoge-lexicon-editor.js' ),
			true
		);

		$nuance_cfg = class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_config() : array();
		$components = class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_components() : array();
		$templates  = class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_theme_templates() : array();

		wp_localize_script(
			'utilfoge-lexicon-editor',
			'utilfogeLexiconData',
			array(
				'enableCustomAttrs'       => ! empty( $cfg['enable_custom_attrs'] ),
				'enableClassAutocomplete' => ! empty( $cfg['enable_class_autocomplete'] ),
				'classes'                 => self::get_autocomplete_classes(),
				'tokens'                  => array(
					'colors'     => isset( $nuance_cfg['colors'] ) && is_array( $nuance_cfg['colors'] ) ? $nuance_cfg['colors'] : array(),
					'typography' => isset( $nuance_cfg['typography'] ) && is_array( $nuance_cfg['typography'] ) ? $nuance_cfg['typography'] : array(),
					'spacing'    => isset( $nuance_cfg['spacing'] ) && is_array( $nuance_cfg['spacing'] ) ? $nuance_cfg['spacing'] : array(),
				),
				'components'              => $components,
				'themeTemplates'          => $templates,
				'addElementUrl'           => admin_url( 'post-new.php?post_type=wp_block&utilfoge_element=1' ),
				'combinedCss'             => self::build_combined_preview_css(),
				'saveStyleUrl'            => '/' . UTILFOGE_Bridge::REST_NAMESPACE . '/lexicon/save-style',
				'saveTokensUrl'           => '/' . UTILFOGE_Bridge::REST_NAMESPACE . '/lexicon/save-tokens',
				'restNonce'               => wp_create_nonce( 'wp_rest' ),
				'lexiconUrl'              => admin_url( 'admin.php?page=utilfoge-lexicon' ),
				'nuanceUrl'               => admin_url( 'admin.php?page=utilfoge-nuance' ),
			)
		);
	}

	/**
	 * Sanitize a CSS class token.
	 *
	 * @param string $raw Raw class string.
	 * @return string
	 */
	private static function sanitize_class_name( $raw ) {
		$trimmed = ltrim( trim( (string) $raw ), '.' );
		return preg_replace( '/[^a-zA-Z0-9_-]/', '', $trimmed );
	}

	/**
	 * Pair parallel key/value arrays from admin tables.
	 *
	 * @param mixed $keys Keys.
	 * @param mixed $vals Values.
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
	 * Handle WP Admin save for Global Styles, Design Tokens, or Editor Settings tabs.
	 */
	public function handle_admin_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_save_lexicon' );

		$tab = isset( $_POST['return_tab'] ) ? sanitize_key( wp_unslash( $_POST['return_tab'] ) ) : 'styles';

		if ( 'tokens' === $tab ) {
			$current = UTILFOGE_Nuance_Module::get_config();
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

			UTILFOGE_Nuance_Module::save_config(
				array(
					'colors'        => ! empty( $colors ) ? $colors : $current['colors'],
					'typography'    => ! empty( $typo ) ? $typo : $current['typography'],
					'spacing'       => ! empty( $spacing ) ? $spacing : $current['spacing'],
					'global_styles' => $current['global_styles'],
				)
			);
		} elseif ( 'settings' === $tab ) {
			self::save_config(
				array(
					'enable_custom_attrs'       => ! empty( $_POST['enable_custom_attrs'] ),
					'enable_class_autocomplete' => ! empty( $_POST['enable_class_autocomplete'] ),
					'enable_css_mode_sync'      => ! empty( $_POST['enable_css_mode_sync'] ),
				)
			);
		} else {
			$selectors = isset( $_POST['cls_selector'] ) && is_array( $_POST['cls_selector'] ) ? wp_unslash( $_POST['cls_selector'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$labels    = isset( $_POST['cls_label'] ) && is_array( $_POST['cls_label'] ) ? wp_unslash( $_POST['cls_label'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$cats      = isset( $_POST['cls_category'] ) && is_array( $_POST['cls_category'] ) ? wp_unslash( $_POST['cls_category'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$descs     = isset( $_POST['cls_desc'] ) && is_array( $_POST['cls_desc'] ) ? wp_unslash( $_POST['cls_desc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$srcs      = isset( $_POST['cls_source'] ) && is_array( $_POST['cls_source'] ) ? wp_unslash( $_POST['cls_source'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$csses     = isset( $_POST['cls_css'] ) && is_array( $_POST['cls_css'] ) ? wp_unslash( $_POST['cls_css'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			$current = self::get_config();
			$classes = array();
			foreach ( $selectors as $idx => $raw_sel ) {
				$name = self::sanitize_class_name( $raw_sel );
				if ( '' === $name ) {
					continue;
				}
				$prev      = isset( $current['classes'][ $name ] ) ? $current['classes'][ $name ] : array();
				$next_css  = isset( $csses[ $idx ] ) ? trim( wp_strip_all_tags( (string) $csses[ $idx ] ) ) : '';
				$prev_css  = isset( $prev['css'] ) ? trim( (string) $prev['css'] ) : '';
				$classes[] = array(
					'selector'    => sanitize_text_field( (string) $raw_sel ),
					'name'        => $name,
					'label'       => isset( $labels[ $idx ] ) ? sanitize_text_field( (string) $labels[ $idx ] ) : $name,
					'category'    => isset( $cats[ $idx ] ) ? sanitize_text_field( (string) $cats[ $idx ] ) : 'General',
					'source'      => isset( $srcs[ $idx ] ) ? sanitize_key( (string) $srcs[ $idx ] ) : 'lexicon',
					'data'        => ( $next_css === $prev_css && isset( $prev['data'] ) ) ? $prev['data'] : array(),
					'css'         => $next_css,
					'targets'     => $prev['targets'] ?? array(),
					'description' => isset( $descs[ $idx ] ) ? sanitize_text_field( (string) $descs[ $idx ] ) : '',
				);
			}
			self::save_config( array( 'classes' => $classes ) );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'            => $tab,
					'lexicon_status' => 'saved',
				),
				admin_url( 'admin.php?page=utilfoge-lexicon' )
			)
		);
		exit;
	}

	/**
	 * Handle manual Sync button in WP Admin.
	 */
	public function handle_admin_sync() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_sync_lexicon' );

		$res = self::sync_css_mode_classes();
		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'            => 'styles',
					'lexicon_status' => 'synced',
					'synced_count'   => (int) $res['synced'],
				),
				admin_url( 'admin.php?page=utilfoge-lexicon' )
			)
		);
		exit;
	}

	/**
	 * Export all Lexicon Global Styles & Design Tokens as JSON download.
	 */
	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_lexicon_export' );
		$nuance = class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_config() : array();
		$cfg    = self::get_config();
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="utilfoge-lexicon-styles.json"' );
		echo wp_json_encode(
			array(
				'schema'  => 'utilfoge-lexicon/v1',
				'classes' => array_values( $cfg['classes'] ),
				'tokens'  => array(
					'colors'     => $nuance['colors'] ?? array(),
					'typography' => $nuance['typography'] ?? array(),
					'spacing'    => $nuance['spacing'] ?? array(),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
		exit;
	}

	/**
	 * Import Lexicon Global Styles & Design Tokens from uploaded or pasted JSON.
	 */
	public function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_lexicon_import' );

		$raw = '';
		if ( ! empty( $_FILES['import_file']['tmp_name'] ) && is_uploaded_file( $_FILES['import_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw = (string) file_get_contents( $_FILES['import_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		} elseif ( isset( $_POST['import_json'] ) ) {
			$raw = (string) wp_unslash( $_POST['import_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		$decoded = json_decode( $raw, true );
		$mode    = isset( $_POST['conflict_mode'] ) ? sanitize_key( wp_unslash( $_POST['conflict_mode'] ) ) : 'skip';
		$status  = 'invalid';

		if ( is_array( $decoded ) ) {
			$cfg      = self::get_config();
			$incoming = isset( $decoded['classes'] ) && is_array( $decoded['classes'] ) ? $decoded['classes'] : array();
			foreach ( $incoming as $entry ) {
				$clean = self::normalize_entry( $entry );
				if ( ! $clean ) {
					continue;
				}
				if ( isset( $cfg['classes'][ $clean['name'] ] ) && 'skip' === $mode ) {
					continue;
				}
				$cfg['classes'][ $clean['name'] ] = $clean;
			}
			self::save_config( $cfg );

			if ( isset( $decoded['tokens'] ) && is_array( $decoded['tokens'] ) && class_exists( 'UTILFOGE_Nuance_Module' ) ) {
				$nuance = UTILFOGE_Nuance_Module::get_config();
				foreach ( array( 'colors', 'typography', 'spacing' ) as $grp ) {
					if ( ! empty( $decoded['tokens'][ $grp ] ) && is_array( $decoded['tokens'][ $grp ] ) ) {
						$nuance[ $grp ] = 'overwrite' === $mode
							? array_merge( $nuance[ $grp ] ?? array(), $decoded['tokens'][ $grp ] )
							: array_merge( $decoded['tokens'][ $grp ], $nuance[ $grp ] ?? array() );
					}
				}
				UTILFOGE_Nuance_Module::save_config( $nuance );
			}
			$status = 'imported';
		}

		wp_safe_redirect( add_query_arg( 'lexicon_status', $status, admin_url( 'admin.php?page=utilfoge-lexicon' ) ) );
		exit;
	}

	/**
	 * Render Foundry > Lexicon `.gp-admin-page` screen with read-first Global Styles list,
	 * grouped Design Tokens swatches, Categories summary, and GB-style Switch Settings.
	 */
	public function render_admin_page() {
		$cfg     = self::get_config();
		$nuance  = class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_config() : array();
		$classes = self::get_autocomplete_classes();
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'styles'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status  = isset( $_GET['lexicon_status'] ) ? sanitize_key( wp_unslash( $_GET['lexicon_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$count   = isset( $_GET['synced_count'] ) ? absint( wp_unslash( $_GET['synced_count'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$categories  = array();
		$src_counts  = array( 'lexicon' => 0, 'nuance' => 0, 'gb_pro' => 0 );
		foreach ( $classes as $entry ) {
			$cat = $entry['category'] ?: 'General';
			$categories[ $cat ] = ( $categories[ $cat ] ?? 0 ) + 1;
			$src = $entry['source'] ?: 'lexicon';
			if ( isset( $src_counts[ $src ] ) ) {
				++$src_counts[ $src ];
			}
		}
		ksort( $categories );
		$rest_nonce = wp_create_nonce( 'wp_rest' );
		?>
		<div class="gp-admin-page">
			<?php
			UTILFOGE_Admin_UI::render_page_header(
				__( 'Lexicon', 'utility-for-generatepress' ),
				array(
					array( 'key' => 'styles', 'label' => __( 'Global styles', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-lexicon&tab=styles' ) ),
					array( 'key' => 'tokens', 'label' => __( 'Design tokens', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-lexicon&tab=tokens' ) ),
					array( 'key' => 'categories', 'label' => __( 'Categories', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-lexicon&tab=categories' ) ),
					array( 'key' => 'settings', 'label' => __( 'Settings', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-lexicon&tab=settings' ) ),
				),
				$tab
			);
			?>
			<main class="gp-admin-page__main">
				<?php if ( 'saved' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Lexicon settings saved', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'imported' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Styles and tokens imported', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Invalid JSON payload', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'synced' === $status ) : ?>
					<div class="uf-notice-bar">
						<?php
						printf(
							/* translators: %d: number of synced classes */
							esc_html__( 'Synced %d class definitions', 'utility-for-generatepress' ),
							(int) $count
						);
						?>
					</div>
				<?php endif; ?>

				<?php if ( 'tokens' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'        => __( 'Design tokens', 'utility-for-generatepress' ),
							'headline'       => __( 'One source for colors, type scale, and spacing', 'utility-for-generatepress' ),
							'lede'           => __( 'Tokens output as :root CSS variables across the frontend, Block Editor canvas, and Relay drift checks.', 'utility-for-generatepress' ),
							'overflow_items' => array(
								array( 'label' => __( 'Import from file...', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-open-modal' => 'uf-lexicon-import-modal' ) ),
								array( 'label' => __( 'Export all', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_lexicon_export' ), 'utilfoge_lexicon_export' ) ),
							),
							'primary'        => array( 'label' => __( 'Edit tokens', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-open-modal' => 'uf-lexicon-tokens-modal' ) ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface gp-surface--padded">
							<div class="gp-section-header">
								<span class="gp-section-label"><?php esc_html_e( 'Colors', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-header__meta uf-mono"><?php echo esc_html( (string) count( (array) ( $nuance['colors'] ?? array() ) ) ); ?></span>
							</div>
							<div class="uf-swatch-grid" style="padding-top:8px;">
								<?php foreach ( (array) ( $nuance['colors'] ?? array() ) as $tok => $val ) : ?>
									<button type="button" class="uf-swatch-card" data-uf-open-modal="uf-lexicon-tokens-modal">
										<span class="uf-swatch-dot" style="background:<?php echo esc_attr( $val ); ?>;"></span>
										<span style="min-width:0;">
											<span class="uf-mono" style="display:block;font-size:13px;color:var(--gp-text-heading);overflow:hidden;text-overflow:ellipsis;"><?php echo esc_html( $tok ); ?></span>
											<span class="uf-mono" style="display:block;font-size:12px;color:var(--gp-text-muted);"><?php echo esc_html( $val ); ?></span>
										</span>
									</button>
								<?php endforeach; ?>
							</div>
						</div>

						<div class="gp-surface">
							<div class="gp-table" style="--gp-table-columns: 240px 1fr; --gp-table-align: left;">
								<div class="gp-table__header">
									<span class="gp-section-label"><?php esc_html_e( 'Typography token', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Value', 'utility-for-generatepress' ); ?></span>
								</div>
								<?php $ti = 0; foreach ( (array) ( $nuance['typography'] ?? array() ) as $tok => $val ) : ?>
									<div class="gp-table-row <?php echo 0 === $ti++ ? 'gp-table-row--first' : ''; ?>">
										<div class="gp-table-row__title uf-mono" style="font-size:13px;"><?php echo esc_html( $tok ); ?></div>
										<div class="gp-table-row__cell uf-mono"><?php echo esc_html( $val ); ?></div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>

						<div class="gp-surface">
							<div class="gp-table" style="--gp-table-columns: 240px 1fr; --gp-table-align: left;">
								<div class="gp-table__header">
									<span class="gp-section-label"><?php esc_html_e( 'Spacing & radius token', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Value', 'utility-for-generatepress' ); ?></span>
								</div>
								<?php $si = 0; foreach ( (array) ( $nuance['spacing'] ?? array() ) as $tok => $val ) : ?>
									<div class="gp-table-row <?php echo 0 === $si++ ? 'gp-table-row--first' : ''; ?>">
										<div class="gp-table-row__title uf-mono" style="font-size:13px;"><?php echo esc_html( $tok ); ?></div>
										<div class="gp-table-row__cell uf-mono"><?php echo esc_html( $val ); ?></div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					</div>

					<!-- Token Editor Modal -->
					<div id="uf-lexicon-tokens-modal" class="uf-dialog-backdrop" data-uf-modal hidden>
						<div class="gp-dialog uf-dialog uf-dialog--wide" role="dialog" aria-modal="true">
							<div class="uf-dialog__header">
								<h3 class="gp-dialog__title" style="margin:0;"><?php esc_html_e( 'Edit design tokens', 'utility-for-generatepress' ); ?></h3>
								<button type="button" class="gp-icon-button gp-icon-button--medium" data-uf-modal-close aria-label="<?php esc_attr_e( 'Close', 'utility-for-generatepress' ); ?>"><?php echo UTILFOGE_Admin_UI::icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
							</div>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="utilfoge_save_lexicon" />
								<input type="hidden" name="return_tab" value="tokens" />
								<?php wp_nonce_field( 'utilfoge_save_lexicon' ); ?>
								<div class="uf-dialog__stack">
									<div>
										<div class="uf-field-label" style="margin-bottom:8px;"><?php esc_html_e( 'Colors', 'utility-for-generatepress' ); ?></div>
										<?php foreach ( (array) ( $nuance['colors'] ?? array() ) as $var => $val ) : ?>
											<div style="display:grid;grid-template-columns:1fr 1fr 44px;gap:8px;margin-bottom:8px;align-items:center;">
												<input type="text" name="color_keys[]" value="<?php echo esc_attr( $var ); ?>" class="gp-text-input gp-text-input--small uf-mono" />
												<input type="text" name="color_vals[]" value="<?php echo esc_attr( $val ); ?>" class="gp-text-input gp-text-input--small uf-mono uf-tok-cval" />
												<input type="color" value="<?php echo esc_attr( preg_match( '/^#[0-9a-fA-F]{6}$/', $val ) ? $val : '#2563eb' ); ?>" oninput="this.previousElementSibling.value=this.value;" style="width:40px;height:32px;border:1px solid var(--gp-outline);border-radius:8px;padding:2px;" />
											</div>
										<?php endforeach; ?>
									</div>
									<div>
										<div class="uf-field-label" style="margin-bottom:8px;"><?php esc_html_e( 'Typography', 'utility-for-generatepress' ); ?></div>
										<?php foreach ( (array) ( $nuance['typography'] ?? array() ) as $var => $val ) : ?>
											<div style="display:grid;grid-template-columns:220px 1fr;gap:8px;margin-bottom:8px;">
												<input type="text" name="typo_keys[]" value="<?php echo esc_attr( $var ); ?>" class="gp-text-input gp-text-input--small uf-mono" />
												<input type="text" name="typo_vals[]" value="<?php echo esc_attr( $val ); ?>" class="gp-text-input gp-text-input--small uf-mono" />
											</div>
										<?php endforeach; ?>
									</div>
									<div>
										<div class="uf-field-label" style="margin-bottom:8px;"><?php esc_html_e( 'Spacing & radius', 'utility-for-generatepress' ); ?></div>
										<?php foreach ( (array) ( $nuance['spacing'] ?? array() ) as $var => $val ) : ?>
											<div style="display:grid;grid-template-columns:220px 1fr;gap:8px;margin-bottom:8px;">
												<input type="text" name="spacing_keys[]" value="<?php echo esc_attr( $var ); ?>" class="gp-text-input gp-text-input--small uf-mono" />
												<input type="text" name="spacing_vals[]" value="<?php echo esc_attr( $val ); ?>" class="gp-text-input gp-text-input--small uf-mono" />
											</div>
										<?php endforeach; ?>
									</div>
								</div>
								<div class="gp-dialog__actions">
									<button type="button" class="gp-button gp-button--medium gp-button--quiet" data-uf-modal-close><?php esc_html_e( 'Cancel', 'utility-for-generatepress' ); ?></button>
									<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save tokens', 'utility-for-generatepress' ); ?></button>
								</div>
							</form>
						</div>
					</div>

				<?php elseif ( 'categories' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Lexicon', 'utility-for-generatepress' ),
							'headline' => __( 'Style categories at a glance', 'utility-for-generatepress' ),
							'lede'     => __( 'Categories are derived automatically from your global styles and synced GenerateBlocks classes.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface">
							<div class="gp-table" style="--gp-table-columns: 1fr 120px; --gp-table-align: left;">
								<div class="gp-table__header">
									<span class="gp-section-label"><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Styles', 'utility-for-generatepress' ); ?></span>
								</div>
								<?php if ( empty( $categories ) ) : ?>
									<div class="gp-table-empty"><?php esc_html_e( 'No categories yet', 'utility-for-generatepress' ); ?></div>
								<?php else : ?>
									<?php $ci = 0; foreach ( $categories as $cat_name => $cat_count ) : ?>
										<div class="gp-table-row <?php echo 0 === $ci++ ? 'gp-table-row--first' : ''; ?>">
											<div class="gp-table-row__title"><?php echo esc_html( $cat_name ); ?></div>
											<div class="gp-table-row__cell uf-mono"><?php echo esc_html( (string) $cat_count ); ?></div>
										</div>
									<?php endforeach; ?>
								<?php endif; ?>
							</div>
						</div>
					</div>

				<?php elseif ( 'settings' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Lexicon', 'utility-for-generatepress' ),
							'headline' => __( 'Block editor integration settings', 'utility-for-generatepress' ),
							'lede'     => __( 'Control how Lexicon augments GenerateBlocks inside the editor.', 'utility-for-generatepress' ),
						)
					);
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-admin-page__sections">
						<input type="hidden" name="action" value="utilfoge_save_lexicon" />
						<input type="hidden" name="return_tab" value="settings" />
						<?php wp_nonce_field( 'utilfoge_save_lexicon' ); ?>
						<div class="gp-surface">
							<?php
							$switches = array(
								array( 'id' => 'uf_sw_attrs', 'name' => 'enable_custom_attrs', 'checked' => ! empty( $cfg['enable_custom_attrs'] ), 'title' => __( 'Custom attributes', 'utility-for-generatepress' ), 'desc' => __( 'Add safe data-*, aria-*, role, rel, and target attributes on GenerateBlocks blocks.', 'utility-for-generatepress' ) ),
								array( 'id' => 'uf_sw_picker', 'name' => 'enable_class_autocomplete', 'checked' => ! empty( $cfg['enable_class_autocomplete'] ), 'title' => __( 'Class pill picker', 'utility-for-generatepress' ), 'desc' => __( 'Replace the plain Additional CSS Class(es) field in Advanced with a pill autocomplete picker.', 'utility-for-generatepress' ) ),
								array( 'id' => 'uf_sw_sync', 'name' => 'enable_css_mode_sync', 'checked' => ! empty( $cfg['enable_css_mode_sync'] ), 'title' => __( 'Auto-sync global styles on save', 'utility-for-generatepress' ), 'desc' => __( 'Refresh Lexicon whenever a GenerateBlocks global style post is saved.', 'utility-for-generatepress' ) ),
							);
							foreach ( $switches as $idx => $sw ) :
								?>
								<div class="gp-list-row <?php echo 0 === $idx ? 'gp-list-row--first' : ''; ?>">
									<div class="gp-list-row__content">
										<div class="gp-list-row__title"><?php echo esc_html( $sw['title'] ); ?></div>
										<div class="gp-list-row__description"><?php echo esc_html( $sw['desc'] ); ?></div>
									</div>
									<div class="gp-list-row__meta">
										<input type="checkbox" id="<?php echo esc_attr( $sw['id'] ); ?>" name="<?php echo esc_attr( $sw['name'] ); ?>" value="1" <?php checked( $sw['checked'] ); ?> hidden style="display:none !important;" />
										<button type="button" class="gp-switch <?php echo $sw['checked'] ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $sw['checked'] ? 'true' : 'false'; ?>" data-uf-switch="<?php echo esc_attr( $sw['id'] ); ?>">
											<span class="gp-switch__knob"></span>
										</button>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
						<div>
							<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save settings', 'utility-for-generatepress' ); ?></button>
						</div>
					</form>

				<?php else : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'        => __( 'Lexicon', 'utility-for-generatepress' ),
							'headline'       => __( 'Design once, reuse across every block', 'utility-for-generatepress' ),
							'lede'           => __( 'Manage canonical CSS classes aligned with GenerateBlocks Pro and rendered inside the Block Editor canvas.', 'utility-for-generatepress' ),
							'overflow_items' => array(
								array( 'label' => __( 'Import from file...', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-open-modal' => 'uf-lexicon-import-modal' ) ),
								array( 'label' => __( 'Export all', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_lexicon_export' ), 'utilfoge_lexicon_export' ) ),
								array( 'label' => __( 'Sync from GB / Nuance', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_sync_lexicon', 'nonce_action' => 'utilfoge_sync_lexicon' ),
							),
							'primary'        => array( 'label' => __( 'Add new', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-style-edit' => 'new', 'data-preset-selector' => '' ) ),
							'split_items'    => array(
								array( 'label' => __( 'Class style', 'utility-for-generatepress' ), 'description' => __( 'Reusable CSS class selector such as .btn-primary.', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-style-edit' => 'new', 'data-preset-selector' => '.' ) ),
								array( 'label' => __( 'Base element style', 'utility-for-generatepress' ), 'description' => __( 'Target body, p, a, or headings (h1 to h6).', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-style-edit' => 'new', 'data-preset-selector' => 'h2' ) ),
							),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface" data-uf-filter-table>
							<div class="gp-table__toolbar">
								<div class="gp-filter-tabs">
									<button type="button" class="gp-filter-tabs__tab is-active" data-uf-filter-tab="all"><?php esc_html_e( 'All', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) count( $classes ) ); ?></span></button>
									<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="lexicon"><?php esc_html_e( 'Lexicon', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $src_counts['lexicon'] ); ?></span></button>
									<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="nuance"><?php esc_html_e( 'Nuance', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $src_counts['nuance'] ); ?></span></button>
									<?php if ( $src_counts['gb_pro'] > 0 ) : ?>
										<button type="button" class="gp-filter-tabs__tab" data-uf-filter-tab="gb_pro"><?php esc_html_e( 'GB Pro', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) $src_counts['gb_pro'] ); ?></span></button>
									<?php endif; ?>
								</div>
								<div class="gp-table-toolbar__controls">
									<?php if ( ! empty( $categories ) ) : ?>
										<div class="gp-select gp-select--small">
											<select class="gp-select__control" data-uf-filter-select="category" aria-label="<?php esc_attr_e( 'Filter by category', 'utility-for-generatepress' ); ?>">
												<option value=""><?php esc_html_e( 'All categories', 'utility-for-generatepress' ); ?></option>
												<?php foreach ( array_keys( $categories ) as $cat_name ) : ?>
													<option value="<?php echo esc_attr( sanitize_title( $cat_name ) ); ?>"><?php echo esc_html( $cat_name ); ?></option>
												<?php endforeach; ?>
											</select>
											<span class="gp-select__chevron" aria-hidden="true"></span>
										</div>
									<?php endif; ?>
									<input type="search" class="gp-search-field" placeholder="<?php esc_attr_e( 'Search', 'utility-for-generatepress' ); ?>" data-uf-search />
								</div>
							</div>

							<div class="gp-table" style="--gp-table-columns: 1.5fr 1fr 110px 100px 48px; --gp-table-align: left;">
								<div class="gp-table__header">
									<span class="gp-section-label"><?php esc_html_e( 'Selector', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Source', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Rules', 'utility-for-generatepress' ); ?></span>
									<span></span>
								</div>
								<?php foreach ( $classes as $idx => $entry ) :
									$rule_count = '' !== trim( (string) ( $entry['css'] ?? '' ) ) ? substr_count( (string) $entry['css'], ':' ) : 0;
									$json_entry = wp_json_encode( $entry );
									$cat_label  = $entry['category'] ?: 'General';
									?>
									<div class="gp-table-row <?php echo 0 === $idx ? 'gp-table-row--first' : ''; ?>" data-uf-row data-uf-tabs="<?php echo esc_attr( $entry['source'] ); ?>" data-uf-category="<?php echo esc_attr( sanitize_title( $cat_label ) ); ?>" data-uf-search-text="<?php echo esc_attr( strtolower( $entry['selector'] . ' ' . $entry['label'] . ' ' . $cat_label . ' ' . $entry['description'] ) ); ?>">
										<div>
											<div class="gp-table-row__title">
												<button type="button" class="gp-button gp-button--text uf-mono" data-uf-style-edit="<?php echo esc_attr( (string) $json_entry ); ?>" style="font-size:14px;"><?php echo esc_html( $entry['selector'] ); ?></button>
											</div>
											<?php if ( ! empty( $entry['description'] ) || ( ! empty( $entry['label'] ) && $entry['label'] !== $entry['name'] ) ) : ?>
												<div class="gp-table-row__meta"><?php echo esc_html( $entry['description'] ?: $entry['label'] ); ?></div>
											<?php endif; ?>
										</div>
										<div class="gp-table-row__cell"><?php echo esc_html( $cat_label ); ?></div>
										<div class="gp-table-row__cell"><?php echo esc_html( $entry['source'] ); ?></div>
										<div class="gp-table-row__cell uf-mono"><?php echo esc_html( $rule_count . ( 1 === $rule_count ? ' rule' : ' rules' ) ); ?></div>
										<div class="gp-table-row__action">
											<?php
											UTILFOGE_Admin_UI::render_overflow_menu(
												array(
													array( 'label' => __( 'Edit', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-style-edit' => (string) $json_entry ) ),
													array( 'label' => __( 'Copy CSS', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-copy' => $entry['selector'] . ' { ' . $entry['css'] . ' }' ) ),
													array( 'label' => __( 'Delete', 'utility-for-generatepress' ), 'destructive' => true, 'attrs' => array( 'data-uf-style-delete' => $entry['name'], 'data-uf-style-selector' => $entry['selector'] ) ),
												)
											);
											?>
										</div>
									</div>
								<?php endforeach; ?>
								<div class="gp-table-empty" data-uf-empty <?php echo ! empty( $classes ) ? 'hidden' : ''; ?>>
									<strong><?php esc_html_e( 'No global styles match', 'utility-for-generatepress' ); ?></strong>
									<span><?php esc_html_e( 'Create a class or sync from GenerateBlocks and Nuance.', 'utility-for-generatepress' ); ?></span>
								</div>
							</div>
						</div>
					</div>

					<!-- Slide-over / Modal Global Style Editor (saves via REST without page reload) -->
					<div id="uf-lexicon-style-modal" class="uf-dialog-backdrop" data-uf-modal hidden>
						<div class="gp-dialog uf-dialog uf-dialog--wide" role="dialog" aria-modal="true">
							<div class="uf-dialog__header">
								<h3 id="uf-style-modal-title" class="gp-dialog__title" style="margin:0;"><?php esc_html_e( 'Edit global style', 'utility-for-generatepress' ); ?></h3>
								<button type="button" class="gp-icon-button gp-icon-button--medium" data-uf-modal-close aria-label="<?php esc_attr_e( 'Close', 'utility-for-generatepress' ); ?>"><?php echo UTILFOGE_Admin_UI::icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
							</div>
							<form id="uf-lexicon-style-form" class="uf-dialog__stack">
								<div class="uf-field-grid">
									<div class="gp-field">
										<label class="uf-field-label" for="uf_st_selector"><?php esc_html_e( 'Selector', 'utility-for-generatepress' ); ?></label>
										<input id="uf_st_selector" type="text" class="gp-text-input gp-text-input--medium uf-mono" placeholder=".btn-primary" required />
									</div>
									<div class="gp-field">
										<label class="uf-field-label" for="uf_st_label"><?php esc_html_e( 'Label', 'utility-for-generatepress' ); ?></label>
										<input id="uf_st_label" type="text" class="gp-text-input gp-text-input--medium" placeholder="Primary button" />
									</div>
									<div class="gp-field">
										<label class="uf-field-label" for="uf_st_category"><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></label>
										<input id="uf_st_category" type="text" class="gp-text-input gp-text-input--medium" placeholder="General" />
									</div>
									<div class="gp-field">
										<label class="uf-field-label" for="uf_st_desc"><?php esc_html_e( 'Description', 'utility-for-generatepress' ); ?></label>
										<input id="uf_st_desc" type="text" class="gp-text-input gp-text-input--medium" placeholder="Optional usage note" />
									</div>
								</div>
								<div class="gp-field">
									<label class="uf-field-label" for="uf_st_css"><?php esc_html_e( 'CSS declarations', 'utility-for-generatepress' ); ?></label>
									<textarea id="uf_st_css" rows="7" class="gp-text-area uf-mono" style="font-size:13px;" placeholder="display: inline-flex; padding: 12px 24px; background: var(--accent); color: #fff;"></textarea>
								</div>
								<div id="uf-style-form-msg" style="font-size:13px;color:var(--gp-status-error);" hidden></div>
								<div class="gp-dialog__actions">
									<button type="button" class="gp-button gp-button--medium gp-button--quiet" data-uf-modal-close><?php esc_html_e( 'Cancel', 'utility-for-generatepress' ); ?></button>
									<button type="submit" class="gp-button gp-button--medium gp-button--primary" id="uf-style-save-btn"><?php esc_html_e( 'Save style', 'utility-for-generatepress' ); ?></button>
								</div>
							</form>
						</div>
					</div>
					<script>
					(function() {
						var endpoint = <?php echo wp_json_encode( rest_url( UTILFOGE_Bridge::REST_NAMESPACE . '/lexicon/save-style' ) ); ?>;
						var nonce = <?php echo wp_json_encode( $rest_nonce ); ?>;
						var modal = document.getElementById('uf-lexicon-style-modal');
						var form = document.getElementById('uf-lexicon-style-form');
						var msg = document.getElementById('uf-style-form-msg');
						var selEl = document.getElementById('uf_st_selector');
						var lblEl = document.getElementById('uf_st_label');
						var catEl = document.getElementById('uf_st_category');
						var descEl = document.getElementById('uf_st_desc');
						var cssEl = document.getElementById('uf_st_css');
						var titleEl = document.getElementById('uf-style-modal-title');
						var currentName = '';

						document.addEventListener('click', function(e) {
							var editBtn = e.target.closest('[data-uf-style-edit]');
							if (editBtn && modal) {
								var raw = editBtn.getAttribute('data-uf-style-edit');
								msg.hidden = true;
								if (raw === 'new') {
									currentName = '';
									titleEl.textContent = 'New global style';
									selEl.value = editBtn.getAttribute('data-preset-selector') || '';
									lblEl.value = '';
									catEl.value = 'General';
									descEl.value = '';
									cssEl.value = '';
								} else {
									var data = JSON.parse(raw);
									currentName = data.name || '';
									titleEl.textContent = 'Edit ' + (data.selector || 'style');
									selEl.value = data.selector || '';
									lblEl.value = data.label || '';
									catEl.value = data.category || 'General';
									descEl.value = data.description || '';
									cssEl.value = data.css || '';
								}
								window.utilfogeUI.openModal(modal);
								return;
							}

							var delBtn = e.target.closest('[data-uf-style-delete]');
							if (delBtn) {
								var name = delBtn.getAttribute('data-uf-style-delete');
								var sel = delBtn.getAttribute('data-uf-style-selector');
								if (!window.confirm('Delete ' + sel + '?')) return;
								fetch(endpoint, {
									method: 'POST',
									headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
									body: JSON.stringify({ action: 'delete', name: name, selector: sel })
								}).then(function(r) { return r.json(); }).then(function(res) {
									if (res && res.success) window.location.reload();
								});
							}
						});

						if (form) {
							form.addEventListener('submit', function(e) {
								e.preventDefault();
								msg.hidden = true;
								var btn = document.getElementById('uf-style-save-btn');
								btn.disabled = true;
								btn.textContent = 'Saving...';
								fetch(endpoint, {
									method: 'POST',
									headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
									body: JSON.stringify({
										action: 'upsert',
										name: currentName || selEl.value,
										selector: selEl.value,
										label: lblEl.value,
										category: catEl.value || 'General',
										description: descEl.value,
										css: cssEl.value
									})
								}).then(function(r) { return r.json(); }).then(function(res) {
									if (res && res.success) {
										window.location.reload();
									} else {
										msg.textContent = (res && res.message) ? res.message : 'Unable to save style.';
										msg.hidden = false;
										btn.disabled = false;
										btn.textContent = 'Save style';
									}
								}).catch(function() {
									msg.textContent = 'Network error while saving.';
									msg.hidden = false;
									btn.disabled = false;
									btn.textContent = 'Save style';
								});
							});
						}
					})();
					</script>
				<?php endif; ?>
			</main>
		</div>
		<?php
		UTILFOGE_Admin_UI::render_import_modal(
			'uf-lexicon-import-modal',
			__( 'Import Lexicon styles and tokens', 'utility-for-generatepress' ),
			'utilfoge_lexicon_import',
			'utilfoge_lexicon_import',
			__( 'Upload or paste a JSON file exported from Lexicon.', 'utility-for-generatepress' )
		);
	}
}
