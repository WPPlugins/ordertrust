<?php
/**
 * The OrderTrust screen: overview, rules, blocklist and messages.
 *
 * @package OrderTrust
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders WooCommerce → OrderTrust.
 */
class OrderTrust_Page {

	const SLUG = 'ordertrust';

	/**
	 * Screen hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Menu entry under WooCommerce.
	 */
	public static function add_menu() {
		self::$hook = (string) add_submenu_page(
			'woocommerce',
			__( 'OrderTrust', 'ordertrust' ),
			__( 'OrderTrust', 'ordertrust' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Styles and script, on this screen only.
	 *
	 * @param string $hook Current screen hook.
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'ordertrust-admin', ORDERTRUST_URL . 'assets/admin.css', array(), ORDERTRUST_VERSION );
		wp_enqueue_script( 'ordertrust-admin', ORDERTRUST_URL . 'assets/admin.js', array(), ORDERTRUST_VERSION, true );
	}

	/**
	 * Tabs: id => label.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'overview'  => __( 'Overview', 'ordertrust' ),
			'rules'     => __( 'Rules', 'ordertrust' ),
			'blocklist' => __( 'Blocklist', 'ordertrust' ),
			'messages'  => __( 'Messages', 'ordertrust' ),
		);
	}

	/**
	 * Small inline icons.
	 *
	 * @param string $name Icon name.
	 * @return string SVG markup (static, safe).
	 */
	private static function icon( $name ) {
		$paths = array(
			'overview'  => '<path d="M4 19V10M10 19V5M16 19v-7M22 19H2"/>',
			'rules'     => '<path d="M12 3l8 3v6c0 4.5-3.2 7.8-8 9-4.8-1.2-8-4.5-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
			'blocklist' => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
			'messages'  => '<path d="M4 5h16v11H9l-5 4z"/>',
			'stopped'   => '<path d="M12 3l8 3v6c0 4.5-3.2 7.8-8 9-4.8-1.2-8-4.5-8-9V6z"/><path d="M9 9l6 6M15 9l-6 6"/>',
			'refused'   => '<path d="M3 7l9-4 9 4-9 4z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M12 11v10"/>',
			'list'      => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="3.5" cy="6" r="1"/><circle cx="3.5" cy="12" r="1"/><circle cx="3.5" cy="18" r="1"/>',
			'money'     => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/>',
			'check'     => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			'dot'       => '<circle cx="12" cy="12" r="4"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="ot-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Allowed SVG markup for wp_kses.
	 *
	 * @return array
	 */
	private static function svg_kses() {
		return array(
			'svg'    => array(
				'class'       => true,
				'viewbox'     => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
			'path'   => array( 'd' => true ),
			'circle' => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'rect'   => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
		);
	}

	/**
	 * Print an icon.
	 *
	 * @param string $name Icon name.
	 */
	private static function the_icon( $name ) {
		echo wp_kses( self::icon( $name ), self::svg_kses() );
	}

	/**
	 * Field name for a setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function name( $key ) {
		return OrderTrust_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * A switch row.
	 *
	 * @param string $key         Setting key.
	 * @param string $title       Title.
	 * @param string $description Description.
	 * @param string $extra       Extra controls (already escaped HTML) shown under the description.
	 */
	private static function toggle_row( $key, $title, $description, $extra = '' ) {
		$id = 'ot-' . $key;
		?>
		<div class="ot-row">
			<div class="ot-row__text">
				<label class="ot-row__title" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></label>
				<p class="ot-row__desc"><?php echo esc_html( $description ); ?></p>
				<?php
				if ( $extra ) {
					echo '<div class="ot-row__extra">' . $extra . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by number_input().
				}
				?>
			</div>
			<span class="ot-switch">
				<input type="hidden" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="no">
				<input type="checkbox" role="switch" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="yes" <?php checked( OrderTrust_Settings::is_on( $key ) ); ?>>
				<span class="ot-switch__track" aria-hidden="true"></span>
			</span>
		</div>
		<?php
	}

	/**
	 * An inline number input with a label before and after.
	 *
	 * @param string $key    Setting key.
	 * @param string $before Text before.
	 * @param string $after  Text after.
	 * @param string $step   Step attribute.
	 * @return string Escaped HTML.
	 */
	private static function number_input( $key, $before, $after = '', $step = '1' ) {
		$id = 'ot-' . $key;
		return sprintf(
			'<label class="ot-inline" for="%1$s"><span>%2$s</span><input type="number" min="0" step="%5$s" id="%1$s" name="%3$s" value="%4$s" class="ot-number">%6$s</label>',
			esc_attr( $id ),
			esc_html( $before ),
			esc_attr( self::name( $key ) ),
			esc_attr( OrderTrust_Settings::get( $key ) ),
			esc_attr( $step ),
			$after ? '<span>' . esc_html( $after ) . '</span>' : ''
		);
	}

	/**
	 * Human label for a refusal reason.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	private static function reason_label( $reason ) {
		$labels = array(
			'blocked' => __( 'Blocklist', 'ordertrust' ),
			'phone'   => __( 'Invalid phone', 'ordertrust' ),
			'limit'   => __( 'Too many orders', 'ordertrust' ),
			'cod'     => __( 'Refused before', 'ordertrust' ),
		);
		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : $reason;
	}

	/**
	 * Print the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the visible tab.
		$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		if ( ! isset( $tabs[ $active ] ) ) {
			$active = 'overview';
		}
		$on = OrderTrust_Settings::is_on( 'enabled' );
		?>
		<div class="wrap ot-wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'OrderTrust', 'ordertrust' ); ?></h1>

			<header class="ot-header">
				<div class="ot-brand">
					<img class="ot-brand__mark" src="<?php echo esc_url( ORDERTRUST_URL . 'assets/logo-mark.svg' ); ?>" alt="" width="44" height="44">
					<div>
						<div class="ot-brand__name">Order<span>Trust</span></div>
						<div class="ot-brand__tagline"><?php esc_html_e( 'Stop fake COD orders before you ship them.', 'ordertrust' ); ?></div>
					</div>
				</div>
				<div class="ot-header__meta">
					<span class="ot-status <?php echo $on ? 'is-on' : 'is-off'; ?>">
						<?php self::the_icon( 'dot' ); ?>
						<?php echo $on ? esc_html__( 'Protection on', 'ordertrust' ) : esc_html__( 'Protection off', 'ordertrust' ); ?>
					</span>
					<span class="ot-version">v<?php echo esc_html( ORDERTRUST_VERSION ); ?></span>
				</div>
			</header>

			<hr class="wp-header-end">
			<?php settings_errors(); ?>

			<nav class="ot-tabs" role="tablist" aria-label="<?php esc_attr_e( 'OrderTrust sections', 'ordertrust' ); ?>">
				<?php foreach ( $tabs as $id => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( 'tab', $id ) ); ?>" class="ot-tab<?php echo $id === $active ? ' is-active' : ''; ?>" role="tab" id="ot-tab-<?php echo esc_attr( $id ); ?>" aria-controls="ot-panel-<?php echo esc_attr( $id ); ?>" aria-selected="<?php echo $id === $active ? 'true' : 'false'; ?>" data-tab="<?php echo esc_attr( $id ); ?>">
						<?php self::the_icon( $id ); ?>
						<span><?php echo esc_html( $label ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="options.php" class="ot-form" id="ot-form">
				<?php settings_fields( 'ordertrust' ); ?>

				<?php
				foreach ( array_keys( $tabs ) as $id ) {
					printf(
						'<section class="ot-panel%1$s" role="tabpanel" id="ot-panel-%2$s" aria-labelledby="ot-tab-%2$s"%3$s>',
						$id === $active ? ' is-active' : '',
						esc_attr( $id ),
						$id === $active ? '' : ' hidden'
					);
					call_user_func( array( __CLASS__, 'panel_' . $id ) );
					echo '</section>';
				}
				?>

				<div class="ot-savebar" data-hide-on="overview" <?php echo 'overview' === $active ? 'hidden' : ''; ?>>
					<span class="ot-savebar__hint"><?php esc_html_e( 'Changes apply to the next order.', 'ordertrust' ); ?></span>
					<?php submit_button( __( 'Save changes', 'ordertrust' ), 'primary ot-button', 'submit', false ); ?>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Overview tab.
	 */
	public static function panel_overview() {
		$stats       = OrderTrust_Stats::get();
		$stopped_30  = OrderTrust_Stats::last_days( 30, 'stopped' );
		$attempts_30 = OrderTrust_Stats::last_days( 30, 'attempts' );
		$saved_30    = OrderTrust_Stats::last_days( 30, 'saved' );
		$series      = OrderTrust_Stats::series( 14 );
		$max         = max( 1, max( $series ) );
		$refused     = OrderTrust_Customer::count_status( OrderTrust_Customer::STATUS );
		$listed      = count( OrderTrust_Settings::lines( OrderTrust_Settings::get( 'blocked_phones' ) ) )
			+ count( OrderTrust_Settings::lines( OrderTrust_Settings::get( 'blocked_emails' ) ) )
			+ count( OrderTrust_Settings::lines( OrderTrust_Settings::get( 'blocked_ips' ) ) );
		$cost        = (float) OrderTrust_Settings::get( 'refused_cost' );
		$rules_url   = add_query_arg( 'tab', 'rules' );
		$list_url    = add_query_arg( 'tab', 'blocklist' );
		$orders_url  = admin_url( 'admin.php?page=wc-orders&status=wc-' . OrderTrust_Customer::STATUS );
		?>
		<?php OrderTrust_Backfill::notice(); ?>
		<div class="ot-stats">
			<div class="ot-stat ot-stat--hero">
				<div class="ot-stat__head"><?php self::the_icon( 'stopped' ); ?><span><?php esc_html_e( 'Orders stopped', 'ordertrust' ); ?></span></div>
				<div class="ot-stat__value"><?php echo esc_html( number_format_i18n( $stopped_30 ) ); ?></div>
				<div class="ot-stat__sub">
					<?php
					/* translators: %s: number of refused checkout attempts */
					echo esc_html( sprintf( __( 'Customers, last 30 days · attempts: %s', 'ordertrust' ), number_format_i18n( $attempts_30 ) ) );
					?>
				</div>
				<div class="ot-spark" aria-hidden="true">
					<?php foreach ( $series as $day => $count ) : ?>
						<span style="height:<?php echo esc_attr( (string) max( 6, round( 100 * $count / $max ) ) ); ?>%" class="<?php echo $count ? 'has' : ''; ?>" title="<?php echo esc_attr( $day . ': ' . $count ); ?>"></span>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="ot-stat">
				<div class="ot-stat__head"><?php self::the_icon( 'money' ); ?><span><?php esc_html_e( 'Money saved', 'ordertrust' ); ?></span></div>
				<?php if ( $cost > 0 ) : ?>
					<div class="ot-stat__value"><?php echo wp_kses_post( wc_price( $cost * $saved_30, array( 'decimals' => 0 ) ) ); ?></div>
					<div class="ot-stat__sub">
						<?php
						/* translators: %s: cost of one refused delivery */
						echo wp_kses_post( sprintf( __( 'Last 30 days, estimated at %s per refused delivery. Wrong phone numbers are not counted.', 'ordertrust' ), wc_price( $cost ) ) );
						?>
					</div>
				<?php else : ?>
					<div class="ot-stat__value ot-stat__value--muted">—</div>
					<div class="ot-stat__sub"><a href="<?php echo esc_url( $rules_url . '#ot-refused_cost' ); ?>" data-goto="rules"><?php esc_html_e( 'Add your cost per refused delivery', 'ordertrust' ); ?></a></div>
				<?php endif; ?>
			</div>

			<div class="ot-stat">
				<div class="ot-stat__head"><?php self::the_icon( 'refused' ); ?><span><?php esc_html_e( 'Refused deliveries', 'ordertrust' ); ?></span></div>
				<div class="ot-stat__value"><?php echo esc_html( number_format_i18n( $refused ) ); ?></div>
				<div class="ot-stat__sub"><a href="<?php echo esc_url( $orders_url ); ?>"><?php esc_html_e( 'View orders', 'ordertrust' ); ?></a></div>
			</div>

			<div class="ot-stat">
				<div class="ot-stat__head"><?php self::the_icon( 'list' ); ?><span><?php esc_html_e( 'On the blocklist', 'ordertrust' ); ?></span></div>
				<div class="ot-stat__value"><?php echo esc_html( number_format_i18n( $listed ) ); ?></div>
				<div class="ot-stat__sub"><a href="<?php echo esc_url( $list_url ); ?>" data-goto="blocklist"><?php esc_html_e( 'Manage the blocklist', 'ordertrust' ); ?></a></div>
			</div>
		</div>

		<div class="ot-grid">
			<div class="ot-card">
				<h2 class="ot-card__title"><?php esc_html_e( 'Recently stopped', 'ordertrust' ); ?></h2>
				<?php if ( empty( $stats['recent'] ) ) : ?>
					<div class="ot-empty">
						<img src="<?php echo esc_url( ORDERTRUST_URL . 'assets/logo-mark.svg' ); ?>" alt="" width="48" height="48">
						<p class="ot-empty__title"><?php esc_html_e( 'Nothing stopped yet', 'ordertrust' ); ?></p>
						<p><?php esc_html_e( 'When OrderTrust refuses an order at checkout, it shows up here.', 'ordertrust' ); ?></p>
					</div>
				<?php else : ?>
					<table class="ot-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'When', 'ordertrust' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Reason', 'ordertrust' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Phone', 'ordertrust' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Email', 'ordertrust' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $stats['recent'] as $item ) : ?>
								<tr>
									<td>
										<?php
										/* translators: %s: time, such as 5 minutes */
										echo esc_html( sprintf( __( '%s ago', 'ordertrust' ), human_time_diff( (int) $item['time'] ) ) );
										?>
									</td>
									<td><span class="ot-pill ot-pill--<?php echo esc_attr( $item['reason'] ); ?>"><?php echo esc_html( self::reason_label( $item['reason'] ) ); ?></span></td>
									<td dir="ltr"><?php echo esc_html( $item['phone'] ? $item['phone'] : '—' ); ?></td>
									<td dir="ltr"><?php echo esc_html( $item['email'] ? $item['email'] : '—' ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="ot-card">
				<h2 class="ot-card__title"><?php esc_html_e( 'Get the most out of OrderTrust', 'ordertrust' ); ?></h2>
				<ul class="ot-checklist">
					<?php foreach ( self::checklist( $refused, $listed ) as $item ) : ?>
						<li class="<?php echo $item['done'] ? 'is-done' : ''; ?>">
							<span class="ot-checklist__mark"><?php self::the_icon( 'check' ); ?></span>
							<span>
								<strong><?php echo esc_html( $item['title'] ); ?></strong>
								<span class="ot-checklist__desc"><?php echo esc_html( $item['desc'] ); ?></span>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Setup checklist.
	 *
	 * @param int $refused Refused orders.
	 * @param int $listed  Blocklist entries.
	 * @return array[]
	 */
	private static function checklist( $refused, $listed ) {
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$cod_on   = isset( $gateways['cod'] ) && 'yes' === $gateways['cod']->enabled;
		return array(
			array(
				'done'  => OrderTrust_Settings::is_on( 'enabled' ),
				'title' => __( 'Turn protection on', 'ordertrust' ),
				'desc'  => __( 'Every new order is checked at checkout.', 'ordertrust' ),
			),
			array(
				'done'  => $cod_on,
				'title' => __( 'Offer cash on delivery', 'ordertrust' ),
				'desc'  => __( 'OrderTrust hides it only from customers who refused before.', 'ordertrust' ),
			),
			array(
				'done'  => 'required' === get_option( 'woocommerce_checkout_phone_field', 'required' ),
				'title' => __( 'Make the phone number required', 'ordertrust' ),
				'desc'  => __( 'The phone is how OrderTrust recognizes a customer.', 'ordertrust' ),
			),
			array(
				'done'  => $refused > 0,
				'title' => __( 'Mark your first refused delivery', 'ordertrust' ),
				'desc'  => __( 'Change the order status to "Refused delivery" when a customer does not accept it.', 'ordertrust' ),
			),
			array(
				'done'  => $listed > 0,
				'title' => __( 'Block a known bad customer', 'ordertrust' ),
				'desc'  => __( 'Paste phone numbers you already know into the blocklist.', 'ordertrust' ),
			),
		);
	}

	/**
	 * Rules tab.
	 */
	public static function panel_rules() {
		?>
		<div class="ot-card">
			<h2 class="ot-card__title"><?php esc_html_e( 'Protection', 'ordertrust' ); ?></h2>
			<?php self::toggle_row( 'enabled', __( 'Check every new order', 'ordertrust' ), __( 'Turn this off to pause all checks without losing your settings.', 'ordertrust' ) ); ?>
		</div>

		<div class="ot-card">
			<h2 class="ot-card__title"><?php esc_html_e( 'Checks at checkout', 'ordertrust' ); ?></h2>
			<?php
			self::toggle_row(
				'phone_check',
				__( 'Refuse fake phone numbers', 'ordertrust' ),
				__( 'Too few or too many digits, the same digit repeated, or 123456789.', 'ordertrust' ),
				self::number_input( 'phone_min_digits', __( 'From', 'ordertrust' ) ) . self::number_input( 'phone_max_digits', __( 'to', 'ordertrust' ), __( 'digits', 'ordertrust' ) )
			);
			?>
			<div class="ot-row">
				<div class="ot-row__text">
					<span class="ot-row__title"><?php esc_html_e( 'Limit orders per customer', 'ordertrust' ); ?></span>
					<p class="ot-row__desc"><?php esc_html_e( 'The same phone number or email. Orders from a shared IP address are only flagged on the order screen. Set 0 to turn the limit off.', 'ordertrust' ); ?></p>
					<div class="ot-row__extra">
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in number_input().
						echo self::number_input( 'limit_orders', __( 'At most', 'ordertrust' ), __( 'orders', 'ordertrust' ) ) . self::number_input( 'limit_hours', __( 'in', 'ordertrust' ), __( 'hours', 'ordertrust' ) );
						?>
					</div>
				</div>
			</div>
		</div>

		<div class="ot-card">
			<h2 class="ot-card__title"><?php esc_html_e( 'Cash on delivery', 'ordertrust' ); ?></h2>
			<div class="ot-row">
				<div class="ot-row__text">
					<span class="ot-row__title"><?php esc_html_e( 'Hide cash on delivery from customers who refused before', 'ordertrust' ); ?></span>
					<p class="ot-row__desc"><?php esc_html_e( 'They can still pay online. Set 0 to always offer cash on delivery.', 'ordertrust' ); ?></p>
					<div class="ot-row__extra">
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in number_input().
						echo self::number_input( 'cod_refused_limit', __( 'After', 'ordertrust' ), __( 'refused deliveries', 'ordertrust' ) );
						?>
					</div>
				</div>
			</div>
			<?php self::toggle_row( 'block_on_refused', __( 'Block on refusal', 'ordertrust' ), __( 'Also add the phone number to the blocklist when an order is marked "Refused delivery".', 'ordertrust' ) ); ?>
			<?php self::toggle_row( 'restock_refused', __( 'Return items to stock on refusal', 'ordertrust' ), __( 'Off: use the "Return items to stock" button on the order when the parcel is back. On: stock goes back as soon as the order is marked "Refused delivery".', 'ordertrust' ) ); ?>
			<div class="ot-row" id="ot-refused_cost-row">
				<div class="ot-row__text">
					<span class="ot-row__title"><?php esc_html_e( 'Cost of one refused delivery', 'ordertrust' ); ?></span>
					<p class="ot-row__desc"><?php esc_html_e( 'Shipping both ways and packing. Used only to estimate the money OrderTrust saves you.', 'ordertrust' ); ?></p>
					<div class="ot-row__extra">
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in number_input().
						echo self::number_input( 'refused_cost', __( 'About', 'ordertrust' ), get_woocommerce_currency(), '0.01' );
						?>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Blocklist tab.
	 */
	public static function panel_blocklist() {
		$lists = array(
			'blocked_phones' => array(
				'title' => __( 'Phone numbers', 'ordertrust' ),
				'help'  => __( 'Any format works: 01012345678 and +20 101 234 5678 count as the same number.', 'ordertrust' ),
				'ph'    => "01012345678\n+971 50 123 4567",
			),
			'blocked_emails' => array(
				'title' => __( 'Emails or domains', 'ordertrust' ),
				'help'  => __( 'A full email, or a domain that starts with @, such as @example.com.', 'ordertrust' ),
				'ph'    => "name@example.com\n@spam-domain.com",
			),
			'blocked_ips'    => array(
				'title' => __( 'IP addresses', 'ordertrust' ),
				'help'  => __( 'A full address, or a prefix that ends with *, such as 203.0.113.*.', 'ordertrust' ),
				'ph'    => "203.0.113.7\n198.51.100.*",
			),
		);
		?>
		<p class="ot-lead"><?php esc_html_e( 'One value per line. An order that matches any line is refused at checkout with your message.', 'ordertrust' ); ?></p>
		<div class="ot-lists">
			<?php foreach ( $lists as $key => $list ) : ?>
				<?php $count = count( OrderTrust_Settings::lines( OrderTrust_Settings::get( $key ) ) ); ?>
				<div class="ot-card ot-list">
					<div class="ot-list__head">
						<label class="ot-card__title" for="ot-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $list['title'] ); ?></label>
						<span class="ot-count" data-count-for="ot-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
					</div>
					<textarea id="ot-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" rows="9" dir="ltr" spellcheck="false" placeholder="<?php echo esc_attr( $list['ph'] ); ?>"><?php echo esc_textarea( OrderTrust_Settings::get( $key ) ); ?></textarea>
					<p class="ot-help"><?php echo esc_html( $list['help'] ); ?></p>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Messages tab.
	 */
	public static function panel_messages() {
		$messages = array(
			'block_message' => array(
				'title' => __( 'When an order is refused', 'ordertrust' ),
				'desc'  => __( 'Shown for the blocklist. Keep it polite: a real customer may read it.', 'ordertrust' ),
			),
			'cod_message'   => array(
				'title' => __( 'When cash on delivery is not allowed', 'ordertrust' ),
				'desc'  => __( 'Shown to customers who refused deliveries before and try to pay on delivery.', 'ordertrust' ),
			),
		);
		foreach ( $messages as $key => $message ) :
			?>
			<div class="ot-card">
				<label class="ot-card__title" for="ot-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $message['title'] ); ?></label>
				<p class="ot-row__desc"><?php echo esc_html( $message['desc'] ); ?></p>
				<input type="text" class="ot-text" id="ot-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( OrderTrust_Settings::get( $key ) ); ?>" data-preview="ot-preview-<?php echo esc_attr( $key ); ?>">
				<div class="ot-preview">
					<span class="ot-preview__label"><?php esc_html_e( 'Preview at checkout', 'ordertrust' ); ?></span>
					<div class="ot-preview__notice" role="presentation">
						<span class="ot-preview__icon" aria-hidden="true">!</span>
						<span id="ot-preview-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( OrderTrust_Settings::get( $key ) ); ?></span>
					</div>
				</div>
			</div>
			<?php
		endforeach;
	}
}
