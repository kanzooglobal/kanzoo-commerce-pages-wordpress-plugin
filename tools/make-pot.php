<?php
/**
 * Generates languages/kanzoo-commerce-pages.pot without WP-CLI.
 *
 * Parses every PHP file with the tokenizer — not a regular expression — so a translator
 * comment, a concatenated string or an apostrophe inside a translated sentence is handled
 * correctly. Only calls carrying this plugin's text domain are extracted; strings passed
 * through with WooCommerce's domain belong to WooCommerce and are deliberately skipped.
 *
 * Usage: php tools/make-pot.php
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

declare( strict_types = 1 );

$root   = dirname( __DIR__ );
$domain = 'kanzoo-commerce-pages';

/** function name => [ index of singular, index of plural or null, index of context or null, index of domain ] */
$functions = array(
	'__'             => array( 0, null, null, 1 ),
	'_e'             => array( 0, null, null, 1 ),
	'esc_html__'     => array( 0, null, null, 1 ),
	'esc_html_e'     => array( 0, null, null, 1 ),
	'esc_attr__'     => array( 0, null, null, 1 ),
	'esc_attr_e'     => array( 0, null, null, 1 ),
	'_x'             => array( 0, null, 1, 2 ),
	'esc_html_x'     => array( 0, null, 1, 2 ),
	'esc_attr_x'     => array( 0, null, 1, 2 ),
	'_n'             => array( 0, 1, null, 3 ),
	'_nx'            => array( 0, 1, 2, 4 ),
	'_n_noop'        => array( 0, 1, null, 2 ),
	'_nx_noop'       => array( 0, 1, 2, 3 ),
);

$skip_dirs = array( '/node_modules/', '/vendor/', '/dist/', '/.git/', '/tests/' );

$files = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );

foreach ( $it as $file ) {
	$path = str_replace( '\\', '/', $file->getPathname() );

	if ( 'php' !== strtolower( $file->getExtension() ) ) {
		continue;
	}

	foreach ( $skip_dirs as $skip ) {
		if ( str_contains( $path, $skip ) ) {
			continue 2;
		}
	}

	$files[] = $path;
}

sort( $files );

/** msgid key => [ 'context', 'singular', 'plural', 'comments' => [], 'refs' => [] ] */
$entries = array();

foreach ( $files as $path ) {
	$relative = ltrim( substr( $path, strlen( $root ) ), '/' );
	$tokens   = token_get_all( (string) file_get_contents( $path ) );
	$count    = count( $tokens );

	for ( $i = 0; $i < $count; $i++ ) {
		$token = $tokens[ $i ];

		if ( ! is_array( $token ) || T_STRING !== $token[0] || ! isset( $functions[ $token[1] ] ) ) {
			continue;
		}

		// A method call or a declaration is not a translation call.
		$before = kcp_pot_prev_significant( $tokens, $i );
		if ( is_array( $before ) && in_array( $before[0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION ), true ) ) {
			continue;
		}

		$args = kcp_pot_read_args( $tokens, $i, $count );
		if ( null === $args ) {
			continue;
		}

		list( $sing_i, $plur_i, $ctx_i, $dom_i ) = $functions[ $token[1] ];

		if ( ! isset( $args[ $dom_i ] ) || $domain !== $args[ $dom_i ] ) {
			continue;
		}
		if ( ! isset( $args[ $sing_i ] ) || '' === $args[ $sing_i ] ) {
			continue;
		}

		$context  = ( null !== $ctx_i && isset( $args[ $ctx_i ] ) ) ? $args[ $ctx_i ] : null;
		$plural   = ( null !== $plur_i && isset( $args[ $plur_i ] ) ) ? $args[ $plur_i ] : null;
		$key      = ( $context ?? '' ) . "\x04" . $args[ $sing_i ] . "\x04" . ( $plural ?? '' );

		if ( ! isset( $entries[ $key ] ) ) {
			$entries[ $key ] = array(
				'context'  => $context,
				'singular' => $args[ $sing_i ],
				'plural'   => $plural,
				'comments' => array(),
				'refs'     => array(),
			);
		}

		$entries[ $key ]['refs'][] = $relative . ':' . $token[2];

		$comment = kcp_pot_translator_comment( $tokens, $i );
		if ( null !== $comment && ! in_array( $comment, $entries[ $key ]['comments'], true ) ) {
			$entries[ $key ]['comments'][] = $comment;
		}
	}
}

/**
 * Returns the previous token that is not whitespace or a comment.
 */
