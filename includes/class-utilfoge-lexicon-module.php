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
	 * Render Foundry > Lexicon screen with 3 consolidated tabs:
	 * Global Styles | Design Tokens | Editor Settings.
	 */
	public function render_admin_page() {
		$cfg    = self::get_config();
		$nuance = class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_config() : array();
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'styles'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['lexicon_status'] ) ? sanitize_key( wp_unslash( $_GET['lexicon_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$count  = isset( $_GET['synced_count'] ) ? absint( wp_unslash( $_GET['synced_count'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="utilfoge-dashboard-header">
			<div class="utilfoge-dashboard-header__title">
				<h1>
					<?php echo UTILFOGE_Core::get_brand_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?>
					<?php esc_html_e( 'Lexicon', 'utility-for-generatepress' ); ?>
				</h1>
			</div>
			<div class="utilfoge-dashboard-header__nav">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-lexicon&tab=styles' ) ); ?>" class="<?php echo 'styles' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Global Styles', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-lexicon&tab=tokens' ) ); ?>" class="<?php echo 'tokens' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Design Tokens', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-lexicon&tab=settings' ) ); ?>" class="<?php echo 'settings' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Editor Settings', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-foundry' ) ); ?>"><?php esc_html_e( '← Foundry', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>

		<div class="wrap" style="margin-top:0;">
			<div class="utilfoge-dashboard-content">
				<?php if ( 'saved' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Lexicon configuration saved and compiled.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'synced' === $status ) : ?>
					<div class="utilfoge-notice-success">
						<p>
							<?php
							printf(
								/* translators: %d: number of synced classes */
								esc_html__( 'Synced %d class definitions into Lexicon.', 'utility-for-generatepress' ),
								(int) $count
							);
							?>
						</p>
					</div>
				<?php endif; ?>

				<?php if ( 'tokens' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-card">
						<input type="hidden" name="action" value="utilfoge_save_lexicon" />
						<input type="hidden" name="return_tab" value="tokens" />
						<?php wp_nonce_field( 'utilfoge_save_lexicon' ); ?>
						<div class="utilfoge-card__header">
							<div>
								<h2><?php esc_html_e( 'Design Tokens (:root)', 'utility-for-generatepress' ); ?></h2>
								<p><?php esc_html_e( 'Single source of truth for CSS variables. Shared automatically with Nuance, Block Editor canvas, and Relay /probe.', 'utility-for-generatepress' ); ?></p>
							</div>
						</div>
						<div class="utilfoge-card__body">
							<h3 style="margin-top:0;"><?php esc_html_e( 'Colors', 'utility-for-generatepress' ); ?></h3>
							<table class="widefat striped" id="uf-colors-table" style="margin-bottom:12px;">
								<thead><tr><th><?php esc_html_e( 'Token', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Value', 'utility-for-generatepress' ); ?></th><th style="width:70px;"><?php esc_html_e( 'Color', 'utility-for-generatepress' ); ?></th><th style="width:80px;"></th></tr></thead>
								<tbody>
									<?php foreach ( (array) ( $nuance['colors'] ?? array() ) as $var => $val ) : ?>
										<tr>
											<td><input type="text" name="color_keys[]" value="<?php echo esc_attr( $var ); ?>" class="regular-text" style="font-family:monospace;" /></td>
											<td><input type="text" name="color_vals[]" value="<?php echo esc_attr( $val ); ?>" class="regular-text uf-color-text" style="font-family:monospace;" /></td>
											<td><input type="color" value="<?php echo esc_attr( preg_match( '/^#[0-9a-fA-F]{6}$/', $val ) ? $val : '#2563eb' ); ?>" oninput="this.closest('tr').querySelector('.uf-color-text').value=this.value;" /></td>
											<td><button type="button" class="components-button is-secondary" onclick="this.closest('tr').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<p><button type="button" class="components-button is-secondary" onclick="ufAddTokenRow('uf-colors-table','color_keys[]','color_vals[]','--brand-new','#2563eb',true)"><?php esc_html_e( '+ Add Color Token', 'utility-for-generatepress' ); ?></button></p>

							<h3 style="margin-top:24px;"><?php esc_html_e( 'Typography (Fluid clamp() & Font Families)', 'utility-for-generatepress' ); ?></h3>
							<table class="widefat striped" id="uf-typo-table" style="margin-bottom:12px;">
								<thead><tr><th style="width:24%;"><?php esc_html_e( 'Token', 'utility-for-generatepress' ); ?></th><th style="width:66%;"><?php esc_html_e( 'Value', 'utility-for-generatepress' ); ?></th><th style="width:10%;"></th></tr></thead>
								<tbody>
									<?php foreach ( (array) ( $nuance['typography'] ?? array() ) as $var => $val ) : ?>
										<tr>
											<td><input type="text" name="typo_keys[]" value="<?php echo esc_attr( $var ); ?>" style="width:100%;font-family:monospace;" /></td>
											<td><input type="text" name="typo_vals[]" value="<?php echo esc_attr( $val ); ?>" style="width:100%;font-family:monospace;" /></td>
											<td><button type="button" class="components-button is-secondary" onclick="this.closest('tr').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<p><button type="button" class="components-button is-secondary" onclick="ufAddTokenRow('uf-typo-table','typo_keys[]','typo_vals[]','--fs-h4','clamp(1.125rem, 1rem + 0.5vw, 1.375rem)',false)"><?php esc_html_e( '+ Add Typography Token', 'utility-for-generatepress' ); ?></button></p>

							<h3 style="margin-top:24px;"><?php esc_html_e( 'Spacing & Radius', 'utility-for-generatepress' ); ?></h3>
							<table class="widefat striped" id="uf-spacing-table" style="margin-bottom:12px;">
								<thead><tr><th style="width:24%;"><?php esc_html_e( 'Token', 'utility-for-generatepress' ); ?></th><th style="width:66%;"><?php esc_html_e( 'Value', 'utility-for-generatepress' ); ?></th><th style="width:10%;"></th></tr></thead>
								<tbody>
									<?php foreach ( (array) ( $nuance['spacing'] ?? array() ) as $var => $val ) : ?>
										<tr>
											<td><input type="text" name="spacing_keys[]" value="<?php echo esc_attr( $var ); ?>" style="width:100%;font-family:monospace;" /></td>
											<td><input type="text" name="spacing_vals[]" value="<?php echo esc_attr( $val ); ?>" style="width:100%;font-family:monospace;" /></td>
											<td><button type="button" class="components-button is-secondary" onclick="this.closest('tr').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<p><button type="button" class="components-button is-secondary" onclick="ufAddTokenRow('uf-spacing-table','spacing_keys[]','spacing_vals[]','--radius-lg','16px',false)"><?php esc_html_e( '+ Add Spacing Token', 'utility-for-generatepress' ); ?></button></p>

							<div class="utilfoge-form-footer">
								<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Design Tokens', 'utility-for-generatepress' ); ?></button>
							</div>
						</div>
					</form>

				<?php elseif ( 'settings' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-card">
						<input type="hidden" name="action" value="utilfoge_save_lexicon" />
						<input type="hidden" name="return_tab" value="settings" />
						<?php wp_nonce_field( 'utilfoge_save_lexicon' ); ?>
						<div class="utilfoge-card__header">
							<div>
								<h2><?php esc_html_e( 'Block Editor Integration', 'utility-for-generatepress' ); ?></h2>
								<p><?php esc_html_e( 'Configure how Lexicon integrates with GenerateBlocks inside the Block Editor.', 'utility-for-generatepress' ); ?></p>
							</div>
						</div>
						<div class="utilfoge-card__body">
							<div style="display:grid;gap:12px;">
								<label><input type="checkbox" name="enable_custom_attrs" value="1" <?php checked( ! empty( $cfg['enable_custom_attrs'] ) ); ?> /> <strong><?php esc_html_e( 'Custom Attributes', 'utility-for-generatepress' ); ?>:</strong> <?php esc_html_e( 'Add safe data-*, aria-*, role, rel, and target attributes on GenerateBlocks blocks.', 'utility-for-generatepress' ); ?></label>
								<label><input type="checkbox" name="enable_class_autocomplete" value="1" <?php checked( ! empty( $cfg['enable_class_autocomplete'] ) ); ?> /> <strong><?php esc_html_e( 'Additional CSS Class(es) Pill Picker', 'utility-for-generatepress' ); ?>:</strong> <?php esc_html_e( 'Replace the plain text class field in Advanced with a unified Pill + Autocomplete picker.', 'utility-for-generatepress' ); ?></label>
								<label><input type="checkbox" name="enable_css_mode_sync" value="1" <?php checked( ! empty( $cfg['enable_css_mode_sync'] ) ); ?> /> <strong><?php esc_html_e( 'Auto-Sync Global Styles on Save', 'utility-for-generatepress' ); ?>:</strong> <?php esc_html_e( 'Automatically refresh Lexicon whenever a GenerateBlocks Global Style is saved.', 'utility-for-generatepress' ); ?></label>
							</div>
							<div class="utilfoge-form-footer">
								<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Editor Settings', 'utility-for-generatepress' ); ?></button>
							</div>
						</div>
					</form>

				<?php else : ?>
					<div class="utilfoge-card">
						<div class="utilfoge-card__header">
							<div>
								<h2><?php esc_html_e( 'Global Styles Sync', 'utility-for-generatepress' ); ?></h2>
								<p>
									<?php esc_html_e( 'Canonical schema aligned 1:1 with GenerateBlocks Pro (selector, name, label, category, source, data, css, targets, description).', 'utility-for-generatepress' ); ?>
									<?php if ( ! empty( $cfg['last_synced_at'] ) ) : ?>
										<br/><code><?php echo esc_html( 'Last sync: ' . $cfg['last_synced_at'] ); ?></code>
									<?php endif; ?>
								</p>
							</div>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="utilfoge_sync_lexicon" />
								<?php wp_nonce_field( 'utilfoge_sync_lexicon' ); ?>
								<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Sync Now', 'utility-for-generatepress' ); ?></button>
							</form>
						</div>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-card">
						<input type="hidden" name="action" value="utilfoge_save_lexicon" />
						<input type="hidden" name="return_tab" value="styles" />
						<?php wp_nonce_field( 'utilfoge_save_lexicon' ); ?>
						<div class="utilfoge-card__header">
							<div>
								<h2><?php esc_html_e( 'Canonical Global Style Registry', 'utility-for-generatepress' ); ?></h2>
								<p><?php esc_html_e( 'All styles below render inside both the frontend and Block Editor canvas iframe.', 'utility-for-generatepress' ); ?></p>
							</div>
						</div>
						<div class="utilfoge-card__body">
							<div class="utilfoge-table-wrap">
								<table class="widefat striped" id="uf-lexicon-table" style="table-layout:fixed;">
									<thead>
										<tr>
											<th style="width:16%;"><?php esc_html_e( 'Selector', 'utility-for-generatepress' ); ?></th>
											<th style="width:12%;"><?php esc_html_e( 'Label', 'utility-for-generatepress' ); ?></th>
											<th style="width:10%;"><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></th>
											<th style="width:72px;"><?php esc_html_e( 'Source', 'utility-for-generatepress' ); ?></th>
											<th style="width:34%;"><?php esc_html_e( 'CSS Declarations', 'utility-for-generatepress' ); ?></th>
											<th style="width:14%;"><?php esc_html_e( 'Description', 'utility-for-generatepress' ); ?></th>
											<th style="width:76px;"></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $cfg['classes'] as $entry ) : ?>
											<tr>
												<td><input type="text" name="cls_selector[]" value="<?php echo esc_attr( $entry['selector'] ); ?>" style="width:100%;font-family:monospace;font-size:12px;" /></td>
												<td><input type="text" name="cls_label[]" value="<?php echo esc_attr( $entry['label'] ); ?>" style="width:100%;font-size:12px;" /></td>
												<td><input type="text" name="cls_category[]" value="<?php echo esc_attr( $entry['category'] ); ?>" style="width:100%;font-size:12px;" /></td>
												<td><input type="hidden" name="cls_source[]" value="<?php echo esc_attr( $entry['source'] ); ?>" /><span class="utilfoge-pill utilfoge-pill--muted"><?php echo esc_html( $entry['source'] ); ?></span></td>
												<td><textarea name="cls_css[]" rows="2" style="width:100%;font-family:monospace;font-size:12px;line-height:1.4;resize:vertical;"><?php echo esc_textarea( $entry['css'] ); ?></textarea></td>
												<td><input type="text" name="cls_desc[]" value="<?php echo esc_attr( $entry['description'] ); ?>" style="width:100%;font-size:12px;" /></td>
												<td><button type="button" class="components-button is-secondary" onclick="this.closest('tr').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
							<p style="margin-top:12px;">
								<button type="button" class="components-button is-secondary" onclick="ufAddLexiconRow();"><?php esc_html_e( '+ Add Style / Class', 'utility-for-generatepress' ); ?></button>
							</p>
							<div class="utilfoge-form-footer">
								<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Global Styles', 'utility-for-generatepress' ); ?></button>
							</div>
						</div>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<script>
		function ufAddLexiconRow() {
			var tbody = document.querySelector('#uf-lexicon-table tbody');
			if (!tbody) return;
			var tr = document.createElement('tr');
			tr.innerHTML = '<td><input type="text" name="cls_selector[]" placeholder=".wpids-hero-title" style="width:100%;font-family:monospace;font-size:12px;" /></td>'
				+ '<td><input type="text" name="cls_label[]" placeholder="Hero Title" style="width:100%;font-size:12px;" /></td>'
				+ '<td><input type="text" name="cls_category[]" value="General" style="width:100%;font-size:12px;" /></td>'
				+ '<td><input type="hidden" name="cls_source[]" value="lexicon" /><span class="utilfoge-pill utilfoge-pill--muted">lexicon</span></td>'
				+ '<td><textarea name="cls_css[]" rows="2" placeholder="font-size: var(--fs-h1);" style="width:100%;font-family:monospace;font-size:12px;line-height:1.4;resize:vertical;"></textarea></td>'
				+ '<td><input type="text" name="cls_desc[]" placeholder="Short purpose note" style="width:100%;font-size:12px;" /></td>'
				+ '<td><button type="button" class="components-button is-secondary" onclick="this.closest(\'tr\').remove();">Remove</button></td>';
			tbody.appendChild(tr);
		}
		function ufAddTokenRow(tableId, keyName, valName, keyPh, valPh, withColor) {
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
}
