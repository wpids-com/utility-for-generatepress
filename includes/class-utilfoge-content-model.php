<?php
/**
 * Selective Content Model (VX-inspired, without rebuilding a full field framework).
 *
 * - Config-as-Code CPT & Taxonomy registration (`utilfoge_registered_cpts`).
 * - Lightweight Option Pages (`utilfoge_option_pages`).
 * - Field Bridge adapter for reading/writing ACF/SCF, Meta Box, and standard post_meta.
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
		add_action( 'init', array( $this, 'register_dynamic_cpts' ), 12 );
		add_action( 'admin_menu', array( $this, 'register_option_pages' ), 999 );
		add_action( 'add_meta_boxes', array( $this, 'register_facet_meta_boxes' ) );
		add_action( 'save_post', array( $this, 'save_facet_meta_boxes' ), 10, 2 );
		add_action( 'admin_post_utilfoge_save_option_page', array( $this, 'handle_option_page_save' ) );
		add_action( 'admin_post_utilfoge_save_content_model', array( $this, 'handle_content_model_save' ) );
	}

	/**
	 * Enqueue common dashboard styles on the Content Model admin page.
	 *
	 * @param string $hook Current admin screen hook.
	 */
	public function enqueue_admin_styles( $hook ) {
		if ( 'appearance_page_utilfoge-content-model' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'utilfoge-admin-common',
			UTILFOGE_PLUGIN_URL . 'assets/css/utilfoge-admin-common.css',
			array(),
			UTILFOGE_VERSION
		);
	}

	/**
	 * Register WP Admin management screen for CPTs, Option Pages, and Site Conversion Profile.
	 */
	public function register_admin_manager_page() {
		add_submenu_page(
			'themes.php',
			__( 'Content Model & Site Profile', 'utility-for-generatepress' ),
			__( 'Content Model', 'utility-for-generatepress' ),
			'manage_options',
			'utilfoge-content-model',
			array( $this, 'render_content_model_page' )
		);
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

		// Register CPTs & taxonomies immediately in the current request BEFORE flushing rewrite rules.
		$instance = new self();
		$instance->register_dynamic_cpts();
		flush_rewrite_rules( false );

		return array(
			'post_type' => $post_type,
			'schema'    => $existing[ $post_type ],
		);
	}

	/**
	 * Register lightweight Option Pages under Appearance -> Settings/Utility.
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
	 * Render a lightweight Option Page form.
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
	 * Handle saving a dynamic Option Page.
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
	 * Field Bridge: Write custom fields via ACF/SCF, Meta Box, or native post_meta
	 * with type-aware sanitization.
	 *
	 * Supports either scalar/array values or typed descriptors:
	 * `{ "value": "...", "type": "text|textarea|number|url|array" }`.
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
	 * @param string $type  Expected type: text, textarea, number, url, array, or auto.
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
		if ( is_bool( $value ) ) {
			return (bool) $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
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
	 * Handle saving CPTs JSON, Option Pages JSON, or Site Conversion Profile from WP Admin.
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
		} elseif ( 'option_pages' === $section ) {
			$raw = isset( $_POST['option_pages_json'] ) ? wp_unslash( $_POST['option_pages_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$dec = json_decode( (string) $raw, true );
			if ( is_array( $dec ) ) {
				$sanitized = array();
				foreach ( $dec as $slug => $page ) {
					$k = sanitize_key( (string) $slug );
					if ( '' === $k || ! is_array( $page ) ) {
						continue;
					}
					$fields = array();
					if ( ! empty( $page['fields'] ) && is_array( $page['fields'] ) ) {
						foreach ( $page['fields'] as $f ) {
							if ( ! is_array( $f ) || empty( $f['key'] ) ) {
								continue;
							}
							$fields[] = array(
								'key'   => sanitize_key( (string) $f['key'] ),
								'label' => sanitize_text_field( (string) ( $f['label'] ?? $f['key'] ) ),
								'type'  => in_array( (string) ( $f['type'] ?? 'text' ), array( 'text', 'textarea' ), true ) ? (string) $f['type'] : 'text',
							);
						}
					}
					$sanitized[ $k ] = array(
						'title'  => sanitize_text_field( (string) ( $page['title'] ?? ucfirst( $k ) ) ),
						'fields' => $fields,
					);
				}
				update_option( self::PAGES_OPTION, $sanitized, false );
				$status = 'saved';
			}
		} elseif ( 'facet_groups' === $section ) {
			$raw = isset( $_POST['facet_groups_json'] ) ? wp_unslash( $_POST['facet_groups_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$dec = json_decode( (string) $raw, true );
			if ( is_array( $dec ) ) {
				$sanitized = self::sanitize_facet_groups( $dec );
				update_option( self::FACET_OPTION, $sanitized, false );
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
		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'       => $section,
					'cm_status' => $status,
				),
				admin_url( 'admin.php?page=' . $return_page )
			)
		);
		exit;
	}

	/**
	 * Sanitize Facet field group JSON definitions (capped to 10 core types).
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
				'title'      => sanitize_text_field( (string) ( $group['title'] ?? ucfirst( $gk ) ) ),
				'post_types' => ! empty( $group['post_types'] ) && is_array( $group['post_types'] )
					? array_map( 'sanitize_key', $group['post_types'] )
					: array( 'page' ),
				'fields'     => $fields,
			);
		}
		return $out;
	}

	/**
	 * Register lightweight meta boxes for defined Facet field groups.
	 */
	public function register_facet_meta_boxes() {
		$groups = get_option( self::FACET_OPTION, array() );
		if ( ! is_array( $groups ) ) {
			return;
		}
		foreach ( $groups as $group_key => $group ) {
			if ( ! is_array( $group ) || empty( $group['fields'] ) ) {
				continue;
			}
			$post_types = ! empty( $group['post_types'] ) && is_array( $group['post_types'] ) ? $group['post_types'] : array( 'page' );
			foreach ( $post_types as $pt ) {
				add_meta_box(
					'utilfoge_facet_' . sanitize_key( (string) $group_key ),
					sanitize_text_field( (string) ( $group['title'] ?? ucfirst( (string) $group_key ) ) ),
					function ( $post ) use ( $group_key, $group ) {
						$this->render_facet_meta_box( $post, $group_key, $group );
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
			echo '<tr><th style="width:200px;"><label>' . esc_html( $label ) . '<br/><code style="font-weight:400;font-size:11px;">' . esc_html( $key . ' · ' . $type ) . '</code></label></th><td>';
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
	 * Render Foundry → Archetype page (CPTs & Taxonomies JSON).
	 */
	public function render_archetype_page() {
		$status = isset( $_GET['cm_status'] ) ? sanitize_key( wp_unslash( $_GET['cm_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cpts   = get_option( self::CPT_OPTION, array() );
		$cpts   = is_array( $cpts ) ? $cpts : array();
		?>
		<div class="utilfoge-dashboard-header">
			<div class="utilfoge-dashboard-header__title">
				<h1>
					<?php echo UTILFOGE_Core::get_brand_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?>
					<?php esc_html_e( 'Archetype', 'utility-for-generatepress' ); ?>
				</h1>
			</div>
			<div class="utilfoge-dashboard-header__nav">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-archetype' ) ); ?>" class="utilfoge-active"><?php esc_html_e( 'Archetype', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-facet' ) ); ?>"><?php esc_html_e( 'Facet', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-foundry' ) ); ?>"><?php esc_html_e( '← Foundry', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>
		<div class="wrap" style="margin-top:0;">
			<div class="utilfoge-dashboard-content">
				<?php if ( 'saved' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'CPT schemas saved and rewrite rules flushed.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Invalid JSON format. Nothing was changed.', 'utility-for-generatepress' ); ?></p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
					<input type="hidden" name="action" value="utilfoge_save_content_model" />
					<input type="hidden" name="section" value="cpts" />
					<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
					<h2><?php esc_html_e( 'Registered Custom Post Types & Taxonomies (JSON)', 'utility-for-generatepress' ); ?></h2>
					<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Edit, import, or export Config-as-Code CPT schemas.', 'utility-for-generatepress' ); ?></p>
					<textarea name="cpts_json" rows="16"><?php echo esc_textarea( (string) wp_json_encode( $cpts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
					<div class="utilfoge-form-footer">
						<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Archetype JSON & Flush Rules', 'utility-for-generatepress' ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Foundry → Facet page (10-type Field Groups, Option Pages, Site Profile & Field Bridge).
	 */
	public function render_facet_page() {
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'facet_groups'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status  = isset( $_GET['cm_status'] ) ? sanitize_key( wp_unslash( $_GET['cm_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$groups  = get_option( self::FACET_OPTION, array() );
		$pages   = get_option( self::PAGES_OPTION, array() );
		$profile = get_option( UTILFOGE_Bridge::PROFILE_OPTION, array() );
		$groups  = is_array( $groups ) ? $groups : array();
		$pages   = is_array( $pages ) ? $pages : array();
		$profile = is_array( $profile ) ? $profile : array();
		?>
		<div class="utilfoge-dashboard-header">
			<div class="utilfoge-dashboard-header__title">
				<h1>
					<?php echo UTILFOGE_Core::get_brand_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?>
					<?php esc_html_e( 'Facet', 'utility-for-generatepress' ); ?>
				</h1>
			</div>
			<div class="utilfoge-dashboard-header__nav">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-facet&tab=facet_groups' ) ); ?>" class="<?php echo 'facet_groups' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Field Groups', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-facet&tab=option_pages' ) ); ?>" class="<?php echo 'option_pages' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Option Pages', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-facet&tab=site_profile' ) ); ?>" class="<?php echo 'site_profile' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Site Profile', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=utilfoge-foundry' ) ); ?>"><?php esc_html_e( '← Foundry', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>
		<div class="wrap" style="margin-top:0;">
			<div class="utilfoge-dashboard-content">
				<?php if ( 'saved' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Facet configuration saved.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Invalid JSON format. Nothing was changed.', 'utility-for-generatepress' ); ?></p></div>
				<?php endif; ?>

				<?php if ( 'option_pages' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
						<input type="hidden" name="action" value="utilfoge_save_content_model" />
						<input type="hidden" name="section" value="option_pages" />
						<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
						<h2><?php esc_html_e( 'Lightweight Option Pages (Config-as-Code JSON)', 'utility-for-generatepress' ); ?></h2>
						<textarea name="option_pages_json" rows="16"><?php echo esc_textarea( (string) wp_json_encode( $pages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						<div class="utilfoge-form-footer"><button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Option Pages JSON', 'utility-for-generatepress' ); ?></button></div>
					</form>
				<?php elseif ( 'site_profile' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
						<input type="hidden" name="action" value="utilfoge_save_content_model" />
						<input type="hidden" name="section" value="site_profile" />
						<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
						<h2><?php esc_html_e( 'Site Conversion & SEO Profile (wpids_site_profile)', 'utility-for-generatepress' ); ?></h2>
						<table class="form-table">
							<tr><th><label for="uf_usp"><?php esc_html_e( 'Primary Offer / USP', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_usp" type="text" name="profile[primary_offer_usp]" value="<?php echo esc_attr( $profile['primary_offer_usp'] ?? '' ); ?>" class="large-text" /></td></tr>
							<tr><th><label for="uf_cta_label"><?php esc_html_e( 'Primary CTA Label', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_cta_label" type="text" name="profile[primary_cta_label]" value="<?php echo esc_attr( $profile['primary_cta_label'] ?? '' ); ?>" class="regular-text" /></td></tr>
							<tr><th><label for="uf_cta_type"><?php esc_html_e( 'CTA Destination Type', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_cta_type" type="text" name="profile[cta_destination_type]" value="<?php echo esc_attr( $profile['cta_destination_type'] ?? '' ); ?>" class="regular-text" /></td></tr>
							<tr><th><label for="uf_cta_val"><?php esc_html_e( 'CTA Destination Value', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_cta_val" type="text" name="profile[cta_destination_value]" value="<?php echo esc_attr( $profile['cta_destination_value'] ?? '' ); ?>" class="large-text" /></td></tr>
							<tr><th><label for="uf_ga4"><?php esc_html_e( 'GA4 Event Name', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_ga4" type="text" name="profile[ga4_event_name]" value="<?php echo esc_attr( $profile['ga4_event_name'] ?? '' ); ?>" class="regular-text" /></td></tr>
							<tr><th><label for="uf_gads"><?php esc_html_e( 'Google Ads Label', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_gads" type="text" name="profile[google_ads_label]" value="<?php echo esc_attr( $profile['google_ads_label'] ?? '' ); ?>" class="regular-text" /></td></tr>
							<tr><th><label for="uf_meta"><?php esc_html_e( 'Meta Pixel Event', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_meta" type="text" name="profile[meta_pixel_event]" value="<?php echo esc_attr( $profile['meta_pixel_event'] ?? '' ); ?>" class="regular-text" /></td></tr>
							<tr><th><label for="uf_schema"><?php esc_html_e( 'Default Schema Type', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_schema" type="text" name="profile[schema_type]" value="<?php echo esc_attr( $profile['schema_type'] ?? '' ); ?>" class="regular-text" /></td></tr>
						</table>
						<div class="utilfoge-form-footer"><button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Site Profile', 'utility-for-generatepress' ); ?></button></div>
					</form>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
						<input type="hidden" name="action" value="utilfoge_save_content_model" />
						<input type="hidden" name="section" value="facet_groups" />
						<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
						<h2><?php esc_html_e( 'Facet Field Groups (10 Core Types JSON)', 'utility-for-generatepress' ); ?></h2>
						<p class="description" style="margin-bottom:12px;">
							<?php esc_html_e( 'Supported types: text, textarea, number, url, email, image, select, toggle, color, group (simple sub-fields). For complex repeaters or relations, use ACF/SCF or Meta Box. Relay reads/writes them automatically via Field Bridge.', 'utility-for-generatepress' ); ?>
						</p>
						<textarea name="facet_groups_json" rows="16"><?php echo esc_textarea( (string) wp_json_encode( $groups, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						<div class="utilfoge-form-footer"><button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Facet Field Groups', 'utility-for-generatepress' ); ?></button></div>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render WP Admin UI for managing CPTs, Option Pages (JSON import/export), and Site Conversion Profile.
	 */
	public function render_content_model_page() {
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'cpts'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status  = isset( $_GET['cm_status'] ) ? sanitize_key( wp_unslash( $_GET['cm_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cpts    = get_option( self::CPT_OPTION, array() );
		$pages   = get_option( self::PAGES_OPTION, array() );
		$profile = get_option( UTILFOGE_Bridge::PROFILE_OPTION, array() );
		$cpts    = is_array( $cpts ) ? $cpts : array();
		$pages   = is_array( $pages ) ? $pages : array();
		$profile = is_array( $profile ) ? $profile : array();
		?>
		<div class="utilfoge-dashboard-header">
			<div class="utilfoge-dashboard-header__title">
				<h1><?php esc_html_e( 'Content Model & Site Profile', 'utility-for-generatepress' ); ?></h1>
			</div>
			<div class="utilfoge-dashboard-header__nav">
				<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-content-model&tab=cpts' ) ); ?>" class="<?php echo 'cpts' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'CPTs & Taxonomies', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-content-model&tab=option_pages' ) ); ?>" class="<?php echo 'option_pages' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Option Pages', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-content-model&tab=site_profile' ) ); ?>" class="<?php echo 'site_profile' === $tab ? 'utilfoge-active' : ''; ?>"><?php esc_html_e( 'Site Conversion Profile', 'utility-for-generatepress' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'themes.php?page=utilfoge-utility' ) ); ?>"><?php esc_html_e( '← Utilities', 'utility-for-generatepress' ); ?></a>
			</div>
		</div>

		<div class="wrap" style="margin-top:0;">
			<div class="utilfoge-dashboard-content">
				<?php if ( 'saved' === $status ) : ?>
					<div class="utilfoge-notice-success"><p><?php esc_html_e( 'Saved successfully.', 'utility-for-generatepress' ); ?></p></div>
				<?php elseif ( 'invalid' === $status ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Invalid JSON format. Nothing was changed.', 'utility-for-generatepress' ); ?></p></div>
				<?php endif; ?>

				<?php if ( 'option_pages' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
						<input type="hidden" name="action" value="utilfoge_save_content_model" />
						<input type="hidden" name="section" value="option_pages" />
						<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
						<h2><?php esc_html_e( 'Lightweight Option Pages (Config-as-Code JSON)', 'utility-for-generatepress' ); ?></h2>
						<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Define lightweight option pages rendered under Settings. Import/export JSON directly.', 'utility-for-generatepress' ); ?></p>
						<textarea name="option_pages_json" rows="16"><?php echo esc_textarea( (string) wp_json_encode( $pages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						<div class="utilfoge-form-footer">
							<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Option Pages JSON', 'utility-for-generatepress' ); ?></button>
						</div>
					</form>

				<?php elseif ( 'site_profile' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
						<input type="hidden" name="action" value="utilfoge_save_content_model" />
						<input type="hidden" name="section" value="site_profile" />
						<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
						<h2><?php esc_html_e( 'Site Conversion & SEO Profile (wpids_site_profile)', 'utility-for-generatepress' ); ?></h2>
						<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Shared with /wp-json/utilfoge/v1/site-profile so AI agents inherit your offer, CTA destination, tracking events, and default JSON-LD schema.', 'utility-for-generatepress' ); ?></p>
						<table class="form-table">
							<tr><th><label for="uf_usp"><?php esc_html_e( 'Primary Offer / USP', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_usp" type="text" name="profile[primary_offer_usp]" value="<?php echo esc_attr( $profile['primary_offer_usp'] ?? '' ); ?>" class="large-text" /></td></tr>
							<tr><th><label for="uf_cta_label"><?php esc_html_e( 'Primary CTA Label', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_cta_label" type="text" name="profile[primary_cta_label]" value="<?php echo esc_attr( $profile['primary_cta_label'] ?? '' ); ?>" class="regular-text" /></td></tr>
							<tr><th><label for="uf_cta_type"><?php esc_html_e( 'CTA Destination Type', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_cta_type" type="text" name="profile[cta_destination_type]" value="<?php echo esc_attr( $profile['cta_destination_type'] ?? '' ); ?>" placeholder="whatsapp | form | booking" class="regular-text" /></td></tr>
							<tr><th><label for="uf_cta_val"><?php esc_html_e( 'CTA Destination Value', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_cta_val" type="text" name="profile[cta_destination_value]" value="<?php echo esc_attr( $profile['cta_destination_value'] ?? '' ); ?>" placeholder="https://wa.me/628..." class="large-text" /></td></tr>
							<tr><th><label for="uf_ga4"><?php esc_html_e( 'GA4 Event Name', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_ga4" type="text" name="profile[ga4_event_name]" value="<?php echo esc_attr( $profile['ga4_event_name'] ?? '' ); ?>" placeholder="generate_lead" class="regular-text" /></td></tr>
							<tr><th><label for="uf_gads"><?php esc_html_e( 'Google Ads Label', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_gads" type="text" name="profile[google_ads_label]" value="<?php echo esc_attr( $profile['google_ads_label'] ?? '' ); ?>" class="regular-text" /></td></tr>
							<tr><th><label for="uf_meta"><?php esc_html_e( 'Meta Pixel Event', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_meta" type="text" name="profile[meta_pixel_event]" value="<?php echo esc_attr( $profile['meta_pixel_event'] ?? '' ); ?>" placeholder="Lead" class="regular-text" /></td></tr>
							<tr><th><label for="uf_schema"><?php esc_html_e( 'Default Schema Type', 'utility-for-generatepress' ); ?></label></th><td><input id="uf_schema" type="text" name="profile[schema_type]" value="<?php echo esc_attr( $profile['schema_type'] ?? '' ); ?>" placeholder="LocalBusiness" class="regular-text" /></td></tr>
						</table>
						<div class="utilfoge-form-footer">
							<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save Site Profile', 'utility-for-generatepress' ); ?></button>
						</div>
					</form>

				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="utilfoge-advanced-section">
						<input type="hidden" name="action" value="utilfoge_save_content_model" />
						<input type="hidden" name="section" value="cpts" />
						<?php wp_nonce_field( 'utilfoge_save_content_model' ); ?>
						<h2><?php esc_html_e( 'Registered Custom Post Types & Taxonomies (JSON)', 'utility-for-generatepress' ); ?></h2>
						<p class="description" style="margin-bottom:12px;">
							<?php esc_html_e( 'Edit, import, or export Config-as-Code CPT schemas. Custom fields are bridged automatically to ACF/SCF, Meta Box, or native post_meta.', 'utility-for-generatepress' ); ?>
						</p>
						<textarea name="cpts_json" rows="16"><?php echo esc_textarea( (string) wp_json_encode( $cpts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></textarea>
						<div class="utilfoge-form-footer">
							<button type="submit" class="components-button is-primary"><?php esc_html_e( 'Save CPT Schemas & Flush Rules', 'utility-for-generatepress' ); ?></button>
						</div>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
