<?php
/**
 * Exposes Name_Mode::split() to the layout test without booting the plugin.
 *
 * The method is pure, so it is loaded against the two stubs it touches rather than a full
 * WordPress environment.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

namespace {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
	}
	if ( ! function_exists( 'apply_filters' ) ) {
		function apply_filters( $hook, $value, ...$args ) { return $value; }
	}
	if ( ! function_exists( 'add_filter' ) ) {
		function add_filter( $h, $c, $p = 10, $a = 1 ) { return true; }
	}
	if ( ! function_exists( 'add_action' ) ) {
		function add_action( $h, $c, $p = 10, $a = 1 ) { return true; }
	}
	if ( ! function_exists( '__' ) ) {
		function __( $text, $domain = '' ) { return $text; }
	}
	if ( ! function_exists( 'sanitize_text_field' ) ) {
		function sanitize_text_field( $v ) { return is_string( $v ) ? trim( strip_tags( $v ) ) : ''; }
	}
}

namespace Kanzoo\CommercePages {
	if ( ! class_exists( __NAMESPACE__ . '\\Settings' ) ) {
		class Settings {
			public static function get( $group, $key, $default = null ) { return $default; }
		}
	}
	if ( ! class_exists( __NAMESPACE__ . '\\Template_Loader' ) ) {
		class Template_Loader {
			public static function instance() { return new self(); }
			public function is_active( $context = null ) { return false; }
		}
	}
}

namespace {
	require_once dirname( __DIR__, 2 ) . '/includes/checkout/class-name-mode.php';

	/**
	 * Splits a full name using the plugin's own implementation.
	 *
	 * @param string $full Raw input.
	 * @return array{first:string,last:string}
	 */
	function kcp_split_full_name( string $full ): array {
		return \Kanzoo\CommercePages\Checkout\Name_Mode::split( $full );
	}
}
