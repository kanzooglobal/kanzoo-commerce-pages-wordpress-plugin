<?php
/**
 * Kanzoo Commerce Pages — smoke test.
 *
 * Loads the plugin against minimal WordPress and WooCommerce stubs and exercises every
 * code path that runs before a human can see a page: activation, class autoloading, the
 * settings schema, sanitising, CSS generation, admin screen rendering and shortcode
 * guards.
 *
 * It does not assert WooCommerce behaviour — it catches fatals, missing files and broken
 * wiring, the class of bug that makes a plugin impossible to activate.
 *
 * Usage:  php tests/smoke-test.php     (or: composer test)
 * Exit code 0 on success, 1 on any failure.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DevelopmentFunctions

declare( strict_types = 1 );

if ( 'cli' !== PHP_SAPI ) {
	exit( 'The smoke test must be run from the command line.' . PHP_EOL );
}

require __DIR__ . '/bootstrap/wordpress.php';
require __DIR__ . '/bootstrap/woocommerce.php';
require __DIR__ . '/bootstrap/admin.php';

$plugin_dir = dirname( __DIR__ );

$failures = 0;
$checks   = 0;

/**
 * Records the outcome of a check.
 *
 * @param bool   $passed  Whether the check passed.
 * @param string $label   What was checked.
 * @param string $detail  Extra context.
 * @return void
 */
function kcp_check( bool $passed, string $label, string $detail = '' ): void {
	global $failures, $checks;

	++$checks;

	if ( ! $passed ) {
		++$failures;
	}

	printf(
		"  [%s] %s%s\n",
		$passed ? ' ok ' : 'FAIL',
		$label,
		'' !== $detail ? ' — ' . $detail : ''
	);
}

/**
 * Runs a callable and reports whether it threw.
 *
 * @param string   $label    What is being run.
 * @param callable $callback Callback.
 * @return void
 */
function kcp_try( string $label, callable $callback ): void {
	try {
		$result = $callback();
		kcp_check( true, $label, is_string( $result ) ? $result : '' );
	} catch ( Throwable $e ) {
		kcp_check(
			false,
			$label,
			sprintf( '%s in %s:%d', $e->getMessage(), basename( $e->getFile() ), $e->getLine() )
		);
	}
}

echo "\nKanzoo Commerce Pages smoke test\n================================\n";

/* -------------------------------------------------------------------------
 * 1. Bootstrap
 * ---------------------------------------------------------------------- */

echo "\n1. Bootstrap\n";

kcp_try(
	'plugin file loads',
	static function () use ( $plugin_dir ): string {
		require $plugin_dir . '/kanzoo-commerce-pages.php';
		return 'version ' . KCP_VERSION;
	}
);

/* -------------------------------------------------------------------------
 * 2. Autoloading — the check that would have caught the 1.0.0 activation fatal
 * ---------------------------------------------------------------------- */

echo "\n2. Autoloading\n";

$declared = array();
$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_dir ) );

foreach ( $iterator as $file ) {
	$path = $file->getPathname();

	if ( ! str_ends_with( $path, '.php' ) ) {
		continue;
	}

	foreach ( array( '/dist/', '/node_modules/', '/vendor/', '/tests/' ) as $skip ) {
		if ( str_contains( $path, $skip ) ) {
			continue 2;
		}
	}

	$source = (string) file_get_contents( $path );

	if ( preg_match( '/^namespace\s+([^;]+);/m', $source, $namespace )
		&& preg_match( '/^(?:final\s+)?class\s+(\w+)/m', $source, $class ) ) {
		$declared[ trim( $namespace[1] ) . '\\' . $class[1] ] = $path;
	}
}

ksort( $declared );

foreach ( $declared as $class_name => $path ) {
	kcp_check(
		class_exists( $class_name ),
		'autoload ' . $class_name,
		class_exists( $class_name ) ? '' : 'expected ' . str_replace( $plugin_dir . '/', '', $path )
	);
}

/* -------------------------------------------------------------------------
 * 3. Activation and deactivation
 * ---------------------------------------------------------------------- */

