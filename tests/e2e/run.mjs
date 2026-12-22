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
const defaults = JSON.parse( wp( 'option', 'get', 'kcp_settings', '--format=json' ) );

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
		old[ name ] = php( `echo get_option( '${ name }' );` );
		wp( 'option', 'update', name, value );
	}

	try {
		await callback();
	} finally {
		for ( const [ name, value ] of Object.entries( old ) ) {
			wp( 'option', 'update', name, value );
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
		await page.waitForFunction( () => ! document.querySelector( '.kcp-mini-cart__item' ), null, { timeout: 8000 } ).catch( () => {} );
		check( 'removing a line updates it', await page.evaluate( () => [ document.querySelectorAll( '.kcp-mini-cart__item' ).length, document.querySelectorAll( '.kcp-mini-cart__empty' ).length, location.pathname ] ), [ 0, 1, '/k-mini/' ] );
	},

	async 'cart problems are explained at checkout'() {
		configure();
		const page = await visitor();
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
			check( 'form switched off: a link to the account page', await page.locator( '.kcp-page a.kcp-button' ).getAttribute( 'href' ), `${ base }/k-myaccount/` );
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
