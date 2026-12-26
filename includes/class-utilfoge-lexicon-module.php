<?php
/**
 * Lexicon Module: GenerateBlocks Developer Experience (Foundry #1 Differentiator).
 *
 * Works seamlessly on BOTH GenerateBlocks Free and GenerateBlocks Pro:
 * 1. Canonical entry schema aligned 1:1 with GenerateBlocks Pro `gblocks_styles`:
 *    `selector`, `name`, `label`, `category`, `source`, `data`, `css`, `targets`, `description`.
 * 2. Custom Attributes UI inside Advanced inspector (rendered safely on frontend via
 *    `WP_HTML_Tag_Processor`, blocking inline `on*` event handler injection).
 * 3. Pill + autocomplete class picker integrated inside `Advanced > Additional CSS Class(es)`
 *    unifying Global Styles, CSS Mode, Nuance, and Lexicon.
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
	 * Normalize a Lexicon/GlobalStyle entry into the canonical GB Pro-compatible format.
	 *
	 * @param array $entry Raw entry.
	 * @return array|null Canonical entry or null if selector/name is empty.
	 */
	public static function normalize_entry( $entry ) {
		if ( ! is_array( $entry ) ) {
			return null;
		}

		$raw_selector = isset( $entry['selector'] ) ? trim( (string) $entry['selector'] ) : '';
		$raw_name     = isset( $entry['name'] ) ? (string) $entry['name'] : $raw_selector;
		$name         = self::sanitize_class_name( $raw_name );

		if ( '' === $name ) {
			return null;
		}

		$selector = '' !== $raw_selector ? wp_strip_all_tags( $raw_selector ) : '.' . $name;
		if ( 0 !== strpos( $selector, '.' ) && 0 !== strpos( $selector, '#' ) && 0 !== strpos( $selector, ':' ) ) {
			$selector = '.' . $name;
		}

		$data    = isset( $entry['data'] ) && is_array( $entry['data'] ) ? $entry['data'] : array();
		$targets = isset( $entry['targets'] ) && is_array( $entry['targets'] ) ? array_values( $entry['targets'] ) : array();

		return array(
			'selector'    => $selector,
			'name'        => $name,
			'label'       => sanitize_text_field( (string) ( $entry['label'] ?? $name ) ),
			'category'    => sanitize_text_field( (string) ( $entry['category'] ?? 'General' ) ),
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
	 * Register WordPress hooks.
	 */
	public function init() {
		if ( ! UTILFOGE_Foundry::is_enabled() ) {
			return;
		}

		$cfg = self::get_config();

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
	 * Output CSS authored directly in Lexicon entries (not duplicated from GB Pro/Nuance).
	 */
	public function output_lexicon_css() {
		$cfg   = self::get_config();
		$rules = array();
		foreach ( $cfg['classes'] as $entry ) {
			if ( 'lexicon' === ( $entry['source'] ?? '' ) && ! empty( $entry['css'] ) && ! empty( $entry['selector'] ) ) {
				$css = trim( $entry['css'] );
				// Accept either full rule blocks or bare declarations.
				if ( false !== strpos( $css, '{' ) ) {
					$rules[] = $css;
				} else {
					$rules[] = $entry['selector'] . ' { ' . $css . ' }';
				}
			}
		}
		if ( ! empty( $rules ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized CSS declarations stored by admin.
			echo "<style id=\"utilfoge-lexicon-css\">\n" . implode( "\n", $rules ) . "\n</style>\n";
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
	 * Collect all autocomplete classes merged from Lexicon, Nuance, and GB Global Styles/CSS Mode
	 * in canonical GB Pro-compatible format.
	 *
	 * @return array<int, array>
	 */
	public static function get_autocomplete_classes() {
		$cfg    = self::get_config();
		$merged = array();

		// 1. Lexicon canonical entries (includes previously synced CSS Mode / Global Styles).
		foreach ( $cfg['classes'] as $entry ) {
			if ( empty( $entry['name'] ) ) {
				continue;
			}
			$merged[ $entry['name'] ] = $entry;
		}

		// 2. Nuance global styles classes.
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
	 * Sync classes created in GenerateBlocks Global Styles / CSS Mode (`gblocks_styles` CPT)
	 * and Nuance into canonical Lexicon entries.
	 *
	 * @return array Sync summary (`synced`, `total`).
	 */
	public static function sync_css_mode_classes() {
		$cfg     = self::get_config();
		$classes = $cfg['classes'];
		$synced  = 0;

		// 1. Scan GenerateBlocks Global Styles CPT (`gblocks_styles`) if registered.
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
								'description' => __( 'Synced from GenerateBlocks Global Styles / CSS Mode', 'utility-for-generatepress' ),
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

		// 2. Scan Nuance global styles.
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
	 * Enqueue Block Editor script & CSS for Advanced Class Picker (Pill UI),
	 * Custom Attributes, and Nuance/Lexicon PluginSidebar.
	 */
	public function enqueue_editor_assets() {
		$cfg = self::get_config();
		if ( empty( $cfg['enable_custom_attrs'] ) && empty( $cfg['enable_class_autocomplete'] ) ) {
			return;
		}

		wp_enqueue_style(
			'utilfoge-lexicon-editor',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-lexicon-editor.css',
			array(),
			UTILFOGE_VERSION
		);

		wp_enqueue_script(
			'utilfoge-lexicon-editor',
			UTILFOGE_PLUGIN_URL . 'assets/js/utilfoge-lexicon-editor.js',
			array( 'wp-hooks', 'wp-element', 'wp-compose', 'wp-components', 'wp-block-editor', 'wp-i18n', 'wp-plugins' ),
			UTILFOGE_VERSION,
			true
		);

		$nuance_cfg = class_exists( 'UTILFOGE_Nuance_Module' ) ? UTILFOGE_Nuance_Module::get_config() : array();

		wp_localize_script(
			'utilfoge-lexicon-editor',
			'utilfogeLexiconData',
			array(
				'enableCustomAttrs'       => ! empty( $cfg['enable_custom_attrs'] ),
				'enableClassAutocomplete' => ! empty( $cfg['enable_class_autocomplete'] ),
				'classes'                 => self::get_autocomplete_classes(),
				'nuanceColors'            => isset( $nuance_cfg['colors'] ) && is_array( $nuance_cfg['colors'] ) ? $nuance_cfg['colors'] : array(),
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
	 * Handle WP Admin save for Lexicon settings & class rows.
	 */
	public function handle_admin_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_save_lexicon' );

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
			$classes[] = array(
				'selector'    => sanitize_text_field( (string) $raw_sel ),
				'name'        => $name,
				'label'       => isset( $labels[ $idx ] ) ? sanitize_text_field( (string) $labels[ $idx ] ) : $name,
				'category'    => isset( $cats[ $idx ] ) ? sanitize_text_field( (string) $cats[ $idx ] ) : 'General',
				'source'      => isset( $srcs[ $idx ] ) ? sanitize_key( (string) $srcs[ $idx ] ) : 'lexicon',
				'data'        => $prev['data'] ?? array(),
				'css'         => isset( $csses[ $idx ] ) ? trim( wp_strip_all_tags( (string) $csses[ $idx ] ) ) : '',
				'targets'     => $prev['targets'] ?? array(),
				'description' => isset( $descs[ $idx ] ) ? sanitize_text_field( (string) $descs[ $idx ] ) : '',
			);
		}

		self::save_config(
			array(
				'enable_custom_attrs'       => ! empty( $_POST['enable_custom_attrs'] ),
				'enable_class_autocomplete' => ! empty( $_POST['enable_class_autocomplete'] ),
				'enable_css_mode_sync'      => ! empty( $_POST['enable_css_mode_sync'] ),
				'classes'                   => $classes,
			)
		);

		wp_safe_redirect( add_query_arg( 'lexicon_status', 'saved', admin_url( 'admin.php?page=utilfoge-lexicon' ) ) );
		exit;
	}

	/**
	 * Handle manual Sync Global Styles / CSS Mode button in WP Admin.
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
					'lexicon_status' => 'synced',
					'synced_count'   => (int) $res['synced'],
				),
				admin_url( 'admin.php?page=utilfoge-lexicon' )
			)
		);
		exit;
	}

	/**
	 * Render Foundry > Lexicon admin screen.
	 */
	public function render_admin_page() {
		$cfg    = self::get_config();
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
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance' ) ); ?>"><?php esc_html_e( 'Nuance', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-lexicon' ) ); ?>" class="utilfoge-active"><?php esc_html_e( 'Lexicon', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-archetype' ) ); ?>"><?php esc_html_e( 'Archetype', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-facet' ) ); ?>"><?php esc_html_e( 'Facet', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-foundry' ) ); ?>"><?php esc_html_e( 'Settings', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>

		<div class="wrap" style="margin-top:0;">
			<div class="utilfoge-dashboard-content">
				<?php if ( 'saved' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Lexicon configuration saved.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'synced' === $status ) : ?>
					<div class="utilfoge-notice-success">
						<p>
							<?php
							printf(
								/* translators: %d: number of synced classes */
								esc_html__( 'Synced %d class definitions from GenerateBlocks Global Styles / CSS Mode and Nuance.', 'utility-for-generatepress' ),
								(int) $count
							);
							?>
						</p>
					</div>
				<?php endif; ?>

				<div class="utilfoge-card">
					<div class="utilfoge-card__header">
						<div>
							<h2><?php esc_html_e( 'Global Styles & CSS Mode Sync', 'utility-for-generatepress' ); ?></h2>
							<p>
								<?php esc_html_e( 'Canonical format aligned with GenerateBlocks Pro (selector, category, data, css, targets). Works on both GB Free and GB Pro.', 'utility-for-generatepress' ); ?>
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
					<?php wp_nonce_field( 'utilfoge_save_lexicon' ); ?>

					<div class="utilfoge-card__header">
						<div>
							<h2><?php esc_html_e( 'Editor Features', 'utility-for-generatepress' ); ?></h2>
							<p><?php esc_html_e( 'Integrated directly into Advanced > Additional CSS Class(es) and Custom Attributes in the Block Editor.', 'utility-for-generatepress' ); ?></p>
						</div>
					</div>
					<div class="utilfoge-card__body">
						<div style="display:grid;gap:10px;margin-bottom:24px;">
							<label><input type="checkbox" name="enable_custom_attrs" value="1" <?php checked( ! empty( $cfg['enable_custom_attrs'] ) ); ?> /> <strong><?php esc_html_e( 'Custom Attributes', 'utility-for-generatepress' ); ?>:</strong> <?php esc_html_e( 'Add safe data-*, aria-*, role, rel, and target attributes on GenerateBlocks blocks.', 'utility-for-generatepress' ); ?></label>
							<label><input type="checkbox" name="enable_class_autocomplete" value="1" <?php checked( ! empty( $cfg['enable_class_autocomplete'] ) ); ?> /> <strong><?php esc_html_e( 'Additional CSS Class(es) Autocomplete', 'utility-for-generatepress' ); ?>:</strong> <?php esc_html_e( 'Pill selector and autocomplete inside Advanced merging Global Styles, CSS Mode, Nuance, and Lexicon.', 'utility-for-generatepress' ); ?></label>
							<label><input type="checkbox" name="enable_css_mode_sync" value="1" <?php checked( ! empty( $cfg['enable_css_mode_sync'] ) ); ?> /> <strong><?php esc_html_e( 'Auto-Sync GB CSS Mode on Save', 'utility-for-generatepress' ); ?>:</strong> <?php esc_html_e( 'Automatically refresh Lexicon whenever a GenerateBlocks Global Style is saved.', 'utility-for-generatepress' ); ?></label>
						</div>

						<div class="utilfoge-card__section">
							<h3><?php esc_html_e( 'Canonical Style & Class Registry', 'utility-for-generatepress' ); ?></h3>
							<div class="utilfoge-table-wrap">
								<table class="widefat striped" id="uf-lexicon-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Selector', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Label', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></th>
											<th style="width:90px;"><?php esc_html_e( 'Source', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'CSS Declarations', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Description', 'utility-for-generatepress' ); ?></th>
											<th style="width:80px;"></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $cfg['classes'] as $entry ) : ?>
											<tr>
												<td><input type="text" name="cls_selector[]" value="<?php echo esc_attr( $entry['selector'] ); ?>" style="width:100%;font-family:monospace;" /></td>
												<td><input type="text" name="cls_label[]" value="<?php echo esc_attr( $entry['label'] ); ?>" style="width:100%;" /></td>
												<td><input type="text" name="cls_category[]" value="<?php echo esc_attr( $entry['category'] ); ?>" style="width:100%;" /></td>
												<td><input type="hidden" name="cls_source[]" value="<?php echo esc_attr( $entry['source'] ); ?>" /><span class="utilfoge-pill utilfoge-pill--muted"><?php echo esc_html( $entry['source'] ); ?></span></td>
												<td><input type="text" name="cls_css[]" value="<?php echo esc_attr( $entry['css'] ); ?>" style="width:100%;font-family:monospace;" /></td>
												<td><input type="text" name="cls_desc[]" value="<?php echo esc_attr( $entry['description'] ); ?>" style="width:100%;" /></td>
												<td><button type="button" class="components-button is-secondary" onclick="this.closest('tr').remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
							<p style="margin-top:12px;">
								<button type="button" class="components-button is-secondary" onclick="ufAddLexiconRow();"><?php esc_html_e( '+ Add Style / Class', 'utility-for-generatepress' ); ?></button>
							</p>
						</div>

						<div class="utilfoge-form-footer">
							<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Lexicon', 'utility-for-generatepress' ); ?></button>
						</div>
					</div>
				</form>
			</div>
		</div>
		<script>
		function ufAddLexiconRow() {
			var tbody = document.querySelector('#uf-lexicon-table tbody');
			if (!tbody) return;
			var tr = document.createElement('tr');
			tr.innerHTML = '<td><input type="text" name="cls_selector[]" placeholder=".wpids-hero-title" style="width:100%;font-family:monospace;" /></td>'
				+ '<td><input type="text" name="cls_label[]" placeholder="Hero Title" style="width:100%;" /></td>'
				+ '<td><input type="text" name="cls_category[]" value="General" style="width:100%;" /></td>'
				+ '<td><input type="hidden" name="cls_source[]" value="lexicon" /><span class="utilfoge-pill utilfoge-pill--muted">lexicon</span></td>'
				+ '<td><input type="text" name="cls_css[]" placeholder="font-size: var(--fs-h1);" style="width:100%;font-family:monospace;" /></td>'
				+ '<td><input type="text" name="cls_desc[]" placeholder="Short purpose note" style="width:100%;" /></td>'
				+ '<td><button type="button" class="components-button is-secondary" onclick="this.closest(\'tr\').remove();">Remove</button></td>';
			tbody.appendChild(tr);
		}
		</script>
		<?php
	}
}
