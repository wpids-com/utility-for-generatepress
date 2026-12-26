=== Utilfoge - Utility for GeneratePress ===
Contributors: wpids
Tags: generatepress, generateblocks, design tokens, dark mode, fluid typography
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.0-beta.1
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Enhance GeneratePress and GenerateBlocks with design tokens, customizer sync, dark mode, fluid typography, and site migration tools.

== Description ==

**Utility for GeneratePress** is the complete **GeneratePress Utility** and **GenerateBlocks** design system companion for WordPress developers, agencies, and site builders. It bridges the gap between the **GeneratePress Customizer** and **GenerateBlocks Pro Design Tokens** and **Global Styles**, while adding native **Color Management**, automatic **Color Shades**, a **Gradient Palette** builder, **Fluid Typography**, **Dark Mode**, and one-click **GP Export / GP Import** and **GenerateBlocks Export / Import** tools — with zero frontend bloat.

Whether you use the free GeneratePress theme, **GP Premium**, **GenerateBlocks**, or **GenerateBlocks Pro**, every module integrates directly into the native WordPress Customizer and Gutenberg block editor.

= 🔗 Customizer Sync & Design Token Sync (New!) =

Keep your **GeneratePress Customizer** and **GenerateBlocks Pro Design Tokens** (`2.8.0+`) in sync without duplicate setup:

* **Two-Way GP Global Colors ↔ Design Tokens Sync**: Saving the GeneratePress Customizer automatically creates and updates matching color **Design Tokens** under the `GeneratePress` category in GenerateBlocks Pro. Updating those token values in the GenerateBlocks Design Tokens panel syncs changes right back to your GeneratePress Global Colors.
* **Color Shades & Variants Token Sync**: Automatically exposes all generated **Color Shades**, tints (`10–90`), and color harmony tokens from **Color Management** under the `Variants` category in GenerateBlocks Design Tokens.
* **Fluid Typography Token Sync**: Automatically registers your `--utilfoge-step-*` `clamp()` scale as `unit` **Design Tokens** scoped to `fontSize` under the `Fluid Typography` category for one-click selection inside GenerateBlocks typography controls.
* **One-Click "Sync Now" & Safe Checksum Architecture**: Trigger a manual sync anytime from **Appearance > Utility**. Built on GenerateBlocks Pro's native `:root` checksum validation and snapshot history — user-created tokens are never overwritten or deleted.
* **Gutenberg Editor CSS Sync**: Automatically enqueues your active Child Theme stylesheet and Customizer Additional CSS inside the Gutenberg block editor for a true WYSIWYG editing experience (works with or without GenerateBlocks Pro).

= 🎨 Color Management, Color Shades & Harmony Variants =

Build a complete design system palette directly from your **GeneratePress Global Colors**:

* **Automatic Color Shades & Tints (`10–90`)**: Generate full 9-step lightness scales (`--slug-10` through `--slug-90`) from any base color in your palette.
* **Mathematical Color Harmonies**: Generate Complementary, Triadic, Analogous, and Split-Complementary color variables with one click.
* **Bulk CSS Variable Import**: Paste any `:root` CSS block to parse, map, and import colors straight into GeneratePress Global Colors and **Design Tokens**.

= 🌈 Gradient Palette & Native theme.json Presets =

* **Visual Drag-and-Drop Gradient Palette Builder**: Create linear and radial CSS gradients using the native WordPress React ColorPicker with full alpha transparency support.
* **Native Gutenberg & theme.json Integration**: Automatically injects custom gradients as native WordPress presets (`--wp--preset--gradient--*`) plus `.has-{slug}-gradient-text` and `.has-{slug}-gradient-border` utility classes with dark mode variant support.

= 📐 Fluid Typography & Responsive clamp() Wizard =

* **Zero-Media-Query Fluid Typography**: Automatically calculate responsive font sizes using CSS `clamp()` based on your base size, min/max viewport widths, and modular scale ratios (Minor Third, Major Third, Perfect Fourth, Golden Ratio, or custom).
* **Automatic Heading & Token Mapping**: Maps `--utilfoge-step--1` through `--utilfoge-step-8` to `body` and `h1–h6`, and syncs them directly to **GenerateBlocks Pro Design Tokens**.

= 🌙 Dynamic Dark Mode & HSL Contrast Engine =