echo "\n3. Activation lifecycle\n";

kcp_try(
	'Activator::activate()',
	static function (): string {
		Kanzoo\CommercePages\Activator::activate();
		return count( $GLOBALS['kcp_options'] ) . ' options written';
	}
);

kcp_check(
	is_array( get_option( 'kcp_settings' ) ),
	'settings option seeded'
);

kcp_check(
	is_array( get_option( 'kcp_original_pages' ) ),
	'original WooCommerce pages snapshotted'
);

/* -------------------------------------------------------------------------
 * 4. Settings schema
 * ---------------------------------------------------------------------- */

echo "\n4. Settings schema\n";

$schema = Kanzoo\CommercePages\Defaults::schema();
$fields = array_sum( array_map( 'count', $schema ) );

kcp_check( count( $schema ) === 7, 'seven settings groups', implode( ', ', array_keys( $schema ) ) );
kcp_check( $fields > 100, 'schema populated', $fields . ' fields' );

$schema_problems = array();

foreach ( $schema as $group => $group_fields ) {
	foreach ( $group_fields as $key => $field ) {
		if ( ! isset( $field['type'] ) || ! array_key_exists( 'default', $field ) || ! isset( $field['label'] ) ) {
			$schema_problems[] = $group . '.' . $key;
		}
		if ( 'select' === ( $field['type'] ?? '' ) && ! isset( $field['choices'][ $field['default'] ] ) ) {
			$schema_problems[] = $group . '.' . $key . ' (default not in choices)';
		}
	}
}

kcp_check( ! $schema_problems, 'every field declares type, default and label', implode( ', ', $schema_problems ) );

/* -------------------------------------------------------------------------
 * 5. Sanitising
 * ---------------------------------------------------------------------- */

echo "\n5. Sanitising\n";

$existing = Kanzoo\CommercePages\Settings::all();
$clean    = Kanzoo\CommercePages\Sanitizer::tree(
	array(
		'design'   => array(
			'color_primary'   => 'javascript:alert(1)',
			'container_width' => '999999',
			'font_size_base'  => '-40',
			'evil_unknown'    => 'dropped',
		),
		'checkout' => array(
			'layout'     => 'not-a-layout',
			'bg_opacity' => '5',
		),
	),
	$existing
);

kcp_check( '#1a1a1a' === $clean['design']['color_primary'], 'invalid colour falls back to default' );
kcp_check( 1800 === $clean['design']['container_width'], 'numeric value clamped to max', (string) $clean['design']['container_width'] );
kcp_check( 11.0 === (float) $clean['design']['font_size_base'], 'numeric value clamped to min' );
kcp_check( 'split' === $clean['checkout']['layout'], 'invalid select falls back to default' );
kcp_check( 1.0 === (float) $clean['checkout']['bg_opacity'], 'float clamped to max' );
kcp_check( ! array_key_exists( 'evil_unknown', $clean['design'] ), 'undeclared key discarded' );

// The restrictive pass only applies to users without unfiltered_html.
$GLOBALS['kcp_denied_caps'] = array( 'unfiltered_html' );

$css_payloads = array(
	'</style><script>alert(1)</script>'          => '<',
	'@import url("//evil.test/x.css");'          => '@import',
	'body{background:url(javascript:alert(1))}'  => 'javascript:',
	'x{width:expression(alert(1))}'              => 'expression(',
	'a{behavior:url(#default#time2)}'            => 'behavior:',
);

foreach ( $css_payloads as $payload => $forbidden ) {
	$result = Kanzoo\CommercePages\Sanitizer::css( $payload );
	kcp_check(
		false === stripos( $result, $forbidden ),
		'restricted custom CSS strips ' . $forbidden,
		$result
	);
}

kcp_check(
	str_contains( Kanzoo\CommercePages\Sanitizer::css( '.a > .b{color:red}' ), '>' ),
	'restricted custom CSS keeps the child combinator'
);

