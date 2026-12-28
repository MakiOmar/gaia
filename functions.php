<?php
/**
 * Theme bootstrap. Nothing but requires and constants lives here.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

// The theme version is style.css's, so the constant and the stylesheet cannot drift.
define( 'GGAIA_VERSION', (string) wp_get_theme()->get( 'Version' ) );
// Bump this whenever a rewrite rule is added or changed, so permalinks rebuild.
define( 'GGAIA_ROUTES_VERSION', '2' );
define( 'GGAIA_SCHEMA_VERSION', '3' );
define( 'GGAIA_DIR', get_template_directory() );
define( 'GGAIA_URI', get_template_directory_uri() );

require_once GGAIA_DIR . '/inc/tokens.php';
require_once GGAIA_DIR . '/inc/cycle.php';
require_once GGAIA_DIR . '/inc/template-tags.php';
require_once GGAIA_DIR . '/inc/nav-walker.php';
require_once GGAIA_DIR . '/inc/setup.php';
require_once GGAIA_DIR . '/inc/assets.php';
require_once GGAIA_DIR . '/inc/post-types.php';
require_once GGAIA_DIR . '/inc/taxonomies.php';
require_once GGAIA_DIR . '/inc/install.php';
require_once GGAIA_DIR . '/inc/rewrite.php';
require_once GGAIA_DIR . '/inc/queries.php';
require_once GGAIA_DIR . '/inc/fields.php';
require_once GGAIA_DIR . '/inc/settings.php';
require_once GGAIA_DIR . '/inc/admin.php';
require_once GGAIA_DIR . '/inc/security.php';
require_once GGAIA_DIR . '/inc/shortcodes.php';
require_once GGAIA_DIR . '/inc/entry.php';
require_once GGAIA_DIR . '/inc/mailerlite.php';
require_once GGAIA_DIR . '/inc/submissions.php';
require_once GGAIA_DIR . '/inc/contact.php';
require_once GGAIA_DIR . '/inc/limits.php';
require_once GGAIA_DIR . '/inc/audit.php';
require_once GGAIA_DIR . '/inc/migrate-strings.php';
require_once GGAIA_DIR . '/inc/voice-media.php';
