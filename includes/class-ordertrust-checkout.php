<?php
/**
 * Hooks into the classic checkout, the block checkout and the payment methods list.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs the rules at checkout.
 */
class OrderTrust_Checkout {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_checkout' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'block_checkout' ), 5, 2 );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'filter_gateways' ), 50 );
		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'remember_contact' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'refresh_on_phone_change' ), 20 );
	}

	/**
	 * Classic checkout: WooCommerce does not keep the phone while the customer types,
	 * so read it from the posted form to decide on cash on delivery.
	 *
	 * @param string $post_data Serialized checkout form.
	 */
	public static function remember_contact( $post_data ) {
		if ( ! WC()->customer ) {
			return;
		}
		parse_str( (string) $post_data, $fields );
		if ( isset( $fields['billing_phone'] ) && is_string( $fields['billing_phone'] ) ) {
			WC()->customer->set_billing_phone( wc_clean( $fields['billing_phone'] ) );
		}
		if ( isset( $fields['billing_email'] ) && is_string( $fields['billing_email'] ) && is_email( $fields['billing_email'] ) ) {
			WC()->customer->set_billing_email( sanitize_email( $fields['billing_email'] ) );
		}
	}

	/**
	 * Classic checkout: refresh the payment methods when the phone or email changes.
	 */
	public static function refresh_on_phone_change() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! wp_script_is( 'wc-checkout', 'enqueued' ) ) {
			return;
		}
		wp_add_inline_script(
			'wc-checkout',
			'jQuery(function($){$("form.checkout").on("change","#billing_phone,#billing_email",function(){$(document.body).trigger("update_checkout");});});'
		);
	}

	/**
	 * The customer's IP address.
	 *
	 * @return string
	 */
	private static function ip() {
		return class_exists( 'WC_Geolocation' ) ? (string) WC_Geolocation::get_ip_address() : '';
	}

	/**
	 * Classic (shortcode) checkout.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Errors.
	 */
	public static function classic_checkout( $data, $errors ) {
		if ( $errors->has_errors() ) {
			return;
		}
		$result = OrderTrust_Rules::check(
			array(
				'phone'          => isset( $data['billing_phone'] ) ? $data['billing_phone'] : '',
				'email'          => isset( $data['billing_email'] ) ? $data['billing_email'] : '',
				'ip'             => self::ip(),
				'payment_method' => isset( $data['payment_method'] ) ? $data['payment_method'] : '',
			)
		);
		if ( is_wp_error( $result ) ) {
			$errors->add( $result->get_error_code(), $result->get_error_message() );
		}
	}

	/**
	 * Block checkout (Store API). Runs while the order is still a draft, so a refused
	 * attempt does not leave a "Pending payment" order behind.
	 *
	 * @param WC_Order        $order   Draft order.
	 * @param WP_REST_Request $request Checkout request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the order is refused.
	 */
	public static function block_checkout( $order, $request = null ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		// Only when the customer places the order, not on draft updates.
		if ( $request instanceof WP_REST_Request && 'POST' !== $request->get_method() ) {
			return;
		}
		$result = OrderTrust_Rules::check(
			array(
				'phone'          => $order->get_billing_phone(),
				'email'          => $order->get_billing_email(),
				'ip'             => $order->get_customer_ip_address() ? $order->get_customer_ip_address() : self::ip(),
				'payment_method' => $order->get_payment_method(),
				'order_id'       => $order->get_id(),
			)
		);
		if ( is_wp_error( $result ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				esc_html( $result->get_error_code() ),
				esc_html( $result->get_error_message() ),
				400
			);
		}
	}

	/**
	 * Hide cash on delivery from customers who refused earlier orders.
	 *
	 * @param array $gateways Available gateways.
	 * @return array
	 */
	public static function filter_gateways( $gateways ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $gateways;
		}
		if ( ! isset( $gateways['cod'] ) || ! function_exists( 'WC' ) || ! WC()->customer ) {
			return $gateways;
		}
		if ( OrderTrust_Rules::cod_refused( WC()->customer->get_billing_phone(), WC()->customer->get_billing_email() ) ) {
			unset( $gateways['cod'] );
		}
		return $gateways;
	}
}
