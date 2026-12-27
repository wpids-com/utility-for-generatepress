<?php
/**
 * Foundry Mandate - Editor Access Profiles (Part of Foundry - Settings group).
 *
 * Original role & post-type access profile system for the Block Editor:
 * - Shape the editing experience per role and post type (disable Code Editor,
 *   lock Global Styles panel, hide Advanced CSS panel, restrict block locking).
 * - Uses native WordPress `block_editor_settings_all` + scoped admin CSS.
 * - Clean `.gp-admin-page` list & custom editor views synced with GB `settings.css`.
 * - Automatically pauses whenever Foundry pauses (GP Pro / GB Pro / GB missing).
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Mandate_Module {

	const OPTION_KEY = 'utilfoge_mandate_profiles';

	/**
	 * Whether Mandate should activate (strictly tied to Foundry).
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

		add_filter( 'block_editor_settings_all', array( $this, 'apply_editor_settings' ), 30, 2 );
		add_filter( 'admin_body_class', array( $this, 'add_editor_restriction_classes' ), 30 );
		add_action( 'admin_head', array( $this, 'output_editor_restriction_css' ), 30 );

		add_action( 'admin_post_utilfoge_mandate_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_utilfoge_mandate_row_action', array( $this, 'handle_row_action' ) );
	}

	/**
	 * Retrieve all stored Mandate access profiles.
	 *
	 * @return array<string, array>
	 */
	public static function get_profiles() {
		$raw = get_option( self::OPTION_KEY, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Return published profiles matching the given user roles and post type.
	 *
	 * @param array<int, string> $roles     User role slugs.
	 * @param string             $post_type Post type slug.
	 * @return array<int, array>
	 */
	public static function get_matching_profiles( $roles, $post_type ) {
		$matched = array();
		if ( empty( $roles ) || '' === $post_type ) {
			return $matched;
		}
		foreach ( self::get_profiles() as $profile ) {
			if ( ! is_array( $profile ) || 'publish' !== ( $profile['status'] ?? 'draft' ) ) {
				continue;
			}
			$p_roles = isset( $profile['roles'] ) && is_array( $profile['roles'] ) ? $profile['roles'] : array();
			$p_types = isset( $profile['post_types'] ) && is_array( $profile['post_types'] ) ? $profile['post_types'] : array();
			if ( empty( array_intersect( $roles, $p_roles ) ) ) {
				continue;
			}
			if ( ! in_array( $post_type, $p_types, true ) ) {
				continue;
			}
			$matched[] = $profile;
		}
		return $matched;
	}

	/**
	 * Aggregate effective restrictions for a user role set and post type.
	 *
	 * @param array<int, string> $roles     User role slugs.
	 * @param string             $post_type Post type slug.
	 * @return array<string, bool>
	 */
	public static function get_effective_rules( $roles, $post_type ) {
		$rules = array(
			'disable_code_editor' => false,
			'disable_custom_css'  => false,
			'lock_global_styles'  => false,
			'hide_advanced_panel' => false,
			'disable_block_lock'  => false,
		);
		foreach ( self::get_matching_profiles( $roles, $post_type ) as $profile ) {
			$perms = isset( $profile['permissions'] ) && is_array( $profile['permissions'] ) ? $profile['permissions'] : array();
			foreach ( $rules as $key => $val ) {
				if ( ! empty( $perms[ $key ] ) ) {
					$rules[ $key ] = true;
				}
			}
		}
		return $rules;
	}

	/**
	 * Apply active Mandate rules to Block Editor settings.
	 *
	 * @param array                         $settings Editor settings.
	 * @param WP_Block_Editor_Context|mixed $context  Editor context.
	 * @return array
	 */
	public function apply_editor_settings( $settings, $context = null ) {
		if ( ! is_array( $settings ) || ! is_user_logged_in() ) {
			return $settings;
		}
		$post_type = '';
		if ( is_object( $context ) && ! empty( $context->post ) && isset( $context->post->post_type ) ) {
			$post_type = (string) $context->post->post_type;
		}
		if ( '' === $post_type ) {
			return $settings;
		}
		$user  = wp_get_current_user();
		$rules = self::get_effective_rules( (array) $user->roles, $post_type );

		if ( $rules['disable_code_editor'] ) {
			$settings['codeEditingEnabled'] = false;
		}
		if ( $rules['disable_block_lock'] ) {
			$settings['canLockBlocks'] = false;
		}
		return $settings;
	}

	/**
	 * Append scoped body classes when Mandate restricts inspector panels for the current screen.
	 *
	 * @param string $classes Existing admin body classes.
	 * @return string
	 */
	public function add_editor_restriction_classes( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! $screen->is_block_editor() || empty( $screen->post_type ) ) {
			return $classes;
		}
		$user  = wp_get_current_user();
		$rules = self::get_effective_rules( (array) $user->roles, (string) $screen->post_type );
		if ( $rules['lock_global_styles'] ) {
			$classes .= ' uf-mandate-lock-styles';
		}
		if ( $rules['hide_advanced_panel'] ) {
			$classes .= ' uf-mandate-hide-advanced';
		}
		if ( $rules['disable_custom_css'] ) {
			$classes .= ' uf-mandate-no-custom-css';
		}
		return $classes;
	}

	/**
	 * Print scoped editor CSS for active Mandate inspector restrictions.
	 */
	public function output_editor_restriction_css() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! $screen->is_block_editor() ) {
			return;
		}
		?>
		<style id="utilfoge-mandate-css">
			body.uf-mandate-hide-advanced .block-editor-block-inspector__advanced { display: none !important; }
			body.uf-mandate-lock-styles .gb-global-styles-panel,
			body.uf-mandate-lock-styles .utilfoge-lexicon-picker { display: none !important; }
			body.uf-mandate-no-custom-css .gb-custom-css-control,
			body.uf-mandate-no-custom-css [data-panel="custom-css"] { display: none !important; }
		</style>
		<?php
	}

	/**
	 * Save handler for creating/updating a Mandate access profile.
	 */
	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_mandate_save' );

		$profiles = self::get_profiles();
		$id       = isset( $_POST['profile_id'] ) ? sanitize_key( wp_unslash( $_POST['profile_id'] ) ) : '';
		$name     = isset( $_POST['profile_name'] ) ? sanitize_text_field( wp_unslash( $_POST['profile_name'] ) ) : '';
		if ( '' === $name ) {
			$name = __( 'Untitled access profile', 'utility-for-generatepress' );
		}
		if ( '' === $id ) {
			$id = sanitize_key( sanitize_title( $name ) . '_' . substr( md5( (string) microtime( true ) ), 0, 5 ) );
		}

		$status = 'publish';
		if ( isset( $_POST['save_mode'] ) && 'draft' === sanitize_key( wp_unslash( $_POST['save_mode'] ) ) ) {
			$status = 'draft';
		}

		$roles = isset( $_POST['roles'] ) && is_array( $_POST['roles'] )
			? array_values( array_map( 'sanitize_key', wp_unslash( $_POST['roles'] ) ) )
			: array();
		$post_types = isset( $_POST['post_types'] ) && is_array( $_POST['post_types'] )
			? array_values( array_map( 'sanitize_key', wp_unslash( $_POST['post_types'] ) ) )
			: array();

		$profiles[ $id ] = array(
			'id'          => $id,
			'name'        => $name,
			'status'      => $status,
			'roles'       => $roles,
			'post_types'  => $post_types,
			'permissions' => array(
				'disable_code_editor' => ! empty( $_POST['perm_disable_code_editor'] ),
				'disable_custom_css'  => ! empty( $_POST['perm_disable_custom_css'] ),
				'lock_global_styles'  => ! empty( $_POST['perm_lock_global_styles'] ),
				'hide_advanced_panel' => ! empty( $_POST['perm_hide_advanced_panel'] ),
				'disable_block_lock'  => ! empty( $_POST['perm_disable_block_lock'] ),
			),
			'updated_at'  => current_time( 'mysql' ),
		);

		update_option( self::OPTION_KEY, $profiles, false );
		wp_safe_redirect( admin_url( 'admin.php?page=utilfoge-mandate&action=edit&id=' . rawurlencode( $id ) . '&mandate_status=saved' ) );
		exit;
	}

	/**
	 * Row action handler (`toggle`, `duplicate`, `delete`).
	 */
	public function handle_row_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_mandate_row_action' );

		$id       = isset( $_POST['profile_id'] ) ? sanitize_key( wp_unslash( $_POST['profile_id'] ) ) : '';
		$op       = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$profiles = self::get_profiles();

		if ( isset( $profiles[ $id ] ) ) {
			if ( 'toggle' === $op ) {
				$profiles[ $id ]['status'] = ( 'publish' === ( $profiles[ $id ]['status'] ?? 'draft' ) ) ? 'draft' : 'publish';
			} elseif ( 'duplicate' === $op ) {
				$copy_id               = sanitize_key( $id . '_copy_' . substr( md5( (string) microtime( true ) ), 0, 4 ) );
				$copy                  = $profiles[ $id ];
				$copy['id']            = $copy_id;
				$copy['name']          = ( $copy['name'] ?? 'Profile' ) . ' (Copy)';
				$copy['status']        = 'draft';
				$profiles[ $copy_id ]  = $copy;
			} elseif ( 'delete' === $op ) {
				unset( $profiles[ $id ] );
			}
			update_option( self::OPTION_KEY, $profiles, false );
		}

		wp_safe_redirect( add_query_arg( 'mandate_status', 'updated', admin_url( 'admin.php?page=utilfoge-mandate' ) ) );
		exit;
	}

	/**
	 * Render Foundry > Mandate screen (list or custom editor).
	 */
	public function render_admin_page() {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $action, array( 'new', 'edit' ), true ) ) {
			$this->render_editor_page();
			return;
		}

		$status   = isset( $_GET['mandate_status'] ) ? sanitize_key( wp_unslash( $_GET['mandate_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$profiles = self::get_profiles();
		$notice   = 'updated' === $status ? array( 'text' => __( 'Access profiles updated', 'utility-for-generatepress' ), 'type' => 'ok' ) : array();
		?>
		<div class="gp-admin-page">
			<?php UTILFOGE_Admin_UI::render_page_header( __( 'Mandate', 'utility-for-generatepress' ), array(), '', $notice ); ?>
			<main class="gp-admin-page__main">
				<?php
				UTILFOGE_Admin_UI::render_hero(
					array(
						'eyebrow'  => __( 'Mandate', 'utility-for-generatepress' ),
						'headline' => __( 'Access profiles shape the editing experience', 'utility-for-generatepress' ),
						'lede'     => __( 'Bind WordPress roles and post types to focused editing guardrails for editors and clients.', 'utility-for-generatepress' ),
						'primary'  => array( 'label' => __( 'Add new', 'utility-for-generatepress' ), 'href' => admin_url( 'admin.php?page=utilfoge-mandate&action=new' ) ),
					)
				);
				?>
				<div class="gp-admin-page__sections">
					<div class="gp-surface" data-uf-filter-table>
						<div class="gp-table__toolbar">
							<div class="gp-filter-tabs">
								<button type="button" class="gp-filter-tabs__tab is-active" data-uf-filter-tab="all"><?php esc_html_e( 'All', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) count( $profiles ) ); ?></span></button>
							</div>
							<div class="gp-table-toolbar__controls">
								<input type="search" class="gp-search-field" placeholder="<?php esc_attr_e( 'Search', 'utility-for-generatepress' ); ?>" data-uf-search />
							</div>
						</div>

						<div class="gp-table" style="--gp-table-columns: 1.5fr 1fr 1fr 120px 48px; --gp-table-align: left;">
							<div class="gp-table__header">
								<span class="gp-section-label"><?php esc_html_e( 'Profile', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-label"><?php esc_html_e( 'Roles', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-label"><?php esc_html_e( 'Post types', 'utility-for-generatepress' ); ?></span>
								<span class="gp-section-label"><?php esc_html_e( 'Status', 'utility-for-generatepress' ); ?></span>
								<span></span>
							</div>
							<?php $idx = 0; foreach ( $profiles as $pid => $pf ) :
								$is_pub   = 'publish' === ( $pf['status'] ?? 'draft' );
								$roles    = ! empty( $pf['roles'] ) ? implode( ', ', (array) $pf['roles'] ) : '–';
								$pts      = ! empty( $pf['post_types'] ) ? implode( ', ', (array) $pf['post_types'] ) : '–';
								$edit_url = admin_url( 'admin.php?page=utilfoge-mandate&action=edit&id=' . rawurlencode( (string) $pid ) );
								?>
								<div class="gp-table-row <?php echo 0 === $idx ? 'gp-table-row--first' : ''; ?>" data-uf-row data-uf-tabs="all" data-uf-search-text="<?php echo esc_attr( strtolower( (string) ( $pf['name'] ?? '' ) . ' ' . $roles . ' ' . $pts ) ); ?>">
									<div class="gp-table-row__title">
										<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( (string) ( $pf['name'] ?? $pid ) ); ?></a>
									</div>
									<div class="gp-table-row__cell"><?php echo esc_html( $roles ); ?></div>
									<div class="gp-table-row__cell uf-mono"><?php echo esc_html( $pts ); ?></div>
									<div class="gp-table-row__cell">
										<span class="uf-status-pill <?php echo $is_pub ? 'uf-status-pill--publish' : 'uf-status-pill--warn'; ?>">
											<?php echo $is_pub ? esc_html__( 'Published', 'utility-for-generatepress' ) : esc_html__( 'Draft', 'utility-for-generatepress' ); ?>
										</span>
									</div>
									<div class="gp-table-row__action">
										<?php
										UTILFOGE_Admin_UI::render_overflow_menu(
											array(
												array( 'label' => __( 'Edit', 'utility-for-generatepress' ), 'href' => $edit_url ),
												array( 'label' => $is_pub ? __( 'Move to draft', 'utility-for-generatepress' ) : __( 'Publish', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_mandate_row_action', 'nonce_action' => 'utilfoge_mandate_row_action', 'hidden_fields' => array( 'profile_id' => (string) $pid, 'op' => 'toggle' ) ),
												array( 'label' => __( 'Duplicate', 'utility-for-generatepress' ), 'form_action' => 'utilfoge_mandate_row_action', 'nonce_action' => 'utilfoge_mandate_row_action', 'hidden_fields' => array( 'profile_id' => (string) $pid, 'op' => 'duplicate' ) ),
												array( 'label' => __( 'Delete', 'utility-for-generatepress' ), 'destructive' => true, 'form_action' => 'utilfoge_mandate_row_action', 'nonce_action' => 'utilfoge_mandate_row_action', 'hidden_fields' => array( 'profile_id' => (string) $pid, 'op' => 'delete' ) ),
											)
										);
										?>
									</div>
								</div>
								<?php ++$idx; endforeach; ?>
							<div class="gp-table-empty" data-uf-empty <?php echo ! empty( $profiles ) ? 'hidden style="display:none;"' : ''; ?>>
								<strong><?php esc_html_e( 'No access profiles yet', 'utility-for-generatepress' ); ?></strong>
								<span><?php esc_html_e( 'Create a profile to lock code editing, global styles, or advanced controls for specific roles.', 'utility-for-generatepress' ); ?></span>
							</div>
						</div>
					</div>
				</div>
			</main>
		</div>
		<?php
	}

	/**
	 * Render custom `.gp-admin-page` Mandate profile editor.
	 */
	public function render_editor_page() {
		$profiles = self::get_profiles();
		$id       = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pf       = ( '' !== $id && isset( $profiles[ $id ] ) ) ? $profiles[ $id ] : array();
		$status   = isset( $_GET['mandate_status'] ) ? sanitize_key( wp_unslash( $_GET['mandate_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_pub   = ! empty( $pf ) && 'publish' === ( $pf['status'] ?? 'draft' );
		$perms    = isset( $pf['permissions'] ) && is_array( $pf['permissions'] ) ? $pf['permissions'] : array();
		$sel_role = isset( $pf['roles'] ) && is_array( $pf['roles'] ) ? $pf['roles'] : array( 'editor' );
		$sel_pt   = isset( $pf['post_types'] ) && is_array( $pf['post_types'] ) ? $pf['post_types'] : array( 'page', 'post' );
		$all_role = wp_roles()->get_names();
		$all_pt   = get_post_types( array( 'show_ui' => true ), 'objects' );
		$notice   = 'saved' === $status ? array( 'text' => __( 'Saved', 'utility-for-generatepress' ), 'type' => 'ok' ) : array();
		?>
		<div class="gp-admin-page">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="utilfoge_mandate_save" />
				<input type="hidden" name="profile_id" value="<?php echo esc_attr( $id ); ?>" />
				<?php wp_nonce_field( 'utilfoge_mandate_save' ); ?>

				<header class="gp-page-header">
					<div class="gp-page-header__identity">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-mandate' ) ); ?>" class="uf-editor-back">&larr; <?php esc_html_e( 'Mandate', 'utility-for-generatepress' ); ?></a>
						<span class="uf-status-pill <?php echo $is_pub ? 'uf-status-pill--publish' : 'uf-status-pill--warn'; ?>">
							<?php echo $is_pub ? esc_html__( 'Published', 'utility-for-generatepress' ) : esc_html__( 'Draft', 'utility-for-generatepress' ); ?>
						</span>
						<?php if ( ! empty( $notice['text'] ) ) : ?>
							<span class="uf-header-status uf-header-status--ok"><?php echo esc_html( $notice['text'] ); ?></span>
						<?php endif; ?>
					</div>
					<div class="uf-editor-header-actions">
						<button type="submit" name="save_mode" value="draft" class="uf-btn-ghost"><?php esc_html_e( 'Save draft', 'utility-for-generatepress' ); ?></button>
						<button type="submit" name="save_mode" value="publish" class="gp-button gp-button--medium gp-button--primary"><?php echo ! empty( $pf ) ? esc_html__( 'Update', 'utility-for-generatepress' ) : esc_html__( 'Publish', 'utility-for-generatepress' ); ?></button>
					</div>
				</header>

				<main class="gp-admin-page__main">
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Access profile', 'utility-for-generatepress' ),
							'headline' => __( 'Define the editing experience for selected roles and post types', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface uf-editor-card">
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="uf_m_name"><?php esc_html_e( 'Profile name', 'utility-for-generatepress' ); ?></label>
								<input id="uf_m_name" type="text" name="profile_name" class="uf-editor-input" value="<?php echo esc_attr( (string) ( $pf['name'] ?? '' ) ); ?>" placeholder="Content editing" required />
							</div>
						</div>

						<div class="gp-surface uf-editor-card">
							<div class="uf-editor-card__header">
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Target roles and post types', 'utility-for-generatepress' ); ?></h2>
							</div>
							<div class="uf-mandate-scope-grid">
								<div class="uf-mandate-scope-col">
									<div class="gp-section-label" style="margin-bottom:8px;"><?php esc_html_e( 'Roles', 'utility-for-generatepress' ); ?></div>
									<?php foreach ( $all_role as $r_slug => $r_label ) :
										$is_on = in_array( $r_slug, $sel_role, true );
										$cb_id = 'uf_role_' . sanitize_key( $r_slug );
										?>
										<div class="uf-toggle-row">
											<span class="uf-toggle-row__label"><?php echo esc_html( translate_user_role( $r_label ) ); ?></span>
											<input type="checkbox" id="<?php echo esc_attr( $cb_id ); ?>" name="roles[]" value="<?php echo esc_attr( $r_slug ); ?>" <?php checked( $is_on ); ?> hidden style="display:none !important;" />
											<button type="button" class="gp-switch <?php echo $is_on ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $is_on ? 'true' : 'false'; ?>" data-uf-switch="<?php echo esc_attr( $cb_id ); ?>">
												<span class="gp-switch__knob"></span>
											</button>
										</div>
									<?php endforeach; ?>
								</div>
								<div class="uf-mandate-scope-col">
									<div class="gp-section-label" style="margin-bottom:8px;"><?php esc_html_e( 'Post types', 'utility-for-generatepress' ); ?></div>
									<?php foreach ( $all_pt as $pt_slug => $pt_obj ) :
										if ( 'attachment' === $pt_slug ) {
											continue;
										}
										$is_on = in_array( $pt_slug, $sel_pt, true );
										$cb_id = 'uf_pt_' . sanitize_key( $pt_slug );
										?>
										<div class="uf-toggle-row">
											<span class="uf-toggle-row__label"><?php echo esc_html( $pt_obj->labels->name ); ?></span>
											<input type="checkbox" id="<?php echo esc_attr( $cb_id ); ?>" name="post_types[]" value="<?php echo esc_attr( $pt_slug ); ?>" <?php checked( $is_on ); ?> hidden style="display:none !important;" />
											<button type="button" class="gp-switch <?php echo $is_on ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $is_on ? 'true' : 'false'; ?>" data-uf-switch="<?php echo esc_attr( $cb_id ); ?>">
												<span class="gp-switch__knob"></span>
											</button>
										</div>
									<?php endforeach; ?>
								</div>
							</div>
						</div>

						<div class="gp-surface" style="padding:0 28px;">
							<div style="padding:20px 0 12px;border-bottom:1px solid var(--gp-hairline,#ebebea);">
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Restrictions', 'utility-for-generatepress' ); ?></h2>
							</div>
							<?php
							$perm_items = array(
								'disable_code_editor' => array(
									'label' => __( 'Disable Code Editor', 'utility-for-generatepress' ),
									'desc'  => __( 'Prevents switching from Visual Editor to raw block markup.', 'utility-for-generatepress' ),
								),
								'disable_block_lock'  => array(
									'label' => __( 'Disable block locking controls', 'utility-for-generatepress' ),
									'desc'  => __( 'Keeps locked layout sections protected from accidental unlocks.', 'utility-for-generatepress' ),
								),
								'lock_global_styles'  => array(
									'label' => __( 'Lock Global Styles and Lexicon picker', 'utility-for-generatepress' ),
									'desc'  => __( 'Hides class and style system controls so editors only update content.', 'utility-for-generatepress' ),
								),
								'disable_custom_css'  => array(
									'label' => __( 'Disable custom CSS panel', 'utility-for-generatepress' ),
									'desc'  => __( 'Hides per-block Custom CSS controls in the inspector.', 'utility-for-generatepress' ),
								),
								'hide_advanced_panel' => array(
									'label' => __( 'Hide Advanced inspector panel', 'utility-for-generatepress' ),
									'desc'  => __( 'Keeps the right sidebar uncluttered for content-focused teams.', 'utility-for-generatepress' ),
								),
							);
							$p_idx = 0;
							foreach ( $perm_items as $p_key => $p_meta ) :
								$is_on = ! empty( $perms[ $p_key ] );
								$cb_id = 'uf_perm_' . $p_key;
								?>
								<div class="gp-list-row <?php echo 0 === $p_idx ? 'gp-list-row--first' : ''; ?>">
									<div class="gp-list-row__content">
										<div class="gp-list-row__title"><?php echo esc_html( $p_meta['label'] ); ?></div>
										<div class="gp-list-row__description"><?php echo esc_html( $p_meta['desc'] ); ?></div>
									</div>
									<div class="gp-switch-row">
										<input type="checkbox" id="<?php echo esc_attr( $cb_id ); ?>" name="perm_<?php echo esc_attr( $p_key ); ?>" value="1" <?php checked( $is_on ); ?> hidden style="display:none !important;" />
										<button type="button" class="gp-switch <?php echo $is_on ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $is_on ? 'true' : 'false'; ?>" data-uf-switch="<?php echo esc_attr( $cb_id ); ?>">
											<span class="gp-switch__knob"></span>
										</button>
									</div>
								</div>
								<?php ++$p_idx; endforeach; ?>
						</div>
					</div>
				</main>
			</form>
		</div>
		<?php
	}
}