function kcp_pot_prev_significant( array $tokens, int $i ) {
	for ( $j = $i - 1; $j >= 0; $j-- ) {
		if ( is_array( $tokens[ $j ] ) && in_array( $tokens[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		return $tokens[ $j ];
	}
	return null;
}

/**
 * Reads the literal string arguments of a call, or null when the call is not literal enough.
 *
 * Adjacent string concatenation is folded; anything else (a variable, a function call) yields
 * null for that argument, which is enough to reject the entry.
 */
function kcp_pot_read_args( array $tokens, int $i, int $count ): ?array {
	$open = null;

	for ( $j = $i + 1; $j < $count; $j++ ) {
		if ( is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
			continue;
		}
		$open = ( '(' === $tokens[ $j ] ) ? $j : null;
		break;
	}

	if ( null === $open ) {
		return null;
	}

	$args    = array();
	$index   = 0;
	$depth   = 0;
	$current = '';
	$literal = true;

	for ( $j = $open + 1; $j < $count; $j++ ) {
		$t = $tokens[ $j ];

		if ( '(' === $t || '[' === $t ) {
			++$depth;
			$literal = false;
			continue;
		}

		if ( ')' === $t || ']' === $t ) {
			if ( ')' === $t && 0 === $depth ) {
				if ( $literal && '' !== $current ) {
					$args[ $index ] = $current;
				}
				return $args;
			}
			--$depth;
			continue;
		}

		if ( ',' === $t && 0 === $depth ) {
			if ( $literal && '' !== $current ) {
				$args[ $index ] = $current;
			}
			++$index;
			$current = '';
			$literal = true;
			continue;
		}

		if ( is_array( $t ) ) {
			if ( in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			if ( T_CONSTANT_ENCAPSED_STRING === $t[0] ) {
				$current .= kcp_pot_unquote( $t[1] );
				continue;
			}
		}

		if ( '.' === $t ) {
			continue;
		}

		$literal = false;
	}

	return null;
}

/**
 * Converts a PHP string literal into its value.
 */
function kcp_pot_unquote( string $raw ): string {
	$quote = $raw[0];
	$body  = substr( $raw, 1, -1 );

	if ( "'" === $quote ) {
		return str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $body );
	}

	return stripcslashes( $body );
}

/**
 * Returns the translator comment immediately preceding a call, without its marker.
 */
function kcp_pot_translator_comment( array $tokens, int $i ): ?string {
	for ( $j = $i - 1; $j >= 0 && $j > $i - 12; $j-- ) {
		$t = $tokens[ $j ];

		if ( ! is_array( $t ) ) {
			continue;
		}

		if ( in_array( $t[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
			$text = trim( (string) preg_replace( '#^(/\*+|//|\#)|\*+/$#', '', $t[1] ) );
			$text = trim( (string) preg_replace( '#^\s*\*\s?#m', '', $text ) );

			if ( 0 === stripos( $text, 'translators:' ) ) {
				return trim( substr( $text, strlen( 'translators:' ) ) );
			}

			return null;
		}
	}

	return null;
}

/**
 * Escapes a string for a PO file.
 */
function kcp_pot_escape( string $value ): string {
	$value = str_replace( array( '\\', '"', "\t" ), array( '\\\\', '\\"', '\\t' ), $value );

	return str_replace( "\n", '\\n"' . "\n" . '"', $value );
}

uasort(
	$entries,
	static function ( array $a, array $b ): int {
		return strcmp( $a['refs'][0], $b['refs'][0] ) ?: strcmp( $a['singular'], $b['singular'] );
	}
);

$version = '1.3.0';

if ( preg_match( "/const VERSION\s*=\s*'([^']+)'/", (string) file_get_contents( $root . '/kanzoo-commerce-pages.php' ), $m ) ) {
	$version = $m[1];
}

$out  = "# Copyright (C) " . gmdate( 'Y' ) . " Kanzoo Global\n";
$out .= "# This file is distributed under the GPL-2.0-or-later license.\n";
$out .= "msgid \"\"\nmsgstr \"\"\n";
$out .= "\"Project-Id-Version: Kanzoo Commerce Pages {$version}\\n\"\n";
$out .= "\"Report-Msgid-Bugs-To: https://kanzoo.global/support\\n\"\n";
$out .= "\"Last-Translator: FULL NAME <EMAIL@ADDRESS>\\n\"\n";
$out .= "\"Language-Team: LANGUAGE <LL@li.org>\\n\"\n";
$out .= "\"MIME-Version: 1.0\\n\"\n";
$out .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
$out .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
$out .= "\"POT-Creation-Date: " . gmdate( 'Y-m-d\TH:i:sP' ) . "\\n\"\n";
$out .= "\"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n\"\n";
$out .= "\"Plural-Forms: nplurals=2; plural=(n != 1);\\n\"\n";
$out .= "\"X-Generator: kanzoo-makepot 1.1\\n\"\n";
$out .= "\"X-Domain: {$domain}\\n\"\n";

foreach ( $entries as $entry ) {
	$out .= "\n";

	foreach ( $entry['comments'] as $comment ) {
		$out .= '#. translators: ' . str_replace( "\n", ' ', $comment ) . "\n";
	}

	foreach ( array_unique( $entry['refs'] ) as $ref ) {
		$out .= '#: ' . $ref . "\n";
	}

	if ( null !== $entry['context'] ) {
		$out .= 'msgctxt "' . kcp_pot_escape( $entry['context'] ) . "\"\n";
	}

	$out .= 'msgid "' . kcp_pot_escape( $entry['singular'] ) . "\"\n";

	if ( null !== $entry['plural'] ) {
		$out .= 'msgid_plural "' . kcp_pot_escape( $entry['plural'] ) . "\"\n";
		$out .= "msgstr[0] \"\"\n";
		$out .= "msgstr[1] \"\"\n";
	} else {
		$out .= "msgstr \"\"\n";
	}
}

file_put_contents( $root . '/languages/' . $domain . '.pot', $out );

printf( "%d strings from %d files → languages/%s.pot\n", count( $entries ), count( $files ), $domain );
