<?php
/**
 * Class autoloader.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Maps namespaced class names onto WordPress style file names.
 *
 * Kanzoo\CommercePages\Settings              => includes/class-settings.php
 * Kanzoo\CommercePages\Checkout\Checkout     => includes/checkout/class-checkout.php
 * Kanzoo\CommercePages\Admin\Wizard          => admin/class-wizard.php
 * Kanzoo\CommercePages\Frontend\Frontend     => public/class-frontend.php
 */
final class Autoloader {

	/**
	 * Root namespace handled by this autoloader.
	 */
	private const NAMESPACE_PREFIX = 'Kanzoo\\CommercePages\\';

	/**
	 * Sub namespaces that live outside includes/.
	 *
	 * @var array<string,string>
	 */
	private const ROOTS = array(
		'Admin'    => 'admin',
		'Frontend' => 'public',
	);

	/**
	 * Registers the autoloader.
	 *
	 * @return void
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Resolves and loads a class file.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( string $class_name ): void {
		if ( ! str_starts_with( $class_name, self::NAMESPACE_PREFIX ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( self::NAMESPACE_PREFIX ) );
		$parts    = explode( '\\', $relative );
		$short    = array_pop( $parts );

		$base = KCP_PLUGIN_DIR . 'includes/';
		if ( $parts && isset( self::ROOTS[ $parts[0] ] ) ) {
			$base = KCP_PLUGIN_DIR . self::ROOTS[ array_shift( $parts ) ] . '/';
		}

		$directory = '';
		foreach ( $parts as $part ) {
			$directory .= self::to_slug( $part ) . '/';
		}

		$file = $base . $directory . 'class-' . self::to_slug( $short ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * Converts a class or namespace segment into a WordPress style file name slug.
	 *
	 * Class names follow the WordPress convention of underscore separated words, so the
	 * only transformation needed is underscore to hyphen plus lowercasing. Splitting on
	 * capitals as well would produce `class-page--manager.php` for `Page_Manager` and
	 * mangle acronyms such as `CSS_Generator` into `class-c-s-s--generator.php`.
	 *
	 * @param string $segment Namespace or class segment.
	 * @return string
	 */
	private static function to_slug( string $segment ): string {
		return strtolower( str_replace( '_', '-', $segment ) );
	}
}
