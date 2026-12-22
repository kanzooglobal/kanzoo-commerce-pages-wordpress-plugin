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

const lastOrder = () => JSON.parse( php( `
	$o = wc_get_orders( array( 'limit' => 1, 'orderby' => 'ID', 'order' => 'DESC' ) );
	$o = $o ? $o[0] : null;
	echo wp_json_encode( $o ? array( 'id' => $o->get_id(), 'total' => (float) $o->get_total(), 'shipping' => (float) $o->get_shipping_total(), 'tax' => (float) $o->get_total_tax(), 'billing' => $o->get_billing_country() . '/' . $o->get_billing_state(), 'delivery' => $o->get_shipping_country() . '/' . $o->get_shipping_state(), 'customer' => $o->get_customer_id() ) : array( 'id' => 0 ) );` ) );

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
		await page.click( '.woocommerce-Address-copy a' );
		await page.waitForLoadState( 'networkidle' );
		check( 'copy address link works', await page.evaluate( () => ( document.body.innerText.match( /402 Sapphire Heights/g ) || [] ).length ), 2 );
	},

	async 'settings screens confirm a save, once'() {
		configure();
		const page = await visitor();
		await page.goto( `${ base }/wp-login.php` );
		await page.fill( '#user_login', 'admin' );
		await page.fill( '#user_pass', 'admin' );
		await page.click( '#wp-submit' );
		await page.waitForURL( /wp-admin/ );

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

		if ( name.startsWith( 'theme templates win' ) ) {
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
