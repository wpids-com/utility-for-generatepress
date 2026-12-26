# AGENTS.md — Utility for GeneratePress (`Utilfoge` v2.0 Beta)

> **Single Source of Truth untuk Agent yang merampungkan `Utilfoge` v2.0 Beta.**
> Baca dokumen ini sepenuhnya sebelum mengubah kode apa pun di repositori `D:\GitHub\utility-for-generatepress`.

---

## 1. Peran Strategis `Utilfoge` dalam Ekosistem WPIDS

- **Model Bisnis Induk (`my.wpids.com`):** **Service-as-a-Software** — menjual *pekerjaan selesai* melalui **Pipeline** terbaik (dijalankan agent, diputuskan manusia sebagai Master, diukur dari KPI bisnis).
- **Peran `Utilfoge` (Gratis, GPL-2.0+, Target: `wordpress.org`):**
  1. **Adapter WordPress Pertama & "Tangan" WPIDS di dalam WordPress** (bertindak layaknya VX Framework untuk ekosistem GeneratePress).
  2. **Menambal kekurangan GeneratePress Free** dan **menjembatani GenerateBlocks Pro dengan jauh lebih baik** (tanpa konflik dengan GP Premium / GB Pro).
  3. **MCP Server + WordPress Abilities** agar coding agent apa pun (**Antigravity, Claude Code, Codex, OpenCode, dll.**) dapat terhubung langsung ke satu situs WordPress.
  4. **Pintu masuk organik & komunitas** menuju `My WPIDS` (`https://my.wpids.com`, pusat kendali lintas situs & konektor BYO Tools).
- **Dokumen Kontrak & Strategi Lintas Repo (wajib selaras):**
  - Kontrak REST API v2: `D:\GitHub\MY-WPIDS\docs\contracts\utilfoge-bridge-v2.md`
  - Strategi Produk: `D:\GitHub\MY-WPIDS\docs\STRATEGY.md`
  - Visi & Guardrails MY-WPIDS: `D:\GitHub\MY-WPIDS\AGENTS.md`
  - Harness Uji Otomatis: `D:\GitHub\MY-WPIDS\scripts\test-utilfoge-bridge.mjs`

---

## 2. 6 Prinsip Arsitektur Wajib (Non-Negotiable)

1. **GP Premium & GB Pro First + Auto-Fallback Tanpa Konflik:**
   - Deteksi kapabilitas terlebih dahulu:
     - `UTILFOGE_Hook_Module`: aktif **hanya jika `! defined( 'GP_PREMIUM_VERSION' )`**. Saat GP Premium aktif, UI & runtime hook otomatis menyingkir/yield dan Bridge menulis ke CPT `gp_elements`.
     - `UTILFOGE_Nuance_Module`: aktif **hanya jika `! defined( 'GENERATEBLOCKS_PRO_VERSION' )`**. Saat GB Pro aktif, UI & runtime CSS otomatis menyingkir/yield dan sinkronisasi diarahkan ke GB Pro Global Styles & Design Tokens (`gb_styles` / `gb_style_tokens`, `UTILFOGE_Customizer_Sync`).
     - `UTILFOGE_Bridge` & `UTILFOGE_Abilities_MCP`: selalu tersedia (toggleable via `enable_wpids_bridge`).
   - Nilai `adapter_mode` di `/verify` dan `/probe`: `pro_native` | `hybrid_gp_pro` | `hybrid_gb_pro` | `free_utilfoge`.
2. **Dual-Mode MCP & WordPress Abilities:**
   - **Native:** Daftarkan *abilities* atomik via `wp_register_ability()` (hook `wp_abilities_api_init`) untuk WordPress 6.9+ / Abilities API + MCP Adapter resmi.
   - **Built-in Fallback:** Ekspos Streamable HTTP JSON-RPC 2.0 di `POST /wp-json/utilfoge/v1/mcp` agar situs WordPress 6.7–6.8 langsung kompatibel dengan Antigravity, Claude Code, Codex, dan OpenCode.
   - Pisahkan izin `read` vs `write` secara tegas.
