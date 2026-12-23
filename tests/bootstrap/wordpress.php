<?php
/**
 * Minimal WordPress function stubs.
 *
 * Just enough of WordPress to load the plugin and execute its admin and activation code
 * paths outside a real install, so fatal errors surface in CI. This is NOT an emulation of
 * WordPress and must never be used for behavioural assertions — only for smoke testing.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ . '/fake-wp/' );
define( 'WP_DEBUG', true );
define( 'FS_CHMOD_FILE', 0644 );

$GLOBALS['kcp_options'] = array();
$GLOBALS['kcp_actions'] = array();
$GLOBALS['kcp_shortcodes'] = array();

class WP_Error {
	public $errors = array();
	public function __construct( $code = '', $message = '' ) {
		if ( $code ) {
			$this->add( $code, $message );
		}
	}
	public function add( $code, $message ) {
		$this->errors[ $code ][] = $message;
	}
	public function remove( $code ) {
		unset( $this->errors[ $code ] );
	}
	public function get_error_codes() {
		return array_keys( $this->errors );
	}
	public function get_error_code() {
		return $this->get_error_codes()[0] ?? '';
	}
	public function get_error_messages( $code = '' ) {
		return $code ? $this->errors[ $code ] ?? array() : array_merge( array(), ...array_values( $this->errors ) );
	}
	public function get_error_message( $code = '' ) {
		return $this->get_error_messages( $code )[0] ?? '';
	}
	public function get_error_data( $code = '' ) {
		return null;
	}
}
class WP_Post {
	public $ID = 0;
	public $post_type = 'page';
	public $post_status = 'publish';
	public $post_content = '';
	public $post_title = '';
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }

// Hooks.
function add_action( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['kcp_actions'][ $h ][] = $c; return true; }
function add_filter( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['kcp_actions'][ $h ][] = $c; return true; }
function remove_action( $h, $c, $p = 10 ) { return true; }
function remove_filter( $h, $c, $p = 10 ) { return true; }
function has_action( $h, $c = false ) { return isset( $GLOBALS['kcp_actions'][ $h ] ); }
function do_action( $h, ...$a ) {}
function apply_filters( $h, $v, ...$a ) { return $v; }
function has_filter( $h, $cb = false ) { return ! empty( $GLOBALS['kcp_actions'][ $h ] ); }
function did_action( $h ) { return 0; }
function register_activation_hook( $f, $c ) {}
function register_deactivation_hook( $f, $c ) {}
function add_shortcode( $t, $c ) { $GLOBALS['kcp_shortcodes'][ $t ] = $c; }
function do_shortcode( $c ) { return $c; }
function has_shortcode( $c, $t ) { return str_contains( (string) $c, '[' . $t ); }

// i18n.
function __( $t, $d = null ) { return $t; }
function _e( $t, $d = null ) { echo $t; }
function _x( $t, $c, $d = null ) { return $t; }
function _n( $s, $p, $n, $d = null ) { return 1 === $n ? $s : $p; }
function esc_html__( $t, $d = null ) { return $t; }
function esc_attr__( $t, $d = null ) { return $t; }
function esc_html_e( $t, $d = null ) { echo $t; }
function esc_attr_e( $t, $d = null ) { echo $t; }
function esc_html_x( $t, $c, $d = null ) { return $t; }
function load_plugin_textdomain( ...$a ) { return true; }

// Escaping / sanitising.
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url( $t ) { return (string) $t; }
function esc_url_raw( $t ) {
	// As in WordPress: a scheme is added, spaces are encoded, and other schemes are refused.
	$t = str_replace( ' ', '%20', trim( (string) $t ) );
	if ( '' !== $t && ! str_contains( $t, ':' ) && ! str_contains( '/#?', $t[0] ) ) { $t = 'http://' . $t; }
	return preg_match( '/^([a-z0-9+.\-]+):/i', $t, $m ) && ! in_array( strtolower( $m[1] ), array( 'http', 'https', 'mailto', 'tel' ), true ) ? '' : $t;
}
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function esc_textarea( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function wp_kses_post( $t ) { return (string) $t; }
function wp_kses( $t, $allowed = array(), $protocols = array() ) { return strip_tags( (string) $t, array_keys( $allowed ) ); }
function wp_strip_all_tags( $t ) { return strip_tags( (string) $t ); }
function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_key( $t ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $t ) ); }
function sanitize_title( $t ) { return strtolower( preg_replace( '/[^a-z0-9\-]/i', '-', (string) $t ) ); }
function sanitize_html_class( $t ) { return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $t ); }
function sanitize_file_name( $t ) { return preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $t ); }
function sanitize_hex_color( $t ) { return '' === $t || preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', (string) $t ) ? $t : null; }
function maybe_hash_hex_color( $t ) { return sanitize_hex_color( '#' . ltrim( (string) $t, '#' ) ) ? '#' . ltrim( (string) $t, '#' ) : $t; }
function sanitize_email( $t ) { return (string) $t; }
function wp_unslash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function wc_clean( $v ) { return sanitize_text_field( $v ); }

// Options.
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['kcp_options'] ) ? $GLOBALS['kcp_options'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['kcp_options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['kcp_options'][ $k ] ); return true; }
function get_current_user_id() { return 1; }
$GLOBALS['kcp_denied_caps'] = array();
function current_user_can( $c ) { return ! in_array( $c, (array) $GLOBALS['kcp_denied_caps'], true ); }
function wp_get_current_user() { $u = new stdClass(); $u->display_name = 'Tester'; $u->user_login = 'tester'; $u->user_email = 't@example.test'; return $u; }
function is_user_logged_in() { return false; }

// Paths / URLs.
function plugin_dir_path( $f ) { return rtrim( dirname( $f ), '/' ) . '/'; }
function plugin_dir_url( $f ) { return 'https://example.test/wp-content/plugins/' . basename( dirname( $f ) ) . '/'; }
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); }
function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
function wp_normalize_path( $s ) { return str_replace( '\\', '/', (string) $s ); }
function get_stylesheet_directory() { return '/tmp/fake-theme'; }
function get_template_directory() { return '/tmp/fake-theme'; }
function get_stylesheet_directory_uri() { return 'https://example.test/wp-content/themes/fake'; }
function get_template_directory_uri() { return 'https://example.test/wp-content/themes/fake'; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function add_query_arg( $args, $url = '' ) { return $url . '?' . http_build_query( (array) $args ); }
// Each process has its own uploads folder. A shared one keeps files of the previous run, and of a run at the same time.
function wp_get_upload_dir() { return array( 'basedir' => sys_get_temp_dir() . '/kcp-uploads-' . getmypid(), 'baseurl' => 'https://example.test/uploads', 'error' => false ); }
register_shutdown_function(
	static function () {
		$base = wp_get_upload_dir()['basedir'];
		foreach ( (array) glob( $base . '/kanzoo-commerce-pages/{*,.htaccess}', GLOB_BRACE ) as $file ) { @unlink( $file ); }
		@rmdir( $base . '/kanzoo-commerce-pages' );
		@rmdir( $base );
	}
);
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function wp_is_writable( $d ) { return is_writable( $d ); }
function wp_delete_file( $f ) { @unlink( $f ); }

// Environment.
function get_bloginfo( $k ) { return 'version' === $k ? '6.7' : 'UTF-8'; }
function get_locale() { return 'en_US'; }
function get_template() {
	return 'twentytwentyone';
}
function is_rtl() { return false; }
if ( ! function_exists( "is_admin" ) ) { function is_admin() { return true; } }
function is_multisite() { return false; }
function is_child_theme() { return false; }
function wp_doing_ajax() { return false; }
function is_feed() { return false; }
/*
 * Request predicates read from $GLOBALS['kcp_request'] so a test can describe the page it
 * is simulating. They previously returned a hard-coded false, which meant no test could
 * exercise a real front-end request at all.
 */
