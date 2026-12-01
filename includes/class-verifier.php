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
	 * What the hooks saw during a test send, or null outside one.
	 *
	 * @since 1.2.0
	 *
	 * @var array{has_hook_fired: bool, skip_reason: string|null, error: string|null}|null
	 */
	private ?array $capture = null;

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
		$posted    = isset( $_POST['wpdkm_recipient'] ) ? wp_unslash( $_POST['wpdkm_recipient'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised on the next line, once it is known to be a string.
		$recipient = is_string( $posted ) ? sanitize_email( $posted ) : '';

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

		$captured              = $this->send_test_message( $recipient, $subject, $body, $headers );
		$captured['sent_at']   = get_formatted_now();
		$captured['recipient'] = $recipient;

		set_transient( $this->get_test_transient_key(), $captured, VERIFY_RESULT_TTL );

		redirect_to_settings( $captured['wp_mail_returned'] ? NOTICE_TEST_SENT : NOTICE_TEST_FAILED, TAB_VERIFY );
	}

	/**
	 * Send a message through wp_mail() and report the headers it was actually sent with.
	 *
	 * Reads the shared PHPMailer after the send, so the headers are the sent ones, not a
	 * second preparation with a different Message-ID and signature.
	 *
	 * @since 1.2.0
	 *
	 * @param string   $recipient Recipient address.
	 * @param string   $subject   Subject.
	 * @param string   $body      Plain-text body.
	 * @param string[] $headers   Extra headers.
	 *
	 * @return array{headers: string, dkim_signature: string|null, skip_reason: string|null, error: string|null, wp_mail_returned: bool}
	 */
	public function send_test_message( string $recipient, string $subject, string $body, array $headers ): array {
		global $phpmailer;

		// Added only for this send, and removed straight after.
		$this->capture = array(
			'has_hook_fired' => false,
			'skip_reason'    => null,
			'error'          => null,
		);
		add_action( 'phpmailer_init', array( $this, 'capture_headers' ), CAPTURE_PRIORITY, 1 );
		add_action( 'wp_mail_failed', array( $this, 'capture_mail_error' ) );

		$was_accepted = (bool) wp_mail( $recipient, $subject, $body, $headers );

		remove_action( 'phpmailer_init', array( $this, 'capture_headers' ), CAPTURE_PRIORITY );
		remove_action( 'wp_mail_failed', array( $this, 'capture_mail_error' ) );
		$capture       = $this->capture;
		$this->capture = null;

		$headers_block = '';
		if ( $capture['has_hook_fired'] && $phpmailer instanceof PHPMailer ) {
			$headers_block = $this->extract_header_block( (string) $phpmailer->getSentMIMEMessage() );
		}

		if ( ! is_null( $capture['error'] ) ) {
			log_error( 'Verifier: test email failed: ' . $capture['error'] );
		}

		return array(
			'headers'          => $headers_block,
			'dkim_signature'   => $this->extract_dkim_signature( $headers_block ),
			'skip_reason'      => $capture['has_hook_fired'] ? $capture['skip_reason'] : describe_skip( SKIP_HOOK_DID_NOT_FIRE ),
			'error'            => $capture['error'],
			'wp_mail_returned' => $was_accepted,
		);
	}

	/**
	 * Note, during a test send, that phpmailer_init ran and why Signer skipped, if it did.
	 *
	 * Runs at CAPTURE_PRIORITY, after Signer.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $phpmailer PHPMailer instance.
	 *
	 * @return void
	 */
	public function capture_headers( mixed $phpmailer ): void {
		if ( ! is_null( $this->capture ) && $phpmailer instanceof PHPMailer ) {
			$this->capture['has_hook_fired'] = true;
			$this->capture['skip_reason']    = Plugin::instance()->get_signer()->get_last_skip_message();
		}
	}

	/**
	 * Note, during a test send, the error wp_mail() reported.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $error WP_Error from wp_mail_failed.
	 *
	 * @return void
	 */
	public function capture_mail_error( mixed $error ): void {
		if ( ! is_null( $this->capture ) && $error instanceof \WP_Error ) {
			$this->capture['error'] = $error->get_error_message();
		}
	}

	/**
	 * Get the header block of a MIME message, whichever line ending the transport used.
	 *
	 * PHPMailer uses LF for the mail and sendmail transports outside Windows, CRLF otherwise.
	 *
	 * @since 1.2.0
	 *
	 * @param string $mime Full MIME message.
	 *
	 * @return string
	 */
	private function extract_header_block( string $mime ): string {
		$parts = preg_split( '/\r?\n\r?\n/', $mime, 2 );

		return is_array( $parts ) ? (string) $parts[0] : '';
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

			if ( is_array( $records ) && count( $records ) > 1 ) {
				// RFC 6376 3.6.2.2: more than one TXT record at a selector gives undefined results.
				$result['status'] = DNS_MULTIPLE_RECORDS;
				$result['detail'] = sprintf(
					/* translators: %d: number of TXT records found. */
					_n( 'Found %d TXT record at this name.', 'Found %d TXT records at this name.', count( $records ), 'wpmail-dkim-sign' ),
					count( $records )
				);
			} elseif ( is_array( $records ) && 1 === count( $records ) ) {
				$parsed = $this->parse_key_record( (string) ( $records[0]['txt'] ?? '' ) );

				if ( ! is_null( $parsed['problem'] ) ) {
					$result['status'] = DNS_PARSE_ERROR;
					$result['detail'] = $parsed['problem'];
				} elseif ( $parsed['public_key'] === $local_b64 ) {
					$result['status']        = DNS_MATCH;
					$result['published_b64'] = $parsed['public_key'];
				} else {
					$result['status']        = DNS_MISMATCH;
					$result['published_b64'] = $parsed['public_key'];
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
	 * Look up a name and return the public key of the first usable DKIM key record there, or null.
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
		$result  = null;

		foreach ( is_array( $records ) ? $records : array() as $record ) {
			$parsed = $this->parse_key_record( (string) ( $record['txt'] ?? '' ) );

			if ( ! is_null( $parsed['public_key'] ) ) {
				$result = $parsed['public_key'];
				break;
			}
		}

		return $result;
	}

	/**
	 * Read one TXT record as a DKIM key record (RFC 6376 3.6.1) usable with this plugin's RSA key.
	 *
	 * PHP's dns_get_record() joins a multi-string TXT record into its 'txt' field.
	 *
	 * @since 1.2.0
	 *
	 * @param string $txt Record text.
	 *
	 * @return array{public_key: string|null, problem: string|null} The base64 key, or a translated reason it isn't usable.
	 */
	private function parse_key_record( string $txt ): array {
		$tags    = array();
		$problem = null;

		foreach ( explode( ';', $txt ) as $tag_spec ) {
			$tag_spec        = trim( $tag_spec );
			$equals_position = strpos( $tag_spec, '=' );

			if ( '' === $tag_spec ) {
				// Empty specs come from a trailing or doubled ";", which the grammar allows.
				continue;
			}

			$tag_name = false === $equals_position ? $tag_spec : trim( substr( $tag_spec, 0, $equals_position ) );

			if ( false === $equals_position ) {
				/* translators: %s: text found in the DNS record. */
				$problem = sprintf( __( 'The record has "%s" where a tag=value pair should be.', 'wpmail-dkim-sign' ), $tag_spec );
				break;
			} elseif ( array_key_exists( $tag_name, $tags ) ) {
				/* translators: %s: DKIM tag name, such as p. */
				$problem = sprintf( __( 'The record has the "%s=" tag more than once.', 'wpmail-dkim-sign' ), $tag_name );
				break;
			} elseif ( 'v' === $tag_name && ! empty( $tags ) ) {
				$problem = __( 'The "v=" tag must come first in the record.', 'wpmail-dkim-sign' );
				break;
			} else {
				$tags[ $tag_name ] = trim( substr( $tag_spec, $equals_position + 1 ) );
			}
		}

		$public_key = (string) preg_replace( '/\s+/', '', $tags['p'] ?? '' );

		if ( ! is_null( $problem ) ) {
			// Already found.
		} elseif ( isset( $tags['v'] ) && 'DKIM1' !== $tags['v'] ) {
			/* translators: %s: value of the record's v= tag. */
			$problem = sprintf( __( 'The record says "v=%s"; it must be "v=DKIM1".', 'wpmail-dkim-sign' ), $tags['v'] );
		} elseif ( 'rsa' !== ( $tags['k'] ?? 'rsa' ) ) {
			/* translators: %s: value of the record's k= tag. */
			$problem = sprintf( __( 'The record is for a "%s" key, but this site signs with an RSA key ("k=rsa").', 'wpmail-dkim-sign' ), $tags['k'] );
		} elseif ( isset( $tags['h'] ) && ! in_array( 'sha256', $this->split_tag_list( $tags['h'] ), true ) ) {
			$problem = __( 'The record\'s "h=" tag does not allow sha256, which this site signs with.', 'wpmail-dkim-sign' );
		} elseif ( isset( $tags['s'] ) && empty( array_intersect( array( '*', 'email' ), $this->split_tag_list( $tags['s'] ) ) ) ) {
			$problem = __( 'The record\'s "s=" tag does not allow email.', 'wpmail-dkim-sign' );
		} elseif ( ! isset( $tags['p'] ) ) {
			$problem = __( 'The record has no "p=" tag holding the public key.', 'wpmail-dkim-sign' );
		} elseif ( '' === $public_key ) {
			$problem = __( 'The record\'s "p=" tag is empty, which marks the key as revoked.', 'wpmail-dkim-sign' );
		} else {
			// A usable key record.
		}

		return array(
			'public_key' => is_null( $problem ) ? $public_key : null,
			'problem'    => $problem,
		);
	}

	/**
	 * Split a colon-separated tag value into its trimmed items.
	 *
	 * @since 1.2.0
	 *
	 * @param string $value Tag value, such as "sha1:sha256".
	 *
	 * @return string[]
	 */
	private function split_tag_list( string $value ): array {
		return array_map( 'trim', explode( ':', $value ) );
	}

	/**
	 * Get the unfolded value of the DKIM-Signature header in a header block, or null.
	 *
	 * @since 1.0.0
	 *
	 * @param string $headers_block Header block, with CRLF or LF line endings.
	 *
	 * @return string|null
	 */
	private function extract_dkim_signature( string $headers_block ): ?string {
		$result = null;

		if ( 1 === preg_match( '/^DKIM-Signature:\s*(.+?)(?=\r?\n[A-Za-z!-9;-~]+:|\z)/sm', $headers_block, $matches ) ) {
			$result = trim( (string) preg_replace( '/\r?\n\s+/', ' ', $matches[1] ) );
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
