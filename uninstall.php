<?php
/**
 * Remove OrderTrust's settings when the plugin is deleted.
 * Order notes and the per-order meta stay, because they belong to the store's order history.
 *
 * @package OrderTrust
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ordertrust_settings' );
delete_option( 'ordertrust_stats' );
delete_option( 'ordertrust_backfill' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'ordertrust_backfill' );
}
