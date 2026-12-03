<?php
/**
 * Settings: global defaults, test email, unsubscribe handling is in email.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tvrr_get_settings() {
	$defaults = array(
		'enabled'       => 'yes',
		'default_days'  => 30,
		'email_subject' => __( 'Time to reorder?', 'tryvertising-reorder-reminders' ),
	);
	$saved = get_option( 'tvrr_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array_merge( $defaults, $saved );
}

function tvrr_settings_init() {
	add_settings_section( 'tvrr_main', null, '__return_null', 'tvrr-settings' );
	add_settings_field(
		'tvrr_enabled',
		__( 'Enable reminders', 'tryvertising-reorder-reminders' ),
		'tvrr_render_checkbox_field',
		'tvrr-settings',
		'tvrr_main',
		array(
			'key'   => 'enabled',
			'label' => __( 'Send reorder reminders for eligible products.', 'tryvertising-reorder-reminders' ),
		)
	);
	add_settings_field(
		'tvrr_default_days',
		__( 'Default interval (days)', 'tryvertising-reorder-reminders' ),
		'tvrr_render_number_field',
		'tvrr-settings',
		'tvrr_main',
		array(
			'key'         => 'default_days',
			'description' => __( 'Used when a product has no per-product interval. 0 disables reminders for products without an interval.', 'tryvertising-reorder-reminders' ),
		)
	);
	add_settings_field(
		'tvrr_email_subject',
		__( 'Reminder email subject', 'tryvertising-reorder-reminders' ),
		'tvrr_render_text_field',
		'tvrr-settings',
		'tvrr_main',
		array(
			'key' => 'email_subject',
		)
	);
	register_setting( 'tvrr_settings_group', 'tvrr_settings', 'tvrr_sanitize_settings' );
}
add_action( 'admin_init', 'tvrr_settings_init' );

function tvrr_sanitize_settings( $input ) {
	$out = array();
	$out['enabled']       = ( isset( $input['enabled'] ) && 'yes' === $input['enabled'] ) ? 'yes' : 'no';
	$out['default_days']  = isset( $input['default_days'] ) ? max( 0, absint( $input['default_days'] ) ) : 30;
	$out['email_subject'] = isset( $input['email_subject'] ) ? sanitize_text_field( wp_unslash( $input['email_subject'] ) ) : '';
	if ( '' === $out['email_subject'] ) {
		$out['email_subject'] = __( 'Time to reorder?', 'tryvertising-reorder-reminders' );
	}
	return $out;
}

function tvrr_render_checkbox_field( $args ) {
	$s = tvrr_get_settings();
	printf(
		'<label><input type="checkbox" name="tvrr_settings[%s]" value="yes" %s> %s</label>',
		esc_attr( $args['key'] ),
		checked( 'yes', $s[ $args['key'] ], false ),
		esc_html( $args['label'] )
	);
}

function tvrr_render_number_field( $args ) {
	$s = tvrr_get_settings();
	printf(
		'<input type="number" min="0" name="tvrr_settings[%s]" value="%d">',
		esc_attr( $args['key'] ),
		absint( $s[ $args['key'] ] )
	);
	if ( ! empty( $args['description'] ) ) {
		echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
	}
}

function tvrr_render_text_field( $args ) {
	$s = tvrr_get_settings();
	printf(
		'<input type="text" class="regular-text" name="tvrr_settings[%s]" value="%s">',
		esc_attr( $args['key'] ),
		esc_attr( $s[ $args['key'] ] )
	);
}

function tvrr_settings_page() {
	if ( isset( $_POST['tvrr_test_email'] ) && check_admin_referer( 'tvrr_test_email' ) ) {
		$sent = tvrr_send_test_email();
		if ( $sent ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Test reminder email sent to the site admin email.', 'tryvertising-reorder-reminders' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Test reminder email could not be sent. Check the mail setup on this site.', 'tryvertising-reorder-reminders' ) . '</p></div>';
		}
	}
	if ( isset( $_POST['tvrr_run_now'] ) && check_admin_referer( 'tvrr_run_now' ) ) {
		$n = tvrr_run_daily_check();
		/* translators: %d: number of reminders processed */
		echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Daily check run: %d reminder(s) processed.', 'tryvertising-reorder-reminders' ), $n ) ) . '</p></div>';
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Tryvertising Reorder Reminders', 'tryvertising-reorder-reminders' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'tvrr_settings_group' ); ?>
			<?php do_settings_sections( 'tvrr-settings' ); ?>
			<?php submit_button(); ?>
		</form>
		<hr>
		<form method="post">
			<?php wp_nonce_field( 'tvrr_test_email' ); ?>
			<?php submit_button( __( 'Send test email', 'tryvertising-reorder-reminders' ), 'secondary', 'tvrr_test_email' ); ?>
		</form>
		<form method="post">
			<?php wp_nonce_field( 'tvrr_run_now' ); ?>
			<?php submit_button( __( 'Run daily check now', 'tryvertising-reorder-reminders' ), 'secondary', 'tvrr_run_now' ); ?>
		</form>
		<p class="description"><?php esc_html_e( 'Reminder emails are plain text with a reorder link. Delivery depends on the mail setup on this site; on a local test site with no mail transport, wp_mail will fail and the reminder is logged as failed, not sent.', 'tryvertising-reorder-reminders' ); ?></p>
	</div>
	<?php
}

function tvrr_register_menu() {
	add_submenu_page(
		'woocommerce',
		__( 'Tryvertising Reorder Reminders', 'tryvertising-reorder-reminders' ),
		__( 'Tryvertising Reorder Reminders', 'tryvertising-reorder-reminders' ),
		'manage_woocommerce',
		'tvrr-settings',
		'tvrr_settings_page'
	);
}
add_action( 'admin_menu', 'tvrr_register_menu' );
