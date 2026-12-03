<?php
/**
 * Reminder email, reorder link, unsubscribe, and test email.
 * Snooze / reschedule / stop links are Pro-only and are handled in
 * the Pro build's pro-actions.php, not here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tvrr_reorder_link( $product_id, $parent_id = 0 ) {
	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		return home_url( '/' );
	}
	$url = $product->get_permalink();
	// Classic add-to-cart link. For a variation, WooCommerce needs the
	// variation id and attributes; the product page link is the safe
	// fallback and is what the email uses when attributes are unknown.
	if ( $product->is_type( 'variation' ) ) {
		$url = add_query_arg(
			array(
				'add-to-cart'  => $parent_id ? $parent_id : $product_id,
				'variation_id' => $product_id,
			),
			$product->get_permalink()
		);
	} else {
		$url = add_query_arg( array( 'add-to-cart' => $product_id ), $url );
	}
	return $url;
}

function tvrr_action_url( $action, $token, $extra = array() ) {
	return add_query_arg(
		array_merge(
			array(
				'tvrr_action' => $action,
				'tvrr_token'  => $token,
			),
			$extra
		),
		home_url( '/' )
	);
}

function tvrr_send_reminder( $reminder_id ) {
	$email      = get_post_meta( $reminder_id, '_tvrr_email', true );
	$product_id = (int) get_post_meta( $reminder_id, '_tvrr_product_id', true );
	$parent_id  = (int) get_post_meta( $reminder_id, '_tvrr_parent_id', true );
	$token      = get_post_meta( $reminder_id, '_tvrr_token', true );
	$product    = wc_get_product( $product_id );
	$name       = $product ? $product->get_name() : '';
	$s          = tvrr_get_settings();
	$subject    = $s['email_subject'];
	$link       = tvrr_reorder_link( $product_id, $parent_id );
	$unsub      = tvrr_action_url( 'unsubscribe', $token );
	// Pro filter: coupon code and snooze/stop lines are added by Pro files.
	$extra_lines = apply_filters( 'tvrr_email_extra_lines', '', $reminder_id );
	$body = sprintf(
		/* translators: 1: product name, 2: reorder URL, 3: extra Pro lines, 4: unsubscribe URL */
		__( "Hi,\n\nIt may be time to reorder %1\$s.\n\nReorder here: %2\$s\n\n%3\$s\nIf you no longer want reminders for this product, unsubscribe here: %4\$s\n", 'tryvertising-reorder-reminders' ),
		$name,
		$link,
		$extra_lines,
		$unsub
	);
	$sent = wp_mail( $email, $subject, $body );
	update_post_meta( $reminder_id, '_tvrr_status', $sent ? 'sent' : 'failed' );
	// _tvrr_sent_date is stored in UTC (gmdate); pro-report.php parses it as UTC.
	update_post_meta( $reminder_id, '_tvrr_sent_date', gmdate( 'Y-m-d H:i:s' ) );
	return $sent;
}

function tvrr_send_test_email() {
	$admin = get_option( 'admin_email' );
	$s     = tvrr_get_settings();
	$product = wc_get_products( array( 'limit' => 1 ) );
	$name = $product ? $product[0]->get_name() : __( 'a product', 'tryvertising-reorder-reminders' );
	/* translators: 1: product name */
	$body = sprintf( __( "This is a test reorder reminder for %1\$s.\n\nThis is only a test email; no reminder was logged.", 'tryvertising-reorder-reminders' ), $name );
	return wp_mail( $admin, $s['email_subject'] . ' (test)', $body );
}

/**
 * Handle token actions on the front end, no login required.
 * Free handles unsubscribe only; Pro actions are filtered in.
 */
function tvrr_handle_token_action() {
	if ( empty( $_GET['tvrr_action'] ) || empty( $_GET['tvrr_token'] ) ) {
		return;
	}
	$action = sanitize_key( wp_unslash( $_GET['tvrr_action'] ) );
	$token  = sanitize_text_field( wp_unslash( $_GET['tvrr_token'] ) );
	$posts  = get_posts(
		array(
			'post_type'      => 'tvrr_reminder',
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'meta_query'     => array(
				array( 'key' => '_tvrr_token', 'value' => $token ),
			),
		)
	);
	if ( ! $posts ) {
		wp_die( esc_html__( 'This reminder link is no longer valid.', 'tryvertising-reorder-reminders' ) );
	}
	$reminder_id = $posts[0]->ID;
	$email       = get_post_meta( $reminder_id, '_tvrr_email', true );
	$product_id  = (int) get_post_meta( $reminder_id, '_tvrr_product_id', true );
	if ( 'unsubscribe' === $action ) {
		tvrr_set_unsubscribed( $email, $product_id );
		update_post_meta( $reminder_id, '_tvrr_status', 'cancelled' );
		wp_die( esc_html__( 'You will no longer receive reorder reminders for this product.', 'tryvertising-reorder-reminders' ) );
	}
	// Pro actions (snooze, reschedule, stop) are handled by a filter in
	// the Pro build. If no Pro handler claims the action, it is invalid.
	$handled = apply_filters( 'tvrr_handle_pro_action', false, $action, $reminder_id, $email, $product_id );
	if ( ! $handled ) {
		wp_die( esc_html__( 'This reminder link is no longer valid.', 'tryvertising-reorder-reminders' ) );
	}
}
add_action( 'template_redirect', 'tvrr_handle_token_action' );
