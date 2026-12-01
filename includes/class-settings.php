<?php
/**
 * Settings service.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

/**
 * Typed, validated reads of the wpdkm_settings row, the settings page and its form handlers.
 *
 * @since 1.0.0
 */
class Settings {

	/**
	 * Validated settings for this request, or null until first read.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Validation rules, built on first use.
	 *
	 * @since 1.2.0
	 *
	 * @var array<string, array{validate: callable}>|null
	 */
	private ?array $rules = null;

	/**
	 * Messages already logged this request.
	 *
	 * @since 1.2.0
	 *
	 * @var array<string, true>
	 */
	private array $logged_errors = array();

	/**
	 * Get a string setting.
	 *
	 * @since 1.2.0
	 *
	 * @param string $key A SETTING_* field name.
	 *
	 * @return string
	 *
	 * @throws \LogicException When $key is not a string setting.
	 */
	public function get_string( string $key ): string {
		$value = $this->get_value( $key );

		if ( ! is_string( $value ) ) {
			throw new \LogicException( sprintf( '%s: %s is not a string setting.', esc_html( PLUGIN_NAME ), esc_html( $key ) ) );
		}

		return $value;
	}

	/**
	 * Get a boolean setting.
	 *
	 * @since 1.2.0
	 *
	 * @param string $key A SETTING_* field name.
	 *
	 * @return bool
	 *
	 * @throws \LogicException When $key is not a boolean setting.
	 */
	public function get_bool( string $key ): bool {
		$value = $this->get_value( $key );

		if ( ! is_bool( $value ) ) {
			throw new \LogicException( sprintf( '%s: %s is not a boolean setting.', esc_html( PLUGIN_NAME ), esc_html( $key ) ) );
		}

		return $value;
	}

	/**
	 * Drop the loaded settings when the settings row is added, updated or deleted.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $option_name Name of the option that changed.
	 *
	 * @return void
	 */
	public function flush_cache( mixed $option_name ): void {
		if ( OPT_SETTINGS === $option_name ) {
			$this->cache = null;
		}
	}

	/**
	 * Get one validated setting, loading them all on first use.
	 *
	 * @since 1.2.0
	 *
	 * @param string $key A SETTING_* field name.
	 *
	 * @return mixed
	 *
	 * @throws \LogicException When $key is not a setting.
	 */
	private function get_value( string $key ): mixed {
		$values = $this->load();

		if ( ! array_key_exists( $key, $values ) ) {
			throw new \LogicException( sprintf( '%s: %s is not a setting.', esc_html( PLUGIN_NAME ), esc_html( $key ) ) );
		}

		return $values[ $key ];
	}

	/**
	 * Read and validate every setting, logging each stored value that fails validation.
	 *
	 * A missing field or blank text takes the default silently; an invalid stored
	 * value takes the default and is logged. Fields no longer in the rules are ignored.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	private function load(): array {
		if ( is_null( $this->cache ) ) {
			$defaults = get_default_settings();
			$stored   = get_option( OPT_SETTINGS, array() );
			$values   = array();

			if ( ! is_array( $stored ) ) {
				$this->log_error_once( sprintf( '%s is not an array; using the defaults.', OPT_SETTINGS ) );
				$stored = array();
			}

			foreach ( $this->get_rules() as $key => $rule ) {
				$value = $defaults[ $key ];

				if ( ! array_key_exists( $key, $stored ) || '' === $stored[ $key ] ) {
					// Missing or blank: the default applies.
				} else {
					$validated = ( $rule['validate'] )( $stored[ $key ] );

					if ( is_null( $validated ) ) {
						$this->log_error_once(
							sprintf(
								'%s[%s]: stored value %s is not valid; using the default %s.',
								OPT_SETTINGS,
								$key,
								wp_json_encode( $stored[ $key ] ),
								wp_json_encode( $value )
							)
						);
					} else {
						$value = $validated;
					}
				}

				$values[ $key ] = $value;
			}

			$this->cache = $values;
		}

		return $this->cache;
	}

	/**
	 * Get the validator for every setting, keyed by field name.
	 *
	 * Each validator returns the cleaned value, or null when the value is not valid.
	 *
	 * @since 1.2.0
	 *
	 * @return array<string, array{validate: callable}>
	 */
	private function get_rules(): array {
		if ( is_null( $this->rules ) ) {
			$this->rules = array(
				SETTING_DOMAIN              => array( 'validate' => fn( mixed $value ): ?string => $this->validate_domain( $value ) ),
				SETTING_SELECTOR            => array( 'validate' => fn( mixed $value ): ?string => $this->validate_selector( $value ) ),
				SETTING_ENABLED             => array( 'validate' => fn( mixed $value ): ?bool => $this->validate_boolean( $value ) ),
				SETTING_REMOVE_ON_UNINSTALL => array( 'validate' => fn( mixed $value ): ?bool => $this->validate_boolean( $value ) ),
			);
		}

		return $this->rules;
	}

