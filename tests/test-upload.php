<?php
/**
 * The upload checks: name, size, type and the file's own header.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

/**
 * Write a temporary file and return its path.
 */
function stub_file( string $contents ): string {
	$path = tempnam( sys_get_temp_dir(), 'ggaia-test-' );
	file_put_contents( $path, $contents );

	return $path;
}

test(
	'upload: a real PDF header passes',
	static function () {
		stub_reset();
		$path = stub_file( "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n" );

		assert_true( ggaia_entry_validate_upload_bytes( 'evidence.pdf', 193, $path ) );
		unlink( $path );
	}
);

test(
	'upload: a PHP file renamed to .pdf is refused as the wrong type',
	static function () {
		stub_reset();
		$path   = stub_file( '<?php echo "pwned";' );
		$result = ggaia_entry_validate_upload_bytes( 'evidence.pdf', 20, $path );

		assert_true( is_wp_error( $result ) );
		// WordPress's own type check runs first and is the authority; the header check
		// below is the backstop for a file the detector wrongly calls a PDF.
		assert_same( 'ggaia_bad_type', $result->get_error_code() );
		unlink( $path );
	}
);

test(
	'upload: a file the type check calls a PDF but whose header is not one is refused on its header',
	static function () {
		stub_reset();
		$GLOBALS['ggaia_stub']['force_pdf_mime'] = true;

		$path   = stub_file( '<?php echo "pwned";' );
		$result = ggaia_entry_validate_upload_bytes( 'evidence.pdf', 20, $path );

		assert_true( is_wp_error( $result ) );
		assert_same( 'ggaia_bad_magic', $result->get_error_code() );

		unset( $GLOBALS['ggaia_stub']['force_pdf_mime'] );
		unlink( $path );
	}
);

test(
	'upload: a double extension is refused on its name',
	static function () {
		stub_reset();
		$path   = stub_file( '%PDF-1.4' );
		$result = ggaia_entry_validate_upload_bytes( 'evidence.pdf.php', 9, $path );

		assert_same( 'ggaia_bad_name', $result->get_error_code() );
		unlink( $path );
	}
);

test(
	'upload: a file over 30 MB is refused before anything else is read',
	static function () {
		stub_reset();
		$path   = stub_file( '%PDF-1.4' );
		$result = ggaia_entry_validate_upload_bytes( 'evidence.pdf', ( 30 * MB_IN_BYTES ) + 1, $path );

		assert_same( 'ggaia_too_big', $result->get_error_code() );
		unlink( $path );
	}
);

test(
	'upload: a file of exactly 30 MB is allowed',
	static function () {
		stub_reset();
		$path = stub_file( '%PDF-1.4' );

		assert_true( ggaia_entry_validate_upload_bytes( 'evidence.pdf', 30 * MB_IN_BYTES, $path ) );
		unlink( $path );
	}
);
