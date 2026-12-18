<?php
/**
 * Reads the orders placed before OrderTrust was installed, so customers have a history from day one.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stamps the phone and email keys on earlier orders, in small background batches.
 */
class OrderTrust_Backfill {

	const OPTION = 'ordertrust_backfill';
	const HOOK   = 'ordertrust_backfill';
	const GROUP  = 'ordertrust';
	const BATCH  = 100;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_start' ) );
	}

	/**
	 * Whether every earlier order has been read.
	 *
	 * @return bool
	 */
	public static function is_done() {
		return 'done' === get_option( self::OPTION );
	}

	/**
	 * Queue the first batch once, after the plugin is installed or updated.
	 */
	public static function maybe_start() {
		if ( self::is_done() || ! function_exists( 'as_enqueue_async_action' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::HOOK, null, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Query arguments for orders that have no OrderTrust keys yet.
	 *
	 * @param int $limit Orders per page.
	 * @return array
	 */
	private static function query( $limit ) {
		$args   = array(
			'limit'    => $limit,
			'return'   => 'ids',
			'type'     => 'shop_order',
			'status'   => OrderTrust_Customer::real_statuses(),
			'orderby'  => 'ID',
			'order'    => 'ASC',
			'paginate' => true,
		);
		$clause = array(
			'key'     => OrderTrust_Customer::META_PHONE,
			'compare' => 'NOT EXISTS',
		);
		if ( OrderTrust_Customer::uses_hpos() ) {
			$args['meta_query'] = array( $clause ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		} else {
			// Read by OrderTrust_Customer::legacy_meta_query().
			$args['ordertrust_meta_query'] = $clause;
		}
		return $args;
	}

	/**
	 * Earlier orders still to read.
	 *
	 * @return int
	 */
	public static function remaining() {
		$result = wc_get_orders( self::query( 1 ) );
		return is_object( $result ) ? (int) $result->total : 0;
	}

	/**
	 * Read one batch, then queue the next one until none are left.
	 */
	public static function run() {
		$result = wc_get_orders( self::query( self::BATCH ) );
		$ids    = is_object( $result ) ? array_map( 'intval', $result->orders ) : array();

		// Stop if the same batch comes back (an order that cannot be saved), so this never loops.
		$first = $ids ? $ids[0] : 0;
		if ( ! $ids || (int) get_option( self::OPTION ) === $first ) {
			update_option( self::OPTION, 'done', false );
			OrderTrust_Customer::flush();
			return;
		}

		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order ) {
				continue;
			}
			// Saved even when empty, so the order is not read again.
			$order->update_meta_data( OrderTrust_Customer::META_PHONE, OrderTrust_Customer::phone_key( $order->get_billing_phone() ) );
			$order->update_meta_data( OrderTrust_Customer::META_EMAIL, OrderTrust_Customer::email_key( $order->get_billing_email() ) );
			$order->save_meta_data();
		}
		OrderTrust_Customer::flush();

		if ( count( $ids ) < self::BATCH ) {
			update_option( self::OPTION, 'done', false );
			return;
		}
		update_option( self::OPTION, $first, false );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Progress line on the Overview tab while earlier orders are being read.
	 */
	public static function notice() {
		if ( self::is_done() ) {
			return;
		}
		$left = self::remaining();
		if ( ! $left ) {
			return;
		}
		printf(
			'<div class="ot-note">%s</div>',
			esc_html(
				sprintf(
					/* translators: %s: number of orders */
					__( 'Reading your earlier orders so every customer has a history. Orders left: %s', 'ordertrust' ),
					number_format_i18n( $left )
				)
			)
		);
	}
}
