# Changelog

All notable changes to the **Utility for GeneratePress** plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.2.0-beta.1] - 2026-12-26
Public Beta 1 promotion of **Utilfoge - Utility for GeneratePress `1.2.0`**. All Alpha 1 verification checks passed (PHP 7.4/8.2 lint, 4 `adapter_mode` matrix, `Foundry Override`, `Lexicon` attribute safety, `1.1.x` option compatibility, Relay independence, and full Bridge v2 / MCP harness).

## [1.2.0-alpha.1] - 2026-12-25
Official repositioning as **Utilfoge - Utility for GeneratePress** — *"Class-First Developer Framework & AI Companion for GeneratePress + GenerateBlocks"*. Slug, text-domain (`utility-for-generatepress`), and all `1.1.x` option keys are preserved for seamless backward compatibility.

### Added
- **3-Group Dashboard (`class-utilfoge-settings.php`):** Reorganized module cards into **Utilities** (`Chroma`, `Luster`, `Cadence`, `Dusk`, `Align`, `Parcel`), **Framework** (`Foundry`), and **Connectivity & AI** (`Relay Bridge`, `Relay MCP` — fully independent of `Foundry`).
- **Foundry Top-Level Admin Menu (`UTILFOGE_Foundry`):** Top-level WP Admin **Foundry** menu (`enable_foundry`) with 6 sub-menus: `Nuance`, `Lexicon`, `Inlay`, `Archetype`, `Facet`, and `Settings` (including `Pro-First (Auto-Yield)` vs `Foundry Override` toggle and combined Config-as-Code JSON export/import).
- **Lexicon (`UTILFOGE_Lexicon_Module` + `assets/js/utilfoge-lexicon-editor.js`):**
  - Custom Attributes UI on GenerateBlocks blocks rendered safely via `WP_HTML_Tag_Processor` (strips inline `on*` event attributes).
  - Searchable autocomplete picker for **Additional CSS Class(es)** populated from `Nuance`, `Lexicon`, and synced GenerateBlocks styles.
  - CSS Mode / Class Generator sync reading `gblocks_styles` and `Nuance` `global_styles`.
- **Inlay Enhancements (`UTILFOGE_Hook_Module`):** Added Block, HTML, CSS, and JS hook types (zero `eval()`) with `unfiltered_html` capability checks and file-based PHP hook template guidance.
- **Facet Lightweight Typed Fields (`UTILFOGE_Content_Model`):** Added Config-as-Code JSON field groups supporting 10 core types (`text`, `textarea`, `number`, `url`, `email`, `image`, `select`, `toggle`, `color`, simple `group`) with automatic WP Admin meta boxes and strict per-type sanitization, alongside the ACF/SCF/Meta Box Field Bridge.

### Changed
- Plugin header updated to `Utilfoge - Utility for GeneratePress` (`1.2.0-alpha.1`) across `utility-for-generatepress.php`, `readme.txt`, and `CHANGELOG.md`.
- Moved `Nuance`, `Inlay` (Hook CPT), `Archetype` (CPT JSON), and `Facet` (Field Groups/Option Pages) menus cleanly under the top-level **Foundry** menu.
- Extended `/wp-json/utilfoge/v1/verify` capabilities payload with `foundry_enabled` and `foundry_mode`.

### Security
- Confirmed zero legacy `utilgp-*` files remain in the plugin distribution.
- Confirmed zero `eval()` calls in `Inlay`.
- Preserved fail-closed pre-write snapshots, draft-first default, and Pending Publish Approvals queue.

## [2.0.0-beta.1] - 2026-12-23
Public Beta 1 of Utilfoge v2: transforms Utility for GeneratePress into a Pro-first, zero-conflict GeneratePress/GenerateBlocks adapter with WPIDS Bridge v2, Dual-Mode Local MCP Server & WordPress Abilities API, Pre-Write Safety Snapshots, Auto-Fallback GP Hooks & Style Book (Nuance), and Selective Content Model.

