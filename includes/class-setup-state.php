<?php
/**
 * Setup state service.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

/**
 * Tracks how far setup has got, shows the admin notice for the next step, and re-checks
 * the DNS record daily.
 *
 * See docs/state-machine.md for the states and transitions.
 *
 * @since 1.2.0
 */
class Setup_State {

	/**
	 * DNS statuses that are a definite answer that the record is not right.
	 *
	 * @since 1.2.0
	 *
	 * @var string[]
	 */
	private const DEFINITE_FAILURES = array(
		DNS_MISMATCH,
		DNS_NXDOMAIN,
		DNS_PARSE_ERROR,
		DNS_DOUBLED_ZONE,
		DNS_MISSING_DOMAINKEY_LABEL,
		DNS_MULTIPLE_RECORDS,
	);

	/**
	 * Get the stored state, or null when none is stored or the stored value is unknown.
	 *
	 * @since 1.2.0
	 *
	 * @return string|null A SETUP_STATE_* value.
	 */
	public function get_state(): ?string {
		$stored = get_option( OPT_SETUP_STATE, null );
		$result = null;

		if ( is_null( $stored ) ) {
			// Not worked out since the last reset.
		} elseif ( in_array( $stored, $this->get_states(), true ) ) {
			$result = $stored;
		} else {
			log_error( sprintf( '%s holds the unknown state %s; working it out again.', OPT_SETUP_STATE, wp_json_encode( $stored ) ) );
		}

		return $result;
	}

	/**
	 * Work the state out from scratch and store it, the only place the state is written.
	 *
	 * Makes one DNS lookup when a key is stored, unless $dns_result is passed in. A failed
	 * lookup counts as a match when the same record and key were confirmed before (D16).
	 *
	 * @since 1.2.0
	 *
	 * @param array<string, mixed>|null $dns_result A Verifier::check_dns() result to use instead of looking up.
	 *
	 * @return string The new SETUP_STATE_* value.
	 */
	public function advance( ?array $dns_result = null ): string {
		$plugin = Plugin::instance();
		$state  = SETUP_STATE_UNCONFIGURED;

		if ( $plugin->get_keypair()->has_key() ) {
			$state       = SETUP_STATE_KEY_GENERATED;
			$dns_result  = $dns_result ?? $plugin->get_verifier()->check_dns();
			$status      = (string) ( $dns_result['status'] ?? '' );
			$fingerprint = $this->get_record_fingerprint();

			if ( DNS_MATCH === $status ) {
				update_option( OPT_DNS_VALIDATED, $fingerprint, false );
				delete_option( OPT_DNS_MONITOR );
			} elseif ( in_array( $status, self::DEFINITE_FAILURES, true ) ) {
				delete_option( OPT_DNS_VALIDATED );
			} else {
				// No definite answer: whatever was confirmed before still stands.
			}

			$is_confirmed = DNS_MATCH === $status
				|| ( DNS_LOOKUP_FAILED === $status && get_option( OPT_DNS_VALIDATED ) === $fingerprint );

			if ( $is_confirmed ) {
				$state = $plugin->get_settings()->get_bool( SETTING_ENABLED ) ? SETUP_STATE_SIGNING_ENABLED : SETUP_STATE_DNS_VALIDATED;
			}
		}

		update_option( OPT_SETUP_STATE, $state, true );
		log_debug( 'setup state is now ' . $state );

		return $state;
	}

	/**
	 * Forget the state when the settings or the key change, so it is worked out again.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $option_name Name of the option that changed.
	 *
	 * @return void
	 */
	public function reset( mixed $option_name ): void {
		if ( OPT_SETTINGS === $option_name || OPT_KEYPAIR === $option_name ) {
			delete_option( OPT_SETUP_STATE );
			delete_option( OPT_DNS_MONITOR );
		}
	}

