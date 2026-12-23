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
 * Pages are never deleted by this class. Replacement swaps the WooCommerce page id options,
 * and the previous values are snapshotted first. Where a page of the shop itself gets the
 * shortcode in the place of WooCommerce's cart or checkout, the old content is kept with the
 * page and put back when the shop goes back to its earlier pages or switches the plugin off.
 */
final class Page_Manager {

	/**
	 * Marker meta key written onto plugin created pages.
	 */
	public const META_KEY = '_kcp_page';

	/**
	 * Meta key with what a page held before the Kanzoo shortcode took WooCommerce's place.
	 */
	public const META_BEFORE = '_kcp_before';

	/**
	 * Meta key with what a page held before WooCommerce's shortcode took the place of ours, for as
	 * long as the plugin is switched off.
	 */
	public const META_LENT = '_kcp_lent';

	/**
	 * Set to "yes" after going back in the mode that leaves the pages as they are.
	 */
	public const OPTION_PAUSED = 'kcp_content_paused';

	/**
	 * The pages in use when the plugin was switched off, and those that took their place.
	 */
	public const OPTION_LEFT = 'kcp_left_pages';

	/**
	 * What WooCommerce itself uses for the same pages.
	 */
	public const WOOCOMMERCE_SHORTCODES = array(
		'cart'      => 'woocommerce_cart',
		'checkout'  => 'woocommerce_checkout',
		'myaccount' => 'woocommerce_my_account',
		'tracking'  => 'woocommerce_order_tracking',
	);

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
		$mode = in_array( $mode, array( 'assign', 'content' ), true ) ? $mode : 'assign';

		if ( self::mode() === $mode ) {
			return;
		}

		$replaced = self::replaces_content();

		update_option( Settings::OPTION_MODE, $mode, false );
		delete_option( self::OPTION_PAUSED );

		if ( ! $replaced ) {
			return;
		}

