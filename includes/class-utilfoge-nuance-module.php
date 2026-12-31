<?php
/**
 * Utilfoge Nuance Module (Exclusive Free-Stack Design System Engine & Pipeline Layer).
 *
 * Serves three core roles inside Foundry:
 * 1. Anti-Slop Pipeline Engine (`utilfoge/get-nuance-manifest`) for Claude Code,
 *    Codex, Antigravity, OpenCode, and MY-WPIDS.
 * 2. Live Design System Style Guide, Blocks Elements UI Library, and Classic Theme
 *    Templates linked to Inlay Blocks.
 * 3. Built-in Child Theme Builder (`Build -> Activate`) using WP_Filesystem with
 *    theme_mods preservation and Download .zip fallback.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Nuance_Module {

	const OPTION_KEY        = 'wpids_nuance_config';
	const COMPONENTS_OPTION = 'utilfoge_nuance_components';
	const ELEMENT_META_KEY  = '_utilfoge_blocks_element';
	const CHILD_MARKER      = '.utilfoge-child';

	/**
	 * Whether Nuance runtime should run (strictly governed by exclusive Foundry).
	 *
	 * @return bool
	 */
	public static function should_activate() {
		if ( class_exists( 'UTILFOGE_Foundry' ) ) {
			return UTILFOGE_Foundry::is_active();
		}
		return ! defined( 'GENERATEBLOCKS_PRO_VERSION' ) && ! defined( 'GP_PREMIUM_VERSION' );
	}

	/**
	 * Default starter Nuance constitution + canonical Design System tokens & classes.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'colors'          => array(
				'--accent'     => '#2563eb',
				'--contrast'   => '#111827',
				'--contrast-2' => '#374151',
				'--contrast-3' => '#6b7280',
				'--base'       => '#f9fafb',
				'--base-2'     => '#f3f4f6',
				'--base-3'     => '#ffffff',
				'--border'     => '#e5e7eb',
				'--success'    => '#15803d',
				'--warning'    => '#b45309',
				'--danger'     => '#b91c1c',
			),
			'typography'      => array(
				'--font-sans'    => 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
				'--font-heading' => 'var(--font-sans)',
				'--fs-h1'        => 'clamp(2.25rem, 1.8rem + 2.2vw, 3.75rem)',
				'--fs-h2'        => 'clamp(1.75rem, 1.4rem + 1.5vw, 2.75rem)',
				'--fs-h3'        => 'clamp(1.375rem, 1.15rem + 0.9vw, 1.875rem)',
				'--fs-h4'        => 'clamp(1.125rem, 1.05rem + 0.4vw, 1.375rem)',
				'--fs-h5'        => '1rem',
				'--fs-h6'        => '0.875rem',
				'--fs-lead'      => 'clamp(1.125rem, 1.05rem + 0.35vw, 1.25rem)',
				'--fs-body'      => 'clamp(1rem, 0.96rem + 0.2vw, 1.0625rem)',
				'--fs-sm'        => '0.875rem',
			),
			'spacing'         => array(
				'--space-xs'      => '0.5rem',
				'--space-sm'      => '1rem',
				'--space-md'      => '1.5rem',
				'--space-lg'      => '2.5rem',
				'--space-xl'      => '4rem',
				'--section-pad-y' => 'clamp(3.5rem, 2.5rem + 4vw, 6.5rem)',
				'--container-max' => '1200px',
				'--container-pad' => '1.5rem',
				'--radius-sm'     => '6px',
				'--radius-md'     => '12px',
				'--radius-lg'     => '18px',
				'--radius-pill'   => '999px',
				'--shadow-sm'     => '0 1px 2px rgba(15, 23, 42, 0.06)',
				'--shadow-md'     => '0 8px 24px rgba(15, 23, 42, 0.08)',
			),
			'global_styles'   => array(
				'.section'             => 'padding-block: var(--section-pad-y);',
				'.container'           => 'width: min(100% - (var(--container-pad) * 2), var(--container-max)); margin-inline: auto;',
				'.wpids-btn-primary'   => 'display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.75rem 1.35rem; border-radius: var(--radius-md); border: 1px solid transparent; background: var(--accent); color: #ffffff; font-weight: 600; font-size: var(--fs-sm); line-height: 1.2; text-decoration: none; cursor: pointer;',
				'.wpids-btn-secondary' => 'display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.75rem 1.35rem; border-radius: var(--radius-md); border: 1px solid var(--border); background: var(--base-2); color: var(--contrast); font-weight: 600; font-size: var(--fs-sm); line-height: 1.2; text-decoration: none; cursor: pointer;',
				'.wpids-btn-ghost'     => 'display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem; padding: 0.75rem 1.35rem; border-radius: var(--radius-md); border: 1px solid var(--border); background: transparent; color: var(--contrast); font-weight: 600; font-size: var(--fs-sm); line-height: 1.2; text-decoration: none; cursor: pointer;',
				'.wpids-btn-link'      => 'display: inline-flex; align-items: center; gap: 0.35rem; padding: 0; border: 0; background: transparent; color: var(--accent); font-weight: 600; font-size: var(--fs-sm); text-decoration: underline; text-underline-offset: 3px; cursor: pointer;',
				'.wpids-btn-sm'        => 'padding: 0.5rem 0.95rem; font-size: 0.8125rem;',
				'.wpids-btn-lg'        => 'padding: 0.95rem 1.75rem; font-size: 1rem;',
				'.wpids-badge'         => 'display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.25rem 0.75rem; border-radius: var(--radius-pill); background: var(--base-2); color: var(--contrast-2); font-size: 0.75rem; font-weight: 600; line-height: 1.2;',
				'.wpids-badge-accent'  => 'display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.25rem 0.75rem; border-radius: var(--radius-pill); background: color-mix(in srgb, var(--accent) 12%, transparent); color: var(--accent); font-size: 0.75rem; font-weight: 600; line-height: 1.2;',
				'.wpids-alert'         => 'padding: 0.9rem 1.1rem; border-radius: var(--radius-md); border: 1px solid var(--border); background: var(--base); color: var(--contrast); font-size: var(--fs-sm); line-height: 1.5;',
				'.wpids-alert-success' => 'border-color: color-mix(in srgb, var(--success) 30%, transparent); background: color-mix(in srgb, var(--success) 8%, var(--base-3)); color: var(--success);',
				'.wpids-alert-warning' => 'border-color: color-mix(in srgb, var(--warning) 30%, transparent); background: color-mix(in srgb, var(--warning) 8%, var(--base-3)); color: var(--warning);',
				'.wpids-alert-danger'  => 'border-color: color-mix(in srgb, var(--danger) 30%, transparent); background: color-mix(in srgb, var(--danger) 8%, var(--base-3)); color: var(--danger);',
				'.wpids-field-label'   => 'display: block; margin-bottom: 0.35rem; font-size: var(--fs-sm); font-weight: 600; color: var(--contrast);',
				'.wpids-input'         => 'width: 100%; padding: 0.65rem 0.85rem; border: 1px solid var(--border); border-radius: var(--radius-sm); background: var(--base-3); color: var(--contrast); font-family: inherit; font-size: var(--fs-sm); line-height: 1.4;',
				'.wpids-textarea'      => 'width: 100%; min-height: 96px; padding: 0.65rem 0.85rem; border: 1px solid var(--border); border-radius: var(--radius-sm); background: var(--base-3); color: var(--contrast); font-family: inherit; font-size: var(--fs-sm); line-height: 1.5; resize: vertical;',
				'.wpids-table'         => 'width: 100%; border-collapse: collapse; font-size: var(--fs-sm); text-align: left;',
				'.wpids-card'          => 'background: var(--base-3); border: 1px solid var(--border); border-radius: var(--radius-md); padding: var(--space-md); box-shadow: var(--shadow-sm);',
				'.wpids-accordion'     => 'border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--base-3); padding: 1rem 1.25rem;',
				'.wpids-grid-2'        => 'display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: var(--space-md);',
				'.wpids-grid-3'        => 'display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--space-md);',
				'.wpids-grid-4'        => 'display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-md);',
				'.wpids-nav'           => 'display: flex; align-items: center; justify-content: space-between; gap: var(--space-md); padding: 1rem 1.5rem; background: var(--base-3); border: 1px solid var(--border); border-radius: var(--radius-md);',
				'.wpids-footer'        => 'padding: var(--space-lg) var(--space-md); background: var(--base); border: 1px solid var(--border); border-radius: var(--radius-md); color: var(--contrast-2);',
			),
			'anti_slop_rules' => array(
				'Class-first authoring: apply Lexicon/Nuance utility classes before inline block styles.',
				'Token discipline: reference var(--accent), var(--contrast), var(--base-*), and fluid clamp() tokens instead of raw hardcoded hex or px values.',
				'Root-relative internal URLs: never hardcode primary domains inside href, src, or CSS url().',
				'Semantic hierarchy: exactly one H1 per page, ordered H2-H6 structure, explicit accessible button/link labels.',
				'Clean layout rhythm: maintain consistent container width, section vertical padding, and WCAG AA contrast ratios.',
				'Navigation resilience: use semantic CSS classes on menu items instead of positional :nth-child() selectors.',
				'Zero fake placeholders: write domain-specific copy or clearly marked brief fields instead of generic lorem ipsum.',
			),
			'nuance_hash'     => '',
			'updated_at'      => '',
		);
	}

	/**
	 * Guard against recursive option sync between Nuance and GeneratePress.
	 *
	 * @var bool
	 */
	private static $syncing_gp = false;

	/**
	 * Check whether a string is a valid solid CSS color value safe for GP global_colors.
	 *
	 * @param string $value Raw value.
	 * @return bool
	 */
	private static function is_valid_color_value( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return false;
		}
		return (bool) preg_match( '/^(#[0-9a-fA-F]{3,8}|rgba?\([^)]+\)|hsla?\([^)]+\))$/i', $value );
	}

	/**
	 * Load current Nuance config merged with defaults and live GeneratePress theme colors.
	 *
	 * @return array
	 */
	public static function get_config() {
		$saved    = get_option( self::OPTION_KEY, null );
		$is_fresh = ! is_array( $saved ) || empty( $saved );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = self::get_defaults();
		$config   = array_merge( $defaults, $saved );

		// Preserve user-saved typography & spacing values while filling newly added canonical tokens.
		if ( ! $is_fresh ) {
			if ( isset( $saved['typography'] ) && is_array( $saved['typography'] ) ) {
				$config['typography'] = array_merge( $defaults['typography'], $saved['typography'] );
			}
			if ( isset( $saved['spacing'] ) && is_array( $saved['spacing'] ) ) {
				$config['spacing'] = array_merge( $defaults['spacing'], $saved['spacing'] );
			}
		}

		// Pull live GeneratePress global_colors so Nuance stays connected to the active theme.
		$gp_settings = get_option( 'generate_settings', array() );
		if ( is_array( $gp_settings ) && ! empty( $gp_settings['global_colors'] ) && is_array( $gp_settings['global_colors'] ) ) {
			$colors = isset( $config['colors'] ) && is_array( $config['colors'] ) ? $config['colors'] : array();
			if ( $is_fresh ) {
				$colors = array();
			}
			foreach ( $gp_settings['global_colors'] as $entry ) {
				$slug  = isset( $entry['slug'] ) ? sanitize_key( (string) $entry['slug'] ) : '';
				$color = isset( $entry['color'] ) ? trim( (string) $entry['color'] ) : '';
				if ( '' === $slug || ! self::is_valid_color_value( $color ) ) {
					continue;
				}
				$token = '--' . $slug;
				if ( $is_fresh || ! isset( $colors[ $token ] ) ) {
					$colors[ $token ] = $color;
				}
			}
			if ( ! empty( $colors ) ) {
				$config['colors'] = $colors;
			}
		}

		// Sync active Cadence fluid typography scale into Nuance --fs-* tokens.
		if ( class_exists( 'UTILFOGE_Typography' ) && method_exists( 'UTILFOGE_Typography', 'get_fluid_scale_snapshot' ) ) {
			$cadence = UTILFOGE_Typography::get_fluid_scale_snapshot();
			if ( ! empty( $cadence['enabled'] ) && ! empty( $cadence['fs_map'] ) && is_array( $cadence['fs_map'] ) ) {
				$typo = isset( $config['typography'] ) && is_array( $config['typography'] ) ? $config['typography'] : array();
				foreach ( $cadence['fs_map'] as $tok => $val ) {
					$typo[ $tok ] = $val;
				}
				$config['typography'] = $typo;
			}
		}

		return $config;
	}

	/**
	 * Collect read-safe live data from independent Utility modules (Chroma, Luster, Cadence, Dusk, Glyph).
	 * Returns clean fallbacks whenever any optional module is disabled.
	 *
	 * @return array
	 */
	public static function get_utility_bridge_data() {
		$cfg = self::get_config();

		// 1. Chroma (expanded color scales & harmonies).
		$chroma_ramps = array();
		$expanded     = get_option( 'utilfoge_expanded_colors', array() );
		if ( is_array( $expanded ) ) {
			foreach ( $expanded as $set ) {
				if ( ! is_array( $set ) || empty( $set['slug'] ) || empty( $set['hex'] ) ) {
					continue;
				}
				$shades    = array();
				$harmonies = array();
				if ( ! empty( $set['variables'] ) && is_array( $set['variables'] ) ) {
					foreach ( $set['variables'] as $var => $val ) {
						$vkey = (string) $var;
						if ( preg_match( '/-(10|20|30|40|50|60|70|80|90)$/', $vkey ) ) {
							$shades[ $vkey ] = (string) $val;
						} elseif ( preg_match( '/-(comp|tri-[ab]|ana-[ab]|sc-[ab])$/', $vkey ) ) {
							$harmonies[ $vkey ] = (string) $val;
						}
					}
				}
				$chroma_ramps[] = array(
					'slug'      => sanitize_key( (string) $set['slug'] ),
					'name'      => sanitize_text_field( (string) ( $set['name'] ?? $set['slug'] ) ),
					'base'      => (string) $set['hex'],
					'shades'    => $shades,
					'harmonies' => $harmonies,
				);
			}
		}

		// 2. Luster (theme.json gradient variables & utility classes).
		$luster_gradients = array();
		$saved_grads      = get_option( 'utilfoge_gradient_variables', array() );
		if ( is_array( $saved_grads ) ) {
			foreach ( $saved_grads as $g ) {
				if ( ! is_array( $g ) || empty( $g['slug'] ) || empty( $g['stops'] ) ) {
					continue;
				}
				$css_val = class_exists( 'UTILFOGE_Gradient_Module' )
					? UTILFOGE_Gradient_Module::build_gradient_css( $g )
					: '';
				if ( '' === $css_val ) {
					continue;
				}
				$slug = sanitize_key( (string) $g['slug'] );
				$luster_gradients[] = array(
					'slug'        => $slug,
					'name'        => sanitize_text_field( (string) ( $g['name'] ?? $slug ) ),
					'cssVar'      => '--wp--preset--gradient-' . '-' . $slug,
					'value'       => $css_val,
					'textClass'   => '.has-' . $slug . '-gradient-text',
					'borderClass' => '.has-' . $slug . '-gradient-border',
				);
			}
		}

		// 3. Cadence (fluid modular typography scale).
		$cadence = array(
			'enabled'    => false,
			'base_size'  => 16,
			'ratio'      => 1.25,
			'ratio_name' => 'Default',
			'steps'      => array(),
			'fs_map'     => array(),
		);
		if ( class_exists( 'UTILFOGE_Typography' ) && method_exists( 'UTILFOGE_Typography', 'get_fluid_scale_snapshot' ) ) {
			$cadence = UTILFOGE_Typography::get_fluid_scale_snapshot();
		}

		// 4. Dusk (dark mode color pairs).
		$dusk = array(
			'enabled'      => false,
			'default_mode' => 'light',
			'vars'         => array(),
		);
		if ( class_exists( 'UTILFOGE_Dark_Mode' ) && method_exists( 'UTILFOGE_Dark_Mode', 'get_dark_color_map' ) ) {
			$dusk = UTILFOGE_Dark_Mode::get_dark_color_map( $cfg['colors'] );
		} elseif ( class_exists( 'UTILFOGE_Color_Math' ) && ! empty( $cfg['colors'] ) ) {
			foreach ( $cfg['colors'] as $tok => $val ) {
				$d = UTILFOGE_Color_Math::dark_counterpart( (string) $val );
				if ( is_string( $d ) && '' !== $d ) {
					$dusk['vars'][ $tok ] = $d;
				}
			}
		}

		// 5. Glyph (local webfont library).
		$glyph_fonts = array();
		$glyph_css   = '';
		if ( class_exists( 'UTILFOGE_Font_Library' ) ) {
			if ( method_exists( 'UTILFOGE_Font_Library', 'get_fonts' ) ) {
				$raw_fonts = UTILFOGE_Font_Library::get_fonts();
				if ( is_array( $raw_fonts ) ) {
					foreach ( $raw_fonts as $f ) {
						if ( ! is_array( $f ) || empty( $f['family'] ) ) {
							continue;
						}
						$glyph_fonts[] = array(
							'family'   => sanitize_text_field( (string) $f['family'] ),
							'category' => sanitize_text_field( (string) ( $f['category'] ?? 'sans-serif' ) ),
							'weights'  => isset( $f['weights'] ) && is_array( $f['weights'] ) ? array_values( $f['weights'] ) : array(),
							'sync_gp'  => ! empty( $f['sync_gp'] ),
						);
					}
				}
			}
			if ( method_exists( 'UTILFOGE_Font_Library', 'build_font_face_css' ) ) {
				$glyph_css = (string) UTILFOGE_Font_Library::build_font_face_css();
			}
		}

		return array(
			'chroma'  => array(
				'active' => ! empty( $chroma_ramps ),
				'ramps'  => $chroma_ramps,
			),
			'luster'  => array(
				'active'    => ! empty( $luster_gradients ),
				'gradients' => $luster_gradients,
			),
			'cadence' => $cadence,
			'dusk'    => $dusk,
			'glyph'   => array(
				'active' => ! empty( $glyph_fonts ),
				'fonts'  => $glyph_fonts,
				'css'    => $glyph_css,
			),
		);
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
	 * Persist Nuance config, update its hash, and optionally sync color tokens into GeneratePress.
	 *
	 * @param array $incoming Incoming partial or full config.
	 * @param bool  $sync_gp  Whether to mirror color tokens to `generate_settings['global_colors']`.
	 * @return array Saved config.
	 */
	public static function save_config( $incoming, $sync_gp = true ) {
		$current = self::get_config();
		$rules   = $current['anti_slop_rules'];
		if ( isset( $incoming['anti_slop_rules'] ) && is_array( $incoming['anti_slop_rules'] ) ) {
			$rules = array_values(
				array_filter(
					array_map(
						static function ( $line ) {
							return trim( sanitize_text_field( (string) $line ) );
						},
						$incoming['anti_slop_rules']
					)
				)
			);
		}

		$next = array(
			'colors'          => self::sanitize_kv_map( $incoming['colors'] ?? $current['colors'], true ),
			'typography'      => self::sanitize_kv_map( $incoming['typography'] ?? $current['typography'], true ),
			'spacing'         => self::sanitize_kv_map( $incoming['spacing'] ?? $current['spacing'], true ),
			'global_styles'   => self::sanitize_kv_map( $incoming['global_styles'] ?? $current['global_styles'], false ),
			'anti_slop_rules' => $rules,
			'updated_at'      => gmdate( 'c' ),
		);
		$next['nuance_hash'] = self::compute_hash( $next );
		update_option( self::OPTION_KEY, $next, false );

		if ( $sync_gp ) {
			self::sync_colors_to_gp_settings( $next['colors'] );
		}

		return $next;
	}

	/**
	 * Push Nuance color tokens into GeneratePress `generate_settings['global_colors']`.
	 *
	 * @param array $colors Map of `--slug => color_value`.
	 * @return int Number of updated/added GP global colors.
	 */
	public static function sync_colors_to_gp_settings( $colors ) {
		if ( self::$syncing_gp || ! is_array( $colors ) || empty( $colors ) ) {
			return 0;
		}
		self::$syncing_gp = true;

		$gp_settings = get_option( 'generate_settings', array() );
		if ( ! is_array( $gp_settings ) ) {
			$gp_settings = array();
		}
		$gp_colors = isset( $gp_settings['global_colors'] ) && is_array( $gp_settings['global_colors'] )
			? $gp_settings['global_colors']
			: array();

		$slug_index = array();
		foreach ( $gp_colors as $idx => $entry ) {
			$s = isset( $entry['slug'] ) ? sanitize_key( (string) $entry['slug'] ) : '';
			if ( '' !== $s ) {
				$slug_index[ $s ] = $idx;
			}
		}

		$changed = 0;
		foreach ( $colors as $token => $val ) {
			$val = trim( (string) $val );
			if ( ! self::is_valid_color_value( $val ) ) {
				continue;
			}
			$slug = sanitize_key( ltrim( (string) $token, '-' ) );
			if ( '' === $slug ) {
				continue;
			}
			if ( isset( $slug_index[ $slug ] ) ) {
				$i = $slug_index[ $slug ];
				if ( ( $gp_colors[ $i ]['color'] ?? '' ) !== $val ) {
					$gp_colors[ $i ]['color'] = $val;
					$changed++;
				}
			} else {
				$gp_colors[] = array(
					'name'  => ucwords( str_replace( '-', ' ', $slug ) ),
					'slug'  => $slug,
					'color' => $val,
				);
				$slug_index[ $slug ] = count( $gp_colors ) - 1;
				$changed++;
			}
		}

		if ( $changed > 0 ) {
			$gp_settings['global_colors'] = array_values( $gp_colors );
			update_option( 'generate_settings', $gp_settings );
			delete_option( 'generate_dynamic_css_output' );
			delete_option( 'generate_dynamic_css_cached_version' );
		}

		self::$syncing_gp = false;
		return $changed;
	}

	/**
	 * Mirror GeneratePress Customizer `global_colors` changes back into Nuance color tokens.
	 *
	 * @param mixed $old_value Previous `generate_settings` option value.
	 * @param mixed $new_value New `generate_settings` option value.
	 */
	public function sync_from_gp_settings( $old_value, $new_value ) {
		if ( self::$syncing_gp || ! is_array( $new_value ) || empty( $new_value['global_colors'] ) || ! is_array( $new_value['global_colors'] ) ) {
			return;
		}
		self::$syncing_gp = true;

		$current = self::get_config();
		$colors  = isset( $current['colors'] ) && is_array( $current['colors'] ) ? $current['colors'] : array();
		$changed = 0;

		foreach ( $new_value['global_colors'] as $entry ) {
			$slug  = isset( $entry['slug'] ) ? sanitize_key( (string) $entry['slug'] ) : '';
			$color = isset( $entry['color'] ) ? trim( (string) $entry['color'] ) : '';
			if ( '' === $slug || ! self::is_valid_color_value( $color ) ) {
				continue;
			}
			$token = '--' . $slug;
			if ( ( $colors[ $token ] ?? '' ) !== $color ) {
				$colors[ $token ] = $color;
				$changed++;
			}
		}

		if ( $changed > 0 ) {
			$current['colors'] = $colors;
			self::save_config( $current, false );
		}

		self::$syncing_gp = false;
	}

	/**
	 * Hide the WordPress Admin Bar on frontend preview requests inside Nuance Workbench iframes.
	 *
	 * @param bool $show Whether to display the admin bar.
	 * @return bool
	 */
	public function maybe_hide_admin_bar_in_preview( $show ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_admin() && ( ( isset( $_GET['utilfoge_preview'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['utilfoge_preview'] ) ) ) || isset( $_GET['utilfoge_tpl_preview'] ) ) ) {
			return false;
		}
		return $show;
	}

	/**
	 * Compile a native GenerateBlocks v2 class-first Blocks Element using UTILFOGE_GB_Block_Compiler.
	 *
	 * @param array  $nodes Nodes array.
	 * @param string $seed  Seed prefix.
	 * @return string
	 */
	private static function compile_gb_blocks( $nodes, $seed ) {
		if ( class_exists( 'UTILFOGE_GB_Block_Compiler' ) ) {
			return UTILFOGE_GB_Block_Compiler::compile( $nodes, $seed );
		}
		return '';
	}

	/**
	 * Default class-first GenerateBlocks v2 Blocks Elements UI library.
	 *
	 * @return array<int, array>
	 */
	public static function get_default_components() {
		return array(
			array(
				'slug'        => 'header',
				'label'       => 'Header',
				'category'    => 'Layout',
				'description' => 'Responsive site header bar using GenerateBlocks v2 and .wpids-nav.',
				'blocks'      => self::compile_gb_blocks(
					array(
						array(
							'type'     => 'element',
							'tag'      => 'header',
							'classes'  => array( 'wpids-nav' ),
							'children' => array(
								array(
									'type'    => 'text',
									'tag'     => 'a',
									'content' => 'Brand Name',
									'htmlAttrs' => array( 'href' => '/' ),
								),
								array(
									'type'     => 'element',
									'tag'      => 'nav',
									'htmlAttrs' => array( 'aria-label' => 'Primary' ),
									'children' => array(
										array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-link' ), 'content' => 'Services', 'htmlAttrs' => array( 'href' => '/services/' ) ),
										array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-link' ), 'content' => 'About', 'htmlAttrs' => array( 'href' => '/about/' ) ),
									),
								),
								array(
									'type'      => 'text',
									'tag'       => 'a',
									'classes'   => array( 'wpids-btn-primary', 'wpids-btn-sm' ),
									'content'   => 'Get Started',
									'htmlAttrs' => array( 'href' => '/contact/' ),
								),
							),
						),
					),
					'uf-header'
				),
			),
			array(
				'slug'        => 'footer',
				'label'       => 'Footer',
				'category'    => 'Layout',
				'description' => 'Clean 3-column classic footer using GenerateBlocks v2 and .wpids-footer.',
				'blocks'      => self::compile_gb_blocks(
					array(
						array(
							'type'     => 'element',
							'tag'      => 'footer',
							'classes'  => array( 'wpids-footer' ),
							'children' => array(
								array(
									'type'     => 'element',
									'tag'      => 'div',
									'classes'  => array( 'container', 'wpids-grid-3' ),
									'children' => array(
										array(
											'type'     => 'element',
											'tag'      => 'div',
											'children' => array(
												array( 'type' => 'text', 'tag' => 'h3', 'content' => 'Brand Name' ),
												array( 'type' => 'text', 'tag' => 'p', 'content' => 'Short positioning statement for your audience.' ),
											),
										),
										array(
											'type'     => 'element',
											'tag'      => 'div',
											'children' => array(
												array( 'type' => 'text', 'tag' => 'h3', 'content' => 'Links' ),
												array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-link' ), 'content' => 'About Us', 'htmlAttrs' => array( 'href' => '/about/' ) ),
											),
										),
										array(
											'type'     => 'element',
											'tag'      => 'div',
											'children' => array(
												array( 'type' => 'text', 'tag' => 'h3', 'content' => 'Contact' ),
												array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-link' ), 'content' => 'Start a conversation', 'htmlAttrs' => array( 'href' => '/contact/' ) ),
											),
										),
									),
								),
							),
						),
					),
					'uf-footer'
				),
			),
			array(
				'slug'        => 'hero',
				'label'       => 'Hero',
				'category'    => 'Section',
				'description' => 'Class-first hero built with GenerateBlocks v2, badge, H1, lead, and dual CTAs.',
				'blocks'      => self::compile_gb_blocks(
					array(
						array(
							'type'     => 'element',
							'tag'      => 'section',
							'classes'  => array( 'section' ),
							'children' => array(
								array(
									'type'     => 'element',
									'tag'      => 'div',
									'classes'  => array( 'container' ),
									'children' => array(
										array( 'type' => 'text', 'tag' => 'span', 'classes' => array( 'wpids-badge-accent' ), 'content' => 'New Release' ),
										array( 'type' => 'text', 'tag' => 'h1', 'content' => 'Build fast, class-first WordPress sites' ),
										array( 'type' => 'text', 'tag' => 'p', 'content' => 'Deliver sharp typography, accessible contrast, and reusable sections using shared Design System tokens.' ),
										array(
											'type'     => 'element',
											'tag'      => 'div',
											'children' => array(
												array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-primary' ), 'content' => 'Start Building', 'htmlAttrs' => array( 'href' => '/contact/' ) ),
												array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-ghost' ), 'content' => 'Explore Docs', 'htmlAttrs' => array( 'href' => '/docs/' ) ),
											),
										),
									),
								),
							),
						),
					),
					'uf-hero'
				),
			),
			array(
				'slug'        => 'button',
				'label'       => 'Button',
				'category'    => 'Element',
				'description' => 'Primary and ghost button pair built with GenerateBlocks v2 Text blocks.',
				'blocks'      => self::compile_gb_blocks(
					array(
						array(
							'type'     => 'element',
							'tag'      => 'div',
							'children' => array(
								array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-primary' ), 'content' => 'Primary Action', 'htmlAttrs' => array( 'href' => '/contact/' ) ),
								array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-ghost' ), 'content' => 'Secondary Action', 'htmlAttrs' => array( 'href' => '/services/' ) ),
							),
						),
					),
					'uf-button'
				),
			),
			array(
				'slug'        => 'card',
				'label'       => 'Card',
				'category'    => 'Element',
				'description' => 'Reusable bordered content card built with GenerateBlocks v2 and .wpids-card.',
				'blocks'      => self::compile_gb_blocks(
					array(
						array(
							'type'     => 'element',
							'tag'      => 'article',
							'classes'  => array( 'wpids-card' ),
							'children' => array(
								array( 'type' => 'text', 'tag' => 'h3', 'content' => 'Card Title' ),
								array( 'type' => 'text', 'tag' => 'p', 'content' => 'Concise supporting description highlighting a single core benefit or deliverable.' ),
								array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-ghost', 'wpids-btn-sm' ), 'content' => 'Learn more', 'htmlAttrs' => array( 'href' => '/services/' ) ),
							),
						),
					),
					'uf-card'
				),
			),
			array(
				'slug'        => 'feature-grid',
				'label'       => 'Feature Grid',
				'category'    => 'Section',
				'description' => 'Responsive 3-column feature grid using GenerateBlocks v2 and .wpids-grid-3.',
				'blocks'      => self::compile_gb_blocks(
					array(
						array(
							'type'     => 'element',
							'tag'      => 'section',
							'classes'  => array( 'section' ),
							'children' => array(
								array(
									'type'     => 'element',
									'tag'      => 'div',
									'classes'  => array( 'container' ),
									'children' => array(
										array( 'type' => 'text', 'tag' => 'h2', 'content' => 'Core Capabilities' ),
										array(
											'type'     => 'element',
											'tag'      => 'div',
											'classes'  => array( 'wpids-grid-3' ),
											'children' => array(
												array(
													'type'     => 'element',
													'tag'      => 'div',
													'classes'  => array( 'wpids-card' ),
													'children' => array(
														array( 'type' => 'text', 'tag' => 'h3', 'content' => 'Consistent Tokens' ),
														array( 'type' => 'text', 'tag' => 'p', 'content' => 'Keep colors, typography, and spacing unified across every page.' ),
													),
												),
												array(
													'type'     => 'element',
													'tag'      => 'div',
													'classes'  => array( 'wpids-card' ),
													'children' => array(
														array( 'type' => 'text', 'tag' => 'h3', 'content' => 'Lean Output' ),
														array( 'type' => 'text', 'tag' => 'p', 'content' => 'Ship semantic markup with minimal DOM depth and fast rendering.' ),
													),
												),
												array(
													'type'     => 'element',
													'tag'      => 'div',
													'classes'  => array( 'wpids-card' ),
													'children' => array(
														array( 'type' => 'text', 'tag' => 'h3', 'content' => 'AI Ready' ),
														array( 'type' => 'text', 'tag' => 'p', 'content' => 'Expose exact rules and classes via the Nuance manifest.' ),
													),
												),
											),
										),
									),
								),
							),
						),
					),
					'uf-grid'
				),
			),
			array(
				'slug'        => 'pricing',
				'label'       => 'Pricing',
				'category'    => 'Section',
				'description' => '3-tier pricing comparison grid using GenerateBlocks v2 and .wpids-grid-3.',
				'blocks'      => self::compile_gb_blocks(
					array(
						array(
							'type'     => 'element',
							'tag'      => 'section',
							'classes'  => array( 'section' ),
							'children' => array(
								array(
									'type'     => 'element',
									'tag'      => 'div',
									'classes'  => array( 'container', 'wpids-grid-3' ),
									'children' => array(
										array(
											'type'     => 'element',
											'tag'      => 'div',
											'classes'  => array( 'wpids-card' ),
											'children' => array(
												array( 'type' => 'text', 'tag' => 'span', 'classes' => array( 'wpids-badge' ), 'content' => 'Starter' ),
												array( 'type' => 'text', 'tag' => 'h3', 'content' => '$29/mo' ),
												array( 'type' => 'text', 'tag' => 'p', 'content' => 'Essential setup for focused single-site launches.' ),
												array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-ghost', 'wpids-btn-sm' ), 'content' => 'Choose Starter', 'htmlAttrs' => array( 'href' => '/contact/' ) ),
											),
										),
										array(
											'type'     => 'element',
											'tag'      => 'div',
											'classes'  => array( 'wpids-card' ),
											'children' => array(
												array( 'type' => 'text', 'tag' => 'span', 'classes' => array( 'wpids-badge-accent' ), 'content' => 'Growth' ),
												array( 'type' => 'text', 'tag' => 'h3', 'content' => '$79/mo' ),
												array( 'type' => 'text', 'tag' => 'p', 'content' => 'Full workflow suite for scaling content teams.' ),
												array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-primary', 'wpids-btn-sm' ), 'content' => 'Choose Growth', 'htmlAttrs' => array( 'href' => '/contact/' ) ),
											),
										),
										array(
											'type'     => 'element',
											'tag'      => 'div',
											'classes'  => array( 'wpids-card' ),
											'children' => array(
												array( 'type' => 'text', 'tag' => 'span', 'classes' => array( 'wpids-badge' ), 'content' => 'Studio' ),
												array( 'type' => 'text', 'tag' => 'h3', 'content' => '$149/mo' ),
												array( 'type' => 'text', 'tag' => 'p', 'content' => 'Multi-site governance and priority support.' ),
												array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-ghost', 'wpids-btn-sm' ), 'content' => 'Choose Studio', 'htmlAttrs' => array( 'href' => '/contact/' ) ),
											),
										),
									),
								),
							),
						),
					),
					'uf-pricing'
				),
			),
			array(
				'slug'        => 'cta',
				'label'       => 'CTA',
				'category'    => 'Section',
				'description' => 'Focused call-to-action banner using GenerateBlocks v2 and .wpids-card.',
				'blocks'      => self::compile_gb_blocks(
					array(
						array(
							'type'     => 'element',
							'tag'      => 'section',
							'classes'  => array( 'section' ),
							'children' => array(
								array(
									'type'     => 'element',
									'tag'      => 'div',
									'classes'  => array( 'container', 'wpids-card' ),
									'children' => array(
										array( 'type' => 'text', 'tag' => 'h2', 'content' => 'Ready to launch your next page?' ),
										array( 'type' => 'text', 'tag' => 'p', 'content' => 'Start from clean, token-backed components and ship with confidence.' ),
										array( 'type' => 'text', 'tag' => 'a', 'classes' => array( 'wpids-btn-primary' ), 'content' => 'Get Started', 'htmlAttrs' => array( 'href' => '/contact/' ) ),
									),
								),
							),
						),
					),
					'uf-cta'
				),
			),
		);
	}

	/**
	 * Load site-owned unsynced Blocks Elements (`wp_block` CPT with
	 * `wp_pattern_sync_status = 'unsynced'` and `_utilfoge_blocks_element = '1'`).
	 * Starts empty on a new site so the Workbench shows a clean empty state.
	 *
	 * @return array<int, array>
	 */
	public static function get_blocks_elements() {
		$posts = get_posts(
			array(
				'post_type'      => 'wp_block',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small admin-managed wp_block CPT subset with no_found_rows.
				'meta_query'     => array(
					array(
						'key'   => self::ELEMENT_META_KEY,
						'value' => '1',
					),
				),
				'no_found_rows'  => true,
			)
		);

		$elements = array();
		foreach ( $posts as $post ) {
			$category = (string) get_post_meta( $post->ID, '_utilfoge_element_category', true );
			$desc     = (string) get_post_meta( $post->ID, '_utilfoge_element_desc', true );
			$rendered = function_exists( 'do_blocks' ) ? do_blocks( $post->post_content ) : $post->post_content;

			$elements[] = array(
				'id'          => (int) $post->ID,
				'slug'        => $post->post_name ?: ( 'element-' . (int) $post->ID ),
				'label'       => $post->post_title ?: __( 'Untitled Element', 'utility-for-generatepress' ),
				'category'    => '' !== $category ? $category : 'Element',
				'description' => $desc,
				'status'      => $post->post_status,
				'sync_status' => 'unsynced',
				'blocks'      => $post->post_content,
				'rendered'    => $rendered,
				'edit_url'    => admin_url( 'post.php?post=' . (int) $post->ID . '&action=edit' ),
			);
		}

		return $elements;
	}

	/**
	 * Load saved components (delegates to live unsynced Blocks Elements).
	 *
	 * @return array<int, array>
	 */
	public static function get_components() {
		return self::get_blocks_elements();
	}

	/**
	 * Create starter unsynced `wp_block` Blocks Elements on explicit user request.
	 *
	 * @return array<int, array> Updated Blocks Elements list.
	 */
	public static function install_starter_elements() {
		$starters = array_slice( self::get_default_components(), 0, 8 );
		foreach ( $starters as $item ) {
			$existing = get_posts(
				array(
					'post_type'      => 'wp_block',
					'post_status'    => array( 'publish', 'draft' ),
					'name'           => sanitize_title( $item['slug'] ),
					'posts_per_page' => 1,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Single-row lookup on starter install action.
					'meta_key'       => self::ELEMENT_META_KEY,
					'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'fields'         => 'ids',
				)
			);
			if ( ! empty( $existing ) ) {
				continue;
			}
			$pid = wp_insert_post(
				array(
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_title'   => sanitize_text_field( $item['label'] ),
					'post_name'    => sanitize_title( $item['slug'] ),
					'post_content' => wp_slash( (string) $item['blocks'] ),
				)
			);
			if ( $pid && ! is_wp_error( $pid ) ) {
				update_post_meta( $pid, 'wp_pattern_sync_status', 'unsynced' );
				update_post_meta( $pid, self::ELEMENT_META_KEY, '1' );
				update_post_meta( $pid, '_utilfoge_element_category', sanitize_text_field( $item['category'] ) );
				update_post_meta( $pid, '_utilfoge_element_desc', sanitize_text_field( $item['description'] ) );
			}
		}
		return self::get_blocks_elements();
	}

	/**
	 * Return path to the active Child Theme `utilfoge-templates/` directory.
	 *
	 * @return string Empty string when no child theme is active.
	 */
	public static function get_child_template_dir() {
		if ( ! function_exists( 'is_child_theme' ) || ! is_child_theme() ) {
			return '';
		}
		return trailingslashit( get_stylesheet_directory() ) . 'utilfoge-templates/';
	}

	/**
	 * Return whitelisted starter PHP+HTML+CSS blueprint for a Theme Template slug.
	 *
	 * @param string $slug Template slug.
	 * @return string Empty string for unknown slugs.
	 */
	public static function get_template_blueprint_php( $slug ) {
		$slug = sanitize_key( (string) $slug );
		switch ( $slug ) {
			case 'site-header':
				return "<?php\n/**\n * Utilfoge Child Theme Template: Site Header\n * Hook: generate_header (automatically yields to Inlay Element if active)\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n?>\n<header class=\"site-header wpids-nav\" aria-label=\"Site Header\">\n\t<div class=\"container\" style=\"display:flex;align-items:center;justify-content:space-between;gap:1.5rem;\">\n\t\t<a href=\"/\" style=\"font-weight:700;font-size:1.1rem;color:var(--contrast);text-decoration:none;\"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a>\n\t\t<nav aria-label=\"Primary\" style=\"display:flex;gap:1.25rem;align-items:center;\">\n\t\t\t<?php\n\t\t\tif ( has_nav_menu( 'primary' ) ) {\n\t\t\t\twp_nav_menu( array( 'theme_location' => 'primary', 'container' => false, 'fallback_cb' => false, 'depth' => 1 ) );\n\t\t\t} else {\n\t\t\t\techo '<a class=\"wpids-btn-link\" href=\"/\">Home</a>';\n\t\t\t\techo '<a class=\"wpids-btn-link\" href=\"/services/\">Services</a>';\n\t\t\t\techo '<a class=\"wpids-btn-link\" href=\"/about/\">About</a>';\n\t\t\t}\n\t\t\t?>\n\t\t</nav>\n\t\t<a class=\"wpids-btn-primary wpids-btn-sm\" href=\"/contact/\">Get Started</a>\n\t</div>\n</header>\n";
			case 'site-footer':
				return "<?php\n/**\n * Utilfoge Child Theme Template: Site Footer\n * Hook: generate_footer (automatically yields to Inlay Element if active)\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n?>\n<footer class=\"site-footer wpids-footer\" aria-label=\"Site Footer\">\n\t<div class=\"container\">\n\t\t<div class=\"wpids-grid-3\">\n\t\t\t<div><strong><?php echo esc_html( get_bloginfo( 'name' ) ); ?></strong><p style=\"margin-top:0.5rem;\"><?php echo esc_html( get_bloginfo( 'description' ) ?: 'Built with GeneratePress and Utilfoge Foundry.' ); ?></p></div>\n\t\t\t<div><strong>Navigation</strong><p style=\"margin-top:0.5rem;\"><a class=\"wpids-btn-link\" href=\"/\">Home</a><br><a class=\"wpids-btn-link\" href=\"/about/\">About</a></p></div>\n\t\t\t<div><strong>Contact</strong><p style=\"margin-top:0.5rem;\"><a class=\"wpids-btn-link\" href=\"/contact/\">Start a conversation</a></p></div>\n\t\t</div>\n\t\t<p style=\"margin:1.5rem 0 0;padding-top:1rem;border-top:1px solid var(--border);font-size:var(--fs-sm);\">&copy; <?php echo esc_html( gmdate( 'Y' ) . ' ' . get_bloginfo( 'name' ) ); ?></p>\n\t</div>\n</footer>\n";
			case 'front-page':
				return "<?php\n/**\n * Utilfoge Child Theme Template: Front Page\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n?>\n<main class=\"section\">\n\t<div class=\"container\">\n\t\t<span class=\"wpids-badge-accent\">Homepage Blueprint</span>\n\t\t<h1 style=\"font-size:var(--fs-h1);margin:0.75rem 0;\">Deliver fast, structured WordPress sites</h1>\n\t\t<p style=\"font-size:var(--fs-lead);max-width:58ch;color:var(--contrast-2);\">Replace this template in your child theme or override it with an Inlay Element.</p>\n\t\t<div style=\"display:flex;gap:0.75rem;flex-wrap:wrap;margin-top:1.5rem;\">\n\t\t\t<a class=\"wpids-btn-primary\" href=\"/contact/\">Primary CTA</a>\n\t\t\t<a class=\"wpids-btn-ghost\" href=\"/services/\">Learn More</a>\n\t\t</div>\n\t</div>\n</main>\n";
			case 'page':
				return "<?php\n/**\n * Utilfoge Child Theme Template: Page\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n?>\n<article class=\"section\">\n\t<div class=\"container\" style=\"max-width:780px;\">\n\t\t<h1 style=\"font-size:var(--fs-h1);margin:0 0 1rem;\"><?php echo esc_html( get_the_title() ?: 'Standard Page Title' ); ?></h1>\n\t\t<div class=\"entry-content\" style=\"font-size:var(--fs-body);line-height:1.7;\">\n\t\t\t<?php the_content(); ?>\n\t\t</div>\n\t</div>\n</article>\n";
			case 'single-post':
				return "<?php\n/**\n * Utilfoge Child Theme Template: Single Post\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n?>\n<article class=\"section\">\n\t<div class=\"container\" style=\"max-width:760px;\">\n\t\t<span class=\"wpids-badge\">Article</span>\n\t\t<h1 style=\"font-size:var(--fs-h1);margin:0.75rem 0 0.5rem;\"><?php echo esc_html( get_the_title() ?: 'Sample Article Title' ); ?></h1>\n\t\t<p style=\"font-size:var(--fs-sm);color:var(--contrast-3);margin:0 0 1.5rem;\">Published <?php echo esc_html( get_the_date() ?: gmdate( 'M j, Y' ) ); ?></p>\n\t\t<div class=\"entry-content\" style=\"font-size:var(--fs-body);line-height:1.75;\">\n\t\t\t<?php the_content(); ?>\n\t\t</div>\n\t</div>\n</article>\n";
			case 'archive':
				return "<?php\n/**\n * Utilfoge Child Theme Template: Archive / Blog Loop\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n?>\n<section class=\"section\">\n\t<div class=\"container\">\n\t\t<h1 style=\"font-size:var(--fs-h2);margin:0 0 1.5rem;\"><?php echo esc_html( get_the_archive_title() ?: 'Latest Articles' ); ?></h1>\n\t\t<div class=\"wpids-grid-3\">\n\t\t\t<?php while ( have_posts() ) : the_post(); ?>\n\t\t\t\t<article class=\"wpids-card\">\n\t\t\t\t\t<h2 style=\"font-size:var(--fs-h4);margin:0 0 0.5rem;\"><a href=\"<?php the_permalink(); ?>\" style=\"color:var(--contrast);text-decoration:none;\"><?php the_title(); ?></a></h2>\n\t\t\t\t\t<p style=\"font-size:var(--fs-sm);color:var(--contrast-2);\"><?php echo esc_html( get_the_excerpt() ); ?></p>\n\t\t\t\t</article>\n\t\t\t<?php endwhile; ?>\n\t\t</div>\n\t</div>\n</section>\n";
			case 'search':
				return "<?php\n/**\n * Utilfoge Child Theme Template: Search Results\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n?>\n<section class=\"section\">\n\t<div class=\"container\" style=\"max-width:780px;\">\n\t\t<h1 style=\"font-size:var(--fs-h2);margin:0 0 1rem;\">Search results</h1>\n\t\t<?php get_search_form(); ?>\n\t</div>\n</section>\n";
			case '404':
				return "<?php\n/**\n * Utilfoge Child Theme Template: 404 Not Found\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n?>\n<section class=\"section\">\n\t<div class=\"container\" style=\"max-width:640px;text-align:center;\">\n\t\t<span class=\"wpids-badge-accent\">404</span>\n\t\t<h1 style=\"font-size:var(--fs-h1);margin:0.75rem 0;\">Page not found</h1>\n\t\t<p style=\"color:var(--contrast-2);margin:0 0 1.5rem;\">The page you requested could not be located. Try returning home.</p>\n\t\t<a class=\"wpids-btn-primary\" href=\"/\">Back to Home</a>\n\t</div>\n</section>\n";
			case 'sidebar':
				return "<?php\n/**\n * Utilfoge Child Theme Template: Sidebar\n */\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n?>\n<aside class=\"wpids-card\" aria-label=\"Sidebar\">\n\t<h3 style=\"margin:0 0 0.75rem;\">Stay Updated</h3>\n\t<p style=\"font-size:var(--fs-sm);color:var(--contrast-2);margin:0 0 1rem;\">Get concise guides and product notes in your inbox.</p>\n\t<a class=\"wpids-btn-primary wpids-btn-sm\" href=\"/contact/\">Subscribe</a>\n</aside>\n";
			default:
				return '';
		}
	}

	/**
	 * Resolve active Inlay posts mapped by hook name.
	 *
	 * @return array<string, array>
	 */
	private static function get_active_inlays_by_hook() {
		$active_inlays = array();
		if ( class_exists( 'UTILFOGE_Hook_Module' ) ) {
			$inlay_posts = get_posts(
				array(
					'post_type'      => UTILFOGE_Hook_Module::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 50,
					'no_found_rows'  => true,
				)
			);
			foreach ( $inlay_posts as $ip ) {
				$hk = (string) get_post_meta( $ip->ID, '_utilfoge_hook_name', true );
				if ( '' !== $hk && ! isset( $active_inlays[ $hk ] ) ) {
					$active_inlays[ $hk ] = array(
						'id'    => (int) $ip->ID,
						'title' => $ip->post_title ?: __( 'Untitled Inlay', 'utility-for-generatepress' ),
					);
				}
			}
		}
		return $active_inlays;
	}

	/**
	 * Resolve isolated preview URLs, Child Theme PHP status, and Inlay precedence
	 * for Classic GeneratePress Theme Templates.
	 *
	 * @return array<int, array>
	 */
	public static function get_theme_template_previews() {
		$active_inlays = self::get_active_inlays_by_hook();
		$child_dir     = self::get_child_template_dir();
		$can_scaffold  = ( '' !== $child_dir ) && ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
		$nonce         = wp_create_nonce( 'utilfoge_tpl_preview' );
		$content_slugs = array( 'front-page', 'page', 'single-post', 'archive', 'search', '404' );

		$out = array(
			array(
				'slug'                => 'all',
				'label'               => 'All Templates',
				'hook'                => '',
				'location'            => 'entire_site',
				'desc'                => 'All theme templates rendered sequentially from Site Header to Site Footer.',
				'preview_url'         => add_query_arg(
					array(
						'utilfoge_tpl_preview' => 'all',
						'_wpnonce'             => $nonce,
					),
					home_url( '/' )
				),
				'display_url'         => 'All Theme Templates (Site Header to Site Footer)',
				'has_inlay'           => false,
				'inlay_id'            => 0,
				'inlay_title'         => '',
				'inlay_edit_url'      => '',
				'has_child_file'      => false,
				'child_file_rel'      => 'utilfoge-templates/',
				'source'              => 'all',
				'source_code'         => '',
				'can_scaffold'        => false,
				'is_content_template' => false,
				'customize_url'       => '',
			),
		);
		foreach ( self::get_theme_templates() as $tpl ) {
			$slug         = $tpl['slug'];
			$hook_key     = $tpl['hook'];
			$inlay        = $active_inlays[ $hook_key ] ?? null;
			$inlay_id     = $inlay ? (int) $inlay['id'] : 0;
			$inlay_title  = $inlay ? (string) $inlay['title'] : '';
			$rel_path     = 'utilfoge-templates/' . $slug . '.php';
			$abs_path     = '' !== $child_dir ? $child_dir . $slug . '.php' : '';
			$has_file     = '' !== $abs_path && file_exists( $abs_path );
			$source       = $inlay_id > 0 ? 'inlay' : ( $has_file ? 'child_theme' : 'gp_default' );
			$source_code  = $has_file ? (string) file_get_contents( $abs_path ) : self::get_template_blueprint_php( $slug ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$preview_url  = add_query_arg(
				array(
					'utilfoge_tpl_preview' => $slug,
					'_wpnonce'             => $nonce,
				),
				home_url( '/' )
			);
			$edit_inlay   = $inlay_id > 0 ? admin_url( 'post.php?post=' . $inlay_id . '&action=edit' ) : '';
			$action_url   = $inlay_id > 0
				? $edit_inlay
				: admin_url( 'admin.php?page=utilfoge-inlay&action=new&inlay_type=block' );

			$out[] = array_merge(
				$tpl,
				array(
					'preview_url'         => $preview_url,
					'display_url'         => $rel_path . ' (Isolated Preview)',
					'has_inlay'           => $inlay_id > 0,
					'inlay_id'            => $inlay_id,
					'inlay_title'         => $inlay_title,
					'inlay_edit_url'      => $edit_inlay,
					'has_child_file'      => $has_file,
					'child_file_rel'      => $rel_path,
					'source'              => $source,
					'source_code'         => $source_code,
					'can_scaffold'        => $can_scaffold,
					'is_content_template' => in_array( $slug, $content_slugs, true ),
					'customize_url'       => $action_url,
				)
			);
		}
		return $out;
	}

	/**
	 * Save sanitized component list.
	 *
	 * @param array $incoming Raw components list.
	 * @return array
	 */
	public static function save_components( $incoming ) {
		if ( ! is_array( $incoming ) ) {
			return self::get_components();
		}
		$clean = array();
		foreach ( $incoming as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$slug = sanitize_title( (string) ( $item['slug'] ?? $item['label'] ?? '' ) );
			if ( '' === $slug ) {
				continue;
			}
			$clean[] = array(
				'slug'        => $slug,
				'label'       => sanitize_text_field( (string) ( $item['label'] ?? ucfirst( $slug ) ) ),
				'category'    => sanitize_text_field( (string) ( $item['category'] ?? 'Section' ) ),
				'description' => sanitize_text_field( (string) ( $item['description'] ?? '' ) ),
				'blocks'      => (string) ( $item['blocks'] ?? '' ),
			);
		}
		update_option( self::COMPONENTS_OPTION, $clean, false );
		return $clean;
	}

	/**
	 * Classic GeneratePress Theme Templates mapped to recommended Inlay hooks.
	 *
	 * @return array<int, array>
	 */
	public static function get_theme_templates() {
		return array(
			array(
				'slug'     => 'site-header',
				'label'    => 'Site Header',
				'hook'     => 'generate_header',
				'location' => 'entire_site',
				'desc'     => 'Replaces default GeneratePress site header markup across the site.',
			),
			array(
				'slug'     => 'site-footer',
				'label'    => 'Site Footer',
				'hook'     => 'generate_footer',
				'location' => 'entire_site',
				'desc'     => 'Replaces default GeneratePress footer bar and credits.',
			),
			array(
				'slug'     => 'front-page',
				'label'    => 'Front Page',
				'hook'     => 'generate_after_header',
				'location' => 'front_page',
				'desc'     => 'Primary homepage hero or landing section layout.',
			),
			array(
				'slug'     => 'page',
				'label'    => 'Page',
				'hook'     => 'generate_before_content',
				'location' => 'pages',
				'desc'     => 'Reusable wrapper or banner applied to standard WordPress pages.',
			),
			array(
				'slug'     => 'single-post',
				'label'    => 'Single Post',
				'hook'     => 'generate_before_entry_title',
				'location' => 'posts',
				'desc'     => 'Single article header, author card, or related posts section.',
			),
			array(
				'slug'     => 'archive',
				'label'    => 'Archive / Blog Loop',
				'hook'     => 'generate_before_archive_title',
				'location' => 'archive',
				'desc'     => 'Blog index, category, tag, and CPT archive framing.',
			),
			array(
				'slug'     => 'search',
				'label'    => 'Search',
				'hook'     => 'generate_before_main_content',
				'location' => 'search',
				'desc'     => 'Custom heading and search filter bar for search result pages.',
			),
			array(
				'slug'     => '404',
				'label'    => '404',
				'hook'     => 'generate_before_content',
				'location' => '404',
				'desc'     => 'Helpful recovery page with search and primary navigation links.',
			),
			array(
				'slug'     => 'sidebar',
				'label'    => 'Sidebar',
				'hook'     => 'generate_before_right_sidebar_content',
				'location' => 'posts',
				'desc'     => 'Modular right sidebar block for CTAs, newsletter, or sticky TOC.',
			),
		);
	}

	/**
	 * Build concise anti-slop Design System manifest for MCP / AI agents.
	 *
	 * @return array
	 */
	public static function get_manifest() {
		$cfg        = self::get_config();
		$components = self::get_components();
		$lex_cfg    = class_exists( 'UTILFOGE_Lexicon_Module' ) ? UTILFOGE_Lexicon_Module::get_config() : array();

		$global_classes = array();
		if ( ! empty( $cfg['global_styles'] ) && is_array( $cfg['global_styles'] ) ) {
			foreach ( array_keys( $cfg['global_styles'] ) as $sel ) {
				$global_classes[] = $sel;
			}
		}
		if ( ! empty( $lex_cfg['classes'] ) && is_array( $lex_cfg['classes'] ) ) {
			foreach ( $lex_cfg['classes'] as $entry ) {
				if ( ! empty( $entry['selector'] ) && ! in_array( $entry['selector'], $global_classes, true ) ) {
					$global_classes[] = $entry['selector'];
				}
			}
		}

		$component_catalog = array_map(
			static function ( $c ) {
				return array(
					'slug'        => $c['slug'],
					'label'       => $c['label'],
					'category'    => $c['category'],
					'description' => $c['description'],
				);
			},
			$components
		);

		$template_catalog = array_map(
			static function ( $t ) {
				return array(
					'slug'     => $t['slug'],
					'label'    => $t['label'],
					'hook'     => $t['hook'],
					'location' => $t['location'],
				);
			},
			self::get_theme_templates()
		);

		$bridge = self::get_utility_bridge_data();

		return array(
			'schema'                 => 'utilfoge-nuance-manifest/v1',
			'version'                => UTILFOGE_VERSION,
			'nuance_hash'            => $cfg['nuance_hash'] ?: self::compute_hash( $cfg ),
			'anti_slop_rules'        => $cfg['anti_slop_rules'],
			'design_system_sections' => array(
				'foundations' => array( 'base', 'colors', 'typography', 'icons', 'spacing', 'radii', 'elevation' ),
				'primitives'  => array( 'buttons', 'badges', 'alerts' ),
				'forms_data'  => array( 'inputs', 'select', 'textarea', 'toggles', 'table' ),
				'components'  => array( 'navigation', 'hero', 'cards', 'grids', 'accordion', 'footer' ),
			),
			'utility_bridge'         => array(
				'chroma'  => array(
					'active' => ! empty( $bridge['chroma']['active'] ),
					'ramps'  => wp_list_pluck( $bridge['chroma']['ramps'], 'slug' ),
				),
				'luster'  => array(
					'active'    => ! empty( $bridge['luster']['active'] ),
					'gradients' => wp_list_pluck( $bridge['luster']['gradients'], 'cssVar' ),
				),
				'cadence' => array(
					'enabled'    => ! empty( $bridge['cadence']['enabled'] ),
					'ratio'      => $bridge['cadence']['ratio'] ?? 1.25,
					'ratio_name' => $bridge['cadence']['ratio_name'] ?? 'Default',
				),
				'dusk'    => array(
					'enabled'      => ! empty( $bridge['dusk']['enabled'] ),
					'default_mode' => $bridge['dusk']['default_mode'] ?? 'light',
				),
				'glyph'   => array(
					'active' => ! empty( $bridge['glyph']['active'] ),
					'fonts'  => wp_list_pluck( $bridge['glyph']['fonts'], 'family' ),
				),
			),
			'tokens'                 => array(
				'colors'     => $cfg['colors'],
				'typography' => $cfg['typography'],
				'spacing'    => $cfg['spacing'],
			),
			'global_classes'         => array_values( $global_classes ),
			'components'             => $component_catalog,
			'theme_templates'        => $template_catalog,
		);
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

		$lex_cfg  = class_exists( 'UTILFOGE_Lexicon_Module' ) ? UTILFOGE_Lexicon_Module::get_config() : array();
		$lex_sels = array();
		if ( ! empty( $lex_cfg['classes'] ) && is_array( $lex_cfg['classes'] ) ) {
			foreach ( $lex_cfg['classes'] as $entry ) {
				if ( ! empty( $entry['selector'] ) && ! empty( $entry['css'] ) && 'nuance' !== ( $entry['source'] ?? '' ) ) {
					$lex_sels[ trim( (string) $entry['selector'] ) ] = true;
				}
			}
		}

		if ( ! empty( $cfg['global_styles'] ) && is_array( $cfg['global_styles'] ) ) {
			foreach ( $cfg['global_styles'] as $selector => $rules ) {
				$clean_selector = trim( wp_strip_all_tags( (string) $selector ) );
				$clean_rules    = trim( wp_strip_all_tags( (string) $rules ) );
				if ( '' === $clean_selector || '' === $clean_rules || isset( $lex_sels[ $clean_selector ] ) ) {
					continue;
				}
				if ( false !== strpos( $clean_rules, '{' ) ) {
					$css .= $clean_rules . "\n";
				} else {
					$css .= $clean_selector . ' { ' . $clean_rules . " }\n";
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

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_workbench_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'wp_insert_post', array( $this, 'tag_new_blocks_element' ), 10, 3 );
		add_action( 'update_option_generate_settings', array( $this, 'sync_from_gp_settings' ), 20, 2 );
		add_filter( 'show_admin_bar', array( $this, 'maybe_hide_admin_bar_in_preview' ), 999 );
		add_action( 'template_redirect', array( $this, 'maybe_render_isolated_template_preview' ), 1 );
		add_action( 'wp', array( $this, 'maybe_attach_child_theme_templates' ), 20 );
		add_action( 'admin_post_utilfoge_save_nuance', array( $this, 'handle_admin_save' ) );
		add_action( 'admin_post_utilfoge_build_child_theme', array( $this, 'handle_build_child_theme' ) );
		add_action( 'admin_post_utilfoge_download_child_theme', array( $this, 'handle_download_child_theme' ) );
		add_action( 'wp_head', array( $this, 'output_inline_css' ), 25 );
		// Use enqueue_block_assets so CSS loads inside WP 6.7+/7.2's iframe[name="editor-canvas"]!
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_editor_canvas_css' ), 25 );
	}

	/**
	 * Automatically mark new `wp_block` created from "+ Add Blocks Elements" as
	 * strictly unsynced (`wp_pattern_sync_status = 'unsynced'`) and owned by Nuance.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an update.
	 */
	public function tag_new_blocks_element( $post_id, $post, $update ) {
		if ( $update || ! $post || 'wp_block' !== $post->post_type || ! is_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['utilfoge_element'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['utilfoge_element'] ) ) ) {
			update_post_meta( $post_id, 'wp_pattern_sync_status', 'unsynced' );
			update_post_meta( $post_id, self::ELEMENT_META_KEY, '1' );
		}
	}

	/**
	 * Register REST endpoints for Nuance Workbench Blocks Elements actions.
	 */
	public function register_rest_routes() {
		register_rest_route(
			UTILFOGE_Bridge::REST_NAMESPACE,
			'/nuance/load-starters',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_load_starters' ),
					'permission_callback' => array( 'UTILFOGE_Lexicon_Module', 'rest_can_edit' ),
				),
			)
		);

		register_rest_route(
			UTILFOGE_Bridge::REST_NAMESPACE,
			'/nuance/delete-element',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_delete_element' ),
					'permission_callback' => array( 'UTILFOGE_Lexicon_Module', 'rest_can_edit' ),
				),
			)
		);

		register_rest_route(
			UTILFOGE_Bridge::REST_NAMESPACE,
			'/nuance/scaffold-template',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_scaffold_template' ),
					'permission_callback' => static function () {
						return current_user_can( 'manage_options' );
					},
				),
			)
		);

		register_rest_route(
			UTILFOGE_Bridge::REST_NAMESPACE,
			'/nuance/color-math',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'rest_compute_color_math' ),
					'permission_callback' => array( 'UTILFOGE_Lexicon_Module', 'rest_can_edit' ),
				),
			)
		);
	}

	/**
	 * Compute deterministic shades, harmonies, and dark counterpart via UTILFOGE_Color_Math.
	 *
	 * @param string $slug  Base color slug (e.g. `accent`).
	 * @param string $hex   Base color string.
	 * @param array  $modes Modes to compute (`shades`, `complementary`, `triadic`, `analogous`, `split_complementary`, `dark`).
	 * @return array|WP_Error
	 */
	public static function compute_color_palette( $slug, $hex, $modes = array() ) {
		if ( ! class_exists( 'UTILFOGE_Color_Math' ) ) {
			return new WP_Error( 'missing_color_math', __( 'Color Math engine is unavailable.', 'utility-for-generatepress' ), array( 'status' => 500 ) );
		}
		$clean_slug = sanitize_key( ltrim( (string) $slug, '-' ) );
		if ( '' === $clean_slug ) {
			$clean_slug = 'accent';
		}
		$clean_hex = trim( (string) $hex );
		if ( ! self::is_valid_color_value( $clean_hex ) ) {
			return new WP_Error( 'invalid_color', __( 'Provide a valid hex, rgb(), or hsl() color value.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
		}

		$all_modes = ( is_array( $modes ) && ! empty( $modes ) )
			? array_map( 'sanitize_key', $modes )
			: array( 'shades', 'complementary', 'triadic', 'analogous', 'split_complementary', 'dark' );

		$opts = array(
			'shades'              => in_array( 'shades', $all_modes, true ),
			'complementary'       => in_array( 'complementary', $all_modes, true ),
			'triadic'             => in_array( 'triadic', $all_modes, true ),
			'analogous'           => in_array( 'analogous', $all_modes, true ),
			'split_complementary' => in_array( 'split_complementary', $all_modes, true ),
		);

		$expanded = UTILFOGE_Color_Math::expand_color( $clean_slug, $clean_hex, $opts );
		$out      = array(
			'slug'      => $clean_slug,
			'base'      => $clean_hex,
			'variables' => $expanded,
		);
		if ( in_array( 'dark', $all_modes, true ) ) {
			$out['dark_counterpart'] = UTILFOGE_Color_Math::dark_counterpart( $clean_hex );
		}
		return $out;
	}

	/**
	 * REST handler: deterministic color math palette computation for Workbench & AI builders.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_compute_color_math( $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();
		$result = self::compute_color_palette(
			$params['slug'] ?? 'accent',
			$params['hex'] ?? '',
			$params['modes'] ?? array()
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( array_merge( array( 'success' => true ), $result ) );
	}

	/**
	 * Attach active Child Theme PHP template files on frontend when not overridden by Inlay.
	 */
	public function maybe_attach_child_theme_templates() {
		if ( is_admin() ) {
			return;
		}
		$child_dir = self::get_child_template_dir();
		if ( '' === $child_dir ) {
			return;
		}
		$inlays = self::get_active_inlays_by_hook();

		$header_file = $child_dir . 'site-header.php';
		if ( ! isset( $inlays['generate_header'] ) && file_exists( $header_file ) ) {
			remove_all_actions( 'generate_header' );
			add_action(
				'generate_header',
				static function () use ( $header_file ) {
					include $header_file;
				}
			);
		}

		$footer_file = $child_dir . 'site-footer.php';
		if ( ! isset( $inlays['generate_footer'] ) && file_exists( $footer_file ) ) {
			remove_all_actions( 'generate_footer' );
			add_action(
				'generate_footer',
				static function () use ( $footer_file ) {
					include $footer_file;
				}
			);
		}
	}

	/**
	 * Render an isolated single-slot Theme Template preview inside Nuance Workbench.
	 * Uses virtual dummy content fallback when site data is empty (zero DB mutation).
	 */
	public function maybe_render_isolated_template_preview() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['utilfoge_tpl_preview'] ) ) {
			return;
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized preview request.', 'utility-for-generatepress' ), 403 );
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'utilfoge_tpl_preview' ) ) {
			wp_die( esc_html__( 'Invalid preview nonce.', 'utility-for-generatepress' ), 403 );
		}

		$slug    = sanitize_key( wp_unslash( $_GET['utilfoge_tpl_preview'] ) );
		$allowed = wp_list_pluck( self::get_theme_templates(), 'slug' );
		$allowed[] = 'all';
		if ( ! in_array( $slug, $allowed, true ) ) {
			wp_die( esc_html__( 'Unknown template slot.', 'utility-for-generatepress' ), 404 );
		}

		$with_chrome = isset( $_GET['ctx'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['ctx'] ) );
		$child_dir   = self::get_child_template_dir();
		$inlays      = self::get_active_inlays_by_hook();
		$tpl_map     = array();
		foreach ( self::get_theme_templates() as $t ) {
			$tpl_map[ $t['slug'] ] = $t;
		}

		status_header( 200 );
		nocache_headers();
		?><!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php wp_head(); ?>
			<style id="uf-tpl-stage-css">
				html, body { margin: 0 !important; padding: 0 !important; background: var(--base-3, #ffffff); }
				.uf-tpl-stage { min-height: 100vh; }
				.uf-tpl-sidebar-wrap { max-width: 360px; margin: 32px auto; padding: 0 20px; }
				.uf-tpl-dummy-note { display: inline-block; margin-bottom: 12px; font-size: 11px; font-weight: 600; color: var(--contrast-3, #6b7280); text-transform: uppercase; letter-spacing: 0.4px; }
				.uf-tpl-all-section { border-bottom: 1px solid var(--border, #e5e7eb); }
				.uf-tpl-all-section:last-child { border-bottom: 0; }
				.uf-tpl-all-bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 24px; background: var(--base, #f9fafb); border-bottom: 1px solid var(--border, #e5e7eb); font-size: 11px; font-weight: 600; letter-spacing: 0.5px; text-transform: uppercase; color: var(--contrast-3, #6b7280); }
				.uf-tpl-all-badge { padding: 2px 8px; border-radius: 999px; font-size: 10px; letter-spacing: 0.2px; text-transform: none; background: var(--base-2, #f3f4f6); color: var(--contrast-2, #374151); }
				.uf-tpl-all-badge--inlay { background: #fffbeb; color: #92400e; }
				.uf-tpl-all-badge--child { background: #ecfdf5; color: #047857; }
			</style>
		</head>
		<body class="uf-tpl-preview-body">
		<div class="uf-tpl-stage">
			<?php
			if ( 'all' === $slug ) {
				$ordered_slugs = array( 'site-header', 'front-page', 'page', 'single-post', 'archive', 'search', '404', 'sidebar', 'site-footer' );
				$idx           = 1;
				foreach ( $ordered_slugs as $oslug ) {
					if ( ! isset( $tpl_map[ $oslug ] ) ) {
						continue;
					}
					$meta       = $tpl_map[ $oslug ];
					$hook_name  = $meta['hook'];
					$has_inlay  = '' !== $hook_name && isset( $inlays[ $hook_name ] );
					$child_file = '' !== $child_dir ? $child_dir . $oslug . '.php' : '';
					$has_file   = '' !== $child_file && file_exists( $child_file );
					$src_label  = $has_inlay ? 'Inlay Override' : ( $has_file ? 'Child Theme PHP' : 'GP Default' );
					$src_cls    = $has_inlay ? 'uf-tpl-all-badge--inlay' : ( $has_file ? 'uf-tpl-all-badge--child' : '' );
					echo '<section class="uf-tpl-all-section">';
					echo '<div class="uf-tpl-all-bar"><span>' . esc_html( sprintf( '%02d. %s', $idx, $meta['label'] ) ) . '</span><span class="uf-tpl-all-badge ' . esc_attr( $src_cls ) . '">' . esc_html( $src_label ) . '</span></div>';
					self::render_single_template_slot( $oslug, $has_inlay, $child_file, false );
					echo '</section>';
					$idx++;
				}
			} else {
				$hook_name  = isset( $tpl_map[ $slug ]['hook'] ) ? $tpl_map[ $slug ]['hook'] : '';
				$has_inlay  = '' !== $hook_name && isset( $inlays[ $hook_name ] );
				$child_file = '' !== $child_dir ? $child_dir . $slug . '.php' : '';
				self::render_single_template_slot( $slug, $has_inlay, $child_file, $with_chrome );
			}
			?>
		</div>
		<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Render a single isolated template slot inside the Theme Templates preview iframe.
	 *
	 * @param string $slug        Template slug.
	 * @param bool   $has_inlay   Whether an active Inlay overrides this slot.
	 * @param string $child_file  Absolute path to Child Theme override file (if any).
	 * @param bool   $with_chrome Whether to wrap content slots with header/footer.
	 */
	private static function render_single_template_slot( $slug, $has_inlay, $child_file, $with_chrome = false ) {
		if ( 'site-header' === $slug ) {
			if ( ! $has_inlay && '' !== $child_file && file_exists( $child_file ) ) {
				include $child_file;
			} else {
				ob_start();
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Official GeneratePress theme hook.
				do_action( 'generate_header' );
				$hdr = trim( (string) ob_get_clean() );
				if ( '' !== $hdr ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted theme hook output.
					echo $hdr;
				} else {
					echo '<header class="site-header wpids-nav"><div class="container" style="display:flex;align-items:center;justify-content:space-between;gap:1.5rem;"><strong>' . esc_html( get_bloginfo( 'name' ) ) . '</strong><nav style="display:flex;gap:1.25rem;"><a class="wpids-btn-link" href="/">Home</a><a class="wpids-btn-link" href="/services/">Services</a><a class="wpids-btn-link" href="/about/">About</a></nav><a class="wpids-btn-primary wpids-btn-sm" href="/contact/">Get Started</a></div></header>';
				}
			}
		} elseif ( 'site-footer' === $slug ) {
			if ( ! $has_inlay && '' !== $child_file && file_exists( $child_file ) ) {
				include $child_file;
			} else {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Official GeneratePress theme hook.
				do_action( 'generate_footer' );
			}
		} elseif ( 'sidebar' === $slug ) {
			echo '<div class="uf-tpl-sidebar-wrap">';
			if ( ! $has_inlay && '' !== $child_file && file_exists( $child_file ) ) {
				include $child_file;
			} else {
				ob_start();
				if ( is_active_sidebar( 'sidebar-1' ) ) {
					dynamic_sidebar( 'sidebar-1' );
				}
				$sb = trim( (string) ob_get_clean() );
				if ( '' !== $sb ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted sidebar output.
					echo $sb;
				} else {
					echo '<div class="wpids-card" style="margin-bottom:16px;"><span class="uf-tpl-dummy-note">Sample widget</span><h3 style="margin:0 0 8px;">Search</h3><input type="search" class="wpids-input" placeholder="Search articles..." /></div>';
					echo '<div class="wpids-card" style="margin-bottom:16px;"><span class="uf-tpl-dummy-note">Sample widget</span><h3 style="margin:0 0 8px;">Recent Posts</h3><ul style="margin:0;padding-left:18px;font-size:var(--fs-sm);"><li>Getting started with Nuance tokens</li><li>Keeping Global Styles clean</li><li>Building reusable Blocks Elements</li></ul></div>';
					echo '<div class="wpids-card"><span class="uf-tpl-dummy-note">Sample widget</span><h3 style="margin:0 0 6px;">Newsletter</h3><p style="font-size:var(--fs-sm);color:var(--contrast-2);margin:0 0 12px;">Monthly design system notes with zero fluff.</p><a class="wpids-btn-primary wpids-btn-sm" href="/contact/">Subscribe</a></div>';
				}
			}
			echo '</div>';
		} else {
			if ( $with_chrome ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Official GeneratePress theme hook.
				do_action( 'generate_header' );
			}
			if ( ! $has_inlay && '' !== $child_file && file_exists( $child_file ) ) {
				include $child_file;
			} else {
				self::render_virtual_content_template( $slug );
			}
			if ( $with_chrome ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Official GeneratePress theme hook.
				do_action( 'generate_footer' );
			}
		}
	}

	/**
	 * Render clean isolated content template preview with real post fallback or virtual dummy data.
	 *
	 * @param string $slug Template slug.
	 */
	private static function render_virtual_content_template( $slug ) {
		if ( 'front-page' === $slug ) {
			echo '<section class="section"><div class="container">';
			echo '<span class="wpids-badge-accent">Front Page Template</span>';
			echo '<h1 style="font-size:var(--fs-h1);margin:0.75rem 0 0.75rem;">' . esc_html( get_bloginfo( 'name' ) ) . '</h1>';
			echo '<p style="font-size:var(--fs-lead);max-width:60ch;color:var(--contrast-2);margin:0 0 1.5rem;">' . esc_html( get_bloginfo( 'description' ) ?: 'Isolated Front Page preview styled directly by your active GeneratePress theme and Nuance Design Tokens.' ) . '</p>';
			echo '<div style="display:flex;gap:0.75rem;flex-wrap:wrap;"><a class="wpids-btn-primary" href="/contact/">Primary Action</a><a class="wpids-btn-ghost" href="/services/">Secondary Action</a></div>';
			echo '</div></section>';
			return;
		}
		if ( 'page' === $slug ) {
			$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 1 ) );
			$title = ! empty( $pages ) ? $pages[0]->post_title : 'Sample Page Title';
			$body  = ! empty( $pages ) ? wp_kses_post( wpautop( wp_trim_words( wp_strip_all_tags( $pages[0]->post_content ), 80 ) ) ) : '<p>This isolated Page template preview demonstrates heading rhythm, container width, and body readability using your active Design System tokens.</p><p>Create a child theme file at <code>utilfoge-templates/page.php</code> or override it with an Inlay Element.</p>';
			echo '<article class="section"><div class="container" style="max-width:780px;"><h1 style="font-size:var(--fs-h1);margin:0 0 1rem;">' . esc_html( $title ) . '</h1><div style="font-size:var(--fs-body);line-height:1.75;">' . $body . '</div></div></article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		if ( 'single-post' === $slug ) {
			$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 1 ) );
			$title = ! empty( $posts ) ? $posts[0]->post_title : 'Sample Article: Building Token-Driven Layouts';
			$date  = ! empty( $posts ) ? get_the_date( 'M j, Y', $posts[0] ) : gmdate( 'M j, Y' );
			$body  = ! empty( $posts ) ? wp_kses_post( wpautop( wp_trim_words( wp_strip_all_tags( $posts[0]->post_content ), 95 ) ) ) : '<p>Using a single source of truth for typography, spacing, and color tokens makes every article easier to read and maintain.</p><p>When your site has published posts, this preview automatically pulls your latest post content.</p>';
			echo '<article class="section"><div class="container" style="max-width:760px;"><span class="wpids-badge">Single Post</span><h1 style="font-size:var(--fs-h1);margin:0.75rem 0 0.5rem;">' . esc_html( $title ) . '</h1><p style="font-size:var(--fs-sm);color:var(--contrast-3);margin:0 0 1.5rem;">Published ' . esc_html( $date ) . '</p><div style="font-size:var(--fs-body);line-height:1.75;">' . $body . '</div></div></article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		if ( 'archive' === $slug ) {
			$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 3 ) );
			echo '<section class="section"><div class="container"><h1 style="font-size:var(--fs-h2);margin:0 0 1.5rem;">Latest Articles</h1><div class="wpids-grid-3">';
			if ( ! empty( $posts ) ) {
				foreach ( $posts as $p ) {
					echo '<article class="wpids-card"><span class="wpids-badge">' . esc_html( get_the_date( 'M j, Y', $p ) ) . '</span><h2 style="font-size:var(--fs-h4);margin:0.75rem 0 0.5rem;">' . esc_html( $p->post_title ) . '</h2><p style="font-size:var(--fs-sm);color:var(--contrast-2);margin:0;">' . esc_html( wp_trim_words( wp_strip_all_tags( $p->post_content ), 18 ) ) . '</p></article>';
				}
			} else {
				for ( $i = 1; $i <= 3; $i++ ) {
					echo '<article class="wpids-card"><span class="wpids-badge">Sample</span><h2 style="font-size:var(--fs-h4);margin:0.75rem 0 0.5rem;">Sample Article ' . esc_html( (string) $i ) . '</h2><p style="font-size:var(--fs-sm);color:var(--contrast-2);margin:0;">Dummy card fallback shown while the site has no published posts yet.</p></article>';
				}
			}
			echo '</div></div></section>';
			return;
		}
		if ( 'search' === $slug ) {
			echo '<section class="section"><div class="container" style="max-width:780px;"><h1 style="font-size:var(--fs-h2);margin:0 0 1rem;">Search Results</h1><div style="display:flex;gap:0.5rem;margin-bottom:1.5rem;"><input type="search" class="wpids-input" value="design tokens" /><button type="button" class="wpids-btn-primary wpids-btn-sm">Search</button></div><div class="wpids-card" style="margin-bottom:12px;"><h2 style="font-size:var(--fs-h4);margin:0 0 4px;">Color and Typography Tokens</h2><p style="font-size:var(--fs-sm);color:var(--contrast-2);margin:0;">Preview snippet showing how search result cards appear with active theme styles.</p></div></div></section>';
			return;
		}
		if ( '404' === $slug ) {
			echo '<section class="section"><div class="container" style="max-width:640px;text-align:center;"><span class="wpids-badge-accent">404</span><h1 style="font-size:var(--fs-h1);margin:0.75rem 0;">Page not found</h1><p style="color:var(--contrast-2);margin:0 0 1.5rem;">The page you requested could not be found. Return to the homepage or explore the site navigation.</p><a class="wpids-btn-primary" href="/">Back to Home</a></div></section>';
		}
	}

	/**
	 * REST handler: safely scaffold a whitelisted Theme Template PHP file into the active Child Theme.
	 * Never accepts arbitrary PHP code from the request payload.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_scaffold_template( $request ) {
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return new WP_Error( 'file_mods_disabled', __( 'File modifications are disabled on this server.', 'utility-for-generatepress' ), array( 'status' => 403 ) );
		}
		$child_dir = self::get_child_template_dir();
		if ( '' === $child_dir ) {
			return new WP_Error( 'no_child_theme', __( 'Activate a GeneratePress child theme first.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
		}
		$params    = $request->get_json_params();
		$slug      = sanitize_key( is_array( $params ) ? ( $params['slug'] ?? '' ) : '' );
		$blueprint = self::get_template_blueprint_php( $slug );
		if ( '' === $blueprint ) {
			return new WP_Error( 'invalid_template', __( 'Unknown template slug.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
		}

		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() || ! $wp_filesystem ) {
			return new WP_Error( 'fs_unavailable', __( 'WP_Filesystem could not be initialized.', 'utility-for-generatepress' ), array( 'status' => 500 ) );
		}

		if ( ! $wp_filesystem->is_dir( $child_dir ) ) {
			$wp_filesystem->mkdir( $child_dir, FS_CHMOD_DIR );
		}
		$target = $child_dir . $slug . '.php';
		if ( ! $wp_filesystem->put_contents( $target, $blueprint, FS_CHMOD_FILE ) ) {
			return new WP_Error( 'write_failed', __( 'Unable to write template file to child theme.', 'utility-for-generatepress' ), array( 'status' => 500 ) );
		}

		return rest_ensure_response(
			array(
				'success'        => true,
				'themeTemplates' => self::get_theme_template_previews(),
			)
		);
	}

	/**
	 * REST handler: install starter unsynced `wp_block` Blocks Elements.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_load_starters() {
		$elements = self::install_starter_elements();
		return rest_ensure_response(
			array(
				'success'  => true,
				'elements' => $elements,
			)
		);
	}

	/**
	 * REST handler: delete a Blocks Element `wp_block` post cleanly.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_delete_element( $request ) {
		$params = $request->get_json_params();
		$pid    = absint( is_array( $params ) ? ( $params['id'] ?? 0 ) : 0 );
		$post   = $pid ? get_post( $pid ) : null;
		if ( ! $post || 'wp_block' !== $post->post_type || '1' !== (string) get_post_meta( $pid, self::ELEMENT_META_KEY, true ) ) {
			return new WP_Error( 'invalid_element', __( 'Blocks Element not found.', 'utility-for-generatepress' ), array( 'status' => 404 ) );
		}
		wp_trash_post( $pid );
		return rest_ensure_response(
			array(
				'success'  => true,
				'elements' => self::get_blocks_elements(),
			)
		);
	}

	/**
	 * Enqueue Nuance Workbench assets on Workbench tabs (Design System, Blocks Elements,
	 * Theme Templates) and Media Library on Child Theme tab.
	 *
	 * @param string $hook Current admin screen hook.
	 */
	public function enqueue_admin_workbench_assets( $hook ) {
		if ( 'foundry_page_utilfoge-nuance' !== $hook ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'design_system';
		if ( 'child_theme' === $tab ) {
			wp_enqueue_media();
			return;
		}
		if ( ! in_array( $tab, array( 'design_system', 'blocks_elements', 'theme_templates' ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'utilfoge-nuance-workbench',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-nuance-workbench.css',
			array( 'utilfoge-admin-common' ),
			UTILFOGE_Core::asset_version( 'assets/css/utilfoge-nuance-workbench.css' )
		);

		wp_enqueue_script(
			'utilfoge-nuance-workbench',
			UTILFOGE_PLUGIN_URL . 'assets/js/utilfoge-nuance-workbench.js',
			array(),
			UTILFOGE_Core::asset_version( 'assets/js/utilfoge-nuance-workbench.js' ),
			true
		);

		$cfg         = self::get_config();
		$site_url    = home_url( '/' );
		$display_url = preg_replace( '#^https?://#i', '', $site_url );

		wp_localize_script(
			'utilfoge-nuance-workbench',
			'utilfogeNuanceWorkbenchData',
			array(
				'initialLens'          => $tab,
				'classes'              => class_exists( 'UTILFOGE_Lexicon_Module' ) ? UTILFOGE_Lexicon_Module::get_autocomplete_classes() : array(),
				'canonicalStyles'      => self::get_defaults()['global_styles'],
				'utilityBridge'        => self::get_utility_bridge_data(),
				'isChildTheme'         => function_exists( 'is_child_theme' ) ? is_child_theme() : false,
				'isReadOnly'           => ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ),
				'scaffoldTemplatePath' => UTILFOGE_Bridge::REST_NAMESPACE . '/nuance/scaffold-template',
				'tokens'            => array(
					'colors'     => $cfg['colors'],
					'typography' => $cfg['typography'],
					'spacing'    => $cfg['spacing'],
				),
				'elements'          => self::get_blocks_elements(),
				'themeTemplates'    => self::get_theme_template_previews(),
				'addElementUrl'     => admin_url( 'post-new.php?post_type=wp_block&utilfoge_element=1' ),
				'rules'             => $cfg['anti_slop_rules'],
				'nuanceHash'        => $cfg['nuance_hash'] ?: self::compute_hash( $cfg ),
				'sitePreviewUrl'    => add_query_arg( 'utilfoge_preview', '1', $site_url ),
				'siteDisplayUrl'    => $display_url,
				'restRoot'          => esc_url_raw( rest_url() ),
				'saveStylePath'     => UTILFOGE_Bridge::REST_NAMESPACE . '/lexicon/save-style',
				'saveTokensPath'    => UTILFOGE_Bridge::REST_NAMESPACE . '/lexicon/save-tokens',
				'loadStartersPath'  => UTILFOGE_Bridge::REST_NAMESPACE . '/nuance/load-starters',
				'deleteElementPath' => UTILFOGE_Bridge::REST_NAMESPACE . '/nuance/delete-element',
				'restNonce'         => wp_create_nonce( 'wp_rest' ),
			)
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
	 * Enqueue Nuance CSS inside the Block Editor iframe canvas (`editor-canvas`).
	 */
	public function enqueue_editor_canvas_css() {
		if ( ! is_admin() ) {
			return;
		}
		$css = self::build_css();
		if ( '' !== $css ) {
			wp_register_style( 'utilfoge-nuance-canvas', false, array(), UTILFOGE_VERSION );
			wp_enqueue_style( 'utilfoge-nuance-canvas' );
			wp_add_inline_style( 'utilfoge-nuance-canvas', $css );
		}
	}

	/**
	 * Handle saving Nuance JSON or Components from WP Admin.
	 */
	public function handle_admin_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_save_nuance_nonce' );

		$mode   = isset( $_POST['save_mode'] ) ? sanitize_key( wp_unslash( $_POST['save_mode'] ) ) : 'json';
		$tab    = isset( $_POST['return_tab'] ) ? sanitize_key( wp_unslash( $_POST['return_tab'] ) ) : 'json';
		$status = 'invalid';

		if ( 'components' === $mode ) {
			$raw = isset( $_POST['components_json'] ) ? wp_unslash( $_POST['components_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$dec = json_decode( (string) $raw, true );
			if ( is_array( $dec ) ) {
				self::save_components( $dec );
				$status = 'saved';
			}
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
	 * Build child theme file contents (`style.css` and `functions.php`).
	 *
	 * @param array $meta Sanitized child theme metadata.
	 * @return array<string, string>
	 */
	public static function generate_child_theme_files( $meta ) {
		$name        = sanitize_text_field( (string) ( $meta['name'] ?? 'GeneratePress Child' ) );
		$author      = sanitize_text_field( (string) ( $meta['author'] ?? 'Site Owner' ) );
		$author_uri  = esc_url_raw( (string) ( $meta['author_uri'] ?? '' ) );
		$description = sanitize_text_field( (string) ( $meta['description'] ?? 'Custom GeneratePress child theme built with Utilfoge Foundry.' ) );
		$version     = sanitize_text_field( (string) ( $meta['version'] ?? '1.0.0' ) );
		$text_domain = sanitize_key( (string) ( $meta['slug'] ?? 'gp-child' ) );

		$style_css = "/*\n"
			. "Theme Name:  {$name}\n"
			. "Description: {$description}\n"
			. "Author:      {$author}\n"
			. ( '' !== $author_uri ? "Author URI:  {$author_uri}\n" : '' )
			. "Template:    generatepress\n"
			. "Version:     {$version}\n"
			. "Text Domain: {$text_domain}\n"
			. "*/\n\n"
			. "/* Custom child theme styles go below. */\n";

		$functions_php = "<?php\n"
			. "/**\n"
			. " * {$name} functions and definitions.\n"
			. " * Built with Utilfoge Foundry Child Theme Builder.\n"
			. " */\n\n"
			. "if ( ! defined( 'ABSPATH' ) ) {\n"
			. "\texit;\n"
			. "}\n\n"
			. "add_action( 'wp_enqueue_scripts', function () {\n"
			. "\twp_enqueue_style( '{$text_domain}-style', get_stylesheet_uri(), array( 'generate-style' ), wp_get_theme()->get( 'Version' ) );\n"
			. "}, 20 );\n\n"
			. "// Auto-load version-controlled Inlay PHP hooks from utilfoge-hooks/*.php (zero eval()).\n"
			. "\$utilfoge_hooks_dir = __DIR__ . '/utilfoge-hooks';\n"
			. "if ( is_dir( \$utilfoge_hooks_dir ) ) {\n"
			. "\tforeach ( glob( \$utilfoge_hooks_dir . '/*.php' ) as \$utilfoge_hook_file ) {\n"
			. "\t\tif ( is_file( \$utilfoge_hook_file ) ) {\n"
			. "\t\t\trequire_once \$utilfoge_hook_file;\n"
			. "\t\t}\n"
			. "\t}\n"
			. "}\n";

		$readme = "Place version-controlled PHP hook files in this folder (e.g. my-hook.php).\n"
			. "Utilfoge Inlay binds them strictly by filename inside this directory (zero eval()).\n";

		return array(
			'style.css'                 => $style_css,
			'functions.php'             => $functions_php,
			'utilfoge-hooks/README.txt' => $readme,
			self::CHILD_MARKER          => "Built by Utilfoge " . UTILFOGE_VERSION . "\n",
		);
	}

	/**
	 * Build (and optionally activate) a GeneratePress child theme via WP_Filesystem.
	 */
	public function handle_build_child_theme() {
		if ( ! current_user_can( 'switch_themes' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_build_child_theme' );

		$name     = isset( $_POST['child_name'] ) ? sanitize_text_field( wp_unslash( $_POST['child_name'] ) ) : '';
		$raw_slug = isset( $_POST['child_slug'] ) ? sanitize_title( wp_unslash( $_POST['child_slug'] ) ) : $name;
		$slug     = sanitize_title( $raw_slug );
		$activate = ! empty( $_POST['activate_now'] );

		if ( '' === $name || '' === $slug || 'generatepress' === $slug ) {
			wp_safe_redirect( add_query_arg( array( 'tab' => 'child_theme', 'child_status' => 'invalid' ), admin_url( 'admin.php?page=utilfoge-nuance' ) ) );
			exit;
		}

		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			wp_safe_redirect( add_query_arg( array( 'tab' => 'child_theme', 'child_status' => 'readonly' ), admin_url( 'admin.php?page=utilfoge-nuance' ) ) );
			exit;
		}

		$theme_root = get_theme_root();
		$target_dir = trailingslashit( $theme_root ) . $slug;

		// Never overwrite a non-Utilfoge theme folder.
		if ( is_dir( $target_dir ) && ! file_exists( $target_dir . '/' . self::CHILD_MARKER ) ) {
			wp_safe_redirect( add_query_arg( array( 'tab' => 'child_theme', 'child_status' => 'exists' ), admin_url( 'admin.php?page=utilfoge-nuance' ) ) );
			exit;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;

		if ( ! $wp_filesystem || ! $wp_filesystem->is_writable( $theme_root ) ) {
			wp_safe_redirect( add_query_arg( array( 'tab' => 'child_theme', 'child_status' => 'readonly' ), admin_url( 'admin.php?page=utilfoge-nuance' ) ) );
			exit;
		}

		$meta = array(
			'name'        => $name,
			'slug'        => $slug,
			'author'      => isset( $_POST['child_author'] ) ? sanitize_text_field( wp_unslash( $_POST['child_author'] ) ) : 'Site Owner',
			'author_uri'  => isset( $_POST['child_author_uri'] ) ? esc_url_raw( wp_unslash( $_POST['child_author_uri'] ) ) : '',
			'description' => isset( $_POST['child_description'] ) ? sanitize_text_field( wp_unslash( $_POST['child_description'] ) ) : 'Custom GeneratePress child theme built with Utilfoge Foundry.',
			'version'     => isset( $_POST['child_version'] ) ? sanitize_text_field( wp_unslash( $_POST['child_version'] ) ) : '1.0.0',
		);

		$files = self::generate_child_theme_files( $meta );

		if ( ! $wp_filesystem->is_dir( $target_dir ) ) {
			$wp_filesystem->mkdir( $target_dir );
		}
		if ( ! $wp_filesystem->is_dir( $target_dir . '/utilfoge-hooks' ) ) {
			$wp_filesystem->mkdir( $target_dir . '/utilfoge-hooks' );
		}

		foreach ( $files as $rel_path => $contents ) {
			$wp_filesystem->put_contents( trailingslashit( $target_dir ) . $rel_path, $contents, FS_CHMOD_FILE );
		}

		// Optional screenshot from Media Library.
		$screenshot_id = isset( $_POST['child_screenshot_id'] ) ? absint( wp_unslash( $_POST['child_screenshot_id'] ) ) : 0;
		if ( $screenshot_id > 0 ) {
			$att_path = get_attached_file( $screenshot_id );
			if ( $att_path && is_file( $att_path ) ) {
				$wp_filesystem->copy( $att_path, trailingslashit( $target_dir ) . 'screenshot.png', true, FS_CHMOD_FILE );
			}
		}

		$status = 'built';
		if ( $activate ) {
			self::preserve_parent_theme_mods_and_switch( $slug );
			$status = 'activated';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'          => 'child_theme',
					'child_status' => $status,
					'child_slug'   => $slug,
				),
				admin_url( 'admin.php?page=utilfoge-nuance' )
			)
		);
		exit;
	}

	/**
	 * Copy GeneratePress parent theme_mods before switching to the new child theme
	 * so logo, menu locations, Additional CSS, and widgets are preserved.
	 *
	 * @param string $child_slug Target child theme folder slug.
	 */
	public static function preserve_parent_theme_mods_and_switch( $child_slug ) {
		$parent_mods = get_option( 'theme_mods_generatepress', array() );
		$child_opt   = 'theme_mods_' . sanitize_key( $child_slug );
		$child_mods  = get_option( $child_opt, false );

		if ( false === $child_mods && is_array( $parent_mods ) && ! empty( $parent_mods ) ) {
			update_option( $child_opt, $parent_mods );
		}

		switch_theme( $child_slug );
	}

	/**
	 * Fallback .zip download when server blocks filesystem theme writes.
	 */
	public function handle_download_child_theme() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_build_child_theme' );

		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'PHP ZipArchive extension is not available on this server.', 'utility-for-generatepress' ) );
		}

		$name = isset( $_POST['child_name'] ) ? sanitize_text_field( wp_unslash( $_POST['child_name'] ) ) : 'GeneratePress Child';
		$slug = sanitize_title( isset( $_POST['child_slug'] ) && '' !== $_POST['child_slug'] ? (string) wp_unslash( $_POST['child_slug'] ) : $name );
		if ( '' === $slug || 'generatepress' === $slug ) {
			$slug = 'gp-child';
		}

		$meta = array(
			'name'        => $name,
			'slug'        => $slug,
			'author'      => isset( $_POST['child_author'] ) ? sanitize_text_field( wp_unslash( $_POST['child_author'] ) ) : 'Site Owner',
			'author_uri'  => isset( $_POST['child_author_uri'] ) ? esc_url_raw( wp_unslash( $_POST['child_author_uri'] ) ) : '',
			'description' => isset( $_POST['child_description'] ) ? sanitize_text_field( wp_unslash( $_POST['child_description'] ) ) : 'Custom GeneratePress child theme built with Utilfoge Foundry.',
			'version'     => isset( $_POST['child_version'] ) ? sanitize_text_field( wp_unslash( $_POST['child_version'] ) ) : '1.0.0',
		);

		$files   = self::generate_child_theme_files( $meta );
		$tmp_zip = wp_tempnam( $slug . '.zip' );
		$zip     = new ZipArchive();
		if ( true !== $zip->open( $tmp_zip, ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'Failed to create zip archive.', 'utility-for-generatepress' ) );
		}
		foreach ( $files as $rel_path => $contents ) {
			$zip->addFromString( $slug . '/' . $rel_path, $contents );
		}
		$zip->close();

		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $slug . '.zip"' );
		header( 'Content-Length: ' . filesize( $tmp_zip ) );
		readfile( $tmp_zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $tmp_zip );
		exit;
	}

	/**
	 * Render Foundry > Nuance page with 5 tabs:
	 * Design System | Blocks Elements | Theme Templates | JSON | Child Theme.
	 */
	public function render_admin_page() {
		$config      = self::get_config();
		$components  = self::get_components();
		$templates   = self::get_theme_templates();
		$tab         = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'design_system'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status      = isset( $_GET['nuance_status'] ) ? sanitize_key( wp_unslash( $_GET['nuance_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$child_st    = isset( $_GET['child_status'] ) ? sanitize_key( wp_unslash( $_GET['child_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$child_slug  = isset( $_GET['child_slug'] ) ? sanitize_title( wp_unslash( $_GET['child_slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nuance_hash = $config['nuance_hash'] ?: self::compute_hash( $config );
		$is_readonly = ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
		$theme       = wp_get_theme();

		if ( in_array( $tab, array( 'design_system', 'blocks_elements', 'theme_templates' ), true ) ) :
			$site_display = preg_replace( '#^https?://#i', '', home_url( '/' ) );
			?>
			<div class="uf-wb-shell">
				<div class="uf-wb-topbar">
					<div class="uf-wb-topbar__left">
						<h1 class="uf-wb-brand">
							<?php echo UTILFOGE_Core::get_brand_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?>
							<?php esc_html_e( 'Nuance', 'utility-for-generatepress' ); ?>
						</h1>
						<nav class="uf-wb-nav" aria-label="<?php esc_attr_e( 'Nuance navigation', 'utility-for-generatepress' ); ?>">
							<div class="uf-wb-segmented uf-wb-lens-group" role="group" aria-label="<?php esc_attr_e( 'Workbench view', 'utility-for-generatepress' ); ?>">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=design_system' ) ); ?>" data-wb-lens="design_system" class="uf-wb-seg-link <?php echo 'design_system' === $tab ? 'is-active' : ''; ?>"><?php esc_html_e( 'Design System', 'utility-for-generatepress' ); ?></a>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=blocks_elements' ) ); ?>" data-wb-lens="blocks_elements" class="uf-wb-seg-link <?php echo 'blocks_elements' === $tab ? 'is-active' : ''; ?>"><?php esc_html_e( 'Blocks Elements', 'utility-for-generatepress' ); ?></a>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=theme_templates' ) ); ?>" data-wb-lens="theme_templates" class="uf-wb-seg-link <?php echo 'theme_templates' === $tab ? 'is-active' : ''; ?>"><?php esc_html_e( 'Theme Templates', 'utility-for-generatepress' ); ?></a>
							</div>
							<span class="uf-wb-nav-sep" aria-hidden="true"></span>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=json' ) ); ?>"><?php esc_html_e( 'JSON', 'utility-for-generatepress' ); ?></a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=child_theme' ) ); ?>"><?php esc_html_e( 'Child Theme', 'utility-for-generatepress' ); ?></a>
						</nav>
					</div>
					<div class="uf-wb-topbar__right">
						<div class="uf-wb-segmented" role="group" aria-label="<?php esc_attr_e( 'Canvas mode', 'utility-for-generatepress' ); ?>">
							<button type="button" id="uf-wb-mode-nuance" class="is-active"><?php esc_html_e( 'Workbench', 'utility-for-generatepress' ); ?></button>
							<button type="button" id="uf-wb-mode-site"><?php esc_html_e( 'Site Preview', 'utility-for-generatepress' ); ?></button>
						</div>
						<button type="button" class="components-button is-primary uf-wb-save-btn" id="uf-wb-top-save">
							<span class="uf-dirty-dot" aria-hidden="true"></span>
							<?php esc_html_e( 'Save', 'utility-for-generatepress' ); ?>
						</button>
					</div>
				</div>

				<div class="uf-wb-workspace">
					<div class="uf-wb-stage">
						<div class="uf-wb-browser" id="uf-wb-browser">
							<div class="uf-wb-browser__bar">
								<div class="uf-wb-browser__dots" aria-hidden="true"><span></span><span></span><span></span></div>
								<div class="uf-wb-browser__url" id="uf-wb-browser-url"><?php echo esc_html( $site_display . ' (Nuance)' ); ?></div>
								<div class="uf-wb-viewport-btns" role="group" aria-label="<?php esc_attr_e( 'Responsive viewport', 'utility-for-generatepress' ); ?>">
									<button type="button" data-viewport="desktop" class="is-active" title="<?php esc_attr_e( 'Desktop', 'utility-for-generatepress' ); ?>">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>
									</button>
									<button type="button" data-viewport="tablet" title="<?php esc_attr_e( 'Tablet (768px)', 'utility-for-generatepress' ); ?>">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
									</button>
									<button type="button" data-viewport="mobile" title="<?php esc_attr_e( 'Mobile (390px)', 'utility-for-generatepress' ); ?>">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="6" y="2" width="12" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
									</button>
								</div>
							</div>
							<div id="uf-wb-subbar" class="uf-wb-subbar" hidden></div>
							<div class="uf-wb-browser__frames">
								<iframe id="uf-wb-nuance-frame" class="uf-wb-frame" title="<?php esc_attr_e( 'Nuance Workbench Preview', 'utility-for-generatepress' ); ?>"></iframe>
								<iframe id="uf-wb-template-frame" class="uf-wb-frame" title="<?php esc_attr_e( 'Theme Template Preview', 'utility-for-generatepress' ); ?>" hidden></iframe>
								<iframe id="uf-wb-site-frame" class="uf-wb-frame" title="<?php esc_attr_e( 'Live Site Preview', 'utility-for-generatepress' ); ?>" hidden></iframe>
							</div>
						</div>
					</div>

					<aside class="uf-wb-sidebar" aria-label="<?php esc_attr_e( 'Lexicon Sidebar', 'utility-for-generatepress' ); ?>">
						<div class="uf-wb-sidebar__tabs">
							<button type="button" id="uf-wb-tab-styles" class="uf-wb-sidebar__tab is-active"><?php esc_html_e( 'Global Styles', 'utility-for-generatepress' ); ?></button>
							<button type="button" id="uf-wb-tab-tokens" class="uf-wb-sidebar__tab"><?php esc_html_e( 'Design Tokens', 'utility-for-generatepress' ); ?></button>
						</div>
						<div id="uf-wb-toast" class="uf-wb-toast" hidden></div>
						<div id="uf-wb-sidebar-body" class="uf-wb-sidebar__body"></div>
					</aside>
				</div>
			</div>
			<?php
			return;
		endif;
		?>
		<div class="gp-admin-page">
			<?php
			UTILFOGE_Admin_UI::render_page_header(
				__( 'Nuance', 'utility-for-generatepress' ),
				array(
					array( 'key' => 'design_system', 'label' => __( 'Nuance', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-nuance&tab=design_system' ) ),
					array( 'key' => 'json', 'label' => __( 'JSON', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-nuance&tab=json' ) ),
					array( 'key' => 'child_theme', 'label' => __( 'Child Theme', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-nuance&tab=child_theme' ) ),
				),
				$tab
			);
			?>
			<main class="gp-admin-page__main">
				<?php if ( 'saved' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Nuance configuration saved and compiled.', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Invalid JSON payload. Nothing was changed.', 'utility-for-generatepress' ); ?></div>
				<?php endif; ?>

				<?php if ( 'json' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface uf-editor-card">
						<input type="hidden" name="action" value="utilfoge_save_nuance" />
						<input type="hidden" name="save_mode" value="json" />
						<input type="hidden" name="return_tab" value="json" />
						<?php wp_nonce_field( 'utilfoge_save_nuance_nonce' ); ?>
						<div class="uf-editor-card__header">
							<div>
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Config-as-code JSON (nuance.json)', 'utility-for-generatepress' ); ?></h2>
								<p class="uf-editor-hint" style="margin-top:4px;"><?php esc_html_e( 'Includes tokens, global styles, and anti-slop pipeline rules synced with Relay and MCP.', 'utility-for-generatepress' ); ?></p>
							</div>
							<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save Nuance JSON', 'utility-for-generatepress' ); ?></button>
						</div>
						<textarea name="nuance_json" rows="24" class="uf-editor-code-textarea"><?php echo esc_textarea( (string) wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
					</form>

				<?php else : ?>
					<!-- Tab: Child Theme Builder (Build -> Activate) -->
					<?php if ( 'activated' === $child_st ) : ?>
						<?php /* translators: %s: child theme folder slug */ ?>
						<div class="uf-notice-bar"><?php printf( esc_html__( 'Child theme "%s" built and activated. Your parent GeneratePress logo, menus, and Additional CSS were preserved.', 'utility-for-generatepress' ), esc_html( $child_slug ) ); ?></div>
					<?php elseif ( 'built' === $child_st ) : ?>
						<?php /* translators: %s: child theme folder slug */ ?>
						<div class="uf-notice-bar"><?php printf( esc_html__( 'Child theme "%s" built successfully. Activate it under Appearance > Themes whenever ready.', 'utility-for-generatepress' ), esc_html( $child_slug ) ); ?></div>
					<?php elseif ( 'exists' === $child_st ) : ?>
						<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'A non-Utilfoge theme folder with that slug already exists. Choose a different slug so existing files are never overwritten.', 'utility-for-generatepress' ); ?></div>
					<?php elseif ( 'readonly' === $child_st ) : ?>
						<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Direct theme writes are disabled or read-only on this server. Use Download .zip instead.', 'utility-for-generatepress' ); ?></div>
					<?php elseif ( 'invalid' === $child_st ) : ?>
						<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Enter a valid Theme Name and unique Slug (cannot be "generatepress").', 'utility-for-generatepress' ); ?></div>
					<?php endif; ?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface uf-editor-card" id="uf-child-theme-form">
						<input type="hidden" name="action" value="utilfoge_build_child_theme" id="uf-child-form-action" />
						<?php wp_nonce_field( 'utilfoge_build_child_theme' ); ?>
						<div class="uf-editor-card__header">
							<div>
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'GeneratePress child theme builder', 'utility-for-generatepress' ); ?></h2>
								<?php /* translators: %s: active WordPress theme name */ ?>
								<p class="uf-editor-hint" style="margin-top:4px;"><?php printf( esc_html__( 'Active theme: %s. Build and activate a clean GeneratePress child theme with utilfoge-hooks/ ready for file-based PHP hooks.', 'utility-for-generatepress' ), esc_html( $theme->get( 'Name' ) . ( is_child_theme() ? ' (Child Theme)' : ' (Parent)' ) ) ); ?></p>
							</div>
						</div>
						<div class="uf-editor-row-2">
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="uf_child_name"><?php esc_html_e( 'Theme name', 'utility-for-generatepress' ); ?></label>
								<input id="uf_child_name" type="text" name="child_name" class="uf-editor-input" value="GeneratePress Child" required />
							</div>
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="uf_child_slug"><?php esc_html_e( 'Folder slug', 'utility-for-generatepress' ); ?></label>
								<input id="uf_child_slug" type="text" name="child_slug" class="uf-editor-input uf-gb-metabox__mono" value="gp-brand-child" required />
							</div>
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="uf_child_author"><?php esc_html_e( 'Author', 'utility-for-generatepress' ); ?></label>
								<input id="uf_child_author" type="text" name="child_author" class="uf-editor-input" value="WPIDS" />
							</div>
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="uf_child_author_uri"><?php esc_html_e( 'Author URI', 'utility-for-generatepress' ); ?></label>
								<input id="uf_child_author_uri" type="url" name="child_author_uri" class="uf-editor-input" placeholder="https://example.com" />
							</div>
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="uf_child_version"><?php esc_html_e( 'Version', 'utility-for-generatepress' ); ?></label>
								<input id="uf_child_version" type="text" name="child_version" class="uf-editor-input" value="1.0.0" />
							</div>
							<div class="uf-editor-field">
								<label class="uf-editor-label"><?php esc_html_e( 'Theme screenshot (optional)', 'utility-for-generatepress' ); ?></label>
								<div style="display:flex;gap:10px;align-items:center;">
									<input type="hidden" name="child_screenshot_id" id="uf_child_screenshot_id" value="0" />
									<button type="button" class="uf-btn-ghost" id="uf-pick-screenshot-btn"><?php esc_html_e( 'Select image', 'utility-for-generatepress' ); ?></button>
									<span id="uf-screenshot-label" class="uf-editor-hint"><?php esc_html_e( 'Recommended 1200x900 PNG', 'utility-for-generatepress' ); ?></span>
								</div>
							</div>
						</div>
						<div class="uf-editor-field" style="margin-top:14px;">
							<label class="uf-editor-label" for="uf_child_description"><?php esc_html_e( 'Description', 'utility-for-generatepress' ); ?></label>
							<textarea id="uf_child_description" name="child_description" class="uf-editor-textarea" rows="2">Custom GeneratePress child theme built with Utilfoge Foundry.</textarea>
						</div>

						<div class="uf-editor-divider"></div>

						<div class="uf-toggle-row" style="border-top:0;padding:4px 0;">
							<span class="uf-toggle-row__label"><?php esc_html_e( 'Activate immediately after building (copies GeneratePress logo, menus, and Additional CSS).', 'utility-for-generatepress' ); ?></span>
							<input type="checkbox" id="uf_child_activate_now" name="activate_now" value="1" checked="checked" hidden style="display:none !important;" />
							<button type="button" class="gp-switch is-checked" role="switch" aria-checked="true" data-uf-switch="uf_child_activate_now"><span class="gp-switch__knob"></span></button>
						</div>

						<div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;">
							<?php if ( ! $is_readonly ) : ?>
								<button type="submit" class="gp-button gp-button--medium gp-button--primary" onclick="document.getElementById('uf-child-form-action').value='utilfoge_build_child_theme';"><?php esc_html_e( 'Build & activate child theme', 'utility-for-generatepress' ); ?></button>
							<?php endif; ?>
							<button type="submit" class="uf-btn-ghost" onclick="document.getElementById('uf-child-form-action').value='utilfoge_download_child_theme';"><?php esc_html_e( 'Download .zip', 'utility-for-generatepress' ); ?></button>
						</div>
					</form>

					<script>
					(function() {
						var nameEl = document.getElementById('uf_child_name');
						var slugEl = document.getElementById('uf_child_slug');
						if (nameEl && slugEl) {
							nameEl.addEventListener('input', function() {
								if (slugEl.dataset.touched === '1') return;
								slugEl.value = nameEl.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
							});
							slugEl.addEventListener('input', function() { slugEl.dataset.touched = '1'; });
						}

						var pickBtn = document.getElementById('uf-pick-screenshot-btn');
						var idInput = document.getElementById('uf_child_screenshot_id');
						var lbl = document.getElementById('uf-screenshot-label');
						if (pickBtn && window.wp && window.wp.media) {
							pickBtn.addEventListener('click', function() {
								var frame = wp.media({
									title: 'Select Theme Screenshot',
									button: { text: 'Use as Screenshot' },
									multiple: false,
									library: { type: 'image' }
								});
								frame.on('select', function() {
									var att = frame.state().get('selection').first().toJSON();
									if (idInput) idInput.value = att.id || 0;
									if (lbl) lbl.textContent = att.filename || 'Selected';
								});
								frame.open();
							});
						}
					})();
					</script>
				<?php endif; ?>
			</main>
		</div>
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
