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
	public const OPTION_BACKUP   = 'kcp_settings_backup';

	/**
	 * The setting that shows a picture, for pictures that have one.
	 */
	private const SWITCHES = array(
		'checkout.logo_id'      => 'show_logo',
		'legal.secure_image_id' => 'secure_enable',
	);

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
			$merged = self::stored();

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
	 * Returns what is stored, over the defaults, without filters and shortcode attributes.
	 *
	 * This is what a settings form must show. The value a filter puts in its place would be
	 * written into the database by the next save.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function stored(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$merged = Defaults::all();

		foreach ( $merged as $group => $fields ) {
			if ( is_array( $stored[ $group ] ?? null ) ) {
				$merged[ $group ] = array_merge( $fields, array_intersect_key( $stored[ $group ], $fields ) );
			}
		}

		return $merged;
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
	 * Resets single settings to their defaults and leaves all others alone.
	 *
	 * @param array<int,string> $paths Settings as group.key.
	 * @return void
	 */
	public static function reset_keys( array $paths ): void {
		$stored   = get_option( self::OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = Defaults::localized_all();

		foreach ( $paths as $path ) {
			[ $group, $key ] = array_pad( explode( '.', $path, 2 ), 2, '' );

			if ( array_key_exists( $key, $defaults[ $group ] ?? array() ) ) {
				$stored[ $group ][ $key ] = $defaults[ $group ][ $key ];
			}
		}

		self::save( $stored );
	}

	/**
	 * Makes one large change that can be undone.
	 *
	 * A second click on the button sends the same change again. It changes nothing any more, and
	 * must not replace the copy from before the first one.
	 *
	 * @since 1.5.0
	 *
	 * @param string   $reason What is about to happen: reset|preset|import|wizard.
	 * @param callable $change Makes the change.
	 * @return mixed What the change returns.
	 */
	public static function undoable( string $reason, callable $change ): mixed {
		$previous = get_option( self::OPTION_BACKUP, null );
		$before   = get_option( self::OPTION, array() );
		$preset   = get_option( 'kcp_active_preset', '' );

		self::back_up( $reason );

		$result = $change();
		$after  = get_option( self::OPTION, array() );

		// phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- the order of the keys does not matter.
		if ( $before == $after && get_option( 'kcp_active_preset', '' ) === $preset ) {
			null === $previous ? delete_option( self::OPTION_BACKUP ) : update_option( self::OPTION_BACKUP, $previous, false );
		}

		return $result;
	}

	/**
	 * Keeps a copy of all settings.
	 *
	 * @param string                   $reason What is about to happen: reset|preset|import|wizard|undo.
	 * @param array<string,mixed>|null $stored Settings to keep; those in place when null.
	 * @return void
	 */
	private static function back_up( string $reason, ?array $stored = null ): void {
		$stored = $stored ?? get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) || ! $stored ) {
			return;
		}

		update_option(
			self::OPTION_BACKUP,
			array(
				'settings' => $stored,
				'preset'   => (string) get_option( 'kcp_active_preset', '' ),
				'reason'   => sanitize_key( $reason ),
				'time'     => time(),
				'id'       => wp_generate_password( 12, false ),
			),
			false
		);
	}

	/**
	 * Returns the copy that can be put back.
	 *
	 * @return array{settings:array<string,mixed>,preset:string,reason:string,time:int,id:string}|null
	 */
	public static function backup(): ?array {
		$backup = get_option( self::OPTION_BACKUP, array() );

		if ( ! is_array( $backup ) || ! is_array( $backup['settings'] ?? null ) || ! $backup['settings'] ) {
			return null;
		}

		return array(
			'settings' => $backup['settings'],
			'preset'   => (string) ( $backup['preset'] ?? '' ),
			'reason'   => (string) ( $backup['reason'] ?? '' ),
			'time'     => (int) ( $backup['time'] ?? 0 ),
			'id'       => (string) ( $backup['id'] ?? '' ),
		);
	}

	/**
	 * Puts the copy back. What was in place becomes the copy, so this can be undone as well.
	 *
	 * @return bool Whether there was a copy.
	 */
	public static function undo(): bool {
		$backup = self::backup();

		if ( null === $backup ) {
			return false;
		}

		$current = get_option( self::OPTION, array() );
		$current = is_array( $current ) ? $current : array();

		// The copy is replaced last: while it is there, its CSS counts as already checked.
		self::save( Sanitizer::tree( $backup['settings'], $current ) );
		self::back_up( 'undo', $current );

		if ( '' !== $backup['preset'] ) {
			update_option( 'kcp_active_preset', sanitize_key( $backup['preset'] ), false );
		} else {
			delete_option( 'kcp_active_preset' );
		}

		return true;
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

		// The new version has a file of its own. Pages in a page cache still use the earlier one,
		// for a while that starts now and not on the day the file was written.
		CSS_Generator::retire();

		// Never the same twice, also for two changes in one second: each version is a file.
		update_option( self::OPTION_CSS_VER, (string) max( time(), (int) self::css_version() + 1 ), false );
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
			// Tells a file of this shop from one of another, without showing the address.
			'shop'      => md5( home_url() ),
			// Not self::all(): what code on this site changes at run time is not the shop's choice.
			'settings'  => self::stored(),
			'page_mode' => get_option( self::OPTION_MODE, 'assign' ),
			// So that another site can tell whether its page or picture of that number is the same one.
			'places'    => self::places( self::stored() ),
		);
	}

	/**
	 * Returns where the chosen pages and pictures are found.
	 *
	 * @param array<string,array<string,mixed>> $settings Settings tree.
	 * @return array<string,string> "group.key" => path of the page or file. Only what is chosen and exists.
	 */
	private static function places( array $settings ): array {
		$places = array();

		foreach ( Defaults::schema() as $group => $fields ) {
			foreach ( $fields as $key => $field ) {
				$id = in_array( $field['type'], array( 'page', 'attachment' ), true ) ? absint( $settings[ $group ][ $key ] ?? 0 ) : 0;

				if ( $id > 0 ) {
					$places[ $group . '.' . $key ] = 'page' === $field['type'] ? (string) get_page_uri( $id ) : (string) get_post_meta( $id, '_wp_attached_file', true );
				}
			}
		}

		return array_filter( $places );
	}

	/**
	 * Validates and applies an import payload.
	 *
	 * Page assignments are intentionally excluded so importing a design file can never
	 * repoint a live shop at another site's page IDs. For the same reason a policy page or a
	 * picture of another shop is taken over only when this one has the same under that number.
	 *
	 * @param string            $json  Raw JSON.
	 * @param array<int,string> $check Receives the pages and pictures ("group.key") the owner should
	 *                                 look at: those that were left as they are, or are not certain.
	 * @return true|\WP_Error
	 */
	public static function import( string $json, array &$check = array() ): bool|\WP_Error {
		$data  = json_decode( $json, true );
		$check = array();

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

		$clean = Sanitizer::tree( $data['settings'], $stored );
		$from  = is_string( $data['version'] ?? null ) ? $data['version'] : '';

		/*
		 * An export of an older version can hold values with an older meaning. It gets the
		 * same corrections as a shop that updates, but only for what is in the file.
		 */
		if ( '' !== $from && version_compare( $from, KCP_VERSION, '<' ) ) {
			$migrated = Plugin::migrate_settings( $clean, $from );

			foreach ( $data['settings'] as $group => $values ) {
				foreach ( array_keys( is_array( $values ) ? $values : array() ) as $key ) {
					if ( isset( $clean[ $group ][ $key ], $migrated[ $group ][ $key ] ) ) {
						$clean[ $group ][ $key ] = $migrated[ $group ][ $key ];
					}
				}
			}
		}

		$theirs = is_array( $data['places'] ?? null ) ? $data['places'] : array();
		$here   = self::places( $clean );
		$is_own = md5( home_url() ) === ( $data['shop'] ?? '' );
		$is_old = ! isset( $data['places'] );

		foreach ( Defaults::schema() as $group => $fields ) {
			foreach ( $fields as $key => $field ) {
				$path = $group . '.' . $key;
				$was  = $data['settings'][ $group ][ $key ] ?? null;

				if ( ! in_array( $field['type'], array( 'page', 'attachment' ), true ) || null === $was ) {
					continue;
				}

				$was = absint( is_scalar( $was ) ? $was : 0 );
				$own = absint( $stored[ $group ][ $key ] ?? 0 );

				if ( $own === $was ) {
					continue;
				}

				if ( $was < 1 ) {
					// Nothing chosen in another shop is no reason to lose what is chosen here.
					$fits = $is_own;
				} elseif ( $is_own ) {
					// The page may have got another address since.
					$fits = isset( $here[ $path ] ) && 'trash' !== get_post_status( $was );
				} elseif ( $is_old && $own < 1 && isset( $here[ $path ] ) ) {
					// A backup of this shop from before 1.5.1, or a file of another: it does not say.
					$fits    = true;
					$check[] = $path;
				} else {
					$fits = isset( $theirs[ $path ], $here[ $path ] ) && $theirs[ $path ] === $here[ $path ];
				}

				if ( $fits ) {
					continue;
				}

				$clean[ $group ][ $key ] = $own;
				$check[]                 = $path;

				// "Another page" without that page would be no link at all.
				$source = str_replace( '_page', '_source', $key );
				$source = $source === $key ? ( $own > 0 ? self::SWITCHES[ $path ] ?? '' : '' ) : $source;

				if ( isset( $fields[ $source ] ) ) {
					$clean[ $group ][ $source ] = $stored[ $group ][ $source ] ?? $fields[ $source ]['default'];
				}
			}
		}

		self::save( $clean );

		return true;
	}
}
