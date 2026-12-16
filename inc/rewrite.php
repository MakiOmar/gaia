<?php
/**
 * Rewrites: the %cycle% segment in winner URLs and the calendar file route.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'ggaia_register_rewrites' );

/**
 * Add the %cycle% tag, the winner permastruct and the .ics route.
 */
function ggaia_register_rewrites(): void {
	// %cycle% is filled in per record by ggaia_winner_link() below.
	// The winner post type's own rewrite slug already carries %cycle%, so WordPress
	// builds the permastruct from it. Registering the tag is what makes that work.
	add_rewrite_tag( '%cycle%', '([^/]+)', 'cycle=' );

	add_rewrite_rule( '^ggaia-([0-9]{4})\.ics/?$', 'index.php?ggaia_ics=$matches[1]', 'top' );
	add_rewrite_rule( '^worksheet\.txt$', 'index.php?ggaia_worksheet=1', 'top' );

	// The design publishes each past cycle at its own named URL, so those paths map to
	// the cycle archive the theme already renders rather than to separate pages.
	$cycles = array(
		'first-cycle-winners'  => '2023',
		'second-cycle-winners' => '2024',
		'third-cycle-winners'  => '2025',
		'fourth-cycle-winners' => '2026',
	);

	foreach ( $cycles as $path => $year ) {
		add_rewrite_rule( '^' . $path . '/?$', 'index.php?cycle=' . $year, 'top' );
	}
}

add_filter( 'query_vars', 'ggaia_register_query_vars' );

/**
 * Make the calendar route readable from templates.
 *
 * @param array $vars Public query vars.
 * @return array
 */
function ggaia_register_query_vars( array $vars ): array {
	$vars[] = 'ggaia_ics';
	$vars[] = 'ggaia_worksheet';

	return $vars;
}

add_filter( 'redirect_canonical', 'ggaia_skip_canonical_for_calendar' );

/**
 * The calendar is a file, not a page: WordPress must not add a trailing slash to it.
 *
 * @param string|false $redirect Redirect URL or false.
 * @return string|false
 */
function ggaia_skip_canonical_for_calendar( $redirect ) {
	if ( get_query_var( 'ggaia_ics' ) || get_query_var( 'ggaia_worksheet' ) ) {
		return false;
	}

	return $redirect;
}

add_filter( 'post_type_link', 'ggaia_winner_link', 10, 2 );

/**
 * Replace %cycle% with the record's cycle term slug.
 *
 * @param string  $link Permalink with the tag still in it.
 * @param WP_Post $post Post object.
 * @return string
 */
function ggaia_winner_link( string $link, $post ): string {
	if ( ! $post instanceof WP_Post || 'winner' !== $post->post_type ) {
		return $link;
	}

	$terms = get_the_terms( $post->ID, 'cycle' );

	if ( is_array( $terms ) && $terms ) {
		return str_replace( '%cycle%', $terms[0]->slug, $link );
	}

	// No cycle yet: keep the URL resolvable rather than printing the tag.
	return str_replace( '%cycle%', 'unfiled', $link );
}

add_action( 'pre_get_posts', 'ggaia_filter_winner_by_cycle' );

add_filter( 'request', 'ggaia_resolve_single_winner' );

/**
 * A single profile: the slug alone matches every record with that name, so the exact
 * post is resolved before the main query runs and handed over as an ID. The cycle
 * terms are compared in PHP because a tax query on the same slug pair is not
 * reliable at this stage. Without this the page renders the newest record for both
 * cycles.
 *
 * @param array $vars Parsed request vars.
 * @return array
 */
function ggaia_resolve_single_winner( $vars ) {
	if ( ! is_array( $vars ) || empty( $vars['name'] ) || empty( $vars['cycle'] ) ) {
		return $vars;
	}

	if ( 'winner' !== ( $vars['post_type'] ?? '' ) ) {
		return $vars;
	}

	$candidates = get_posts(
		array(
			'post_type'      => 'winner',
			'posts_per_page' => 20,
			'post_status'    => 'publish',
			'name'           => $vars['name'],
		)
	);

	foreach ( $candidates as $candidate ) {
		$slugs = wp_get_post_terms( $candidate->ID, 'cycle', array( 'fields' => 'slugs' ) );

		if ( is_array( $slugs ) && in_array( $vars['cycle'], $slugs, true ) ) {
			unset( $vars['name'] );
			$vars['p'] = $candidate->ID;
			break;
		}
	}

	return $vars;
}

/**
 * Two winners can share a slug in different cycles (Dubai Municipality 2025 and
 * 2026). The rewrite carries the cycle, so the single lookup filters by it.
 *
 * @param WP_Query $query Query.
 */