	/**
	 * Validate a signing domain, lowercased, with any leading "www." and trailing root dot removed.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return string|null
	 */
	private function validate_domain( mixed $value ): ?string {
		$result = null;

		if ( is_string( $value ) ) {
			$candidate = (string) preg_replace( '/^www\./', '', strtolower( trim( $value ) ) );

			if ( false !== filter_var( $candidate, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) {
				// The validator allows one root dot; it never appears in a From: address, so it would stop every match.
				$result = rtrim( $candidate, '.' );
			}
		}

		return $result;
	}

	/**
	 * Validate a selector as a lowercased DNS label (RFC 1035: 1 to 63 characters).
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return string|null
	 */
	private function validate_selector( mixed $value ): ?string {
		$result = null;

		if ( is_string( $value ) ) {
			$candidate = strtolower( trim( $value ) );

			if ( 1 === preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $candidate ) ) {
				$result = $candidate;
			}
		}

		return $result;
	}

	/**
	 * Validate a boolean, accepting '1', 'yes', 'on' and the like.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return bool|null
	 */
	private function validate_boolean( mixed $value ): ?bool {
		return is_bool( $value ) ? $value : filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
	}

	/**
	 * Log a message the first time it occurs in this request.
	 *
	 * @since 1.2.0
	 *
	 * @param string $message Message.
	 *
	 * @return void
	 */
	private function log_error_once( string $message ): void {
		if ( ! array_key_exists( $message, $this->logged_errors ) ) {
			$this->logged_errors[ $message ] = true;
			log_error( 'Settings: ' . $message );
		}
	}

	/**
	 * Register the page under Settings.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_options_page(
			PLUGIN_NAME,
			PLUGIN_NAME,
			CAP_MANAGE,
			MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Append a Settings link to the plugin's row actions on the Plugins screen.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $links Row action links, keyed by action name.
	 *
	 * @return mixed The links with Settings appended, or the input unchanged if it is not an array.
	 */
	public function add_settings_action_link( mixed $links ): mixed {
		if ( is_array( $links ) && current_user_can( CAP_MANAGE ) ) {
			$links['settings'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( get_settings_url() ),
				esc_html_x( 'Settings', 'plugin row action link', 'wpmail-dkim-sign' )
			);
		}

		return $links;
	}

	/**
	 * Enqueue the admin CSS and JS on the settings page only.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $hook_suffix Current admin page hook suffix.
	 *
	 * @return void
	 */
	public function enqueue_admin_assets( mixed $hook_suffix ): void {
		if ( 'settings_page_' . MENU_SLUG === $hook_suffix ) {
			wp_enqueue_style(
				'wpdkm-admin',
				WPDKM_URL . 'assets/admin/admin.css',
				array(),
				WPDKM_VERSION
			);

			wp_enqueue_script(
				'wpdkm-admin',
				WPDKM_URL . 'assets/admin/admin.js',
				array(),
				WPDKM_VERSION,
				true
			);
		}
	}

