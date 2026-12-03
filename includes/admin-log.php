<?php
/**
 * Reminder log admin page: sent / pending / failed / cancelled.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tvrr_log_page() {
	$posts = get_posts(
		array(
			'post_type'      => 'tvrr_reminder',
			'post_status'    => 'private',
			'posts_per_page' => 200,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Reorder Reminder Log', 'tryvertising-reorder-reminders' ); ?></h1>
		<table class="widefat">
			<thead><tr>
				<th><?php esc_html_e( 'Product', 'tryvertising-reorder-reminders' ); ?></th>
				<th><?php esc_html_e( 'Customer', 'tryvertising-reorder-reminders' ); ?></th>
				<th><?php esc_html_e( 'Due', 'tryvertising-reorder-reminders' ); ?></th>
				<th><?php esc_html_e( 'Status', 'tryvertising-reorder-reminders' ); ?></th>
				<th><?php esc_html_e( 'Order', 'tryvertising-reorder-reminders' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $posts ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No reminders yet.', 'tryvertising-reorder-reminders' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $posts as $p ) : ?>
				<tr>
					<td><?php echo esc_html( $p->post_title ); ?></td>
					<td><?php echo esc_html( get_post_meta( $p->ID, '_tvrr_email', true ) ); ?></td>
					<td><?php echo esc_html( get_post_meta( $p->ID, '_tvrr_due_date', true ) ); ?></td>
					<td><?php echo esc_html( get_post_meta( $p->ID, '_tvrr_status', true ) ); ?></td>
					<td><?php echo absint( get_post_meta( $p->ID, '_tvrr_order_id', true ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

function tvrr_register_log_menu() {
	add_submenu_page(
		'woocommerce',
		__( 'Reorder Reminder Log', 'tryvertising-reorder-reminders' ),
		__( 'Reorder Log', 'tryvertising-reorder-reminders' ),
		'manage_woocommerce',
		'tvrr-log',
		'tvrr_log_page'
	);
}
add_action( 'admin_menu', 'tvrr_register_log_menu' );
