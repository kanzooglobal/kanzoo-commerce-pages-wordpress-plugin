<?php
/**
 * Puts the Kanzoo shortcode in pages of every kind, and takes it out again.
 *
 * Run by tests/e2e/run.mjs with "wp eval-file" in a test shop. Prints a line of JSON.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

use Kanzoo\CommercePages\Page_Manager;
use Kanzoo\CommercePages\System_Status;

$sc    = static fn( $x ) => "<!-- wp:shortcode -->\n$x\n<!-- /wp:shortcode -->";
$inner = '<div class="wp-block-woocommerce-checkout"><!-- wp:woocommerce/checkout-fields-block --><div></div><!-- /wp:woocommerce/checkout-fields-block --></div>';
$admin = get_user_by( 'login', 'admin' )->ID;
$got   = array();

/*
 * Name => context, content, content with ours, content after going back (the first one when null),
 * post meta, whether the owner is told to do it in the page builder.
 */
$pages = array(
	'WooCommerce block'            => array( 'checkout', "<p>Hi</p>\n<!-- wp:woocommerce/checkout -->\n$inner\n<!-- /wp:woocommerce/checkout -->\n<p>Bye</p>", "<p>Hi</p>\n" . $sc( '[kanzoo_checkout]' ) . "\n<p>Bye</p>" ),
	'block with settings'          => array( 'cart', '<!-- wp:woocommerce/cart {"align":"wide","className":"a\u002d\u002db"} --><div><!-- wp:woocommerce/filled-cart-block --><!-- /wp:woocommerce/filled-cart-block --></div><!-- /wp:woocommerce/cart --><!-- wp:woocommerce/mini-cart /-->', $sc( '[kanzoo_cart]' ) . '<!-- wp:woocommerce/mini-cart /-->' ),
	'classic shortcode block'      => array( 'checkout', '<!-- wp:woocommerce/classic-shortcode {"shortcode":"checkout"} /-->', $sc( '[kanzoo_checkout]' ) ),
	'shortcode'                    => array( 'checkout', $sc( '[woocommerce_checkout]' ), $sc( '[kanzoo_checkout]' ) ),
	'shortcode shown as text'      => array( 'myaccount', "Text [woocommerce_my_account order_count=\"5\"] and [[woocommerce_my_account]]", 'Text [kanzoo_my_account] and [[woocommerce_my_account]]' ),
	'shortcodes of a page builder' => array( 'cart', '[vc_row][vc_column_text css="\2014"][woocommerce_cart][/vc_column_text][/vc_row]', '[vc_row][vc_column_text css="\2014"][kanzoo_cart][/vc_column_text][/vc_row]' ),
	'nothing of WooCommerce'       => array( 'checkout', '<!-- wp:acme/box {"text":"\u002d a","re":"\\\\d+"} --><p>C:\shop</p><!-- /wp:acme/box -->', '<!-- wp:acme/box {"text":"\u002d a","re":"\\\\d+"} --><p>C:\shop</p><!-- /wp:acme/box -->' . "\n\n" . $sc( '[kanzoo_checkout]' ), false ),
	'empty page'                   => array( 'tracking', '', $sc( '[kanzoo_order_tracking]' ), false ),
	'classic cart block'           => array( 'cart', '<p>A</p><!-- wp:woocommerce/classic-shortcode /--><p>B</p>', '<p>A</p>' . $sc( '[kanzoo_cart]' ) . '<p>B</p>' ),
	'classic cart block, wide'     => array( 'cart', '<!-- wp:woocommerce/classic-shortcode {"align":"full"} /-->', $sc( '[kanzoo_cart]' ) ),
	'classic checkout as cart'     => array( 'cart', '<!-- wp:woocommerce/classic-shortcode {"shortcode":"checkout"} /-->', '<!-- wp:woocommerce/classic-shortcode {"shortcode":"checkout"} /-->' . "\n\n" . $sc( '[kanzoo_cart]' ), false ),
	'classic cart as checkout'     => array( 'checkout', '<!-- wp:woocommerce/classic-shortcode /-->', '<!-- wp:woocommerce/classic-shortcode /-->' . "\n\n" . $sc( '[kanzoo_checkout]' ), false ),
	'ours already'                 => array( 'checkout', '[kanzoo_checkout layout="single"] [woocommerce_checkout]', '[kanzoo_checkout layout="single"] [woocommerce_checkout]' ),
	'one for members'              => array( 'checkout', '[members]' . $sc( '[kanzoo_checkout]' ) . '[/members][guests][woocommerce_checkout][/guests]', '[members]' . $sc( '[kanzoo_checkout]' ) . '[/members][guests][woocommerce_checkout][/guests]' ),
	// 1.4.0 put the shortcode below WooCommerce's version: customers saw two.
	'both, from 1.4.0'             => array( 'checkout', "<p>Hi</p>\n<!-- wp:woocommerce/checkout -->\n$inner\n<!-- /wp:woocommerce/checkout -->\n<p>Bye</p>\n\n" . $sc( '[kanzoo_checkout]' ), "<p>Hi</p>\n" . $sc( '[kanzoo_checkout]' ) . "\n<p>Bye</p>", "<p>Hi</p>\n<!-- wp:woocommerce/checkout -->\n$inner\n<!-- /wp:woocommerce/checkout -->\n<p>Bye</p>" ),
	'both, ours with a layout'     => array( 'checkout', $sc( '[woocommerce_checkout]' ) . "\n\n" . $sc( '[kanzoo_checkout layout="single"]' ), $sc( '[kanzoo_checkout layout="single"]' ), $sc( '[woocommerce_checkout]' ) ),
	'both, in a tag'               => array( 'checkout', '<a title="[woocommerce_checkout]">A</a>' . "\n\n" . $sc( '[kanzoo_checkout]' ), '<a title="[woocommerce_checkout]">A</a>' . "\n\n" . $sc( '[kanzoo_checkout]' ) ),
	'another page of WooCommerce'  => array( 'cart', $sc( '[woocommerce_checkout]' ), $sc( '[woocommerce_checkout]' ) . "\n\n" . $sc( '[kanzoo_cart]' ), false ),
	'Elementor'                    => array( 'checkout', 'plain copy', 'plain copy', null, array( '_elementor_data' => '[{"settings":{"shortcode":"[woocommerce_checkout]"}}]', '_elementor_edit_mode' => 'builder' ), true ),
	'Elementor with ours'          => array( 'checkout', '', '', null, array( '_elementor_data' => '[{"settings":{"shortcode":"[kanzoo_checkout]"}}]', '_elementor_edit_mode' => 'builder' ), false ),
	'Elementor not used any more'  => array( 'checkout', 'Now WordPress', "Now WordPress\n\n" . $sc( '[kanzoo_checkout]' ), false, array( '_elementor_data' => '[{"settings":{"shortcode":"[x]"}}]' ), false ),
	// Not a shortcode that shows something. Taken out, the text behind the tag would become a script.
	'shortcode across a tag'       => array( 'tracking', '<p><a href="#" title="[woocommerce_order_tracking ">x]" autofocus tabindex=1 onfocus=alert(1) data-y=<b>Hello</b></a></p>', '<p><a href="#" title="[woocommerce_order_tracking ">x]" autofocus tabindex=1 onfocus=alert(1) data-y=<b>Hello</b></a></p>' . "\n\n" . $sc( '[kanzoo_order_tracking]' ), false ),
	'shortcode in a tag'           => array( 'cart', '<a title="[woocommerce_cart]" href="#">Cart</a>[woocommerce_cart]', '<a title="[woocommerce_cart]" href="#">Cart</a>[kanzoo_cart]' ),
	'block without its end'        => array( 'cart', '<!-- wp:woocommerce/cart --><p>Open</p><!-- wp:woocommerce/cart /-->', '<!-- wp:woocommerce/cart --><p>Open</p>' . $sc( '[kanzoo_cart]' ) ),
	'map, video and script'        => array( 'cart', '<!-- wp:html --><style>.a > .b{color:red}</style><iframe src="https://example.com/map"></iframe><script>if ( 1 && 2 ) {}</script><!-- /wp:html --><!-- wp:woocommerce/cart --><p>Free delivery</p><!-- /wp:woocommerce/cart -->', '<!-- wp:html --><style>.a > .b{color:red}</style><iframe src="https://example.com/map"></iframe><script>if ( 1 && 2 ) {}</script><!-- /wp:html -->' . $sc( '[kanzoo_cart]' ) ),
);

