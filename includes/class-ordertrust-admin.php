<?php
/**
 * Orders screen: trust column, customer box and the block button.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens for orders.
 */
class OrderTrust_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		// Orders list, both storage modes.
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'add_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_column_legacy' ), 20, 2 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'add_column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'render_column' ), 20, 2 );

		// Bulk actions: refused delivery, block and unblock customers.
		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_actions' ), 20 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_actions' ), 20 );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'handle_bulk' ), 10, 3 );

		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ), 30 );
		add_action( 'admin_post_ordertrust_block', array( __CLASS__, 'handle_block' ) );
		add_action( 'admin_post_ordertrust_unblock', array( __CLASS__, 'handle_block' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'admin_post_ordertrust_restock', array( __CLASS__, 'handle_restock' ) );

		// Load the history of every customer on a page of orders with one query.
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( __CLASS__, 'mark_list_query' ) );
		add_filter( 'woocommerce_order_query', array( __CLASS__, 'prime_list' ), 10, 2 );
		add_action( 'manage_posts_extra_tablenav', array( __CLASS__, 'prime_legacy_list' ) );

		add_action( 'woocommerce_order_status_' . OrderTrust_Customer::STATUS, array( __CLASS__, 'on_refused' ), 10, 2 );
	}

	/**
	 * Add the Trust column after the status column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out['ordertrust'] = __( 'Trust', 'ordertrust' );
			}
		}
		if ( ! isset( $out['ordertrust'] ) ) {
			$out['ordertrust'] = __( 'Trust', 'ordertrust' );
		}
		return $out;
	}

	/**
	 * Tag the HPOS orders list query, so prime_list() knows which results to read.
	 *
	 * @param array $args wc_get_orders() arguments.
	 * @return array
	 */
	public static function mark_list_query( $args ) {
		$args['ordertrust_list'] = true;
		return $args;
	}

	/**
	 * Load the histories of the customers on the HPOS orders list.
	 *
	 * @param mixed $results Query results.
	 * @param array $args    Query arguments.
	 * @return mixed
	 */
	public static function prime_list( $results, $args ) {
		if ( empty( $args['ordertrust_list'] ) ) {
			return $results;
		}
		$orders = is_object( $results ) && isset( $results->orders ) ? $results->orders : $results;
		self::prime_orders( is_array( $orders ) ? $orders : array() );
		return $results;
	}

	/**
	 * Load the histories of the customers on the legacy orders list.
	 *
	 * @param string $which top or bottom.
	 */
	public static function prime_legacy_list( $which ) {
		global $wp_query;
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'top' !== $which || ! $screen || 'edit-shop_order' !== $screen->id || empty( $wp_query->posts ) ) {
			return;
		}
		self::prime_orders( array_map( 'wc_get_order', wp_list_pluck( $wp_query->posts, 'ID' ) ) );
	}

	/**
	 * Load the histories of the customers of some orders.
	 *
	 * @param array $orders Orders.
	 */
	private static function prime_orders( $orders ) {
		$contacts = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof WC_Order ) {
				$contacts[] = array(
					'phone' => $order->get_billing_phone(),
					'email' => $order->get_billing_email(),
				);
			}
		}
		OrderTrust_Customer::prime( $contacts );
	}

	/**
	 * Column on the legacy (posts) orders screen.
	 *
	 * @param string $column  Column id.
	 * @param int    $post_id Order id.
	 */
	public static function render_column_legacy( $column, $post_id ) {
		if ( 'ordertrust' === $column ) {
			self::render_column( $column, wc_get_order( $post_id ) );
		}
	}

	/**
	 * Column on the HPOS orders screen.
	 *
	 * @param string   $column Column id.
	 * @param WC_Order $order  Order.
	 */
	public static function render_column( $column, $order ) {
		if ( 'ordertrust' !== $column || ! $order instanceof WC_Order ) {
			return;
		}
		echo self::badge( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		if ( current_user_can( 'manage_woocommerce' ) && self::has_contact( $order ) ) {
			$blocked = self::order_blocked( $order );
			printf(
				'<br><a class="ordertrust-quick" href="%1$s">%2$s</a>',
				esc_url( self::action_url( $blocked ? 'unblock' : 'block', $order->get_id() ) ),
				$blocked ? esc_html__( 'Unblock', 'ordertrust' ) : esc_html__( 'Block', 'ordertrust' )
			);
		}
	}

	/**
	 * Whether an order has a phone or email to block.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function has_contact( $order ) {
		return '' !== OrderTrust_Customer::phone_key( $order->get_billing_phone() ) || is_email( $order->get_billing_email() );
	}

	/**
	 * Whether the order's customer is on the blocklist (phone or email).
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function order_blocked( $order ) {
		return OrderTrust_Blocklist::is_blocked( $order->get_billing_phone(), $order->get_billing_email() );
	}

	/**
	 * Link that blocks or unblocks the customer of one order.
	 *
	 * @param string $op       block or unblock.
	 * @param int    $order_id Order id.
	 * @return string
	 */
	private static function action_url( $op, $order_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'ordertrust_' . $op,
					'order_id' => $order_id,
				),
				admin_url( 'admin-post.php' )
			),
			'ordertrust_' . $op . '_' . $order_id
		);
	}

	/**
	 * Badge with the customer's history.
	 *
	 * @param WC_Order $order Order.
	 * @return string HTML.
	 */
	public static function badge( $order ) {
		$history = OrderTrust_Customer::history( $order->get_billing_phone(), $order->get_billing_email(), $order );
		$level   = OrderTrust_Customer::level( $history );
		if ( '' !== self::blocked_by( $order ) ) {
			$level = 'blocked';
		}

		$labels = array(
			'new'     => __( 'New', 'ordertrust' ),
			'trusted' => __( 'Trusted', 'ordertrust' ),
			'risky'   => __( 'Risky', 'ordertrust' ),
			'blocked' => __( 'Blocked', 'ordertrust' ),
		);

		$title = sprintf(
			/* translators: 1: earlier orders, 2: delivered, 3: refused, 4: cancelled */
			__( 'Earlier orders: %1$d · Delivered: %2$d · Refused: %3$d · Cancelled: %4$d', 'ordertrust' ),
			$history['total'],
			$history['completed'],
			$history['refused'],
			$history['cancelled']
		);

		return sprintf(
			'<span class="ordertrust-badge ordertrust-%1$s" title="%2$s">%3$s</span> <small class="ordertrust-counts">✓ %4$d · ✗ %5$d</small>',
			esc_attr( $level ),
			esc_attr( $title ),
			esc_html( $labels[ $level ] ),
			(int) $history['completed'],
			(int) $history['refused']
		);
	}

	/**
	 * Which blocklist rule matches an order's customer.
	 *
	 * @param WC_Order $order Order.
	 * @return string phone, email, domain, ip or empty.
	 */
	private static function blocked_by( $order ) {
		return OrderTrust_Rules::blocked_by(
			array(
				'phone' => $order->get_billing_phone(),
				'email' => $order->get_billing_email(),
				'ip'    => $order->get_customer_ip_address(),
			)
		);
	}

	/**
	 * Why OrderTrust treats a customer the way it does, in plain words for the merchant.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $history Customer history without this order.
	 * @return string[]
	 */
	public static function reasons( $order, $history ) {
		$reasons = array();
		$rules   = array(
			'phone'  => __( 'The phone number is on the blocklist.', 'ordertrust' ),
			'email'  => __( 'The email is on the blocklist.', 'ordertrust' ),
			'domain' => __( 'The email domain is on the blocklist.', 'ordertrust' ),
			'ip'     => __( 'The IP address is on the blocklist.', 'ordertrust' ),
		);
		$rule    = self::blocked_by( $order );
		if ( isset( $rules[ $rule ] ) ) {
			$reasons[] = $rules[ $rule ];
		}
		if ( OrderTrust_Settings::is_on( 'enabled' ) && OrderTrust_Customer::cod_hidden( $history ) ) {
			/* translators: %s: number of refused deliveries */
			$reasons[] = sprintf( __( 'Cash on delivery is hidden for this customer. Refused deliveries with the same phone number or email: %s', 'ordertrust' ), number_format_i18n( $history['refused'] ) );
		}
		$hours = max( 1, (int) OrderTrust_Settings::get( 'limit_hours' ) );
		$ip    = OrderTrust_Customer::count_ip( $order->get_customer_ip_address(), OrderTrust_Rules::limit_since(), $order->get_id() );
		if ( $ip >= max( 1, (int) OrderTrust_Settings::get( 'limit_orders' ) ) ) {
			$reasons[] = sprintf(
				/* translators: 1: number of orders, 2: number of hours */
				__( 'Other orders from the same IP address in the last %2$s hours: %1$s. This can be a shared network, such as an office or a mobile carrier, so it is not blocked.', 'ordertrust' ),
				number_format_i18n( $ip ),
				number_format_i18n( $hours )
			);
		}
		return $reasons;
	}

	/**
	 * Whether "Return items to stock" can run on an order: stock was reduced and not returned yet.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function can_restock( $order ) {
		if ( 'yes' !== get_option( 'woocommerce_manage_stock' ) ) {
			return false;
		}
		foreach ( $order->get_items() as $item ) {
			if ( $item->is_type( 'line_item' ) && $item->get_meta( '_reduced_stock', true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return the items of a refused order to stock (once: WooCommerce clears the reduced amount per item).
	 *
	 * @param WC_Order $order Order.
	 * @return bool Whether stock was returned.
	 */
	public static function restock( $order ) {
		if ( ! self::can_restock( $order ) ) {
			return false;
		}
		wc_increase_stock_levels( $order );
		$order->add_order_note( __( 'OrderTrust: items returned to stock after the refused delivery.', 'ordertrust' ) );
		return true;
	}

	/**
	 * "Return items to stock" button handler.
	 */
	public static function handle_restock() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified on the next line.
		check_admin_referer( 'ordertrust_restock_' . $order_id );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ordertrust' ) );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'ordertrust' ) );
		}
		$done = self::restock( $order );
		$back = wp_get_referer() ? wp_get_referer() : $order->get_edit_order_url();
		wp_safe_redirect( add_query_arg( 'ordertrust_restocked', $done ? 1 : 0, remove_query_arg( 'ordertrust_restocked', $back ) ) );
		exit;
	}

	/**
	 * Bulk action "Change status to Refused delivery".
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions[ 'mark_' . OrderTrust_Customer::STATUS ] = __( 'Change status to refused delivery', 'ordertrust' );
		if ( current_user_can( 'manage_woocommerce' ) ) {
			$actions['ordertrust_block']   = __( 'Block customers', 'ordertrust' );
			$actions['ordertrust_unblock'] = __( 'Unblock customers', 'ordertrust' );
		}
		return $actions;
	}

	/**
	 * Block or unblock the customers of the selected orders.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Bulk action.
	 * @param array  $ids      Order ids.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'ordertrust_block', 'ordertrust_unblock' ), true ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return $redirect;
		}
		$contacts = array();
		foreach ( (array) $ids as $id ) {
			$order = wc_get_order( absint( $id ) );
			if ( $order ) {
				$contacts[] = array(
					'phone' => $order->get_billing_phone(),
					'email' => $order->get_billing_email(),
					'order' => $order,
				);
			}
		}
		return self::apply( 'ordertrust_block' === $action ? 'block' : 'unblock', $contacts, $redirect );
	}

	/**
	 * Block or unblock a list of customers and build the redirect with the result counts.
	 * Used by the orders and the users screens.
	 *
	 * @param string $op       block or unblock.
	 * @param array  $contacts Items with phone, email and optional order.
	 * @param string $redirect Redirect URL.
	 * @return string
	 */
	public static function apply( $op, $contacts, $redirect ) {
		$done    = 0;
		$skipped = 0;
		$still   = 0;
		$seen    = array();
		foreach ( $contacts as $contact ) {
			$key = OrderTrust_Customer::phone_key( $contact['phone'] ) . '|' . OrderTrust_Customer::email_key( $contact['email'] );
			if ( '|' === $key ) {
				++$skipped;
				continue;
			}
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			if ( 'block' === $op ) {
				if ( OrderTrust_Blocklist::block( $contact['phone'], $contact['email'] ) ) {
					++$done;
					if ( ! empty( $contact['order'] ) ) {
						$contact['order']->add_order_note( __( 'OrderTrust: customer added to the blocklist.', 'ordertrust' ) );
					}
				} else {
					++$skipped;
				}
			} elseif ( OrderTrust_Blocklist::unblock( $contact['phone'], $contact['email'] ) ) {
				++$done;
				if ( ! empty( $contact['order'] ) ) {
					$contact['order']->add_order_note( __( 'OrderTrust: customer removed from the blocklist.', 'ordertrust' ) );
				}
			} else {
				++$still;
			}
		}
		$redirect = remove_query_arg( array( 'ordertrust_blocked', 'ordertrust_unblocked', 'ordertrust_skipped', 'ordertrust_still' ), $redirect );
		return add_query_arg(
			array_filter(
				array(
					'ordertrust_' . $op . 'ed' => $done,
					'ordertrust_skipped'       => $skipped,
					'ordertrust_still'         => $still,
				)
			),
			$redirect
		);
	}

	/**
	 * Customer box on the order screen.
	 */
	public static function add_meta_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'ordertrust', __( 'OrderTrust', 'ordertrust' ), array( __CLASS__, 'render_meta_box' ), $screen, 'side', 'high' );
	}

	/**
	 * Print the customer box.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post (legacy) or order (HPOS).
	 */
	public static function render_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$history = OrderTrust_Customer::history( $order->get_billing_phone(), $order->get_billing_email(), $order );

		echo '<p>' . self::badge( $order ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo '<ul class="ordertrust-history">';
		printf( '<li>%s <strong>%d</strong></li>', esc_html__( 'Earlier orders:', 'ordertrust' ), (int) $history['total'] );
		printf( '<li>%s <strong>%d</strong></li>', esc_html__( 'Delivered:', 'ordertrust' ), (int) $history['completed'] );
		printf( '<li>%s <strong>%d</strong></li>', esc_html__( 'Refused delivery:', 'ordertrust' ), (int) $history['refused'] );
		printf( '<li>%s <strong>%d</strong></li>', esc_html__( 'Cancelled:', 'ordertrust' ), (int) $history['cancelled'] );
		echo '</ul>';

		$reasons = self::reasons( $order, $history );
		if ( $reasons ) {
			echo '<ul class="ordertrust-reasons">';
			foreach ( $reasons as $reason ) {
				echo '<li>' . esc_html( $reason ) . '</li>';
			}
			echo '</ul>';
		}

		if ( $order->has_status( OrderTrust_Customer::STATUS ) && self::can_restock( $order ) ) {
			printf(
				'<p><a href="%1$s" class="button">%2$s</a></p><p class="description">%3$s</p>',
				esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'ordertrust_restock', 'order_id' => $order->get_id() ), admin_url( 'admin-post.php' ) ), 'ordertrust_restock_' . $order->get_id() ) ),
				esc_html__( 'Return items to stock', 'ordertrust' ),
				esc_html__( 'Use it when the parcel is back with you. It runs once.', 'ordertrust' )
			);
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! self::has_contact( $order ) ) {
			return;
		}
		if ( self::order_blocked( $order ) ) {
			printf(
				'<p><a href="%1$s" class="button">%2$s</a></p><p class="description">%3$s</p>',
				esc_url( self::action_url( 'unblock', $order->get_id() ) ),
				esc_html__( 'Unblock this customer', 'ordertrust' ),
				esc_html__( 'Removes the phone number and email from the blocklist.', 'ordertrust' )
			);
			return;
		}
		printf(
			'<p><a href="%1$s" class="button">%2$s</a></p><p class="description">%3$s</p>',
			esc_url( self::action_url( 'block', $order->get_id() ) ),
			esc_html__( 'Block this customer', 'ordertrust' ),
			esc_html__( 'Adds the phone number and email to the blocklist. You can remove them in WooCommerce → OrderTrust.', 'ordertrust' )
		);
	}

	/**
	 * Block / Unblock link handler (order screen and orders list).
	 */
	public static function handle_block() {
		$op       = ( isset( $_GET['action'] ) && 'ordertrust_unblock' === $_GET['action'] ) ? 'unblock' : 'block'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified on the next line.
		check_admin_referer( 'ordertrust_' . $op . '_' . $order_id );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ordertrust' ) );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'ordertrust' ) );
		}
		$back = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=wc-orders' );
		$back = self::apply(
			$op,
			array(
				array(
					'phone' => $order->get_billing_phone(),
					'email' => $order->get_billing_email(),
					'order' => $order,
				),
			),
			$back
		);
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * When an order is marked "Refused delivery".
	 *
	 * @param int      $order_id Order id.
	 * @param WC_Order $order    Order.
	 */
	public static function on_refused( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( OrderTrust_Settings::is_on( 'block_on_refused' ) ) {
			OrderTrust_Settings::add_to_list( 'blocked_phones', $order->get_billing_phone() );
		}
		if ( OrderTrust_Settings::is_on( 'restock_refused' ) ) {
			self::restock( $order );
		}
		/**
		 * Fires when an order is marked "Refused delivery".
		 *
		 * @param WC_Order $order Order.
		 */
		do_action( 'ordertrust_order_marked_refused', $order );
	}

	/**
	 * Result notices after blocking or unblocking.
	 */
	public static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$count = function ( $key ) {
			return isset( $_GET[ $key ] ) ? absint( $_GET[ $key ] ) : 0;
		};
		$messages = array();
		if ( $count( 'ordertrust_blocked' ) ) {
			/* translators: %s: number of customers */
			$messages[] = array( 'success', sprintf( _n( '%s customer added to the blocklist.', '%s customers added to the blocklist.', $count( 'ordertrust_blocked' ), 'ordertrust' ), number_format_i18n( $count( 'ordertrust_blocked' ) ) ) );
		}
		if ( $count( 'ordertrust_unblocked' ) ) {
			/* translators: %s: number of customers */
			$messages[] = array( 'success', sprintf( _n( '%s customer removed from the blocklist.', '%s customers removed from the blocklist.', $count( 'ordertrust_unblocked' ), 'ordertrust' ), number_format_i18n( $count( 'ordertrust_unblocked' ) ) ) );
		}
		if ( $count( 'ordertrust_still' ) ) {
			/* translators: %s: number of customers */
			$messages[] = array( 'warning', sprintf( _n( '%s customer is still blocked by an email domain rule. Edit the blocklist in WooCommerce → OrderTrust.', '%s customers are still blocked by an email domain rule. Edit the blocklist in WooCommerce → OrderTrust.', $count( 'ordertrust_still' ), 'ordertrust' ), number_format_i18n( $count( 'ordertrust_still' ) ) ) );
		}
		if ( isset( $_GET['ordertrust_restocked'] ) ) {
			$messages[] = $count( 'ordertrust_restocked' )
				? array( 'success', __( 'Items returned to stock.', 'ordertrust' ) )
				: array( 'warning', __( 'Nothing to return: the stock of this order was already returned or never reduced.', 'ordertrust' ) );
		}
		if ( $count( 'ordertrust_skipped' ) ) {
			/* translators: %s: number of customers */
			$messages[] = array( 'warning', sprintf( _n( '%s customer has no phone number or email, so it was skipped.', '%s customers have no phone number or email, so they were skipped.', $count( 'ordertrust_skipped' ), 'ordertrust' ), number_format_i18n( $count( 'ordertrust_skipped' ) ) ) );
		}
		// phpcs:enable
		foreach ( $messages as $message ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $message[0] ), esc_html( $message[1] ) );
		}
	}

	/**
	 * Badge styles on the order and user screens.
	 */
	public static function styles() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$id = (string) $screen->id;
		if ( false === strpos( $id, 'shop_order' ) && false === strpos( $id, 'wc-orders' ) && ! in_array( $id, array( 'users', 'user-edit', 'profile' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'ordertrust-orders', ORDERTRUST_URL . 'assets/orders.css', array(), ORDERTRUST_VERSION );
	}
}