* **Zero-Duplication CSS Variable Override**: Overrides your existing GeneratePress Global Colors inside the `.dark` scope so every block using `var(--contrast)`, `var(--base)`, or **Design Tokens** adapts to Dark Mode automatically.
* **HSL Contrast Boosting & Auto-Desaturation**: Automatically calculates eye-friendly dark counterparts for your entire color palette.
* **Dark Mode Logo Replacement**: Dedicated Customizer controls for desktop, mobile header, and GP Premium sticky navigation dark mode logos with zero-FOUC early script execution.

= 📦 GP Export / GP Import & GenerateBlocks Export / Import =

A complete backup and migration toolkit for **GeneratePress** and **GenerateBlocks**:

* **GP Export & GP Import**: Export and import GeneratePress theme settings, Global Colors, Typography, and customizer configurations.
* **GP Elements Export/Import**: Backup and migrate custom **GeneratePress Elements** (`gp_elements` — Block, Header, Hook, and Layout Elements) across sites.
* **GenerateBlocks Export & GenerateBlocks Import**: Migrate **Global Styles**, **Design Tokens** (`gb_style_tokens`), **Style Categories**, **Local Patterns**, **Asset Library SVGs & Icons**, **Overlay Panels**, **Display Conditions**, **Forms**, and **Editor Access Profiles** with automatic CSS cache rebuilding.
* **GeneratePress Brand Tool `theme.json` Import**: Import palettes and typography directly from `theme.json` files.

= ⚡ Performance-First Philosophy =

Zero bloat, zero external framework dependencies. Every module is individually toggleable under **Appearance > Utility**, uses native WordPress React components in the admin, and outputs ultra-clean CSS variables on the frontend.

= 🤖 WPIDS Bridge v2, Local MCP Server & Auto-Fallback Modules (2.0 Beta) =

* **Dual-Mode MCP & WordPress Abilities**: Registers native abilities via `wp_register_ability()` (WordPress 6.9+) and exposes a built-in Streamable HTTP JSON-RPC 2.0 MCP endpoint at `/wp-json/utilfoge/v1/mcp` compatible with Antigravity, Claude Code, Codex, and OpenCode.
* **Pro-First Zero-Conflict Auto-Fallback**: `UTILFOGE_Hook_Module` (Gutenberg-powered GeneratePress Hooks) activates only when GP Premium is inactive; `UTILFOGE_Nuance_Module` (Style Book, Design Tokens & Global Styles) activates only when GenerateBlocks Pro is inactive. Both yield immediately if Pro plugins are activated.
* **Plugin-Level Safety Snapshots & Pending Approvals**: Every mutating REST/MCP call captures a pre-write snapshot (`{prefix}utilfoge_snapshots`) with one-click rollback. Publish requests from non-admin tokens are saved as drafts and queued in **Appearance > Utility** for admin approval.
* **Selective Content Model**: Config-as-Code CPTs & Taxonomies, lightweight Option Pages, Site Conversion Profile (`wpids_site_profile`), and Field Bridge for ACF/SCF, Meta Box, and native `post_meta`.

= 🌐 External Services & Privacy Disclosure =

