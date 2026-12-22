<?php
/**
 * Settings storage.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin settings option.
 */
final class Settings {

	public const OPTION          = 'kcp_settings';
	public const OPTION_PAGES    = 'kcp_pages';
	public const OPTION_ORIGINAL = 'kcp_original_pages';
	public const OPTION_MODE     = 'kcp_page_mode';
	public const OPTION_CSS_VER  = 'kcp_css_version';

	/**
	 * Runtime cache of the merged settings tree.
	 *
	 * @var array<string,array<string,mixed>>|null
	 */
	private static ?array $cache = null;

	/**
	 * Per request shortcode level overrides.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static array $overrides = array();

	/**
	 * Returns the whole settings tree merged over the defaults.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored = get_option( self::OPTION, array() );
			$stored = is_array( $stored ) ? $stored : array();

			$merged = Defaults::all();
			foreach ( $merged as $group => $fields ) {
				if ( ! isset( $stored[ $group ] ) || ! is_array( $stored[ $group ] ) ) {
					continue;
				}
				foreach ( $fields as $key => $default ) {
					if ( array_key_exists( $key, $stored[ $group ] ) ) {
						$merged[ $group ][ $key ] = $stored[ $group ][ $key ];
					}
				}
			}

			/**
			 * Filters the resolved design and behaviour settings.
			 *
			 * @since 1.0.0
			 *
			 * @param array<string,array<string,mixed>> $merged Settings tree.
			 */
			self::$cache = (array) apply_filters( 'kcp_design_settings', $merged );
		}

		$settings = self::$cache;

		foreach ( self::$overrides as $group => $values ) {
			if ( isset( $settings[ $group ] ) ) {
				$settings[ $group ] = array_merge( $settings[ $group ], $values );
			}
		}

		return $settings;
	}

	/**
	 * Returns one group.
	 *
	 * @param string $group Group key.
	 * @return array<string,mixed>
	 */
	public static function group( string $group ): array {
		$all = self::all();

		return $all[ $group ] ?? array();
	}

	/**
	 * Returns a single value.
	 *
	 * @param string $group   Group key.
	 * @param string $key     Field key.
	 * @param mixed  $default Fallback when the field does not exist.
	 * @return mixed
	 */
	public static function get( string $group, string $key, mixed $default = null ): mixed {
		$values = self::group( $group );

		return array_key_exists( $key, $values ) ? $values[ $key ] : $default;
	}

	/**
	 * Returns a boolean value.
	 *
	 * @param string $group Group key.
	 * @param string $key   Field key.
	 * @return bool
	 */
	public static function flag( string $group, string $key ): bool {
		return Sanitizer::bool( self::get( $group, $key, false ) );
	}

	/**
	 * Returns a user facing string, falling back to the localised default while untouched.
	 *
	 * @param string $group Group key.
	 * @param string $key   Field key.
	 * @return string
	 */
	public static function text( string $group, string $key ): string {
		$value = self::get( $group, $key, '' );
		$value = is_scalar( $value ) ? (string) $value : '';

		$schema    = Defaults::schema();
		$reference = isset( $schema[ $group ][ $key ]['default'] ) ? (string) $schema[ $group ][ $key ]['default'] : '';
		$localised = Defaults::text_defaults()[ $group . '.' . $key ] ?? null;

		if ( null !== $localised && ( '' === $value || $value === $reference ) ) {
			return $localised;
		}

		return $value;
	}

	/**
	 * Applies temporary overrides for a single shortcode instance.
	 *
	 * @param string              $group  Group key.
	 * @param array<string,mixed> $values Overrides.
	 * @return void
	 */
	public static function push_overrides( string $group, array $values ): void {
		if ( ! $values ) {
			return;
		}
		self::$overrides[ $group ] = array_merge( self::$overrides[ $group ] ?? array(), $values );
	}

	/**
	 * Clears shortcode level overrides.
	 *
	 * @param string|null $group Group key, or null for all groups.
	 * @return void
	 */
	public static function clear_overrides( ?string $group = null ): void {
		if ( null === $group ) {
			self::$overrides = array();
			return;
		}
		unset( self::$overrides[ $group ] );
	}

	/**
	 * Persists a sanitised settings tree.
	 *
	 * @param array<string,mixed> $settings Sanitised tree.
	 * @return void
	 */
	public static function save( array $settings ): void {
		update_option( self::OPTION, $settings, false );
		self::flush();
	}

	/**
	 * Merges values into a single group and saves.
	 *
	 * @param string              $group  Group key.
	 * @param array<string,mixed> $values Raw values.
	 * @return void
	 */
	public static function update_group( string $group, array $values ): void {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$clean = Sanitizer::tree( array( $group => $values ), $stored );

		$stored[ $group ] = $clean[ $group ];
		self::save( $stored );
	}

	/**
	 * Resets one group, or everything, to defaults.
	 *
	 * @param string|null $group Group key or null for all.
	 * @return void
	 */
	public static function reset( ?string $group = null ): void {
		if ( null === $group ) {
			self::save( Defaults::localized_all() );
			return;
		}

		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$localised        = Defaults::localized_all();
		$stored[ $group ] = $localised[ $group ] ?? array();

		self::save( $stored );
	}

	/**
	 * Makes the next read start from the stored option again. Writes nothing.
	 *
	 * @return void
	 */
	public static function forget(): void {
		self::$cache = null;
	}

	/**
	 * Clears the runtime cache and bumps the generated CSS version.
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$cache = null;
		update_option( self::OPTION_CSS_VER, (string) time(), false );
		CSS_Generator::clear_cache();
	}

	/**
	 * Returns the generated CSS cache buster.
	 *
	 * @return string
	 */
	public static function css_version(): string {
		$version = get_option( self::OPTION_CSS_VER, '' );

		return is_string( $version ) && '' !== $version ? $version : KCP_VERSION;
	}

	/**
	 * Builds the export payload.
	 *
	 * @return array<string,mixed>
	 */
	public static function export(): array {
		return array(
			'plugin'    => 'kanzoo-commerce-pages',
			'version'   => KCP_VERSION,
			'exported'  => gmdate( 'c' ),
			'settings'  => self::all(),
			'page_mode' => get_option( self::OPTION_MODE, 'assign' ),
		);
	}

	/**
	 * Validates and applies an import payload.
	 *
	 * Page assignments are intentionally excluded so importing a design file can never
	 * repoint a live shop at another site's page IDs.
	 *
	 * @param string $json Raw JSON.
	 * @return true|\WP_Error
	 */
	public static function import( string $json ): bool|\WP_Error {
		$data = json_decode( $json, true );

		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'kcp_import_invalid', __( 'The uploaded file is not valid JSON.', 'kanzoo-commerce-pages' ) );
		}

		if ( ( $data['plugin'] ?? '' ) !== 'kanzoo-commerce-pages' ) {
			return new \WP_Error( 'kcp_import_foreign', __( 'That settings file was not exported by Kanzoo Commerce Pages.', 'kanzoo-commerce-pages' ) );
		}

		if ( ! is_array( $data['settings'] ?? null ) ) {
			return new \WP_Error( 'kcp_import_empty', __( 'The settings file does not contain any settings.', 'kanzoo-commerce-pages' ) );
		}

		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		self::save( Sanitizer::tree( $data['settings'], $stored ) );

		return true;
	}
}
