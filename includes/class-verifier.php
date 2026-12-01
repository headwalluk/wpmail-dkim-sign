<?php
/**
 * Verifier service.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

use PHPMailer\PHPMailer\PHPMailer;

defined( 'ABSPATH' ) || die();

/**
 * The Verify tab: a test email with its signed headers captured, and a DNS record check.
 *
 * Results are kept in per-user transients and read back when the page renders.
 *
 * @since 1.0.0
 */
class Verifier {

	/**
	 * True only while run_test_send() is waiting for capture_headers() to fire.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	private bool $is_capturing = false;

	/**
	 * Handle the Send test email form.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_test_email(): void {
		check_admin_referer( ACTION_TEST_EMAIL, NONCE_TEST_EMAIL );
		require_manage_capability();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$recipient = isset( $_POST['wpdkm_recipient'] ) ? sanitize_email( wp_unslash( $_POST['wpdkm_recipient'] ) ) : '';

		if ( '' === $recipient || ! is_email( $recipient ) ) {
			redirect_to_settings( NOTICE_TEST_INVALID_RECIPIENT, TAB_VERIFY );
		} else {
			$this->run_test_send( $recipient );
		}
	}

	/**
	 * Send the test email from the signing domain, capturing its headers after signing.
	 *
	 * @since 1.0.0
	 *
	 * @param string $recipient Validated recipient address.
	 *
	 * @return void
	 */
	private function run_test_send( string $recipient ): void {
		$domain = Plugin::instance()->get_settings()->get_string( SETTING_DOMAIN );

		$subject = sprintf(
			/* translators: 1: plugin name, 2: site name. */
			__( '[%1$s] Test from %2$s', 'wpmail-dkim-sign' ),
			PLUGIN_NAME,
			// blogname is stored HTML-escaped; decode it for the plain-text subject, as core's own emails do.
			wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES )
		);

		$body = sprintf(
			/* translators: 1: plugin name, 2: site URL. */
			__( "This is a test email from the %1\$s plugin on %2\$s.\n\nIf this message arrived, the basic delivery path is working. Inspect the Authentication-Results header at the receiving mailbox to confirm dkim=pass.", 'wpmail-dkim-sign' ),
			PLUGIN_NAME,
			(string) home_url()
		);

		$headers = array(
			sprintf( 'From: %s <%s@%s>', PLUGIN_NAME, TEST_SENDER_LOCAL_PART, $domain ),
		);

		delete_transient( $this->get_test_transient_key() );

		// Added only for this send, and removed straight after.
		$this->is_capturing = true;
		add_action( 'phpmailer_init', array( $this, 'capture_headers' ), CAPTURE_PRIORITY, 1 );

		$was_accepted = wp_mail( $recipient, $subject, $body, $headers );

		remove_action( 'phpmailer_init', array( $this, 'capture_headers' ), CAPTURE_PRIORITY );
		$this->is_capturing = false;

		$captured = get_transient( $this->get_test_transient_key() );

		if ( ! is_array( $captured ) ) {
			$captured = array(
				'headers'        => '',
				'dkim_signature' => null,
				'skip_reason'    => describe_skip( SKIP_HOOK_DID_NOT_FIRE ),
			);
		}

		$captured['sent_at']          = get_formatted_now();
		$captured['recipient']        = $recipient;
		$captured['wp_mail_returned'] = (bool) $was_accepted;

		set_transient( $this->get_test_transient_key(), $captured, VERIFY_RESULT_TTL );

