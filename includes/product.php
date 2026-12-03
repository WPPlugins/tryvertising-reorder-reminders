<?php
/**
 * Per-product and per-variation reminder settings.
 * Free: enabled on/off, day interval. Quantity/supply fields are Pro-only
 * and live in the Pro build's pro-product.php, not here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tvrr_product_fields() {
	global $post;
	$enabled = get_post_meta( $post->ID, '_tvrr_enabled', true );
	$days    = get_post_meta( $post->ID, '_tvrr_days', true );
	woocommerce_wp_checkbox(
		array(
			'id'          => '_tvrr_enabled',
			'label'       => __( 'Enable reorder reminders', 'tryvertising-reorder-reminders' ),
			'description' => __( 'Send a reminder when this product is likely running out.', 'tryvertising-reorder-reminders' ),
			'value'       => ( '' === $enabled ) ? 'no' : $enabled,
		)
	);
	woocommerce_wp_text_input(
		array(
			'id'                => '_tvrr_days',
			'label'             => __( 'Reminder interval (days)', 'tryvertising-reorder-reminders' ),
			'description'       => __( 'Leave blank to use the shop default. 0 means no reminder for this product.', 'tryvertising-reorder-reminders' ),
			'type'              => 'number',
			'custom_attributes' => array( 'min' => '0' ),
			'value'             => $days,
		)
	);
}
add_action( 'woocommerce_product_options_general_product_data', 'tvrr_product_fields' );

function tvrr_save_product_fields( $post_id ) {
	if ( ! isset( $_POST['_tvrr_enabled_nonce'] ) && ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$enabled = isset( $_POST['_tvrr_enabled'] ) ? 'yes' : 'no';
	update_post_meta( $post_id, '_tvrr_enabled', $enabled );
	if ( isset( $_POST['_tvrr_days'] ) && '' !== $_POST['_tvrr_days'] ) {
		update_post_meta( $post_id, '_tvrr_days', max( 0, absint( $_POST['_tvrr_days'] ) ) );
	} else {
		delete_post_meta( $post_id, '_tvrr_days' );
	}
}
add_action( 'woocommerce_process_product_meta', 'tvrr_save_product_fields' );

function tvrr_variation_fields( $loop, $variation_data, $variation ) {
	$enabled = get_post_meta( $variation->ID, '_tvrr_enabled', true );
	$days    = get_post_meta( $variation->ID, '_tvrr_days', true );
	woocommerce_wp_checkbox(
		array(
			'id'            => '_tvrr_enabled[' . $loop . ']',
			'label'         => __( 'Enable reorder reminders', 'tryvertising-reorder-reminders' ),
			'value'         => ( '' === $enabled ) ? 'no' : $enabled,
			'wrapper_class' => 'form-row form-row-full',
		)
	);
	woocommerce_wp_text_input(
		array(
			'id'            => '_tvrr_days[' . $loop . ']',
			'label'         => __( 'Reminder interval (days)', 'tryvertising-reorder-reminders' ),
			'type'          => 'number',
			'custom_attributes' => array( 'min' => '0' ),
			'value'         => $days,
			'wrapper_class' => 'form-row form-row-full',
		)
	);
}
add_action( 'woocommerce_product_after_variable_attributes', 'tvrr_variation_fields', 10, 3 );

function tvrr_save_variation_fields( $variation_id, $loop ) {
	$enabled = isset( $_POST['_tvrr_enabled'][ $loop ] ) ? 'yes' : 'no';
	update_post_meta( $variation_id, '_tvrr_enabled', $enabled );
	if ( isset( $_POST['_tvrr_days'][ $loop ] ) && '' !== $_POST['_tvrr_days'][ $loop ] ) {
		update_post_meta( $variation_id, '_tvrr_days', max( 0, absint( $_POST['_tvrr_days'][ $loop ] ) ) );
	} else {
		delete_post_meta( $variation_id, '_tvrr_days' );
	}
}
add_action( 'woocommerce_save_product_variation', 'tvrr_save_variation_fields', 10, 2 );

/**
 * Resolve the interval in days for a product/variation.
 * Order: variation interval, product interval, shop default. 0 = no reminder.
 *
 * @param int $product_id Product or variation ID as ordered.
 * @param int $parent_id  Parent product ID (0 for simple products).
 * @return int
 */
function tvrr_get_interval_days( $product_id, $parent_id = 0 ) {
	$days = get_post_meta( $product_id, '_tvrr_days', true );
	if ( '' !== $days && null !== $days ) {
		return max( 0, (int) $days );
	}
	if ( $parent_id ) {
		$days = get_post_meta( $parent_id, '_tvrr_days', true );
		if ( '' !== $days && null !== $days ) {
			return max( 0, (int) $days );
		}
	}
	$s = tvrr_get_settings();
	return max( 0, (int) $s['default_days'] );
}

function tvrr_is_reminder_enabled( $product_id, $parent_id = 0 ) {
	$enabled = get_post_meta( $product_id, '_tvrr_enabled', true );
	if ( '' === $enabled && $parent_id ) {
		$enabled = get_post_meta( $parent_id, '_tvrr_enabled', true );
	}
	// Default is off: a store must opt a product in, so reminders are never
	// sent for a product the owner has not enabled.
	return 'yes' === $enabled;
}
