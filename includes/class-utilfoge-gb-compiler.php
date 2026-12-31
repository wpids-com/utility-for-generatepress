<?php
/**
 * Deterministic GenerateBlocks v2 Block Compiler.
 *
 * Emits class-first `generateblocks/element` and `generateblocks/text` block markup
 * that strictly mirrors GenerateBlocks Free v2 `save()` output so blocks open in the
 * Block Editor with 0% Attempt Block Recovery.
 *
 * @package UtilityForGeneratePress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UTILFOGE_GB_Block_Compiler {

	/**
	 * Allowed HTML tag names for compiled element and text blocks.
	 *
	 * @var array<int, string>
	 */
	private static $allowed_tags = array(
		'section',
		'div',
		'header',
		'footer',
		'nav',
		'article',
		'aside',
		'main',
		'details',
		'summary',
		'ul',
		'ol',
		'li',
		'figure',
		'h1',
		'h2',
		'h3',
		'h4',
		'h5',
		'h6',
		'p',
		'span',
		'a',
		'button',
	);

	/**
	 * Compile a list of node definitions into serialized Gutenberg block markup.
	 *
	 * @param array  $nodes       List of node arrays.
	 * @param string $seed_prefix Deterministic seed prefix for uniqueId generation.
	 * @return string
	 */
	public static function compile( $nodes, $seed_prefix = 'uf' ) {
		if ( ! is_array( $nodes ) || empty( $nodes ) ) {
			return '';
		}
		$out = array();
		foreach ( array_values( $nodes ) as $idx => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$out[] = self::compile_node( $node, $seed_prefix . '-' . $idx );
		}
		return implode( "\n\n", array_filter( $out ) );
	}

	/**
	 * Compile a single node definition into GenerateBlocks v2 block markup.
	 *
	 * @param array  $node Node specification (`type`, `tag`, `classes`, `className`, `content`, `htmlAttrs`, `children`, `styles`, `css`).
	 * @param string $seed Deterministic seed string for `uniqueId`.
	 * @return string
	 */
	public static function compile_node( $node, $seed = 'uf-0' ) {
		$type = isset( $node['type'] ) ? strtolower( (string) $node['type'] ) : 'element';
		if ( 'text' !== $type ) {
			$type = 'element';
		}

		$default_tag = ( 'text' === $type ) ? 'p' : 'div';
		$tag         = isset( $node['tag'] ) ? strtolower( (string) $node['tag'] ) : $default_tag;
		if ( ! in_array( $tag, self::$allowed_tags, true ) ) {
			$tag = $default_tag;
		}

		$uid            = substr( md5( (string) $seed ), 0, 8 );
		$global_classes = self::normalize_class_list( isset( $node['classes'] ) ? $node['classes'] : array() );
		$extra_class    = isset( $node['className'] ) ? trim( preg_replace( '/\s+/', ' ', (string) $node['className'] ) ) : '';
		$html_attrs     = self::sanitize_html_attrs( isset( $node['htmlAttrs'] ) && is_array( $node['htmlAttrs'] ) ? $node['htmlAttrs'] : array() );
		$styles         = isset( $node['styles'] ) && is_array( $node['styles'] ) ? $node['styles'] : array();
		$raw_css        = isset( $node['css'] ) ? trim( (string) $node['css'] ) : '';

		// Build block comment attributes (class-first: omit empty styles/css).
		$block_attrs = array(
			'uniqueId' => $uid,
			'tagName'  => $tag,
		);
		if ( ! empty( $global_classes ) ) {
			$block_attrs['globalClasses'] = $global_classes;
		}
		if ( '' !== $extra_class ) {
			$block_attrs['className'] = $extra_class;
		}
		if ( ! empty( $html_attrs ) ) {
			$block_attrs['htmlAttributes'] = $html_attrs;
		}
		if ( ! empty( $styles ) ) {
			$block_attrs['styles'] = $styles;
		}
		if ( '' !== $raw_css ) {
			$block_attrs['css'] = $raw_css;
		}

		$content = '';
		if ( 'text' === $type ) {
			$content                = isset( $node['content'] ) ? (string) $node['content'] : '';
			$block_attrs['content'] = $content;
		}

		// Mirror GenerateBlocks v2 `save()` class ordering verbatim.
		$class_tokens = array();
		if ( 'text' === $type ) {
			$class_tokens[] = 'gb-text';
		}
		foreach ( $global_classes as $cls ) {
			$class_tokens[] = $cls;
		}
		if ( ! empty( $styles ) ) {
			$class_tokens[] = ( 'text' === $type ? 'gb-text-' : 'gb-element-' ) . $uid;
		}
		if ( '' !== $extra_class ) {
			foreach ( explode( ' ', $extra_class ) as $c ) {
				if ( '' !== $c ) {
					$class_tokens[] = $c;
				}
			}
		}

		$attr_parts = array();
		if ( ! empty( $class_tokens ) ) {
			$attr_parts[] = 'class="' . self::esc_attr_val( implode( ' ', $class_tokens ) ) . '"';
		}
		foreach ( $html_attrs as $k => $v ) {
			if ( true === $v ) {
				$attr_parts[] = $k;
			} elseif ( false !== $v && null !== $v ) {
				$attr_parts[] = $k . '="' . self::esc_attr_val( (string) $v ) . '"';
			}
		}

		$open_tag  = '<' . $tag . ( ! empty( $attr_parts ) ? ' ' . implode( ' ', $attr_parts ) : '' ) . '>';
		$close_tag = '</' . $tag . '>';
		$json      = self::encode_attrs( $block_attrs );
		$blk_name  = 'generateblocks/' . $type;

		if ( 'text' === $type ) {
			return '<!-- wp:' . $blk_name . ' ' . $json . " -->\n" . $open_tag . $content . $close_tag . "\n<!-- /wp:" . $blk_name . ' -->';
		}

		$children = isset( $node['children'] ) && is_array( $node['children'] ) ? $node['children'] : array();
		if ( empty( $children ) ) {
			return '<!-- wp:' . $blk_name . ' ' . $json . " -->\n" . $open_tag . $close_tag . "\n<!-- /wp:" . $blk_name . ' -->';
		}

		$inner_parts = array();
		foreach ( array_values( $children ) as $ci => $child ) {
			if ( is_array( $child ) ) {
				$inner_parts[] = self::compile_node( $child, $seed . '-' . $ci );
			}
		}
		$inner = implode( "\n\n", array_filter( $inner_parts ) );

		return '<!-- wp:' . $blk_name . ' ' . $json . " -->\n" . $open_tag . "\n" . $inner . "\n" . $close_tag . "\n<!-- /wp:" . $blk_name . ' -->';
	}

	/**
	 * Normalize a list of CSS class names.
	 *
	 * @param mixed $classes Array or space-separated string.
	 * @return array<int, string>
	 */
	private static function normalize_class_list( $classes ) {
		if ( is_string( $classes ) ) {
			$classes = preg_split( '/\s+/', trim( $classes ) );
		}
		if ( ! is_array( $classes ) ) {
			return array();
		}
		$out = array();
		foreach ( $classes as $cls ) {
			$clean = trim( (string) $cls );
			$clean = ltrim( $clean, '.' );
			if ( '' !== $clean && preg_match( '/^[a-zA-Z0-9_-]+$/', $clean ) && ! in_array( $clean, $out, true ) ) {
				$out[] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Sanitize HTML attributes for compiled blocks (strips inline event handlers).
	 *
	 * @param array $attrs Raw attribute key/value map.
	 * @return array
	 */
	private static function sanitize_html_attrs( $attrs ) {
		$out = array();
		foreach ( $attrs as $key => $val ) {
			$k = strtolower( trim( (string) $key ) );
			if ( '' === $k || 'class' === $k || 0 === strpos( $k, 'on' ) ) {
				continue;
			}
			if ( ! preg_match( '/^[a-z][a-z0-9:_-]*$/', $k ) ) {
				continue;
			}
			if ( is_bool( $val ) ) {
				$out[ $k ] = $val;
				continue;
			}
			$str = (string) $val;
			if ( 'href' === $k || 'src' === $k ) {
				if ( preg_match( '/^\s*javascript:/i', $str ) ) {
					continue;
				}
			}
			$out[ $k ] = $str;
		}
		return $out;
	}

	/**
	 * Encode block attributes JSON with WordPress-safe `--` unicode escaping.
	 *
	 * @param array $attrs Block attributes array.
	 * @return string
	 */
	private static function encode_attrs( $attrs ) {
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
		$json  = function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $attrs, $flags ) : (string) json_encode( $attrs, $flags );
		// Escape double hyphens so block comment parsers never break on CSS variables.
		return str_replace( '--', '\u002d\u002d', $json );
	}

	/**
	 * Escape HTML attribute value (works both inside WordPress and standalone PHP tests).
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function esc_attr_val( $value ) {
		if ( function_exists( 'esc_attr' ) ) {
			return esc_attr( $value );
		}
		return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}
}
