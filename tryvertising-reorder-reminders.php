<?php
/**
 * Plugin Name:       Tryvertising Reorder Reminders
 * Description:       Send customers a reminder when a consumable is likely running out, with a reorder link, unsubscribe, and a sent/pending/failed log. Daily check, per-product and per-variation intervals. Classic cart and checkout only for the reorder link.
 * Version:           1.0.1
 * Author:            Pieter Lombard
 * Author URI:        https://profiles.wordpress.org/zentraglow/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tryvertising-reorder-reminders
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 8.8
 * WC tested up to:   11.2.1
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TVRR_VERSION', '1.0.1' );
define( 'TVRR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TVRR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare WooCommerce HPOS compatibility.
 * All order/product reads go through wc_get_orders(), WC_Order,
 * wc_get_product() and get_post_meta() on products, never through
 * direct order-table SQL.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, false );
		}
	}
);

/**
 * Pro gate. In the free build this is always false: Pro files are
 * not shipped here at all. In the release build, includes/pro-gate.php
 * + pro-freemius.php replace this with the Freemius
 * can_use_premium_code() check. Do not ship Pro code in this folder.
 *
 * @return bool
 */
if ( ! function_exists( 'tvrr_is_pro' ) ) {
	function tvrr_is_pro() {
		return false;
	}
}

require_once TVRR_PLUGIN_DIR . 'includes/settings.php';
require_once TVRR_PLUGIN_DIR . 'includes/product.php';
require_once TVRR_PLUGIN_DIR . 'includes/reminders.php';
require_once TVRR_PLUGIN_DIR . 'includes/email.php';
require_once TVRR_PLUGIN_DIR . 'includes/admin-log.php';

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Tryvertising Reorder Reminders requires WooCommerce to be installed and active.', 'tryvertising-reorder-reminders' ) . '</p></div>';
				}
			);
			return;
		}
	}
);

/** Schedule the daily check on activation; clear it on deactivation. */
register_activation_hook(
	__FILE__,
	function () {
		if ( ! wp_next_scheduled( 'tvrr_daily_check' ) ) {
			wp_schedule_event( time(), 'daily', 'tvrr_daily_check' );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'tvrr_daily_check' );
	}
);
add_action( 'tvrr_daily_check', 'tvrr_run_daily_check' );
