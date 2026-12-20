<?php
/**
 * Entry form CSS contracts that other components depend on.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

test(
	'entry css: project switcher keeps space for the chevron',
	static function () {
		$css = (string) file_get_contents( GGAIA_DIR . '/assets/css/entry.css' );
		assert_contains(
			'#which{max-width:100%;margin-left:10px;border:1px solid #cfc6d5;border-radius:5px;padding:6px 32px 6px 6px}',
			$css
		);
	}
);
