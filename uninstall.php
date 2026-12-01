<?php
/**
 * Uninstaller.
 *
 * Runs when the plugin is deleted, not on deactivation. Deletes nothing unless
 * "Remove all plugin data on uninstall" is ticked.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'WP_UNINSTALL_PLUGIN' ) || die();

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/functions-private.php';
require_once __DIR__ . '/includes/class-github-updater.php';

wp_clear_scheduled_hook( CRON_DAILY_DNS_CHECK );

$wpdkm_settings = get_option( OPT_SETTINGS, array() );

$wpdkm_remove_data = is_array( $wpdkm_settings )
	&& (bool) filter_var( $wpdkm_settings[ SETTING_REMOVE_ON_UNINSTALL ] ?? false, FILTER_VALIDATE_BOOLEAN );

if ( $wpdkm_remove_data ) {
	global $wpdb;

	// Found by prefix, so options from older versions go too.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off prefix lookup at uninstall; there is no API for it.
	$wpdkm_option_names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( OPTION_PREFIX ) . '%'
		)
	);

	foreach ( $wpdkm_option_names as $wpdkm_option_name ) {
		delete_option( $wpdkm_option_name );
	}

	delete_transients_by_prefix( array( TRANSIENT_CAPTURE_PREFIX, TRANSIENT_DNS_CHECK_PREFIX, TRANSIENT_ZONE_PREFIX ) );
	Github_Updater::delete_cache( basename( __DIR__ ) );
}
