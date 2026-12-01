<?php
/**
 * Plugin Name:       WP Mail DKIM Sign
 * Plugin URI:        https://headwall-hosting.com/plugins/wpmail-dkim-sign/
 * Description:       Adds a DKIM signature to outgoing wp_mail() messages before they leave the site for the upstream mail server. RSA-2048, one signing domain.
 * Version:           1.1.1
 * Requires at least: 6.9
 * Requires PHP:      8.2
 * Author:            Paul Faulkner
 * Author URI:        https://headwall-hosting.com/a-web-guys-blog/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpmail-dkim-sign
 * Domain Path:       /languages
 *
 * @package WPMail_DKIM_Sign
 */

defined( 'ABSPATH' ) || die();

define( 'WPDKM_VERSION', '1.1.1' );
define( 'WPDKM_FILE', __FILE__ );
define( 'WPDKM_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPDKM_URL', plugin_dir_url( __FILE__ ) );
define( 'WPDKM_BASENAME', plugin_basename( __FILE__ ) );

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/functions-private.php';

require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-keypair.php';
require_once __DIR__ . '/includes/class-signer.php';
require_once __DIR__ . '/includes/class-verifier.php';
require_once __DIR__ . '/includes/class-setup-state.php';
require_once __DIR__ . '/includes/class-plugin.php';

// GitHub auto-updates (admin, cron and WP-CLI only; front-end requests never check for updates).
if ( is_admin() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	require_once __DIR__ . '/includes/class-github-updater.php';
	new \WPMail_DKIM_Sign\Github_Updater( WPDKM_FILE, \WPMail_DKIM_Sign\UPDATER_GITHUB_REPO, WPDKM_VERSION, 'wpdkm_updater_enabled' );
}

/**
 * Write the default settings and schedule the daily DNS check; must-use installs get both from Plugin::check_first_run().
 *
 * @since 1.2.0
 *
 * @return void
 */
function wpdkm_activate(): void {
	\WPMail_DKIM_Sign\Plugin::instance()->check_first_run();
}
register_activation_hook( __FILE__, 'wpdkm_activate' );

/**
 * Unschedule the daily DNS check and delete the Verify tab's temporary results; settings and the key are kept.
 *
 * @since 1.2.0
 *
 * @return void
 */
function wpdkm_deactivate(): void {
	wp_clear_scheduled_hook( \WPMail_DKIM_Sign\CRON_DAILY_DNS_CHECK );
	\WPMail_DKIM_Sign\delete_transients_by_prefix(
		array( \WPMail_DKIM_Sign\TRANSIENT_CAPTURE_PREFIX, \WPMail_DKIM_Sign\TRANSIENT_DNS_CHECK_PREFIX )
	);
}
register_deactivation_hook( __FILE__, 'wpdkm_deactivate' );

/**
 * Start the plugin.
 *
 * @since 1.0.0
 *
 * @return void
 */
function wpdkm_run(): void {
	\WPMail_DKIM_Sign\Plugin::instance()->run();
}
wpdkm_run();
