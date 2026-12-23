<?php
/**
 * Type aware sanitising for every stored setting.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitises values against the settings schema.
 *
 * Anything that is not declared in the schema is discarded, which makes settings
 * import safe by construction.
 */
final class Sanitizer {

	/**
	 * Sanitises a full or partial settings tree.
	 *
	 * @param array<string,mixed> $input    Raw input, already unslashed.
	 * @param array<string,mixed> $existing Current stored settings used as the base.
	 * @return array<string,array<string,mixed>>
	 */
	public static function tree( array $input, array $existing = array() ): array {
		$schema = Defaults::schema();
		$output = array();

		foreach ( $schema as $group => $fields ) {
			$current = is_array( $existing[ $group ] ?? null ) ? $existing[ $group ] : Defaults::group( $group );
			$raw     = is_array( $input[ $group ] ?? null ) ? $input[ $group ] : array();

			foreach ( $fields as $key => $field ) {
				if ( array_key_exists( $key, $raw ) ) {
					$stored = $current[ $key ] ?? null;

					$output[ $group ][ $key ] = 'css' === $field['type'] && self::is_known_css( $raw[ $key ], $stored )
						? ( self::same_text( $raw[ $key ], $stored ) ? $stored : $raw[ $key ] )
						: self::field( $raw[ $key ], $field );
					continue;
				}

				/*
				 * What was not sent stays exactly as it is. A screen shows only a part of the
				 * settings, an export of an older version lacks the newer ones, and the browser
				 * sends nothing for a checkbox that is off: the form sends a 0 in front of it.
				 */
				$output[ $group ][ $key ] = $current[ $key ] ?? $field['default'];
			}
		}

		return $output;
	}

	/**
	 * Whether custom CSS went through this class before: it is stored, or in the copy for "Undo".
	 *
	 * Without this, a shop manager who saves any setting would send the CSS of an
	 * administrator through the restricted pass and change it.
	 *
	 * @param mixed $value  Raw value.
	 * @param mixed $stored Stored value.
	 * @return bool
	 */
	private static function is_known_css( mixed $value, mixed $stored ): bool {
		return self::same_text( $value, $stored ) || self::same_text( $value, Settings::backup()['settings']['design']['custom_css'] ?? null );
	}

	/**
	 * Whether two texts are the same, apart from the line endings, which browsers change.
	 *
	 * @param mixed $one   Text.
	 * @param mixed $other Text.
	 * @return bool
	 */
	private static function same_text( mixed $one, mixed $other ): bool {
		$plain = static fn( string $text ): string => trim( str_replace( array( "\r\n", "\r" ), "\n", $text ) );

		return is_string( $one ) && is_string( $other ) && $plain( $one ) === $plain( $other );
	}

	/**
	 * Sanitises a single value against its field definition.
	 *
	 * @param mixed                $value Raw value.
	 * @param array<string,mixed>  $field Field definition.
	 * @return mixed
	 */
	public static function field( mixed $value, array $field ): mixed {
		$type = (string) ( $field['type'] ?? 'text' );

		switch ( $type ) {
			case 'color':
				return self::color( $value, (string) $field['default'] );

			case 'bool':
				return self::bool( $value );

			case 'int':
				return self::number( $value, $field, true );

			case 'float':
				return self::number( $value, $field, false );

			case 'select':
				$choices = (array) ( $field['choices'] ?? array() );
				$value   = is_scalar( $value ) ? (string) $value : '';
				return array_key_exists( $value, $choices ) ? $value : (string) $field['default'];

			case 'url':
				return is_scalar( $value ) ? esc_url_raw( trim( (string) $value ) ) : '';

			case 'attachment':
				$id = is_scalar( $value ) ? absint( $value ) : 0;
				return ( $id > 0 && 'attachment' === get_post_type( $id ) ) ? $id : 0;

			case 'page':
				$id = is_scalar( $value ) ? absint( $value ) : 0;
				return ( $id > 0 && 'page' === get_post_type( $id ) ) ? $id : 0;

			case 'textarea':
				return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';

			case 'html':
				return is_scalar( $value ) ? wp_kses_post( (string) $value ) : '';

			case 'css':
				return self::css( is_scalar( $value ) ? (string) $value : '' );

			case 'labels':
				return self::labels( $value );

			case 'text':
			default:
				$text = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';

				// The screen shows a readable placeholder; the stored one stays what it always was.
				return isset( $field['placeholders'] ) ? strtr( $text, (array) $field['placeholders'] ) : $text;
		}
	}

