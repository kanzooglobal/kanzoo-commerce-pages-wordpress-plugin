<?php
/**
 * Unsaved settings for the preview.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Preview;

use Kanzoo\CommercePages\Sanitizer;
use Kanzoo\CommercePages\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Holds what is on the settings form, before it is saved, for one user and a short time.
 *
 * Each open settings screen has its own token, so two browser tabs do not mix. The values
 * live in a transient and are only ever read by a preview request of the same user.
 */
final class Draft {

	/**
	 * Request argument with the token.
	 */
	public const ARG = 'kcp_draft';

	/**
	 * Transient name, followed by the user id.
	 */
	private const PREFIX = 'kcp_preview_draft_';

	/**
	 * Seconds a draft is kept.
	 */
	private const LIFETIME = 15 * MINUTE_IN_SECONDS;

	/**
	 * Returns the token in a request, or an empty string when there is no valid one.
	 *
	 * @param array<string,mixed> $request Request arguments.
	 * @return string
	 */
	public static function token( array $request ): string {
		$token = $request[ self::ARG ] ?? '';

		return is_string( $token ) && preg_match( '/^[a-z0-9]{8,32}$/', $token ) ? $token : '';
	}

	/**
	 * Stores the values of one settings screen, which can belong to more than one group.
	 *
	 * They pass through the same sanitiser as a real save, as the user who typed them. That
	 * includes the rule that only users with `unfiltered_html` may keep unfiltered CSS.
	 *
	 * @param string              $token Screen token, from {@see self::token()}.
	 * @param array<string,mixed> $raw   Raw values by group, already unslashed.
	 * @return bool
	 */
	public static function store( string $token, array $raw ): bool {
		$user = get_current_user_id();

		if ( '' === $token || $user < 1 ) {
			return false;
		}

		$saved = get_option( Settings::OPTION, array() );
		$draft = array_intersect_key( Sanitizer::tree( $raw, is_array( $saved ) ? $saved : array() ), $raw );

		if ( ! $draft ) {
			return false;
		}

		// One entry per screen: two tabs that send at the same moment must not overwrite each other.
		$name = self::PREFIX . $user . '_' . $token;

		// WordPress also answers "false" when the same values are stored already.
		return set_transient( $name, $draft, self::LIFETIME ) || get_transient( $name ) === $draft;
	}

	/**
	 * Makes this request behave as if the draft had been saved.
	 *
	 * The option is filtered while it is read, so everything that uses the settings sees the
	 * draft, including the `kcp_design_settings` filter. Nothing is written.
	 *
	 * @param string $token Screen token.
	 * @return bool Whether there was a draft.
	 */
	public static function apply( string $token ): bool {
		$draft = '' !== $token && get_current_user_id() > 0 ? get_transient( self::PREFIX . get_current_user_id() . '_' . $token ) : null;

		if ( ! is_array( $draft ) || ! $draft || array_filter( $draft, static fn( $values ): bool => ! is_array( $values ) ) ) {
			return false;
		}

		$merge = static fn( $settings ): array => array_merge( is_array( $settings ) ? $settings : array(), $draft );

		add_filter( 'option_' . Settings::OPTION, $merge, PHP_INT_MAX );
		add_filter( 'default_option_' . Settings::OPTION, $merge, PHP_INT_MAX );

		// Whatever saves the settings during a preview would save the draft with them.
		add_filter( 'pre_update_option_' . Settings::OPTION, static fn( $value, $old ) => $old, PHP_INT_MAX, 2 );

		Settings::forget();

		return true;
	}
}
