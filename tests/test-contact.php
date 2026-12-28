<?php
/**
 * Contact form: Submit label and server delivery path.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

test(
	'contact: form markup uses Submit and posts through the REST route',
	static function () {
		$php = (string) file_get_contents( GGAIA_DIR . '/inc/contact.php' );
		$js  = (string) file_get_contents( GGAIA_DIR . '/assets/js/contact-form.js' );

		assert_contains( "esc_html_e( 'Submit', 'ggaia' )", $php );
		assert_false( false !== strpos( $php, 'Open email app' ) );
		assert_contains( '/ggaia/v1/contact', $php );
		assert_contains( 'ggaia_cycle( \'contact_email\' )', $php );
		assert_contains( "getElementById('mail')", $js );
		assert_contains( 'config.endpoint', $js );
	}
);

test(
	'contact: migration swaps the old mail form for the shortcode',
	static function () {
		$php = (string) file_get_contents( GGAIA_DIR . '/inc/contact.php' );

		assert_contains( '[ggaia_contact_form]', $php );
		assert_contains( 'ggaia_migrate_contact_form', $php );
	}
);