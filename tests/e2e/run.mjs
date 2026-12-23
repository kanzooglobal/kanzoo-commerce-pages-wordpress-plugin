/**
 * Browser tests against a real WordPress + WooCommerce store.
 *
 *   bash tests/e2e/setup.sh <dir> && node tests/e2e/run.mjs <dir> [filter]
 *
 * The PHP suites in this directory's parent use stand-ins for WordPress. These do not: they
 * drive WooCommerce's own checkout script in Chromium and compare what the page showed with
 * what the saved order charged. Needs Playwright (`npm i --no-save playwright`), or set
 * PLAYWRIGHT to the path of an installed copy and CHROMIUM to a browser binary.
 */

import { execFileSync, spawn } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { request as httpRequest } from 'node:http';
import { createRequire } from 'node:module';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
const store = resolve( process.argv[ 2 ] || '' );
const filter = process.argv[ 3 ] || '';
const port = process.env.PORT || '8899';
const base = `http://127.0.0.1:${ port }`;
const site = join( store, 'site' );
const themes = join( site, 'wp-content/themes' );
const debugLog = join( site, 'wp-content/debug.log' );

if ( ! process.argv[ 2 ] || ! existsSync( join( store, 'wp' ) ) ) {
	console.error( 'Usage: node tests/e2e/run.mjs <dir made by setup.sh> [filter]' );
	process.exit( 2 );
}

const { chromium } = createRequire( import.meta.url )( process.env.PLAYWRIGHT || 'playwright' );

// ---- helpers ------------------------------------------------------------------------------

const wp = ( ...args ) => execFileSync( join( store, 'wp' ), args, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } ).trim();
const php = ( code ) => wp( 'eval', code );
// Complete, also in a shop that was set up before the newest setting existed.
const defaults = JSON.parse( php( 'echo wp_json_encode( Kanzoo\\CommercePages\\Settings::stored() );' ) );

/** Saves the default settings with the given changes, e.g. { checkout: { layout_mode: 'classic' } }. */
function configure( changes = {} ) {
	const next = JSON.parse( JSON.stringify( defaults ) );

	for ( const [ group, values ] of Object.entries( changes ) ) {
		next[ group ] = { ...next[ group ], ...values };
	}

	execFileSync( join( store, 'wp' ), [ 'option', 'update', 'kcp_settings', '--format=json' ], { input: JSON.stringify( next ), stdio: [ 'pipe', 'ignore', 'ignore' ] } );
}

/** A child theme holding the given WooCommerce template copies. */
function useTheme( templates = null ) {
	const dir = join( themes, 'kcp-e2e' );
	rmSync( dir, { recursive: true, force: true } );

	if ( ! templates ) {
		wp( 'theme', 'activate', 'twentytwentyone' );
		return;
	}

	mkdirSync( dir, { recursive: true } );
	writeFileSync( join( dir, 'style.css' ), '/*\nTheme Name: KCP E2E\nTemplate: twentytwentyone\n*/' );

	for ( const name of templates ) {
		const target = join( dir, 'woocommerce', name );
		mkdirSync( dirname( target ), { recursive: true } );
		const source = readFileSync( join( site, 'wp-content/plugins/woocommerce/templates', name ), 'utf8' );
		writeFileSync( target, source + `\n<i class="theme-template" data-name="${ name }" hidden></i>\n` );
	}

	wp( 'theme', 'activate', 'kcp-e2e' );
}

/** Writes a plain object of strings as a PHP array. */
const phpArray = ( values ) => `array( ${ Object.entries( values ).map( ( [ key, value ] ) => `'${ key }' => '${ String( value ).replace( /[\\']/g, '\\$&' ) }'` ).join( ', ' ) } )`;

const lastOrder = () => JSON.parse( php( `
	$o = wc_get_orders( array( 'limit' => 1, 'orderby' => 'ID', 'order' => 'DESC', 'type' => 'shop_order' ) );
	$o = $o ? $o[0] : null;
	echo wp_json_encode( $o ? array( 'id' => $o->get_id(), 'total' => (float) $o->get_total(), 'shipping' => (float) $o->get_shipping_total(), 'tax' => (float) $o->get_total_tax(), 'billing' => $o->get_billing_country() . '/' . $o->get_billing_state(), 'delivery' => $o->get_shipping_country() . '/' . $o->get_shipping_state(), 'customer' => $o->get_customer_id() ) : array( 'id' => 0 ) );` ) );

/** Runs a callback while the store has other WooCommerce or WordPress options. */
async function withOptions( options, callback ) {
	const old = {};

	for ( const [ name, value ] of Object.entries( options ) ) {
		old[ name ] = JSON.parse( php( `echo wp_json_encode( get_option( '${ name }', null ) );` ) );
		wp( 'option', 'update', name, value );
	}

	try {
		await callback();
	} finally {
		for ( const [ name, value ] of Object.entries( old ) ) {
			null === value ? wp( 'option', 'delete', name ) : wp( 'option', 'update', name, '--format=json', JSON.stringify( value ) );
		}
	}
}

let pluginCount = 0;

/** Runs a callback while a small plugin is active in the store. */
async function withPlugin( code, callback ) {
	const plugins = join( site, 'wp-content/mu-plugins' );
	// A new name each time: PHP keeps the contents of a file for some seconds.
	const file = join( plugins, `kcp-e2e-plugin-${ process.pid }-${ ++pluginCount }.php` );
	mkdirSync( plugins, { recursive: true } );
	writeFileSync( file, `<?php\n${ code }` );

	try {
		await callback();
	} finally {
		rmSync( file );
	}
}

/** Runs a callback while the store has a page with this content. */
async function withPage( content, callback ) {
	const id = php( `echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'KCP E2E', 'post_content' => '${ content.replace( /'/g, "\\'" ) }' ) );` );

	try {
		await callback( `${ base }/?page_id=${ id }`, id );
	} finally {
		php( `wp_delete_post( ${ id }, true );` );
	}
}

/** Runs a callback that may change the addresses saved in the shopper's account, and puts them back. */
async function withAddresses( callback ) {
	const id = php( "echo get_user_by( 'login', 'shopper' )->ID;" );
	const before = php( `echo wp_json_encode( array_map( static fn( $value ) => $value[0], array_filter( get_user_meta( ${ id } ), static fn( $key ) => preg_match( '/^(billing|shipping)_/', $key ), ARRAY_FILTER_USE_KEY ) ) );` );
	const save = ( billing, shipping ) => php( `
		WC()->session || WC()->initialize_session();
		$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}woocommerce_sessions" );
		$c = new WC_Customer( ${ id } );
		foreach ( array( 'first_name', 'last_name', 'company', 'country', 'address_1', 'address_2', 'city', 'state', 'postcode', 'phone' ) as $k ) { $c->{"set_billing_$k"}( '' ); $c->{"set_shipping_$k"}( '' ); }
		foreach ( ${ phpArray( billing ) } as $k => $v ) { $c->{"set_billing_$k"}( $v ); }
		foreach ( ${ phpArray( shipping ) } as $k => $v ) { $c->{"set_shipping_$k"}( $v ); }
		$c->save();` );

	try {
		// WooCommerce's background worker starts at the login and writes back the session it read then.
		await withPlugin( "add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );", () => callback( save, id ) );
	} finally {
		php( `
			$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->prefix}woocommerce_sessions" );
			foreach ( array_keys( get_user_meta( ${ id } ) ) as $key ) { if ( preg_match( '/^(billing|shipping)_/', $key ) ) { delete_user_meta( ${ id }, $key ); } }
			foreach ( json_decode( '${ before.replace( /[\\']/g, '\\$&' ) }', true ) as $key => $value ) { update_user_meta( ${ id }, $key, wp_slash( $value ) ); }` );
	}
}

const OFFICE = { first_name: 'Ada', last_name: 'Rahman', country: 'US', state: 'IL', address_1: '1 Main St', address_2: '', city: 'Chicago', postcode: '60601', phone: '01700000000' };
const HOME = { first_name: 'Ada', last_name: 'Rahman', country: 'BD', state: 'BD-13', address_1: '402 Sapphire Heights', address_2: '', city: 'Dhaka', postcode: '1212' };
const VIENNA = { ...HOME, country: 'AT', state: '', address_1: 'Ring 1', city: 'Wien', postcode: '1010' };
const billed = ( page ) => page.evaluate( () => [ 'country', 'state', 'address_1', 'city' ].map( ( part ) => document.getElementById( `billing_${ part }` ).value ) );

const money = ( text ) => Number( String( text || '' ).replace( /[^0-9.]/g, '' ) );

let browser;
let failures = 0;
let checks = 0;

function check( label, actual, expected ) {
	const ok = JSON.stringify( actual ) === JSON.stringify( expected );
	checks++;
	failures += ok ? 0 : 1;
	console.log( `  ${ ok ? 'ok  ' : 'FAIL' } ${ label }${ ok ? '' : `\n         expected ${ JSON.stringify( expected ) }\n         got      ${ JSON.stringify( actual ) }` }` );
}

async function visitor( options = {} ) {
	const context = await browser.newContext( { viewport: { width: 1440, height: 1000 }, ...options } );
	const page = await context.newPage();
	page.ajax = [];
	page.errors = [];
	page.on( 'request', ( request ) => {
		const match = /wc-ajax=([a-z_]+)/.exec( request.url() );
		if ( match ) {
			page.ajax.push( match[ 1 ] );
		}
	} );
	page.on( 'pageerror', ( error ) => page.errors.push( String( error ) ) );
	return page;
}

async function toCheckout( options ) {
	const page = await visitor( options );
	await page.goto( `${ base }/?add-to-cart=${ product }` );
	await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
	return page;
}

/** Waits until the server has answered every change in the cart. */
const cartSettled = ( page ) => page.waitForFunction( () => ! window.KanzooCommercePages.cartApi.open && ! Object.keys( window.KanzooCommercePages.cartApi.waiting ).length && ! document.querySelector( '.woocommerce-cart-form.processing' ) );

/** Waits until WooCommerce has finished refreshing the totals. */
async function settled( page ) {
	await page.waitForTimeout( 1300 );
	await page.waitForLoadState( 'networkidle' );
	await page.waitForFunction( () => ! document.querySelector( '.woocommerce-checkout-review-order-table .blockUI, .processing' ) );
}

/** Picks from a WooCommerce dropdown the way a customer does: open, search, Enter. */
async function pick( page, field, text ) {
	await page.click( `#${ field }_field .select2-selection` );
	await page.fill( '.select2-container--open .select2-search__field', text );
	await page.waitForTimeout( 200 );
	await page.keyboard.press( 'Enter' );
}

async function type( page, field, text ) {
	const input = page.locator( `#${ field }` );

	if ( await input.count() && await input.isVisible() ) {
		await input.click();
		// WooCommerce's dropdowns keep listening to the keyboard for a moment after losing
		// focus. No person is this fast, but a script is.
		await page.waitForTimeout( 100 );
		await input.fill( '' );
		await page.keyboard.type( text );
		await page.keyboard.press( 'Tab' );
	}
}

/** The field for the phone number in Delivery. WooCommerce 8 has none, so it is the one for the bill. */
const phoneField = async ( page ) => ( await page.locator( '#shipping_phone' ).count() ? 'shipping_phone' : 'billing_phone' );

/** WooCommerce 8.0 shows its own checkout on block themes, whatever the page contains. */
const usable = ( ...names ) => names.filter( ( name ) => existsSync( join( themes, name ) ) && ( 'twentytwentyone' === name || 'yes' === php( "echo version_compare( WC_VERSION, '8.1', '<' ) ? 'no' : 'yes';" ) ) );

const DHAKA = { country: 'Bangladesh', state: 'Dhaka', address_1: '402 Sapphire Heights', city: 'Dhaka', postcode: '1212' };
const CHICAGO = { country: 'United States (US)', state: 'Illinois', address_1: '1 Main St', city: 'Chicago', postcode: '60601' };

async function address( page, prefix, place ) {
	await type( page, `${ prefix }_first_name`, 'Ada' );
	await type( page, `${ prefix }_last_name`, 'Rahman' );

	if ( await page.locator( `#${ prefix }_country_field .select2-selection` ).count() ) {
		await pick( page, `${ prefix }_country`, place.country );
		// WooCommerce rebuilds the fields and handles focus for a moment after this.
		await settled( page );
	}

	await type( page, `${ prefix }_address_1`, place.address_1 );
	await type( page, `${ prefix }_city`, place.city );
	await pick( page, `${ prefix }_state`, place.state );
	await type( page, `${ prefix }_postcode`, place.postcode );
	await type( page, `${ prefix }_phone`, '01700000000' );

	// The modern layout has one phone field, in Delivery. Up to WooCommerce 8 it is required.
	if ( 'shipping' === prefix ) {
		await type( page, 'billing_phone', '01700000000' );
	}
}

const shown = ( page ) => page.evaluate( () => ( {
	total: document.querySelector( '.order-total td' )?.innerText,
	delivery: document.querySelector( '.kcp-shipping-methods .kcp-radio-card__price, .woocommerce-shipping-totals .woocommerce-Price-amount' )?.innerText,
} ) ).then( ( row ) => ( { total: money( row.total ), delivery: money( row.delivery ) } ) );

async function placeOrder( page ) {
	const before = lastOrder().id;
	await page.click( 'label[for=payment_method_cod]' );
	await settled( page );
	const display = await shown( page );
	await page.click( '#place_order' );
	await page.waitForURL( /order-received/, { timeout: 20000 } ).catch( () => {} );
	const problems = await page.evaluate( () => [ ...document.querySelectorAll( '.woocommerce-error li, .is-error' ) ].map( ( item ) => item.innerText.trim() ) );
	const order = lastOrder();
	return { display, problems, order, placed: order.id !== before };
}

const duplicates = ( page ) => page.evaluate( () => {
	const seen = {};
	document.querySelectorAll( 'form.checkout [id]' ).forEach( ( node ) => {
		seen[ node.id ] = ( seen[ node.id ] || 0 ) + 1;
	} );
	return Object.keys( seen ).filter( ( id ) => seen[ id ] > 1 );
} );

const contents = ( page ) => page.evaluate( () => ( {
	forms: document.querySelectorAll( 'form.checkout' ).length,
	paymentBoxes: document.querySelectorAll( '#payment' ).length,
	methods: document.querySelectorAll( 'input[name=payment_method]' ).length,
	placeOrder: document.querySelectorAll( '#place_order' ).length,
	deliveryChoices: document.querySelectorAll( '[name="shipping_method[0]"]' ).length,
	notes: document.querySelectorAll( '[name=order_comments]' ).length,
	email: document.querySelectorAll( '[name=billing_email]' ).length,
} ) );
const COMPLETE = { forms: 1, paymentBoxes: 1, methods: 2, placeOrder: 1, deliveryChoices: 1, notes: 1, email: 1 };

const probe = readFileSync( join( here, 'layout-probe.js' ), 'utf8' );

async function signIn( page, user, password ) {
	await page.goto( `${ base }/wp-login.php` );
	// WordPress moves the focus to the first field after a moment.
	await page.waitForTimeout( 400 );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', password );
	await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
	return page;
}

/** Everything a customer can see, with the settings and the visitor each page needs. */
const layouts = {
	'modern checkout': { path: '/k-checkout/', cart: true, set: { checkout: { layout_mode: 'modern' } }, open: '[data-kcp-billing-same][value="0"]' },
	'classic checkout': { path: '/k-checkout/', cart: true, set: { checkout: { layout_mode: 'classic' } }, open: '#ship-to-different-address-checkbox' },
	'cart': { path: '/k-cart/', cart: true },
	'stacked cart': { path: '/k-cart/', cart: true, set: { cart: { layout: 'stacked' } } },
	'sign in': { path: '/k-myaccount/' },
	'account': { path: '/k-myaccount/', user: true },
	'orders': { path: '/k-myaccount/orders/', user: true },
	'edit address': { path: '/k-myaccount/edit-address/billing/', user: true },
	'tracking': { path: '/k-track/' },
};

/** Opens each page in turn and hands it over. */
async function eachLayout( options, callback, only = Object.keys( layouts ) ) {
	const visitors = {};
	let last = '';

	for ( const name of only ) {
		const layout = layouts[ name ];
		const set = JSON.stringify( layout.set || {} );
		const who = `${ layout.user ? 'customer' : 'guest' } ${ layout.cart ? 'with a cart' : '' }`;

		if ( set !== last ) {
			configure( layout.set );
			last = set;
		}

		if ( ! visitors[ who ] ) {
			visitors[ who ] = await visitor( options );

			if ( layout.user ) {
				await signIn( visitors[ who ], 'shopper', 'shopperpass' );
			}
			if ( layout.cart ) {
				await visitors[ who ].goto( `${ base }/?add-to-cart=${ product }` );
			}
		}

		await options.prepare?.( visitors[ who ] );
		await visitors[ who ].goto( base + layout.path, { waitUntil: 'networkidle' } );

		if ( layout.open ) {
			await visitors[ who ].locator( layout.open ).first().check( { force: true } );
			await settled( visitors[ who ] );
		}

		await callback( visitors[ who ], name );
	}
}

/** Opens a settings screen as the shop manager and waits for its preview. */
async function settingsScreen( screen ) {
	const page = await signIn( await visitor(), 'admin', 'admin' );
	await page.goto( `${ base }/wp-admin/admin.php?page=kanzoo-commerce-${ screen }` );
	await previewReady( page );
	return page;
}

/** The settings screens, and all screens of the plugin. */
const SETTINGS = [ 'design', 'checkout', 'cart', 'account', 'tracking', 'legal', 'tools' ];
const SCREENS = [ '', 'pages', ...SETTINGS, 'presets', 'status', 'wizard' ];

const openScreen = ( page, screen, hash = '' ) => page.goto( `${ base }/wp-admin/admin.php?page=kanzoo-commerce${ screen && '-' + screen }${ hash }`, { waitUntil: 'load' } );

/** Opens every section of a settings screen. */
const openSections = ( page ) => page.evaluate( () => document.querySelectorAll( '.kcp-section details' ).forEach( ( details ) => {
	details.open = true;
} ) );

/** The control of one setting, for example "checkout.button_text". */
const control = ( page, path ) => page.locator( `#kcp-${ path.replace( '.', '-' ) }` );

/** Presses the save button of a settings screen and waits until the screen is back. */
const saveScreen = ( page ) => Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.click( '.kcp-savebar [type="submit"]' ) ] );

/** The id of a picture in the media library. */
const picture = () => Number( php( `
	$found = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids' ) );
	if ( ! $found ) {
		$file = wp_upload_bits( 'kcp-e2e.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) )['file'];
		$found = array( wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'KCP E2E' ), $file ) );
	}
	echo $found[0];` ) );

/** Everything that is stored, or one setting. */
function stored( path = '' ) {
	const all = JSON.parse( php( "echo wp_json_encode( get_option( 'kcp_settings' ) );" ) );
	return path ? path.split( '.' ).reduce( ( part, key ) => part?.[ key ], all ) : all;
}

/** The settings of two states that differ. */
const differences = ( before, after ) => Object.keys( { ...before, ...after } ).flatMap( ( group ) => Object.keys( { ...before[ group ], ...after[ group ] } ).filter( ( key ) => JSON.stringify( before[ group ]?.[ key ] ) !== JSON.stringify( after[ group ]?.[ key ] ) ).map( ( key ) => `${ group }.${ key }` ) );

const previewReady = ( page ) => page.waitForFunction( () => ( document.querySelector( '[data-kcp-preview]' )?.dataset.state || 'loading' ) !== 'loading', null, { timeout: 30000 } );

/** Runs a function inside the page that the preview shows. */
async function inPreview( page, callback ) {
	const frame = await ( await page.$( '[data-kcp-preview-stage] iframe:not([inert])' ) ).contentFrame();
	return frame.evaluate( callback );
}

/** Gives the page a box of its own, as a theme or page builder would. */
const boxed = ( page, width ) => page.evaluate( ( size ) => {
	const root = document.querySelector( '.kcp-page' );

	if ( ! document.getElementById( 'kcp-e2e-box' ) ) {
		const box = document.createElement( 'div' );
		box.id = 'kcp-e2e-box';
		document.body.prepend( box );
		box.append( root );
	}

	document.getElementById( 'kcp-e2e-box' ).style.cssText = `width: ${ size }px; margin: 0 auto;`;
}, width ).then( () => page.waitForTimeout( 200 ) );

let product;

// ---- tests --------------------------------------------------------------------------------