3. **Approval, Snapshot & Rollback Ditegakkan di Dalam Plugin:**
   - Bukan hanya di `my.wpids.com` — setiap agent eksternal yang menulis lewat REST Bridge (`/intervene`) atau MCP (`/mcp`) **wajib** memicu pre-write snapshot nyata (`UTILFOGE_Snapshot::create()`).
   - Default konten baru adalah `status: "draft"`. Permintaan `status: "publish"` dari non-admin ditahan di antrean **Pending Approvals** (`utilfoge_pending_approvals`) di WP Admin (`Appearance → Utility → WPIDS Bridge v2 & Local MCP Server`).
   - **Fail-closed:** Jika penyimpanan snapshot gagal, mutasi **harus berhenti** dan mengembalikan `WP_Error`. Dilarang mengembalikan `snapshotId` simulasi/palsu.
4. **Content Model Ala VX Secara Selektif (JANGAN Bangun Ulang Field Framework):**
   - **Bangun:** Registrasi **CPT & Taxonomy** via Config-as-Code JSON (`utilfoge_registered_cpts`) + **Option Pages** ringan (`utilfoge_option_pages`).
   - **JANGAN bangun ulang:** Framework 40+ tipe field/repeater/relasi. Cukup sediakan **Field Bridge** (read/write adapter) ke **ACF/SCF**, **Meta Box**, dan native `post_meta`.
5. **Zero Vendor Lock-In & GPL-Safe Free-First:**
   - Situs klien harus tetap berjalan normal 100% jika koneksi ke `my.wpids.com` dilepas.
   - Dilarang membagikan, menyimpan, atau menyisipkan license key GP Premium / GB Pro.
   - Gunakan **root-relative URLs** untuk tautan/asset internal bila memproduksi markup/konten.
6. **Kepatuhan Standar `wordpress.org`:**
   - Prefix konsisten `utilfoge_` / `UTILFOGE_`, text-domain `utility-for-generatepress`, kompatibel PHP 7.4+ & WP 6.7+.
   - Sanitasi semua input (`sanitize_*`, `wp_unslash`), escape semua output (`esc_html`, `esc_attr`, `esc_url`, `esc_textarea`, `wp_kses`), verifikasi nonce + `current_user_can()` pada semua aksi WP Admin, dan `hash_equals()` pada token Bridge/MCP.
   - Tanpa telemetry diam-diam, tanpa outbound request tanpa izin eksplisit admin.

---

## 3. Kondisi Kode Saat Ini (`v2.0.0` Scaffold — Sudah Terpasang)

Versi plugin di `utility-for-generatepress.php` sudah dinaikkan ke `2.0.0` dan 6 kelas v2 baru sudah dimuat oleh `includes/class-utilfoge-core.php`:

| File | Peran | Status |
| :--- | :--- | :--- |
| `includes/class-utilfoge-snapshot.php` | Custom table `{prefix}utilfoge_snapshots`, pre-write snapshot, retensi 30, `rollback()`, `list_recent()`. | Scaffold selesai (belum diuji live WP) |
| `includes/class-utilfoge-hook-module.php` | Auto-fallback CPT `utilfoge_hook`, meta box hook/priority/display conditions, render `do_blocks()`. | Scaffold selesai (belum diuji live WP) |
| `includes/class-utilfoge-nuance-module.php` | Auto-fallback `wpids_nuance_config`, UI Style Book & JSON editor, enqueue frontend + Block Editor CSS. | Scaffold selesai (belum diuji live WP) |
| `includes/class-utilfoge-content-model.php` | Config-as-Code CPT/Taxonomy (`utilfoge_registered_cpts`), Option Pages (`utilfoge_option_pages`), Field Bridge (ACF/SCF, Meta Box, `post_meta`). | Scaffold selesai (belum diuji live WP) |
| `includes/class-utilfoge-bridge.php` | REST `/wp-json/utilfoge/v1`: `/verify`, `/probe`, `/site-tree`, `/intervene`, `/snapshot`, `/rollback`, `/site-profile`, CORS ketat, `?studio_mode=1`. | Scaffold selesai (belum diuji live WP) |
| `includes/class-utilfoge-abilities-mcp.php` | Dual-mode `wp_register_ability()` + `POST /wp-json/utilfoge/v1/mcp` (13 tools) + antrean Pending Approvals. | Scaffold selesai (belum diuji live WP) |
| `includes/class-utilfoge-settings.php` | Toggle `enable_wpids_bridge` + panel Bridge/MCP (rotate token, snippet Antigravity/Claude Code, pending approvals, rollback snapshots). | Scaffold selesai (belum diuji live WP) |