### Added
- **WPIDS Bridge v2 REST API (`UTILFOGE_Bridge`):** Endpoints `/verify`, `/probe` (live drift check against GP Customizer & GB Pro tokens), `/site-tree`, `/intervene` (`upsert_page`, `upsert_pattern`, `upsert_hook_or_element`, `sync_nuance`, `register_cpt_schema`, `update_seo_meta`, `update_fields`, `update_menu`), `/snapshot`, `/rollback`, and `/site-profile`.
- **Dual-Mode Local MCP Server & WordPress Abilities (`UTILFOGE_Abilities_MCP`):** Native `wp_register_ability()` registration plus Streamable HTTP JSON-RPC 2.0 `/wp-json/utilfoge/v1/mcp` (14 tools) with independent MCP toggle (`enable_mcp_server`) and plugin-level Pending Publish Approvals.
- **Pre-Write Safety Snapshots (`UTILFOGE_Snapshot`):** Custom `{prefix}utilfoge_snapshots` table with 30-snapshot retention, fail-closed pre-write capture, restoration of pre-existing posts/options without deleting unrelated `post_meta`, and clean trashing of newly inserted posts on rollback.
- **Auto-Fallback GP Hooks (`UTILFOGE_Hook_Module`):** Yields automatically when `GP_PREMIUM_VERSION` is defined; supports exact GP header/footer priority replacement and CPT singular/archive display conditions.
- **Auto-Fallback Style Book & Nuance (`UTILFOGE_Nuance_Module`):** Yields automatically when `GENERATEBLOCKS_PRO_VERSION` is defined; provides visual Design Tokens, Global Styles, Style Book, and JSON editor tabs styled with `utilfoge-admin-common.css`.
- **Pro-Native `sync_nuance` Routing:** Routes `sync_nuance` to GenerateBlocks Pro Design Tokens (`2.8.0+`) via `UTILFOGE_Customizer_Sync::sync_nuance_tokens()` without overwriting user-created tokens.
- **Selective Content Model (`UTILFOGE_Content_Model`):** WP Admin management UI (`Appearance > Content Model`) for CPT/Taxonomy JSON, Option Pages JSON, and Site Conversion Profile (`wpids_site_profile`), immediate CPT registration prior to `flush_rewrite_rules( false )`, and typed Field Bridge (ACF/SCF, Meta Box `rwmb_set_meta`, native `post_meta`).
- **Admin MCP Snippets & Token Protection:** Copy-ready snippets for Antigravity, Claude Code, Codex (`config.toml`), and OpenCode (`opencode.json`), masked token display with Show/Hide & Copy controls, and Rotate Token confirmation.

### Security
- Added CORS `OPTIONS` preflight handler (`204 No Content`) for approved origins (`https://my.wpids.com`, `http://localhost:*`, `http://127.0.0.1:*`).
- Added lightweight IP-based brute-force rate limiting (20 failed attempts / 15 min -> `429 Too Many Requests`) on Bridge/MCP token authentication.
- Enforced strict authenticated-admin check (`is_user_logged_in() && current_user_can( 'manage_options' )`) so Bearer-token MCP `publish` requests always queue into Pending Approvals.

### Removed
- Removed 21 unused legacy `class-utilgp-*.php` and `assets/*/utilgp-*` files.

## [1.1.03] - 2026-11-10
Production stable release. Introduces **Customizer Sync** for GenerateBlocks Pro 2.8.0+ Design Tokens alongside React 19 forward-compatibility and full WordPress.org Plugin Check compliance.

### Added
- **Customizer Sync Module (`UTILFOGE_Customizer_Sync`):**
  - **Two-Way GeneratePress Global Colors Sync:** Saving the GeneratePress Customizer automatically syncs with Design Tokens under the `GeneratePress` category, and editing token values in GenerateBlocks Pro syncs changes directly back to your Customizer palette.
  - **Color Variants Tokens (One-Way):** Exposes shades, tints (`10–90`), and color harmony variants from the Color Management module under the `Variants` category.
  - **Fluid Typography Tokens (One-Way):** Exposes the `--utilfoge-step-*` modular `clamp()` scale as `unit` Design Tokens scoped to `fontSize` under the `Fluid Typography` category.
  - **Full Border Color Scope:** Color token scope includes `color`, `backgroundColor`, `borderTopColor`, `borderRightColor`, `borderBottomColor`, and `borderLeftColor` for complete GenerateBlocks Pro color picker support.
  - **Sync Now Button & Status Feedback:** Dedicated manual sync action directly on the dashboard card, cleanly styled and aligned.
  - **Context-Aware Module Hint:** Displays 'Sync customizer with design tokens.' when GenerateBlocks Pro is active, or a non-intrusive hint when it is not.

