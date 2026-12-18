<?php
/**
 * Counts the orders OrderTrust refused, for the Overview tab.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Small, capped statistics stored in one option.
 */
class OrderTrust_Stats {

	const OPTION      = 'ordertrust_stats';
	const KEEP_DAYS   = 30;
	const KEEP_RECENT = 10;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'ordertrust_order_refused', array( __CLASS__, 'record' ), 10, 2 );
	}

	/**
	 * Reasons that stop an order the store would otherwise have shipped and lost money on.
	 * A wrong phone number is usually a typo the customer fixes, so it is not counted as money saved.
	 */
	const SAVING_REASONS = array( 'blocked', 'limit', 'cod' );

	/**
	 * Empty statistics.
	 *
	 * attempts: every refused attempt per day. stopped: distinct customers stopped per day.
	 * saved: distinct customers stopped per day for a reason in SAVING_REASONS.
	 *
	 * @return array
	 */
	private static function blank() {
		return array(
			'total'     => 0,
			'by_reason' => array(
				'blocked' => 0,
				'phone'   => 0,
				'limit'   => 0,
				'cod'     => 0,
			),
			'days'      => array(),
			'stopped'   => array(),
			'saved'     => array(),
			'seen'      => array(
				'day'  => '',
				'keys' => array(),
			),
			'recent'    => array(),
			'since'     => time(),
		);
	}

	/**
	 * Current statistics.
	 *
	 * @return array
	 */
	public static function get() {
		$stats = get_option( self::OPTION, array() );
		return is_array( $stats ) && isset( $stats['total'] ) ? wp_parse_args( $stats, self::blank() ) : self::blank();
	}

	/**
	 * Today in the site's time zone.
	 *
	 * @param int $days_ago Days back.
	 * @return string Y-m-d.
	 */
	private static function day( $days_ago = 0 ) {
		return gmdate( 'Y-m-d', time() + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) - $days_ago * DAY_IN_SECONDS );
	}

	/**
	 * Add one to a per-day counter and keep the last KEEP_DAYS days.
	 *
	 * @param array  $counter Day => count.
	 * @param string $day     Day.
	 * @return array
	 */
	private static function bump( $counter, $day ) {
		$counter         = is_array( $counter ) ? $counter : array();
		$counter[ $day ] = isset( $counter[ $day ] ) ? $counter[ $day ] + 1 : 1;
		ksort( $counter );
		return array_slice( $counter, -self::KEEP_DAYS, null, true );
	}

	/**
	 * A private key for the customer behind an attempt (hashed: no contact data is stored).
	 *
	 * @param array $data Order data.
	 * @return string
	 */
	private static function customer_key( $data ) {
		$phone = OrderTrust_Customer::phone_key( isset( $data['phone'] ) ? $data['phone'] : '' );
		$email = OrderTrust_Customer::email_key( isset( $data['email'] ) ? $data['email'] : '' );
		$ip    = isset( $data['ip'] ) ? trim( (string) $data['ip'] ) : '';
		$id    = '' !== $phone ? 'p' . $phone : ( '' !== $email ? 'e' . $email : 'i' . $ip );
		return substr( md5( $id ), 0, 12 );
	}

	/**
	 * Record one refused attempt.
	 *
	 * @param string $code Reason: blocked, phone, limit or cod.
	 * @param array  $data Order data.
	 */
	public static function record( $code, $data ) {
		$stats = self::get();
		$day   = self::day();
		++$stats['total'];
		if ( isset( $stats['by_reason'][ $code ] ) ) {
			++$stats['by_reason'][ $code ];
		}
		$stats['days'] = self::bump( $stats['days'], $day );

		// The same customer trying again the same day is one stopped customer, not many.
		if ( $stats['seen']['day'] !== $day ) {
			$stats['seen'] = array(
				'day'  => $day,
				'keys' => array(),
			);
		}
		$key    = self::customer_key( $data );
		$saving = in_array( $code, self::SAVING_REASONS, true );
		if ( ! isset( $stats['seen']['keys'][ $key ] ) ) {
			$stats['seen']['keys'][ $key ] = 0;
			$stats['stopped']              = self::bump( $stats['stopped'], $day );
		}
		if ( $saving && ! $stats['seen']['keys'][ $key ] ) {
			$stats['seen']['keys'][ $key ] = 1;
			$stats['saved']                = self::bump( $stats['saved'], $day );
		}

		array_unshift(
			$stats['recent'],
			array(
				'time'   => time(),
				'reason' => $code,
				'phone'  => self::mask_phone( isset( $data['phone'] ) ? $data['phone'] : '' ),
				'email'  => self::mask_email( isset( $data['email'] ) ? $data['email'] : '' ),
			)
		);
		$stats['recent'] = array_slice( $stats['recent'], 0, self::KEEP_RECENT );

		update_option( self::OPTION, $stats, false );
	}

	/**
	 * Sum of a per-day counter over the last N days.
	 *
	 * @param int    $days    Days.
	 * @param string $counter attempts, stopped or saved.
	 * @return int
	 */
	public static function last_days( $days, $counter = 'stopped' ) {
		$stats = self::get();
		$map   = array(
			'attempts' => 'days',
			'stopped'  => 'stopped',
			'saved'    => 'saved',
		);
		$data  = isset( $map[ $counter ] ) && is_array( $stats[ $map[ $counter ] ] ) ? $stats[ $map[ $counter ] ] : array();
		$from  = self::day( $days - 1 );
		$sum   = 0;
		foreach ( $data as $day => $count ) {
			if ( $day >= $from ) {
				$sum += (int) $count;
			}
		}
		return $sum;
	}

	/**
	 * Customers stopped on each of the last N days, oldest first.
	 *
	 * @param int $days Days.
	 * @return array Day (Y-m-d) => count.
	 */
	public static function series( $days ) {
		$stats  = self::get();
		$series = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day            = self::day( $i );
			$series[ $day ] = isset( $stats['stopped'][ $day ] ) ? (int) $stats['stopped'][ $day ] : 0;
		}
		return $series;
	}

	/**
	 * Keep only the last 4 digits of a phone number.
	 *
	 * @param string $phone Phone.
	 * @return string
	 */
	public static function mask_phone( $phone ) {
		$digits = OrderTrust_Customer::phone_digits( $phone );
		if ( '' === $digits ) {
			return '';
		}
		return '••• ' . substr( $digits, -4 );
	}

	/**
	 * Keep the first letter and the domain of an email.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function mask_email( $email ) {
		$email = OrderTrust_Customer::email_key( $email );
		$at    = strpos( $email, '@' );
		if ( false === $at || 0 === $at ) {
			return '';
		}
		return substr( $email, 0, 1 ) . '•••' . substr( $email, $at );
	}
}