		// A page in use with nothing of WooCommerce on it would now be without cart or checkout.
		foreach ( self::contexts() as $context => $config ) {
			$page_id = '' !== $config['wc_option'] ? absint( get_option( $config['wc_option'], 0 ) ) : 0;

			if ( self::page_exists( $page_id ) && ! self::has_woocommerce( $page_id, $context ) ) {
				self::ensure_shortcode( $page_id, $context );
			}
		}
	}

	/**
	 * Whether customers see the Kanzoo version in the place of what is on the WooCommerce pages.
	 *
	 * @since 1.5.0
	 *
	 * @return bool
	 */
	public static function replaces_content(): bool {
		return 'content' === self::mode() && 'yes' !== get_option( self::OPTION_PAUSED );
	}

	/**
	 * Whether a page shows the Kanzoo version when the shop uses it.
	 *
	 * What a page builder prints is not replaced: such a page needs the shortcode in every case.
	 *
	 * @since 1.5.0
	 *
	 * @param int    $page_id Page id.
	 * @param string $context Context key.
	 * @return bool
	 */
	public static function shows_kanzoo( int $page_id, string $context ): bool {
		return self::page_exists( $page_id )
			&& ( ( self::replaces_content() && ! Assets::uses_builder( $page_id ) ) || Assets::has_kanzoo_shortcode( $page_id, self::contexts()[ $context ]['shortcode'] ?? '' ) );
	}

	/**
	 * Whether customers see the Kanzoo cart, checkout or account at the moment.
	 *
	 * @since 1.5.0
	 *
	 * @return bool
	 */
	public static function shop_shows_kanzoo(): bool {
		foreach ( self::contexts() as $context => $config ) {
			if ( '' !== $config['wc_option'] && self::shows_kanzoo( absint( get_option( $config['wc_option'], 0 ) ), $context ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the shop uses every page that is chosen for Kanzoo, and shows Kanzoo there.
	 *
	 * @since 1.5.0
	 *
	 * @return bool False when no page is chosen.
	 */
	public static function uses_all_chosen(): bool {
		$used = array();

		foreach ( self::contexts() as $context => $config ) {
			$page_id = '' !== $config['wc_option'] ? self::chosen_page( $context ) : 0;

			if ( $page_id > 0 ) {
				$used[] = absint( get_option( $config['wc_option'], 0 ) ) === $page_id && self::shows_kanzoo( $page_id, $context );
			}
		}

		return $used && ! in_array( false, $used, true );
	}

	/**
	 * Returns the page that counts as the Kanzoo page of a context.
	 *
	 * Many shops put the shortcode in a page of their own and never chose it here. That page counts
	 * just as much as one that was chosen.
	 *
	 * @since 1.5.0
	 *
	 * @param string $context Context key.
	 * @return int Page id or 0.
	 */
	public static function chosen_page( string $context ): int {
		$stored = self::page_id( $context );

		if ( self::page_exists( $stored ) ) {
			return $stored;
		}

		$option = self::contexts()[ $context ]['wc_option'] ?? '';
		$used   = '' !== $option ? absint( get_option( $option, 0 ) ) : 0;

		// Without shortcodes the pages of the shop count, also after going back.
		if ( 'content' === self::mode() && self::page_exists( $used ) && ! self::needs_shortcode( $used, $context ) ) {
			return $used;
		}

		$found = Preview::page_id( $context );

		return self::shows_kanzoo( $found, $context ) ? $found : 0;
	}

	/**
	 * Finds a page that has the shortcode of a context already, made or chosen here earlier.
	 *
	 * @param string $context Context key.
	 * @return int Page id or 0.
	 */
	public static function find_existing( string $context ): int {
		// Any other page is one of the owner. It is not what "Create a new page" asks for.
		$ready  = static fn( int $page_id ): bool => self::page_exists( $page_id )
			&& ( 'content' === self::mode() || Assets::has_kanzoo_shortcode( $page_id, self::contexts()[ $context ]['shortcode'] ?? '' ) );
		$stored = self::page_id( $context );

		if ( $ready( $stored ) ) {
			return $stored;
		}

		$found = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts'      => 50,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_key'         => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $context, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		$found  = array_filter( array_map( 'absint', $found ), $ready );
		$public = array_filter( $found, static fn( int $page_id ): bool => 'publish' === get_post_status( $page_id ) );

		return (int) current( $public ? $public : $found );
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
	 * Creates the page for a context if there is none with its shortcode yet.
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
			return $existing;
		}

		if ( get_current_user_id() > 0 && ! current_user_can( 'publish_pages' ) ) {
			return new \WP_Error( 'kcp_forbidden_page', __( 'You are not allowed to make pages in WordPress.', 'kanzoo-commerce-pages' ) );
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
	 * @param bool   $in_use  Whether the shop is to use our version now. If not, a page that
	 *                        WooCommerce uses already is only noted: customers would see the change.
	 * @return int|\WP_Error
	 */
	public static function adopt_page( string $context, int $page_id, bool $in_use = true ): int|\WP_Error {
		if ( ! isset( self::contexts()[ $context ] ) ) {
			return new \WP_Error( 'kcp_unknown_context', __( 'Unknown page type.', 'kanzoo-commerce-pages' ) );
		}

		if ( ! self::page_exists( $page_id ) ) {
			return new \WP_Error( 'kcp_missing_page', __( 'The selected page could not be found.', 'kanzoo-commerce-pages' ) );
		}

		$option = self::contexts()[ $context ]['wc_option'];
		$write  = $in_use || '' === $option || absint( get_option( $option, 0 ) ) !== $page_id;

		if ( $write && ( self::wants_shortcode( $page_id, $context ) || self::shows_both( $page_id, $context ) ) && ! self::may_edit( $page_id ) ) {
			return new \WP_Error( 'kcp_forbidden_page', __( 'You are not allowed to edit the selected page in WordPress.', 'kanzoo-commerce-pages' ) );
		}

		update_post_meta( $page_id, self::META_KEY, $context );

		if ( $write ) {
			self::ensure_shortcode( $page_id, $context );
		}

		$pages             = self::pages();
		$pages[ $context ] = $page_id;
		self::set_pages( $pages );

		return $page_id;
	}

	/**
	 * Ensures the page content contains the context shortcode.
	 *
	 * It takes the place of WooCommerce's own block or shortcode, because a page with both
	 * would show two checkouts. The old content is kept, see {@see self::put_back_contents()}.
	 *
	 * @param int    $page_id Page id.
	 * @param string $context Context key.
	 * @return bool True when the content was changed.
	 */
	public static function ensure_shortcode( int $page_id, string $context ): bool {
		$both = self::shows_both( $page_id, $context );

		if ( ! ( $both || self::wants_shortcode( $page_id, $context ) ) || ! self::may_edit( $page_id ) ) {
			return false;
		}

		if ( $both && 'assign' !== self::mode() ) {
			// Customers see ours in the place of WooCommerce's version. The one on the page is too many.
			return self::write_content( $page_id, self::without_added( $page_id, $context )[0] );
		}

		$now    = (string) get_post( $page_id )->post_content;
		$before = $now;
		$ours   = '';

		if ( $both ) {
			// It moves to the place of WooCommerce's version, with its attributes.
			list( $before, $ours ) = self::without_added( $page_id, $context );
		}

		$part    = '';
		$content = self::replace_woocommerce( trim( $before ), $context, $part, $ours );

		if ( '' === $part ) {
			return self::write_content( $page_id, ltrim( $content . "\n\n" . self::shortcode_block( $context ) ) );
		}

		$kept = array(
			'context' => $context,
			'before'  => $before,
			'after'   => $content,
			'part'    => $part,
		);

		// Kept before the page is changed, so that nothing can be lost in between.
		update_post_meta( $page_id, self::META_BEFORE, wp_slash( $kept ) );

		if ( ! self::write_content( $page_id, $content ) ) {
			if ( (string) get_post( $page_id )->post_content === $now ) {
				delete_post_meta( $page_id, self::META_BEFORE );
			}
			return false;
		}

		// Filters of WordPress and other plugins may have changed what was saved.
		$kept['after'] = (string) get_post( $page_id )->post_content;
		update_post_meta( $page_id, self::META_BEFORE, wp_slash( $kept ) );

		// The page to go back to is this page, with what was on it.
		if ( absint( get_option( self::contexts()[ $context ]['wc_option'], 0 ) ) === $page_id ) {
			self::note_original( $context, $page_id );
		}

		return true;
	}

	/**
	 * Whether a page shows two versions, the one of WooCommerce and ours.
	 *
	 * Until 1.4.0 the plugin put its shortcode below everything else on a page. Only that counts:
	 * an owner can have a reason for two shortcodes of their own, such as one for members.
	 *
	 * @since 1.5.0
	 *
	 * @param int    $page_id Page id.
	 * @param string $context Context key.
	 * @return bool
	 */
	public static function shows_both( int $page_id, string $context ): bool {
		return self::page_exists( $page_id ) && '' !== self::without_added( $page_id, $context )[0];
	}

	/**
	 * Splits a page that shows two versions in what was there and the shortcode added to it.
	 *
	 * @param int    $page_id Page id.
	 * @param string $context Context key.
	 * @return array{0:string,1:string} The content without our shortcode, and our shortcode. Both
	 *                                  are empty when the page does not show two versions.
	 */
	private static function without_added( int $page_id, string $context ): array {
		$content = (string) get_post( $page_id )->post_content;
		$added   = '#^(.*\S)\s*<!--\s+wp:shortcode\s+-->\s*(\[' . self::contexts()[ $context ]['shortcode'] . '(?:\s[^\]<>]*)?\])\s*<!--\s+/wp:shortcode\s+-->\s*$#s';
		$part    = '';

		if ( ! Assets::uses_builder( $page_id ) && 1 === preg_match( $added, $content, $found ) && ! Assets::holds_shortcode( $found[1], self::contexts()[ $context ]['shortcode'] ) ) {
			self::replace_woocommerce( $found[1], $context, $part );
		}

		return '' === $part ? array( '', '' ) : array( $found[1], $found[2] );
	}

	/**
	 * Whether a page still has to get the shortcode of a context.
	 *
	 * Not when the shop chose to keep its WooCommerce pages as they are, and not on a page of a
	 * page builder: what such a page shows is not in its content, see {@see self::needs_shortcode()}.
	 *
	 * @param int    $page_id Page id.
	 * @param string $context Context key.
	 * @return bool
	 */
	private static function wants_shortcode( int $page_id, string $context ): bool {
		$shortcode = self::contexts()[ $context ]['shortcode'] ?? '';

		return '' !== $shortcode
			&& 'assign' === self::mode()
			&& get_post( $page_id ) instanceof \WP_Post
			&& ! Assets::has_kanzoo_shortcode( $page_id, $shortcode )
			&& ! Assets::uses_builder( $page_id );
	}

	/**
	 * Whether the user may change a page. Code that runs without a user, such as WP-CLI, may.
	 *
	 * @param int $page_id Page id.
	 * @return bool
	 */
	private static function may_edit( int $page_id ): bool {
		return 0 === get_current_user_id() || current_user_can( 'edit_post', $page_id );
	}

	/**
	 * Saves the content of a page.
	 *
	 * @param int    $page_id Page id.
	 * @param string $content New content: what the page held, with only a shortcode put in or taken out.
	 * @return bool
	 */
	private static function write_content( int $page_id, string $content ): bool {
		// For a user who may not write scripts, WordPress filters the whole page while saving, and
		// takes away the maps and videos somebody else put there. Nothing here comes from the user.
		$filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );

		if ( $filtered ) {
			kses_remove_filters();
		}

		// An old page can be without a revision of what it holds now.
		if ( function_exists( 'wp_save_post_revision' ) ) {
			wp_save_post_revision( $page_id );
		}

		$saved = wp_update_post(
			array(
				'ID'            => $page_id,
				// WordPress takes one level of backslashes away, and block settings are full of them.
				'post_content'  => wp_slash( $content ),
				// Without this, a page whose template is not in the theme any more is saved, and
				// reported as an error all the same.
				'page_template' => '',
			),
			true
		);

		if ( $filtered ) {
			kses_init_filters();
		}

		return ! is_wp_error( $saved ) && $saved > 0;
	}

	/**
	 * Gives pages of the shop WooCommerce's cart, checkout and account back.
	 *
	 * Without the plugin a page with only the Kanzoo shortcode shows its name as text, and nobody
	 * could order. A page that was edited since keeps the changes: only the shortcode is swapped.
	 *
	 * @since 1.5.0
	 *
	 * @param bool $for_now Whether {@see self::take_over_contents()} is to undo it.
	 * @return bool Whether there was a page to give back.
	 */
	public static function put_back_contents( bool $for_now = false ): bool {
		$found = self::pages_with( self::META_BEFORE );

		foreach ( $found as $page_id ) {
			$kept    = get_post_meta( $page_id, self::META_BEFORE, true );
			$kept    = is_array( $kept ) ? $kept : array();
			$context = (string) ( $kept['context'] ?? '' );
			$now     = (string) get_post( $page_id )->post_content;

			if ( isset( self::contexts()[ $context ], $kept['before'], $kept['after'], $kept['part'] ) ) {
				$content = $now === $kept['after'] ? (string) $kept['before'] : self::swap_back( $now, $context, (string) $kept['part'] );

				if ( $content !== $now && ! self::write_content( $page_id, $content ) ) {
					continue;
				}

				if ( $content !== $now && $for_now ) {
					$lent = array(
						'ours'   => $now,
						'after'  => (string) get_post( $page_id )->post_content,
						'before' => $kept,
					);
					update_post_meta( $page_id, self::META_LENT, wp_slash( $lent ) );
				}
			}

			delete_post_meta( $page_id, self::META_BEFORE );
		}

		return array() !== $found;
	}

	/**
	 * Returns the pages of the shop that have something noted with them.
	 *
	 * @param string $key Meta key.
	 * @return array<int,int> Page ids.
	 */
	private static function pages_with( string $key ): array {
		$found = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true, // In every language of the shop.
				'meta_key'         => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);

		return array_map( 'absint', $found );
	}

	/**
	 * Lets our pages work while the plugin is switched off.
	 *
	 * A Kanzoo page stays in use when the shop has no earlier page to go back to. Also one that goes
	 * out of use is still in menus, and in the links to pay or view an order that customers have in
	 * their emails. They get the shortcode of WooCommerce until {@see self::take_over_contents()}. A
	 * page made with a page builder cannot be helped like this.
	 *
	 * @param array<string,array<string,int>> $left   Context => page that the shop used until now.
	 * @param array<string,int>               $chosen Context => page that was chosen, or that the owner made.
	 * @return void
	 */
	private static function lend_contents( array $left, array $chosen ): void {
		foreach ( self::contexts() as $context => $config ) {
			$pages = array(
				'' !== $config['wc_option'] ? absint( get_option( $config['wc_option'], 0 ) ) : 0,
				self::page_id( $context ),
				absint( $left[ $context ]['page'] ?? 0 ),
				absint( $chosen[ $context ] ?? 0 ),
			);

			foreach ( array_unique( $pages ) as $page_id ) {
				if ( ! self::page_exists( $page_id ) || Assets::uses_builder( $page_id ) ) {
					continue;
				}

				$ours    = (string) get_post( $page_id )->post_content;
				$content = self::shows_both( $page_id, $context )
					? self::without_added( $page_id, $context )[0]
					: self::swap_back( $ours, $context, '[' . self::WOOCOMMERCE_SHORTCODES[ $context ] . ']' );

				if ( $content !== $ours && self::write_content( $page_id, $content ) ) {
					// One page can be two, for example account and tracking. Then it was lent already,
					// and what it held before that is what it gets back.
					$kept          = get_post_meta( $page_id, self::META_LENT, true );
					$kept          = is_array( $kept ) && isset( $kept['ours'], $kept['after'] ) && $kept['after'] === $ours ? $kept : array( 'ours' => $ours );
					$kept['after'] = (string) get_post( $page_id )->post_content;

					update_post_meta( $page_id, self::META_LENT, wp_slash( $kept ) );
				}
			}
		}
	}

	/**
	 * Gives the pages that work without the plugin for now our shortcode again.
	 *
	 * One that was edited in the meantime keeps the changes, and only gets the shortcode back.
	 *
	 * @return void
	 */
	private static function take_over_contents(): void {
		foreach ( self::pages_with( self::META_LENT ) as $page_id ) {
			$kept = get_post_meta( $page_id, self::META_LENT, true );
			$kept = is_array( $kept ) ? $kept : array();
			$now  = (string) get_post( $page_id )->post_content;

			if ( isset( $kept['ours'], $kept['after'] ) && $now === $kept['after'] ) {
				if ( isset( $kept['before'] ) ) {
					update_post_meta( $page_id, self::META_BEFORE, wp_slash( $kept['before'] ) );
				}

				self::write_content( $page_id, (string) $kept['ours'] );
			} elseif ( isset( $kept['ours'] ) && ! isset( $kept['before'] ) ) {
				$content = $now;

				foreach ( self::contexts() as $context => $config ) {
					// With the attributes it had. Only where the plain shortcode we put there still stands.
					if ( 1 === preg_match( '#(?<!\[)\[' . $config['shortcode'] . '(?:\s[^\]]*)?\]#', (string) $kept['ours'], $ours ) && ! Assets::holds_shortcode( $content, $config['shortcode'] ) ) {
						$content = self::swap( $content, self::WOOCOMMERCE_SHORTCODES[ $context ], $ours[0] );
					}
				}

				if ( $content !== $now ) {
					self::write_content( $page_id, $content );
				}
			}

			delete_post_meta( $page_id, self::META_LENT );
		}
	}

	/**
	 * Leaves the shop with a cart, a checkout and an account that work while the plugin is off.
	 *
	 * @since 1.5.0
	 *
	 * @return void
	 */
	public static function leave_shop(): void {
		$left     = array();
		$assigned = get_option( 'kcp_pages_assigned' );
		$chosen   = array_map( array( self::class, 'chosen_page' ), array_combine( array_keys( self::contexts() ), array_keys( self::contexts() ) ) );

		foreach ( self::contexts() as $context => $config ) {
			$page_id = '' !== $config['wc_option'] ? absint( get_option( $config['wc_option'], 0 ) ) : 0;

			if ( self::shows_kanzoo( $page_id, $context ) ) {
				$left[ $context ] = array( 'page' => $page_id );
			}
		}

		$left ? self::go_back( true ) : self::put_back_contents( true );
		self::lend_contents( $left, $chosen );

		if ( ! $left ) {
			delete_option( self::OPTION_LEFT );
			return;
		}

		foreach ( array_keys( $left ) as $context ) {
			$left[ $context ]['instead'] = absint( get_option( self::contexts()[ $context ]['wc_option'], 0 ) );
		}

		update_option(
			self::OPTION_LEFT,
			array(
				'pages'    => $left,
				'assigned' => $assigned,
			),
			false
		);
	}

	/**
	 * Makes the shop use the pages again that it used when the plugin was switched off.
	 *
	 * Where the shop has chosen another page in the meantime, that one stays.
	 *
	 * @since 1.5.0
	 *
	 * @return void
	 */
	public static function return_to_shop(): void {
		self::take_over_contents();

		$left = get_option( self::OPTION_LEFT );

		if ( ! is_array( $left ) || ! is_array( $left['pages'] ?? null ) ) {
			return;
		}

		foreach ( self::contexts() as $context => $config ) {
			$page_id = absint( $left['pages'][ $context ]['page'] ?? 0 );

			if (
				$page_id > 0
				&& 'publish' === get_post_status( $page_id )
				&& absint( get_option( $config['wc_option'], 0 ) ) === absint( $left['pages'][ $context ]['instead'] ?? 0 )
				&& self::shows_kanzoo( $page_id, $context )
			) {
				update_option( $config['wc_option'], $page_id );
			}
		}

		if ( 'yes' === ( $left['assigned'] ?? '' ) ) {
			update_option( 'kcp_pages_assigned', 'yes', false );
		} elseif ( false === ( $left['assigned'] ?? '' ) ) {
			delete_option( 'kcp_pages_assigned' );
		}

		delete_option( self::OPTION_LEFT );
	}

	/**
	 * Splits a page in tags, comments and the text between them.
	 *
	 * Shortcodes are taken out and put in only where they stand as text. One that begins inside a
	 * tag, or runs across one, is left alone: without it, text could turn into a part of that tag,
	 * and somebody who may not write scripts would get one past the filter of WordPress.
	 *
	 * @param string $content Page content.
	 * @return array<int,string> The pieces. A tag or comment starts with "<", a text never does.
	 *                           Empty when PHP gives up on the page.
	 */
	private static function pieces( string $content ): array {
		$pieces = wp_html_split( $content );

		return is_array( $pieces ) ? $pieces : array();
	}

	/**
	 * Puts the WooCommerce block or shortcode back in the place of ours.
	 *
	 * @param string $content Page content.
	 * @param string $context Context key.
	 * @param string $part    The block or shortcode that was there.
	 * @return string
	 */
	private static function swap_back( string $content, string $context, string $part ): string {
		return self::swap( $content, self::contexts()[ $context ]['shortcode'], $part );
	}

	/**
	 * Puts something else in the place of the first shortcode of that name.
	 *
	 * @param string $content   Page content.
	 * @param string $shortcode Name of the shortcode.
	 * @param string $part      The block or shortcode to put there.
	 * @return string
	 */
	private static function swap( string $content, string $shortcode, string $part ): string {
		$ours   = '#(?<!\[)\[' . $shortcode . '(?:\s[^\]]*)?\]#';
		$pieces = self::pieces( $content );

		foreach ( $pieces as $index => $text ) {
			if ( str_starts_with( $text, '<' ) || 1 !== preg_match( $ours, $text, $found ) ) {
				continue;
			}

			// A block takes the place of the whole shortcode block.
			if (
				str_starts_with( $part, '<!--' )
				&& trim( $text ) === $found[0]
				&& 1 === preg_match( '#^<!--\s+wp:shortcode\s+-->$#', $pieces[ $index - 1 ] ?? '' )
				&& 1 === preg_match( '#^<!--\s+/wp:shortcode\s+-->$#', $pieces[ $index + 1 ] ?? '' )
			) {
				$pieces[ $index - 1 ] = '';
				$pieces[ $index + 1 ] = '';
				$pieces[ $index ]     = $part;
			} else {
				$pieces[ $index ] = (string) preg_replace_callback( $ours, static fn(): string => $part, $text, 1 );
			}

			return implode( '', $pieces );
		}

		return $content;
	}

	/**
	 * Whether the owner has to put the shortcode in a page, because a page builder made it.
	 *
	 * @param int    $page_id Page id.
	 * @param string $context Context key.
	 * @return bool
	 */
	public static function needs_shortcode( int $page_id, string $context ): bool {
		return $page_id > 0 && Assets::uses_builder( $page_id ) && ! Assets::has_kanzoo_shortcode( $page_id, self::contexts()[ $context ]['shortcode'] ?? '' );
	}

	/**
	 * Puts the Kanzoo shortcode in the place of the WooCommerce block or shortcode of a page.
	 *
	 * @param string $content Page content.
	 * @param string $context Context key.
	 * @param string $part    Receives the first block or shortcode that was replaced.
	 * @param string $ours    Our shortcode with its attributes. The plain one when empty.
	 * @return string The content as it was when it has neither.
	 */
	private static function replace_woocommerce( string $content, string $context, string &$part = '', string $ours = '' ): string {
		$ours   = '' !== $ours ? $ours : '[' . self::contexts()[ $context ]['shortcode'] . ']';
		$pieces = self::pieces( $content );
		$part   = '';
		$take   = static function ( string $found, string $instead ) use ( &$part ): string {
			// The first one makes room for ours; a second would show it twice.
			if ( '' !== $part ) {
				return '';
			}

			$part = $found;

			return $instead;
		};

		if ( in_array( $context, array( 'cart', 'checkout' ), true ) ) {
			$blocks = array(
				'woocommerce/' . $context       => '\s+(?:\{.*\}\s+)?',
				// The cart is what this block shows when it does not say what.
				'woocommerce/classic-shortcode' => 'cart' === $context
					? '\s+(?!\{.*"shortcode":"(?!cart"))(?:\{.*\}\s+)?'
					: '\s+\{.*"shortcode":"' . $context . '".*\}\s+',
			);

			foreach ( $blocks as $name => $settings ) {
				$ends = array_keys( (array) preg_grep( "#^<!--\s+/wp:{$name}\s+-->$#", $pieces ) );
				$last = -1;

				foreach ( (array) preg_grep( "#^<!--\s+wp:{$name}{$settings}/?-->$#s", $pieces ) as $first => $comment ) {
					// In the block before it.
					if ( $first <= $last ) {
						continue;
					}

					while ( $ends && $ends[ array_key_first( $ends ) ] < $first ) {
						unset( $ends[ array_key_first( $ends ) ] );
					}

					if ( ! str_ends_with( $comment, '/-->' ) && ! $ends ) {
						// Without its end this is not a block.
						continue;
					}

					$last  = str_ends_with( $comment, '/-->' ) ? $first : $ends[ array_key_first( $ends ) ];
					$whole = '';

					for ( $at = $first; $at <= $last; ++$at ) {
						$whole        .= $pieces[ $at ];
						$pieces[ $at ] = '';
					}

					$pieces[ $first ] = $take( $whole, "<!-- wp:shortcode -->\n{$ours}\n<!-- /wp:shortcode -->" );
				}
			}
		}

		$pattern = '/' . get_shortcode_regex( array( self::WOOCOMMERCE_SHORTCODES[ $context ] ) ) . '/s';

		foreach ( $pieces as $index => $text ) {
			if ( str_starts_with( $text, '<' ) || ! str_contains( $text, '[' . self::WOOCOMMERCE_SHORTCODES[ $context ] ) ) {
				continue;
			}

			$pieces[ $index ] = preg_replace_callback(
				$pattern,
				static function ( array $found ) use ( $take, $ours ): string {
					// [[name]] is a shortcode that is shown as text.
					if ( '[' === $found[1] && ']' === $found[6] ) {
						return $found[0];
					}

					return $take( $found[0], $ours );
				},
				$text
			) ?? $text;
		}

		// Nothing found, or PHP gave up on the page: then it stays as it is.
		return '' === $part ? $content : implode( '', $pieces );
	}

	/**
	 * Whether a page keeps our shortcode after going back, because the plugin has nothing noted
	 * that was in its place.
	 *
	 * @since 1.5.0
	 *
	 * @param int    $page_id Page id.
	 * @param string $context Context key.
	 * @return bool
	 */
	public static function is_shortcode_of_owner( int $page_id, string $context ): bool {
		return Assets::has_kanzoo_shortcode( $page_id, self::contexts()[ $context ]['shortcode'] ?? '' )
			&& '' === get_post_meta( $page_id, self::META_BEFORE, true )
			&& ! self::shows_both( $page_id, $context );
	}

	/**
	 * Returns the name of a page for a list to choose from.
	 *
	 * @since 1.5.0
	 *
	 * @param \WP_Post $page Page.
	 * @return string Plain text.
	 */
	public static function choice_label( \WP_Post $page ): string {
		$title = $page->post_title . ' (#' . $page->ID . ')';

		return 'publish' === $page->post_status
			? $title
			/* translators: %s: page title. */
			: sprintf( __( '%s (not published: customers cannot open it)', 'kanzoo-commerce-pages' ), $title );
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
	 * Notes the page to go back to, for one context.
	 *
	 * @param string $context Context key.
	 * @param int    $page_id The page that WooCommerce uses now.
	 * @return void
	 */
	private static function note_original( string $context, int $page_id ): void {
		self::snapshot_original_pages();

		$snapshot = self::original_pages();
		$earlier  = absint( $snapshot[ $context ] ?? 0 );

		if ( $earlier === $page_id ) {
			return;
		}

		// A page that has WooCommerce's version, or gets it back, is what the shop needs in the end.
		if ( self::page_exists( $earlier ) && ! self::is_shortcode_of_owner( $earlier, $context ) ) {
			$snapshot['_without'] = array( $context => $earlier ) + (array) ( $snapshot['_without'] ?? array() );
		}

		$snapshot[ $context ]  = $page_id;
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

		$results  = array();
		$pages    = self::pages();
		$assigned = false;

		foreach ( self::contexts() as $context => $config ) {
			$page_id = $pages[ $context ] ?? 0;

			if ( '' === $config['wc_option'] ) {
				// WooCommerce has no setting for this page. Going back took our shortcode off it.
				if ( self::page_exists( $page_id ) ) {
					self::ensure_shortcode( $page_id, $context );
				}
				continue;
			}

			if ( $page_id < 1 || ! self::page_exists( $page_id ) ) {
				$results[ $context ] = __( 'Skipped — no Kanzoo page exists yet.', 'kanzoo-commerce-pages' );
				continue;
			}

			if ( 'publish' !== get_post_status( $page_id ) && absint( get_option( $config['wc_option'], 0 ) ) !== $page_id ) {
				$results[ $context ] = __( 'Skipped — the page is not published, so customers cannot open it.', 'kanzoo-commerce-pages' );
				continue;
			}

			$current = absint( get_option( $config['wc_option'], 0 ) );

			if ( $current !== $page_id && self::needs_shortcode( $page_id, $context ) ) {
				$results[ $context ] = __( 'Skipped — the page was made with a page builder and does not have the shortcode yet.', 'kanzoo-commerce-pages' );
				continue;
			}

			// WooCommerce's version is on the page again after going back to the earlier pages.
			self::ensure_shortcode( $page_id, $context );

			if ( self::wants_shortcode( $page_id, $context ) ) {
				$results[ $context ] = __( 'Skipped — you are not allowed to edit this page in WordPress.', 'kanzoo-commerce-pages' );
				continue;
			}

			// The shop may use another page than at the first note. A page that has only our shortcode
			// was made here, and is not an earlier page of the shop.
			if ( $current !== $page_id && self::page_exists( $current ) && ( Assets::uses_builder( $current ) || trim( (string) get_post( $current )->post_content ) !== self::shortcode_block( $context ) ) ) {
				self::note_original( $context, $current );
			}

			update_option( $config['wc_option'], $page_id );
			$results[ $context ] = __( 'Assigned.', 'kanzoo-commerce-pages' );
			$assigned            = true;
		}

		if ( $assigned ) {
			update_option( 'kcp_pages_assigned', 'yes', false );
		}

		if ( $assigned || 'content' === self::mode() ) {
			delete_option( self::OPTION_PAUSED );
		}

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
	 * Restores the original WooCommerce page assignments, and what was on those pages.
	 *
	 * Where the original page is gone, or there was none, the present one stays in use.
	 *
	 * @return bool True when there was something to restore.
	 */
	public static function restore_original_pages(): bool {
		if ( 'content' === self::mode() ) {
			// The pages stay as they are in this mode. Only what customers see in their place stops.
			update_option( self::OPTION_PAUSED, 'yes', false );
		}

		return self::go_back( false ) || 'content' === self::mode();
	}

	/**
	 * Finds links in the menus of the shop that still lead to the pages from before Kanzoo.
	 *
	 * Customers who come that way see WooCommerce's version.
	 *
	 * @since 1.5.1
	 *
	 * @return array<string,array<int,string>> Label of the page => names of the menus.
	 */
	public static function menus_to_earlier_pages(): array {
		$snapshot = self::original_pages();
		$earlier  = array();

		foreach ( self::contexts() as $context => $config ) {
			$used = '' !== $config['wc_option'] ? absint( get_option( $config['wc_option'], 0 ) ) : 0;

			if ( $used < 1 || ! self::shows_kanzoo( $used, $context ) ) {
				continue;
			}

			foreach ( array( absint( $snapshot[ $context ] ?? 0 ), absint( $snapshot['_without'][ $context ] ?? 0 ) ) as $page_id ) {
				if ( $page_id > 0 && $page_id !== $used && 'publish' === get_post_status( $page_id ) && ! self::shows_kanzoo( $page_id, $context ) ) {
					$earlier[ $page_id ] = array(
						'label' => $config['label'],
						'url'   => untrailingslashit( (string) get_permalink( $page_id ) ),
					);
				}
			}
		}

		$found = array();

		if ( ! $earlier ) {
			return $found;
		}

		// A shop that changed its theme can have menus of the other kind, which nobody sees.
		$has_blocks = wp_is_block_theme();

		foreach ( $has_blocks ? array() : wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id, array( 'update_post_term_cache' => false ) ) as $item ) {
				foreach ( $earlier as $page_id => $page ) {
					$same = 'page' === ( $item->object ?? '' )
						? absint( $item->object_id ?? 0 ) === $page_id
						: untrailingslashit( (string) ( $item->url ?? '' ) ) === $page['url'];

					if ( $same ) {
						$found[ $page['label'] ][] = $menu->name;
					}
				}
			}
		}

		$blocks = ! $has_blocks ? array() : get_posts(
			array(
				'post_type'     => 'wp_navigation',
				'post_status'   => 'publish',
				'numberposts'   => 20,
				'no_found_rows' => true,
			)
		);

		foreach ( $blocks as $menu ) {
			foreach ( $earlier as $page_id => $page ) {
				$list = str_contains( $menu->post_content, '<!-- wp:page-list' );
				$link = 1 === preg_match( '#<!-- wp:navigation-(?:link|submenu) \{[^\n]*(?:"id":' . $page_id . '[,}]|"url":"' . preg_quote( $page['url'], '#' ) . '/?")#', $menu->post_content );

				if ( $list || $link ) {
					$found[ $page['label'] ][] = '' !== $menu->post_title ? $menu->post_title : __( 'Navigation', 'kanzoo-commerce-pages' );
				}
			}
		}

		return array_map( static fn( array $names ): array => array_values( array_unique( $names ) ), $found );
	}

	/**
	 * Returns the page the shop uses after going back to the earlier pages.
	 *
	 * @since 1.5.0
	 *
	 * @param string $context       Context key.
	 * @param bool   $switching_off Whether the plugin is being switched off.
	 * @return int Page id. The present page when there is no better one.
	 */
	public static function earlier_page( string $context, bool $switching_off = false ): int {
		$shortcode = self::contexts()[ $context ]['shortcode'];
		$current   = absint( get_option( self::contexts()[ $context ]['wc_option'], 0 ) );

		if ( self::keeps_own_page( $context, $switching_off ) ) {
			return $current;
		}

		$snapshot = self::original_pages();
		$noted    = array_filter( array( absint( $snapshot[ $context ] ?? 0 ), absint( $snapshot['_without'][ $context ] ?? 0 ) ), array( self::class, 'page_exists' ) );
		$open     = array_filter( $noted, static fn( int $page_id ): bool => 'publish' === get_post_status( $page_id ) );

		// First a page that has WooCommerce's version, or gets it back.
		foreach ( $open as $page_id ) {
			if ( ! self::is_shortcode_of_owner( $page_id, $context ) ) {
				return $page_id;
			}
		}

		// None is noted. Another one is better than a page that shows no cart or checkout without the
		// plugin. A plain page with our shortcode does: it gets the one of WooCommerce for that time.
		if ( $switching_off && ( ! self::page_exists( $current ) || Assets::uses_builder( $current ) || ! Assets::has_kanzoo_shortcode( $current, $shortcode ) ) ) {
			$found = self::find_woocommerce_page( $context );

			if ( $found > 0 ) {
				return $found;
			}
		}

		// Then the page before this one. While the plugin is off, a page made with a page builder
		// would show the name of the shortcode as text.
		foreach ( $open as $page_id ) {
			if ( ! $switching_off || ! Assets::uses_builder( $page_id ) || ! Assets::has_kanzoo_shortcode( $page_id, $shortcode ) ) {
				return $page_id;
			}
		}

		// Better the present page than none, or than one that customers cannot open: without a
		// checkout nobody can order.
		return self::page_exists( $current ) && ( ! $noted || 'publish' === get_post_status( $current ) ) ? $current : (int) current( $noted );
	}

	/**
	 * Finds a page that customers can open, with WooCommerce's own block or shortcode on it.
	 *
	 * @param string $context Context key.
	 * @return int Page id or 0.
	 */
	private static function find_woocommerce_page( string $context ): int {
		$found = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'numberposts'      => 50,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false, // In the language of the shop.
				's'                => 'woocommerce',
			)
		);

		foreach ( $found as $page ) {
			if ( ! Assets::uses_builder( $page->ID ) && ! self::is_shortcode_of_owner( $page->ID, $context ) && self::has_woocommerce( $page->ID, $context ) ) {
				return $page->ID;
			}
		}

		return 0;
	}

	/**
	 * Whether the shop uses a page without Kanzoo that it chose itself. That page stays.
	 *
	 * @param string $context       Context key.
	 * @param bool   $switching_off Whether the plugin is being switched off.
	 * @return bool
	 */
	private static function keeps_own_page( string $context, bool $switching_off = false ): bool {
		$config  = self::contexts()[ $context ];
		$page_id = '' !== $config['wc_option'] ? absint( get_option( $config['wc_option'], 0 ) ) : 0;

		if ( ! self::page_exists( $page_id ) || Assets::has_kanzoo_shortcode( $page_id, $config['shortcode'] ) ) {
			return false;
		}

		if ( self::page_id( $context ) !== $page_id ) {
			return true;
		}

		// "Without a shortcode" leaves no trace on a page that Kanzoo pointed WooCommerce at.
		if ( ! $switching_off && 'content' === self::mode() && 'yes' === get_option( 'kcp_pages_assigned' ) ) {
			return false;
		}

		// Without this, the owner took our shortcode off the page, and it has no cart or checkout.
		return Assets::uses_builder( $page_id ) || self::has_woocommerce( $page_id, $context );
	}

	/**
	 * Whether WooCommerce's own block or shortcode is in the content of a page.
	 *
	 * @param int    $page_id Page id.
	 * @param string $context Context key.
	 * @return bool
	 */
	private static function has_woocommerce( int $page_id, string $context ): bool {
		$part = '';
		self::replace_woocommerce( (string) get_post( $page_id )->post_content, $context, $part );

		return '' !== $part;
	}

	/**
	 * Notes the pages without Kanzoo that the shop uses, before anything is changed.
	 *
	 * @since 1.5.0
	 *
	 * @return void
	 */
	public static function note_own_pages(): void {
		foreach ( self::contexts() as $context => $config ) {
			if ( self::keeps_own_page( $context ) ) {
				self::note_original( $context, absint( get_option( $config['wc_option'], 0 ) ) );
			}
		}
	}

	/**
	 * Goes back to the earlier pages.
	 *
	 * @param bool $switching_off Whether the plugin is being switched off.
	 * @return bool True when there was something to restore.
	 */
	private static function go_back( bool $switching_off ): bool {
		$earlier  = array();
		$snapshot = self::original_pages();

		// Before our shortcode is taken off the pages: it tells which ones the shop chose itself.
		foreach ( self::contexts() as $context => $config ) {
			$earlier[ $context ] = '' !== $config['wc_option'] ? self::earlier_page( $context, $switching_off ) : self::page_id( $context );
		}

		$put_back = self::put_back_contents( $switching_off );

		// Nothing is noted. While the plugin is off, another page may still have to stand in.
		if ( ! $snapshot && ! $switching_off ) {
			return $put_back;
		}

		foreach ( self::contexts() as $context => $config ) {
			if ( '' !== $config['wc_option'] && $earlier[ $context ] > 0 ) {
				update_option( $config['wc_option'], $earlier[ $context ] );
			}

			// An earlier version of the plugin put our shortcode below WooCommerce's.
			if ( ! $switching_off && self::shows_both( $earlier[ $context ], $context ) ) {
				self::write_content( $earlier[ $context ], self::without_added( $earlier[ $context ], $context )[0] );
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
	 * Whether WooCommerce currently points at the pages chosen for Kanzoo.
	 *
	 * A page that shows WooCommerce's version again, after going back, is not one of them. To find
	 * out what customers see, use {@see self::shop_shows_kanzoo()}.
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
			if ( $assigned === ( $pages[ $context ] ?? 0 ) && self::shows_kanzoo( $assigned, $context ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the page chosen for Kanzoo shows WooCommerce's version on purpose: the shop uses that
	 * page, and went back to the earlier version or was never switched to ours.
	 *
	 * @since 1.5.0
	 *
	 * @param string $context Context key.
	 * @return bool
	 */
	public static function keeps_woocommerce( string $context ): bool {
		$option  = self::contexts()[ $context ]['wc_option'] ?? '';
		$page_id = self::page_id( $context );

		if ( ! self::page_exists( $page_id ) || ! self::wants_shortcode( $page_id, $context ) ) {
			return false;
		}

		$assigned = get_option( 'kcp_pages_assigned' );

		// "No" is there after going back. That changes the tracking page and pages not in use as well.
		return 'no' === $assigned
			|| ( '' !== $option && absint( get_option( $option, 0 ) ) === $page_id && ( 'yes' !== $assigned || self::has_woocommerce( $page_id, $context ) ) );
	}

	/**
	 * Recreates any missing plugin page.
	 *
	 * @return array<string,int|string>
	 */
	public static function regenerate_missing(): array {
		self::note_own_pages();

		$results = array();

		foreach ( self::contexts() as $context => $config ) {
			$stored  = self::page_id( $context );
			$page_id = self::chosen_page( $context );

			// WooCommerce still points at the page that is gone: customers see an error there.
			$lost = $stored > 0 && ! self::page_exists( $stored ) && '' !== $config['wc_option'] && absint( get_option( $config['wc_option'], 0 ) ) === $stored;

			// A page that nobody chose counts only when customers can open it.
			if ( $page_id > 0 && ( $page_id === $stored || 'publish' === get_post_status( $page_id ) ) ) {
				self::set_pages( array( $context => $page_id ) + self::pages() );

				if ( $lost ) {
					update_option( $config['wc_option'], $page_id );
				}

				$changed             = ! self::keeps_woocommerce( $context ) && self::ensure_shortcode( $page_id, $context );
				$results[ $context ] = $changed
					? __( 'Shortcode restored.', 'kanzoo-commerce-pages' )
					: __( 'Already present.', 'kanzoo-commerce-pages' );
				continue;
			}

			$created = self::create_page( $context );

			if ( is_wp_error( $created ) ) {
				$results[ $context ] = $created->get_error_message();
				continue;
			}

			self::set_pages( array( $context => $created ) + self::pages() );
			$results[ $context ] = __( 'Recreated.', 'kanzoo-commerce-pages' );

			if ( $lost && 'publish' === get_post_status( $created ) ) {
				update_option( $config['wc_option'], $created );
			}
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
