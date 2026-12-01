<?php
/**
 * Verify tab: Check DNS record partial.
 *
 * The Check DNS record form and, after a check, its result.
 *
 * @var array<string, mixed> $data Page data from Settings::build_page_data().
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

( function ( array $data ): void {
	$result = $data['dns_check_result'];

	$status_text = array(
		DNS_MATCH                   => array(
			'kind'  => 'good',
			'label' => _x( 'Match', 'DNS check result: published key equals the local key', 'wpmail-dkim-sign' ),
			'body'  => __( 'The published p= value matches the locally-stored public key. DKIM verification at receivers should succeed (assuming the message body is not modified in transit).', 'wpmail-dkim-sign' ),
		),
		DNS_MISMATCH                => array(
			'kind'  => 'bad',
			'label' => _x( 'Mismatch', 'DNS check result: published key differs from the local key', 'wpmail-dkim-sign' ),
			'body'  => __( 'A DKIM record is published, but its p= value differs from the locally-stored public key. This typically means a key was regenerated locally without republishing the new DNS record, or the wrong record was published.', 'wpmail-dkim-sign' ),
		),
		DNS_NXDOMAIN                => array(
			'kind'  => 'bad',
			'label' => __( 'No record found', 'wpmail-dkim-sign' ),
			'body'  => __( 'DNS reports no TXT record at this name. Either the record has not been published yet, propagation has not completed, or the wrong name was used.', 'wpmail-dkim-sign' ),
		),
		DNS_LOOKUP_FAILED           => array(
			'kind'  => 'bad',
			'label' => _x( 'Lookup failed', 'DNS check result: the DNS query itself did not complete', 'wpmail-dkim-sign' ),
			'body'  => __( 'The server could not complete the DNS lookup, so the record could be missing or simply unreachable from here. Try again in a few minutes. If it keeps failing, the server may not be able to make DNS lookups at all.', 'wpmail-dkim-sign' ),
		),
		DNS_MULTIPLE_RECORDS        => array(
			'kind'  => 'bad',
			'label' => _x( 'More than one record', 'DNS check result: several TXT records at the DKIM name', 'wpmail-dkim-sign' ),
			'body'  => __( 'There is more than one TXT record at this name. Receiving servers may pick any of them, so the result is unpredictable. Delete every TXT record at this name except the one shown on the Setup tab.', 'wpmail-dkim-sign' ),
		),
		DNS_PARSE_ERROR             => array(
			'kind'  => 'bad',
			'label' => __( 'Record present but unparseable', 'wpmail-dkim-sign' ),
			'body'  => __( 'TXT records were returned at this name but none contained a valid v=DKIM1 / p= structure. Check the DNS provider for a malformed entry.', 'wpmail-dkim-sign' ),
		),
		DNS_NO_LOCAL_KEY            => array(
			'kind'  => 'bad',
			'label' => _x( 'No local key', 'DNS check result: no key pair stored on this site', 'wpmail-dkim-sign' ),
			'body'  => __( 'There is no key stored locally to compare against. Generate a key pair first.', 'wpmail-dkim-sign' ),
		),
		DNS_DOUBLED_ZONE            => array(
			'kind'  => 'bad',
			'label' => __( 'Misconfigured DNS — zone appended twice', 'wpmail-dkim-sign' ),
			'body'  => __( 'Your DNS provider has duplicated the zone in the record name. This usually happens when the full FQDN is pasted into the provider\'s "Host" or "Name" field, which then auto-appends the zone. Edit the Host field to omit the zone part — use just the "Host name (recommended)" value from the Setup tab.', 'wpmail-dkim-sign' ),
		),
		DNS_MISSING_DOMAINKEY_LABEL => array(
			'kind'  => 'bad',
			'label' => __( 'Misconfigured DNS — missing _domainkey label', 'wpmail-dkim-sign' ),
			'body'  => __( 'A TXT record exists, but the "_domainkey" subdomain is missing from the name. The DKIM record name must include "._domainkey." between the selector and the signing domain. Compare your DNS entry to the "Host name (recommended)" value on the Setup tab.', 'wpmail-dkim-sign' ),
		),
	);

	printf( '<section class="wpdkm-section">' );
	printf( '<h2>%s</h2>', esc_html__( 'Check DNS record', 'wpmail-dkim-sign' ) );
	printf(
		'<p>%s</p>',
		esc_html__( 'Performs a fresh DNS lookup of <selector>._domainkey.<signing-domain> and compares the published p= value to the locally-stored public key. The result is not cached — propagation issues are the most common DNS gotcha and a fresh lookup is cheap.', 'wpmail-dkim-sign' )
	);

	printf( '<form method="post" action="%s" class="wpdkm-form">', esc_url( $data['admin_post'] ) );
	printf( '<input type="hidden" name="action" value="%s" />', esc_attr( $data['actions']['check_dns'] ) );
	wp_nonce_field( $data['actions']['check_dns'], $data['nonces']['check_dns'] );
	printf(
		'<p><button type="submit" class="button button-primary">%s</button></p>',
		esc_html__( 'Check DNS record', 'wpmail-dkim-sign' )
	);
	printf( '</form>' );

	if ( ! is_null( $result ) ) {
		$status = (string) ( $result['status'] ?? '' );
		$entry  = $status_text[ $status ] ?? array(
			'kind'  => 'bad',
			'label' => _x( 'Unknown status', 'DNS check result', 'wpmail-dkim-sign' ),
			'body'  => '',
		);

		printf( '<div class="wpdkm-result-panel">' );
		printf( '<h3>%s</h3>', esc_html__( 'Last DNS check result', 'wpmail-dkim-sign' ) );

		printf( '<ul class="wpdkm-result-meta">' );
		printf(
			'<li><strong>%s:</strong> %s</li>',
			esc_html__( 'Checked at', 'wpmail-dkim-sign' ),
			esc_html( (string) ( $result['checked_at'] ?? '' ) )
		);
		printf(
			'<li><strong>%s:</strong> <code>%s</code></li>',
			esc_html__( 'Record name', 'wpmail-dkim-sign' ),
			esc_html( (string) ( $result['name'] ?? '' ) )
		);
		printf( '</ul>' );

		printf(
			'<p class="wpdkm-verdict wpdkm-verdict-%s"><strong>%s.</strong> %s</p>',
			esc_attr( $entry['kind'] ),
			esc_html( $entry['label'] ),
			esc_html( $entry['body'] )
		);

		if ( ! empty( $result['detail'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( (string) $result['detail'] ) );
		}

		if ( ! empty( $result['misconfig_name'] ) ) {
			printf(
				'<p><strong>%s</strong> <code>%s</code></p>',
				esc_html__( 'Record actually found at:', 'wpmail-dkim-sign' ),
				esc_html( (string) $result['misconfig_name'] )
			);
		}

		if ( DNS_MISMATCH === $status && ! empty( $result['published_b64'] ) ) {
			printf( '<details class="wpdkm-details"><summary>%s</summary>', esc_html__( 'Show published vs. local key', 'wpmail-dkim-sign' ) );
			printf( '<p><strong>%s:</strong></p><pre class="wpdkm-headers">%s</pre>', esc_html__( 'Published p=', 'wpmail-dkim-sign' ), esc_html( (string) $result['published_b64'] ) );
			printf( '<p><strong>%s:</strong></p><pre class="wpdkm-headers">%s</pre>', esc_html_x( 'Local key', 'public key stored on this site', 'wpmail-dkim-sign' ), esc_html( $data['local_public_b64'] ) );
			printf( '</details>' );
		}

		printf( '</div>' );
	}

	printf( '</section>' );
} )( $data );
