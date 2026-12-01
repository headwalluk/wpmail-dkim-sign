<?php
/**
 * Settings page top-level template.
 *
 * @var array<string, mixed> $data Page data from Settings::build_page_data().
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

( function ( array $data ): void {
	printf(
		'<div class="wrap wpdkm-settings" data-wpdkm-copied-label="%s" data-wpdkm-copy-failed-label="%s">',
		esc_attr_x( 'Copied', 'button label after copying to the clipboard', 'wpmail-dkim-sign' ),
		esc_attr_x( 'Copy failed', 'button label when copying to the clipboard fails', 'wpmail-dkim-sign' )
	);
	printf( '<h1>%s</h1>', esc_html( $data['page_title'] ) );

	if ( '' !== $data['notice'] ) {
		require WPDKM_PATH . 'admin-templates/partials/notice.php';
	}

	require WPDKM_PATH . 'admin-templates/partials/tab-nav.php';

	printf( '<div class="tab-content">' );

	printf( '<div id="%s-panel" class="tab-panel">', esc_attr( TAB_SETUP ) );
	require WPDKM_PATH . 'admin-templates/partials/settings-form.php';
	require WPDKM_PATH . 'admin-templates/partials/key-management.php';
	if ( ! is_null( $data['dns_record'] ) ) {
		require WPDKM_PATH . 'admin-templates/partials/dns-record.php';
	}
	printf( '</div>' );

	// Hidden until admin.js reads the URL hash.
	printf( '<div id="%s-panel" class="tab-panel" hidden>', esc_attr( TAB_VERIFY ) );
	require WPDKM_PATH . 'admin-templates/partials/verify-test-email.php';
	require WPDKM_PATH . 'admin-templates/partials/verify-dns-check.php';
	printf( '</div>' );

	printf( '</div>' );
	printf( '</div>' );
} )( $data );
