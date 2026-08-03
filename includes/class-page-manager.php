<?php
/**
 * Page creation, assignment and restoration.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages;

defined( 'ABSPATH' ) || exit;

/**
 * Owns everything related to the WordPress pages that host the Kanzoo interfaces.
 *
 * Pages are never deleted by this class. Replacement only ever swaps the WooCommerce
 * page id options, and the previous values are snapshotted first.
 */
final class Page_Manager {

	/**
	 * Marker meta key written onto plugin created pages.
	 */
	public const META_KEY = '_kcp_page';

	/**
	 * Contexts handled by the plugin.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function contexts(): array {
		return array(
			'cart'      => array(
				'label'     => __( 'Cart', 'kanzoo-commerce-pages' ),
				'shortcode' => 'kanzoo_cart',
				'slug'      => 'cart',
				'wc_option' => 'woocommerce_cart_page_id',
			),
			'checkout'  => array(
				'label'     => __( 'Checkout', 'kanzoo-commerce-pages' ),
				'shortcode' => 'kanzoo_checkout',
				'slug'      => 'checkout',
				'wc_option' => 'woocommerce_checkout_page_id',
			),
			'myaccount' => array(
				'label'     => __( 'My Account', 'kanzoo-commerce-pages' ),
				'shortcode' => 'kanzoo_my_account',
				'slug'      => 'my-account',
				'wc_option' => 'woocommerce_myaccount_page_id',
			),
			'tracking'  => array(
				'label'     => __( 'Track Order', 'kanzoo-commerce-pages' ),
				'shortcode' => 'kanzoo_order_tracking',
				'slug'      => 'track-order',
				'wc_option' => '',
			),
		);
	}

	/**
	 * Returns the stored Kanzoo page ids.
	 *
	 * @return array<string,int>
	 */
	public static function pages(): array {
		$stored = get_option( Settings::OPTION_PAGES, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$pages = array();
		foreach ( array_keys( self::contexts() ) as $context ) {
			$pages[ $context ] = isset( $stored[ $context ] ) ? absint( $stored[ $context ] ) : 0;
		}

		return $pages;
	}

	/**
	 * Returns a single Kanzoo page id.
	 *
	 * @param string $context Context key.
	 * @return int
	 */
	public static function page_id( string $context ): int {
		return self::pages()[ $context ] ?? 0;
	}

	/**
	 * Stores the Kanzoo page ids.
	 *
	 * @param array<string,int> $pages Context => page id.
	 * @return void
	 */
	public static function set_pages( array $pages ): void {
		$clean = array();
		foreach ( array_keys( self::contexts() ) as $context ) {
			$id = absint( $pages[ $context ] ?? 0 );
			$clean[ $context ] = ( $id > 0 && 'page' === get_post_type( $id ) ) ? $id : 0;
		}

		update_option( Settings::OPTION_PAGES, $clean, false );
	}

	/**
	 * Returns the page replacement mode.
	 *
	 * @return string assign|content
	 */
	public static function mode(): string {
		$mode = get_option( Settings::OPTION_MODE, 'assign' );

		return in_array( $mode, array( 'assign', 'content' ), true ) ? $mode : 'assign';
	}

	/**
	 * Sets the page replacement mode.
	 *
	 * @param string $mode assign|content.
	 * @return void
	 */
	public static function set_mode( string $mode ): void {
		update_option( Settings::OPTION_MODE, in_array( $mode, array( 'assign', 'content' ), true ) ? $mode : 'assign', false );
	}

	/**
	 * Finds an existing plugin created page for a context.
	 *
	 * @param string $context Context key.
	 * @return int Page id or 0.
	 */
	public static function find_existing( string $context ): int {
		$stored = self::page_id( $context );
		if ( $stored > 0 && self::page_exists( $stored ) ) {
			return $stored;
		}

		$found = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts'      => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_key'         => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $context, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		return $found ? absint( $found[0] ) : 0;
	}

	/**
	 * Whether a page id points at a usable page.
	 *
	 * @param int $page_id Page id.
	 * @return bool
	 */
	public static function page_exists( int $page_id ): bool {
		if ( $page_id < 1 ) {
			return false;
		}

		$post = get_post( $page_id );

		return $post instanceof \WP_Post && 'page' === $post->post_type && 'trash' !== $post->post_status;
	}

	/**
	 * Creates the page for a context if it does not exist yet.
	 *
	 * @param string      $context Context key.
	 * @param string|null $title   Optional page title.
	 * @return int|\WP_Error Page id.
	 */
	public static function create_page( string $context, ?string $title = null ): int|\WP_Error {
		$contexts = self::contexts();
		if ( ! isset( $contexts[ $context ] ) ) {
			return new \WP_Error( 'kcp_unknown_context', __( 'Unknown page type.', 'kanzoo-commerce-pages' ) );
		}

		$existing = self::find_existing( $context );
		if ( $existing > 0 ) {
			self::ensure_shortcode( $existing, $context );
			return $existing;
		}

		$config  = $contexts[ $context ];
		$title   = $title ? sanitize_text_field( $title ) : $config['label'];
		$slug    = self::unique_slug( $config['slug'] );
		$content = self::shortcode_block( $context );

		$page_id = wp_insert_post(
			array(
				'post_title'     => $title,
				'post_name'      => $slug,
				'post_content'   => $content,
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'post_author'    => get_current_user_id() ?: 1,
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			return $page_id;
		}

		update_post_meta( $page_id, self::META_KEY, $context );

		$pages             = self::pages();
		$pages[ $context ] = (int) $page_id;
		self::set_pages( $pages );

		/**
		 * Fires after a Kanzoo page has been created.
		 *
		 * @since 1.0.0
		 *
		 * @param int    $page_id Page id.
		 * @param string $context Context key.
		 */
		do_action( 'kcp_page_created', (int) $page_id, $context );

		return (int) $page_id;
	}

	/**
	 * Marks an existing page as the Kanzoo page for a context and injects the shortcode.
	 *
	 * @param string $context Context key.
	 * @param int    $page_id Page id.
	 * @return int|\WP_Error
	 */
	public static function adopt_page( string $context, int $page_id ): int|\WP_Error {
		if ( ! isset( self::contexts()[ $context ] ) ) {
			return new \WP_Error( 'kcp_unknown_context', __( 'Unknown page type.', 'kanzoo-commerce-pages' ) );
		}

		if ( ! self::page_exists( $page_id ) ) {
			return new \WP_Error( 'kcp_missing_page', __( 'The selected page could not be found.', 'kanzoo-commerce-pages' ) );
		}

		update_post_meta( $page_id, self::META_KEY, $context );
		self::ensure_shortcode( $page_id, $context );

		$pages             = self::pages();
		$pages[ $context ] = $page_id;
		self::set_pages( $pages );

		return $page_id;
	}

	/**
	 * Ensures the page content contains the context shortcode.
	 *
	 * @param int    $page_id Page id.
	 * @param string $context Context key.
	 * @return bool True when the content was changed.
	 */
	public static function ensure_shortcode( int $page_id, string $context ): bool {
		$post = get_post( $page_id );
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		$shortcode = self::contexts()[ $context ]['shortcode'] ?? '';
		if ( '' === $shortcode || has_shortcode( $post->post_content, $shortcode ) ) {
			return false;
		}

		$content = trim( $post->post_content );
		$content = '' === $content
			? self::shortcode_block( $context )
			: $content . "\n\n" . self::shortcode_block( $context );

		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => $content,
			)
		);

		return true;
	}

