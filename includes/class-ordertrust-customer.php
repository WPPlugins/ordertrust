<?php
/**
 * Customer identity and order history.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes phones and emails, stamps them on orders and reads a customer's history.
 */
class OrderTrust_Customer {

	const META_PHONE = '_ordertrust_phone';
	const META_EMAIL = '_ordertrust_email';
	const STATUS     = 'ot-refused';

	/**
	 * Per-request cache: "p:<phone key>" or "e:<email key>" => array( order id => status ).
	 *
	 * @var array
	 */
	private static $orders = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_before_order_object_save', array( __CLASS__, 'stamp_order' ) );
		add_action( 'woocommerce_after_order_object_save', array( __CLASS__, 'flush' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'flush' ) );
		add_action( 'init', array( __CLASS__, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_status' ) );
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( __CLASS__, 'legacy_meta_query' ), 10, 2 );
	}

	/**
	 * The legacy (posts) order store ignores meta_query in wc_get_orders(), so pass it on.
	 * The HPOS store reads meta_query itself.
	 *
	 * @param array $query      WP_Query arguments.
	 * @param array $query_vars wc_get_orders() arguments.
	 * @return array
	 */
	public static function legacy_meta_query( $query, $query_vars ) {
		if ( ! empty( $query_vars['ordertrust_meta_query'] ) ) {
			$query['meta_query']   = isset( $query['meta_query'] ) && is_array( $query['meta_query'] ) ? $query['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$query['meta_query'][] = $query_vars['ordertrust_meta_query'];
		}
		return $query;
	}

	/**
	 * A phone number as a key that ignores formatting and country prefixes:
	 * digits only, then the last 9 digits.
	 *
	 * @param string $phone Phone as typed.
	 * @return string Empty when there are no digits.
	 */
	public static function phone_key( $phone ) {
		$digits = preg_replace( '/\D+/', '', self::latin_digits( (string) $phone ) );
		if ( strlen( $digits ) > 9 ) {
			$digits = substr( $digits, -9 );
		}
		return $digits;
	}

	/**
	 * All digits of a phone number, Arabic-Indic digits included.
	 *
	 * @param string $phone Phone as typed.
	 * @return string
	 */
	public static function phone_digits( $phone ) {
		return preg_replace( '/\D+/', '', self::latin_digits( (string) $phone ) );
	}

	/**
	 * Turn Arabic-Indic and Persian digits into 0-9.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function latin_digits( $text ) {
		$from = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		$to   = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		return str_replace( $from, $to, $text );
	}

	/**
	 * An email as a key.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function email_key( $email ) {
		return strtolower( trim( (string) $email ) );
	}

	/**
	 * Save the normalized phone and email on every order, so history lookups are one query.
	 *
	 * @param WC_Order $order Order being saved.
	 */
	public static function stamp_order( $order ) {
		if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
			return;
		}
		$phone = self::phone_key( $order->get_billing_phone() );
		$email = self::email_key( $order->get_billing_email() );
		if ( $order->get_meta( self::META_PHONE ) !== $phone ) {
			$order->update_meta_data( self::META_PHONE, $phone );
		}
		if ( $order->get_meta( self::META_EMAIL ) !== $email ) {
			$order->update_meta_data( self::META_EMAIL, $email );
		}
	}

	/**
	 * Register the "Refused delivery" order status.
	 */
	public static function register_status() {
		register_post_status(
			'wc-' . self::STATUS,
			array(
				'label'                     => _x( 'Refused delivery', 'Order status', 'ordertrust' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'Refused delivery <span class="count">(%s)</span>', 'Refused delivery <span class="count">(%s)</span>', 'ordertrust' ),
			)
		);
	}