const tests = {
	async 'modern: delivery price follows the chosen district'() {
		configure();
		wp( 'option', 'update', 'woocommerce_ship_to_destination', 'shipping' );
		const page = await toCheckout();
		await address( page, 'shipping', { ...DHAKA, state: 'Chattogram', city: 'Chattogram' } );

		for ( const [ district, price ] of [ [ 'Chattogram', 120 ], [ 'Dhaka', 60 ], [ 'Sylhet', 120 ], [ 'Dhaka', 60 ], [ 'Chattogram', 120 ] ] ) {
			await pick( page, 'shipping_state', district );
			await settled( page );
			check( `${ district } shows ${ price }`, ( await shown( page ) ).delivery, price );
		}

		await type( page, 'billing_email', 'a@example.com' );
		await type( page, 'billing_phone', '01700000000' );
		const { display, problems, order } = await placeOrder( page );
		check( 'no errors', problems, [] );
		check( 'charged what was shown', order.total, display.total );
		check( 'charged for Chattogram', order.shipping, 120 );
		check( 'billing copied from delivery', order.billing, order.delivery );
		check( 'no script errors', page.errors, [] );
		wp( 'option', 'update', 'woocommerce_ship_to_destination', 'billing' );
	},

	async 'modern: deliver to Bangladesh, bill to the United States'() {
		configure();
		const page = await toCheckout();
		await type( page, 'billing_email', 'b@example.com' );
		await address( page, 'shipping', DHAKA );
		await page.click( 'label[for=kcp_billing_same_no]' );
		await address( page, 'billing', CHICAGO );
		await settled( page );
		check( 'delivery priced for Dhaka', ( await shown( page ) ).delivery, 60 );
		const { display, problems, order } = await placeOrder( page );
		check( 'no errors', problems, [] );
		check( 'charged what was shown', order.total, display.total );
		check( 'addresses', [ order.delivery, order.billing ], [ 'BD/BD-13', 'US/IL' ] );
	},

	async 'modern: deliver to the United States, bill to Bangladesh'() {
		configure();
		const page = await toCheckout();
		await type( page, 'billing_email', 'c@example.com' );
		await address( page, 'shipping', CHICAGO );
		await page.click( 'label[for=kcp_billing_same_no]' );
		await address( page, 'billing', DHAKA );
		await settled( page );
		check( 'delivery priced for the US', ( await shown( page ) ).delivery, 2500 );
		const { display, problems, order } = await placeOrder( page );
		check( 'no errors', problems, [] );
		check( 'charged what was shown', order.total, display.total );
		check( 'US tax charged', order.tax, 828.5 );
		check( 'addresses', [ order.delivery, order.billing ], [ 'US/IL', 'BD/BD-13' ] );
	},

	async 'modern: tax based on billing follows the delivery address when they are the same'() {
		configure();
		wp( 'option', 'update', 'woocommerce_tax_based_on', 'billing' );
		const page = await toCheckout();
		await type( page, 'billing_email', 'd@example.com' );
		await address( page, 'shipping', CHICAGO );
		await settled( page );
		const { display, problems, order } = await placeOrder( page );
		wp( 'option', 'update', 'woocommerce_tax_based_on', 'shipping' );
		check( 'no errors', problems, [] );
		check( 'tax was shown and charged', [ display.total, order.total, order.tax ], [ 11613.5, 11613.5, 828.5 ] );
		check( 'billing state copied', order.billing, 'US/IL' );
	},

	async 'classic: price follows the address and a separate delivery address'() {
		configure( { checkout: { layout_mode: 'classic' } } );
		const page = await toCheckout();
		await type( page, 'billing_email', 'e@example.com' );
		await address( page, 'billing', { ...DHAKA, state: 'Sylhet', city: 'Sylhet' } );
		await settled( page );
		check( 'Sylhet shows 120', ( await shown( page ) ).delivery, 120 );
		await page.click( 'label[for=ship-to-different-address-checkbox]' );
		await address( page, 'shipping', DHAKA );
		await settled( page );
		check( 'delivery to Dhaka shows 60', ( await shown( page ) ).delivery, 60 );
		const { display, problems, order } = await placeOrder( page );
		check( 'no errors', problems, [] );
		check( 'charged what was shown', order.total, display.total );
		check( 'addresses', order.delivery !== order.billing, true );
	},

	async 'sign in button signs in and never places an order'() {
		for ( const layout of [ 'modern', 'classic' ] ) {
			configure( { checkout: { layout_mode: layout } } );
			const page = await toCheckout();
			const prefix = 'modern' === layout ? 'shipping' : 'billing';
			await type( page, 'billing_email', 'f@example.com' );
			await address( page, prefix, DHAKA );
			await page.click( 'label[for=payment_method_cod]' );
			await settled( page );
			const before = lastOrder().id;
			check( `${ layout }: button is outside the checkout form`, await page.evaluate( () => document.querySelector( 'button[name=login]' ).form.className.includes( 'login' ) ), true );
			await page.click( '[data-kcp-login-toggle]' );
			await page.fill( '#username', 'shopper' );
			await page.fill( '#password', 'shopperpass' );
			page.ajax.length = 0;
			await page.click( 'button[name=login]' );
			await page.waitForFunction( () => document.body.classList.contains( 'logged-in' ), null, { timeout: 15000 } ).catch( () => {} );
			await page.waitForLoadState( 'networkidle' );
			check( `${ layout }: signed in on the checkout page`, await page.evaluate( () => [ document.body.classList.contains( 'logged-in' ), location.pathname ] ), [ true, '/k-checkout/' ] );
			check( `${ layout }: no order submitted`, [ page.ajax.includes( 'checkout' ), lastOrder().id ], [ false, before ] );
			check( `${ layout }: cart kept`, await page.evaluate( () => document.querySelectorAll( '#place_order' ).length ), 1 );
			await page.context().close();
		}
	},

	async 'a wrong password is reported and the panel stays open'() {
		configure();
		const page = await toCheckout();
		await page.click( '[data-kcp-login-toggle]' );
		await page.fill( '#username', 'shopper' );
		await page.fill( '#password', 'wrong' );
		await page.click( 'button[name=login]' );
		await page.waitForLoadState( 'networkidle' );
		check( 'error shown', await page.evaluate( () => /password/i.test( document.querySelector( '.woocommerce-error, .is-error, .woocommerce-notices-wrapper' )?.innerText || '' ) ), true );
		check( 'panel open', await page.isVisible( '#kcp-login-panel' ), true );
	},

	async 'an account can be created at checkout'() {
		for ( const layout of [ 'modern', 'classic' ] ) {
			configure( { checkout: { layout_mode: layout } } );
			const page = await toCheckout();
			await type( page, 'billing_email', `new-${ layout }-${ Date.now() }@example.com` );
			await address( page, 'modern' === layout ? 'shipping' : 'billing', DHAKA );
			await page.click( 'label[for=createaccount]' );
			await page.waitForTimeout( 600 );
			await type( page, 'account_username', `new${ layout }${ Date.now() }` );
			await type( page, 'account_password', 'Str0ng-pass-phrase!' );
			const { problems, order } = await placeOrder( page );
			check( `${ layout }: no errors`, problems, [] );
			check( `${ layout }: order belongs to a new customer`, order.customer > 0, true );
			await page.context().close();
		}
	},

	async 'nothing is missing or repeated in any layout'() {
		for ( const [ label, checkout ] of Object.entries( {
			modern: {},
			classic: { layout_mode: 'classic' },
			'modern with WooCommerce addresses': { billing_mode: 'wc_default' },
			'classic with WooCommerce addresses': { layout_mode: 'classic', billing_mode: 'wc_default' },
		} ) ) {
			configure( { checkout: { show_marketing: true, ...checkout } } );
			const page = await toCheckout();
			check( `${ label }: complete`, await contents( page ), COMPLETE );
			check( `${ label }: no repeated ids`, await duplicates( page ), [] );
			await page.context().close();
		}
	},

	async 'WooCommerce addresses: order goes through'() {
		configure( { checkout: { billing_mode: 'wc_default' } } );
		const page = await toCheckout();
		await address( page, 'billing', { ...DHAKA, state: 'Sylhet', city: 'Sylhet' } );
		await type( page, 'billing_email', 'g@example.com' );
		await settled( page );
		const { display, problems, order } = await placeOrder( page );
		check( 'no errors', problems, [] );
		check( 'charged what was shown', [ order.total, order.shipping ], [ display.total, 120 ] );
	},

	async 'theme templates win: the theme checkout form is used whole'() {
		useTheme( [ 'checkout/form-checkout.php' ] );
		configure( { advanced: { respect_theme_templates: true }, legal: { require_consent: true } } );
		const page = await toCheckout();
		check( 'theme form used', await page.locator( '[data-name="checkout/form-checkout.php"]' ).count(), 1 );
		check( 'complete', await contents( page ), COMPLETE );
		check( 'no repeated ids', await duplicates( page ), [] );
		await address( page, 'billing', DHAKA );
		await type( page, 'billing_email', 'h@example.com' );
		await settled( page );
		const consent = page.locator( '#kcp_legal_consent, [name=kcp_legal_consent]' ).first();
		if ( await consent.count() ) {
			await consent.check( { force: true } );
		}
		const { display, problems, order } = await placeOrder( page );
		check( 'no errors', problems, [] );
		check( 'charged what was shown', order.total, display.total );
	},

	async 'theme templates win: a theme with only part of the checkout is not mixed in'() {
		for ( const part of [ 'checkout/review-order.php', 'checkout/payment.php', 'cart/cart-shipping.php' ] ) {
			useTheme( [ part ] );
			configure( { advanced: { respect_theme_templates: true } } );
			const page = await toCheckout();
			check( `${ part }: complete`, await contents( page ), COMPLETE );
			await page.context().close();
		}
	},

	async 'the theme mini cart is left alone and the Kanzoo one updates'() {
		configure();
		const page = await visitor();
		const theirs = () => page.evaluate( () => fetch( '/?wc-ajax=get_refreshed_fragments', { method: 'POST' } ).then( ( r ) => r.json() ).then( ( data ) => data.fragments ) );
		await page.goto( `${ base }/?add-to-cart=${ product }` );
		check( 'theme fragment has no Kanzoo markup', ( await theirs() )[ 'div.widget_shopping_cart_content' ].includes( 'kcp-' ), false );
		await page.goto( `${ base }/k-mini/`, { waitUntil: 'networkidle' } );
		check( 'one line in the Kanzoo mini cart', await page.locator( '.kcp-mini-cart__item' ).count(), 1 );
		check( 'styled', await page.locator( '.kcp-mini-cart' ).evaluate( ( node ) => getComputedStyle( node ).paddingTop ), '16px' );
		await page.click( '.kcp-mini-cart__item .kcp-remove' );
		await page.waitForFunction( () => ! document.querySelector( '.kcp-mini-cart__item' ) && document.querySelector( '.kcp-mini-cart__empty' ), null, { timeout: 8000 } ).catch( () => {} );
		check( 'removing a line updates it', await page.evaluate( () => [ document.querySelectorAll( '.kcp-mini-cart__item' ).length, document.querySelectorAll( '.kcp-mini-cart__empty' ).length, location.pathname ] ), [ 0, 1, '/k-mini/' ] );
	},

	async 'cart problems are explained at checkout'() {
		configure();
		const page = await visitor();
		php( `wc_update_product_stock( ${ scarce }, 1 );` );
		await page.goto( `${ base }/?add-to-cart=${ scarce }` );
		// This page uses up the message that the product was added, which names it too.
		await page.goto( `${ base }/k-cart/` );
		php( `wc_update_product_stock( ${ scarce }, 0 );` );
		await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
		php( `wc_update_product_stock( ${ scarce }, 1 );` );
		check( 'says once which product, and why', await page.locator( '.woocommerce-notices-wrapper' ).getByText( /Last One.*(is not in stock|enough)/ ).filter( { visible: true } ).count(), 1 );
		check( 'offers a way back', await page.locator( 'a[href*="k-cart"]' ).count() > 0, true );
	},

	async 'the cart page updates quantities and applies extension filters'() {
		configure();
		const page = await visitor();
		await page.goto( `${ base }/?add-to-cart=${ product }` );
		await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
		await page.click( '[data-kcp-qty-step="1"]' );
		await page.waitForFunction( () => /16,570/.test( document.querySelector( '[data-kcp-item-subtotal]' )?.innerText || '' ), null, { timeout: 10000 } ).catch( () => {} );
		check( 'two items', money( await page.innerText( '[data-kcp-item-subtotal]' ) ), 16570 );
		check( 'no script errors', page.errors, [] );
	},

	async 'order action links are for the signed in owner only'() {
		configure();
		const makeOrder = ( owner ) => JSON.parse( php( `
			$u = get_user_by( 'login', 'shopper' );
			$address = array( 'first_name' => 'Ada', 'last_name' => 'Rahman', 'address_1' => '402 Sapphire Heights', 'city' => 'Dhaka', 'state' => 'BD-13', 'postcode' => '1212', 'country' => 'BD', 'phone' => '01700000000', 'email' => 'shopper@example.com' );
			$o = wc_create_order( array( 'customer_id' => ${ owner ? '$u->ID' : 0 } ) );
			$o->add_product( wc_get_product( ${ product } ) );
			$o->set_address( $address, 'billing' );
			$o->calculate_totals();
			$o->update_status( 'pending' );
			foreach ( $address as $f => $v ) { update_user_meta( $u->ID, 'billing_' . $f, $v ); delete_user_meta( $u->ID, 'shipping_' . $f ); }
			echo wp_json_encode( array( 'id' => $o->get_id(), 'key' => $o->get_order_key() ) );` ) );

		// WooCommerce asks for a sign in to track an order that belongs to an account.
		const guestOrder = makeOrder( false );
		const order = makeOrder( true );

		const guest = await visitor();
		await guest.goto( `${ base }/k-track/` );
		await guest.fill( '[name=orderid]', String( guestOrder.id ) );
		await guest.fill( '[name=order_email]', 'shopper@example.com' );
		await guest.click( '[name=track]' );
		await guest.waitForLoadState( 'networkidle' );
		const html = await guest.content();
		check( 'tracking shows the order', html.includes( 'kcp-tracking__result' ), true );
		check( 'tracking reveals no key, action or address', [ html.includes( guestOrder.key ), html.includes( 'order-actions-button' ), html.includes( 'Sapphire' ) ], [ false, false, false ] );

		const page = await visitor();
		await page.goto( `${ base }/k-myaccount/` );
		await page.fill( '#username', 'shopper' );
		await page.fill( '#password', 'shopperpass' );
		await page.click( 'button[name=login]' );
		await page.waitForSelector( 'body.logged-in' );
		await page.goto( `${ base }/k-myaccount/view-order/${ order.id }/` );
		check( 'owner can pay or cancel', await page.locator( '.order-actions-button' ).count(), 2 );
		await page.goto( `${ base }/k-myaccount/edit-address/` );

		// Older versions of WooCommerce have no such link.
		if ( 'yes' === php( "echo is_callable( array( 'WC_Form_Handler', 'get_copy_address_url' ) ) ? 'yes' : 'no';" ) ) {
			await page.click( '.woocommerce-Address-copy a' );
			await page.waitForLoadState( 'networkidle' );
			check( 'copy address link works', await page.evaluate( () => ( document.body.innerText.match( /402 Sapphire Heights/g ) || [] ).length ), 2 );
		}
	},

	async 'settings screens confirm a save, once'() {
		configure();
		const page = await signIn( await visitor(), 'admin', 'admin' );

		for ( const screen of [ 'checkout', 'design', 'cart', 'account', 'tracking', 'legal', 'tools' ] ) {
			await page.goto( `${ base }/wp-admin/admin.php?page=kanzoo-commerce-${ screen }` );
			await page.locator( 'form[action$="options.php"] [type=submit]' ).first().click();
			await page.waitForURL( /settings-updated/ );
			check( screen, await page.evaluate( () => [ ...document.querySelectorAll( '.notice, .updated' ) ].filter( ( node ) => /settings saved/i.test( node.innerText ) ).length ), 1 );
		}

		await page.goto( `${ base }/wp-admin/admin.php?page=kanzoo-commerce-status` );
		check( 'status screen loads', await page.locator( '.kcp-admin' ).count(), 1 );
		check( 'no template is behind the tested WooCommerce', await page.evaluate( () => /newer version/i.test( document.querySelector( '.kcp-admin' ).innerText ) ), false );
	},

	async 'layout: follows the space the theme gives, not the screen'() {
		await eachLayout( { viewport: { width: 1600, height: 4000 }, reducedMotion: 'reduce' }, async ( page, name ) => {
			for ( const width of [ 320, 390, 600, 760, 900, 1160 ] ) {
				await boxed( page, width );
				check( `${ name }, ${ width }px`, await page.evaluate( probe ), [] );
			}
		} );
	},

	async 'layout: themes WooCommerce has its own checkout styles for'() {
		// WooCommerce 8.0 shows its own checkout on block themes, whatever the page contains.
		const themed = 'yes' === php( "echo version_compare( WC_VERSION, '8.1', '<' ) ? 'no' : 'yes';" ) ? [ 'twentytwentytwo', 'twentytwentythree' ] : [];

		for ( const theme of [ ...themed, 'twentytwentyone' ] ) {
			wp( 'theme', 'activate', theme );
			await eachLayout( { viewport: { width: 1600, height: 4000 }, reducedMotion: 'reduce' }, async ( page, name ) => {
				for ( const width of [ 390, 1160 ] ) {
					await boxed( page, width );
					check( `${ theme }, ${ name }, ${ width }px`, await page.evaluate( probe ), [] );
				}
			}, [ 'modern checkout', 'classic checkout', 'cart', 'sign in' ] );
		}
	},

	async 'layout: prices that include VAT, a large discount and a long email address'() {
		const rate = php( "echo WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'BD', 'tax_rate' => '15.0000', 'tax_rate_name' => 'VAT', 'tax_rate_priority' => 1, 'tax_rate_shipping' => 1, 'tax_rate_class' => '' ) );" );
		php( "$c = new WC_Coupon( 'e2e-large-loyal-customers' ); $c->set_discount_type( 'percent' ); $c->set_amount( 50 ); $c->save();" );

		try {
			await withOptions( { woocommerce_prices_include_tax: 'yes', woocommerce_tax_display_cart: 'incl', woocommerce_tax_display_shop: 'incl' }, async () => {
				await eachLayout( {
					viewport: { width: 1600, height: 4000 },
					reducedMotion: 'reduce',
					prepare: ( page ) => page.goto( `${ base }/k-cart/` ).then( () => page.evaluate( ( coupon ) => fetch( '/?wc-ajax=apply_coupon', { method: 'POST', body: new URLSearchParams( { security: ( window.wc_cart_params || {} ).apply_coupon_nonce || '', coupon_code: coupon } ) } ).then( ( reply ) => reply.text() ), 'e2e-large-loyal-customers' ) ),
				}, async ( page, name ) => {
					check( `${ name }: with VAT and a discount`, await page.evaluate( () => [ /VAT/.test( document.querySelector( '.order-total' ).innerText ), document.querySelectorAll( '.cart-discount' ).length ] ), [ true, 1 ] );

					for ( const width of [ 320, 390, 600, 900, 1160 ] ) {
						await boxed( page, width );
						check( `${ name }, ${ width }px`, [ await page.evaluate( probe ), await page.evaluate( () => [ ...document.querySelectorAll( '.kcp-line__name' ) ].every( ( item ) => ! item.offsetWidth || item.offsetWidth > 70 ) ) ], [ [], true ] );
					}
				}, [ 'modern checkout', 'classic checkout', 'cart' ] );

				configure();
				const page = await toCheckout( { viewport: { width: 1600, height: 4000 }, reducedMotion: 'reduce' } );
				await address( page, 'shipping', DHAKA );
				await type( page, 'billing_email', 'mohammad.abdur.rahman.chowdhury@example-company.com' );
				await page.check( '#createaccount' ).catch( () => {} );
				await type( page, 'account_password', 'a-Long-Pass-1234' );
				await placeOrder( page );
				check( 'order received: the address is there', await page.locator( '.kcp-order-overview__item.email' ).count(), 1 );

				for ( const width of [ 320, 390, 600, 900, 1160 ] ) {
					await boxed( page, width );
					check( `order received, ${ width }px`, await page.evaluate( probe ), [] );
				}
			} );
		} finally {
			php( `
				WC_Tax::_delete_tax_rate( ${ rate } );
				wp_delete_post( wc_get_coupon_id_by_code( 'e2e-large-loyal-customers' ), true );
				require_once ABSPATH . 'wp-admin/includes/user.php';
				$user = get_user_by( 'email', 'mohammad.abdur.rahman.chowdhury@example-company.com' );
				$user && wp_delete_user( $user->ID );` );
		}
	},

	async 'layout: colours can be read, also on a dark design'() {
		const dark = { color_page_bg: '#111827', color_content_bg: '#111827', color_summary_bg: '#1f2937', color_text: '#f3f4f6', color_heading: '#ffffff', color_text_muted: '#cbd5e1', color_summary_text: '#f3f4f6', color_summary_muted: '#cbd5e1', color_border: '#374151', color_input_bg: '#1f2937', color_accent: '#93c5fd', color_error: '#fca5a5', color_success: '#86efac' };

		for ( const [ name, design ] of [ [ 'default', {} ], [ 'dark', dark ] ] ) {
			configure( { design } );
			const page = await toCheckout();
			await page.fill( '[data-kcp-coupon-input]', 'nosuchcode' );
			await page.click( '[data-kcp-coupon-apply]' );
			await settled( page );
			await page.click( '#place_order' );
			await page.waitForSelector( '.woocommerce-error, .is-error' );
			await settled( page );
			check( `${ name }: hard to read`, await page.evaluate( () => {
				const canvas = document.createElement( 'canvas' ).getContext( '2d', { willReadFrequently: true } );
				const rgba = ( colour ) => {
					canvas.clearRect( 0, 0, 1, 1 );
					canvas.fillStyle = colour;
					canvas.fillRect( 0, 0, 1, 1 );
					return [ ...canvas.getImageData( 0, 0, 1, 1 ).data ];
				};
				const light = ( colour ) => colour.slice( 0, 3 ).map( ( part ) => part / 255 ).map( ( part ) => part <= .03928 ? part / 12.92 : ( ( part + .055 ) / 1.055 ) ** 2.4 ).reduce( ( sum, part, index ) => sum + part * [ .2126, .7152, .0722 ][ index ], 0 );
				const behind = ( node ) => {
					for ( ; node; node = node.parentElement ) {
						const colour = rgba( getComputedStyle( node ).backgroundColor );
						if ( colour[ 3 ] > 250 ) {
							return colour;
						}
					}
					return [ 255, 255, 255 ];
				};
				return [ '.woocommerce-error li', '.woocommerce-error a', '.checkout-inline-error-message', '.kcp-coupon__feedback', '.kcp-gateway__fields p', '.kcp-section__title', '.kcp-field label', '.order-total td' ].flatMap( ( part ) => {
					const node = [ ...document.querySelectorAll( `.kcp-page ${ part }` ) ].find( ( item ) => item.offsetHeight );
					if ( ! node ) {
						return [];
					}
					const [ a, b ] = [ light( rgba( getComputedStyle( node ).color ) ), light( behind( node ) ) ];
					const contrast = ( Math.max( a, b ) + .05 ) / ( Math.min( a, b ) + .05 );
					return contrast < 4.5 ? [ `${ part } ${ contrast.toFixed( 2 ) }` ] : [];
				} );
			} ), [] );
			await page.context().close();
		}
	},

	async 'checkout: by keyboard'() {
		configure( { checkout: { layout_mode: 'modern' }, marketing: { enabled: true } } );
		const page = await toCheckout();
		await settled( page );
		await page.fill( '[data-kcp-coupon-input]', 'nosuchcode' );
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Enter' );
		await settled( page );
		check( 'after a wrong code the focus is in the code field', await page.evaluate( () => document.activeElement.hasAttribute( 'data-kcp-coupon-input' ) ), true );

		const unmarked = await page.evaluate( () => [ ...document.querySelectorAll( '.kcp-page input[type=checkbox], .kcp-page input[type=radio]' ) ].filter( ( box ) => box.offsetHeight && box.checkVisibility() ).filter( ( box ) => {
			box.focus( { focusVisible: true } );
			const style = getComputedStyle( box );
			return box === document.activeElement && ( 'none' === style.outlineStyle || parseFloat( style.outlineWidth ) < 2 );
		} ).map( ( box ) => box.id ) );
		check( 'boxes without a mark when they have the focus', unmarked, [] );

		const phone = await toCheckout( { viewport: { width: 390, height: 844 } } );

		if ( await phone.evaluate( () => CSS.supports( 'reading-flow', 'flex-visual' ) ) ) {
			const seen = [];
			await phone.evaluate( () => {
				document.body.tabIndex = -1;
				document.body.focus();
			} );

			for ( let step = 0; step < 60 && ! seen.includes( 'billing_email' ); step++ ) {
				await phone.keyboard.press( 'Tab' );
				seen.push( await phone.evaluate( () => document.activeElement.matches( '[data-kcp-summary-toggle], .kcp-summary__toggle' ) ? 'summary' : document.activeElement.id ) );
			}

			check( 'on a phone: the order summary, which is on top, comes first', seen.filter( ( item ) => [ 'summary', 'billing_email' ].includes( item ) ), [ 'summary', 'billing_email' ] );
		}
	},

	async 'layout: switches at the breakpoint setting'() {
		const columns = ( page ) => page.evaluate( () => {
			const [ main, aside ] = [ '.kcp-checkout__main', '.kcp-checkout__aside' ].map( ( part ) => document.querySelector( part ).getBoundingClientRect() );
			return aside.left >= main.right - 1 ? 2 : 1;
		} );

		for ( const [ breakpoint, expected ] of [ [ 900, [ 1, 2 ] ], [ 1100, [ 1, 1 ] ] ] ) {
			configure( { checkout: { layout_mode: 'modern' }, design: { mobile_breakpoint: breakpoint } } );
			const page = await toCheckout( { viewport: { width: 1600, height: 2000 } } );
			const seen = [];

			for ( const width of [ 900, 1000 ] ) {
				await boxed( page, width );
				seen.push( await columns( page ) );
			}

			check( `columns at 900px and 1000px with ${ breakpoint }px`, seen, expected );
		}
	},

	async 'layout: keeps its width where a page builder shrinks to fit'() {
		const parents = {
			'flex item': '<div style="display:flex"><div></div></div>',
			'inline block': '<div style="display:inline-block"></div>',
			'float': '<div style="float:left"></div>',
			'table cell': '<table style="border:0;border-spacing:0"><tr><td style="border:0;padding:0"></td></tr></table>',
			'absolute': '<div style="position:absolute"></div>',
			'fit content': '<div style="width:fit-content"></div>',
		};

		configure();

		for ( const [ width, expected ] of [ [ 1440, 1160 ], [ 375, 375 ] ] ) {
			const page = await toCheckout( { viewport: { width, height: 2000 } } );

			for ( const [ parent, html ] of Object.entries( parents ) ) {
				check( `${ parent } on ${ width }px`, await page.evaluate( ( markup ) => {
					const root = document.querySelector( '.kcp-page' );
					const stage = document.createElement( 'div' );
					stage.innerHTML = markup;
					document.body.style.margin = 0;
					document.body.prepend( stage );
					[ ...stage.querySelectorAll( '*' ) ].pop().append( root );
					return Math.round( root.getBoundingClientRect().width );
				}, html ), expected );
			}
		}
	},

	async 'layout: phones, and browsers that measure the screen instead'() {
		// Safari before 18.4 and Chrome before 132 skip the container rules. Making the test for
		// them fail puts this browser in their place.
		const older = async ( page ) => page.route( /kcp-(frontend|design)[^/]*\.css/, async ( route ) => {
			const response = await route.fetch();
			await route.fulfill( { response, body: ( await response.text() ).replaceAll( /writing-mode:\s*sideways-lr/g, 'writing-mode: none-such' ) } );
		} );

		for ( const [ label, prepare ] of [ [ 'now', undefined ], [ 'older', older ] ] ) {
			await eachLayout( { viewport: { width: 375, height: 4000 }, reducedMotion: 'reduce', prepare }, async ( page, name ) => {
				check( `${ name }, ${ label }`, await page.evaluate( probe ), [] );

				if ( 'modern checkout' === name ) {
					check( `${ name }, ${ label }: measured by`, await page.evaluate( () => getComputedStyle( document.querySelector( '.kcp-fit' ) ).containerType ), 'now' === label ? 'inline-size' : 'normal' );
					check( `${ name }, ${ label }: the summary comes first`, await page.evaluate( () => document.querySelector( '.kcp-checkout__aside' ).getBoundingClientRect().top < document.querySelector( '.kcp-checkout__main' ).getBoundingClientRect().top ), true );
				}
			} );
		}
	},

	async 'layout: custom CSS from earlier versions keeps working'() {
		const rgb = 'rgb(1, 2, 3)';
		configure( { design: { custom_css: `
			.kcp-place-order__button { background: ${ rgb }; border-radius: 30px; text-transform: uppercase }
			#order_review { padding: 20px }
			.kcp-summary__toggle { background: ${ rgb }; padding: 14px; border-radius: 10px }
			.kcp-checkout__grid { display: grid; grid-template-columns: 3fr 2fr }
			.kcp-cart__grid { display: grid; grid-template-columns: 2fr 1fr }
			.kcp-cart-item { background: ${ rgb } }
			.kcp-cart__grand-total { background: ${ rgb } }
			.kcp-orders .kcp-button { background: ${ rgb } }
			h2 { font-size: 40px }` } } );
		const columns = ( page ) => page.evaluate( () => ( document.querySelector( '.kcp-fit' ).clientWidth > 900 ? 'grid' : 'flex' ) );
		const style = ( page, selector, ...names ) => page.evaluate( ( [ from, list ] ) => list.map( ( name ) => getComputedStyle( document.querySelector( from ) ).getPropertyValue( name ) ), [ selector, names ] );

		for ( const theme of [ 'storefront', 'twentytwentyone' ].filter( ( name ) => existsSync( join( themes, name ) ) ) ) {
			wp( 'theme', 'activate', theme );

			for ( const width of [ 1280, 390 ] ) {
				const at = `${ theme }, ${ width } pixels`;
				const page = await toCheckout( { viewport: { width, height: 900 } } );
				check( `${ at }: button`, await style( page, '#place_order', 'background-color', 'border-top-left-radius', 'text-transform' ), [ rgb, '30px', 'uppercase' ] );
				check( `${ at }: order summary`, await style( page, '#order_review', 'padding-top' ), [ '20px' ] );
				check( `${ at }: a rule for every h2 leaves the titles alone`, await style( page, '.kcp-section__title', 'font-size' ), [ '17px' ] );
				check( `${ at }: columns only where there is room`, await style( page, '.kcp-checkout__grid', 'display' ), [ await columns( page ) ] );

				if ( 390 === width ) {
					await page.click( '.kcp-summary__toggle' );
					check( `${ at }: the summary bar after a tap`, await style( page, '.kcp-summary__toggle', 'background-color', 'padding-top', 'border-top-left-radius' ), [ rgb, '14px', '10px' ] );
				}

				await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
				check( `${ at }: cart`, [ ...await style( page, '.kcp-cart-item', 'background-color' ), ...await style( page, '.kcp-cart__grand-total', 'background-color' ) ], [ rgb, rgb ] );
				check( `${ at }: cart columns`, await style( page, '.kcp-cart__grid', 'display' ), [ await columns( page ) ] );
				await page.context().close();
			}

			// WooCommerce's own styles for Twenty Twenty-One set this button with !important.
			if ( 'twentytwentyone' !== theme ) {
				const page = await signIn( await visitor(), 'shopper', 'shopperpass' );
				await page.goto( `${ base }/k-myaccount/orders/`, { waitUntil: 'networkidle' } );
				check( `${ theme }: button in the list of orders`, await style( page, '.kcp-orders .kcp-button', 'background-color' ), [ rgb ] );
				await page.context().close();
			}
		}

		wp( 'theme', 'activate', 'twentytwentyone' );
	},

	async 'layout: a theme that paints every button and writes every label in capitals'() {
		const theme = 'body button, body .button { background: rgb(9, 9, 200) !important; color: rgb(255, 255, 255) !important; transition: none !important } body label { text-transform: uppercase; letter-spacing: 3px } body input[type=number] { width: 100% !important }';
		const style = ( page, selector, ...names ) => page.evaluate( ( [ from, list ] ) => list.map( ( name ) => getComputedStyle( document.querySelector( from ) ).getPropertyValue( name ) ), [ selector, names ] );
		const [ painted, clear ] = [ 'rgb(9, 9, 200)', 'rgba(0, 0, 0, 0)' ];

		for ( const on of [ false, true ] ) {
			configure( { design: { style_isolation: on } } );
			const at = on ? 'with extra protection' : 'without it';
			const page = await toCheckout( { viewport: { width: 390, height: 900 } } );
			await page.addStyleTag( { content: theme } );
			check( `${ at }: names of the choices`, await style( page, '.kcp-radio-card__title', 'text-transform', 'letter-spacing' ), [ 'none', 'normal' ] );
			check( `${ at }: the line above the summary`, await style( page, '.kcp-summary__toggle', 'background-color' ), [ clear ] );
			check( `${ at }: "Log in"`, await style( page, '.kcp-signin-toggle', 'background-color' ), [ clear ] );
			check( `${ at }: the order button is the theme's`, await style( page, '#place_order', 'background-color' ), [ painted ] );

			await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
			await page.addStyleTag( { content: theme } );
			check( `${ at }: plus and minus`, await style( page, '.kcp-qty__button', 'background-color' ), [ clear ] );
			check( `${ at }: the quantity`, await style( page, '.kcp-qty input.qty', 'width' ), [ '56px' ] );
			check( `${ at }: plus and minus can be read`, await style( page, '.kcp-qty__button', 'color' ).then( ( [ colour ] ) => 'rgb(255, 255, 255)' !== colour ), true );
			await page.context().close();
		}
	},

	async 'layout: custom CSS has the last word'() {
		configure( { design: { custom_css: '.kcp-page .kcp-button { background: rgb(1, 2, 3); }\n@media (min-width: 1px) { .kcp-section__title, h2.kcp-none { color: rgb(4, 5, 6) } }' } } );
		const page = await toCheckout();
		check( 'button and title', await page.evaluate( () => [ getComputedStyle( document.querySelector( '#place_order' ) ).backgroundColor, getComputedStyle( document.querySelector( '.kcp-section__title' ) ).color ] ), [ 'rgb(1, 2, 3)', 'rgb(4, 5, 6)' ] );
		await page.context().close();

		// The parts that the plugin protects from the rules of themes.
		// Not picture(): WooCommerce's placeholder brings a size of its own in the tag.
		const image = php( "$file = wp_upload_bits( 'kcp-e2e-own.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) )['file']; echo wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'KCP E2E own' ), $file );" );
		const pictured = php( `$p = new WC_Product_Simple(); $p->set_name( 'E2E pictured' ); $p->set_regular_price( '30' ); $p->set_image_id( ${ image } ); echo $p->save();` );
		configure( { design: { custom_css: `
			.kcp-page input[type="checkbox"], .kcp-page input[type="radio"] { appearance: none; border: 2px solid #0f766e; border-radius: 6px }
			.kcp-cart__table { background: rgb(1, 2, 3); }
			.kcp-orders td { color: rgb(4, 5, 6); }
			.kcp-mini-cart__media img { width: 72px; height: 72px; }` } } );

		try {
			const shop = await signIn( await visitor(), 'shopper', 'shopperpass' );
			const style = ( selector, name ) => shop.locator( selector ).first().evaluate( ( node, key ) => getComputedStyle( node )[ key ], name );
			php( `$o = wc_create_order( array( 'customer_id' => get_user_by( 'login', 'shopper' )->ID ) ); $o->add_product( wc_get_product( ${ product } ) ); $o->calculate_totals(); $o->save();` );
			await shop.goto( `${ base }/?add-to-cart=${ pictured }` );
			await shop.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
			check( 'the table of the cart', await style( '.kcp-cart__table', 'backgroundColor' ), 'rgb(1, 2, 3)' );
			await shop.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
			check( 'round buttons', [ await style( '#payment input[type=radio]', 'appearance' ), await style( '#payment input[type=radio]', 'borderTopWidth' ) ], [ 'none', '2px' ] );
			await shop.goto( `${ base }/k-myaccount/orders/`, { waitUntil: 'networkidle' } );
			check( 'the list of orders', await style( '.kcp-orders td', 'color' ), 'rgb(4, 5, 6)' );
			await withPage( '[kanzoo_mini_cart]', async ( url ) => {
				await shop.goto( url, { waitUntil: 'networkidle' } );
				check( 'pictures in the mini cart', [ await style( '.kcp-mini-cart__media img:not([style])', 'width' ), await style( '.kcp-mini-cart__media img:not([style])', 'height' ) ], [ '72px', '72px' ] );
			} );
		} finally {
			// Out of the cart too: a product that is gone makes WooCommerce write the cart again at the next login.
			php( `$user = get_user_by( 'login', 'shopper' )->ID; delete_user_meta( $user, '_woocommerce_persistent_cart_1' ); $GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->prefix . 'woocommerce_sessions', array( 'session_key' => $user ) ); wp_delete_post( ${ pictured }, true ); wp_delete_attachment( ${ image }, true );` );
		}
	},

	async 'checkout: a discount code being typed survives a refresh of the totals'() {
		configure();
		php( `if ( ! wc_get_coupon_id_by_code( 'e2e10' ) ) { $c = new WC_Coupon(); $c->set_code( 'e2e10' ); $c->set_discount_type( 'percent' ); $c->set_amount( 10 ); $c->save(); }` );
		const page = await toCheckout();
		await settled( page );
		const field = page.locator( '[data-kcp-coupon-input]' );
		const refreshed = () => page.evaluate( () => new Promise( ( done ) => {
			window.jQuery( document.body ).one( 'updated_checkout', () => window.setTimeout( done, 50 ) );
			window.jQuery( document.body ).trigger( 'update_checkout' );
		} ) );

		await field.click();
		await page.keyboard.type( 'e2e' );
		await refreshed();
		check( 'text kept, still typing', await page.evaluate( () => [ document.querySelector( '[data-kcp-coupon-input]' ).value, document.activeElement.matches( '[data-kcp-coupon-input]' ) ] ), [ 'e2e', true ] );
		await page.keyboard.type( '10' );
		check( 'goes on where it was', await field.inputValue(), 'e2e10' );

		await page.click( '#billing_email' );
		await refreshed();
		check( 'text kept, focus left where the shopper went', await page.evaluate( () => [ document.querySelector( '[data-kcp-coupon-input]' ).value, document.activeElement.id ] ), [ 'e2e10', 'billing_email' ] );

		const before = ( await shown( page ) ).total;
		await field.press( 'Enter' );
		await page.waitForSelector( '[data-kcp-coupon-remove]' );
		await settled( page );
		check( 'accepted, and the field is empty again', [ ( await shown( page ) ).total < before, await field.inputValue() ], [ true, '' ] );
		await refreshed();
		check( 'stays empty', await field.inputValue(), '' );
		await field.fill( 'nonsense' );
		await field.press( 'Enter' );
		await page.waitForSelector( '.kcp-coupon__feedback.is-error' );
		await settled( page );
		check( 'a wrong code can be corrected', [ await field.inputValue(), await page.locator( '.kcp-coupon__feedback' ).innerText() !== '' ], [ 'nonsense', true ] );
		check( 'no script errors', page.errors, [] );
	},

	async 'checkout: the order summary on a phone opens and closes, and needs no JavaScript to be seen'() {
		const phone = { viewport: { width: 390, height: 844 } };
		const state = ( page ) => page.evaluate( () => {
			const top = ( selector ) => document.querySelector( selector ).getBoundingClientRect().top;
			const toggle = document.querySelector( '[data-kcp-summary-toggle]' );
			return {
				position: top( '[data-kcp-summary]' ) < top( '#billing_email' ) ? 'above' : 'below',
				button: Boolean( toggle.offsetHeight ),
				says: toggle.getAttribute( 'aria-expanded' ),
				open: Boolean( document.querySelector( '#order_review table' ).offsetHeight ),
			};
		} );

		for ( const [ mode, start ] of [
			[ 'collapsed', { position: 'above', button: true, says: 'false', open: false } ],
			[ 'expanded', { position: 'above', button: true, says: 'true', open: true } ],
		] ) {
			configure( { checkout: { mobile_summary: mode } } );
			const page = await toCheckout( phone );
			check( `${ mode }: as it starts`, await state( page ), start );
			await page.click( '[data-kcp-summary-toggle]' );
			check( `${ mode }: after a tap`, await state( page ), { ...start, says: String( ! start.open ), open: ! start.open } );
			await settled( page );
			await page.evaluate( () => window.jQuery( document.body ).trigger( 'update_checkout' ) );
			await settled( page );
			check( `${ mode }: still so after a refresh`, ( await state( page ) ).open, ! start.open );
			await page.click( '[data-kcp-summary-toggle]' );
			check( `${ mode }: and back`, await state( page ), start );
			await page.context().close();
			const plain = await toCheckout( { ...phone, javaScriptEnabled: false } );
			check( `${ mode }: visible without JavaScript`, await plain.locator( '#order_review table' ).isVisible(), true );
			await plain.context().close();
		}

		configure( { checkout: { mobile_summary: 'static' } } );
		check( 'always visible: at the end, no button', await state( await toCheckout( phone ) ), { position: 'below', button: false, says: 'true', open: true } );
	},

	async 'checkout: an order summary taller than the screen shows its total'() {
		configure();
		const page = await toCheckout( { viewport: { width: 1280, height: 1100 } } );
		const place = () => page.evaluate( async () => {
			window.scrollTo( { top: 1800, behavior: 'instant' } );
			await new Promise( ( done ) => window.setTimeout( done, 200 ) );
			const panel = document.querySelector( '.kcp-summary--sticky' ).getBoundingClientRect();
			return { top: Math.round( panel.top ), below: Math.round( window.innerHeight - panel.bottom ), fits: panel.height + 48 <= window.innerHeight };
		} );
		await page.evaluate( () => {
			// A long form, so there is something to scroll past.
			document.querySelector( '.kcp-checkout__main' ).style.minHeight = '3000px';
		} );
		const roomy = await place();
		check( 'one that fits stays at the top', [ roomy.fits, roomy.top ], [ true, 24 ] );
		await page.setViewportSize( { width: 1280, height: 360 } );
		const low = await place();
		check( 'a taller one stays with its end in view', [ low.fits, low.below ], [ false, 24 ] );
	},

	async 'checkout: every missing field is reported once, and can be reached'() {
		for ( const checkout of [ { layout_mode: 'modern' }, { layout_mode: 'modern', name_mode: 'full' }, { layout_mode: 'classic' } ] ) {
			configure( { checkout } );
			const page = await toCheckout();
			await page.click( '#place_order' );
			await page.waitForSelector( '.woocommerce-error li' );
			const report = await page.evaluate( () => [ ...document.querySelectorAll( '.woocommerce-NoticeGroup-checkout .woocommerce-error li' ) ].map( ( item ) => ( {
				field: item.dataset.id || '',
				text: item.innerText.trim(),
				reachable: ! item.dataset.id || Boolean( document.getElementById( item.dataset.id )?.closest( '.form-row, label' )?.offsetHeight ),
			} ) ) );
			const name = Object.values( checkout ).join( ', ' );
			check( `${ name }: some are missing`, report.length > 3, true );
			check( `${ name }: none twice`, report.length, new Set( report.map( ( { text } ) => text.replace( /^(Billing|Shipping) /, '' ) ) ).size );
			check( `${ name }: every one is on screen`, report.filter( ( { reachable } ) => ! reachable ), [] );
			await page.context().close();
		}
	},

	async 'checkout: without JavaScript the bill has no parts of an earlier address'() {
		const saved = { first_name: 'Old', last_name: 'Name', address_1: '1 Old Road', address_2: 'Flat 3', city: 'Dhaka', state: 'BD-13', postcode: '1212', country: 'BD', phone: '01711111111' };
		php( `$id = get_user_by( 'login', 'shopper' )->ID; foreach ( ${ phpArray( saved ) } as $k => $v ) { update_user_meta( $id, 'billing_' . $k, $v ); update_user_meta( $id, 'shipping_' . $k, $v ); } global $wpdb; $wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => $id ) );` );

		try {
			configure( { checkout: { layout_mode: 'modern' } } );
			const page = await signIn( await visitor( { javaScriptEnabled: false } ), 'shopper', 'shopperpass' );
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( `${ base }/k-checkout/` );
			check( 'the earlier address is filled in', await page.inputValue( '#shipping_address_2' ), 'Flat 3' );
			await page.fill( '#shipping_address_2', '' );
			await page.fill( '#shipping_address_1', '9 New Road' );
			await page.check( '#payment_method_cod', { force: true } );
			await page.click( '#place_order' );
			await page.waitForURL( /order-received/ );
			check( 'billing address', JSON.parse( php( `$o = wc_get_order( ${ lastOrder().id } ); echo wp_json_encode( array( $o->get_billing_first_name(), $o->get_billing_address_1(), $o->get_billing_address_2() ) );` ) ), [ 'Old', '9 New Road', '' ] );
		} finally {
			php( `$id = get_user_by( 'login', 'shopper' )->ID; foreach ( array_keys( ${ phpArray( saved ) } ) as $k ) { delete_user_meta( $id, 'billing_' . $k ); delete_user_meta( $id, 'shipping_' . $k ); }` );
		}
	},

	async 'checkout: without JavaScript the totals can be updated first'() {
		for ( const layout of [ 'modern', 'classic' ] ) {
			for ( const names of [ 'first_last', 'full' ] ) {
				configure( { checkout: { layout_mode: layout, name_mode: names } } );
				const page = await toCheckout( { javaScriptEnabled: false } );
				const at = 'classic' === layout ? 'billing' : 'shipping';
				await page.fill( '#billing_email', 'ada@example.com' );

				for ( const [ field, value ] of Object.entries( { ...( 'full' === names ? { full_name: 'Ada Rahman' } : { first_name: 'Ada', last_name: 'Rahman' } ), address_1: '12 Lake Road', city: 'Dhaka', postcode: '1212' } ) ) {
					await page.fill( `[name="${ at }_${ field }"]`, value );
				}

				await page.fill( `#${ await phoneField( page ) }`, '01700000000' );

				await page.selectOption( `[name="${ at }_state"]`, 'BD-13' );
				await page.click( '[name="woocommerce_checkout_update_totals"]' );
				await page.waitForLoadState();
				check( `${ layout }, ${ names }: no error for what is filled in`, await page.locator( '.woocommerce-error li, .is-error' ).allInnerTexts(), [] );
				check( `${ layout }, ${ names }: the same name fields`, await page.locator( `[name="${ at }_full_name"]` ).count(), 'full' === names ? 1 : 0 );
				await page.check( '#payment_method_cod', { force: true } );
				await page.click( '#place_order' );
				await page.waitForLoadState();
				check( `${ layout }, ${ names }: ordered`, [ /order-received/.test( page.url() ), await page.locator( '.woocommerce-error li, .is-error' ).allInnerTexts() ], [ true, [] ] );
				await page.context().close();
			}
		}
	},

	async 'checkout: the terms box can be ticked, and only then the order goes through'() {
		const old = wp( 'option', 'get', 'woocommerce_terms_page_id' );
		wp( 'option', 'update', 'woocommerce_terms_page_id', '2' );

		/** Presses the middle of the box, or its text, like a hand would, whatever lies on top. */
		const press = async ( page, on, finger ) => {
			const point = await page.evaluate( ( name ) => {
				const target = document.querySelector( name );
				target.scrollIntoView( { block: 'center', behavior: 'instant' } );
				const box = target.getBoundingClientRect();
				return [ box.left + Math.min( 9, box.width / 2 ), box.top + Math.min( 9, box.height / 2 ) ];
			}, on );
			await ( finger ? page.touchscreen.tap( ...point ) : page.mouse.click( ...point ) );
			return page.isChecked( '#terms' );
		};
		const text = '.woocommerce-terms-and-conditions-checkbox-text';

		try {
			for ( const layout_mode of [ 'modern', 'classic' ] ) {
				configure( { checkout: { layout_mode } } );
				const phone = await toCheckout( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );
				await settled( phone );
				check( `${ layout_mode }: with a finger, on the box and on the text`, [ await press( phone, '#terms', true ), await press( phone, text, true ) ], [ true, false ] );

				const page = await toCheckout();
				await address( page, 'modern' === layout_mode ? 'shipping' : 'billing', DHAKA );
				await type( page, 'billing_email', 'terms@example.com' );
				const refused = await placeOrder( page );
				check( `${ layout_mode }: not ticked`, [ refused.placed, refused.problems.length ], [ false, 1 ] );
				check( `${ layout_mode }: with the mouse`, [ await press( page, '#terms' ), await press( page, text ), await press( page, text ) ], [ true, false, true ] );
				const accepted = await placeOrder( page );
				check( `${ layout_mode }: ticked`, [ accepted.placed, accepted.problems ], [ true, [] ] );
			}

			const order = JSON.parse( php( `$o = wc_create_order(); $o->add_product( wc_get_product( ${ product } ) ); $o->set_billing_email( 'terms@example.com' ); $o->calculate_totals(); $o->save(); echo wp_json_encode( array( 'id' => $o->get_id(), 'url' => $o->get_checkout_payment_url() ) );` ) );
			const page = await visitor();
			await page.goto( order.url, { waitUntil: 'networkidle' } );
			check( 'pay for order: with the mouse', await press( page, '#terms' ), true );
			await page.click( 'label[for=payment_method_cod]' );
			await page.click( '#place_order' );
			await page.waitForURL( /order-received/ );
			check( 'pay for order: paid', php( `echo wc_get_order( ${ order.id } )->get_status();` ), 'processing' );
		} finally {
			wp( 'option', 'update', 'woocommerce_terms_page_id', old || '' );
		}
	},

	async 'checkout: payment providers can show their logo, their fields and their errors'() {
		const plugins = join( site, 'wp-content/mu-plugins' );
		const file = join( plugins, 'kcp-e2e-gateway.php' );
		const pixel = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
		mkdirSync( plugins, { recursive: true } );

		// A card provider as the large ones do it: logos in the page, fields in a frame from its
		// own server, a script that checks the card first and stops the order when it is refused.
		writeFileSync( file, `<?php
			add_action( 'plugins_loaded', static function () {
				class KCP_E2E_Gateway extends WC_Payment_Gateway {
					public function __construct() {
						$this->id = 'kcp_e2e'; $this->title = 'Test card'; $this->has_fields = true; $this->enabled = 'yes'; $this->supports = array( 'products' );
					}
					public function get_icon() {
						return '<svg class="e2e-svg" viewBox="0 0 24 16" width="24" height="16"><rect width="24" height="16"/></svg><img class="e2e-img" src="${ pixel }" alt="Card" width="24" height="16">';
					}
					public function payment_fields() {
						echo '<p class="form-row form-row-wide e2e-number"><label for="e2e-frame">Card number</label><span id="e2e-frame" style="display:block;height:40px;background:#fff"></span></p>'
							. '<p class="form-row e2e-choice"><input type="radio" id="e2e-a" name="e2e_kind" value="a"><label for="e2e-a">Debit card</label><br><input type="radio" id="e2e-b" name="e2e_kind" value="b"><label for="e2e-b">Credit card</label></p>'
							. '<p class="form-row e2e-save"><label for="e2e-save"><input type="checkbox" id="e2e-save" name="e2e_save" value="1"> Save this card</label></p>';
					}
					public function process_payment( $id ) {
						$order = wc_get_order( $id ); $order->update_meta_data( '_e2e', wc_clean( ( $_POST['e2e_kind'] ?? '' ) . ( $_POST['e2e_save'] ?? '' ) ) ); $order->payment_complete();
						return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
					}
				}
			} );
			add_filter( 'woocommerce_payment_gateways', static fn( $all ) => array_merge( $all, array( 'KCP_E2E_Gateway' ) ) );
			add_action( 'wp_footer', static function () {
				echo '<script>jQuery( function ( $ ) { window.e2eRefuse = true; $( "form.checkout" ).on( "checkout_place_order_kcp_e2e", function () { if ( window.e2eRefuse ) { $( ".e2e-number" ).append( "<b class=e2e-refused>Your card was refused.</b>" ); return false; } } ); } );</script>';
			}, 99 );` );

		try {
			for ( const layout_mode of [ 'modern', 'classic' ] ) {
				configure( { checkout: { layout_mode, button_show_total: true } } );
				const page = await toCheckout();
				await address( page, 'modern' === layout_mode ? 'shipping' : 'billing', DHAKA );
				await type( page, 'billing_email', 'card@example.com' );
				await page.click( 'label[for=payment_method_kcp_e2e]' );
				await settled( page );

				const drawn = await page.evaluate( () => {
					const box = ( name ) => document.querySelector( name ).getBoundingClientRect();
					const apart = ( a, b ) => a.bottom <= b.top + 1 || b.bottom <= a.top + 1 || a.right <= b.left + 1 || b.right <= a.left + 1;
					return {
						logos: [ Math.round( box( '.e2e-svg' ).width ), document.querySelector( '.e2e-img' )?.naturalWidth ],
						label: apart( box( '.e2e-number label' ), box( '#e2e-frame' ) ),
						choices: apart( box( 'label[for=e2e-a]' ), box( 'label[for=e2e-b]' ) ),
						button: [ document.querySelector( '#place_order' ).innerText, getComputedStyle( document.querySelector( '#place_order' ), '::after' ).content.replace( /[^0-9.,]/g, '' ) ],
						total: document.querySelector( '.order-total .woocommerce-Price-amount' ).innerText.replace( /[^0-9.,]/g, '' ),
					};
				} );
				check( `${ layout_mode }: logos, label above its field, choices apart`, [ drawn.logos, drawn.label, drawn.choices ], [ [ 24, 1 ], true, true ] );
				check( `${ layout_mode }: the button has its text and the total`, drawn.button, [ 'Pay now', drawn.total ] );

				await page.locator( 'label[for=e2e-b]' ).click();
				await page.locator( '#e2e-save' ).click();
				await page.click( '#place_order' );
				await page.waitForSelector( '.e2e-refused' );
				await page.waitForTimeout( 300 );
				check( `${ layout_mode }: after a refused card the button can be pressed again`, await page.evaluate( () => [ document.querySelector( '#place_order' ).classList.contains( 'is-loading' ), getComputedStyle( document.querySelector( '#place_order' ) ).pointerEvents ] ), [ false, 'auto' ] );

				await page.evaluate( () => {
					window.e2eRefuse = false;
					window.e2eBusy = false;
					const button = document.querySelector( '#place_order' );
					new MutationObserver( () => {
						window.name = String( window.name || button.classList.contains( 'is-loading' ) && 'none' !== getComputedStyle( button, '::before' ).content );
					} ).observe( button, { attributes: true } );
				} );
				await page.click( '#place_order' );
				await page.waitForURL( /order-received/, { timeout: 20000 } );
				check( `${ layout_mode }: a spinner while the order is sent`, await page.evaluate( () => window.name ), 'true' );
				check( `${ layout_mode }: the provider gets the choices`, php( `echo wc_get_order( ${ lastOrder().id } )->get_meta( '_e2e' );` ), 'b1' );
				await page.context().close();
			}
		} finally {
			rmSync( file );
		}
	},

	async 'checkout: a billing field the shop asks for is on screen in every setting'() {
		const plugins = join( site, 'wp-content/mu-plugins' );
		const file = join( plugins, 'kcp-e2e-field.php' );
		mkdirSync( plugins, { recursive: true } );
		writeFileSync( file, `<?php
			add_filter( 'woocommerce_checkout_fields', static function ( $fields ) {
				$fields['billing']['billing_national_id'] = array( 'label' => 'National ID', 'required' => true, 'priority' => 120, 'class' => array( 'form-row-wide' ) );
				unset( $fields['shipping']['shipping_company'] );
				return $fields;
			} );` );

		try {
			for ( const checkout of [ ...[ 'same_default', 'different_default', 'hidden_same', 'always_full', 'wc_default' ].map( ( billing_mode ) => ( { layout_mode: 'modern', billing_mode } ) ), { layout_mode: 'classic' } ] ) {
				configure( { checkout } );
				const page = await toCheckout();
				const name = checkout.billing_mode || 'classic';
				const separate = await page.locator( '#billing_first_name' ).isVisible();
				check( `${ name }: shown once`, [ await page.locator( '#billing_national_id' ).isVisible(), await page.locator( '[name=billing_national_id]' ).count() ], [ true, 1 ] );

				if ( ! separate ) {
					check( `${ name }: an optional part of the address stays hidden`, await page.locator( '#billing_company' ).isVisible().catch( () => false ), false );
				}

				if ( await page.locator( '#shipping_first_name' ).isVisible() ) {
					await address( page, 'shipping', DHAKA );
				}

				if ( separate ) {
					await address( page, 'billing', DHAKA );
				}

				await type( page, 'billing_email', 'id@example.com' );
				await type( page, 'billing_national_id', '1234' );
				const { problems, placed, order } = await placeOrder( page );
				check( `${ name }: ordered`, [ problems, placed, php( `echo wc_get_order( ${ order.id } )->get_meta( '_billing_national_id' );` ) ], [ [], true, '1234' ] );
				await page.context().close();
			}
		} finally {
			rmSync( file );
		}
	},

	async 'checkout: with delivery to the billing address only, the delivery method can be chosen'() {
		wp( 'option', 'update', 'woocommerce_ship_to_destination', 'billing_only' );

		try {
			for ( const layout_mode of [ 'modern', 'classic' ] ) {
				configure( { checkout: { layout_mode } } );
				const page = await toCheckout();
				check( `${ layout_mode }: one group of choices`, [ await page.locator( '[name="shipping_method[0]"]' ).count(), await page.locator( '.kcp-shipping-methods' ).count() ], [ 1, 1 ] );
				await address( page, 'billing', { ...DHAKA, state: 'Chattogram', city: 'Chattogram' } );
				await type( page, 'billing_email', 'only@example.com' );
				const { display, problems, placed, order } = await placeOrder( page );
				check( `${ layout_mode }: priced for it`, [ problems, placed, display.delivery, order.total ], [ [], true, 120, display.total ] );
				await page.context().close();
			}
		} finally {
			wp( 'option', 'update', 'woocommerce_ship_to_destination', 'billing' );
		}
	},

	async 'checkout: a WooCommerce checkout elsewhere in the shop keeps its own look'() {
		configure();
		const id = php( "echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E plain', 'post_content' => '[woocommerce_checkout]' ) );" );

		try {
			const page = await toCheckout();
			await page.goto( `${ base }/?page_id=${ id }`, { waitUntil: 'networkidle' } );
			await settled( page );
			await page.evaluate( () => window.jQuery( document.body ).trigger( 'update_checkout' ) );
			await settled( page );
			check( 'no Kanzoo parts after a refresh', await page.evaluate( () => [ document.querySelectorAll( 'form.checkout [class*="kcp-"]' ).length, document.querySelectorAll( '#place_order' ).length ] ), [ 0, 1 ] );
			await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
			await page.evaluate( () => window.jQuery( document.body ).trigger( 'update_checkout' ) );
			await settled( page );
			check( 'and back again', await contents( page ), COMPLETE );

			// Both open at once: each form keeps to itself, whichever was opened last.
			const other = await page.context().newPage();
			await other.goto( `${ base }/?page_id=${ id }`, { waitUntil: 'networkidle' } );

			for ( const [ name, tab ] of [ [ 'Kanzoo', page ], [ 'WooCommerce', other ], [ 'Kanzoo', page ] ] ) {
				await tab.bringToFront();
				await tab.evaluate( () => window.jQuery( document.body ).trigger( 'update_checkout' ) );
				await settled( tab );
				check( `two tabs, ${ name }: parts and delivery options`, await tab.evaluate( () => [ !! document.querySelector( '#payment.kcp-payment' ), !! document.querySelector( '.woocommerce-checkout-review-order-table.kcp-summary__table' ), new Set( [ ...document.querySelectorAll( '[name^="shipping_method"]' ) ].map( ( item ) => item.value ) ).size === document.querySelectorAll( '[name^="shipping_method"]' ).length ] ), [ 'Kanzoo' === name, 'Kanzoo' === name, true ] );
			}

			await page.close();
			await other.bringToFront();
			await address( other, 'billing', DHAKA );
			await type( other, 'billing_email', 'two@example.com' );
			await type( other, 'billing_phone', '01700000001' );
			await other.evaluate( () => document.querySelector( '#ship-to-different-address-checkbox' ).click() );
			await address( other, 'shipping', CHICAGO );
			await settled( other );
			const { problems, order } = await placeOrder( other );
			check( 'WooCommerce checkout: the typed billing address is kept', [ problems, order.billing, order.delivery ], [ [], 'BD/BD-13', 'US/IL' ] );
		} finally {
			php( `wp_delete_post( ${ id }, true );` );
		}
	},

	async 'checkout: a shop that requires an account lets customers sign in'() {
		await withOptions( { woocommerce_enable_guest_checkout: 'no', woocommerce_enable_signup_and_login_from_checkout: 'no', woocommerce_enable_checkout_login_reminder: 'yes' }, async () => {
			for ( const layout_mode of [ 'modern', 'classic' ] ) {
				configure( { checkout: { layout_mode, show_signin: false } } );
				const page = await toCheckout();
				check( `${ layout_mode }: one form, open`, [ await page.locator( 'form.login' ).count(), await page.locator( '#username' ).isVisible(), await page.locator( 'form.checkout' ).count() ], [ 1, true, 0 ] );
				await page.fill( '#username', 'shopper' );
				await page.fill( '#password', 'shopperpass' );
				await Promise.all( [ page.waitForNavigation(), page.click( 'button[name=login]' ) ] );
				await page.waitForLoadState( 'networkidle' );
				check( `${ layout_mode }: then the checkout`, await contents( page ), COMPLETE );
				await page.context().close();
			}

			wp( 'option', 'update', 'woocommerce_enable_checkout_login_reminder', 'no' );
			const page = await toCheckout();
			check( 'reminders switched off: a button to the account page below the form', await page.locator( '.kcp-page a.kcp-button' ).getAttribute( 'href' ), `${ base }/k-myaccount/` );
		} );
	},

	async 'checkout: agreement to the shop policies stays ticked, and is asked only where it is shown'() {
		for ( const layout_mode of [ 'modern', 'classic' ] ) {
			configure( { checkout: { layout_mode }, legal: { show_message: true, require_consent: true } } );
			const page = await toCheckout();
			await address( page, 'modern' === layout_mode ? 'shipping' : 'billing', DHAKA );
			await type( page, 'billing_email', 'agree@example.com' );
			const refused = await placeOrder( page );
			check( `${ layout_mode }: not ticked`, [ refused.placed, refused.problems.length ], [ false, 1 ] );
			await page.click( 'label[for=kcp_legal_consent] .kcp-checkbox__label', { position: { x: 5, y: 5 } } );
			await page.evaluate( () => window.jQuery( document.body ).trigger( 'update_checkout' ) );
			await settled( page );
			check( `${ layout_mode }: ticked after a refresh`, await page.isChecked( '#kcp_legal_consent' ), true );
			const accepted = await placeOrder( page );
			check( `${ layout_mode }: ordered`, [ accepted.placed, accepted.problems, '' !== php( `echo wp_json_encode( wc_get_order( ${ accepted.order.id } )->get_meta( '_kcp_legal_consent' ) );` ).replace( /^""$/, '' ) ], [ true, [], true ] );
			await page.context().close();
		}

		await withPage( '[woocommerce_checkout]', async ( url ) => {
			const page = await visitor();
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( url, { waitUntil: 'networkidle' } );
			await address( page, 'billing', DHAKA );
			await type( page, 'billing_email', 'plain@example.com' );
			const { placed, problems } = await placeOrder( page );
			check( 'a checkout without the box', [ placed, problems ], [ true, [] ] );
		} );
	},

	async 'checkout: discount codes'() {
		php( "foreach ( array( 'e2e-mine' ) as $code ) { $c = new WC_Coupon( $code ); $c->set_discount_type( 'percent' ); $c->set_amount( 10 ); $c->set_email_restrictions( array( 'ada@example.com' ) ); $c->save(); }" );

		try {
			for ( const theme of usable( 'twentytwentyone', 'twentytwentytwo' ) ) {
				wp( 'theme', 'activate', theme );
				configure();
				const page = await toCheckout();
				const apply = async ( code ) => {
					await page.fill( '[data-kcp-coupon-input]', code );
					await page.click( '[data-kcp-coupon-apply]' );
					await settled( page );
					return page.evaluate( () => [ document.querySelector( '[data-kcp-coupon-feedback]' ).className.replace( /.*is-/, '' ), document.querySelector( '[data-kcp-coupon-input]' ).value, document.querySelectorAll( '.cart-discount' ).length ] );
				};
				check( `${ theme }: a wrong code is an error, and stays to be corrected`, await apply( 'nosuchcode' ), [ 'error', 'nosuchcode', 0 ] );
				await type( page, 'billing_email', 'ada@example.com' );
				check( `${ theme }: a code for one customer`, ( await apply( 'e2e-mine' ) ).slice( 1 ), [ '', 1 ] );
				await page.context().close();
			}
		} finally {
			wp( 'theme', 'activate', 'twentytwentyone' );
			php( "wp_delete_post( wc_get_coupon_id_by_code( 'e2e-mine' ), true );" );
		}
	},

	async 'checkout: a discount code that brings free delivery'() {
		const ids = php( `
			$c = new WC_Coupon( 'e2e-freeship' );
			$c->set_free_shipping( true );
			$c->save();
			foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
				$zone = new WC_Shipping_Zone( $zone['id'] );
				$id = $zone->add_shipping_method( 'free_shipping' );
				update_option( "woocommerce_free_shipping_{$id}_settings", array( 'title' => 'Free delivery', 'requires' => 'coupon' ) );
				echo $zone->get_id() . ':' . $id . ' ';
			}
			WC_Cache_Helper::get_transient_version( 'shipping', true );` );

		try {
			for ( const layout_mode of [ 'modern', 'classic' ] ) {
				configure( { checkout: { layout_mode } } );
				const page = await toCheckout();
				await address( page, 'modern' === layout_mode ? 'shipping' : 'billing', DHAKA );
				await type( page, 'billing_email', 'free@example.com' );
				await settled( page );
				const chosen = () => page.evaluate( () => document.querySelector( '[name="shipping_method[0]"]:checked, [name="shipping_method[0]"][type=hidden]' ).value.split( ':' )[ 0 ] );
				const before = [ await chosen(), ( await shown( page ) ).delivery ];
				await page.fill( '[data-kcp-coupon-input]', 'e2e-freeship' );
				await page.click( '[data-kcp-coupon-apply]' );
				await settled( page );
				check( `${ layout_mode }: chosen at once`, [ before, await chosen() ], [ [ 'flat_rate', 60 ], 'free_shipping' ] );
				await page.click( '[data-kcp-coupon-remove]' );
				await settled( page );
				check( `${ layout_mode }: and paid again without the code`, [ await chosen(), ( await shown( page ) ).delivery ], before );
				await page.fill( '[data-kcp-coupon-input]', 'e2e-freeship' );
				await page.click( '[data-kcp-coupon-apply]' );
				await settled( page );
				const { placed, order } = await placeOrder( page );
				check( `${ layout_mode }: ordered`, [ placed, order.shipping ], [ true, 0 ] );
				await page.context().close();
			}
		} finally {
			php( `
				foreach ( array_filter( explode( ' ', '${ ids }' ) ) as $pair ) { list( $zone, $id ) = explode( ':', $pair ); ( new WC_Shipping_Zone( (int) $zone ) )->delete_shipping_method( (int) $id ); }
				wp_delete_post( wc_get_coupon_id_by_code( 'e2e-freeship' ), true );
				WC_Cache_Helper::get_transient_version( 'shipping', true );` );
		}
	},

	async 'checkout: "please log in" in an error opens the sign in form'() {
		await withOptions( { woocommerce_enable_guest_checkout: 'no', woocommerce_enable_signup_and_login_from_checkout: 'yes' }, async () => {
			const email = php( "echo get_user_by( 'login', 'shopper' )->user_email;" );

			for ( const [ layout_mode, show_signin ] of [ [ 'modern', true ], [ 'classic', true ], [ 'modern', false ] ] ) {
				configure( { checkout: { layout_mode, show_signin } } );
				const page = await toCheckout();
				await address( page, 'modern' === layout_mode ? 'shipping' : 'billing', DHAKA );
				await type( page, 'billing_email', email );
				await type( page, 'modern' === layout_mode ? 'shipping_phone' : 'billing_phone', '01700000000' );
				await page.locator( '#account_password' ).fill( 'a-Long-Pass-1234' ).catch( () => {} );
				await settled( page );
				await page.click( '#place_order' );
				await page.waitForSelector( '.kcp-page a.showlogin' );
				await settled( page );

				if ( show_signin ) {
					await page.click( '.kcp-page a.showlogin' );
					await page.waitForTimeout( 600 );
					check( `${ layout_mode }: open, ready to type`, await page.evaluate( () => [ !! document.querySelector( '#username' ).offsetHeight, document.activeElement.id, document.querySelector( '[data-kcp-login-toggle]' ).getAttribute( 'aria-expanded' ) ] ), [ true, 'username', 'true' ] );
					await page.click( '[data-kcp-login-toggle]' );
					await page.click( '[data-kcp-login-toggle]' );
					check( `${ layout_mode }: the Log in button still works`, await page.locator( '#username' ).isVisible(), true );
				} else {
					await Promise.all( [ page.waitForNavigation(), page.click( '.kcp-page a.showlogin' ) ] );
					check( 'without a form on the page: to the account page', new URL( page.url() ).pathname, '/k-myaccount/' );
				}

				await page.context().close();
			}
		} );
	},

	async 'order received: an order that is not paid is not called confirmed'() {
		configure();
		const urls = JSON.parse( php( `
			$urls = array();
			foreach ( array( 'pending', 'cancelled', 'processing', 'on-hold' ) as $status ) {
				$o = wc_create_order();
				$o->add_product( wc_get_product( ${ product } ) );
				$o->set_billing_first_name( 'Ada' );
				$o->set_billing_email( 'ada@example.com' );
				$o->set_payment_method( 'bacs' );
				$o->calculate_totals();
				$o->set_status( $status );
				$o->save();
				$urls[ $status ] = $o->get_checkout_order_received_url();
			}
			echo wp_json_encode( $urls );` ) );
		const page = await visitor();

		for ( const [ status, expected ] of Object.entries( { pending: [ false, true ], cancelled: [ false, false ], processing: [ true, false ], 'on-hold': [ false, false ] } ) ) {
			await page.goto( urls[ status ], { waitUntil: 'networkidle' } );
			check( `${ status }: called confirmed, and can be paid`, await page.evaluate( () => [ /is confirmed/.test( document.querySelector( '.kcp-thankyou__head' ).innerText ), !! document.querySelector( '.order-actions-button.pay' ) ] ), expected );
		}

		await page.goto( urls.pending, { waitUntil: 'networkidle' } );
		await Promise.all( [ page.waitForNavigation(), page.click( '.order-actions-button.pay' ) ] );
		check( 'the Pay link', await page.locator( '#order_review #place_order' ).count(), 1 );
	},

	async 'checkout: an address without delivery is not called free'() {
		// Only the shop's own country has a delivery method.
		const zone = php( `
			$zone = new WC_Shipping_Zone( 0 );
			foreach ( $zone->get_shipping_methods() as $method ) { echo $method->id; }` );

		await withPlugin( `add_filter( 'woocommerce_package_rates', static fn( $rates, $package ) => 'US' === $package['destination']['country'] ? array() : $rates, 10, 2 );`, async () => {
			for ( const layout_mode of [ 'modern', 'classic' ] ) {
				configure( { checkout: { layout_mode } } );
				const page = await toCheckout();
				await address( page, 'modern' === layout_mode ? 'shipping' : 'billing', CHICAGO );
				await settled( page );
				check( `${ layout_mode }: said so`, await page.evaluate( () => [ document.querySelectorAll( '[name="shipping_method[0]"]' ).length, document.querySelector( '.kcp-summary__shipping td' ).innerText.trim() ] ), [ 0, 'Not available for this address' ] );
				await page.context().close();
			}
		} );
		check( 'the store was left as it was', php( `
			$zone = new WC_Shipping_Zone( 0 );
			foreach ( $zone->get_shipping_methods() as $method ) { echo $method->id; }` ), zone );
	},

	async 'checkout: a billing address saved in the account is offered again'() {
		configure();

		await withAddresses( async ( save, id ) => {
			save( OFFICE, HOME );
			const page = await signIn( await visitor(), 'shopper', 'shopperpass' );
			await page.goto( `${ base }/?add-to-cart=${ product }` );

			for ( const time of [ 'first', 'second' ] ) {
				await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
				await settled( page );

				if ( 'first' === time ) {
					// Like WooCommerce's own Checkout block: "same" is no default when it is not true.
					const field = await phoneField( page );
					check( 'the saved address is chosen when it is another one', [ await page.isChecked( '#kcp_billing_same_no' ), await billed( page ), await page.inputValue( `#${ field }` ) ], [ true, [ 'US', 'IL', '1 Main St', 'Chicago' ], 'billing_phone' === field ? OFFICE.phone : '' ] );
					await page.click( 'label[for=kcp_billing_same_yes]' );
					await settled( page );
				}

				check( `${ time } visit: same as delivery is chosen, and used`, [ await page.isChecked( '#kcp_billing_same_yes' ), await billed( page ) ], [ true, [ 'BD', 'BD-13', '402 Sapphire Heights', 'Dhaka' ] ] );
				await page.click( 'label[for=kcp_billing_same_no]' );
				await settled( page );
				check( `${ time } visit: another address, the saved one`, await billed( page ), [ 'US', 'IL', '1 Main St', 'Chicago' ] );
				await page.click( 'label[for=kcp_billing_same_yes]' );
				await settled( page );
			}

			configure( { checkout: { name_mode: 'full' } } );
			save( { ...OFFICE, first_name: 'Ada', last_name: 'Office' }, HOME );
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
			await settled( page );
			check( 'with one field for the name', await page.inputValue( '#billing_full_name' ), 'Ada Office' );
			const phone = () => php( `$o = wc_get_order( ${ lastOrder().id } ); echo $o->get_billing_phone() . '|' . get_user_meta( ${ id }, 'billing_phone', true ) . '|' . get_user_meta( ${ id }, 'billing_address_1', true );` );

			// Nothing is touched but the button.
			const { placed, problems, order } = await placeOrder( page );
			check( 'ordered with it, and still in the account', [ placed, problems, order.billing, order.delivery, await phone() ], [ true, [], 'US/IL', 'BD/BD-13', '01700000000|01700000000|1 Main St' ] );

			// The usual account: one address, and a phone number that WooCommerce keeps with the bill.
			configure();
			save( { ...HOME, phone: '01711000000' }, HOME );
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
			await settled( page );
			check( 'one address: same is chosen, with the phone number', [ await page.isChecked( '#kcp_billing_same_yes' ), await page.inputValue( `#${ await phoneField( page ) }` ) ], [ true, '01711000000' ] );
			const second = await placeOrder( page );
			check( 'and the number is kept', [ second.placed, await phone() ], [ true, '01711000000|01711000000|402 Sapphire Heights' ] );

			// A guest has nothing saved: the copy of the delivery address is a better start than nothing.
			const guest = await toCheckout();
			await address( guest, 'shipping', DHAKA );
			await guest.click( 'label[for=kcp_billing_same_no]' );
			await settled( guest );
			check( 'a guest starts from the delivery address', await billed( guest ), [ 'BD', 'BD-13', '402 Sapphire Heights', 'Dhaka' ] );
		} );
	},

	async 'checkout: a new address is kept when the page is opened again'() {
		await withAddresses( async ( save ) => {
			for ( const layout_mode of [ 'classic', 'modern' ] ) {
				configure( { checkout: { layout_mode } } );
				save( { ...HOME, phone: '01700000000' }, HOME );
				const prefix = 'classic' === layout_mode ? 'billing' : 'shipping';
				const page = await signIn( await visitor(), 'shopper', 'shopperpass' );
				await page.goto( `${ base }/?add-to-cart=${ product }` );
				await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
				await settled( page );
				await type( page, `${ prefix }_address_1`, 'New Street 99' );
				await type( page, `${ prefix }_city`, 'Agrabad' );
				await pick( page, `${ prefix }_state`, 'Chattogram' );
				await settled( page );
				await page.goto( `${ base }/k-cart/` );
				await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
				await settled( page );
				check( `${ layout_mode }: still there`, await page.evaluate( ( part ) => [ 'address_1', 'city', 'state' ].map( ( name ) => document.getElementById( `${ part }_${ name }` ).value ), prefix ), [ 'New Street 99', 'Agrabad', 'BD-10' ] );
				const { placed, order } = await placeOrder( page );
				check( `${ layout_mode }: ordered to it`, [ placed, order.shipping, php( `echo wc_get_order( ${ order.id } )->get_shipping_address_1();` ) ], [ true, 120, 'New Street 99' ] );
				await page.context().close();
			}
		} );
	},

	async 'checkout: billing and delivery in countries with and without states'() {
		const toAustria = "add_filter( 'woocommerce_package_rates', static fn( $rates, $package ) => 'AT' === $package['destination']['country'] ? array( 'post' => new WC_Shipping_Rate( 'post', 'Post', 500 ) ) : $rates, 10, 2 );";

		await withPlugin( toAustria, () => withAddresses( async ( save ) => {
			configure();
			save( OFFICE, VIENNA );
			const page = await signIn( await visitor(), 'shopper', 'shopperpass' );
			await page.goto( `${ base }/?add-to-cart=${ product }` );

			for ( const time of [ 'first', 'second' ] ) {
				await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
				await settled( page );
				check( `${ time } visit: the choice`, await page.isChecked( '#kcp_billing_same_no' ), 'first' === time );
				await page.click( 'label[for=kcp_billing_same_yes]' );
				await settled( page );
				await page.click( 'label[for=kcp_billing_same_no]' );
				await settled( page );
				check( `${ time } visit: the saved billing address`, await billed( page ), [ 'US', 'IL', '1 Main St', 'Chicago' ] );
				await page.click( 'label[for=kcp_billing_same_yes]' );
				await settled( page );
			}

			// The hidden billing country still says US, where a state is required.
			for ( const [ name, billing, delivery, expected ] of [ [ 'US and Austria', OFFICE, VIENNA, 'AT/' ], [ 'Austria and US', VIENNA, OFFICE, 'US/IL' ] ] ) {
				save( { ...billing, phone: '01700000000' }, delivery );
				const plain = await signIn( await visitor( { javaScriptEnabled: false } ), 'shopper', 'shopperpass' );
				await plain.goto( `${ base }/?add-to-cart=${ product }` );
				await plain.goto( `${ base }/k-checkout/` );
				await plain.locator( '#kcp_billing_same_yes' ).check( { force: true } );
				await plain.locator( '#payment_method_cod' ).check( { force: true } );
				const before = lastOrder().id;
				await plain.click( '#place_order' );
				await plain.waitForLoadState();
				const order = lastOrder();
				check( `without JavaScript, ${ name }`, [ order.id !== before, await plain.locator( '.woocommerce-error li, .is-error' ).allInnerTexts(), order.billing ], [ true, [], expected ] );
				await plain.context().close();
			}
		} ) );
	},

	async 'checkout: a billing form that does not take the delivery address'() {
		configure();
		const requests = async ( page, seconds ) => {
			page.ajax.length = 0;
			await page.waitForTimeout( seconds * 1000 );
			return page.ajax.length;
		};

		// What checkout field editors do. WooCommerce accepts the name of a district as well as its code.
		for ( const [ name, code ] of Object.entries( {
			'a text box': "$f['shipping']['shipping_state']['type'] = 'text';",
			'an own list': "$f['shipping']['shipping_state'] = array_merge( $f['shipping']['shipping_state'], array( 'type' => 'select', 'options' => array( '' => 'Choose', 'Dhaka' => 'Dhaka', 'Chattogram' => 'Chattogram' ) ) );",
		} ) ) {
			await withPlugin( `add_filter( 'woocommerce_checkout_fields', static function ( $f ) { ${ code } return $f; }, 100 );`, async () => {
				const page = await toCheckout();
				await type( page, 'billing_email', 'ada@example.com' );

				for ( const [ field, value ] of Object.entries( { first_name: 'Ada', last_name: 'Rahman', address_1: '1 Lake Road', city: 'Dhaka', postcode: '1212' } ) ) {
					await type( page, `shipping_${ field }`, value );
				}

				await type( page, await phoneField( page ), '01700000000' );

				await ( 'a text box' === name ? type( page, 'shipping_state', 'Dhaka' ) : page.selectOption( '#shipping_state', 'Dhaka' ) );
				await settled( page );
				check( `district as ${ name }: no requests while nothing happens`, await requests( page, 4 ), 0 );
				const { placed, problems, order } = await placeOrder( page );
				check( `district as ${ name }: ordered`, [ placed, problems, order.billing, order.delivery ], [ true, [], 'BD/BD-13', 'BD/BD-13' ] );
				await page.context().close();
			} );
		}

		await withPlugin( `
			add_filter( 'pre_option_woocommerce_allowed_countries', static fn() => 'specific' );
			add_filter( 'pre_option_woocommerce_specific_allowed_countries', static fn() => array( 'BD' ) );
			add_filter( 'pre_option_woocommerce_ship_to_countries', static fn() => 'all' );`, async () => {
			const page = await toCheckout();
			await type( page, 'shipping_first_name', 'Ada' );
			await pick( page, 'shipping_country', 'Austria' );
			await settled( page );
			await type( page, 'shipping_address_1', 'Ring 1' );
			const phone = await phoneField( page );
			await page.click( `#${ phone }` );
			await page.keyboard.type( '+43 1 23 45 67 89', { delay: 200 } );
			check( 'delivery abroad: typing is not interrupted', [ await page.inputValue( `#${ phone }` ), await page.evaluate( () => document.activeElement.id ) ], [ '+43 1 23 45 67 89', phone ] );
			await page.click( 'label[for=kcp_billing_same_no]' );
			await settled( page );
			check( 'delivery abroad: the billing form starts with the country the shop sells to', await page.inputValue( '#billing_country' ), 'BD' );
			await page.context().close();
		} );
	},

	async 'checkout: fields a shop took out or added'() {
		configure();

		await withPlugin( "add_filter( 'woocommerce_checkout_fields', static function ( $f ) { unset( $f['shipping']['shipping_state'] ); return $f; } );", async () => {
			const page = await toCheckout();
			await type( page, 'billing_email', 'ada@example.com' );
			await pick( page, 'shipping_country', 'United States' );
			await settled( page );

			for ( const [ field, value ] of Object.entries( { first_name: 'Ada', last_name: 'Rahman', address_1: '1 Main St', city: 'Chicago', postcode: '60601' } ) ) {
				await type( page, `shipping_${ field }`, value );
			}

			await type( page, await phoneField( page ), '01700000000' );

			await pick( page, 'billing_state', 'Illinois' );
			await settled( page );
			check( 'no state in the delivery address: the list follows the country', [ await page.inputValue( '#billing_state' ), await page.locator( '.kcp-billing-own-fields #billing_state' ).count(), await duplicates( page ) ], [ 'IL', 1, [] ] );
			const { placed, problems, order } = await placeOrder( page );
			check( 'no state in the delivery address: ordered', [ placed, problems, order.billing ], [ true, [], 'US/IL' ] );
			await page.context().close();
		} );

		await withPlugin( "add_filter( 'woocommerce_checkout_fields', static function ( $f ) { $f['shipping']['shipping_email'] = array( 'label' => 'Recipient email', 'type' => 'email', 'required' => false, 'priority' => 120 ); return $f; } );", async () => {
			const page = await toCheckout();
			await address( page, 'shipping', DHAKA );
			await settled( page );
			await page.click( '#place_order' );
			await page.waitForSelector( '.woocommerce-error li, .is-error' );
			check( "a field for the recipient's email: the customer's own is the one missing", await page.evaluate( () => [ ...document.querySelectorAll( '.woocommerce-NoticeGroup-checkout li, .woocommerce-error li' ) ].map( ( item ) => item.querySelector( 'a' )?.getAttribute( 'href' ) || `#${ item.dataset.id }` ).filter( ( href, i, all ) => all.indexOf( href ) === i ) ), [ '#billing_email' ] );
			await type( page, 'billing_email', 'buyer@example.com' );
			await type( page, 'shipping_email', 'friend@example.com' );
			await pick( page, 'shipping_state', 'Sylhet' );
			await settled( page );
			const { placed, problems, order } = await placeOrder( page );
			check( "a field for the recipient's email: the customer keeps their own", [ placed, problems, php( `echo wc_get_order( ${ order.id } )->get_billing_email();` ) ], [ true, [], 'buyer@example.com' ] );
			await page.context().close();
		} );
	},

	async 'checkout: options given in the shortcode survive a refresh'() {
		configure();
		await withPage( '[kanzoo_checkout button_text="Send my order" show_coupon="no"]', async ( url ) => {
			const page = await visitor();
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( url, { waitUntil: 'networkidle' } );
			const read = () => page.evaluate( () => [ document.querySelector( '#place_order' ).innerText, document.querySelectorAll( '[data-kcp-coupon-input]' ).length ] );
			await settled( page );
			check( 'as given', await read(), [ 'Send my order', 0 ] );
			await page.click( 'label[for=payment_method_cod]' );
			await page.evaluate( () => window.jQuery( document.body ).trigger( 'update_checkout' ) );
			await settled( page );
			check( 'after a refresh', await read(), [ 'Send my order', 0 ] );
			await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
			await settled( page );
			check( 'not on another page', await read(), [ 'Pay now', 1 ] );
		} );
	},

	async 'checkout: the parts of an address are in the order of the country'() {
		const read = ( page, prefix ) => page.evaluate( ( start ) => [ ...document.querySelectorAll( `[id^=${ start }_][id$=_field]` ) ].filter( ( row ) => row.offsetHeight ).map( ( row ) => row.id.slice( start.length + 1, -6 ) ).filter( ( part ) => [ 'country', 'address_1', 'city', 'postcode' ].includes( part ) ).join( ' ' ), prefix );

		for ( const [ layout_mode, prefix, home, germany ] of [
			[ 'modern', 'shipping', 'country address_1 city postcode', 'country address_1 postcode city' ],
			[ 'classic', 'billing', 'country address_1 city postcode', 'country address_1 postcode city' ],
		] ) {
			configure( { checkout: { layout_mode } } );
			const page = await toCheckout();
			check( `${ layout_mode }: at home`, await read( page, prefix ), home );
			await page.evaluate( ( field ) => {
				const select = document.getElementById( field );
				select.add( new Option( 'Germany', 'DE' ) );
				window.jQuery( select ).val( 'DE' ).trigger( 'change' );
			}, `${ prefix }_country` );
			await settled( page );
			check( `${ layout_mode }: in Germany`, await read( page, prefix ), await page.evaluate( () => /"DE"|\\"DE\\"/.test( window.wc_address_i18n_params.locale ) ) ? germany : home );
			await page.context().close();
		}
	},

	async 'checkout: what plugins add to delivery methods, quantities and messages is shown'() {
		await withPlugin( `
			add_filter( 'woocommerce_cart_shipping_method_full_label', static fn( $label ) => $label . ' <em>(arrives in 2 days)</em>' );
			add_filter( 'woocommerce_thankyou_order_received_text', static fn( $text ) => $text . ' <a class="e2e-faq" href="/faq/">Questions?</a>' );
			add_action( 'init', static function () { remove_filter( 'woocommerce_stock_amount', 'intval' ); add_filter( 'woocommerce_stock_amount', 'floatval' ); }, 0 );`, async () => {
			configure();
			const page = await visitor();
			await page.goto( `${ base }/?add-to-cart=${ product }&quantity=1.5` );
			await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
			check( 'delivery method', await page.evaluate( () => document.querySelector( '.kcp-shipping-methods .kcp-radio-card__body' ).innerText.split( '\n' ).at( -1 ) ), '(arrives in 2 days)' );
			check( 'quantity', await page.evaluate( () => document.querySelector( '.kcp-line__badge' ).innerText ), '1.5' );
			await address( page, 'shipping', DHAKA );
			await type( page, 'billing_email', 'extra@example.com' );
			const { order } = await placeOrder( page );
			check( 'order received', [ await page.locator( 'h1 .e2e-faq' ).innerText(), await page.locator( '.kcp-thankyou__title' ).innerText() ], [ 'Questions?', 'Thank you. Your order is confirmed. Questions?' ] );

			php( `
				$order = wc_get_order( ${ order.id } );
				$item  = current( $order->get_items() );
				wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => 1, 'line_items' => array( $item->get_id() => array( 'qty' => 0.5, 'refund_total' => 1, 'refund_tax' => array() ) ) ) );` );
			await page.reload( { waitUntil: 'networkidle' } );
			check( 'after a refund of a part', await page.evaluate( () => [ document.querySelector( '.product-quantity del' )?.innerText, document.querySelector( '.product-quantity ins' )?.innerText ] ), [ '1.5', '1' ] );
		} );
	},

	async 'order received: a guest sees the address, and nobody else does'() {
		configure( { tracking: { show_addresses: true } } );
		const page = await toCheckout();
		await address( page, 'shipping', DHAKA );
		await type( page, 'billing_email', 'where@example.com' );
		const { order } = await placeOrder( page );
		const url = page.url();
		const sees = ( where ) => where.evaluate( () => document.body.innerText.includes( '402 Sapphire Heights' ) );
		check( 'the guest who ordered', await sees( page ), true );

		const stranger = await visitor();
		await stranger.goto( url.replace( /key=[^&]+/, 'key=wc_order_wrong' ) );
		check( 'without the right key', await sees( stranger ), false );
		await stranger.goto( `${ base }/k-track/` );
		await stranger.fill( '#orderid', String( order.id ) );
		await stranger.fill( '#order_email', 'where@example.com' );
		await Promise.all( [ stranger.waitForNavigation(), stranger.click( 'form.track_order button[type=submit]' ) ] );
		check( 'on the tracking page', [ await stranger.locator( '.kcp-order-details' ).count(), await sees( stranger ) ], [ 1, false ] );
	},

	async 'pages: replacing a page that holds the WooCommerce Checkout block'() {
		const themesHere = usable( 'twentytwentyone', 'twentytwentytwo' );

		try {
			for ( const content of [ '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout"></div><!-- /wp:woocommerce/checkout -->', '<p>Old checkout</p>' ] ) {
				await withPage( content, ( url, id ) => withOptions( { woocommerce_checkout_page_id: id, kcp_page_mode: 'content' }, async () => {
					for ( const theme of themesHere ) {
						wp( 'theme', 'activate', theme );
						configure();
						const name = `${ theme }, ${ content.startsWith( '<!--' ) ? 'block' : 'text' }`;
						const page = await visitor();
						await page.goto( `${ base }/?add-to-cart=${ product }` );
						await page.goto( url, { waitUntil: 'networkidle' } );
						check( `${ name }: complete, and nothing added to it`, [ await contents( page ), await page.evaluate( () => [ document.querySelectorAll( '.kcp-checkout__inner > p, .kcp-checkout__inner > br, form.checkout br' ).length, document.body.innerText.includes( 'Old checkout' ) ] ) ], [ COMPLETE, [ 0, false ] ] );
						await address( page, 'shipping', { ...DHAKA, state: 'Chattogram', city: 'Chattogram' } );
						await type( page, 'billing_email', 'content@example.com' );
						const { display, problems, order, placed } = await placeOrder( page );
						check( `${ name }: charged what was shown`, [ problems, placed, display.delivery, order.total ], [ [], true, 120, display.total ] );
						await page.context().close();
					}
				} ) );
			}
		} finally {
			wp( 'theme', 'activate', 'twentytwentyone' );
		}
	},

	async 'checkout: works on a page that is not the WooCommerce checkout page'() {
		configure();
		const pages = JSON.parse( php( `echo wp_json_encode( array_map( static fn( $s ) => wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E extra ' . $s, 'post_name' => 'e2e-extra-' . $s, 'post_content' => '[kanzoo_' . $s . ']' ) ), array( 'checkout', 'cart' ) ) );` ) );

		try {
			const page = await visitor();
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			const response = await page.goto( `${ base }/?page_id=${ pages[ 0 ] }`, { waitUntil: 'networkidle' } );
			check( 'WooCommerce loads its checkout script', await page.evaluate( () => Boolean( window.wc_checkout_params ) ), true );
			check( 'not kept by caches', /no-store|no-cache/.test( response.headers()[ 'cache-control' ] || '' ), true );
			await address( page, 'shipping', { ...DHAKA, state: 'Chattogram', city: 'Chattogram' } );
			await settled( page );
			check( 'the delivery price follows the district', ( await shown( page ) ).delivery, 120 );
			await type( page, 'billing_email', 'extra@example.com' );
			const { display, problems, placed, order } = await placeOrder( page );
			check( 'the order goes through', [ problems, placed, order.total ], [ [], true, display.total ] );

			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( `${ base }/?page_id=${ pages[ 1 ] }`, { waitUntil: 'networkidle' } );
			check( 'the cart has its script too', await page.evaluate( () => Boolean( window.wc_cart_params ) ), true );
			await page.goto( base, { waitUntil: 'networkidle' } );
			check( 'an ordinary page has neither', await page.evaluate( () => [ Boolean( window.wc_checkout_params ), Boolean( window.wc_cart_params ) ] ), [ false, false ] );
		} finally {
			php( `foreach ( array( ${ pages.join( ', ' ) } ) as $id ) { wp_delete_post( $id, true ); }` );
		}
	},

	async 'cart: the shipping calculator can be found and used'() {
		configure( { cart: { show_shipping_calculator: true } } );
		wp( 'option', 'update', 'woocommerce_enable_shipping_calc', 'yes' );
		const page = await visitor();
		await page.goto( `${ base }/?add-to-cart=${ product }` );
		await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
		const state = () => page.evaluate( () => {
			const button = document.querySelector( '.shipping-calculator-button' );
			return [ Boolean( button?.offsetHeight ), button?.getAttribute( 'aria-expanded' ), Boolean( document.querySelector( '.kcp-shipping-calc__fields' )?.offsetHeight ) ];
		} );
		check( 'button there, fields closed', await state(), [ true, 'false', false ] );
		await page.click( '.shipping-calculator-button' );
		await page.waitForTimeout( 800 );
		check( 'opens', await state(), [ true, 'true', true ] );
		await pick( page, 'calc_shipping_country', 'Bangladesh' );
		await pick( page, 'calc_shipping_state', 'Chattogram' );
		await page.click( '[name=calc_shipping]' );
		await page.waitForTimeout( 500 );
		await page.waitForLoadState( 'networkidle' );
		await page.waitForFunction( () => ! document.querySelector( '.blockUI, .processing' ) );
		check( 'the price follows', ( await shown( page ) ).delivery, 120 );
		check( 'the products are not listed with the delivery option', await page.locator( '.kcp-radio-card__meta' ).count(), 0 );
		check( 'and it is still there', ( await state() )[ 0 ], true );
		check( 'no script errors', page.errors, [] );
		wp( 'option', 'update', 'woocommerce_enable_shipping_calc', 'no' );
	},

	async 'layout: on a touch screen nothing zooms and nothing is too small to tap'() {
		const phone = { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true };
		await eachLayout( phone, async ( page, name ) => {
			const found = await page.evaluate( () => {
				const list = [];
				const label = ( node ) => `${ node.tagName.toLowerCase() }.${ [ ...node.classList ].join( '.' ) }#${ node.id }`;

				for ( const node of document.querySelectorAll( '.kcp-page :is(input, select, textarea, button, .select2-selection, .kcp-button, .kcp-link, .kcp-remove, .kcp-card__link, .kcp-orders__number, .kcp-checkbox, .kcp-radio-card):not([type=hidden], [type=radio], [type=checkbox], :disabled)' ) ) {
					if ( ! node.offsetHeight || node.offsetWidth < 3 || node.closest( '.screen-reader-text' ) ) {
						continue;
					}
					if ( node.matches( 'input, select, textarea, .select2-selection' ) && parseFloat( getComputedStyle( node ).fontSize ) < 16 ) {
						list.push( `small text: ${ label( node ) }` );
					}
					if ( node.matches( '.select2-hidden-accessible' ) ) {
						continue;
					}

					node.scrollIntoView( { block: 'center', behavior: 'instant' } );
					const box = node.getBoundingClientRect();
					const reaches = ( x, y ) => {
						const hit = document.elementFromPoint( x, y );
						return Boolean( hit ) && ( node.contains( hit ) || hit.control === node );
					};
					const middle = box.left + box.width / 2;

					if ( ! reaches( middle, box.top + 3 ) || ! reaches( middle, box.bottom - 3 ) ) {
						list.push( `covered: ${ label( node ) } by ${ label( document.elementFromPoint( middle, box.top + 3 ) || document.body ) }` );
						continue;
					}

					let height = box.height;
					for ( let step = 1; step < 14 && reaches( middle, box.top - step ); step++ ) {
						height++;
					}
					for ( let step = 0; step < 14 && reaches( middle, box.bottom + step ); step++ ) {
						height++;
					}
					if ( height < 32 ) {
						list.push( `${ Math.round( height ) }px high: ${ label( node ) }` );
					}
				}

				return [ ...new Set( list ) ];
			} );
			check( name, found, [] );
		} );
	},

	async 'preview: the real page, at the width of a real screen'() {
		for ( const mode of [ 'modern', 'classic' ] ) {
			configure( { checkout: { layout_mode: mode } } );
			const page = await settingsScreen( 'checkout' );
			const seen = {};

			for ( const width of [ 1280, 820, 390 ] ) {
				await page.click( `[data-kcp-preview-width="${ width }"]` );
				await page.waitForTimeout( 500 );
				seen[ width ] = await inPreview( page, () => {
					const [ main, aside ] = [ [ '.kcp-checkout__main', '.kcp-classic__main' ], [ '.kcp-checkout__aside', '.kcp-classic__panel' ] ].map( ( names ) => document.querySelector( names.join( ',' ) ).getBoundingClientRect() );
					return [ innerWidth, aside.left >= main.right - 1 ? 2 : 1, document.documentElement.scrollWidth <= innerWidth ];
				} );
			}

			check( `${ mode }: width, columns, nothing cut off`, seen, { 390: [ 390, 1, true ], 820: [ 820, 1, true ], 1280: [ 1280, 2, true ] } );
			check( `${ mode }: inside the theme`, await inPreview( page, () => !! document.querySelector( '#masthead, .site-header' ) && location.pathname ), '/k-checkout/' );
			check( `${ mode }: fits its panel`, await page.evaluate( () => {
				const [ frame, panel ] = [ '[data-kcp-preview-stage] iframe:not([inert])', '[data-kcp-preview-stage]' ].map( ( name ) => document.querySelector( name ).getBoundingClientRect() );
				return frame.width <= panel.width + 1;
			} ), true );
			check( `${ mode }: script errors`, page.errors, [] );
		}
	},

	async 'preview: every page can be shown'() {
		configure();

		for ( const screen of [ 'checkout', 'cart', 'account', 'tracking', 'legal', 'design' ] ) {
			const page = await settingsScreen( screen );
			const picker = page.locator( 'select[data-kcp-preview-view]' );
			const views = await picker.count() ? await picker.locator( 'option' ).evaluateAll( ( options ) => options.map( ( option ) => option.value ) ) : [ '' ];

			for ( const view of views ) {
				if ( view ) {
					await picker.selectOption( view );
					await page.waitForTimeout( 150 );
					await previewReady( page );
				}

				check( `${ screen } ${ view }`, await page.evaluate( () => document.querySelector( '[data-kcp-preview]' ).dataset.state ), 'ready' );
				check( `${ screen } ${ view }: has a Kanzoo page`, await inPreview( page, () => document.querySelectorAll( '.kcp-page' ).length > 0 ), true );
			}
		}
	},

	async 'preview: shows what is typed, before it is saved'() {
		configure();
		const page = await settingsScreen( 'checkout' );
		await openSections( page );
		await page.fill( '[name="kcp_settings[checkout][payment_title]"]', 'Pay the shop <b>' );
		await page.waitForFunction( () => [ ...document.querySelectorAll( '[data-kcp-preview-stage] iframe' ) ].some( ( frame ) => frame.contentDocument?.querySelector( '#kcp-payment-heading' )?.textContent.includes( 'Pay the shop' ) ), null, { timeout: 20000 } );
		await previewReady( page );
		check( 'the preview', await inPreview( page, () => document.querySelector( '#kcp-payment-heading' ).textContent.includes( 'Pay the shop' ) ), true );
		check( 'the setting', php( "echo json_encode( get_option( 'kcp_settings' )['checkout']['payment_title'] ?? '' );" ).includes( 'Pay the shop' ), false );

		// The same values are sent again, which WordPress reports as "nothing stored".
		const answers = [];
		page.on( 'response', ( response ) => response.request().postData()?.includes( 'kcp_preview_draft' ) && answers.push( response.status() ) );
		await page.click( '[data-kcp-preview-refresh]' );
		await page.waitForTimeout( 1500 );
		await previewReady( page );
		check( 'refreshing without another change', [ answers, await page.locator( '[data-kcp-preview-status]' ).innerText().then( ( text ) => /could not be sent/.test( text ) ) ], [ [ 200 ], false ] );

		const shopper = await toCheckout();
		check( 'a customer', await shopper.evaluate( () => document.querySelector( '#kcp-payment-heading' ).textContent.includes( 'Pay the shop' ) ), false );
	},

	async 'preview: leaves the shop and the manager\'s own cart alone'() {
		configure();
		const page = await signIn( await visitor(), 'admin', 'admin' );
		await page.goto( `${ base }/?add-to-cart=${ product }&quantity=3` );
		const quantity = async () => {
			await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
			return page.locator( 'input.qty' ).first().inputValue();
		};
		const inCart = await quantity();

		const state = () => php( "global $wpdb; echo md5( wp_json_encode( array( $wpdb->get_results( \"SELECT session_key, session_value FROM {$wpdb->prefix}woocommerce_sessions ORDER BY session_key\" ), $wpdb->get_results( \"SELECT user_id, meta_key, meta_value FROM $wpdb->usermeta WHERE meta_key NOT LIKE '%session_tokens' ORDER BY umeta_id\" ), $wpdb->get_results( \"SELECT ID, post_type, post_status FROM $wpdb->posts ORDER BY ID\" ), $wpdb->get_results( \"SELECT post_id, meta_key, meta_value FROM $wpdb->postmeta ORDER BY meta_id\" ), count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids' ) ) ) ) ) );" );
		const cookies = async () => ( await page.context().cookies() ).map( ( { name, value } ) => `${ name }=${ value }` ).filter( ( cookie ) => /woocommerce|kcp/.test( cookie ) ).sort();
		const before = [ state(), await cookies() ];

		for ( const screen of [ 'checkout', 'cart', 'account' ] ) {
			await page.goto( `${ base }/wp-admin/admin.php?page=kanzoo-commerce-${ screen }` );
			await previewReady( page );
			await page.waitForTimeout( 800 );
		}

		await page.goto( `${ base }/wp-admin/admin.php?page=kanzoo-commerce-checkout` );
		await previewReady( page );
		page.ajax.length = 0;

		// Everything a curious manager may press, and what a script of another plugin may try.
		await inPreview( page, async () => {
			const input = document.querySelector( '#billing_email, [name=billing_email]' );
			input.value = 'nobody@example.test';
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			window.jQuery( document.body ).trigger( 'update_checkout' );
			document.querySelector( '#place_order' ).click();
			document.querySelector( 'form.checkout' ).submit();
			document.cookie = 'kcp_e2e=1; path=/';
			await fetch( '/?wc-ajax=checkout', { method: 'POST', body: new FormData( document.querySelector( 'form.checkout' ) ) } ).catch( () => {} );
			await fetch( '/?wc-ajax=update_order_review', { method: 'POST' } ).catch( () => {} );
			document.querySelector( '.site-title a, a[href]' ).click();
		} );
		await page.waitForTimeout( 2500 );

		check( 'still on the checkout', await inPreview( page, () => location.pathname ), '/k-checkout/' );
		check( 'shop, sessions, accounts and orders; cookies', [ state(), await cookies() ], before );

		check( 'the manager\'s cart', [ await quantity(), Number( inCart ) >= 3 ], [ inCart, true ] );
	},

	async 'preview: other plugins do not take the sample cart for a real one'() {
		configure();
		const plugins = join( site, 'wp-content/mu-plugins' );
		const file = join( plugins, 'kcp-e2e-busy.php' );
		mkdirSync( plugins, { recursive: true } );

		// What plugins for abandoned carts, advertising and statistics do, in a few lines.
		writeFileSync( file, `<?php
			add_action( 'woocommerce_cart_loaded_from_session', static function ( $cart ) {
				if ( is_user_logged_in() && str_contains( $_SERVER['REQUEST_URI'], '/k-' ) ) {
					update_user_meta( get_current_user_id(), 'busy_cart', (string) $cart->get_cart_contents_count() );
				}
			} );
			foreach ( array( 'wp_enqueue_scripts', 'wp_head', 'woocommerce_before_checkout_form', 'wp_footer' ) as $hook ) {
				add_action( $hook, static fn() => headers_sent() || setcookie( 'busy_' . $hook, '1', 0, '/' ) );
			}
			add_action( 'woocommerce_before_checkout_form', static fn() => as_unschedule_all_actions( 'busy_task' ) );
			add_action( 'woocommerce_after_checkout_form', static function () {
				update_option( 'busy_schedule', wp_json_encode( wp_schedule_single_event( time() + 9999, 'busy_reminder' ) ) );
				update_option( 'busy_post', is_wp_error( wp_remote_post( home_url( '/?busy=1' ), array( 'timeout' => 1, 'blocking' => false ) ) ) ? 'refused' : 'sent' );
				update_option( 'busy_cron', is_wp_error( wp_remote_post( site_url( 'wp-cron.php?doing_wp_cron=1' ), array( 'timeout' => 1, 'blocking' => false ) ) ) ? 'refused' : 'sent' );
			} );` );

		const leftovers = () => JSON.parse( php( "global $wpdb; echo wp_json_encode( array( 'schedule' => get_option( 'busy_schedule' ), 'post' => get_option( 'busy_post' ), 'cron' => get_option( 'busy_cron' ), 'planned' => (bool) wp_next_scheduled( 'busy_reminder' ), 'cart' => get_user_meta( 1, 'busy_cart', true ), 'order' => (int) $wpdb->get_var( \"SELECT COUNT(*) FROM $wpdb->postmeta WHERE post_id > 9000000000000000000\" ) ) );" ) );
		const clean = () => php( "global $wpdb; foreach ( array( 'busy_schedule', 'busy_post', 'busy_cron' ) as $name ) { delete_option( $name ); } wp_clear_scheduled_hook( 'busy_reminder' ); as_unschedule_all_actions( 'busy_task' ); delete_user_meta( 1, 'busy_cart' ); $wpdb->query( \"DELETE FROM $wpdb->postmeta WHERE post_id > 9000000000000000000\" );" );

		try {
			clean();
			const page = await signIn( await visitor(), 'admin', 'admin' );
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( `${ base }/k-checkout/` );
			const real = leftovers();
			check( 'on the real checkout the test plugin does its work', [ real.schedule, real.post, real.planned, Number( real.cart ) > 0 ], [ 'true', 'sent', true, true ] );
			php( "wp_clear_scheduled_hook( 'busy_reminder' ); foreach ( array( 1, 2, 3 ) as $n ) { as_schedule_single_action( time() + 86400, 'busy_task', array( $n ) ); }" );
			await page.context().clearCookies( { name: /^busy_/ } );

			for ( const screen of [ 'checkout', 'cart' ] ) {
				await page.goto( `${ base }/wp-admin/admin.php?page=kanzoo-commerce-${ screen }` );
				await previewReady( page );
			}

			await page.goto( `${ base }/wp-admin/admin.php?page=kanzoo-commerce-tracking` );
			await previewReady( page );
			const picker = page.locator( 'select[data-kcp-preview-view]' );

			for ( const view of await picker.locator( 'option' ).evaluateAll( ( all ) => all.map( ( option ) => option.value ) ) ) {
				await picker.selectOption( view );
				await page.waitForTimeout( 300 );
				await previewReady( page );
				check( `${ view } is shown`, await page.evaluate( () => document.querySelector( '[data-kcp-preview]' ).dataset.state ), 'ready' );
			}

			check( 'from a preview: no task planned, nothing sent, WordPress\'s own tasks go on, records as they were', leftovers(), { ...real, schedule: 'false', post: 'refused', cron: 'sent', planned: false } );
			// Action Scheduler repeats "find, cancel" until nothing is left. In a preview nothing is cancelled.
			check( 'their waiting tasks are left alone', php( "echo count( as_get_scheduled_actions( array( 'hook' => 'busy_task', 'status' => 'pending', 'per_page' => 10 ) ) );" ), '3' );
			check( 'no cookies of theirs', ( await page.context().cookies() ).filter( ( { name } ) => name.startsWith( 'busy_' ) ).length, 0 );
		} finally {
			rmSync( file );
			clean();
		}
	},

	async 'preview: an old link shows nothing, and scripts cannot store anything'() {
		configure();
		const page = await settingsScreen( 'checkout' );
		const url = await inPreview( page, () => location.href );
		const jar = async () => ( await page.context().cookies() ).map( ( { name } ) => name ).filter( ( name ) => name.startsWith( 'kcp_e2e' ) );

		await inPreview( page, async () => {
			localStorage.kcpE2e = 'x';
			localStorage.setItem( 'kcpE2e2', 'y' );
			sessionStorage.kcpE2e = 'z';
			document.cookie = 'kcp_e2e_a=1; path=/';
			await window.cookieStore?.set( 'kcp_e2e_b', '1' );
		} );
		check( 'the page can read back what it stored', await inPreview( page, () => [ localStorage.kcpE2e, localStorage.getItem( 'kcpE2e2' ), sessionStorage.kcpE2e, localStorage.nothing === undefined ] ), [ 'x', 'y', 'z', true ] );
		check( 'the dashboard never sees it', [ await page.evaluate( () => [ localStorage.getItem( 'kcpE2e' ), localStorage.getItem( 'kcpE2e2' ), sessionStorage.getItem( 'kcpE2e' ) ] ), await jar() ], [ [ null, null, null ], [] ] );

		// The signature of a screen that was left open for a day.
		const old = await page.goto( url.replace( /kcp_nonce=[^&]+/, 'kcp_nonce=0123456789' ) );
		check( 'the manager gets no live checkout from an old link', [ old.status(), await page.locator( 'form.checkout' ).count(), ( await page.locator( 'body' ).innerText() ).includes( 'expired' ) ], [ 403, 0, true ] );

		const oldReferrer = { referer: url.replace( /kcp_nonce=[^&]+/, 'kcp_nonce=0123456789' ) };
		check( 'nor does a page left open change the manager\'s own cart', ( await page.context().request.post( `${ base }/?wc-ajax=add_to_cart`, { headers: oldReferrer, form: { product_id: product }, maxRedirects: 0 } ) ).status(), 403 );

		// An address of the dashboard, asked for by the page as if it were a picture.
		const admin = await page.context().request.fetch( `${ base }/wp-admin/plugins.php`, { headers: { referer: url, 'sec-fetch-dest': 'image' }, maxRedirects: 0 } );
		check( 'a dashboard address loaded as a picture', admin.status(), 403 );
	},

	async 'preview: for shop managers only'() {
		configure();
		const manager = await settingsScreen( 'checkout' );
		const url = await inPreview( manager, () => location.href );
		const customer = await signIn( await visitor(), 'shopper', 'shopperpass' );
		const guest = await visitor();

		for ( const [ label, page, address, expected = false ] of [
			[ 'the manager with the signature', manager, url, true ],
			[ 'a customer with the manager\'s address', customer, url ],
			[ 'a visitor with the manager\'s address', guest, url ],
			[ 'the manager without the signature', manager, url.replace( /&?kcp_nonce=[^&]+/, '' ) ],
			[ 'the manager with a wrong signature', manager, url.replace( /kcp_nonce=[^&]+/, 'kcp_nonce=0123456789' ) ],
		] ) {
			const response = await page.goto( address, { waitUntil: 'networkidle' } );
			check( `${ label }: gets a preview`, /form-action 'none'/.test( response.headers()[ 'content-security-policy' ] || '' ), expected );
		}

		const refused = ( page, method, address, headers = {} ) => page.context().request.fetch( address, { method, headers, maxRedirects: 0 } ).then( ( response ) => response.status() );
		check( 'sending data to the preview', await refused( manager, 'POST', url ), 403 );
		check( 'calling the shop from the preview', await refused( manager, 'POST', `${ base }/?wc-ajax=update_order_review`, { referer: url } ), 403 );

		const headers = ( await manager.context().request.get( url ) ).headers();
		check( 'not kept, not indexed, sends nothing', [ /no-store|no-cache/.test( headers[ 'cache-control' ] ), headers[ 'x-robots-tag' ], /form-action 'none'/.test( headers[ 'content-security-policy' ] ), 'set-cookie' in headers ], [ true, 'noindex, nofollow', true, false ] );
	},

	async 'account: whatever the greeting says, the page opens'() {
		const page = await signIn( await visitor(), 'shopper', 'shopperpass' );
		const greetings = {
			'Hello, %1$s': 'Hello, shopper',
			'Hi {name}, and %s': 'Hi shopper, and shopper',
			'50% off, %1$s': '50% off, shopper',
			'Hello %2$s': 'Hello %2$s',
			'100%': '100%',
			'100%% yours': '100% yours',
			'<b>%1$s</b>': '<b>shopper</b>',
		};

		for ( const [ text, expected ] of Object.entries( greetings ) ) {
			configure( { account: { greeting_text: text } } );
			const seen = [];

			for ( const path of [ '', 'orders/', 'edit-address/' ] ) {
				const answer = await page.goto( `${ base }/k-myaccount/${ path }` );
				seen.push( answer.status(), await page.locator( '.kcp-account__greeting' ).innerText().catch( () => 'none' ) );
			}

			check( text, seen, [ 200, expected, 200, expected, 200, expected ] );
		}

		// The preview runs the same code, with the text that is still being typed.
		configure( { account: { greeting_text: '100% {name}' } } );
		const screen = await settingsScreen( 'account' );
		check( 'preview', await inPreview( screen, () => document.querySelector( '.kcp-account__greeting' )?.innerText.startsWith( '100% ' ) ), true );
	},

	async 'cart: the shipping calculator stays after every change'() {
		const calculators = ( page ) => page.evaluate( () => [ ...document.querySelectorAll( '.shipping-calculator-button' ) ].filter( ( node ) => node.offsetHeight ).length );
		const open = async ( path = '/k-cart/', who = 'guest', options = {} ) => {
			const page = await visitor( options );

			if ( 'guest' !== who ) {
				await signIn( page, 'shopper', 'shopperpass' );
			}

			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( base + path, { waitUntil: 'networkidle' } );
			return page;
		};
		// Our own answer, before WooCommerce's cart script gets to redraw anything.
		const more = async ( page ) => {
			const before = await page.innerText( '.order-total td' );
			await page.click( '[data-kcp-qty-step="1"]' );
			await page.waitForFunction( ( text ) => document.querySelector( '.order-total td' )?.innerText !== text, before, { timeout: 10000 } );
			return calculators( page );
		};
		const free = async ( page ) => {
			await page.waitForTimeout( 500 );
			await page.waitForLoadState( 'networkidle' );
			await page.waitForFunction( () => ! document.querySelector( '.blockUI, .processing' ) );
		};
		const other = php( "$p = new WC_Product_Simple(); $p->set_name( 'E2E second' ); $p->set_regular_price( '30' ); echo $p->save();" );
		const coupon = php( "$c = new WC_Coupon( 'e2eten' ); $c->set_discount_type( 'percent' ); $c->set_amount( 10 ); echo $c->save();" );

		try {
			await withOptions( { woocommerce_enable_shipping_calc: 'yes' }, async () => {
				configure();

				for ( const layout of [ 'split', 'stacked' ] ) {
					configure( { cart: { layout } } );

					for ( const width of [ 1440, 390 ] ) {
						const page = await open( '/k-cart/', 'guest', { viewport: { width, height: 900 } } );
						check( `${ layout } ${ width }: page, first and second change`, [ await calculators( page ), await more( page ), await more( page ) ], [ 1, 1, 1 ] );
						check( `${ layout } ${ width }: no script errors`, page.errors, [] );
					}
				}

				configure();
				const member = await open( '/k-cart/', 'customer' );
				check( 'signed in customer', [ await calculators( member ), await more( member ) ], [ 1, 1 ] );

				let page = await open();
				await page.fill( '#coupon_code', 'e2eten' );
				await page.click( '[name=apply_coupon]' );
				await page.waitForSelector( '.cart-discount' );
				await free( page );
				check( 'coupon added, then a change', [ await calculators( page ), await more( page ), await page.locator( '.cart-discount' ).count() ], [ 1, 1, 1 ] );
				await page.click( '.woocommerce-remove-coupon' );
				await page.waitForSelector( '.cart-discount', { state: 'detached' } );
				await free( page );
				check( 'coupon removed, then a change', [ await calculators( page ), await more( page ) ], [ 1, 1 ] );

				// It also works after a change, not only shows.
				await page.click( '.shipping-calculator-button' );
				await page.locator( '#calc_shipping_country' ).selectOption( 'BD', { force: true } );
				await page.locator( '#calc_shipping_state' ).selectOption( { label: 'Chattogram' }, { force: true } );
				await page.click( '[name=calc_shipping]' );
				await free( page );
				check( 'calculator sent', [ ( await shown( page ) ).delivery, await calculators( page ) ], [ 120, 1 ] );
				check( 'and then a change', [ await more( page ), ( await shown( page ) ).delivery, await page.locator( '#calc_shipping_state' ).inputValue() === await page.locator( '#calc_shipping_state option', { hasText: 'Chattogram' } ).getAttribute( 'value' ) ], [ 1, 120, true ] );

				page = await visitor();
				await page.goto( `${ base }/?add-to-cart=${ other }` );
				await page.goto( `${ base }/?add-to-cart=${ product }` );
				await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
				await page.locator( '.kcp-cart__table .kcp-remove' ).first().click();
				await page.waitForFunction( () => 1 === document.querySelectorAll( '[data-kcp-cart-item]' ).length );
				await free( page );
				check( 'an item removed', await calculators( page ), 1 );
				await page.locator( '.kcp-cart__table .kcp-remove' ).first().click();
				await page.waitForSelector( '.kcp-empty--cart' );
				check( 'the last item removed', await calculators( page ), 0 );

				configure( { cart: { show_shipping_calculator: false } } );
				page = await open();
				check( 'switched off, it stays off', [ await calculators( page ), await more( page ) ], [ 0, 0 ] );

				await withPage( '[kanzoo_cart show_shipping_calculator="yes"]', async ( address ) => {
					const own = await open( address.replace( base, '' ) );
					check( 'the shortcode switches it on', [ await calculators( own ), await more( own ) ], [ 1, 1 ] );
				} );

				configure();
				await withPage( '[kanzoo_cart show_shipping_calculator="no"]', async ( address ) => {
					const own = await open( address.replace( base, '' ) );
					check( 'the shortcode switches it off', [ await calculators( own ), await more( own ) ], [ 0, 0 ] );
					await Promise.all( [ own.waitForResponse( /update_shipping_method/ ), own.locator( 'input.shipping_method' ).first().dispatchEvent( 'change' ) ] );
					await free( own );
					check( 'also when a delivery option is chosen', await calculators( own ), 0 );
				} );
			} );

			await withOptions( { woocommerce_enable_shipping_calc: 'no' }, async () => {
				const page = await open();
				check( 'WooCommerce has it off', [ await calculators( page ), await more( page ) ], [ 0, 0 ] );
			} );
		} finally {
			php( `wp_delete_post( ${ other }, true ); wp_delete_post( ${ coupon }, true );` );
		}
	},

	async 'tracking: the note of the customer is there once or not at all'() {
		const NOTE = 'E2E ring twice';
		const makeOrder = ( owner, email ) => JSON.parse( php( `
			$o = wc_create_order( array( 'customer_id' => ${ owner ? "get_user_by( 'login', 'shopper' )->ID" : 0 } ) );
			$o->add_product( wc_get_product( ${ product } ) );
			$o->set_address( array( 'first_name' => 'Ada', 'last_name' => 'Rahman', 'country' => 'BD', 'email' => '${ email }' ), 'billing' );
			$o->set_customer_note( '${ NOTE }' );
			$o->calculate_totals();
			$o->update_status( 'processing' );
			echo wp_json_encode( array( 'id' => $o->get_id(), 'key' => $o->get_order_key(), 'email' => '${ email }' ) );` ) );
		const own = makeOrder( true, 'shopper@example.com' );
		const foreign = makeOrder( false, 'e2e-guest@example.com' );
		const notes = ( page ) => page.evaluate( ( text ) => document.body.innerText.split( text ).length - 1, NOTE );
		const track = async ( page, order ) => {
			await page.goto( `${ base }/k-track/` );
			await page.fill( '[name=orderid]', String( order.id ) );
			await page.fill( '[name=order_email]', order.email );
			await Promise.all( [ page.waitForNavigation(), page.click( '[name=track]' ) ] );
			return [ await page.locator( '.kcp-tracking__result' ).count(), await notes( page ) ];
		};
		const member = await signIn( await visitor(), 'shopper', 'shopperpass' );
		const guest = await visitor();

		for ( const on of [ true, false ] ) {
			configure( { tracking: { show_customer_note: on } } );
			const word = on ? 'on' : 'off';
			check( `${ word }: the customer tracks`, await track( member, own ), [ 1, on ? 1 : 0 ] );
			check( `${ word }: a guest who knows the number and the address does not get the note`, await track( guest, foreign ), [ 1, 0 ] );
			await member.goto( `${ base }/k-myaccount/view-order/${ own.id }/` );
			check( `${ word }: My Account keeps it`, await notes( member ), 1 );
			await member.goto( `${ base }/k-checkout/order-received/${ own.id }/?key=${ own.key }` );
			check( `${ word }: the thank you page keeps it`, await notes( member ), 1 );

			// Another plugin's tracking page has no block for the note, so the table is the only place.
			await withPlugin( "add_filter( 'wc_get_template', static fn( $file, $name ) => 'order/tracking.php' === $name ? WC_ABSPATH . 'templates/order/tracking.php' : $file, 99, 2 );", async () => {
				check( `${ word }: another tracking template`, await track( member, own ), [ 0, on ? 1 : 0 ] );
			} );

			const screen = await settingsScreen( 'tracking' );
			await screen.locator( 'select[data-kcp-preview-view]' ).selectOption( 'tracking-result' );
			await screen.waitForTimeout( 150 );
			await previewReady( screen );
			check( `${ word }: the preview`, await inPreview( screen, () => document.querySelectorAll( '.kcp-tracking__customer-note, .kcp-order-details__note' ).length ), on ? 1 : 0 );
			await screen.context().close();
		}

		php( `foreach ( array( ${ own.id }, ${ foreign.id } ) as $id ) { wc_get_order( $id )->delete( true ); }` );
	},

	async 'design: a Google font with a space in its name is asked for correctly'() {
		const cases = {
			'Open Sans|400;500;600;700': 'Open Sans:wght@400;500;600;700',
			'Noto Sans Bengali|700;400;400;;': 'Noto Sans Bengali:wght@400;700',
			'Hind Siliguri|bold': 'Hind Siliguri:wght@400',
			'Inter|50;900;1000;100': 'Inter:wght@100;900',
		};
		const page = await visitor();
		const asked = [];
		await page.route( /fonts\.(googleapis|gstatic)\.com/, ( route ) => {
			asked.push( route.request().url() );
			return route.fulfill( { contentType: 'text/css', body: '' } );
		} );

		for ( const [ stored, expected ] of Object.entries( cases ) ) {
			const [ family, weights ] = stored.split( '|' );
			configure( { design: { font_family: 'webfont', google_font_enable: true, google_font_family: family, google_font_weights: weights } } );
			asked.length = 0;
			await page.goto( `${ base }/k-track/`, { waitUntil: 'networkidle' } );
			check( stored, asked.map( ( url ) => new URL( url ).searchParams.get( 'family' ) ), [ expected ] );
			check( `${ stored }: the stored list is left alone`, php( "echo get_option( 'kcp_settings' )['design']['google_font_weights'];" ), weights );
		}

		// The preview of a page asks for the same address.
		configure( { design: { font_family: 'webfont', google_font_enable: true, google_font_family: 'Open Sans', google_font_weights: '700;400' } } );
		const screen = await settingsScreen( 'design' );
		check( 'preview', await inPreview( screen, () => [ ...document.querySelectorAll( 'link[href*="fonts.googleapis.com/css2"]' ) ].map( ( link ) => new URL( link.href ).searchParams.get( 'family' ) ) ), [ 'Open Sans:wght@400;700' ] );
		check( 'the sample, for pages that cannot be shown', await screen.evaluate( async ( address ) => {
			const text = await ( await fetch( address, { credentials: 'same-origin' } ) ).text();
			return [ ...new DOMParser().parseFromString( text, 'text/html' ).querySelectorAll( 'link[href*="fonts.googleapis.com/css2"]' ) ].map( ( link ) => new URL( link.href ).searchParams.get( 'family' ) );
		}, await screen.evaluate( () => Object.values( JSON.parse( document.querySelector( '[data-kcp-preview]' ).dataset.kcpPreview ).views )[ 0 ].sample ) ), [ 'Open Sans:wght@400;700' ] );

		configure();
		asked.length = 0;
		await page.goto( `${ base }/k-track/`, { waitUntil: 'networkidle' } );
		check( 'without consent nothing is asked for', asked, [] );
	},

	async 'cart: after a change nothing jumps and the small carts follow'() {
		configure();
		await withPage( '[kanzoo_mini_cart][kanzoo_cart]', async ( address ) => {
			const page = await visitor( { viewport: { width: 1440, height: 900 } } );
			const state = () => page.evaluate( () => ( {
				cards: document.querySelectorAll( '.kcp-cart__totals-card' ).length,
				inner: document.querySelectorAll( '.kcp-cart__totals-inner' ).length,
				width: Math.round( document.querySelector( '.kcp-cart__totals-table' ).getBoundingClientRect().width ),
				small: document.querySelector( '.kcp-mini-cart-count' ).innerText + ' ' + document.querySelector( '.kcp-mini-cart__meta-label' ).innerText,
				amounts: [ ...document.querySelectorAll( '.cart-subtotal td, .kcp-mini-cart-total' ) ].map( ( node ) => node.innerText.trim() ).filter( ( text, index, all ) => all.indexOf( text ) === index ).length,
			} ) );

			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( address, { waitUntil: 'networkidle' } );
			const before = await state();
			check( 'at first', [ before.cards, before.inner, before.small, before.amounts ], [ 1, 1, '1 item', 1 ] );

			for ( const [ step, small ] of [ [ '1', '2 items' ], [ '1', '3 items' ], [ '-1', '2 items' ], [ '-1', '1 item' ] ] ) {
				await page.click( `[data-kcp-qty-step="${ step }"]` );
				await page.waitForFunction( ( text ) => document.querySelector( '.kcp-mini-cart__meta' ).innerText.replace( /\s+/g, ' ' ).startsWith( text ), small, { timeout: 15000 } ).catch( () => {} );
				check( `then ${ small }`, await state(), { ...before, small } );
			}

			check( 'no script errors', page.errors, [] );
		} );

		// The box may also be the theme's own.
		configure( { advanced: { respect_theme_templates: true } } );
		useTheme( [ 'cart/cart-totals.php' ] );

		try {
			const page = await visitor();
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
			const seen = [ await page.locator( '.kcp-cart__totals-card' ).count(), money( await page.innerText( '.cart-subtotal td' ) ) ];
			await page.click( '[data-kcp-qty-step="1"]' );
			await page.waitForFunction( ( old ) => Number( document.querySelector( '.cart-subtotal td' ).innerText.replace( /[^\d.]/g, '' ) ) > old, seen[ 1 ], { timeout: 10000 } ).catch( () => {} );
			check( 'a totals box from the theme follows too', [ ...seen, money( await page.innerText( '.cart-subtotal td' ) ), await page.locator( '.cart_totals' ).count() ], [ 0, 8285, 16570, 1 ] );
		} finally {
			useTheme();
		}
	},

	async 'cart: a new quantity follows the rules of the shop and of other plugins'() {
		configure();
		const other = php( "$p = new WC_Product_Simple(); $p->set_name( 'E2E second' ); $p->set_regular_price( '30' ); echo $p->save();" );
		const coupon = php( "$c = new WC_Coupon( 'e2emin' ); $c->set_discount_type( 'fixed_cart' ); $c->set_amount( 500 ); $c->set_minimum_amount( 20000 ); echo $c->save();" );
		const state = ( page ) => page.evaluate( () => ( {
			quantity: [ ...document.querySelectorAll( '.kcp-cart input.qty' ) ].map( ( node ) => node.value ),
			price: [ ...document.querySelectorAll( '[data-kcp-item-price]' ) ].map( ( node ) => node.innerText.replace( /[^\d.]/g, '' ) ),
			subtotal: [ ...document.querySelectorAll( '[data-kcp-item-subtotal]' ) ].map( ( node ) => node.innerText.replace( /[^\d.]/g, '' ) ),
			notices: [ ...document.querySelectorAll( '.kcp-cart :is(.woocommerce-error, .woocommerce-message, .is-error, .is-success)' ) ].map( ( node ) => node.innerText.trim() ),
			coupons: document.querySelectorAll( '.cart-discount' ).length,
		} ) );
		const type = async ( page, text, key = 'Tab' ) => {
			await page.locator( '.kcp-cart input.qty' ).first().fill( text );
			await page.keyboard.press( key );
			await cartSettled( page );
		};

		try {
			// Nothing here may load the page again: the customer would lose the place.
			await withPlugin( `
				add_filter( 'woocommerce_update_cart_validation', function ( $ok, $key, $item, $quantity ) {
					if ( 7 !== (int) $quantity ) { return $ok; }
					wc_add_notice( 'Never seven of these.', 'error' );
					return false;
				}, 10, 4 );
				add_action( 'woocommerce_before_calculate_totals', function ( $cart ) {
					foreach ( $cart->get_cart() as $item ) { $item['data']->set_price( (float) $item['data']->get_regular_price( 'edit' ) * ( $cart->get_cart_contents_count() > 5 ? 0.8 : 1 ) ); }
				} );`, async () => {
				const page = await visitor( { viewport: { width: 390, height: 700 } } );
				await page.goto( `${ base }/?add-to-cart=${ product }` );
				await page.goto( `${ base }/?add-to-cart=${ other }` );
				await page.goto( `${ base }/k-cart/` );
				await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
				await page.evaluate( () => { window.kcpSame = true; } );

				await type( page, '' );
				check( 'an emptied box gets its quantity back', ( await state( page ) ).quantity, [ '1', '1' ] );
				await type( page, '-3' );
				const below = await state( page );
				check( 'a quantity below zero too, and says why', [ below.quantity, below.notices.length ], [ [ '1', '1' ], 1 ] );
				await type( page, '2.7' );
				check( 'and a part of a piece', ( await state( page ) ).quantity, [ '1', '1' ] );
				await type( page, '7' );
				check( 'a rule of another plugin counts', await state( page ), { quantity: [ '1', '1' ], price: [ '8285.00', '30.00' ], subtotal: [ '8285.00', '30.00' ], notices: [ 'Never seven of these.' ], coupons: 0 } );
				check( 'the reason can be seen', await page.locator( '.kcp-cart :is(.woocommerce-error, .is-error)' ).evaluate( ( node ) => { const box = node.getBoundingClientRect(); return box.top >= 0 && box.bottom <= innerHeight; } ), true );
				await type( page, '3' );
				check( 'an allowed one is taken and the message goes', await state( page ), { quantity: [ '3', '1' ], price: [ '8285.00', '30.00' ], subtotal: [ '24855.00', '30.00' ], notices: [], coupons: 0 } );
				await type( page, '5' );
				check( 'a discount for many shows at every product', await state( page ), { quantity: [ '5', '1' ], price: [ '6628.00', '24.00' ], subtotal: [ '33140.00', '24.00' ], notices: [], coupons: 0 } );

				await page.fill( '#coupon_code', 'e2emin' );
				await page.click( '[name=apply_coupon]' );
				await page.waitForSelector( '.cart-discount' );
				await page.waitForLoadState( 'networkidle' );
				await type( page, '2' );
				const without = await state( page );
				check( 'a coupon that no longer counts is taken out, with the reason', [ without.quantity[ 0 ], without.coupons, without.notices.length, /e2emin/i.test( without.notices[ 0 ] ) ], [ '2', 0, 1, true ] );
				await type( page, '0' );
				const rest = await state( page );
				check( 'zero takes the product out', [ rest.quantity, rest.subtotal ], [ [ '1' ], [ '30.00' ] ] );
				check( 'all on the same page', await page.evaluate( () => window.kcpSame ), true );

				await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
				check( 'the checkout opens at once', await page.locator( '#place_order' ).count(), 1 );
				check( 'no script errors', page.errors, [] );
			} );

			// By weight, a tenth at a time.
			await withPlugin( `
				add_action( 'plugins_loaded', function () { remove_filter( 'woocommerce_stock_amount', 'intval' ); add_filter( 'woocommerce_stock_amount', 'floatval' ); } );
				add_filter( 'woocommerce_quantity_input_args', function ( $args ) { return array( 'step' => 0.1, 'min_value' => 0 ) + $args; } );`, async () => {
				const page = await visitor();
				await page.goto( `${ base }/?add-to-cart=${ other }&quantity=0.1` );
				await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
				const seen = [];

				for ( let press = 0; press < 3; press++ ) {
					await page.click( '[data-kcp-qty-step="1"]' );
					seen.push( await page.inputValue( '.kcp-cart input.qty' ) );
				}

				await cartSettled( page );
				const after = await state( page );
				check( 'the buttons count in tenths', [ seen, after.quantity, after.subtotal, after.notices.length ], [ [ '0.2', '0.3', '0.4' ], [ '0.4' ], [ '12.00' ], 1 ] );
			} );
		} finally {
			php( `wp_delete_post( ${ other }, true ); wp_delete_post( ${ coupon }, true );` );
		}
	},

	async 'cart: no change is lost, however quickly the customer goes on'() {
		configure();
		const other = php( "$p = new WC_Product_Simple(); $p->set_name( 'E2E second' ); $p->set_regular_price( '30' ); echo $p->save();" );
		const slow = "add_action( 'wp_ajax_nopriv_kcp_update_quantity', function () { usleep( 700000 ); }, 0 );";
		const inCart = async ( page ) => {
			await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
			return page.evaluate( () => [ ...document.querySelectorAll( '.kcp-cart input.qty' ) ].map( ( node ) => node.value ) );
		};

		try {
			await withPlugin( slow, async () => {
				const page = await visitor();
				await page.goto( `${ base }/?add-to-cart=${ product }` );
				await page.goto( `${ base }/?add-to-cart=${ other }` );
				await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
				const boxes = page.locator( '.kcp-cart input.qty' );

				await boxes.nth( 0 ).fill( '3' );
				await boxes.nth( 1 ).fill( '4' );
				await page.keyboard.press( 'Tab' );
				await page.waitForFunction( () => window.KanzooCommercePages.cartApi.open );
				await boxes.nth( 0 ).fill( '6' );
				await cartSettled( page );
				check( 'an answer does not touch a box that is being filled in', await boxes.nth( 0 ).inputValue(), '6' );
				await page.keyboard.press( 'Tab' );
				await cartSettled( page );
				check( 'both products', await inCart( page ), [ '6', '4' ] );

				await boxes.nth( 0 ).fill( '2' );
				await page.click( '.checkout-button' );
				await page.waitForURL( /k-checkout/ );
				check( 'straight on to the checkout', await page.locator( '.kcp-summary__table .product-quantity, .kcp-line__qty' ).first().innerText().then( ( text ) => text.replace( /\D/g, '' ) ), '2' );
				check( 'and in the cart', await inCart( page ), [ '2', '4' ] );

				check( 'no script errors', page.errors, [] );
			} );
		} finally {
			php( `wp_delete_post( ${ other }, true );` );
		}

		if ( 'yes' === php( "echo function_exists( 'wp_get_speculation_rules' ) ? 'yes' : 'no';" ) ) {
			const text = await ( await fetch( `${ base }/k-cart/` ) ).text();
			const rules = text.match( /<script type="speculationrules">([\s\S]*?)<\/script>/ )?.[ 1 ] || '';
			check( 'browsers do not load the shop pages ahead', [ 'k-cart', 'k-checkout' ].map( ( page ) => rules.includes( `"/${ page }/*"` ) || rules.includes( `"\\/${ page }\\/*"` ) ), [ true, true ] );
		}
	},

	async 'cart: a change together with a coupon, a cross or another way of delivery'() {
		configure();
		const made = JSON.parse( php( `
			$ids = array();
			foreach ( array( 30, 40 ) as $price ) { $p = new WC_Product_Simple(); $p->set_name( 'E2E ' . $price ); $p->set_regular_price( $price ); $ids[] = $p->save(); }
			$c = new WC_Coupon(); $c->set_code( 'e2e-together' ); $c->set_discount_type( 'fixed_cart' ); $c->set_amount( 5 ); $ids[] = $c->save();
			echo wp_json_encode( $ids );` ) );
		// Every request holds the cart for a while after reading it, and there are two ways of delivery.
		const code = `
			add_action( 'woocommerce_cart_loaded_from_session', static function () { if ( isset( $_GET['remove_item'] ) || isset( $_GET['wc-ajax'] ) || wp_doing_ajax() ) { usleep( 500000 ); } } );
			add_filter( 'woocommerce_package_rates', static fn() => array( 'e2e:1' => new WC_Shipping_Rate( 'e2e:1', 'Slow', 10, array(), 'e2e' ), 'e2e:2' => new WC_Shipping_Rate( 'e2e:2', 'Fast', 20, array(), 'e2e' ) ), 99 );
			add_filter( 'option_woocommerce_shipping_debug_mode', static fn() => 'yes' );
			add_filter( 'woocommerce_cart_shipping_packages', static function ( $p ) { return $p ?: array(); } );
			add_filter( 'option_woocommerce_shipping_cost_requires_address', static fn() => 'no' );`;
		const [ one, two ] = made;

		try {
			await withPlugin( code, async () => {
				const page = await visitor();
				for ( const id of [ product, one, two ] ) {
					await page.goto( `${ base }/?add-to-cart=${ id }` );
				}
				await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
				const boxes = page.locator( '.kcp-cart input.qty' );
				const crosses = page.locator( '.kcp-cart .product-remove > a' );
				const changes = [];
				page.on( 'request', ( request ) => /kcp_update_quantity/.test( request.url() + ( request.postData() || '' ) ) && changes.push( 1 ) );
				const shown = () => page.evaluate( () => [ ...document.querySelectorAll( '.kcp-cart input.qty' ) ].map( ( node ) => node.value ) );
				const inCart = async () => {
					const tab = await page.context().newPage();
					await tab.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
					const found = await tab.evaluate( () => [ [ ...document.querySelectorAll( '.kcp-cart input.qty' ) ].map( ( node ) => node.value ), document.querySelectorAll( '.kcp-cart .cart-discount' ).length, document.querySelector( '.kcp-cart [name^=shipping_method]:checked' )?.value ] );
					await tab.close();
					return found;
				};
				const done = async () => {
					await cartSettled( page );
					await page.waitForLoadState( 'networkidle' );
				};
				const problems = () => page.locator( '.kcp-cart .woocommerce-error, .kcp-cart .is-error' ).count();

				await page.fill( '#coupon_code', 'e2e-together' );
				await boxes.nth( 0 ).fill( '3' );
				await page.click( '[name=apply_coupon]' );
				await page.waitForSelector( '.kcp-cart .cart-discount' );
				await done();
				check( 'a number, and the coupon straight after it', [ await shown(), await inCart() ], [ [ '3', '1', '1' ], [ [ '3', '1', '1' ], 1, 'e2e:1' ] ] );

				await boxes.nth( 0 ).fill( '4' );
				await page.keyboard.press( 'Tab' );
				await page.waitForFunction( () => window.KanzooCommercePages.cartApi.open );
				await page.check( '.kcp-cart [name^=shipping_method][value="e2e:2"]' );
				await done();
				check( 'another way of delivery while a number is on its way', [ await shown(), await inCart() ], [ [ '4', '1', '1' ], [ [ '4', '1', '1' ], 1, 'e2e:2' ] ] );

				await boxes.nth( 0 ).fill( '5' );
				await page.keyboard.press( 'Tab' );
				await page.waitForFunction( () => window.KanzooCommercePages.cartApi.open );
				await page.click( 'a.woocommerce-remove-coupon' );
				await done();
				await page.waitForFunction( () => ! document.querySelector( '.kcp-cart .cart-discount' ) );
				check( 'the coupon taken off while a number is on its way', await inCart(), [ [ '5', '1', '1' ], 0, 'e2e:2' ] );

				changes.length = 0;
				await page.locator( '[data-kcp-qty-step="1"]' ).nth( 1 ).click();
				await page.waitForTimeout( 100 );
				await crosses.nth( 1 ).click();
				await page.waitForFunction( () => 2 === document.querySelectorAll( '.kcp-cart input.qty' ).length );
				await page.waitForTimeout( 700 );
				await done();
				check( 'plus, and then the cross of the same product', [ changes.length, await problems(), await page.locator( '.restore-item' ).count(), await inCart() ], [ 0, 0, 1, [ [ '5', '1' ], 0, 'e2e:2' ] ] );

				await page.goto( `${ base }/?add-to-cart=${ one }` );
				await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
				await boxes.nth( 0 ).fill( '6' );
				await page.keyboard.press( 'Tab' );
				await page.waitForFunction( () => window.KanzooCommercePages.cartApi.open );
				await crosses.nth( 1 ).click();
				await crosses.nth( 2 ).click();
				await page.waitForFunction( () => 1 === document.querySelectorAll( '.kcp-cart input.qty' ).length );
				await done();
				check( 'two crosses while the number of another is on its way', [ await shown(), await problems(), await inCart() ], [ [ '6' ], 0, [ [ '6' ], 0, 'e2e:2' ] ] );
				check( 'no script errors', page.errors, [] );
			} );
		} finally {
			php( `foreach ( array( ${ made } ) as $id ) { wp_delete_post( $id, true ); }` );
		}
	},

	async 'checkout: a sentence at the total does not widen the page on a phone'() {
		configure( { checkout: { layout: 'modern' } } );
		await withPlugin( "add_filter( 'woocommerce_cart_totals_order_total_html', function ( $html ) { return $html . '<br><small>You will be charged in another currency: 9,240.00 at the rate of today</small>'; } );", async () => {
			const page = await toCheckout( { viewport: { width: 360, height: 740 } } );
			await settled( page );
			check( 'bar, note and width', await page.evaluate( () => [
				document.querySelector( '[data-kcp-summary-total]' ).innerText.replace( /[^\d.]/g, '' ) === document.querySelector( '.kcp-summary__total .woocommerce-Price-amount' ).innerText.replace( /[^\d.]/g, '' ),
				/rate of today/.test( document.querySelector( '.kcp-summary__total' ).textContent ),
				document.documentElement.scrollWidth,
			] ), [ true, true, 360 ] );
		} );
	},

	async 'mini cart: pictures keep their size beside a long name'() {
		configure();
		const long = php( `$p = new WC_Product_Simple(); $p->set_name( 'Handwoven Jamdani Cotton Saree with Blouse Piece, Midnight Blue, Free Size, Festival Collection' ); $p->set_regular_price( '30' ); $p->set_image_id( ${ picture() } ); echo $p->save();` );

		try {
			await withPage( '<div style="width:300px">[kanzoo_mini_cart]</div>', async ( address ) => {
				for ( const theme of usable( 'twentytwentyone', 'storefront', 'hello-elementor' ) ) {
					wp( 'theme', 'activate', theme );
					const page = await visitor( { viewport: { width: 360, height: 740 } } );
					await page.goto( `${ base }/?add-to-cart=${ product }` );
					await page.goto( `${ base }/?add-to-cart=${ long }` );
					await page.goto( address, { waitUntil: 'networkidle' } );
					check( theme, await page.evaluate( () => [ ...document.querySelectorAll( '.kcp-mini-cart__media img' ) ].map( ( node ) => `${ node.offsetWidth }x${ node.offsetHeight }` ) ), [ '48x48', '48x48' ] );
				}
			} );
		} finally {
			wp( 'theme', 'activate', 'twentytwentyone' );
			php( `wp_delete_post( ${ long }, true );` );
		}
	},

	async 'checkout: payment plugins that look at the checkout early, or from a request of their own'() {
		// Stripe reads the list of fields before the page is printed. PayPal checks the form in a
		// request of its own, and draws its button again when the cart says that it has changed.
		const code = `
			add_action( 'wp_enqueue_scripts', static function () { if ( is_checkout() ) { WC()->checkout()->get_checkout_fields(); } }, 5 );
			add_action( 'wc_ajax_kcp_e2e_fields', static function () { wp_send_json( array_keys( WC()->checkout()->get_checkout_fields( 'shipping' ) ) ); } );
			add_action( 'woocommerce_proceed_to_checkout', static function () { echo '<div class="e2e-express" data-from="' . ( wp_doing_ajax() ? 'request' : 'page' ) . '"></div>'; }, 30 );
			add_action( 'wp_footer', static function () { echo '<script>jQuery( function ( $ ) { var draw = function () { $( ".e2e-express" ).html( "<button type=button>Express</button>" ); }; draw(); $( document.body ).on( "updated_cart_totals", draw ); } );</script>'; }, 99 );`;

		await withPlugin( code, async () => {
			configure( { checkout: { layout_mode: 'modern', name_mode: 'full' } } );
			const page = await toCheckout();
			check( 'full name: one field for the name', [ await page.locator( '[name=shipping_full_name]' ).count(), await page.locator( '[name=shipping_first_name]' ).count() ], [ 1, 0 ] );
			const asked = await page.evaluate( async () => {
				const form = new FormData( document.querySelector( 'form.checkout' ) );
				return ( await fetch( '/?wc-ajax=kcp_e2e_fields', { method: 'POST', body: form } ) ).json();
			} );
			check( 'a request with the form finds the same fields', [ asked.includes( 'shipping_full_name' ), asked.includes( 'shipping_first_name' ) ], [ true, false ] );
			await type( page, 'shipping_full_name', 'Ada Rahman' );
			await address( page, 'shipping', DHAKA );
			await type( page, 'billing_email', 'ada@example.com' );
			const result = await placeOrder( page );
			check( 'the order goes through', [ result.problems, result.placed ], [ [], true ] );

			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
			check( 'cart: the express button', await page.locator( '.e2e-express button' ).count(), 1 );
			await page.click( '[data-kcp-qty-step="1"]' );
			await page.waitForFunction( () => window.KanzooCommercePages.cartApi.open || Object.keys( window.KanzooCommercePages.cartApi.waiting ).length );
			await cartSettled( page );
			check( 'and after a new quantity', [ await page.locator( '.e2e-express' ).getAttribute( 'data-from' ), await page.locator( '.e2e-express button' ).count() ], [ 'request', 1 ] );
			check( 'no script errors', page.errors, [] );
		} );
	},

	async 'checkout: the fields are asked for before the checkout is known'() {
		// A shop that hides its delivery prices, and something that adds up the cart in every request.
		const early = "add_action( 'wp_loaded', static function () { if ( WC()->cart ) { WC()->cart->calculate_totals(); } }, 1 );";
		const old = "add_action( 'woocommerce_checkout_init', static function ( $checkout ) { $fields = $checkout->checkout_fields; $fields['billing']['billing_e2e'] = array( 'type' => 'text', 'label' => 'E2E old' ); $checkout->checkout_fields = $fields; } );";

		await withOptions( { woocommerce_shipping_cost_requires_address: 'yes' }, async () => {
			for ( const code of [ '', early ] ) {
				for ( const layout_mode of [ 'modern', 'classic' ] ) {
					await withPlugin( code, async () => {
						configure( { checkout: { layout_mode, name_mode: 'full' } } );
						const page = await visitor();
						const main = 'modern' === layout_mode ? 'shipping' : 'billing';
						await page.goto( `${ base }/k-checkout/?add-to-cart=${ product }`, { waitUntil: 'networkidle' } );
						const word = `${ layout_mode }${ code ? ', totals in every request' : ', buy now link' }`;
						check( `${ word }: one field for the name`, [ await page.locator( `[name=${ main }_full_name]` ).count(), await page.locator( `[name=${ main }_first_name]` ).count() ], [ 1, 0 ] );
						await type( page, `${ main }_full_name`, 'Ada Rahman' );
						await address( page, main, DHAKA );
						await type( page, 'billing_email', 'ada@example.com' );
						const result = await placeOrder( page );
						check( `${ word }: the order`, [ result.problems, result.placed ], [ [], true ] );
						await page.context().close();
					} );
				}
			}
		} );

		await withPlugin( old, async () => {
			configure( { checkout: { layout_mode: 'classic' } } );
			const page = await toCheckout();
			check( 'fields that an old plugin writes into the list itself', await page.locator( '[name=billing_e2e]' ).count(), 1 );
		} );

		// Stripe asks for the checkout while the head is printed, and with it comes the old plugin.
		const both = `${ old.replace( "'label' => 'E2E old'", "'label' => 'E2E old', 'required' => true" ) } add_action( 'wp_enqueue_scripts', static function () { if ( is_checkout() ) { WC()->checkout(); } }, 1 );
			add_action( 'woocommerce_checkout_create_order', static function ( $order, $data ) { $order->update_meta_data( '_e2e_old', $data['billing_e2e'] ?? '' ); }, 10, 2 );`;

		await withPlugin( both, async () => {
			for ( const name_mode of [ 'full', 'split' ] ) {
				configure( { checkout: { name_mode } } );
				const page = await toCheckout();
				check( `written into the list, and read early, ${ name_mode }`, [ await page.locator( '[name=billing_e2e]' ).count(), await page.locator( '[name=shipping_full_name]' ).count() ], [ 1, 'full' === name_mode ? 1 : 0 ] );
				await address( page, 'shipping', DHAKA );
				await type( page, 'full' === name_mode ? 'shipping_full_name' : 'shipping_first_name', 'Ada Rahman' );
				await type( page, 'billing_email', 'ada@example.com' );
				await type( page, 'billing_e2e', 'V1' );
				const result = await placeOrder( page );
				check( 'it is in the order', [ result.problems, result.placed, php( "echo wc_get_orders( array( 'limit' => 1 ) )[0]->get_meta( '_e2e_old' );" ) ], [ [], true, 'V1' ] );
				await page.context().close();
			}
		} );
	},

	async 'checkout: the consent box is asked for before a payment window opens'() {
		const code = `add_action( 'wc_ajax_kcp_e2e_check', static function () {
			// As PayPal's plugin does it.
			$form = new class() extends WC_Checkout { public function __construct() {} public function look() { $errors = new WP_Error(); $data = $this->get_posted_data(); $this->validate_checkout( $data, $errors ); return $errors->get_error_messages(); } };
			wp_send_json( $form->look() );
		} );`;
		const page_id = Number( php( "echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E returns' ) );" ) );

		try {
			await withPlugin( code, async () => {
				configure( { legal: { require_consent: true, returns_page: page_id } } );
				const page = await toCheckout();
				await address( page, 'shipping', DHAKA );
				await type( page, 'billing_email', 'ada@example.com' );
				const look = () => page.evaluate( async () => ( await fetch( '/?wc-ajax=kcp_e2e_check', { method: 'POST', body: new FormData( document.querySelector( 'form.checkout' ) ) } ) ).json() );
				const missing = await look();
				check( 'not ticked: the payment plugin is told', missing.length, 1 );
				const refused = await placeOrder( page );
				check( 'and the customer, once', [ refused.placed, refused.problems.filter( ( text ) => missing.includes( text ) ).length ], [ false, 1 ] );
				await page.locator( '[name=kcp_legal_consent]' ).check( { force: true } );
				check( 'ticked: nothing in the way', await look(), [] );
				check( 'and the order goes through', ( await placeOrder( page ) ).placed, true );
			} );
		} finally {
			php( `wp_delete_post( ${ page_id }, true );` );
		}
	},

	async 'checkout: one payment box, wherever the theme puts it'() {
		for ( const [ hook, priority ] of [ [ 'woocommerce_checkout_after_customer_details', 20 ], [ 'woocommerce_checkout_order_review', 30 ], [ 'woocommerce_checkout_after_order_review', 10 ], [ 'e2e_place_of_theme', 10 ] ] ) {
			await withPlugin( `add_action( 'woocommerce_checkout_after_order_review', static fn() => do_action( 'e2e_place_of_theme' ) );
			add_action( 'wp', static function () {
				remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
				add_action( '${ hook }', 'woocommerce_checkout_payment', ${ priority } );
				remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
				add_action( 'woocommerce_after_checkout_form', 'woocommerce_checkout_coupon_form', 5 );
				remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 );
				add_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 5 );
			} );
			add_action( 'wp_footer', static function () { echo '<i class="e2e-after" data-priority="' . (int) has_action( '${ hook }', 'woocommerce_checkout_payment' ) . '" hidden></i>'; } );`, async () => {
				for ( const layout_mode of [ 'modern', 'classic' ] ) {
					configure( { checkout: { layout_mode } } );
					const page = await toCheckout();
					check( `${ hook } ${ priority }, ${ layout_mode }`, await contents( page ), COMPLETE );
					check( 'one field for a code, one form to log in', [ await page.locator( '[name=coupon_code], .kcp-coupon__input' ).count(), await page.locator( 'form.login' ).count() ], [ 1, 1 ] );
					check( 'the theme has its box back', await page.locator( '.e2e-after' ).getAttribute( 'data-priority' ), String( priority ) );
					await page.context().close();
				}
			} );
		}

		// Billing and delivery in one column, and a form for a code where the theme wants it.
		await withPlugin( `add_action( 'wp', static function () {
			remove_action( 'woocommerce_checkout_shipping', array( WC()->checkout(), 'checkout_form_shipping' ) );
			add_action( 'woocommerce_checkout_billing', array( WC()->checkout(), 'checkout_form_shipping' ) );
			remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
			add_action( 'woocommerce_after_checkout_form', 'woocommerce_checkout_coupon_form', 5 );
		} );`, async () => {
			for ( const layout_mode of [ 'modern', 'classic' ] ) {
				configure( { checkout: { layout_mode, show_coupon: false } } );
				const page = await toCheckout();
				check( `the delivery address elsewhere, ${ layout_mode }: once`, [ await page.locator( '[name=shipping_first_name]' ).count(), await page.locator( '[name=order_comments]' ).count() ], [ 1, 1 ] );
				check( 'without a field of Kanzoo, the form for a code of the theme stays', await page.locator( 'form.checkout_coupon [name=coupon_code]' ).count(), 1 );
				await address( page, 'modern' === layout_mode ? 'shipping' : 'billing', DHAKA );
				await type( page, 'billing_email', 'ada@example.com' );
				const result = await placeOrder( page );
				check( 'and the order goes through', [ result.problems, result.placed ], [ [], true ] );
				await page.context().close();
			}
		} );
	},

	async 'layout: a strip of logos as wide as the row, and a long name for the delivery'() {
		const strip = "data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%27620%27 height=%2750%27/%3E";

		for ( const name of [ 'Cards and wallets', 'Pay Online(Credit/Debit Card/MobileBanking/NetBanking/bKash)' ] ) {
			await withPlugin( `
				add_filter( 'woocommerce_gateway_title', static fn( $text, $id ) => 'cod' === $id ? '${ name }' : $text, 99, 2 );
				add_filter( 'woocommerce_gateway_icon', static fn( $icon, $id ) => 'cod' === $id ? '<img style="width: 100%;" src="${ strip }" alt="Cards">' : $icon, 99, 2 );
				add_filter( 'woocommerce_shipping_rate_label', static fn() => 'Courier(Pathao/Steadfast/RedX/Paperfly/eCourier/Sundarban)', 99 );
				add_action( 'wp_head', static function () { echo '<style>* { overflow-wrap: normal; word-break: normal; }</style>'; } );`, async () => {
				for ( const layout_mode of [ 'modern', 'classic' ] ) {
					configure( { checkout: { layout_mode } } );
					const page = await toCheckout( { viewport: { width: 390, height: 800 } } );
					await address( page, 'modern' === layout_mode ? 'shipping' : 'billing', DHAKA );
					await settled( page );
					const found = await page.evaluate( () => {
						const at = ( node ) => node.getBoundingClientRect();
						const logo = at( document.querySelector( '.payment_method_cod .kcp-radio-card__icon img' ) );
						const title = document.querySelector( '.payment_method_cod .kcp-radio-card__title' );
						const range = document.createRange();
						range.selectNodeContents( title );
						const lines = [ ...range.getClientRects() ];
						return {
							covered: lines.filter( ( line ) => line.right > logo.left + 1 && line.left < logo.right - 1 && line.bottom > logo.top + 1 && line.top < logo.bottom - 1 ).length,
							words: Math.max( ...lines.map( ( line ) => line.width ) ) > 90,
							logo: logo.width > 60,
							page: document.documentElement.scrollWidth,
						};
					} );
					check( `${ name.slice( 0, 17 ) }, ${ layout_mode }: name and logo side by side, and the page fits`, found, { covered: 0, words: true, logo: true, page: 390 } );

					if ( 'modern' === layout_mode ) {
						await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
						check( 'the cart fits too', await page.evaluate( () => [ document.documentElement.scrollWidth, /Courier/.test( document.body.innerText ) ] ), [ 390, true ] );
					}

					await page.context().close();
				}
			} );
		}
	},

	async 'pages: a theme that reads the page before it shows it'() {
		const early = {
			'in the head': "add_action( 'wp_head', static function () { if ( is_page() ) { echo '<meta name=\"description\" content=\"' . esc_attr( wp_trim_words( do_shortcode( get_post()->post_content ) ) ) . '\">'; } } );",
			'before the page': "add_action( 'template_redirect', static function () { if ( is_page() ) { do_shortcode( get_post()->post_content ); do_shortcode( get_post()->post_content ); } } );",
			'as content in the head': "add_action( 'wp_head', static function () { if ( is_page() ) { apply_filters( 'the_content', get_post()->post_content ); } } );",
		};
		configure();

		for ( const [ name, code ] of Object.entries( early ) ) {
			await withPlugin( `${ code } add_action( 'template_redirect', static function () { if ( is_checkout() ) { wc_add_notice( 'E2E word to the customer', 'notice' ); } }, 5 );`, async () => {
				const page = await toCheckout();
				check( `${ name }: the checkout, once`, await contents( page ), COMPLETE );
				check( `${ name }: and what WooCommerce has to say`, await page.evaluate( () => document.body.innerText.split( 'E2E word to the customer' ).length - 1 ), 1 );
				await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
				check( `${ name }: the cart, once`, await page.locator( '.kcp-cart__form' ).count(), 1 );
				await page.goto( `${ base }/k-myaccount/`, { waitUntil: 'networkidle' } );
				check( `${ name }: the account, once`, await page.locator( '.kcp-auth form.login' ).count(), 1 );
				await page.context().close();
			} );
		}

		// Block themes make the whole page before the head.
		for ( const theme of usable( 'twentytwentytwo' ) ) {
			wp( 'theme', 'activate', theme );

			try {
				await withPlugin( early[ 'before the page' ], async () => {
					const page = await toCheckout();
					check( `${ theme }: the checkout, once`, await page.locator( 'form.checkout #place_order' ).count(), 1 );
					await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
					check( `${ theme }: the cart, once`, await page.locator( '.kcp-cart__form' ).count(), 1 );
				} );
			} finally {
				wp( 'theme', 'activate', 'twentytwentyone' );
			}
		}
	},

	async 'pages: the page is made before the head'() {
		// As WordPress does it for a template of the block editor in a classic theme.
		const code = `
			add_filter( 'template_include', static function () {
				$file = get_temp_dir() . 'kcp-e2e-template.php';
				file_put_contents( $file, '<?php the_post(); ob_start(); the_content(); $page = ob_get_clean(); ?><!doctype html><html><head><?php wp_head(); ?></head><body <?php body_class(); ?>><?php echo $page; wp_footer(); ?></body></html>' );
				return $file;
			} );
			add_action( 'wp_head', static function () { echo '<style>@media (max-width:767px){.e2e-wide{display:none}}@media (min-width:768px){.e2e-small{display:none}}</style>'; } );`;
		configure();

		await withPlugin( code, async () => {
			const once = await toCheckout();
			check( 'the shortcode once', await once.locator( 'form.checkout' ).count(), 1 );

			await withPage( '<div class="e2e-small">[kanzoo_checkout]</div><div class="e2e-wide">[kanzoo_checkout]</div>', async ( url ) => {
				const page = await visitor();
				await page.goto( `${ base }/?add-to-cart=${ product }` );
				await page.goto( url, { waitUntil: 'networkidle' } );
				check( 'twice: one form, where it is seen', [ await page.locator( 'form.checkout' ).count(), await page.locator( '.e2e-wide #place_order' ).isVisible() ], [ 1, true ] );
				await address( page, 'shipping', DHAKA );
				await type( page, 'billing_email', 'ada@example.com' );
				const result = await placeOrder( page );
				check( 'and the order goes through', [ result.problems, result.placed ], [ [], true ] );
			} );
		} );
	},

	async 'pages: one place for phones and one for computers'() {
		configure();
		const styles = "add_action( 'wp_head', static function () { echo '<style>@media (max-width:767px){.e2e-wide{display:none}}@media (min-width:768px){.e2e-small{display:none}}</style>'; } );";

		for ( const [ code, selector ] of [ [ 'kanzoo_checkout', '#place_order' ], [ 'kanzoo_cart', '.checkout-button' ], [ 'kanzoo_my_account', '#username' ], [ 'kanzoo_order_tracking', '[name=orderid]' ] ] ) {
			await withPlugin( styles, () => withPage( `<div class="e2e-small">[${ code }]</div><div class="e2e-wide">[${ code }]</div>`, async ( url ) => {
				const page = await visitor();
				await page.goto( `${ base }/?add-to-cart=${ product }` );
				await page.goto( url, { waitUntil: 'networkidle' } );
				const state = async () => [ await page.locator( selector ).count(), await page.locator( selector ).first().isVisible(), await page.evaluate( ( target ) => Boolean( document.querySelector( target ).closest( '.e2e-wide' ) ), selector ) ];
				check( `${ code }: on a computer`, await state(), [ 1, true, true ] );

				if ( 'kanzoo_checkout' === code ) {
					await address( page, 'shipping', DHAKA );
					await type( page, 'billing_email', 'ada@example.com' );
				}

				await page.setViewportSize( { width: 390, height: 800 } );
				await page.waitForTimeout( 1200 );
				await page.waitForLoadState( 'networkidle' );
				check( `${ code }: on a phone`, await state(), [ 1, true, false ] );

				if ( 'kanzoo_checkout' === code ) {
					const result = await placeOrder( page );
					check( 'an order from the place that was moved', [ result.problems, result.placed ], [ [], true ] );
				}

				check( `${ code }: no script errors`, page.errors, [] );
			} ) );
		}
	},

	async 'layout: a payment method with a long name and a logo with a width in percent'() {
		const title = 'Pay Online(Credit/Debit Card/MobileBanking/NetBanking/bKash)';
		const logo = "data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%27130%27 height=%2742%27/%3E";

		await withPlugin( `
			add_filter( 'woocommerce_gateway_title', static fn( $text, $id ) => 'cod' === $id ? '${ title }' : $text, 99, 2 );
			add_filter( 'woocommerce_gateway_icon', static fn( $icon, $id ) => 'cod' === $id ? '<img style="max-width: 25%;" src="${ logo }" alt="Checked">' : $icon, 99, 2 );`, async () => {
			const order = JSON.parse( php( `
				$o = wc_create_order();
				$o->add_product( wc_get_product( ${ product } ), 12 );
				$o->set_address( array( 'first_name' => 'Ada', 'country' => 'BD', 'email' => 'e2e-long@example.com' ), 'billing' );
				$o->set_payment_method( 'cod' );
				$o->set_payment_method_title( '${ title }' );
				$o->calculate_totals();
				$o->save();
				echo wp_json_encode( array( 'id' => $o->get_id(), 'thanks' => $o->get_checkout_order_received_url(), 'pay' => $o->get_checkout_payment_url() ) );` ) );

			// Many themes do not break long words, and WordPress's own do.
			await withPlugin( "add_action( 'wp_head', static function () { echo '<style>* { overflow-wrap: normal; word-break: normal; }</style>'; } );", async () => {
				for ( const layout_mode of [ 'modern', 'classic' ] ) {
					configure( { checkout: { layout_mode } } );
					for ( const width of [ 320, 360, 412 ] ) {
						const page = await toCheckout( { viewport: { width, height: 800 } } );
						await settled( page );
						check( `${ layout_mode }, a theme that does not break words, ${ width }: nothing covers the name`, await page.evaluate( () => {
							const logo = document.querySelector( '.payment_method_cod .kcp-radio-card__icon img' ).getBoundingClientRect();
							const range = document.createRange();
							range.selectNodeContents( document.querySelector( '.payment_method_cod .kcp-radio-card__title' ) );
							return [ ...range.getClientRects() ].filter( ( line ) => line.right > logo.left + 1 && line.left < logo.right - 1 && line.bottom > logo.top + 1 && line.top < logo.bottom - 1 ).length;
						} ), 0 );
						await page.context().close();
					}
				}
			} );

			for ( const width of [ 320, 390 ] ) {
				const screen = { viewport: { width, height: 800 } };
				// How far something reaches past the page, and how wide the narrowest name of a product is.
				const measure = ( page ) => page.evaluate( () => {
					const fit = document.querySelector( '.kcp-fit' ).getBoundingClientRect();
					const inside = [ ...document.querySelectorAll( '.kcp-fit :is(table, td, th, label, button, input)' ) ].filter( ( node ) => node.offsetWidth > 1 && node.getBoundingClientRect().right > fit.right + 1 );
					return [ inside.length, document.documentElement.scrollWidth - window.innerWidth ];
				} );

				for ( const layout_mode of [ 'modern', 'classic' ] ) {
					configure( { checkout: { layout_mode } } );
					const page = await toCheckout( screen );
					await settled( page );
					check( `${ layout_mode } checkout at ${ width }`, await measure( page ), [ 0, 0 ] );
					const size = await page.locator( '.payment_method_cod .kcp-radio-card__icon img' ).boundingBox();
					check( 'the logo can be read', [ size.height > 14, size.height < 25, size.width > 45 ], [ true, true, true ] );
					await page.context().close();
				}

				const page = await visitor( screen );

				for ( const [ name, url ] of Object.entries( { 'order received': order.thanks, 'paying later': order.pay } ) ) {
					await page.goto( url, { waitUntil: 'networkidle' } );
					check( `${ name } at ${ width }`, await measure( page ), [ 0, 0 ] );
				}

				await page.goto( `${ base }/k-track/` );
				await page.fill( '[name=orderid]', String( order.id ) );
				await page.fill( '[name=order_email]', 'e2e-long@example.com' );
				await Promise.all( [ page.waitForNavigation(), page.click( '[name=track]' ) ] );
				check( `tracking at ${ width }`, await measure( page ), [ 0, 0 ] );
				await page.context().close();
			}

			php( `wc_get_order( ${ order.id } )->delete( true );` );
		} );

		// Amounts stay in one piece, whatever stands in the other rows.
		const plain = php( `$o = wc_create_order(); $o->add_product( wc_get_product( ${ product } ), 120 ); $o->set_payment_method_title( 'Cash on delivery' ); $o->calculate_totals(); $o->save(); echo $o->get_checkout_payment_url();` );
		configure();
		const page = await visitor( { viewport: { width: 320, height: 800 } } );
		await page.goto( plain, { waitUntil: 'networkidle' } );
		check( 'no amount is broken in two', await page.evaluate( () => [ ...document.querySelectorAll( '.shop_table .woocommerce-Price-amount' ) ].filter( ( node ) => new Set( [ ...node.getClientRects() ].map( ( line ) => Math.round( line.top ) ) ).size > 1 ).length ), 0 );
	},

	async 'tracking: says what happened, and nothing else'() {
		configure();
		const order = ( status, extra = '' ) => JSON.parse( php( `
			$o = wc_create_order();
			$o->add_product( wc_get_product( ${ product } ) );
			$o->set_address( array( 'first_name' => 'Ada', 'country' => 'BD', 'email' => 'e2e-steps@example.com' ), 'billing' );
			$o->set_payment_method( 'cod' );
			$o->calculate_totals();
			$o->set_status( '${ status }' );
			$o->save();
			${ extra }
			$o->save();
			echo wp_json_encode( array( 'id' => $o->get_id(), 'thanks' => $o->get_checkout_order_received_url() ) );` ) );
		const page = await visitor();
		const steps = async ( id ) => {
			await page.goto( `${ base }/k-track/` );
			await page.fill( '[name=orderid]', String( id ) );
			await page.fill( '[name=order_email]', 'e2e-steps@example.com' );
			await Promise.all( [ page.waitForNavigation(), page.click( '[name=track]' ) ] );
			return page.evaluate( () => [ ...document.querySelectorAll( '.kcp-timeline__item' ) ].map( ( item ) => `${ item.querySelector( '.kcp-timeline__label' ).innerText } ${ item.className.match( /--(\w+)$/ )[ 1 ] }` ) );
		};

		await withPlugin( `
			add_action( 'init', static fn() => register_post_status( 'wc-e2e-sent', array( 'public' => true, 'exclude_from_search' => false, 'show_in_admin_all_list' => true ) ) );
			add_filter( 'wc_order_statuses', static fn( $all ) => $all + array( 'wc-e2e-sent' => 'Handed to the courier' ) );`, async () => {
			const made = [];
			const see = async ( label, status, extra, expected ) => {
				const one = order( status, extra );
				made.push( one.id );
				check( label, await steps( one.id ), expected );
				return one;
			};
			await see( 'paid on delivery, on its way through the shop', 'processing', '$o->set_date_paid( null );', [ 'Order placed done', 'Order confirmed done', 'Preparing your order current', 'On the way pending', 'Completed pending' ] );
			await see( 'paid', 'processing', '$o->set_date_paid( time() );', [ 'Order placed done', 'Payment confirmed done', 'Preparing your order current', 'On the way pending', 'Completed pending' ] );
			await see( 'waiting for the money', 'on-hold', '', [ 'Order placed current', 'Payment confirmed pending', 'Preparing your order pending', 'On the way pending', 'Completed pending' ] );
			await see( 'a status of the shop itself', 'e2e-sent', '$o->set_date_paid( null );', [ 'Order placed done', 'Order confirmed done', 'Handed to the courier current', 'Completed pending' ] );
			const done = await see( 'completed', 'completed', "$o->set_date_paid( '2026-03-02' ); $o->set_date_completed( '2026-03-04 12:00:00' ); $o->add_order_note( 'E2E note', 1 );", [ 'Order placed done', 'Payment confirmed done', 'Preparing your order done', 'On the way done', 'Completed current' ] );
			check( 'the day it was completed, not the day somebody edited it', await page.locator( '.kcp-timeline__item--current .kcp-timeline__date' ).innerText(), php( `echo wc_format_datetime( wc_get_order( ${ done.id } )->get_date_completed() );` ) );
			check( 'no frame around the result', await page.evaluate( () => [ document.activeElement.className, getComputedStyle( document.activeElement ).outlineStyle ] ), [ 'kcp-tracking__result', 'none' ] );

			await withOptions( { timezone_string: 'Asia/Dhaka' }, async () => {
				await steps( done.id );
				const time = php( `$n = wc_get_order_notes( array( 'order_id' => ${ done.id }, 'type' => 'customer' ) )[0]; echo wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $n->date_created->getTimestamp() );` );
				check( 'notes in the time of the shop', await page.locator( '.kcp-notes__date' ).innerText(), time );
			} );

			for ( const [ status, words ] of [ [ 'on-hold', /has been received[\s\S]*confirmation email/ ], [ 'refunded', /has been received[\s\S]*has been refunded/ ] ] ) {
				const one = order( status );
				made.push( one.id );
				await page.goto( one.thanks, { waitUntil: 'networkidle' } );
				check( `order received, ${ status }`, words.test( await page.locator( '.kcp-thankyou__head' ).innerText() ), true );
			}

			php( `foreach ( array( ${ made.join() } ) as $id ) { wc_get_order( $id )->delete( true ); }` );
		} );
	},

	async 'passwords: can be looked at while typing'() {
		await withOptions( { woocommerce_registration_generate_password: 'no', woocommerce_enable_signup_and_login_from_checkout: 'yes', woocommerce_enable_myaccount_registration: 'yes' }, async () => {
			configure( { account: { auth_layout: 'tabs' } } );
			const page = await visitor( { viewport: { width: 390, height: 800 } } );
			await page.goto( `${ base }/k-myaccount/`, { waitUntil: 'networkidle' } );
			const look = async ( id ) => {
				const button = page.locator( `#${ id } ~ .kcp-password__toggle` );
				await page.fill( `#${ id }`, 'Sesame-opens-4821-doors' );
				const before = [ await page.locator( `#${ id }` ).getAttribute( 'type' ), await button.getAttribute( 'aria-label' ) ];
				await button.click();
				const box = await button.boundingBox();
				return [ await button.count(), Math.round( box.width ) >= 44, ...before, await page.locator( `#${ id }` ).getAttribute( 'type' ), await button.getAttribute( 'aria-label' ) ];
			};
			const good = [ 1, true, 'password', 'Show password', 'text', 'Hide password' ];
			check( 'logging in', await look( 'password' ), good );
			await page.click( '#kcp-tab-register' );
			check( 'registering', await look( 'reg_password' ), good );
			await page.fill( '#reg_email', 'shopper@example.com' );
			await Promise.all( [ page.waitForNavigation(), page.click( '[name=register]' ) ] );
			const noScript = await ( await browser.newContext( { javaScriptEnabled: false } ) ).newPage();
			await noScript.goto( `${ base }/k-myaccount/` );
			check( 'without JavaScript both forms are there, without tabs', [ await noScript.locator( '#username' ).isVisible(), await noScript.locator( '#reg_email' ).isVisible(), await noScript.locator( '#kcp-tab-login' ).isVisible() ], [ true, true, false ] );
			await noScript.context().close();
			check( 'after a mistake that form is still in front', [ await page.locator( '#reg_email' ).isVisible(), await page.locator( '#password' ).isVisible(), await page.locator( '#kcp-tab-register' ).getAttribute( 'aria-selected' ) ], [ true, false, 'true' ] );
			check( 'with the reason', await page.locator( '.woocommerce-error' ).count(), 1 );

			const checkout = await toCheckout();
			await checkout.check( '#createaccount' );
			await checkout.waitForTimeout( 500 );
			check( 'at the checkout', await checkout.locator( '#account_password ~ .kcp-password__toggle' ).count(), 1 );
			check( 'with room above it', await checkout.evaluate( () => document.getElementById( 'account_password' ).getBoundingClientRect().top - document.querySelector( '.create-account label' ).getBoundingClientRect().bottom >= 10 ), true );
			check( 'no script errors', [ ...page.errors, ...checkout.errors ], [] );
		} );
	},

	async 'cart: taking out the last product, and bringing it back'() {
		for ( const ajax_updates of [ true, false ] ) {
			configure( { cart: { ajax_updates } } );
			const page = await visitor();
			// The address that added it: going there again would add another one.
			await page.goto( `${ base }/k-cart/?add-to-cart=${ product }`, { waitUntil: 'networkidle' } );
			const state = () => page.evaluate( () => [ document.querySelectorAll( '[data-kcp-cart-item]' ).length, document.querySelectorAll( '.kcp-empty--cart' ).length, document.querySelectorAll( '.kcp-cart__title' ).length, /removed/.test( document.querySelector( '.woocommerce-notices-wrapper' )?.innerText ), Boolean( document.querySelector( '.woocommerce-notices-wrapper .restore-item' ) ) ] );
			const word = ajax_updates ? 'updates by themselves' : 'updates with the button';
			await page.click( '.product-remove a' );
			await page.waitForSelector( '.kcp-empty--cart' );
			check( `${ word }: the empty cart, with the way back`, await state(), [ 0, 1, 0, true, true ] );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle' } ), page.click( '.restore-item' ) ] );
			check( `${ word }: and back, one and not two`, [ ...( await state() ).slice( 0, 2 ), await page.locator( 'input.qty' ).inputValue() ], [ 1, 0, '1' ] );

			if ( ajax_updates ) {
				await page.click( '[data-kcp-qty-step="-1"]' );
				await page.waitForSelector( '.kcp-empty--cart' );
				check( 'minus at one does the same', await state(), [ 0, 1, 0, true, true ] );
			}
			check( 'no script errors', page.errors, [] );
		}
	},

	async 'cart: no connection, and a server that does not answer'() {
		configure();
		const page = await visitor();
		await page.goto( `${ base }/?add-to-cart=${ product }` );
		await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
		const state = () => page.evaluate( () => [ document.querySelector( '.kcp-cart input.qty' ).value, [ ...document.querySelectorAll( '.kcp-cart .woocommerce-error li' ) ].map( ( node ) => node.innerText.trim() ) ] );
		const sorry = [ '1', [ 'Something went wrong. Please try again.' ] ];

		await page.evaluate( () => {
			window.kcpSame = true;
		} );
		await page.context().setOffline( true );
		await page.click( '[data-kcp-qty-step="1"]' );
		await page.waitForFunction( () => window.KanzooCommercePages.cartApi.open || document.querySelector( '.kcp-cart .woocommerce-error' ) );
		await cartSettled( page );
		check( 'the cart stays, with the old number and a word about it', await state(), sorry );
		await page.context().setOffline( false );
		await page.click( '[data-kcp-qty-step="1"]' );
		await page.waitForFunction( () => window.KanzooCommercePages.cartApi.open );
		await cartSettled( page );
		check( 'then it works', await state(), [ '2', [] ] );
		check( 'on the same page', await page.evaluate( () => window.kcpSame ), true );
		await page.click( '[data-kcp-qty-step="-1"]' );
		await page.waitForFunction( () => window.KanzooCommercePages.cartApi.open );
		await cartSettled( page );

		await page.route( /wc-ajax=kcp_update_quantity/, ( route ) => route.fulfill( { status: 503, contentType: 'text/html', body: '<h1>Service Unavailable</h1>' } ) );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle' } ), page.click( '[data-kcp-qty-step="1"]' ) ] );
		check( 'a useless answer: the cart of the shop, and why', await state(), sorry );
		await page.unroute( /wc-ajax=kcp_update_quantity/ );
		await page.reload( { waitUntil: 'networkidle' } );
		check( 'said once', await state(), [ '1', [] ] );

		// Nothing comes back at all, and the customer goes on.
		await page.route( /wc-ajax=kcp_update_quantity/, () => {} );
		await page.click( '[data-kcp-qty-step="1"]' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle', timeout: 20000 } ), page.click( '.checkout-button' ) ] );
		check( 'no answer: the checkout opens all the same', await page.locator( '#place_order' ).count(), 1 );
	},

	async 'checkout: totals that got lost are asked for again'() {
		configure();
		const page = await toCheckout();
		let lost = 0;
		await page.route( /wc-ajax=update_order_review/, ( route ) => {
			lost++;
			return lost <= 2 ? route.fulfill( { status: 500, body: 'no' } ) : route.continue();
		} );
		await page.evaluate( () => window.jQuery( document.body ).trigger( 'update_checkout' ) );
		await page.waitForFunction( () => document.querySelector( '.kcp-section--payment .woocommerce-error, .woocommerce-error' ), null, { timeout: 10000 } );
		check( 'after the second time the customer is told', /could not be updated/.test( await page.locator( '.woocommerce-error' ).innerText() ), true );
		await page.waitForFunction( () => ! document.querySelector( '.woocommerce-error' ), null, { timeout: 15000 } );
		await settled( page );
		check( 'then it goes on by itself', [ lost, await page.locator( '.blockOverlay' ).count(), await page.locator( '.woocommerce-error' ).count() ], [ 3, 0, 0 ] );
	},

	async 'cart: a customer who comes back from the payment provider'() {
		configure();
		const page = await toCheckout();
		await address( page, 'shipping', DHAKA );
		await type( page, 'billing_email', 'ada@example.com' );

		// A provider that sends the customer away and says nothing when the payment has failed.
		await withPlugin( `add_filter( 'woocommerce_cod_process_payment_order_status', static fn() => 'pending' );
			add_action( 'woocommerce_checkout_order_processed', static function ( $id ) { WC()->session->set( 'order_awaiting_payment', $id ); wp_send_json( array( 'result' => 'success', 'redirect' => home_url( '/k-cart/?from=provider' ) ) ); } );`, async () => {
			await page.click( 'label[for=payment_method_cod]' );
			await settled( page );
			await Promise.all( [ page.waitForURL( /from=provider/ ), page.click( '#place_order' ) ] );
			await page.waitForLoadState( 'networkidle' );
		} );
		const order = lastOrder();
		const said = () => page.evaluate( () => [ ...document.querySelectorAll( '.kcp-notice' ) ].map( ( node ) => node.innerText.trim() ).filter( ( text ) => /not received a payment/.test( text ) ) );
		check( 'the cart says that the order is not paid', ( await said() ).map( ( text ) => text.includes( `#${ order.id }` ) ), [ true ] );
		await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
		check( 'so does the checkout', ( await said() ).length, 1 );
		await page.goto( `${ base }/?add-to-cart=${ product }` );
		await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
		check( 'with another cart it would be another order', await said(), [] );

		// Browsers leave out the cookies when another website sends a form.
		const cookies = ( await page.context().cookies() ).map( ( one ) => `${ one.name }=${ one.value }` ).join( '; ' );
		const post = ( path, headers ) => new Promise( ( resolve, reject ) => {
			const sent = httpRequest( base + path, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', ...headers } }, ( answer ) => {
				answer.resume();
				resolve( [ answer.statusCode, String( answer.headers.location || '' ).replace( base, '' ) ] );
			} );
			sent.on( 'error', reject );
			sent.end( 'status=FAILED' );
		} );
		const away = { 'Sec-Fetch-Site': 'cross-site' };
		check( 'without them the browser is asked to come again, with them', await post( '/k-cart/?cancel_order=true&x=1', away ), [ 303, '/k-cart/?cancel_order=true&x=1' ] );
		check( 'also at the checkout', ( await post( '/k-checkout/', away ) )[ 0 ], 303 );
		check( 'not when the customer is known', ( await post( '/k-cart/', { ...away, Cookie: cookies } ) )[ 0 ], 200 );
		check( 'not from the shop itself', ( await post( '/k-cart/', { 'Sec-Fetch-Site': 'same-origin' } ) )[ 0 ], 200 );
		check( 'not where the gateway reads the answer', ( await post( `/k-checkout/order-received/${ order.id }/?key=x`, away ) )[ 0 ], 200 );
		php( `wc_get_order( ${ order.id } )->delete( true );` );
	},

	async 'speed: page caches do not keep the cart of one visitor for the next'() {
		configure();
		const page = await visitor();
		const kept = async ( path ) => ( await page.goto( base + path ) ).headers()[ 'cache-control' ]?.includes( 'no-cache' ) ? 'not kept' : 'kept';

		await withPage( '[kanzoo_mini_cart]', async ( url ) => {
			check( 'the tracking page', await kept( '/k-track/' ), 'not kept' );
			check( 'an empty mini cart', await kept( url.replace( base, '' ) ), 'kept' );
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await withPlugin( "add_action( 'wp_footer', static function () { echo '<i class=\"e2e-cache\">' . ( defined( 'DONOTCACHEPAGE' ) ? 'not kept' : 'kept' ) . '</i>'; } );", async () => {
				await page.goto( url );
				check( 'a mini cart with products', await page.locator( '.e2e-cache' ).innerText(), 'not kept' );
			} );
		} );
	},

	async 'design: the file of the shop\'s colours'() {
		const sheet = () => php( "echo Kanzoo\\CommercePages\\CSS_Generator::cached_url();" );
		configure();

		// Files of WordPress that belong to somebody else: it would ask for FTP details.
		await withPlugin( "add_filter( 'filesystem_method', static fn() => 'ftpext' );", async () => {
			php( 'Kanzoo\\CommercePages\\CSS_Generator::clear_cache();' );
			const page = await visitor();
			const answer = await page.goto( `${ base }/k-track/`, { waitUntil: 'networkidle' } );
			const href = await page.locator( 'link#kcp-design-css' ).getAttribute( 'href' );
			check( 'the page opens and has its file', [ answer.status(), ( await fetch( href ) ).status ], [ 200, 200 ] );
			php( "Kanzoo\\CommercePages\\Settings::save( array( 'design' => array( 'color_accent' => '#0f766e' ) ) + Kanzoo\\CommercePages\\Settings::all() );" );
			check( 'pages in a page cache still find the earlier file', ( await fetch( href ) ).status, 200 );
			check( 'and new pages have a new one', sheet() === href.split( '?' )[ 0 ], false );
		} );

		check( 'a design of three months ago stays too, for pages in a page cache; an old one goes', JSON.parse( php( `$is = Kanzoo\\CommercePages\\CSS_Generator::cache_dir()['path'] . '/' . basename( strtok( Kanzoo\\CommercePages\\CSS_Generator::cached_url(), '?' ) ); $was = dirname( $is ) . '/kcp-design-1.css'; copy( $is, $was ); touch( $is, time() - 90 * DAY_IN_SECONDS ); touch( $was, time() - 40 * DAY_IN_SECONDS ); Kanzoo\\CommercePages\\Settings::flush(); clearstatcache(); echo wp_json_encode( array( file_exists( $is ), file_exists( $was ) ) );` ) ), [ true, false ] );
		check( 'two changes in one second are two files', JSON.parse( php( 'Kanzoo\\CommercePages\\Settings::flush(); $a = Kanzoo\\CommercePages\\CSS_Generator::cached_url(); Kanzoo\\CommercePages\\Settings::flush(); echo wp_json_encode( $a !== Kanzoo\\CommercePages\\CSS_Generator::cached_url() );' ) ), true );
		check( 'behind a proxy that adds https', php( "$_SERVER['HTTPS'] = 'on'; echo strtok( Kanzoo\\CommercePages\\CSS_Generator::cached_url(), ':' );" ), 'https' );
		check( 'no drafts are left behind', php( "echo count( glob( Kanzoo\\CommercePages\\CSS_Generator::cache_dir()['path'] . '/*.tmp' ) );" ), '0' );
	},

	async 'checkout: every field and message has the name that is on the page'() {
		configure();
		const phone = { viewport: { width: 320, height: 740 } };
		const page = await toCheckout( phone );
		const errors = async () => {
			await page.click( 'label[for=payment_method_cod]' );
			await settled( page );
			await page.click( '#place_order' );
			await page.waitForSelector( '.woocommerce-NoticeGroup-checkout li' );
			// The page moves to the messages.
			await page.waitForTimeout( 1200 );
			return page.evaluate( () => [ ...document.querySelectorAll( '.woocommerce-NoticeGroup-checkout li' ) ].map( ( node ) => node.innerText.trim() ) );
		};
		const same = await errors();
		check( 'one address: no word about billing or shipping', [ same.length > 3, same.filter( ( text ) => /^(Billing|Shipping) /.test( text ) ) ], [ true, [] ] );
		await page.locator( '[data-kcp-billing-same][value="0"]' ).check( { force: true } );
		await settled( page );
		check( 'the fields for the bill do not touch the choice above them', await page.evaluate( () => document.getElementById( 'kcp-billing-fields' ).getBoundingClientRect().top - document.querySelector( '.kcp-radio-group--billing' ).getBoundingClientRect().bottom >= 10 ), true );
		await page.waitForTimeout( 300 );
		const two = await errors();
		check( 'two addresses: which one it is', two.some( ( text ) => /^Billing /.test( text ) ), true );
		check( 'at 320 the page does not scroll sideways', await page.evaluate( () => document.documentElement.scrollWidth ), 320 );
		check( 'room between the small print and the button', await page.evaluate( () => {
			const text = document.querySelector( '.kcp-legal, .woocommerce-terms-and-conditions-wrapper' );
			return ! text || document.getElementById( 'place_order' ).getBoundingClientRect().top - text.getBoundingClientRect().bottom >= 10;
		} ), true );
	},

	async 'checkout: what reassures customers stands at the button on a phone'() {
		configure( { legal: { secure_enable: true, secure_caption: 'E2E safe', secure_image_id: picture() }, checkout: { mobile_summary: 'collapsed' } } );
		const seen = ( page ) => page.evaluate( () => [ ...document.querySelectorAll( '.kcp-secure' ) ].filter( ( node ) => node.getClientRects().length ).map( ( node ) => node.getBoundingClientRect().top > document.getElementById( 'place_order' ).getBoundingClientRect().bottom ? 'below the button' : 'in the summary' ) );
		check( 'phone', await seen( await toCheckout( { viewport: { width: 390, height: 800 } } ) ), [ 'below the button' ] );
		check( 'computer', ( await seen( await toCheckout() ) ).length, 1 );
		configure( { legal: { secure_enable: true, secure_caption: 'E2E safe' }, checkout: { mobile_summary: 'static' } } );
		check( 'phone, summary at the end', ( await seen( await toCheckout( { viewport: { width: 390, height: 800 } } ) ) ).length, 1 );
	},

	async 'checkout: the terms are asked for once'() {
		const page = php( "echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E terms' ) );" );
		const privacy = php( "echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E privacy' ) );" );
		const words = ( shop ) => shop.evaluate( () => [ 'terms', 'privacy' ].map( ( word ) => ( document.querySelector( '#payment' ).innerText.match( new RegExp( word, 'gi' ) ) || [] ).length ) );

		try {
			await withOptions( { woocommerce_terms_page_id: page, wp_page_for_privacy_policy: privacy }, async () => {
				configure();
				const shop = await toCheckout();
				check( 'WooCommerce asks for the terms, the sentence names the rest', [ await shop.locator( '#terms' ).count(), await words( shop ) ], [ 1, [ 1, 1 ] ] );
			} );
			await withOptions( { woocommerce_terms_page_id: '0', wp_page_for_privacy_policy: privacy }, async () => {
				configure( { legal: { terms_source: 'custom', terms_page: Number( page ) } } );
				const shop = await toCheckout();
				check( 'without that box the sentence names both', [ await shop.locator( '#terms' ).count(), await words( shop ) ], [ 0, [ 1, 1 ] ] );
			} );

			// WordPress leaves its privacy page a draft, and WooCommerce's sentence would link to it.
			const links = ( shop ) => shop.evaluate( () => [ ...document.querySelectorAll( '#payment a[href]' ) ].filter( ( link ) => /privacy/i.test( link.innerText ) ).length );
			const reason = () => JSON.parse( php( "echo wp_json_encode( ( new Kanzoo\\CommercePages\\Legal() )->status() );" ) );
			await withOptions( { woocommerce_terms_page_id: page, wp_page_for_privacy_policy: privacy }, async () => {
				php( `wp_update_post( array( 'ID' => ${ privacy }, 'post_status' => 'draft' ) );` );
				configure();
				const shop = await toCheckout();
				check( 'nothing is left to name: no link to a page that is not there', [ await shop.locator( '#terms' ).count(), await links( shop ) ], [ 1, 0 ] );
				check( 'and the owner reads why', [ reason().shows, /own box already links/.test( reason().reason ), reason().instead ], [ false, true, '' ] );
				php( `wp_update_post( array( 'ID' => ${ privacy }, 'post_status' => 'publish' ) );` );
				configure( { legal: { show_message: false } } );
				check( 'without the sentence of Kanzoo there is that of WooCommerce', await links( await toCheckout() ), 1 );
			} );
		} finally {
			php( `wp_delete_post( ${ page }, true ); wp_delete_post( ${ privacy }, true );` );
		}
	},

	async 'layout: themes that hide tick boxes, add plus and minus or stretch icons'() {
		await withPlugin( `
			add_action( 'wp_footer', static function () { echo '<style>
				body input[type=checkbox], body input[type=radio] { opacity: 0 !important; visibility: hidden !important; -webkit-appearance: none !important; appearance: none !important; position: absolute; clip-path: inset(50%); max-width: 0; }
				body svg { width: 100%; height: auto; max-width: 100%; }
				body form { float: left; width: 66%; }
				body table, body td, body th, body strong, body label { background: #222; color: #eee; }
			</style>'; }, 99 );
			add_action( 'woocommerce_before_quantity_input_field', static function () { echo '<span class="minus">-</span>'; } );
			add_action( 'woocommerce_after_quantity_input_field', static function () { echo '<span class="plus">+</span>'; } );`, async () => {
			configure( { checkout: { layout_mode: 'modern' } } );
			const page = await toCheckout();
			check( 'every choice at the checkout can be seen', await page.evaluate( () => [ ...document.querySelectorAll( '.kcp-page :is(.kcp-radio-card__input, .kcp-checkbox__input, .woocommerce-form__input-checkbox)' ) ].filter( ( node ) => node.closest( '[hidden], .kcp-login-panel, .create-account' ) === null ).map( ( node ) => {
				const style = getComputedStyle( node );
				return [ node.offsetWidth, node.offsetHeight, style.opacity, style.visibility, style.appearance ].join();
			} ).filter( ( text ) => '18,18,1,visible,auto' !== text ) ), [] );
			await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
			check( 'one plus and one minus', await page.evaluate( () => [ ...document.querySelectorAll( '.kcp-qty :is(.plus, .minus, button)' ) ].filter( ( node ) => node.getClientRects().length ).length ), 2 );
			check( 'icons keep their size', await page.evaluate( () => [ ...document.querySelectorAll( '.kcp-page .kcp-icon' ) ].filter( ( node ) => node.getClientRects().length && Math.round( node.getBoundingClientRect().width ) !== Number( node.getAttribute( 'width' ) ) ).length ), 0 );
			check( 'the list of products has its column', await page.evaluate( () => document.querySelector( '.kcp-cart__form' ).offsetWidth === document.querySelector( '.kcp-cart__form' ).parentNode.clientWidth ), true );
			const pale = () => page.evaluate( () => [ ...document.querySelectorAll( '.kcp-page :is(td, th, td *, th *, .kcp-radio-card__price, .kcp-radio-card__price *)' ) ].filter( ( node ) => node.offsetWidth > 1 && 'rgb(238, 238, 238)' === getComputedStyle( node ).color ).map( ( node ) => node.className || node.tagName ) );
			check( 'texts and prices in the colours of the design', await pale(), [] );
			await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
			check( 'at the checkout too', await pale(), [] );
		} );

		// WooCommerce takes the round button off an only payment method.
		await withPlugin( "add_filter( 'woocommerce_available_payment_gateways', static fn( $all ) => array_intersect_key( $all, array( 'cod' => 1 ) ) );", async () => {
			const page = await toCheckout();
			check( 'an only payment method has no button to choose it', [ await page.locator( '[name=payment_method]' ).count(), await page.locator( '[name=payment_method]:visible' ).count() ], [ 1, 0 ] );
		} );
	},

	async 'account: orders and downloads'() {
		configure();
		const made = JSON.parse( php( `
			$file = wp_upload_bits( 'kcp-e2e.txt', null, 'E2E' );
			$p = new WC_Product_Simple(); $p->set_name( 'E2E pattern' ); $p->set_regular_price( '10' ); $p->set_virtual( true ); $p->set_downloadable( true );
			wc_get_container()->get( Automattic\\WooCommerce\\Internal\\ProductDownloads\\ApprovedDirectories\\Register::class )->add_approved_directory( wp_upload_dir()['baseurl'] );
			$d = new WC_Product_Download(); $d->set_id( 'e2e' ); $d->set_name( 'Pattern.txt' ); $d->set_file( $file['url'] ); $p->set_downloads( array( 'e2e' => $d ) ); $p->save();
			$o = wc_create_order( array( 'customer_id' => get_user_by( 'login', 'shopper' )->ID ) );
			$o->add_product( wc_get_product( $p->get_id() ) ); $o->set_billing_email( 'shopper@example.com' ); $o->calculate_totals(); $o->save();
			$o->update_status( 'completed' );
			echo wp_json_encode( array( 'product' => $p->get_id(), 'order' => $o->get_id(), 'url' => $o->get_checkout_order_received_url() ) );` ) );

		try {
			const page = await signIn( await visitor(), 'shopper', 'shopperpass' );
			await page.goto( `${ base }/k-myaccount/orders/`, { waitUntil: 'networkidle' } );
			const row = page.locator( `.kcp-orders__row:has(a[href*="view-order/${ made.order }"])` );
			check( 'each link says which order', [ await row.locator( '.kcp-orders__number' ).getAttribute( 'aria-label' ), await row.locator( '.button.view' ).getAttribute( 'aria-label' ) ].every( ( label ) => label.includes( String( made.order ) ) ), true );
			check( 'one item', /for 1 item$/.test( ( await row.locator( '[data-title=Total]' ).innerText() ).trim() ), true );

			for ( const [ name, url ] of [ [ 'order received', made.url ], [ 'downloads', `${ base }/k-myaccount/downloads/` ] ] ) {
				await page.goto( url, { waitUntil: 'networkidle' } );
				check( `${ name }: the file`, [ await page.locator( '.kcp-downloads .kcp-orders .kcp-button' ).count() > 0, await page.locator( '.kcp-downloads .kcp-button' ).first().innerText() ], [ true, 'Pattern.txt' ] );
				await page.setViewportSize( { width: 360, height: 740 } );
				check( `${ name }: on a phone`, await page.evaluate( () => document.documentElement.scrollWidth ), 360 );
				await page.setViewportSize( { width: 1440, height: 1000 } );
			}

			await withOptions( { woocommerce_myaccount_downloads_endpoint: '', woocommerce_myaccount_edit_address_endpoint: '' }, async () => {
				await page.goto( `${ base }/k-myaccount/`, { waitUntil: 'networkidle' } );
				check( 'the dashboard has no links to pages that are switched off', await page.evaluate( () => [ ...document.querySelectorAll( '.kcp-dashboard__cards .kcp-card__link' ) ].map( ( node ) => node.href.match( /(orders|downloads|edit-address|edit-account)/ )[ 1 ] ) ), [ 'orders', 'edit-account' ] );
			} );
		} finally {
			php( `wc_get_order( ${ made.order } )->delete( true ); wp_delete_post( ${ made.product }, true );` );
		}
	},

	async 'cart: a quantity above the stock is explained'() {
		configure();
		php( `$p = wc_get_product( ${ scarce } ); $p->set_stock_quantity( 3 ); $p->set_stock_status( 'instock' ); $p->save();` );

		try {
			const page = await visitor();
			await page.goto( `${ base }/?add-to-cart=${ scarce }` );
			await page.goto( `${ base }/k-cart/` );
			await page.fill( '.kcp-cart input.qty', '50' );
			await page.keyboard.press( 'Tab' );
			await page.waitForSelector( '.kcp-cart .woocommerce-error, .kcp-cart .is-error' );
			check( 'the old quantity, and why', [ await page.inputValue( '.kcp-cart input.qty' ), await page.getByText( /There is not enough stock of .* to cover that quantity/ ).filter( { visible: true } ).count() ], [ '1', 1 ] );
			await page.reload();
			check( 'said once', await page.getByText( 'There is not enough stock' ).count(), 0 );
		} finally {
			php( `$p = wc_get_product( ${ scarce } ); $p->set_stock_quantity( 1 ); $p->save();` );
		}
	},

	async 'cart: an empty cart says so once, in the words of the shop'() {
		configure( { cart: { empty_text: 'Nothing in here', empty_subtext: 'Have a look around' } } );
		const page = await visitor();
		await page.goto( `${ base }/k-cart/` );
		const text = await page.locator( '.kcp-empty' ).innerText();
		check( 'texts', [ text.split( 'Nothing in here' ).length, text.split( 'Have a look around' ).length, text.includes( 'currently empty' ) ], [ 2, 2, false ] );

		// WooCommerce's own cart keeps its message.
		await withPage( '[woocommerce_cart]', async ( address ) => {
			await page.goto( address );
			check( 'WooCommerce cart on another page', ( await page.locator( 'body' ).innerText() ).includes( 'currently empty' ), true );
		} );
	},

	async 'colours: text on a dark order summary can be read everywhere'() {
		// Texts with less contrast than 3 to the background they stand on. It looks for that
		// background upwards, because pages taller than the window can not be asked by position.
		const faint = ( page ) => page.evaluate( () => {
			const channels = ( value ) => ( value.match( /[\d.]+/g ) || [] ).map( Number );
			const light = ( [ red, green, blue ] ) => [ red, green, blue ].map( ( part ) => part / 255 ).map( ( part ) => ( part <= 0.04045 ? part / 12.92 : ( ( part + 0.055 ) / 1.055 ) ** 2.4 ) ).reduce( ( sum, part, index ) => sum + part * [ 0.2126, 0.7152, 0.0722 ][ index ], 0.05 );
			const found = [];

			document.querySelectorAll( '.kcp-page *' ).forEach( ( node ) => {
				const text = [ ...node.childNodes ].filter( ( child ) => 3 === child.nodeType ).map( ( child ) => child.textContent.trim() ).join( '' );
				const box = node.getBoundingClientRect();
				const style = getComputedStyle( node );

				if ( ! text || box.width < 2 || box.height < 2 || 'visible' !== style.visibility || node.closest( '.screen-reader-text, option, :disabled' ) ) {
					return;
				}

				let behind = node;
				while ( behind && ! ( ( channels( getComputedStyle( behind ).backgroundColor )[ 3 ] ?? 1 ) > 0.9 ) ) {
					behind = behind.parentElement;
				}

				const pair = [ light( channels( style.color ) ), light( behind ? channels( getComputedStyle( behind ).backgroundColor ) : [ 255, 255, 255 ] ) ];
				const contrast = Math.max( ...pair ) / Math.min( ...pair );

				if ( contrast < 3 ) {
					found.push( `${ text.slice( 0, 30 ) }: ${ contrast.toFixed( 2 ) }` );
				}
			} );

			return found;
		} );

		const dark = JSON.parse( php( "echo wp_json_encode( Kanzoo\\CommercePages\\Admin\\Presets::all()['dark-summary']['values'] );" ) );
		const order = Number( php( `
			$o = wc_create_order( array( 'customer_id' => get_user_by( 'login', 'shopper' )->ID, 'status' => 'processing' ) );
			$o->add_product( wc_get_product( ${ product } ), 1 );
			$o->set_billing_email( 'shopper@example.com' );
			$o->calculate_totals();
			$o->save();
			echo $o->get_id();` ) );
		const received = php( `echo wc_get_order( ${ order } )->get_checkout_order_received_url();` );
		php( "wc_create_new_customer( 'newcomer@example.com', 'newcomer', 'newcomerpass' );" );

		try {
			for ( const [ label, design ] of [ [ 'Dark Summary preset', dark.design ], [ 'only a dark background', { color_summary_bg: '#12151b' } ], [ 'light', {} ] ] ) {
				for ( const width of [ 1440, 390 ] ) {
					const options = { viewport: { width, height: 1600 } };
					const at = `${ label }, ${ width } pixels`;
					const guest = await visitor( options );
					await guest.goto( `${ base }/?add-to-cart=${ product }` );

					for ( const mode of [ 'modern', 'classic' ] ) {
						configure( { design, checkout: { layout_mode: mode, mobile_summary: 'expanded' } } );
						await guest.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
						await settled( guest );
						await guest.locator( '[data-kcp-login-toggle]' ).first().click();
						check( `${ at }: ${ mode } checkout`, await faint( guest ), [] );
					}

					await guest.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
					check( `${ at }: cart`, await faint( guest ), [] );

					const customer = await signIn( await visitor( options ), 'shopper', 'shopperpass' );

					for ( const [ name, address ] of Object.entries( { 'list of orders': `${ base }/k-myaccount/orders/`, 'order': `${ base }/k-myaccount/view-order/${ order }/`, 'thank you': received } ) ) {
						await customer.goto( address, { waitUntil: 'networkidle' } );
						check( `${ at }: ${ name }`, await faint( customer ), [] );
					}

					await customer.goto( `${ base }/k-track/`, { waitUntil: 'networkidle' } );
					await customer.fill( '.kcp-page #orderid', String( order ) );
					await customer.fill( '.kcp-page #order_email', 'shopper@example.com' );
					await Promise.all( [ customer.waitForNavigation(), customer.press( '.kcp-page #order_email', 'Enter' ) ] );
					check( `${ at }: tracked order`, [ await customer.locator( '.kcp-tracking__summary' ).count(), await faint( customer ) ], [ 1, [] ] );

					// Empty lists stand on the background of the page, though WooCommerce calls them messages.
					const newcomer = await signIn( await visitor( options ), 'newcomer', 'newcomerpass' );

					for ( const name of [ 'orders', 'downloads' ] ) {
						await newcomer.goto( `${ base }/k-myaccount/${ name }/`, { waitUntil: 'networkidle' } );
						check( `${ at }: no ${ name }`, [ await newcomer.locator( `.kcp-empty--${ name }` ).count(), await faint( newcomer ) ], [ 1, [] ] );
					}

					await newcomer.context().close();
					await guest.context().close();
					await customer.context().close();
				}
			}

			// Fields and payment boxes in the dark panel have a light background, and keep dark text.
			configure( { design: dark.design, checkout: { layout_mode: 'classic' } } );
			const page = await toCheckout();
			await settled( page );
			check( 'text in the panel, in a payment box and in a field', await page.evaluate( () => [ '.kcp-classic__panel', '.kcp-classic__panel .kcp-payment__methods', '.kcp-classic__panel [data-kcp-coupon-input]' ].map( ( selector ) => getComputedStyle( document.querySelector( selector ) ).color ) ), [ 'rgb(242, 244, 247)', 'rgb(20, 23, 28)', 'rgb(20, 23, 28)' ] );

			// Browsers print no backgrounds, so light text would be lost on paper.
			const paper = await signIn( await visitor(), 'shopper', 'shopperpass' );
			await paper.goto( received );
			await paper.emulateMedia( { media: 'print' } );
			check( 'the thank you page on paper', await paper.evaluate( () => [ getComputedStyle( document.querySelector( '.kcp-order-overview' ) ).backgroundColor, getComputedStyle( document.querySelector( '.kcp-thankyou__title' ) ).color ] ), [ 'rgb(255, 255, 255)', 'rgb(11, 13, 17)' ] );
			await paper.context().close();
		} finally {
			php( `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( get_user_by( 'login', 'newcomer' )->ID ); wc_get_order( ${ order } )->delete( true );` );
		}
	},

	async 'colours: no preset leaves the summary text of the one before it behind'() {
		const keys = JSON.parse( php( 'echo wp_json_encode( array_keys( Kanzoo\\CommercePages\\Admin\\Presets::all() ) );' ) );

		await withOptions( { kcp_active_preset: 'modern-split' }, async () => {
			for ( const key of keys.filter( ( name ) => 'dark-summary' !== name ) ) {
				configure();
				php( `Kanzoo\\CommercePages\\Admin\\Presets::apply( 'dark-summary' ); Kanzoo\\CommercePages\\Admin\\Presets::apply( '${ key }' );` );
				const page = await toCheckout();
				check( `${ key } after Dark Summary`, await page.evaluate( () => getComputedStyle( document.querySelector( '.kcp-summary .order-total td, .kcp-summary__total td' ) ).color ), 'rgb(31, 35, 40)' );
				await page.context().close();
			}
		} );
	},

	async 'layout: with reversed columns the summary changes sides'() {
		const measure = ( page ) => page.evaluate( () => {
			const box = ( selector ) => document.querySelector( selector ).getBoundingClientRect();
			const aside = document.querySelector( '.kcp-checkout__aside' );
			const line = getComputedStyle( aside, '::after' );
			const stray = 'none' !== line.display && ! [ 'none', 'normal' ].includes( line.content );
			const [ grid, main, summary ] = [ '.kcp-checkout__grid', '.kcp-checkout__main', '.kcp-summary' ].map( box );
			const side = summary.left < main.left ? 'left' : 'right';

			if ( summary.top >= main.bottom || summary.bottom <= main.top ) {
				return { side: 'stacked', full: Math.abs( summary.width - grid.width ) < 1 };
			}

			return {
				side,
				apart: 'left' === side ? summary.right < main.left : main.right < summary.left,
				stray,
				outer: Math.round( 'left' === side ? summary.left - grid.left : grid.right - summary.right ),
			};
		} );
		const rtl = "add_action( 'after_setup_theme', static function () { $GLOBALS['wp_locale']->text_direction = 'rtl'; }, 0 );";

		for ( const reversed of [ false, true ] ) {
			configure( { checkout: { reverse_columns: reversed } } );

			for ( const direction of [ 'left to right', 'right to left' ] ) {
				await withPlugin( 'right to left' === direction ? rtl : '', async () => {
					for ( const width of [ 1440, 1024, 390 ] ) {
						const page = await toCheckout( { viewport: { width, height: 1200 } } );
						const side = reversed === ( 'left to right' === direction ) ? 'left' : 'right';
						check( `${ reversed ? 'reversed' : 'normal' }, ${ direction }, ${ width } pixels`, await measure( page ), 390 === width ? { side: 'stacked', full: true } : { side, apart: true, stray: false, outer: 0 } );
						await page.context().close();
					}
				} );
			}
		}
	},

	async 'layout: full width is not narrower than contained'() {
		const measure = ( page ) => page.evaluate( () => {
			const fit = document.querySelector( '.kcp-fit' );
			const style = getComputedStyle( fit );
			const box = fit.getBoundingClientRect();
			const page_ = getComputedStyle( fit.parentElement );
			const left = box.left + parseFloat( style.paddingLeft );
			const right = box.right - parseFloat( style.paddingRight );
			const outer = fit.parentElement.getBoundingClientRect();
			return { width: right - left, left, right: document.documentElement.clientWidth - right, touches: outer.left - parseFloat( page_.marginLeft ) < 1 && outer.width >= document.documentElement.clientWidth - 1 };
		} );

		try {
			for ( const theme of usable( 'storefront', 'twentytwentyone', 'twentytwenty', 'twentytwentyfour', 'twentytwentyfive' ) ) {
				wp( 'theme', 'activate', theme );
				const seen = {};

				for ( const mode of [ 'contained', 'full' ] ) {
					configure( { design: { page_width_mode: mode } } );

					for ( const width of [ 390, 820, 1440, 1920 ] ) {
						const page = await visitor( { viewport: { width, height: 1000 } } );
						await page.goto( `${ base }/?add-to-cart=${ product }` );
						await page.goto( `${ base }/k-cart/`, { waitUntil: 'networkidle' } );
						seen[ `${ mode } ${ width }` ] = await measure( page );
						await page.context().close();
					}
				}

				for ( const width of [ 390, 820, 1440, 1920 ] ) {
					const [ contained, full ] = [ seen[ `contained ${ width }` ], seen[ `full ${ width }` ] ];

					// The margin is for a page that would touch the edges of the window.
					check( `${ theme }, ${ width } pixels${ full.touches ? ': keeps a margin' : '' }`, full.touches ? full.left >= 16 && full.right >= 16 : full.width >= contained.width - 0.5, true );
				}
			}
		} finally {
			wp( 'theme', 'activate', 'twentytwentyone' );
		}
	},

	async 'settings: every screen has contents, once'() {
		configure();
		const page = await signIn( await visitor(), 'admin', 'admin' );

		for ( const screen of SCREENS ) {
			await openScreen( page, screen );
			check( screen || 'dashboard', await page.evaluate( () => [
				document.querySelectorAll( '#wpbody h1' ).length,
				document.querySelectorAll( '#wpbody .kcp-panel' ).length > 0,
				document.querySelectorAll( '#wpbody .notice-error' ).length,
				[ ...document.querySelectorAll( '#wpbody [id]' ) ].map( ( node ) => node.id ).filter( ( id, index, all ) => '_wpnonce' !== id && all.indexOf( id ) !== index ),
			] ), [ 1, true, 0, [] ] );
		}

		await openScreen( page, 'pages' );
		check( 'the pages can be chosen', await page.locator( '#wpbody select' ).count() >= 4, true );
		check( 'script errors', page.errors, [] );
	},

	async 'settings: every control says what it is'() {
		configure( { checkout: { bg_image_id: picture(), show_logo: true, privacy_text: 'Old text.' }, legal: { secure_enable: true } } );
		const page = await signIn( await visitor(), 'admin', 'admin' );

		for ( const screen of SETTINGS ) {
			await openScreen( page, screen );
			await openSections( page );
			const found = await page.evaluate( () => {
				const name = ( node ) => ( node.getAttribute( 'aria-label' ) || ( 'submit' === node.type && node.value ) || [ ...( node.labels || [] ) ].map( ( label ) => label.textContent ).join( ' ' ) || node.textContent ).trim();
				const nodes = [ ...document.querySelectorAll( '[data-kcp-settings] :is(input:not([type="hidden"]), select, textarea, button, summary)' ) ];

				return {
					nameless: nodes.filter( ( node ) => ! name( node ) ).map( ( node ) => node.outerHTML.slice( 0, 120 ) ),
					sameName: nodes.filter( ( node ) => node.matches( 'button.wp-color-result, [data-kcp-media-select], [data-kcp-media-clear]' ) ).map( name ).filter( ( text, index, all ) => all.indexOf( text ) !== index ),
					pointsNowhere: [ ...document.querySelectorAll( '#wpbody [aria-describedby], #wpbody [aria-labelledby], #wpbody label[for]' ) ].flatMap( ( node ) => `${ node.getAttribute( 'aria-describedby' ) || '' } ${ node.getAttribute( 'aria-labelledby' ) || '' } ${ node.getAttribute( 'for' ) || '' }`.split( /\s+/ ) ).filter( ( id ) => id && ! document.getElementById( id ) ),
				};
			} );
			check( screen, found, { nameless: [], sameName: [], pointsNowhere: [] } );
		}
	},

	async 'settings: saving an untouched screen changes nothing'() {
		const rare = {
			design: { custom_css: '.kcp-page > b::before { content: "<\\201C&"; }\n@import url("https://example.test/a.css");', google_font_family: 'Open Sans' },
			checkout: { layout_mode: 'classic', show_company: true, privacy_text: 'We use <a href="https://example.test/p">your data</a>.', bg_image_id: picture(), button_text: 'Buy "now" & pay' },
			cart: { continue_url: '/shop' },
			account: { greeting_text: 'Hi %1$s!', nav_labels: { orders: 'My orders', loyalty: 'Points' } },
			legal: { secure_enable: true, secure_caption: 'Safe & sound' },
		};
		php( "wp_insert_user( array( 'user_login' => 'kcp_e2e_manager', 'user_pass' => 'managerpass', 'user_email' => 'kcp-e2e-manager@example.test', 'role' => 'shop_manager' ) );" );

		try {
			for ( const [ label, user, password, options ] of [
				[ 'administrator', 'admin', 'admin', {} ],
				[ 'administrator without JavaScript', 'admin', 'admin', { javaScriptEnabled: false } ],
				[ 'shop manager', 'kcp_e2e_manager', 'managerpass', {} ],
			] ) {
				configure( rare );
				const before = stored();
				const page = await signIn( await visitor( options ), user, password );
				const saved = [];

				for ( const screen of SETTINGS ) {
					await openScreen( page, screen );
					await saveScreen( page );
					saved.push( ( await page.locator( '.notice-success' ).count() ) > 0 );
				}

				check( `${ label }: every screen can be saved`, saved, SETTINGS.map( () => true ) );
				check( `${ label }: what changed`, differences( before, stored() ), [] );
			}
		} finally {
			php( "require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( get_user_by( 'login', 'kcp_e2e_manager' )->ID );" );
		}
	},

	async 'settings: only what counts is shown, and the rest is kept'() {
		configure( { checkout: { edit_cart_text: 'Change basket', mobile_summary: 'expanded' } } );
		const page = await signIn( await visitor(), 'admin', 'admin' );
		await openScreen( page, 'checkout' );
		await openSections( page );

		const seen = async () => Object.fromEntries( await Promise.all( [ 'checkout.billing_mode', 'checkout.col_left_width', 'checkout.show_edit_cart', 'checkout.edit_cart_text', 'checkout.ship_different_label', 'checkout.contact_title', 'legal.secure_heading', 'legal.secure_image_width' ].map( async ( path ) => [ path.split( '.' )[ 1 ], await control( page, path ).isVisible() ] ) ) );
		const modern = { billing_mode: true, col_left_width: true, show_edit_cart: false, edit_cart_text: false, ship_different_label: false, contact_title: true, secure_heading: false, secure_image_width: false };
		check( 'Modern Checkout', await seen(), modern );

		await page.check( '#kcp-checkout-layout_mode-classic' );
		check( 'Classic Checkout, before it is saved', await seen(), { ...modern, billing_mode: false, col_left_width: false, show_edit_cart: true, edit_cart_text: true, ship_different_label: true, contact_title: false } );
		check( 'the change is announced', await page.locator( '[data-kcp-save-status]' ).innerText(), 'Not saved yet. You now see the settings for Classic Checkout.' );
		await page.check( '#kcp-checkout-layout_mode-modern' );
		check( 'and so is going back', await page.locator( '[data-kcp-save-status]' ).innerText(), 'You now see the settings for Modern Checkout.' );
		await page.check( '#kcp-checkout-layout_mode-classic' );

		await control( page, 'checkout.show_edit_cart' ).uncheck();
		await control( page, 'legal.secure_enable' ).check();
		check( 'a switch hides and shows what belongs to it', await seen(), { ...modern, billing_mode: false, col_left_width: false, show_edit_cart: true, ship_different_label: true, contact_title: false, secure_heading: true } );

		// What a screen reader says with a field: "Not used now" only when it is true.
		const told = ( path ) => control( page, path ).evaluate( ( field ) => ( field.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).some( ( id ) => id.endsWith( '-why' ) ) );
		check( 'told with the field', [ await told( 'checkout.billing_mode' ), await told( 'checkout.edit_cart_text' ), await told( 'checkout.ship_different_label' ), await told( 'legal.secure_heading' ) ], [ true, true, false, false ] );
		check( 'with the reason that applies', await page.locator( '#kcp-checkout-edit_cart_text-why' ).textContent(), 'Not used now. Used by Classic Checkout when “Show a link back to the cart” is on.' );

		const section = page.locator( '#kcp-s-checkout-questions' );
		check( 'the section says what is hidden', await section.locator( '[data-kcp-folded] span' ).innerText(), 'Hidden here because only Modern Checkout uses them: 1.' );
		await section.locator( '[data-kcp-show-folded]' ).click();
		check( 'and shows it when asked, with the reason', [ await control( page, 'checkout.billing_mode' ).isVisible(), ( await page.locator( '#kcp-checkout-billing_mode-why' ).innerText() ).startsWith( 'Not used now. Used by Modern Checkout only.' ) ], [ true, true ] );

		await saveScreen( page );
		const now = stored();
		check( 'what is saved', [ now.checkout.layout_mode, now.checkout.show_edit_cart, now.checkout.edit_cart_text, now.checkout.mobile_summary, now.legal.secure_enable ], [ 'classic', false, 'Change basket', 'expanded', true ] );
		check( 'nothing else', differences( { ...defaults, checkout: { ...defaults.checkout, edit_cart_text: 'Change basket', mobile_summary: 'expanded' } }, now ).sort(), [ 'checkout.layout_mode', 'checkout.show_edit_cart', 'legal.secure_enable' ] );
	},

	async 'settings: without JavaScript every setting is in view with its reason'() {
		configure();
		const page = await signIn( await visitor( { javaScriptEnabled: false } ), 'admin', 'admin' );
		await openScreen( page, 'checkout' );
		check( 'a setting of Classic Checkout', [ await control( page, 'checkout.show_edit_cart' ).isVisible(), await page.locator( '#kcp-checkout-show_edit_cart-why' ).isVisible(), await page.locator( '#kcp-checkout-show_thumbnails-help, #kcp-checkout-billing_mode-why' ).first().isVisible() ], [ true, true, false ] );
		await page.click( '#kcp-s-checkout-words summary' );
		check( 'a section opens', await control( page, 'checkout.contact_title' ).isVisible(), true );
		await control( page, 'checkout.contact_title' ).fill( 'Your email' );
		await control( page, 'checkout.show_coupon' ).uncheck();
		await saveScreen( page );
		check( 'what is saved', differences( defaults, stored() ).sort(), [ 'checkout.contact_title', 'checkout.show_coupon' ] );
	},

	async 'settings: unsaved changes are not lost by accident'() {
		configure();
		const page = await settingsScreen( 'checkout' );
		const questions = [];
		let answer = 'dismiss';
		page.on( 'dialog', ( dialog ) => {
			questions.push( dialog.type() );
			dialog[ answer ]();
		} );
		const status = () => page.locator( '[data-kcp-save-status]' ).innerText();
		const undo = page.locator( '[data-kcp-discard]' );

		check( 'at first', [ await status(), await undo.isVisible() ], [ '', false ] );
		await control( page, 'checkout.button_text' ).fill( 'Buy' );
		check( 'after typing', [ await status(), await undo.isVisible() ], [ 'Not saved yet', true ] );
		await control( page, 'checkout.button_text' ).fill( defaults.checkout.button_text );
		check( 'typed back', [ await status(), await undo.isVisible() ], [ '', false ] );

		await control( page, 'checkout.button_text' ).fill( 'Buy' );
		await page.click( '.nav-tab >> text=Cart' );
		await page.waitForTimeout( 500 );
		check( 'leaving asks, and "stay" keeps the text', [ questions, await control( page, 'checkout.button_text' ).inputValue() ], [ [ 'beforeunload' ], 'Buy' ] );

		answer = 'accept';
		questions.length = 0;
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), undo.click() ] );
		check( 'undoing asks once', [ questions, await control( page, 'checkout.button_text' ).inputValue(), await status() ], [ [ 'confirm' ], defaults.checkout.button_text, '' ] );

		questions.length = 0;
		await control( page, 'checkout.button_text' ).fill( 'Buy now' );
		await saveScreen( page );
		check( 'saving does not ask', [ questions, await status(), stored( 'checkout.button_text' ) ], [ [], 'Saved', 'Buy now' ] );
		await page.click( '.nav-tab >> text=Cart' );
		await page.waitForURL( /kanzoo-commerce-cart/ );
		check( 'nor does leaving afterwards', questions, [] );

		// Another button on the same screen sends another form.
		await openScreen( page, 'tools' );
		await control( page, 'advanced.remove_data_on_uninstall' ).check();
		answer = 'dismiss';
		await page.click( 'form:has([value="kcp_clear_css"]) button' );
		await page.waitForTimeout( 500 );
		check( 'another button asks too', [ questions, await control( page, 'advanced.remove_data_on_uninstall' ).isChecked() ], [ [ 'beforeunload' ], true ] );
		answer = 'accept';
	},

	async 'settings: back from another screen, the preview shows what is on the form'() {
		configure();
		const page = await settingsScreen( 'checkout' );
		page.on( 'dialog', ( dialog ) => dialog.accept() );
		await control( page, 'checkout.button_text' ).fill( 'Order this' );
		await page.waitForTimeout( 1500 );
		await openScreen( page, 'cart' );
		await page.goBack( { waitUntil: 'load' } );

		if ( 'Order this' === await control( page, 'checkout.button_text' ).inputValue() ) {
			await page.waitForFunction( () => document.querySelector( '[data-kcp-preview-stage] iframe:not([inert])' )?.contentDocument?.body.innerText.includes( 'Order this' ), null, { timeout: 20000 } ).catch( () => {} );
			await previewReady( page );
			check( 'the preview has the text too', await inPreview( page, () => document.body.innerText.includes( 'Order this' ) ), true );
		} else {
			check( 'the browser did not keep the text, and the bar is empty', await page.locator( '[data-kcp-save-status]' ).innerText(), '' );
		}
	},

	async 'settings: on a small screen, from the preview back to the same setting'() {
		configure();
		const page = await signIn( await visitor( { viewport: { width: 782, height: 900 } } ), 'admin', 'admin' );
		await openScreen( page, 'checkout' );
		await control( page, 'checkout.button_text' ).scrollIntoViewIfNeeded();
		const place = await page.evaluate( () => scrollY );
		// With the mouse, as above: Playwright's own click scrolls first.
		const link = await page.locator( '.kcp-savebar__preview' ).boundingBox();
		await page.mouse.click( link.x + 5, link.y + 5 );
		await page.waitForTimeout( 300 );
		const away = await page.evaluate( () => scrollY );
		await page.locator( '.kcp-preview__back' ).click();
		await page.waitForTimeout( 300 );
		check( 'there and back', [ Math.abs( away - place ) > 300, Math.abs( await page.evaluate( () => scrollY ) - place ) < 5 ], [ true, true ] );
	},

	async 'settings: a picture and a color are changes too'() {
		configure( { checkout: { show_logo: true, logo_id: picture() } } );
		const page = await signIn( await visitor(), 'admin', 'admin' );
		await openScreen( page, 'checkout', '#kcp-row-checkout-logo_id' );
		const row = page.locator( '#kcp-row-checkout-logo_id' );
		check( 'a link to one setting opens its section', [ await row.isVisible(), await row.evaluate( ( node ) => {
			const box = node.getBoundingClientRect();
			return box.top > 32 && box.bottom < innerHeight - 60;
		} ) ], [ true, true ] );
		await row.locator( '[data-kcp-media-clear]' ).click();
		check( 'removing the picture', [ await page.locator( '[data-kcp-save-status]' ).innerText(), await row.locator( '[data-kcp-media-clear]' ).isVisible(), await page.evaluate( () => document.activeElement.hasAttribute( 'data-kcp-media-select' ) ) ], [ 'Not saved yet', false, true ] );
		await saveScreen( page );
		check( 'saved', stored( 'checkout.logo_id' ), 0 );

		await openScreen( page, 'design' );
		await page.click( '#kcp-row-design-color_button_bg .wp-color-result' );
		await control( page, 'design.color_button_bg' ).fill( '#0a7d33' );
		await page.waitForTimeout( 200 );
		check( 'a color', await page.locator( '[data-kcp-save-status]' ).innerText(), 'Not saved yet' );
		await saveScreen( page );
		check( 'saved', differences( { ...defaults, checkout: { ...defaults.checkout, show_logo: true, logo_id: 0 } }, stored() ), [ 'design.color_button_bg' ] );
	},

	async 'settings: after saving, everything is where it was'() {
		configure();
		const page = await settingsScreen( 'cart' );
		await page.click( '#kcp-s-cart-empty summary' );
		await control( page, 'cart.empty_text' ).fill( 'Nothing here yet' );
		await page.waitForFunction( () => document.querySelector( '[data-kcp-preview-view]' ).value === 'cart-empty' );
		await page.waitForFunction( () => document.querySelector( '[data-kcp-preview-stage] iframe:not([inert])' )?.contentDocument?.body.innerText.includes( 'Nothing here yet' ), null, { timeout: 20000 } ).catch( () => {} );
		await previewReady( page );
		check( 'the preview shows the page that is being edited', await inPreview( page, () => document.body.innerText.includes( 'Nothing here yet' ) ), true );
		await page.click( '[data-kcp-preview-width="390"]' );
		const place = await page.evaluate( () => scrollY );
		// With the mouse: Playwright's own click scrolls to the end of the form first.
		const button = await page.locator( '.kcp-savebar [type="submit"]' ).boundingBox();
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.mouse.click( button.x + 20, button.y + 10 ) ] );
		await previewReady( page );
		await page.waitForTimeout( 300 );
		check( 'section, page, width and place', [ await control( page, 'cart.empty_text' ).isVisible(), await page.locator( '[data-kcp-preview-view]' ).inputValue(), await page.locator( '[data-kcp-preview-width][aria-pressed="true"]' ).getAttribute( 'data-kcp-preview-width' ), Math.abs( await page.evaluate( () => scrollY ) - place ) < 80 ], [ true, 'cart-empty', '390', true ] );
	},

	async 'settings: a number that is not possible is corrected, and said'() {
		configure();
		const page = await signIn( await visitor(), 'admin', 'admin' );
		await openScreen( page, 'design' );
		await openSections( page );
		await control( page, 'design.radius_button' ).fill( '900' );
		await control( page, 'design.section_spacing' ).fill( '' );
		await control( page, 'design.line_height' ).fill( '1.55' );
		await control( page, 'design.shadow' ).selectOption( { index: 1 } );
		await saveScreen( page );
		const notes = await page.locator( '.notice' ).allInnerTexts();
		const now = stored( 'design' );
		check( 'told which, and what was saved', [ notes.filter( ( text ) => /must be a number from/.test( text ) ).length, notes.some( ( text ) => text.includes( `It was saved as ${ now.radius_button }.` ) ), notes.some( ( text ) => text.includes( 'All other settings were saved' ) ) ], [ 2, true, true ] );
		check( 'the others are saved', [ now.line_height, now.shadow !== defaults.design.shadow ], [ 1.55, true ] );
		check( 'the owner is taken to the message', [ await page.evaluate( () => scrollY ), await page.locator( '[data-kcp-save-status]' ).innerText() ], [ 0, 'Saved, but not everything as you typed it. See the message at the top.' ] );
		await page.click( '.notice a[href="#kcp-row-design-radius_button"]' );
		check( 'which leads to the setting', await page.locator( '#kcp-row-design-radius_button' ).evaluate( ( row ) => row.classList.contains( 'is-target' ) && row.getBoundingClientRect().top > 32 && row.getBoundingClientRect().bottom < innerHeight ), true );
	},

	async 'settings: typing mistakes in a color and in a web address do not reach the shop'() {
		configure( { design: { color_button_bg: '#cc0000' }, cart: { continue_url: '/k-cart/' } } );
		const page = await signIn( await visitor(), 'admin', 'admin' );
		const messages = () => page.locator( '.notice-warning' ).allInnerTexts();

		await openScreen( page, 'design' );
		const type = async ( text ) => {
			await page.locator( '#kcp-row-design-color_button_bg .wp-color-result' ).click();
			await control( page, 'design.color_button_bg' ).fill( text );
			await saveScreen( page );
		};
		await type( '#cc00' );
		check( 'not a color: the color stays', [ stored( 'design.color_button_bg' ), ( await messages() ).filter( ( text ) => text.includes( '“#cc00” is not a color' ) ).length ], [ '#cc0000', 1 ] );
		await type( '' );
		check( 'emptied: the standard color', [ stored( 'design.color_button_bg' ), ( await messages() ).length ], [ defaults.design.color_button_bg, 1 ] );
		await openSections( page );
		await page.locator( '#kcp-row-design-color_page_bg .wp-color-result' ).click();
		await control( page, 'design.color_page_bg' ).fill( '' );
		await saveScreen( page );
		check( 'an emptied background stays empty: the theme shows', [ stored( 'design.color_page_bg' ), ( await messages() ).filter( ( text ) => text.includes( 'empty' ) ).length ], [ '', 0 ] );

		await openScreen( page, 'cart' );
		await openSections( page );
		await control( page, 'cart.continue_url' ).fill( 'my shop <b>page' );
		await saveScreen( page );
		check( 'not an address: the old one stays', [ stored( 'cart.continue_url' ), ( await messages() ).filter( ( text ) => text.includes( '“my shop <b>page” is not a web address' ) ).length ], [ '/k-cart/', 1 ] );
		await openSections( page );
		await control( page, 'cart.continue_url' ).fill( `${ base }/shop/` );
		await saveScreen( page );
		check( 'an address is saved', [ stored( 'cart.continue_url' ), ( await messages() ).length ], [ `${ base }/shop/`, 0 ] );
	},

	async 'checkout: the logo is as wide as the setting, and never larger than it is'() {
		const files = JSON.parse( php( `
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$dir = wp_upload_dir();
			$ids = array();
			foreach ( array( 'large' => array( 1600, 640 ), 'cropped' => array( 280, 100 ), 'narrow' => array( 200, 500 ), 'small' => array( 120, 48 ), 'nodata' => array( 900, 360 ) ) as $name => $size ) {
				$file  = $dir['path'] . '/kcp-e2e-' . $name . '.png';
				$image = imagecreatetruecolor( ...$size );
				imagefill( $image, 0, 0, imagecolorallocate( $image, 30, 90, 180 ) );
				imagepng( $image, $file );
				$ids[ $name ] = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit' ), $file );
				if ( 'nodata' !== $name ) { wp_update_attachment_metadata( $ids[ $name ], wp_generate_attachment_metadata( $ids[ $name ], $file ) ); }
			}
			$file = $dir['path'] . '/kcp-e2e-drawing.svg';
			file_put_contents( $file, '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="80" viewBox="0 0 200 80"><rect width="200" height="80"/></svg>' );
			$ids['drawing'] = wp_insert_attachment( array( 'post_mime_type' => 'image/svg+xml', 'post_title' => 'drawing', 'post_status' => 'inherit' ), $file );
			echo wp_json_encode( $ids );` ) );
		// The width at each setting, and the height for 100 px of width.
		const settings = [ 40, 150, 480 ];
		const expected = {
			large: [ [ 40, 150, 480 ], 40 ],
			cropped: [ [ 40, 150, 280 ], 100 / 2.8 ],
			narrow: [ [ 40, 150, 200 ], 250 ],
			small: [ [ 40, 120, 120 ], 40 ],
			nodata: [ [ 40, 150, 480 ], 40 ],
			drawing: [ [ 40, 150, 200 ], 40 ],
		};

		try {
			const wide = await toCheckout();
			const phone = await toCheckout( { viewport: { width: 390, height: 800 } } );

			for ( const logo_width of settings ) {
				for ( const [ name, [ widths, height ] ] of Object.entries( expected ) ) {
					configure( { checkout: { show_logo: true, logo_id: files[ name ], logo_width } } );
					const seen = [];
					const wanted = [];

					// On a phone the page keeps 16 pixels on both sides.
					for ( const [ page, most ] of [ [ wide, 1240 ], [ phone, 358 ] ] ) {
						await page.goto( `${ base }/k-checkout/`, { waitUntil: 'load' } );
						seen.push( await page.evaluate( () => {
							const box = document.querySelector( '.kcp-checkout__logo img' ).getBoundingClientRect();
							return [ Math.round( box.width ), Math.round( box.height ), document.documentElement.scrollWidth > innerWidth ];
						} ) );
						const width = Math.min( most, widths[ settings.indexOf( logo_width ) ] );
						wanted.push( [ width, Math.round( width * height / 100 ), false ] );
					}

					check( `${ name } at ${ logo_width }`, seen, wanted );
				}
			}

			// Up to 1.4.0 the picture was as wide as the medium size, whatever the setting.
			configure( { checkout: { show_logo: true, logo_id: files.large, logo_width: 150 }, design: { custom_css: '.kcp-checkout__logo img{max-width:250px}' } } );
			await wide.goto( `${ base }/k-checkout/`, { waitUntil: 'load' } );
			check( 'the shop\'s own CSS can show a larger logo', await wide.evaluate( () => Math.round( document.querySelector( '.kcp-checkout__logo img' ).getBoundingClientRect().width ) ), 250 );
		} finally {
			php( `foreach ( ${ JSON.stringify( Object.values( files ) ) } as $id ) { wp_delete_attachment( $id, true ); }` );
		}
	},

	async 'checkout: a marketing answer is recorded for the box on the form'() {
		const answer = () => php( `echo wc_get_order( ${ lastOrder().id } )->get_meta( '_kcp_marketing_optin' );` );

		for ( const layout_mode of [ 'modern', 'classic' ] ) {
			for ( const [ tick, show_marketing, expected ] of [ [ false, true, 'no' ], [ true, true, 'yes' ], [ false, false, '' ] ] ) {
				configure( { checkout: { layout_mode, show_marketing } } );
				const page = await toCheckout();
				await type( page, 'billing_email', 'marketing@example.com' );
				await address( page, 'modern' === layout_mode ? 'shipping' : 'billing', DHAKA );

				if ( tick ) {
					await page.click( 'label[for=kcp_marketing_optin]' );
				}

				const { problems, placed } = await placeOrder( page );
				check( `${ layout_mode }, ${ show_marketing ? ( tick ? 'ticked' : 'not ticked' ) : 'without the box' }`, [ problems, placed, answer() ], [ [], true, expected ] );
				await page.context().close();
			}
		}
	},

	async 'theme templates win: without the marketing box an earlier answer stays'() {
		const shopper = "get_user_by( 'login', 'shopper' )->ID";
		useTheme( [ 'checkout/form-checkout.php' ] );
		configure( { advanced: { respect_theme_templates: true }, checkout: { show_marketing: true, marketing_save_user: true } } );
		php( `update_user_meta( ${ shopper }, 'kcp_marketing_optin', 'yes' );` );

		try {
			// WooCommerce's background worker starts at the login and writes back the session it read then.
			await withPlugin( "add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );", async () => {
				const page = await signIn( await visitor(), 'shopper', 'shopperpass' );
				await page.goto( `${ base }/?add-to-cart=${ product }` );
				await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
				check( 'the box is not on the form', await page.locator( '#kcp_marketing_optin' ).count(), 0 );
				await address( page, 'billing', DHAKA );
				await settled( page );
				const { problems, placed } = await placeOrder( page );
				check( 'the order goes through', [ problems, placed ], [ [], true ] );
				check( 'nothing on the order, the old answer in the account', JSON.parse( php( `echo wp_json_encode( array( wc_get_order( ${ lastOrder().id } )->get_meta( '_kcp_marketing_optin' ), get_user_meta( ${ shopper }, 'kcp_marketing_optin', true ) ) );` ) ), [ '', 'yes' ] );
			} );
		} finally {
			php( `delete_user_meta( ${ shopper }, 'kcp_marketing_optin' );` );
		}
	},

	async 'theme templates win: a copy of the marketing box counts when the box is in it'() {
		useTheme( [] );
		const copy = join( themes, 'kcp-e2e/kanzoo-commerce-pages/checkout/field-marketing.php' );
		mkdirSync( dirname( copy ), { recursive: true } );

		// A copy from before 1.5.0 has no hidden field. An empty one takes the box off the form.
		for ( const [ label, code, expected ] of [ [ 'an older copy', '<p><input type="checkbox" name="kcp_marketing_optin" id="kcp_marketing_optin" value="1"></p>', [ 1, 'no' ] ], [ 'an empty copy', '<?php', [ 0, '' ] ] ] ) {
			writeFileSync( copy, code );
			// PHP keeps the contents of a file for some seconds.
			await new Promise( ( done ) => setTimeout( done, 3000 ) );
			configure( { checkout: { show_marketing: true } } );
			const page = await toCheckout();
			const boxes = await page.locator( '#kcp_marketing_optin' ).count();
			await type( page, 'billing_email', 'marketing@example.com' );
			await address( page, 'shipping', DHAKA );
			const { problems, placed } = await placeOrder( page );
			check( label, [ problems, placed, boxes, php( `echo wc_get_order( ${ lastOrder().id } )->get_meta( '_kcp_marketing_optin' );` ) ], [ [], true, ...expected ] );
			await page.context().close();
		}
	},

	async 'checkout: one privacy text, also where an existing order is paid'() {
		const privacy = php( "echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Privacy', 'post_content' => 'Privacy' ) );" );
		const order = JSON.parse( php( `$o = wc_create_order(); $o->add_product( wc_get_product( ${ product } ) ); $o->calculate_totals(); $o->save(); echo wp_json_encode( array( $o->get_id(), $o->get_order_key() ) );` ) );
		const texts = ( page ) => page.evaluate( () => [ '.woocommerce-privacy-policy-text', '.kcp-legal__message' ].map( ( name ) => [ ...document.querySelectorAll( name ) ].filter( ( node ) => node.innerText.trim() ).length ) );

		try {
			await withOptions( { wp_page_for_privacy_policy: privacy, woocommerce_checkout_privacy_policy_text: 'We use your data to process your order.' }, async () => {
				for ( const layout_mode of [ 'modern', 'classic' ] ) {
					configure( { checkout: { layout_mode } } );
					const page = await toCheckout();
					check( `${ layout_mode }: the Kanzoo sentence on the checkout`, await texts( page ), [ 0, 1 ] );
					await page.goto( `${ base }/k-checkout/order-pay/${ order[ 0 ] }/?pay_for_order=true&key=${ order[ 1 ] }` );
					check( `${ layout_mode }: WooCommerce's text on the pay page`, await texts( page ), [ 1, 0 ] );
					await page.context().close();
				}
			} );
		} finally {
			php( `wc_get_order( ${ order[ 0 ] } )->delete( true ); wp_delete_post( ${ privacy }, true );` );
		}
	},

	async 'checkout: the sentences beside the titles'() {
		const page = await toCheckout();
		const billing = () => page.evaluate( () => {
			const section = document.querySelector( '[data-kcp-billing-section]' );
			return [ section.innerText.includes( 'About your bill' ), section.offsetHeight > 0 ];
		} );

		for ( const [ billing_mode, expected ] of Object.entries( { same_default: [ true, true ], always_full: [ true, true ], hidden_same: [ false, false ] } ) ) {
			configure( { checkout: { billing_mode, billing_help: 'About your bill' } } );
			await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
			check( `billing, ${ billing_mode }`, await billing(), expected );
		}

		for ( const layout_mode of [ 'modern', 'classic' ] ) {
			for ( const show_payment_help of [ true, false ] ) {
				configure( { checkout: { layout_mode, show_payment_help, payment_help: 'About your payment' } } );
				await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
				check( `payment, ${ layout_mode }, ${ show_payment_help ? 'on' : 'off' }`, await page.locator( '.kcp-section--payment .kcp-section__head' ).innerText().then( ( text ) => text.includes( 'About your payment' ) ), show_payment_help );
			}
		}
	},

	async 'checkout: who must log in to order finds the login form'() {
		for ( const reminder of [ 'no', 'yes' ] ) {
			await withOptions( { woocommerce_enable_guest_checkout: 'no', woocommerce_enable_signup_and_login_from_checkout: 'no', woocommerce_enable_checkout_login_reminder: reminder }, async () => {
				for ( const [ layout_mode, show_signin ] of [ [ 'modern', false ], [ 'modern', true ], [ 'classic', false ] ] ) {
					configure( { checkout: { layout_mode, show_signin } } );
					const page = await toCheckout();
					const label = `${ layout_mode }, reminder ${ reminder }, sign in ${ show_signin ? 'on' : 'off' }`;
					check( `${ label }: one form to log in, none to order`, [ await page.locator( 'form.login' ).count(), await page.isVisible( '#username' ), await page.locator( 'form.checkout' ).count() ], [ 1, true, 0 ] );
					await page.fill( '#username', 'shopper' );
					await page.fill( '#password', 'shopperpass' );
					await Promise.all( [ page.waitForNavigation(), page.click( 'button[name=login]' ) ] );
					check( `${ label }: then the checkout`, [ new URL( page.url() ).pathname, await page.locator( 'form.checkout' ).count() ], [ '/k-checkout/', 1 ] );
					await page.context().close();
				}
			} );
		}
	},

	async 'theme templates win: who must log in to order finds the login form'() {
		useTheme( [ 'checkout/form-checkout.php' ] );
		configure( { advanced: { respect_theme_templates: true } } );

		await withOptions( { woocommerce_enable_guest_checkout: 'no', woocommerce_enable_signup_and_login_from_checkout: 'no', woocommerce_enable_checkout_login_reminder: 'no' }, async () => {
			const page = await toCheckout();
			check( 'one form to log in', [ await page.locator( 'form.login' ).count(), await page.isVisible( '#username' ) ], [ 1, true ] );
			await page.fill( '#username', 'shopper' );
			await page.fill( '#password', 'shopperpass' );
			await Promise.all( [ page.waitForNavigation(), page.click( 'button[name=login]' ) ] );
			check( 'then the checkout', await page.locator( 'form.checkout' ).count(), 1 );
		} );

		await withOptions( { woocommerce_enable_guest_checkout: 'no', woocommerce_enable_signup_and_login_from_checkout: 'no', woocommerce_enable_checkout_login_reminder: 'yes' }, async () => {
			const page = await toCheckout();
			check( 'WooCommerce prints its own, so there is no second one', await page.locator( 'form.login' ).count(), 1 );
		} );

		// With signing up on the checkout, WooCommerce prints a hidden login form of its own.
		await withOptions( { woocommerce_enable_signup_and_login_from_checkout: 'no', woocommerce_enable_checkout_login_reminder: 'no' }, async () => {
			const page = await toCheckout();
			check( 'guests may order: no login form', [ await page.locator( 'form.login' ).count(), await page.locator( 'form.checkout' ).count() ], [ 0, 1 ] );
		} );
	},

	async 'settings: pages of every kind get the shortcode and lose it again'() {
		for ( const [ what, seen, wanted ] of JSON.parse( wp( 'eval-file', join( here, 'pages-check.php' ) ).split( '\n' ).pop() ) ) {
			check( what, seen, wanted );
		}
	},

	async 'settings: the plugin is switched off and on again'() {
		const names = [ 'cart', 'checkout', 'myaccount' ];
		const kept = php( `echo base64_encode( wp_json_encode( array_map( 'get_option', array( 'kcp_pages', 'kcp_pages_assigned', 'kcp_original_pages', 'kcp_activation_redirect', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) ) ) );` );
		const shop = () => JSON.parse( php( "echo wp_json_encode( array_map( static fn( $name ) => (int) get_option( \"woocommerce_{$name}_page_id\" ), array( 'cart', 'checkout', 'myaccount' ) ) );" ) );
		const see = async () => {
			const page = await visitor();
			await page.goto( `${ base }/?add-to-cart=${ product }` );
			await page.goto( `${ base }/?page_id=${ shop()[ 1 ] }` );
			return [ await page.locator( '.kcp-checkout' ).count() > 0, await page.locator( 'form.checkout' ).count(), ( await page.locator( 'body' ).innerText() ).includes( '[kanzoo' ) ];
		};
		const made = [];

		try {
			// The plugin has to do this in the short moment in which WordPress loads it, too late for its
			// shortcodes. So it is really switched off and on here.
			for ( const name of names ) {
				made.push( Number( php( `echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'KCP E2E', 'post_content' => '[woocommerce_${ 'myaccount' === name ? 'my_account' : name }]' ) );` ) ) );
			}
			php( `delete_option( 'kcp_original_pages' ); delete_option( 'kcp_pages' ); foreach ( array_combine( array( 'cart', 'checkout', 'myaccount' ), array( ${ made } ) ) as $name => $id ) { update_option( "woocommerce_{$name}_page_id", $id ); } Kanzoo\\CommercePages\\Page_Manager::snapshot_original_pages();` );

			const page = await signIn( await visitor(), 'admin', 'admin' );
			await openScreen( page, 'pages' );
			const ids = JSON.parse( php( "echo wp_json_encode( array_map( static fn( $slug ) => get_page_by_path( $slug )->ID, array( 'k-cart', 'k-checkout', 'k-myaccount' ) ) );" ) );
			for ( const [ index, name ] of names.entries() ) {
				await page.selectOption( `[name="kcp_page_${ name }"]`, String( ids[ index ] ) );
			}
			await page.selectOption( '[name="kcp_page_tracking"]', { label: await page.locator( `[name="kcp_page_tracking"] option[value="${ php( "echo get_page_by_path( 'k-track' )->ID;" ) }"]` ).innerText() } );
			await page.check( '[name="kcp_assign_now"]' );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.click( 'form:has([value="kcp_save_pages"]) [type="submit"]' ) ] );
			check( 'the shop uses the Kanzoo pages', [ shop(), await see() ], [ ids, [ true, 1, false ] ] );

			const texts = () => php( "echo md5( wp_json_encode( array_map( static fn( $slug ) => get_page_by_path( $slug )->post_content, array( 'k-cart', 'k-checkout', 'k-myaccount', 'k-track' ) ) ) );" );
			const own = texts();
			const order = JSON.parse( php( `$o = wc_create_order(); $o->add_product( wc_get_product( ${ product } ) ); $o->calculate_totals(); $o->save(); echo wp_json_encode( array( $o->get_id(), $o->get_checkout_payment_url() ) );` ) );

			wp( 'plugin', 'deactivate', 'kanzoo-commerce-pages' );
			check( 'switched off: the pages of WooCommerce', [ shop(), await see() ], [ made, [ false, 1, false ] ] );
			const guest = await visitor();
			await guest.goto( `${ base }/?add-to-cart=${ product }` );
			const old = {};
			for ( const [ path, selector ] of Object.entries( { '/k-checkout/': 'form.checkout', '/k-track/': '[name=orderid]', [ order[ 1 ].replace( base, '' ) ]: '#order_review #place_order' } ) ) {
				await guest.goto( base + path );
				old[ path ] = [ await guest.locator( selector ).count(), ( await guest.locator( 'body' ).innerText() ).includes( '[kanzoo' ) ];
			}
			check( 'links to the Kanzoo pages, also to pay an order, still work', Object.values( old ), [ [ 1, false ], [ 1, false ], [ 1, false ] ] );

			wp( 'plugin', 'activate', 'kanzoo-commerce-pages' );
			check( 'switched on: the Kanzoo pages', [ shop(), await see(), texts() === own ], [ ids, [ true, 1, false ], true ] );
			php( `wc_get_order( ${ order[ 0 ] } )->delete( true );` );
		} finally {
			php( "if ( ! class_exists( 'Kanzoo\\\\CommercePages\\\\Plugin' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; activate_plugin( 'kanzoo-commerce-pages/kanzoo-commerce-pages.php' ); }" );
			php( `foreach ( array( ${ made } ) as $id ) { wp_delete_post( $id, true ); } foreach ( array_combine( array( 'kcp_pages', 'kcp_pages_assigned', 'kcp_original_pages', 'kcp_activation_redirect', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ), json_decode( base64_decode( '${ kept }' ), true ) ) as $name => $value ) { false === $value ? delete_option( $name ) : update_option( $name, $value, str_starts_with( $name, 'kcp_' ) ? false : null ); }` );
		}
	},

	async 'settings: a file from another shop'() {
		const own = picture();
		const page = php( "echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E returns' ) );" );
		const other = php( "echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E something else' ) );" );
		const chosen = () => [ stored( 'checkout.logo_id' ), stored( 'legal.returns_page' ), stored( 'checkout.button_text' ) ];

		try {
			configure( { checkout: { logo_id: own, button_text: 'Theirs' }, legal: { returns_page: Number( page ) } } );
			const file = JSON.parse( php( 'echo wp_json_encode( Kanzoo\\CommercePages\\Settings::export() );' ) );
			const admin = await signIn( await visitor(), 'admin', 'admin' );
			const send = async ( content ) => {
				await openScreen( admin, 'tools' );
				await admin.setInputFiles( '[name=kcp_import_file]', { name: 'settings.json', mimeType: 'application/json', buffer: Buffer.from( JSON.stringify( content ) ) } );
				await Promise.all( [ admin.waitForNavigation( { waitUntil: 'load' } ), admin.click( 'form:has([name=kcp_import_file]) [type=submit]' ) ] );
				return /comes from another shop/.test( await admin.locator( '.notice-success' ).first().innerText() );
			};

			configure( { checkout: { logo_id: 0 } } );
			check( 'the file of this shop', [ await send( file ), chosen() ], [ false, [ own, Number( page ), 'Theirs' ] ] );

			// In the other shop the same numbers belong to something else.
			const foreign = { ...file, shop: 'another', settings: { ...file.settings, legal: { ...file.settings.legal, returns_page: Number( other ) } }, places: { 'checkout.logo_id': '2020/01/their-logo.png', 'legal.returns_page': 'their-returns' } };
			configure( { checkout: { logo_id: 0, button_text: 'Mine' }, legal: { returns_page: Number( page ) } } );
			check( 'the file of another: words yes, pages and pictures no', [ await send( foreign ), chosen() ], [ true, [ 0, Number( page ), 'Theirs' ] ] );
			await Promise.all( [ admin.waitForNavigation( { waitUntil: 'load' } ), admin.click( '.notice .kcp-undo button' ) ] );
			check( 'and it can be undone', chosen(), [ 0, Number( page ), 'Mine' ] );
			delete foreign.places;
			check( 'a file of an earlier version: what is chosen here stays, the rest comes back', [ await send( foreign ), chosen() ], [ true, [ own, Number( page ), 'Theirs' ] ] );

			// Most shops have chosen no logo and no pages.
			const plain = { ...file, settings: { ...file.settings, checkout: { ...file.settings.checkout, logo_id: 0, show_logo: false }, legal: { ...file.settings.legal, returns_page: 0, terms_page: 0, terms_source: 'woocommerce', secure_enable: false, secure_image_id: 0 } }, places: [] };
			const all = () => [ ...chosen(), stored( 'checkout.show_logo' ), stored( 'legal.terms_page' ), stored( 'legal.terms_source' ), stored( 'legal.secure_enable' ), stored( 'legal.secure_image_id' ) ];
			const mine = { checkout: { logo_id: own, show_logo: true, button_text: 'Mine' }, legal: { returns_page: Number( page ), terms_page: Number( page ), terms_source: 'custom', secure_enable: true, secure_image_id: own } };
			configure( mine );
			check( 'a shop that has chosen none takes none away', [ await send( { ...plain, shop: 'another' } ), all() ], [ true, [ own, Number( page ), 'Theirs', true, Number( page ), 'custom', true, own ] ] );
			configure( mine );
			check( 'a file of this shop does', [ await send( plain ), all() ], [ false, [ 0, 0, 'Theirs', false, 0, 'woocommerce', false, 0 ] ] );
			configure( { legal: { returns_page: 0 } } );
			const later = { ...file, settings: { ...file.settings, legal: { ...file.settings.legal, returns_page: Number( page ) } }, places: { ...file.places, 'legal.returns_page': 'its-earlier-address' } };
			check( 'a page of this shop with another address since', [ await send( later ), stored( 'legal.returns_page' ) ], [ false, Number( page ) ] );
			configure( { legal: { returns_page: 0 } } );
			check( 'the same from another shop', [ await send( { ...later, shop: 'another' } ), stored( 'legal.returns_page' ) ], [ true, 0 ] );
			configure( mine );
			check( 'a file with only one setting says nothing about the others', [ await send( { plugin: file.plugin, version: file.version, places: [], settings: { checkout: { button_text: 'Theirs' } } } ), all() ], [ false, [ own, Number( page ), 'Theirs', true, Number( page ), 'custom', true, own ] ] );
		} finally {
			php( `wp_delete_post( ${ page }, true ); wp_delete_post( ${ other }, true );` );
		}
	},

	async 'settings: menus that still lead to the earlier pages, and the status report of WooCommerce'() {
		configure();
		const kept = php( "echo base64_encode( wp_json_encode( get_option( 'kcp_original_pages' ) ) );" );
		const made = JSON.parse( php( `
			remove_action( 'transition_post_status', '_wp_auto_add_pages_to_menu' );
			$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'E2E old checkout', 'post_content' => '[woocommerce_checkout]' ) );
			update_option( 'kcp_original_pages', array( 'checkout' => $page ) );
			$menu = wp_create_nav_menu( 'E2E menu' );
			wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => 'Order', 'menu-item-object' => 'page', 'menu-item-object-id' => $page, 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );
			$links = wp_create_nav_menu( 'E2E links' );
			wp_update_nav_menu_item( $links, 0, array( 'menu-item-title' => 'Order', 'menu-item-url' => get_permalink( $page ), 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ) );
			$block = wp_insert_post( wp_slash( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => 'E2E blocks', 'post_content' => '<!-- wp:navigation-link {"label":"Order","type":"page","id":' . $page . ',"url":"/x/","kind":"post-type"} /-->' ) ) );
			$fine = wp_insert_post( wp_slash( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => 'E2E fine', 'post_content' => '<!-- wp:navigation-link {"label":"Order","type":"page","id":' . $page . '0,"url":"/x/","kind":"post-type"} /-->' ) ) );
			echo wp_json_encode( compact( 'page', 'menu', 'links', 'block', 'fine' ) );` ) );
		const warnings = () => JSON.parse( php( "echo wp_json_encode( array_values( array_filter( Kanzoo\\CommercePages\\System_Status::warnings()['rows'], static fn( $text ) => str_contains( $text, 'menu of your shop' ) ) ) );" ) );

		try {
			const seen = warnings();
			check( 'one warning for the page, with the menus', [ seen.length, seen[ 0 ]?.includes( 'Checkout page: E2E links, E2E menu.' ) ], [ 1, true ] );
			const page = await signIn( await visitor(), 'admin', 'admin' );
			await openScreen( page, '' );
			check( 'on the dashboard', ( await page.locator( 'body' ).innerText() ).includes( 'E2E links, E2E menu' ), true );
			for ( const theme of usable( 'twentytwentytwo' ) ) {
				wp( 'theme', 'activate', theme );
				const blocks = warnings().join();
				wp( 'theme', 'activate', 'twentytwentyone' );
				check( 'a block theme has menus of its own', [ 'E2E blocks', 'E2E fine', 'E2E menu' ].map( ( name ) => blocks.includes( name ) ), [ true, false, false ] );
			}
			php( `wp_delete_nav_menu( ${ made.menu } ); wp_delete_nav_menu( ${ made.links } ); wp_delete_post( ${ made.block }, true );` );
			check( 'none left, none told', warnings(), [] );

			await page.goto( `${ base }/wp-admin/admin.php?page=wc-status`, { waitUntil: 'load' } );
			const report = await page.locator( 'body' ).innerText();
			check( 'WooCommerce finds the shortcodes', [ /WooCommerce pages/i.test( report ), /does not contain the/.test( report ) ], [ true, false ] );
		} finally {
			wp( 'theme', 'activate', 'twentytwentyone' );
			php( `foreach ( array( ${ made.page }, ${ made.block }, ${ made.fine } ) as $id ) { wp_delete_post( $id, true ); } wp_delete_nav_menu( ${ made.menu } ); wp_delete_nav_menu( ${ made.links } ); $old = json_decode( base64_decode( '${ kept }' ), true ); false === $old ? delete_option( 'kcp_original_pages' ) : update_option( 'kcp_original_pages', $old, false );` );
		}
	},

	async 'privacy: exports and erasures include what Kanzoo notes'() {
		configure();
		const result = JSON.parse( php( `
			require_once WC_ABSPATH . 'includes/class-wc-privacy-erasers.php';
			require_once WC_ABSPATH . 'includes/class-wc-privacy-exporters.php';
			$make = static function ( $email ) {
				$o = wc_create_order(); $o->set_billing_email( $email ); $o->set_billing_first_name( 'Jane' );
				$o->update_meta_data( '_kcp_billing_full_name', 'Jane Middle Privacy' ); $o->update_meta_data( '_kcp_shipping_full_name', 'Jane Middle Privacy' );
				$o->update_meta_data( '_kcp_marketing_optin', 'yes' ); $o->update_meta_data( '_kcp_legal_consent', array( 'accepted_at' => '2026-01-02T03:04:05+00:00', 'policies' => array( 'terms' => 'https://example.test/terms/' ) ) );
				$o->save(); return $o->get_id();
			};
			$names = static fn( $id ) => array( wc_get_order( $id )->get_meta( '_kcp_billing_full_name' ), wc_get_order( $id )->get_meta( '_kcp_shipping_full_name' ) );
			$one = $make( 'e2e-privacy@example.com' );
			$export = array_column( array_merge( ...array_column( WC_Privacy_Exporters::order_data_exporter( 'e2e-privacy@example.com', 1 )['data'], 'data' ) ), 'value', 'name' );
			WC_Privacy_Erasers::remove_order_personal_data( wc_get_order( $one ) );
			// Erased by 1.5.0, and one of somebody else.
			$old = $make( wp_privacy_anonymize_data( 'email' ) ); $erased = wc_get_order( $old ); $erased->update_meta_data( '_anonymized', 'yes' ); $erased->save(); $new = $make( 'e2e-other@example.com' );
			wc_get_order( $old )->delete();
			do_action( 'kcp_upgraded', '1.5.0', KCP_VERSION );
			$is_planned = static fn() => (bool) wp_next_scheduled( 'kcp_clean_erased_orders', array( 1 ) );
			$planned = array( $is_planned() );
			Kanzoo\\CommercePages\\Deactivator::deactivate(); $planned[] = $is_planned();
			Kanzoo\\CommercePages\\Activator::activate(); $planned[] = $is_planned();
			do_action( 'kcp_clean_erased_orders', 1 );
			wp_unschedule_hook( 'kcp_clean_erased_orders' );
			$planned[] = false === get_option( 'kcp_clean_erased_orders' );
			$user = get_user_by( 'login', 'shopper' )->ID; $had = get_user_meta( $user, 'kcp_marketing_optin', true ); update_user_meta( $user, 'kcp_marketing_optin', 'yes' ); update_user_meta( $user, 'billing_full_name', 'Jane Middle Privacy' );
			$answer = array_column( apply_filters( 'woocommerce_privacy_export_customer_personal_data', array(), new WC_Customer( $user ) ), 'value', 'name' );
			$gone = apply_filters( 'woocommerce_privacy_erase_personal_data_customer', array( 'messages' => array(), 'items_removed' => false ), new WC_Customer( $user ) );
			$left = get_user_meta( $user, 'kcp_marketing_optin', true ); $had && update_user_meta( $user, 'kcp_marketing_optin', $had );
			$out = array( array_intersect_key( $export, array_flip( array( 'Full name for billing', 'Full name for delivery', 'News by email', 'Store policies accepted' ) ) ), $names( $one ), $planned, $names( $old ), $names( $new ), $answer, $gone['items_removed'], $left . get_user_meta( $user, 'billing_full_name', true ) );
			foreach ( array( $one, $old, $new ) as $id ) { wc_get_order( $id )->delete( true ); }
			echo wp_json_encode( $out );` ) );
		const BLANK = [ '[deleted]', '[deleted]' ];
		const JANE = 'Jane Middle Privacy';
		check( 'the export of an order', result[ 0 ], { 'Full name for billing': JANE, 'Full name for delivery': JANE, 'News by email': 'Opted in', 'Store policies accepted': '2026-01-02T03:04:05+00:00 https://example.test/terms/' } );
		check( 'erased: no name is left', result[ 1 ], BLANK );
		check( 'the update cleans up what was erased before, also in the trash, and nothing else', result.slice( 3, 5 ), [ BLANK, [ JANE, JANE ] ] );
		check( 'it is planned, not while the plugin is off, planned again, and done', result[ 2 ], [ true, false, true, true ] );
		check( 'the account', result.slice( 5 ), [ { 'Full name for billing': JANE, 'News by email': 'Opted in' }, true, '' ] );
	},

	async 'layout: the summary stops below a header that stays in view'() {
		await withPlugin( "add_action( 'wp_footer', static function () { echo '<div id=\"e2e-header\" style=\"position:fixed;inset:0 0 auto;height:110px;background:#eee;z-index:9\"></div><div style=\"height:2000px\"></div>'; } );", async () => {
			for ( const [ header_height, name ] of [ [ 0, 'as before' ], [ 110, 'below it' ] ] ) {
				configure( { design: { header_height } } );
				const page = await toCheckout();
				// WooCommerce puts the focus on its message after half a second, which scrolls up again.
				await settled( page );
				await page.evaluate( () => window.scrollBy( 0, document.querySelector( '.kcp-summary--sticky' ).getBoundingClientRect().top + 150 ) );
				await page.waitForTimeout( 300 );
				const top = await page.evaluate( () => document.querySelector( '.kcp-summary--sticky' ).getBoundingClientRect().top );
				check( name, [ top >= 110, top <= 24 + header_height + 1 ], [ header_height > 0, true ] );
				await page.context().close();
			}
		} );
	},

	async 'settings: reset, and take it back'() {
		const mine = { design: { color_button_bg: '#0a7d33', custom_css: '.kcp-page b { color: #123456; }' }, checkout: { button_text: 'Buy now' }, cart: { heading_text: 'Basket' }, legal: { secure_enable: true, message: 'See {terms}.' } };
		configure( mine );
		const before = stored();
		const page = await signIn( await visitor(), 'admin', 'admin' );
		page.on( 'dialog', ( dialog ) => dialog.accept() );
		const reset = async ( screen ) => {
			await openScreen( page, screen );
			await page.click( '.kcp-reset summary' );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.click( '.kcp-reset button' ) ] );
		};
		const press = ( name ) => Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.click( name ) ] );

		await reset( 'checkout' );
		check( 'Checkout: only what is on that screen', differences( before, stored() ).sort(), [ 'checkout.button_text', 'legal.secure_enable' ] );
		await press( '.notice .kcp-undo button' );
		check( 'undone', [ differences( before, stored() ), await page.locator( '.notice-success' ).innerText().then( ( text ) => text.includes( 'as they were before' ) ) ], [ [], true ] );

		await reset( 'design' );
		check( 'Design: not the own CSS', differences( before, stored() ), [ 'design.color_button_bg' ] );
		await openScreen( page, 'tools' );
		check( 'the copy is on Tools, with the reason', await page.locator( '#kcp-undo' ).innerText().then( ( text ) => /before settings were reset/.test( text ) ), true );
		await press( '#kcp-undo button' );
		check( 'undone from there', differences( before, stored() ), [] );

		await openScreen( page, 'presets' );
		await press( '.kcp-preset:not(.is-active) button' );
		check( 'a preset keeps the words', [ stored( 'checkout.button_text' ), stored( 'design.color_button_bg' ) !== '#0a7d33' ], [ 'Buy now', true ] );
		await press( '.notice .kcp-undo button' );
		check( 'undone', differences( before, stored() ), [] );

		// A second click on the button, and a button in a tab that was opened earlier.
		const send = ( form ) => page.context().request.post( `${ base }/wp-admin/admin-post.php`, { form } );
		const fields = ( selector ) => page.locator( selector ).evaluate( ( form ) => Object.fromEntries( new FormData( form ) ) );
		await openScreen( page, 'presets' );
		const preset = await fields( '.kcp-preset:not(.is-active) form >> nth=0' );
		await send( preset );
		await send( preset );
		await openScreen( page, 'tools' );
		const undo = await fields( '#kcp-undo form' );
		await send( undo );
		check( 'a preset sent twice can be undone', differences( before, stored() ), [] );
		await send( undo );
		check( 'Undo sent twice undoes once', differences( before, stored() ), [] );
		configure( mine );
		await send( preset );
		check( 'the button of an earlier copy does nothing', [ ( await ( await send( undo ) ).text() ).includes( 'nothing was undone' ), stored( 'design.color_button_bg' ) !== '#0a7d33' ], [ true, true ] );
		configure( mine );

		await openScreen( page, 'checkout' );
		await page.locator( '.kcp-reset summary' ).click();
		let sent = 0;
		page.on( 'request', ( request ) => {
			sent += 'POST' === request.method() && request.url().endsWith( 'admin-post.php' ) ? 1 : 0;
		} );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.locator( '.kcp-reset button' ).evaluate( ( button ) => {
			button.click();
			button.click();
		} ) ] );
		check( 'a double click sends the form once', sent, 1 );

		// The address of the screen still says that there was a reset.
		await control( page, 'checkout.button_text' ).fill( 'Order' );
		await saveScreen( page );
		check( 'saving afterwards says only that', [ await page.locator( '.notice .kcp-undo' ).count(), await page.locator( '.notice-success' ).count() ], [ 0, 1 ] );
		configure( mine );

		const forged = await page.context().request.post( `${ base }/wp-admin/admin-post.php`, { form: { action: 'kcp_undo_settings' }, maxRedirects: 0 } );
		const guest = await ( await visitor() ).context().request.post( `${ base }/wp-admin/admin-post.php`, { form: { action: 'kcp_undo_settings' }, maxRedirects: 0 } );
		check( 'not without the signature, not for visitors', [ forged.status(), guest.status() >= 400 || ( await guest.text() ).length < 5, differences( before, stored() ) ], [ 403, true, [] ] );
	},

	async 'settings: remarks about the shop'() {
		configure();
		const page = await signIn( await visitor(), 'admin', 'admin' );
		const note = async ( path ) => {
			const found = page.locator( `#kcp-${ path.replace( '.', '-' ) }-note` );
			return await found.count() ? ( await found.innerText() ).split( '.' )[ 0 ] : '';
		};
		const notices = () => page.locator( '.kcp-notice' ).allInnerTexts();

		await withOptions( { woocommerce_enable_coupons: 'no', woocommerce_checkout_company_field: 'hidden', woocommerce_enable_myaccount_registration: 'no', woocommerce_enable_order_comments: 'yes' }, async () => {
			await openScreen( page, 'checkout' );
			await openSections( page );
			check( 'Checkout', [ await note( 'checkout.show_coupon' ), await note( 'checkout.show_company' ), await note( 'checkout.show_order_notes' ) ], [ 'Coupons are switched off in WooCommerce, so customers do not see the box', 'WooCommerce hides the company field, so ticking this changes nothing', '' ] );
			await openScreen( page, 'account' );
			check( 'My Account', ( await note( 'account.auth_layout' ) ).startsWith( 'Customers cannot register on this page' ), true );
		} );

		await withOptions( { woocommerce_enable_coupons: 'yes', woocommerce_checkout_company_field: 'optional', woocommerce_enable_myaccount_registration: 'yes' }, async () => {
			await openScreen( page, 'checkout' );
			check( 'nothing to say when all is well', [ await note( 'checkout.show_company' ), await note( 'checkout.show_coupon' ), await notices() ], [ '', 'The cart has its own box, which is on', [] ] );
			await openScreen( page, 'account' );
			check( 'nor there', await note( 'account.auth_layout' ), '' );
		} );

		for ( const [ label, options, calculator, address ] of [
			[ 'nothing is delivered', { woocommerce_ship_to_countries: 'disabled' }, 'WooCommerce delivers nothing in this shop, so customers do not see the delivery cost calculator', 'WooCommerce delivers nothing in this shop, so customers fill in one address' ],
			[ 'delivered to the billing address', { woocommerce_ship_to_destination: 'billing_only', woocommerce_enable_shipping_calc: 'yes' }, '', 'WooCommerce delivers to the billing address only, so customers fill in one address' ],
		] ) {
			await withOptions( options, async () => {
				await openScreen( page, 'cart' );
				check( `${ label }: the calculator`, await note( 'cart.show_shipping_calculator' ), calculator );
				await openScreen( page, 'checkout' );
				check( `${ label }: the billing address`, await note( 'checkout.billing_mode' ), address );
			} );
		}

		const none = "foreach ( array( 'wc_shipping_method_count', 'wc_shipping_method_count_legacy' ) as $name ) { add_filter( \"pre_transient_$name\", static fn() => array( 'version' => WC_Cache_Helper::get_transient_version( 'shipping' ), 'value' => 0, 'legacy' => 0, 'enabled' => 0, 'disabled' => 0 ) ); }";

		await withOptions( { woocommerce_enable_shipping_calc: 'yes' }, () => withPlugin( none, async () => {
			await openScreen( page, 'cart' );
			check( 'no delivery method: the calculator', await note( 'cart.show_shipping_calculator' ), 'WooCommerce has no delivery method, so customers do not see the delivery cost calculator' );
			await openScreen( page, 'checkout' );
			check( 'no delivery method: the billing address', await note( 'checkout.billing_mode' ), 'WooCommerce has no delivery method, so customers fill in one address' );
			const shopper = await visitor();
			await shopper.goto( `${ base }/?add-to-cart=${ product }` );
			await shopper.goto( `${ base }/k-cart/` );
			check( 'and customers do not see the calculator', [ await shopper.locator( '.kcp-cart' ).count() > 0, await shopper.locator( '.shipping-calculator-form, .shipping-calculator-button' ).count() ], [ true, 0 ] );
		} ) );

		await withPlugin( "add_filter( 'woocommerce_enable_order_notes_field', '__return_false' );", async () => {
			await openScreen( page, 'checkout' );
			check( 'notes are off in the shop', ( await note( 'checkout.show_order_notes' ) ).startsWith( 'Order notes are switched off for the whole shop' ), true );
			const shopper = await visitor();
			await shopper.goto( `${ base }/?add-to-cart=${ product }` );
			await shopper.goto( `${ base }/k-checkout/` );
			check( 'and customers are not asked for one', [ await shopper.locator( 'form.checkout' ).count(), await shopper.locator( '[name="order_comments"]' ).count() ], [ 1, 0 ] );
		} );

		// The shortcode on the page has a layout of its own, once typed and once in Elementor.
		const checkoutPage = Number( php( "echo get_option( 'woocommerce_checkout_page_id' );" ) );
		const content = php( `echo base64_encode( get_post( ${ checkoutPage } )->post_content );` );

		try {
			for ( const [ label, code ] of [
				[ 'typed', `wp_update_post( array( 'ID' => ${ checkoutPage }, 'post_content' => '[kanzoo_checkout layout="single" button_text="Buy <b>"]' ) );` ],
				[ 'in Elementor', `wp_update_post( array( 'ID' => ${ checkoutPage }, 'post_content' => '' ) ); update_post_meta( ${ checkoutPage }, '_elementor_data', wp_slash( wp_json_encode( array( array( 'settings' => array( 'shortcode' => '[kanzoo_checkout layout="single" button_text="Buy <b>"]' ) ) ) ) ) );` ],
			] ) {
				php( code );
				await openScreen( page, 'checkout' );
				check( `${ label }: says that the shortcode wins`, ( await notices() ).map( ( text ) => text.includes( 'layout="single"' ) && text.includes( 'They win over the settings' ) ), [ true ] );
				check( `${ label }: as text`, await page.locator( '.kcp-notice b' ).count(), 0 );
				await openSections( page );
				check( `${ label }: what needs two columns is not used`, [ await control( page, 'checkout.col_left_width' ).isVisible(), stored( 'checkout.layout' ) ], [ false, 'split' ] );
				php( code.replaceAll( 'layout="single"', 'layout="split"' ) );
				configure( { checkout: { layout: 'single' } } );
				await openScreen( page, 'checkout' );
				await openSections( page );
				check( `${ label }: and the other way round`, [ await control( page, 'checkout.col_left_width' ).isVisible(), await page.locator( '#kcp-checkout-col_left_width-why' ).isVisible() ], [ true, false ] );
				configure();
			}
		} finally {
			php( `delete_post_meta( ${ checkoutPage }, '_elementor_data' ); wp_update_post( array( 'ID' => ${ checkoutPage }, 'post_content' => wp_slash( base64_decode( '${ content }' ) ) ) );` );
		}

		await openScreen( page, 'checkout' );
		check( 'and not without', await notices(), [] );

		configure( { advanced: { respect_theme_templates: true } } );
		useTheme( [ 'checkout/form-checkout.php' ] );

		try {
			await openScreen( page, 'checkout' );
			check( 'the theme has its own checkout', ( await notices() ).map( ( text ) => text.startsWith( 'Your theme has its own checkout form' ) ), [ true ] );
			await page.click( '.kcp-notice a' );
			await page.waitForLoadState( 'load' );
			check( 'the link goes to the setting that decides it', await control( page, 'advanced.respect_theme_templates' ).isVisible(), true );
		} finally {
			useTheme();
		}
	},

	async 'settings: the Legal screen says what customers see'() {
		const page = await signIn( await visitor(), 'admin', 'admin' );

		await withPage( '<p>Privacy</p>', async ( url, id ) => {
			for ( const [ label, sentence, status, option, title, instead, words, own = '' ] of [
				[ 'a sentence with a link', true, 'publish', id, 'Your checkout shows links to your policies', 0, true ],
				[ 'switched off', false, 'publish', id, 'Kanzoo adds no links to your policies to the checkout', 1, true ],
				[ 'a page that is not published', true, 'draft', id, 'Kanzoo adds no links to your policies to the checkout', 2, true ],
				[ 'no page at all', true, 'publish', 0, 'Kanzoo adds no links to your policies to the checkout', 0, false ],
				[ 'a sentence of their own with a link', true, 'publish', id, 'Your checkout shows links to your policies', 0, true, 'You accept our {privacy}.' ],
				[ 'a sentence of their own without one', true, 'publish', id, 'Kanzoo adds no links to your policies to the checkout', 0, false, 'You accept our shop rules.' ],
			] ) {
				configure( { legal: { show_message: sentence, message: own, terms_source: 'none', returns_page: 0 } } );
				php( `wp_update_post( array( 'ID' => ${ id }, 'post_status' => '${ status }' ) );` );

				await withOptions( { wp_page_for_privacy_policy: option, woocommerce_terms_page_id: 0 }, async () => {
					await openScreen( page, 'legal' );
					const box = await page.locator( '.kcp-legal-status' ).innerText();
					check( label, [ box.split( '\n' )[ 0 ].trim(), ( box.includes( 'the privacy sentence of WooCommerce instead' ) ? 1 : 0 ) + ( box.includes( 'they cannot open it. Publish that page' ) ? 1 : 0 ), /(^|\n)Linked:/.test( box ) ], [ title, instead, 0 === instead && words ] );
					check( `${ label }: what to write`, box.includes( 'Your own sentence has no link to a published policy page' ), 'You accept our shop rules.' === own );
					const shopper = await visitor();
					await shopper.goto( `${ base }/?add-to-cart=${ product }` );
					await shopper.goto( `${ base }/k-checkout/` );
					check( `${ label }: at the checkout`, await shopper.locator( `form.checkout a[href*="${ 'publish' === status ? new URL( url ).pathname : `page_id=${ id }` }"]` ).count() > 0, words );
				} );
			}
		} );
	},

	async 'settings: the setup wizard'() {
		configure( { design: { color_primary: '#123456' } } );
		const page = await signIn( await visitor(), 'admin', 'admin' );
		const options = [ 'kcp_pages', 'kcp_pages_assigned', 'kcp_original_pages', 'kcp_wizard_complete', 'kcp_active_preset', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ];
		const kept = php( `echo base64_encode( wp_json_encode( array_map( 'get_option', json_decode( '${ JSON.stringify( options ) }' ) ) ) );` );
		const shop = () => JSON.parse( php( "echo wp_json_encode( array_map( static fn( $name ) => (int) get_option( \"woocommerce_{$name}_page_id\" ), array( 'cart', 'checkout', 'myaccount' ) ) );" ) );
		const pages = () => php( "global $wpdb; echo md5( wp_json_encode( $wpdb->get_results( \"SELECT ID, post_status, post_content FROM $wpdb->posts WHERE post_type = 'page' ORDER BY ID\" ) ) );" );
		const press = ( name ) => Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.click( name ) ] );
		const finish = 'form:has([value="kcp_wizard"]) [type="submit"]';

		try {
			// The shop has the shortcodes in pages of its own, and nobody chose them here.
			php( "foreach ( array( 'kcp_pages', 'kcp_pages_assigned' ) as $name ) { delete_option( $name ); }" );
			const [ before, contents ] = [ shop(), pages() ];
			await openScreen( page, 'wizard' );
			check( 'it starts with the pages of the shop', await page.evaluate( () => [ 'cart', 'checkout', 'myaccount' ].map( ( name ) => Number( document.getElementById( `kcp-wizard-${ name }` ).value ) ) ), before );
			await press( finish );
			check( 'finished without a change: the same pages, and no new ones', [ shop(), pages() ], [ before, contents ] );
			await openScreen( page, '' );
			check( 'the dashboard knows that the shop uses them', [ await page.locator( '.kcp-status-list__label:has-text("Kanzoo pages active") + *' ).innerText(), await page.getByText( 'does not use the Kanzoo pages' ).count() ], [ 'Yes', 0 ] );

			// A shop with WooCommerce's own pages tries it, and changes its mind.
			await withPage( '[woocommerce_checkout]', async ( url, id ) => {
				php( `update_option( 'woocommerce_checkout_page_id', ${ id } );` );
				const [ mine, design ] = [ shop(), stored() ];
				await openScreen( page, 'wizard' );
				await page.uncheck( '[name="kcp_assign"]' );
				await press( finish );
				check( 'without the box the pages are ready to look at, and customers keep theirs', [ shop(), php( `echo (int) Kanzoo\\CommercePages\\Page_Manager::page_exists( Kanzoo\\CommercePages\\Page_Manager::page_id( 'checkout' ) );` ) ], [ mine, '1' ] );
				await openScreen( page, 'wizard' );
				await page.check( '[name="kcp_preset"]:not([value=""]) >> nth=1' );
				await page.check( '[name="kcp_assign"]' );
				await press( finish );
				check( 'the design and the pages are other ones', [ differences( design, stored() ).length > 0, shop()[ 1 ] !== mine[ 1 ] ], [ true, true ] );
				check( 'the button says what it takes back', ( await page.locator( '.notice .kcp-undo button' ).innerText() ).trim(), 'Undo the design' );
				await press( '.notice .kcp-undo button' );
				check( 'and the message, what it does not', [ differences( design, stored() ), ( await page.locator( '.notice-success' ).first().innerText() ).includes( 'Undo does not change which pages your shop uses' ) ], [ [], true ] );
				await openScreen( page, 'pages' );
				await press( 'form:has([value="kcp_restore_pages"]) button' );
				check( 'the pages go back on their own screen', shop()[ 1 ], mine[ 1 ] );
			} );
		} finally {
			php( `foreach ( array_combine( json_decode( '${ JSON.stringify( options ) }' ), json_decode( base64_decode( '${ kept }' ), true ) ) as $name => $value ) { false === $value ? delete_option( $name ) : update_option( $name, $value, str_starts_with( $name, 'kcp_' ) ? false : null ); }` );
		}
	},

	async 'settings: the Pages screen'() {
		configure();
		const state = () => JSON.parse( php( "global $wpdb; echo wp_json_encode( array( 'kanzoo' => get_option( 'kcp_pages' ), 'mode' => get_option( 'kcp_page_mode', 'assign' ), 'shop' => array_map( 'get_option', array( 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) ), 'pages' => $wpdb->get_results( \"SELECT ID, post_status, post_name, post_content FROM $wpdb->posts WHERE post_type = 'page' ORDER BY ID\" ) ) );" ) );
		const page = await signIn( await visitor(), 'admin', 'admin' );
		const press = ( name ) => Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.click( name ) ] );
		const save = 'form:has([value="kcp_save_pages"]) [type="submit"]';
		const chosen = () => page.evaluate( () => [ 'cart', 'checkout', 'myaccount' ].map( ( name ) => document.getElementById( `kcp-page-${ name }` ).value ) );

		const options = [ 'kcp_pages', 'kcp_page_mode', 'kcp_content_paused', 'kcp_pages_assigned', 'kcp_original_pages', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ];
		const kept = php( `echo base64_encode( wp_json_encode( array_map( 'get_option', json_decode( '${ JSON.stringify( options ) }' ) ) ) );` );

		try {
			// This shop has the shortcodes in pages of its own, which the plugin did not make.
			php( "delete_option( 'kcp_pages' );" );
			const untouched = state();
			await openScreen( page, 'pages' );
			check( 'the pages that hold the shortcodes are chosen', await chosen(), untouched.shop.map( String ) );
			await press( save );
			const before = state();
			check( 'saving changes no page and nothing in the shop', [ before.pages, before.shop ], [ untouched.pages, untouched.shop ] );
			check( 'but the plugin knows them now', [ before.kanzoo.cart, before.kanzoo.checkout, before.kanzoo.myaccount ].map( Number ), untouched.shop.map( Number ) );
			await press( save );
			check( 'saving again', state(), before );

			// The cart is ours and the checkout is not: the box must not promise both.
			php( "update_option( 'woocommerce_checkout_page_id', 2 );" );
			await openScreen( page, 'pages' );
			check( 'the box is ticked only when it is true for every page', await page.isChecked( '[name="kcp_assign_now"]' ), false );
			await press( save );
			check( 'so saving does not switch the checkout', Number( state().shop[ 1 ] ), 2 );
			php( `update_option( 'woocommerce_checkout_page_id', ${ before.shop[ 1 ] } );` );

			await withPage( '<!-- wp:woocommerce/checkout {"text":"\\\\u002d"} --><div>Old</div><!-- /wp:woocommerce/checkout -->', async ( url, id ) => {
				await openScreen( page, 'pages' );
				await page.selectOption( '#kcp-page-checkout', String( id ) );
				await page.uncheck( '[name="kcp_assign_now"]' );
				await press( save );
				const now = state();
				check( 'another page: ours takes the place of the WooCommerce block', [ Number( now.kanzoo.checkout ), now.pages.find( ( one ) => Number( one.ID ) === Number( id ) ).post_content ], [ Number( id ), '<!-- wp:shortcode -->\n[kanzoo_checkout]\n<!-- /wp:shortcode -->' ] );
				check( 'the shop is not switched until asked', now.shop, before.shop );
				check( 'the old text can be found again', Number( php( `echo count( array_filter( wp_get_post_revisions( ${ id } ), static fn( $one ) => str_contains( $one->post_content, 'woocommerce/checkout' ) ) );` ) ) > 0, true );

				await press( 'form:has([value="kcp_assign_pages"]) button' );
				check( 'switched when asked', Number( state().shop[ 1 ] ), Number( id ) );
				await page.goto( `${ base }/?add-to-cart=${ product }` );
				await page.goto( url );
				check( 'customers get one checkout', await page.locator( 'form.checkout' ).count(), 1 );

				await openScreen( page, 'pages' );
				await page.selectOption( '#kcp-page-checkout', String( before.kanzoo.checkout ) );
				await page.check( '[name="kcp_assign_now"]' );
				await press( save );
				check( 'and back', [ state().kanzoo, state().shop.map( Number ) ], [ before.kanzoo, before.shop.map( Number ) ] );
			} );

			check( 'in the end', state(), before );

			// The shop's own checkout page gets ours, and WooCommerce's back.
			await withPage( '<p>Welcome</p>[woocommerce_checkout]', async ( url, id ) => {
				const content = () => state().pages.find( ( one ) => Number( one.ID ) === Number( id ) ).post_content;
				php( `update_option( 'woocommerce_checkout_page_id', ${ id } ); foreach ( array( 'kcp_original_pages', 'kcp_pages_assigned' ) as $name ) { delete_option( $name ); }` );
				await openScreen( page, 'pages' );
				await page.selectOption( '#kcp-page-checkout', String( id ) );
				await page.check( '[name="kcp_assign_now"]' );
				await press( save );
				check( 'the same page, ours', [ Number( state().shop[ 1 ] ), content() ], [ Number( id ), '<p>Welcome</p>[kanzoo_checkout]' ] );
				await press( 'form:has([value="kcp_restore_pages"]) button' );
				check( 'after Go back it is as it was', [ Number( state().shop[ 1 ] ), content() ], [ Number( id ), '<p>Welcome</p>[woocommerce_checkout]' ] );
				check( 'and the box is not ticked', await page.isChecked( '[name="kcp_assign_now"]' ), false );
				await press( save );
				check( 'so saving once more does not switch the shop again', content(), '<p>Welcome</p>[woocommerce_checkout]' );
				await press( 'form:has([value="kcp_assign_pages"]) button' );
				check( 'until it is asked to', content(), '<p>Welcome</p>[kanzoo_checkout]' );
				await press( 'form:has([value="kcp_restore_pages"]) button' );

				// A shop where nobody chose a page yet, and its checkout is WooCommerce's.
				php( "delete_option( 'kcp_pages' );" );
				await openScreen( page, 'pages' );
				check( 'a page without Kanzoo is not shown as chosen', await page.locator( '#kcp-page-checkout' ).inputValue() === String( id ), false );

				await page.check( '[name="kcp_mode"][value="content"]' );
				await page.selectOption( '#kcp-page-checkout', String( id ) );
				await page.check( '[name="kcp_assign_now"]' );
				await press( save );
				check( 'without a shortcode the page stays as it is', [ content(), state().mode ], [ '<p>Welcome</p>[woocommerce_checkout]', 'content' ] );

				const versions = async () => {
					const shopper = await visitor();
					await shopper.goto( `${ base }/?add-to-cart=${ product }` );
					await shopper.goto( url );
					return [ await shopper.locator( 'form.checkout' ).count(), await shopper.locator( '.kcp-checkout' ).count() > 0 ];
				};
				check( 'and customers see ours', await versions(), [ 1, true ] );
				await press( 'form:has([value="kcp_restore_pages"]) button' );
				check( 'until the shop goes back', [ await versions(), await page.getByText( 'Your shop uses the earlier pages again' ).count(), await page.isChecked( '[name="kcp_assign_now"]' ) ], [ [ 1, false ], 1, false ] );
				await press( 'form:has([value="kcp_assign_pages"]) button' );
				check( 'and wants it again', await versions(), [ 1, true ] );

				await page.check( '[name="kcp_mode"][value="assign"]' );
				await press( save );

				// As 1.4.0 left it: the shortcode below WooCommerce's version.
				php( `wp_update_post( array( 'ID' => ${ id }, 'post_content' => "<p>Welcome</p>[woocommerce_checkout]\\n\\n<!-- wp:shortcode -->\\n[kanzoo_checkout]\\n<!-- /wp:shortcode -->" ) ); delete_post_meta( ${ id }, '_kcp_before' );` );
				await openScreen( page, 'pages' );
				check( 'two versions: said on the screen', await page.getByText( 'This page shows two versions' ).count(), 1 );
				await press( save );
				check( 'two versions: one is left', [ content(), await page.getByText( 'This page shows two versions' ).count(), await versions() ], [ '<p>Welcome</p>[kanzoo_checkout]', 0, [ 1, true ] ] );

				// A page of a page builder, without the shortcode yet.
				await withPage( 'Builder', async ( address, other ) => {
					php( `update_post_meta( ${ other }, '_elementor_data', '[{"id":"a"}]' ); update_post_meta( ${ other }, '_elementor_edit_mode', 'builder' );` );
					await openScreen( page, 'pages' );
					await page.selectOption( '#kcp-page-checkout', String( other ) );
					await page.check( '[name="kcp_assign_now"]' );
					await press( save );
					check( 'a page without the shortcode does not become the checkout', [ Number( state().shop[ 1 ] ), ( await page.locator( '.notice-warning' ).allInnerTexts() ).some( ( text ) => text.includes( 'does not have the Kanzoo shortcode yet' ) ) ], [ Number( id ), true ] );
				} );

				php( `wp_update_post( array( 'ID' => ${ id }, 'post_status' => 'draft', 'post_content' => '[kanzoo_checkout]' ) ); update_option( 'woocommerce_checkout_page_id', ${ before.shop[ 1 ] } );` );
				await openScreen( page, 'pages' );
				check( 'a draft is named as such', ( await page.locator( `#kcp-page-checkout option[value="${ id }"]` ).innerText() ).includes( 'not published' ), true );
				await page.selectOption( '#kcp-page-checkout', String( id ) );
				await page.check( '[name="kcp_assign_now"]' );
				await press( save );
				check( 'and does not become the checkout', [ state().shop[ 1 ], ( await page.locator( '.notice-warning' ).allInnerTexts() ).some( ( text ) => text.includes( 'not published' ) ) ], [ before.shop[ 1 ], true ] );
			} );
		} finally {
			php( `foreach ( array_combine( json_decode( '${ JSON.stringify( options ) }' ), json_decode( base64_decode( '${ kept }' ), true ) ) as $name => $value ) { false === $value ? delete_option( $name ) : update_option( $name, $value, str_starts_with( $name, 'kcp_' ) ? false : null ); }` );
		}
	},

	async 'settings: fit every screen'() {
		configure( { legal: { secure_enable: true } } );
		const page = await signIn( await visitor(), 'admin', 'admin' );

		for ( const width of [ 360, 782, 1100, 1440 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			const wide = {};

			for ( const screen of SCREENS ) {
				await openScreen( page, screen );
				await openSections( page );
				const found = await page.evaluate( () => {
					const inside = ( node ) => node.closest( '.kcp-panel' )?.getBoundingClientRect().right ?? innerWidth;
					return [
						document.documentElement.scrollWidth - innerWidth,
						...[ ...document.querySelectorAll( '.kcp-panel :is(input, select, textarea, button, a, p, .kcp-row)' ) ].filter( ( node ) => node.getClientRects().length && ! node.closest( '.screen-reader-text, .wp-picker-holder, table, .kcp-preview__skip' ) && ! node.matches( '.kcp-preview__skip' ) && node.getBoundingClientRect().right > inside( node ) + 1 ).map( ( node ) => node.outerHTML.slice( 0, 90 ) ),
					];
				} );

				if ( found[ 0 ] > 0 || found.length > 1 ) {
					wide[ screen ] = found;
				}
			}

			check( `${ width }px`, wide, {} );
		}
	},
};

