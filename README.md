# Utility for GeneratePress (`v2.0.0-beta.1`)

**Utility for GeneratePress (`Utilfoge`)** is a complete **GeneratePress Utility**, **GenerateBlocks** design system companion, and **Local MCP Server + WordPress Abilities Adapter** for WordPress. It works Pro-first with **GP Premium** and **GenerateBlocks Pro**, automatically falls back without conflict on Free setups, and lets AI coding agents (**Antigravity**, **Claude Code**, **Codex**, **OpenCode**) or [My WPIDS](https://my.wpids.com) collaborate safely via pre-write snapshots and publish approvals.

## ✨ Key Features

- **WPIDS Bridge v2 & Local MCP Server (`/wp-json/utilfoge/v1`)**: Dual-mode WordPress Abilities API (`wp_register_ability()`) + Streamable HTTP JSON-RPC 2.0 MCP endpoint (`/mcp`) with constant-time bearer auth, brute-force rate limiting, strict CORS, and independent Bridge / MCP toggles.
- **Safety Snapshots, Draft-First & Pending Approvals**: Every mutating REST/MCP call automatically captures a pre-write snapshot (`{prefix}utilfoge_snapshots`) with one-click rollback. Non-admin `publish` requests are staged as `draft` and queued in WP Admin for explicit approval.
- **Auto-Fallback GP Hooks & Style Book (Nuance)**:
  - **GP Hooks (`UTILFOGE_Hook_Module`)**: Activates automatically when GP Premium is inactive; immediately yields when `GP_PREMIUM_VERSION` is active.
  - **Style Book & Nuance (`UTILFOGE_Nuance_Module`)**: Visual Design Tokens, Global Styles, and Style Book UI when GB Pro is inactive; immediately yields when `GENERATEBLOCKS_PRO_VERSION` is active and routes `sync_nuance` to GB Pro Design Tokens.
- **Selective Content Model & Field Bridge**: Config-as-Code CPTs & Taxonomies, lightweight Option Pages, Site Conversion Profile (`wpids_site_profile`), and typed Field Bridge for ACF/SCF, Meta Box, and native `post_meta`.
- **Customizer Sync & Design Token Sync**: Two-way synchronization between GeneratePress Global Colors and GenerateBlocks Pro Design Tokens (`2.8.0+`), plus one-way token export for Color Shades/Variants and Fluid Typography `clamp()` steps, and Gutenberg Editor CSS Sync.
- **Color Management, Gradient Palette, Fluid Typography, Dark Mode & Export/Import**: Full GeneratePress & GenerateBlocks visual toolkit with zero vendor lock-in.

## 🚀 Installation

1. Download the [latest release](https://github.com/wpids-com/utility-for-generatepress/releases).
2. Upload the `utility-for-generatepress` folder to your `/wp-content/plugins/` directory (or upload the `.zip` via **Plugins > Add New > Upload Plugin**).
3. Activate the plugin in the WordPress Admin and navigate to **Appearance > Utility**.

## 🛠 Requirements

- **Theme**: [GeneratePress](https://wordpress.org/themes/generatepress/) (Active)
- **WordPress**: 6.7+
- **PHP**: 7.4+

## 📄 License

This project is licensed under the GPL-2.0+ License.

---
*Created and maintained by [WPIDS](https://wpids.com).*