### Changed
- **Editor CSS Sync Evolution:** Evolved the former Editor CSS Sync into Customizer Sync while preserving existing toggle options, child theme stylesheet enqueuing, and Customizer Additional CSS injection inside the Gutenberg editor canvas.
- **Appearance Menu Order:** Repositioned `Appearance > Utility` directly above Theme Editor and below all GeneratePress and GP Premium menu items.
- **Discovery & SEO Overhaul:** Updated `readme.txt` tags, feature descriptions, and FAQs to highlight Design Tokens, Customizer Sync, Global Styles, and GP / GenerateBlocks Export & Import.

### Fixed
- **React 19 Compatibility:** Replaced deprecated `ReactDOM.unmountComponentAtNode` calls with modern `wp.element.createRoot()` and `root.unmount()` across Color Management and Gradient Palette modules.
- **WordPress.org Plugin Check Compliance:** Achieved 100% clean pass by syncing `Stable tag` to `1.1.03`, writing a standard English short description, and removing redundant `Tested up to` from the PHP header.

### Removed
- **Elite Dashboard Navigation:** Removed deprecated Elite link from the Utility dashboard header.
- **Legacy Files:** Stripped unused legacy `utilgp-*` files from distribution.
## [1.1.02] - 2026-10-17
This stable release brings full alignment and compatibility with WordPress 7.1, GenerateBlocks 2.5.0, GenerateBlocks Pro 2.8.0, and GP Premium 2.5.6.

### Added
- **GenerateBlocks Pro 2.7.0 & 2.8.0 Support:** Extended the Export/Import module to capture and restore Editor Access Profiles (`gb_access_profile`), Control Sets (`gb_access_set`), Design Tokens (`gb_style_tokens`), Style Categories (`gb_style_category`), and the category display order option (`generateblocks_style_category_order`).
- **Dashboard Screen Injection:** Added Export/Import UI injection mapping for the GenerateBlocks Editor Access screen (`generateblocks_page_generateblocks-editor-access`) and Forms screen (`generateblocks_page_generateblocks-forms`).
- **GP Premium Sticky Navigation Logo:** Added filter support (`generate_sticky_navigation_logo_output`) so that the Dark Mode logo replaces the logo during sticky navigation scroll.

### Changed
- **Asset Library SVG Autoload Optimization:** Updated `update_option()` calls for `generateblocks_svg_shapes` and `generateblocks_svg_icons` to disable autoloading (`autoload = false`), aligning with GenerateBlocks Pro 2.8.0 database memory optimizations.
- **Minimum Requirements:** Raised minimum supported WordPress version to 6.7 to align with GenerateBlocks 2.5.0 & GenerateBlocks Pro 2.8.0.
- **Tested Up To:** Verified and updated compatibility testing up to WordPress 7.1.

### Fixed
- **Dark Mode Logo FOUC Prevention:** Added `html.dark` selector rules to the logo replacement stylesheet, ensuring the dark mode logo is displayed immediately upon page load without blinking.

## [1.1.01] - 2026-06-27
### Added
- **Dark Mode Logo Support:** Added settings in Customizer to specify custom logos for Dark Mode (supporting desktop and mobile headers).
- **GB Pro Forms Support:** Added Export/Import support for GenerateBlocks Pro 2.6.1 Forms Custom Post Type (`gblocks_form`) and form integrations option data.

### Changed
- **Toggle Position:** Changed default Dark Mode floating toggle position to Left.

## [1.1.0-RC3] - 2026-05-29
This is the third Release Candidate (RC3) for the 1.1.0 branch. It implements a critical security patch from v1.0.18 stable.

### Fixed
- **Gradient Security Patch:** Menerapkan strict whitelisting dan regex validation untuk parameter bentuk (shape) dan posisi (at) pada gradien radial guna mencegah celah CSS Injection.