	/**
	 * Render the settings page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( CAP_MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wpmail-dkim-sign' ) );
		}

		$data = $this->build_page_data();
		require WPDKM_PATH . 'admin-templates/settings-page.php';
	}

	/**
	 * Build the data array the settings page templates read.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	private function build_page_data(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only query parameter for notice rendering; not state-changing.
		$notice = isset( $_GET[ NOTICE_QUERY_PARAM ] )
			? sanitize_key( wp_unslash( $_GET[ NOTICE_QUERY_PARAM ] ) )
			: '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$plugin   = Plugin::instance();
		$keypair  = $plugin->get_keypair();
		$verifier = $plugin->get_verifier();
		$domain   = $this->get_string( SETTING_DOMAIN );
		$selector = $this->get_string( SETTING_SELECTOR );

		return array(
			'page_title'       => PLUGIN_NAME,
			'settings'         => array(
				SETTING_DOMAIN              => $domain,
				SETTING_SELECTOR            => $selector,
				SETTING_ENABLED             => $this->get_bool( SETTING_ENABLED ),
				SETTING_REMOVE_ON_UNINSTALL => $this->get_bool( SETTING_REMOVE_ON_UNINSTALL ),
			),
			'keypair_meta'     => $this->get_keypair_meta(),
			'local_public_b64' => (string) $keypair->get_public_dkim_value(),
			'dns_record'       => $keypair->format_txt_record( $selector, $domain, compute_zone( $domain ) ),
			'canonicalisation' => PHPMAILER_CANONICALISATION,
			'notice'           => $notice,
			'admin_post'       => admin_url( 'admin-post.php' ),
			'admin_email'      => (string) get_option( 'admin_email', '' ),
			'test_result'      => $verifier->get_test_result(),
			'dns_check_result' => $verifier->get_dns_check_result(),
			'actions'          => array(
				'save'           => ACTION_SAVE,
				'generate_key'   => ACTION_GENERATE_KEY,
				'regenerate_key' => ACTION_REGENERATE_KEY,
				'delete_key'     => ACTION_DELETE_KEY,
				'test_email'     => ACTION_TEST_EMAIL,
				'check_dns'      => ACTION_CHECK_DNS,
			),
			'nonces'           => array(
				'save'           => NONCE_SAVE,
				'generate_key'   => NONCE_GENERATE_KEY,
				'regenerate_key' => NONCE_REGENERATE_KEY,
				'delete_key'     => NONCE_DELETE_KEY,
				'test_email'     => NONCE_TEST_EMAIL,
				'check_dns'      => NONCE_CHECK_DNS,
			),
		);
	}

	/**
	 * Summarise the stored key for the UI, without the private PEM.
	 *
	 * @since 1.0.0
	 *
	 * @return array{public_b64: string, created_at: string}|null Null when no key is stored.
	 */
	private function get_keypair_meta(): ?array {
		$loaded = Plugin::instance()->get_keypair()->load();
		$result = null;

		if ( ! is_null( $loaded ) ) {
			$result = array(
				'public_b64' => $loaded['public_b64'],
				'created_at' => $loaded['created_at'],
			);
		}

		return $result;
	}

