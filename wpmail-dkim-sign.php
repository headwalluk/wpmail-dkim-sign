<?php
/**
 * Plugin Name:       WP Mail DKIM Sign
 * Plugin URI:        https://headwall-hosting.com/plugins/wpmail-dkim-sign/
 * Description:       DKIM-signs outbound wp_mail() messages at the WordPress layer, so the DKIM-Signature header is attached before the message leaves the site for the upstream MTA. RSA-2048, single signing domain.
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
require_once __DIR__ . '/includes/class-plugin.php';

// GitHub auto-updates (admin, cron and WP-CLI only; front-end requests never check for updates).
if ( is_admin() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	require_once __DIR__ . '/includes/class-github-updater.php';
	new \WPMail_DKIM_Sign\Github_Updater( WPDKM_FILE, \WPMail_DKIM_Sign\UPDATER_GITHUB_REPO, WPDKM_VERSION, 'wpdkm_updater_enabled' );
}

/**
 * Write the default settings row on activation; must-use installs get it from Plugin::check_first_run().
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
 * Delete the Verify tab's temporary results; settings and the key are kept.
 *
 * @since 1.2.0
 *
 * @return void
 */
function wpdkm_deactivate(): void {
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