	/**
	 * Work the state out on an admin screen when none, or an unknown one, is stored; the only lazy trigger.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function advance_if_missing(): void {
		if ( current_user_can( CAP_MANAGE ) && is_null( $this->get_state() ) ) {
			$this->advance();
		}
	}

	/**
	 * Check whether signing is turned on before the DNS record has been confirmed.
	 *
	 * @since 1.2.0
	 *
	 * @return bool
	 */
	public function is_signing_unverified(): bool {
		return SETUP_STATE_KEY_GENERATED === $this->get_state()
			&& Plugin::instance()->get_settings()->get_bool( SETTING_ENABLED );
	}

	/**
	 * Show the notice for the next setup step. Reads the stored state; never looks anything up.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function render_notice(): void {
		$notice = current_user_can( CAP_MANAGE ) ? $this->get_notice() : null;

		if ( ! is_null( $notice ) ) {
			printf(
				'<div class="notice notice-%s"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
				esc_attr( $notice['level'] ),
				esc_html( PLUGIN_NAME ),
				esc_html( $notice['message'] ),
				esc_url( $notice['url'] ),
				esc_html( $notice['link_text'] )
			);
		}
	}

	/**
	 * Get the notice for the current state and screen, or null when there is none.
	 *
	 * @since 1.2.0
	 *
	 * @return array{level: string, message: string, url: string, link_text: string}|null
	 */
	private function get_notice(): ?array {
		$state     = $this->get_state();
		$screen    = get_current_screen();
		$screen_id = $screen instanceof \WP_Screen ? $screen->id : '';
		$notice    = null;

		if ( SETUP_STATE_UNCONFIGURED === $state && 'plugins' === $screen_id ) {
			// Only on the Plugins screen: the settings page already shows the generate prompt.
			$notice = array(
				'level'     => 'info',
				'message'   => __( 'DKIM signing is not set up yet. Generate a key pair and publish its DNS record.', 'wpmail-dkim-sign' ),
				'url'       => get_settings_url(),
				'link_text' => __( 'Set up DKIM signing', 'wpmail-dkim-sign' ),
			);
		} elseif ( SETUP_STATE_KEY_GENERATED === $state && $this->is_signing_unverified() ) {
			$notice = array(
				'level'     => 'error',
				'message'   => __( 'Signing is turned on, but the DNS record has not been confirmed to match the current key, so receiving servers may reject the signature.', 'wpmail-dkim-sign' ),
				'url'       => get_settings_url() . '#' . TAB_VERIFY,
				'link_text' => __( 'Check the DNS record', 'wpmail-dkim-sign' ),
			);
		} elseif ( SETUP_STATE_KEY_GENERATED === $state ) {
			$notice = array(
				'level'     => 'warning',
				'message'   => __( 'Publish the DKIM DNS record, then press "Check DNS record" to confirm it is in place.', 'wpmail-dkim-sign' ),
				'url'       => get_settings_url() . '#' . TAB_VERIFY,
				'link_text' => __( 'Check the DNS record', 'wpmail-dkim-sign' ),
			);
		} elseif ( SETUP_STATE_DNS_VALIDATED === $state ) {
			$notice = array(
				'level'     => 'warning',
				'message'   => __( 'The DNS record is confirmed and DKIM signing is ready, but it is turned off. Tick "Enabled" on the Setup tab and save.', 'wpmail-dkim-sign' ),
				'url'       => get_settings_url(),
				'link_text' => __( 'Turn on DKIM signing', 'wpmail-dkim-sign' ),
			);
		} else {
			// Signing enabled, unconfigured off the Plugins screen, or no state stored yet.
		}

		return $notice;
	}

