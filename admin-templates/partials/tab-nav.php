<?php
/**
 * Tab navigation partial. admin.js switches tabs from the URL hash.
 *
 * @package WPMail_DKIM_Sign
 */

namespace WPMail_DKIM_Sign;

defined( 'ABSPATH' ) || die();

( function (): void {
	$tabs = array(
		TAB_SETUP  => _x( 'Setup', 'settings tab: configuration and key', 'wpmail-dkim-sign' ),
		TAB_VERIFY => _x( 'Verify', 'settings tab: test email and DNS check', 'wpmail-dkim-sign' ),
	);

	printf( '<nav class="nav-tab-wrapper wp-clearfix">' );

	foreach ( $tabs as $slug => $label ) {
		printf(
			'<a href="#%s" class="nav-tab%s" data-tab="%s">%s</a>',
			esc_attr( $slug ),
			TAB_SETUP === $slug ? ' nav-tab-active' : '',
			esc_attr( $slug ),
			esc_html( $label )
		);
	}

	printf( '</nav>' );
} )();
