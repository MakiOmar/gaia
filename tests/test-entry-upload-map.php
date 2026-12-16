<?php
/**
 * Evidence PDF index binding and draft id helpers.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

if ( ! function_exists( 'ggaia_entry_normalize_draft_id' ) ) {
	if ( ! defined( 'UPLOAD_ERR_NO_FILE' ) ) {
		define( 'UPLOAD_ERR_NO_FILE', 4 );
	}

	require_once GGAIA_DIR . '/inc/submissions.php';
}

test(
	'draft: APP-XXXXXXXX is accepted and uppercased',
	static function () {
		assert_same( 'APP-ABCDEF12', ggaia_entry_normalize_draft_id( 'app-abcdef12' ) );
		assert_same( '', ggaia_entry_normalize_draft_id( 'not-a-draft' ) );
		assert_same( '', ggaia_entry_normalize_draft_id( '' ) );
	}
);

test(
	'uploads: pdf_N keys keep their project indices',
	static function () {
		$files = array(
			'pdf_1' => array(
				'name'     => 'b.pdf',
				'type'     => 'application/pdf',
				'tmp_name' => '/tmp/b',
				'error'    => 0,
				'size'     => 10,
			),
			'pdf_0' => array(
				'name'     => 'a.pdf',
				'type'     => 'application/pdf',
				'tmp_name' => '/tmp/a',
				'error'    => 0,
				'size'     => 10,
			),
		);

		$out = ggaia_entry_uploaded_pdfs( $files );
		assert_same( array( 0, 1 ), array_keys( $out ) );
		assert_same( 'a.pdf', $out[0]['name'] );
		assert_same( 'b.pdf', $out[1]['name'] );
	}
);

test(
	'uploads: a gap in project indices is refused',
	static function () {
		$uploads = array(
			0 => array( 'name' => 'a.pdf' ),
			2 => array( 'name' => 'c.pdf' ),
		);
		$result = ggaia_entry_uploads_match_projects( $uploads, 2, array( 'AAAAAAAA', 'BBBBBBBB' ) );
		assert_true( is_wp_error( $result ) );
	}
);

test(
	'uploads: matching indices and refs are accepted',
	static function () {
		$uploads = array(
			0 => array( 'name' => 'a.pdf' ),
			1 => array( 'name' => 'b.pdf' ),
		);
		$result = ggaia_entry_uploads_match_projects( $uploads, 2, array( 'AAAAAAAA', 'BBBBBBBB' ) );
		assert_true( true === $result );
	}
);

test(
	'refs: flat single-project payload synthesises one ref',
	static function () {
		$refs = ggaia_entry_pdf_refs_from_payload( array( 'project' => 'Demo' ), 1 );
		assert_same( array( '00000001' ), $refs );
		assert_true( true === ggaia_entry_uploads_match_projects(
			array( 0 => array( 'name' => 'a.pdf' ) ),
			1,
			$refs
		) );
	}
);

test(
	'refs: projects_detail without ref synthesises per index',
	static function () {
		$refs = ggaia_entry_pdf_refs_from_payload(
			array(
				'projects_detail' => array(
					array( 'project' => 'A', 'route' => 'r1' ),
					array( 'project' => 'B', 'route' => 'r2' ),
				),
			),
			2
		);
		assert_same( array( '00000001', '00000002' ), $refs );
		assert_true( true === ggaia_entry_uploads_match_projects(
			array(
				0 => array( 'name' => 'a.pdf' ),
				1 => array( 'name' => 'b.pdf' ),
			),
			2,
			$refs
		) );
	}
);

test(
	'refs: pdf_refs win over projects_detail',
	static function () {
		$refs = ggaia_entry_pdf_refs_from_payload(
			array(
				'pdf_refs'        => array( 'AAAAAAAA' ),
				'projects_detail' => array( array( 'ref' => 'BBBBBBBB' ) ),
			),
			1
		);
		assert_same( array( 'AAAAAAAA' ), $refs );
	}
);

test(
	'refs: explicit projects_detail ref is kept',
	static function () {
		$refs = ggaia_entry_pdf_refs_from_payload(
			array(
				'projects_detail' => array(
					array( 'ref' => 'aabbccdd', 'project' => 'A' ),
					array( 'ref' => '11223344', 'project' => 'B' ),
				),
			),
			2
		);
		assert_same( array( 'AABBCCDD', '11223344' ), $refs );
	}
);