		redirect_to_settings( $was_accepted ? NOTICE_TEST_SENT : NOTICE_TEST_FAILED, TAB_VERIFY );
	}

	/**
	 * Record the test message's headers after Signer has run, once per test send.
	 *
	 * Calls preSend() so PHPMailer builds the signed headers before they are read.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $phpmailer PHPMailer instance.
	 *
	 * @return void
	 */
	public function capture_headers( mixed $phpmailer ): void {
		if ( ! $this->is_capturing ) {
			// Not in a test send.
		} elseif ( ! ( $phpmailer instanceof PHPMailer ) ) {
			// Nothing to capture; run_test_send() records the stub result.
			$this->is_capturing = false;
		} else {
			$this->is_capturing = false;

			$headers_block = '';
			$mime          = '';

			try {
				$phpmailer->preSend();
				$mime = (string) $phpmailer->getSentMIMEMessage();
			} catch ( \Throwable $exception ) {
				$headers_block = sprintf( 'preSend exception: %s', $exception->getMessage() );
				log_error( 'Verifier: test email ' . $headers_block );
			}

			if ( '' === $headers_block && '' !== $mime ) {
				$blank_line_position = strpos( $mime, "\r\n\r\n" );
				$headers_block       = false === $blank_line_position ? $mime : substr( $mime, 0, $blank_line_position );
			}

			set_transient(
				$this->get_test_transient_key(),
				array(
					'headers'        => $headers_block,
					'dkim_signature' => $this->extract_dkim_signature( $headers_block ),
					'skip_reason'    => Plugin::instance()->get_signer()->get_last_skip_message(),
				),
				VERIFY_RESULT_TTL
			);
		}
	}

	/**
	 * Handle the Check DNS record form with a fresh, uncached lookup.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_check_dns(): void {
		check_admin_referer( ACTION_CHECK_DNS, NONCE_CHECK_DNS );
		require_manage_capability();

		$result = $this->check_dns();
		set_transient( $this->get_dns_transient_key(), $result, VERIFY_RESULT_TTL );
		Plugin::instance()->get_setup_state()->advance( $result );

		redirect_to_settings( NOTICE_DNS_CHECKED, TAB_VERIFY );
	}

	/**
	 * Look up the configured record and compare it with the stored key.
	 *
	 * @since 1.2.0
	 *
	 * @return array{status: string, published_b64: string|null, detail: string|null, misconfig_name?: string, checked_at: string, name: string}
	 */
	public function check_dns(): array {
		$plugin   = Plugin::instance();
		$settings = $plugin->get_settings();
		$selector = $settings->get_string( SETTING_SELECTOR );
		$domain   = $settings->get_string( SETTING_DOMAIN );
		$name     = $selector . '._domainkey.' . $domain;

		$result               = $this->lookup_and_compare( $name, $plugin->get_keypair()->get_public_dkim_value(), compute_zone( $domain ), $selector, $domain );
		$result['checked_at'] = get_formatted_now();
		$result['name']       = $name;

		return $result;
	}

	/**
	 * Look up the record and compare its p= with the local key, giving a DNS_* status.
	 *
	 * When nothing is published at the name, looks for the record at the names that
	 * common DNS-entry mistakes produce. A lookup that errors, with no probe hit,
	 * gives DNS_LOOKUP_FAILED rather than DNS_NXDOMAIN.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $name      The record's intended name.
	 * @param string|null $local_b64 Local public key, or null when none is stored.
	 * @param string|null $zone      Authoritative zone, or null.
	 * @param string      $selector  DKIM selector.
	 * @param string      $domain    Signing domain.
	 *
	 * @return array{status: string, published_b64: string|null, detail: string|null, misconfig_name?: string}
	 */
	private function lookup_and_compare( string $name, ?string $local_b64, ?string $zone, string $selector, string $domain ): array {
		$result = array(
			'status'        => DNS_NXDOMAIN,
			'published_b64' => null,
			'detail'        => null,
		);

		if ( is_null( $local_b64 ) ) {
			$result['status'] = DNS_NO_LOCAL_KEY;
		} else {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dns_get_record() warns on NXDOMAIN; the empty result is handled below.
			$records = @dns_get_record( $name, DNS_TXT );

			if ( is_array( $records ) && ! empty( $records ) ) {
				$published = $this->find_dkim_p_value( $records );

				if ( is_null( $published ) ) {
					$result['status'] = DNS_PARSE_ERROR;
				} elseif ( $published === $local_b64 ) {
					$result['status']        = DNS_MATCH;
					$result['published_b64'] = $published;
				} else {
					$result['status']        = DNS_MISMATCH;
					$result['published_b64'] = $published;
				}
			} else {
				$misconfig = $this->probe_misconfigurations( $name, $zone, $selector, $domain );

				if ( ! is_null( $misconfig ) ) {
					$result = $misconfig;
				} elseif ( false === $records ) {
					// Some PHP builds also return false for NXDOMAIN, so this is not taken as a definite answer.
					$result['status'] = DNS_LOOKUP_FAILED;
				} else {
					// Nothing published at the name or at the probed names.
				}
			}
		}

		return $result;
	}

	/**
	 * Look for the record where a doubled zone or a missing _domainkey label would put it.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $intended_name The record's intended name.
	 * @param string|null $zone          Authoritative zone; the doubled-zone check needs it.
	 * @param string      $selector      DKIM selector.
	 * @param string      $domain        Signing domain.
	 *
	 * @return array{status: string, published_b64: string|null, detail: string|null, misconfig_name: string}|null
	 */
	private function probe_misconfigurations( string $intended_name, ?string $zone, string $selector, string $domain ): ?array {
		$result = null;

		if ( ! is_null( $zone ) ) {
			$doubled = $intended_name . '.' . $zone;
			$found   = $this->find_dkim_p_at( $doubled );

			if ( ! is_null( $found ) ) {
				$result = array(
					'status'         => DNS_DOUBLED_ZONE,
					'published_b64'  => $found,
					'detail'         => sprintf(
						/* translators: 1: DNS zone, 2: name the record was found at, 3: name it should be at. */
						__( 'Your DNS provider added the zone "%1$s" automatically, so the record is at "%2$s" instead of "%3$s". Edit the Host field at your provider so it does not include the zone.', 'wpmail-dkim-sign' ),
						$zone,
						$doubled,
						$intended_name
					),
					'misconfig_name' => $doubled,
				);
			}
		}

		if ( is_null( $result ) ) {
			$missing_label = $selector . '.' . $domain;
			$found         = $this->find_dkim_p_at( $missing_label );

			if ( ! is_null( $found ) ) {
				$result = array(
					'status'         => DNS_MISSING_DOMAINKEY_LABEL,
					'published_b64'  => $found,
					'detail'         => sprintf(
						/* translators: %s: name the record was found at. */
						__( 'A DKIM record exists at "%s", but without the "_domainkey" label. The record name must have "._domainkey." between the selector and the signing domain.', 'wpmail-dkim-sign' ),
						$missing_label
					),
					'misconfig_name' => $missing_label,
				);
			}
		}

		return $result;
	}

	/**
	 * Look up a name and return the first DKIM record's p= value, or null.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name DNS name.
	 *
	 * @return string|null
	 */
	private function find_dkim_p_at( string $name ): ?string {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dns_get_record() warns on NXDOMAIN; the empty result is handled below.
		$records = @dns_get_record( $name, DNS_TXT );

		return ( is_array( $records ) && ! empty( $records ) ) ? $this->find_dkim_p_value( $records ) : null;
	}

	/**
	 * Get the p= value of the first v=DKIM1 record that has one, or null.
	 *
	 * PHP's dns_get_record() joins a multi-string TXT record into its 'txt' field.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $records dns_get_record() output.
	 *
	 * @return string|null
	 */
	private function find_dkim_p_value( array $records ): ?string {
		$result = null;

		foreach ( $records as $record ) {
			$txt = (string) ( $record['txt'] ?? '' );

			if ( str_contains( $txt, 'v=DKIM1' ) && 1 === preg_match( '/p=([A-Za-z0-9+\/=]+)/', $txt, $matches ) ) {
				$result = $matches[1];
				break;
			}
		}

		return $result;
	}

	/**
	 * Get the unfolded value of the DKIM-Signature header in a header block, or null.
	 *
	 * @since 1.0.0
	 *
	 * @param string $headers_block CRLF-separated header block.
	 *
	 * @return string|null
	 */
	private function extract_dkim_signature( string $headers_block ): ?string {
		$result = null;

		if ( 1 === preg_match( '/^DKIM-Signature:\s*(.+?)(?=\r\n[A-Za-z!-9;-~]+:|\z)/sm', $headers_block, $matches ) ) {
			$result = trim( (string) preg_replace( '/\r\n\s+/', ' ', $matches[1] ) );
		}

		return $result;
	}

	/**
	 * Get the current user's last test-email result, or null.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_test_result(): ?array {
		$result = get_transient( $this->get_test_transient_key() );

		return is_array( $result ) ? $result : null;
	}

	/**
	 * Get the current user's last DNS check result, or null.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_dns_check_result(): ?array {
		$result = get_transient( $this->get_dns_transient_key() );

		return is_array( $result ) ? $result : null;
	}

	/**
	 * Get the current user's test-email transient key.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function get_test_transient_key(): string {
		return TRANSIENT_CAPTURE_PREFIX . get_current_user_id();
	}

	/**
	 * Get the current user's DNS check transient key.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function get_dns_transient_key(): string {
		return TRANSIENT_DNS_CHECK_PREFIX . get_current_user_id();
	}
}
