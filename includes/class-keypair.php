<?php
/**
 * Keypair service.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

/**
 * Generates, stores, loads and deletes the RSA key pair, kept in one non-autoloaded option.
 *
 * @since 1.0.0
 */
class Keypair {

	/**
	 * Loaded key for this request; false until first read, null when none is usable.
	 *
	 * @since 1.0.0
	 *
	 * @var array{private_pem: string, public_b64: string, created_at: string}|null|false
	 */
	private array|null|false $cache = false;

	/**
	 * Generate a new key pair and store it, replacing any existing one.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True on success, false on an OpenSSL or storage failure, which is logged.
	 */
	public function generate(): bool {
		$is_generated = false;

		$resource = openssl_pkey_new(
			array(
				'private_key_bits' => KEY_BITS,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);

		if ( false === $resource ) {
			$this->log_openssl_error( 'openssl_pkey_new failed' );
		} else {
			$private_pem = '';

			if ( false === openssl_pkey_export( $resource, $private_pem ) ) {
				$this->log_openssl_error( 'openssl_pkey_export failed' );
			} else {
				$details = openssl_pkey_get_details( $resource );

				if ( false === $details || empty( $details['key'] ) ) {
					$this->log_openssl_error( 'openssl_pkey_get_details failed' );
				} else {
					$is_generated = $this->store( $private_pem, $this->pem_to_base64( $details['key'] ) );
				}
			}
		}

		return $is_generated;
	}

	/**
	 * Store the key pair, not autoloaded.
	 *
	 * @since 1.0.0
	 *
	 * @param string $private_pem PEM-encoded private key.
	 * @param string $public_b64  Base64 public key without PEM markers.
	 *
	 * @return bool True when stored; a failure is logged.
	 */
	private function store( string $private_pem, string $public_b64 ): bool {
		// A new key always differs from the stored one, so false here can only mean the write failed.
		// The autoload argument only applies when the option is first added.
		$is_stored = update_option(
			OPT_KEYPAIR,
			array(
				'private_pem' => $private_pem,
				'public_b64'  => $public_b64,
				'created_at'  => get_formatted_now(),
			),
			false
		);

		if ( ! $is_stored ) {
			log_error( 'could not store the new key pair; the previous key, if any, is unchanged.' );
		}

		return $is_stored;
	}

	/**
	 * Load the stored key pair, or null when none is stored or the private key doesn't parse.
	 *
	 * @since 1.0.0
	 *
	 * @return array{private_pem: string, public_b64: string, created_at: string}|null
	 */
	public function load(): ?array {
		if ( false === $this->cache ) {
			$data = get_option( OPT_KEYPAIR, null );

			if ( ! is_array( $data ) || ! isset( $data['private_pem'], $data['public_b64'], $data['created_at'] ) ) {
				$this->cache = null;
			} elseif ( false === openssl_pkey_get_private( (string) $data['private_pem'] ) ) {
				$this->log_openssl_error( 'stored private key failed to parse' );
				$this->cache = null;
			} else {
				$this->cache = array(
					'private_pem' => (string) $data['private_pem'],
					'public_b64'  => (string) $data['public_b64'],
					'created_at'  => (string) $data['created_at'],
				);
			}
		}

		return $this->cache;
	}

	/**
	 * Drop the loaded key when the key option is added, updated or deleted.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $option_name Name of the option that changed.
	 *
	 * @return void
	 */
	public function flush_cache( mixed $option_name ): void {
		if ( OPT_KEYPAIR === $option_name ) {
			$this->cache = false;
		}
	}

	/**
	 * Check whether a usable key is stored.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function has_key(): bool {
		return ! is_null( $this->load() );
	}

	/**
	 * Delete the stored key pair, confirming it is gone.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True when no key is stored afterwards; a failure is logged.
	 */
	public function delete(): bool {
		// delete_option() also returns false when there was nothing to delete, so check the result instead.
		delete_option( OPT_KEYPAIR );
		$is_deleted = false === get_option( OPT_KEYPAIR );

		if ( ! $is_deleted ) {
			log_error( 'could not delete the key pair; it is still stored.' );
		}

		return $is_deleted;
	}

	/**
	 * Get the base64 public key for the DKIM p= tag, or null when no key is stored.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null
	 */
	public function get_public_dkim_value(): ?string {
		$loaded = $this->load();

		return is_null( $loaded ) ? null : $loaded['public_b64'];
	}

	/**
	 * Get the PEM-encoded private key, or null when no key is stored.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null
	 */
	public function get_private_pem(): ?string {
		$loaded = $this->load();

		return is_null( $loaded ) ? null : $loaded['private_pem'];
	}

	/**
	 * Build the DNS TXT record fields for the admin UI, or null when no key is stored.
	 *
	 * The host name is the record name without the zone, or null when the zone is unknown.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $selector DKIM selector.
	 * @param string      $domain   Signing domain.
	 * @param string|null $zone     Authoritative DNS zone, or null.
	 *
	 * @return array{name: string, host_name: string|null, value_full: string, value_chunked: string}|null
	 */
	public function format_txt_record( string $selector, string $domain, ?string $zone = null ): ?array {
		$public_b64 = $this->get_public_dkim_value();
		$result     = null;

		if ( ! is_null( $public_b64 ) ) {
			$full_name  = $selector . '._domainkey.' . $domain;
			$value_full = 'v=DKIM1; k=rsa; p=' . $public_b64;

			$result = array(
				'name'          => $full_name,
				'host_name'     => derive_host_name( $full_name, $zone ),
				'value_full'    => $value_full,
				'value_chunked' => $this->chunk_quoted_strings( $value_full, TXT_CHUNK_LENGTH ),
			);
		}

		return $result;
	}

	/**
	 * Strip the PEM markers and whitespace from a PEM-encoded key.
	 *
	 * @since 1.0.0
	 *
	 * @param string $pem PEM-encoded key.
	 *
	 * @return string
	 */
	private function pem_to_base64( string $pem ): string {
		return (string) preg_replace( '/-----[A-Z ]+-----|\s+/', '', $pem );
	}

	/**
	 * Split a string into quoted chunks of at most $chunk_size characters, joined by spaces.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value      Full record value.
	 * @param int    $chunk_size Maximum length of each chunk.
	 *
	 * @return string
	 */
	private function chunk_quoted_strings( string $value, int $chunk_size ): string {
		$quoted = array_map(
			static fn( string $chunk ): string => '"' . $chunk . '"',
			str_split( $value, $chunk_size )
		);

		return implode( ' ', $quoted );
	}

	/**
	 * Log an OpenSSL failure with every message in OpenSSL's error queue.
	 *
	 * @since 1.0.0
	 *
	 * @param string $context Which operation failed.
	 *
	 * @return void
	 */
	private function log_openssl_error( string $context ): void {
		// OpenSSL queues errors from earlier calls too, oldest first; drain it so none leak into later logs.
		$details       = array();
		$openssl_error = openssl_error_string();
		while ( false !== $openssl_error ) {
			$details[]     = $openssl_error;
			$openssl_error = openssl_error_string();
		}

		log_error( sprintf( '%s: %s', $context, empty( $details ) ? 'no OpenSSL error reported' : implode( '; ', $details ) ) );
	}
}