---

## 4. Checklist Penuntasan Versi Beta (Tugas Agent Utilfoge)

Kerjakan secara berurutan dan verifikasi setiap poin:

### A. Lengkapi Gap Kontrak & Integrasi GB Pro / GP Pro
1. **`sync_nuance` Pro-Native Routing (`class-utilfoge-bridge.php`):**
   - Saat `GENERATEBLOCKS_PRO_VERSION` aktif (`2.8.0+`), arahkan `sync_nuance` ke GB Pro Design Tokens (`gb_style_tokens`) / Global Styles (`gb_styles`) menggunakan mekanisme aman yang sudah ada di `class-utilfoge-customizer-sync.php` (jangan timpa token buatan user yang tidak ada di sync map!).
   - Saat GB Pro tidak aktif, tulis ke `wpids_nuance_config` via `UTILFOGE_Nuance_Module::save_config()`.
2. **Real Live Drift Check di `/probe` (`class-utilfoge-bridge.php`):**
   - Bandingkan `nuance_hash` tersimpan terhadap nilai live aktual di Customizer / `generate_settings` / GB Pro Design Tokens / `wpids_nuance_config` (saat ini `build_probe_payload()` masih menghitung ulang hash dari array `$cfg` yang sama jika `expected_tokens` tidak dikirim).
   - Sertakan `drift_items` spesifik (`area`, `key`, `expected`, `actual`).
3. **Aksi `update_menu` pada `/intervene` (`class-utilfoge-bridge.php`):**
   - Tambahkan dukungan `update_menu` sesuai kontrak `utilfoge-bridge-v2.md` tanpa asumsi `:nth-child()`.
4. **Sertakan `site-profile` & Opsi `utilfoge_nuance` dengan UI yang lebih nyaman:**
   - Lengkapi UI visual di `class-utilfoge-nuance-module.php` (editor warna/tipografi/global class per baris, bukan hanya textarea JSON) dan pastikan tab **Design Tokens**, **Global Styles**, & **Style Book** rapi mengikuti gaya `utilfoge-admin-common.css`.
   - Tambahkan UI pengelolaan `CPT & Option Pages` (read/import/export JSON) di WP Admin `Appearance → Utility` atau submenu sendiri.
5. **Snippet MCP Lengkap di `class-utilfoge-settings.php`:**
   - Tambahkan tab/snippet copy-ready untuk **Codex** (`config.toml`) dan **OpenCode** (`opencode.json`) di samping Antigravity & Claude Code.
   - Beri proteksi tombol **Show/Hide Token** dan konfirmasi sebelum **Rotate Token** (jangan langsung menampakkan token plaintext tanpa klik).
6. **Kompatibilitas `UTILFOGE_Hook_Module` dengan GeneratePress:**
   - Pastikan penggantian `generate_header` / `generate_footer` benar-benar bekerja di versi GP terbaru (`remove_action` dengan priority yang tepat, tidak merusak `generate_navigation_position` atau mobile header).
   - Tambahkan validasi Display Conditions untuk CPT custom (`is_singular( $cpt )` / `is_post_type_archive( $cpt )`).
7. **Lengkapi `UTILFOGE_Content_Model` Field Bridge:**
   - Tambahkan dukungan tulis untuk **Meta Box** (bila plugin menyediakan setter/meta helper) dan sanitasi nilai field berbasis tipe (`text`, `textarea`, `number`, `url`, `array`) — hindari menyimpan HTML/object mentah tanpa sanitasi.
   - Saat CPT baru didaftarkan via `upsert_cpt_schema()`, pastikan `register_dynamic_cpts()` dipanggil dulu sebelum `flush_rewrite_rules( false )` agar aturan rewrite langsung terdaftarkan pada request yang sama!

