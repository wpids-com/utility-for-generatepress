<?php
/**
 * Archetype & Facet Content Model (Exclusive Foundry Free-Stack Module).
 *
 * - Archetype: Visual CPT & Taxonomy builder + Config-as-Code JSON tab.
 * - Facet:     Visual 10-type Field Group builder (supporting Pages, Posts, CPTs,
 *              and Specific IDs), Visual Option Pages builder, Site Profile,
 *              ACF/SCF/Meta Box Field Bridge, and JSON tab.
 *
 * Static helpers (`upsert_cpt_schema`, `read_fields`, `write_fields`) remain
 * always available for Relay Bridge & Relay MCP even when Foundry is paused.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_Content_Model {

	const CPT_OPTION    = 'utilfoge_registered_cpts';
	const FACET_OPTION  = 'utilfoge_facet_groups';
	const PAGES_OPTION  = 'utilfoge_option_pages';
	const VALUES_PREFIX = 'utilfoge_opt_';

	/**
	 * Core supported Facet field types (deliberately capped at 10 lightweight types;
	 * complex repeaters/relations delegate to ACF/SCF/Meta Box via Field Bridge).
	 *
	 * @var array<string>
	 */
	const FACET_TYPES = array(
		'text',
		'textarea',
		'number',
		'url',
		'email',
		'image',
		'select',
		'toggle',
		'color',
		'group',
	);

	/**
	 * Register WordPress hooks.
	 */
	public function init() {
		if ( class_exists( 'UTILFOGE_Foundry' ) && ! UTILFOGE_Foundry::is_active() ) {
			return;
		}

		add_action( 'init', array( $this, 'register_dynamic_cpts' ), 12 );
		add_action( 'admin_menu', array( $this, 'register_option_pages' ), 999 );
		add_action( 'add_meta_boxes', array( $this, 'register_facet_meta_boxes' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save_facet_meta_boxes' ), 10, 2 );

		// Option page value save.
		add_action( 'admin_post_utilfoge_save_option_page', array( $this, 'handle_option_page_save' ) );

		// Legacy/JSON save handler.
		add_action( 'admin_post_utilfoge_save_content_model', array( $this, 'handle_content_model_save' ) );

		// Visual GUI handlers (Archetype & Facet).
		add_action( 'admin_post_utilfoge_save_archetype_visual', array( $this, 'handle_save_archetype_visual' ) );
		add_action( 'admin_post_utilfoge_delete_archetype', array( $this, 'handle_delete_archetype' ) );
		add_action( 'admin_post_utilfoge_save_facet_group_visual', array( $this, 'handle_save_facet_group_visual' ) );
		add_action( 'admin_post_utilfoge_delete_facet_group', array( $this, 'handle_delete_facet_group' ) );
		add_action( 'admin_post_utilfoge_save_option_page_visual', array( $this, 'handle_save_option_page_visual' ) );
		add_action( 'admin_post_utilfoge_delete_option_page', array( $this, 'handle_delete_option_page' ) );
	}

	/**
	 * Register CPTs and Taxonomies stored in Config-as-Code option.
	 */
	public function register_dynamic_cpts() {
		$schemas = get_option( self::CPT_OPTION, array() );
		if ( ! is_array( $schemas ) ) {
			return;
		}

		foreach ( $schemas as $slug => $cfg ) {
			if ( ! is_array( $cfg ) ) {
				continue;
			}
			$post_type = sanitize_key( $slug );
			if ( '' === $post_type || post_type_exists( $post_type ) ) {
				continue;
			}

			$label    = sanitize_text_field( $cfg['label'] ?? ucfirst( $post_type ) );
			$singular = sanitize_text_field( $cfg['singular_label'] ?? $label );

			register_post_type(
				$post_type,
				array(
					'labels'       => array(
						'name'          => $label,
						'singular_name' => $singular,
					),
					'public'       => isset( $cfg['public'] ) ? (bool) $cfg['public'] : true,
					'has_archive'  => isset( $cfg['has_archive'] ) ? (bool) $cfg['has_archive'] : true,
					'show_in_rest' => true,
					'menu_icon'    => sanitize_text_field( $cfg['menu_icon'] ?? 'dashicons-admin-post' ),
					'supports'     => ! empty( $cfg['supports'] ) && is_array( $cfg['supports'] )
						? array_map( 'sanitize_key', $cfg['supports'] )
						: array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields' ),
					'rewrite'      => array( 'slug' => sanitize_title( $cfg['rewrite_slug'] ?? $post_type ) ),
				)
			);

			if ( ! empty( $cfg['taxonomies'] ) && is_array( $cfg['taxonomies'] ) ) {
				foreach ( $cfg['taxonomies'] as $tax ) {
					$tax_slug  = is_array( $tax ) ? sanitize_key( $tax['slug'] ?? '' ) : sanitize_key( (string) $tax );
					$tax_label = is_array( $tax ) ? sanitize_text_field( $tax['label'] ?? ucfirst( $tax_slug ) ) : ucfirst( str_replace( '_', ' ', $tax_slug ) );
					if ( '' === $tax_slug || taxonomy_exists( $tax_slug ) ) {
						continue;
					}
					register_taxonomy(
						$tax_slug,
						array( $post_type ),
						array(
							'label'        => $tax_label,
							'hierarchical' => is_array( $tax ) && isset( $tax['hierarchical'] ) ? (bool) $tax['hierarchical'] : true,
							'show_in_rest' => true,
							'rewrite'      => array( 'slug' => sanitize_title( $tax_slug ) ),
						)
					);
				}
			}
		}
	}

	/**
	 * Persist a CPT schema via Config-as-Code and flush rewrite rules safely.
	 *
	 * @param array $schema CPT definition with `slug` / `post_type`.
	 * @return array|WP_Error
	 */
	public static function upsert_cpt_schema( $schema ) {
		if ( ! is_array( $schema ) ) {
			return new WP_Error( 'invalid_cpt_schema', __( 'CPT schema must be an object.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
		}
		$post_type = sanitize_key( $schema['post_type'] ?? $schema['slug'] ?? '' );
		if ( '' === $post_type ) {
			return new WP_Error( 'missing_cpt_slug', __( 'CPT post_type/slug is required.', 'utility-for-generatepress' ), array( 'status' => 400 ) );
		}

		$existing               = get_option( self::CPT_OPTION, array() );
		$existing               = is_array( $existing ) ? $existing : array();
		$existing[ $post_type ] = array(
			'label'          => sanitize_text_field( $schema['label'] ?? ucfirst( $post_type ) ),
			'singular_label' => sanitize_text_field( $schema['singular_label'] ?? $schema['label'] ?? ucfirst( $post_type ) ),
			'public'         => isset( $schema['public'] ) ? (bool) $schema['public'] : true,
			'has_archive'    => isset( $schema['has_archive'] ) ? (bool) $schema['has_archive'] : true,
			'rewrite_slug'   => sanitize_title( $schema['rewrite_slug'] ?? $post_type ),
			'menu_icon'      => sanitize_text_field( $schema['menu_icon'] ?? 'dashicons-admin-post' ),
			'supports'       => ! empty( $schema['supports'] ) && is_array( $schema['supports'] ) ? array_map( 'sanitize_key', $schema['supports'] ) : array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields' ),
			'taxonomies'     => ! empty( $schema['taxonomies'] ) && is_array( $schema['taxonomies'] ) ? $schema['taxonomies'] : array(),
		);

		update_option( self::CPT_OPTION, $existing, false );

		$instance = new self();
		$instance->register_dynamic_cpts();
		flush_rewrite_rules( false );

		return array(
			'post_type' => $post_type,
			'schema'    => $existing[ $post_type ],
		);
	}

	/**
	 * Register lightweight Option Pages under Settings.
	 */
	public function register_option_pages() {
		$pages = get_option( self::PAGES_OPTION, array() );
		if ( ! is_array( $pages ) ) {
			return;
		}
		foreach ( $pages as $slug => $page ) {
			if ( ! is_array( $page ) ) {
				continue;
			}
			$clean_slug = 'utilfoge-opt-' . sanitize_key( $slug );
			$title      = sanitize_text_field( $page['title'] ?? ucfirst( $slug ) );
			add_submenu_page(
				'options-general.php',
				$title,
				$title,
				'manage_options',
				$clean_slug,
				function () use ( $slug, $page ) {
					$this->render_option_page( $slug, $page );
				}
			);
		}
	}

	/**
	 * Render a dynamic Option Page form.
	 *
	 * @param string $slug Option page slug.
	 * @param array  $page Page schema.
	 */
	private function render_option_page( $slug, $page ) {
		$values = get_option( self::VALUES_PREFIX . sanitize_key( $slug ), array() );
		$values = is_array( $values ) ? $values : array();
		$fields = isset( $page['fields'] ) && is_array( $page['fields'] ) ? $page['fields'] : array();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( $page['title'] ?? ucfirst( $slug ) ); ?></h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="utilfoge_save_option_page" />
				<input type="hidden" name="page_slug" value="<?php echo esc_attr( sanitize_key( $slug ) ); ?>" />
				<?php wp_nonce_field( 'utilfoge_option_page_' . sanitize_key( $slug ) ); ?>
				<table class="form-table">
					<?php foreach ( $fields as $field ) :
						$key   = sanitize_key( $field['key'] ?? '' );
						$label = sanitize_text_field( $field['label'] ?? $key );
						$type  = sanitize_key( $field['type'] ?? 'text' );
						$val   = isset( $values[ $key ] ) ? $values[ $key ] : '';
						if ( '' === $key ) {
							continue;
						}
						?>
						<tr>
							<th scope="row"><label for="uf_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
							<td>
								<?php if ( 'textarea' === $type ) : ?>
									<textarea id="uf_<?php echo esc_attr( $key ); ?>" name="fields[<?php echo esc_attr( $key ); ?>]" rows="4" class="large-text"><?php echo esc_textarea( (string) $val ); ?></textarea>
								<?php else : ?>
									<input id="uf_<?php echo esc_attr( $key ); ?>" type="text" name="fields[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $val ); ?>" class="regular-text" />
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle saving values from a dynamic Option Page.
	 */
	public function handle_option_page_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		$slug = isset( $_POST['page_slug'] ) ? sanitize_key( wp_unslash( $_POST['page_slug'] ) ) : '';
		check_admin_referer( 'utilfoge_option_page_' . $slug );

		$raw_fields = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? wp_unslash( $_POST['fields'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$clean      = array();
		foreach ( $raw_fields as $k => $v ) {
			$clean[ sanitize_key( (string) $k ) ] = sanitize_textarea_field( (string) $v );
		}
		update_option( self::VALUES_PREFIX . $slug, $clean, false );

		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', admin_url( 'options-general.php?page=utilfoge-opt-' . $slug ) ) );
		exit;
	}

	/**
	 * Field Bridge: Read custom fields across ACF/SCF, Meta Box, or native post_meta.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $keys    Optional list of field keys.
	 * @return array
	 */
	public static function read_fields( $post_id, $keys = array() ) {
		$pid    = absint( $post_id );
		$result = array();
		$source = 'post_meta';

		if ( function_exists( 'get_fields' ) && empty( $keys ) ) {
			$acf_fields = get_fields( $pid );
			return array(
				'post_id' => $pid,
				'source'  => 'acf',
				'fields'  => is_array( $acf_fields ) ? $acf_fields : array(),
			);
		}

		if ( empty( $keys ) ) {
			$all = get_post_meta( $pid );
			if ( is_array( $all ) ) {
				foreach ( $all as $k => $vals ) {
					if ( 0 === strpos( $k, '_' ) ) {
						continue;
					}
					$result[ $k ] = count( $vals ) === 1 ? maybe_unserialize( $vals[0] ) : array_map( 'maybe_unserialize', $vals );
				}
			}
		} else {
			foreach ( $keys as $k ) {
				$clean_key = sanitize_key( (string) $k );
				if ( function_exists( 'get_field' ) ) {
					$source               = 'acf';
					$result[ $clean_key ] = get_field( $clean_key, $pid );
				} elseif ( function_exists( 'rwmb_meta' ) ) {
					$source               = 'metabox';
					$result[ $clean_key ] = rwmb_meta( $clean_key, array(), $pid );
				} else {
					$result[ $clean_key ] = get_post_meta( $pid, $clean_key, true );
				}
			}
		}

		return array(
			'post_id' => $pid,
			'source'  => $source,
			'fields'  => $result,
		);
	}

	/**
	 * Field Bridge: Write custom fields via ACF/SCF, Meta Box, or native post_meta.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $fields  Associative map of key => value.
	 * @return array
	 */
	public static function write_fields( $post_id, $fields ) {
		$pid     = absint( $post_id );
		$updated = array();
		$source  = 'post_meta';

		if ( ! is_array( $fields ) ) {
			return array( 'post_id' => $pid, 'source' => $source, 'updated' => array() );
		}

		foreach ( $fields as $key => $raw_value ) {
			$clean_key = sanitize_key( (string) $key );
			if ( '' === $clean_key ) {
				continue;
			}

			$type  = 'auto';
			$value = $raw_value;
			if ( is_array( $raw_value ) && array_key_exists( 'value', $raw_value ) && isset( $raw_value['type'] ) ) {
				$type  = sanitize_key( (string) $raw_value['type'] );
				$value = $raw_value['value'];
			}

			$clean_value = self::sanitize_field_value( $value, $type );

			if ( function_exists( 'update_field' ) ) {
				$source = 'acf';
				update_field( $clean_key, $clean_value, $pid );
			} elseif ( function_exists( 'rwmb_set_meta' ) ) {
				$source = 'metabox';
				rwmb_set_meta( $pid, $clean_key, $clean_value );
			} else {
				update_post_meta( $pid, $clean_key, $clean_value );
			}
			$updated[] = $clean_key;
		}

		return array(
			'post_id' => $pid,
			'source'  => $source,
			'updated' => $updated,
		);
	}

	/**
	 * Sanitize a custom field value based on explicit or inferred type.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  Expected type.
	 * @return mixed
	 */
	private static function sanitize_field_value( $value, $type = 'auto' ) {
		if ( 'number' === $type ) {
			return is_numeric( $value ) ? ( false !== strpos( (string) $value, '.' ) ? (float) $value : (int) $value ) : 0;
		}
		if ( 'url' === $type ) {
			return esc_url_raw( (string) $value );
		}
		if ( 'textarea' === $type ) {
			return sanitize_textarea_field( (string) $value );
		}
		if ( 'text' === $type ) {
			return sanitize_text_field( (string) $value );
		}
		if ( 'array' === $type || is_array( $value ) ) {
			if ( ! is_array( $value ) ) {
				return array();
			}
			$clean = array();
			foreach ( $value as $k => $v ) {
				$ck           = is_int( $k ) ? $k : sanitize_key( (string) $k );
				$clean[ $ck ] = self::sanitize_field_value( $v, 'auto' );
			}
			return $clean;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			if ( preg_match( '#^https?://#i', trim( $value ) ) ) {
				return esc_url_raw( $value );
			}
			return false !== strpos( $value, "\n" ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		}
		return '';
	}

	/**
	 * Handle saving visual Archetype CPT & Taxonomies form.
	 */
	public function handle_save_archetype_visual() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_save_archetype_visual' );

		$label    = isset( $_POST['cpt_label'] ) ? sanitize_text_field( wp_unslash( $_POST['cpt_label'] ) ) : '';
		$singular = isset( $_POST['cpt_singular'] ) ? sanitize_text_field( wp_unslash( $_POST['cpt_singular'] ) ) : $label;
		$raw_slug = isset( $_POST['cpt_slug'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_POST['cpt_slug'] ) ) ) ? sanitize_text_field( wp_unslash( $_POST['cpt_slug'] ) ) : $label;
		$slug     = sanitize_key( str_replace( '-', '_', sanitize_title( $raw_slug ) ) );

		if ( '' === $slug ) {
			wp_safe_redirect( add_query_arg( 'cm_status', 'invalid', admin_url( 'admin.php?page=utilfoge-archetype' ) ) );
			exit;
		}

		$tax_slugs = isset( $_POST['tax_slug'] ) && is_array( $_POST['tax_slug'] ) ? wp_unslash( $_POST['tax_slug'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$tax_lbls  = isset( $_POST['tax_label'] ) && is_array( $_POST['tax_label'] ) ? wp_unslash( $_POST['tax_label'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$tax_hier  = isset( $_POST['tax_hier'] ) && is_array( $_POST['tax_hier'] ) ? wp_unslash( $_POST['tax_hier'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$taxes     = array();
		foreach ( $tax_slugs as $i => $raw_ts ) {
			$ts = sanitize_key( (string) $raw_ts );
			if ( '' === $ts ) {
				continue;
			}
			$taxes[] = array(
				'slug'         => $ts,
				'label'        => isset( $tax_lbls[ $i ] ) && '' !== trim( (string) $tax_lbls[ $i ] ) ? sanitize_text_field( (string) $tax_lbls[ $i ] ) : ucfirst( $ts ),
				'hierarchical' => isset( $tax_hier[ $i ] ) && '1' === (string) $tax_hier[ $i ],
			);
		}

		$supports = isset( $_POST['cpt_supports'] ) && is_array( $_POST['cpt_supports'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['cpt_supports'] ) )
			: array( 'title', 'editor' );

		self::upsert_cpt_schema(
			array(
				'post_type'      => $slug,
				'label'          => '' !== $label ? $label : ucfirst( $slug ),
				'singular_label' => '' !== $singular ? $singular : ucfirst( $slug ),
				'rewrite_slug'   => isset( $_POST['cpt_rewrite'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_POST['cpt_rewrite'] ) ) ) ? sanitize_title( wp_unslash( $_POST['cpt_rewrite'] ) ) : $slug,
				'menu_icon'      => isset( $_POST['cpt_icon'] ) ? sanitize_text_field( wp_unslash( $_POST['cpt_icon'] ) ) : 'dashicons-admin-post',
				'public'         => ! empty( $_POST['cpt_public'] ),
				'has_archive'    => ! empty( $_POST['cpt_archive'] ),
				'supports'       => $supports,
				'taxonomies'     => $taxes,
			)
		);

		wp_safe_redirect( add_query_arg( array( 'tab' => 'post_types', 'cm_status' => 'saved' ), admin_url( 'admin.php?page=utilfoge-archetype' ) ) );
		exit;
	}

	/**
	 * Delete an Archetype CPT schema.
	 */
	public function handle_delete_archetype() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_delete_archetype' );
		$slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : '';
		$cpts = get_option( self::CPT_OPTION, array() );
		if ( is_array( $cpts ) && isset( $cpts[ $slug ] ) ) {
			unset( $cpts[ $slug ] );
			update_option( self::CPT_OPTION, $cpts, false );
			flush_rewrite_rules( false );
		}
		wp_safe_redirect( add_query_arg( array( 'tab' => 'post_types', 'cm_status' => 'deleted' ), admin_url( 'admin.php?page=utilfoge-archetype' ) ) );
		exit;
	}

	/**
	 * Handle saving a visual Facet Field Group.
	 */
	public function handle_save_facet_group_visual() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_save_facet_group_visual' );

		$title    = isset( $_POST['fg_title'] ) ? sanitize_text_field( wp_unslash( $_POST['fg_title'] ) ) : '';
		$raw_key  = isset( $_POST['fg_key'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_POST['fg_key'] ) ) ) ? sanitize_text_field( wp_unslash( $_POST['fg_key'] ) ) : $title;
		$key      = sanitize_key( str_replace( '-', '_', sanitize_title( $raw_key ) ) );
		$pts      = isset( $_POST['fg_post_types'] ) && is_array( $_POST['fg_post_types'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['fg_post_types'] ) ) : array( 'page' );
		$spec_ids = isset( $_POST['fg_specific_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['fg_specific_ids'] ) ) : '';

		if ( '' === $key ) {
			wp_safe_redirect( add_query_arg( array( 'tab' => 'facet_groups', 'cm_status' => 'invalid' ), admin_url( 'admin.php?page=utilfoge-facet' ) ) );
			exit;
		}

		$f_labels = isset( $_POST['f_label'] ) && is_array( $_POST['f_label'] ) ? wp_unslash( $_POST['f_label'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$f_keys   = isset( $_POST['f_key'] ) && is_array( $_POST['f_key'] ) ? wp_unslash( $_POST['f_key'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$f_types  = isset( $_POST['f_type'] ) && is_array( $_POST['f_type'] ) ? wp_unslash( $_POST['f_type'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$f_extras = isset( $_POST['f_extra'] ) && is_array( $_POST['f_extra'] ) ? wp_unslash( $_POST['f_extra'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$fields = array();
		foreach ( $f_keys as $i => $raw_fk ) {
			$lbl = isset( $f_labels[ $i ] ) ? sanitize_text_field( (string) $f_labels[ $i ] ) : '';
			$fk  = '' !== trim( (string) $raw_fk ) ? sanitize_key( (string) $raw_fk ) : sanitize_key( str_replace( '-', '_', sanitize_title( $lbl ) ) );
			if ( '' === $fk ) {
				continue;
			}
			$ft = isset( $f_types[ $i ] ) ? sanitize_key( (string) $f_types[ $i ] ) : 'text';
			if ( ! in_array( $ft, self::FACET_TYPES, true ) ) {
				$ft = 'text';
			}
			$entry = array(
				'key'   => $fk,
				'label' => '' !== $lbl ? $lbl : ucfirst( str_replace( '_', ' ', $fk ) ),
				'type'  => $ft,
			);
			$extra = isset( $f_extras[ $i ] ) ? trim( (string) $f_extras[ $i ] ) : '';
			if ( 'select' === $ft && '' !== $extra ) {
				$entry['choices'] = array_values( array_filter( array_map( 'trim', explode( ',', $extra ) ) ) );
			} elseif ( 'group' === $ft && '' !== $extra ) {
				$subs = array();
				foreach ( explode( ',', $extra ) as $pair ) {
					$parts = array_map( 'trim', explode( ':', $pair, 2 ) );
					$sk    = sanitize_key( $parts[0] );
					if ( '' === $sk ) {
						continue;
					}
					$subs[] = array(
						'key'   => $sk,
						'label' => isset( $parts[1] ) && '' !== $parts[1] ? sanitize_text_field( $parts[1] ) : ucfirst( $sk ),
						'type'  => 'text',
					);
				}
				$entry['sub_fields'] = $subs;
			}
			$fields[] = $entry;
		}

		$groups         = get_option( self::FACET_OPTION, array() );
		$groups         = is_array( $groups ) ? $groups : array();
		$groups[ $key ] = array(
			'title'        => '' !== $title ? $title : ucfirst( $key ),
			'post_types'   => array_values( array_filter( $pts ) ),
			'specific_ids' => $spec_ids,
			'fields'       => $fields,
		);

		update_option( self::FACET_OPTION, self::sanitize_facet_groups( $groups ), false );
		wp_safe_redirect( add_query_arg( array( 'tab' => 'facet_groups', 'cm_status' => 'saved' ), admin_url( 'admin.php?page=utilfoge-facet' ) ) );
		exit;
	}

	/**
	 * Delete a Facet Field Group.
	 */
	public function handle_delete_facet_group() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_delete_facet_group' );
		$key    = isset( $_GET['key'] ) ? sanitize_key( wp_unslash( $_GET['key'] ) ) : '';
		$groups = get_option( self::FACET_OPTION, array() );
		if ( is_array( $groups ) && isset( $groups[ $key ] ) ) {
			unset( $groups[ $key ] );
			update_option( self::FACET_OPTION, $groups, false );
		}
		wp_safe_redirect( add_query_arg( array( 'tab' => 'facet_groups', 'cm_status' => 'deleted' ), admin_url( 'admin.php?page=utilfoge-facet' ) ) );
		exit;
	}

	/**
	 * Handle saving a visual Option Page schema.
	 */
	public function handle_save_option_page_visual() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_save_option_page_visual' );

		$title    = isset( $_POST['op_title'] ) ? sanitize_text_field( wp_unslash( $_POST['op_title'] ) ) : '';
		$raw_slug = isset( $_POST['op_slug'] ) && '' !== trim( sanitize_text_field( wp_unslash( $_POST['op_slug'] ) ) ) ? sanitize_text_field( wp_unslash( $_POST['op_slug'] ) ) : $title;
		$slug     = sanitize_key( str_replace( '-', '_', sanitize_title( $raw_slug ) ) );

		if ( '' === $slug ) {
			wp_safe_redirect( add_query_arg( array( 'tab' => 'option_pages', 'cm_status' => 'invalid' ), admin_url( 'admin.php?page=utilfoge-facet' ) ) );
			exit;
		}

		$keys   = isset( $_POST['op_f_key'] ) && is_array( $_POST['op_f_key'] ) ? wp_unslash( $_POST['op_f_key'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$labels = isset( $_POST['op_f_label'] ) && is_array( $_POST['op_f_label'] ) ? wp_unslash( $_POST['op_f_label'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$types  = isset( $_POST['op_f_type'] ) && is_array( $_POST['op_f_type'] ) ? wp_unslash( $_POST['op_f_type'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$fields = array();
		foreach ( $keys as $i => $raw_k ) {
			$fk = sanitize_key( (string) $raw_k );
			if ( '' === $fk ) {
				continue;
			}
			$ft       = ( isset( $types[ $i ] ) && 'textarea' === $types[ $i ] ) ? 'textarea' : 'text';
			$fields[] = array(
				'key'   => $fk,
				'label' => isset( $labels[ $i ] ) && '' !== trim( (string) $labels[ $i ] ) ? sanitize_text_field( (string) $labels[ $i ] ) : ucfirst( $fk ),
				'type'  => $ft,
			);
		}

		$pages          = get_option( self::PAGES_OPTION, array() );
		$pages          = is_array( $pages ) ? $pages : array();
		$pages[ $slug ] = array(
			'title'  => '' !== $title ? $title : ucfirst( $slug ),
			'fields' => $fields,
		);
		update_option( self::PAGES_OPTION, $pages, false );

		wp_safe_redirect( add_query_arg( array( 'tab' => 'option_pages', 'cm_status' => 'saved' ), admin_url( 'admin.php?page=utilfoge-facet' ) ) );
		exit;
	}

	/**
	 * Delete an Option Page schema.
	 */
	public function handle_delete_option_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_delete_option_page' );
		$slug  = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : '';
		$pages = get_option( self::PAGES_OPTION, array() );
		if ( is_array( $pages ) && isset( $pages[ $slug ] ) ) {
			unset( $pages[ $slug ] );
			update_option( self::PAGES_OPTION, $pages, false );
		}
		wp_safe_redirect( add_query_arg( array( 'tab' => 'option_pages', 'cm_status' => 'deleted' ), admin_url( 'admin.php?page=utilfoge-facet' ) ) );
		exit;
	}

	/**
	 * Handle saving raw JSON or Site Profile from WP Admin.
	 */
	public function handle_content_model_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'utility-for-generatepress' ) );
		}
		check_admin_referer( 'utilfoge_save_content_model' );

		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : 'cpts';
		$status  = 'invalid';

		if ( 'cpts' === $section ) {
			$raw = isset( $_POST['cpts_json'] ) ? wp_unslash( $_POST['cpts_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$dec = json_decode( (string) $raw, true );
			if ( is_array( $dec ) ) {
				$sanitized = array();
				foreach ( $dec as $slug => $cfg ) {
					$k = sanitize_key( (string) $slug );
					if ( '' === $k || ! is_array( $cfg ) ) {
						continue;
					}
					$sanitized[ $k ] = array(
						'label'          => sanitize_text_field( $cfg['label'] ?? ucfirst( $k ) ),
						'singular_label' => sanitize_text_field( $cfg['singular_label'] ?? $cfg['label'] ?? ucfirst( $k ) ),
						'public'         => isset( $cfg['public'] ) ? (bool) $cfg['public'] : true,
						'has_archive'    => isset( $cfg['has_archive'] ) ? (bool) $cfg['has_archive'] : true,
						'rewrite_slug'   => sanitize_title( $cfg['rewrite_slug'] ?? $k ),
						'menu_icon'      => sanitize_text_field( $cfg['menu_icon'] ?? 'dashicons-admin-post' ),
						'supports'       => ! empty( $cfg['supports'] ) && is_array( $cfg['supports'] ) ? array_map( 'sanitize_key', $cfg['supports'] ) : array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields' ),
						'taxonomies'     => ! empty( $cfg['taxonomies'] ) && is_array( $cfg['taxonomies'] ) ? $cfg['taxonomies'] : array(),
					);
				}
				update_option( self::CPT_OPTION, $sanitized, false );
				$this->register_dynamic_cpts();
				flush_rewrite_rules( false );
				$status = 'saved';
			}
		} elseif ( 'facet_json' === $section ) {
			$raw_fg = isset( $_POST['facet_groups_json'] ) ? wp_unslash( $_POST['facet_groups_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw_op = isset( $_POST['option_pages_json'] ) ? wp_unslash( $_POST['option_pages_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$dec_fg = json_decode( (string) $raw_fg, true );
			$dec_op = json_decode( (string) $raw_op, true );
			if ( is_array( $dec_fg ) && is_array( $dec_op ) ) {
				update_option( self::FACET_OPTION, self::sanitize_facet_groups( $dec_fg ), false );
				update_option( self::PAGES_OPTION, $dec_op, false );
				$status = 'saved';
			}
		} elseif ( 'site_profile' === $section ) {
			$fields = array(
				'primary_offer_usp',
				'primary_cta_label',
				'cta_destination_type',
				'cta_destination_value',
				'ga4_event_name',
				'google_ads_label',
				'meta_pixel_event',
				'schema_type',
			);
			$clean = array();
			foreach ( $fields as $fk ) {
				if ( isset( $_POST['profile'][ $fk ] ) ) {
					$clean[ $fk ] = sanitize_textarea_field( wp_unslash( $_POST['profile'][ $fk ] ) );
				}
			}
			update_option( UTILFOGE_Bridge::PROFILE_OPTION, $clean, false );
			$status = 'saved';
		}

		$return_page = ( 'cpts' === $section ) ? 'utilfoge-archetype' : 'utilfoge-facet';
		$return_tab  = ( 'cpts' === $section ) ? 'json' : ( 'facet_json' === $section ? 'json' : $section );
		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'       => $return_tab,
					'cm_status' => $status,
				),
				admin_url( 'admin.php?page=' . $return_page )
			)
		);
		exit;
	}

	/**
	 * Sanitize Facet field group definitions (capped to 10 core types).
	 *
	 * @param array $groups Raw groups array.
	 * @return array
	 */
	public static function sanitize_facet_groups( $groups ) {
		$out = array();
		if ( ! is_array( $groups ) ) {
			return $out;
		}
		foreach ( $groups as $group_key => $group ) {
			$gk = sanitize_key( (string) $group_key );
			if ( '' === $gk || ! is_array( $group ) ) {
				continue;
			}
			$fields = array();
			if ( ! empty( $group['fields'] ) && is_array( $group['fields'] ) ) {
				foreach ( $group['fields'] as $f ) {
					if ( ! is_array( $f ) || empty( $f['key'] ) ) {
						continue;
					}
					$type = sanitize_key( (string) ( $f['type'] ?? 'text' ) );
					if ( ! in_array( $type, self::FACET_TYPES, true ) ) {
						$type = 'text';
					}
					$entry = array(
						'key'   => sanitize_key( (string) $f['key'] ),
						'label' => sanitize_text_field( (string) ( $f['label'] ?? $f['key'] ) ),
						'type'  => $type,
					);
					if ( 'select' === $type && ! empty( $f['choices'] ) && is_array( $f['choices'] ) ) {
						$entry['choices'] = array_map( 'sanitize_text_field', $f['choices'] );
					}
					if ( 'group' === $type && ! empty( $f['sub_fields'] ) && is_array( $f['sub_fields'] ) ) {
						$subs = array();
						foreach ( $f['sub_fields'] as $sf ) {
							if ( ! is_array( $sf ) || empty( $sf['key'] ) ) {
								continue;
							}
							$st = sanitize_key( (string) ( $sf['type'] ?? 'text' ) );
							if ( 'group' === $st || ! in_array( $st, self::FACET_TYPES, true ) ) {
								$st = 'text';
							}
							$subs[] = array(
								'key'   => sanitize_key( (string) $sf['key'] ),
								'label' => sanitize_text_field( (string) ( $sf['label'] ?? $sf['key'] ) ),
								'type'  => $st,
							);
						}
						$entry['sub_fields'] = $subs;
					}
					$fields[] = $entry;
				}
			}
			$out[ $gk ] = array(
				'title'        => sanitize_text_field( (string) ( $group['title'] ?? ucfirst( $gk ) ) ),
				'post_types'   => ! empty( $group['post_types'] ) && is_array( $group['post_types'] )
					? array_map( 'sanitize_key', $group['post_types'] )
					: array( 'page' ),
				'specific_ids' => isset( $group['specific_ids'] ) ? sanitize_text_field( (string) $group['specific_ids'] ) : '',
				'fields'       => $fields,
			);
		}
		return $out;
	}

	/**
	 * Register meta boxes for defined Facet field groups (respecting Specific IDs filter).
	 *
	 * @param string  $post_type Post type slug.
	 * @param WP_Post $post      Post object (optional).
	 */
	public function register_facet_meta_boxes( $post_type = '', $post = null ) {
		$groups = get_option( self::FACET_OPTION, array() );
		if ( ! is_array( $groups ) ) {
			return;
		}
		foreach ( $groups as $group_key => $group ) {
			if ( ! is_array( $group ) || empty( $group['fields'] ) ) {
				continue;
			}
			$post_types = ! empty( $group['post_types'] ) && is_array( $group['post_types'] ) ? $group['post_types'] : array( 'page' );
			if ( $post_type && ! in_array( $post_type, $post_types, true ) ) {
				continue;
			}
			if ( ! empty( $group['specific_ids'] ) && $post && isset( $post->ID ) ) {
				$allowed_ids = array_filter( array_map( 'absint', explode( ',', (string) $group['specific_ids'] ) ) );
				if ( ! empty( $allowed_ids ) && ! in_array( (int) $post->ID, $allowed_ids, true ) ) {
					continue;
				}
			}
			foreach ( $post_types as $pt ) {
				add_meta_box(
					'utilfoge_facet_' . sanitize_key( (string) $group_key ),
					sanitize_text_field( (string) ( $group['title'] ?? ucfirst( (string) $group_key ) ) ),
					function ( $p ) use ( $group_key, $group ) {
						$this->render_facet_meta_box( $p, $group_key, $group );
					},
					sanitize_key( (string) $pt ),
					'normal',
					'default'
				);
			}
		}
	}

	/**
	 * Render Facet meta box inputs for all 10 core field types.
	 *
	 * @param WP_Post $post      Current post.
	 * @param string  $group_key Group slug.
	 * @param array   $group     Group schema.
	 */
	private function render_facet_meta_box( $post, $group_key, $group ) {
		wp_nonce_field( 'utilfoge_facet_save_' . $group_key, 'utilfoge_facet_nonce_' . $group_key );
		echo '<table class="form-table" style="margin-top:0;">';
		foreach ( $group['fields'] as $field ) {
			$key   = sanitize_key( (string) ( $field['key'] ?? '' ) );
			$label = sanitize_text_field( (string) ( $field['label'] ?? $key ) );
			$type  = sanitize_key( (string) ( $field['type'] ?? 'text' ) );
			$val   = get_post_meta( $post->ID, $key, true );
			$name  = 'utilfoge_facet[' . $group_key . '][' . $key . ']';
			echo '<tr><th style="width:200px;"><label>' . esc_html( $label ) . '<br/><code style="font-weight:400;font-size:11px;">' . esc_html( $key . ' (' . $type . ')' ) . '</code></label></th><td>';
			if ( 'textarea' === $type ) {
				echo '<textarea name="' . esc_attr( $name ) . '" rows="3" class="large-text">' . esc_textarea( (string) $val ) . '</textarea>';
			} elseif ( 'number' === $type ) {
				echo '<input type="number" step="any" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '" class="regular-text" />';
			} elseif ( 'url' === $type ) {
				echo '<input type="url" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '" class="large-text" placeholder="https://" />';
			} elseif ( 'email' === $type ) {
				echo '<input type="email" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '" class="regular-text" />';
			} elseif ( 'image' === $type ) {
				echo '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '" class="regular-text" placeholder="Attachment ID or URL" />';
			} elseif ( 'color' === $type ) {
				echo '<input type="color" name="' . esc_attr( $name ) . '" value="' . esc_attr( preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $val ) ? (string) $val : '#2563eb' ) . '" />';
			} elseif ( 'toggle' === $type ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( ! empty( $val ), true, false ) . ' /> ' . esc_html__( 'Enabled', 'utility-for-generatepress' ) . '</label>';
			} elseif ( 'select' === $type ) {
				echo '<select name="' . esc_attr( $name ) . '">';
				foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
					echo '<option value="' . esc_attr( (string) $choice ) . '" ' . selected( (string) $val, (string) $choice, false ) . '>' . esc_html( (string) $choice ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'group' === $type ) {
				$group_val = is_array( $val ) ? $val : array();
				foreach ( (array) ( $field['sub_fields'] ?? array() ) as $sf ) {
					$sk = sanitize_key( (string) ( $sf['key'] ?? '' ) );
					$sl = sanitize_text_field( (string) ( $sf['label'] ?? $sk ) );
					$sv = isset( $group_val[ $sk ] ) ? $group_val[ $sk ] : '';
					echo '<div style="margin-bottom:6px;"><label style="display:inline-block;width:120px;">' . esc_html( $sl ) . '</label><input type="text" name="' . esc_attr( $name . '[' . $sk . ']' ) . '" value="' . esc_attr( (string) $sv ) . '" class="regular-text" /></div>';
				}
			} else {
				echo '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $val ) . '" class="regular-text" />';
			}
			echo '</td></tr>';
		}
		echo '</table>';
	}

	/**
	 * Persist Facet meta box values with strict per-type sanitization.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_facet_meta_boxes( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$groups = get_option( self::FACET_OPTION, array() );
		if ( ! is_array( $groups ) ) {
			return;
		}
		foreach ( $groups as $group_key => $group ) {
			if ( empty( $group['post_types'] ) || ! in_array( $post->post_type, (array) $group['post_types'], true ) ) {
				continue;
			}
			$nonce_key = 'utilfoge_facet_nonce_' . $group_key;
			$nonce     = isset( $_POST[ $nonce_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $nonce_key ] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'utilfoge_facet_save_' . $group_key ) ) {
				continue;
			}
			$submitted = isset( $_POST['utilfoge_facet'][ $group_key ] ) && is_array( $_POST['utilfoge_facet'][ $group_key ] )
				? wp_unslash( $_POST['utilfoge_facet'][ $group_key ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				: array();
			foreach ( (array) ( $group['fields'] ?? array() ) as $field ) {
				$key  = sanitize_key( (string) ( $field['key'] ?? '' ) );
				$type = sanitize_key( (string) ( $field['type'] ?? 'text' ) );
				$raw  = isset( $submitted[ $key ] ) ? $submitted[ $key ] : '';
				if ( 'toggle' === $type ) {
					update_post_meta( $post_id, $key, ! empty( $raw ) ? '1' : '0' );
				} elseif ( 'email' === $type ) {
					update_post_meta( $post_id, $key, sanitize_email( (string) $raw ) );
				} elseif ( 'color' === $type ) {
					$hex = sanitize_hex_color( (string) $raw );
					update_post_meta( $post_id, $key, $hex ?: '' );
				} elseif ( 'image' === $type ) {
					update_post_meta( $post_id, $key, is_numeric( $raw ) ? absint( $raw ) : esc_url_raw( (string) $raw ) );
				} elseif ( 'select' === $type ) {
					$choices = isset( $field['choices'] ) && is_array( $field['choices'] ) ? array_map( 'strval', $field['choices'] ) : array();
					$val     = sanitize_text_field( (string) $raw );
					if ( in_array( $val, $choices, true ) ) {
						update_post_meta( $post_id, $key, $val );
					}
				} else {
					update_post_meta( $post_id, $key, self::sanitize_field_value( $raw, $type ) );
				}
			}
		}
	}

	/**
	 * Render Foundry > Archetype page using `.gp-admin-page` list-first shell + visual editor.
	 */
	public function render_archetype_page() {
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'post_types'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['cm_status'] ) ? sanitize_key( wp_unslash( $_GET['cm_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit   = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cpts   = get_option( self::CPT_OPTION, array() );
		$cpts   = is_array( $cpts ) ? $cpts : array();
		$active = ( '' !== $edit && isset( $cpts[ $edit ] ) ) ? $cpts[ $edit ] : array();
		$supps  = ! empty( $active['supports'] ) && is_array( $active['supports'] ) ? $active['supports'] : array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields' );
		$taxes  = ! empty( $active['taxonomies'] ) && is_array( $active['taxonomies'] ) ? $active['taxonomies'] : array();
		?>
		<div class="gp-admin-page">
			<?php
			UTILFOGE_Admin_UI::render_page_header(
				__( 'Archetype', 'utility-for-generatepress' ),
				array(
					array( 'key' => 'post_types', 'label' => __( 'Post types', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-archetype&tab=post_types' ) ),
					array( 'key' => 'json', 'label' => __( 'JSON', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-archetype&tab=json' ) ),
				),
				$tab
			);
			?>
			<main class="gp-admin-page__main">
				<?php if ( 'saved' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Post type saved and rewrite rules flushed', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'deleted' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Post type removed and rewrite rules flushed', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Invalid input or JSON format', 'utility-for-generatepress' ); ?></div>
				<?php endif; ?>

				<?php if ( 'json' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Archetype', 'utility-for-generatepress' ),
							'headline' => __( 'Config-as-code post type schemas', 'utility-for-generatepress' ),
							'lede'     => __( 'Import, export, or bulk-edit Custom Post Type definitions as JSON.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface gp-surface--padded">
							<input type="hidden" name="action" value="utilfoge_save_content_model" />
							<input type="hidden" name="section" value="cpts" />
							<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
							<textarea name="cpts_json" rows="16" class="gp-text-area uf-mono" style="font-size:12px;"><?php echo esc_textarea( (string) wp_json_encode( $cpts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
							<div style="margin-top:16px;">
								<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save JSON and flush rules', 'utility-for-generatepress' ); ?></button>
							</div>
						</form>
					</div>
				<?php else : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'        => __( 'Archetype', 'utility-for-generatepress' ),
							'headline'       => __( 'Structure content with custom post types', 'utility-for-generatepress' ),
							'lede'           => __( 'Register post types and taxonomies visually with automatic Config-as-Code JSON sync.', 'utility-for-generatepress' ),
							'overflow_items' => array(
								array( 'label' => __( 'Edit JSON', 'utility-for-generatepress' ), 'href' => admin_url( 'admin.php?page=utilfoge-archetype&tab=json' ) ),
							),
							'primary'        => array( 'label' => __( 'Add new', 'utility-for-generatepress' ), 'href' => '#uf-archetype-form' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
						<div class="gp-surface" data-uf-filter-table>
							<div class="gp-table__toolbar">
								<div class="gp-filter-tabs">
									<button type="button" class="gp-filter-tabs__tab is-active" data-uf-filter-tab="all"><?php esc_html_e( 'All', 'utility-for-generatepress' ); ?> <span class="gp-filter-tabs__count"><?php echo esc_html( (string) count( $cpts ) ); ?></span></button>
								</div>
								<div class="gp-table-toolbar__controls">
									<input type="search" class="gp-search-field" placeholder="<?php esc_attr_e( 'Search', 'utility-for-generatepress' ); ?>" data-uf-search />
								</div>
							</div>
							<div class="gp-table" style="--gp-table-columns: 1.5fr 1fr 1fr 110px 48px; --gp-table-align: left;">
								<div class="gp-table__header">
									<span class="gp-section-label"><?php esc_html_e( 'Name', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Slug', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Rewrite', 'utility-for-generatepress' ); ?></span>
									<span class="gp-section-label"><?php esc_html_e( 'Taxonomies', 'utility-for-generatepress' ); ?></span>
									<span></span>
								</div>
								<?php $idx = 0; foreach ( $cpts as $slug => $cfg ) :
									$edit_url = add_query_arg( array( 'tab' => 'post_types', 'edit' => $slug ), admin_url( 'admin.php?page=utilfoge-archetype' ) ) . '#uf-archetype-form';
									$del_url  = wp_nonce_url( add_query_arg( array( 'action' => 'utilfoge_delete_archetype', 'slug' => $slug ), admin_url( 'admin-post.php' ) ), 'utilfoge_delete_archetype' );
									?>
									<div class="gp-table-row <?php echo 0 === $idx++ ? 'gp-table-row--first' : ''; ?>" data-uf-row data-uf-search-text="<?php echo esc_attr( strtolower( ( $cfg['label'] ?? $slug ) . ' ' . $slug ) ); ?>">
										<div class="gp-table-row__title"><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $cfg['label'] ?? ucfirst( $slug ) ); ?></a></div>
										<div class="gp-table-row__cell uf-mono"><?php echo esc_html( $slug ); ?></div>
										<div class="gp-table-row__cell uf-mono">/<?php echo esc_html( $cfg['rewrite_slug'] ?? $slug ); ?>/</div>
										<div class="gp-table-row__cell uf-mono"><?php echo esc_html( (string) count( (array) ( $cfg['taxonomies'] ?? array() ) ) ); ?></div>
										<div class="gp-table-row__action">
											<?php
											UTILFOGE_Admin_UI::render_overflow_menu(
												array(
													array( 'label' => __( 'Edit', 'utility-for-generatepress' ), 'href' => $edit_url ),
													array( 'label' => __( 'Delete', 'utility-for-generatepress' ), 'destructive' => true, 'href' => $del_url, 'attrs' => array( 'onclick' => "return window.confirm('Delete this post type schema?');" ) ),
												)
											);
											?>
										</div>
									</div>
								<?php endforeach; ?>
								<div class="gp-table-empty" data-uf-empty <?php echo ! empty( $cpts ) ? 'hidden' : ''; ?>>
									<strong><?php esc_html_e( 'No custom post types yet', 'utility-for-generatepress' ); ?></strong>
									<span><?php esc_html_e( 'Add your first post type using the form below.', 'utility-for-generatepress' ); ?></span>
								</div>
							</div>
						</div>

						<form id="uf-archetype-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface gp-surface--padded">
							<input type="hidden" name="action" value="utilfoge_save_archetype_visual" />
							<?php wp_nonce_field( 'utilfoge_save_archetype_visual' ); ?>
							<div class="gp-section-header">
								<span class="gp-section-label"><?php echo '' !== $edit ? esc_html( 'Edit post type: ' . $edit ) : esc_html__( 'New post type', 'utility-for-generatepress' ); ?></span>
								<?php if ( '' !== $edit ) : ?>
									<a class="gp-button gp-button--small gp-button--quiet" href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-archetype&tab=post_types' ) ); ?>"><?php esc_html_e( 'Create new instead', 'utility-for-generatepress' ); ?></a>
								<?php endif; ?>
							</div>
							<div class="uf-field-grid" style="margin-top:16px;">
								<div class="gp-field"><label class="uf-field-label" for="cpt_label"><?php esc_html_e( 'Plural label', 'utility-for-generatepress' ); ?></label><input id="cpt_label" type="text" name="cpt_label" class="gp-text-input" value="<?php echo esc_attr( $active['label'] ?? '' ); ?>" placeholder="Services" required /></div>
								<div class="gp-field"><label class="uf-field-label" for="cpt_singular"><?php esc_html_e( 'Singular label', 'utility-for-generatepress' ); ?></label><input id="cpt_singular" type="text" name="cpt_singular" class="gp-text-input" value="<?php echo esc_attr( $active['singular_label'] ?? '' ); ?>" placeholder="Service" /></div>
								<div class="gp-field"><label class="uf-field-label" for="cpt_slug"><?php esc_html_e( 'Post type slug', 'utility-for-generatepress' ); ?></label><input id="cpt_slug" type="text" name="cpt_slug" class="gp-text-input uf-mono" value="<?php echo esc_attr( $edit ); ?>" placeholder="services" required /></div>
								<div class="gp-field"><label class="uf-field-label" for="cpt_rewrite"><?php esc_html_e( 'Rewrite slug', 'utility-for-generatepress' ); ?></label><input id="cpt_rewrite" type="text" name="cpt_rewrite" class="gp-text-input uf-mono" value="<?php echo esc_attr( $active['rewrite_slug'] ?? '' ); ?>" placeholder="services" /></div>
								<div class="gp-field"><label class="uf-field-label" for="cpt_icon"><?php esc_html_e( 'Menu icon (Dashicon)', 'utility-for-generatepress' ); ?></label><input id="cpt_icon" type="text" name="cpt_icon" class="gp-text-input uf-mono" value="<?php echo esc_attr( $active['menu_icon'] ?? 'dashicons-admin-post' ); ?>" /></div>
								<div class="gp-field">
									<span class="uf-field-label"><?php esc_html_e( 'Visibility', 'utility-for-generatepress' ); ?></span>
									<?php
									$vis_pub = empty( $active ) || ! empty( $active['public'] );
									$vis_arc = empty( $active ) || ! empty( $active['has_archive'] );
									?>
									<div class="uf-toggle-row">
										<span class="uf-toggle-row__label"><?php esc_html_e( 'Public', 'utility-for-generatepress' ); ?></span>
										<input type="checkbox" id="uf_cpt_public" name="cpt_public" value="1" <?php checked( $vis_pub ); ?> hidden style="display:none !important;" />
										<button type="button" class="gp-switch <?php echo $vis_pub ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $vis_pub ? 'true' : 'false'; ?>" data-uf-switch="uf_cpt_public"><span class="gp-switch__knob"></span></button>
									</div>
									<div class="uf-toggle-row">
										<span class="uf-toggle-row__label"><?php esc_html_e( 'Has archive', 'utility-for-generatepress' ); ?></span>
										<input type="checkbox" id="uf_cpt_archive" name="cpt_archive" value="1" <?php checked( $vis_arc ); ?> hidden style="display:none !important;" />
										<button type="button" class="gp-switch <?php echo $vis_arc ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $vis_arc ? 'true' : 'false'; ?>" data-uf-switch="uf_cpt_archive"><span class="gp-switch__knob"></span></button>
									</div>
								</div>
							</div>
							<div class="gp-field" style="margin-top:16px;">
								<span class="uf-field-label"><?php esc_html_e( 'Supports', 'utility-for-generatepress' ); ?></span>
								<div class="uf-mandate-scope-grid" style="gap:0 32px;margin-top:4px;">
									<?php foreach ( array( 'title' => 'Title', 'editor' => 'Editor', 'thumbnail' => 'Featured Image', 'excerpt' => 'Excerpt', 'custom-fields' => 'Custom Fields', 'revisions' => 'Revisions' ) as $sk => $sl ) :
										$s_on = in_array( $sk, $supps, true );
										$s_id = 'uf_cpt_sup_' . sanitize_key( $sk );
										?>
										<div class="uf-toggle-row">
											<span class="uf-toggle-row__label"><?php echo esc_html( $sl ); ?></span>
											<input type="checkbox" id="<?php echo esc_attr( $s_id ); ?>" name="cpt_supports[]" value="<?php echo esc_attr( $sk ); ?>" <?php checked( $s_on ); ?> hidden style="display:none !important;" />
											<button type="button" class="gp-switch <?php echo $s_on ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $s_on ? 'true' : 'false'; ?>" data-uf-switch="<?php echo esc_attr( $s_id ); ?>"><span class="gp-switch__knob"></span></button>
										</div>
									<?php endforeach; ?>
								</div>
							</div>
							<div style="margin-top:20px;padding-top:20px;border-top:var(--gp-border-hairline);">
								<div class="gp-section-header"><span class="gp-section-label"><?php esc_html_e( 'Attached taxonomies', 'utility-for-generatepress' ); ?></span></div>
								<div id="uf-tax-rows" style="display:grid;gap:8px;margin-bottom:12px;">
									<?php foreach ( $taxes as $tax ) :
										$t_slug = is_array( $tax ) ? (string) ( $tax['slug'] ?? '' ) : (string) $tax;
										$t_lbl  = is_array( $tax ) ? (string) ( $tax['label'] ?? ucfirst( $t_slug ) ) : ucfirst( $t_slug );
										$t_hier = is_array( $tax ) ? ! empty( $tax['hierarchical'] ) : true;
										?>
										<div style="display:grid;grid-template-columns:1fr 1fr 160px auto;gap:8px;align-items:center;">
											<input type="text" name="tax_slug[]" class="gp-text-input gp-text-input--small uf-mono" value="<?php echo esc_attr( $t_slug ); ?>" placeholder="service_category" />
											<input type="text" name="tax_label[]" class="gp-text-input gp-text-input--small" value="<?php echo esc_attr( $t_lbl ); ?>" placeholder="Categories" />
											<div class="gp-select gp-select--small"><select name="tax_hier[]" class="gp-select__control"><option value="1" <?php selected( $t_hier, true ); ?>><?php esc_html_e( 'Hierarchical', 'utility-for-generatepress' ); ?></option><option value="0" <?php selected( $t_hier, false ); ?>><?php esc_html_e( 'Tag-like', 'utility-for-generatepress' ); ?></option></select><span class="gp-select__chevron" aria-hidden="true"></span></div>
											<button type="button" class="gp-button gp-button--small gp-button--quiet" onclick="this.parentNode.remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button>
										</div>
									<?php endforeach; ?>
								</div>
								<button type="button" class="gp-button gp-button--small gp-button--quiet" onclick="ufAddTaxRow();"><?php esc_html_e( '+ Add taxonomy', 'utility-for-generatepress' ); ?></button>
							</div>
							<div style="margin-top:24px;">
								<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save and flush rules', 'utility-for-generatepress' ); ?></button>
							</div>
						</form>
					</div>
					<script>
					(function() {
						var lbl = document.getElementById('cpt_label');
						var slug = document.getElementById('cpt_slug');
						var rw = document.getElementById('cpt_rewrite');
						if (lbl && slug) {
							lbl.addEventListener('input', function() {
								if (slug.value && slug.dataset.touched === '1') return;
								var clean = lbl.value.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
								slug.value = clean;
								if (rw && !rw.dataset.touched) rw.value = clean.replace(/_/g, '-');
							});
							slug.addEventListener('input', function() { slug.dataset.touched = '1'; });
							if (rw) rw.addEventListener('input', function() { rw.dataset.touched = '1'; });
						}
					})();
					function ufAddTaxRow() {
						var wrap = document.getElementById('uf-tax-rows');
						if (!wrap) return;
						var row = document.createElement('div');
						row.style.cssText = 'display:grid;grid-template-columns:1fr 1fr 160px auto;gap:8px;align-items:center;';
						row.innerHTML = '<input type="text" name="tax_slug[]" class="gp-text-input gp-text-input--small uf-mono" placeholder="service_category" />'
							+ '<input type="text" name="tax_label[]" class="gp-text-input gp-text-input--small" placeholder="Categories" />'
							+ '<div class="gp-select gp-select--small"><select name="tax_hier[]" class="gp-select__control"><option value="1">Hierarchical</option><option value="0">Tag-like</option></select><span class="gp-select__chevron" aria-hidden="true"></span></div>'
							+ '<button type="button" class="gp-button gp-button--small gp-button--quiet" onclick="this.parentNode.remove();">Remove</button>';
						wrap.appendChild(row);
					}
					</script>
				<?php endif; ?>
			</main>
		</div>
		<?php
	}

	/**
	 * Render Foundry > Facet page (Visual Field Groups, Option Pages, Site Profile & JSON).
	 */
	public function render_facet_page() {
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'facet_groups'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status   = isset( $_GET['cm_status'] ) ? sanitize_key( wp_unslash( $_GET['cm_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_fg  = isset( $_GET['edit_group'] ) ? sanitize_key( wp_unslash( $_GET['edit_group'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_op  = isset( $_GET['edit_page'] ) ? sanitize_key( wp_unslash( $_GET['edit_page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$groups   = get_option( self::FACET_OPTION, array() );
		$pages    = get_option( self::PAGES_OPTION, array() );
		$profile  = get_option( UTILFOGE_Bridge::PROFILE_OPTION, array() );
		$groups   = is_array( $groups ) ? $groups : array();
		$pages    = is_array( $pages ) ? $pages : array();
		$profile  = is_array( $profile ) ? $profile : array();
		$has_acf  = function_exists( 'get_field' );
		$has_mb   = function_exists( 'rwmb_meta' );
		$all_pts  = get_post_types( array( 'public' => true ), 'objects' );
		$active_g = ( '' !== $edit_fg && isset( $groups[ $edit_fg ] ) ) ? $groups[ $edit_fg ] : array();
		$active_p = ( '' !== $edit_op && isset( $pages[ $edit_op ] ) ) ? $pages[ $edit_op ] : array();
		?>
		<div class="gp-admin-page">
			<?php
			UTILFOGE_Admin_UI::render_page_header(
				__( 'Facet', 'utility-for-generatepress' ),
				array(
					array( 'key' => 'facet_groups', 'label' => __( 'Field groups', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-facet&tab=facet_groups' ) ),
					array( 'key' => 'option_pages', 'label' => __( 'Option pages', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-facet&tab=option_pages' ) ),
					array( 'key' => 'site_profile', 'label' => __( 'Site profile', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-facet&tab=site_profile' ) ),
					array( 'key' => 'json', 'label' => __( 'JSON', 'utility-for-generatepress' ), 'url' => admin_url( 'admin.php?page=utilfoge-facet&tab=json' ) ),
				),
				$tab
			);
			?>
			<main class="gp-admin-page__main">
				<?php if ( 'saved' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Facet configuration saved', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'deleted' === $status ) : ?>
					<div class="uf-notice-bar"><?php esc_html_e( 'Item deleted', 'utility-for-generatepress' ); ?></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="uf-notice-bar uf-notice-bar--error"><?php esc_html_e( 'Invalid input or JSON format', 'utility-for-generatepress' ); ?></div>
				<?php endif; ?>

				<?php if ( 'option_pages' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Option pages', 'utility-for-generatepress' ),
							'headline' => __( 'Site-wide settings stored cleanly in WordPress', 'utility-for-generatepress' ),
							'lede'     => __( 'Register lightweight option pages under Settings for business details, links, and reusable values.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
					<div class="gp-surface uf-editor-card">
						<div class="uf-editor-card__header">
							<div>
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Option pages', 'utility-for-generatepress' ); ?></h2>
								<p class="uf-editor-hint" style="margin-top:4px;"><?php esc_html_e( 'Lightweight site-wide settings pages registered under WordPress Settings.', 'utility-for-generatepress' ); ?></p>
							</div>
						</div>
						<?php if ( empty( $pages ) ) : ?>
							<p class="uf-editor-hint"><?php esc_html_e( 'No option pages defined yet.', 'utility-for-generatepress' ); ?></p>
						<?php else : ?>
							<div class="uf-gp-table-wrap">
								<table class="uf-gp-table">
									<thead><tr><th><?php esc_html_e( 'Title', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Slug', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Fields', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Actions', 'utility-for-generatepress' ); ?></th></tr></thead>
									<tbody>
										<?php foreach ( $pages as $slug => $pg ) : ?>
											<tr>
												<td><strong><?php echo esc_html( $pg['title'] ?? ucfirst( $slug ) ); ?></strong></td>
												<td><code class="uf-code-mono"><?php echo esc_html( $slug ); ?></code></td>
												<td><?php echo esc_html( (string) count( (array) ( $pg['fields'] ?? array() ) ) ); ?></td>
												<td style="display:flex;gap:8px;align-items:center;">
													<a class="uf-btn-ghost" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'option_pages', 'edit_page' => $slug ), admin_url( 'admin.php?page=utilfoge-facet' ) ) ); ?>"><?php esc_html_e( 'Edit', 'utility-for-generatepress' ); ?></a>
													<a class="uf-btn-danger-text" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'utilfoge_delete_option_page', 'slug' => $slug ), admin_url( 'admin-post.php' ) ), 'utilfoge_delete_option_page' ) ); ?>" onclick="return window.confirm('Delete this option page?');"><?php esc_html_e( 'Delete', 'utility-for-generatepress' ); ?></a>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface uf-editor-card">
						<input type="hidden" name="action" value="utilfoge_save_option_page_visual" />
						<?php wp_nonce_field( 'utilfoge_save_option_page_visual' ); ?>
						<div class="uf-editor-card__header">
							<h2 class="uf-editor-card__title"><?php echo '' !== $edit_op ? esc_html( 'Edit option page: ' . $edit_op ) : esc_html__( 'Add option page', 'utility-for-generatepress' ); ?></h2>
							<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save option page', 'utility-for-generatepress' ); ?></button>
						</div>
						<div class="uf-editor-row-2">
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="op_title"><?php esc_html_e( 'Page title', 'utility-for-generatepress' ); ?></label>
								<input id="op_title" type="text" name="op_title" class="uf-editor-input" value="<?php echo esc_attr( $active_p['title'] ?? '' ); ?>" placeholder="Business Info" required />
							</div>
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="op_slug"><?php esc_html_e( 'Slug', 'utility-for-generatepress' ); ?></label>
								<input id="op_slug" type="text" name="op_slug" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $edit_op ); ?>" placeholder="business_info" required />
							</div>
						</div>
						<div class="uf-editor-divider"></div>
						<div class="uf-editor-field">
							<span class="uf-editor-label"><?php esc_html_e( 'Fields', 'utility-for-generatepress' ); ?></span>
							<div id="uf-op-fields" class="uf-editor-rule-list" style="margin-bottom:8px;">
								<?php foreach ( (array) ( $active_p['fields'] ?? array() ) as $opf ) : ?>
									<div style="display:grid;grid-template-columns:1fr 1fr 140px auto;gap:8px;align-items:center;">
										<input type="text" name="op_f_key[]" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $opf['key'] ?? '' ); ?>" placeholder="phone" />
										<input type="text" name="op_f_label[]" class="uf-editor-input" value="<?php echo esc_attr( $opf['label'] ?? '' ); ?>" placeholder="Phone Number" />
										<select name="op_f_type[]" class="uf-editor-select">
											<option value="text" <?php selected( $opf['type'] ?? 'text', 'text' ); ?>>Text</option>
											<option value="textarea" <?php selected( $opf['type'] ?? 'text', 'textarea' ); ?>>Textarea</option>
										</select>
										<button type="button" class="uf-btn-danger-text" onclick="this.parentNode.remove();"><?php esc_html_e( 'Remove', 'utility-for-generatepress' ); ?></button>
									</div>
								<?php endforeach; ?>
							</div>
							<div>
								<button type="button" class="uf-btn-ghost" onclick="ufAddOpField();"><?php esc_html_e( '+ Add field', 'utility-for-generatepress' ); ?></button>
							</div>
						</div>
					</form>
					<script>
					function ufAddOpField() {
						var wrap = document.getElementById('uf-op-fields');
						if (!wrap) return;
						var row = document.createElement('div');
						row.style.cssText = 'display:grid;grid-template-columns:1fr 1fr 140px auto;gap:8px;align-items:center;';
						row.innerHTML = '<input type="text" name="op_f_key[]" class="uf-editor-input uf-gb-metabox__mono" placeholder="phone" />'
							+ '<input type="text" name="op_f_label[]" class="uf-editor-input" placeholder="Phone Number" />'
							+ '<select name="op_f_type[]" class="uf-editor-select"><option value="text">Text</option><option value="textarea">Textarea</option></select>'
							+ '<button type="button" class="uf-btn-danger-text" onclick="this.parentNode.remove();">Remove</button>';
						wrap.appendChild(row);
					}
					</script>
					</div>

				<?php elseif ( 'site_profile' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Site profile', 'utility-for-generatepress' ),
							'headline' => __( 'Conversion and SEO defaults for this site', 'utility-for-generatepress' ),
							'lede'     => __( 'Exposed via /wp-json/utilfoge/v1/site-profile so Relay and AI builders stay aligned.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface uf-editor-card">
						<input type="hidden" name="action" value="utilfoge_save_content_model" />
						<input type="hidden" name="section" value="site_profile" />
						<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
						<div class="uf-editor-card__header">
							<div>
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Site conversion & SEO profile', 'utility-for-generatepress' ); ?></h2>
								<p class="uf-editor-hint" style="margin-top:4px;"><?php esc_html_e( 'Shared with /wp-json/utilfoge/v1/site-profile for AI builders.', 'utility-for-generatepress' ); ?></p>
							</div>
							<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save site profile', 'utility-for-generatepress' ); ?></button>
						</div>
						<div class="uf-editor-row-2">
							<div class="uf-editor-field"><label class="uf-editor-label" for="uf_usp"><?php esc_html_e( 'Primary offer / USP', 'utility-for-generatepress' ); ?></label><input id="uf_usp" type="text" name="profile[primary_offer_usp]" class="uf-editor-input" value="<?php echo esc_attr( $profile['primary_offer_usp'] ?? '' ); ?>" /></div>
							<div class="uf-editor-field"><label class="uf-editor-label" for="uf_cta_label"><?php esc_html_e( 'Primary CTA label', 'utility-for-generatepress' ); ?></label><input id="uf_cta_label" type="text" name="profile[primary_cta_label]" class="uf-editor-input" value="<?php echo esc_attr( $profile['primary_cta_label'] ?? '' ); ?>" /></div>
							<div class="uf-editor-field"><label class="uf-editor-label" for="uf_cta_type"><?php esc_html_e( 'CTA destination type', 'utility-for-generatepress' ); ?></label><input id="uf_cta_type" type="text" name="profile[cta_destination_type]" class="uf-editor-input" value="<?php echo esc_attr( $profile['cta_destination_type'] ?? '' ); ?>" placeholder="whatsapp | form | booking" /></div>
							<div class="uf-editor-field"><label class="uf-editor-label" for="uf_cta_val"><?php esc_html_e( 'CTA destination value', 'utility-for-generatepress' ); ?></label><input id="uf_cta_val" type="text" name="profile[cta_destination_value]" class="uf-editor-input" value="<?php echo esc_attr( $profile['cta_destination_value'] ?? '' ); ?>" placeholder="https://wa.me/..." /></div>
							<div class="uf-editor-field"><label class="uf-editor-label" for="uf_ga4"><?php esc_html_e( 'GA4 event name', 'utility-for-generatepress' ); ?></label><input id="uf_ga4" type="text" name="profile[ga4_event_name]" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $profile['ga4_event_name'] ?? '' ); ?>" /></div>
							<div class="uf-editor-field"><label class="uf-editor-label" for="uf_gads"><?php esc_html_e( 'Google Ads label', 'utility-for-generatepress' ); ?></label><input id="uf_gads" type="text" name="profile[google_ads_label]" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $profile['google_ads_label'] ?? '' ); ?>" /></div>
							<div class="uf-editor-field"><label class="uf-editor-label" for="uf_meta"><?php esc_html_e( 'Meta Pixel event', 'utility-for-generatepress' ); ?></label><input id="uf_meta" type="text" name="profile[meta_pixel_event]" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $profile['meta_pixel_event'] ?? '' ); ?>" /></div>
							<div class="uf-editor-field"><label class="uf-editor-label" for="uf_schema"><?php esc_html_e( 'Default schema type', 'utility-for-generatepress' ); ?></label><input id="uf_schema" type="text" name="profile[schema_type]" class="uf-editor-input" value="<?php echo esc_attr( $profile['schema_type'] ?? '' ); ?>" /></div>
						</div>
					</form>
					</div>

				<?php elseif ( 'json' === $tab ) : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Facet JSON', 'utility-for-generatepress' ),
							'headline' => __( 'Edit your content model schemas as code', 'utility-for-generatepress' ),
							'lede'     => __( 'Export or import Field Groups and Option Pages definitions directly in JSON format.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface uf-editor-card">
						<input type="hidden" name="action" value="utilfoge_save_content_model" />
						<input type="hidden" name="section" value="facet_json" />
						<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
						<div class="uf-editor-card__header">
							<div>
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Facet config-as-code JSON', 'utility-for-generatepress' ); ?></h2>
								<p class="uf-editor-hint" style="margin-top:4px;"><?php esc_html_e( 'Export or import Field Groups and Option Pages schemas directly.', 'utility-for-generatepress' ); ?></p>
							</div>
							<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save Facet JSON', 'utility-for-generatepress' ); ?></button>
						</div>
						<div class="uf-editor-field">
							<label class="uf-editor-label" for="uf_fg_json"><?php esc_html_e( 'Field groups JSON', 'utility-for-generatepress' ); ?></label>
							<textarea id="uf_fg_json" name="facet_groups_json" rows="12" class="uf-editor-code-textarea" style="min-height:220px;"><?php echo esc_textarea( (string) wp_json_encode( $groups, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						</div>
						<div class="uf-editor-divider"></div>
						<div class="uf-editor-field">
							<label class="uf-editor-label" for="uf_op_json"><?php esc_html_e( 'Option pages JSON', 'utility-for-generatepress' ); ?></label>
							<textarea id="uf_op_json" name="option_pages_json" rows="10" class="uf-editor-code-textarea" style="min-height:180px;"><?php echo esc_textarea( (string) wp_json_encode( $pages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						</div>
					</form>
					</div>

				<?php else : ?>
					<?php
					UTILFOGE_Admin_UI::render_hero(
						array(
							'eyebrow'  => __( 'Facet', 'utility-for-generatepress' ),
							'headline' => __( 'Structured custom fields for your content model', 'utility-for-generatepress' ),
							'lede'     => __( 'Create lightweight field groups with 10 core types and delegate complex repeaters to ACF/SCF or Meta Box.', 'utility-for-generatepress' ),
						)
					);
					?>
					<div class="gp-admin-page__sections">
					<!-- Field Bridge Status -->
					<div class="gp-surface uf-editor-card">
						<div class="uf-editor-card__header" style="margin-bottom:0;padding-bottom:0;border-bottom:0;">
							<div>
								<h2 class="uf-editor-card__title"><?php esc_html_e( 'Field bridge status', 'utility-for-generatepress' ); ?></h2>
								<p class="uf-editor-hint" style="margin-top:4px;"><?php esc_html_e( 'Facet covers 10 core field types natively. Complex repeaters or relations delegate automatically to ACF/SCF or Meta Box when installed.', 'utility-for-generatepress' ); ?></p>
							</div>
							<div style="display:flex;gap:8px;flex-wrap:wrap;">
								<span class="uf-status-pill <?php echo $has_acf ? 'uf-status-pill--publish' : ''; ?>">ACF/SCF: <?php echo $has_acf ? 'detected' : 'inactive'; ?></span>
								<span class="uf-status-pill <?php echo $has_mb ? 'uf-status-pill--publish' : ''; ?>">Meta Box: <?php echo $has_mb ? 'detected' : 'inactive'; ?></span>
							</div>
						</div>
					</div>

					<!-- Visual Field Groups List -->
					<div class="gp-surface uf-editor-card">
						<div class="uf-editor-card__header">
							<h2 class="uf-editor-card__title"><?php esc_html_e( 'Field groups', 'utility-for-generatepress' ); ?></h2>
						</div>
						<?php if ( empty( $groups ) ) : ?>
							<p class="uf-editor-hint"><?php esc_html_e( 'No field groups created yet. Use the form below to attach custom fields to Pages, Posts, or CPTs.', 'utility-for-generatepress' ); ?></p>
						<?php else : ?>
							<div class="uf-gp-table-wrap">
								<table class="uf-gp-table">
									<thead><tr><th><?php esc_html_e( 'Title', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Key', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Target post types', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Fields', 'utility-for-generatepress' ); ?></th><th><?php esc_html_e( 'Actions', 'utility-for-generatepress' ); ?></th></tr></thead>
									<tbody>
										<?php foreach ( $groups as $gk => $gr ) : ?>
											<tr>
												<td><strong><?php echo esc_html( $gr['title'] ?? ucfirst( $gk ) ); ?></strong></td>
												<td><code class="uf-code-mono"><?php echo esc_html( $gk ); ?></code></td>
												<td><?php echo esc_html( implode( ', ', (array) ( $gr['post_types'] ?? array( 'page' ) ) ) . ( ! empty( $gr['specific_ids'] ) ? ' (IDs: ' . $gr['specific_ids'] . ')' : '' ) ); ?></td>
												<td><?php echo esc_html( (string) count( (array) ( $gr['fields'] ?? array() ) ) ); ?></td>
												<td style="display:flex;gap:8px;align-items:center;">
													<a class="uf-btn-ghost" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'facet_groups', 'edit_group' => $gk ), admin_url( 'admin.php?page=utilfoge-facet' ) ) ); ?>"><?php esc_html_e( 'Edit', 'utility-for-generatepress' ); ?></a>
													<a class="uf-btn-danger-text" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'utilfoge_delete_facet_group', 'key' => $gk ), admin_url( 'admin-post.php' ) ), 'utilfoge_delete_facet_group' ) ); ?>" onclick="return window.confirm('Delete this field group?');"><?php esc_html_e( 'Delete', 'utility-for-generatepress' ); ?></a>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</div>

					<!-- Visual Add/Edit Field Group Form -->
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gp-surface uf-editor-card">
						<input type="hidden" name="action" value="utilfoge_save_facet_group_visual" />
						<?php wp_nonce_field( 'utilfoge_save_facet_group_visual' ); ?>
						<div class="uf-editor-card__header">
							<h2 class="uf-editor-card__title"><?php echo '' !== $edit_fg ? esc_html( 'Edit field group: ' . $edit_fg ) : esc_html__( 'Add new field group', 'utility-for-generatepress' ); ?></h2>
							<div style="display:flex;gap:8px;align-items:center;">
								<?php if ( '' !== $edit_fg ) : ?>
									<a class="uf-btn-ghost" href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-facet&tab=facet_groups' ) ); ?>"><?php esc_html_e( '+ New field group', 'utility-for-generatepress' ); ?></a>
								<?php endif; ?>
								<button type="submit" class="gp-button gp-button--medium gp-button--primary"><?php esc_html_e( 'Save field group', 'utility-for-generatepress' ); ?></button>
							</div>
						</div>
						<div class="uf-editor-row-2">
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="fg_title"><?php esc_html_e( 'Group title', 'utility-for-generatepress' ); ?></label>
								<input id="fg_title" type="text" name="fg_title" class="uf-editor-input" value="<?php echo esc_attr( $active_g['title'] ?? '' ); ?>" placeholder="Hero Details" required />
							</div>
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="fg_key"><?php esc_html_e( 'Group key', 'utility-for-generatepress' ); ?></label>
								<input id="fg_key" type="text" name="fg_key" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $edit_fg ); ?>" placeholder="hero_details" required />
							</div>
						</div>

						<div class="uf-editor-row-2" style="margin-top:14px;">
							<div class="uf-editor-field">
								<span class="uf-editor-label"><?php esc_html_e( 'Assign to post types', 'utility-for-generatepress' ); ?></span>
								<div style="display:flex;flex-wrap:wrap;gap:8px;">
									<?php
									$sel_pts = ! empty( $active_g['post_types'] ) && is_array( $active_g['post_types'] ) ? $active_g['post_types'] : array( 'page' );
									foreach ( $all_pts as $pt_slug => $pt_obj ) :
										if ( 'attachment' === $pt_slug ) {
											continue;
										}
										$pt_on = in_array( $pt_slug, $sel_pts, true );
										$pt_id = 'uf_fg_pt_' . sanitize_key( $pt_slug );
										?>
										<div class="uf-toggle-row" style="width:100%;">
											<span class="uf-toggle-row__label"><?php echo esc_html( $pt_obj->labels->name ); ?></span>
											<input type="checkbox" id="<?php echo esc_attr( $pt_id ); ?>" name="fg_post_types[]" value="<?php echo esc_attr( $pt_slug ); ?>" <?php checked( $pt_on ); ?> hidden style="display:none !important;" />
											<button type="button" class="gp-switch <?php echo $pt_on ? 'is-checked' : ''; ?>" role="switch" aria-checked="<?php echo $pt_on ? 'true' : 'false'; ?>" data-uf-switch="<?php echo esc_attr( $pt_id ); ?>"><span class="gp-switch__knob"></span></button>
										</div>
									<?php endforeach; ?>
								</div>
							</div>
							<div class="uf-editor-field">
								<label class="uf-editor-label" for="fg_specific_ids"><?php esc_html_e( 'Specific page / post IDs (optional)', 'utility-for-generatepress' ); ?></label>
								<input id="fg_specific_ids" type="text" name="fg_specific_ids" class="uf-editor-input" value="<?php echo esc_attr( $active_g['specific_ids'] ?? '' ); ?>" placeholder="e.g. 12, 45 (leave blank for all)" />
							</div>
						</div>

						<div class="uf-editor-divider"></div>

						<div class="uf-editor-field">
							<span class="uf-editor-label"><?php esc_html_e( 'Fields (10 core types)', 'utility-for-generatepress' ); ?></span>
							<div class="uf-gp-table-wrap">
								<table class="uf-gp-table" id="uf-facet-fields-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Label', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Field key', 'utility-for-generatepress' ); ?></th>
											<th style="width:140px;"><?php esc_html_e( 'Type', 'utility-for-generatepress' ); ?></th>
											<th><?php esc_html_e( 'Choices (select) / Sub-fields (group)', 'utility-for-generatepress' ); ?></th>
											<th style="width:120px;"><?php esc_html_e( 'Order', 'utility-for-generatepress' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( (array) ( $active_g['fields'] ?? array() ) as $fld ) :
											$ft    = (string) ( $fld['type'] ?? 'text' );
											$extra = '';
											if ( 'select' === $ft && ! empty( $fld['choices'] ) ) {
												$extra = implode( ', ', (array) $fld['choices'] );
											} elseif ( 'group' === $ft && ! empty( $fld['sub_fields'] ) ) {
												$pairs = array();
												foreach ( (array) $fld['sub_fields'] as $sf ) {
													$pairs[] = ( $sf['key'] ?? '' ) . ':' . ( $sf['label'] ?? '' );
												}
												$extra = implode( ', ', $pairs );
											}
											?>
											<tr>
												<td><input type="text" name="f_label[]" class="uf-editor-input" value="<?php echo esc_attr( $fld['label'] ?? '' ); ?>" /></td>
												<td><input type="text" name="f_key[]" class="uf-editor-input uf-gb-metabox__mono" value="<?php echo esc_attr( $fld['key'] ?? '' ); ?>" /></td>
												<td>
													<select name="f_type[]" class="uf-editor-select">
														<?php foreach ( self::FACET_TYPES as $t ) : ?>
															<option value="<?php echo esc_attr( $t ); ?>" <?php selected( $ft, $t ); ?>><?php echo esc_html( $t ); ?></option>
														<?php endforeach; ?>
													</select>
												</td>
												<td><input type="text" name="f_extra[]" class="uf-editor-input" value="<?php echo esc_attr( $extra ); ?>" placeholder="a, b, c  OR  title:Title, url:URL" /></td>
												<td style="white-space:nowrap;">
													<button type="button" class="uf-btn-ghost" style="height:28px;padding:0 8px;" onclick="ufMoveRow(this,-1);">&uarr;</button>
													<button type="button" class="uf-btn-ghost" style="height:28px;padding:0 8px;" onclick="ufMoveRow(this,1);">&darr;</button>
													<button type="button" class="uf-btn-danger-text" onclick="this.closest('tr').remove();">&times;</button>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
							<div style="margin-top:8px;">
								<button type="button" class="uf-btn-ghost" onclick="ufAddFacetFieldRow();"><?php esc_html_e( '+ Add field', 'utility-for-generatepress' ); ?></button>
							</div>
						</div>
					</form>

					<script>
					(function() {
						var title = document.getElementById('fg_title');
						var key = document.getElementById('fg_key');
						if (title && key) {
							title.addEventListener('input', function() {
								if (key.value && key.dataset.touched === '1') return;
								key.value = title.value.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
							});
							key.addEventListener('input', function() { key.dataset.touched = '1'; });
						}
					})();
					function ufMoveRow(btn, dir) {
						var tr = btn.closest('tr');
						if (!tr) return;
						if (dir < 0 && tr.previousElementSibling) {
							tr.parentNode.insertBefore(tr, tr.previousElementSibling);
						} else if (dir > 0 && tr.nextElementSibling) {
							tr.parentNode.insertBefore(tr.nextElementSibling, tr);
						}
					}
					function ufAddFacetFieldRow() {
						var tbody = document.querySelector('#uf-facet-fields-table tbody');
						if (!tbody) return;
						var types = <?php echo wp_json_encode( self::FACET_TYPES ); ?>;
						var opts = types.map(function(t) { return '<option value="' + t + '">' + t + '</option>'; }).join('');
						var tr = document.createElement('tr');
						tr.innerHTML = '<td><input type="text" name="f_label[]" class="uf-editor-input" placeholder="Subtitle" /></td>'
							+ '<td><input type="text" name="f_key[]" class="uf-editor-input uf-gb-metabox__mono" placeholder="hero_subtitle" /></td>'
							+ '<td><select name="f_type[]" class="uf-editor-select">' + opts + '</select></td>'
							+ '<td><input type="text" name="f_extra[]" class="uf-editor-input" placeholder="a, b, c OR title:Title, url:URL" /></td>'
							+ '<td style="white-space:nowrap;">'
							+ '<button type="button" class="uf-btn-ghost" style="height:28px;padding:0 8px;" onclick="ufMoveRow(this,-1);">&uarr;</button> '
							+ '<button type="button" class="uf-btn-ghost" style="height:28px;padding:0 8px;" onclick="ufMoveRow(this,1);">&darr;</button> '
							+ '<button type="button" class="uf-btn-danger-text" onclick="this.closest(\'tr\').remove();">&times;</button>'
							+ '</td>';
						tbody.appendChild(tr);
					}
					</script>
					</div>
				<?php endif; ?>
			</main>
		</div>
		<?php
	}
}