$options = array( 'kcp_pages', 'kcp_page_mode', 'kcp_pages_assigned', 'kcp_original_pages', 'kcp_left_pages', 'kcp_content_paused', 'kcp_activation_redirect', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' );
$kept    = array_map( static fn( $name ) => get_option( $name, null ), array_combine( $options, $options ) );
$made    = array();

// WordPress 6.3 remembers an option that was autoloaded, saved as not autoloaded and deleted, until
// the end of the request. The plugin saves all of these as not autoloaded.
$forget = static function () use ( $options ): void {
	foreach ( preg_grep( '/^kcp_/', $options ) as $name ) {
		delete_option( $name );
	}
	wp_cache_flush();
};
$forget();

// The shop has pages of its own. Nothing here may find them, and none of them is deleted at the end.
$there = get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ), 'numberposts' => -1, 'fields' => 'ids' ) );
add_action( 'pre_get_posts', static fn( $query ) => $query->set( 'post__not_in', $there ) );

$make = static function ( string $content, array $meta = array() ) use ( &$made, $admin ): int {
	wp_set_current_user( $admin );
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E page', 'post_content' => wp_slash( $content ) ) );
	foreach ( $meta as $name => $value ) { update_post_meta( $id, $name, wp_slash( $value ) ); }
	return $made[] = $id;
};
$read = static function ( int $id ): string {
	clean_post_cache( $id );
	return get_post( $id )->post_content;
};
$say = static function ( string $what, $seen, $want ) use ( &$got ): void {
	$got[] = array( $what, $seen, $want );
};

