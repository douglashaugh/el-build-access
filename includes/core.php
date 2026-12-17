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

/** Visitor IP. Cloudflare's header is used when present (the site sits behind it). */
function elb_client_ip() {
	foreach ( array( 'HTTP_CF_CONNECTING_IP', 'REMOTE_ADDR' ) as $key ) {
		if ( ! empty( $_SERVER[ $key ] ) ) {
			$ip = trim( wp_unslash( $_SERVER[ $key ] ) );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
	}
	return '0.0.0.0';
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

/** Re-flush rewrite rules once after an update that changes them. */
add_action( 'init', function () {
	if ( get_option( 'elb_rewrite_version' ) !== ELB_VERSION ) {
		flush_rewrite_rules();
		update_option( 'elb_rewrite_version', ELB_VERSION );
	}
}, 99 );