	/**
	 * Builds the block wrapped shortcode content for a context.
	 *
	 * @param string $context Context key.
	 * @return string
	 */
	public static function shortcode_block( string $context ): string {
		$shortcode = self::contexts()[ $context ]['shortcode'] ?? '';

		if ( '' === $shortcode ) {
			return '';
		}

		return "<!-- wp:shortcode -->\n[{$shortcode}]\n<!-- /wp:shortcode -->";
	}

	/**
	 * Generates a slug that does not collide with an existing page.
	 *
	 * @param string $slug Desired slug.
	 * @return string
	 */
	private static function unique_slug( string $slug ): string {
		$slug     = sanitize_title( $slug );
		$existing = get_page_by_path( $slug );

		if ( ! $existing instanceof \WP_Post ) {
			return $slug;
		}

		$index = 2;
		while ( get_page_by_path( $slug . '-' . $index ) instanceof \WP_Post && $index < 30 ) {
			++$index;
		}

		return $slug . '-' . $index;
	}

	/**
	 * Snapshots the WooCommerce page assignments before the plugin replaces them.
	 *
	 * @return void
	 */
	public static function snapshot_original_pages(): void {
		if ( get_option( Settings::OPTION_ORIGINAL, false ) ) {
			return;
		}

		$snapshot = array();
		foreach ( self::contexts() as $context => $config ) {
			if ( '' === $config['wc_option'] ) {
				continue;
			}
			$snapshot[ $context ] = absint( get_option( $config['wc_option'], 0 ) );
		}

		$snapshot['_captured'] = gmdate( 'c' );

		update_option( Settings::OPTION_ORIGINAL, $snapshot, false );
	}

