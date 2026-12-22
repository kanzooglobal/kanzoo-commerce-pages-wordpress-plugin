<?php
/**
 * Guard against lasting changes for the real page preview.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Preview;

defined( 'ABSPATH' ) || exit;

/**
 * Refuses database writes, scheduled tasks and outgoing data while a preview page is built.
 *
 * The preview puts sample products in the cart, and other plugins react to a cart: they
 * record abandoned carts, "last active" times or statistics, schedule a reminder, or report
 * a started checkout to an advertising service. This guard is what stops the sample cart from
 * ending up there, whatever plugins the shop runs.
 *
 * It starts at `wp`, after `init` and `wp_loaded`, because that is where plugins run their
 * upgrade routines. Refusing half of an upgrade would damage the shop.
 */
final class Read_Only {

	/**
	 * Whether the guard is on.
	 *
	 * @var bool
	 */
	private static bool $started = false;

	/**
	 * Whether the guard is on only while WooCommerce loads the cart.
	 *
	 * @var bool
	 */
	private static bool $for_cart = false;

	/**
	 * Filters that decide whether a scheduled task may be added, moved or removed.
	 */
	private const SCHEDULING = array( 'pre_schedule_event', 'pre_reschedule_event', 'pre_unschedule_event', 'pre_clear_scheduled_hook', 'pre_unschedule_hook' );

	/**
	 * The same for Action Scheduler, which many WooCommerce plugins use.
	 */
	private const QUEUEING = array( 'pre_as_enqueue_async_action', 'pre_as_schedule_single_action', 'pre_as_schedule_recurring_action', 'pre_as_schedule_cron_action' );

	/**
	 * Whether a plugin has tried to cancel its Action Scheduler tasks.
	 *
	 * @var bool
	 */
	private static bool $cancelling = false;

	/**
	 * Tables that may still be written to, without a leading backtick.
	 *
	 * @var array<int,string>
	 */
	private static array $writable = array();

	/**
	 * Starts refusing writes for the rest of the request.
	 *
	 * @return void
	 */
	public static function start(): void {
		self::$for_cart = false;

		if ( self::$started ) {
			return;
		}

		self::$started = true;

		global $wpdb;

		/**
		 * Filters the tables a preview page may write to.
		 *
		 * Options hold transients. Post meta holds the stylesheets page builders generate
		 * the first time a page is viewed; without it the page would appear unstyled.
		 *
		 * @since 1.4.0
		 *
		 * @param array<int,string> $tables Full table names.
		 */
		$tables = (array) apply_filters( 'kcp_preview_writable_tables', array( $wpdb->options, $wpdb->postmeta, (string) $wpdb->sitemeta ) );

		self::$writable = array_values( array_filter( array_map( 'strval', $tables ) ) );

		add_filter( 'query', array( self::class, 'filter_query' ), PHP_INT_MAX );
		add_filter( 'pre_http_request', array( self::class, 'refuse_sending' ), PHP_INT_MAX, 3 );

		foreach ( self::SCHEDULING as $hook ) {
			add_filter( $hook, '__return_false', PHP_INT_MAX );
		}

		foreach ( self::QUEUEING as $hook ) {
			add_filter( $hook, '__return_zero', PHP_INT_MAX );
		}

		add_action( 'action_scheduler_bulk_cancel_actions', array( self::class, 'note_cancelling' ) );
	}

	/**
	 * Refuses writes until the cart has been loaded, unless the guard is on already.
	 *
	 * @return void
	 */
	public static function start_for_cart(): void {
		if ( ! self::$started ) {
			self::start();
			self::$for_cart = true;
		}
	}

