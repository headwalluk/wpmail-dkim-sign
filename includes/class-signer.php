<?php
/**
 * Signer service.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

use PHPMailer\PHPMailer\PHPMailer;

defined( 'ABSPATH' ) || die();

/**
 * Sets PHPMailer's DKIM properties at phpmailer_init when every pre-flight check passes.
 *
 * PHPMailer's preSend() does the signing. See docs/how-it-works.md for the checks.
 *
 * @since 1.0.0
 */
class Signer {

	/**
	 * Why the last sign() call left its message unsigned, or null if it signed it.
	 *
	 * @since 1.0.0
	 *
	 * @var array{code: string, from_domain: string, signing_domain: string}|null
	 */
	private ?array $last_skip = null;

	/**
	 * The DKIM properties the last signing set, and the values they replaced.
	 *
	 * WordPress reuses one PHPMailer for every wp_mail() call in a request and doesn't
	 * clear DKIM properties, so they are put back before the next message.
	 *
	 * @since 1.2.0
	 *
	 * @var array{applied: array<string, mixed>, previous: array<string, mixed>}|null
	 */
	private ?array $own_config = null;

	/**
	 * Get the SKIP_* code from the last sign() call, or null if it signed its message.
	 *
	 * @since 1.2.0
	 *
	 * @return string|null
	 */
	public function get_last_skip_code(): ?string {
		return is_null( $this->last_skip ) ? null : $this->last_skip['code'];
	}

	/**
	 * Get a translated explanation of why the last sign() call skipped, or null if it signed.
	 *
	 * @since 1.2.0
	 *
	 * @return string|null
	 */
	public function get_last_skip_message(): ?string {
		return is_null( $this->last_skip )
			? null
			: describe_skip( $this->last_skip['code'], $this->last_skip['from_domain'], $this->last_skip['signing_domain'] );
	}

	/**
	 * Apply the DKIM configuration to a message, or leave it unsigned and record why.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $phpmailer PHPMailer instance, passed by reference by core.
	 *
	 * @return void
	 */
	public function sign( mixed $phpmailer ): void {
		$this->last_skip = null;

		if ( ! ( $phpmailer instanceof PHPMailer ) ) {
			$skip = $this->make_skip( SKIP_NOT_PHPMAILER );
		} else {
			$this->remove_own_config( $phpmailer );
			$skip = $this->check_preflight( $phpmailer );
		}

		if ( is_null( $skip ) ) {
			$this->apply_dkim_config( $phpmailer );
		} else {
			$this->last_skip = $skip;
			log_debug(
				sprintf(
					'skipped signing: %s (From: domain "%s", d=%s)',
					$skip['code'],
					$skip['from_domain'],
					$skip['signing_domain']
				)
			);
		}
	}

	/**
	 * Run the pre-flight checks cheapest first, returning the first failure or null.
	 *
	 * @since 1.0.0
	 *
	 * @param PHPMailer $phpmailer PHPMailer instance.
	 *
	 * @return array{code: string, from_domain: string, signing_domain: string}|null
	 */
	private function check_preflight( PHPMailer $phpmailer ): ?array {
		$plugin   = Plugin::instance();
		$settings = $plugin->get_settings();
		$skip     = null;

		if ( ! $settings->get_bool( SETTING_ENABLED ) ) {
			$skip = $this->make_skip( SKIP_DISABLED );
		} elseif ( ! $plugin->get_keypair()->has_key() ) {
			$skip = $this->make_skip( SKIP_NO_KEY );
		} elseif ( ! empty( $phpmailer->DKIM_domain ) ) {
			// Another plugin has set up signing first; a second signature would not align.
			$skip = $this->make_skip( SKIP_ALREADY_SIGNED );
		} else {
			$from_domain    = $this->extract_from_domain( $phpmailer );
			$signing_domain = $settings->get_string( SETTING_DOMAIN );

			if ( is_null( $from_domain ) ) {
				$skip = $this->make_skip( SKIP_FROM_UNPARSEABLE );
			} elseif ( $from_domain !== $signing_domain ) {
				// A misaligned d= fails DMARC, which is worse than no signature.
				$skip = $this->make_skip( SKIP_FROM_MISMATCH, $from_domain, $signing_domain );
			} else {
				// Every check passed.
			}
		}

		return $skip;
	}

	/**
	 * Build a skip record.
	 *
	 * @since 1.2.0
	 *
	 * @param string $code           A SKIP_* code.
	 * @param string $from_domain    The message's From: domain, when relevant.
	 * @param string $signing_domain The configured signing domain, when relevant.
	 *
	 * @return array{code: string, from_domain: string, signing_domain: string}
	 */
	private function make_skip( string $code, string $from_domain = '', string $signing_domain = '' ): array {
		return array(
			'code'           => $code,
			'from_domain'    => $from_domain,
			'signing_domain' => $signing_domain,
		);
	}

	/**
	 * Get the lowercased domain of PHPMailer's From address, which holds no display name.
	 *
	 * @since 1.0.0
	 *
	 * @param PHPMailer $phpmailer PHPMailer instance.
	 *
	 * @return string|null Null when From is empty or has no "@".
	 */
	private function extract_from_domain( PHPMailer $phpmailer ): ?string {
		$from        = trim( (string) $phpmailer->From );
		$at_position = strrpos( $from, '@' );
		$from_domain = null;

		if ( false !== $at_position ) {
			$from_domain = rtrim( strtolower( substr( $from, $at_position + 1 ) ), '.' );
		}

		return $from_domain;
	}

	/**
	 * Set the DKIM properties, passing the key as an in-memory PEM, never a file path.
	 *
	 * @since 1.0.0
	 *
	 * @param PHPMailer $phpmailer PHPMailer instance.
	 *
	 * @return void
	 */
	private function apply_dkim_config( PHPMailer $phpmailer ): void {
		$plugin   = Plugin::instance();
		$settings = $plugin->get_settings();
		$applied  = array(
			'DKIM_domain'           => $settings->get_string( SETTING_DOMAIN ),
			'DKIM_selector'         => $settings->get_string( SETTING_SELECTOR ),
			'DKIM_private_string'   => (string) $plugin->get_keypair()->get_private_pem(),
			'DKIM_identity'         => '',
			'DKIM_passphrase'       => '',
			'DKIM_copyHeaderFields' => false,
		);
		$previous = array();

		foreach ( $applied as $property => $value ) {
			$previous[ $property ] = $phpmailer->$property;
			$phpmailer->$property  = $value;
		}

		$this->own_config = array(
			'applied'  => $applied,
			'previous' => $previous,
		);
	}

	/**
	 * Put back the DKIM properties the last signing replaced, if they still hold our values.
	 *
	 * Values another integration has set since are left alone.
	 *
	 * @since 1.2.0
	 *
	 * @param PHPMailer $phpmailer PHPMailer instance.
	 *
	 * @return void
	 */
	private function remove_own_config( PHPMailer $phpmailer ): void {
		if ( ! is_null( $this->own_config ) ) {
			$is_ours = true;

			foreach ( $this->own_config['applied'] as $property => $value ) {
				if ( $phpmailer->$property !== $value ) {
					$is_ours = false;
					break;
				}
			}

			if ( $is_ours ) {
				foreach ( $this->own_config['previous'] as $property => $value ) {
					$phpmailer->$property = $value;
				}
			}

			$this->own_config = null;
		}
	}
}
