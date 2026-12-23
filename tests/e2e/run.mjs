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
import { createRequire } from 'node:module';
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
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
		php( `wc_update_product_stock( ${ scarce }, 0 );` );
		await page.goto( `${ base }/k-checkout/`, { waitUntil: 'networkidle' } );
		php( `wc_update_product_stock( ${ scarce }, 1 );` );
		const text = await page.evaluate( () => document.body.innerText );
		check( 'says which product', /Last One/.test( text ), true );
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

	async 'layout: custom CSS has the last word'() {
		configure( { design: { custom_css: '.kcp-page .kcp-button { background: rgb(1, 2, 3); }\n@media (min-width: 1px) { .kcp-section__title, h2.kcp-none { color: rgb(4, 5, 6) } }' } } );
		const page = await toCheckout();
		check( 'button and title', await page.evaluate( () => [ getComputedStyle( document.querySelector( '#place_order' ) ).backgroundColor, getComputedStyle( document.querySelector( '.kcp-section__title' ) ).color ] ), [ 'rgb(1, 2, 3)', 'rgb(4, 5, 6)' ] );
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

		for ( const [ status, expected ] of Object.entries( { pending: [ false, true ], cancelled: [ false, false ], processing: [ true, false ], 'on-hold': [ true, false ] } ) ) {
			await page.goto( urls[ status ], { waitUntil: 'networkidle' } );
			check( `${ status }: called confirmed, and can be paid`, await page.evaluate( () => [ /confirm/.test( document.querySelector( '.kcp-thankyou__head' ).innerText ), !! document.querySelector( '.order-actions-button.pay' ) ] ), expected );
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

	async 'cart: a quantity above the stock is explained'() {
		configure();
		php( `$p = wc_get_product( ${ scarce } ); $p->set_stock_quantity( 3 ); $p->set_stock_status( 'instock' ); $p->save();` );

		try {
			const page = await visitor();
			await page.goto( `${ base }/?add-to-cart=${ scarce }` );
			await page.goto( `${ base }/k-cart/` );
			await page.fill( '.kcp-cart input.qty', '50' );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.keyboard.press( 'Tab' ) ] );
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

					// "No orders yet" stands on the pale green of a message, the empty list of downloads on the summary.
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
			check( 'the thank you box on paper', await paper.evaluate( () => [ getComputedStyle( document.querySelector( '.kcp-thankyou__head' ) ).backgroundColor, getComputedStyle( document.querySelector( '.kcp-thankyou__title' ) ).color ] ), [ 'rgb(255, 255, 255)', 'rgb(11, 13, 17)' ] );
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

	async 'layout: with reversed columns the line stays between them'() {
		const measure = ( page ) => page.evaluate( () => {
			const box = ( selector ) => document.querySelector( selector ).getBoundingClientRect();
			const aside = document.querySelector( '.kcp-checkout__aside' );
			const line = getComputedStyle( aside, '::after' );
			const [ grid, main, summary ] = [ '.kcp-checkout__grid', '.kcp-checkout__main', '.kcp-summary' ].map( box );
			const side = summary.left < main.left ? 'left' : 'right';
			const at = aside.getBoundingClientRect().left + parseFloat( line.left );

			if ( 'none' === line.display || summary.top >= main.bottom || summary.bottom <= main.top ) {
				return { side: 'stacked', full: Math.abs( summary.width - grid.width ) < 1 };
			}

			return {
				side,
				between: 'left' === side ? at >= summary.right && at <= main.left : at >= main.right && at <= summary.left,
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
						check( `${ reversed ? 'reversed' : 'normal' }, ${ direction }, ${ width } pixels`, await measure( page ), 390 === width ? { side: 'stacked', full: true } : { side, between: true, outer: 0 } );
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

					for ( const [ page, most ] of [ [ wide, 1240 ], [ phone, 390 ] ] ) {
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
			await page.check( '[name="kcp_assign_now"]' );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'load' } ), page.click( 'form:has([value="kcp_save_pages"]) [type="submit"]' ) ] );
			check( 'the shop uses the Kanzoo pages', [ shop(), await see() ], [ ids, [ true, 1, false ] ] );

			wp( 'plugin', 'deactivate', 'kanzoo-commerce-pages' );
			check( 'switched off: the pages of WooCommerce', [ shop(), await see() ], [ made, [ false, 1, false ] ] );
			wp( 'plugin', 'activate', 'kanzoo-commerce-pages' );
			check( 'switched on: the Kanzoo pages', [ shop(), await see() ], [ ids, [ true, 1, false ] ] );
		} finally {
			php( "if ( ! class_exists( 'Kanzoo\\\\CommercePages\\\\Plugin' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; activate_plugin( 'kanzoo-commerce-pages/kanzoo-commerce-pages.php' ); }" );
			php( `foreach ( array( ${ made } ) as $id ) { wp_delete_post( $id, true ); } foreach ( array_combine( array( 'kcp_pages', 'kcp_pages_assigned', 'kcp_original_pages', 'kcp_activation_redirect', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ), json_decode( base64_decode( '${ kept }' ), true ) ) as $name => $value ) { false === $value ? delete_option( $name ) : update_option( $name, $value, str_starts_with( $name, 'kcp_' ) ? false : null ); }` );
		}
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
