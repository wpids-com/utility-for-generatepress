<?php
/**
 * Foundry Font Library (Part of Foundry - Design group).
 *
 * Self-hosted font management compatible with WordPress 6.7+ and GeneratePress /
 * GenerateBlocks Free without relying on GP Premium or WP 7.1+:
 * - Upload local `.woff2` / `.woff` font faces into `uploads/utilfoge-fonts/`.
 * - Optional one-click bridge for WP Core `wp_font_family` entries when available.
 * - Sync active families into GeneratePress `generate_settings['font_manager']`
 *   and `generate_typography_default_fonts` filter so fonts never hit Google CDN.
 * - Print `@font-face` rules on frontend and Block Editor canvas + optional preload.
 * - JSON export/import and clean `.gp-admin-page` UI aligned with Lexicon.
 *
 * Automatically pauses whenever Foundry pauses (GP Pro / GB Pro / GB missing).
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Font_Library {

	const OPTION_KEY          = 'utilfoge_font_library';
	const SETTINGS_OPTION_KEY = 'utilfoge_font_library_settings';
	const FONT_DIR            = 'utilfoge-fonts';
	const ALLOWED_DISPLAYS    = array( 'swap', 'auto', 'block', 'fallback', 'optional' );

	/**
	 * Whether Font Library runtime should activate (strictly tied to Foundry).
	 *
	 * @return bool
	 */
	public static function should_activate() {
		return class_exists( 'UTILFOGE_Foundry' ) && UTILFOGE_Foundry::is_active();
	}

	/**
	 * Register WordPress hooks.
	 */
	public function init() {
		if ( ! self::should_activate() ) {
			return;
		}

		add_filter( 'generate_typography_default_fonts', array( $this, 'filter_gp_local_fonts' ), 20 );
		add_action( 'wp_head', array( $this, 'output_preload_links' ), 2 );
		add_action( 'wp_head', array( $this, 'output_font_face_css' ), 5 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_font_css' ), 20 );
		add_filter( 'block_editor_settings_all', array( $this, 'filter_block_editor_settings' ), 20 );
		add_action( 'admin_head', array( $this, 'output_admin_preview_css' ), 20 );

		add_action( 'admin_post_utilfoge_font_upload', array( $this, 'handle_upload' ) );
		add_action( 'admin_post_utilfoge_font_install_google', array( $this, 'handle_install_google' ) );
		add_action( 'admin_post_utilfoge_font_row_action', array( $this, 'handle_row_action' ) );
		add_action( 'admin_post_utilfoge_font_save_item', array( $this, 'handle_save_item_settings' ) );
		add_action( 'admin_post_utilfoge_font_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_utilfoge_font_import_wp', array( $this, 'handle_import_wp_font' ) );
		add_action( 'admin_post_utilfoge_font_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_utilfoge_font_import_json', array( $this, 'handle_import_json' ) );
	}

	/**
	 * Retrieve all stored font families.
	 *
	 * @return array<string, array>
	 */
	public static function get_fonts() {
		$raw = get_option( self::OPTION_KEY, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Retrieve global Glyph settings (`font_display`, `default_sync_gp`).
	 *
	 * @return array{font_display: string, default_sync_gp: bool}
	 */
	public static function get_settings() {
		$raw = get_option( self::SETTINGS_OPTION_KEY, array() );
		$raw = is_array( $raw ) ? $raw : array();
		$fd  = isset( $raw['font_display'] ) && in_array( (string) $raw['font_display'], self::ALLOWED_DISPLAYS, true ) ? (string) $raw['font_display'] : 'swap';
		return array(
			'font_display'    => $fd,
			'default_sync_gp' => array_key_exists( 'default_sync_gp', $raw ) ? (bool) $raw['default_sync_gp'] : true,
		);
	}

	/**
	 * Curated Google Fonts catalog for live searchable autocomplete dropdown.
	 *
	 * @return array<int, array{name: string, category: string}>
	 */
	public static function get_google_font_catalog() {
		return array(
			array( 'name' => 'Inter', 'category' => 'sans-serif' ),
			array( 'name' => 'Plus Jakarta Sans', 'category' => 'sans-serif' ),
			array( 'name' => 'DM Sans', 'category' => 'sans-serif' ),
			array( 'name' => 'Outfit', 'category' => 'sans-serif' ),
			array( 'name' => 'Manrope', 'category' => 'sans-serif' ),
			array( 'name' => 'Poppins', 'category' => 'sans-serif' ),
			array( 'name' => 'Montserrat', 'category' => 'sans-serif' ),
			array( 'name' => 'Roboto', 'category' => 'sans-serif' ),
			array( 'name' => 'Open Sans', 'category' => 'sans-serif' ),
			array( 'name' => 'Lato', 'category' => 'sans-serif' ),
			array( 'name' => 'Work Sans', 'category' => 'sans-serif' ),
			array( 'name' => 'Figtree', 'category' => 'sans-serif' ),
			array( 'name' => 'Sora', 'category' => 'sans-serif' ),
			array( 'name' => 'Urbanist', 'category' => 'sans-serif' ),
			array( 'name' => 'Nunito', 'category' => 'sans-serif' ),
			array( 'name' => 'Nunito Sans', 'category' => 'sans-serif' ),
			array( 'name' => 'Rubik', 'category' => 'sans-serif' ),
			array( 'name' => 'Source Sans 3', 'category' => 'sans-serif' ),
			array( 'name' => 'IBM Plex Sans', 'category' => 'sans-serif' ),
			array( 'name' => 'Public Sans', 'category' => 'sans-serif' ),
			array( 'name' => 'Barlow', 'category' => 'sans-serif' ),
			array( 'name' => 'Mulish', 'category' => 'sans-serif' ),
			array( 'name' => 'Raleway', 'category' => 'sans-serif' ),
			array( 'name' => 'Lexend', 'category' => 'sans-serif' ),
			array( 'name' => 'Albert Sans', 'category' => 'sans-serif' ),
			array( 'name' => 'Onest', 'category' => 'sans-serif' ),
			array( 'name' => 'Bricolage Grotesque', 'category' => 'sans-serif' ),
			array( 'name' => 'Geist', 'category' => 'sans-serif' ),
			array( 'name' => 'Archivo', 'category' => 'sans-serif' ),
			array( 'name' => 'Be Vietnam Pro', 'category' => 'sans-serif' ),
			array( 'name' => 'Hanken Grotesk', 'category' => 'sans-serif' ),
			array( 'name' => 'Red Hat Display', 'category' => 'sans-serif' ),
			array( 'name' => 'Karla', 'category' => 'sans-serif' ),
			array( 'name' => 'Cabin', 'category' => 'sans-serif' ),
			array( 'name' => 'Hind', 'category' => 'sans-serif' ),
			array( 'name' => 'Quicksand', 'category' => 'sans-serif' ),
			array( 'name' => 'Jost', 'category' => 'sans-serif' ),
			array( 'name' => 'Instrument Sans', 'category' => 'sans-serif' ),
			array( 'name' => 'Space Grotesk', 'category' => 'display' ),
			array( 'name' => 'Syne', 'category' => 'display' ),
			array( 'name' => 'Fraunces', 'category' => 'serif' ),
			array( 'name' => 'Instrument Serif', 'category' => 'serif' ),
			array( 'name' => 'Newsreader', 'category' => 'serif' ),
			array( 'name' => 'Playfair Display', 'category' => 'serif' ),
			array( 'name' => 'Merriweather', 'category' => 'serif' ),
			array( 'name' => 'Lora', 'category' => 'serif' ),
			array( 'name' => 'Libre Baskerville', 'category' => 'serif' ),
			array( 'name' => 'Cormorant Garamond', 'category' => 'serif' ),
			array( 'name' => 'DM Serif Display', 'category' => 'serif' ),
			array( 'name' => 'Source Serif 4', 'category' => 'serif' ),
			array( 'name' => 'IBM Plex Serif', 'category' => 'serif' ),
			array( 'name' => 'Bitter', 'category' => 'serif' ),
			array( 'name' => 'Crimson Pro', 'category' => 'serif' ),
			array( 'name' => 'Spectral', 'category' => 'serif' ),
			array( 'name' => 'EB Garamond', 'category' => 'serif' ),
			array( 'name' => 'PT Serif', 'category' => 'serif' ),
			array( 'name' => 'Bodoni Moda', 'category' => 'serif' ),
			array( 'name' => 'Young Serif', 'category' => 'serif' ),
			array( 'name' => 'Bebas Neue', 'category' => 'display' ),
			array( 'name' => 'Oswald', 'category' => 'display' ),
			array( 'name' => 'Anton', 'category' => 'display' ),
			array( 'name' => 'Righteous', 'category' => 'display' ),
			array( 'name' => 'Unbounded', 'category' => 'display' ),
			array( 'name' => 'Clash Display', 'category' => 'display' ),
			array( 'name' => 'IBM Plex Mono', 'category' => 'monospace' ),
			array( 'name' => 'JetBrains Mono', 'category' => 'monospace' ),
			array( 'name' => 'Fira Code', 'category' => 'monospace' ),
			array( 'name' => 'Space Mono', 'category' => 'monospace' ),
			array( 'name' => 'Roboto Mono', 'category' => 'monospace' ),
			array( 'name' => 'Source Code Pro', 'category' => 'monospace' ),
			array( 'name' => 'Inconsolata', 'category' => 'monospace' ),
			array( 'name' => 'Geist Mono', 'category' => 'monospace' ),
			array( 'name' => 'Caveat', 'category' => 'handwriting' ),
			array( 'name' => 'Dancing Script', 'category' => 'handwriting' ),
			array( 'name' => 'Pacifico', 'category' => 'handwriting' ),
			array( 'name' => 'Kalam', 'category' => 'handwriting' ),
		);
	}

	/**
	 * Persist font families and keep GeneratePress Customizer Font Manager in sync.
	 *
	 * @param array<string, array> $fonts Font library map keyed by family slug.
	 */
	public static function save_fonts( $fonts ) {
		if ( ! is_array( $fonts ) ) {
			$fonts = array();
		}
		update_option( self::OPTION_KEY, $fonts, false );
		self::sync_generatepress_font_manager( $fonts );
	}

	/**
	 * Expose active font family choices for Nuance / Cadence integrations.
	 *
	 * @return array<string, string> Map of slug => display name.
	 */
	public static function get_font_choices() {
		$choices = array();
		foreach ( self::get_fonts() as $slug => $font ) {
			if ( ! empty( $font['name'] ) ) {
				$choices[ $slug ] = (string) $font['name'];
			}
		}
		return $choices;
	}

	/**
	 * Mark all locally managed families as non-Google so GP Free never queries Google CDN.
	 *
	 * @param array<int, string> $default_fonts Existing local/system fonts.
	 * @return array<int, string>
	 */
	public function filter_gp_local_fonts( $default_fonts ) {
		if ( ! is_array( $default_fonts ) ) {
			$default_fonts = array();
		}
		foreach ( self::get_fonts() as $font ) {
			if ( empty( $font['sync_gp'] ) || empty( $font['name'] ) ) {
				continue;
			}
			$name = (string) $font['name'];
			if ( ! in_array( $name, $default_fonts, true ) ) {
				$default_fonts[] = $name;
			}
		}
		return $default_fonts;
	}

	/**
	 * Synchronize Foundry fonts flagged `sync_gp` into `generate_settings['font_manager']`.
	 * Leaves all user-added GeneratePress font entries untouched.
	 *
	 * @param array<string, array> $fonts Stored font definitions.
	 */
	public static function sync_generatepress_font_manager( $fonts ) {
		$gp = get_option( 'generate_settings', array() );
		if ( ! is_array( $gp ) ) {
			$gp = array();
		}
		$manager = isset( $gp['font_manager'] ) && is_array( $gp['font_manager'] ) ? $gp['font_manager'] : array();

		// Remove stale entries previously managed by Utilfoge.
		$retained = array();
		foreach ( $manager as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['_uf_managed'] ) ) {
				continue;
			}
			$retained[] = $entry;
		}

		// Append currently synced Foundry font families.
		foreach ( $fonts as $font ) {
			if ( empty( $font['sync_gp'] ) || empty( $font['name'] ) ) {
				continue;
			}
			$weights = array();
			if ( ! empty( $font['faces'] ) && is_array( $font['faces'] ) ) {
				foreach ( $font['faces'] as $face ) {
					$w = (string) ( $face['weight'] ?? '400' );
					if ( ! in_array( $w, $weights, true ) ) {
						$weights[] = $w;
					}
				}
			}
			$retained[] = array(
				'fontFamily'       => (string) $font['name'],
				'googleFont'       => false,
				'googleFontApi'    => 1,
				'googleFontCategory' => sanitize_key( (string) ( $font['category'] ?? 'sans-serif' ) ),
				'googleFontVariants' => implode( ', ', $weights ),
				'_uf_managed'      => 1,
			);
		}

		$gp['font_manager'] = array_values( $retained );
		update_option( 'generate_settings', $gp );
	}

	/**
	 * Build `@font-face` CSS rules for all stored fonts with at least one face URL.
	 *
	 * @return string
	 */
	public static function build_font_face_css() {
		$css      = '';
		$settings = self::get_settings();
		$def_disp = $settings['font_display'];
		foreach ( self::get_fonts() as $font ) {
			if ( empty( $font['name'] ) || empty( $font['faces'] ) || ! is_array( $font['faces'] ) ) {
				continue;
			}
			$family  = str_replace( array( "'", '"' ), '', (string) $font['name'] );
			$display = ! empty( $font['font_display'] ) && in_array( (string) $font['font_display'], self::ALLOWED_DISPLAYS, true ) ? (string) $font['font_display'] : $def_disp;
			foreach ( $font['faces'] as $face ) {
				$url = isset( $face['url'] ) ? trim( (string) $face['url'] ) : '';
				if ( '' === $url ) {
					continue;
				}
				$weight = isset( $face['weight'] ) ? preg_replace( '/[^0-9 ]/', '', (string) $face['weight'] ) : '400';
				$style  = ( isset( $face['style'] ) && 'italic' === $face['style'] ) ? 'italic' : 'normal';
				$format = ( isset( $face['format'] ) && 'woff' === $face['format'] ) ? 'woff' : 'woff2';
				$safe_u = esc_url_raw( $url );
				if ( '' === $safe_u ) {
					continue;
				}
				$range_css = ! empty( $face['unicode_range'] ) ? 'unicode-range:' . sanitize_text_field( (string) $face['unicode_range'] ) . ';' : '';
				$css      .= "@font-face{font-family:'{$family}';font-style:{$style};font-weight:{$weight};font-display:{$display};src:url('{$safe_u}') format('{$format}');{$range_css}}\n";
			}
		}
		return $css;
	}

	/**
	 * Inject `@font-face` CSS into Block Editor settings so GenerateBlocks iframe canvas renders local fonts.
	 *
	 * @param array $settings Editor settings array.
	 * @return array
	 */
	public function filter_block_editor_settings( $settings ) {
		$css = self::build_font_face_css();
		if ( '' === $css || ! is_array( $settings ) ) {
			return $settings;
		}
		if ( ! isset( $settings['styles'] ) || ! is_array( $settings['styles'] ) ) {
			$settings['styles'] = array();
		}
		$settings['styles'][] = array(
			'css'            => $css,
			'__unstableType' => 'theme',
			'source'         => 'utilfoge-glyph',
		);
		return $settings;
	}

	/**
	 * Build a Google Fonts CSS2 stylesheet URL for the requested family, weights, and italic flag.
	 *
	 * @param string             $family         Google Font family name (e.g. "Plus Jakarta Sans").
	 * @param array<int, string> $weights        Numeric weights (e.g. ['400', '600', '700']).
	 * @param bool               $include_italic Whether to include italic variants.
	 * @return string
	 */
	public static function build_google_css_url( $family, $weights = array( '400', '700' ), $include_italic = false ) {
		$clean_name = trim( preg_replace( '/\s+/', ' ', (string) $family ) );
		if ( '' === $clean_name ) {
			return '';
		}
		$clean_weights = array();
		foreach ( (array) $weights as $w ) {
			$num = preg_replace( '/[^0-9]/', '', (string) $w );
			if ( '' !== $num && ! in_array( $num, $clean_weights, true ) ) {
				$clean_weights[] = $num;
			}
		}
		sort( $clean_weights, SORT_NUMERIC );
		if ( empty( $clean_weights ) ) {
			$clean_weights = array( '400' );
		}

		$encoded = str_replace( ' ', '+', $clean_name );
		if ( $include_italic ) {
			$pairs = array();
			foreach ( $clean_weights as $w ) {
				$pairs[] = '0,' . $w;
			}
			foreach ( $clean_weights as $w ) {
				$pairs[] = '1,' . $w;
			}
			$axis = 'ital,wght@' . implode( ';', $pairs );
		} else {
			$axis = 'wght@' . implode( ';', $clean_weights );
		}

		return 'https://fonts.googleapis.com/css2?family=' . $encoded . ':' . $axis . '&display=swap';
	}

	/**
	 * Parse Google Fonts CSS2 response into structured `@font-face` entries.
	 * Only allows `https://fonts.gstatic.com/` `.woff2` sources.
	 *
	 * @param string             $css             Raw CSS2 response body.
	 * @param array<int, string> $allowed_subsets Allowed subset labels (empty = all).
	 * @return array<int, array{subset: string, style: string, weight: string, url: string, unicode_range: string}>
	 */
	public static function parse_google_css_faces( $css, $allowed_subsets = array( 'latin' ) ) {
		$results = array();
		if ( ! is_string( $css ) || '' === trim( $css ) ) {
			return $results;
		}

		$pattern = '/(?:\/\*\s*([a-z0-9-]+)\s*\*\/\s*)?@font-face\s*\{([^}]+)\}/i';
		if ( ! preg_match_all( $pattern, $css, $matches, PREG_SET_ORDER ) ) {
			return $results;
		}

		foreach ( $matches as $m ) {
			$subset = isset( $m[1] ) && '' !== $m[1] ? strtolower( trim( $m[1] ) ) : 'default';
			if ( ! empty( $allowed_subsets ) && 'default' !== $subset && ! in_array( $subset, $allowed_subsets, true ) ) {
				continue;
			}
			$block = (string) $m[2];

			$style  = 'normal';
			$weight = '400';
			$url    = '';
			$range  = '';

			if ( preg_match( '/font-style\s*:\s*(normal|italic)/i', $block, $sm ) ) {
				$style = strtolower( $sm[1] );
			}
			if ( preg_match( '/font-weight\s*:\s*([0-9]+(?:\s+[0-9]+)?)/i', $block, $wm ) ) {
				$weight = trim( $wm[1] );
			}
			if ( preg_match( '/src\s*:\s*url\(\s*[\'"]?(https:\/\/fonts\.gstatic\.com\/[^\'")\s]+\.woff2)[\'"]?\s*\)/i', $block, $um ) ) {
				$url = trim( $um[1] );
			}
			if ( preg_match( '/unicode-range\s*:\s*([^;]+)/i', $block, $rm ) ) {
				$range = trim( $rm[1] );
			}

			if ( '' === $url ) {
				continue;
			}
			$results[] = array(
				'subset'        => $subset,
				'style'         => $style,
				'weight'        => $weight,
				'url'           => $url,
				'unicode_range' => $range,
			);
		}

		return $results;
	}

	/**
	 * Download a Google Font family locally into `uploads/utilfoge-fonts/<slug>/`
	 * and register it inside Glyph (zero external requests on frontend).
	 */
	public function handle_install_google() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_font_install_google' );

		$family         = isset( $_POST['google_family'] ) ? sanitize_text_field( wp_unslash( $_POST['google_family'] ) ) : '';
		$category       = isset( $_POST['font_category'] ) ? sanitize_key( wp_unslash( $_POST['font_category'] ) ) : 'sans-serif';
		$raw_weights    = isset( $_POST['weights'] ) && is_array( $_POST['weights'] ) ? wp_unslash( $_POST['weights'] ) : array( '400', '700' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$include_italic = ! empty( $_POST['include_italic'] );
		$subset_mode    = isset( $_POST['subset_mode'] ) ? sanitize_key( wp_unslash( $_POST['subset_mode'] ) ) : 'latin';
		$sync_gp        = ! empty( $_POST['sync_gp'] );
		$preload        = ! empty( $_POST['preload'] );

		if ( '' === $family ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'invalid', admin_url( 'admin.php?page=utilfoge-glyph&tab=google' ) ) );
			exit;
		}

		$css_url = self::build_google_css_url( $family, $raw_weights, $include_italic );
		if ( '' === $css_url ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'invalid', admin_url( 'admin.php?page=utilfoge-glyph&tab=google' ) ) );
			exit;
		}

		$response = wp_remote_get(
			$css_url,
			array(
				'timeout' => 20,
				'headers' => array(
					'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'google_error', admin_url( 'admin.php?page=utilfoge-glyph&tab=google' ) ) );
			exit;
		}

		$allowed_subsets = array( 'latin' );
		if ( 'latin_ext' === $subset_mode ) {
			$allowed_subsets = array( 'latin', 'latin-ext' );
		} elseif ( 'all' === $subset_mode ) {
			$allowed_subsets = array();
		}

		$parsed = self::parse_google_css_faces( (string) wp_remote_retrieve_body( $response ), $allowed_subsets );
		if ( empty( $parsed ) ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'google_empty', admin_url( 'admin.php?page=utilfoge-glyph&tab=google' ) ) );
			exit;
		}

		$slug       = sanitize_title( $family );
		$upload_dir = wp_upload_dir();
		$target_dir = trailingslashit( $upload_dir['basedir'] ) . self::FONT_DIR . '/' . $slug;
		$target_url = trailingslashit( $upload_dir['baseurl'] ) . self::FONT_DIR . '/' . $slug;
		if ( ! wp_mkdir_p( $target_dir ) ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'upload_error', admin_url( 'admin.php?page=utilfoge-glyph&tab=google' ) ) );
			exit;
		}

		$saved_faces = array();
		foreach ( $parsed as $idx => $face ) {
			$font_res = wp_remote_get( $face['url'], array( 'timeout' => 25 ) );
			if ( is_wp_error( $font_res ) || 200 !== (int) wp_remote_retrieve_response_code( $font_res ) ) {
				continue;
			}
			$body = (string) wp_remote_retrieve_body( $font_res );
			if ( '' === $body ) {
				continue;
			}
			$safe_w    = preg_replace( '/[^0-9]+/', '-', $face['weight'] );
			$file_name = sanitize_file_name( $slug . '-' . $face['subset'] . '-' . $safe_w . '-' . $face['style'] . '-' . $idx . '.woff2' );
			$file_path = trailingslashit( $target_dir ) . $file_name;

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === file_put_contents( $file_path, $body ) ) {
				continue;
			}
			$saved_faces[] = array(
				'weight'        => $face['weight'],
				'style'         => $face['style'],
				'format'        => 'woff2',
				'subset'        => $face['subset'],
				'unicode_range' => $face['unicode_range'],
				'url'           => wp_make_link_relative( trailingslashit( $target_url ) . $file_name ),
			);
		}

		if ( empty( $saved_faces ) ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'google_error', admin_url( 'admin.php?page=utilfoge-glyph&tab=google' ) ) );
			exit;
		}

		$fonts          = self::get_fonts();
		$fonts[ $slug ] = array(
			'name'     => $family,
			'slug'     => $slug,
			'category' => in_array( $category, array( 'sans-serif', 'serif', 'monospace', 'display', 'handwriting' ), true ) ? $category : 'sans-serif',
			'source'   => 'google_local',
			'sync_gp'  => $sync_gp,
			'preload'  => $preload,
			'faces'    => $saved_faces,
		);
		self::save_fonts( $fonts );

		wp_safe_redirect( add_query_arg( 'font_status', 'saved', admin_url( 'admin.php?page=utilfoge-glyph' ) ) );
		exit;
	}

	/**
	 * Print `<link rel="preload">` tags for fonts marked `preload`.
	 */
	public function output_preload_links() {
		foreach ( self::get_fonts() as $font ) {
			if ( empty( $font['preload'] ) || empty( $font['faces'] ) || ! is_array( $font['faces'] ) ) {
				continue;
			}
			foreach ( $font['faces'] as $face ) {
				$url    = isset( $face['url'] ) ? trim( (string) $face['url'] ) : '';
				$format = ( isset( $face['format'] ) && 'woff' === $face['format'] ) ? 'woff' : 'woff2';
				if ( '' === $url || 'woff2' !== $format ) {
					continue;
				}
				echo '<link rel="preload" href="' . esc_url( $url ) . '" as="font" type="font/woff2" crossorigin />' . "\n";
			}
		}
	}

	/**
	 * Print `@font-face` CSS on the frontend.
	 */
	public function output_font_face_css() {
		$css = self::build_font_face_css();
		if ( '' === $css ) {
			return;
		}
		echo "<style id=\"utilfoge-font-library\">\n" . $css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized font-face declarations.
	}

	/**
	 * Load `@font-face` CSS inside the Block Editor so GenerateBlocks previews fonts accurately.
	 */
	public function enqueue_editor_font_css() {
		$css = self::build_font_face_css();
		if ( '' === $css ) {
			return;
		}
		wp_register_style( 'utilfoge-font-library-editor', false, array(), UTILFOGE_VERSION );
		wp_enqueue_style( 'utilfoge-font-library-editor' );
		wp_add_inline_style( 'utilfoge-font-library-editor', $css );
	}

	/**
	 * Load `@font-face` CSS on the Font Library admin screen for live family previews.
	 */
	public function output_admin_preview_css() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'foundry_page_utilfoge-glyph' !== $screen->id ) {
			return;
		}
		$this->output_font_face_css();
	}

	/**
	 * Scoped upload directory callback for local font files.
	 *
	 * @param array $dirs Upload directory array.
	 * @return array
	 */
	public function filter_upload_dir( $dirs ) {
		$dirs['subdir'] = '/' . self::FONT_DIR;
		$dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
		$dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];
		return $dirs;
	}

	/**
	 * Scoped MIME allow-list for `.woff2` and `.woff` font uploads.
	 *
	 * @param array $mimes Allowed MIME types.
	 * @return array
	 */
	public function filter_font_mimes( $mimes ) {
		$mimes['woff2'] = 'font/woff2';
		$mimes['woff']  = 'font/woff';
		return $mimes;
	}

	/**
	 * Handle `.woff2` / `.woff` upload and register font face inside Foundry Font Library.
	 */
	public function handle_upload() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_font_upload' );

		$name     = isset( $_POST['font_name'] ) ? sanitize_text_field( wp_unslash( $_POST['font_name'] ) ) : '';
		$category = isset( $_POST['font_category'] ) ? sanitize_key( wp_unslash( $_POST['font_category'] ) ) : 'sans-serif';
		$weight   = isset( $_POST['font_weight'] ) ? preg_replace( '/[^0-9 ]/', '', sanitize_text_field( wp_unslash( $_POST['font_weight'] ) ) ) : '400';
		$style    = ( isset( $_POST['font_style'] ) && 'italic' === sanitize_key( wp_unslash( $_POST['font_style'] ) ) ) ? 'italic' : 'normal';
		$sync_gp  = ! empty( $_POST['sync_gp'] );
		$preload  = ! empty( $_POST['preload'] );

		if ( '' === $name || empty( $_FILES['font_file']['name'] ) ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'invalid', admin_url( 'admin.php?page=utilfoge-glyph' ) ) );
			exit;
		}

		$ext = strtolower( pathinfo( sanitize_file_name( (string) $_FILES['font_file']['name'] ), PATHINFO_EXTENSION ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! in_array( $ext, array( 'woff2', 'woff' ), true ) ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'bad_ext', admin_url( 'admin.php?page=utilfoge-glyph' ) ) );
			exit;
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		add_filter( 'upload_mimes', array( $this, 'filter_font_mimes' ) );
		$uploaded = wp_handle_upload(
			$_FILES['font_file'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			array(
				'test_form' => false,
				'mimes'     => array(
					'woff2' => 'font/woff2',
					'woff'  => 'font/woff',
				),
			)
		);
		remove_filter( 'upload_mimes', array( $this, 'filter_font_mimes' ) );
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		if ( ! is_array( $uploaded ) || ! empty( $uploaded['error'] ) || empty( $uploaded['url'] ) ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'upload_error', admin_url( 'admin.php?page=utilfoge-glyph' ) ) );
			exit;
		}

		// Store root-relative path for staging-to-production portability.
		$rel_url = wp_make_link_relative( (string) $uploaded['url'] );
		$slug    = sanitize_title( $name );
		$fonts   = self::get_fonts();

		if ( ! isset( $fonts[ $slug ] ) ) {
			$fonts[ $slug ] = array(
				'name'     => $name,
				'slug'     => $slug,
				'category' => in_array( $category, array( 'sans-serif', 'serif', 'monospace', 'display', 'handwriting' ), true ) ? $category : 'sans-serif',
				'source'   => 'local',
				'sync_gp'  => $sync_gp,
				'preload'  => $preload,
				'faces'    => array(),
			);
		} else {
			$fonts[ $slug ]['sync_gp'] = $sync_gp;
			$fonts[ $slug ]['preload'] = $preload;
		}

		$fonts[ $slug ]['faces'][] = array(
			'weight' => '' !== $weight ? $weight : '400',
			'style'  => $style,
			'format' => $ext,
			'url'    => $rel_url,
		);

		self::save_fonts( $fonts );
		wp_safe_redirect( add_query_arg( 'font_status', 'saved', admin_url( 'admin.php?page=utilfoge-glyph' ) ) );
		exit;
	}

	/**
	 * Handle saving per-font settings (`font_display`, `category`, `sync_gp`, `preload`).
	 */
	public function handle_save_item_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_font_save_item' );

		$slug  = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
		$fonts = self::get_fonts();
		if ( isset( $fonts[ $slug ] ) ) {
			$disp = isset( $_POST['font_display'] ) ? sanitize_key( wp_unslash( $_POST['font_display'] ) ) : '';
			$fonts[ $slug ]['font_display'] = in_array( $disp, self::ALLOWED_DISPLAYS, true ) ? $disp : '';
			$cat  = isset( $_POST['font_category'] ) ? sanitize_key( wp_unslash( $_POST['font_category'] ) ) : 'sans-serif';
			if ( in_array( $cat, array( 'sans-serif', 'serif', 'monospace', 'display', 'handwriting' ), true ) ) {
				$fonts[ $slug ]['category'] = $cat;
			}
			$fonts[ $slug ]['sync_gp'] = ! empty( $_POST['sync_gp'] );
			$fonts[ $slug ]['preload'] = ! empty( $_POST['preload'] );
			self::save_fonts( $fonts );
		}

		wp_safe_redirect( add_query_arg( 'font_status', 'saved', admin_url( 'admin.php?page=utilfoge-glyph' ) ) );
		exit;
	}

	/**
	 * Handle saving global Glyph settings (`font_display` default and `default_sync_gp`).
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_font_save_settings' );

		$disp = isset( $_POST['default_font_display'] ) ? sanitize_key( wp_unslash( $_POST['default_font_display'] ) ) : 'swap';
		if ( ! in_array( $disp, self::ALLOWED_DISPLAYS, true ) ) {
			$disp = 'swap';
		}
		update_option(
			self::SETTINGS_OPTION_KEY,
			array(
				'font_display'    => $disp,
				'default_sync_gp' => ! empty( $_POST['default_sync_gp'] ),
			),
			false
		);

		wp_safe_redirect( add_query_arg( 'font_status', 'saved', admin_url( 'admin.php?page=utilfoge-glyph&tab=settings' ) ) );
		exit;
	}

	/**
	 * Handle per-row actions (`toggle_gp`, `toggle_preload`, `delete`).
	 */
	public function handle_row_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_font_row_action' );

		$slug  = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
		$op    = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$fonts = self::get_fonts();

		if ( isset( $fonts[ $slug ] ) ) {
			if ( 'toggle_gp' === $op ) {
				$fonts[ $slug ]['sync_gp'] = empty( $fonts[ $slug ]['sync_gp'] );
			} elseif ( 'toggle_preload' === $op ) {
				$fonts[ $slug ]['preload'] = empty( $fonts[ $slug ]['preload'] );
			} elseif ( 'delete' === $op ) {
				unset( $fonts[ $slug ] );
			}
			self::save_fonts( $fonts );
		}

		wp_safe_redirect( add_query_arg( 'font_status', 'updated', admin_url( 'admin.php?page=utilfoge-glyph' ) ) );
		exit;
	}

	/**
	 * Optional bridge: import a font family already registered in WP Core Font Library (WP 6.5+ / 7.x).
	 * Does not require WP 7.1+; skipped automatically when CPT is absent.
	 */
	public function handle_import_wp_font() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_font_import_wp' );

		$family_id = isset( $_POST['family_id'] ) ? absint( wp_unslash( $_POST['family_id'] ) ) : 0;
		$post      = $family_id ? get_post( $family_id ) : null;
		if ( ! $post || 'wp_font_family' !== $post->post_type ) {
			wp_safe_redirect( add_query_arg( 'font_status', 'invalid', admin_url( 'admin.php?page=utilfoge-glyph&tab=wp_fonts' ) ) );
			exit;
		}

		$settings = json_decode( (string) $post->post_content, true );
		$name     = ! empty( $settings['name'] ) ? sanitize_text_field( (string) $settings['name'] ) : $post->post_title;
		$slug     = sanitize_title( $name );
		$faces    = array();

		$face_posts = get_posts(
			array(
				'post_type'      => 'wp_font_face',
				'post_parent'    => $family_id,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
			)
		);
		foreach ( $face_posts as $fp ) {
			$fs  = json_decode( (string) $fp->post_content, true );
			$src = isset( $fs['src'] ) ? ( is_array( $fs['src'] ) ? ( $fs['src'][0] ?? '' ) : $fs['src'] ) : '';
			if ( '' === $src ) {
				continue;
			}
			$ext     = strtolower( pathinfo( (string) wp_parse_url( $src, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			$faces[] = array(
				'weight' => isset( $fs['fontWeight'] ) ? preg_replace( '/[^0-9 ]/', '', (string) $fs['fontWeight'] ) : '400',
				'style'  => ( isset( $fs['fontStyle'] ) && 'italic' === $fs['fontStyle'] ) ? 'italic' : 'normal',
				'format' => 'woff' === $ext ? 'woff' : 'woff2',
				'url'    => wp_make_link_relative( (string) $src ),
			);
		}

		$fonts          = self::get_fonts();
		$fonts[ $slug ] = array(
			'name'     => $name,
			'slug'     => $slug,
			'category' => 'sans-serif',
			'source'   => 'wp_core',
			'sync_gp'  => true,
			'preload'  => false,
			'faces'    => $faces,
		);
		self::save_fonts( $fonts );

		wp_safe_redirect( add_query_arg( 'font_status', 'saved', admin_url( 'admin.php?page=utilfoge-glyph' ) ) );
		exit;
	}

	/**
	 * Export Font Library definitions as JSON.
	 */
	public function handle_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_font_export' );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="utilfoge-font-library.json"' );
		echo wp_json_encode( array( 'schema' => 'utilfoge-fonts/v1', 'fonts' => self::get_fonts() ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Import Font Library definitions from JSON file or pasted payload.
	 */
	public function handle_import_json() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_font_import_json' );

		$raw = '';
		if ( ! empty( $_FILES['import_file']['tmp_name'] ) && is_uploaded_file( $_FILES['import_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw = (string) file_get_contents( $_FILES['import_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		} elseif ( isset( $_POST['import_json'] ) ) {
			$raw = (string) wp_unslash( $_POST['import_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		$decoded = json_decode( $raw, true );
		$items   = ( is_array( $decoded ) && isset( $decoded['fonts'] ) && is_array( $decoded['fonts'] ) ) ? $decoded['fonts'] : ( is_array( $decoded ) ? $decoded : array() );
		$mode    = isset( $_POST['conflict_mode'] ) ? sanitize_key( wp_unslash( $_POST['conflict_mode'] ) ) : 'skip';
		$status  = 'invalid';

		if ( ! empty( $items ) ) {
			$fonts = self::get_fonts();
			foreach ( $items as $key => $item ) {
				if ( ! is_array( $item ) || empty( $item['name'] ) ) {
					continue;
				}
				$slug = sanitize_title( (string) ( $item['slug'] ?? $key ) );
				if ( isset( $fonts[ $slug ] ) && 'skip' === $mode ) {
					continue;
				}
				$fonts[ $slug ] = array(
					'name'     => sanitize_text_field( (string) $item['name'] ),
					'slug'     => $slug,
					'category' => sanitize_key( (string) ( $item['category'] ?? 'sans-serif' ) ),
					'source'   => sanitize_key( (string) ( $item['source'] ?? 'local' ) ),
					'sync_gp'  => ! empty( $item['sync_gp'] ),
					'preload'  => ! empty( $item['preload'] ),
					'faces'    => isset( $item['faces'] ) && is_array( $item['faces'] ) ? array_values( $item['faces'] ) : array(),
				);
			}
			self::save_fonts( $fonts );
			$status = 'saved';
		}

		wp_safe_redirect( add_query_arg( 'font_status', $status, admin_url( 'admin.php?page=utilfoge-glyph' ) ) );
		exit;
	}

	/**
	 * Render Foundry > Font Library `.gp-admin-page` screen.
	 */
	public function render_admin_page() {
		$has_wp_fonts = post_type_exists( 'wp_font_family' );
		$tab          = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'installed'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status       = isset( $_GET['font_status'] ) ? sanitize_key( wp_unslash( $_GET['font_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$fonts        = self::get_fonts();

		$tabs = array(
			array( 'key' => 'installed', 'label' => __( 'Installed fonts', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-glyph&tab=installed' ) ),
			array( 'key' => 'google', 'label' => __( 'Google Fonts', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-glyph&tab=google' ) ),
			array( 'key' => 'upload', 'label' => __( 'Upload font', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-glyph&tab=upload' ) ),
		);
		if ( $has_wp_fonts ) {
			$tabs[] = array( 'key' => 'wp_fonts', 'label' => __( 'WordPress fonts', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-glyph&tab=wp_fonts' ) );
		}
		$tabs[] = array( 'key' => 'settings', 'label' => __( 'Settings', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-glyph&tab=settings' ) );
		$glyph_settings = self::get_settings();
		$header_notice = array();
		if ( 'saved' === $status ) {
			$header_notice = array( 'text' => __( 'Glyph updated and synced', 'utility-for-generatepress' ), 'type' => 'ok' );
		} elseif ( 'bad_ext' === $status ) {
			$header_notice = array( 'text' => __( 'Only .woff2 and .woff files supported', 'utility-for-generatepress' ), 'type' => 'error' );
		} elseif ( 'google_error' === $status ) {
			$header_notice = array( 'text' => __( 'Could not download from Google Fonts', 'utility-for-generatepress' ), 'type' => 'error' );
		} elseif ( 'google_empty' === $status ) {
			$header_notice = array( 'text' => __( 'No matching .woff2 faces found', 'utility-for-generatepress' ), 'type' => 'warn' );
		} elseif ( 'upload_error' === $status || 'invalid' === $status ) {
			$header_notice = array( 'text' => __( 'Could not save font', 'utility-for-generatepress' ), 'type' => 'error' );
		}
		?>
		<div class="gp-admin-page">
			<?php UTILFOGE_Admin_UI::render_page_header( __( 'Glyph', 'utility-for-generatepress' ), $tabs, $tab, $header_notice ); ?>
			<main class="gp-admin-page__main">

				<?php if ( 'google' === $tab ) : ?>
					<?php
					$quick_picks = array(
						array( 'name' => 'Inter', 'cat' => 'sans-serif' ),
						array( 'name' => 'Plus Jakarta Sans', 'cat' => 'sans-serif' ),
						array( 'name' => 'DM Sans', 'cat' => 'sans-serif' ),
						array( 'name' => 'Outfit', 'cat' => 'sans-serif' ),
						array( 'name' => 'Space Grotesk', 'cat' => 'display' ),
						array( 'name' => 'Instrument Serif', 'cat' => 'serif' ),
						array( 'name' => 'Newsreader', 'cat' => 'serif' ),
						array( 'name' => 'IBM Plex Mono', 'cat' => 'monospace' ),
					);
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Glyph', 'utility-for-generatepress' ),
							'headline' => __( 'Install Google Fonts locally', 'utility-for-generatepress' ),
							'lede'     => __( 'Downloads .woff2 files directly into uploads/utilfoge-fonts/ so your site serves fonts locally with zero requests to Google.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface uf-editor-card">
							<input type="hidden" name="action" value="utilfoge_font_install_google" />
							<?php wp_nonce_field( 'utilfoge_font_install_google' ); ?>
							<div class="uf-editor-card__header">
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Download Google Font', 'utility-for-generatepress' ); ?></h2>
								<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Download & install locally', 'utility-for-generatepress' ); ?></button>
							</div>

							<div class="uf-editor-field">
								<span class="uf-editor-label"><?php esc_html_e( 'Quick picks', 'utility-for-generatepress' ); ?></span>
								<div style="display:flex;flex-wrap:wrap;gap:8px;">
									<?php foreach ( $quick_picks as $qp ) : ?>
										<button type="button" class="uf-btn-ghost" onclick="document.getElementById('uf_g_family').value='<?php echo esc_js( $qp['name'] ); ?>';document.getElementById('uf_g_cat').value='<?php echo esc_js( $qp['cat'] ); ?>';"><?php echo esc_html( $qp['name'] ); ?></button>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="uf-editor-divider"></div>

							<div class="uf-editor-row-2">
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_g_family"><?php esc_html_e( 'Search Google Fonts', 'utility-for-generatepress' ); ?></label>
									<div class="uf-font-picker">
										<input id="uf_g_family" type="text" name="google_family" class="uf-editor-input" autocomplete="off" placeholder="<?php esc_attr_e( 'Search or select a font (e.g. Inter, Plus Jakarta Sans)...', 'utility-for-generatepress' ); ?>" required />
										<div id="uf_g_picker_list" class="uf-font-picker__list" hidden></div>
									</div>
									<span class="uf-editor-hint"><?php esc_html_e( 'Pick from the live suggestions or type any exact family name from Google Fonts.', 'utility-for-generatepress' ); ?></span>
								</div>
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_g_cat"><?php esc_html_e( 'Fallback category', 'utility-for-generatepress' ); ?></label>
									<select id="uf_g_cat" name="font_category" class="uf-editor-select">
										<option value="sans-serif">Sans-serif</option>
										<option value="serif">Serif</option>
										<option value="display">Display</option>
										<option value="monospace">Monospace</option>
										<option value="handwriting">Handwriting</option>
									</select>
								</div>
							</div>
							<script>
							(function(){
								var catalog = <?php echo wp_json_encode( self::get_google_font_catalog() ); ?>;
								var input = document.getElementById('uf_g_family');
								var catSel = document.getElementById('uf_g_cat');
								var list = document.getElementById('uf_g_picker_list');
								if (!input || !list) return;
								function renderList(q) {
									var term = (q || '').trim().toLowerCase();
									var matches = catalog.filter(function(f){ return !term || f.name.toLowerCase().indexOf(term) !== -1 || f.category.indexOf(term) !== -1; }).slice(0, 20);
									if (!matches.length) { list.hidden = true; return; }
									list.innerHTML = '';
									matches.forEach(function(f){
										var btn = document.createElement('button');
										btn.type = 'button';
										btn.className = 'uf-font-picker__item';
										btn.innerHTML = '<span>' + f.name + '</span><span class="uf-font-picker__cat">' + f.category + '</span>';
										btn.addEventListener('mousedown', function(e){
											e.preventDefault();
											input.value = f.name;
											if (catSel) catSel.value = f.category;
											list.hidden = true;
										});
										list.appendChild(btn);
									});
									list.hidden = false;
								}
								input.addEventListener('focus', function(){ renderList(input.value); });
								input.addEventListener('input', function(){ renderList(input.value); });
								input.addEventListener('blur', function(){ setTimeout(function(){ list.hidden = true; }, 120); });
							})();
							</script>

							<div class="uf-editor-field" style="margin-top:14px;">
								<span class="uf-editor-label"><?php esc_html_e( 'Weights', 'utility-for-generatepress' ); ?></span>
								<div style="display:flex;flex-wrap:wrap;gap:8px;">
									<?php foreach ( array( '300', '400', '500', '600', '700', '800' ) as $w ) : ?>
										<label class="uf-weight-pill">
											<input type="checkbox" name="weights[]" value="<?php echo esc_attr( $w ); ?>" <?php checked( in_array( $w, array( '400', '500', '600', '700' ), true ) ); ?> />
											<span><?php echo esc_html( $w ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="uf-editor-row-2" style="margin-top:14px;">
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_g_subset"><?php esc_html_e( 'Character subsets', 'utility-for-generatepress' ); ?></label>
									<select id="uf_g_subset" name="subset_mode" class="uf-editor-select">
										<option value="latin"><?php esc_html_e( 'Latin only (recommended, smallest)', 'utility-for-generatepress' ); ?></option>
										<option value="latin_ext"><?php esc_html_e( 'Latin + Latin Extended', 'utility-for-generatepress' ); ?></option>
										<option value="all"><?php esc_html_e( 'All available subsets', 'utility-for-generatepress' ); ?></option>
									</select>
								</div>
								<div class="uf-editor-field" style="justify-content:flex-end;">
									<div class="uf-toggle-row" style="border-top:0;padding:8px 0;">
										<span class="uf-toggle-row__label"><?php esc_html_e( 'Include italic variants', 'utility-for-generatepress' ); ?></span>
										<input type="checkbox" id="uf_g_italic" name="include_italic" value="1" hidden style="display:none !important;" />
										<button type="button" class="gp-switch" role="switch" aria-checked="false" data-uf-switch="uf_g_italic"><span class="gp-switch__knob"></span></button>
									</div>
								</div>
							</div>

							<div class="uf-editor-divider"></div>

							<div class="uf-toggle-group">
								<div class="gp-list-row gp-list-row--first">
									<div class="gp-list-row__content">
										<div class="gp-list-row__title"><?php esc_html_e( 'Sync to GeneratePress Customizer', 'utility-for-generatepress' ); ?></div>
										<div class="gp-list-row__description"><?php esc_html_e( 'Registers this family inside Font Manager without querying Google CDN.', 'utility-for-generatepress' ); ?></div>
									</div>
									<div class="gp-switch-row">
										<input type="checkbox" id="uf_g_sync_gp" name="sync_gp" value="1" checked="checked" hidden style="display:none !important;" />
										<button type="button" class="gp-switch is-checked" role="switch" aria-checked="true" data-uf-switch="uf_g_sync_gp"><span class="gp-switch__knob"></span></button>
									</div>
								</div>
								<div class="gp-list-row">
									<div class="gp-list-row__content">
										<div class="gp-list-row__title"><?php esc_html_e( 'Preload font files', 'utility-for-generatepress' ); ?></div>
										<div class="gp-list-row__description"><?php esc_html_e( 'Adds preload links in the document head for .woff2 files.', 'utility-for-generatepress' ); ?></div>
									</div>
									<div class="gp-switch-row">
										<input type="checkbox" id="uf_g_preload" name="preload" value="1" hidden style="display:none !important;" />
										<button type="button" class="gp-switch" role="switch" aria-checked="false" data-uf-switch="uf_g_preload"><span class="gp-switch__knob"></span></button>
									</div>
								</div>
							</div>
						</form>
					</div>

				<?php elseif ( 'upload' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Glyph', 'utility-for-generatepress' ),
							'headline' => __( 'Upload self-hosted webfont files', 'utility-for-generatepress' ),
							'lede'     => __( 'Files are stored in uploads/utilfoge-fonts/ using root-relative URLs and synced directly to GeneratePress Font Manager.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="gp-surface uf-editor-card">
							<input type="hidden" name="action" value="utilfoge_font_upload" />
							<?php wp_nonce_field( 'utilfoge_font_upload' ); ?>
							<div class="uf-editor-card__header">
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Add font face', 'utility-for-generatepress' ); ?></h2>
								<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Upload font', 'utility-for-generatepress' ); ?></button>
							</div>
							<div class="uf-editor-row-2">
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_font_name"><?php esc_html_e( 'Font family name', 'utility-for-generatepress' ); ?></label>
									<input id="uf_font_name" type="text" name="font_name" class="uf-editor-input" placeholder="Plus Jakarta Sans" required />
								</div>
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_font_category"><?php esc_html_e( 'Fallback category', 'utility-for-generatepress' ); ?></label>
									<select id="uf_font_category" name="font_category" class="uf-editor-select">
										<option value="sans-serif">Sans-serif</option>
										<option value="serif">Serif</option>
										<option value="display">Display</option>
										<option value="monospace">Monospace</option>
										<option value="handwriting">Handwriting</option>
									</select>
								</div>
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_font_weight"><?php esc_html_e( 'Weight', 'utility-for-generatepress' ); ?></label>
									<input id="uf_font_weight" type="text" name="font_weight" class="uf-editor-input uf-gb-metabox__mono" value="400" placeholder="400 or 100 900" />
								</div>
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_font_style"><?php esc_html_e( 'Style', 'utility-for-generatepress' ); ?></label>
									<select id="uf_font_style" name="font_style" class="uf-editor-select">
										<option value="normal"><?php esc_html_e( 'Normal', 'utility-for-generatepress' ); ?></option>
										<option value="italic"><?php esc_html_e( 'Italic', 'utility-for-generatepress' ); ?></option>
									</select>
								</div>
							</div>
							<div class="uf-editor-field" style="margin-top:14px;">
								<label class="uf-editor-label" for="uf_font_file"><?php esc_html_e( 'Font file (.woff2 recommended, .woff supported)', 'utility-for-generatepress' ); ?></label>
								<input id="uf_font_file" type="file" name="font_file" class="uf-file-input" accept=".woff2,.woff" required />
							</div>
							<div class="uf-editor-divider"></div>
							<div class="uf-toggle-group">
								<div class="gp-list-row gp-list-row--first">
									<div class="gp-list-row__content">
										<div class="gp-list-row__title"><?php esc_html_e( 'Sync to GeneratePress Customizer', 'utility-for-generatepress' ); ?></div>
										<div class="gp-list-row__description"><?php esc_html_e( 'Registers this family inside Font Manager without querying Google CDN.', 'utility-for-generatepress' ); ?></div>
									</div>
									<div class="gp-switch-row">
										<input type="checkbox" id="uf_up_sync_gp" name="sync_gp" value="1" checked="checked" hidden style="display:none !important;" />
										<button type="button" class="gp-switch is-checked" role="switch" aria-checked="true" data-uf-switch="uf_up_sync_gp"><span class="gp-switch__knob"></span></button>
									</div>
								</div>
								<div class="gp-list-row">
									<div class="gp-list-row__content">
										<div class="gp-list-row__title"><?php esc_html_e( 'Preload font files', 'utility-for-generatepress' ); ?></div>
										<div class="gp-list-row__description"><?php esc_html_e( 'Adds preload links in the document head for .woff2 files.', 'utility-for-generatepress' ); ?></div>
									</div>
									<div class="gp-switch-row">
										<input type="checkbox" id="uf_up_preload" name="preload" value="1" hidden style="display:none !important;" />
										<button type="button" class="gp-switch" role="switch" aria-checked="false" data-uf-switch="uf_up_preload"><span class="gp-switch__knob"></span></button>
									</div>
								</div>
							</div>
						</form>
					</div>

				<?php elseif ( 'wp_fonts' === $tab && $has_wp_fonts ) : ?>
					<?php
					$wp_families = get_posts( array( 'post_type' => 'wp_font_family', 'post_status' => 'publish', 'posts_per_page' => 100 ) );
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'WordPress fonts', 'utility-for-generatepress' ),
							'headline' => __( 'Bridge core fonts into GeneratePress Customizer', 'utility-for-generatepress' ),
							'lede'     => __( 'Optional integration for WordPress installations that include Appearance > Fonts. Not required on WordPress 6.7.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface uf-editor-card">
							<?php if ( empty( $wp_families ) ) : ?>
								<p class="uf-editor-hint"><?php esc_html_e( 'No font families found in WordPress core Font Library.', 'utility-for-generatepress' ); ?></p>
							<?php elseif ( 'settings' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Glyph settings', 'utility-for-generatepress' ),
							'headline' => __( 'Configure font loading and display behavior', 'utility-for-generatepress' ),
							'lede'     => __( 'Control the default CSS font-display strategy and GeneratePress Customizer synchronization for installed fonts.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface uf-editor-card">
							<input type="hidden" name="action" value="utilfoge_font_save_settings" />
							<?php wp_nonce_field( 'utilfoge_font_save_settings' ); ?>
							<div class="uf-editor-card__header">
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Rendering defaults', 'utility-for-generatepress' ); ?></h2>
								<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save settings', 'utility-for-generatepress' ); ?></button>
							</div>
							<div class="uf-editor-row-2">
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_default_display"><?php esc_html_e( 'Default font-display', 'utility-for-generatepress' ); ?></label>
									<select id="uf_default_display" name="default_font_display" class="uf-editor-select">
										<option value="swap" <?php selected( $glyph_settings['font_display'], 'swap' ); ?>>swap (recommended, immediate fallback text)</option>
										<option value="auto" <?php selected( $glyph_settings['font_display'], 'auto' ); ?>>auto (browser default)</option>
										<option value="block" <?php selected( $glyph_settings['font_display'], 'block' ); ?>>block (short invisible period)</option>
										<option value="fallback" <?php selected( $glyph_settings['font_display'], 'fallback' ); ?>>fallback (very short block + short swap)</option>
										<option value="optional" <?php selected( $glyph_settings['font_display'], 'optional' ); ?>>optional (use only if cached/fast)</option>
									</select>
									<span class="uf-editor-hint"><?php esc_html_e( 'Applies to all fonts unless overridden per family.', 'utility-for-generatepress' ); ?></span>
								</div>
								<div class="uf-editor-field" style="justify-content:flex-end;">
									<div class="uf-toggle-row" style="border-top:0;padding:8px 0;">
										<span class="uf-toggle-row__label"><?php esc_html_e( 'Sync new fonts to GP Customizer by default', 'utility-for-generatepress' ); ?></span>
										<input type="checkbox" id="uf_def_sync_gp" name="default_sync_gp" value="1" <?php checked( $glyph_settings['default_sync_gp'] ); ?> hidden style="display:none !important;" />
										<button type="button" class="gp-switch <?php echo $glyph_settings['default_sync_gp'] ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $glyph_settings['default_sync_gp'] ? 'true' : 'false'; ?>" data-uf-switch="uf_def_sync_gp"><span class="gp-switch__knob"></span></button>
									</div>
								</div>
							</div>
						</form>
					</div>

				<?php else : ?>
								<div class="uf-gp-table-wrap">
									<table class="uf-gp-table">
										<thead><tr><th><?php esc_html_e( 'Family', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Status', 'utility-for-generatepress' ); ?></th><th></th></tr></thead>
										<tbody>
											<?php foreach ( $wp_families as $wf ) :
												$fs     = json_decode( (string) $wf->post_content, true );
												$fname  = ! empty( $fs['name'] ) ? (string) $fs['name'] : $wf->post_title;
												$synced = isset( $fonts[ sanitize_title( $fname ) ] );
												?>
												<tr>
													<td><strong><?php echo esc_html( $fname ); ?></strong></td>
													<td><span class="uf-status-pill <?php echo $synced ? 'uf-status-pill--publish' : 'uf-status-pill--warn'; ?>"><?php echo $synced ? esc_html__( 'Synced', 'utility-for-generatepress' ) : esc_html__( 'Not synced', 'utility-for-generatepress' ); ?></span></td>
													<td style="text-align:right;">
														<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
															<input type="hidden" name="action" value="utilfoge_font_import_wp" />
															<input type="hidden" name="family_id" value="<?php echo esc_attr( (string) $wf->ID ); ?>" />
															<?php wp_nonce_field( 'utilfoge_font_import_wp' ); ?>
															<button type="submit" class="uf-btn-ghost"><?php echo $synced ? esc_html__( 'Re-sync', 'utility-for-generatepress' ) : esc_html__( 'Import & sync to GP', 'utility-for-generatepress' ); ?></button>
														</form>
													</td>
												</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
								</div>
							<?php endif; ?>
						</div>
					</div>

				<?php elseif ( 'settings' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Glyph settings', 'utility-for-generatepress' ),
							'headline' => __( 'Configure font loading and display behavior', 'utility-for-generatepress' ),
							'lede'     => __( 'Control the default CSS font-display strategy and GeneratePress Customizer synchronization for installed fonts.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface uf-editor-card">
							<input type="hidden" name="action" value="utilfoge_font_save_settings" />
							<?php wp_nonce_field( 'utilfoge_font_save_settings' ); ?>
							<div class="uf-editor-card__header">
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Rendering defaults', 'utility-for-generatepress' ); ?></h2>
								<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save settings', 'utility-for-generatepress' ); ?></button>
							</div>
							<div class="uf-editor-row-2">
								<div class="uf-editor-field">
									<label class="uf-editor-label" for="uf_default_display"><?php esc_html_e( 'Default font-display', 'utility-for-generatepress' ); ?></label>
									<select id="uf_default_display" name="default_font_display" class="uf-editor-select">
										<option value="swap" <?php selected( $glyph_settings['font_display'], 'swap' ); ?>>swap (recommended, immediate fallback text)</option>
										<option value="auto" <?php selected( $glyph_settings['font_display'], 'auto' ); ?>>auto (browser default)</option>
										<option value="block" <?php selected( $glyph_settings['font_display'], 'block' ); ?>>block (short invisible period)</option>
										<option value="fallback" <?php selected( $glyph_settings['font_display'], 'fallback' ); ?>>fallback (very short block + short swap)</option>
										<option value="optional" <?php selected( $glyph_settings['font_display'], 'optional' ); ?>>optional (use only if cached/fast)</option>
									</select>
									<span class="uf-editor-hint"><?php esc_html_e( 'Applies to all fonts unless overridden per family.', 'utility-for-generatepress' ); ?></span>
								</div>
								<div class="uf-editor-field" style="justify-content:flex-end;">
									<div class="uf-toggle-row" style="border-top:0;padding:8px 0;">
										<span class="uf-toggle-row__label"><?php esc_html_e( 'Sync new fonts to GP Customizer by default', 'utility-for-generatepress' ); ?></span>
										<input type="checkbox" id="uf_def_sync_gp" name="default_sync_gp" value="1" <?php checked( $glyph_settings['default_sync_gp'] ); ?> hidden style="display:none !important;" />
										<button type="button" class="gp-switch <?php echo $glyph_settings['default_sync_gp'] ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $glyph_settings['default_sync_gp'] ? 'true' : 'false'; ?>" data-uf-switch="uf_def_sync_gp"><span class="gp-switch__knob"></span></button>
									</div>
								</div>
							</div>
						</form>
					</div>

				<?php else : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'        => __( 'Glyph', 'utility-for-generatepress' ),
							'headline'       => __( 'Local fonts synced with GeneratePress and GenerateBlocks', 'utility-for-generatepress' ),
							'lede'           => __( 'Register self-hosted fonts once and use them across the Customizer, Block Editor canvas, and frontend.', 'utility-for-generatepress' ),
							'overflow_items' => array(
								array( 'label' => __( 'Import from file...', 'utility-for-generatepress' ), 'attrs' => array( 'data-uf-open-modal' => 'uf-font-import-modal' ) ),
								array( 'label' => __( 'Export all', 'utility-for-generatepress' ), 'href' => wp_nonce_url( admin_url( 'admin-post.php?action=utilfoge_font_export' ), 'utilfoge_font_export' ) ),
							),
							'primary'        => array( 'label' => __( 'Add font', 'utility-for-generatepress' ), 'href' => admin_url( 'admin.php?page=utilfoge-glyph&tab=google' ) ),
							'split_items'    => array(
								array( 'label' => __( 'Google Fonts (local)', 'utility-for-generatepress' ), 'description' => __( 'Download .woff2 files locally with zero Google requests.', 'utility-for-generatepress' ), 'href' => admin_url( 'admin.php?page=utilfoge-glyph&tab=google' ) ),
								array( 'label' => __( 'Upload .woff2 / .woff', 'utility-for-generatepress' ), 'description' => __( 'Upload your own licensed font files.', 'utility-for-generatepress' ), 'href' => admin_url( 'admin.php?page=utilfoge-glyph&tab=upload' ) ),
							),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface" data-uf-filter-table>
							<div class="gp-table__toolbar">
								<div class="gp-filter-tabs">
									<button type="button" class="gp-filter-tabs__tab is-active" data-uf-filter-tab="all"><?php esc_html_e( 'All', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) count( $fonts ) ); ?></span></button>
								</div>
								<div class="gp-table-toolbar__controls">
									<input type="search" class="gp-search-field" placeholder="<?php esc_attr_e( 'Search', 'utility-for-generatepress' ); ?>" data-uf-search />
								</div>
							</div>

							<div class="gp-table" style="--gp-table-columns: 1.6fr 180px 120px 120px 48px; --gp-table-align: left;">
								<div class="gp-table__header">
									<span class="gp-section-label"><?php esc_html_e( 'Family', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Weights', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Source', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Customizer', 'utility-for-generatepress' ); ?></span>
									<span></span>
								</div>
								<?php $idx = 0; foreach ( $fonts as $slug => $font ) :
									$weights = array();
									foreach ( (array) ( $font['faces'] ?? array() ) as $fc ) {
										$weights[] = (string) ( $fc['weight'] ?? '400' );
									}
									$weights_label = ! empty( $weights ) ? implode( ', ', array_unique( $weights ) ) : '–';
									$synced        = ! empty( $font['sync_gp'] );
									?>
									<div class="gp-table-row <?php echo 0 === $idx ? 'gp-table-row--first' : ''; ?>" data-uf-row data-uf-tabs="all" data-uf-search-text="<?php echo esc_attr( strtolower( (string) $font['name'] ) ); ?>">
										<div>
											<div class="gp-table-row__title" style="font-family:'<?php echo esc_attr( (string) $font['name'] ); ?>',system-ui,sans-serif;"><?php echo esc_html( (string) $font['name'] ); ?></div>
											<div class="gp-table-row__meta uf-mono"><?php echo esc_html( (string) ( $font['category'] ?? 'sans-serif' ) ); ?> · <?php echo esc_html( ! empty( $font['font_display'] ) ? (string) $font['font_display'] : $glyph_settings['font_display'] ); ?><?php echo ! empty( $font['preload'] ) ? ' · preload' : ''; ?></div>
										</div>
										<div class="gp-table-row__cell uf-mono"><?php echo esc_html( $weights_label ); ?></div>
										<div class="gp-table-row__cell">
											<?php
											$src_key = $font['source'] ?? 'local';
											if ( 'google_local' === $src_key ) {
												esc_html_e( 'Google (local)', 'utility-for-generatepress' );
											} elseif ( 'wp_core' === $src_key ) {
												esc_html_e( 'WP Core', 'utility-for-generatepress' );
											} else {
												esc_html_e( 'Local', 'utility-for-generatepress' );
											}
											?>
										</div>
										<div class="gp-table-row__cell">
											<span class="uf-status-pill <?php echo $synced ? 'uf-status-pill--publish' : 'uf-status-pill--warn'; ?>"><?php echo $synced ? esc_html__( 'Synced', 'utility-for-generatepress' ) : esc_html__( 'Off', 'utility-for-generatepress' ); ?></span>
										</div>
										<div class="gp-table-row__action">
											<?php
											$font_disp = ! empty( $font['font_display'] ) ? (string) $font['font_display'] : '';
											UTILFOGE_Admin_UI::render_overflow_menu(
												array(
													array(
														'label' => __( 'Font settings', 'utility-for-generatepress' ),
														'attrs' => array(
															'data-uf-open-modal' => 'uf-font-settings-modal',
															'data-uf-font-slug'  => $slug,
															'data-uf-font-name'  => (string) $font['name'],
															'data-uf-font-cat'   => (string) ( $font['category'] ?? 'sans-serif' ),
															'data-uf-font-disp'  => $font_disp,
															'data-uf-font-sync'  => $synced ? '1' : '0',
															'data-uf-font-pre'   => ! empty( $font['preload'] ) ? '1' : '0',
														),
													),
													array( 'label' => $synced ? __( 'Disable GP sync', 'utility-for-generatepress' ) : __( 'Sync to GP Customizer', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_font_row_action', 'nonce_action' => 'utilfoge_font_row_action', 'hidden_fields' => array( 'slug' => $slug, 'op' => 'toggle_gp' ) ),
													array( 'label' => ! empty( $font['preload'] ) ? __( 'Disable preload', 'utility-for-generatepress' ) : __( 'Enable preload', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_font_row_action', 'nonce_action' => 'utilfoge_font_row_action', 'hidden_fields' => array( 'slug' => $slug, 'op' => 'toggle_preload' ) ),
													array( 'label' => __( 'Delete', 'utility-for-generatepress' ), 'destructive' => true, 'form_action' => 'utilfoge_font_row_action', 'nonce_action' => 'utilfoge_font_row_action', 'hidden_fields' => array( 'slug' => $slug, 'op' => 'delete' ) ),
												)
											);
											?>
										</div>
									</div>
									<?php ++$idx; endforeach; ?>
								<div class="gp-table-empty" data-uf-empty <?php echo ! empty( $fonts ) ? 'hidden style="display:none;"' : ''; ?>>
									<strong><?php esc_html_e( 'No local fonts added yet', 'utility-for-generatepress' ); ?></strong>
									<span><?php esc_html_e( 'Upload a .woff2 font file to sync it directly with GeneratePress Font Manager and GenerateBlocks.', 'utility-for-generatepress' ); ?></span>
								</div>
							</div>
						</div>
					</div>
					<?php
					UTILFOGE_Admin_UI::render_import_modal(
						'uf-font-import-modal',
						__( 'Import Glyph fonts', 'utility-for-generatepress' ),
						'utilfoge_font_import_json',
						'utilfoge_font_import_json',
						__( 'Upload or paste a JSON file exported from Foundry Glyph.', 'utility-for-generatepress' )
					);
					?>
					<div id="uf-font-settings-modal" class="gp-dialog-backdrop uf-dialog-backdrop" role="dialog" aria-modal="true" aria-labelledby="uf-font-settings-modal-title" data-uf-modal hidden>
						<div class="gp-dialog uf-dialog">
							<div class="gp-dialog__header">
								<h2 id="uf-font-settings-modal-title" class="gp-dialog__title"><?php esc_html_e( 'Font settings', 'utility-for-generatepress' ); ?></h2>
								<button type="button" class="gp-icon-button gp-icon-button--medium" data-uf-modal-close aria-label="<?php esc_attr_e( 'Close', 'utility-for-generatepress' ); ?>">
									<?php echo UTILFOGE_Admin_UI::icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</button>
							</div>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="uf-dialog__form">
								<input type="hidden" name="action" value="utilfoge_font_save_item" />
								<input type="hidden" name="slug" id="uf_fs_slug" value="" />
								<?php wp_nonce_field( 'utilfoge_font_save_item' ); ?>
								<div class="gp-dialog__body" style="display:flex;flex-direction:column;gap:14px;">
									<div class="uf-editor-field">
										<label class="uf-editor-label" for="uf_fs_display"><?php esc_html_e( 'font-display', 'utility-for-generatepress' ); ?></label>
										<select id="uf_fs_display" name="font_display" class="uf-editor-select">
											<option value=""><?php printf( /* translators: %s: default display */ esc_html__( 'Use default (%s)', 'utility-for-generatepress' ), esc_html( $glyph_settings['font_display'] ) ); ?></option>
											<option value="swap">swap</option>
											<option value="auto">auto</option>
											<option value="block">block</option>
											<option value="fallback">fallback</option>
											<option value="optional">optional</option>
										</select>
									</div>
									<div class="uf-editor-field">
										<label class="uf-editor-label" for="uf_fs_cat"><?php esc_html_e( 'Fallback category', 'utility-for-generatepress' ); ?></label>
										<select id="uf_fs_cat" name="font_category" class="uf-editor-select">
											<option value="sans-serif">Sans-serif</option>
											<option value="serif">Serif</option>
											<option value="display">Display</option>
											<option value="monospace">Monospace</option>
											<option value="handwriting">Handwriting</option>
										</select>
									</div>
									<label class="uf-gb-metabox__check">
										<input type="checkbox" id="uf_fs_sync" name="sync_gp" value="1" />
										<span><?php esc_html_e( 'Sync to GeneratePress Customizer Font Manager', 'utility-for-generatepress' ); ?></span>
									</label>
									<label class="uf-gb-metabox__check">
										<input type="checkbox" id="uf_fs_pre" name="preload" value="1" />
										<span><?php esc_html_e( 'Preload .woff2 in document head', 'utility-for-generatepress' ); ?></span>
									</label>
								</div>
								<div class="gp-dialog__actions">
									<button type="button" class="gp-button gp-button--medium gp-button--quiet" data-uf-modal-close><?php esc_html_e( 'Cancel', 'utility-for-generatepress' ); ?></button>
									<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save', 'utility-for-generatepress' ); ?></button>
								</div>
							</form>
						</div>
					</div>
					<script>
					document.addEventListener('click', function(e){
						var btn = e.target.closest('[data-uf-open-modal="uf-font-settings-modal"]');
						if (!btn) return;
						document.getElementById('uf-font-settings-modal-title').textContent = (btn.getAttribute('data-uf-font-name') || 'Font') + ' settings';
						document.getElementById('uf_fs_slug').value = btn.getAttribute('data-uf-font-slug') || '';
						document.getElementById('uf_fs_display').value = btn.getAttribute('data-uf-font-disp') || '';
						document.getElementById('uf_fs_cat').value = btn.getAttribute('data-uf-font-cat') || 'sans-serif';
						document.getElementById('uf_fs_sync').checked = btn.getAttribute('data-uf-font-sync') === '1';
						document.getElementById('uf_fs_pre').checked = btn.getAttribute('data-uf-font-pre') === '1';
					});
					</script>
				<?php endif; ?>
			</main>
		</div>
		<?php
	}
}
