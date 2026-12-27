<?php
/**
 * WordPress stubs for the unit tests.
 *
 * These are STUBS. They are not WordPress: they are the smallest set of functions
 * and classes the theme files under test touch, so the suite can run with plain
 * PHP and no WordPress install, no database and no composer. Nothing here is meant
 * to behave like the real thing beyond what a test needs, and nothing in the theme
 * is loaded from WordPress itself.
 *
 * @package GGAIA\Tests
 */

// phpcs:disable

// Command line only: these files are inside the theme and must not answer a URL.
if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/tmp/ggaia-fake-root/' );
define( 'GGAIA_DIR', dirname( __DIR__ ) );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MB_IN_BYTES', 1048576 );
define( 'MINUTE_IN_SECONDS', 60 );

/**
 * Minimal stand-in for WP_Error.
 */
class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

$GLOBALS['ggaia_stub'] = array(
	'options'       => array(),
	'posts'         => array(),
	'meta'          => array(),
	'terms'         => array(),
	'filters'       => array(),
	'mail'          => array(),
	'mail_fail'     => false,
	'security_log'  => array(),
);

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['ggaia_stub']['options'] ) ? $GLOBALS['ggaia_stub']['options'][ $key ] : $default;
}

function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['ggaia_stub']['options'][ $key ] = $value;
	return true;
}

function add_option( $key, $value = '', $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $key, $GLOBALS['ggaia_stub']['options'] ) ) {
		return false;
	}
	$GLOBALS['ggaia_stub']['options'][ $key ] = $value;
	return true;
}

function delete_option( $key ) {
	unset( $GLOBALS['ggaia_stub']['options'][ $key ] );
	return true;
}

function get_transient( $key ) {
	return get_option( '_transient_' . $key, false );
}

function set_transient( $key, $value, $ttl = 0 ) {
	return update_option( '_transient_' . $key, $value );
}

function delete_transient( $key ) {
	return delete_option( '_transient_' . $key );
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['ggaia_stub']['filters'][ $hook ][] = array(
		'callback' => $callback,
		'priority' => (int) $priority,
		'args'     => (int) $args,
	);
	return true;
}

function ggaia_stub_filter_priorities( $hook, $callback ) {
	$out = array();

	foreach ( (array) ( $GLOBALS['ggaia_stub']['filters'][ $hook ] ?? array() ) as $item ) {
		$cb = is_array( $item ) ? ( $item['callback'] ?? null ) : $item;

		if ( $cb === $callback ) {
			$out[] = is_array( $item ) ? (int) $item['priority'] : 10;
		}
	}

	return $out;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_filter( $hook, $callback, $priority, $args );
}

function remove_filter( $hook, $callback, $priority = 10 ) {
	return true;
}

function remove_action( $hook, $callback, $priority = 10 ) {
	return true;
}

function do_action( $hook ) {
	return null;
}

/**
 * Runs registered callbacks in order, like the real filter.
 */
function apply_filters( $hook, $value ) {
	$args = func_get_args();
	array_shift( $args );

	foreach ( (array) ( $GLOBALS['ggaia_stub']['filters'][ $hook ] ?? array() ) as $item ) {
		$callback = is_array( $item ) && isset( $item['callback'] ) ? $item['callback'] : $item;
		$args[0]  = call_user_func_array( $callback, $args );
	}

	return $args[0];
}

function wp_parse_args( $args, $defaults = array() ) {
	if ( is_object( $args ) ) {
		$args = get_object_vars( $args );
	}
	return array_merge( $defaults, (array) $args );
}

function current_time( $type = 'timestamp' ) {
	return 'timestamp' === $type ? time() + ( (int) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ) : gmdate( 'Y-m-d H:i:s', time() );
}

function get_posts( $args = array() ) {
	$posts = $GLOBALS['ggaia_stub']['posts'];
	$status = $args['post_status'] ?? null;

	if ( null === $status || 'any' === $status ) {
		return $posts;
	}

	$wanted = is_array( $status ) ? $status : array( $status );
	$out    = array();

	foreach ( $posts as $post ) {
		$id = is_object( $post ) ? ( $post->ID ?? 0 ) : (int) $post;
		$st = $GLOBALS['ggaia_stub']['meta'][ $id ]['post_status'] ?? 'publish';

		if ( in_array( $st, $wanted, true ) ) {
			$out[] = $post;
		}
	}

	return $out;
}

function get_post_field( $field, $post ) {
	return $GLOBALS['ggaia_stub']['meta'][ $post ][ $field ] ?? '';
}

function get_post_meta( $post_id, $key = '', $single = false ) {
	return $GLOBALS['ggaia_stub']['meta'][ $post_id ][ $key ] ?? '';
}

function get_post_status( $post = null ) {
	$id = is_object( $post ) ? ( $post->ID ?? 0 ) : (int) $post;

	return $GLOBALS['ggaia_stub']['meta'][ $id ]['post_status'] ?? 'publish';
}

function get_the_title( $post = 0 ) {
	$id = is_object( $post ) ? ( $post->ID ?? 0 ) : (int) $post;

	return (string) ( $GLOBALS['ggaia_stub']['meta'][ $id ]['post_title'] ?? '' );
}

