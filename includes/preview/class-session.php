<?php
/**
 * In-memory WooCommerce session for the real page preview.
 *
 * @package Kanzoo\CommercePages
 */

declare( strict_types = 1 );

namespace Kanzoo\CommercePages\Preview;

defined( 'ABSPATH' ) || exit;

/**
 * A WooCommerce session that exists for one request and is never stored.
 *
 * It extends the real handler because extensions check for that type, and replaces every
 * method that reads or writes the session table, the session cache or the session cookie.
 * The parent constructor is not called on purpose: it can write a transient, and it sets
 * the name of the real cookie and table. Without those there is nothing to fall back to.
 */
final class Session extends \WC_Session_Handler {

	/**
	 * Customer id of the preview. Guest ids start with `t_` in WooCommerce.
	 */
	private const CUSTOMER = 't_kcp_preview';

	/**
	 * Sets values that point at nothing real.
	 */
	public function __construct() {
		$this->_cookie             = 'kcp_preview_session';
		$this->_table              = '';
		$this->_customer_id        = self::CUSTOMER;
		$this->_data               = array();
		$this->_session_expiring   = time() + HOUR_IN_SECONDS;
		$this->_session_expiration = time() + 2 * HOUR_IN_SECONDS;
	}

	/**
	 * Starts empty. No hook is added, so nothing is saved when the request ends.
	 *
	 * @return void
	 */
	public function init() {}

	/**
	 * Adds no hooks.
	 *
	 * @return void
	 */
	protected function init_hooks() {}

	/**
	 * Reads no cookie.
	 *
	 * @return void
	 */
	public function init_session_cookie() {}

	/**
	 * Sets no cookie.
	 *
	 * @param bool $set Ignored.
	 * @return void
	 */
	public function set_customer_session_cookie( $set ) {
		unset( $set );
	}

	/**
	 * Sets no cookie.
	 *
	 * @return void
	 */
	public function maybe_set_customer_session_cookie() {}

	/**
	 * There is no cookie.
	 *
	 * @return false
	 */
	public function get_session_cookie() {
		return false;
	}

	/**
	 * Says there is a session, so WooCommerce uses this one.
	 *
	 * @return bool
	 */
	public function has_session() {
		return true;
	}

	/**
	 * Returns the preview customer id.
	 *
	 * @return string
	 */
	public function generate_customer_id() {
		return self::CUSTOMER;
	}

	/**
	 * Returns the preview customer id.
	 *
	 * @return string
	 */
	public function get_customer_unique_id() {
		return self::CUSTOMER;
	}

	/**
	 * Returns the data held in memory.
	 *
	 * @return array<string,mixed>
	 */
	public function get_session_data() {
		return $this->_data;
	}

	/**
	 * Returns the data held in memory. The parent bypasses the cache to read the table.
	 *
	 * @return array<string,mixed>
	 */
	public function get_session_data_from_storage(): array {
		return $this->_data;
	}

	/**
	 * Never reads somebody's stored session.
	 *
	 * @param string $customer_id   Customer id.
	 * @param mixed  $default_value Fallback.
	 * @return mixed
	 */
	public function get_session( $customer_id, $default_value = false ) {
		return self::CUSTOMER === $customer_id ? $this->_data : $default_value;
	}

	/**
	 * Saves nothing.
	 *
	 * @param string|mixed $old_session_key Ignored.
	 * @return void
	 */
	public function save_data( $old_session_key = '' ) {
		unset( $old_session_key );
		$this->_dirty = false;
	}

	/**
	 * Empties the memory only.
	 *
	 * @return void
	 */
	public function destroy_session() {
		$this->forget_session();
	}

	/**
	 * Empties the memory only.
	 *
	 * @return void
	 */
	public function forget_session() {
		$this->_data  = array();
		$this->_dirty = false;
	}

	/**
	 * There is no stored session to destroy.
	 *
	 * @return void
	 */
	public function destroy_session_if_empty() {}

	/**
	 * Leaves expired sessions to the scheduled clean-up.
	 *
	 * @return void
	 */
	public function cleanup_sessions() {}

	/**
	 * Deletes nothing.
	 *
	 * @param string $customer_id Ignored.
	 * @return void
	 */
	public function delete_session( $customer_id ) {
		unset( $customer_id );
	}

	/**
	 * Updates nothing.
	 *
	 * @param string $customer_id Ignored.
	 * @param int    $timestamp   Ignored.
	 * @return void
	 */
	public function update_session_timestamp( $customer_id, $timestamp ) {
		unset( $customer_id, $timestamp );
	}
}
