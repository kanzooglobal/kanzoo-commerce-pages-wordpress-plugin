<?php
/**
 * Router for PHP's built-in server, so pretty permalinks and wp-admin both work.
 *
 * @package Kanzoo\CommercePages
 */

// phpcs:disable

$root = $_SERVER['DOCUMENT_ROOT'];
$path = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );

if ( '/' !== $path && is_file( $root . $path ) ) {
	return false;
}

if ( '/' !== $path && is_file( $root . rtrim( $path, '/' ) . '/index.php' ) ) {
	$_SERVER['SCRIPT_NAME'] = rtrim( $path, '/' ) . '/index.php';
	chdir( $root . $path );
	require $root . rtrim( $path, '/' ) . '/index.php';
	return true;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
require $root . '/index.php';
