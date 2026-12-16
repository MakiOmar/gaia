<?php
/**
 * Hardening that lives in the theme, in place of the inactive Wordfence
 * (plan sections 10.9 and 10.10).
 *
 * Login rate limiting, XML-RPC off, enumeration closed, security headers.
 * Anything that belongs in wp-config is noted at the top of each block.
 *
 * @package GGAIA
 */

defined( 'ABSPATH' ) || exit;

const GGAIA_LOGIN_MAX_ATTEMPTS = 5;
const GGAIA_LOGIN_WINDOW       = 900; // 15 minutes.

add_filter( 'authenticate', 'ggaia_login_rate_limit', 1, 3 );

/**
 * Refuse a sign-in attempt once this address (or this username from this address)
 * has failed too often.
 *
 * Runs at priority 1, before core password checks. When locked out, the core
 * authenticators are removed for this request so a correct password cannot log in
 * from the attacking address. Failures against a username from another address do
 * not block the real owner.
 *
 * @param null|WP_User|WP_Error $user     User or error from earlier filters.
 * @param string                $username Submitted username.
 * @param string                $password Submitted password.
 * @return null|WP_User|WP_Error
 */
function ggaia_login_rate_limit( $user, $username, $password ) {
	if ( '' === $username ) {
		return $user;
	}

	// Application passwords and XML-RPC are not interactive logins.
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return $user;
	}

	if ( ! empty( $_SERVER['PHP_AUTH_USER'] ) ) {
		return $user;
	}

	$ip        = ggaia_client_ip();
	$ip_hits   = (int) get_transient( ggaia_login_key( 'ip', $ip ) );
	$user_hits = (int) get_transient( ggaia_login_user_key( (string) $username, $ip ) );

	if ( $ip_hits >= GGAIA_LOGIN_MAX_ATTEMPTS || $user_hits >= GGAIA_LOGIN_MAX_ATTEMPTS ) {
		ggaia_log_security( 'login blocked after repeated failures', array( 'ip' => $ip ) );

		remove_filter( 'authenticate', 'wp_authenticate_username_password', 20 );
		remove_filter( 'authenticate', 'wp_authenticate_email_password', 20 );
		remove_filter( 'authenticate', 'wp_authenticate_application_password', 20 );

		// Lets the generic-error filter below pass this one message through.
		// Also tells the failure counter not to refresh the block TTL.
		$GLOBALS['ggaia_login_blocked'] = true;

		return new WP_Error(
			'ggaia_rate_limited',
			sprintf(
				/* translators: %d: minutes. */
				__( 'Too many attempts. Try again in %d minutes.', 'ggaia' ),
				(int) ( GGAIA_LOGIN_WINDOW / 60 )
			)
		);
	}

	return $user;
}

add_action( 'wp_login_failed', 'ggaia_count_login_failure' );

/**
 * Count a failed attempt against the IP and the username-from-this-IP pair.
 *
 * Attempts the limiter itself already refused do not extend the window.
 *
 * @param string $username Submitted username.
 */
function ggaia_count_login_failure( $username ): void {
	if ( ! empty( $GLOBALS['ggaia_login_blocked'] ) ) {
		return;
	}

	$ip = ggaia_client_ip();

	foreach (
		array(
			ggaia_login_key( 'ip', $ip ),
			ggaia_login_user_key( (string) $username, $ip ),
		) as $key
	) {
		$hits = (int) get_transient( $key );

		if ( $hits >= GGAIA_LOGIN_MAX_ATTEMPTS ) {
			continue;
		}

		$hits++;
		set_transient( $key, $hits, GGAIA_LOGIN_WINDOW );

		if ( $hits === GGAIA_LOGIN_MAX_ATTEMPTS ) {
			ggaia_log_security( 'login rate limit reached', array( 'ip' => $ip ) );
		}
	}
}

add_action( 'wp_login', 'ggaia_clear_login_failures', 10, 2 );

/**
 * A successful sign-in clears the counters for this address.
 *
 * @param string  $user_login Login.
 * @param WP_User $user       User.
 */
function ggaia_clear_login_failures( $user_login, $user ): void {
	$ip = ggaia_client_ip();
	delete_transient( ggaia_login_key( 'ip', $ip ) );
	delete_transient( ggaia_login_user_key( (string) $user_login, $ip ) );
}

/**
 * Transient key for one counter.
 *
 * @param string $kind  ip|user.
 * @param string $value Value.
 * @return string
 */
function ggaia_login_key( string $kind, string $value ): string {
	return 'ggaia_lgn_' . $kind . '_' . md5( $value );
}

/**
 * Username counter scoped to the address that made the attempt.
 *
 * @param string $username Submitted username.
 * @param string $ip       Client IP.
 * @return string
 */
function ggaia_login_user_key( string $username, string $ip ): string {
	return ggaia_login_key( 'user', strtolower( $username ) . '|' . $ip );
}

/**
 * Trusted reverse-proxy addresses (exact IPs or CIDRs).
 *
 * Empty by default. Set GGAIA_TRUSTED_PROXIES in wp-config.php, for example
 * "10.0.0.5,10.0.0.0/8". Do not list 127.0.0.1 on WAMP unless you intend every
 * browser to pick its own X-Forwarded-For value.
 *
 * @return string[]
 */
