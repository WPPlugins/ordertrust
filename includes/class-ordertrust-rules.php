<?php
/**
 * The checks run on every order.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether an order may be placed.
 */
class OrderTrust_Rules {

	/**
	 * Check an order before it is placed.
	 *
	 * @param array $data {
	 *     @type string $phone          Billing phone.
	 *     @type string $email          Billing email.
	 *     @type string $ip             Customer IP address.
	 *     @type string $payment_method Payment method id.
	 *     @type int    $order_id       Order being placed, if it already exists (block checkout draft).
	 * }
	 * @return true|WP_Error
	 */
	public static function check( $data ) {
		$data = wp_parse_args(
			$data,
			array(
				'phone'          => '',
				'email'          => '',
				'ip'             => '',
				'payment_method' => '',
				'order_id'       => 0,
			)
		);

		if ( ! OrderTrust_Settings::is_on( 'enabled' ) ) {
			return true;
		}

		/**
		 * Skip the checks for an order.
		 *
		 * @param bool  $skip Whether to skip. Default false.
		 * @param array $data Order data.
		 */
		if ( apply_filters( 'ordertrust_skip_checks', false, $data ) ) {
			return true;
		}

		$block_message = OrderTrust_Settings::get( 'block_message' );

		if ( self::is_blocked( $data ) ) {
			return self::error( 'blocked', $block_message, $data );
		}

		if ( OrderTrust_Settings::is_on( 'phone_check' ) && '' !== trim( $data['phone'] ) && ! self::phone_looks_real( $data['phone'] ) ) {
			return self::error( 'phone', __( 'Please enter a valid phone number. We need it to deliver your order.', 'ordertrust' ), $data );
		}

		if ( self::over_limit( $data ) ) {
			return self::error( 'limit', __( 'You have placed several orders in a short time. Please contact us to place another one.', 'ordertrust' ), $data );
		}

		if ( 'cod' === $data['payment_method'] && self::cod_refused( $data['phone'], $data['email'] ) ) {
			return self::error( 'cod', OrderTrust_Settings::get( 'cod_message' ), $data );
		}

		/**
		 * Add your own checks. Return a WP_Error to refuse the order.
		 *
		 * @param true|WP_Error $result Result so far.
		 * @param array         $data   Order data.
		 */
		return apply_filters( 'ordertrust_check_result', true, $data );
	}

	/**
	 * Build an error and let others know an order was refused.
	 *
	 * @param string $code    Reason code.
	 * @param string $message Message for the customer.
	 * @param array  $data    Order data.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $data ) {
		/**
		 * Fires when OrderTrust refuses an order.
		 *
		 * @param string $code Reason: blocked, phone, limit or cod.
		 * @param array  $data Order data.
		 */
		do_action( 'ordertrust_order_refused', $code, $data );
		return new WP_Error( 'ordertrust_' . $code, $message );
	}

	/**
	 * Whether the phone, email or IP is on the blocklist.
	 *
	 * @param array $data Order data.
	 * @return bool
	 */
	public static function is_blocked( $data ) {
		return '' !== self::blocked_by( $data );
	}

	/**
	 * Which blocklist rule matches.
	 *
	 * @param array $data Order data with phone, email and ip.
	 * @return string phone, email, domain, ip, or empty when nothing matches.
	 */
	public static function blocked_by( $data ) {
		$data      = wp_parse_args(
			$data,
			array(
				'phone' => '',
				'email' => '',
				'ip'    => '',
			)
		);
		$phone_key = OrderTrust_Customer::phone_key( $data['phone'] );
		if ( '' !== $phone_key ) {
			foreach ( OrderTrust_Settings::lines( OrderTrust_Settings::get( 'blocked_phones' ) ) as $line ) {
				if ( OrderTrust_Customer::phone_key( $line ) === $phone_key ) {
					return 'phone';
				}
			}
		}

		$email = OrderTrust_Customer::email_key( $data['email'] );
		if ( '' !== $email ) {
			foreach ( OrderTrust_Settings::lines( OrderTrust_Settings::get( 'blocked_emails' ) ) as $line ) {
				$line = strtolower( $line );
				if ( '@' === $line[0] ) {
					if ( substr( $email, -strlen( $line ) ) === $line ) {
						return 'domain';
					}
				} elseif ( $email === $line ) {
					return 'email';
				}
			}
		}

		$ip = trim( (string) $data['ip'] );
		if ( '' !== $ip ) {
			foreach ( OrderTrust_Settings::lines( OrderTrust_Settings::get( 'blocked_ips' ) ) as $line ) {
				if ( '*' === substr( $line, -1 ) ? 0 === strpos( $ip, rtrim( $line, '*' ) ) : $ip === $line ) {
					return 'ip';
				}
			}
		}
		return '';
	}

	/**
	 * Whether a phone number has a believable number of digits and is not one digit repeated.
	 *
	 * @param string $phone Phone.
	 * @return bool
	 */
	public static function phone_looks_real( $phone ) {
		$digits = OrderTrust_Customer::phone_digits( $phone );
		$length = strlen( $digits );
		if ( $length < (int) OrderTrust_Settings::get( 'phone_min_digits' ) || $length > (int) OrderTrust_Settings::get( 'phone_max_digits' ) ) {
			return false;
		}
		// 0000000000, 1111111111 and the like.
		if ( preg_match( '/^(\d)\1+$/', $digits ) ) {
			return false;
		}
		// 0123456789 and 1234567890.
		if ( false !== strpos( '01234567890', $digits ) || false !== strpos( '98765432109', $digits ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether the same phone number or email placed too many orders lately.
	 * The IP address is not counted: offices, universities and mobile networks share one address,
	 * so orders from a shared IP are only flagged to the merchant on the order screen.
	 *
	 * @param array $data Order data.
	 * @return bool
	 */
	public static function over_limit( $data ) {
		$limit = (int) OrderTrust_Settings::get( 'limit_orders' );
		if ( $limit < 1 ) {
			return false;
		}
		// The order being placed is still a draft, and drafts are not counted.
		$since = self::limit_since();
		$count = max(
			OrderTrust_Customer::count_orders( OrderTrust_Customer::META_PHONE, OrderTrust_Customer::phone_key( $data['phone'] ), array(), $since ),
			OrderTrust_Customer::count_orders( OrderTrust_Customer::META_EMAIL, OrderTrust_Customer::email_key( $data['email'] ), array(), $since )
		);
		return $count >= $limit;
	}

	/**
	 * Start of the order-limit window.
	 *
	 * @return int Timestamp.
	 */
	public static function limit_since() {
		return time() - HOUR_IN_SECONDS * max( 1, (int) OrderTrust_Settings::get( 'limit_hours' ) );
	}

	/**
	 * Whether cash on delivery should be refused because of earlier refused orders.
	 *
	 * @param string $phone Phone.
	 * @param string $email Email.
	 * @return bool
	 */
	public static function cod_refused( $phone, $email ) {
		$limit = (int) OrderTrust_Settings::get( 'cod_refused_limit' );
		if ( $limit < 1 || ! OrderTrust_Settings::is_on( 'enabled' ) ) {
			return false;
		}
		return OrderTrust_Customer::cod_hidden( OrderTrust_Customer::history( $phone, $email ) );
	}
}
