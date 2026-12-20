<?php
/**
 * The entry payload: what the server refuses and what it accepts.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

/**
 * A payload that passes, with one known category available.
 */
function stub_valid_payload(): array {
	$GLOBALS['ggaia_stub']['posts']                 = array( 11 );
	$GLOBALS['ggaia_stub']['meta'][11]['post_name'] = 'health-education-social-impact';

	return array(
		'type'         => 'individual',
		'organization' => 'Example Org',
		'country'      => 'United Arab Emirates',
		'city'         => 'Dubai',
		'industry'     => 'Technology',
		'first'        => 'Amina',
		'last'         => 'Haddad',
		'title'        => 'Head of AI',
		'phone'        => '+971 50 123 4567',
		'email'        => 'amina@example.com',
		'website'      => 'https://example.com',
		'route'        => 'Implementers',
		'category'     => 'health-education-social-impact',
		'project'      => 'Example project',
		'summary'      => 'A short summary.',
		'a1'           => 'Answer one.',
		'a2'           => 'Answer two.',
		'a3'           => 'Answer three.',
		'a4'           => 'Answer four.',
		'a5'           => 'Answer five.',
	);
}

/**
 * A string of exactly $words words.
 */
function stub_words( int $words ): string {
	return implode( ' ', array_fill( 0, $words, 'word' ) );
}

test(
	'validation: a complete payload is accepted',
	static function () {
		$clean = ggaia_entry_validate_submission( stub_valid_payload() );

		assert_false( is_wp_error( $clean ) );
		assert_same( 'Example Org', $clean['organization'] );
	}
);

test(
	'validation: a missing country is refused by name',
	static function () {
		$payload = stub_valid_payload();
		unset( $payload['country'] );
		$result = ggaia_entry_validate_submission( $payload );

		assert_true( is_wp_error( $result ) );
		assert_same( 'ggaia_missing', $result->get_error_code() );
		assert_contains( 'country', $result->get_error_message() );
	}
);

test(
	'validation: a missing type is refused by name',
	static function () {
		$payload = stub_valid_payload();
		unset( $payload['type'] );
		$result = ggaia_entry_validate_submission( $payload );

		assert_true( is_wp_error( $result ) );
		assert_same( 'ggaia_missing', $result->get_error_code() );
		assert_contains( 'type', $result->get_error_message() );
	}
);

test(
	'validation: a phone without a country code is refused',
	static function () {
		$payload          = stub_valid_payload();
		$payload['phone'] = '0501234567';
		$result           = ggaia_entry_validate_submission( $payload );

		assert_same( 'ggaia_bad_phone', $result->get_error_code() );
	}
);

test(
	'validation: a dotted phone with a country code is accepted',
	static function () {
		$payload          = stub_valid_payload();
		$payload['phone'] = '+971.50.123.4567';

		assert_false( is_wp_error( ggaia_entry_validate_submission( $payload ) ) );
	}
);

test(
	'validation: a phone with spaces, parentheses and dashes is accepted',
	static function () {
		$payload          = stub_valid_payload();
		$payload['phone'] = '+971 (50) 123-4567';

		assert_false( is_wp_error( ggaia_entry_validate_submission( $payload ) ) );
	}
);

test(
	'validation: a summary of exactly the limit is accepted',
	static function () {
		$payload            = stub_valid_payload();
		$payload['summary'] = stub_words( 100 );

		assert_false( is_wp_error( ggaia_entry_validate_submission( $payload ) ) );
	}
);

test(
	'validation: a summary one word over the limit is refused',
	static function () {
		$payload            = stub_valid_payload();
		$payload['summary'] = stub_words( 101 );
		$result             = ggaia_entry_validate_submission( $payload );

		assert_same( 'ggaia_too_long', $result->get_error_code() );
	}
);

test(
	'validation: an empty summary is refused, not just over-length ones',
	static function () {
		$payload            = stub_valid_payload();
		$payload['summary'] = '   ';
		$result             = ggaia_entry_validate_submission( $payload );

		assert_same( 'ggaia_missing', $result->get_error_code() );
	}
);

test(
	'validation: an empty answer is refused',
	static function () {
		$payload       = stub_valid_payload();
		$payload['a3'] = '';
		$result        = ggaia_entry_validate_submission( $payload );

		assert_same( 'ggaia_missing', $result->get_error_code() );
		assert_contains( 'a3', $result->get_error_message() );
	}
);

test(
	'validation: an unknown category is refused',
	static function () {
		$payload             = stub_valid_payload();
		$payload['category'] = 'not-a-category';
		$result              = ggaia_entry_validate_submission( $payload );

		assert_same( 'ggaia_bad_category', $result->get_error_code() );
	}
);

test(
	'validation: the category name is snapshotted from the current title',
	static function () {
		$payload = stub_valid_payload();
		$GLOBALS['ggaia_stub']['meta'][11]['post_title'] = 'Health, Education &#038; <em>Social</em> Impact';

		$clean = ggaia_entry_validate_submission( $payload );

		assert_false( is_wp_error( $clean ) );
		assert_same( 'health-education-social-impact', $clean['category'] );
		assert_same( 'Health, Education & Social Impact', $clean['category_name'] );
		assert_same( 'health-education-social-impact', $clean['projects'][0]['category'] );
		assert_same( 'Health, Education & Social Impact', $clean['projects'][0]['category_name'] );
	}
);

