<?php
/**
 * Block and unblock customers from the Users screens.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Users list (row and bulk actions) and the user profile box.
 */
class OrderTrust_Users {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'user_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-users', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-users', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'show_user_profile', array( __CLASS__, 'profile_box' ), 5 );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_box' ), 5 );
		add_action( 'admin_post_ordertrust_user_block', array( __CLASS__, 'handle_link' ) );
		add_action( 'admin_post_ordertrust_user_unblock', array( __CLASS__, 'handle_link' ) );
	}

	/**
	 * Whether the current user may block customers.
	 *
	 * @return bool
	 */
	private static function allowed() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Link that blocks or unblocks one user.
	 *
	 * @param string $op      block or unblock.
	 * @param int    $user_id User id.
	 * @return string
	 */
	private static function url( $op, $user_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'ordertrust_user_' . $op,
					'user_id' => $user_id,
				),
				admin_url( 'admin-post.php' )
			),
			'ordertrust_user_' . $op . '_' . $user_id
		);
	}

	/**
	 * Whether a user is on the blocklist.
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	private static function user_blocked( $user_id ) {
		$contact = OrderTrust_Blocklist::user_contact( $user_id );
		return OrderTrust_Blocklist::is_blocked( $contact['phone'], $contact['email'] );
	}

	/**
	 * "Block" or "Unblock" under each user in the list.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_User $user    User.
	 * @return array
	 */
	public static function row_actions( $actions, $user ) {
		if ( ! self::allowed() || get_current_user_id() === $user->ID ) {
			return $actions;
		}
		$blocked                     = self::user_blocked( $user->ID );
		$actions['ordertrust_block'] = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( self::url( $blocked ? 'unblock' : 'block', $user->ID ) ),
			$blocked ? esc_html__( 'Unblock', 'ordertrust' ) : esc_html__( 'Block', 'ordertrust' )
		);
		return $actions;
	}

	/**
	 * Bulk actions on the users list.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		if ( self::allowed() ) {
			$actions['ordertrust_block']   = __( 'Block customers', 'ordertrust' );
			$actions['ordertrust_unblock'] = __( 'Unblock customers', 'ordertrust' );
		}
		return $actions;
	}

	/**
	 * Run the bulk action.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param array  $ids      User ids.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'ordertrust_block', 'ordertrust_unblock' ), true ) || ! self::allowed() ) {
			return $redirect;
		}
		$contacts = array();
		foreach ( (array) $ids as $id ) {
			$id = absint( $id );
			if ( $id && get_current_user_id() !== $id ) {
				$contacts[] = OrderTrust_Blocklist::user_contact( $id );
			}
		}
		return OrderTrust_Admin::apply( 'ordertrust_block' === $action ? 'block' : 'unblock', $contacts, $redirect );
	}

	/**
	 * Row link and profile button handler.
	 */
	public static function handle_link() {
		$op      = ( isset( $_GET['action'] ) && 'ordertrust_user_unblock' === $_GET['action'] ) ? 'unblock' : 'block'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified on the next line.
		check_admin_referer( 'ordertrust_user_' . $op . '_' . $user_id );
		if ( ! self::allowed() || ! get_userdata( $user_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ordertrust' ) );
		}
		$back = wp_get_referer() ? wp_get_referer() : admin_url( 'users.php' );
		wp_safe_redirect( OrderTrust_Admin::apply( $op, array( OrderTrust_Blocklist::user_contact( $user_id ) ), $back ) );
		exit;
	}

	/**
	 * OrderTrust box on the user's profile.
	 *
	 * @param WP_User $user User.
	 */
	public static function profile_box( $user ) {
		if ( ! self::allowed() ) {
			return;
		}
		$contact = OrderTrust_Blocklist::user_contact( $user->ID );
		$history = OrderTrust_Customer::history( $contact['phone'], $contact['email'] );
		$blocked = OrderTrust_Blocklist::is_blocked( $contact['phone'], $contact['email'] );
		$level   = $blocked ? 'blocked' : OrderTrust_Customer::level( $history );
		$labels  = array(
			'new'     => __( 'New', 'ordertrust' ),
			'trusted' => __( 'Trusted', 'ordertrust' ),
			'risky'   => __( 'Risky', 'ordertrust' ),
			'blocked' => __( 'Blocked', 'ordertrust' ),
		);
		?>
		<h2><?php esc_html_e( 'OrderTrust', 'ordertrust' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Trust', 'ordertrust' ); ?></th>
				<td>
					<span class="ordertrust-badge ordertrust-<?php echo esc_attr( $level ); ?>"><?php echo esc_html( $labels[ $level ] ); ?></span>
					<p class="description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: earlier orders, 2: delivered, 3: refused, 4: cancelled */
								__( 'Earlier orders: %1$d · Delivered: %2$d · Refused: %3$d · Cancelled: %4$d', 'ordertrust' ),
								$history['total'],
								$history['completed'],
								$history['refused'],
								$history['cancelled']
							)
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Blocklist', 'ordertrust' ); ?></th>
				<td>
					<?php if ( '' === OrderTrust_Customer::phone_key( $contact['phone'] ) && ! is_email( $contact['email'] ) ) : ?>
						<p class="description"><?php esc_html_e( 'This customer has no phone number or email to block.', 'ordertrust' ); ?></p>
					<?php elseif ( $blocked ) : ?>
						<a class="button" href="<?php echo esc_url( self::url( 'unblock', $user->ID ) ); ?>"><?php esc_html_e( 'Unblock this customer', 'ordertrust' ); ?></a>
						<p class="description"><?php esc_html_e( 'Removes the phone number and email from the blocklist.', 'ordertrust' ); ?></p>
					<?php else : ?>
						<a class="button" href="<?php echo esc_url( self::url( 'block', $user->ID ) ); ?>"><?php esc_html_e( 'Block this customer', 'ordertrust' ); ?></a>
						<p class="description"><?php esc_html_e( 'Adds the phone number and email to the blocklist. You can remove them in WooCommerce → OrderTrust.', 'ordertrust' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}
}