## [1.1.0-RC2] - 2026-05-21
This is the second Release Candidate (RC2) for the 1.1.0 branch. It resolves minor styling issues, improves admin color theme consistency, and fixes critical Customizer AJAX/publish issues.

### Added
- **Dynamic WP Theme Colors:** Added support for the native `--wp-admin-theme-color` variable across all dashboard modules, accents, and active status states.

### Fixed
- **BOM Byte Cleanups:** Stripped invisible UTF-8 BOM characters across all core files, which resolved a visual "empty text gap" in the WP Admin headers and restored perfect Customizer AJAX saving/publishing capabilities.
- **Customizer UI Alignment:** Resolved minor layout bugs including sizing/responsive bounds on the React Color Picker, scrollable max-height modal boundaries, and Dashicon line-height vertical alignments.
- **Saturation Swatch Bug:** Fixed a collapsing layout bug on the React Color Picker's saturation block to ensure its color area is always fully visible at 100% width.

## [1.1.0-RC1] - 2026-05-21
This is our first Release Candidate (RC1) for the 1.1.0 branch. It consolidates all recent beta improvements, bringing massive enhancements to the Dark Mode engine, a brand new Export/Import module, and a complete UI overhaul to perfectly match GeneratePress Premium.

### Added
- **Gradient Palette Elite:** Completely overhauled the Gradient Builder UI to match GenerateBlocks Pro standards, including a custom drag-and-drop Color Stop slider and Accordion-style React Color Pickers.
- **Blend Modes:** Added support for CSS `background-blend-mode` within gradients.
- **Export/Import Module:** Powerful new utility to backup and migrate all GeneratePress settings, Elements, and GenerateBlocks Pro assets.
- **Smart UI Injection:** The Export/Import box is seamlessly injected into native CPT dashboards (Elements, Global Styles, Local Patterns, Conditions, Overlay Panels, Asset Library, Font Library) perfectly inheriting native responsive wrappers.
- **Micro-Interactions:** Added real-time feedback messages ("Exported", "Importing...") and smart redirection for a native app feel.
- **Sovereign GPU UI:** Implemented a conflict-free design system for the admin dashboard achieving 100% visual parity with GeneratePress Premium 3.x.
- **React Color Picker:** Migrated to the native WordPress React ColorPicker with full support for Alpha Channel (Opacity) and Hex8/RGBA color formats.
- **Dark Mode Preview:** Added visual-only Dark Mode preview capability inside the Massive Menu Editor.
- **Status Indicators:** Implemented dynamic module status indicators using native GP inline shadow logic.

### Changed
- **Gradient Persistence:** Improved the sanitization engine to support RGBA strings and implemented real-time dirty-state syncing to activate the Customizer "Publish" button instantly.
- **Dark Mode Math Engine:** Major refactor of the Color Math Engine. All color derivative functions (shades/tints) now preserve original alpha transparency.
- **Contrast Boosting:** Enhanced Dark Mode algorithm with "Contrast Boosting" and auto-desaturation logic for significantly better eye comfort.
- **Live Sync:** Enabled real-time UI updates in the Customizer for the Dark Mode palette without requiring a page refresh.
- **Performance:** Automated CSS regeneration and GP cache resetting upon importing data to prevent visual glitches.
- **Branding:** Officially finalized the plugin name to "Utility for GeneratePress" to comply with repository rules.

### Fixed
- **Typography:** Fixed fluid typography math scale calculations and live refresh issues in the Customizer.
- **CSS Bleed:** Resolved an issue where typography styles were bleeding into the WordPress Customizer sidebar UI.
- **I18n:** Cleaned up legacy text domains across all modules for seamless translation compatibility.
- **Security:** Escaped output in the Dark Mode toggle hook and removed legacy "Raw CSS" injection features as requested by the plugin review team.

## [1.0.0] - 2026-04-25
### Added
- Initial release.
- Added Dark Mode module.
- Added Fluid Typography module.
- Added Editor CSS Sync.
- Added Color Management system.

---
*Generated by Antigravity AI Coding Assistant.*
