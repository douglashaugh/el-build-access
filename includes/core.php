<?php
/**
 * Settings and shared helpers.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings, with defaults.
 *
 * parent_slug:  the path of the Build landing page; its child pages are modules.
 * open_slugs:   modules anyone can open without an account.
 * notify_admin: email the site admin when someone creates an account.
 */
function elb_settings() {
	$defaults = array(
		'parent_slug'  => 'build',
		'open_slugs'   => array( 'optimism' ),
		'notify_admin' => false,
		'tests_on'     => false,
	);
	$saved = get_option( 'elb_settings', array() );
	$s     = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	return apply_filters( 'elb_settings', $s );
}

/** ID of the Build landing page, or 0. */
function elb_parent_id() {
	static $id = null;
	if ( null === $id ) {
		$page = get_page_by_path( elb_settings()['parent_slug'], OBJECT, 'page' );
		$id   = $page ? (int) $page->ID : 0;
	}
	return $id;
}

/** Is this page a Build module (a direct child of the landing page)? */
function elb_is_module( $post ) {
	$post = get_post( $post );
	return $post && 'page' === $post->post_type && elb_parent_id() && (int) $post->post_parent === elb_parent_id();
}

/** Is this page a module that needs an account? */
function elb_is_gated( $post ) {
	$post  = get_post( $post );
	$gated = elb_is_module( $post ) && ! in_array( $post->post_name, (array) elb_settings()['open_slugs'], true );
	return (bool) apply_filters( 'elb_is_gated', $gated, $post );
}

/** Is this the landing page or a module? */
function elb_is_build_page( $post = null ) {
	$post = get_post( $post );
	return $post && ( (int) $post->ID === elb_parent_id() || elb_is_module( $post ) );
}

/** Can the current visitor open gated modules? */
function elb_has_access() {
	// Editors can add ?elb_preview=guest to see what a logged-out visitor gets.
	if ( isset( $_GET['elb_preview'] ) && 'guest' === $_GET['elb_preview'] && current_user_can( 'edit_posts' ) ) {
		return false;
	}
	return (bool) apply_filters( 'elb_user_has_access', is_user_logged_in() );
}

/** URL of the Build landing page. */
function elb_build_url() {
	return elb_parent_id() ? get_permalink( elb_parent_id() ) : home_url( '/' );
}

/**
 * Visitor IP. Cloudflare's CF-Connecting-IP header is trusted only when the request
 * really came from Cloudflare (REMOTE_ADDR inside its published ranges); anyone can
 * send the header straight to the origin. Otherwise REMOTE_ADDR.
 */
