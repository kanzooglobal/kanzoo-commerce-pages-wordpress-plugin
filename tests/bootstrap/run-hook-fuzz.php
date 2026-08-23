<?php
/**
 * Fires every hook callback the plugin registers with hostile argument types.
 *
 * WordPress hooks are duck typed: any theme or plugin can fire a filter with whatever it
 * happens to hold. `wc_get_template_part( 'content', get_post_type() )` passes false when
 * the post type cannot be resolved; a null arrives just as easily. A strictly typed
 * callback turns that into an uncaught TypeError, which is a white screen.
 *
 * Run in an isolated process by tests/frontend-test.php.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

function is_admin() { return false; }

$GLOBALS['kcp_request']  = array( 'is_shop' => true, 'is_woocommerce' => true, 'in_the_loop' => true, 'is_main_query' => true );
$GLOBALS['kcp_scenario'] = array(
	'cart_needs_shipping'   => true,
	'shipping_enabled'      => true,
	'shipping_method_count' => 1,
	'ship_to_destination'   => 'billing',
	'billing_mode'          => 'same_default',
);

require __DIR__ . '/checkout-chain.php';
require dirname( __DIR__, 2 ) . '/kanzoo-commerce-pages.php';

foreach ( ( $GLOBALS['kcp_hooks']['plugins_loaded'] ?? array() ) as $callbacks ) {
	foreach ( $callbacks as $callback ) {
		$callback();
	}
}

/** The values a third party can realistically hand a hook. */
$hostile = array( null, false, true, 0, '', array(), '0', 1.5 );

$failures = array();
$fired    = 0;

foreach ( $GLOBALS['kcp_hooks'] as $hook => $by_priority ) {
	// Lifecycle hooks take no arguments and have side effects; they are covered elsewhere.
	if ( in_array( $hook, array( 'plugins_loaded', 'init', 'wp_loaded', 'admin_menu', 'admin_init', 'wp', 'template_redirect' ), true ) ) {
		continue;
	}

	foreach ( $by_priority as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			if ( ! is_array( $callback ) || ! is_object( $callback[0] ) ) {
				continue;
			}

			$method = new ReflectionMethod( $callback[0], $callback[1] );
			$count  = $method->getNumberOfParameters();

			if ( 0 === $count ) {
				continue;
			}

			$name = get_class( $callback[0] ) . '::' . $callback[1];

			foreach ( $hostile as $value ) {
				// Every parameter gets the hostile value, then only the first, and so on.
				$arg_sets = array( array_fill( 0, $count, $value ) );

				for ( $i = 0; $i < $count; $i++ ) {
					$args      = array_fill( 0, $count, '' );
					$args[ $i ] = $value;
					$arg_sets[] = $args;
				}

				foreach ( $arg_sets as $args ) {
					++$fired;

					try {
						@call_user_func_array( $callback, $args );
					} catch ( \TypeError $e ) {
						$failures[ $name ] = $e->getMessage();
					} catch ( \Throwable $e ) {
						// Anything else is the stub environment, not a type contract.
						continue;
					}
				}
			}
		}
	}
}

echo wp_json_encode(
	array(
		'fired'    => $fired,
		'failures' => $failures,
	)
);