kcp_check(
	str_contains( Kanzoo\CommercePages\Sanitizer::css( '.k[data-x="1"]:not(.y)::after{content:"x"}' ), ':not(.y)::after' ),
	'restricted custom CSS keeps complex selectors'
);

$GLOBALS['kcp_denied_caps'] = array();

// An unfiltered_html user keeps their CSS verbatim, but can never close the style element.
$unfiltered = Kanzoo\CommercePages\Sanitizer::css( '</style ><b>x</b>.a > .b{color:red}' );

kcp_check( false === stripos( $unfiltered, '</style' ), 'unfiltered CSS still cannot close the style element', $unfiltered );
kcp_check( str_contains( $unfiltered, '.a > .b{color:red}' ), 'unfiltered CSS is otherwise preserved' );

/* -------------------------------------------------------------------------
 * 6. Generated CSS
 * ---------------------------------------------------------------------- */

echo "\n6. Generated CSS\n";

kcp_try(
	'CSS_Generator::build()',
	static function (): string {
		$css = Kanzoo\CommercePages\CSS_Generator::build();

		if ( ! str_contains( $css, '--kcp-color-primary' ) ) {
			throw new RuntimeException( 'custom properties missing' );
		}

		return strlen( $css ) . ' bytes, ' . substr_count( $css, '--kcp-' ) . ' properties';
	}
);

$css_vars = 0;
foreach ( $schema as $group => $group_fields ) {
	foreach ( $group_fields as $field ) {
		if ( ! empty( $field['css_var'] ) ) {
			++$css_vars;
		}
	}
}

$generated = Kanzoo\CommercePages\CSS_Generator::build();
$missing   = array();

foreach ( $schema as $group => $group_fields ) {
	foreach ( $group_fields as $key => $field ) {
		if ( ! empty( $field['css_var'] ) && ! str_contains( $generated, (string) $field['css_var'] . ':' ) ) {
			$missing[] = $group . '.' . $key;
		}
	}
}

kcp_check( ! $missing, 'every css_var in the schema is emitted', implode( ', ', $missing ) );

/*
 * The generated sheet must declare its tokens on the same selector the base stylesheet
 * uses. A `:root` block would lose to the `.kcp-page` fallbacks in kcp-frontend.css,
 * because `.kcp-page` is a closer ancestor, and every design setting would do nothing.
 */
$base_css = (string) file_get_contents( $plugin_dir . '/public/css/kcp-frontend.css' );

preg_match( '/^([^{]+)\{/m', ltrim( $generated ), $scope );
$generated_scope = isset( $scope[1] ) ? trim( $scope[1] ) : '';

kcp_check(
	Kanzoo\CommercePages\CSS_Generator::SCOPE === $generated_scope,
	'generated tokens are scoped to ' . Kanzoo\CommercePages\CSS_Generator::SCOPE,
	'got: ' . $generated_scope
);

kcp_check(
	str_contains( $base_css, Kanzoo\CommercePages\CSS_Generator::SCOPE . ' {' ),
	'the base stylesheet declares its fallbacks on the same selector'
);

/* -------------------------------------------------------------------------
 * 7. Import / export
 * ---------------------------------------------------------------------- */

echo "\n7. Settings import and export\n";

$round_trip = Kanzoo\CommercePages\Settings::import( (string) wp_json_encode( Kanzoo\CommercePages\Settings::export() ) );
kcp_check( true === $round_trip, 'export imports cleanly' );

kcp_check(
	is_wp_error( Kanzoo\CommercePages\Settings::import( '{"plugin":"something-else"}' ) ),
	'foreign settings file rejected'
);

kcp_check(
	is_wp_error( Kanzoo\CommercePages\Settings::import( 'not json at all' ) ),
	'malformed JSON rejected'
);

kcp_check(
	! isset( Kanzoo\CommercePages\Settings::export()['pages'] ),
	'export omits page ids'
);

/* -------------------------------------------------------------------------
 * 8. Templates
 * ---------------------------------------------------------------------- */

echo "\n8. Template resolution\n";

