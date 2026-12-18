<?php
/**
 * Settings storage.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings for OrderTrust, stored in one option.
 */
class OrderTrust_Settings {

	const OPTION = 'ordertrust_settings';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'option_page_capability_ordertrust', array( __CLASS__, 'capability' ) );
	}

	/**
	 * Who may save the settings: the same people who may open the screen (shop managers too).
	 *
	 * @return string
	 */
	public static function capability() {
		return 'manage_woocommerce';
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'           => 'yes',
			'blocked_phones'    => '',
			'blocked_emails'    => '',
			'blocked_ips'       => '',
			'block_message'     => __( 'We could not place this order. Please contact us if you think this is a mistake.', 'ordertrust' ),
			'phone_check'       => 'yes',
			'phone_min_digits'  => 8,
			'phone_max_digits'  => 15,
			'limit_orders'      => 3,
			'limit_hours'       => 24,
			'cod_refused_limit' => 1,
			'cod_message'       => __( 'Cash on delivery is not available for this order. Please choose another payment method.', 'ordertrust' ),
			'block_on_refused'  => 'no',
			'restock_refused'   => 'no',
			'refused_cost'      => 0,
		);
	}

	/**
	 * All settings, merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether a yes/no setting is on.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public static function is_on( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Add one line to a blocklist, if it is not there yet.
	 *
	 * @param string $key   blocked_phones, blocked_emails or blocked_ips.
	 * @param string $value Value to add.
	 */
	public static function add_to_list( $key, $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return;
		}
		$all   = self::all();
		$lines = self::lines( $all[ $key ] );
		if ( in_array( $value, $lines, true ) ) {
			return;
		}
		$lines[]     = $value;
		$all[ $key ] = implode( "\n", $lines );
		update_option( self::OPTION, $all );
	}

	/**
	 * Split a textarea into clean, non-empty lines.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function lines( $text ) {
		$lines = preg_split( '/[\r\n,]+/', (string) $text );
		return array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			'ordertrust',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Clean the submitted values.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$clean    = array();

		foreach ( array( 'enabled', 'phone_check', 'block_on_refused', 'restock_refused' ) as $key ) {
			$clean[ $key ] = ( isset( $input[ $key ] ) && 'yes' === $input[ $key ] ) ? 'yes' : 'no';
		}
		foreach ( array( 'blocked_phones', 'blocked_emails', 'blocked_ips' ) as $key ) {
			$text          = isset( $input[ $key ] ) ? sanitize_textarea_field( $input[ $key ] ) : '';
			$clean[ $key ] = implode( "\n", self::lines( $text ) );
		}
		foreach ( array( 'phone_min_digits', 'phone_max_digits', 'limit_orders', 'limit_hours', 'cod_refused_limit' ) as $key ) {
			$clean[ $key ] = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : $defaults[ $key ];
		}
		foreach ( array( 'block_message', 'cod_message' ) as $key ) {
			$text          = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
			$clean[ $key ] = '' === $text ? $defaults[ $key ] : $text;
		}
		$clean['refused_cost'] = isset( $input['refused_cost'] ) ? max( 0, (float) wc_format_decimal( $input['refused_cost'] ) ) : 0;

		if ( $clean['phone_max_digits'] < $clean['phone_min_digits'] ) {
			$clean['phone_max_digits'] = $clean['phone_min_digits'];
		}
		if ( $clean['limit_hours'] < 1 ) {
			$clean['limit_hours'] = 1;
		}
		return $clean;
	}
}
