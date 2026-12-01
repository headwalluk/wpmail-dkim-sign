<?php
/**
 * Settings form partial: domain, selector, the fixed canonicalisation, signing and data retention.
 *
 * @var array<string, mixed> $data Page data from Settings::build_page_data().
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

( function ( array $data ): void {
	printf( '<section class="wpdkm-section">' );
	printf( '<h2>%s</h2>', esc_html_x( 'Configuration', 'settings section heading', 'wpmail-dkim-sign' ) );

	printf(
		'<form method="post" action="%s" class="wpdkm-form">',
		esc_url( $data['admin_post'] )
	);

	printf(
		'<input type="hidden" name="action" value="%s" />',
		esc_attr( $data['actions']['save'] )
	);

	wp_nonce_field( $data['actions']['save'], $data['nonces']['save'] );

	printf( '<table class="form-table" role="presentation"><tbody>' );

	// Domain.
	printf(
		'<tr><th scope="row"><label for="wpdkm-domain">%s</label></th><td>',
		esc_html__( 'Signing domain', 'wpmail-dkim-sign' )
	);
	printf(
		'<input type="text" id="wpdkm-domain" name="wpdkm_domain" class="regular-text" value="%s" required />',
		esc_attr( $data['settings'][ SETTING_DOMAIN ] )
	);
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'The DKIM d= value. Must match the domain in the From: header on outbound mail, so DMARC alignment passes.', 'wpmail-dkim-sign' )
	);
	printf( '</td></tr>' );

	// Selector.
	printf(
		'<tr><th scope="row"><label for="wpdkm-selector">%s</label></th><td>',
		esc_html_x( 'Selector', 'DKIM selector: the DNS label naming the key', 'wpmail-dkim-sign' )
	);
	printf(
		'<input type="text" id="wpdkm-selector" name="wpdkm_selector" class="regular-text" value="%s" required />',
		esc_attr( $data['settings'][ SETTING_SELECTOR ] )
	);
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'DNS label used as the subdomain in <selector>._domainkey.<domain>. Lowercase letters, digits, hyphens.', 'wpmail-dkim-sign' )
	);
	printf( '</td></tr>' );

	// Canonicalisation.
	printf(
		'<tr><th scope="row">%s</th><td><code>%s</code>',
		esc_html_x( 'Canonicalisation', 'DKIM header and body canonicalization algorithm', 'wpmail-dkim-sign' ),
		esc_html( $data['canonicalisation'] )
	);
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Set by PHPMailer, the library WordPress uses to send email. It cannot be changed.', 'wpmail-dkim-sign' )
	);
	printf( '</td></tr>' );

	// Enabled.
	printf(
		'<tr><th scope="row">%s</th><td>',
		esc_html_x( 'Signing', 'DKIM signing of outbound email; settings row label', 'wpmail-dkim-sign' )
	);
	printf( '<label for="wpdkm-enabled">' );
	printf(
		'<input type="checkbox" id="wpdkm-enabled" name="wpdkm_enabled" value="1"%s />',
		checked( $data['settings'][ SETTING_ENABLED ], true, false )
	);
	printf( ' %s</label>', esc_html__( 'Enabled — sign outbound mail with DKIM', 'wpmail-dkim-sign' ) );
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Leave off until the DNS TXT record is live and verified. With this off the plugin is a no-op.', 'wpmail-dkim-sign' )
	);
	printf( '</td></tr>' );

	printf( '</tbody></table>' );

	// Data retention.
	printf( '<h3 class="wpdkm-subheading">%s</h3>', esc_html__( 'Data retention', 'wpmail-dkim-sign' ) );

	printf( '<table class="form-table" role="presentation"><tbody>' );
	printf( '<tr><th scope="row">%s</th><td>', esc_html_x( 'On uninstall', 'settings row label: what happens when the plugin is deleted', 'wpmail-dkim-sign' ) );
	printf( '<label for="wpdkm-remove-on-uninstall">' );
	printf(
		'<input type="checkbox" id="wpdkm-remove-on-uninstall" name="wpdkm_remove_on_uninstall" value="1"%s />',
		checked( $data['settings'][ SETTING_REMOVE_ON_UNINSTALL ], true, false )
	);
	printf( ' %s</label>', esc_html__( 'Remove all plugin data (settings and key pair) on uninstall', 'wpmail-dkim-sign' ) );
	printf(
		'<p class="description">%s</p>',
		esc_html__( 'Deactivating the plugin never removes data. Deleting the plugin removes data only if this box is ticked. Leave it unticked to keep the settings and key across reinstalls.', 'wpmail-dkim-sign' )
	);
	printf( '</td></tr>' );
	printf( '</tbody></table>' );

	submit_button( _x( 'Save settings', 'button label', 'wpmail-dkim-sign' ) );

	printf( '</form>' );
	printf( '</section>' );
} )( $data );