function elb_client_ip() {
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$remote = filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
	$cf     = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? trim( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '';
	if ( $cf && filter_var( $cf, FILTER_VALIDATE_IP ) && $remote && elb_ip_in_ranges( $remote, elb_trusted_proxies() ) ) {
		return $cf;
	}
	return $remote ? $remote : '0.0.0.0';
}

/** Cloudflare's ranges as of December 2026, used until (or if) the live list can't be fetched. */
function elb_cf_ranges_bundled() {
	return array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
		'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
		'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);
}

/** Proxies whose CF-Connecting-IP header is believed: Cloudflare's published ranges. */
function elb_trusted_proxies() {
	return (array) apply_filters( 'elb_trusted_proxies', elb_cf_ranges() );
}

/** Cloudflare's published IP ranges, fetched weekly; the bundled list if fetching fails. */
function elb_cf_ranges() {
	$cached = get_transient( 'elb_cf_ranges' );
	if ( is_array( $cached ) && $cached ) {
		return $cached;
	}
	$list = array();
	foreach ( array( 'https://www.cloudflare.com/ips-v4', 'https://www.cloudflare.com/ips-v6' ) as $url ) {
		$r = wp_remote_get( $url, array( 'timeout' => 3 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			$list = array();
			break;
		}
		foreach ( preg_split( '/\s+/', trim( wp_remote_retrieve_body( $r ) ) ) as $cidr ) {
			if ( elb_valid_cidr( $cidr ) ) {
				$list[] = $cidr;
			}
		}
	}
	if ( count( $list ) >= 10 ) {
		set_transient( 'elb_cf_ranges', $list, WEEK_IN_SECONDS );
		return $list;
	}
	$list = elb_cf_ranges_bundled();
	set_transient( 'elb_cf_ranges', $list, DAY_IN_SECONDS ); // try the live list again tomorrow
	return $list;
}

function elb_valid_cidr( $cidr ) {
	$parts = explode( '/', (string) $cidr );
	if ( 2 !== count( $parts ) || ! ctype_digit( $parts[1] ) || ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
		return false;
	}
	$max = false !== strpos( $parts[0], ':' ) ? 128 : 32;
	return (int) $parts[1] <= $max;
}

/** Is $ip inside any of the CIDR ranges? IPv4 and IPv6. */
function elb_ip_in_ranges( $ip, $ranges ) {
	$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	if ( false === $bin ) {
		return false;
	}
	foreach ( (array) $ranges as $cidr ) {
		if ( ! elb_valid_cidr( $cidr ) ) {
			continue;
		}
		list( $net, $bits ) = explode( '/', $cidr );
		$nbin = inet_pton( $net );
		if ( strlen( $nbin ) !== strlen( $bin ) ) {
			continue;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $bin, 0, $bytes ) !== substr( $nbin, 0, $bytes ) ) {
			continue;
		}
		$rem = $bits % 8;
		if ( $rem ) {
			$mask = chr( ( 0xff << ( 8 - $rem ) ) & 0xff );
			if ( ( $bin[ $bytes ] & $mask ) !== ( $nbin[ $bytes ] & $mask ) ) {
				continue;
			}
		}
		return true;
	}
	return false;
}

/**
 * Count an attempt and say whether the limit is reached.
 * Returns true when the visitor has already made $max attempts inside $window seconds.
 */
function elb_rate_limited( $bucket, $max, $window, $count = true ) {
	$key  = 'elb_rl_' . $bucket . '_' . md5( elb_client_ip() );
	$hits = (int) get_transient( $key );
	if ( $hits >= $max ) {
		return true;
	}
	if ( $count ) {
		set_transient( $key, $hits + 1, $window );
	}
	return false;
}

/** Clear a rate-limit bucket for the current visitor. */
function elb_rate_reset( $bucket ) {
	delete_transient( 'elb_rl_' . $bucket . '_' . md5( elb_client_ip() ) );
}

/** Styles, on Build pages only. */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular( 'page' ) || ! elb_is_build_page() ) {
		return;
	}
	wp_enqueue_style( 'elb', ELB_URL . 'assets/elb.css', array(), ELB_VERSION );
} );

/** Body classes so the theme or page CSS can react to membership. */
add_filter( 'body_class', function ( $classes ) {
	if ( is_singular( 'page' ) && elb_is_build_page() ) {
		$classes[] = elb_has_access() ? 'elba-member' : 'elba-guest';
		if ( elb_is_gated( get_queried_object_id() ) ) {
			$classes[] = 'elba-gated';
		}
	}
	return $classes;
} );

function elb_activate() {
	elb_register_rewrites();
	flush_rewrite_rules();
	update_option( 'elb_rewrite_version', ELB_VERSION );
}

/** The plugin's own URL patterns, which must be in the saved rewrite rules. */
function elb_rewrite_patterns() {
	return array( '^build-workbook/([a-z0-9-]+)/?$', '^build-print/([a-z0-9-]+)/?$', '^build-badge/([a-f0-9]{12})/([a-z0-9-]+)/?$' );
}

/**
 * Re-flush rewrite rules after an update, and whenever the saved rules are missing one
 * of ours. (After 0.8.0 the version check alone left /build-print/ unrouted on live, for
 * reasons we couldn't see from outside, so this also heals itself; at most once a minute.)
 */
add_action( 'init', function () {
	$rules   = get_option( 'rewrite_rules' );
	$missing = false;
	if ( is_array( $rules ) && $rules ) {
		foreach ( elb_rewrite_patterns() as $pat ) {
			if ( ! isset( $rules[ $pat ] ) ) {
				$missing = true;
				break;
			}
		}
	}
	if ( get_option( 'elb_rewrite_version' ) === ELB_VERSION && ! $missing ) {
		return;
	}
	if ( get_transient( 'elb_rewrite_lock' ) ) {
		return;
	}
	set_transient( 'elb_rewrite_lock', 1, MINUTE_IN_SECONDS );
	flush_rewrite_rules();
	update_option( 'elb_rewrite_version', ELB_VERSION );
}, 99 );