function ggaia_filter_winner_by_cycle( WP_Query $query ): void {
	if ( is_admin() || ! $query->is_main_query() ) {
		return;
	}

	$cycle = $query->get( 'cycle' );

	if ( ! $cycle || 'winner' !== $query->get( 'post_type' ) ) {
		return;
	}


	$query->set(
		'tax_query',
		array(
			array(
				'taxonomy' => 'cycle',
				'field'    => 'slug',
				'terms'    => $cycle,
			),
		)
	);
}

add_action( 'template_redirect', 'ggaia_serve_worksheet' );

/**
 * /worksheet.txt from the theme, so the word limits ship with the code.
 */
function ggaia_serve_worksheet(): void {
	if ( ! get_query_var( 'ggaia_worksheet' ) ) {
		return;
	}

	$file = GGAIA_DIR . '/assets/worksheet.txt';

	if ( ! is_readable( $file ) ) {
		status_header( 404 );
		exit;
	}

	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="GGAIA-cycle-five-worksheet.txt"' );
	echo file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text file.
	exit;
}

add_action( 'template_redirect', 'ggaia_serve_calendar' );

/**
 * Serve /ggaia-{year}.ics from the key_date records, so the file cannot drift
 * from the page (plan 9.6). Dates are all-day events: the deadlines are dates,
 * not times.
 */
function ggaia_serve_calendar(): void {
	$year = get_query_var( 'ggaia_ics' );

	if ( ! $year ) {
		return;
	}

	// A year that is not a year used to produce a valid, empty calendar. Say 404.
	if ( ! preg_match( '/^\d{4}$/', (string) $year ) ) {
		status_header( 404 );
		nocache_headers();
		exit;
	}

	$year  = (int) $year;
	$dates = function_exists( 'ggaia_key_dates' ) ? ggaia_key_dates() : array();
	$lines = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Global Generative AI Award//Cycle calendar//EN',
		'CALSCALE:GREGORIAN',
		'METHOD:PUBLISH',
		'X-WR-CALNAME:Global Generative AI Award ' . $year,
	);

	foreach ( $dates as $date ) {
		$day = $date['date'] ?? '';

		if ( ! $day ) {
			continue;
		}

		$stamp = gmdate( 'Ymd', strtotime( $day ) );
		$uid   = 'ggaia-' . $stamp . '-' . md5( $date['label'] . $day ) . '@generativeaiawards.com';

		$lines[] = 'BEGIN:VEVENT';
		$lines[] = 'UID:' . $uid;
		$lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
		$lines[] = 'DTSTART;VALUE=DATE:' . $stamp;
		$lines[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $day . ' +1 day' ) );
		$lines[] = 'SUMMARY:' . ggaia_ics_escape( 'Global Generative AI Award: ' . $date['label'] );
		$lines[] = 'DESCRIPTION:' . ggaia_ics_escape( 'Cycle ' . ggaia_cycle( 'cycle_number' ) . ' key date. Details: ' . home_url( '/application-process/' ) );
		$lines[] = 'END:VEVENT';
	}

	$lines[] = 'END:VCALENDAR';

	nocache_headers();
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="ggaia-' . $year . '.ics"' );

	echo implode( "\r\n", array_map( 'ggaia_ics_fold', $lines ) ) . "\r\n";
	exit;
}

/**
 * Fold one iCalendar line at 75 octets, continuation lines starting with a space
 * (RFC 5545 3.1). Without this Outlook rejects or mangles long DESCRIPTION lines.
 *
 * @param string $line One line, without its CRLF.
 * @return string The folded line, with CRLF between the parts.
 */
function ggaia_ics_fold( string $line ): string {
	if ( strlen( $line ) <= 75 ) {
		return $line;
	}

	$parts = array();
	$first = true;

	while ( '' !== $line ) {
		$limit = $first ? 75 : 74;
		$chunk = function_exists( 'mb_strcut' ) ? mb_strcut( $line, 0, $limit, 'UTF-8' ) : substr( $line, 0, $limit );

		if ( '' === $chunk ) {
			$chunk = substr( $line, 0, $limit );
		}

		$parts[] = ( $first ? '' : ' ' ) . $chunk;
		$line    = substr( $line, strlen( $chunk ) );
		$first   = false;
	}

	return implode( "\r\n", $parts );
}

/**
 * Escape a value for an iCalendar text field.
 *
 * @param string $text Text.
 * @return string
 */
function ggaia_ics_escape( string $text ): string {
	return str_replace( array( '\\', ';', ',', "\r\n", "\r", "\n" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), $text );
}

add_action( 'pre_get_posts', 'ggaia_order_cycle_archive' );

/**
 * A cycle archive lists its winners alphabetically, as the design does.
 *
 * @param WP_Query $query Query.
 */
function ggaia_order_cycle_archive( WP_Query $query ): void {
	if ( is_admin() || ! $query->is_main_query() || ! $query->is_tax( 'cycle' ) ) {
		return;
	}

	$query->set( 'orderby', 'title' );
	$query->set( 'order', 'ASC' );
	$query->set( 'posts_per_page', -1 );
}