	/**
	 * Re-check the DNS record once a day, dropping back to key-generated after repeated definite failures.
	 *
	 * Never changes the enabled setting. See docs/state-machine.md.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function run_daily_check(): void {
		$state = $this->get_state();

		if ( SETUP_STATE_DNS_VALIDATED === $state || SETUP_STATE_SIGNING_ENABLED === $state ) {
			$result  = Plugin::instance()->get_verifier()->check_dns();
			$status  = (string) ( $result['status'] ?? '' );
			$monitor = $this->get_monitor();

			if ( DNS_MATCH === $status ) {
				$monitor['consecutive_failures'] = 0;
			} elseif ( in_array( $status, self::DEFINITE_FAILURES, true ) ) {
				++$monitor['consecutive_failures'];
			} else {
				log_error( sprintf( 'daily DNS check of %s gave no definite answer (%s); trying again tomorrow.', (string) ( $result['name'] ?? '' ), $status ) );
			}

			$monitor['last_checked_at'] = (string) ( $result['checked_at'] ?? get_formatted_now() );
			$monitor['last_status']     = $status;

			if ( $monitor['consecutive_failures'] >= DNS_FAILURES_BEFORE_REGRESS ) {
				log_error( sprintf( 'daily DNS check of %s failed %d times running (%s); setup state dropped back.', (string) ( $result['name'] ?? '' ), $monitor['consecutive_failures'], $status ) );
				$this->advance( $result );
				$this->send_regression_email( $result );
				$monitor['consecutive_failures'] = 0;
			}

			update_option( OPT_DNS_MONITOR, $monitor, false );
		}
	}

	/**
	 * Get the daily check's stored record, with defaults for anything missing.
	 *
	 * @since 1.2.0
	 *
	 * @return array{consecutive_failures: int, last_checked_at: string, last_status: string}
	 */
	private function get_monitor(): array {
		$stored = get_option( OPT_DNS_MONITOR, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'consecutive_failures' => max( 0, (int) ( $stored['consecutive_failures'] ?? 0 ) ),
			'last_checked_at'      => (string) ( $stored['last_checked_at'] ?? '' ),
			'last_status'          => (string) ( $stored['last_status'] ?? '' ),
		);
	}

	/**
	 * Email the site admin that the DNS record stopped matching.
	 *
	 * @since 1.2.0
	 *
	 * @param array<string, mixed> $result The failing Verifier::check_dns() result.
	 *
	 * @return void
	 */
	private function send_regression_email( array $result ): void {
		$subject = sprintf(
			/* translators: 1: plugin name, 2: site name. */
			__( '[%1$s] The DKIM DNS record for %2$s needs attention', 'wpmail-dkim-sign' ),
			PLUGIN_NAME,
			wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES )
		);

		$body = sprintf(
			/* translators: 1: plugin name, 2: site URL, 3: DNS record name, 4: internal status code, 5: settings page URL. */
			__( "%1\$s on %2\$s checks its DKIM DNS record every day. The record at %3\$s has failed two checks in a row (result: %4\$s).\n\nSigning has been left as it was. Receiving mail servers may now reject the signature on mail from this site.\n\nOpen the Verify tab and press \"Check DNS record\" for details:\n%5\$s", 'wpmail-dkim-sign' ),
			PLUGIN_NAME,
			(string) home_url(),
			(string) ( $result['name'] ?? '' ),
			(string) ( $result['status'] ?? '' ),
			get_settings_url() . '#' . TAB_VERIFY
		);

		if ( ! wp_mail( (string) get_option( 'admin_email' ), $subject, $body ) ) {
			log_error( 'could not send the DNS record alert to admin_email.' );
		}
	}

	/**
	 * Fingerprint the record name and public key, so a confirmation is tied to both.
	 *
	 * @since 1.2.0
	 *
	 * @return string
	 */
	private function get_record_fingerprint(): string {
		$plugin   = Plugin::instance();
		$settings = $plugin->get_settings();
		$name     = $settings->get_string( SETTING_SELECTOR ) . '._domainkey.' . $settings->get_string( SETTING_DOMAIN );

		return hash( 'sha256', $name . '|' . (string) $plugin->get_keypair()->get_public_dkim_value() );
	}

	/**
	 * Get every state, in order.
	 *
	 * @since 1.2.0
	 *
	 * @return string[]
	 */
	private function get_states(): array {
		return array(
			SETUP_STATE_UNCONFIGURED,
			SETUP_STATE_KEY_GENERATED,
			SETUP_STATE_DNS_VALIDATED,
			SETUP_STATE_SIGNING_ENABLED,
		);
	}
}