	/**
	 * Save the settings form; an invalid domain or selector rejects the whole save.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_save(): void {
		check_admin_referer( ACTION_SAVE, NONCE_SAVE );
		require_manage_capability();

		$clean = $this->sanitize_settings( $this->collect_form_input() );

		if ( is_null( $clean ) ) {
			redirect_to_settings( NOTICE_INVALID );
		} else {
			// update_option() returns false for an unchanged value as well as a failure, so check what is stored.
			update_option( OPT_SETTINGS, $clean, true );
			$is_saved = get_option( OPT_SETTINGS ) === $clean;

			if ( ! $is_saved ) {
				log_error( 'Settings: could not save the settings; the stored values are unchanged.' );
			}

			Plugin::instance()->get_setup_state()->advance();
			redirect_to_settings( $is_saved ? NOTICE_SAVED : NOTICE_SAVE_FAILED );
		}
	}

	/**
	 * Generate the first key pair; refuses when one already exists, so a stale form can't replace it.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_generate_key(): void {
		check_admin_referer( ACTION_GENERATE_KEY, NONCE_GENERATE_KEY );
		require_manage_capability();

		$keypair = Plugin::instance()->get_keypair();

		if ( $keypair->has_key() ) {
			redirect_to_settings( NOTICE_KEY_EXISTS );
		} else {
			$is_generated = $keypair->generate();
			Plugin::instance()->get_setup_state()->advance();
			redirect_to_settings( $is_generated ? NOTICE_KEY_GENERATED : NOTICE_KEY_ERROR );
		}
	}

	/**
	 * Replace the key pair; a separate action so admin.js can confirm it first.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_regenerate_key(): void {
		check_admin_referer( ACTION_REGENERATE_KEY, NONCE_REGENERATE_KEY );
		require_manage_capability();

		$is_generated = Plugin::instance()->get_keypair()->generate();
		Plugin::instance()->get_setup_state()->advance();
		redirect_to_settings( $is_generated ? NOTICE_KEY_REPLACED : NOTICE_KEY_ERROR );
	}

	/**
	 * Delete the stored key pair.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_delete_key(): void {
		check_admin_referer( ACTION_DELETE_KEY, NONCE_DELETE_KEY );
		require_manage_capability();

		$is_deleted = Plugin::instance()->get_keypair()->delete();
		Plugin::instance()->get_setup_state()->advance();
		redirect_to_settings( $is_deleted ? NOTICE_KEY_DELETED : NOTICE_KEY_DELETE_FAILED );
	}

	/**
	 * Read the settings form fields from $_POST; the caller has verified the nonce.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private function collect_form_input(): array {
		$fields = array(
			SETTING_DOMAIN              => 'wpdkm_domain',
			SETTING_SELECTOR            => 'wpdkm_selector',
			SETTING_ENABLED             => 'wpdkm_enabled',
			SETTING_REMOVE_ON_UNINSTALL => 'wpdkm_remove_on_uninstall',
		);
		$result = array();

		foreach ( $fields as $key => $field_name ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle_save() verifies the nonce first.
			$result[ $key ] = isset( $_POST[ $field_name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field_name ] ) ) : '';
		}

		return $result;
	}

	/**
	 * Validate submitted form values into a settings row, or null if any is invalid.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $input Form values keyed by field name.
	 *
	 * @return array<string, mixed>|null
	 */
	private function sanitize_settings( array $input ): ?array {
		$domain   = $this->validate_domain( $input[ SETTING_DOMAIN ] ?? '' );
		$selector = $this->validate_selector( $input[ SETTING_SELECTOR ] ?? '' );
		$result   = null;

		if ( ! is_null( $domain ) && ! is_null( $selector ) ) {
			$result = array(
				SETTING_DOMAIN              => $domain,
				SETTING_SELECTOR            => $selector,
				SETTING_ENABLED             => $this->sanitize_checkbox( $input[ SETTING_ENABLED ] ?? '' ),
				SETTING_REMOVE_ON_UNINSTALL => $this->sanitize_checkbox( $input[ SETTING_REMOVE_ON_UNINSTALL ] ?? '' ),
			);
		}

		return $result;
	}

	/**
	 * Read a checkbox value; an unticked box isn't posted, so anything unrecognised is false.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $value Posted value.
	 *
	 * @return bool
	 */
	private function sanitize_checkbox( mixed $value ): bool {
		return true === $this->validate_boolean( $value );
	}
}
