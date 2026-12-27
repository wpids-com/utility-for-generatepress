<?php
/**
 * Shared GenerateBlocks-Native Admin UI Shell (`UTILFOGE_Admin_UI`).
 *
 * Reuses GenerateBlocks Free 2.5.2's `.gp-*` Design System stylesheet
 * (`dist/settings.css`) whenever available, with a lightweight GPL-2.0+
 * fallback (`assets/css/utilfoge-gp-ui-fallback.css`) for older/missing GB.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Admin_UI {

	/**
	 * Foundry admin page slugs rendered with the `.gp-admin-page` shell.
	 *
	 * @var array<string>
	 */
	const SHELL_PAGES = array(
		'utilfoge-foundry',
		'utilfoge-nuance',
		'utilfoge-lexicon',
		'utilfoge-fonts',
		'utilfoge-inlay',
		'utilfoge-aperture',
		'utilfoge-clause',
		'utilfoge-archetype',
		'utilfoge-facet',
	);

	/**
	 * Register body class filter for scoped shell resets.
	 */
	public function init() {
		add_filter( 'admin_body_class', array( $this, 'add_shell_body_class' ) );
	}

	/**
	 * Whether the current admin screen uses the `.gp-admin-page` shell.
	 *
	 * @return bool
	 */
	public static function is_shell_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return in_array( $page, self::SHELL_PAGES, true );
	}

	/**
	 * Add scoped body class on Utilfoge `.gp-admin-page` screens.
	 *
	 * @param string $classes Existing admin body classes.
	 * @return string
	 */
	public function add_shell_body_class( $classes ) {
		if ( self::is_shell_screen() ) {
			$classes .= ' utilfoge-gp-shell';
		}
		return $classes;
	}

	/**
	 * Enqueue GB Free `dist/settings.css` (or local fallback) plus Utilfoge UI JS/CSS.
	 */
	public static function enqueue_assets() {
		$gb_css_path = defined( 'GENERATEBLOCKS_DIR' ) ? GENERATEBLOCKS_DIR . 'dist/settings.css' : '';
		$gb_css_url  = defined( 'GENERATEBLOCKS_DIR_URL' ) ? GENERATEBLOCKS_DIR_URL . 'dist/settings.css' : '';

		if ( '' !== $gb_css_path && '' !== $gb_css_url && file_exists( $gb_css_path ) ) {
			wp_enqueue_style(
				'utilfoge-gp-design-system',
				$gb_css_url,
				array( 'wp-components' ),
				defined( 'GENERATEBLOCKS_VERSION' ) ? GENERATEBLOCKS_VERSION : UTILFOGE_VERSION
			);
		} else {
			wp_enqueue_style(
				'utilfoge-gp-design-system',
				UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-gp-ui-fallback.css',
				array( 'wp-components' ),
				UTILFOGE_Core::asset_version( 'assets/css/utilfoge-gp-ui-fallback.css' )
			);
		}

		wp_enqueue_style(
			'utilfoge-admin-common',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-admin-common.css',
			array( 'utilfoge-gp-design-system' ),
			UTILFOGE_Core::asset_version( 'assets/css/utilfoge-admin-common.css' )
		);

		wp_enqueue_script(
			'utilfoge-admin-ui',
			UTILFOGE_PLUGIN_URL . 'assets/js/utilfoge-admin-ui.js',
			array(),
			UTILFOGE_Core::asset_version( 'assets/js/utilfoge-admin-ui.js' ),
			true
		);
	}

	/**
	 * Return crisp 16px SVG icons (1.5 stroke) for UI chrome.
	 *
	 * @param string $name Icon identifier.
	 * @return string
	 */
	public static function icon( $name ) {
		switch ( $name ) {
			case 'chevron-down':
				return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
			case 'more-vertical':
				return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/></svg>';
			case 'close':
				return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>';
			case 'search':
				return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.3-4.3"/></svg>';
			default:
				return '';
		}
	}

	/**
	 * Render sticky `.gp-page-header` matching GenerateBlocks 2.5+.
	 *
	 * @param string $title         Page title.
	 * @param array  $tabs          Array of `[ 'key' => ..., 'label' => ..., 'url' => ... ]`.
	 * @param string $active_tab    Active tab key.
	 * @param array  $status_notice Optional header status indicator `[ 'text' => ..., 'type' => 'ok'|'warn'|'error' ]`.
	 */
	public static function render_page_header( $title, $tabs = array(), $active_tab = '', $status_notice = array() ) {
		?>
		<header class="gp-page-header">
			<div class="gp-page-header__identity">
				<span class="gp-brand-mark gp-brand-mark--custom">
					<?php echo UTILFOGE_Core::get_brand_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?>
				</span>
				<h1 class="gp-page-header__title"><?php echo esc_html( $title ); ?></h1>
				<?php if ( ! empty( $status_notice['text'] ) ) :
					$n_type = isset( $status_notice['type'] ) ? sanitize_key( (string) $status_notice['type'] ) : 'ok';
					?>
					<span class="uf-header-status uf-header-status--<?php echo esc_attr( $n_type ); ?>"><?php echo esc_html( (string) $status_notice['text'] ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $tabs ) ) : ?>
				<nav class="gp-page-header__tabs" aria-label="<?php echo esc_attr( $title ); ?>">
					<?php foreach ( $tabs as $tab ) : ?>
						<a href="<?php echo esc_url( $tab['url'] ); ?>" class="gp-page-header__tab <?php echo ( ( $tab['key'] ?? '' ) === $active_tab ) ? 'is-current' : ''; ?>">
							<?php echo esc_html( $tab['label'] ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
		</header>
		<?php
	}

	/**
	 * Render editorial `.gp-hero--with-aside` with optional `⋮` menu and split `Add new` button.
	 *
	 * @param array $args Hero configuration.
	 */
	public static function render_hero( $args = array() ) {
		$eyebrow        = (string) ( $args['eyebrow'] ?? '' );
		$headline       = (string) ( $args['headline'] ?? '' );
		$lede           = (string) ( $args['lede'] ?? '' );
		$overflow_items = isset( $args['overflow_items'] ) && is_array( $args['overflow_items'] ) ? $args['overflow_items'] : array();
		$primary_btn    = isset( $args['primary'] ) && is_array( $args['primary'] ) ? $args['primary'] : null;
		$split_items    = isset( $args['split_items'] ) && is_array( $args['split_items'] ) ? $args['split_items'] : array();
		?>
		<section class="gp-admin-page__hero gp-hero--with-aside">
			<div class="gp-hero__main">
				<?php if ( '' !== $eyebrow ) : ?>
					<div class="gp-hero__eyebrow">
						<span class="gp-section-label"><?php echo esc_html( $eyebrow ); ?></span>
					</div>
				<?php endif; ?>
				<h2 class="gp-hero__headline"><?php echo esc_html( $headline ); ?></h2>
				<?php if ( '' !== $lede ) : ?>
					<p class="gp-hero__lede"><?php echo esc_html( $lede ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $overflow_items ) || $primary_btn ) : ?>
				<div class="gp-hero__aside <?php echo '' !== $eyebrow ? 'gp-hero__aside--with-eyebrow' : ''; ?>">
					<?php if ( ! empty( $overflow_items ) ) : ?>
						<?php self::render_overflow_menu( $overflow_items, __( 'More actions', 'utility-for-generatepress' ) ); ?>
					<?php endif; ?>
					<?php if ( $primary_btn ) : ?>
						<?php self::render_split_button( $primary_btn, $split_items ); ?>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Render `.gp-split-button` (`Add new | ▾`) matching GB Pro Overlay Panels & Editor Access.
	 *
	 * @param array $primary Primary button config (`label`, optional `href`, `attrs`).
	 * @param array $items   Dropdown items (`label`, optional `description`, `href`, `attrs`).
	 */
	public static function render_split_button( $primary, $items = array() ) {
		$label = (string) ( $primary['label'] ?? __( 'Add new', 'utility-for-generatepress' ) );
		$href  = isset( $primary['href'] ) ? (string) $primary['href'] : '';
		$attrs = isset( $primary['attrs'] ) && is_array( $primary['attrs'] ) ? $primary['attrs'] : array();
		$attr_str = self::build_attr_string( $attrs );
		$has_items = ! empty( $items );
		$primary_classes = 'gp-button gp-button--medium gp-button--primary' . ( $has_items ? ' gp-split-button__primary' : '' );
		?>
		<div class="gp-split-button gp-split-button--primary gp-split-button--medium" data-uf-menu-root>
			<?php if ( '' !== $href ) : ?>
				<a href="<?php echo esc_url( $href ); ?>" class="<?php echo esc_attr( $primary_classes ); ?>" data-gp-focus="" <?php echo $attr_str; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
					<?php echo esc_html( $label ); ?>
				</a>
			<?php else : ?>
				<button type="button" class="<?php echo esc_attr( $primary_classes ); ?>" data-gp-focus="" <?php echo $attr_str; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
					<?php echo esc_html( $label ); ?>
				</button>
			<?php endif; ?>
			<?php if ( $has_items ) : ?>
				<span class="gp-split-button__divider" aria-hidden="true"></span>
				<button type="button" class="gp-button gp-button--medium gp-button--primary gp-split-button__toggle" aria-expanded="false" aria-label="<?php esc_attr_e( 'More create options', 'utility-for-generatepress' ); ?>" data-uf-menu-toggle data-gp-focus="">
					<?php echo self::icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</button>
				<div class="uf-popover-menu gp-split-button__menu" data-uf-menu-panel hidden>
					<?php foreach ( $items as $item ) : ?>
						<?php
						$i_href  = isset( $item['href'] ) ? (string) $item['href'] : '';
						$i_attrs = self::build_attr_string( isset( $item['attrs'] ) && is_array( $item['attrs'] ) ? $item['attrs'] : array() );
						$i_desc  = (string) ( $item['description'] ?? '' );
						?>
						<?php if ( '' !== $i_href ) : ?>
							<a href="<?php echo esc_url( $i_href ); ?>" class="uf-popover-item" <?php echo $i_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<span class="uf-popover-item__label"><?php echo esc_html( $item['label'] ); ?></span>
								<?php if ( '' !== $i_desc ) : ?>
									<span class="uf-popover-item__desc"><?php echo esc_html( $i_desc ); ?></span>
								<?php endif; ?>
							</a>
						<?php else : ?>
							<button type="button" class="uf-popover-item" <?php echo $i_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<span class="uf-popover-item__label"><?php echo esc_html( $item['label'] ); ?></span>
								<?php if ( '' !== $i_desc ) : ?>
									<span class="uf-popover-item__desc"><?php echo esc_html( $i_desc ); ?></span>
								<?php endif; ?>
							</button>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render `.gp-overflow-menu` (`⋮`) for hero or table row actions.
	 *
	 * @param array  $items Menu items (`label`, optional `href`, `attrs`, `destructive`, `disabled`, `form_action`, `nonce_action`, `hidden_fields`).
	 * @param string $label Accessible trigger label.
	 */
	public static function render_overflow_menu( $items, $label = 'Actions' ) {
		if ( empty( $items ) ) {
			return;
		}
		?>
		<div class="gp-overflow-menu" data-uf-menu-root>
			<button type="button" class="gp-overflow-menu__trigger" aria-expanded="false" aria-label="<?php echo esc_attr( $label ); ?>" data-uf-menu-toggle data-gp-focus="">
				<?php echo self::icon( 'more-vertical' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
			<div class="uf-popover-menu gp-overflow-menu__menu" data-uf-menu-panel hidden>
				<?php foreach ( $items as $item ) : ?>
					<?php
					$cls     = 'uf-popover-item' . ( ! empty( $item['destructive'] ) ? ' is-destructive' : '' ) . ( ! empty( $item['disabled'] ) ? ' is-disabled' : '' );
					$i_href  = isset( $item['href'] ) ? (string) $item['href'] : '';
					$i_attrs = self::build_attr_string( isset( $item['attrs'] ) && is_array( $item['attrs'] ) ? $item['attrs'] : array() );
					?>
					<?php if ( ! empty( $item['form_action'] ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="uf-popover-form">
							<input type="hidden" name="action" value="<?php echo esc_attr( $item['form_action'] ); ?>" />
							<?php
							if ( ! empty( $item['nonce_action'] ) ) {
								wp_nonce_field( $item['nonce_action'] );
							}
							if ( ! empty( $item['hidden_fields'] ) && is_array( $item['hidden_fields'] ) ) {
								foreach ( $item['hidden_fields'] as $hk => $hv ) {
									echo '<input type="hidden" name="' . esc_attr( $hk ) . '" value="' . esc_attr( (string) $hv ) . '" />';
								}
							}
							?>
							<button type="submit" class="<?php echo esc_attr( $cls ); ?>" <?php echo $i_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
								<span class="uf-popover-item__label"><?php echo esc_html( $item['label'] ); ?></span>
							</button>
						</form>
					<?php elseif ( '' !== $i_href && empty( $item['disabled'] ) ) : ?>
						<a href="<?php echo esc_url( $i_href ); ?>" class="<?php echo esc_attr( $cls ); ?>" <?php echo $i_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
							<span class="uf-popover-item__label"><?php echo esc_html( $item['label'] ); ?></span>
						</a>
					<?php else : ?>
						<button type="button" class="<?php echo esc_attr( $cls ); ?>" <?php echo ! empty( $item['disabled'] ) ? 'disabled' : ''; ?> <?php echo $i_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
							<span class="uf-popover-item__label"><?php echo esc_html( $item['label'] ); ?></span>
						</button>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render reusable `.gp-dialog` Import JSON modal (file upload or pasted JSON).
	 *
	 * @param string $modal_id     HTML id.
	 * @param string $title        Modal heading.
	 * @param string $action       `admin-post.php` action name.
	 * @param string $nonce_action Nonce action key.
	 * @param string $description  Short helper text.
	 */
	public static function render_import_modal( $modal_id, $title, $action, $nonce_action, $description = '' ) {
		?>
		<div id="<?php echo esc_attr( $modal_id ); ?>" class="uf-dialog-backdrop" data-uf-modal hidden>
			<div class="gp-dialog uf-dialog" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $modal_id ); ?>-title">
				<div class="uf-dialog__header">
					<h3 id="<?php echo esc_attr( $modal_id ); ?>-title" class="gp-dialog__title" style="margin:0;"><?php echo esc_html( $title ); ?></h3>
					<button type="button" class="gp-icon-button gp-icon-button--medium" data-uf-modal-close aria-label="<?php esc_attr_e( 'Close', 'utility-for-generatepress' ); ?>">
						<?php echo self::icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</button>
				</div>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="uf-dialog__form">
					<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
					<?php wp_nonce_field( $nonce_action ); ?>
					<div class="gp-dialog__body uf-dialog__stack">
						<?php if ( '' !== $description ) : ?>
							<p class="gp-field__help"><?php echo esc_html( $description ); ?></p>
						<?php endif; ?>
						<div class="gp-field">
							<label class="uf-field-label" for="<?php echo esc_attr( $modal_id ); ?>-file"><?php esc_html_e( 'JSON file', 'utility-for-generatepress' ); ?></label>
							<input id="<?php echo esc_attr( $modal_id ); ?>-file" type="file" name="import_file" accept=".json,application/json" class="uf-file-input" />
						</div>
						<div class="gp-field">
							<label class="uf-field-label" for="<?php echo esc_attr( $modal_id ); ?>-json"><?php esc_html_e( 'Or paste JSON', 'utility-for-generatepress' ); ?></label>
							<textarea id="<?php echo esc_attr( $modal_id ); ?>-json" name="import_json" rows="6" class="gp-text-area" style="font-family:var(--gp-font-mono);font-size:12px;" placeholder="{ ... }"></textarea>
						</div>
						<div class="gp-field">
							<label class="uf-field-label" for="<?php echo esc_attr( $modal_id ); ?>-mode"><?php esc_html_e( 'If items already exist', 'utility-for-generatepress' ); ?></label>
							<div class="gp-select gp-select--medium">
								<select id="<?php echo esc_attr( $modal_id ); ?>-mode" name="conflict_mode" class="gp-select__control">
									<option value="skip"><?php esc_html_e( 'Skip existing', 'utility-for-generatepress' ); ?></option>
									<option value="overwrite"><?php esc_html_e( 'Overwrite existing', 'utility-for-generatepress' ); ?></option>
								</select>
								<span class="gp-select__chevron" aria-hidden="true"></span>
							</div>
						</div>
					</div>
					<div class="gp-dialog__actions">
						<button type="button" class="gp-button gp-button--medium gp-button--quiet" data-uf-modal-close><?php esc_html_e( 'Cancel', 'utility-for-generatepress' ); ?></button>
						<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Import', 'utility-for-generatepress' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Build safe HTML attribute string from key => value array.
	 *
	 * @param array $attrs Attributes map.
	 * @return string
	 */
	private static function build_attr_string( $attrs ) {
		$parts = array();
		foreach ( $attrs as $k => $v ) {
			$clean_k = preg_replace( '/[^a-zA-Z0-9\-_:]/', '', (string) $k );
			if ( '' === $clean_k ) {
				continue;
			}
			$parts[] = $clean_k . '="' . esc_attr( (string) $v ) . '"';
		}
		return implode( ' ', $parts );
	}
}
