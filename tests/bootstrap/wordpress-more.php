<?php
/**
 * Stand-ins that wordpress.php and wordpress-core.php share.
 *
 * @package Kanzoo\CommercePages
 */

foreach ( array(
	'is_ssl'                    => static fn(): bool => false,
	'set_url_scheme'            => static fn( $url, $scheme = null ): string => (string) preg_replace( '#^\w+://#', ( $scheme ?? 'http' ) . '://', (string) $url ),
	'untrailingslashit'         => static fn( $text ): string => rtrim( (string) $text, '/\\' ),
	'get_page_uri'              => static fn( $page ): string => 'page-' . (int) ( is_object( $page ) ? $page->ID : $page ),
	'wp_slash'                  => static fn( $value ) => $value,
	'determine_locale'          => static fn(): string => 'en_US',
	'wp_generate_password'      => static fn( $length = 12 ): string => substr( bin2hex( random_bytes( (int) $length ) ), 0, (int) $length ),
	'wp_next_scheduled'         => static fn() => false,
	'wp_schedule_single_event'  => static fn(): bool => true,
	'wp_unschedule_hook'        => static fn(): int => 0,
	'wp_get_nav_menus'          => static fn(): array => array(),
	'wp_get_nav_menu_items'     => static fn(): array => array(),
	'wp_privacy_anonymize_data' => static fn( $type ): string => 'email' === $type ? 'deleted@site.invalid' : '[deleted]',
	'delete_user_meta'          => static fn(): bool => false,
	'get_user_meta'             => static fn(): string => '',
	'doing_action'              => static fn(): bool => false,
) as $kcp_name => $kcp_stand_in ) {
	if ( ! function_exists( $kcp_name ) ) {
		$GLOBALS['kcp_stand_ins'][ $kcp_name ] = $kcp_stand_in;
		// phpcs:ignore Squiz.PHP.Eval.Discouraged -- a test helper, and only names from the list above.
		eval( "function {$kcp_name}( ...\$given ) { return ( \$GLOBALS['kcp_stand_ins']['{$kcp_name}'] )( ...\$given ); }" );
	}
}
