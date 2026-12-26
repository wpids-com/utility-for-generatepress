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
	 * Default starter Nuance constitution + anti-slop rules.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'colors'          => array(
				'--accent'     => '#2563eb',
				'--contrast'   => '#111827',
				'--contrast-2' => '#374151',
				'--base'       => '#f9fafb',
				'--base-2'     => '#f3f4f6',
				'--base-3'     => '#ffffff',
			),
			'typography'      => array(
				'--font-sans' => 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
				'--fs-h1'     => 'clamp(2.25rem, 1.8rem + 2.2vw, 3.75rem)',
				'--fs-h2'     => 'clamp(1.75rem, 1.4rem + 1.5vw, 2.75rem)',
				'--fs-h3'     => 'clamp(1.25rem, 1.1rem + 0.8vw, 1.75rem)',
				'--fs-body'   => 'clamp(1rem, 0.96rem + 0.2vw, 1.0625rem)',
			),
			'spacing'         => array(
				'--section-pad-y' => 'clamp(3.5rem, 2.5rem + 4vw, 6.5rem)',
				'--container-max' => '1200px',
				'--container-pad' => '1.5rem',
				'--radius-md'     => '12px',
			),
			'global_styles'   => array(
				'.section'           => 'padding-block: var(--section-pad-y);',
				'.container'         => 'width: min(100% - (var(--container-pad) * 2), var(--container-max)); margin-inline: auto;',
				'.wpids-btn-primary' => 'display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.85rem 1.5rem; border-radius: var(--radius-md); background: var(--accent); color: #ffffff; font-weight: 600; text-decoration: none;',
				'.wpids-btn-ghost'   => 'display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.85rem 1.5rem; border-radius: var(--radius-md); border: 1px solid #d1d5db; background: transparent; color: var(--contrast); font-weight: 600; text-decoration: none;',
				'.wpids-card'        => 'background: var(--base-3); border: 1px solid #e5e7eb; border-radius: var(--radius-md); padding: 1.5rem;',
				'.wpids-badge'       => 'display: inline-flex; align-items: center; padding: 0.25rem 0.75rem; border-radius: 999px; background: var(--base-2); color: var(--contrast-2); font-size: 0.8125rem; font-weight: 600;',
				'.wpids-grid-3'      => 'display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1.5rem;',
			),
			'anti_slop_rules' => array(
				'Class-first authoring: apply Lexicon/Nuance utility classes before inline block styles.',
				'Token discipline: reference var(--accent), var(--contrast), var(--base-*), and fluid clamp() tokens instead of raw hardcoded hex or px values.',
				'Root-relative internal URLs: never hardcode primary domains inside href, src, or CSS url().',
				'Semantic hierarchy: exactly one H1 per page, ordered H2-H4 structure, explicit accessible button/link labels.',
				'Clean layout rhythm: maintain consistent container width, section vertical padding, and WCAG AA contrast ratios.',
				'Navigation resilience: use semantic CSS classes on menu items instead of positional :nth-child() selectors.',
				'Zero fake placeholders: write domain-specific copy or clearly marked brief fields instead of generic lorem ipsum.',
			),
			'nuance_hash'     => '',
			'updated_at'      => '',
		);
	}

	/**
	 * Load current Nuance config merged with defaults.
	 *
	 * @return array
	 */
	public static function get_config() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::get_defaults(), $saved );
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
	 * Persist Nuance config and update its hash.
	 *
	 * @param array $incoming Incoming partial or full config.
	 * @return array Saved config.
	 */
	public static function save_config( $incoming ) {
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
		return $next;
	}

	/**
	 * Default class-first Blocks Elements UI library.
	 *
	 * @return array<int, array>
	 */
	public static function get_default_components() {
		return array(
			array(
				'slug'        => 'header',
				'label'       => 'Header',
				'category'    => 'Layout',
				'description' => 'Responsive site header bar with brand slot and primary navigation CTA.',
				'blocks'      => "<!-- wp:group {\"className\":\"section\",\"style\":{\"spacing\":{\"padding\":{\"top\":\"1rem\",\"bottom\":\"1rem\"}}}} -->\n<div class=\"wp-block-group section\"><div class=\"container\" style=\"display:flex;align-items:center;justify-content:space-between;gap:1.5rem;\"><strong>Brand Name</strong><nav style=\"display:flex;gap:1.25rem;\"><a href=\"/\">Home</a><a href=\"/services/\">Services</a><a href=\"/about/\">About</a></nav><a class=\"wpids-btn-primary\" href=\"/contact/\">Get Started</a></div></div>\n<!-- /wp:group -->",
			),
			array(
				'slug'        => 'footer',
				'label'       => 'Footer',
				'category'    => 'Layout',
				'description' => 'Clean 3-column classic footer using Nuance surface tokens.',
				'blocks'      => "<!-- wp:group {\"className\":\"section\"} -->\n<div class=\"wp-block-group section\"><div class=\"container wpids-grid-3\"><div><h3>Brand Name</h3><p>Short positioning statement for your audience.</p></div><div><h3>Links</h3><p><a href=\"/about/\">About</a><br><a href=\"/services/\">Services</a></p></div><div><h3>Contact</h3><p><a href=\"/contact/\">Start a conversation</a></p></div></div></div>\n<!-- /wp:group -->",
			),
			array(
				'slug'        => 'hero',
				'label'       => 'Hero',
				'category'    => 'Section',
				'description' => 'High-clarity hero block with badge, fluid H1, lead copy, and dual CTAs.',
				'blocks'      => "<!-- wp:group {\"className\":\"section\"} -->\n<div class=\"wp-block-group section\"><div class=\"container\"><span class=\"wpids-badge\">New Release</span><h1 style=\"font-size:var(--fs-h1);margin-top:0.75rem;\">Build fast, class-first WordPress sites</h1><p style=\"font-size:var(--fs-body);max-width:58ch;color:var(--contrast-2);\">Deliver sharp typography, accessible contrast, and reusable sections using shared Design System tokens.</p><div style=\"display:flex;gap:0.75rem;flex-wrap:wrap;margin-top:1.5rem;\"><a class=\"wpids-btn-primary\" href=\"/contact/\">Start Building</a><a class=\"wpids-btn-ghost\" href=\"/docs/\">Explore Docs</a></div></div></div>\n<!-- /wp:group -->",
			),
			array(
				'slug'        => 'button',
				'label'       => 'Button',
				'category'    => 'Element',
				'description' => 'Primary and ghost button pair powered by .wpids-btn-primary and .wpids-btn-ghost.',
				'blocks'      => "<!-- wp:html -->\n<div style=\"display:flex;gap:0.75rem;flex-wrap:wrap;\"><a class=\"wpids-btn-primary\" href=\"#\">Primary Action</a><a class=\"wpids-btn-ghost\" href=\"#\">Secondary Action</a></div>\n<!-- /wp:html -->",
			),
			array(
				'slug'        => 'card',
				'label'       => 'Card',
				'category'    => 'Element',
				'description' => 'Reusable bordered content card using .wpids-card and token radii.',
				'blocks'      => "<!-- wp:group {\"className\":\"wpids-card\"} -->\n<div class=\"wp-block-group wpids-card\"><h3>Card Title</h3><p>Concise supporting description highlighting a single core benefit or deliverable.</p><a class=\"wpids-btn-ghost\" href=\"#\">Learn more</a></div>\n<!-- /wp:group -->",
			),
			array(
				'slug'        => 'feature-grid',
				'label'       => 'Feature Grid',
				'category'    => 'Section',
				'description' => 'Responsive 3-column feature card grid using .wpids-grid-3.',
				'blocks'      => "<!-- wp:group {\"className\":\"section\"} -->\n<div class=\"wp-block-group section\"><div class=\"container\"><h2 style=\"font-size:var(--fs-h2);\">Core Capabilities</h2><div class=\"wpids-grid-3\" style=\"margin-top:1.5rem;\"><div class=\"wpids-card\"><h3>Consistent Tokens</h3><p>Keep colors, typography, and spacing unified across every page.</p></div><div class=\"wpids-card\"><h3>Lean Output</h3><p>Ship semantic markup with minimal DOM depth and fast rendering.</p></div><div class=\"wpids-card\"><h3>AI Ready</h3><p>Expose exact rules and classes via the Nuance manifest.</p></div></div></div></div>\n<!-- /wp:group -->",
			),
			array(
				'slug'        => 'pricing',
				'label'       => 'Pricing',
				'category'    => 'Section',
				'description' => '3-tier pricing comparison grid with clear hierarchy and primary CTA.',
				'blocks'      => "<!-- wp:group {\"className\":\"section\"} -->\n<div class=\"wp-block-group section\"><div class=\"container\"><div class=\"wpids-grid-3\"><div class=\"wpids-card\"><span class=\"wpids-badge\">Starter</span><h3>\$29/mo</h3><p>Essential setup for focused single-site launches.</p><a class=\"wpids-btn-ghost\" href=\"#\">Choose Starter</a></div><div class=\"wpids-card\" style=\"border-color:var(--accent);\"><span class=\"wpids-badge\">Growth</span><h3>\$79/mo</h3><p>Full workflow suite for scaling content teams.</p><a class=\"wpids-btn-primary\" href=\"#\">Choose Growth</a></div><div class=\"wpids-card\"><span class=\"wpids-badge\">Studio</span><h3>\$149/mo</h3><p>Multi-site governance and priority support.</p><a class=\"wpids-btn-ghost\" href=\"#\">Choose Studio</a></div></div></div></div>\n<!-- /wp:group -->",
			),
			array(
				'slug'        => 'form',
				'label'       => 'Form',
				'category'    => 'Element',
				'description' => 'Accessible contact form layout ready for your form action or plugin hook.',
				'blocks'      => "<!-- wp:html -->\n<form class=\"wpids-card\" style=\"display:grid;gap:1rem;max-width:560px;\"><label>Name<input type=\"text\" name=\"name\" style=\"width:100%;padding:0.65rem 0.75rem;border:1px solid #d1d5db;border-radius:8px;margin-top:0.25rem;\" /></label><label>Email<input type=\"email\" name=\"email\" style=\"width:100%;padding:0.65rem 0.75rem;border:1px solid #d1d5db;border-radius:8px;margin-top:0.25rem;\" /></label><label>Message<textarea name=\"message\" rows=\"4\" style=\"width:100%;padding:0.65rem 0.75rem;border:1px solid #d1d5db;border-radius:8px;margin-top:0.25rem;\"></textarea></label><button type=\"submit\" class=\"wpids-btn-primary\">Send Message</button></form>\n<!-- /wp:html -->",
			),
			array(
				'slug'        => 'faq',
				'label'       => 'FAQ',
				'category'    => 'Section',
				'description' => 'Semantic HTML details/summary accordion with zero JavaScript overhead.',
				'blocks'      => "<!-- wp:group {\"className\":\"section\"} -->\n<div class=\"wp-block-group section\"><div class=\"container\" style=\"max-width:780px;\"><h2 style=\"font-size:var(--fs-h2);\">Frequently Asked Questions</h2><details class=\"wpids-card\" style=\"margin-top:1rem;\"><summary style=\"font-weight:600;cursor:pointer;\">How do global classes stay consistent?</summary><p style=\"margin-top:0.75rem;\">All reusable styles are defined once in Lexicon and referenced across blocks.</p></details><details class=\"wpids-card\" style=\"margin-top:0.75rem;\"><summary style=\"font-weight:600;cursor:pointer;\">Can I customize tokens later?</summary><p style=\"margin-top:0.75rem;\">Yes. Updating a token updates every component referencing var(--token).</p></details></div></div>\n<!-- /wp:group -->",
			),
			array(
				'slug'        => 'cta',
				'label'       => 'CTA',
				'category'    => 'Section',
				'description' => 'Focused call-to-action banner converting readers with one strong action.',
				'blocks'      => "<!-- wp:group {\"className\":\"section\"} -->\n<div class=\"wp-block-group section\"><div class=\"container wpids-card\" style=\"display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1.5rem;\"><div><h2 style=\"font-size:var(--fs-h2);margin:0;\">Ready to launch your next page?</h2><p style=\"margin:0.5rem 0 0;color:var(--contrast-2);\">Start from clean, token-backed components and ship with confidence.</p></div><a class=\"wpids-btn-primary\" href=\"/contact/\">Get Started</a></div></div>\n<!-- /wp:group -->",
			),
		);
	}

	/**
	 * Load saved components merged with defaults.
	 *
	 * @return array<int, array>
	 */
	public static function get_components() {
		$saved = get_option( self::COMPONENTS_OPTION, array() );
		if ( ! is_array( $saved ) || empty( $saved ) ) {
			return self::get_default_components();
		}
		return array_values( $saved );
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

		return array(
			'schema'          => 'utilfoge-nuance-manifest/v1',
			'version'         => UTILFOGE_VERSION,
			'nuance_hash'     => $cfg['nuance_hash'] ?: self::compute_hash( $cfg ),
			'anti_slop_rules' => $cfg['anti_slop_rules'],
			'tokens'          => array(
				'colors'     => $cfg['colors'],
				'typography' => $cfg['typography'],
				'spacing'    => $cfg['spacing'],
			),
			'global_classes'  => array_values( $global_classes ),
			'components'      => $component_catalog,
			'theme_templates' => $template_catalog,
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

		if ( ! empty( $cfg['global_styles'] ) && is_array( $cfg['global_styles'] ) ) {
			foreach ( $cfg['global_styles'] as $selector => $rules ) {
				$clean_selector = wp_strip_all_tags( $selector );
				$clean_rules    = wp_strip_all_tags( $rules );
				if ( '' !== $clean_selector && '' !== $clean_rules ) {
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
		add_action( 'admin_post_utilfoge_save_nuance', array( $this, 'handle_admin_save' ) );
		add_action( 'admin_post_utilfoge_build_child_theme', array( $this, 'handle_build_child_theme' ) );
		add_action( 'admin_post_utilfoge_download_child_theme', array( $this, 'handle_download_child_theme' ) );
		add_action( 'wp_head', array( $this, 'output_inline_css' ), 25 );
		// Use enqueue_block_assets so CSS loads inside WP 6.7+/7.2's iframe[name="editor-canvas"]!
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_editor_canvas_css' ), 25 );
	}

	/**
	 * Enqueue Nuance Workbench assets on Design System tab and Media Library on Child Theme tab.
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
		if ( 'design_system' !== $tab ) {
			return;
		}

		wp_enqueue_style(
			'utilfoge-nuance-workbench',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-nuance-workbench.css',
			array( 'utilfoge-admin-common' ),
			UTILFOGE_VERSION
		);

		wp_enqueue_script(
			'utilfoge-nuance-workbench',
			UTILFOGE_PLUGIN_URL . 'assets/js/utilfoge-nuance-workbench.js',
			array(),
			UTILFOGE_VERSION,
			true
		);

		$cfg         = self::get_config();
		$site_url    = home_url( '/' );
		$display_url = preg_replace( '#^https?://#i', '', $site_url );

		wp_localize_script(
			'utilfoge-nuance-workbench',
			'utilfogeNuanceWorkbenchData',
			array(
				'classes'        => class_exists( 'UTILFOGE_Lexicon_Module' ) ? UTILFOGE_Lexicon_Module::get_autocomplete_classes() : array(),
				'tokens'         => array(
					'colors'     => $cfg['colors'],
					'typography' => $cfg['typography'],
					'spacing'    => $cfg['spacing'],
				),
				'components'     => self::get_components(),
				'rules'          => $cfg['anti_slop_rules'],
				'nuanceHash'     => $cfg['nuance_hash'] ?: self::compute_hash( $cfg ),
				'sitePreviewUrl' => add_query_arg( 'utilfoge_preview', '1', $site_url ),
				'siteDisplayUrl' => $display_url,
				'restRoot'       => esc_url_raw( rest_url() ),
				'saveStylePath'  => UTILFOGE_Bridge::REST_NAMESPACE . '/lexicon/save-style',
				'saveTokensPath' => UTILFOGE_Bridge::REST_NAMESPACE . '/lexicon/save-tokens',
				'restNonce'      => wp_create_nonce( 'wp_rest' ),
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
		$raw_slug = isset( $_POST['child_slug'] ) ? (string) wp_unslash( $_POST['child_slug'] ) : $name;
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
		@unlink( $tmp_zip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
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

		if ( 'design_system' === $tab ) :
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
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=design_system' ) ); ?>" class="is-active"><?php esc_html_e( 'Design System', 'utility-for-generatepress' ); ?></a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=blocks_elements' ) ); ?>"><?php esc_html_e( 'Blocks Elements', 'utility-for-generatepress' ); ?></a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=theme_templates' ) ); ?>"><?php esc_html_e( 'Theme Templates', 'utility-for-generatepress' ); ?></a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=json' ) ); ?>"><?php esc_html_e( 'JSON', 'utility-for-generatepress' ); ?></a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=child_theme' ) ); ?>"><?php esc_html_e( 'Child Theme', 'utility-for-generatepress' ); ?></a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-foundry' ) ); ?>"><?php esc_html_e( '← Foundry', 'utility-for-generatepress' ); ?></a>
						</nav>
					</div>
					<div class="uf-wb-topbar__right">
						<div class="uf-wb-segmented" role="group" aria-label="<?php esc_attr_e( 'Canvas mode', 'utility-for-generatepress' ); ?>">
							<button type="button" id="uf-wb-mode-stylebook" class="is-active"><?php esc_html_e( 'Style Book', 'utility-for-generatepress' ); ?></button>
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
								<div class="uf-wb-browser__url" id="uf-wb-browser-url"><?php echo esc_html( $site_display . ' (Style Book)' ); ?></div>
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
							<div class="uf-wb-browser__frames">
								<iframe id="uf-wb-stylebook-frame" class="uf-wb-frame" title="<?php esc_attr_e( 'Nuance Style Book Preview', 'utility-for-generatepress' ); ?>"></iframe>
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
		<div class="utilfoge-dashboard-header">
			<div class="utilfoge-dashboard-header__title">
				<h1>
					<?php echo UTILFOGE_Core::get_brand_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?>
					<?php esc_html_e( 'Nuance', 'utility-for-generatepress' ); ?>
				</h1>
			</div>
			<div class="utilfoge-dashboard-header__nav">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=design_system' ) ); ?>" class="<?php echo 'design_system' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Design System', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=blocks_elements' ) ); ?>" class="<?php echo 'blocks_elements' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Blocks Elements', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=theme_templates' ) ); ?>" class="<?php echo 'theme_templates' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Theme Templates', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=json' ) ); ?>" class="<?php echo 'json' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'JSON', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-nuance&tab=child_theme' ) ); ?>" class="<?php echo 'child_theme' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Child Theme', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-foundry' ) ); ?>"><?php esc_html_e( '← Foundry', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>

		<div class="wrap" style="margin-top:0;">
			<div class="utilfoge-dashboard-content">
				<?php if ( 'saved' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Nuance configuration saved and compiled.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Invalid JSON payload. Nothing was changed.', 'utility-for-generatepress' ); ?></p></div>
				<?php endif; ?>

				<?php if ( 'blocks_elements' === $tab ) : ?>
					<div class="utilfoge-card">
						<div class="utilfoge-card__header">
							<div>
								<h2><?php esc_html_e( 'Blocks Elements Library', 'utility-for-generatepress' ); ?></h2>
								<p><?php esc_html_e( 'Class-first UI library components ready for one-click insert inside the Block Editor Nuance sidebar.', 'utility-for-generatepress' ); ?></p>
							</div>
						</div>
						<div class="utilfoge-card__body">
							<div class="utilfoge-table-wrap">
								<table class="widefat striped">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Component', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Slug', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Category', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Description', 'utility-for-generatepress' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $components as $comp ) : ?>
											<tr>
												<td><strong><?php echo esc_html( $comp['label'] ); ?></strong></td>
												<td><code><?php echo esc_html( $comp['slug'] ); ?></code></td>
												<td><span class="utilfoge-pill utilfoge-pill--muted"><?php echo esc_html( $comp['category'] ); ?></span></td>
												<td><?php echo esc_html( $comp['description'] ); ?></td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-card">
						<input type="hidden" name="action" value="utilfoge_save_nuance" />
						<input type="hidden" name="save_mode" value="components" />
						<input type="hidden" name="return_tab" value="blocks_elements" />
						<?php wp_nonce_field( 'utilfoge_save_nuance_nonce' ); ?>
						<div class="utilfoge-card__header">
							<div>
								<h2><?php esc_html_e( 'Customize Component Catalog (JSON)', 'utility-for-generatepress' ); ?></h2>
								<p><?php esc_html_e( 'Add, update, or export your class-first block templates as JSON.', 'utility-for-generatepress' ); ?></p>
							</div>
						</div>
						<div class="utilfoge-card__body">
							<textarea name="components_json" rows="16" class="utilfoge-snippet-area"><?php echo esc_textarea( (string) wp_json_encode( $components, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
							<div class="utilfoge-form-footer">
								<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Components', 'utility-for-generatepress' ); ?></button>
							</div>
						</div>
					</form>

				<?php elseif ( 'theme_templates' === $tab ) : ?>
					<div class="utilfoge-card">
						<div class="utilfoge-card__header">
							<div>
								<h2><?php esc_html_e( 'Classic Theme Templates', 'utility-for-generatepress' ); ?></h2>
								<p><?php esc_html_e( 'Create classic GeneratePress template overrides backed by Inlay Blocks and native GP hooks.', 'utility-for-generatepress' ); ?></p>
							</div>
						</div>
						<div class="utilfoge-card__body">
							<div class="utilfoge-table-wrap">
								<table class="widefat striped">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Template', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Recommended Hook', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Location', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Purpose', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Action', 'utility-for-generatepress' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $templates as $tpl ) : ?>
											<tr>
												<td><strong><?php echo esc_html( $tpl['label'] ); ?></strong></td>
												<td><code><?php echo esc_html( $tpl['hook'] ); ?></code></td>
												<td><span class="utilfoge-pill utilfoge-pill--info"><?php echo esc_html( $tpl['location'] ); ?></span></td>
												<td><?php echo esc_html( $tpl['desc'] ); ?></td>
												<td>
													<a class="components-button is-secondary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . UTILFOGE_Hook_Module::POST_TYPE . '&inlay_type=block' ) ); ?>">
														<?php esc_html_e( 'Create Inlay Block', 'utility-for-generatepress' ); ?>
													</a>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

				<?php elseif ( 'json' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-card">
						<input type="hidden" name="action" value="utilfoge_save_nuance" />
						<input type="hidden" name="save_mode" value="json" />
						<input type="hidden" name="return_tab" value="json" />
						<?php wp_nonce_field( 'utilfoge_save_nuance_nonce' ); ?>
						<div class="utilfoge-card__header">
							<div>
								<h2><?php esc_html_e( 'Config-as-Code JSON (nuance.json)', 'utility-for-generatepress' ); ?></h2>
								<p><?php esc_html_e( 'Includes tokens, global styles, and anti-slop pipeline rules synced with Relay and MCP.', 'utility-for-generatepress' ); ?></p>
							</div>
						</div>
						<div class="utilfoge-card__body">
							<textarea name="nuance_json" rows="22" class="utilfoge-snippet-area"><?php echo esc_textarea( (string) wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
							<div class="utilfoge-form-footer">
								<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Nuance JSON', 'utility-for-generatepress' ); ?></button>
							</div>
						</div>
					</form>

				<?php else : ?>
					<!-- Tab: Child Theme Builder (Build -> Activate) -->
					<?php if ( 'activated' === $child_st ) : ?>
						<div class="utilfoge-notice-success"><p><?php printf( esc_html__( 'Child theme "%s" built and activated! Your parent GeneratePress logo, menus, and Additional CSS were preserved.', 'utility-for-generatepress' ), esc_html( $child_slug ) ); ?></p></div>
					<?php elseif ( 'built' === $child_st ) : ?>
						<div class="utilfoge-notice-success"><p><?php printf( esc_html__( 'Child theme "%s" built successfully. Activate it under Appearance > Themes whenever ready.', 'utility-for-generatepress' ), esc_html( $child_slug ) ); ?></p></div>
					<?php elseif ( 'exists' === $child_st ) : ?>
						<div class="utilfoge-notice-warning"><p><?php esc_html_e( 'A non-Utilfoge theme folder with that slug already exists. Choose a different slug so existing files are never overwritten.', 'utility-for-generatepress' ); ?></p></div>
					<?php elseif ( 'readonly' === $child_st ) : ?>
						<div class="utilfoge-notice-warning"><p><?php esc_html_e( 'Direct theme writes are disabled or read-only on this server. Use Download .zip instead.', 'utility-for-generatepress' ); ?></p></div>
					<?php elseif ( 'invalid' === $child_st ) : ?>
						<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Enter a valid Theme Name and unique Slug (cannot be "generatepress").', 'utility-for-generatepress' ); ?></p></div>
					<?php endif; ?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-card" id="uf-child-theme-form">
						<input type="hidden" name="action" value="utilfoge_build_child_theme" id="uf-child-form-action" />
						<?php wp_nonce_field( 'utilfoge_build_child_theme' ); ?>
						<div class="utilfoge-card__header">
							<div>
								<h2><?php esc_html_e( 'GeneratePress Child Theme Builder', 'utility-for-generatepress' ); ?></h2>
								<p><?php printf( esc_html__( 'Active theme: %s. Build and activate a clean GeneratePress child theme with utilfoge-hooks/ ready for file-based PHP hooks.', 'utility-for-generatepress' ), esc_html( $theme->get( 'Name' ) . ( is_child_theme() ? ' (Child Theme)' : ' (Parent)' ) ) ); ?></p>
							</div>
						</div>
						<div class="utilfoge-card__body">
							<div class="utilfoge-form-grid">
								<div class="utilfoge-field">
									<label for="uf_child_name"><?php esc_html_e( 'Theme Name', 'utility-for-generatepress' ); ?></label>
									<input id="uf_child_name" type="text" name="child_name" value="GeneratePress Child" required />
								</div>
								<div class="utilfoge-field">
									<label for="uf_child_slug"><?php esc_html_e( 'Folder Slug', 'utility-for-generatepress' ); ?></label>
									<input id="uf_child_slug" type="text" name="child_slug" value="gp-brand-child" required />
								</div>
								<div class="utilfoge-field">
									<label for="uf_child_author"><?php esc_html_e( 'Author', 'utility-for-generatepress' ); ?></label>
									<input id="uf_child_author" type="text" name="child_author" value="WPIDS" />
								</div>
								<div class="utilfoge-field">
									<label for="uf_child_author_uri"><?php esc_html_e( 'Author URI', 'utility-for-generatepress' ); ?></label>
									<input id="uf_child_author_uri" type="url" name="child_author_uri" placeholder="https://example.com" />
								</div>
								<div class="utilfoge-field">
									<label for="uf_child_version"><?php esc_html_e( 'Version', 'utility-for-generatepress' ); ?></label>
									<input id="uf_child_version" type="text" name="child_version" value="1.0.0" />
								</div>
								<div class="utilfoge-field">
									<label><?php esc_html_e( 'Theme Screenshot (optional)', 'utility-for-generatepress' ); ?></label>
									<div style="display:flex;gap:8px;align-items:center;">
										<input type="hidden" name="child_screenshot_id" id="uf_child_screenshot_id" value="0" />
										<button type="button" class="components-button is-secondary" id="uf-pick-screenshot-btn"><?php esc_html_e( 'Select Image', 'utility-for-generatepress' ); ?></button>
										<span id="uf-screenshot-label" class="description"><?php esc_html_e( 'Recommended 1200x900 PNG', 'utility-for-generatepress' ); ?></span>
									</div>
								</div>
							</div>
							<div class="utilfoge-field" style="margin-top:16px;">
								<label for="uf_child_description"><?php esc_html_e( 'Description', 'utility-for-generatepress' ); ?></label>
								<textarea id="uf_child_description" name="child_description" rows="2">Custom GeneratePress child theme built with Utilfoge Foundry.</textarea>
							</div>

							<div style="margin-top:16px;">
								<label><input type="checkbox" name="activate_now" value="1" checked="checked" /> <?php esc_html_e( 'Activate immediately after building (automatically copies GeneratePress logo, menus, and Additional CSS).', 'utility-for-generatepress' ); ?></label>
							</div>

							<div class="utilfoge-form-footer" style="display:flex;gap:10px;flex-wrap:wrap;">
								<?php if ( ! $is_readonly ) : ?>
									<button type="submit" class="components-button is-primary" onclick="document.getElementById('uf-child-form-action').value='utilfoge_build_child_theme';"><?php esc_html_e( 'Build & Activate Child Theme', 'utility-for-generatepress' ); ?></button>
								<?php endif; ?>
								<button type="submit" class="components-button is-secondary" onclick="document.getElementById('uf-child-form-action').value='utilfoge_download_child_theme';"><?php esc_html_e( 'Download .zip', 'utility-for-generatepress' ); ?></button>
							</div>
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
			</div>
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