function ggaia_trusted_proxies(): array {
	$list = array();

	if ( defined( 'GGAIA_TRUSTED_PROXIES' ) && '' !== (string) GGAIA_TRUSTED_PROXIES ) {
		$list = array_map( 'trim', explode( ',', (string) GGAIA_TRUSTED_PROXIES ) );
	}

	/**
	 * Filters the trusted proxy IP/CIDR list.
	 *
	 * @param string[] $list Proxies.
	 */
	$list = apply_filters( 'ggaia_trusted_proxies', $list );

	return array_values( array_filter( array_map( 'strval', (array) $list ) ) );
}

/**
 * Whether an IP matches an exact address or CIDR rule.
 *
 * @param string $ip   Candidate IP.
 * @param string $rule Exact IP or CIDR.
 * @return bool
 */
function ggaia_ip_in_rule( string $ip, string $rule ): bool {
	$rule = trim( $rule );

	if ( '' === $rule || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return false;
	}

	if ( false === strpos( $rule, '/' ) ) {
		return filter_var( $rule, FILTER_VALIDATE_IP ) && $ip === $rule;
	}

	$parts = explode( '/', $rule, 2 );

	if ( 2 !== count( $parts ) || ! filter_var( $parts[0], FILTER_VALIDATE_IP ) || ! ctype_digit( $parts[1] ) ) {
		return false;
	}

	$prefix = (int) $parts[1];
	$ip_bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	$net    = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

	if ( false === $ip_bin || false === $net || strlen( $ip_bin ) !== strlen( $net ) ) {
		return false;
	}

	$max = 8 * strlen( $ip_bin );

	if ( $prefix < 0 || $prefix > $max ) {
		return false;
	}

	$bytes = intdiv( $prefix, 8 );
	$bits  = $prefix % 8;

	if ( substr( $ip_bin, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
		return false;
	}

	if ( 0 === $bits ) {
		return true;
	}

	$mask = ( 0xFF << ( 8 - $bits ) ) & 0xFF;

	return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $net[ $bytes ] ) & $mask );
}

/**
 * Whether an IP is on the trusted proxy list.
 *
 * @param string   $ip      IP.
 * @param string[] $trusted Rules.
 * @return bool
 */
