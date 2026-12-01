<?php
/**
 * Namespaced helpers private to the plugin.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

/**
 * Get the default value of every setting, keyed by field name.
 *
 * @since 1.2.0
 *
 * @return array<string, mixed>
 */
function get_default_settings(): array {
	static $default_settings = null;

	if ( null === $default_settings ) {
		$default_settings = array(
			SETTING_DOMAIN              => get_default_domain(),
			SETTING_SELECTOR            => DEF_SELECTOR,
			SETTING_ENABLED             => DEF_ENABLED,
			SETTING_REMOVE_ON_UNINSTALL => DEF_REMOVE_ON_UNINSTALL,
		);
	}

	return $default_settings;
}

/**
 * Get the site's host name without a leading "www.", the default signing domain.
 *
 * @since 1.2.0
 *
 * @return string
 */
function get_default_domain(): string {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

	return strtolower( (string) preg_replace( '/^www\./i', '', $host ) );
}

/**
 * Build the URL of the plugin's settings page, with optional extra query args.
 *
 * @since 1.1.0
 *
 * @param array<string, string> $query_args Extra query args to add after `page`.
 *
 * @return string Absolute admin URL.
 */
function get_settings_url( array $query_args = array() ): string {
	return add_query_arg(
		array_merge( array( 'page' => MENU_SLUG ), $query_args ),
		admin_url( 'options-general.php' )
	);
}

/**
 * Redirect to the settings page with a notice, optionally opening a tab, and exit.
 *
 * @since 1.2.0
 *
 * @param string $notice A NOTICE_* value.
 * @param string $tab    A TAB_* value, or '' for the default tab.
 *
 * @return void
 */
function redirect_to_settings( string $notice, string $tab = '' ): void {
	$target = get_settings_url( array( NOTICE_QUERY_PARAM => $notice ) );

	if ( '' !== $tab ) {
		$target .= '#' . $tab;
	}

	wp_safe_redirect( $target );
	exit;
}

/**
 * Stop the request with a 403 unless the current user can manage the plugin.
 *
 * @since 1.2.0
 *
 * @return void
 */
function require_manage_capability(): void {
	if ( ! current_user_can( CAP_MANAGE ) ) {
		wp_die(
			esc_html__( 'You do not have permission to perform this action.', 'wpmail-dkim-sign' ),
			'',
			array( 'response' => 403 )
		);
	}
}

/**
 * Get the current time in the site's timezone, formatted with DATE_FORMAT.
 *
 * @since 1.2.0
 *
 * @return string
 */
function get_formatted_now(): string {
	$now = new \DateTime( 'now', wp_timezone() );

	return $now->format( DATE_FORMAT );
}

/**
 * Write a failure to the PHP error log, whatever WP_DEBUG is set to.
 *
 * @since 1.2.0
 *
 * @param string $message What failed.
 *
 * @return void
 */
function log_error( string $message ): void {
	error_log( 'wpmail-dkim-sign [error]: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Failures log unconditionally.
}

/**
 * Write a flow-tracing line to the PHP error log, only when WP_DEBUG is on.
 *
 * @since 1.2.0
 *
 * @param string $message What happened.
 *
 * @return void
 */
function log_debug( string $message ): void {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( 'wpmail-dkim-sign: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug-only tracing.
	}
}

/**
 * Schedule the daily DNS record check unless it is already scheduled.
 *
 * @since 1.2.0
 *
 * @return void
 */
function schedule_daily_dns_check(): void {
	if ( false === wp_next_scheduled( CRON_DAILY_DNS_CHECK ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', CRON_DAILY_DNS_CHECK );
	}
}

/**
 * Get a translated explanation of why a message was left unsigned.
 *
 * @since 1.2.0
 *
 * @param string $code           A SKIP_* code.
 * @param string $from_domain    The message's From: domain, for SKIP_FROM_MISMATCH.
 * @param string $signing_domain The configured signing domain, for SKIP_FROM_MISMATCH.
 *
 * @return string
 */
function describe_skip( string $code, string $from_domain = '', string $signing_domain = '' ): string {
	if ( SKIP_NOT_PHPMAILER === $code ) {
		$message = __( 'phpmailer_init passed something other than a PHPMailer object.', 'wpmail-dkim-sign' );
	} elseif ( SKIP_DISABLED === $code ) {
		$message = __( 'Signing is turned off in the settings.', 'wpmail-dkim-sign' );
	} elseif ( SKIP_NO_KEY === $code ) {
		$message = __( 'No usable key pair is stored.', 'wpmail-dkim-sign' );
	} elseif ( SKIP_ALREADY_SIGNED === $code ) {
		$message = __( 'Another plugin had already set up DKIM signing for this message.', 'wpmail-dkim-sign' );
	} elseif ( SKIP_FROM_UNPARSEABLE === $code ) {
		$message = __( 'The From: address has no domain.', 'wpmail-dkim-sign' );
	} elseif ( SKIP_FROM_MISMATCH === $code ) {
		$message = sprintf(
			/* translators: 1: domain of the message's From: address, 2: configured signing domain. */
			__( 'The From: domain %1$s does not match the signing domain %2$s.', 'wpmail-dkim-sign' ),
			$from_domain,
			$signing_domain
		);
	} elseif ( SKIP_HOOK_DID_NOT_FIRE === $code ) {
		$message = __( 'phpmailer_init never ran, so another plugin probably stopped wp_mail() before sending.', 'wpmail-dkim-sign' );
	} else {
		/* translators: %s: internal reason code. */
		$message = sprintf( __( 'Unknown reason (%s).', 'wpmail-dkim-sign' ), $code );
	}

	return $message;
}

/**
 * Delete every transient whose name starts with one of the given prefixes.
 *
 * Under a persistent object cache transients never reach the options table and
 * are left to expire.
 *
 * @since 1.2.0
 *
 * @param string[] $transient_prefixes Transient name prefixes.
 *
 * @return void
 */
function delete_transients_by_prefix( array $transient_prefixes ): void {
	global $wpdb;

	foreach ( $transient_prefixes as $transient_prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No API lists transients by name prefix.
		$option_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . $transient_prefix ) . '%'
			)
		);

		foreach ( $option_names as $option_name ) {
			delete_transient( substr( $option_name, strlen( '_transient_' ) ) );
		}
	}
}