$missing_templates = array();

foreach ( Kanzoo\CommercePages\Template_Loader::map() as $context => $pairs ) {
	foreach ( $pairs as $woo => $ours ) {
		if ( '' === Kanzoo\CommercePages\Template_Loader::locate( $ours ) ) {
			$missing_templates[] = $context . ':' . $ours;
		}
	}
}

kcp_check( ! $missing_templates, 'every mapped WooCommerce template override exists', implode( ', ', $missing_templates ) );

$referenced = array();

foreach ( $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_dir ) ) as $file ) {
	$path = $file->getPathname();

	if ( ! str_ends_with( $path, '.php' ) || str_contains( $path, '/dist/' ) ) {
		continue;
	}

	// Only literal, non-concatenated names — a trailing slash means the call builds the
	// name at runtime (for example the preview views, which are checked separately).
	if ( preg_match_all( "/kcp_get_template(?:_html)?\(\s*'([^'.]+)'\s*[,)]/", (string) file_get_contents( $path ), $matches ) ) {
		foreach ( $matches[1] as $name ) {
			if ( ! str_ends_with( $name, '/' ) ) {
				$referenced[ $name ] = true;
			}
		}
	}
}

foreach ( array( 'checkout', 'cart', 'account', 'tracking' ) as $view ) {
	$referenced[ 'preview/' . $view ] = true;
}

$missing_parts = array();

foreach ( array_keys( $referenced ) as $name ) {
	if ( '' === Kanzoo\CommercePages\Template_Loader::locate( $name ) ) {
		$missing_parts[] = $name;
	}
}

kcp_check( ! $missing_parts, 'every referenced template part exists', implode( ', ', $missing_parts ) ?: count( $referenced ) . ' parts' );

kcp_check(
	'' === Kanzoo\CommercePages\Template_Loader::locate( '../../../wp-config' ),
	'template traversal blocked'
);

/* -------------------------------------------------------------------------
 * 9. Boot and admin rendering
 * ---------------------------------------------------------------------- */

echo "\n9. Boot and admin screens\n";

kcp_try(
	'Plugin::boot()',
	static function (): string {
		Kanzoo\CommercePages\Plugin::instance()->boot();
		return 'booted';
	}
);

$admin = Kanzoo\CommercePages\Plugin::instance()->get( 'admin' );

kcp_check( null !== $admin, 'admin service constructed' );

if ( null !== $admin ) {
	kcp_try(
		'Admin::register_settings()',
		static function () use ( $admin ): string {
			$admin->register_settings();
			return '';
		}
	);

	kcp_try(
		'Admin::register_menu()',
		static function () use ( $admin ): string {
			$admin->register_menu();
			return '';
		}
	);

	$renderer = new Kanzoo\CommercePages\Admin\Settings_Page();
	$view     = ( new ReflectionClass( $admin ) )->getMethod( 'view' );
	$view->setAccessible( true );

	$screens = array(
		'dashboard' => array(),
		'pages'     => array(),
		'presets'   => array(),
		'tools'     => array(),
		'status'    => array( 'report' => Kanzoo\CommercePages\System_Status::report() ),
		'settings'  => array(
			'group'    => 'design',
			'title'    => 'Design',
			'renderer' => $renderer,
		),
	);

	foreach ( $screens as $name => $args ) {
		kcp_try(
			'render admin screen: ' . $name,
			static function () use ( $view, $admin, $name, $args ): string {
				ob_start();
				try {
					$view->invoke( $admin, $name, $args );
				} finally {
					$html = (string) ob_get_clean();
				}
				return strlen( $html ) . ' bytes';
			}
		);
	}

	// Every settings group must be reachable from the admin menu. A group with no screen
	// is a set of options that saves and can never be changed.
	$screens_prop = ( new ReflectionClass( $admin ) )->getProperty( 'screens' );
	$screens_prop->setAccessible( true );
	$registered = array_keys( (array) $screens_prop->getValue( $admin ) );
	$orphaned   = array_diff( array_keys( $schema ), array_merge( $registered, array( 'advanced' ) ) );

	kcp_check(
		empty( $orphaned ),
		'every settings group has an admin screen',
		$orphaned ? 'unreachable: ' . implode( ', ', $orphaned ) : implode( ', ', $registered )
	);

	foreach ( array_keys( Kanzoo\CommercePages\Admin\Settings_Layout::screens() ) as $group ) {
		kcp_try(
			'render settings screen: ' . $group,
			static function () use ( $renderer, $group ): string {
				ob_start();
				try {
					$renderer->render_screen( $group );
				} finally {
					$html = (string) ob_get_clean();
				}
				return strlen( $html ) . ' bytes';
			}
		);
	}

	kcp_try(
		'render setup wizard',
		static function (): string {
			ob_start();
			try {
				( new Kanzoo\CommercePages\Admin\Wizard() )->render();
			} finally {
				$html = (string) ob_get_clean();
			}
			return strlen( $html ) . ' bytes';
		}
	);
}