	/**
	 * Returns the snapshot of the original WooCommerce page assignments.
	 *
	 * @return array<string,mixed>
	 */
	public static function original_pages(): array {
		$stored = get_option( Settings::OPTION_ORIGINAL, array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Points WooCommerce at the Kanzoo pages.
	 *
	 * @return array<string,string> Human readable results keyed by context.
	 */
	public static function assign_to_woocommerce(): array {
		self::snapshot_original_pages();

		$results = array();
		$pages   = self::pages();

		foreach ( self::contexts() as $context => $config ) {
			if ( '' === $config['wc_option'] ) {
				continue;
			}

			$page_id = $pages[ $context ] ?? 0;
			if ( $page_id < 1 || ! self::page_exists( $page_id ) ) {
				$results[ $context ] = __( 'Skipped — no Kanzoo page exists yet.', 'kanzoo-commerce-pages' );
				continue;
			}

			update_option( $config['wc_option'], $page_id );
			$results[ $context ] = __( 'Assigned.', 'kanzoo-commerce-pages' );
		}

		update_option( 'kcp_pages_assigned', 'yes', false );
		self::schedule_rewrite_flush();

		/**
		 * Fires after WooCommerce page assignments have been replaced.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string,string> $results Result messages keyed by context.
		 */
		do_action( 'kcp_pages_assigned', $results );

		return $results;
	}

	/**
	 * Restores the original WooCommerce page assignments.
	 *
	 * @return bool True when a snapshot existed and was restored.
	 */
	public static function restore_original_pages(): bool {
		$snapshot = self::original_pages();

		if ( ! $snapshot ) {
			return false;
		}

		foreach ( self::contexts() as $context => $config ) {
			if ( '' === $config['wc_option'] || ! isset( $snapshot[ $context ] ) ) {
				continue;
			}

			$original = absint( $snapshot[ $context ] );
			if ( $original > 0 ) {
				update_option( $config['wc_option'], $original );
			} else {
				delete_option( $config['wc_option'] );
			}
		}

		update_option( 'kcp_pages_assigned', 'no', false );
		self::schedule_rewrite_flush();

		/**
		 * Fires after the original WooCommerce pages have been restored.
		 *
		 * @since 1.0.0
		 */
		do_action( 'kcp_pages_restored' );

		return true;
	}

	/**
	 * Whether WooCommerce currently points at the Kanzoo pages.
	 *
	 * @return bool
	 */
	public static function is_assigned(): bool {
		$pages = self::pages();

		foreach ( self::contexts() as $context => $config ) {
			if ( '' === $config['wc_option'] ) {
				continue;
			}
			$assigned = absint( get_option( $config['wc_option'], 0 ) );
			if ( $assigned > 0 && $assigned === ( $pages[ $context ] ?? 0 ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Recreates any missing plugin page.
	 *
	 * @return array<string,int|string>
	 */
	public static function regenerate_missing(): array {
		$results = array();

		foreach ( array_keys( self::contexts() ) as $context ) {
			$page_id = self::page_id( $context );

			if ( $page_id > 0 && self::page_exists( $page_id ) ) {
				$changed             = self::ensure_shortcode( $page_id, $context );
				$results[ $context ] = $changed
					? __( 'Shortcode restored.', 'kanzoo-commerce-pages' )
					: __( 'Already present.', 'kanzoo-commerce-pages' );
				continue;
			}

			$created = self::create_page( $context );
			$results[ $context ] = is_wp_error( $created )
				? $created->get_error_message()
				: __( 'Recreated.', 'kanzoo-commerce-pages' );
		}

		if ( self::is_assigned() ) {
			self::assign_to_woocommerce();
		}

		return $results;
	}

	/**
	 * Detects whether a page uses the WooCommerce Cart or Checkout blocks.
	 *
	 * @param int $page_id Page id.
	 * @return string Empty string, or the detected block name.
	 */
	public static function detect_block( int $page_id ): string {
		if ( ! self::page_exists( $page_id ) || ! function_exists( 'has_block' ) ) {
			return '';
		}

		$post = get_post( $page_id );
		if ( ! $post instanceof \WP_Post ) {
			return '';
		}

		foreach ( array( 'woocommerce/cart', 'woocommerce/checkout', 'woocommerce/mini-cart' ) as $block ) {
			if ( has_block( $block, $post ) ) {
				return $block;
			}
		}

		return '';
	}

	/**
	 * Returns every WooCommerce assigned page that still uses blocks.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function block_pages(): array {
		$found = array();

		foreach ( self::contexts() as $context => $config ) {
			if ( '' === $config['wc_option'] ) {
				continue;
			}

			$page_id = absint( get_option( $config['wc_option'], 0 ) );
			$block   = self::detect_block( $page_id );

			if ( '' !== $block ) {
				$found[] = array(
					'context' => $context,
					'label'   => $config['label'],
					'page_id' => $page_id,
					'title'   => get_the_title( $page_id ),
					'block'   => $block,
				);
			}
		}

		return $found;
	}

	/**
	 * Flags that rewrite rules need flushing on the next request.
	 *
	 * Rules are never flushed inline on a front end request.
	 *
	 * @return void
	 */
	public static function schedule_rewrite_flush(): void {
		update_option( 'kcp_flush_rewrite_rules', 'yes', false );
	}

	/**
	 * Flushes rewrite rules once when a flush has been scheduled.
	 *
	 * @return void
	 */
	public static function maybe_flush_rewrite_rules(): void {
		if ( 'yes' !== get_option( 'kcp_flush_rewrite_rules', 'no' ) ) {
			return;
		}

		delete_option( 'kcp_flush_rewrite_rules' );
		flush_rewrite_rules( false );
	}
}
