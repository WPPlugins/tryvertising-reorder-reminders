<?php
/**
 * Reminder creation, scheduling, and log.
 * A reminder is a private tvrr_reminder post, so the log is queryable
 * without a custom table and without order-table SQL.
 * Status meta: pending, sent, failed, cancelled.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tvrr_register_reminder_post_type() {
	register_post_type(
		'tvrr_reminder',
		array(
			'public'              => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'supports'            => array( 'title' ),
			'capability_type'     => 'post',
			'exclude_from_search' => true,
		)
	);
}
add_action( 'init', 'tvrr_register_reminder_post_type' );

function tvrr_is_unsubscribed( $email, $product_id ) {
	$unsub = get_option( 'tvrr_unsubscribed', array() );
	if ( ! is_array( $unsub ) ) {
		return false;
	}
	$email = strtolower( trim( $email ) );
	return ! empty( $unsub[ $email ][ (int) $product_id ] );
}

function tvrr_set_unsubscribed( $email, $product_id ) {
	$unsub = get_option( 'tvrr_unsubscribed', array() );
	if ( ! is_array( $unsub ) ) {
		$unsub = array();
	}
	$unsub[ strtolower( trim( $email ) ) ][ (int) $product_id ] = 1;
	update_option( 'tvrr_unsubscribed', $unsub );
}

/**
 * Find the last completed/processing order line for a customer+product.
 * Returns array(order_id, order_date_timestamp, quantity, variation_id,
 * parent_id, email) or null.
 */
function tvrr_last_purchase( $email, $product_id ) {
	$orders = wc_get_orders(
		array(
			'limit'        => -1,
			'type'         => 'shop_order',
			'status'       => array( 'completed', 'processing' ),
			'billing_email' => $email,
			'orderby'      => 'date',
			'order'        => 'DESC',
		)
	);
	foreach ( $orders as $order ) {
		if ( ! $order instanceof WC_Order ) {
			continue;
		}
		foreach ( $order->get_items() as $item ) {
			$pid = $item->get_product_id();
			$vid = $item->get_variation_id();
			if ( (int) $pid !== (int) $product_id && (int) $vid !== (int) $product_id ) {
				continue;
			}
			return array(
				'order_id'     => $order->get_id(),
				'order_ts'     => $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time(),
				'quantity'     => (int) $item->get_quantity(),
				'variation_id' => (int) $vid,
				'parent_id'    => (int) $pid,
				'email'        => $email,
			);
		}
	}
	return null;
}

function tvrr_existing_pending_or_sent( $email, $product_id, $order_id ) {
	$posts = get_posts(
		array(
			'post_type'      => 'tvrr_reminder',
			'post_status'    => 'private',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array( 'key' => '_tvrr_email', 'value' => $email ),
				array( 'key' => '_tvrr_product_id', 'value' => $product_id ),
				array( 'key' => '_tvrr_order_id', 'value' => $order_id ),
			),
		)
	);
	foreach ( $posts as $p ) {
		$status = get_post_meta( $p->ID, '_tvrr_status', true );
		if ( in_array( $status, array( 'pending', 'sent' ), true ) ) {
			return true;
		}
	}
	return false;
}

function tvrr_create_reminder( $email, $product_id, $purchase ) {
	$product = wc_get_product( $product_id );
	$name    = $product ? $product->get_name() : '';
	/* translators: %s: product name */
	$title = sprintf( __( 'Reminder: %s', 'tryvertising-reorder-reminders' ), $name );
	$id    = wp_insert_post(
		array(
			'post_type'   => 'tvrr_reminder',
			'post_status' => 'private',
			'post_title'  => $title,
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	update_post_meta( $id, '_tvrr_email', $email );
	update_post_meta( $id, '_tvrr_product_id', (int) $product_id );
	update_post_meta( $id, '_tvrr_parent_id', (int) $purchase['parent_id'] );
	update_post_meta( $id, '_tvrr_variation_id', (int) $purchase['variation_id'] );
	update_post_meta( $id, '_tvrr_order_id', (int) $purchase['order_id'] );
	update_post_meta( $id, '_tvrr_quantity', (int) $purchase['quantity'] );
	update_post_meta( $id, '_tvrr_status', 'pending' );
	update_post_meta( $id, '_tvrr_token', wp_generate_password( 24, false ) );
	$interval = tvrr_get_interval_days( $product_id, $purchase['parent_id'] );
	// Pro filter: quantity-based interval overrides the fixed interval.
	$interval = (int) apply_filters( 'tvrr_interval_days', $interval, $email, $product_id, $purchase );
	update_post_meta( $id, '_tvrr_interval_days', $interval );
	update_post_meta( $id, '_tvrr_due_date', gmdate( 'Y-m-d', $purchase['order_ts'] + $interval * DAY_IN_SECONDS ) );
	return $id;
}

/**
 * Scan completed/processing orders, create reminders that are due,
 * and send reminders whose due date has arrived.
 * Returns the number of reminders processed (created + sent attempts).
 */
function tvrr_run_daily_check() {
	$s = tvrr_get_settings();
	if ( 'yes' !== $s['enabled'] ) {
		return 0;
	}
	$processed = 0;
	$orders    = wc_get_orders(
		array(
			'limit'  => -1,
			'type'   => 'shop_order',
			'status' => array( 'completed', 'processing' ),
			'orderby' => 'date',
			'order'  => 'DESC',
		)
	);
	$seen = array();
	foreach ( $orders as $order ) {
		if ( ! $order instanceof WC_Order ) {
			continue;
		}
		$email = $order->get_billing_email();
		if ( ! $email ) {
			continue;
		}
		foreach ( $order->get_items() as $item ) {
			$pid = (int) $item->get_product_id();
			$vid = (int) $item->get_variation_id();
			$ordered_id = $vid ? $vid : $pid;
			$key = strtolower( $email ) . '|' . $ordered_id;
			// Only the most recent purchase per customer+product matters;
			// orders are DESC, so skip later (older) lines for the same key.
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			if ( ! tvrr_is_reminder_enabled( $ordered_id, $pid ) ) {
				continue;
			}
			if ( tvrr_is_unsubscribed( $email, $ordered_id ) ) {
				continue;
			}
			$interval = tvrr_get_interval_days( $ordered_id, $pid );
			if ( $interval <= 0 ) {
				continue;
			}
			$purchase = array(
				'order_id'     => $order->get_id(),
				'order_ts'     => $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time(),
				'quantity'     => (int) $item->get_quantity(),
				'variation_id' => $vid,
				'parent_id'    => $pid,
				'email'        => $email,
			);
			if ( tvrr_existing_pending_or_sent( $email, $ordered_id, $order->get_id() ) ) {
				continue;
			}
			$id = tvrr_create_reminder( $email, $ordered_id, $purchase );
			if ( $id ) {
				$processed++;
			}
		}
	}
	// Send due pending reminders.
	$due = get_posts(
		array(
			'post_type'      => 'tvrr_reminder',
			'post_status'    => 'private',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array( 'key' => '_tvrr_status', 'value' => 'pending' ),
			),
		)
	);
	$today = gmdate( 'Y-m-d' );
	foreach ( $due as $post ) {
		$due_date = get_post_meta( $post->ID, '_tvrr_due_date', true );
		if ( $due_date && $due_date <= $today ) {
			tvrr_send_reminder( $post->ID );
			$processed++;
		}
	}
	return $processed;
}
