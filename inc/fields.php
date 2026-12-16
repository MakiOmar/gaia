<?php
/**
 * ACF field groups (plan section 4.3).
 *
 * Registered in code so the schema is versioned with the theme and there is no
 * database state to export. ACF lists them as local groups, and the acf-json
 * folder is wired up as the save point, so an editor's change to a group can be
 * synced back into the repo the usual way.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'acf/settings/save_json', 'ggaia_acf_json_path' );
add_filter( 'acf/settings/load_json', 'ggaia_acf_json_load_path' );

/**
 * Save point for field groups edited in the admin.
 *
 * @param string $path Default path.
 * @return string
 */
function ggaia_acf_json_path( string $path ): string {
	return GGAIA_DIR . '/acf-json';
}

/**
 * Load point for the same folder.
 *
 * @param array $paths Paths.
 * @return array
 */
function ggaia_acf_json_load_path( array $paths ): array {
	$paths[] = GGAIA_DIR . '/acf-json';

	return $paths;
}

add_action( 'acf/init', 'ggaia_register_field_groups' );

/**
 * The five groups. Field names are prefixed so they read clearly in the database.
 */
function ggaia_register_field_groups(): void {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	acf_add_local_field_group(
		array(
			'key'      => 'group_ggaia_winner',
			'title'    => __( 'Winner details', 'ggaia' ),
			'location' => array(
				array(
					array(
						'param'    => 'post_type',
						'operator' => '==',
						'value'    => 'winner',
					),
				),
			),
			'fields'   => array(
				array(
					'key'          => 'field_award_recognition',
					'label'        => __( 'Award recognition', 'ggaia' ),
					'name'         => 'award_recognition',
					'type'         => 'text',
					'instructions' => __( 'The award line, for example "Smart Government Infrastructure".', 'ggaia' ),
					'required'     => 1,
				),
				array(
					'key'   => 'field_award_country',
					'label' => __( 'Country', 'ggaia' ),
					'name'  => 'award_country',
					'type'  => 'text',
				),
				array(
					'key'           => 'field_entrant_type',
					'label'         => __( 'Entrant type', 'ggaia' ),
					'name'          => 'entrant_type',
					'type'          => 'select',
					'choices'       => array(
						'organisation' => __( 'Organisation', 'ggaia' ),
						'individual'   => __( 'Individual', 'ggaia' ),
					),
					'default_value' => 'organisation',
					'allow_null'    => 1,
				),
				array(
					'key'          => 'field_profile_summary',
					'label'        => __( 'Profile summary', 'ggaia' ),
					'name'         => 'profile_summary',
					'type'         => 'textarea',
					'rows'         => 3,
					'instructions' => __( 'Optional one-paragraph intro under the banner.', 'ggaia' ),
				),
				array(
					'key'           => 'field_logo',
					'label'         => __( 'Organisation logo', 'ggaia' ),
					'name'          => 'logo',
					'type'          => 'image',
					'return_format' => 'id',
					'preview_size'  => 'thumbnail',
				),
				array(
					'key'          => 'field_voice_enabled',
					'label'        => __( 'In their own words', 'ggaia' ),
					'name'         => 'voice_enabled',
					'type'         => 'true_false',
					'ui'           => 1,
					'default_value' => 0,
					'instructions' => __( 'Turn this on to show the "In their own words" block on this winner\'s profile. The block also hides itself when there is no video source and no statement, so an empty record never renders a blank player.', 'ggaia' ),
				),
				array(
					'key'               => 'field_voice_media',
					'label'             => __( 'Voice format', 'ggaia' ),
					'name'              => 'voice_media',
					'type'              => 'select',
					'choices'           => array(
						'video'     => __( 'Video', 'ggaia' ),
						'statement' => __( 'Written statement', 'ggaia' ),
					),
					'default_value'     => 'video',
				),
				array(
					'key'               => 'field_voice_person_name',
					'label'             => __( 'Person', 'ggaia' ),
					'name'              => 'voice_person_name',
					'type'              => 'text',
				),
				array(
					'key'               => 'field_voice_person_role',
					'label'             => __( 'Role', 'ggaia' ),
					'name'              => 'voice_person_role',
					'type'              => 'text',
				),
				array(
					'key'               => 'field_voice_video_file',
					'label'             => __( 'Video file (mp4)', 'ggaia' ),
					'name'              => 'voice_video_file',
					'type'              => 'file',
					'return_format'     => 'url',
					'mime_types'        => 'mp4',
				),
				array(
					'key'               => 'field_voice_video_url',
					'label'             => __( 'Hosted video URL', 'ggaia' ),
					'name'              => 'voice_video_url',
					'type'              => 'url',
					'instructions'      => __( 'Alternative to an upload.', 'ggaia' ),
				),
				array(
					'key'               => 'field_voice_poster',
					'label'             => __( 'Poster frame', 'ggaia' ),
					'name'              => 'voice_poster',
					'type'              => 'image',
					'return_format'     => 'id',
					'preview_size'      => 'medium',
				),
				array(
					'key'          => 'field_voice_poster_alt',
					'label'        => __( 'Poster description', 'ggaia' ),
					'name'         => 'voice_poster_alt',
					'type'         => 'text',
					'instructions' => __( 'What the picture shows, for screen readers. Leave empty to use the person and role.', 'ggaia' ),
				),
				array(
					'key'          => 'field_voice_credit',
					'label'        => __( 'Credit line', 'ggaia' ),
					'name'         => 'voice_credit',
					'type'         => 'text',
					'instructions' => __( 'Replaces "person · role" under the voice when you need something else, for example a translated job title.', 'ggaia' ),
				),
				array(
					'key'               => 'field_voice_captions',
					'label'             => __( 'Captions (vtt)', 'ggaia' ),
					'name'              => 'voice_captions',
					'type'              => 'file',
					'return_format'     => 'url',
					'mime_types'        => 'vtt',
				),
				array(
					'key'           => 'field_voice_order',
					'label'         => __( 'Order in the voices row', 'ggaia' ),
					'name'          => 'voice_order',
					'type'          => 'number',
					'instructions'  => __( 'Position in the voices row on the home page and the cycle page, lowest first. The design\'s order is Dubai Municipality, Nexdata, Yseop, Dubai Roads and Transport Authority.', 'ggaia' ),
					'default_value' => 0,
					'min'           => 0,
				),
				array(
					'key'               => 'field_voice_transcript',
					'label'             => __( 'Transcript', 'ggaia' ),
					'name'              => 'voice_transcript',
					'type'              => 'wysiwyg',
					'media_upload'      => 0,
					'toolbar'           => 'basic',
				),
				array(
					'key'               => 'field_voice_statement',
					'label'             => __( 'Written statement', 'ggaia' ),
					'name'              => 'voice_statement',
					'type'              => 'wysiwyg',
					'media_upload'      => 0,
					'toolbar'           => 'basic',
					'conditional_logic' => array(
						array(
							array(
								'field'    => 'field_voice_enabled',
								'operator' => '==',
								'value'    => '1',
							),
							array(
								'field'    => 'field_voice_media',
								'operator' => '==',
								'value'    => 'statement',
							),
						),
					),
				),
				array(
					'key'               => 'field_voice_quote',
					'label'             => __( 'Pull quote', 'ggaia' ),
					'name'              => 'voice_quote',
					'type'              => 'textarea',
					'rows'              => 3,
					'instructions'      => __( 'Used on the card in the voices row.', 'ggaia' ),
					'conditional_logic' => array(
						array(
							array(
								'field'    => 'field_voice_enabled',
								'operator' => '==',
								'value'    => '1',
							),
						),
					),
				),
				array(
					'key'               => 'field_voice_duration',
					'label'             => __( 'Duration', 'ggaia' ),
					'name'              => 'voice_duration',
					'type'              => 'text',
					'instructions'      => __( 'For example 00:59.', 'ggaia' ),
					'conditional_logic' => array(
						array(
							array(
								'field'    => 'field_voice_enabled',
								'operator' => '==',
								'value'    => '1',
							),
						),
					),
				),
			),
		)
	);

	acf_add_local_field_group(
		array(
			'key'      => 'group_ggaia_category',
			'title'    => __( 'Category details', 'ggaia' ),
			'location' => array(
				array(
					array(
						'param'    => 'post_type',
						'operator' => '==',
						'value'    => 'award_category',
					),
				),
			),
			'fields'   => array(
				array(
					'key'      => 'field_category_summary',
					'label'    => __( 'Summary', 'ggaia' ),
					'name'     => 'category_summary',
					'type'     => 'textarea',
					'rows'     => 2,
					'required' => 1,
					'instructions' => __( 'One line under the title and on the category row.', 'ggaia' ),
				),
				array(
					'key'   => 'field_illustrative_project',
					'label' => __( 'Illustrative project', 'ggaia' ),
					'name'  => 'illustrative_project',
					'type'  => 'textarea',
					'rows'  => 3,
				),
				array(
					'key'   => 'field_measures_to_consider',
					'label' => __( 'Measures to consider', 'ggaia' ),
					'name'  => 'measures_to_consider',
					'type'  => 'textarea',
					'rows'  => 3,
				),
				array(
					'key'   => 'field_evidence_to_prepare',
					'label' => __( 'Evidence to prepare', 'ggaia' ),
					'name'  => 'evidence_to_prepare',
					'type'  => 'textarea',
					'rows'  => 3,
				),
				array(
					'key'          => 'field_check_the_fit',
					'label'        => __( 'Check the fit', 'ggaia' ),
					'name'         => 'check_the_fit',
					'type'         => 'wysiwyg',
					'media_upload' => 0,
					'toolbar'      => 'basic',
				),
				array(
					'key'           => 'field_position',
					'label'         => __( 'Order in the categories list', 'ggaia' ),
					'name'          => 'position',
					'type'          => 'number',
					'default_value' => 0,
					'instructions'  => __( 'Order within the route. Mirrored into the page order attribute so lists sort by it.', 'ggaia' ),
				),
			),
		)
	);

	acf_add_local_field_group(
		array(
			'key'      => 'group_ggaia_faq',
			'title'    => __( 'FAQ', 'ggaia' ),
			'location' => array(
				array(
					array(
						'param'    => 'post_type',
						'operator' => '==',
						'value'    => 'faq',
					),
				),
			),
			'fields'   => array(
				array(
					'key'          => 'field_answer',
					'label'        => __( 'Answer', 'ggaia' ),
					'name'         => 'answer',
					'type'         => 'wysiwyg',
					'media_upload' => 0,
					'toolbar'      => 'basic',
					'required'     => 1,
				),
				array(
					'key'           => 'field_faq_position',
					'label'         => __( 'Order in the FAQ list', 'ggaia' ),
					'name'          => 'position',
					'type'          => 'number',
					'default_value' => 0,
					'instructions'  => __( 'Order within the group. Mirrored into the page order attribute.', 'ggaia' ),
				),
			),
		)
	);

	acf_add_local_field_group(
		array(
			'key'      => 'group_ggaia_criterion',
			'title'    => __( 'Criterion', 'ggaia' ),
			'location' => array(
				array(
					array(
						'param'    => 'post_type',
						'operator' => '==',
						'value'    => 'judging_criterion',
					),
				),
			),
			'fields'   => array(
				array(
					'key'          => 'field_weight',
					'label'        => __( 'Weight', 'ggaia' ),
					'name'         => 'weight',
					'type'         => 'number',
					'append'       => '%',
					'min'          => 0,
					'max'          => 100,
					'required'     => 1,
					'instructions' => __( 'The five weights must total 100.', 'ggaia' ),
				),
				array(
					'key'   => 'field_criterion_description',
					'label' => __( 'Description', 'ggaia' ),
					'name'  => 'description',
					'type'  => 'textarea',
					'rows'  => 3,
				),
				array(
					'key'           => 'field_criterion_position',
					'label'         => __( 'Order in the criteria list', 'ggaia' ),
					'name'          => 'position',
					'type'          => 'number',
					'default_value' => 0,
				),
			),
		)
	);

	acf_add_local_field_group(
		array(
			'key'      => 'group_ggaia_key_date',
			'title'    => __( 'Key date', 'ggaia' ),
			'location' => array(
				array(
					array(
						'param'    => 'post_type',
						'operator' => '==',
						'value'    => 'key_date',
					),
				),
			),
			'fields'   => array(
				array(
					'key'           => 'field_date',
					'label'         => __( 'Date', 'ggaia' ),
					'name'          => 'date',
					'type'          => 'date_picker',
					'display_format' => 'j F Y',
					'return_format'  => 'Y-m-d',
					'required'      => 1,
				),
				array(
					'key'           => 'field_highlight',
					'label'         => __( 'Highlight', 'ggaia' ),
					'name'          => 'highlight',
					'type'          => 'true_false',
					'ui'            => 1,
					'default_value' => 0,
					'instructions'  => __( 'Colours the date in the design (the final deadline).', 'ggaia' ),
				),
				array(
					'key'           => 'field_date_position',
					'label'         => __( 'Order in the key dates list', 'ggaia' ),
					'name'          => 'position',
					'type'          => 'number',
					'default_value' => 0,
				),
				array(
					'key'           => 'field_ggaia_date_role',
					'label'         => __( 'What this date controls', 'ggaia' ),
					'name'          => 'role',
					'type'          => 'select',
					'choices'       => array(
						''                  => __( 'Display only', 'ggaia' ),
						'entries_open'      => __( 'Entries open', 'ggaia' ),
						'early_deadline'    => __( 'Early deadline', 'ggaia' ),
						'final_deadline'    => __( 'Final deadline', 'ggaia' ),
						'winners_announced' => __( 'Winners announced', 'ggaia' ),
					),
					'default_value' => '',
					'instructions'  => __( 'A date with a role drives the entry button, the calendar file and the entry form. Display-only rows just appear in the list.', 'ggaia' ),
				),
			),
		)
	);
}

