<?php
/**
 * Environment requirement checks.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Verifies that PHP, WordPress and WooCommerce meet the minimum versions.
 */
final class Requirements {

	public const MIN_PHP = '8.1';
	public const MIN_WP  = '6.3';
	public const MIN_WC  = '8.0';

	/**
	 * Collected failure messages.
	 *
	 * @var array<int,string>
	 */
	private array $errors = array();

	/**
	 * Runs every check.
	 *
	 * @return bool True when the environment is supported.
	 */
	public function met(): bool {
		$this->errors = array();

		if ( version_compare( PHP_VERSION, self::MIN_PHP, '<' ) ) {
			$this->errors[] = sprintf(
				/* translators: 1: required version, 2: current version. */
				__( 'PHP %1$s or newer is required. This site runs PHP %2$s.', 'kanzoo-commerce-pages' ),
				self::MIN_PHP,
				PHP_VERSION
			);
		}

		if ( version_compare( get_bloginfo( 'version' ), self::MIN_WP, '<' ) ) {
			$this->errors[] = sprintf(
				/* translators: 1: required version, 2: current version. */
				__( 'WordPress %1$s or newer is required. This site runs WordPress %2$s.', 'kanzoo-commerce-pages' ),
				self::MIN_WP,
				get_bloginfo( 'version' )
			);
		}

		if ( ! self::woocommerce_active() ) {
			$this->errors[] = __( 'WooCommerce must be installed and activated.', 'kanzoo-commerce-pages' );
		} elseif ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, self::MIN_WC, '<' ) ) {
			$this->errors[] = sprintf(
				/* translators: 1: required version, 2: current version. */
				__( 'WooCommerce %1$s or newer is required. This site runs WooCommerce %2$s.', 'kanzoo-commerce-pages' ),
				self::MIN_WC,
				WC_VERSION
			);
		}

		return ! $this->errors;
	}

	/**
	 * Returns the collected failure messages.
	 *
	 * @return array<int,string>
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Whether WooCommerce is available.
	 *
	 * @return bool
	 */
	public static function woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
	}

	/**
	 * Prints an admin notice describing why the plugin is inactive.
	 *
	 * @return void
	 */
	public function render_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Kanzoo Commerce Pages is inactive.', 'kanzoo-commerce-pages' ) . '</strong></p><ul style="list-style:disc;margin-left:20px;">';
		foreach ( $this->errors as $error ) {
			echo '<li>' . esc_html( $error ) . '</li>';
		}
		echo '</ul></div>';
	}
}
