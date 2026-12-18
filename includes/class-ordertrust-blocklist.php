<?php
/**
 * Block and unblock one customer (phone + email), from any screen.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Customer-level blocklist helpers.
 */
class OrderTrust_Blocklist {

	/**
	 * Whether a customer matches the blocklist (phone, email or domain).
	 *
	 * @param string $phone Phone.
	 * @param string $email Email.
	 * @param string $ip    IP address, optional.
	 * @return bool
	 */
	public static function is_blocked( $phone, $email, $ip = '' ) {
		return OrderTrust_Rules::is_blocked(
			array(
				'phone' => (string) $phone,
				'email' => (string) $email,
				'ip'    => (string) $ip,
			)
		);
	}

	/**
	 * Add a customer's phone and email to the blocklist.
	 *
	 * @param string $phone Phone.
	 * @param string $email Email.
	 * @return bool Whether anything could be blocked.
	 */
	public static function block( $phone, $email ) {
		$done = false;
		if ( '' !== OrderTrust_Customer::phone_key( $phone ) && ! self::phone_listed( $phone ) ) {
			OrderTrust_Settings::add_to_list( 'blocked_phones', trim( (string) $phone ) );
		}
		if ( '' !== OrderTrust_Customer::phone_key( $phone ) ) {
			$done = true;
		}
		$email = OrderTrust_Customer::email_key( $email );
		if ( is_email( $email ) ) {
			OrderTrust_Settings::add_to_list( 'blocked_emails', $email );
			$done = true;
		}
		if ( $done ) {
			/**
			 * Fires after a customer is added to the blocklist from the admin.
			 *
			 * @param string $phone Phone.
			 * @param string $email Email.
			 */
			do_action( 'ordertrust_customer_blocked', $phone, $email );
		}
		return $done;
	}

	/**
	 * Remove a customer's phone and exact email from the blocklist.
	 * Domain (@example.com) and IP rules stay: they cover other customers too.
	 *
	 * @param string $phone Phone.
	 * @param string $email Email.
	 * @return bool True when the customer is no longer blocked.
	 */
	public static function unblock( $phone, $email ) {
		$phone_key = OrderTrust_Customer::phone_key( $phone );
		$email     = OrderTrust_Customer::email_key( $email );
		$all       = OrderTrust_Settings::all();

		if ( '' !== $phone_key ) {
			$all['blocked_phones'] = self::without(
				$all['blocked_phones'],
				function ( $line ) use ( $phone_key ) {
					return OrderTrust_Customer::phone_key( $line ) === $phone_key;
				}
			);
		}
		if ( '' !== $email ) {
			$all['blocked_emails'] = self::without(
				$all['blocked_emails'],
				function ( $line ) use ( $email ) {
					return strtolower( $line ) === $email;
				}
			);
		}
		update_option( OrderTrust_Settings::OPTION, $all );

		/**
		 * Fires after a customer is removed from the blocklist from the admin.
		 *
		 * @param string $phone Phone.
		 * @param string $email Email.
		 */
		do_action( 'ordertrust_customer_unblocked', $phone, $email );

		return ! self::is_blocked( $phone, $email );
	}

	/**
	 * Whether this exact phone number is on the list.
	 *
	 * @param string $phone Phone.
	 * @return bool
	 */
	private static function phone_listed( $phone ) {
		$key = OrderTrust_Customer::phone_key( $phone );
		foreach ( OrderTrust_Settings::lines( OrderTrust_Settings::get( 'blocked_phones' ) ) as $line ) {
			if ( OrderTrust_Customer::phone_key( $line ) === $key ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Text without the lines that match.
	 *
	 * @param string   $text  Lines.
	 * @param callable $match Returns true for a line to remove.
	 * @return string
	 */
	private static function without( $text, $match ) {
		$keep = array();
		foreach ( OrderTrust_Settings::lines( $text ) as $line ) {
			if ( ! $match( $line ) ) {
				$keep[] = $line;
			}
		}
		return implode( "\n", $keep );
	}

	/**
	 * Phone and email of a registered customer.
	 *
	 * @param int $user_id User id.
	 * @return array{phone:string,email:string}
	 */
	public static function user_contact( $user_id ) {
		$user  = get_userdata( $user_id );
		$email = (string) get_user_meta( $user_id, 'billing_email', true );
		if ( '' === $email && $user ) {
			$email = $user->user_email;
		}
		return array(
			'phone' => (string) get_user_meta( $user_id, 'billing_phone', true ),
			'email' => $email,
		);
	}
}