This plugin makes **zero** automatic outbound HTTP requests and sends **no** background telemetry. When the **WPIDS Bridge v2** or **Local MCP Server** module is enabled by an administrator, the plugin exposes authenticated REST endpoints on your own WordPress site so you can optionally connect your own AI coding agent (Antigravity, Claude Code, Codex, OpenCode) or the optional [My WPIDS](https://my.wpids.com) control plane ([Privacy Policy](https://wpids.com/privacy-policy/)). Your site continues operating 100% independently if any external client is disconnected.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/utility-for-generatepress` directory, or install the plugin through the WordPress Plugins screen directly.
2. Activate **Utility for GeneratePress** through the **Plugins** screen in WordPress.
3. Navigate to **Appearance > Utility** to toggle modules, run **Customizer Sync**, or use the **GP / GenerateBlocks Export & Import** tools.

== Frequently Asked Questions ==

= How does Customizer Sync and Design Token Sync work with GenerateBlocks Pro? =
When **GenerateBlocks Pro 2.8.0+** is active, the **Customizer Sync** module connects the GeneratePress Customizer with GenerateBlocks Design Tokens. Your **GeneratePress Global Colors** sync two-way with the `GeneratePress` token category, while **Color Shades / Variants** (`--slug-10` to `--slug-90`, harmonies) and **Fluid Typography** steps (`--utilfoge-step-*`) sync one-way into the `Variants` and `Fluid Typography` categories. If GenerateBlocks Pro is not installed, Customizer Sync continues to work as an Editor CSS Sync tool for Gutenberg.

= Does this plugin require GeneratePress Premium or GenerateBlocks Pro? =
No! It only requires the free **GeneratePress** theme. However, it deeply integrates with **GP Premium** (Elements, Sticky Navigation Dark Mode Logo) and **GenerateBlocks / GenerateBlocks Pro** (Design Tokens, Global Styles, Local Patterns, Forms, and Asset Library migration) when they are active.

= How do Color Management and Color Shades work? =
Inside the Customizer, the **Color Management** module lets you select any GeneratePress Global Color (or import `:root` CSS variables) and automatically generate 9-step **Color Shades** and tints (`10` through `90`), harmony variants, and dark mode counterparts. All generated variables are immediately available in Gutenberg and synced to GenerateBlocks Design Tokens.

= Can I use this for GP Export, GP Import, and GP Elements Export/Import? =
Yes! The built-in **Export / Import** module lets you perform a selective or full **GP Export** and **GP Import** — including GeneratePress theme settings, Global Colors, Fluid Typography, and **GP Elements Export/Import** (`gp_elements`) — in a single JSON file.

= Does it support GenerateBlocks Export, GenerateBlocks Import, and Global Styles? =
Yes! You can export and import **GenerateBlocks Global Styles**, **Design Tokens**, **Style Categories**, **Local Patterns**, **SVG Shapes & Icons**, **Display Conditions**, **Overlay Panels**, **Forms**, and **Editor Access Profiles** with automatic dynamic CSS cache regeneration on import.

= How does the Dynamic Dark Mode work with Global Colors and Design Tokens? =
Instead of creating separate dark classes for every block, our Dark Mode engine overrides your original CSS variables (`--contrast`, `--base`, `--accent`, etc.) inside the `.dark` selector. Any GeneratePress element or GenerateBlocks block styled with Global Colors or **Design Tokens** automatically switches to its dark counterpart with zero extra configuration.

= How does the Gradient Palette builder integrate with Gutenberg? =
The **Gradient Palette** module provides a drag-and-drop multi-stop gradient builder in the Customizer and automatically registers your presets into WordPress's native `theme.json` palette (`--wp--preset--gradient--*`) as well as `.has-{slug}-gradient-text` and `.has-{slug}-gradient-border` utility classes.

= How do the Local MCP Server and Pending Approvals work? =
When **WPIDS Bridge v2** and **Local MCP Server & WordPress Abilities** are enabled under **Appearance > Utility**, your site exposes `/wp-json/utilfoge/v1/mcp` protected by a high-entropy bearer token with rate limiting. Every mutating tool automatically creates a pre-write database snapshot before writing, defaults new content to `draft`, and stages any non-admin `publish` request in the **Pending Publish Approvals** queue in WP Admin. You can disable MCP independently of the Bridge at any time.

== Screenshots ==

1. Utility for GeneratePress Dashboard - Toggle modules, run Customizer Sync, and manage GP & GenerateBlocks Export/Import.
2. Customizer Sync & Design Tokens - Automatic synchronization of GP Global Colors, Color Variants, and Fluid Typography into GenerateBlocks Pro Design Tokens.
3. Color Management & Color Shades - Generate 10–90 tints/shades and color harmony variants in the Customizer.
4. Dynamic Dark Mode Wizard - Real-time dark mode palette and logo configuration inside the Customizer.
5. Contrast Boosting Settings - Auto-desaturate vibrant colors and boost reading legibility in Dark Mode.
6. Fluid Typography Panel - Automatically calculate responsive `clamp()` typography scaling on the fly.
7. Fluid Viewport Configuration - Customize min/max viewports and modular scale ratios.
8. Advanced Drag-and-Drop Gradient Palette Builder - Craft custom linear and radial CSS gradients.
9. Gutenberg Palette Integration - Custom gradient variables and Design Tokens inside block editor controls.
10. GP & GenerateBlocks Export / Import Module - Backup or migrate GP Elements, Global Styles, Design Tokens, Patterns, and settings.
11. Seamless Element Dashboard Injection - Quick export/import buttons integrated into native GP & GB admin screens.
12. Gutenberg Editor CSS Sync - Real-time WYSIWYG sync of your Customizer and Child Theme styles inside the editor canvas.
13. HSL Color Math Engine Options - Configure alpha opacity and HSL auto-derivatives.
14. Mobile Responsive Design Preview - Fluid typography scaling across desktop, tablet, and mobile viewports.

== Changelog ==

= 1.2.0-beta.1 =
* Beta Promotion: Promoted Utilfoge 1.2.0 to **Beta 1** after passing PHP 7.4/8.2 syntax lint, 4 `adapter_mode` matrix checks, Foundry Override verification, Lexicon attribute safety tests, 1.1.x backward-compatibility checks, and Relay Bridge/MCP harness verification.

= 1.2.0-alpha.1 =
* Rebranding: Repositioned plugin as **Utilfoge - Utility for GeneratePress** ("Class-First Developer Framework & AI Companion for GeneratePress + GenerateBlocks"), keeping slug & text-domain `utility-for-generatepress` and 100% backward compatibility with all `1.1.x` option keys.
* Feature: Grouped modules into 3 clear sections on **Appearance > Utility**:
  * **Utilities**: `Chroma` (`enable_color_manager`), `Luster` (`enable_gradient_palette`), `Cadence` (`enable_typography`), `Dusk` (`enable_dark_mode`), `Align` (`enable_editor_sync`), `Parcel` (`enable_export_import`).
  * **Framework**: `Foundry` (`enable_foundry`) — adds a top-level **Foundry** WP Admin menu with 6 sub-menus: `Nuance`, `Lexicon`, `Inlay`, `Archetype`, `Facet`, and `Settings`.
  * **Connectivity & AI** (independent of Foundry): `Relay Bridge` (`enable_wpids_bridge`) and `Relay MCP` (`enable_mcp_server`).
* Feature: Added **Lexicon** (`UTILFOGE_Lexicon_Module`) — Custom Attributes UI for GenerateBlocks blocks (safe `WP_HTML_Tag_Processor` rendering without `on*` handlers), searchable **Additional CSS Class(es)** autocomplete picker pulling from Nuance/Lexicon/GB Styles, and CSS Mode / Class Generator sync.
* Feature: Added **Foundry Settings** toggle between **Pro-First (Auto-Yield)** (default) and **Foundry Override** mode, plus combined Config-as-Code JSON export/import.
* Feature: Enhanced **Inlay** (`UTILFOGE_Hook_Module`) with Block/HTML/CSS/JS hook types and file-based PHP hook template guidance (zero `eval()`).
* Feature: Added **Facet** lightweight typed custom field groups (10 core types: text, textarea, number, url, email, image, select, toggle, color, simple group) via Config-as-Code JSON alongside the existing Field Bridge (ACF/SCF, Meta Box, `post_meta`).
* Security: Preserved fail-closed pre-write snapshots, draft-first mutations, and Pending Publish Approvals queue for non-admin MCP/Bridge calls.

= 2.0.0-beta.1 =
* Feature: Added WPIDS Bridge v2 REST API (`/wp-json/utilfoge/v1/*`: `/verify`, `/probe`, `/site-tree`, `/intervene`, `/snapshot`, `/rollback`, `/site-profile`) with strict CORS + OPTIONS preflight handling and `?studio_mode=1` iframe support.
* Feature: Added Dual-Mode Local MCP Server (`/wp-json/utilfoge/v1/mcp`) and native WordPress Abilities API (`wp_register_ability()`) with 14 atomic read/write tools and independent Bridge / MCP module toggles.
* Feature: Added plugin-level Pre-Write Safety Snapshots (`{prefix}utilfoge_snapshots`) with retention pruning, one-click rollback (restoring pre-existing posts/options and cleanly trashing newly created posts), and Pending Publish Approvals queue.
* Feature: Added Pro-First Auto-Fallback `UTILFOGE_Hook_Module` (Gutenberg-powered GeneratePress Hooks with CPT singular/archive display conditions) and `UTILFOGE_Nuance_Module` (visual Style Book, Design Tokens, Global Styles, and JSON editor).
* Feature: Added Pro-Native `sync_nuance` routing to GenerateBlocks Pro Design Tokens (`2.8.0+`) without touching user-created tokens, plus real live drift detection in `/probe` against GP Customizer and GB Pro tokens.
* Feature: Added `update_menu` intervention and MCP tool with semantic CSS classes (no positional `:nth-child()` assumptions) and root-relative internal URLs.
* Feature: Added Selective Content Model (`UTILFOGE_Content_Model`) with WP Admin JSON manager for CPTs/Taxonomies, Option Pages, Site Conversion Profile (`wpids_site_profile`), and typed Field Bridge (ACF/SCF, Meta Box, native `post_meta`).
* Security: Added masked Bridge/MCP token display with Show/Hide toggle, rotation confirmation prompt, copy-ready snippets for Antigravity, Claude Code, Codex (`config.toml`), and OpenCode (`opencode.json`), and brute-force rate limiting on token auth.
* Cleanup: Removed 21 unused legacy `utilgp-*` PHP, CSS, and JS files for WordPress.org compliance.

= 1.1.03 =
* Feature: New Customizer Sync module (evolves Editor CSS Sync). Syncs GeneratePress Global Colors two-way with GenerateBlocks Pro Design Tokens (2.8.0+), and exposes Color Management variants and Fluid Typography steps as tokens.
* Feature: Added manual 'Sync Now' action and live sync status feedback directly on the Utility dashboard card.
* Tweak: Expanded color token scope to include borderTopColor, borderRightColor, borderBottomColor, and borderLeftColor for complete GenerateBlocks Pro border color picker support.
* Tweak: Context-aware module hint displaying 'Sync customizer with design tokens.' when GenerateBlocks Pro is active, or a non-intrusive hint when it is not.
* Tweak: Repositioned 'Appearance > Utility' submenu directly above Theme Editor and below all GeneratePress / GP Premium items.
* Compliance: Achieved 100% clean pass on automated WordPress.org Plugin Check (synced Stable tag, standard English short description, removed redundant Tested up to from PHP header).
* Compatibility: Replaced deprecated ReactDOM.unmountComponentAtNode with createRoot() and root.unmount() for React 19 forward compatibility.
* Cleanup: Removed deprecated Elite dashboard navigation link and cleaned up legacy utilgp-* files.
* Docs: Comprehensive documentation and discovery overhaul for Design Tokens, Customizer Sync, Global Styles, and GP / GenerateBlocks Export & Import.

= 1.1.02 =
* Compatibility: Fully tested and certified compatible with WordPress 7.1.
* Compatibility: Added full Export/Import support for GenerateBlocks Pro 2.7.0 and 2.8.0, including Editor Access Profiles (`gb_access_profile`), Control Sets (`gb_access_set`), Design Tokens (`gb_style_tokens`), and Style Categories.
* Compatibility: Added GeneratePress Premium 2.5.6 sticky navigation logo dark mode support via `generate_sticky_navigation_logo_output` filter.
* Performance: Optimized SVG Asset Library import with `autoload = false` to eliminate autoload overhead.
* Tweak: Raised minimum supported WordPress version to 6.7 following GenerateBlocks 2.5.0 core standards.

= 1.1.01 =
* Feature: Added Dark Mode Logo support (Desktop and mobile headers).
* Tweak: Changed default Dark Mode floating toggle position to Left.
* Feature: Added Export/Import support for GenerateBlocks Pro 2.6.1 Forms Custom Post Type (`gblocks_form`) and form integrations option data.

= 1.1.0 =
* Stable Release: Consolidation of all major modules into a production-ready stable build.
* Feature: Added powerful Export/Import backup and migration module with native support for GenerateBlocks Pro settings, elements, global styles, and SVG libraries.
* Security: Backported strict radial gradient shape whitelisting and position regex validation to prevent any potential CSS injection.
* UI: Updated Settings Dashboard to inherit native '--wp-admin-theme-color' for a flawless WordPress integration.
* Fixed: Removed invisible UTF-8 BOM bytes that caused Customizer saving/publishing failures.

= 1.0.18 =
* Security: Implemented strict shape whitelisting (circle, ellipse) and regex-based position validation for radial gradients.

= 1.0.17 =
* Maintenance: Cleaned up legacy translation strings and finalized prefix migration to 'utilfoge_'.

= 1.0.0 =
* Initial release of the GeneratePress utility suite.