### B. Audit Kualitas, Keamanan & Persiapan `wordpress.org`
8. **Bersihkan File Legacy `class-utilgp-*.php` & `assets/*/utilgp-*`:**
   - Audit apakah file berprefix `utilgp` masih dipakai. Jika tidak direferensikan di mana pun, pindahkan/hapus dari build rilis (agar lolos review `wordpress.org` yang menolak duplikasi/prefix ganda).
9. **Keamanan Snapshot & Auth:**
   - Pastikan `UTILFOGE_Snapshot::rollback()` juga menangani penghapusan/pemulihan post baru jika diperlukan atau mendokumentasikan batasannya secara eksplisit, serta tidak pernah menghapus data `post_meta` penting di luar snapshot.
   - Pada `UTILFOGE_Abilities_MCP::execute_tool()`, pastikan saat menggunakan Bearer token `utilfoge_bridge_token` (tanpa sesi admin WP), `status: "publish"` **selalu** masuk antrean **Pending Approvals** (periksa ulang kondisi `current_user_can( 'manage_options' )`).
   - Pastikan header CORS `OPTIONS` preflight di `rest_pre_serve_request` (atau `init`) menjawab `200`/`204` dengan benar untuk origin `https://my.wpids.com` dan `http://localhost:*`.
   - Tambahkan **rate limiting / proteksi brute-force** ringan pada endpoint token atau pastikan token memiliki entropi kuat (`>= 40` char) dan opsi **Disable MCP** terpisah dari **Bridge**.
10. **Dokumentasi & Metadata Rilis Beta:**
    - Perbarui `README.md`, `readme.txt` (bagian Changelog, FAQ, External Services disclosure bila relevan, `Tested up to`, `Stable tag`), dan `CHANGELOG.md` untuk versi `2.0.0-beta.1`.
    - Gunakan nomor versi konsisten antara header `utility-for-generatepress.php`, konstanta `UTILFOGE_VERSION`, dan `readme.txt`.

### C. Verifikasi Wajib Sebelum Menyatakan Beta Selesai
1. **PHP Syntax Lint (semua file PHP):**
   ```powershell
   Get-ChildItem D:\GitHub\utility-for-generatepress -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
   ```
   Harus **0 syntax error**.
2. **WordPress Coding Standards / Plugin Check (jika tersedia):**
   - Jalankan `phpcs --standard=WordPress` atau WordPress **Plugin Check (PCP)** plugin di WP Admin.
3. **Uji Matrix 4 `adapter_mode` pada WordPress Lokal:**
   - `free_utilfoge` (GP Free + GB Free) → pastikan Style Book (Nuance) & GP Hooks aktif dan tampil.
   - `hybrid_gp_pro` (GP Premium + GB Free) → pastikan Hooks yield, Nuance aktif, `/site-tree` membaca `gp_elements`.
   - `hybrid_gb_pro` (GP Free + GB Pro) → pastikan Nuance yield, Hooks aktif, `sync_nuance` menulis ke GB Pro tokens.
   - `pro_native` (GP Premium + GB Pro) → pastikan Hooks & Nuance keduanya yield tanpa fatal error.
4. **Uji Integrasi Bridge v2 & MCP:**
   Jalankan harness dari repo `MY-WPIDS`:
   ```powershell
   node D:\GitHub\MY-WPIDS\scripts\test-utilfoge-bridge.mjs http://<local-site> <bridge_token>
   ```
   Lalu uji manual: koneksi MCP dari **Antigravity** atau **Claude Code** → `utilfoge/get-site-tree` → `utilfoge/upsert-content` (verifikasi `draft` + snapshot tercatat) → `utilfoge/rollback-snapshot` (verifikasi konten kembali identik) → permintaan `status: "publish"` dari token non-admin (verifikasi tertahan di Pending Approvals).