	/**
	 * Add the status to WooCommerce's list, after Cancelled.
	 *
	 * @param array $statuses Order statuses.
	 * @return array
	 */
	public static function add_status( $statuses ) {
		$out = array();
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-cancelled' === $key ) {
				$out[ 'wc-' . self::STATUS ] = _x( 'Refused delivery', 'Order status', 'ordertrust' );
			}
		}
		if ( ! isset( $out[ 'wc-' . self::STATUS ] ) ) {
			$out[ 'wc-' . self::STATUS ] = _x( 'Refused delivery', 'Order status', 'ordertrust' );
		}
		return $out;
	}

	/**
	 * Count orders that match a phone or email key.
	 *
	 * @param string   $meta_key  META_PHONE or META_EMAIL.
	 * @param string   $value     Key value.
	 * @param string[] $statuses  Statuses without the wc- prefix; empty for all real statuses.
	 * @param int      $since     Only orders created after this timestamp; 0 for all.
	 * @return int
	 */
	public static function count_orders( $meta_key, $value, $statuses = array(), $since = 0 ) {
		if ( '' === $value ) {
			return 0;
		}
		$args = array(
			'limit'    => 1,
			'paginate' => true,
			'return'   => 'ids',
			'type'     => 'shop_order',
			'status'   => $statuses ? $statuses : self::real_statuses(),
		);
		$meta_clause = array(
			'key'   => $meta_key,
			'value' => $value,
		);
		if ( self::uses_hpos() ) {
			$args['meta_query'] = array( $meta_clause ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		} else {
			// Read by legacy_meta_query(): the posts store does not accept meta_query here.
			$args['ordertrust_meta_query'] = $meta_clause;
		}
		if ( $since ) {
			$args['date_created'] = '>' . $since;
		}
		$result = wc_get_orders( $args );
		return is_object( $result ) ? (int) $result->total : 0;
	}

	/**
	 * Whether orders are kept in the HPOS tables.
	 *
	 * @return bool
	 */
	public static function uses_hpos() {
		return class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Every order status a placed order can have (drafts are left out).
	 *
	 * @return string[]
	 */
	public static function real_statuses() {
		return array_map( array( __CLASS__, 'strip_prefix' ), array_keys( wc_get_order_statuses() ) );
	}

	/**
	 * Remove the wc- prefix.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function strip_prefix( $status ) {
		return 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
	}

	/**
	 * Orders in one status, for the whole store.
	 *
	 * @param string $status Status without the wc- prefix.
	 * @return int
	 */
	public static function count_status( $status ) {
		$result = wc_get_orders(
			array(
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
				'type'     => 'shop_order',
				'status'   => array( $status ),
			)
		);
		return is_object( $result ) ? (int) $result->total : 0;
	}

	/**
	 * Forget the cached histories (an order was saved).
	 */
	public static function flush() {
		self::$orders = array();
	}

	/**
	 * Load the orders of many customers with one query, so a list of orders
	 * does not run one query per row.
	 *
	 * @param array[] $contacts Items with phone and email.
	 */
	public static function prime( $contacts ) {
		$phones = array();
		$emails = array();
		foreach ( (array) $contacts as $contact ) {
			$phone = self::phone_key( isset( $contact['phone'] ) ? $contact['phone'] : '' );
			$email = self::email_key( isset( $contact['email'] ) ? $contact['email'] : '' );
			if ( '' !== $phone && ! isset( self::$orders[ 'p:' . $phone ] ) ) {
				$phones[ $phone ] = $phone;
			}
			if ( '' !== $email && ! isset( self::$orders[ 'e:' . $email ] ) ) {
				$emails[ $email ] = $email;
			}
		}
		if ( ! $phones && ! $emails ) {
			return;
		}
		foreach ( $phones as $phone ) {
			self::$orders[ 'p:' . $phone ] = array();
		}
		foreach ( $emails as $email ) {
			self::$orders[ 'e:' . $email ] = array();
		}
		foreach ( self::query_orders( array_values( $phones ), array_values( $emails ) ) as $row ) {
			$prefix = self::META_PHONE === $row->meta_key ? 'p:' : 'e:';
			self::$orders[ $prefix . $row->meta_value ][ (int) $row->id ] = $row->status;
		}
	}

	/**
	 * Orders (id, status) stamped with any of the phone or email keys.
	 *
	 * @param string[] $phones Phone keys.
	 * @param string[] $emails Email keys.
	 * @return object[] Rows with id, status, meta_key and meta_value.
	 */
	private static function query_orders( $phones, $emails ) {
		global $wpdb;
		if ( self::uses_hpos() ) {
			$orders = $wpdb->prefix . 'wc_orders';
			$meta   = $wpdb->prefix . 'wc_orders_meta';
			$select = "SELECT o.id AS id, o.status AS status, m.meta_key AS meta_key, m.meta_value AS meta_value FROM {$orders} o INNER JOIN {$meta} m ON m.order_id = o.id WHERE o.type = 'shop_order'";
		} else {
			$select = "SELECT p.ID AS id, p.post_status AS status, m.meta_key AS meta_key, m.meta_value AS meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = 'shop_order'";
		}
		$where = array();
		$args  = array();
		foreach ( array(
			self::META_PHONE => $phones,
			self::META_EMAIL => $emails,
		) as $key => $values ) {
			if ( $values ) {
				$where[] = '( m.meta_key = %s AND m.meta_value IN (' . implode( ',', array_fill( 0, count( $values ), '%s' ) ) . ') )';
				$args[]  = $key;
				$args    = array_merge( $args, $values );
			}
		}
		$sql = $select . ' AND ( ' . implode( ' OR ', $where ) . ' )';
		// One indexed query for a whole page of customers; the result is cached for the request in self::$orders.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names come from $wpdb and every value is a %s placeholder passed to prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * A customer's history: every order with the same phone number or the same email.
	 *
	 * @param string        $phone Phone as typed.
	 * @param string        $email Email.
	 * @param WC_Order|null $skip  Order to leave out of the counts (the order being looked at).
	 * @return array{total:int,completed:int,refused:int,cancelled:int}
	 */
	public static function history( $phone, $email, $skip = null ) {
		$phone_key = self::phone_key( $phone );
		$email_key = self::email_key( $email );
		$history   = array(
			'total'     => 0,
			'completed' => 0,
			'refused'   => 0,
			'cancelled' => 0,
		);
		if ( '' === $phone_key && '' === $email_key ) {
			return $history;
		}
		self::prime(
			array(
				array(
					'phone' => $phone,
					'email' => $email,
				),
			)
		);

		$orders = array();
		if ( '' !== $phone_key ) {
			$orders = self::$orders[ 'p:' . $phone_key ];
		}
		if ( '' !== $email_key ) {
			$orders += self::$orders[ 'e:' . $email_key ];
		}
		if ( $skip instanceof WC_Order ) {
			unset( $orders[ $skip->get_id() ] );
		}

		$real    = array_flip( array_keys( wc_get_order_statuses() ) );
		$buckets = array(
			'wc-completed'      => 'completed',
			'wc-' . self::STATUS => 'refused',
			'wc-cancelled'      => 'cancelled',
		);
		foreach ( $orders as $status ) {
			if ( ! isset( $real[ $status ] ) ) {
				continue;
			}
			++$history['total'];
			if ( isset( $buckets[ $status ] ) ) {
				++$history[ $buckets[ $status ] ];
			}
		}
		return $history;
	}

	/**
	 * Refused deliveries of a customer (same phone number or same email).
	 *
	 * @param string $phone Phone.
	 * @param string $email Email.
	 * @return int
	 */
	public static function refused_count( $phone, $email ) {
		$history = self::history( $phone, $email );
		return $history['refused'];
	}

	/**
	 * Whether a history is enough to hide cash on delivery.
	 *
	 * @param array $history From history().
	 * @return bool
	 */
	public static function cod_hidden( $history ) {
		$limit = (int) OrderTrust_Settings::get( 'cod_refused_limit' );
		return $limit > 0 && $history['refused'] >= $limit;
	}

	/**
	 * Trust level from a history. A customer whose cash on delivery is hidden is always risky.
	 *
	 * @param array $history From history().
	 * @return string new, trusted or risky
	 */
	public static function level( $history ) {
		if ( $history['refused'] > 0 && ( self::cod_hidden( $history ) || $history['refused'] >= $history['completed'] ) ) {
			return 'risky';
		}
		if ( $history['completed'] > 0 ) {
			return 'trusted';
		}
		return 'new';
	}

	/**
	 * Recent orders from one IP address.
	 *
	 * @param string $ip    IP address.
	 * @param int    $since Timestamp.
	 * @param int    $skip  Order id to leave out.
	 * @return int
	 */
	public static function count_ip( $ip, $since, $skip = 0 ) {
		$ip = trim( (string) $ip );
		if ( '' === $ip ) {
			return 0;
		}
		$ids = wc_get_orders(
			array(
				'limit'               => 50,
				'return'              => 'ids',
				'type'                => 'shop_order',
				'status'              => self::real_statuses(),
				'customer_ip_address' => $ip,
				'date_created'        => '>' . $since,
			)
		);
		return count( array_diff( array_map( 'intval', (array) $ids ), array( (int) $skip ) ) );
	}
}
