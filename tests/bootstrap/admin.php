<?php
/**
 * Minimal WordPress admin API stubs.
 *
 * Enough of the admin surface for the plugin to register its settings and render its
 * screens outside a real install.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

function register_setting( $group, $option, $args = array() ) {}
function unregister_setting( $group, $option ) {}
function add_menu_page( ...$args ) { return 'toplevel_page_kanzoo-commerce'; }
function add_submenu_page( ...$args ) { return 'kanzoo-commerce_page_sub'; }
function get_current_screen() { return (object) array( 'id' => 'toplevel_page_kanzoo-commerce' ); }
function wp_enqueue_style( ...$args ) {}
function wp_enqueue_script( ...$args ) {}
function wp_enqueue_media( ...$args ) {}
function wp_localize_script( ...$args ) {}
function wp_style_is( $handle, $list = 'enqueued' ) { return false; }
function wp_script_is( $handle, $list = 'enqueued' ) { return false; }
function wp_add_inline_style( $handle, $css ) {}
function wp_styles() { return new class { public $queue = array(); public $registered = array(); }; }
function add_settings_error( $setting, $code, $message, $type = 'error' ) { $GLOBALS['kcp_settings_errors'][] = compact( 'setting', 'code', 'message', 'type' ); }
function get_settings_errors( $setting = '' ) { return array_values( array_filter( $GLOBALS['kcp_settings_errors'] ?? array(), static fn( $e ) => '' === $setting || $setting === $e['setting'] ) ); }
function submit_button( $text = '', ...$rest ) { echo '<button type="submit">' . $text . '</button>'; }
function settings_fields( $group ) { echo '<input type="hidden" name="option_page" value="' . $group . '" />'; }
function checked( $checked, $current = true, $echo = true ) {
	$result = ( (string) $checked === (string) $current || ( true === $current && $checked ) ) ? ' checked' : '';
	if ( $echo ) { echo $result; }
	return $result;
}
function selected( $selected, $current = true, $echo = true ) {
	$result = ( (string) $selected === (string) $current ) ? ' selected' : '';
	if ( $echo ) { echo $result; }
	return $result;
}
function wp_nonce_field( ...$args ) { echo '<input type="hidden" name="_wpnonce" value="test" />'; }
function check_admin_referer( ...$args ) { return true; }
function check_ajax_referer( ...$args ) { return true; }
function wp_safe_redirect( $url, $status = 302 ) { return true; }
function wp_die( $message = '', $code = 0 ) { throw new RuntimeException( 'wp_die: ' . ( is_string( $message ) ? $message : '' ) ); }
function wp_send_json_success( $data = null, $code = null ) {}
function wp_send_json_error( $data = null, $code = null ) {}
function wp_get_attachment_image( ...$args ) { $GLOBALS['kcp_stub_image'] = $args; return ''; }
function wp_get_attachment_image_src( $id, $size = 'thumbnail' ) { return $GLOBALS['kcp_scenario'][ 'medium' === $size ? 'logo_medium' : 'logo_file' ] ?? false; }
function image_get_intermediate_size( $id, $size = 'thumbnail' ) { return $GLOBALS['kcp_scenario']['logo_thumbnail'] ?? false; }
function wp_get_attachment_image_url( ...$args ) { return ''; }
function wpautop( $text, $br = true ) { return '<p>' . $text . '</p>'; }
function wptexturize( $text ) { return $text; }
function language_attributes( $doctype = 'html' ) { echo 'lang="en-US"'; }
function bloginfo( $show = '' ) { echo 'UTF-8'; }
function get_file_data( $file, $headers, $context = '' ) { return array( 'version' => '1.0.0' ); }
function body_class( $class = '' ) {}
function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$atts = (array) $atts;
	$out  = array();
	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
	}
	return $out;
}