// Page banner kicker and meta description: the two page values that used to live in
// raw meta with no field to edit them. Guarded like the other four, so the theme
// survives ACF being inactive instead of white-screening.
if ( function_exists( 'acf_add_local_field_group' ) ) {
	acf_add_local_field_group(
	array(
		'key'      => 'group_ggaia_page',
		'title'    => __( 'Page banner and search', 'ggaia' ),
		'fields'   => array(
			array(
				'key'          => 'field_ggaia_page_kicker',
				'label'        => __( 'Banner kicker', 'ggaia' ),
				'name'         => 'ggaia_banner_kicker',
				'type'         => 'text',
				'instructions' => __( 'The small line above the page title, for example "CYCLE FIVE · 2027". Leave empty to use the cycle kicker.', 'ggaia' ),
				'maxlength'    => 60,
			),
			array(
				'key'          => 'field_ggaia_page_description',
				'label'        => __( 'Search description', 'ggaia' ),
				'name'         => 'ggaia_meta_description',
				'type'         => 'textarea',
				'rows'         => 3,
				'instructions' => __( 'The sentence search engines show under the page title. About 150 characters.', 'ggaia' ),
				'maxlength'    => 200,
			),
		),
		'location' => array(
			array(
				array(
					'param'    => 'post_type',
					'operator' => '==',
					'value'    => 'page',
				),
			),
		),
	)
);
}
