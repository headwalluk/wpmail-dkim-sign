<?php
/**
 * Plugin orchestrator class.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

/**
 * Wires every hook and hands out the shared service instances.
 *
 * @since 1.0.0
 */
class Plugin {

	/**
	 * Single instance of the class.
	 *
	 * @since 1.2.0
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Settings service, created on first use.
	 *
	 * @since 1.0.0
	 *
	 * @var Settings|null
	 */
	private ?Settings $settings = null;

	/**
	 * Keypair service, created on first use.
	 *
	 * @since 1.0.0
	 *
	 * @var Keypair|null
	 */
	private ?Keypair $keypair = null;

	/**
	 * Signer service, created on first use.
	 *
	 * @since 1.0.0
	 *
	 * @var Signer|null
	 */
	private ?Signer $signer = null;

	/**
	 * Verifier service, created on first use.
	 *
	 * @since 1.0.0
	 *
	 * @var Verifier|null
	 */
	private ?Verifier $verifier = null;

	/**
	 * Get the single instance of the class.
	 *
	 * @since 1.2.0
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register the plugin's hooks. The updater registers its own from the main file.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function run(): void {
		// Translations.
		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Request-scoped caches, dropped when their option is written.
		foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $option_hook ) {
			add_action( $option_hook, array( $this->get_settings(), 'flush_cache' ) );
			add_action( $option_hook, array( $this->get_keypair(), 'flush_cache' ) );
		}

		// Mail signing, in every request context.
		add_action( 'phpmailer_init', array( $this->get_signer(), 'sign' ), SIGNER_PRIORITY, 1 );

		if ( is_admin() ) {
			// First-run defaults, for installs where the activation hook never fired.
			add_action( 'admin_init', array( $this, 'check_first_run' ) );

			// Settings page and form handlers.
			add_action( 'admin_menu', array( $this->get_settings(), 'register_menu' ) );
			add_filter( 'plugin_action_links_' . WPDKM_BASENAME, array( $this->get_settings(), 'add_settings_action_link' ) );
			add_action( 'admin_enqueue_scripts', array( $this->get_settings(), 'enqueue_admin_assets' ) );
			add_action( 'admin_post_' . ACTION_SAVE, array( $this->get_settings(), 'handle_save' ) );
			add_action( 'admin_post_' . ACTION_GENERATE_KEY, array( $this->get_settings(), 'handle_generate_key' ) );
			add_action( 'admin_post_' . ACTION_REGENERATE_KEY, array( $this->get_settings(), 'handle_regenerate_key' ) );
			add_action( 'admin_post_' . ACTION_DELETE_KEY, array( $this->get_settings(), 'handle_delete_key' ) );

			// Verify tab.
			add_action( 'admin_post_' . ACTION_TEST_EMAIL, array( $this->get_verifier(), 'handle_test_email' ) );
			add_action( 'admin_post_' . ACTION_CHECK_DNS, array( $this->get_verifier(), 'handle_check_dns' ) );
		}
	}

	/**
	 * Load the plugin's translation files from /languages.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'wpmail-dkim-sign',
			false,
			dirname( WPDKM_BASENAME ) . '/languages'
		);
	}

	/**
	 * Write the default settings row when none is stored.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function check_first_run(): void {
		if ( false === get_option( OPT_SETTINGS ) ) {
			add_option( OPT_SETTINGS, get_default_settings() );
		}
	}

	/**
	 * Get the Settings service, creating it on first use.
	 *
	 * @since 1.0.0
	 *
	 * @return Settings
	 */
	public function get_settings(): Settings {
		if ( is_null( $this->settings ) ) {
			$this->settings = new Settings();
		}

		return $this->settings;
	}

	/**
	 * Get the Keypair service, creating it on first use.
	 *
	 * @since 1.0.0
	 *
	 * @return Keypair
	 */
	public function get_keypair(): Keypair {
		if ( is_null( $this->keypair ) ) {
			$this->keypair = new Keypair();
		}

		return $this->keypair;
	}

	/**
	 * Get the Signer service, creating it on first use.
	 *
	 * @since 1.0.0
	 *
	 * @return Signer
	 */
	public function get_signer(): Signer {
		if ( is_null( $this->signer ) ) {
			$this->signer = new Signer();
		}

		return $this->signer;
	}

	/**
	 * Get the Verifier service, creating it on first use.
	 *
	 * @since 1.0.0
	 *
	 * @return Verifier
	 */
	public function get_verifier(): Verifier {
		if ( is_null( $this->verifier ) ) {
			$this->verifier = new Verifier();
		}

		return $this->verifier;
	}
}