	/**
	 * Allows writes again after the cart has been loaded, see the class description.
	 *
	 * @return void
	 */
	public static function end_for_cart(): void {
		if ( ! self::$for_cart ) {
			return;
		}

		self::$for_cart = false;
		self::$started  = false;

		remove_filter( 'query', array( self::class, 'filter_query' ), PHP_INT_MAX );
		remove_filter( 'pre_http_request', array( self::class, 'refuse_sending' ), PHP_INT_MAX );

		foreach ( self::SCHEDULING as $hook ) {
			remove_filter( $hook, '__return_false', PHP_INT_MAX );
		}

		foreach ( self::QUEUEING as $hook ) {
			remove_filter( $hook, '__return_zero', PHP_INT_MAX );
		}

		remove_action( 'action_scheduler_bulk_cancel_actions', array( self::class, 'note_cancelling' ) );
		self::$cancelling = false;
	}

	/**
	 * Stops the server from sending data to other services. Reading stays possible.
	 *
	 * The checkout is built for a visitor, so plugins that leave staff out of their statistics
	 * do not recognise the shop manager and would report the sample cart as a real one.
	 *
	 * @param mixed  $answer Answer, or false to send the request.
	 * @param mixed  $args   Request arguments.
	 * @param string $url    Address.
	 * @return mixed
	 */
	public static function refuse_sending( $answer, $args = array(), $url = '' ) {
		$method = is_array( $args ) ? strtoupper( (string) ( $args['method'] ?? 'GET' ) ) : 'GET';

		// WordPress wakes its own task runner this way. Those tasks are the shop's, not the preview's.
		if ( in_array( $method, array( 'GET', 'HEAD' ), true ) || str_starts_with( (string) $url, site_url( 'wp-cron.php' ) ) ) {
			return $answer;
		}

		return new \WP_Error( 'kcp_preview', 'Not sent from a preview.' );
	}

	/**
	 * Remembers that a plugin is cancelling tasks.
	 *
	 * Action Scheduler repeats "find tasks, cancel them" until it finds none. As nothing is
	 * cancelled here, it would go on for ever, so from now on it finds none.
	 *
	 * @return void
	 */
	public static function note_cancelling(): void {
		self::$cancelling = true;
	}

	/**
	 * Empties a query that would change data. WordPress then skips it without an error.
	 *
	 * @param string $query SQL.
	 * @return string
	 */
	public static function filter_query( $query ) {
		if ( ! is_string( $query ) ) {
			return $query;
		}

		if ( self::$cancelling && preg_match( '/^\s*SELECT\b[^;]*?\bFROM\s+`?([\w$-]+actionscheduler_actions)\b/i', $query, $match ) ) {
			// Not an empty query: WordPress would answer that with the previous result.
			return "SELECT action_id FROM {$match[1]} WHERE 1 = 0";
		}

		return self::is_refused( $query ) ? '' : $query;
	}

	/**
	 * Whether a query writes to a table the preview must leave alone.
	 *
	 * @param string $query SQL.
	 * @return bool
	 */
	private static function is_refused( string $query ): bool {
		$sql = (string) preg_replace( '#^(?:\s+|/\*.*?\*/|\()+#s', '', $query );

		if ( ! preg_match( '/^(?:INSERT|REPLACE|UPDATE|DELETE|TRUNCATE)\b/i', $sql ) ) {
			return false;
		}

		$target = '/^(?:(?:INSERT|REPLACE)(?:\s+(?:LOW_PRIORITY|HIGH_PRIORITY|DELAYED|IGNORE))*(?:\s+INTO)?|UPDATE(?:\s+(?:LOW_PRIORITY|IGNORE))*|DELETE\b[^`\'"]*?\bFROM|TRUNCATE(?:\s+TABLE)?)\s+(?:`?[\w$-]+`?\.)?`?([\w$-]+)`?/i';

		if ( ! preg_match( $target, $sql, $match ) || ! in_array( $match[1], self::$writable, true ) ) {
			return true;
		}

		global $wpdb;

		// Stock and sales counts are post meta too.
		return $wpdb->postmeta === $match[1] && (bool) preg_match( '/[\'"](?:_stock|_stock_status|total_sales)[\'"]/', $sql );
	}
}