// ---- run ----------------------------------------------------------------------------------

let scarce;
rmSync( debugLog, { force: true } );
useTheme();
[ product, scarce ] = JSON.parse( php( "echo wp_json_encode( array_map( static fn( $n ) => (int) wc_get_products( array( 'name' => $n, 'limit' => 1, 'return' => 'ids' ) )[0], array( 'Aurora Trio', 'Last One' ) ) );" ) );

if ( await fetch( base ).then( () => true, () => false ) ) {
	console.error( `Something is already using port ${ port }. Set PORT (the store must be built with the same one).` );
	process.exit( 2 );
}

const server = spawn( 'php', [ '-d', 'memory_limit=512M', '-S', `127.0.0.1:${ port }`, '-t', site, join( here, 'router.php' ) ], { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore', detached: true } );

try {
	for ( let attempt = 0; attempt < 40; attempt++ ) {
		if ( await fetch( `${ base }/wp-login.php` ).then( ( r ) => r.ok, () => false ) ) {
			break;
		}
		await new Promise( ( done ) => setTimeout( done, 250 ) );
	}

	browser = await chromium.launch( { executablePath: process.env.CHROMIUM || undefined, args: [ '--no-sandbox', '--no-proxy-server' ] } );

	for ( const [ name, test ] of Object.entries( tests ) ) {
		if ( filter && ! name.includes( filter ) ) {
			continue;
		}

		console.log( `\n${ name }` );

		try {
			await test();
		} catch ( error ) {
			failures++;
			console.log( `  FAIL ${ String( error.message ).split( '\n' ).slice( 0, 4 ).join( '\n       ' ) }` );
		}

		await Promise.all( browser.contexts().map( ( context ) => context.close() ) );

		if ( /^(theme templates win|layout: themes)/.test( name ) ) {
			useTheme();
		}
	}
} finally {
	configure();
	await browser?.close();
	try {
		process.kill( -server.pid );
	} catch {
		// Already stopped.
	}
}

const problems = existsSync( debugLog )
	? readFileSync( debugLog, 'utf8' ).split( '\n' ).filter( ( line ) => /PHP (Fatal|Parse|Warning|Deprecated|Notice)/.test( line ) && /kanzoo|kcp/i.test( line ) )
	: [];
console.log( '\nPHP log' );
check( 'nothing from the plugin', [ ...new Set( problems.map( ( line ) => line.replace( /^\[.*?\] /, '' ).slice( 0, 260 ) ) ) ], [] );

console.log( `\n${ checks } checks, ${ failures } failures` );
process.exit( failures ? 1 : 0 );