function kcp_request( $key, $default = false ) {
	return $GLOBALS['kcp_request'][ $key ] ?? $default;
}
function is_page( $p = '' ) { return (bool) kcp_request( 'is_page' ); }
function in_the_loop() { return (bool) kcp_request( 'in_the_loop' ); }
function is_main_query() { return (bool) kcp_request( 'is_main_query' ); }
function is_archive() { return (bool) kcp_request( 'is_archive' ); }
function is_singular( $t = '' ) { return (bool) kcp_request( 'is_singular' ); }
function is_front_page() { return (bool) kcp_request( 'is_front_page' ); }
function is_home() { return (bool) kcp_request( 'is_home' ); }
function get_queried_object_id() { return 0; }
function wp_create_nonce( $a ) { return 'nonce'; }
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function flush_rewrite_rules( $h = true ) {}
function nocache_headers() {}
function wp_get_theme( $s = null ) {
	return new class {
		public function get( $k ) { return 'Name' === $k ? 'Fake Theme' : '1.0.0'; }
		public function parent() { return false; }
	};
}
function get_avatar( ...$a ) { return ''; }
function date_i18n( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function wp_date( $f, $t = null, $z = null ) { return gmdate( $f, $t ?? time() ); }

// Posts.
/** Post meta registry, so a test can describe a page built with Elementor or another builder. */
function kcp_set_stub_meta( $post_id, $key, $value ) {
	$GLOBALS['kcp_stub_meta'][ (int) $post_id ][ $key ] = $value;
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	$all = $GLOBALS['kcp_stub_meta'][ (int) $post_id ] ?? array();
	if ( '' === $key ) { return $all; }
	$value = $all[ $key ] ?? '';
	return $single ? $value : ( '' === $value ? array() : array( $value ) );
}
function kcp_register_stub_attachment( $id, $title = 'Sample image' ) {
	$GLOBALS['kcp_stub_pages'][ (int) $id ] = array( 'title' => $title, 'status' => 'inherit', 'type' => 'attachment' );
}
function kcp_register_stub_page( $id, $title = 'Sample page', $status = 'publish' ) {
	$GLOBALS['kcp_stub_pages'][ (int) $id ] = array( 'title' => $title, 'status' => $status );
}
function get_post( $id = null ) {
	$pages = $GLOBALS['kcp_stub_pages'] ?? array();
	// With no id, return the post currently being rendered, the way WordPress does.
	$id    = (int) ( $id ?? ( $GLOBALS['kcp_current_post'] ?? 0 ) );
	if ( 0 === $id ) { $id = (int) ( $GLOBALS['kcp_current_post'] ?? 0 ); }
	if ( ! isset( $pages[ $id ] ) ) { return null; }
	$post               = new WP_Post();
	$post->ID           = $id;
	$post->post_title   = $pages[ $id ]['title'];
	$post->post_status  = $pages[ $id ]['status'];
	$post->post_type    = $pages[ $id ]['type'] ?? 'page';
	$post->post_content = $pages[ $id ]['content'] ?? '';
	return $post;
}
function get_permalink( $id = 0 ) {
	$post = get_post( $id );
	return $post ? home_url( '/page-' . (int) $id . '/' ) : false;
}
function wp_dropdown_pages( $args = array() ) {
	/*
	 * Mirrors WordPress: `echo` defaults to 1, and — importantly — the whole <select> is
	 * omitted when there are no pages to list. A caller that assumes markup always comes
	 * back renders an empty setting.
	 */
	$args  = is_array( $args ) ? $args : array();
	$args += array( 'echo' => 1 );
	$name  = $args['name'] ?? 'page_id';
	$pages = $GLOBALS['kcp_stub_pages'] ?? array();
	$out   = '';

	if ( ! empty( $pages ) ) {
		$out  = '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $args['id'] ?? $name ) . '">';
		if ( isset( $args['show_option_none'] ) ) {
			$out .= '<option value="' . esc_attr( (string) ( $args['option_none_value'] ?? '0' ) ) . '">' . esc_html( $args['show_option_none'] ) . '</option>';
		}
		foreach ( $pages as $id => $page ) {
			$selected = ( (int) ( $args['selected'] ?? 0 ) === (int) $id ) ? ' selected' : '';
			$out     .= '<option value="' . (int) $id . '"' . $selected . '>' . esc_html( $page['title'] ) . '</option>';
		}
		$out .= '</select>';
	}

	if ( $args['echo'] ) { echo $out; }
	return $out;
}
function get_post_type( $id ) {
	$p = $GLOBALS['kcp_stub_pages'][ (int) $id ] ?? null;
	return $p ? ( $p['type'] ?? 'page' ) : false;
}
function get_posts( $a = array() ) { return array(); }
function get_pages( $a = array() ) { return array_map( 'get_post', array_keys( $GLOBALS['kcp_stub_pages'] ?? array() ) ); }
function get_page_by_path( $p ) { return null; }
function get_the_title( $id ) {
	$id = $id instanceof WP_Post ? $id->ID : (int) $id;

	return $GLOBALS['kcp_stub_pages'][ $id ]['title'] ?? 'Page ' . $id;
}
function get_edit_post_link( $id ) { return admin_url( 'post.php?post=' . $id ); }
function wp_insert_post( $a, $e = false ) { return 101; }
function wp_update_post( $a ) { return 101; }
function update_post_meta( $id, $k, $v ) { return true; }
function delete_post_meta_by_key( $k ) { return true; }
function has_block( $b, $p = null ) { return false; }
function get_sites( $a = array() ) { return array(); }
function switch_to_blog( $id ) {}
function restore_current_blog() {}

// Filesystem.
function WP_Filesystem() {
	global $wp_filesystem;
	$wp_filesystem = new class {
		public function put_contents( $f, $c, $m = false ) { return false !== file_put_contents( $f, $c ); }
		public function get_contents( $f ) { return file_get_contents( $f ); }
		public function delete( $f ) { return @unlink( $f ); }
	};
	return true;
}

// WooCommerce surface used at load time.
function wc_get_logger() {
	return new class {
		public function warning( $m, $c = array() ) {}
		public function error( $m, $c = array() ) {}
	};
}
function wc_get_page_permalink( $p ) { return home_url( '/shop/' ); }
function wc_coupons_enabled() { return true; }
function wc_get_account_menu_items() { return array( 'dashboard' => 'Dashboard', 'orders' => 'Orders' ); }
function wc_get_order_statuses() { return array( 'wc-pending' => 'Pending', 'wc-completed' => 'Completed' ); }
function get_woocommerce_currency() { return 'USD'; }
function get_woocommerce_currency_symbol() { return '$'; }


require_once __DIR__ . '/wordpress-more.php';