function delete_post_meta( $post_id, $key, $value = '' ) {
	unset( $GLOBALS['ggaia_stub']['meta'][ $post_id ][ $key ] );
	return true;
}

function get_terms( $args = array() ) {
	return $GLOBALS['ggaia_stub']['terms'];
}

function get_term_by( $field, $value, $taxonomy = '' ) {
	foreach ( $GLOBALS['ggaia_stub']['terms'] as $term ) {
		if ( isset( $term->{$field} ) && (string) $term->{$field} === (string) $value ) {
			return $term;
		}
	}
	return false;
}

function wp_get_post_terms( $post_id, $taxonomy, $args = array() ) {
	return $GLOBALS['ggaia_stub']['meta'][ $post_id ][ 'terms_' . $taxonomy ] ?? array();
}

// Translation is identity in the tests.
function __( $text, $domain = 'default' ) {
	return $text;
}

function _e( $text, $domain = 'default' ) {
	echo $text;
}

function esc_html__( $text, $domain = 'default' ) {
	return $text;
}

function esc_html_e( $text, $domain = 'default' ) {
	echo $text;
}

function esc_attr__( $text, $domain = 'default' ) {
	return $text;
}

function esc_attr_e( $text, $domain = 'default' ) {
	echo $text;
}

function _x( $text, $context, $domain = 'default' ) {
	return $text;
}

function _n( $single, $plural, $number, $domain = 'default' ) {
	return 1 === (int) $number ? $single : $plural;
}

// Escaping and sanitising are pass-throughs: the tests are not testing WordPress.
function esc_html( $text ) {
	return (string) $text;
}

function esc_attr( $text ) {
	return (string) $text;
}

function esc_url( $url ) {
	return (string) $url;
}

function esc_url_raw( $url ) {
	return (string) $url;
}

function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	$text = strip_tags( (string) $text );

	if ( $remove_breaks ) {
		$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );
	}

	return trim( (string) $text );
}

function sanitize_text_field( $text ) {
	return trim( (string) $text );
}

function sanitize_textarea_field( $text ) {
	return trim( (string) $text );
}

function sanitize_email( $email ) {
	return (string) $email;
}

function sanitize_file_name( $name ) {
	return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $name );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $key ) );
}

function is_email( $email ) {
	return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
}

function wp_http_validate_url( $url ) {
	return (bool) filter_var( $url, FILTER_VALIDATE_URL );
}

/**
 * Deliberately simple: the type comes from the file's own header, not from libmagic,
 * so a test gets the same answer on every machine. A real PDF starts with %PDF-.
 */
function wp_check_filetype_and_ext( $file, $filename, $mimes = array() ) {
	$ext = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );

	if ( ! isset( $mimes[ $ext ] ) ) {
		return array( 'ext' => false, 'type' => false );
	}

	$head = is_readable( $file ) ? (string) file_get_contents( $file, false, null, 0, 5 ) : '';

	// Tests that need to exercise the magic-byte check on its own set this, standing in
	// for a mime detector that wrongly reports a PDF.
	if ( ! empty( $GLOBALS['ggaia_stub']['force_pdf_mime'] ) ) {
		return array( 'ext' => $ext, 'type' => 'application/pdf' );
	}

	return array(
		'ext'  => $ext,
		'type' => '%PDF-' === $head ? 'application/pdf' : 'application/octet-stream',
	);
}

function wp_upload_dir() {
	return array( 'basedir' => sys_get_temp_dir() . '/ggaia-uploads' );
}

function wp_mkdir_p( $dir ) {
	return is_dir( $dir ) || mkdir( $dir, 0777, true );
}

function wp_normalize_path( $path ) {
	return str_replace( '\\', '/', (string) $path );
}

function wp_unslash( $value ) {
	return $value;
}

function wp_json_encode( $data ) {
	return json_encode( $data );
}

function trailingslashit( $path ) {
	return rtrim( (string) $path, '/\\' ) . '/';
}

function date_i18n( $format, $timestamp = false ) {
	return gmdate( $format, false === $timestamp ? time() : (int) $timestamp );
}

function wp_mail( $to, $subject, $message, $headers = array(), $attachments = array() ) {
	$GLOBALS['ggaia_stub']['mail'][] = array(
		'to'      => $to,
		'subject' => $subject,
		'message' => $message,
		'headers' => $headers,
	);

	return empty( $GLOBALS['ggaia_stub']['mail_fail'] );
}

function wp_remote_post( $url, $args = array() ) {
	if ( isset( $GLOBALS['ggaia_stub']['http_post'] ) ) {
		return call_user_func( $GLOBALS['ggaia_stub']['http_post'], $url, $args );
	}

	return new WP_Error( 'http_stub', 'wp_remote_post not stubbed' );
}

function wp_remote_retrieve_response_code( $response ) {
	if ( is_wp_error( $response ) ) {
		return 0;
	}

	return (int) ( $response['response']['code'] ?? 0 );
}

function wp_remote_retrieve_body( $response ) {
	if ( is_wp_error( $response ) ) {
		return '';
	}

	return (string) ( $response['body'] ?? '' );
}
