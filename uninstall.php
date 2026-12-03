<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'tvrr_settings' );
delete_option( 'tvrr_unsubscribed' );
wp_clear_scheduled_hook( 'tvrr_daily_check' );