function ggaia_ip_is_trusted( string $ip, array $trusted ): bool {
	foreach ( $trusted as $rule ) {
		if ( ggaia_ip_in_rule( $ip, (string) $rule ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Resolve the client IP from a remote address and forwarding headers.
 *
 * Forwarding headers are only read when $remote is on the trusted proxy list.
 * X-Forwarded-For is walked from the right, skipping addresses that are themselves
 * trusted; the first remaining hop is the client.
 *
 * @param string      $remote            REMOTE_ADDR.
 * @param string      $forwarded_for     X-Forwarded-For value.
 * @param string      $cf_connecting_ip  CF-Connecting-IP value.
 * @param string[]    $trusted           Proxy allowlist.
 * @return string
 */
function ggaia_client_ip_from( string $remote, string $forwarded_for, string $cf_connecting_ip, array $trusted ): string {
	if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) {
		return 'unknown';
	}

	if ( ! ggaia_ip_is_trusted( $remote, $trusted ) ) {
		return $remote;
	}

	$hops = array_values(
		array_filter(
			array_map( 'trim', explode( ',', $forwarded_for ) ),
			static function ( $hop ) {
				return (bool) filter_var( $hop, FILTER_VALIDATE_IP );
			}
		)
	);

	for ( $i = count( $hops ) - 1; $i >= 0; $i-- ) {
		if ( ! ggaia_ip_is_trusted( $hops[ $i ], $trusted ) ) {
			return $hops[ $i ];
		}
	}

	$cf = trim( $cf_connecting_ip );

	if ( filter_var( $cf, FILTER_VALIDATE_IP ) ) {
		return $cf;
	}

	return $remote;
}

/**
 * Request IP, behind a configured reverse proxy only.
 *
 * @return string
 */
function ggaia_client_ip(): string {
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$xff    = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) : '';
	$cf     = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '';

	return ggaia_client_ip_from( $remote, $xff, $cf, ggaia_trusted_proxies() );
}

/**
 * Write a security event to the PHP log. No passwords, no form values, and no
 * control characters: a username with a newline in it could otherwise forge a
 * second log line.
 *
 * @param string $event  What happened.
 * @param array  $fields Extra context.
 */
function ggaia_log_security( string $event, array $fields = array() ): void {
	$line = 'ggaia-security: ' . ggaia_log_clean( $event );

	foreach ( $fields as $key => $value ) {
		$line .= ' ' . ggaia_log_clean( $key ) . '=' . ggaia_log_clean( (string) $value );
	}

	error_log( $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
}

/**
 * One log-safe token: printable ASCII only, bounded length.
 *
 * @param string $value Value.
 * @return string
 */
function ggaia_log_clean( string $value ): string {
	$value = preg_replace( '/[^\x20-\x7E]/', '', $value );

	return substr( (string) $value, 0, 200 );
}

add_filter( 'login_errors', 'ggaia_generic_login_error' );

/**
 * One message for every failure, so a wrong username and a wrong password look
 * the same. A lockout says so: telling someone to try again is useless if every
 * try is refused.
 *
 * @param string $message Message WordPress built.
 * @return string
 */
function ggaia_generic_login_error( $message = '' ): string {
	if ( ! empty( $GLOBALS['ggaia_login_blocked'] ) ) {
		return (string) $message;
	}

	return __( 'That username or password is not correct.', 'ggaia' );
}

add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'xmlrpc_methods', '__return_empty_array' );
add_filter( 'wp_headers', 'ggaia_remove_pingback_header' );

/**
 * Drop the X-Pingback header that advertises xmlrpc.php.
 *
 * @param array $headers Headers.
 * @return array
 */
function ggaia_remove_pingback_header( array $headers ): array {
	unset( $headers['X-Pingback'] );

	return $headers;
}

add_action( 'template_redirect', 'ggaia_block_author_scan', 1 );

/**
 * Block ?author=N scans and author archives on the front end, both of which hand
 * out usernames. Priority 1 so it runs before WordPress redirects to the archive.
 */
function ggaia_block_author_scan(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only guard.
	$scan = isset( $_GET['author'] ) || is_author();

	if ( ! $scan || is_user_logged_in() ) {
		return;
	}

	ggaia_log_security( 'author enumeration blocked', array( 'ip' => ggaia_client_ip() ) );

	wp_safe_redirect( home_url( '/' ), 301 );
	exit;
}

add_filter( 'wp_sitemaps_add_provider', 'ggaia_drop_users_sitemap', 10, 2 );

/**
 * The users sitemap publishes logins (/author/<login>/) while the same URLs are
 * redirected away, so it is a list of names and a list of dead ends. Both go.
 *
 * @param WP_Sitemaps_Provider|false $provider Provider.
 * @param string                     $name     Provider name.
 * @return WP_Sitemaps_Provider|false
 */
function ggaia_drop_users_sitemap( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}

add_filter( 'rest_endpoints', 'ggaia_restrict_users_endpoint' );

/**
 * The users endpoint is an enumeration hole for logged-out visitors.
 *
 * @param array $endpoints REST endpoints.
 * @return array
 */
function ggaia_restrict_users_endpoint( array $endpoints ): array {
	if ( is_user_logged_in() ) {
		return $endpoints;
	}

	foreach ( array_keys( $endpoints ) as $route ) {
		if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
			unset( $endpoints[ $route ] );
		}
	}

	return $endpoints;
}

add_action( 'send_headers', 'ggaia_security_headers' );

/**
 * A small set of headers the theme can own. A CSP belongs at the edge, not here.
 */
function ggaia_security_headers(): void {
	if ( is_admin() ) {
		return;
	}

	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: geolocation=(), microphone=(), camera=()' );
	header( 'X-Permitted-Cross-Domain-Policies: none' );

	if ( is_ssl() ) {
		// Apex only, on purpose: includeSubDomains would make any subdomain that is
		// ever served over plain HTTP unreachable for a year, and a browser that has
		// seen the header cannot be told to forget it. The year-long max-age stays.
		header( 'Strict-Transport-Security: max-age=31536000' );
	}
}

add_filter( 'wp_is_application_passwords_available', '__return_false' );

/**
 * Application passwords are off, so the only way in is an interactive login that
 * the rate limiter counts. Basic auth also cannot be used to spray passwords.
 *
 * WordPress advertises its version in the head and in feeds; nothing here needs it.
 */
add_action( 'init', 'ggaia_remove_version_disclosure' );

function ggaia_remove_version_disclosure(): void {
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
}

add_filter( 'the_generator', '__return_empty_string' );

add_filter( 'style_loader_src', 'ggaia_strip_core_version', 15 );
add_filter( 'script_loader_src', 'ggaia_strip_core_version', 15 );

/**
 * Drop `?ver=<wordpress version>` from core assets on the front end, which is where
 * the version was still being advertised. Admin keeps it: there the query string is
 * what makes a browser fetch fresh files after an update.
 *
 * @param string $src Asset URL.
 * @return string
 */
function ggaia_strip_core_version( $src ) {
	if ( is_admin() || ! is_string( $src ) || '' === $src ) {
		return $src;
	}

	$version = get_bloginfo( 'version' );

	if ( '' === $version ) {
		return $src;
	}

	$parts = wp_parse_url( $src );

	if ( empty( $parts['query'] ) ) {
		return $src;
	}

	parse_str( $parts['query'], $query );

	if ( ! isset( $query['ver'] ) || (string) $query['ver'] !== (string) $version ) {
		return $src;
	}

	unset( $query['ver'] );

	$parts['query'] = http_build_query( $query );

	$rebuilt = ( isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '' )
		. ( $parts['host'] ?? '' )
		. ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' )
		. ( $parts['path'] ?? '' )
		. ( '' !== $parts['query'] ? '?' . $parts['query'] : '' );

	return $rebuilt;
}