$manager = wp_insert_user( array( 'user_login' => 'e2e-manager', 'user_pass' => wp_generate_password(), 'role' => 'shop_manager' ) );
$clerk   = wp_insert_user( array( 'user_login' => 'e2e-clerk', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
( new WP_User( $clerk ) )->add_cap( 'manage_woocommerce' );

try {
	Page_Manager::set_mode( 'assign' );

	foreach ( $pages as $name => $page ) {
		// By somebody who may not write scripts: nothing else on the page may suffer from that.
		$id = $make( $page[1], $page[4] ?? array() );
		wp_set_current_user( $manager );
		kses_init();
		Page_Manager::adopt_page( $page[0], $id );
		$say( "$name: ours", $read( $id ), $page[2] );
		$say( "$name: told to use the page builder", Page_Manager::needs_shortcode( $id, $page[0] ), $page[5] ?? false );
		Page_Manager::adopt_page( $page[0], $id );
		$say( "$name: once is enough", $read( $id ), $page[2] );
		Page_Manager::put_back_contents();
		$say( "$name: back", $read( $id ), false === ( $page[3] ?? null ) ? $page[2] : ( $page[3] ?? $page[1] ) );
		$say( "$name: nothing left behind", get_post_meta( $id, Page_Manager::META_BEFORE, true ), '' );
	}

	$say( 'the filters of WordPress are on again', false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' ), true );

	// Edited in the meantime.
	$id = $make( $pages['WooCommerce block'][1] );
	Page_Manager::adopt_page( 'checkout', $id );
	wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( "<p>New</p>\n<!-- wp:shortcode -->\n[kanzoo_checkout layout=\"single\"]\n<!-- /wp:shortcode -->" ) ) );
	Page_Manager::put_back_contents();
	$say( 'edited since: the changes stay', $read( $id ), "<p>New</p>\n<!-- wp:woocommerce/checkout -->\n$inner\n<!-- /wp:woocommerce/checkout -->" );

	// What was there goes back only where our shortcode stands as text.
	$id = $make( '<p>[woocommerce_checkout " onmouseover=alert(2) x="]</p>' );
	Page_Manager::adopt_page( 'checkout', $id );
	wp_update_post( array( 'ID' => $id, 'post_content' => '<p><a href="#" title="[kanzoo_checkout]">Hello</a></p>' ) );
	Page_Manager::put_back_contents();
	$say( 'edited since, with the shortcode in a tag', $read( $id ), '<p><a href="#" title="[kanzoo_checkout]">Hello</a></p>' );

	// The template belongs to a theme the shop had before.
	$id = $make( $pages['WooCommerce block'][1], array( '_wp_page_template' => 'template-of-another-theme.php' ) );
	Page_Manager::adopt_page( 'checkout', $id );
	$say( 'unknown template: ours', $read( $id ), $pages['WooCommerce block'][2] );
	Page_Manager::put_back_contents();
	$say( 'unknown template: back', array( $read( $id ), get_post_meta( $id, '_wp_page_template', true ) ), array( $pages['WooCommerce block'][1], 'template-of-another-theme.php' ) );

	$id = $make( $sc( '[woocommerce_cart]' ) . 'x' );
	Page_Manager::adopt_page( 'cart', $id );
	wp_update_post( array( 'ID' => $id, 'post_content' => 'y ' . $sc( '[kanzoo_cart]' ) ) );
	Page_Manager::put_back_contents();
	$say( 'edited since, with a shortcode', $read( $id ), 'y ' . $sc( '[woocommerce_cart]' ) );

	$id = $make( $sc( '[woocommerce_cart]' ) );
	Page_Manager::adopt_page( 'cart', $id );
	wp_update_post( array( 'ID' => $id, 'post_content' => 'The owner took it off' ) );
	Page_Manager::put_back_contents();
	$say( 'taken off since', $read( $id ), 'The owner took it off' );

	// Not allowed to edit pages in WordPress.
	$id = $make( $pages['WooCommerce block'][1] );
	wp_set_current_user( $clerk );
	$say( 'without the right to edit: refused', is_wp_error( Page_Manager::adopt_page( 'checkout', $id ) ), true );
	$say( 'and not changed', $read( $id ), $pages['WooCommerce block'][1] );
	$flag = get_option( 'kcp_pages_assigned' );
	Page_Manager::set_pages( array( 'checkout' => $id ) );
	delete_option( 'kcp_pages_assigned' );
	Page_Manager::assign_to_woocommerce();
	$say( 'nor called in use', array( get_option( 'kcp_pages_assigned' ), Kanzoo\CommercePages\Admin\Tools::after_assigning( Page_Manager::pages(), 'pages_assigned' ) ), array( false, 'pages_refused' ) );
	false === $flag || update_option( 'kcp_pages_assigned', $flag );
	Page_Manager::ensure_shortcode( $id, 'checkout' );
	$say( 'nor by the button under Tools', $read( $id ), $pages['WooCommerce block'][1] );

	// "Without a shortcode" promises that the pages stay as they are.
	wp_set_current_user( $admin );
	Page_Manager::set_mode( 'content' );
	Page_Manager::adopt_page( 'checkout', $id );
	Page_Manager::regenerate_missing();
	Page_Manager::assign_to_woocommerce();
	$say( 'without a shortcode: not changed', $read( $id ), $pages['WooCommerce block'][1] );
	Page_Manager::set_mode( 'assign' );

	// The page that the shop used before is the one that got the shortcode.
	update_option( 'woocommerce_cart_page_id', 0 );
	update_option( 'woocommerce_myaccount_page_id', 0 );
	update_option( 'woocommerce_checkout_page_id', $id );
	delete_option( 'kcp_original_pages' );
	Page_Manager::adopt_page( 'checkout', $id );
	Page_Manager::set_pages( array( 'checkout' => $id ) );
	Page_Manager::assign_to_woocommerce();
	$say( 'the same page: ours', $read( $id ), $pages['WooCommerce block'][2] );
	Page_Manager::restore_original_pages();
	$say( 'the same page: going back', array( $read( $id ), (int) get_option( 'woocommerce_checkout_page_id' ) ), array( $pages['WooCommerce block'][1], $id ) );
	$healthy = static fn(): array => array_map( static fn( $row ) => (bool) preg_match( '/does not use the Kanzoo pages|no longer contains/', $row, $found ) ? $found[0] : '', System_Status::warnings()['rows'] );
	$others  = Page_Manager::pages();
	Page_Manager::set_pages( array( 'checkout' => $id ) );
	$say( 'the same page: the dashboard says so', array( Page_Manager::is_assigned(), array_values( array_filter( $healthy() ) ) ), array( false, array( 'does not use the Kanzoo pages' ) ) );
	Page_Manager::set_pages( array( 'tracking' => $make( '', array( '_elementor_data' => '[{"settings":{"shortcode":"[kanzoo_order_tracking]"}}]', '_elementor_edit_mode' => 'builder' ) ) ) );
	$say( 'a page made with Elementor: not called empty', count( preg_grep( '/no longer contains|does not contain/', System_Status::warnings()['rows'] ) ), 0 );
	Page_Manager::set_pages( $others );
	Page_Manager::regenerate_missing();
	$say( 'the same page: Regenerate missing pages does not switch the shop', $read( $id ), $pages['WooCommerce block'][1] );
	Page_Manager::assign_to_woocommerce();
	$say( 'the same page: and ours again', $read( $id ), $pages['WooCommerce block'][2] );
	$say( 'the same page: and the dashboard is content', array( Page_Manager::is_assigned(), array_values( array_filter( $healthy() ) ) ), array( true, array() ) );
	$noted = Page_Manager::original_pages();
	Page_Manager::assign_to_woocommerce();
	Page_Manager::regenerate_missing();
	$say( 'the same page: saving twice does not change what was noted', Page_Manager::original_pages(), $noted );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$say( 'the same page: switching the plugin off', $read( $id ), $pages['WooCommerce block'][1] );
	Kanzoo\CommercePages\Activator::activate();
	$say( 'the same page: switching it on', array( $read( $id ), Page_Manager::is_assigned(), get_option( 'kcp_pages_assigned' ) ), array( $pages['WooCommerce block'][2], true, 'yes' ) );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$say( 'the same page: and off again', $read( $id ), $pages['WooCommerce block'][1] );

	// Pages of our own, with the earlier ones kept, in the trash, or never there.
	$earlier = $make( $sc( '[woocommerce_cart]' ) );
	$trashed = $make( $sc( '[woocommerce_checkout]' ) );
	$ours    = array(
		'cart'      => $make( $sc( '[kanzoo_cart]' ) ),
		'checkout'  => $make( '<p>Hello</p>' . $sc( '[kanzoo_checkout layout="single"]' ) ),
		'myaccount' => $make( $sc( '[kanzoo_my_account]' ) ),
	);
	$used    = static fn(): array => array_map( static fn( $name ) => (int) get_option( "woocommerce_{$name}_page_id", 0 ), array( 'cart', 'checkout', 'myaccount' ) );
	$start   = static function () use ( $earlier, $trashed, $ours ): void {
		delete_option( 'kcp_original_pages' );
		update_option( 'woocommerce_cart_page_id', $earlier );
		update_option( 'woocommerce_checkout_page_id', $trashed );
		update_option( 'woocommerce_myaccount_page_id', 0 );
		Page_Manager::set_pages( $ours );
		Page_Manager::assign_to_woocommerce();
	};
	$start();
	wp_trash_post( $trashed );
	$say( 'our own pages: in use', $used(), array_values( $ours ) );
	Page_Manager::restore_original_pages();
	$say( 'going back only where there is a page to go to', $used(), array( $earlier, $ours['checkout'], $ours['myaccount'] ) );

	Page_Manager::assign_to_woocommerce();
	wp_update_post( array( 'ID' => $earlier, 'post_status' => 'draft' ) );
	Page_Manager::restore_original_pages();
	$say( 'not back to a page that customers cannot open', $used()[0], $ours['cart'] );
	wp_update_post( array( 'ID' => $earlier, 'post_status' => 'publish' ) );

	Page_Manager::assign_to_woocommerce();
	Kanzoo\CommercePages\Deactivator::deactivate();
	$say( 'switched off: nobody is left without a checkout', array( $used(), $read( $ours['checkout'] ), $read( $ours['myaccount'] ) ), array( array( $earlier, $ours['checkout'], $ours['myaccount'] ), '<p>Hello</p>' . $sc( '[woocommerce_checkout]' ), $sc( '[woocommerce_my_account]' ) ) );
	// Menus and emails still lead to it.
	$say( 'and the page that is not in use works as well', $read( $ours['cart'] ), $sc( '[woocommerce_cart]' ) );
	Kanzoo\CommercePages\Activator::activate();
	$say( 'switched on again: the shop uses our pages', $used(), array_values( $ours ) );
	$say( 'switched on again: as it was', array( $read( $ours['cart'] ), $read( $ours['checkout'] ), $read( $ours['myaccount'] ), get_post_meta( $ours['cart'], Page_Manager::META_LENT, true ), get_post_meta( $ours['checkout'], Page_Manager::META_LENT, true ) ), array( $sc( '[kanzoo_cart]' ), '<p>Hello</p>' . $sc( '[kanzoo_checkout layout="single"]' ), $sc( '[kanzoo_my_account]' ), '', '' ) );

	Kanzoo\CommercePages\Deactivator::deactivate();
	wp_update_post( array( 'ID' => $ours['checkout'], 'post_content' => '[woocommerce_checkout] and more' ) );
	Kanzoo\CommercePages\Activator::activate();
	$say( 'edited while it was off: the change stays, the shortcode is ours again', $read( $ours['checkout'] ), '[kanzoo_checkout layout="single"] and more' );
	Kanzoo\CommercePages\Deactivator::deactivate();
	wp_update_post( array( 'ID' => $ours['checkout'], 'post_content' => 'Read [[woocommerce_checkout]] first' ) );
	Kanzoo\CommercePages\Activator::activate();
	$say( 'taken off while it was off: stays off', $read( $ours['checkout'] ), 'Read [[woocommerce_checkout]] first' );
	wp_update_post( array( 'ID' => $ours['checkout'], 'post_content' => '[kanzoo_checkout layout="single"] and more' ) );

	// One page for two.
	$two = array( $sc( '[kanzoo_my_account]' ) . 'x' . $sc( '[kanzoo_order_tracking]' ), 'a' . $sc( '[kanzoo_cart]' ) . 'b' . $sc( '[kanzoo_checkout]' ) );
	$ids = array_map( $make, $two );
	$was = Page_Manager::pages();
	Page_Manager::set_pages( array( 'cart' => $ids[1], 'checkout' => $ids[1], 'myaccount' => $ids[0], 'tracking' => $ids[0] ) );
	Page_Manager::assign_to_woocommerce();
	Kanzoo\CommercePages\Deactivator::deactivate();
	$say( 'one page for two: both work while it is off', array( $read( $ids[0] ), $read( $ids[1] ) ), array( $sc( '[woocommerce_my_account]' ) . 'x' . $sc( '[woocommerce_order_tracking]' ), 'a' . $sc( '[woocommerce_cart]' ) . 'b' . $sc( '[woocommerce_checkout]' ) ) );
	Kanzoo\CommercePages\Activator::activate();
	$say( 'one page for two: both are ours again', array( $read( $ids[0] ), $read( $ids[1] ), $used() ), array( $two[0], $two[1], array( $ids[1], $ids[1], $ids[0] ) ) );
	Page_Manager::set_pages( $was );
	array_map( static fn( $id ) => wp_delete_post( $id, true ), $ids );
	$start();
	Kanzoo\CommercePages\Deactivator::deactivate();
	update_option( 'woocommerce_cart_page_id', $trashed );
	Kanzoo\CommercePages\Activator::activate();
	$say( 'another page chosen while it was off: stays', $used()[0], $trashed );
	update_option( 'woocommerce_cart_page_id', $ours['cart'] );
	wp_update_post( array( 'ID' => $ours['checkout'], 'post_content' => '[kanzoo_checkout]' ) );

	// Another checkout was chosen in WooCommerce since the first note.
	$start();
	$other = $make( $sc( '[woocommerce_checkout]' ) );
	Page_Manager::restore_original_pages();
	update_option( 'woocommerce_checkout_page_id', $other );
	Page_Manager::assign_to_woocommerce();
	$say( 'the page in use just before is noted', Page_Manager::original_pages()['checkout'], $other );
	Page_Manager::restore_original_pages();
	$say( 'and is the one to go back to', $used()[1], $other );

	// The shop took the Kanzoo cart out of use by itself.
	Page_Manager::assign_to_woocommerce();
	$own = $make( $sc( '[woocommerce_cart]' ) );
	update_option( 'woocommerce_cart_page_id', $own );
	Page_Manager::restore_original_pages();
	$say( 'a page that the shop chose itself stays', $used()[0], $own );

	// Customers cannot open a draft.
	$shop = (int) get_option( 'woocommerce_checkout_page_id' );
	$id   = $make( $sc( '[kanzoo_checkout]' ) );
	wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
	Page_Manager::adopt_page( 'checkout', $id );
	Page_Manager::assign_to_woocommerce();
	$say( 'a draft does not become the checkout', (int) get_option( 'woocommerce_checkout_page_id' ), $shop );

	// Another page of the shop, with the first one noted.
	$first = $make( $sc( '[woocommerce_checkout]' ) );
	$mine  = $make( '<p>Mine</p>' . $sc( '[woocommerce_checkout]' ) );
	delete_option( 'kcp_original_pages' );
	Page_Manager::set_pages( array() );
	update_option( 'woocommerce_checkout_page_id', $first );

	foreach ( array( 1, 2 ) as $time ) {
		Page_Manager::adopt_page( 'checkout', $mine );
		Page_Manager::assign_to_woocommerce();
		$say( "saved $time times: the page before Kanzoo is noted", Page_Manager::original_pages()['checkout'], $first );
	}

	Page_Manager::restore_original_pages();
	$say( 'and the shop goes back to it', $used()[1], $first );

	// "Create a new page" is a new page, not one of the owner that customers see.
	foreach ( $made as $id ) {
		delete_post_meta( $id, Page_Manager::META_KEY );
	}

	Page_Manager::set_pages( array( 'checkout' => $first ) );
	$new = Page_Manager::create_page( 'checkout' );
	$say( 'a new page is a new one', array( $new !== $first, $read( $first ), $read( $new ) ), array( true, $sc( '[woocommerce_checkout]' ), $sc( '[kanzoo_checkout]' ) ) );
	$say( 'and is not made twice', Page_Manager::create_page( 'checkout' ), $new );

	// The page in use is in the trash.
	Page_Manager::set_pages( array( 'checkout' => $new ) );
	Page_Manager::assign_to_woocommerce();
	wp_trash_post( $new );
	Page_Manager::regenerate_missing();
	$again = Page_Manager::page_id( 'checkout' );
	$say( 'regenerated: customers get the new page', array( $used()[1] === $again, get_post_status( $again ), Kanzoo\CommercePages\Assets::has_kanzoo_shortcode( $again, 'kanzoo_checkout' ) ), array( true, 'publish', true ) );

	// A shop with the shortcodes in pages of a page builder, that chose nothing here.
	$builder = static fn( string $shortcode ): int => $make( '', array( '_elementor_data' => '[{"settings":{"shortcode":"' . $shortcode . '"}}]', '_elementor_edit_mode' => 'builder' ) );
	$mine    = $builder( '[kanzoo_checkout]' );
	delete_option( 'kcp_original_pages' );
	delete_option( 'kcp_pages_assigned' );
	Page_Manager::set_pages( array() );
	update_option( 'woocommerce_cart_page_id', 0 );
	update_option( 'woocommerce_myaccount_page_id', 0 );
	update_option( 'woocommerce_checkout_page_id', $first );
	Page_Manager::snapshot_original_pages();
	update_option( 'woocommerce_checkout_page_id', $mine );
	$say( 'pages of a page builder: they count', array( Page_Manager::chosen_page( 'checkout' ), Page_Manager::shop_shows_kanzoo(), count( preg_grep( '/does not use the Kanzoo pages/', System_Status::warnings()['rows'] ) ) ), array( $mine, true, 0 ) );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$say( 'pages of a page builder: a checkout while the plugin is off', $used()[1], $first );
	Kanzoo\CommercePages\Activator::activate();
	$say( 'pages of a page builder: back in use', array( $used()[1], get_option( 'kcp_pages_assigned' ) ), array( $mine, false ) );
	Page_Manager::adopt_page( 'checkout', $again );
	Page_Manager::assign_to_woocommerce();
	Page_Manager::restore_original_pages();
	$say( 'pages of a page builder: going back leads to the checkout of WooCommerce', $used()[1], $first );
	Kanzoo\CommercePages\Deactivator::deactivate();
	Kanzoo\CommercePages\Activator::activate();
	$say( 'pages of a page builder: switching off and on changes nothing then', $used()[1], $first );

	// Nobody noted a page with the checkout of WooCommerce.
	delete_option( 'kcp_original_pages' );
	update_option( 'woocommerce_checkout_page_id', $mine );
	Page_Manager::adopt_page( 'checkout', $again );
	Page_Manager::assign_to_woocommerce();
	Page_Manager::restore_original_pages();
	$say( 'pages of a page builder: going back to the page before, when there is no other', $used()[1], $mine );

	// Without the shortcode there would be no checkout at all.
	Page_Manager::adopt_page( 'checkout', $builder( '[contact-form]' ) );
	Page_Manager::assign_to_woocommerce();
	$say( 'a page without the shortcode does not become the checkout', $used()[1], $mine );
	delete_option( 'kcp_original_pages' );
	$say( 'and the owner hears why', Kanzoo\CommercePages\Admin\Tools::after_assigning( Page_Manager::pages(), 'pages_saved' ), 'pages_unfinished' );

	// Going back without shortcodes: customers see WooCommerce's version until the shop is switched again.
	update_option( 'woocommerce_checkout_page_id', $first );
	Page_Manager::set_mode( 'content' );
	Page_Manager::set_pages( array( 'checkout' => $first ) );
	$seen = array( Page_Manager::shows_kanzoo( $first, 'checkout' ) );
	Page_Manager::restore_original_pages();
	$seen[] = Page_Manager::shows_kanzoo( $first, 'checkout' );
	$say( 'without a shortcode: a page of a page builder needs it too', array( Page_Manager::shows_kanzoo( $made[ array_key_last( $made ) ], 'checkout' ), Page_Manager::needs_shortcode( $made[ array_key_last( $made ) ], 'checkout' ) ), array( false, true ) );
	Page_Manager::assign_to_woocommerce();
	$seen[] = Page_Manager::shows_kanzoo( $first, 'checkout' );
	$say( 'without a shortcode: going back, and again', array( $seen, $read( $first ) ), array( array( true, false, true ), $sc( '[woocommerce_checkout]' ) ) );
	Page_Manager::set_mode( 'assign' );

	// Switched off with both versions on the page: one is enough.
	$both = $make( $pages['both, from 1.4.0'][1] );
	update_option( 'woocommerce_checkout_page_id', $both );
	delete_option( 'kcp_original_pages' );
	$say( 'both: the dashboard says so', count( preg_grep( '/two versions/', System_Status::warnings()['rows'] ) ), 1 );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$say( 'both: one while the plugin is off', trim( $read( $both ) ), $pages['both, from 1.4.0'][3] );
	Kanzoo\CommercePages\Activator::activate();
	$say( 'both: and as it was', $read( $both ), $pages['both, from 1.4.0'][1] );

	// The forms of the Pages screen, as an owner sends them.
	add_filter( 'wp_redirect', static function ( $url ) { throw new RuntimeException( (string) $url ); }, 1 );
	$press = static function ( string $button, array $fields = array() ): string {
		$tools    = new Kanzoo\CommercePages\Admin\Tools();
		$_POST    = wp_slash( $fields );
		$_REQUEST = $_POST + array( '_wpnonce' => wp_create_nonce( "kcp_$button" ) );
		try {
			$tools->$button();
		} catch ( RuntimeException $sent ) {
			parse_str( (string) wp_parse_url( $sent->getMessage(), PHP_URL_QUERY ), $to );
		}
		$_POST = $_REQUEST = array();
		return $to['kcp_message'] ?? '';
	};
	$save  = static fn( array $choice, bool $use, string $mode = 'assign' ): string => $press( 'save_pages', array( 'kcp_mode' => $mode ) + array_combine( array_map( static fn( $key ) => "kcp_page_$key", array_keys( $choice ) ), $choice ) + ( $use ? array( 'kcp_assign_now' => '1' ) : array() ) );
	$three = array( 'cart', 'checkout', 'myaccount' );
	$fresh = static function () use ( $make, $sc, $three, $forget ): array {
		$forget();
		$shop = array();
		foreach ( $three as $context ) {
			$shop[ $context ] = $make( "<p>$context</p>" . $sc( '[' . Page_Manager::WOOCOMMERCE_SHORTCODES[ $context ] . ']' ) );
			update_option( "woocommerce_{$context}_page_id", $shop[ $context ] );
		}
		Page_Manager::snapshot_original_pages();
		return $shop;
	};
	$codes = array( 'kanzoo_cart', 'kanzoo_checkout', 'kanzoo_my_account', 'kanzoo_order_tracking' );
	// WordPress loads a plugin that is being switched on after its shortcodes could be registered.
	$on    = static function () use ( $codes ): void {
		$kept = $GLOBALS['shortcode_tags'];
		array_map( 'remove_shortcode', $codes );
		Kanzoo\CommercePages\Activator::activate();
		$GLOBALS['shortcode_tags'] = $kept;
	};

	// What the dashboard says before, during and after the setup, in a shop that has no other pages.
	$told  = static fn(): array => array_map( static fn( string $words ): int => count( preg_grep( "/$words/", System_Status::warnings()['rows'] ) ), array( 'do not see Kanzoo yet', 'does not use the Kanzoo pages' ) );
	$ids   = static fn(): array => $GLOBALS['wpdb']->get_col( "SELECT ID FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'page'" );
	$known = $ids();
	$hide  = static function ( $query ) use ( &$known ): void { $query->set( 'post__not_in', $known ); };
	add_action( 'pre_get_posts', $hide, 11 );
	$shop = $fresh();
	$seen = array( $told() );
	$save( array( 'cart' => 'create', 'checkout' => 'create', 'myaccount' => 'create', 'tracking' => 'create' ), false );
	$seen[] = $told();
	$say( 'nothing set up, then pages to look at: customers keep theirs', $used(), array_values( $shop ) );
	Page_Manager::assign_to_woocommerce();
	$seen[] = $told();
	$known  = $ids();
	$fresh();
	$make( $sc( '[kanzoo_order_tracking]' ) );
	$seen[] = $told();
	$say( 'the dashboard says that customers see no Kanzoo, but not to a shop with only our tracking page', $seen, array( array( 1, 0 ), array( 0, 1 ), array( 0, 0 ), array( 0, 0 ) ) );
	remove_action( 'pre_get_posts', $hide, 11 );

	$shop = $fresh();
	$say( 'form: new pages', $save( array( 'cart' => 'create', 'checkout' => 'create', 'myaccount' => 'create', 'tracking' => 'create' ), true ), 'pages_saved' );
	$ours = $used();
	$say( 'form: they are in use', array( array_intersect( $ours, $shop ), Page_Manager::shop_shows_kanzoo() ), array( array(), true ) );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$off = $used();
	$on();
	$say( 'form: switched off and on, the same pages', array( $off, $used(), get_option( 'kcp_pages_assigned' ) ), array( array_values( $shop ), $ours, 'yes' ) );

	// The page before this one is a Kanzoo page with a text of the owner.
	wp_update_post( array( 'ID' => $ours[1], 'post_content' => '<p>Free delivery</p>' . $sc( '[kanzoo_checkout]' ) ) );
	$other = $builder( '[kanzoo_checkout]' );
	$save( array( 'cart' => $ours[0], 'checkout' => $other, 'myaccount' => $ours[2] ), true );
	$say( 'the screen shows where going back leads to', Page_Manager::earlier_page( 'checkout' ), $shop['checkout'] );
	$say( 'to the checkout of WooCommerce, not to another one of Kanzoo', array( $press( 'restore_pages' ), $used() ), array( 'pages_restored', array_values( $shop ) ) );
	$say( 'no warning about what was done on purpose', preg_grep( '/no longer contains/', System_Status::warnings()['rows'] ), array() );

	// The owner takes our shortcode off the page in use.
	$save( array( 'checkout' => $ours[1] ), true );
	wp_update_post( array( 'ID' => $ours[1], 'post_content' => '<p>Free delivery</p>' ) );
	$press( 'restore_pages' );
	$say( 'a page without any checkout is not one to stay on', $used()[1], $shop['checkout'] );

	// A page of the owner without Kanzoo stays, whatever was noted long ago.
	$shop = $fresh();
	$own  = $make( '<p>Mine</p>' . $sc( '[woocommerce_checkout]' ) );
	update_option( 'woocommerce_checkout_page_id', $own );
	$save( array( 'cart' => 'create', 'checkout' => $own ), false );
	$press( 'restore_pages' );
	$say( 'the own page, chosen but not used', $used(), array( $shop['cart'], $own, $shop['myaccount'] ) );
	$shop = $fresh();
	update_option( 'woocommerce_checkout_page_id', $own );
	$save( array( 'cart' => $shop['cart'], 'checkout' => $own, 'myaccount' => $shop['myaccount'] ), true, 'content' );
	$seen = array( Page_Manager::shows_kanzoo( $own, 'checkout' ) );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$seen[] = $used()[1];
	$on();
	$seen[] = $used()[1];
	$press( 'restore_pages' );
	$say( 'the own page, without a shortcode', array_merge( $seen, array( $used()[1] ) ), array( true, $own, $own, $own ) );
	$shop = $fresh();
	update_option( 'woocommerce_checkout_page_id', $own );
	$save( array( 'cart' => 'create' ), true );
	$save( array( 'cart' => 'create', 'checkout' => $own ), false );
	$say( 'the own page shows WooCommerce, and the dashboard says so', array( count( preg_grep( '/own version at the moment/', System_Status::warnings()['rows'] ) ), count( preg_grep( '/no longer contains/', System_Status::warnings()['rows'] ) ) ), array( 1, 0 ) );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$off = $used()[1];
	$on();
	$say( 'the own page beside a Kanzoo cart', array( $off, $used()[1] ), array( $own, $own ) );

	// Our page took the place of the own page, which had the checkout of WooCommerce until then.
	$shop = $fresh();
	$mine = $builder( '[kanzoo_checkout]' );
	update_option( 'woocommerce_checkout_page_id', $mine );
	$save( array( 'checkout' => $shop['checkout'] ), true );
	$press( 'restore_pages' );
	$say( 'a page that Kanzoo took over is one to go back to', array( $used()[1], $read( $shop['checkout'] ) ), array( $shop['checkout'], '<p>checkout</p>' . $sc( '[woocommerce_checkout]' ) ) );

	// Two versions on a page, from 1.4.0.
	foreach ( array( 'assign', 'content' ) as $mode ) {
		$fresh();
		$both = $make( $pages['both, from 1.4.0'][1] );
		update_option( 'woocommerce_checkout_page_id', $both );
		Page_Manager::set_pages( array( 'checkout' => $both ) );
		update_option( 'kcp_pages_assigned', 'yes' );
		$say( "both, $mode: saved", array( $save( array( 'checkout' => $both ), true, $mode ), trim( $read( $both ) ), Page_Manager::shows_kanzoo( $both, 'checkout' ) ), array( 'pages_saved', $pages['both, from 1.4.0'][ 'assign' === $mode ? 2 : 3 ], true ) );
		Kanzoo\CommercePages\Deactivator::deactivate();
		$off = trim( $read( $both ) );
		$on();
		$say( "both, $mode: one checkout while the plugin is off", array( $used()[1], $off ), array( $both, $pages['both, from 1.4.0'][3] ) );
	}
	$fresh();
	$both = $make( $pages['both, from 1.4.0'][1] );
	update_option( 'woocommerce_checkout_page_id', $both );
	delete_option( 'kcp_original_pages' );
	Page_Manager::snapshot_original_pages();
	Page_Manager::set_pages( array( 'checkout' => $both ) );
	$say( 'both: going back leaves the one of WooCommerce', array( $press( 'restore_pages' ), $used()[1], trim( $read( $both ) ) ), array( 'pages_restored', $both, $pages['both, from 1.4.0'][3] ) );

	// The shop had its checkout in a page builder before Kanzoo, and changed the shortcode there.
	foreach ( $made as $id ) {
		'publish' === get_post_status( $id ) && wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
	}

	$shop = $fresh();
	$mine = $builder( '[kanzoo_checkout]' );
	update_option( 'woocommerce_checkout_page_id', $mine );
	delete_option( 'kcp_original_pages' );
	Page_Manager::snapshot_original_pages();
	Kanzoo\CommercePages\Deactivator::deactivate();
	$off = $used()[1];
	$on();
	$say( 'page builder before Kanzoo: another page of WooCommerce while the plugin is off', array( $off, $used()[1] ), array( $shop['checkout'], $mine ) );
	$text = $make( '<p>Only a text</p>' );
	update_option( 'woocommerce_checkout_page_id', $text );
	$save( array( 'checkout' => $text ), true, 'content' );
	delete_option( 'kcp_original_pages' );
	Page_Manager::snapshot_original_pages();
	Kanzoo\CommercePages\Deactivator::deactivate();
	$off = $used()[1];
	$on();
	// A theme may draw the checkout in its template, so the first page of the shop is the right one.
	$say( 'without a shortcode, on the first page of the shop, with nothing in it', array( $off, $used()[1], $read( $text ) ), array( $text, $text, '<p>Only a text</p>' ) );
	$save( array( 'checkout' => $text ), true, 'content' );
	delete_option( 'kcp_original_pages' );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$off = $used()[1];
	$on();
	$say( 'the same without any note of the first pages', array( $off, $used()[1] ), array( $shop['checkout'], $text ) );
	$forget();
	update_option( 'woocommerce_checkout_page_id', $mine );
	Page_Manager::snapshot_original_pages();
	wp_update_post( array( 'ID' => $shop['checkout'], 'post_status' => 'draft' ) );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$off = $used()[1];
	$on();
	$say( 'page builder before Kanzoo: not one that customers cannot open', array( $off, $used()[1] ), array( $mine, $mine ) );

	// From a page builder page to the checkout of WooCommerce, back again, and off.
	$shop = $fresh();
	Page_Manager::snapshot_original_pages();
	$mine = $builder( '[kanzoo_checkout]' );
	update_option( 'woocommerce_checkout_page_id', $mine );
	$save( array( 'checkout' => $shop['checkout'] ), true );
	$press( 'restore_pages' );
	Kanzoo\CommercePages\Deactivator::deactivate();
	$say( 'page builder, then the checkout of WooCommerce, back and off: customers can order', array( $used()[1], $read( $shop['checkout'] ) ), array( $shop['checkout'], '<p>checkout</p>' . $sc( '[woocommerce_checkout]' ) ) );
	$on();

	// Without a shortcode, and without choosing pages: the ones of the shop are meant.
	$shop = $fresh();
	$seen = array( $save( array(), false, 'content' ), Page_Manager::shows_kanzoo( $shop['checkout'], 'checkout' ) );
	foreach ( array( 'button', 'box' ) as $way ) {
		$seen[] = $press( 'restore_pages' );
		$seen[] = Page_Manager::shows_kanzoo( $shop['checkout'], 'checkout' );
		$seen[] = count( preg_grep( '/does not use the Kanzoo pages/', System_Status::warnings()['rows'] ) );
		$seen[] = 'button' === $way ? $press( 'assign_pages' ) : $save( array(), true, 'content' );
		$seen[] = Page_Manager::shows_kanzoo( $shop['checkout'], 'checkout' );
	}
	$say( 'without a shortcode: back and forth without choosing pages', $seen, array( 'pages_saved', true, 'pages_restored', false, 1, 'pages_assigned', true, 'pages_restored', false, 1, 'pages_saved', true ) );
	$say( 'without a shortcode: no page is written', $read( $shop['checkout'] ), '<p>checkout</p>' . $sc( '[woocommerce_checkout]' ) );
	$shop = $fresh();
	$own  = $make( '<p>Mine</p>' . $sc( '[woocommerce_checkout]' ) );
	update_option( 'woocommerce_checkout_page_id', $own );
	$save( array(), false, 'content' );
	$seen = array();
	foreach ( array( 'assign_pages', 'regenerate' ) as $button ) {
		$press( $button );
		$press( 'restore_pages' );
		$seen[] = $used()[1];
		$press( 'assign_pages' );
	}
	$say( 'without a shortcode: the page of the shop stays, whatever button was used', $seen, array( $own, $own ) );
	$fresh();
	$say( 'the box without any page', $save( array(), true ), 'pages_none' );

	// Back to shortcodes, with a page in use that has no checkout of WooCommerce to show.
	$fresh();
	$own = $make( '<p>Only a text</p>' );
	update_option( 'woocommerce_checkout_page_id', $own );
	$save( array(), false, 'content' );
	$save( array(), false );
	$say( 'the way with shortcodes leaves nobody without a checkout', array( $used()[1], $read( $own ) ), array( $own, "<p>Only a text</p>\n\n" . $sc( '[kanzoo_checkout]' ) ) );

	// The tracking page goes back and comes back with the others.
	$fresh();
	$track = $make( 'Where is it? ' . $sc( '[woocommerce_order_tracking]' ) );
	$save( array( 'checkout' => 'create', 'tracking' => $track ), true );
	$seen = array( $read( $track ) );
	$press( 'restore_pages' );
	$seen[] = $read( $track );
	$seen[] = preg_grep( '/no longer contains/', System_Status::warnings()['rows'] );
	$press( 'assign_pages' );
	$seen[] = $read( $track );
	$say( 'the tracking page goes back and forth too', $seen, array( 'Where is it? ' . $sc( '[kanzoo_order_tracking]' ), 'Where is it? ' . $sc( '[woocommerce_order_tracking]' ), array(), 'Where is it? ' . $sc( '[kanzoo_order_tracking]' ) ) );

	// PHP gives up on a search in a very large page.
	$large = '<!-- wp:woocommerce/cart --><p>' . str_repeat( 'QUJD', 500000 ) . '</p><!-- /wp:woocommerce/cart --><p>End</p>';
	$id    = $make( $large );
	Page_Manager::adopt_page( 'cart', $id );
	$say( 'a very large page keeps its contents or gives them back', str_contains( $read( $id ), '<p>End</p>' ) && str_contains( $read( $id ), '[kanzoo_cart]' ), true );
	Page_Manager::put_back_contents();
	$say( 'and nothing of it is lost', str_starts_with( $read( $id ), $large ), true );
} finally {
	wp_set_current_user( $admin );

	foreach ( array_diff( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ), 'numberposts' => -1, 'fields' => 'ids' ) ), $there ) as $id ) {
		wp_delete_post( $id, true );
	}

	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $manager );
	wp_delete_user( $clerk );

	foreach ( $kept as $name => $value ) {
		null === $value ? delete_option( $name ) : update_option( $name, $value, str_starts_with( $name, 'kcp_' ) ? false : null );
	}
}

// A busy database that refuses one query explains a failure above.
$say( 'the database answered every time', array_column( (array) ( $GLOBALS['EZSQL_ERROR'] ?? array() ), 'error' ), array() );

echo wp_json_encode( $got );