/* -------------------------------------------------------------------------
 * 10. Preview templates
 * ---------------------------------------------------------------------- */

echo "\n10. Preview templates\n";

foreach ( array( 'checkout', 'cart', 'account', 'tracking' ) as $view_name ) {
	kcp_try(
		'render preview: ' . $view_name,
		static function () use ( $view_name ): string {
			ob_start();
			try {
				kcp_get_template( 'preview/' . $view_name );
			} finally {
				$html = (string) ob_get_clean();
			}

			if ( ! str_contains( $html, 'kcp-' ) ) {
				throw new RuntimeException( 'no Kanzoo markup produced' );
			}

			return strlen( $html ) . ' bytes';
		}
	);
}

/* -------------------------------------------------------------------------
 * 11. Shortcodes
 * ---------------------------------------------------------------------- */

echo "\n11. Shortcodes\n";

$expected_shortcodes = array( 'kanzoo_checkout', 'kanzoo_cart', 'kanzoo_my_account', 'kanzoo_order_tracking', 'kanzoo_mini_cart' );

foreach ( $expected_shortcodes as $tag ) {
	kcp_check( isset( $GLOBALS['kcp_shortcodes'][ $tag ] ), 'shortcode registered: [' . $tag . ']' );
}

$shortcodes = Kanzoo\CommercePages\Plugin::instance()->get( 'shortcodes' );

if ( null !== $shortcodes ) {
	foreach ( array( 'cart', 'my_account', 'order_tracking' ) as $method ) {
		kcp_try(
			'shortcode renders: ' . $method,
			static function () use ( $shortcodes, $method ): string {
				return strlen( (string) $shortcodes->$method( array() ) ) . ' bytes';
			}
		);
	}

	kcp_try(
		'hostile shortcode attributes are rejected safely',
		static function () use ( $shortcodes ): string {
			$html = (string) $shortcodes->cart(
				array(
					'layout'      => '<script>alert(1)</script>',
					'show_coupon' => 'maybe',
				)
			);

			if ( str_contains( $html, '<script>' ) ) {
				throw new RuntimeException( 'attribute reached the output' );
			}

			return 'sanitised';
		}
	);

	$first  = (string) $shortcodes->checkout( array() );
	$second = (string) $shortcodes->checkout( array() );

	kcp_check(
		$first !== $second || '' === $second,
		'second [kanzoo_checkout] on a page is suppressed'
	);
}

/* -------------------------------------------------------------------------
 * 12. Deactivation
 * ---------------------------------------------------------------------- */

echo "\n12. Deactivation\n";

kcp_try(
	'Deactivator::deactivate()',
	static function (): string {
		Kanzoo\CommercePages\Deactivator::deactivate();
		return '';
	}
);

/* -------------------------------------------------------------------------
 * Result
 * ---------------------------------------------------------------------- */

printf(
	"\n================================\n%d checks, %d failure%s\n\n",
	$checks,
	$failures,
	1 === $failures ? '' : 's'
);

exit( $failures > 0 ? 1 : 0 );