	/**
	 * Sanitises a hex colour, falling back to the default when invalid.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Default colour.
	 * @return string
	 */
	public static function color( mixed $value, string $fallback = '' ): string {
		if ( ! is_scalar( $value ) ) {
			return $fallback;
		}

		$color = sanitize_hex_color( trim( (string) $value ) );

		return is_string( $color ) ? $color : $fallback;
	}

	/**
	 * Normalises a checkbox style value.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function bool( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_scalar( $value ) ) {
			return in_array( strtolower( (string) $value ), array( '1', 'yes', 'true', 'on' ), true );
		}

		return false;
	}

	/**
	 * Clamps a numeric value to the range declared in the schema.
	 *
	 * @param mixed               $value   Raw value.
	 * @param array<string,mixed> $field   Field definition.
	 * @param bool                $integer Whether to cast to integer.
	 * @return int|float
	 */
	private static function number( mixed $value, array $field, bool $integer ): int|float {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return $integer ? (int) $field['default'] : (float) $field['default'];
		}

		$number = $integer ? (int) round( (float) $value ) : (float) $value;

		if ( isset( $field['min'] ) ) {
			$number = max( $number, $integer ? (int) $field['min'] : (float) $field['min'] );
		}
		if ( isset( $field['max'] ) ) {
			$number = min( $number, $integer ? (int) $field['max'] : (float) $field['max'] );
		}

		return $integer ? (int) $number : round( (float) $number, 3 );
	}

	/**
	 * Sanitises an endpoint label map.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string,string>
	 */
	private static function labels( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$clean = array();
		foreach ( $value as $key => $label ) {
			if ( ! is_scalar( $label ) ) {
				continue;
			}
			$label = sanitize_text_field( (string) $label );
			if ( '' === $label ) {
				continue;
			}
			$clean[ sanitize_key( (string) $key ) ] = $label;
		}

		return $clean;
	}

	/**
	 * Sanitises custom CSS.
	 *
	 * Users with `unfiltered_html` may store CSS verbatim. Everyone else gets a
	 * restrictive pass that strips anything able to execute script.
	 *
	 * @param string $css Raw CSS.
	 * @return string
	 */
	public static function css( string $css ): string {
		$css = trim( $css );

		if ( '' === $css ) {
			return '';
		}

		// Applied to everyone: the value is printed inside a <style> element, so no
		// closing style tag may survive or it could break out into markup.
		do {
			$css = (string) preg_replace( '#</\s*style[^>]*>?#i', '', $css, -1, $removed );
		} while ( $removed > 0 );

		if ( current_user_can( 'unfiltered_html' ) ) {
			return trim( $css );
		}

		// Restricted pass for everyone else. The aim is to remove anything that can load
		// or execute remote content, while leaving ordinary CSS — including the child
		// combinator `>` — completely intact.
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$css = (string) preg_replace( '#@import\b[^;{]*(;|$)#i', '', $css );
		$css = (string) preg_replace( '#expression\s*\([^)]*\)?#i', '', $css );
		$css = (string) preg_replace( '#(behaviou?r|[-a-z]*binding)\s*:[^;}]*#i', '', $css );
		$css = (string) preg_replace( '#(javascript|vbscript|livescript|mocha)\s*:#i', '', $css );
		$css = (string) preg_replace( '#url\(\s*[\'"]?\s*data\s*:(?!image/(png|jpe?g|gif|webp|svg\+xml))[^)]*\)#i', 'url()', $css );

		// `<` has no meaning in CSS, so removing it means no tag can ever be formed.
		// `>` is deliberately kept because it is the child combinator.
		$css = str_replace( array( '<', '\\' ), '', $css );

		return trim( $css );
	}
}