test(
	'validation: a client-supplied category name is ignored',
	static function () {
		$payload = stub_valid_payload();
		$payload['category_name'] = 'Hacked title';
		$GLOBALS['ggaia_stub']['meta'][11]['post_title'] = 'Health, Education & Social Impact';

		$clean = ggaia_entry_validate_submission( $payload );

		assert_false( is_wp_error( $clean ) );
		assert_same( 'Health, Education & Social Impact', $clean['category_name'] );
	}
);

test(
	'validation: projects_detail counts ignore client project integers',
	static function () {
		$base = stub_valid_payload();
		$one  = array(
			'route'    => 'Implementers',
			'category' => 'health-education-social-impact',
			'project'  => 'First project',
			'summary'  => 'A short summary.',
			'a1'       => 'Answer one.',
			'a2'       => 'Answer two.',
			'a3'       => 'Answer three.',
			'a4'       => 'Answer four.',
			'a5'       => 'Answer five.',
			'report'   => true,
		);
		$two  = $one;
		$two['project'] = 'Second project';
		$two['report']  = false;

		$payload = $base;
		$payload['projects'] = 1;
		$payload['reports']  = 0;
		$payload['projects_detail'] = array( $one, $two );

		$clean = ggaia_entry_validate_submission( $payload );

		assert_false( is_wp_error( $clean ) );
		assert_same( 2, $clean['project_count'] );
		assert_same( 1, $clean['report_count'] );
		assert_same( ggaia_entry_total( 2, true, 1 ), ggaia_entry_total( $clean['project_count'], true, $clean['report_count'] ) );
	}
);

test(
	'validation: an eleventh project is refused',
	static function () {
		$base     = stub_valid_payload();
		$projects = array();

		for ( $i = 0; $i < 11; $i++ ) {
			$projects[] = array(
				'route'    => 'Implementers',
				'category' => 'health-education-social-impact',
				'project'  => 'Project ' . $i,
				'summary'  => 'A short summary.',
				'a1'       => 'Answer one.',
				'a2'       => 'Answer two.',
				'a3'       => 'Answer three.',
				'a4'       => 'Answer four.',
				'a5'       => 'Answer five.',
			);
		}

		$payload = $base;
		$payload['projects_detail'] = $projects;
		$result = ggaia_entry_validate_submission( $payload );

		assert_same( 'ggaia_bad_payload', $result->get_error_code() );
	}
);

test(
	'validation: duplicate project names are refused',
	static function () {
		$base = stub_valid_payload();
		$one  = array(
			'route'    => 'Implementers',
			'category' => 'health-education-social-impact',
			'project'  => 'Same Name',
			'summary'  => 'A short summary.',
			'a1'       => 'Answer one.',
			'a2'       => 'Answer two.',
			'a3'       => 'Answer three.',
			'a4'       => 'Answer four.',
			'a5'       => 'Answer five.',
		);

		$payload = $base;
		$payload['projects_detail'] = array( $one, $one );
		$result = ggaia_entry_validate_submission( $payload );

		assert_same( 'ggaia_bad_payload', $result->get_error_code() );
	}
);

test(
	'validation: a missing answer on the second project is refused',
	static function () {
		$base = stub_valid_payload();
		$one  = array(
			'route'    => 'Implementers',
			'category' => 'health-education-social-impact',
			'project'  => 'First project',
			'summary'  => 'A short summary.',
			'a1'       => 'Answer one.',
			'a2'       => 'Answer two.',
			'a3'       => 'Answer three.',
			'a4'       => 'Answer four.',
			'a5'       => 'Answer five.',
		);
		$two  = $one;
		$two['project'] = 'Second project';
		$two['a3']      = '   ';

		$payload = $base;
		$payload['projects_detail'] = array( $one, $two );
		$result = ggaia_entry_validate_submission( $payload );

		assert_same( 'ggaia_missing', $result->get_error_code() );
		assert_contains( 'a3', $result->get_error_message() );
	}
);

test(
	'validation: answer0 aliases map onto a1',
	static function () {
		$base = stub_valid_payload();
		$one  = array(
			'route'    => 'Implementers',
			'category' => 'health-education-social-impact',
			'project'  => 'Mapped project',
			'summary'  => 'A short summary.',
			'answer0'  => 'From answer0.',
			'answer1'  => 'Answer two.',
			'answer2'  => 'Answer three.',
			'answer3'  => 'Answer four.',
			'answer4'  => 'Answer five.',
		);

		$payload = $base;
		$payload['projects_detail'] = array( $one );
		$clean = ggaia_entry_validate_submission( $payload );

		assert_false( is_wp_error( $clean ) );
		assert_same( 'From answer0.', $clean['projects'][0]['a1'] );
	}
);

test(
	'validation: empty projects_detail is refused',
	static function () {
		$payload = stub_valid_payload();
		$payload['projects_detail'] = array();
		$result = ggaia_entry_validate_submission( $payload );

		assert_same( 'ggaia_bad_payload', $result->get_error_code() );
	}
);