/**
 * Find the authoritative DNS zone for a domain, cached for a day.
 *
 * The wpdkm_dns_zone filter can supply the zone instead. See
 * docs/developers/hooks-and-filters.md.
 *
 * @since 1.0.0
 *
 * @param string $domain Domain to find the zone for.
 *
 * @return string|null Zone (apex domain), or null when no SOA record is found.
 */
function compute_zone( string $domain ): ?string {
	/**
	 * Filter the DNS zone for a signing domain before it is looked up.
	 *
	 * Return a non-empty string to use that zone. Null, an empty string or any other
	 * value runs the SOA lookup as normal.
	 *
	 * @since 1.0.0
	 *
	 * @param string|null $zone   Override zone, or null to detect it.
	 * @param string      $domain Domain being resolved.
	 */
	$override = apply_filters( 'wpdkm_dns_zone', null, $domain );

	$result = null;

	if ( is_string( $override ) && '' !== $override ) {
		$result = $override;
	} else {
		$cache_key = TRANSIENT_ZONE_PREFIX . md5( $domain );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached ) {
			$result = ( ZONE_CACHE_NOT_FOUND === $cached ) ? null : (string) $cached;
		} else {
			$result = compute_zone_via_soa_walk( $domain );
			set_transient( $cache_key, is_null( $result ) ? ZONE_CACHE_NOT_FOUND : $result, ZONE_CACHE_TTL );
		}
	}

	return $result;
}

/**
 * Walk up a domain one label at a time, returning the first name with an SOA record.
 *
 * @since 1.0.0
 *
 * @param string $domain Domain to walk.
 *
 * @return string|null
 */
function compute_zone_via_soa_walk( string $domain ): ?string {
	$result = null;
	$labels = explode( '.', $domain );
	$count  = count( $labels );

	while ( $count >= 2 ) {
		$candidate = implode( '.', $labels );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dns_get_record() warns on a failed lookup; an empty result is handled below.
		$records = @dns_get_record( $candidate, DNS_SOA );

		if ( is_array( $records ) && ! empty( $records ) ) {
			$result = $candidate;
			break;
		} else {
			array_shift( $labels );
			--$count;
		}
	}

	return $result;
}

/**
 * Strip a zone suffix from a fully-qualified name, giving the host part.
 *
 * @since 1.0.0
 *
 * @param string      $full_name Fully-qualified DNS name.
 * @param string|null $zone      Apex zone, or null.
 *
 * @return string|null Host part, or null when the zone is absent or not a suffix.
 */
function derive_host_name( string $full_name, ?string $zone ): ?string {
	$result = null;

	if ( is_string( $zone ) && '' !== $zone ) {
		$suffix = '.' . $zone;
		if ( str_ends_with( $full_name, $suffix ) ) {
			$result = substr( $full_name, 0, -strlen( $suffix ) );
		}
	}

	return $result;
}
